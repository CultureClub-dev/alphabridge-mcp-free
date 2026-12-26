<?php
/**
 * «Put this state live» (P) on two WordPress sites: site B is the staging
 * site, site A, this process, the production site with B's key confirmed;
 * a person in wp-admin of A.
 *
 * - R1, the copy wins (P+, Thomas 18.12.2026 16:39:25, «13b»): a row
 *   changed on both sites, a conflict of an active pair with its form,
 *   goes with «Take over all» with the choice of the staging version;
 *   «Take all back» of the chain returns the live version from the backup
 *   of its run; the button of the row takes it over as before. A row of
 *   an unclear pair with a form never goes along, nor counts in m.
 * - R2, one click, rounds (C, A4): «Put this state live» fetches anew and
 *   asks; without «Yes» nothing is written; after «Yes» the steps of the
 *   page take round after round, each over a fresh fetching, until all the
 *   question counted is live: 51 new pages and 21 conflicts in two rounds
 *   or more, a hierarchy of three new pages in three rounds.
 * - R3, the question binds (H2, A3): «Yes» with the print of an older
 *   report or after a run since writes nothing (sentence 18); a page of
 *   set changed on the live site after «Yes» and one without its pair in
 *   set changed there after «Yes» are not replaced, and sentence 21 names
 *   both.
 * - R4, one Undo for the click (D, H1): every live version as before the
 *   click, new pages in the trash, sentence 14; a run outside the click
 *   stays, a page changed on the live site since stays (sentence 15).
 * - R5, aborts (H1, A1, A2): a request that ended at any place of the
 *   click or of its Undo; the Undo still takes every run of the click
 *   back, none twice, and after it began no round begins.
 * - R6, one object once (H1): an image the copy changed after round 1
 *   does not go in round 2 (sentence 17); the Undo leaves it unused
 *   (sentence 25).
 * - R7, with an entrance (F2 of «Pro-Klick», an attrappe of the Pro
 *   part): the question names what else goes live and what stays and
 *   binds its list; a round asks the part code, then the chain, then the
 *   part content, an empty part left out; the runs of the entrance stand
 *   in the click before they write, also after a request ended between,
 *   and go back with the Undo; a click that stopped goes on with a second
 *   click; a fetching of the click keeps its names. Without one (test (i)):
 *   the question counts what stays, and Pz where Pro is offered.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Put_Live;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';
// SyncPickupOlderCopyFetcher, a copy of an older version (B2 of Prüfstelle 2).
require_once __DIR__ . '/SyncPickupTest.php';

/**
 * The entrance of «Put this state live» of these cases (F2 of «Pro-Klick»;
 * AB_MCP_Put_Live::SEAM), an attrappe of the Pro part: what it lists and
 * what each of its parts does, set by each case; every step and every
 * question for names noted. The proof at the real Pro is K3 there.
 */
class PutLiveTestEntrance {

	/** @var array[] Each step: part, round, finish, and the chains of the click then (how many, whether the newest is open). */
	public static $steps = array();

	/** @var string[] The reports names() was asked for. */
	public static $named = array();

	/** @var array|callable|null What listed() answers; a callable: function ( array|null $in ): array|null, asked over the report of the question. */
	public static $listed = null;

	/** @var callable|null What names() answers: function ( string $report_id ): array|null; null for nothing. */
	public static $names = null;

	/** @var array<string,callable|null> What a part does: function ( array $click, callable $keep ): string|\WP_Error; null: nothing (skip). */
	public static $parts = array();

	/** @var mixed What accept_back() answers for every run (F5). */
	public static $accept = array();

	/** @var int[] The runs accept_back() was asked for. */
	public static $back = array();

	/** @var array<int,array<string,true>> What runs() says a run wrote beside its objects (its units of code), by run. */
	public static $wrote = array();

	/** Nothing listed, every part empty, nothing noted. */
	public static function reset(): void {
		self::$steps  = array();
		self::$named  = array();
		self::$listed = null;
		self::$names  = null;
		self::$accept = array();
		self::$back   = array();
		self::$wrote  = array();
		self::$parts  = array(
			'code'    => null,
			'content' => null,
		);
	}

	public static function names( $report_id ) {
		self::$named[] = (string) $report_id;
		return null === self::$names ? null : ( self::$names )( (string) $report_id );
	}

	/** What it lists, without what the click wrote (its writes here keep no pair, so the report names them on); of a fixed list with that where the report names it on. */
	public static function listed( $in ) {
		$fixed = ! is_callable( self::$listed );
		$said  = $fixed ? self::$listed : ( self::$listed )( $in );
		if ( ! is_array( $said ) ) {
			return $said;
		}
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		$click = (array) ( ( (array) get_option( AB_MCP_Put_Live::OPTION, array() ) )[0] ?? array() );
		$wrote = (array) ( $click['took'] ?? array() ) + (array) ( $click['pro']['took'] ?? array() );
		$wrote = $fixed ? array_diff_key( $wrote, (array) ( $in['unpaired']['put']['names'] ?? array() ) ) : $wrote;
		return array( 'list' => array_diff_key( (array) $said['list'], $wrote ) ) + $said;
	}

	public static function step( $part, array $click, callable $keep ) {
		$chains        = AB_MCP_Transfer_All::put_chains( (string) $click['put'] );
		self::$steps[] = array(
			'part'   => (string) $part,
			'round'  => (int) $click['round'],
			'finish' => (bool) $click['finish'],
			'chains' => count( $chains ),
			'open'   => (bool) ( $chains[0]['open'] ?? false ),
		);
		$fn = self::$parts[ $part ] ?? null;
		return null === $fn ? 'skip' : $fn( $click, $keep );
	}

	public static function runs( array $ids ): array {
		return array_intersect_key( self::$wrote, array_flip( array_map( 'intval', $ids ) ) );
	}

	public static function accept_back( $run_id ) {
		self::$back[] = (int) $run_id;
		return self::$accept;
	}
}

/**
 * The attrappe with the voluntary method changed_since(), as a
 * newer Pro has it: what a person changed on the live site
 * since the run wrote it, by the seqs of its steps (PutLiveTestUnitWayBack).
 */
final class PutLiveTestEntranceSince extends PutLiveTestEntrance {

	/** @var int[] The runs changed_since() was asked for. */
	public static $asked = array();

	/** @var callable|null What changed_since() answers instead: function (): mixed; null for what the units hold now. */
	public static $answer = null;

	public static function changed_since( $run_id ) {
		self::$asked[] = (int) $run_id;
		if ( null !== self::$answer ) {
			return ( self::$answer )();
		}
		// Only true names a step, and only one of the run: 999 is none.
		return PutLiveTestUnitWayBack::changed() + array_fill_keys( array_keys( PutLiveTestUnitWayBack::$files ), false ) + array( 999 => true );
	}
}

/** The attrappe with a changed_since() no caller outside it reaches. */
final class PutLiveTestEntranceSincePrivate extends PutLiveTestEntrance {

	private static function changed_since( $run_id ) {
		return PutLiveTestUnitWayBack::changed();
	}
}

/** The attrappe with a changed_since() that is no static method. */
final class PutLiveTestEntranceSinceOfAnObject extends PutLiveTestEntrance {

	public function changed_since( $run_id ) {
		return PutLiveTestUnitWayBack::changed();
	}
}

/**
 * The entrance of the way back of the code for the units of these cases,
 * an attrappe of the Pro part: each unit is a file
 * of the live site ($files), its step of the way back puts back what the
 * file held before the click, whatever it holds now, as the way back of a
 * plugin the person let the copy win does.
 */
final class PutLiveTestUnitWayBack {

	const BEFORE = 'before the click';
	const WROTE  = 'as the click wrote it';

	/** @var array<int,string> The file of the unit each step writes, by seq. */
	public static $files = array();

	/** @var bool Whether the plan names no step of a unit that was changed since. */
	public static $silent = false;

	/** @var callable|null What a step of the way back does instead: function ( int $seq, int $run_id, int $step ): array|\WP_Error|null; null puts the unit back. */
	public static $does = null;

	/** Nothing named; the files gone. */
	public static function reset(): void {
		foreach ( array_unique( self::$files ) as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		self::$files                      = array();
		self::$silent                     = false;
		self::$does                       = null;
		PutLiveTestEntranceSince::$asked  = array();
		PutLiveTestEntranceSince::$answer = null;
	}

	/** The steps whose file holds another thing than the click wrote, by seq. */
	public static function changed(): array {
		return array_fill_keys( array_keys( array_filter( self::$files, static fn( string $file ): bool => self::WROTE !== file_get_contents( $file ) ) ), true );
	}

	public static function back( $at, array $run, array $step, $forward, $accept ) {
		unset( $accept );
		$seq = (int) ( 'plan' === $at ? $step['seq'] : ( $step['parts']['forward_seq'] ?? 0 ) );
		if ( 'checked' === $at ) {
			return null;
		}
		if ( ! isset( self::$files[ $seq ] ) || ! in_array( $at, array( 'plan', 'revert' ), true ) ) {
			return new \WP_Error( 'ab_mcp_sync_revert_code', 'The attrappe has no way for ' . $at . ' of ' . $seq . '.' );
		}
		if ( 'plan' === $at ) {
			return self::$silent && isset( self::changed()[ $seq ] ) ? null : array(
				'object' => null,
				'shown'  => array(
					'seq'      => $seq,
					'state'    => (string) $step['state'],
					'kind'     => 'plugin',
					'op'       => 'swap',
					'live_ref' => null,
					'pair_id'  => null,
					'parts'    => array(),
					'will'     => 'back',
				),
				'live'   => array(),
				'item'   => array(
					'forward_run' => (int) $forward['run_id'],
					'forward_seq' => $seq,
				),
			);
		}
		$id   = (int) $run['run_id'];
		$said = null === self::$does ? null : ( self::$does )( $seq, $id, (int) $step['seq'] );
		if ( null !== $said ) {
			return $said;
		}
		$begun = AB_MCP_Sync_Run::update_step( $id, (int) $step['seq'], array( 'state' => 'begun' ), 'planned' );
		if ( true !== $begun ) {
			return $begun;
		}
		file_put_contents( self::$files[ $seq ], self::BEFORE );
		$done = AB_MCP_Sync_Run::update_step( $id, (int) $step['seq'], array( 'state' => 'done', 'result' => array( 'message' => 'The unit is back.' ) ), 'begun' );
		return true === $done ? array( 'next' => 'The unit is back.' ) : $done;
	}
}

/**
 * A writer of settings as Pro has one (F4 of «Pro-Klick», R2): an option by
 * its name (ref_of()), its version on this site by the hash of its value
 * (live_hash()); it writes nothing.
 */
final class PutLiveTestOptionWriter {

	public static function ref_of( $raw ) {
		$name = is_scalar( $raw ) ? (string) $raw : '';
		return '' === $name ? null : $name;
	}

	public static function live_hash( $live_id, array $source ) {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( (string) $live_id, 'options' );
		$value = get_option( (string) $live_id, null );
		return null === $value ? null : hash( 'sha256', (string) wp_json_encode( $value ) );
	}
}

/**
 * A writer of widget areas as Pro has one, by name (ref_of()) and by the hash
 * of the form of an area on this site (live_hash()); it writes nothing.
 */
class PutLiveTestAreaWriter {

	protected const KIND = 'widget_area';

	public static function ref_of( $raw ) {
		$name = is_scalar( $raw ) ? (string) $raw : '';
		return '' === $name ? null : $name;
	}

	public static function live_hash( $live_id, array $source ) {
		$read = \AB_MCP_Sync_Db_Kinds::for_pair( static::KIND )->canonical( array( 'kind' => static::KIND, 'ref' => (string) $live_id, 'source' => $source ) );
		return is_array( $read ) && $read['complete'] ? $read['hash'] : null;
	}
}

/** The same of menus, by id. */
final class PutLiveTestMenuWriter extends PutLiveTestAreaWriter {

	protected const KIND = 'menu';

	public static function ref_of( $raw ) {
		return (int) $raw;
	}
}

/**
 * The entrance of the way back of the code (AB_MCP_Sync_Revert::admit()) for
 * the case of a new font (Punkt 1 of «bau-undo-ende»), an attrappe of the
 * Pro part: a run of the code that made a font file on the live site goes
 * back only once no font face of the live site names the file any more
 * (the page $face stands for the faces: while it is published, the plan of
 * the way back is refused, as Pro plans none); its step of the way back
 * removes the file. Every other question is refused.
 */
final class PutLiveTestFontWayBack {

	/** @var string The font file the run of the code made on the live site. */
	public static $file = '';

	/** @var int The page of the live site that stands for the faces that name the file. */
	public static $face = 0;

	/** @var int How often a plan was refused while a face named the file. */
	public static $refused = 0;

	/** Nothing named, nothing counted. */
	public static function reset(): void {
		self::$file    = '';
		self::$face    = 0;
		self::$refused = 0;
	}

	public static function back( $at, array $run, array $step, $forward, $accept ) {
		unset( $accept );
		if ( 'plan' === $at ) {
			clean_post_cache( self::$face );
			if ( 'publish' === get_post_status( self::$face ) ) {
				++self::$refused;
				return new \WP_Error( 'ab_mcp_sync_revert_code', 'A font face of this site still names the font file; its way back is planned once the faces went.' );
			}
			return array(
				'object' => null,
				'shown'  => array(
					'seq'      => (int) $step['seq'],
					'state'    => (string) $step['state'],
					'kind'     => 'font',
					'op'       => 'create',
					'live_ref' => null,
					'pair_id'  => $step['pair_id'],
					'parts'    => array(),
					'will'     => 'back',
				),
				'live'   => array(),
				'item'   => array(
					'forward_run' => (int) $forward['run_id'],
					'forward_seq' => (int) $step['seq'],
				),
			);
		}
		if ( 'revert' !== $at ) {
			return new \WP_Error( 'ab_mcp_sync_revert_code', 'The attrappe has no way for ' . $at . '.' );
		}
		$id    = (int) $run['run_id'];
		$seq   = (int) $step['seq'];
		$begun = AB_MCP_Sync_Run::update_step( $id, $seq, array( 'state' => 'begun' ), 'planned' );
		if ( true !== $begun ) {
			return $begun;
		}
		$gone = '' !== self::$file && ( ! file_exists( self::$file ) || unlink( self::$file ) );
		$done = AB_MCP_Sync_Run::update_step( $id, $seq, array( 'state' => $gone ? 'done' : 'failed', 'result' => array( 'message' => $gone ? 'The font file is gone.' : 'The font file could not be removed.' ) ), 'begun' );
		return true === $done ? array( 'next' => 'The font file is gone.' ) : $done;
	}
}

final class PutLiveTest extends TestCase {

	use SyncMediaHelpers {
		tearDown as private media_tear_down;
	}

	/**
	 * The pages every new WordPress has (Hello world, Sample Page, Privacy
	 * Policy) stand on both sites since their install, with other dates:
	 * three unclear pairs that wait under «More settings» for a button of
	 * their own in every case, so sentence 17 counts them (B7 after Codex
	 * at the end of P).
	 */
	private const UNCLEAR = 3;

	/** What the question of the click said stays, beside the unclear pairs of every case. */
	private static function stayed(): int {
		return max( 0, (int) self::click_now()['stay'] - self::UNCLEAR );
	}

	/** What the card says is still only on the copy where $n wait of the click: with the unclear pairs of every case, and what its question said stays. */
	private static function waits( int $n = 0 ): string {
		return ( $n + self::UNCLEAR + self::stayed() ) . ' changes are still only on the copy: ';
	}

	/** How many changes are still only on the copy, as the card counts them: what goes and what stays. */
	private static function all_on_the_copy(): int {
		return (int) AB_MCP_Transfer::view()['put']['n'];
	}

	/** The number of the card for that, without what the question of the click said stays. */
	private static function left_now(): int {
		$put = AB_MCP_Transfer::view()['put'];
		return (int) ( $put['rest']['n'] ?? $put['n'] ) - self::stayed();
	}

	protected function tearDown(): void {
		AB_MCP_Put_Live::admit( null );
		PutLiveTestEntrance::reset();
		self::unloads();
		if ( class_exists( 'AB_MCP_Sync_Revert', false ) ) {
			\AB_MCP_Sync_Revert::admit( null );
		}
		if ( '' !== PutLiveTestFontWayBack::$file && file_exists( PutLiveTestFontWayBack::$file ) ) {
			unlink( PutLiveTestFontWayBack::$file );
		}
		PutLiveTestFontWayBack::reset();
		PutLiveTestUnitWayBack::reset();
		\AB_MCP_Sync_Engine::$clock = null;
		AB_MCP_Sync_Pickup::$clock  = null;
		AB_MCP_Sync_Pickup::cancel();
		\AB_MCP_Test_Seam::restore_all();
		$this->media_tear_down();
	}

	/** A whole fetching of the person with the fetcher of the integration sites. */
	private static function fetch( int $lose = 0 ): SyncPickupTestFetcher {
		$fetcher = new SyncPickupTestFetcher( array(), true );
		// The package of this order loses a part once, so it is ordered anew.
		$fetcher->lose = $lose;
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks  = 0;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 120 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		return $fetcher;
	}

	/** The entry of the page $slug in the pieces or the rows on both sites of the entrance. */
	private static function n_of( array $in, string $slug ): int {
		foreach ( array_merge( $in['pieces'], $in['unpaired']['rows'] ?? array() ) as $row ) {
			if ( $slug === ( $row['identity']['post_name'] ?? null ) ) {
				return (int) $row['n'];
			}
		}
		self::fail( 'No row for ' . $slug );
	}

	/** The text of HTML, a space where a tag was. */
	private static function text( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** The chains of «Take over all» as the option keeps them, past its cache. */
	private static function chains(): array {
		wp_cache_delete( AB_MCP_Transfer_All::OPTION, 'options' );
		return (array) get_option( AB_MCP_Transfer_All::OPTION, array() );
	}

	/** Clicks on a form until $done says the end: the answer of the last click. */
	private static function until( callable $click, string $done ): string {
		for ( $i = 0; $i < 60; $i++ ) {
			$said = $click();
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
			if ( 1 === preg_match( $done, $said ) ) {
				return $said;
			}
		}
		self::fail( 'The chain did not end.' );
	}

	/**
	 * R1 of P (A, «13b»). Prüft, after two fetchings with two pages changed
	 * on both sites (conflicts of active pairs; the one later on staging,
	 * the other later on the live site), an unclear pair with its form and
	 * a new page: the rows of the conflicts carry conflict, the unclear one
	 * not; «Take over all» takes the new page and both conflicts with the
	 * choice of the staging version and the state of their forms, counts
	 * them as both and says so in the block, the unclear pair waits with
	 * its button (single); its chain goes to the end with one run each,
	 * also for the conflict after another run of the chain (whose shown
	 * form binds the run before it); the live site then has the versions
	 * of the copy and the unclear page as it was; «Take all back» of the
	 * chain returns both live versions from the backups and lays the new
	 * page into the trash; after a fetching the button of the row («Take
	 * over the staging version», AB_MCP_Transfer::decide()) takes a
	 * conflict over as before.
	 * Sonst: red at 4ee40c3b, a row changed on both sites never goes with
	 * «Take over all»; with the stored form alone the second conflict of
	 * the chain waits, refused as not shown.
	 */
	public function testTheCopyWinsInTakeOverAllAndTakeAllBackReturnsTheLiveVersion(): void {
		self::pair();
		$live    = array(
			'konflikt' => 'Gleich.',
			'zweiter'  => 'Gleich.',
			'kontakt'  => 'Schreiben Sie uns.',
		);
		$staging = array(
			'konflikt' => 'Gleich.',
			'zweiter'  => 'Gleich.',
			'kontakt'  => 'Rufen Sie uns an.',
		);
		$here    = array();
		$steps   = array();
		foreach ( $live as $name => $content ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, $content ) ), true );
			self::assertIsInt( $here[ $name ] );
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::args( 'page', $name, $staging[ $name ] ),
				'as'   => $name,
			);
		}
		$b = self::b( $steps );
		AB_MCP_Transfer::load();
		self::fetch();
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders: ' . $name . '.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['konflikt'], 'post_content' => 'Kopie: konflikt.' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['zweiter'], 'post_content' => 'Kopie: zweiter.' ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['konflikt'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'raw_post', 'post' => (int) $b['kontakt'], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ),
			)
		);
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $later, 'post_modified' => $later ), array( 'ID' => $here['zweiter'] ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $here['zweiter'] );
		self::fetch();

		$view = AB_MCP_Transfer::view();
		$in   = $view['entrance'];
		$all  = $in['all'];
		self::assertIsArray( $all, (string) wp_json_encode( $in ) );
		$n    = static fn( string $slug ): int => self::n_of( $in, $slug );
		$rows = array_column( $in['unpaired']['rows'], null, 'n' );
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			self::assertSame( 'form', $rows[ $n( $name ) ]['decide']['way'] ?? null, $name . ': ' . wp_json_encode( $rows[ $n( $name ) ] ) );
			self::assertTrue( $rows[ $n( $name ) ]['decide']['conflict'] ?? null, $name . ': a conflict of an active pair.' );
		}
		self::assertSame( 'form', $rows[ $n( 'kontakt' ) ]['decide']['way'] ?? null, 'kontakt: ' . wp_json_encode( $rows[ $n( 'kontakt' ) ] ) );
		self::assertFalse( $rows[ $n( 'kontakt' ) ]['decide']['conflict'] ?? null, 'kontakt: an unclear pair, a form but no conflict.' );

		$want = array( $n( 'neu' ), $n( 'konflikt' ), $n( 'zweiter' ) );
		sort( $want );
		$goes = array_column( $all['goes'], null, 'n' );
		$got  = array_keys( $goes );
		sort( $got );
		self::assertSame( $want, $got, 'The new page and both conflicts go; the unclear pair does not.' );
		foreach ( array( 'konflikt', 'zweiter' ) as $name ) {
			self::assertSame( 'staging', $goes[ $n( $name ) ]['choice'] ?? null, $name );
			self::assertSame( $rows[ $n( $name ) ]['decide']['form'], $goes[ $n( $name ) ]['state'], $name . ': the state of its form.' );
		}
		self::assertArrayNotHasKey( 'choice', $goes[ $n( 'neu' ) ] );
		self::assertSame( 3, $all['counts']['goes'] );
		self::assertSame( 2, $all['counts']['both'] );
		$buttons = count( array_filter( $in['unpaired']['rows'], static fn( array $row ): bool => 'form' === ( $row['decide']['way'] ?? null ) && empty( $row['decide']['conflict'] ) ) );
		self::assertGreaterThanOrEqual( 1, $buttons );
		self::assertSame( $buttons, $all['waits']['single'], 'The unclear pairs wait with their button.' );
		// Nor do they count in m of «Put this state live» («zählt nicht in M»).
		self::assertSame( 2, AB_MCP_Put_Live::counted( $in )['m'] );
		self::assertSame( array( 'post|' . (int) $b['konflikt'], 'post|' . (int) $b['zweiter'] ), array_values( array_column( $in['unpaired']['put']['set'], 'key' ) ) );
		$text = self::text( AB_MCP_Transfer_View::html( $view ) );
		self::assertStringContainsString( '3 changes from the copy can go live. ', $text );
		self::assertStringContainsString( '2 of them were also changed on the live site. The versions from the copy replace them there.', $text );
		self::assertStringContainsString( 'Put all live (3)', $text );

		$said = self::until( static fn() => AB_MCP_Transfer_All::take( (string) $all['report_id'], (string) $all['print'], true ), '/^\d+ of \d+ changes went live\.$/' );
		self::assertSame( '3 of 3 changes went live.', $said, (string) wp_json_encode( self::chains()[0]['goes'] ) );
		$runs = array_values( array_unique( array_filter( array_map( static fn( array $piece ): int => (int) ( $piece['run'] ?? 0 ), self::chains()[0]['goes'] ) ) ) );
		self::assertCount( 3, $runs, 'One run each.' );
		foreach ( $runs as $run ) {
			self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'] );
			self::assertSame( (string) $all['print'], AB_MCP_Sync_Run::get( $run )['plan']['chain'] ?? null, 'Each names its chain, the conflicts as well.' );
		}
		self::assertSame( 'Kopie: konflikt.', get_post( $here['konflikt'] )->post_content );
		self::assertSame( 'Kopie: zweiter.', get_post( $here['zweiter'] )->post_content );
		self::assertSame( 'Schreiben Sie uns.', get_post( $here['kontakt'] )->post_content, 'The unclear pair stays as it is.' );
		$neu = get_page_by_path( 'neu', OBJECT, 'page' );
		self::assertInstanceOf( \WP_Post::class, $neu );

		// «Undo all» of the chain: the live versions from the backups.
		$preview = AB_MCP_Transfer::view()['chain']['back']['preview'] ?? null;
		self::assertIsArray( $preview );
		self::assertSame( 3, $preview['whole'], (string) wp_json_encode( $preview ) );
		$back = self::until( static fn() => AB_MCP_Transfer_All::back( (string) $all['print'], (string) $preview['print'], true ), '/^Undone completely/' );
		self::assertStringStartsWith( 'Undone completely: 3 of 3.', $back );
		self::assertSame( 'Hier anders: konflikt.', get_post( $here['konflikt'] )->post_content );
		self::assertSame( 'Hier anders: zweiter.', get_post( $here['zweiter'] )->post_content );
		self::assertSame( 'trash', get_post( $neu->ID )->post_status );

		// The button of the row, as before.
		self::fetch();
		$in  = AB_MCP_Transfer::view()['entrance'];
		$row = array_column( $in['unpaired']['rows'], null, 'n' )[ self::n_of( $in, 'konflikt' ) ];
		self::assertSame( 'form', $row['decide']['way'] ?? null, (string) wp_json_encode( $row ) );
		$run_id = 0;
		$said   = AB_MCP_Transfer::decide( (string) $in['report']['report_id'], (int) $row['n'], 'staging', (string) $row['decide']['form'], true, $run_id );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 'Kopie: konflikt.', get_post( $here['konflikt'] )->post_content );
	}

	/* ------------------------------------------- R2, R3: one click, rounds */

	/** The runs of A, closed ones as well. */
	private static function runs(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . AB_MCP_Sync_Schema::table( 'runs' ) . '`' ); // phpcs:ignore WordPress.DB
	}

	/** The newest click of «Put this state live», past the cache of its option. */
	private static function click_now(): array {
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		$list = (array) get_option( AB_MCP_Put_Live::OPTION, array() );
		return (array) ( $list[0] ?? array() );
	}

	/** A step of the card as its form sends it (the nonce checked), with the fetcher of the integration sites. */
	private static function put( string $do = '', string $print = '' ) {
		return AB_MCP_Put_Live::step( $do, $print, true, new SyncPickupTestFetcher( array(), true ) );
	}

	/** «Put this state live» clicked, then the steps the page sends until the question stands: the click. */
	private static function asked(): array {
		$said = self::put();
		for ( $i = 0; $i < 120 && 'check' === ( self::click_now()['phase'] ?? null ); $i++ ) {
			$said = self::put();
		}
		self::assertSame( 'confirm', self::click_now()['phase'] ?? null, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : (string) $said );
		return self::click_now();
	}

	/** «Yes, put live» with $print (not with $yes false), then the steps the page sends until the click ends or stops: every answer. */
	private static function put_live( string $print, ?callable $between = null, bool $yes = true ): array {
		$said = $yes ? array( self::put( 'go', $print ) ) : array();
		if ( null !== $between ) {
			$between();
		}
		for ( $i = 0; $i < 600; $i++ ) {
			$e = self::click_now();
			if ( 'take' !== ( $e['phase'] ?? null ) || ! empty( $e['stop'] ) ) {
				return $said;
			}
			$said[] = self::put();
		}
		self::fail( 'The click did not end.' );
	}

	/** The card as the page draws the part of «Put this state live», its text. */
	private static function card(): string {
		return self::text( AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) );
	}

	/**
	 * $both and $only pages the same on both sites at a first fetching, then
	 * $both changed on both (conflicts of active pairs, later on staging)
	 * and $only on staging only, and what $new makes on staging: the ids of
	 * A and of B by name.
	 *
	 * @return array{0:array<string,int>,1:array<string,int>}
	 */
	private static function both_changed( array $both, ?callable $new = null, array $only = array() ): array {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( array_merge( $both, $only ) as $name ) {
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
		self::fetch();
		foreach ( $both as $name ) {
			wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Hier anders: ' . $name . '.' ) ) );
		}
		$later = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$steps = array();
		foreach ( $both as $name ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $name ], 'post_content' => 'Kopie: ' . $name . '.' ) );
			$steps[] = array( 'op' => 'raw_post', 'post' => (int) $b[ $name ], 'set' => array( 'post_modified_gmt' => $later, 'post_modified' => $later ) );
		}
		foreach ( $only as $name ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b[ $name ], 'post_content' => 'Kopie: ' . $name . '.' ) );
		}
		self::b( $steps );
		if ( null !== $new ) {
			$b += (array) $new( $b );
		}
		return array( $here, $b );
	}

	/**
	 * R2 (a) of P (C, A4). Prüft, with 51 new pages and 21 pages changed on
	 * both sites (conflicts of active pairs) on staging: the click fetches
	 * and asks with n 72 and m 21, and without «Yes» no run is made and
	 * nothing is on the live site; after «Yes» the steps of the page take
	 * all 72 live in two rounds or more, each over a report of its own
	 * (the first the one of the question, then fetched anew), the conflicts
	 * with the version of the copy; the last answer is sentence 13 and the
	 * line of the card says «(72 changes)», nothing of the click waits
	 * (sentence 17 counts only the unclear pairs of every case, UNCLEAR).
	 * Sonst: red at bcf8a95e (no «Put this state live»); with one round 50
	 * and 20 only, the 51st page and the 21st conflict after a click of
	 * their own.
	 */
	public function testOneClickPutsAllLiveInRoundsEachFetchedAnew(): void {
		$both          = array_map( static fn( int $i ): string => sprintf( 'beide%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed(
			$both,
			static function (): array {
				$steps = array();
				for ( $i = 1; $i <= 51; $i++ ) {
					$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu' . $i, 'Neu ' . $i . '.' ), 'as' => 'neu' . $i );
				}
				return self::b( $steps );
			}
		);
		$runs  = self::runs();
		$click = self::asked();
		self::assertSame( array( 'n' => 72, 'm' => 21 ), $click['count'] );
		self::assertCount( 21, $click['set'] );
		self::assertSame( $runs, self::runs(), 'Without «Yes» no run.' );
		self::assertNull( get_page_by_path( 'neu1', OBJECT, 'page' ), 'Without «Yes» nothing is on the live site.' );
		self::assertSame( 'Hier anders: beide01.', get_post( $here['beide01'] )->post_content );
		$text = self::card();
		self::assertMatchesRegularExpression( '/Put this state live\? 72 changes from the copy become visible to your visitors\. New on your live site: (page “[^”]+”, ){4}page “[^”]+” and 46 more\. Also changed on the live site: (page “[^”]+”, ){4}page “[^”]+” and 16 more\. The version from the copy replaces them there\./u', $text );

		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertEmpty( $click['stop'] );
		self::assertGreaterThanOrEqual( 2, count( $click['rounds'] ) );
		$reports = array_column( $click['rounds'], 'report_id' );
		self::assertSame( $reports, array_values( array_unique( $reports ) ), 'Each round over a report of its own.' );
		self::assertSame( $click['report_id'], $reports[0], 'The first over the report of the question.' );
		for ( $i = 1; $i <= 51; $i++ ) {
			self::assertInstanceOf( \WP_Post::class, get_page_by_path( 'neu' . $i, OBJECT, 'page' ), 'neu' . $i );
		}
		foreach ( $both as $name ) {
			self::assertSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertMatchesRegularExpression( '/Put live \d{4}-\d{2}-\d{2} \d{2}:\d{2} \(72 changes\)/', $text );
		self::assertStringContainsString( self::waits(), $text, 'Of the click nothing waits, only the unclear pairs of every case (B7).' );
	}

	/**
	 * R2 (b) of P (A4). Prüft, with three new pages on staging, parent,
	 * child and grandchild, and nothing else (n 3, m 0): after «Yes» all
	 * three are live under each other in three rounds (the plan holds a
	 * child back while its parent is missing on the live site), the last
	 * answer is sentence 13, and sentence 17 counts only the unclear pairs
	 * of every case (UNCLEAR).
	 * Sonst: red at bcf8a95e; with a fixed number of rounds the grandchild
	 * stays.
	 */
	public function testAHierarchyOfThreeGoesLiveInThreeRounds(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$b = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
		$b += self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'enkel', 'Enkel.', array( 'post_parent' => (int) $b['kind'] ) ), 'as' => 'enkel' ) ) );
		$click = self::asked();
		self::assertSame( array( 'n' => 3, 'm' => 0 ), $click['count'] );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertCount( 3, $click['rounds'] );
		$eltern = get_page_by_path( 'eltern', OBJECT, 'page' );
		$kind   = get_page_by_path( 'eltern/kind', OBJECT, 'page' );
		$enkel  = get_page_by_path( 'eltern/kind/enkel', OBJECT, 'page' );
		self::assertInstanceOf( \WP_Post::class, $eltern );
		self::assertInstanceOf( \WP_Post::class, $kind );
		self::assertInstanceOf( \WP_Post::class, $enkel );
		self::assertSame( array( $eltern->ID, $kind->ID ), array( (int) $kind->post_parent, (int) $enkel->post_parent ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertStringContainsString( '(3 changes)', $text );
		self::assertStringContainsString( self::waits(), $text, 'Of the click nothing waits, only the unclear pairs of every case (B7).' );
	}

	/**
	 * R3 of P (H2, A3). Prüft, with 21 conflicts on staging (the 21st waits
	 * for round 2, past CHOSEN) and a page changed only on staging: «Yes»
	 * with the print of the question after another fetching, and after a
	 * run since the question, gives sentence 18 and makes no run; then,
	 * after «Yes», the 21st conflict (in set) and the page changed only on
	 * staging (its pair not in set) are changed on the live site: neither
	 * is replaced, their live versions stay, and the card names both in
	 * sentence 21; the other conflicts went live.
	 * Sonst: red at bcf8a95e; without the fingerprints the copy replaces
	 * what was changed on the live site after the question.
	 */
	public function testTheQuestionBindsWhatChangesOnTheLiveSiteAfterwardsStays(): void {
		$both         = array_map( static fn( int $i ): string => sprintf( 'konflikt%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed( $both, null, array( 'extra', 'nur-kopie' ) );
		$stale        = 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live. Click Put this state live again.';

		// An older report: the question, then another fetching.
		$click = self::asked();
		self::fetch();
		$runs = self::runs();
		self::assertSame( $stale, self::put( 'go', (string) $click['print'] ) );
		self::assertSame( $runs, self::runs(), 'Nothing written with the print of an older report.' );

		// A run since the question.
		$click = self::asked();
		$in    = AB_MCP_Transfer::view()['entrance'];
		$take  = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'extra' ) ];
		self::assertIsString( $take['form'] ?? null, (string) wp_json_encode( $take ) );
		$run_id = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( (string) $in['report']['report_id'], (int) $take['n'], (string) $take['form'], true, $run_id ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_id )['state'] );
		$runs = self::runs();
		self::assertSame( $stale, self::put( 'go', (string) $click['print'] ) );
		self::assertSame( $runs, self::runs(), 'Nothing written after a run since the question.' );

		// The 21st conflict waits for round 2: its slug.
		$click = self::asked();
		self::assertSame( 21, $click['count']['m'] );
		$in    = AB_MCP_Transfer::view()['entrance'];
		$later = null;
		foreach ( $in['unpaired']['rows'] as $row ) {
			$name  = (string) ( $row['identity']['post_name'] ?? '' );
			$later = null === $later && ! empty( $row['decide']['later'] ) && in_array( $name, $both, true ) ? $name : $later;
		}
		self::assertIsString( $later, (string) wp_json_encode( $in['unpaired']['rows'] ) );
		$changed = static function () use ( $here, $later ): void {
			foreach ( array( $later, 'nur-kopie' ) as $name ) {
				self::assertNotSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name . ' not yet written.' );
				wp_update_post( wp_slash( array( 'ID' => $here[ $name ], 'post_content' => 'Nach dem Ja: ' . $name . '.' ) ) );
			}
		};
		self::put_live( (string) $click['print'], $changed );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		foreach ( array( $later, 'nur-kopie' ) as $name ) {
			self::assertSame( 'Nach dem Ja: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name . ': its live version stays.' );
		}
		foreach ( array_diff( $both, array( $later ) ) as $name ) {
			self::assertSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		$text = self::card();
		self::assertStringContainsString( 'They were changed on the live site after you confirmed. To replace them too, click Put this state live again.', $text );
		self::assertStringContainsString( ucfirst( $later ), $text );
		self::assertStringContainsString( 'Nur-kopie', $text );
		self::assertStringContainsString( self::waits( 2 ), $text, 'Both are still only on the copy.' );
	}

	/** The question stands for eleven minutes; then «Yes» with $print and the steps the page sends until the click ends or a question stands: every answer. */
	private static function yes_late( string $print ): array {
		self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 60 ) );
		$said = array( self::put( 'go', $print ) );
		for ( $i = 0; $i < 600; $i++ ) {
			$e = self::click_now();
			if ( ! in_array( $e['phase'] ?? null, array( 'check', 'take' ), true ) || ! empty( $e['stop'] ) ) {
				return $said;
			}
			$said[] = self::put();
		}
		self::fail( 'The click did not end.' );
	}

	/**
	 * «klick-auskunft», «Yes» after more than ten minutes. Prüft, with a page
	 * changed on both sites and one changed on the copy: where nothing changed
	 * since the question, both go live with that «Yes», and no second question
	 * stands. Where something changed (the copy: a page of the question, or a
	 * setting that stays there; the live site: the page only the copy had
	 * changed, or the one of both sites once more, so that the question reads
	 * the same), nothing is written and the new question stands; it names the
	 * page the live site changed. That one left for eleven minutes as well,
	 * its «Yes» puts live what it says.
	 * Sonst: red at c64a86fe, «… the copy or the live site changed in the
	 * meantime …», though nothing did; or a click writes over what nobody
	 * confirmed.
	 */
	#[TestWith( array( '' ) )]
	#[TestWith( array( 'copy' ) )]
	#[TestWith( array( 'copy, stays' ) )]
	#[TestWith( array( 'live' ) )]
	#[TestWith( array( 'live, once more' ) )]
	public function testALateYesFetchesAnewAndPutsLiveOnlyWhatItsQuestionSaid( string $changed ): void {
		list( $here, $b ) = self::both_changed( array( 'beide' ), null, array( 'nur-kopie' ) );
		$live  = static fn(): array => array_map( static fn( int $id ): string => get_post( $id )->post_content, $here );
		$first = self::asked();
		$text  = self::card();
		self::assertSame( array( 2, 1 ), array( $first['asks'], $first['count']['m'] ) );
		switch ( $changed ) {
			case 'copy':
				self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['nur-kopie'], 'post_content' => 'Kopie, noch einmal.' ) ) ) );
				break;
			case 'copy, stays':
				self::b( array( array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Auf der Kopie, nach der Frage' ) ) );
				break;
			case 'live':
				wp_update_post( wp_slash( array( 'ID' => $here['nur-kopie'], 'post_content' => 'Hier, nach der Frage.' ) ) );
				break;
			case 'live, once more':
				wp_update_post( wp_slash( array( 'ID' => $here['beide'], 'post_content' => 'Hier, nach der Frage.' ) ) );
		}
		$was  = $live();
		$runs = self::runs();
		$said = self::yes_late( (string) $first['print'] );
		$new  = array( 'beide' => 'Kopie: beide.', 'nur-kopie' => 'copy' === $changed ? 'Kopie, noch einmal.' : 'Kopie: nur-kopie.' );
		if ( '' !== $changed ) {
			$click = self::click_now();
			self::assertSame( 'confirm', $click['phase'] ?? null, (string) wp_json_encode( $said ) );
			self::assertSame( array( $was, $runs ), array( $live(), self::runs() ), 'Nothing written.' );
			self::assertSame( array( '' ), array_values( array_unique( $said ) ), 'The new question says it all.' );
			self::assertNotSame( $first['print'], $click['print'] );
			self::assertSame( 'live' === $changed ? 2 : 1, $click['count']['m'] );
			self::assertSame( in_array( $changed, array( 'copy', 'live, once more' ), true ), $text === self::card(), 'Another question, also where it reads the same.' );
			self::assertSame( 'live' === $changed ? 1 : 0, preg_match( '/Also changed on the live site: [^.]*Nur-kopie/', self::card() ) );
			$said = self::yes_late( (string) $click['print'] );
		}
		self::assertSame( 'done', self::click_now()['phase'] ?? null, (string) wp_json_encode( $said ) );
		self::assertSame( $new, $live() );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
	}

	/**
	 * «klick-auskunft», what a late «Yes» is held against (binds()). Prüft:
	 * the same state fetched twice gives the same, though its print is another
	 * one; and it is another one where, without any other change, a piece goes
	 * no more, one goes unseen, one that stays does so for another reason, or
	 * the site has a run since. The versions on both sites, the numbers, the
	 * list of an entrance: testALateYesFetchesAnewAndPutsLiveOnlyWhatItsQuestionSaid(),
	 * testALateYesWithAnEntranceBindsItsList().
	 * Sonst: every late «Yes» asks again, or one goes live with less than its
	 * question said.
	 */
	public function testTheSameQuestionOverAnotherReportIsTheSame(): void {
		global $wpdb;
		self::both_changed( array( 'beide' ), null, array( 'nur-kopie' ) );
		self::b( array( array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Auf der Kopie' ) ) );
		$ask   = static fn( ?callable $with = null ): array => \AB_MCP_Staging_Gate::as_person(
			static function () use ( $with ): array {
				$in = ( new \ReflectionMethod( AB_MCP_Put_Live::class, 'entrance' ) )->invoke( null );
				if ( null !== $with ) {
					$with( $in['unpaired']['put'] );
				}
				return ( new \ReflectionMethod( AB_MCP_Put_Live::class, 'question' ) )->invoke( null, $in );
			}
		);
		self::fetch();
		$first = $ask();
		self::fetch();
		$again = $ask();
		self::assertNotSame( array( $first['report_id'], $first['print'] ), array( $again['report_id'], $again['print'] ) );
		self::assertSame( $first['binds'], $again['binds'], (string) wp_json_encode( array( $first, $again ) ) );
		$key = (string) array_key_first( array_filter( $first['goal'], static fn( array $one ): bool => '' !== $one['live'] ) );
		foreach ( array(
			'a piece that goes no more'       => static function ( array &$put ) use ( $key ): void {
				foreach ( array( 'goal', 'set' ) as $of ) {
					foreach ( $put[ $of ] as $at => $one ) {
						$put[ $of ][ $at ]['goes'] = $one['goes'] && $key !== (string) ( $one['key'] ?? $at );
					}
				}
			},
			'one that goes unseen'            => static function ( array &$put ) use ( $key ): void {
				$put['hidden'][ $key ] = true;
			},
			'one no visitor sees now either'  => static function ( array &$put ) use ( $key ): void {
				$put['unseen'][ $key ] = true;
			},
			'one that stays for another reason' => static function ( array &$put ): void {
				$at = array_search( 'unclear', array_column( $put['names'], 'why' ), true );
				self::assertIsInt( $at );
				$put['names'][ array_keys( $put['names'] )[ $at ] ]['why'] = '';
			},
		) as $case => $with ) {
			self::assertNotSame( $first['binds'], $ask( $with )['binds'], $case );
		}
		$wpdb->insert( \AB_MCP_Sync_Schema::table( 'runs' ), array( 'type' => 'push', 'state' => 'closed_done', 'closed' => time(), 'keep_until' => time() + DAY_IN_SECONDS ) );
		$id = (int) $wpdb->insert_id;
		self::assertSame( $id, AB_MCP_Transfer_All::latest() );
		self::assertNotSame( $first['binds'], $ask()['binds'], 'a run since' );
		$wpdb->delete( \AB_MCP_Sync_Schema::table( 'runs' ), array( 'run_id' => $id ) );
		self::assertSame( $first['binds'], $ask()['binds'] );
	}

	/**
	 * «klick-auskunft», what happens while the late «Yes» fetches. Prüft:
	 * nothing is written before the state is there; the same «Yes» again (a
	 * second tab, a double click) lets it go on; the person who comes back
	 * within ten minutes goes on with it, and one who comes back later clicks
	 * anew and is asked again. While a click of another person goes on, the
	 * late «Yes» says so, as any step does, and changes nothing.
	 * Sonst: a page closed at the wrong moment puts something live that nobody
	 * asked for any more, or the person reads that something changed.
	 */
	public function testALateYesLeftWhileItFetchesWritesNothing(): void {
		list( $here ) = self::both_changed( array( 'beide' ) );
		$late  = static fn() => self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 60 ) );
		$text  = static fn(): string => get_post( $here['beide'] )->post_content;
		$click = self::asked();
		$runs  = self::runs();

		$late();
		$list  = (array) get_option( AB_MCP_Put_Live::OPTION );
		$other = array( 'id' => str_repeat( 'f', 16 ), 'user' => 987654, 'phase' => 'take', 'moved' => time() ) + $list[0];
		update_option( AB_MCP_Put_Live::OPTION, array( $list[0], $other ), false );
		$said = self::put( 'go', (string) $click['print'] );
		self::assertSame( 'ab_mcp_put_live_other', is_wp_error( $said ) ? $said->get_error_code() : $said );
		self::assertSame( array( $list[0], $other ), get_option( AB_MCP_Put_Live::OPTION ), 'The question stands as it was.' );
		update_option( AB_MCP_Put_Live::OPTION, $list, false );

		// Each request takes one step of the fetching.
		$at    = 0;
		\AB_MCP_Sync_Pickup::$clock = static function () use ( &$at ): float {
			$at += \AB_MCP_Sync_Pickup::BUDGET + 1;
			return (float) $at;
		};
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::assertSame( 'check', self::click_now()['phase'] );
		self::assertSame( '', self::put( 'go', (string) $click['print'] ), 'The same «Yes» again.' );
		self::assertSame( array( 'check', 'Hier anders: beide.', $runs ), array( self::click_now()['phase'], $text(), self::runs() ) );

		// Left there for more than ten minutes, and the old page says «Yes» once more: it fetches anew again.
		$late();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::assertSame( array( 'check', true ), array( self::click_now()['phase'], self::click_now()['moved'] > time() - 60 ), 'Never silent.' );

		// Left there, and back after more than ten minutes: a new click, a new question.
		$late();
		$again = self::asked();
		self::assertSame( array( 'Hier anders: beide.', $runs ), array( $text(), self::runs() ) );
		self::assertNotSame( $click['id'], $again['id'] );

		// Left there, and back before: it goes on.
		$late();
		self::assertSame( '', self::put( 'go', (string) $again['print'] ) );
		self::assertSame( array( 'check', 'Hier anders: beide.' ), array( self::click_now()['phase'], $text() ) );
		for ( $i = 0; $i < 600 && in_array( self::click_now()['phase'], array( 'check', 'take' ), true ); $i++ ) {
			self::put();
		}
		self::assertSame( array( 'done', 'Kopie: beide.' ), array( self::click_now()['phase'], $text() ) );
		$done = self::click_now();
		self::assertNotSame( $again['print'], $done['print'] );
		self::assertSame( '', self::put( 'go', (string) $again['print'] ), 'The same «Yes» in another tab, after it went live.' );
		self::assertSame( $done, self::click_now() );
	}

	/* ----------------------------------------- R4 to R6: one Undo (D, H1) */

	/** «Undo» of the click with $print, then the steps the page sends while it goes on: every answer. */
	private static function undo_all( string $print ): array {
		$said = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$said[] = AB_MCP_Put_Live::undo( $print, true );
			$e      = self::click_now();
			if ( 'undone' !== ( $e['phase'] ?? null ) || ! AB_MCP_Transfer_All::undo_said( $e['undo'] ?? null )['open'] ) {
				return $said;
			}
		}
		self::fail( 'The Undo did not end.' );
	}

	/** What a post of A is now, in the fields a takeover writes. */
	private static function as_is( int $id ): string {
		clean_post_cache( $id );
		$post = get_post( $id );
		return $post instanceof \WP_Post ? md5( (string) wp_json_encode( array( $post->post_title, $post->post_content, $post->post_status, $post->post_name, $post->post_parent, $post->post_excerpt ) ) ) : 'none';
	}

	/** Every page, post and image of A now, by id: as_is(). */
	private static function live_now(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post', 'attachment' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			$out[ (int) $id ] = self::as_is( (int) $id );
		}
		ksort( $out );
		return $out;
	}

	/** The published pages of A the copy made new in these cases (neu…, eltern, kind, enkel, daneben, hand), by slug: what of them is live. */
	private static function published(): array {
		$out = array_values( preg_grep( '/^(neu\d*|eltern|kind|enkel|daneben|hand)$/', wp_list_pluck( get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => -1 ) ), 'post_name' ) ) );
		sort( $out );
		return $out;
	}

	/** The runs of the chains of the click $id (ran(), past the cache). */
	private static function click_runs( string $id ): array {
		$out = array();
		foreach ( AB_MCP_Transfer_All::put_chains( $id ) as $chain ) {
			$out = array_merge( $out, array_map( 'intval', (array) $chain['runs'] ) );
		}
		rsort( $out );
		return $out;
	}

	/** The ways back of each run, by run: how many. */
	private static function ways( array $runs ): array {
		$out = array();
		foreach ( $runs as $run ) {
			$out[ $run ] = count( (array) AB_MCP_Sync_Run::reverts_of( $run ) );
		}
		return $out;
	}

	/** The newest click with $over, kept as the option keeps it. */
	private static function keep_click( array $over ): void {
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		$list    = (array) get_option( AB_MCP_Put_Live::OPTION, array() );
		$list[0] = array_replace_recursive( $list[0], $over );
		update_option( AB_MCP_Put_Live::OPTION, $list, false );
	}

	/** The chain at $at of the option with the piece $k as $set, kept. */
	private static function keep_piece( int $at, int $k, array $set ): void {
		$chains                   = self::chains();
		$chains[ $at ]['goes'][ $k ] = array_replace( $chains[ $at ]['goes'][ $k ], $set );
		update_option( AB_MCP_Transfer_All::OPTION, $chains, false );
	}

	/** The place of the next piece of the chain at 0 not begun. */
	private static function next_piece(): int {
		foreach ( self::chains()[0]['goes'] as $k => $piece ) {
			if ( '' === (string) $piece['is'] && (int) ( $piece['run'] ?? 0 ) < 1 ) {
				return (int) $k;
			}
		}
		self::fail( 'No piece left.' );
	}

	/** The run of piece $k of the chain at 0 begun as one() begins it, nothing gone on with: its run. */
	private static function begin_piece( int $k ): int {
		$chain = self::chains()[0];
		$piece = $chain['goes'][ $k ];
		$begun = AB_MCP_Transfer::begin_piece( (string) $chain['report_id'], (int) $piece['n'], (string) $piece['state'], true, (string) $chain['print'] );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_code() . ': ' . $begun->get_error_message() : '' );
		self::assertTrue( (bool) $begun['created_now'] );
		return (int) $begun['run_id'];
	}

	/** $count new pages neu1 … on staging after a first fetching, nothing else: their ids on B. */
	private static function new_pages( int $count ): array {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$steps = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu' . $i, 'Neu ' . $i . '.' ), 'as' => 'neu' . $i );
		}
		return self::b( $steps );
	}

	/**
	 * R4 of P (D, H1). Prüft, after a click over 21 pages changed on both
	 * sites and a hierarchy of three new pages (three rounds, as R2): «Undo»
	 * without a question, then the steps of the page: every run of the
	 * click goes back once, the youngest first; every live version is as
	 * before the click (its fields), the three new pages are in the trash,
	 * the line says «undone at» with sentence 14 and offers no Undo more; a
	 * second «Undo» does nothing.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testUndoTakesTheWholeClickBack(): void {
		$both          = array_map( static fn( int $i ): string => sprintf( 'beide%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed(
			$both,
			static function (): array {
				$b  = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
				$b += self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
				return $b + self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'enkel', 'Enkel.', array( 'post_parent' => (int) $b['kind'] ) ), 'as' => 'enkel' ) ) );
			}
		);
		$before = self::live_now();
		$click  = self::asked();
		self::assertSame( array( 'n' => 24, 'm' => 21 ), $click['count'] );
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertGreaterThanOrEqual( 3, count( $click['rounds'] ) );
		self::assertSame( 'Kopie: beide21.', get_post( $here['beide21'] )->post_content );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 24, $runs );
		self::assertStringContainsString( '(24 changes) · Undo', self::card() );

		$said = self::undo_all( (string) $click['print'] );
		self::assertSame( array(), array_filter( $said, 'is_wp_error' ) );
		$click = self::click_now();
		self::assertSame( 'undone', $click['phase'] );
		self::assertGreaterThan( 0, (int) $click['undone'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ), 'Every run of the click once.' );
		foreach ( $both as $name ) {
			self::assertSame( 'Hier anders: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		$now = self::live_now();
		foreach ( $before as $id => $as ) {
			self::assertSame( $as, $now[ $id ] ?? 'none', 'Live as before the click: ' . $id );
		}
		$trash = wp_list_pluck( get_posts( array( 'post_type' => 'page', 'post_status' => 'trash', 'numberposts' => -1 ) ), 'post_title' );
		sort( $trash );
		self::assertSame( array( 'Eltern', 'Enkel', 'Kind' ), $trash, 'The new pages in the trash.' );
		$text = self::card();
		self::assertMatchesRegularExpression( '/\(24 changes\) · undone at \d{4}-\d{2}-\d{2} \d{2}:\d{2} Undone\. Your live site is as it was before\./', $text );
		self::assertStringNotContainsString( '· Undo', $text );
		$ways = self::ways( $runs );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		self::assertSame( $ways, self::ways( $runs ), 'A second Undo does nothing.' );
	}

	/**
	 * R4 of P (D, H1, sentence 15). Prüft, after a click over two pages
	 * changed on both sites and a new page: one of the two changed on the
	 * live site after the click, and a page new on the copy since taken
	 * over by hand in its row (a run outside the click): «Undo» takes back
	 * the other conflict and the new page; the page changed since and the
	 * page taken over by hand stay as they are, the run outside has no way
	 * back, and the line says sentence 15, not sentence 14.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testUndoLeavesWhatChangedSinceAndARunOutside(): void {
		list( $here ) = self::both_changed(
			array( 'eins', 'zwei' ),
			static fn(): array => self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ) ) )
		);
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 3, $runs );
		wp_update_post( wp_slash( array( 'ID' => $here['eins'], 'post_content' => 'Nach dem Klick.' ) ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'hand', 'Von Hand.' ), 'as' => 'hand' ) ) );
		self::fetch();
		$in     = AB_MCP_Transfer::view()['entrance'];
		$take   = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'hand' ) ];
		$outside = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( (string) $in['report']['report_id'], (int) $take['n'], (string) $take['form'], true, $outside ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $outside )['state'] );

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( 'Nach dem Klick.', get_post( $here['eins'] )->post_content, 'Changed on the live site since: it stays.' );
		self::assertSame( 'Hier anders: zwei.', get_post( $here['zwei'] )->post_content );
		self::assertSame( array( 'Neu' ), wp_list_pluck( get_posts( array( 'post_type' => 'page', 'post_status' => 'trash', 'numberposts' => -1 ) ), 'post_title' ) );
		self::assertContains( 'hand', self::published(), 'The run outside the click stays.' );
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $outside ) );
		$text = self::card();
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
		self::assertStringNotContainsString( 'Undone. Your live site is as it was before.', $text );
	}

	/**
	 * R5 (a) of P (H1). Prüft: a request ended after the run of the second
	 * piece was begun, stood in its piece and wrote one step: «Undo» aborts
	 * that run and takes every run of the click back, the written step as
	 * well; no new page stays live; sentence 14.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testUndoAbortsAnOpenRunOfTheClickAndTakesItBack(): void {
		self::new_pages( 3 );
		$before = self::live_now();
		$click  = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run = self::begin_piece( $k );
		self::keep_piece( 0, $k, array( 'run' => $run ) );
		foreach ( array( 'The check.', 'The first object written.' ) as $step ) {
			$next = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => $run ) ) );
			self::assertIsArray( $next, $step . ( is_wp_error( $next ) ? ' ' . $next->get_error_message() : '' ) );
			self::assertSame( 'done', $next['step']['state'], $step );
		}
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertContains( 'neu1', self::published(), 'The first piece is live.' );

		$said = self::undo_all( (string) $click['print'] );
		self::assertSame( array(), array_filter( $said, 'is_wp_error' ) );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertSame( array(), self::published(), 'Nothing of the click stays live.' );
		self::assertSame( array(), preg_grep( '/^neu/i', wp_list_pluck( get_posts( array( 'post_type' => 'page', 'post_status' => array( 'draft', 'pending', 'private', 'future' ), 'numberposts' => -1 ) ), 'post_title' ) ), 'Not even as a draft.' );
		foreach ( $before as $id => $as ) {
			self::assertSame( $as, self::as_is( $id ), (string) $id );
		}
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
		self::assertStringContainsString( 'Put live ' . wp_date( 'Y-m-d' ), self::card(), 'The time of a click undone before its end.' );
	}

	/**
	 * R5 (b) of P (H1). Prüft: a request ended after the run of the second
	 * piece was begun and stood in its piece, before a step: «Undo» aborts
	 * it without an error, takes the first piece back, says sentence 14.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testUndoOfARunWithoutAStepIsNoError(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run = self::begin_piece( $k );
		self::keep_piece( 0, $k, array( 'run' => $run ) );

		$said = self::undo_all( (string) $click['print'] );
		self::assertSame( array(), array_filter( $said, 'is_wp_error' ) );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertSame( array(), self::published() );
		$text = self::card();
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertStringNotContainsString( 'could not be undone', $text );
	}

	/**
	 * R5 (c) and (e) of P (H1). Prüft, with a parent and a page beside it
	 * new on staging and a child under the parent (two rounds): a request
	 * ends after round 1, before round 2 (between rounds); after the first
	 * step of «Undo» a step of «Put this state live» begins no round, no
	 * run and no fetching, the click stays undone; the Undo goes to its
	 * end: nothing of the click is live, no chain of round 2, sentence 14.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testAfterTheUndoBeganNoRoundBegins(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$b = self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'daneben', 'Daneben.' ), 'as' => 'daneben' ),
			)
		);
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
		$click = self::asked();
		self::assertSame( 3, $click['count']['n'] );
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		for ( $i = 0; $i < 20 && AB_MCP_Transfer_All::put_chains( (string) $click['id'] )[0]['open']; $i++ ) {
			self::assertSame( '', self::put() );
		}
		$click = self::click_now();
		self::assertSame( 'take', $click['phase'] );
		self::assertCount( 1, $click['rounds'], 'Round 1 ended, round 2 not begun.' );
		self::assertSame( array( 'daneben', 'eltern' ), self::published() );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 2, $runs );

		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		self::assertSame( 'undone', self::click_now()['phase'] );
		self::assertTrue( AB_MCP_Transfer_All::undo_said( self::click_now()['undo'] )['open'], 'The Undo goes on.' );
		$chains = count( self::chains() );
		$all    = self::runs();
		$fetch  = AB_MCP_Sync_Pickup::state();
		self::assertSame( '', self::put() );
		self::assertSame( 'undone', self::click_now()['phase'], '(e) no round after the Undo began.' );
		self::assertCount( 1, self::click_now()['rounds'] );
		self::assertSame( $chains, count( self::chains() ) );
		self::assertSame( $all, self::runs(), '(e) no run.' );
		self::assertSame( $fetch, AB_MCP_Sync_Pickup::state(), '(e) no fetching.' );

		self::undo_all( (string) $click['print'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ) );
		self::assertSame( array(), self::published() );
		self::assertCount( 1, AB_MCP_Transfer_All::put_chains( (string) $click['id'] ), 'No chain of round 2.' );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * R5 (f) and (g) of P (A1). Prüft, with four new pages: (f) a request
	 * ended after the second piece held begins, before its run was made: the
	 * next step begins it anew, once; (g) one ended after the run of the
	 * third piece was made, before it stood in the piece: the next step
	 * enters that run and goes on with it, no second run; the run of the
	 * fourth, made the same way, is gone on with in its row first and
	 * writes: the next step enters it as well. At the end each piece has one
	 * run, and «Undo» takes all four back, the one of the row as well; live
	 * as before the click.
	 * Sonst: red at f2095abd; the run of (g) stays outside the chain and its
	 * piece is refused or begun twice.
	 */
	public function testAPieceBegunWhenARequestEndedIsEnteredOrBegunAnew(): void {
		self::new_pages( 4 );
		$before = self::live_now();
		$click  = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$all = self::runs();

		// (f) begins, no run.
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		self::assertSame( '', self::put() );
		$run_f = (int) self::chains()[0]['goes'][ $k ]['run'];
		self::assertGreaterThan( 0, $run_f );
		self::assertSame( $all + 1, self::runs(), '(f) begun once.' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_f )['state'] );

		// (g) the run made, not in the piece; the next step enters it.
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run_g = self::begin_piece( $k );
		$all   = self::runs();
		self::assertSame( '', self::put() );
		self::assertSame( $run_g, (int) self::chains()[0]['goes'][ $k ]['run'], '(g) its run entered.' );
		self::assertSame( $all, self::runs(), '(g) no second run.' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_g )['state'] );

		// (g) the same, gone on with in its row first.
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run_r = self::begin_piece( $k );
		self::assertIsString( AB_MCP_Transfer::go_on( $run_r ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run_r )['state'] );
		$all = self::runs();
		self::put_live( (string) $click['print'], null, false );
		self::assertSame( $run_r, (int) self::chains()[0]['goes'][ $k ]['run'], '(g) the run of the row entered.' );
		self::assertSame( $all, self::runs() );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], self::chains()[0]['goes'] ) ) );
		self::assertCount( 4, self::published() );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 4, $runs );
		self::assertContains( $run_r, $runs );

		self::undo_all( (string) $click['print'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ) );
		self::assertSame( array(), self::published() );
		foreach ( $before as $id => $as ) {
			self::assertSame( $as, self::as_is( $id ), (string) $id );
		}
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * R5 (d) and (h) of P (A2). Prüft, with four new pages put live (four
	 * runs) and the first step of «Undo» (the youngest back): (h) a request
	 * ended after the way back of the next run held begins, before it was
	 * begun: the next step begins it anew; (h) one ended after it was begun,
	 * before it stood in the Undo: the next step enters it and goes on with
	 * it; (d) one ended with the way back of the last run open and in the
	 * Undo, and FRESH passed: a new click on «Undo» goes on with it and
	 * reads the rest anew. Each run has one way back, nothing of the click
	 * is live, sentence 14.
	 * Sonst: red at f2095abd (no Undo).
	 */
	public function testAWayBackBegunWhenARequestEndedGoesOnOnce(): void {
		self::new_pages( 4 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 4, $runs );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		$undo = self::click_now()['undo'];
		self::assertSame( array( 'back', '', '', '' ), array_column( $undo['runs'], 'is' ) );
		self::assertSame( $runs, array_map( 'intval', array_column( $undo['runs'], 'run' ) ), 'The youngest first.' );

		// (h) begins, no way back made: it begins anew.
		self::keep_click( array( 'undo' => array( 'runs' => array( 1 => array( 'begins' => time() ) ) ) ) );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		self::assertSame( 'back', self::click_now()['undo']['runs'][1]['is'] );

		// (h) the way back made, not in the Undo: entered and gone on with.
		$one = self::click_now()['undo']['runs'][2];
		self::keep_click( array( 'undo' => array( 'runs' => array( 2 => array( 'begins' => time() ) ) ) ) );
		$way = \AB_MCP_Transfer::begin_run_back( (int) $one['run'], (string) $one['state'], true, $one['steps'] ?? null );
		self::assertIsInt( $way, is_wp_error( $way ) ? $way->get_error_message() : '' );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		self::assertSame( $way, (int) self::click_now()['undo']['runs'][2]['way'] );
		self::assertSame( 'back', self::click_now()['undo']['runs'][2]['is'] );

		// (d) the way back of the last run open and in the Undo, FRESH passed.
		$one = self::click_now()['undo']['runs'][3];
		self::keep_click( array( 'undo' => array( 'runs' => array( 3 => array( 'begins' => time() ) ) ) ) );
		$way = \AB_MCP_Transfer::begin_run_back( (int) $one['run'], (string) $one['state'], true, $one['steps'] ?? null );
		self::assertIsInt( $way );
		self::keep_click(
			array(
				'moved' => time() - AB_MCP_Transfer_All::FRESH - 1,
				'undo'  => array(
					'moved' => time() - AB_MCP_Transfer_All::FRESH - 1,
					'runs'  => array( 3 => array( 'way' => $way ) ),
				),
			)
		);
		self::assertFalse( AB_MCP_Transfer_All::undo_said( self::click_now()['undo'] )['open'], 'It rests.' );
		self::assertStringContainsString( '· Undo', self::card(), 'The line offers Undo again.' );
		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ), 'No run twice.' );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * R6 of P (H1). Prüft, with a new image, a parent and its child new on
	 * staging (two rounds): the image goes live in round 1, then the copy
	 * changes it; in round 2 it does not go again, and the line says
	 * sentence 17; «Undo» brings the live site back to the state before the
	 * click: the pages in the trash, the image unused with the version of
	 * round 1, written once; sentence 25, not sentence 14.
	 * Sonst: red at f2095abd (no Undo); without the rule the image is
	 * written twice and its way back leaves the version of round 1.
	 */
	public function testAnObjectTheClickWroteIsNotWrittenTwice(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$image = self::upload_b( 'bild.jpg', 'image/jpeg', self::jpeg( 400, 300, array( 40, 120, 200 ) ), array( 'post_title' => 'Bild' ), 'Ein Bild' );
		$b     = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
		$click = self::asked();
		self::assertSame( 3, $click['count']['n'], (string) wp_json_encode( $click['goal'] ) );
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		for ( $i = 0; $i < 20 && AB_MCP_Transfer_All::put_chains( (string) $click['id'] )[0]['open']; $i++ ) {
			self::assertSame( '', self::put() );
		}
		$live = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Bild' ) );
		self::assertCount( 1, $live, 'The image went live in round 1.' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $image, 'post_title' => 'Bild geändert' ) ) ) );
		self::put_live( (string) $click['print'], null, false );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertGreaterThanOrEqual( 2, count( $click['rounds'] ) );
		self::assertSame( 'Bild', get_post( $live[0]->ID )->post_title, 'Not written twice.' );
		self::assertStringContainsString( self::waits( 1 ), self::card(), 'The image and the unclear pairs of every case (B7).' );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 3, $runs );

		self::undo_all( (string) $click['print'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ) );
		self::assertSame( array(), self::published() );
		self::assertSame( 'inherit', get_post( $live[0]->ID )->post_status, 'The new image stays.' );
		self::assertSame( 'Bild', get_post( $live[0]->ID )->post_title );
		self::assertSame( 0, (int) get_post( $live[0]->ID )->post_parent );
		$text = self::card();
		self::assertStringContainsString( '1 new image stays on the live site. Before you delete it under Media, check whether you still need it.', $text );
		self::assertStringNotContainsString( 'Undone. Your live site is as it was before.', $text );
	}

	/**
	 * «klick-saetze», Punkt 10. Prüft, a new PDF of the copy put live and
	 * taken back, alone and beside a new image: the sentence speaks of files
	 * as soon as one of those that stay is no image, and counts them once.
	 * Sonst: red at 83410229, a PDF reads «1 new image stays».
	 */
	#[TestWith( array( false, '1 new file stays on the live site. Before you delete it under Media, check whether you still need it.' ) )]
	#[TestWith( array( true, '2 new files stay on the live site. Before you delete them under Media, check whether you still need them.' ) )]
	public function testAFileThatStaysAfterUndoIsNoImage( bool $beside, string $says ): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		self::upload_b( 'plan.pdf', 'application/pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n", array( 'post_title' => 'Plan' ) );
		if ( $beside ) {
			self::upload_b( 'bild.jpg', 'image/jpeg', self::jpeg( 400, 300, array( 40, 120, 200 ) ), array( 'post_title' => 'Bild' ), 'Ein Bild' );
		}
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertCount( 1, get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'title' => 'Plan' ) ), (string) wp_json_encode( self::click_now() ) );
		self::undo_all( (string) $click['print'] );
		$text = self::card();
		self::assertStringContainsString( $says, $text );
		self::assertStringNotContainsString( 'new image', $text );
	}

	/* ----------------------------- after Codex at the end of P (19.12.2026) */

	/**
	 * A1 after Codex at the end of P. Prüft, with two new pages: a request
	 * ended after the second piece of round 1 held begins, before its run
	 * was made, and more than LOCK_TTL later the same person takes that page
	 * over by hand in its row: the next steps do not count the run of the
	 * row to the click, and «Undo» takes back only the run of the click; the
	 * page taken over by hand stays live, its run has no way back.
	 * Sonst: red at b20d9d40, the run of the row is entered in the piece and
	 * the Undo takes it back.
	 */
	public function testARunMadeLongAfterAPieceBeganIsNotTheClicks(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$k     = self::next_piece();
		$chain = self::chains()[0];
		self::keep_piece( 0, $k, array( 'begins' => time() - AB_MCP_Transfer_All::LOCK_TTL - 60 ) );
		$hand = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( (string) $chain['report_id'], (int) $chain['goes'][ $k ]['n'], (string) $chain['goes'][ $k ]['state'], true, $hand ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $hand )['state'] );
		self::put_live( (string) $click['print'], null, false );
		self::assertNotContains( $hand, self::click_runs( (string) $click['id'] ), 'The run of the row is not one of the click.' );

		self::undo_all( (string) $click['print'] );
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $hand ), 'The Undo leaves the run of the row.' );
		self::assertCount( 1, self::published(), 'The page taken over by hand stays live.' );
	}

	/**
	 * A2 after Codex at the end of P. Prüft, where this site keeps no write
	 * of the option of the clicks (pre_update_option gives the old value
	 * back) while the chains and the runs stay writable: «Yes, put live»
	 * makes no chain and no run and says that nothing was written, with its
	 * way; nothing is live, the question stands. After a click that went
	 * through, the first step of «Undo» likewise takes nothing back, and the
	 * click stays done.
	 * Sonst: red at b20d9d40, «Yes» goes on to round 1 and puts the page
	 * live while the option still says confirm.
	 */
	public function testNothingIsWrittenWhereTheClickCannotBeKept(): void {
		self::new_pages( 1 );
		$click  = self::asked();
		$runs   = self::runs();
		$hook   = 'pre_update_option_' . AB_MCP_Put_Live::OPTION;
		$refuse = static fn( $value, $old ) => $old;
		add_filter( $hook, $refuse, 10, 2 );
		try {
			$said = self::put( 'go', (string) $click['print'] );
		} finally {
			remove_filter( $hook, $refuse, 10 );
		}
		self::assertSame( array(), self::published(), 'Nothing live.' );
		self::assertSame( $runs, self::runs(), 'No run.' );
		self::assertSame( array(), AB_MCP_Transfer_All::put_chains( (string) $click['id'] ), 'No chain.' );
		self::assertSame( 'confirm', self::click_now()['phase'] );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_unkept', $said->get_error_code() );

		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( array( 'neu1' ), self::published() );
		add_filter( $hook, $refuse, 10, 2 );
		try {
			$said = AB_MCP_Put_Live::undo( (string) $click['print'], true );
		} finally {
			remove_filter( $hook, $refuse, 10 );
		}
		self::assertSame( array( 'neu1' ), self::published(), 'Nothing taken back.' );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_unkept', $said->get_error_code() );
	}

	/**
	 * A2 of the closed confirmation after Codex at the end of P. Prüft, with
	 * a click of two new pages done and its Undo after its first run: the
	 * way back of the second run begun when a request ended, before its way
	 * stood in the Undo; the next step of «Undo» finds it by begins, and
	 * where this site cannot keep that, the step goes not on with it: it
	 * says sentence 28, the way back stays as it was, the page stays live.
	 * Then «Undo» goes on with it once: each run one way back, nothing of
	 * the click live, sentence 14.
	 * Sonst: red at 3a0cbe96, the step goes on with the way back and takes
	 * the page back while the Undo is not kept.
	 */
	public function testAWayBackFoundByItsBeginIsNotGoneOnWithWhereTheUndoCannotBeKept(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 2, $runs );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		self::assertSame( array( 'back', '' ), array_column( self::click_now()['undo']['runs'], 'is' ) );
		$left = self::published();
		self::assertCount( 1, $left );

		$one = self::click_now()['undo']['runs'][1];
		self::keep_click( array( 'undo' => array( 'runs' => array( 1 => array( 'begins' => time() ) ) ) ) );
		$way = AB_MCP_Transfer::begin_run_back( (int) $one['run'], (string) $one['state'], true, $one['steps'] ?? null );
		self::assertIsInt( $way, is_wp_error( $way ) ? $way->get_error_message() : '' );
		$state  = (string) AB_MCP_Sync_Run::get( $way )['state'];
		$hook   = 'pre_update_option_' . AB_MCP_Put_Live::OPTION;
		$refuse = static fn( $value, $old ) => $old;
		add_filter( $hook, $refuse, 10, 2 );
		try {
			$said = AB_MCP_Put_Live::undo( (string) $click['print'], true );
		} finally {
			remove_filter( $hook, $refuse, 10 );
		}
		self::assertSame( $left, self::published(), 'Nothing taken back.' );
		self::assertSame( $state, (string) AB_MCP_Sync_Run::get( $way )['state'], 'The way back did not go on.' );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_unkept', $said->get_error_code() );

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( $way, (int) self::click_now()['undo']['runs'][1]['way'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ), 'No run twice.' );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * B2 and B6 after Codex at the end of P. Prüft, with a click of the
	 * person done and a click of another administrator done after it: the
	 * card of the person shows the line of her newest click with «Undo»,
	 * and her Undo takes it back; an «Undo» or «Cancel» of a page that
	 * showed another state says so with its way (B6) and changes nothing.
	 * Sonst: red at b20d9d40, the line is that of the other click and the
	 * person has no Undo.
	 */
	public function testAClickOfAnotherAdministratorLeavesThePersonHerUndo(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$mine = self::click_now();
		self::assertSame( 'done', $mine['phase'] );
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		$list = (array) get_option( AB_MCP_Put_Live::OPTION, array() );
		array_unshift(
			$list,
			array_replace(
				$mine,
				array(
					'id'    => 'b0b0b0b0b0b0b0b0',
					'user'  => (int) $mine['user'] + 1000,
					'print' => str_repeat( 'b', 64 ),
					'done'  => 7,
					'ended' => time() + 60,
					'moved' => time(),
				)
			)
		);
		update_option( AB_MCP_Put_Live::OPTION, $list, false );
		self::assertStringContainsString( '(1 change) · Undo', self::card() );

		foreach ( array(
			'undo'   => static fn() => AB_MCP_Put_Live::undo( str_repeat( 'b', 64 ), true ),
			'cancel' => static fn() => self::put( 'cancel', (string) $mine['print'] ),
		) as $case => $send ) {
			$said = $send();
			self::assertInstanceOf( \WP_Error::class, $said, $case );
			self::assertSame( 'ab_mcp_put_live_stale', $said->get_error_code(), $case );
			self::assertSame( array( 'neu1' ), self::published(), $case );
		}
		for ( $i = 0; $i < 5; $i++ ) {
			self::assertIsString( AB_MCP_Put_Live::undo( (string) $mine['print'], true ) );
		}
		self::assertSame( array(), self::published(), 'Her Undo took her click back.' );
	}

	/**
	 * B7 after Codex at the end of P. Prüft, with a new page and a page new
	 * on both sites with other contents (an unclear pair, pair differs) on
	 * the copy: the click puts the new page live, and its line counts the
	 * unclear pair in sentence 17 (with those of every case, UNCLEAR); it
	 * waits under «More settings».
	 * Sonst: red at b20d9d40, the line says nothing of the unclear pair.
	 */
	public function testSentenceSeventeenCountsAnUnclearPair(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		self::assertIsInt( wp_insert_post( wp_slash( self::args( 'page', 'kontakt', 'Schreiben Sie uns.' ) ), true ) );
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kontakt', 'Rufen Sie uns an.' ), 'as' => 'kontakt' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ),
			)
		);
		$click = self::asked();
		self::assertSame( 1, $click['count']['n'] );
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( array( 'neu' ), self::published() );
		self::assertSame( self::UNCLEAR + 1, (int) $click['stay'] - 1, 'The question says already that it stays, beside the site title.' );
		self::assertStringContainsString( self::waits(), self::card(), 'The unclear pair and those of every case.' );
	}

	/**
	 * B8 after Codex at the end of P. Prüft, with a new page and a new draft
	 * on the copy: the question says that one change becomes visible to the
	 * visitors and one goes to the live site unpublished; after «Yes» the
	 * draft is a draft on the live site as well.
	 * Sonst: red at b20d9d40, the question says that both become visible.
	 */
	public function testTheQuestionPromisesNoVisitorADraft(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ), 'as' => 'neu' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'entwurf', 'Entwurf.', array( 'post_status' => 'draft' ) ), 'as' => 'entwurf' ),
			)
		);
		$click = self::asked();
		self::assertSame( 2, $click['count']['n'] );
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors. 1 change goes to the live site but stays unpublished, as on the copy. Your visitors do not see it.', self::card() );
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( array( 'neu' ), self::published() );
		$draft = get_posts(
			array(
				'post_type'   => 'page',
				'name'        => 'entwurf',
				'post_status' => 'any',
			)
		);
		self::assertSame( 'draft', $draft[0]->post_status ?? null );
	}

	/**
	 * B4 after Codex at the end of P. Prüft: a request ended after round 1
	 * stood in the click, before its chain began; the next step does not end
	 * the click as done with nothing live, it fetches anew and puts both
	 * pages live in a round of its own.
	 * Sonst: red at b20d9d40, the next step ends the click with sentence 13
	 * and nothing is live.
	 */
	public function testARoundWhoseChainNeverBeganBeginsAnew(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::keep_click(
			array(
				'phase'  => 'take',
				'moved'  => time(),
				'rounds' => array(
					array(
						'report_id' => (string) $click['report_id'],
						'print'     => str_repeat( 'c', 64 ),
						'took'      => 0,
					),
				),
			)
		);
		self::put_live( (string) $click['print'], null, false );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::assertCount( 1, $click['rounds'], 'The round without its chain counts no more.' );
		self::assertStringContainsString( '(2 changes)', self::card() );
	}

	/**
	 * F1 of GitHub Codex on #206. Prüft, with a parent and its child new on
	 * staging (two rounds: the plan holds the child back while its parent
	 * is missing on the live site): a page published on the copy while
	 * round 1 goes on does not go live in round 2, which takes only what
	 * the question counted (the child); the click ends with sentence 13 and
	 * «(2 changes)», and the card counts the new page as not live yet
	 * (sentence 2), for the next click.
	 * Sonst: red at 4f606855, the new page goes live with the child.
	 */
	public function testALaterRoundTakesOnlyWhatTheQuestionCounted(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$b = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) ), 'as' => 'kind' ) ) );
		$click = self::asked();
		self::assertSame( array( 'n' => 2, 'm' => 0 ), $click['count'] );
		$meanwhile = static function (): void {
			self::assertCount( 1, self::click_now()['rounds'], 'Round 1 goes on.' );
			self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'daneben', 'Daneben.' ), 'as' => 'daneben' ) ) );
		};
		$said  = self::put_live( (string) $click['print'], $meanwhile );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertGreaterThanOrEqual( 2, count( $click['rounds'] ) );
		self::assertSame( array( 'eltern', 'kind' ), self::published(), 'The page published on the copy meanwhile is not live.' );
		self::assertSame( array(), get_posts( array( 'name' => 'daneben', 'post_type' => 'page', 'post_status' => 'any' ) ), 'Not even as a draft.' );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertStringContainsString( '(2 changes)', $text );
		self::assertStringContainsString( self::waits( 1 ), $text, 'The new page waits for the next click, counted.' );
	}

	/**
	 * F3 of GitHub Codex on #206. Prüft, with two new pages: a request ended
	 * while the run of the second piece was open (begun, in its piece, one
	 * step written), and the person comes back after FRESH: «Put this state
	 * live» goes on with that run of the click to its end, without stopping
	 * at the fetching (which refuses while a run is open); then the click
	 * fetches anew and ends with sentence 13, both pages live.
	 * Sonst: red at 4f606855, the click stops with the sentence of the
	 * fetching and its run stays open, with every further click as well.
	 */
	public function testAClickThatRestsEndsItsOwnOpenRunBeforeItFetches(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run = self::begin_piece( $k );
		self::keep_piece( 0, $k, array( 'run' => $run ) );
		$next = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => $run ) ) );
		self::assertIsArray( $next, is_wp_error( $next ) ? $next->get_error_message() : '' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		// The person comes back after FRESH: the click and its chain rest.
		$old = time() - AB_MCP_Transfer_All::FRESH - 60;
		self::keep_click( array( 'moved' => $old ) );
		$chains              = self::chains();
		$chains[0]['moved'] = $old;
		update_option( AB_MCP_Transfer_All::OPTION, $chains, false );

		for ( $i = 0; $i < 10 && 'open' === AB_MCP_Sync_Run::get( $run )['state']; $i++ ) {
			$said = self::put();
			$e    = self::click_now();
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
			self::assertEmpty( $e['stop'], 'The click does not stop at the fetching: ' . $e['held'] );
			self::assertEmpty( $e['fetch'], 'No fetching while its run is open.' );
		}
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'], 'The click ended its own run first.' );

		self::put_live( (string) $click['print'], null, false );
		$e = self::click_now();
		self::assertSame( 'done', $e['phase'], (string) wp_json_encode( array( $e['held'], $e['rounds'] ) ) );
		self::assertEmpty( $e['stop'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::assertNotSame( (string) $click['report_id'], (string) AB_MCP_Transfer::view()['entrance']['report']['report_id'], 'Then the click fetched anew.' );
		self::assertStringContainsString( '(2 changes)', self::card() );
	}

	/* ---------------------------------- after the local Codex on r3 (20.12.) */

	/**
	 * A parent and its child new on the copy (two rounds: the plan holds the
	 * child back while its parent is missing on the live site), the question
	 * with n 2; $meanwhile runs on the copy while round 1 goes on (the
	 * assistant works on). The answers of the click.
	 */
	private static function two_rounds( callable $meanwhile, array $kind = array(), ?array $listed = null ): array {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		$b  = self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'eltern', 'Eltern.' ), 'as' => 'eltern' ) ) );
		$b += self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'kind', 'Kind.', array( 'post_parent' => (int) $b['eltern'] ) + $kind ), 'as' => 'kind' ) ) );
		if ( null !== $listed ) {
			self::entrance( $listed );
		}
		$click = self::asked();
		self::assertSame( array( 'n' => 2, 'm' => 0 ), $click['count'] );
		$said  = self::put_live(
			(string) $click['print'],
			static function () use ( $meanwhile, $b ): void {
				self::assertCount( 1, self::click_now()['rounds'], 'Round 1 goes on.' );
				$meanwhile( $b );
			}
		);
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		return $said;
	}

	/**
	 * (1) of the local Codex on r3, the image. Prüft: the child the question
	 * counted gets a new featured image on the copy while round 1 goes on;
	 * its version is no longer the one of the question, so it does not go
	 * live in this click, nor the new image with it; it waits for the next
	 * click, counted on the card (sentence 2), and the click says sentence
	 * 13 (nothing it counted is open).
	 * Sonst: red at 4f0e1419, the child goes live in round 2 and brings the
	 * image the question did not count along.
	 */
	public function testAPieceWhoseImageTheCopyChangedWaitsForTheNextClick(): void {
		$said = self::two_rounds(
			static function ( array $b ): void {
				$image = self::upload_b( 'neubild.jpg', 'image/jpeg', self::jpeg( 300, 200, array( 200, 40, 40 ) ), array( 'post_title' => 'Neubild' ), 'Ein neues Bild' );
				self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['kind'], 'key' => '_thumbnail_id', 'value' => (string) $image ) ) );
			}
		);
		self::assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'title' => 'Neubild' ) ), 'The new image is not live.' );
		self::assertSame( array( 'eltern' ), self::published(), 'The child waits for the next click.' );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		self::assertStringContainsString( self::waits( 2 ), self::card(), 'The child and its image, counted.' );
	}

	/**
	 * (1) of the local Codex on r3, the status. Prüft: the child the question
	 * counted as a draft (it goes live unpublished, sentence 27) is published
	 * on the copy while round 1 goes on; it does not go live in this click,
	 * in no status, waits for the next click and is counted on the card.
	 * Sonst: red at 4f0e1419, the child goes live published in round 2.
	 */
	public function testAPieceTheCopyPublishedSinceWaitsForTheNextClick(): void {
		$said = self::two_rounds(
			static function ( array $b ): void {
				self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['kind'], 'post_status' => 'publish' ) ) ) );
			},
			array( 'post_status' => 'draft' )
		);
		self::assertSame( array( 'eltern' ), self::published() );
		self::assertSame( array(), get_posts( array( 'name' => 'kind', 'post_type' => 'page', 'post_status' => 'any' ) ), 'Not even as a draft.' );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		self::assertStringContainsString( self::waits( 1 ), self::card() );
	}

	/**
	 * (2) of the local Codex on r3, «13b». Prüft, with 21 conflicts (the 21st
	 * waits for round 2, past CHOSEN): while round 1 goes on, the live page
	 * of the 21st is set back to the version both sites had (the base of its
	 * pair), so the next report shows it as changed on the copy only; the
	 * copy does not replace that change of the live site after the question,
	 * and sentence 21 names it.
	 * Sonst: red at 4f0e1419, the round takes it as changed on the copy only
	 * and the copy replaces the live page.
	 */
	public function testAConflictSetBackOnTheLiveSiteBeforeItsRoundStays(): void {
		$both         = array_map( static fn( int $i ): string => sprintf( 'konflikt%02d', $i ), range( 1, 21 ) );
		list( $here ) = self::both_changed( $both );
		$click        = self::asked();
		self::assertSame( 21, $click['count']['m'] );
		$in    = AB_MCP_Transfer::view()['entrance'];
		$later = null;
		foreach ( $in['unpaired']['rows'] as $row ) {
			$name  = (string) ( $row['identity']['post_name'] ?? '' );
			$later = null === $later && ! empty( $row['decide']['later'] ) && in_array( $name, $both, true ) ? $name : $later;
		}
		self::assertIsString( $later, (string) wp_json_encode( $in['unpaired']['rows'] ) );
		$back = static function () use ( $here, $later ): void {
			self::assertSame( 'Hier anders: ' . $later . '.', get_post( $here[ $later ] )->post_content, 'Not yet written.' );
			wp_update_post( wp_slash( array( 'ID' => $here[ $later ], 'post_content' => 'Gleich.' ) ) );
		};
		self::put_live( (string) $click['print'], $back );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		clean_post_cache( $here[ $later ] );
		self::assertSame( 'Gleich.', get_post( $here[ $later ] )->post_content, 'The live page set back after the question stays.' );
		foreach ( array_diff( $both, array( $later ) ) as $name ) {
			self::assertSame( 'Kopie: ' . $name . '.', get_post( $here[ $name ] )->post_content, $name );
		}
		self::assertStringContainsString( 'Not replaced: ' . ucfirst( $later ) . '. It was changed on the live site after you confirmed.', self::card() );
	}

	/**
	 * (3) of the local Codex on r3. Prüft: while round 1 goes on, 50 new pages
	 * the question did not count come on the copy, before the child in the
	 * order of the report, so the first page of the next report holds only
	 * them and the child stands on page two; the click does not say sentence
	 * 13 while the child it counted is open there: it stops (sentence 16).
	 * Sonst: red at 4f0e1419, the click ends with sentence 13 although the
	 * child is not live.
	 */
	public function testTheClickSaysLiveOnlyWhenNothingItCountedIsOpenOnAnyPage(): void {
		$said = self::two_rounds(
			static function (): void {
				$steps = array();
				for ( $i = 1; $i <= 50; $i++ ) {
					$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', sprintf( 'a%02d', $i ), 'Davor.' ), 'as' => 'a' . $i );
				}
				self::b( $steps );
			}
		);
		$click = self::click_now();
		self::assertSame( array( 'eltern' ), self::published() );
		self::assertNotSame( 'Live. Your visitors see it now.', end( $said ), 'The child it counted is open on page two.' );
		self::assertNotEmpty( $click['stop'] );
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. To go on, click Put this state live. To take back what went live, click Undo.', self::card() );
	}

	/* ------------------------------- one piece stays, the rest goes live */

	/** Contents the report holds back: they name an image that is not on the copy. */
	private const HELD = '<!-- wp:image {"id":987654} --><figure class="wp-block-image"><img src="" alt="" class="wp-image-987654"/></figure><!-- /wp:image -->';

	/** The template that locks a page of B at the check before the first write: the live site has none of that name. */
	private static function lock_on_b( int ...$ids ): void {
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_meta', 'post' => $id, 'key' => '_wp_page_template', 'value' => 'eigene' ), $ids ) );
	}

	/**
	 * «klick-rest-geht-live», Teil 3. Prüft, with three new pages, one with a
	 * template the live site does not have (its run finds that) and one that
	 * names an image the copy does not have (the report holds it back): the plain one goes live, the
	 * click ends with sentence 13 and counts the two among those that did
	 * not go live, and the locked one was tried once more at the end, as the
	 * click may have brought the template, and no further; a click that goes
	 * on after it stopped tries it again; «Undo» takes back what went live and
	 * says nothing of the run that wrote nothing.
	 * Sonst: red at c0552d1b, «Stopped after …»; or each round tries the
	 * locked page again.
	 */
	public function testALockedPieceIsLeftOnceAndTheRestGoesLive(): void {
		$b = self::new_pages( 3 );
		self::lock_on_b( (int) $b['neu1'] );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['neu2'], 'post_content' => self::HELD ) ) ) );
		$click = self::asked();
		self::assertSame( array( 2, self::all_on_the_copy() ), array( $click['asks'], $click['asks'] + $click['stay'] ), 'The one the report holds back is none that goes.' );
		self::assertStringContainsString( '2 changes from the copy become visible to your visitors.', self::card() );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'neu3' ), self::published(), (string) wp_json_encode( $click ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'done', false, 1, 1 + self::UNCLEAR ), array( $click['phase'], $click['stop'], $click['done'], self::left_now() ), 'The locked one, beside what the question said stays.' );
		self::assertSame( array( 'post|' . $b['neu1'] => array( 'lock' => 'post:page_template', 'facts' => array() ) ), $click['refused'] );
		self::assertSame( 3, self::runs(), 'The locked one once, and once more at the end.' );

		// The live site has the template now: a click that goes on after it stopped tries the page again.
		$has = static fn( array $templates ): array => $templates + array( 'eigene' => 'Eigene' );
		add_filter( 'theme_page_templates', $has );
		self::keep_click( array( 'phase' => 'take', 'stop' => true ) );
		self::put();
		self::put_live( (string) $click['print'], null, false );
		self::assertSame( array( 'neu1', 'neu3' ), self::published(), (string) wp_json_encode( self::click_now() ) );
		self::undo_all( (string) $click['print'] );
		remove_filter( 'theme_page_templates', $has );
		self::assertSame( array(), self::published() );
		$text = self::card();
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertStringNotContainsString( 'can no longer be undone', $text );
	}

	/* --------------------------- «klick-nummern»: numbers in the fields of plugins */

	/**
	 * Both sites with the same old objects under the same numbers, as a copy
	 * has them, none of them ever paired but the last: a page with a password,
	 * a product of a shop, a page of a page builder, a page. Then the numbers
	 * of A run ahead, so that a number new on B is another object of A.
	 *
	 * @return array{image:int,category:int,new:int} On B: a new image, a category both sites have (by another number) and a new one.
	 */
	private static function numbers_apart(): array {
		self::pair();
		$old = array(
			5001 => self::args( 'page', 'geschuetzt', 'Alt.', array( 'post_password' => 'geheim' ) ),
			5002 => self::args( 'product', 'ware', 'Alt.' ),
			5003 => self::args( 'page', 'baukasten', 'Alt.', array( 'meta_input' => array( '_elementor_edit_mode' => 'builder', '_elementor_data' => '[]' ) ) ),
			5004 => self::args( 'page', 'gleich', 'Alt.' ),
		);
		$steps = array();
		foreach ( $old as $id => $args ) {
			self::assertSame( $id, wp_insert_post( wp_slash( $args + array( 'import_id' => $id ) ), true ) );
			$steps[] = array( 'op' => 'insert_post', 'args' => $args + array( 'import_id' => $id ), 'as' => 'p' . $id );
		}
		self::assertSame( array_keys( $old ), array_values( array_map( 'intval', self::b( $steps ) ) ) );
		// An image both sites have whose title differs: an unclear pair.
		self::upload_a( 'altbild.jpg', 'image/jpeg', self::jpeg( 20, 20, array( 5, 5, 5 ) ), array( 'import_id' => 5005, 'post_title' => 'Hier' ) );
		self::assertSame( 5005, self::upload_b( 'altbild.jpg', 'image/jpeg', self::jpeg( 20, 20, array( 5, 5, 5 ) ), array( 'import_id' => 5005, 'post_title' => 'Dort' ) ) );
		self::assertSame( '2026/10/altbild.jpg', get_post_meta( 5005, '_wp_attached_file', true ) );
		for ( $i = 1; $i <= 4; $i++ ) {
			self::upload_a( 'fremd' . $i . '.jpg', 'image/jpeg', self::jpeg( 30, 20, array( 200, 10 * $i, 10 ) ) );
			self::assertIsArray( wp_insert_term( 'Fremd ' . $i, 'category' ) );
		}
		self::assertIsArray( wp_insert_term( 'Rezepte', 'category' ) );
		AB_MCP_Transfer::load();
		$image    = self::upload_b( 'sozial.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 9, 90, 200 ) ) );
		$terms    = array_map( static fn( string $name ): array => array( 'op' => 'insert_term', 'name' => ucfirst( $name ), 'taxonomy' => 'category', 'as' => $name ), array( 'rezepte', 'neues' ) );
		list( 'rezepte' => $category, 'neues' => $new ) = array_map( 'intval', self::b( $terms ) );
		self::assertSame( 'attachment', get_post_type( $image ), 'Another image of A has the number.' );
		self::assertSame( array( 'fremd-1', 'fremd-2' ), array( get_term( $category, 'category' )->slug, get_term( $new, 'category' )->slug ), 'Other categories of A have the numbers.' );
		return compact( 'image', 'category', 'new' );
	}

	/** The post of A with this slug. */
	private static function post_a( string $slug ): int {
		$found = get_posts( array( 'name' => $slug, 'post_type' => array( 'post', 'page', 'attachment' ), 'post_status' => 'any', 'numberposts' => 2, 'fields' => 'ids' ) );
		self::assertCount( 1, $found, $slug );
		return (int) $found[0];
	}

	/**
	 * «klick-nummern», what counts. Prüft, with four new posts, where every
	 * new number of the copy is another object of the live site: the one of
	 * Rank Math has the image for social networks and the primary category
	 * of the copy there, by their numbers of the live site, and its score,
	 * though it is the number of the new image, as it was; the one whose
	 * plain fields hold numbers of old objects goes live as well, also of
	 * those that never have a pair; the one with the number of the new image
	 * in a field nobody knows stays, and nothing of it is there; the one
	 * whose primary category is new, which Free does not make, goes live
	 * without it, as without its category, and its row says so once. The
	 * same for the fields of an image: the known one names the right image,
	 * the image with a number in another stays.
	 * Sonst: red at 6186d7b2: the first names a foreign image and category,
	 * and the third goes live with a foreign number.
	 */
	public function testAFieldOfAPluginNamesTheRightObjectOnTheLiveSite(): void {
		list( 'image' => $image, 'category' => $category, 'new' => $new ) = self::numbers_apart();
		$b = self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'post', 'neu1', 'Mit Bild.', array( 'post_category' => array( $category ), 'meta_input' => array( 'rank_math_facebook_image_id' => (string) $image, 'rank_math_primary_category' => (string) $category, 'rank_math_seo_score' => (string) $image ) ) ), 'as' => 'neu1' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'post', 'neu2', 'Alte Zahlen.', array( 'meta_input' => array( 'rank_math_seo_score' => '5004', 'punkte' => '5001', 'preis' => '5002', 'ladezeit' => '5003', 'sterne' => '1', 'bild' => '5005', 'liste' => array( 5001, '5004,1' ) ) ) ), 'as' => 'neu2' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'post', 'neu3', 'Unbekannt.', array( 'meta_input' => array( 'galerie' => (string) $image ) ) ), 'as' => 'neu3' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'post', 'neu4', 'Neue Kategorie.', array( 'post_category' => array( $new ), 'meta_input' => array( 'rank_math_primary_category' => (string) $new ) ) ), 'as' => 'neu4' ),
			)
		);
		foreach ( array( 'zweitbild' => 'rank_math_twitter_image_id', 'drittbild' => 'verwandt' ) as $name => $key ) {
			$b[ $name ] = self::upload_b( $name . '.jpg', 'image/jpeg', self::jpeg( 30, 30, array( strlen( $key ), 1, 1 ) ) );
			self::b( array( array( 'op' => 'update_meta', 'post' => $b[ $name ], 'key' => $key, 'value' => (string) $image ) ) );
		}
		self::fetch();
		$text = self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( 'Stays as it is on the live site: Category. ', $text );
		self::assertStringNotContainsString( 'meta:', $text );
		$click = self::asked();
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'neu1', 'neu2', 'neu4' ), self::published(), (string) wp_json_encode( $click ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ), (string) wp_json_encode( $click ) );
		$here = self::post_a( 'neu1' );
		self::assertSame( array( (string) self::post_a( 'sozial' ) ), get_post_meta( $here, 'rank_math_facebook_image_id' ) );
		self::assertNotSame( $image, self::post_a( 'sozial' ) );
		self::assertSame( array( (string) get_term_by( 'slug', 'rezepte', 'category' )->term_id ), get_post_meta( $here, 'rank_math_primary_category' ) );
		self::assertSame( array( (string) $image ), get_post_meta( $here, 'rank_math_seo_score' ) );
		self::assertSame( array( 5001, '5004,1' ), get_post_meta( self::post_a( 'neu2' ), 'liste', true ) );
		self::assertSame( array(), get_post_meta( self::post_a( 'neu4' ), 'rank_math_primary_category' ) );
		self::assertSame( array( (string) self::post_a( 'sozial' ) ), get_post_meta( self::post_a( 'zweitbild' ), 'rank_math_twitter_image_id' ) );
		self::assertSame( array( 'attachment|' . $b['drittbild'] => '*:possible_reference', 'post|' . $b['neu3'] => '*:possible_reference' ), array_map( static fn( $why ) => $why['lock'], $click['refused'] ) );
	}

	/**
	 * «klick-nummern», what must not go. Prüft, each in a new page of its own
	 * with a number of the copy that is another object of the live site, or
	 * none: in a field nobody knows the number of a new page that goes live in
	 * the same click, of one with a password, of a product, of a category
	 * (the page with that number is the same on both sites), of an image that
	 * is made only after the page, in a list, in JSON and packed; in an image
	 * field the number of a page and one of nothing, and a list. All of them
	 * stay with their lock, the page they name goes live.
	 * Sonst: a field of the live site names a foreign object.
	 */
	public function testANumberOfAnotherObjectStaysOnTheCopy(): void {
		list( 'image' => $image, 'new' => $new ) = self::numbers_apart();
		$b = self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'daneben', 'Neu.' ), 'as' => 'daneben' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'verschlossen', 'Neu.', array( 'post_password' => 'geheim' ) ), 'as' => 'kennwort' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'product', 'neue-ware', 'Neu.' ), 'as' => 'ware' ),
			)
		);
		$unknown = array(
			'neu1' => (string) $b['daneben'],
			'neu2' => (string) $b['kennwort'],
			'neu3' => (string) $b['ware'],
			'neu4' => (string) $new,
			'neu5' => '5004, ' . $image,
			'neu6' => '{"bild":{"id":' . $image . '}}',
			'neu7' => array( 'bild' => array( 'id' => $image ) ),
		);
		$known   = array(
			'neu8'  => '5004',
			'neu9'  => '987654',
			'neu10' => $image . ',5004',
		);
		$steps   = array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu11', 'Neu.' ), 'as' => 'neu11' ) );
		foreach ( $unknown + $known as $name => $value ) {
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', $name, 'Neu.', array( 'meta_input' => array( isset( $known[ $name ] ) ? 'rank_math_twitter_image_id' : 'feld' => $value ) ) ), 'as' => $name );
		}
		$b += self::b( $steps );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['neu11'], 'key' => 'feld', 'value' => (string) self::upload_b( 'spaeter.jpg', 'image/jpeg', self::jpeg( 44, 40, array( 90, 9, 200 ) ) ) ) ) );
		self::fetch();
		$click = self::asked();
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'daneben' ), self::published(), (string) wp_json_encode( $click ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ), (string) wp_json_encode( $click ) );
		$locks = array();
		foreach ( $click['refused'] as $key => $why ) {
			$locks[ array_search( (int) substr( $key, 5 ), array_map( 'intval', $b ), true ) ] = array( $why['lock'], $why['facts']['space'] ?? null );
		}
		$expected = array_fill_keys( array_merge( array_keys( $unknown ), array( 'neu11' ) ), array( '*:possible_reference', 'post' ) );
		$expected['neu4'][1] = 'term';
		$expected += array_fill_keys( array( 'neu8', 'neu9' ), array( 'post:field_unmapped', 'post' ) );
		ksort( $locks );
		ksort( $expected );
		self::assertSame( $expected, $locks, 'neu10 is locked in the report: another spelling of the number.' );
	}

	/**
	 * «klick-nummern», what a number does not hold back. Prüft, with pages on
	 * both sites and new objects of the copy: the changed text of a page goes
	 * live, though an image field holds a number that is nothing on both
	 * sites, the number of an image the copy deleted since, or a field nobody
	 * knows the number a new image has on the copy, as long as both sites
	 * hold the same there; a new image goes live though its width is the
	 * number of a new page; a new page without what Rank Math noted of its
	 * images there. A changed image for social networks is the right one
	 * live, and «Undo» gives the number of before back. A page that is there
	 * already and stays says which field, and why.
	 * Sonst: an ordinary page stays for a harmless number; or «Undo» leaves
	 * the number of the click.
	 */
	public function testAHarmlessNumberHoldsNothingBackAndUndoGivesTheOldOneBack(): void {
		list( 'image' => $image ) = self::numbers_apart();
		$jpeg  = self::jpeg( 50, 40, array( 1, 99, 1 ) );
		$old   = array( self::upload_a( 'alt.jpg', 'image/jpeg', $jpeg ), self::upload_b( 'alt.jpg', 'image/jpeg', $jpeg ) );
		$gone  = array( self::upload_a( 'weg.jpg', 'image/jpeg', $jpeg ), self::upload_b( 'weg.jpg', 'image/jpeg', $jpeg ) );
		$metas = array(
			'nichts'  => array( array( 'rank_math_facebook_image_id' => '987654' ), array( 'rank_math_facebook_image_id' => '987654' ) ),
			'weg'     => array( array( 'rank_math_facebook_image_id' => (string) $gone[0] ), array( 'rank_math_facebook_image_id' => (string) $gone[1] ) ),
			'zahl'    => array( array( 'wert' => (string) $image ), array( 'wert' => (string) $image ) ),
			'wechsel' => array( array( 'rank_math_facebook_image_id' => (string) $old[0] ), array( 'rank_math_facebook_image_id' => (string) $old[1] ) ),
			'steht'   => array( array(), array() ),
		);
		$here  = array();
		$there = array();
		foreach ( $metas as $name => $of ) {
			$here[ $name ]  = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.', array( 'meta_input' => $of[0] ) ) ), true );
			$there[ $name ] = self::on_b( self::args( 'page', $name, 'Gleich.', array( 'meta_input' => $of[1] ) ) );
		}
		self::fetch();
		$steps = array( array( 'op' => 'delete_post', 'post' => $gone[1], 'as' => 'gone' ) );
		foreach ( $there as $name => $id ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => 'Neu: ' . $name . '.' ) );
		}
		$steps[] = array( 'op' => 'update_meta', 'post' => $there['wechsel'], 'key' => 'rank_math_facebook_image_id', 'value' => (string) $image );
		$steps[] = array( 'op' => 'update_meta', 'post' => $there['steht'], 'key' => 'galerie', 'value' => (string) $image );
		$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu1', 'Neu.', array( 'import_id' => 61 ) ), 'as' => 'neu1' );
		$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu2', 'Neu.', array( 'meta_input' => array( 'rank_math_og_content_image' => array( 'check' => md5( 'Neu.' ), 'images' => array( $image ) ) ) ) ), 'as' => 'neu2' );
		self::assertSame( 61, (int) self::b( $steps )['neu1'] );
		self::upload_b( 'breit.jpg', 'image/jpeg', self::jpeg( 61, 40, array( 90, 9, 200 ) ) );
		self::fetch();
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		$texts = static fn(): array => array_map( static fn( int $id ): string => get_post( $id )->post_content, $here );
		self::assertSame( array( 'nichts' => 'Neu: nichts.', 'weg' => 'Neu: weg.', 'zahl' => 'Neu: zahl.', 'wechsel' => 'Neu: wechsel.', 'steht' => 'Gleich.' ), $texts(), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::assertSame( 61, wp_get_attachment_metadata( self::post_a( 'breit' ) )['width'] );
		self::assertSame( array(), get_post_meta( self::post_a( 'neu2' ), 'rank_math_og_content_image' ), 'The live site notes its own.' );
		self::assertSame( array( '987654', (string) $gone[0], (string) self::post_a( 'sozial' ) ), array_map( static fn( string $name ): string => get_post_meta( $here[ $name ], 'rank_math_facebook_image_id', true ), array( 'nichts', 'weg', 'wechsel' ) ) );
		self::assertSame( array( 'post|' . $there['steht'] => array( 'lock' => '*:possible_reference', 'facts' => array( 'field' => 'galerie', 'space' => 'post' ) ) ), $click['refused'] );
		self::assertStringContainsString( '"Steht" was not changed on the live site. Its field "galerie" could point to the wrong image or page there, so everything stayed as it is. Please make this change directly on the live site.', self::text( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array_fill_keys( array_keys( $here ), 'Gleich.' ), $texts() );
		self::assertSame( array( (string) $old[0] ), get_post_meta( $here['wechsel'], 'rank_math_facebook_image_id' ) );
	}

	/**
	 * «klick-nummern», an image the live site deleted since. Prüft, with two
	 * images both sites had under the same number, paired, one of them deleted
	 * on the live site: a new page whose field nobody knows holds the number
	 * of the deleted one, alone, in a list or packed, stays; the one with the
	 * number of the other goes live. The same with a page in the trash of the
	 * live site; and with one that has another number there and was deleted on
	 * the copy, so that its inventory does not hold it: its pair still says it.
	 * Sonst: red at 264c047f: the pair of the deleted image says it is the
	 * same, and the field names an image that is not there; red at 685ff841:
	 * the numbers of the two pages go live.
	 */
	public function testANumberOfAnImageTheLiveSiteDeletedStaysOnTheCopy(): void {
		self::pair();
		foreach ( array( 5101 => 'bleibt', 5102 => 'geht' ) as $id => $name ) {
			$jpeg = self::jpeg( 30, 20, array( $id % 200, 9, 9 ) );
			self::assertSame( array( $id, $id ), array( self::upload_a( $name . '.jpg', 'image/jpeg', $jpeg, array( 'import_id' => $id ) ), self::upload_b( $name . '.jpg', 'image/jpeg', $jpeg, array( 'import_id' => $id ) ) ) );
		}
		foreach ( array( 'papierkorb' => array( 5103, 5103 ), 'andere' => array( 5204, 5104 ) ) as $name => list( $here, $there ) ) {
			self::assertSame( $here, wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.', array( 'import_id' => $here ) ) ), true ) );
			self::assertSame( $there, self::on_b( self::args( 'page', $name, 'Gleich.', array( 'import_id' => $there ) ) ) );
		}
		AB_MCP_Transfer::load();
		self::fetch();
		self::assertInstanceOf( \WP_Post::class, wp_delete_attachment( 5102, true ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( 5103 ) );
		$steps = array( array( 'op' => 'delete_post', 'post' => 5104, 'as' => 'gone' ) );
		foreach ( array( 'neu1' => '5101', 'neu2' => '5102', 'neu3' => '5101,5102', 'neu4' => array( 5102 ), 'neu5' => '5103', 'neu6' => '5104' ) as $name => $value ) {
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', $name, 'Neu.', array( 'meta_input' => array( 'galerie' => $value ) ) ), 'as' => $name );
		}
		$b = self::b( $steps );
		self::fetch();
		$pairs = array( \AB_MCP_Sync_Pairs::find_staging( \AB_MCP_Sync_Anchor::active()['source_id'], 'attachment', '5102' ) );
		self::assertSame( array( 'active', '5102' ), array( $pairs[0]['state'] ?? null, $pairs[0]['live_ref'] ?? null ), (string) wp_json_encode( $pairs ) );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'neu1' ), self::published(), (string) wp_json_encode( $click['refused'] ) );
		foreach ( array( 'neu2', 'neu3', 'neu4', 'neu5', 'neu6' ) as $name ) {
			self::assertSame( array( 'lock' => '*:possible_reference', 'facts' => array( 'field' => 'galerie', 'space' => 'post' ) ), $click['refused'][ 'post|' . $b[ $name ] ] ?? null, $name );
		}
	}

	/**
	 * «klick-nummern», a copy with many images. Prüft, with more images than
	 * one package of the inventory holds, so that no kind reads as complete:
	 * a page with a number that is nothing there goes live, the one with the
	 * number of the last of the new images stays. The second package was
	 * ordered twice, as a part of it did not arrive: the series is whole.
	 * Sonst: on every larger website each page with a number stays; or a
	 * number of a later package is not looked for.
	 */
	public function testOnACopyWithManyImagesOnlyANumberOfOneOfThemHoldsBack(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::b( array( array( 'op' => 'bulk_attachments', 'count' => \AB_MCP_Sync_Export::OBJECTS + 50 ) ) );
		$last  = (int) max( array_map( 'intval', array_column( \AB_MCP_IT_Sites::rows( 'b', 'posts', array( 'post_type' => 'attachment' ) ), 'ID' ) ) );
		$steps = array();
		foreach ( array( 'neu1' => '987654', 'neu2' => (string) $last ) as $name => $value ) {
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', $name, 'Neu.', array( 'meta_input' => array( 'preis' => $value ) ) ), 'as' => $name );
		}
		$b = self::b( $steps );
		$orders = array_map( static fn( array $order ): array => array( $order['data']['purpose'] ?? null, $order['data']['package_id'] ?? null ), array_slice( self::fetch( 2 )->orders, 0, 3 ) );
		self::assertSame( array( 'inventory', 'inventory', 'inventory' ), array_column( $orders, 0 ), (string) wp_json_encode( $orders ) );
		self::assertCount( 3, array_unique( array_column( $orders, 1 ) ), 'Made anew, under another id.' );
		self::assertSame( array( $orders[0][1], $orders[2][1] ), array_slice( get_option( AB_MCP_Sync_Pickup::OPTION )['packages'], 0, 2 ) );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'neu1' ), self::published(), (string) wp_json_encode( $click['refused'] ) );
		self::assertSame( '*:possible_reference', $click['refused'][ 'post|' . $b['neu2'] ]['lock'] ?? null );
	}

	/* --------------------- «klick-pruefung-unklar»: live, but not checked */

	/** The sentence at the end of a click whose check could not run. */
	private const UNCHECKED = 'The automatic check afterwards could not run on this site. Please open your site once and see that everything looks right. If something is wrong, click Undo to take back what went live.';

	/** The cause of a click that stopped at a new fatal error in the log. */
	private const FATAL = 'Your live site reported a critical error while the changes were going live. Open it and check that it works. The error may have nothing to do with these changes.';

	/** The sentence at its end where more came after it went on. */
	private const FATALS = 'Your live site reported more critical errors while the changes were going live. Open it and check that it works. If it does not, click Undo to take back what went live.';

	/** What the live site answers itself while $fn runs: $answer for each address of it, null to ask it. */
	private static function answering( callable $answer, callable $fn ) {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ':' . (string) wp_parse_url( home_url(), PHP_URL_PORT );
		$http = static fn( $pre, $args, $url ) => str_contains( (string) $url, '//' . $host . '/' ) ? ( $answer( (string) $url ) ?? $pre ) : $pre;
		add_filter( 'pre_http_request', $http, 10, 3 );
		try {
			return $fn();
		} finally {
			remove_filter( 'pre_http_request', $http, 10 );
			if ( is_file( WP_CONTENT_DIR . '/debug.log' ) ) {
				unlink( WP_CONTENT_DIR . '/debug.log' );
			}
		}
	}

	/** A line of the error log of the live site, as PHP writes it. */
	private static function logs( string $line ): void {
		file_put_contents( WP_CONTENT_DIR . '/debug.log', '[' . gmdate( 'd-M-Y H:i:s' ) . ' UTC] ' . $line . "\n", FILE_APPEND );
	}

	/** An entrance that lists a unit of its own and writes nothing of it, so that the rounds go its way. */
	private static function with_an_entrance( bool $yes ): void {
		if ( $yes ) {
			self::entrance( self::listing( array( 'theme|eins' ) ) );
		}
	}

	/**
	 * Prüft, with three new pages, with and without an entrance: a live site
	 * that cannot call itself, and one whose log gains an ordinary line with
	 * each request, get all three with one click; the first is told so once,
	 * under «Live. …», the second is not, as its check did run.
	 * Sonst: red at 616f6e32, «Stopped after 1 of 3 changes» after each piece,
	 * without a cause, and none of them counted.
	 */
	#[TestWith( array( 'blocked', false ) )]
	#[TestWith( array( 'blocked', true ) )]
	#[TestWith( array( 'a line', false ) )]
	#[TestWith( array( 'a line', true ) )]
	public function testWhatCannotBeCheckedDoesNotStopTheClick( string $what, bool $entrance ): void {
		self::new_pages( 3 );
		self::with_an_entrance( $entrance );
		$said = self::answering(
			static function () use ( $what ) {
				if ( 'blocked' === $what ) {
					return new \WP_Error( 'http_request_failed', 'Connection refused' );
				}
				self::logs( 'PHP Deprecated:  An old call in /srv/plugin.php on line 3' );
				return null;
			},
			static fn(): array => self::put_live( (string) self::asked()['print'] )
		);
		$click = self::click_now();
		self::assertSame( array( 'neu1', 'neu2', 'neu3' ), self::published(), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'done', false, 3 ), array( $click['phase'], $click['stop'], $click['done'] ) );
		self::assertSame( 'Live. Your visitors see it now.' . ( 'blocked' === $what ? "\n" . self::UNCHECKED : '' ), end( $said ) );
		$line = static fn( string $text ): string => '<p class="ab-direct__status ab-ready__said">' . $text . '</p>';
		self::assertStringStartsWith( $line( 'Live. Your visitors see it now.' ) . ( 'blocked' === $what ? $line( self::UNCHECKED ) : '' ) . '<form', AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view(), end( $said ) ) );
		foreach ( self::click_runs( (string) $click['id'] ) as $run ) {
			self::assertSame( 'closed_findings', AB_MCP_Sync_Run::get( $run )['state'], 'The run itself says what it found.' );
		}
	}

	/** An answer of the live site with a status, as WordPress gives it. */
	private static function answered( int $code ): array {
		return array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/** What the row of each piece of the runs of the click says, the oldest first. */
	private static function rows_say( string $id ): array {
		return array_reverse( array_map( static fn( int $run ): string => AB_MCP_Transfer::result( AB_MCP_Sync_Run::get( $run ) )['state'], self::click_runs( $id ) ) );
	}

	/** What the live site does while two pages go live, and whether the click stops after the first of them. */
	public static function checks(): array {
		$sample = static fn( string $url ): bool => ! str_contains( $url, 'wp_scrape_key' ) && untrailingslashit( $url ) !== untrailingslashit( home_url() );
		$live   = static fn(): bool => array() !== self::published();
		$public = static fn( string $url ): bool => ! str_contains( $url, '/wp-admin/' );
		$pages  = static fn( string $url ): bool => $public( $url ) && ! str_contains( $url, 'rest_route' ) && ! str_contains( $url, '/wp-json/' );
		$log    = WP_CONTENT_DIR . '/debug.log';
		return array(
			'503 for visitors before'         => array( static fn( string $url ) => $pages( $url ) ? self::answered( 503 ) : null, false ),
			'503 of the REST address as well' => array( static fn( string $url ) => $public( $url ) ? self::answered( 503 ) : null, false ),
			'503 of the dashboard after it'   => array( static fn( string $url ) => $public( $url ) || ( $live() && str_contains( $url, '/wp-admin/index.php' ) ) ? self::answered( 503 ) : null, true ),
			'503 only after the first write'  => array( static fn() => $live() ? self::answered( 503 ) : null, true ),
			'500 where it was 503 before'     => array( static fn() => self::answered( $live() ? 500 : 503 ), true ),
			'404 of the page'                 => array( static fn( string $url ) => $sample( $url ) ? self::answered( 404 ) : null, true ),
			'429 of the page'                 => array( static fn( string $url ) => $sample( $url ) ? self::answered( 429 ) : null, false ),
			'500 of one target of the probe'  => array( static fn( string $url ) => str_contains( $url, 'admin-post.php' ) ? self::answered( 500 ) : null, true ),
			'a log emptied'                   => array(
				static function () use ( $live, $log ) {
					// Smaller than its mark, with an old fatal error that may be from before.
					$live() ? file_put_contents( $log, "[01-Nov-2026 10:00:00 UTC] PHP Fatal error:  old\n" ) : file_put_contents( $log, str_repeat( "[01-Nov-2026 10:00:00 UTC] PHP Notice:  x\n", 9 ) );
					return null;
				},
				false,
			),
			'a log past what is read of it'   => array(
				static function () use ( $live, $log ) {
					if ( $live() ) {
						$file = fopen( $log, 'cb' );
						ftruncate( $file, 20 * 1048576 * count( self::published() ) );
						fclose( $file );
					}
					return null;
				},
				false,
			),
		);
	}

	/**
	 * Prüft, with two new pages: what only could not be checked lets the
	 * click go on to its end, and it says so once; an answer from 500 on, a
	 * 503 visitors did not get before or of the dashboard, and the page itself
	 * not found stop it after the first. The row of each piece says what the click counts.
	 * Sonst: a damaged live site gets the next pages as well, or a maintenance
	 * mode stops the click at every one.
	 */
	#[DataProvider( 'checks' )]
	public function testOnlyADamageStopsTheClick( callable $answer, bool $stops ): void {
		self::new_pages( 2 );
		if ( str_contains( (string) $this->dataName(), 'emptied' ) ) {
			// There at the mark of the first run already.
			file_put_contents( WP_CONTENT_DIR . '/debug.log', str_repeat( "[01-Nov-2026 10:00:00 UTC] PHP Notice:  x\n", 9 ) );
		}
		$said  = self::answering( $answer, static fn(): array => self::put_live( (string) self::asked()['print'] ) );
		$click = self::click_now();
		$found = array_map( static fn( int $run ) => array_column( AB_MCP_Sync_Run::steps( $run ), 'result', 'op' )['verify'] ?? null, self::click_runs( (string) $click['id'] ) );
		self::assertSame( $stops ? array( 'neu1' ) : array( 'neu1', 'neu2' ), self::published(), (string) wp_json_encode( $found ) );
		self::assertSame( array( $stops ? 'take' : 'done', $stops, '' ), array( $click['phase'], $click['stop'], $click['held'] ), (string) wp_json_encode( $found ) );
		self::assertSame( $stops ? '' : "Live. Your visitors see it now.\n" . self::UNCHECKED, end( $said ), (string) wp_json_encode( $found ) );
		self::assertSame( $stops ? array( 'closed' ) : array( 'done', 'done' ), self::rows_say( (string) $click['id'] ) );
	}

	/**
	 * Prüft, with three new pages: the front page is asked once for the runs
	 * of one round, each keeps what a visitor got, and the next click asks anew.
	 * Sonst: up to five seconds more for each page, or a maintenance mode of
	 * the click before excuses a damage of this one.
	 */
	public function testWhatAVisitorGetsIsAskedOnceForTheRunsOfAClick(): void {
		self::new_pages( 3 );
		$status = 503;
		$asked  = 0;
		$kept   = static fn(): array => array_map( static fn( int $run ) => array_column( AB_MCP_Sync_Run::steps( $run ), 'result', 'op' )['check']['visitor_status'], self::click_runs( (string) self::click_now()['id'] ) );
		self::answering(
			static function ( string $url ) use ( &$asked, &$status ) {
				$asked += home_url( '/' ) === $url ? 1 : 0;
				return home_url( '/' ) === $url ? self::answered( $status ) : null;
			},
			static function () use ( &$asked, &$status, $kept ): void {
				self::put_live( (string) self::asked()['print'] );
				self::assertSame( array( 1, array( 503, 503, 503 ) ), array( $asked, $kept() ) );
				$status = 200;
				self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu4', 'Neu 4.' ), 'as' => 'neu4' ) ) );
				self::put_live( (string) self::asked()['print'] );
				self::assertSame( array( 2, array( 200 ) ), array( $asked, $kept() ) );
			}
		);
	}

	/**
	 * Prüft, with two new pages, the first changed on the live site as it is
	 * published, or between that and the check: the click stops, also where
	 * the site cannot call itself, so that the rest of the check says nothing.
	 * Changed before that, it stays a draft and the click goes on
	 * (PutLiveNewPostTest).
	 * Sonst: what is not live as planned counts as only not checked.
	 */
	#[TestWith( array( 'step' ) )]
	#[TestWith( array( 'hash' ) )]
	public function testAPageThatIsNotAsWrittenStopsTheClick( string $key ): void {
		self::new_pages( 2 );
		$change = static function ( $id ) use ( $key ): void {
			$run = AB_MCP_Sync_Run::open_run();
			if ( 'hash' === $key && ( ! is_array( $run ) || 'done' !== array_column( AB_MCP_Sync_Run::steps( (int) $run['run_id'] ), 'state', 'op' )['write'] ) ) {
				return;
			}
			if ( 'publish' !== $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT post_status FROM {$GLOBALS['wpdb']->posts} WHERE ID = %d", (int) $id ) ) ) { // phpcs:ignore WordPress.DB
				return;
			}
			$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_content' => 'Anders.' ), array( 'ID' => (int) $id ) ); // phpcs:ignore WordPress.DB
		};
		add_action( 'clean_post_cache', $change );
		try {
			self::answering( static fn() => new \WP_Error( 'http_request_failed', '' ), static fn(): array => self::put_live( (string) self::asked()['print'] ) );
		} finally {
			remove_action( 'clean_post_cache', $change );
		}
		$click = self::click_now();
		self::assertSame( array( true, '', array( 'neu1' ) ), array( $click['stop'], $click['held'], self::published() ) );
		$found = array_column( array_column( AB_MCP_Sync_Run::steps( self::click_runs( (string) $click['id'] )[0] ), 'result', 'op' )['verify']['findings'], 'class', 'key' );
		self::assertSame( array( 'wrong', 'unchecked' ), array( $found[ $key ] ?? null, $found['probe'] ?? null ), (string) wp_json_encode( $found ) );
		self::assertSame( array( 'closed' ), self::rows_say( (string) $click['id'] ) );
	}

	/**
	 * Prüft, with three new pages, with and without an entrance: a new fatal
	 * error in the log after the first stops the click with that cause; it
	 * goes on with the next click and stops for that no more, also where the
	 * third brings another, which the card says at the end; every page
	 * counts, the row of the first says so once the click went on, and nothing
	 * of what the line says stands in the runs or the click.
	 * Sonst: a crash passes without a word, or each one stops the click again,
	 * or a page that is live stays «stopped before its end».
	 */
	#[TestWith( array( false, false ) )]
	#[TestWith( array( true, false ) )]
	#[TestWith( array( true, true ) )]
	public function testANewFatalErrorStopsTheClickOnce( bool $more, bool $entrance ): void {
		self::new_pages( 3 );
		self::with_an_entrance( $entrance );
		$at   = array( 1 );
		$http = static function () use ( &$at ) {
			if ( in_array( count( self::published() ), $at, true ) ) {
				$at = array_diff( $at, array( count( self::published() ) ) );
				self::logs( 'PHP Fatal error:  Uncaught Error: geheim in /srv/plugin.php:3' );
			}
			return null;
		};
		self::answering(
			$http,
			static function () use ( &$at, $more ): void {
				self::put_live( (string) self::asked()['print'] );
				$click = self::click_now();
				self::assertSame( array( 'take', true, self::FATAL ), array( $click['phase'], $click['stop'], $click['held'] ) );
				self::assertSame( array( 'neu1' ), self::published() );
				$card = self::card();
				self::assertMatchesRegularExpression( '/Stopped after 1 of [34] changes\. ' . preg_quote( self::FATAL, '/' ) . ' To go on, click Put this state live\. To take back what went live, click Undo\./', $card );
				self::assertSame( array( 'closed' ), self::rows_say( (string) $click['id'] ) );

				$at   = $more ? array( 3 ) : array();
				$said = array( self::put() );
				$said   = array_merge( $said, self::put_live( (string) $click['print'], null, false ) );
				$click  = self::click_now();
				$states = array_map( static fn( int $run ): string => AB_MCP_Sync_Run::get( $run )['state'], self::click_runs( (string) $click['id'] ) );
				self::assertSame( array( 'neu1', 'neu2', 'neu3' ), self::published(), (string) wp_json_encode( $click ) );
				self::assertSame( array( 'done', false, '', 3 ), array( $click['phase'], $click['stop'], $click['held'], $click['done'] ) );
				self::assertSame( 'Live. Your visitors see it now.' . ( $more ? "\n" . self::FATALS : '' ), end( $said ) );
				self::assertSame( $more ? 'closed_findings' : 'closed_done', $states[0] );
				self::assertSame( array( 'done', 'done', 'done' ), self::rows_say( (string) $click['id'] ) );
				self::assertStringContainsString( '(3 changes)', self::card() );
				$kept = wp_json_encode( array( $click, self::chains(), array_map( array( AB_MCP_Sync_Run::class, 'steps' ), self::click_runs( (string) $click['id'] ) ) ) );
				self::assertStringNotContainsString( 'geheim', (string) $kept );
			}
		);
	}

	/**
	 * Prüft: a page after which the click stopped for a new fatal error counts
	 * as taken over once the click goes on, on the card and in its row: with
	 * no page after it, and with one at whose damage the click stops again.
	 * Sonst: the row of a page that is live says «stopped before its end».
	 */
	#[TestWith( array( 1 ) )]
	#[TestWith( array( 3 ) )]
	public function testAPageTheClickWentOnFromCountsAsTakenOver( int $pages ): void {
		self::new_pages( $pages );
		$logged = false;
		self::answering(
			static function () use ( &$logged ) {
				if ( ! $logged && 1 === count( self::published() ) ) {
					$logged = true;
					self::logs( 'PHP Fatal error:  Uncaught Error: geheim in /srv/plugin.php:3' );
				}
				return 2 === count( self::published() ) ? self::answered( 500 ) : null;
			},
			static function () use ( $pages ): void {
				self::put_live( (string) self::asked()['print'] );
				$click = self::click_now();
				self::assertSame( array( true, self::FATAL, array( 'closed' ) ), array( $click['stop'], $click['held'], self::rows_say( (string) $click['id'] ) ) );
				self::put();
				self::put_live( (string) $click['print'], null, false );
				$click = self::click_now();
				self::assertSame( 1 === $pages ? array( false, 'done', 1 ) : array( true, 'take', 0 ), array( $click['stop'], $click['phase'], $click['done'] ), (string) wp_json_encode( $click ) );
				self::assertSame( 1 === $pages ? array( 'done' ) : array( 'done', 'closed' ), self::rows_say( (string) $click['id'] ) );
			}
		);
	}

	/** The steps of the page until the first page is live (an entrance is asked before the chain). */
	private static function put_until_published(): void {
		for ( $i = 0; $i < 20 && array() === self::published(); $i++ ) {
			self::put();
		}
		self::assertSame( array( 'neu1' ), self::published() );
	}

	/** Puts live with a new fatal error in the log at each number of pages published in $at. */
	private static function with_fatals( array $at, callable $fn ): void {
		self::answering(
			static function () use ( &$at ) {
				$now = count( self::published() );
				if ( in_array( $now, $at, true ) ) {
					$at = array_diff( $at, array( $now ) );
					self::logs( 'PHP Fatal error:  Allowed memory size exhausted' );
				}
				return null;
			},
			$fn
		);
	}

	/**
	 * Prüft, with three new pages, two of them by runs of an entrance that
	 * asks AB_MCP_Transfer_Held::done() for each: the first run finds a new
	 * fatal error, and the click stops with that cause, not with the sentence
	 * of the entrance; it goes on, the second finds one as well and counts
	 * as done for the entrance too, and the card says so at the end.
	 * Sonst: with Pro each such run stops the click, or the first passes.
	 */
	public function testAFatalErrorInARunOfTheEntranceStopsTheClickOnce(): void {
		self::new_pages( 3 );
		self::with_an_entrance( true );
		$slugs                              = array( 'neu1', 'neu2' );
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( &$slugs ) {
			if ( array() === $slugs ) {
				return 'skip';
			}
			$in    = self::entrance_now();
			$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, (string) array_shift( $slugs ) ) ];
			$run   = (int) AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true )['run_id'];
			self::assertTrue( $keep( $run ) );
			AB_MCP_Transfer::go_on( $run );
			return \AB_MCP_Transfer_Held::done( AB_MCP_Sync_Run::get( $run ) ) ? 'wrote' : new \WP_Error( 'not_done', 'The entrance stopped.' );
		};
		self::with_fatals(
			array( 1, 2 ),
			static function (): void {
				self::put_live( (string) self::asked()['print'] );
				$click = self::click_now();
				self::assertSame( array( true, self::FATAL, array( 'neu1' ) ), array( $click['stop'], $click['held'], self::published() ) );
				self::put();
				$said  = self::put_live( (string) $click['print'], null, false );
				$click = self::click_now();
				self::assertSame( array( 'done', false, 3, array( 'neu1', 'neu2', 'neu3' ) ), array( $click['phase'], $click['stop'], $click['done'], self::published() ), (string) wp_json_encode( $click ) );
				self::assertSame( "Live. Your visitors see it now.\n" . self::FATALS, end( $said ) );
			}
		);
	}

	/**
	 * Prüft, with three new pages: the run of the second, begun by the click
	 * before its request ended, goes to its end in its row under «Takeover»
	 * and finds a new fatal error there; the next step of the click stops
	 * with that cause before it writes or fetches more, also where the click
	 * had stopped and the person lets it go on, with and without an entrance.
	 * Sonst: the first crash of the click passes, as another request read it.
	 */
	#[TestWith( array( false, false ) )]
	#[TestWith( array( true, false ) )]
	#[TestWith( array( true, true ) )]
	public function testAFatalErrorFoundInAnotherTabStopsTheClickToo( bool $stopped, bool $entrance ): void {
		self::new_pages( 3 );
		self::with_an_entrance( $entrance );
		self::with_fatals(
			array( 2 ),
			static function () use ( $stopped ): void {
				$click = self::asked();
				self::put( 'go', (string) $click['print'] );
				self::put_until_published();
				$k = self::next_piece();
				self::keep_piece( 0, $k, array( 'begins' => time() ) );
				$run = self::begin_piece( $k );
				self::keep_piece( 0, $k, array( 'run' => $run ) );
				self::assertIsString( AB_MCP_Transfer::go_on( $run ) );
				if ( $stopped ) {
					self::keep_click( array( 'stop' => true ) );
				}
				self::assertSame( '', self::put() );
				$click = self::click_now();
				self::assertSame( array( true, self::FATAL, $run, array( 'neu1', 'neu2' ) ), array( $click['stop'], $click['held'], $click['fatal'], self::published() ) );
				self::assertSame( array( false, 1 ), array( $click['fetch'], (int) ( $click['pro']['round'] ?? 1 ) ), 'Nothing more begun.' );
				self::put();
				self::put_live( (string) $click['print'], null, false );
				$click = self::click_now();
				self::assertSame( array( 'done', 3, false ), array( $click['phase'], $click['done'], $click['fatals'] ) );
			}
		);
	}

	/**
	 * F1 of the Behebung: what the click itself lifts. Prüft, with two pages
	 * on both sites, the copy gives the address of the one to the other: the
	 * page that gets it comes first and finds it taken, the other goes live
	 * and frees it, and the same click takes the first one then.
	 * Sonst: red at 2c0415e2, the click ends with 1 of 2, and no page of the
	 * live site has the address any more.
	 */
	public function testAnAddressTheClickItselfFreesIsTakenInTheSameClick(): void {
		self::pair();
		$here = array();
		$b    = array();
		foreach ( array( 'alt', 'kontakt' ) as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.' ) ), true );
			$b[ $name ]    = self::on_b( self::args( 'page', $name, 'Gleich.' ) );
		}
		AB_MCP_Transfer::load();
		self::fetch();
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['kontakt'], 'post_name' => 'kontakt-alt' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['alt'], 'post_name' => 'kontakt' ) ),
			)
		);
		$click = self::asked();
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'kontakt', 'kontakt-alt' ), array( get_post( $here['alt'] )->post_name, get_post( $here['kontakt'] )->post_name ), (string) wp_json_encode( $click ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		self::assertSame( array( 2, self::UNCLEAR, array(), 3 ), array( $click['done'], self::left_now(), $click['refused'], self::runs() ) );
	}

	/**
	 * The same with an entrance. Prüft: a page whose template comes with the
	 * part content of the first round, after its run found it missing, goes
	 * live in the same click.
	 * Sonst: it stays until the person clicks again, and nothing says so.
	 */
	public function testATemplateThatComesInTheClickLetsItsPageGo(): void {
		$b = self::new_pages( 2 );
		self::lock_on_b( (int) $b['neu1'] );
		self::entrance( self::listing( array( 'option|blogdescription' ) ) );
		$has                                    = static fn( array $templates ): array => $templates + array( 'eigene' => 'Eigene' );
		PutLiveTestEntrance::$parts['content'] = static function () use ( $has ): string {
			add_filter( 'theme_page_templates', $has );
			return 'skip';
		};
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		remove_filter( 'theme_page_templates', $has );
		self::assertSame( array( 'neu1', 'neu2' ), self::published(), (string) wp_json_encode( self::click_now() ) );
		self::assertSame( array( 'done', false ), array( self::click_now()['phase'], self::click_now()['stop'] ) );
	}

	/**
	 * The round of that second try is none too many. Prüft, with a new page
	 * and one below it with a template the live site does not have, which
	 * goes in the second round at the earliest: the click ends with
	 * sentence 13, with an entrance as well.
	 * Sonst: the guard against a loop ends it with «Stopped after 1 of 2».
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testTheSecondTryOfAClickIsNoRoundTooMany( bool $entrance ): void {
		self::pair();
		AB_MCP_Transfer::load();
		$over = self::on_b( self::args( 'page', 'oben', 'Neu.' ) );
		self::on_b( self::args( 'page', 'unten', 'Neu.', array( 'post_parent' => $over, 'meta_input' => array( '_wp_page_template' => 'eigene' ) ) ) );
		if ( $entrance ) {
			self::entrance( self::listing( array( 'option|blogdescription' ) ) );
		}
		$click = self::asked();
		self::assertSame( 2, $click['count']['n'] );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'Live. Your visitors see it now.', false, 1 ), array( end( $said ), $click['stop'], $click['done'] ), (string) wp_json_encode( $click ) );
		self::assertSame( 3, self::runs(), 'The upper one, and the lower one twice.' );
	}

	/** A file of the uploads of B past what a package carries. */
	private static function grow_on_b( string $name ): void {
		$file = fopen( self::uploads_root( 'b' ) . '/2026/10/' . $name, 'r+' );
		ftruncate( $file, 49 * 1048576 );
		fclose( $file );
	}

	/**
	 * F2 of the Behebung: a file that does not come along. Prüft, with a new
	 * image of 49 MiB on the copy, more than a package carries, a page that
	 * names it and a plain page: the question says that one goes and the two
	 * do not; the plain one goes live and the click ends with sentence 13.
	 * Sonst: red at 2c0415e2, «Stopped after …. To go on, click Put this
	 * state live», after every click.
	 */
	public function testAFileThatDoesNotComeAlongDoesNotStopTheClick(): void {
		$b     = self::new_pages( 2 );
		$image = self::upload_b( 'gross.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 9, 90, 200 ) ) );
		self::grow_on_b( 'gross.jpg' );
		$url = \AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/gross.jpg';
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['neu1'], 'post_content' => '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . $url . '" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->' ) ) ) );
		$click = self::asked();
		self::assertSame( array( 1, self::all_on_the_copy() ), array( $click['asks'], $click['asks'] + $click['stay'] ) );
		$text = self::card();
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors. New on your live site: page “', $text );
		self::assertStringNotContainsString( 'image “', $text );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'neu2' ), self::published(), (string) wp_json_encode( $click ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( false, 1, self::UNCLEAR ), array( $click['stop'], $click['done'], self::left_now() ), 'Nothing beside what the question said stays.' );
	}

	/**
	 * The same where nothing else is there. Prüft: a click whose only page is
	 * locked ends without «Live.» and offers no Undo; the reason its row then
	 * has keeps the next click from nothing: with the template there it goes.
	 * Sonst: it says the visitors see it now, or the page stays for ever.
	 */
	public function testAClickThatTookNothingDoesNotSayLive(): void {
		$b = self::new_pages( 1 );
		self::lock_on_b( (int) $b['neu1'] );
		$click = self::asked();
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array(), self::published() );
		self::assertSame( array( 'done', false, 0 ), array( $click['phase'], $click['stop'], $click['done'] ) );
		self::assertStringStartsWith( 'Nothing changed for your visitors. ' . self::waits( 1 ), end( $said ) );
		self::assertSame( 1, self::runs(), 'It wrote nothing, so nothing it did can have lifted the lock.' );
		self::assertStringNotContainsString( 'Your visitors see it now', self::card() );
		self::assertFalse( \AB_MCP_Put_Live::shown( null )['click']['undo']['can'] ?? false );

		// The live site has the template now: the next click takes the page.
		$has = static fn( array $templates ): array => $templates + array( 'eigene' => 'Eigene' );
		add_filter( 'theme_page_templates', $has );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		remove_filter( 'theme_page_templates', $has );
		self::assertSame( array( 'neu1' ), self::published(), (string) wp_json_encode( self::click_now() ) );
	}

	/**
	 * «klick-rest-geht-live», the reason after a new fetching. Prüft, with a
	 * new page whose address an image of the live site has: after the click,
	 * whose own fetching made a new report, its row says which address is not
	 * free, without a button; so it does after a fetching of the person and
	 * while the question of the next click stands; once the copy changed the
	 * page, the row has its button again. Once the address is free it says
	 * no longer that it is not, and has its button; where that does not
	 * read, it says the general sentence. The next click tries it again
	 * though the copy is the same: with the address free it goes live.
	 * Where the list shows another page of the rows, «Stayed on the copy»
	 * says that reason as well (red at 0e913910: nothing names it).
	 * Sonst: after the next fetching the row offers «Take over», which is
	 * refused again; or the reason stands over a page that is another.
	 */
	public function testWhatTheClickLeftSaysWhyUntilTheCopyChangesIt(): void {
		$b = self::new_pages( 2 );
		$image = self::upload_a( 'bild.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 9, 90, 200 ) ), array( 'post_name' => 'neu1' ) );
		$row   = static function (): string {
			$view = AB_MCP_Transfer::view();
			self::assertSame( 1, preg_match( '/data-entry="' . self::n_of( $view['entrance'], 'neu1' ) . '">(.*?)<\/li>/s', AB_MCP_Transfer_View::html( $view ), $row ) );
			return self::text( $row[1] );
		};
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( array( 'neu2' ), self::published(), (string) wp_json_encode( self::click_now() ) );
		$says = 'Neu1 Page · new "Neu1" is not on the live site yet. Its address "neu1" is not free there, perhaps because an image or something in the trash already has it. Please give it another address on the copy, then click Put this state live again.';
		self::assertSame( $says, $row() );
		// As with more than 50 left, where its row stands on another page of the list.
		$view = AB_MCP_Transfer::view( array( 'pieces_after' => self::n_of( AB_MCP_Transfer::view()['entrance'], 'neu1' ) ) );
		self::assertSame( array( array(), 'row' ), array( $view['entrance']['pieces'], $view['put']['stays'][ 'post|' . $b['neu1'] ]['why'] ?? null ) );
		self::assertStringContainsString( str_replace( 'Neu1 Page · new ', '', $says ) . ' page “Neu1”', self::text( AB_MCP_Transfer_View::html( $view ) ) );
		self::fetch();
		self::assertSame( $says, $row() );
		$click = self::asked();
		self::assertSame( $says, $row() );
		self::put( 'cancel', (string) $click['print'] );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['neu1'], 'post_content' => 'Anders.' ) ) ) );
		self::fetch();
		self::assertStringEndsWith( ' Put live', $row() );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( $says, $row() );
		$unread = static fn( $sql ) => false !== strpos( (string) $sql, "post_status = 'trash' AND ID !=" ) ? 'SELECT ab_it_unread' : $sql;
		$quiet  = $GLOBALS['wpdb']->suppress_errors( true );
		add_filter( 'query', $unread );
		$there = $row();
		remove_filter( 'query', $unread );
		$GLOBALS['wpdb']->suppress_errors( $quiet );
		self::assertStringStartsWith( 'Neu1 Page · new This page does not go live with the click, because it contains something', $there );
		wp_delete_attachment( $image, true );
		self::assertStringEndsWith( ' Put live', $row() );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published(), (string) wp_json_encode( self::click_now() ) );
	}

	/**
	 * «klick-rest-geht-live», Teil 3, e and B5. Prüft, with 20 conflicts and
	 * 50 new pages whose author the live site does not have, which the plan
	 * finds for the conflicts and the run for the pages, before one more of
	 * each: both go live, as no piece that cannot go takes a place among the
	 * first 20 conflicts or the first 50 pages, neither for the contents the
	 * fetching brings nor for the choice.
	 * Sonst: red at c0552d1b, «Stopped after 0 of 72 changes», after every
	 * click; without a page that goes first, the click ends before it
	 * fetched the 21st conflict.
	 */
	#[TestWith( array( 50 ) )]
	#[TestWith( array( 0 ) )]
	public function testWhatCannotGoHidesNothingBehindIt( int $pages ): void {
		$locked = array_map( static fn( int $i ): string => sprintf( 'a%02d', $i ), range( 1, 20 ) );
		list( $here, $b ) = self::both_changed(
			array_merge( $locked, array( 'zz-beide' ) ),
			0 === $pages ? null : static function () use ( $pages ): array {
				$steps = array();
				for ( $i = 1; $i <= $pages; $i++ ) {
					$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', sprintf( 'n%02d', $i ), 'Neu.', array( 'post_author' => 987654 ) ), 'as' => 'n' . $i );
				}
				$steps[] = array( 'op' => 'insert_post', 'args' => self::args( 'page', 'zz-neu', 'Neu.' ), 'as' => 'zz-neu' );
				return self::b( $steps );
			}
		);
		self::b( array_map( static fn( string $name ): array => array( 'op' => 'raw_post', 'post' => (int) $b[ $name ], 'set' => array( 'post_author' => 987654 ) ), $locked ) );
		$click = self::asked();
		$new   = 0 === $pages ? 0 : $pages + 1;
		self::assertSame( array( 21 + $new, 1, 1 + $new ), array( $click['count']['n'], $click['count']['m'], $click['asks'] ), 'No conflict its plan refuses goes; what only a run finds does as far as the question knows.' );
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'Kopie: zz-beide.', get_post( $here['zz-beide'] )->post_content, (string) wp_json_encode( array( $click['stop'], $click['held'], $click['rounds'] ) ) );
		self::assertSame( $new > 0, get_page_by_path( 'zz-neu', OBJECT, 'page' ) instanceof \WP_Post );
		self::assertSame( 'Hier anders: a01.', get_post( $here['a01'] )->post_content );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		self::assertSame( array( 1 + (int) ( $new > 0 ), $pages + self::UNCLEAR ), array( $click['done'], self::left_now() ), 'Beside what the question said stays.' );
		self::assertSame( 1 + $new, self::runs(), 'Each locked page once, no conflict its plan refused.' );
	}

	/**
	 * «klick-rest-geht-live», Teil 4, a, in the click. Prüft, with an image
	 * cropped on the copy whose new file the live site holds as another one,
	 * a page that names it in its contents and a plain page: the image and
	 * its page stay, the plain page goes live, the click ends with sentence
	 * 13; the live page names no file that is not there.
	 * The same where the image stays as a person changed it on the live site
	 * after the question ($hand), and where the new file is past the limit of
	 * a package and does not come along ($big; F2 of the Behebung), also with
	 * an image the live site changed too ($both): the question promises
	 * neither, and the list names both, but such an image, whose row under
	 * «On both sites» says why.
	 * Sonst: the page goes live with an empty place for its image, or the
	 * click stops; red at 7bfa68bb, the question says that the image of the
	 * copy replaces that of the live site, and the list leaves the page out.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	#[TestWith( array( false, true ) )]
	#[TestWith( array( false, true, true ) )]
	public function testAPageWhoseImageStaysIsLeftAndTheRestGoesLive( bool $hand, bool $big = false, bool $both = false ): void {
		$jpeg = self::jpeg( 400, 300, array( 40, 120, 200 ) );
		self::pair();
		$image = self::upload_a( 'fest.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Fest' ), 'Ein Fest' );
		$there = self::upload_b( 'fest.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Fest' ), 'Ein Fest' );
		$here  = array();
		$b     = array();
		foreach ( array( 'mit-bild', 'schlicht' ) as $name ) {
			$here[ $name ] = wp_insert_post( wp_slash( self::args( 'page', $name, 'Gleich.' ) ), true );
			$b[ $name ]    = self::on_b( self::args( 'page', $name, 'Gleich.' ) );
		}
		AB_MCP_Transfer::load();
		self::fetch();
		$url = \AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/fest-e1700000000.jpg';
		self::b(
			array(
				array( 'op' => 'edit_image', 'post' => $there, 'suffix' => '1700000000', 'image' => array( 'w' => 200, 'h' => 300, 'rgb' => array( 30, 30, 120 ) ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['mit-bild'], 'post_content' => '<!-- wp:image {"id":' . $there . '} --><figure class="wp-block-image"><img src="' . $url . '" alt="" class="wp-image-' . $there . '"/></figure><!-- /wp:image -->' ) ),
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['schlicht'], 'post_content' => 'Schlicht neu.' ) ),
			)
		);
		if ( $big ) {
			self::grow_on_b( 'fest-e1700000000.jpg' );
		} elseif ( ! $hand ) {
			file_put_contents( self::uploads_root( 'a' ) . '/2026/10/fest-e1700000000.jpg', self::jpeg( 90, 90, array( 1, 2, 3 ) ) );
		}
		if ( $both ) {
			wp_update_post( wp_slash( array( 'ID' => $image, 'post_title' => 'Hier anders' ) ) );
		}
		$click = self::asked();
		self::assertSame( array( $big ? 1 : 3, 0 ), array( $click['asks'], $click['count']['m'] ), 'A file that did not come along is known before the click.' );
		$list = static fn(): array => array_merge( array(), ...array_values( ( new \ReflectionMethod( PutLiveCopyTest::class, 'stayed' ) )->invoke( null ) ) );
		if ( $big ) {
			$stay = array_merge( array( 'page “Mit-bild”' ), $both ? array() : array( 'image “Fest”' ) );
			$rows = static fn(): array => array_keys( ( new \ReflectionMethod( PutLiveCopyTest::class, 'in_rows' ) )->invoke( null ) );
			self::assertEqualsCanonicalizing( $stay, array_values( preg_grep( '/Mit-bild|Fest|Hier anders/', $list() ) ), 'At the question.' );
			self::assertCount( (int) $both, $rows(), 'Its row says why.' );
		}
		if ( $hand ) {
			wp_update_post( wp_slash( array( 'ID' => $image, 'post_title' => 'Von Hand' ) ) );
		}
		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( array( 'Gleich.', 'Schlicht neu.' ), array( get_post( $here['mit-bild'] )->post_content, get_post( $here['schlicht'] )->post_content ), (string) wp_json_encode( $click ) );
		self::assertSame( 'fest.jpg', basename( (string) get_attached_file( $image ) ) );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( 1, ( $big ? 0 : 2 ) + self::UNCLEAR, $hand ? array( 'Von Hand' ) : array() ), array( $click['done'], self::left_now(), $click['named'] ) );
		self::assertSame( $hand || $big ? array() : array( 'attachment|' . $there ), array_keys( $click['refused'] ) );
		if ( $big ) {
			self::assertCount( count( $stay ), preg_grep( '/Mit-bild|Fest|Hier anders/', $list() ), 'After the click.' );
			self::assertCount( (int) $both, $rows(), 'After the click, its row.' );
		}
	}

	/* ----------------------------------------- what goes with a piece (its image) */

	/** Two posts, each with its featured image, the same on both sites and paired; then all four changed on the copy: the ids of A by name. */
	private static function posts_with_their_images(): array {
		self::pair();
		$here  = array();
		$steps = array();
		foreach ( array( 1, 2 ) as $i ) {
			$jpeg                    = self::jpeg( 400, 300, array( 40 * $i, 120, 200 ) );
			$here[ 'bild' . $i ]     = self::upload_a( 'bild' . $i . '.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Bild ' . $i ), 'Ein Bild' );
			$there                   = self::upload_b( 'bild' . $i . '.jpg', 'image/jpeg', $jpeg, array( 'post_title' => 'Bild ' . $i ), 'Ein Bild' );
			$here[ 'beitrag' . $i ] = wp_insert_post( wp_slash( self::args( 'post', 'beitrag' . $i, 'Gleich.', array( 'meta_input' => array( '_thumbnail_id' => $here[ 'bild' . $i ] ) ) ) ), true );
			self::assertIsInt( $here[ 'beitrag' . $i ] );
			$post    = self::on_b( self::args( 'post', 'beitrag' . $i, 'Gleich.', array( 'meta_input' => array( '_thumbnail_id' => $there ) ) ) );
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => $post, 'post_content' => 'Kopie: beitrag' . $i . '.' ) );
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_title' => 'Kopie: Bild ' . $i ) );
		}
		AB_MCP_Transfer::load();
		self::fetch();
		self::b( $steps );
		return $here;
	}

	/**
	 * What goes with a piece is bound as the piece is. Prüft, with two posts
	 * and their featured images on both sites, all changed on the copy: an
	 * image is changed on the live site after the question, before «Yes», or
	 * after it, before its turn in the round; it stays as it is there, the
	 * other three go live, and sentence 21 names it.
	 * Sonst: the image of the copy replaces what was changed on the live site.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testTheImageOfAPostChangedOnTheLiveSiteAfterTheQuestionStays( bool $yes ): void {
		$here  = self::posts_with_their_images();
		$click = self::asked();
		self::assertSame( array( 'n' => 4, 'm' => 0 ), $click['count'], (string) wp_json_encode( $click['goal'] ) );
		$hand   = 0;
		$change = static function () use ( $here, &$hand ): void {
			// The image the round has not written yet.
			$hand = 'Bild 1' === get_post( $here['bild1'] )->post_title ? 1 : 2;
			self::assertSame( 'Bild ' . $hand, get_post( $here[ 'bild' . $hand ] )->post_title, 'Not yet written.' );
			wp_update_post( wp_slash( array( 'ID' => $here[ 'bild' . $hand ], 'post_title' => 'Bild von Hand' ) ) );
		};
		if ( ! $yes ) {
			$change();
		}
		self::put_live( (string) $click['print'], $yes ? $change : null );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		$want = array(
			'bild1'    => 'Kopie: Bild 1',
			'bild2'    => 'Kopie: Bild 2',
			'beitrag1' => 'Kopie: beitrag1.',
			'beitrag2' => 'Kopie: beitrag2.',
		);
		foreach ( array( 'bild' . $hand => 'Bild von Hand' ) + $want as $name => $text ) {
			$post = get_post( $here[ $name ] );
			self::assertSame( $text, 'attachment' === $post->post_type ? $post->post_title : $post->post_content, $name );
		}
		self::assertStringContainsString( 'Not replaced: Bild von Hand. It was changed on the live site after you confirmed.', self::card() );
	}

	/* ------------------------------- a conflict the question did not count */

	/** «Put this state live» clicked, one step of the fetching a request, until the report is made; $between; then on until the question stands: the click. */
	private static function asked_after( callable $between ): array {
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		for ( $i = 0; $i < 60 && 'objects' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ); $i++ ) {
			self::assertSame( '', self::put() );
		}
		self::assertSame( 'objects', AB_MCP_Sync_Pickup::state()['stage'], 'The report is made, its contents still come.' );
		self::assertSame( 'check', self::click_now()['phase'] );
		AB_MCP_Sync_Pickup::$clock = null;
		$between();
		return self::asked();
	}

	/**
	 * B2 of the round on the click in Free. Prüft, with two pages changed on
	 * the copy only: a person changes one on the live site after the report
	 * was made and before the question, so the question counts no conflict (m
	 * 0, no word of the live site) while it binds the new version there; the
	 * report of round 2 shows the page as changed on both sites. It is not
	 * replaced, and sentence 21 names it; the other goes live. A new click
	 * then asks with the warning, and after «Yes» the copy replaces it.
	 * Sonst: red at 9d023e60, the copy replaces the live page in round 2, and
	 * no question warned of it.
	 */
	public function testAConflictTheQuestionDidNotCountIsNotReplaced(): void {
		list( $here ) = self::both_changed( array(), null, array( 'erste', 'zweite' ) );
		$click        = self::asked_after(
			static function () use ( $here ): void {
				wp_update_post( wp_slash( array( 'ID' => $here['zweite'], 'post_content' => 'Von Hand.' ) ) );
			}
		);
		self::assertSame( array( 'n' => 2, 'm' => 0 ), $click['count'] );
		self::assertStringNotContainsString( 'also changed on the live site', self::card() );
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertSame( 'Von Hand.', get_post( $here['zweite'] )->post_content, 'Its live version stays.' );
		self::assertSame( 'Kopie: erste.', get_post( $here['erste'] )->post_content );
		self::assertStringContainsString( 'Not replaced: Zweite. It was changed on the live site after you confirmed. To replace it too, click Put this state live again.', self::card() );
		self::assertStringContainsString( self::waits( 1 ), self::card(), 'It is still only on the copy.' );

		$click = self::asked();
		self::assertSame( array( 'n' => 1, 'm' => 1 ), $click['count'] );
		self::assertMatchesRegularExpression( '/Also changed on the live site: page “[^”]+”\. The version from the copy replaces them there\./u', self::card() );
		self::put_live( (string) $click['print'] );
		self::assertSame( 'Kopie: zweite.', get_post( $here['zweite'] )->post_content, 'The question warned of it.' );
	}

	/* -------------------------- no run writes whose number the site did not keep */

	/** What $fn answers while this site keeps no write of the option of the chains $refused says yes to (the pieces of its newest chain). */
	private static function chains_refused( callable $refused, callable $fn ) {
		$hook   = 'pre_update_option_' . AB_MCP_Transfer_All::OPTION;
		$refuse = static fn( $value, $old ) => $refused( (array) ( $value[0]['goes'] ?? array() ) ) ? $old : $value;
		add_filter( $hook, $refuse, 10, 2 );
		try {
			return $fn();
		} finally {
			remove_filter( $hook, $refuse, 10 );
		}
	}

	/** Which write of the chains the site does not keep, and how many runs are made then. */
	public static function unkept(): array {
		$run    = static fn( array $goes ): bool => array_sum( array_column( $goes, 'run' ) ) > 0;
		$begins = static fn( array $goes ): bool => ! $run( $goes ) && array() !== array_column( $goes, 'begins' );
		return array(
			'the chain'                     => array( static fn( array $goes ): bool => true, 0 ),
			'the time its first run begins' => array( $begins, 0 ),
			'the number of its first run'   => array( $run, 1 ),
		);
	}

	/**
	 * B3 of the round on the click in Free. Prüft, with two new pages and a
	 * site that keeps the clicks but not a write of the chains (the chain of
	 * the round, the time its first run begins, or the number of that run):
	 * «Yes» puts nothing live, no run stays open, a run made is closed before
	 * it wrote, and the click stops with the sentence and its way (sentence
	 * 28), not once more by itself. Once the site keeps its options again,
	 * the click goes on, both pages go live, and «Undo» takes all back.
	 * Sonst: red at 9d023e60, the page goes live by a run the click does not
	 * know, or the page of the card sends one step after the other.
	 */
	#[DataProvider( 'unkept' )]
	public function testARunWhoseNumberIsNotKeptWritesNothing( callable $refused, int $made ): void {
		self::new_pages( 2 );
		$before = self::live_now();
		$click  = self::asked();
		$runs   = self::runs();
		self::assertSame( '', self::chains_refused( $refused, static fn() => self::put( 'go', (string) $click['print'] ) ) );
		self::assertSame( array(), self::published(), 'Nothing live.' );
		self::assertSame( $runs + $made, self::runs() );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run stays open.' );
		$e = self::click_now();
		self::assertNotEmpty( $e['stop'], 'It does not go on by itself.' );
		self::assertStringContainsString( 'Stopped after 0 of 2 changes. That did not work: your live site could not save its progress. Wait a minute, then reload this page.', self::card() );

		self::assertSame( '', self::put() );
		self::put_live( (string) $click['print'], null, false );
		$e = self::click_now();
		self::assertSame( 'done', $e['phase'], (string) wp_json_encode( array( $e['held'], $e['rounds'], self::chains() ) ) );
		self::assertEmpty( $e['stop'], (string) $e['held'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array(), self::published() );
		foreach ( $before as $id => $as ) {
			self::assertSame( $as, self::as_is( $id ), (string) $id );
		}
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * The same for a run a request that ended left (begins, A1). Prüft, with
	 * two new pages: the run of the second was made and does not stand in its
	 * piece; the next step finds it, and where this site does not keep that,
	 * the run closes and writes nothing, the click stops. Then it goes on and
	 * puts the page live.
	 * Sonst: red at 9d023e60, the step goes on with the run and writes.
	 */
	public function testARunFoundByItsBeginIsNotGoneOnWithWhereItIsNotKept(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$left = self::published();
		self::assertCount( 1, $left );
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run = self::begin_piece( $k );
		self::assertSame( '', self::chains_refused( static fn( array $goes ): bool => $run === (int) ( $goes[ $k ]['run'] ?? 0 ), static fn() => self::put() ) );
		self::assertSame( $left, self::published(), 'Nothing written.' );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertNotEmpty( self::click_now()['stop'] );
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. That did not work: your live site could not save its progress.', self::card() );

		self::assertSame( '', self::put() );
		self::put_live( (string) $click['print'], null, false );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/* ------------- a click that wrote nothing leaves the Undo of the one before */

	/** The click $id as the option keeps it now. */
	private static function click_of( string $id ): array {
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		return (array) ( array_column( (array) get_option( AB_MCP_Put_Live::OPTION, array() ), null, 'id' )[ $id ] ?? array() );
	}

	/** Two new pages put live by a first click, then a page both sites have changed on the copy: the first click, the id of that page on A. */
	private static function a_click_before(): array {
		self::pair();
		$here  = wp_insert_post( wp_slash( self::args( 'page', 'extra', 'Gleich.' ) ), true );
		$there = self::on_b( self::args( 'page', 'extra', 'Gleich.' ) );
		self::assertIsInt( $here );
		AB_MCP_Transfer::load();
		self::fetch();
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu1', 'Neu 1.' ), 'as' => 'neu1' ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu2', 'Neu 2.' ), 'as' => 'neu2' ),
			)
		);
		self::put_live( (string) self::asked()['print'] );
		$first = self::click_now();
		self::assertSame( 'done', $first['phase'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_content' => 'Kopie.' ) ) ) );
		return array( $first, $here );
	}

	/** How a second click ends that wrote nothing: function ( array $click, int $here ), and the phase it is left in. */
	public static function without_a_write(): array {
		$run = static fn( array $goes ): bool => array_sum( array_column( $goes, 'run' ) ) > 0;
		return array(
			'nothing left to take'         => array(
				static function ( array $click, int $here ): void {
					wp_update_post( wp_slash( array( 'ID' => $here, 'post_content' => 'Von Hand.' ) ) );
					self::put_live( (string) $click['print'] );
				},
				'done',
			),
			'stopped before a run'         => array(
				static function ( array $click ): void {
					self::chains_refused( static fn(): bool => true, static fn() => self::put( 'go', (string) $click['print'] ) );
				},
				'take',
			),
			'its run closed before a step' => array(
				static function ( array $click ) use ( $run ): void {
					self::chains_refused( $run, static fn() => self::put( 'go', (string) $click['print'] ) );
					self::assertCount( 1, self::click_runs( (string) $click['id'] ) );
				},
				'take',
			),
			'its question rests'           => array(
				static function (): void {
					self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 1 ) );
				},
				'confirm',
			),
		);
	}

	/**
	 * B6 of the round on the click in Free. Prüft, after a click that put two
	 * pages live, with a second click that wrote nothing (four ways it ends):
	 * the card still offers «Undo» of the first, once, and no other; it takes
	 * the first back whole. While it goes on, «Put this state live» begins
	 * nothing (H1).
	 * Sonst: red at 9d023e60, the card offers no Undo of the first click, and
	 * a form that shows it is refused as out of date.
	 */
	#[DataProvider( 'without_a_write' )]
	public function testAClickThatWroteNothingLeavesTheUndoOfTheOneBefore( callable $end, string $phase ): void {
		list( $first, $here ) = self::a_click_before();
		$click                = self::asked();
		self::assertSame( 1, $click['count']['n'] );
		$said = AB_MCP_Put_Live::undo( (string) $first['print'], true );
		self::assertSame( 'ab_mcp_put_live_stale', is_wp_error( $said ) ? $said->get_error_code() : $said, 'Not while the second click goes on.' );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		$end( $click, $here );
		$second = self::click_now();
		self::assertSame( array( (string) $click['id'], $phase ), array( (string) $second['id'], $second['phase'] ) );
		$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		self::assertStringContainsString( '(2 changes) · Undo', self::text( $html ) );
		self::assertSame( 1, substr_count( $html, 'value="ab_mcp_put_live_undo"' ), 'One Undo.' );
		self::assertStringContainsString( 'name="state" value="' . $first['print'] . '"', $html );
		self::assertLessThanOrEqual( 1, substr_count( $html, 'only on the copy' ), 'What waits is said once.' );
		$extra = get_post( $here )->post_content;

		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $first['print'], true ) );
		self::assertSame( 'undone', self::click_of( (string) $first['id'] )['phase'] );
		self::assertCount( 1, self::published(), 'The first step took one page back.' );
		$runs = self::runs();
		self::assertSame( '', self::put() );
		self::assertSame( array( (string) $second['id'], $phase, $runs ), array( (string) self::click_now()['id'], self::click_now()['phase'], self::runs() ), 'Nothing begins while the Undo goes on.' );
		for ( $i = 0; $i < 10 && 0 === (int) self::click_of( (string) $first['id'] )['undone']; $i++ ) {
			self::assertSame( '', AB_MCP_Put_Live::undo( (string) $first['print'], true ) );
		}
		self::assertSame( array(), self::published() );
		self::assertSame( $extra, get_post( $here )->post_content );
		$text = self::card();
		self::assertMatchesRegularExpression( '/\(2 changes\) · undone at .* Undone\. Your live site is as it was before\./', $text );
		if ( 'done' === $phase ) {
			// Undone before a third click that wrote nothing: its line says no more of it.
			$third = self::asked();
			self::chains_refused( static fn(): bool => true, static fn() => self::put( 'go', (string) $third['print'] ) );
			self::assertStringContainsString( 'Stopped after 0 of 3 changes.', self::card() );
			self::assertSame( 0, substr_count( AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), 'ab_mcp_put_live_undo' ) );
			self::assertStringNotContainsString( '(2 changes)', self::card() );
		}
	}

	/**
	 * The other side of B6: Prüft, that a second click that wrote something
	 * leaves only its own «Undo», as before: the form of the first is out of
	 * date and takes nothing back.
	 * Sonst: the Undo of the first click takes back what lies under the second.
	 */
	public function testAClickThatWroteSomethingTakesTheUndoOfTheOneBefore(): void {
		list( $first ) = self::a_click_before();
		$click         = self::asked();
		self::put_live( (string) $click['print'] );
		$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		self::assertStringContainsString( '(1 change) · Undo', self::text( $html ) );
		self::assertStringNotContainsString( '(2 changes)', self::text( $html ) );
		self::assertSame( 1, substr_count( $html, 'value="ab_mcp_put_live_undo"' ) );
		$said = AB_MCP_Put_Live::undo( (string) $first['print'], true );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_stale', $said->get_error_code() );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/**
	 * C1 of the round on the click in Free. Prüft, with one new page: the
	 * question of a first tab is cancelled in a second, which asks anew; the
	 * «Yes» of the first tab puts nothing live and says the page was out of
	 * date, and the question of the second still stands, also once it stood
	 * for more than ten minutes: its «Yes» puts the page live.
	 * Sonst: red at 9d023e60, and for the older one at 35adca12, the old «Yes»
	 * removes the question that stands.
	 */
	public function testAnOldYesLeavesTheQuestionThatStands(): void {
		self::new_pages( 1 );
		$old = (string) self::asked()['print'];
		self::assertSame( '', self::put( 'cancel', $old ) );
		$new = (string) self::asked()['print'];
		self::assertNotSame( $old, $new );
		$said = self::put( 'go', $old );
		self::assertSame( array( 'confirm', $new ), array( self::click_now()['phase'] ?? null, self::click_now()['print'] ?? null ) );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_stale', $said->get_error_code() );
		self::assertSame( array(), self::published() );
		// The same once the second question stood for eleven minutes: it stays for its own late «Yes».
		self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 60 ) );
		$said = self::put( 'go', $old );
		self::assertSame( 'ab_mcp_put_live_stale', is_wp_error( $said ) ? $said->get_error_code() : $said );
		self::assertSame( array( 'confirm', $new ), array( self::click_now()['phase'] ?? null, self::click_now()['print'] ?? null ) );
		self::yes_late( $new );
		self::assertSame( array( 'neu1' ), self::published() );
	}

	/**
	 * B1 of the round on the click in Free. Prüft, with two new pages: a
	 * request ended after the second piece held begins, before its run was
	 * made, and within LOCK_TTL the same person takes that page over by hand
	 * in its row, over the same report: that run is not one of the click, and
	 * «Undo» leaves it and the page.
	 * Sonst: red at 9d023e60, the run of the row is entered in the piece and
	 * the Undo takes the page back.
	 */
	public function testARunMadeByHandRightAfterAPieceBeganIsNotTheClicks(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$mine  = self::published();
		$k     = self::next_piece();
		$chain = self::chains()[0];
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$hand = 0;
		self::assertIsString( AB_MCP_Transfer::take_over( (string) $chain['report_id'], (int) $chain['goes'][ $k ]['n'], (string) $chain['goes'][ $k ]['state'], true, $hand ) );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $hand )['state'] );
		self::put_live( (string) $click['print'], null, false );
		self::assertNotContains( $hand, self::click_runs( (string) $click['id'] ), 'The run of the row is not one of the click.' );

		self::undo_all( (string) $click['print'] );
		self::assertSame( array(), AB_MCP_Sync_Run::reverts_of( $hand ), 'The Undo leaves the run of the row.' );
		self::assertSame( array_values( array_diff( array( 'neu1', 'neu2' ), $mine ) ), self::published(), 'The page taken over by hand stays live.' );
	}

	/* ---------------------------------- R7: with an entrance (F2 of «Pro-Klick») */

	/** The attrappe admitted as the entrance, listing $listed. */
	private static function entrance( ?array $listed ): void {
		PutLiveTestEntrance::reset();
		PutLiveTestEntrance::$listed = $listed;
		self::assertTrue( AB_MCP_Put_Live::admit( PutLiveTestEntrance::class ) );
	}

	/** What the attrappe lists: $keys, with groups, names and what stays. */
	private static function listing( array $keys, array $over = array() ): array {
		return array_replace(
			array(
				'list'   => array_fill_keys( $keys, array( 'group' => 'design' ) ),
				'groups' => array(
					'design'   => 2,
					'plugins'  => 1,
					'settings' => 3,
				),
				'new'    => array( 'Akismet', 'Astra' ),
				'gone'   => array( 'Hello Dolly' ),
				'stay'   => 5,
			),
			$over
		);
	}

	/** The entrance of the person now, as the click reads it. */
	private static function entrance_now(): array {
		$in = AB_MCP_Transfer::entrance( (string) \AB_MCP_Sync_Anchor::active()['source_id'] );
		self::assertIsArray( $in );
		return $in;
	}

	/**
	 * A part of the attrappe that takes the page $slug over as a run of the
	 * entrance, as Pro takes its entries: begun (nothing written), entered
	 * with $keep, only then gone on with; on with the run of its part the
	 * click holds; skip once that run closed.
	 */
	private static function take_piece( string $slug ): callable {
		return static function ( array $click, callable $keep ) use ( $slug ) {
			$run = 0;
			foreach ( $click['runs'] as $id => $part ) {
				$run = 'code' === $part ? (int) $id : $run;
			}
			if ( $run > 0 && in_array( (string) AB_MCP_Sync_Run::get( $run )['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return 'skip';
			}
			if ( $run < 1 ) {
				$in    = self::entrance_now();
				$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, $slug ) ];
				$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
				if ( is_wp_error( $begun ) ) {
					return $begun;
				}
				$kept = $keep( (int) $begun['run_id'] );
				if ( true !== $kept ) {
					return $kept;
				}
				$run = (int) $begun['run_id'];
			}
			AB_MCP_Transfer::go_on( $run );
			return in_array( (string) AB_MCP_Sync_Run::get( $run )['state'], AB_MCP_Sync_Schema::CLOSED, true ) ? 'wrote' : 'step';
		};
	}

	/** The parts the attrappe was asked for, each «part round». */
	private static function steps(): array {
		return array_map( static fn( array $one ): string => $one['part'] . ' ' . $one['round'], PutLiveTestEntrance::$steps );
	}

	/**
	 * «klick-auskunft», the late «Yes» with an entrance. Prüft: the same list
	 * goes live with it, the first part of the entrance in a request of its
	 * own, after the fetching; another list since the question writes nothing
	 * and is asked anew.
	 * Sonst: a plugin goes live that the question did not list.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testALateYesWithAnEntranceBindsItsList( bool $other ): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'] ) ) );
		$first = self::asked();
		if ( $other ) {
			PutLiveTestEntrance::$listed = self::listing( array( 'post|' . (int) $b['neu2'], 'option|blogdescription' ) );
		}
		self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 60 ) );
		$said = self::put( 'go', (string) $first['print'] );
		for ( $i = 0; $i < 120 && 'check' === ( self::click_now()['phase'] ?? null ); $i++ ) {
			$said = self::put();
		}
		self::assertSame( array( $other ? 'confirm' : 'take', array(), array() ), array( self::click_now()['phase'] ?? null, PutLiveTestEntrance::$steps, self::published() ), is_wp_error( $said ) ? $said->get_error_message() : (string) $said );
		self::assertCount( $other ? 2 : 1, self::click_now()['pro']['list'] );
		if ( ! $other ) {
			self::put_live( '', null, false );
			self::assertSame( 'code', PutLiveTestEntrance::$steps[0]['part'] );
			self::assertSame( array( 'done', array( 'neu1', 'neu2' ) ), array( self::click_now()['phase'], self::published() ) );
		}
	}

	/**
	 * Test (ii) of «Pro-Klick», F2 (N2 to N5, T6 Vollständigkeit, T3 (6)).
	 * Prüft, with two new pages on the copy and an entrance that lists one
	 * of them and a setting: the question names the groups, the names and
	 * what stays, and binds the list (a list changed before «Yes» writes
	 * nothing, sentence 18); after «Yes» the round asks the part code
	 * before any chain (it takes neu2 over in a run of its own, kept in the
	 * click before it writes), then the chain takes neu1 only (neu2 the
	 * entrance wrote), then the part content after the chain closed (empty:
	 * left out); a second round ends the click, which counts what the
	 * entrance wrote (sentence 10: 2 changes) and what it listed and did
	 * not write (sentence 17). «Undo» takes the run of the entrance back
	 * with that of the chain, the youngest first, also after a request
	 * ended with the way back of the run of the entrance begun and not in
	 * the Undo (entered, once); both pages in the trash, sentence 14.
	 * Sonst: red at d5c0219a (no entrance).
	 */
	public function testWithAnEntranceTheRoundAsksCodeChainContentInOrderAndUndoTakesItsRunsBack(): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'], 'option|blogdescription' ) ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu2' );
		$runs  = self::runs();
		$click = self::asked();
		self::assertSame( array( 'n' => 2, 'm' => 0 ), $click['count'] );
		self::assertSame( array( 'option|blogdescription', 'post|' . (int) $b['neu2'] ), array_keys( $click['pro']['list'] ) );
		self::assertStringContainsString( 'Put this state live? 2 changes from the copy become visible to your visitors. New on your live site: page “Neu1”, page “Neu2”. Also going live: 2 design changes, 1 plugin, 3 settings. New versions go live for: Akismet, Astra. Removed from the live site (kept in a backup): Hello Dolly. ' . ( 5 + self::UNCLEAR ) . ' changes will not go live. See why under More settings → Takeover. Undo puts files, plugins and the theme back. Some new things can stay, such as a new menu link or settings a plugin made when it was turned on.', self::card() );
		self::assertStringNotContainsString( 'With Pro,', self::card() );
		self::assertSame( array(), PutLiveTestEntrance::$steps, 'No part before «Yes».' );

		// The list stands in the print: another list after the question writes nothing.
		PutLiveTestEntrance::$listed = self::listing( array( 'post|' . (int) $b['neu2'] ) );
		self::assertSame( 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live. Click Put this state live again.', self::put( 'go', (string) $click['print'] ) );
		self::assertSame( $runs, self::runs() );
		self::assertSame( array(), PutLiveTestEntrance::$steps );
		PutLiveTestEntrance::$listed = self::listing( array( 'post|' . (int) $b['neu2'], 'option|blogdescription' ) );
		$click                       = self::asked();

		$said  = self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertEmpty( $click['stop'] );
		self::assertSame( array( 'code 1', 'content 1', 'code 2', 'content 2' ), self::steps() );
		self::assertSame( 0, PutLiveTestEntrance::$steps[0]['chains'], 'The part code before any chain.' );
		self::assertSame( array( 1, false ), array( PutLiveTestEntrance::$steps[1]['chains'], PutLiveTestEntrance::$steps[1]['open'] ), 'The part content after the chain, which ended.' );
		$pro = array_keys( $click['pro']['runs'] );
		self::assertCount( 1, $pro );
		self::assertSame( 'code', $click['pro']['runs'][ $pro[0] ] );
		self::assertSame( array( 'post|' . (int) $b['neu2'] => true ), $click['pro']['took'] );
		$chain = self::click_runs( (string) $click['id'] );
		self::assertCount( 1, $chain, 'The chain took neu1 only.' );
		self::assertGreaterThan( $pro[0], $chain[0], 'The run of the entrance first.' );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		$text = self::card();
		self::assertMatchesRegularExpression( '/Put live \d{4}-\d{2}-\d{2} \d{2}:\d{2} \(2 changes\) · Undo/', $text );
		self::assertStringContainsString( self::waits( 1 ), $text, 'The setting the entrance listed and did not write waits.' );

		// «Undo»: the youngest first (the chain), then the run of the entrance,
		// whose way back a request left begun and outside the Undo.
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		$undo = self::click_now()['undo'];
		self::assertSame( array( $chain[0], $pro[0] ), array_map( 'intval', array_column( $undo['runs'], 'run' ) ), 'The youngest first, the run of the entrance with them.' );
		self::assertSame( array( 'back', '' ), array_column( $undo['runs'], 'is' ) );
		$one = $undo['runs'][1];
		self::keep_click( array( 'undo' => array( 'runs' => array( 1 => array( 'begins' => time() ) ) ) ) );
		$way = \AB_MCP_Transfer::begin_run_back( (int) $one['run'], (string) $one['state'], true, $one['steps'] ?? null );
		self::assertIsInt( $way, is_wp_error( $way ) ? $way->get_error_message() : '' );
		self::undo_all( (string) $click['print'] );
		self::assertSame( $way, (int) self::click_now()['undo']['runs'][1]['way'], 'Entered, not begun twice.' );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array( $chain[0] => 1, $pro[0] => 1 ), self::ways( array( $chain[0], $pro[0] ) ), 'Each run once.' );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * F2 of «Pro-Klick» (the question at class-put-live.php «No new pages,
	 * posts or media», empty parts). Prüft, with nothing new on the copy and
	 * an entrance that lists a setting: the click asks (no «No new pages,
	 * posts or media on the copy yet.»), «Also going live: 1 setting.»
	 * without sentence 6;
	 * after «Yes» the part code takes a step and ends without writing, the
	 * chain is left out (no chain, no fetching since nothing was written),
	 * the part content is left out, and the click ends with what the
	 * entrance listed in sentence 17.
	 * Sonst: red at d5c0219a, the click ends without a question.
	 */
	public function testWithAnEntranceAndNoPieceTheClickAsksAndLeavesEmptyPartsOut(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		self::entrance(
			self::listing(
				array( 'option|blogdescription' ),
				array(
					'groups' => array( 'settings' => 1 ),
					'new'    => array(),
					'gone'   => array(),
					'both'   => 1,
					'stay'   => 0,
				)
			)
		);
		$calls                                 = 0;
		PutLiveTestEntrance::$parts['code'] = static function () use ( &$calls ): string {
			return 1 === ++$calls ? 'step' : 'end';
		};
		$click = self::asked();
		self::assertSame( 0, $click['count']['n'] );
		$text = self::card();
		self::assertStringContainsString( 'Put this state live? Also going live: 1 setting. 1 of them was also changed on the live site. The version from the copy replaces it there. ' . self::UNCLEAR . ' changes will not go live. See why under More settings → Takeover. Undo puts', $text, 'No sentence 6 without a piece.' );
		$report = (string) self::entrance_now()['report']['report_id'];

		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertSame( array( 'code 1', 'code 1', 'content 1' ), self::steps() );
		self::assertSame( array(), AB_MCP_Transfer_All::put_chains( (string) $click['id'] ), 'The chain is left out.' );
		self::assertSame( $report, (string) self::entrance_now()['report']['report_id'], 'Nothing written, nothing fetched anew.' );
		self::assertSame( 1, (int) $click['pro']['round'] );
		self::assertStringContainsString( self::waits( 1 ), self::card() );
	}

	/**
	 * T3 (1) and R1 of «Pro-Klick», N2. Prüft, with two new pages and an
	 * entrance whose part code takes neu2: a request ended after the
	 * entrance began its run and before that run stood in the click (begins
	 * kept, the run made): the next step enters that run and goes on with
	 * it, no second run; the part ends, the click stands between two parts
	 * (the chain next, over a fresh fetching). «Undo» there takes the run of
	 * the entrance back whole, live as before the click, sentence 14.
	 * Sonst: red at d5c0219a (no entrance).
	 */
	public function testARequestEndedBetweenTwoPartsLeavesTheUndoWhole(): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'] ) ) );
		$first                              = true;
		$take                               = self::take_piece( 'neu2' );
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( &$first, $take ) {
			if ( $first ) {
				// A step that began nothing yet.
				$first = false;
				return 'step';
			}
			return $take( $click, $keep );
		};
		$before = self::live_now();
		$click  = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::assertSame( 'code', self::click_now()['pro']['part'] );

		// The run begun, begins kept with the report of the step, not in the click.
		$in = self::entrance_now();
		self::keep_click(
			array(
				'pro' => array(
					'begins' => time(),
					'report' => (string) $in['report']['report_id'],
				),
			)
		);
		$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'neu2' ) ];
		$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$run = (int) $begun['run_id'];
		$all = self::runs();
		self::assertSame( '', self::put() );
		$e = self::click_now();
		self::assertSame( array( $run => 'code' ), $e['pro']['runs'], 'Its run entered.' );
		self::assertSame( $all, self::runs(), 'No second run.' );
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertSame( array( 'chain', true ), array( $e['pro']['part'], $e['pro']['fetch'] ), 'Between two parts.' );
		self::assertSame( array(), AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) );
		self::assertSame( array( 'neu2' ), self::published() );

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ) );
		self::assertSame( array(), self::published() );
		foreach ( $before as $id => $as ) {
			self::assertSame( $as, self::as_is( $id ), (string) $id );
		}
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/** The sentence of a licence of Pro that ended. */
	private const LICENCE = 'Your Pro licence has ended, so design, plugins and settings cannot go live now. Renew it first.';

	/**
	 * «klick-saetze», Punkt 4. Prüft, the entrance gone between «Yes» and the
	 * parts: the pages go live as without it, and the click ends as one that
	 * went through. Where Pro says that its licence ended and something it
	 * listed is open, the card says so beside the click, as long as Pro says
	 * it: no more once the licence holds again, or Pro takes part. Without
	 * that word of Pro, and where nothing it listed is open, it says nothing.
	 * Sonst: red at 18d7cadd, nobody says why the design did not go live; red
	 * at 83410229, a click nothing held up reads «Stopped after», and asks for
	 * a renewal after it.
	 */
	#[TestWith( array( true, true ) )]
	#[TestWith( array( false, true ) )]
	#[TestWith( array( true, false ) )]
	public function testALicenceThatEndsInTheClickSaysSoWherePartOfItsListIsOpen( bool $ended, bool $open ): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( $open ? 'option|blogdescription' : 'post|' . (int) $b['neu2'] ) ) );
		$click = self::asked();
		$pro   = static fn(): bool => $ended;
		add_filter( 'ab_mcp_pro_licence_ended', $pro );
		try {
			$said = self::put_live( (string) $click['print'], static fn() => AB_MCP_Put_Live::admit( null ) );
		} finally {
			remove_filter( 'ab_mcp_pro_licence_ended', $pro );
		}
		$card = self::card();
		self::assertSame( array( 'neu1', 'neu2' ), self::published(), 'It holds nothing up. ' . $card );
		self::assertSame( array( 'done', false, '' ), array( self::click_now()['phase'], ! empty( self::click_now()['stop'] ), (string) self::click_now()['held'] ), 'Nothing stopped.' );
		self::assertStringStartsWith( 'Live. Your visitors see it now.', (string) end( $said ) );
		self::assertStringNotContainsString( 'licence', $card, 'Pro says nothing now.' );
		add_filter( 'ab_mcp_pro_licence_ended', $pro );
		try {
			$card = self::card();
			AB_MCP_Put_Live::admit( PutLiveTestEntrance::class );
			$back = self::card();
		} finally {
			AB_MCP_Put_Live::admit( null );
			remove_filter( 'ab_mcp_pro_licence_ended', $pro );
		}
		self::assertSame( $ended && $open ? 1 : 0, substr_count( $card, self::LICENCE ), $card );
		self::assertStringNotContainsString( 'Stopped after', $card );
		self::assertStringNotContainsString( 'licence', $back, 'Pro takes part again.' );
	}

	/**
	 * «klick-saetze», Punkt 4. Prüft, a click that stopped with a run of its
	 * entrance open, which began to write, and the entrance gone as the person
	 * goes on: that run holds up every fetching, and the cause stays the one
	 * the site gives, with its way out. Where Pro says that its licence
	 * ended, the card says that beside it.
	 * Sonst: red at 18d7cadd, only that a takeover is open; red at 83410229,
	 * only the licence, and no word of the takeover to finish or abort.
	 */
	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testAnOpenRunOfAnEntranceWhoseLicenceEndedSaysSo( bool $ended ): void {
		$b   = self::new_pages( 2 );
		$run = 0;
		self::entrance( self::listing( array( 'option|blogdescription', 'post|' . (int) $b['neu2'] ) ) );
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( &$run ) {
			$in    = self::entrance_now();
			$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'neu2' ) ];
			$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
			$run   = is_wp_error( $begun ) ? 0 : (int) $begun['run_id'];
			return $run > 0 && true === $keep( $run ) ? new \WP_Error( 'x', 'Stopped by the test.' ) : 'end';
		};
		$click = self::asked();
		self::put( 'go', (string) $click['print'] );
		self::assertSame( array( 'take', true, 'Stopped by the test.' ), array( self::click_now()['phase'], self::click_now()['stop'], self::click_now()['held'] ) );
		self::assertGreaterThan( 0, $GLOBALS['wpdb']->update( AB_MCP_Sync_Schema::table( 'steps' ), array( 'state' => 'begun' ), array( 'run_id' => $run, 'op' => 'write' ) ) ); // phpcs:ignore WordPress.DB
		$pro = static fn(): bool => $ended;
		add_filter( 'ab_mcp_pro_licence_ended', $pro );
		AB_MCP_Put_Live::admit( null );
		try {
			self::put();
			self::put_live( (string) $click['print'], null, false );
			$card = self::card();
		} finally {
			remove_filter( 'ab_mcp_pro_licence_ended', $pro );
		}
		$held = \AB_MCP_Sync_Pickup::said( 'run' )->get_error_message();
		self::assertSame( array( true, $held ), array( self::click_now()['stop'], self::click_now()['held'] ) );
		self::assertSame( $ended ? 1 : 0, substr_count( $card, self::LICENCE ), $card );
		self::assertStringContainsString( 'Stopped after', $card );
		self::assertSame( $run, (int) AB_MCP_Sync_Run::open_run()['run_id'], 'Left as it is: only a person or Pro ends it.' );
	}

	/**
	 * T3 (5) of «Pro-Klick», R5. Prüft, with a new page and an entrance
	 * whose part content refuses once: the chain puts neu1 live, then the
	 * click stops with the sentence of the entrance (sentence 16 counts
	 * what it listed beside the piece); a second click on «Put this state
	 * live» goes on with a new round over a fresh fetching, which asks the
	 * parts again and ends the click (sentence 13).
	 * Sonst: red at d5c0219a (no entrance).
	 */
	public function testAClickWhoseEntranceStoppedGoesOnWithASecondClick(): void {
		self::new_pages( 1 );
		self::entrance( self::listing( array( 'option|blogdescription' ) ) );
		$refused                               = false;
		PutLiveTestEntrance::$parts['content'] = static function () use ( &$refused ) {
			if ( $refused ) {
				return 'skip';
			}
			$refused = true;
			return new \WP_Error( 'ab_it_entrance', 'The entrance stopped. Click Put this state live again.' );
		};
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$e = self::click_now();
		self::assertSame( 'take', $e['phase'] );
		self::assertNotEmpty( $e['stop'] );
		self::assertSame( 'The entrance stopped. Click Put this state live again.', $e['held'] );
		self::assertSame( array( 'neu1' ), self::published() );
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. The entrance stopped. Click Put this state live again. To go on, click Put this state live.', self::card() );

		$said = array( self::put() );
		for ( $i = 0; $i < 200 && 'take' === self::click_now()['phase']; $i++ ) {
			$said[] = self::put();
		}
		$e = self::click_now();
		self::assertSame( 'done', $e['phase'], (string) wp_json_encode( array( $e['held'], $e['pro'] ) ) );
		self::assertEmpty( $e['stop'] );
		self::assertSame( array( 'code 1', 'content 1', 'code 2', 'content 2' ), self::steps() );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
		self::assertSame( array( 'neu1' ), self::published() );
	}

	/**
	 * F2 of «Pro-Klick» (N1, the hint of the Lead on «Fetch the state from
	 * staging»). Prüft: the fetching a click with an entrance begins keeps
	 * the names of the click, so where the button «Fetch the state from
	 * staging» (go_on() without names) goes on with it to its end, the
	 * entrance is asked for the report all the same; a fetching the button
	 * begins itself names nothing, as before.
	 * Sonst: red at d5c0219a, the entrance is never asked and the packages
	 * of the Pro part are missing.
	 */
	public function testAFetchingOfTheClickKeepsItsNamesWhereTheButtonGoesOnWithIt(): void {
		self::new_pages( 1 );
		self::entrance( self::listing( array( 'option|blogdescription' ) ) );
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
		self::assertSame( '', self::put() );
		self::assertSame( 'check', self::click_now()['phase'] );
		self::assertNotSame( 'done', AB_MCP_Sync_Pickup::state()['stage'], 'One step per request.' );
		self::assertSame( array(), PutLiveTestEntrance::$named );
		$fetcher = new SyncPickupTestFetcher( array(), true );
		for ( $i = 0; $i < 60 && 'done' !== AB_MCP_Sync_Pickup::state()['stage']; $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		}
		$report = (string) self::entrance_now()['report']['report_id'];
		self::assertSame( array( $report ), PutLiveTestEntrance::$named, 'Asked once, for the report of the fetching.' );

		$said = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		for ( $i = 0; $i < 60 && is_string( $said ) && 'done' !== AB_MCP_Sync_Pickup::state()['stage']; $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		self::assertNotSame( $report, (string) self::entrance_now()['report']['report_id'] );
		self::assertSame( array( $report ), PutLiveTestEntrance::$named, 'The fetching of the button names nothing.' );
	}

	/**
	 * What a click fetches of its units after a run of it (rule R4 of
	 * «Ablage»). Prüft, with a run of the code that put one translation live,
	 * could not check another one, left a file of the uploads out, and left
	 * out a must-use file that waits for its folder, a plugin the time of
	 * the call did not reach for and the switch of the theme: the next round names the last two to its
	 * fetching, neither of the two refused, and does not ask the entrance for
	 * them again; the person who goes on with a
	 * click that stopped, and a new click, have all of them named again.
	 * Sonst: every round fetches again what this site refuses each time.
	 */
	public function testARoundFetchesNoUnitTheClickHasRefusedAndTheNextClickDoes(): void {
		$b     = self::new_pages( 2 );
		$unit  = static fn( string $kind, string $ref ): array => array(
			'kind' => $kind,
			'ref'  => $ref,
		);
		$units = array(
			$unit( 'language', 'plugins/ab-it-de_DE.mo' ),
			$unit( 'language', 'plugins/ab-it-de_DE.l10n.php' ),
			$unit( 'upload', '2026/12/ab-it.pdf' ),
			$unit( 'mu_plugin', 'ab-it-lader.php' ),
			$unit( 'plugin', 'ab-it-aktiv' ),
		);
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'], 'option|blogdescription', 'language|plugins/ab-it-de_DE.mo', 'language|plugins/ab-it-de_DE.l10n.php', 'upload|2026/12/ab-it.pdf', 'plugin|ab-it-aktiv' ) ) );
		PutLiveTestEntrance::$names = static fn(): array => array( 'code' => $units );
		$take                       = self::take_piece( 'neu2' );
		$named                      = array();
		$lists                      = array();
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $take, $unit, $units, &$named, &$lists ) {
			$lists[ $click['round'] ] = preg_grep( '/^(language|plugin)/', array_keys( $click['list'] ) );
			$named[ $click['round'] ] = array_column( AB_MCP_Put_Live::names( 'any' )['code'], 'ref' );
			$said                     = $take( $click, $keep );
			if ( 'wrote' === $said ) {
				// The run as Pro keeps one of the code: each unit staged, then swapped.
				$run  = (int) array_key_last( self::click_now()['pro']['runs'] );
				$plan = AB_MCP_Sync_Run::get( $run )['plan'];
				$ends = array( array( 'done', '' ), array( 'failed', 'code:syntax_unchecked' ), array( 'skipped', 'code:probe_before' ), array( 'skipped', 'code:mu_folder' ), array( 'skipped', 'code:means' ) );
				$all  = array();
				foreach ( $units as $i => $one ) {
					$all[] = array( 'seq' => 91 + $i, 'op' => 'failed' === $ends[ $i ][0] ? 'stage' : 'swap' ) + $one;
					self::code_step( $run, 91 + $i, 'planned' );
					self::keep_step( $run, 91 + $i, $ends[ $i ][0], array( 'code' => $ends[ $i ][1], 'message' => 'x' ) );
				}
				// A switch of the theme that did not go: its unit has the kind and the ref of the theme.
				$all[] = array( 'seq' => 96, 'op' => 'theme_choice', 'unit_op' => 'theme_choice' ) + $unit( 'theme', 'ab-it-thema' );
				self::code_step( $run, 96, 'planned' );
				self::keep_step( $run, 96, 'skipped', array( 'code' => 'code:probe_before', 'message' => 'x' ) );
				self::keep_plan( $run, array( 'code' => array( 'env' => array(), 'packages' => array(), 'units' => $all ) ) + $plan );
			}
			return $said;
		};
		$all    = array_column( $units, 'ref' );
		$again  = array( $all[0], $all[3], $all[4] );
		$click  = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'], (string) wp_json_encode( self::click_now()['held'] ) );
		self::assertSame( array( 1 => $all, 2 => $again ), $named );
		self::assertEqualsCanonicalizing( array( 'language|plugins/ab-it-de_DE.l10n.php', 'upload|2026/12/ab-it.pdf', 'theme_choice|theme_choice' ), array_keys( self::click_now()['pro']['left'] ), 'By the keys of the list.' );
		self::assertSame( array( 1 => array( 'language|plugins/ab-it-de_DE.l10n.php', 'language|plugins/ab-it-de_DE.mo', 'plugin|ab-it-aktiv' ), 2 => array( 'language|plugins/ab-it-de_DE.mo', 'plugin|ab-it-aktiv' ) ), array_map( 'array_values', $lists ) );

		foreach ( array( 'The person goes on.' => array( 'take', true ), 'A new click.' => array( 'done', false ) ) as $case => list( $phase, $stop ) ) {
			self::keep_click(
				array(
					'phase' => $phase,
					'stop'  => $stop,
				)
			);
			self::put();
			self::assertContains( self::click_now()['phase'], array( 'check', 'confirm', 'take' ), $case );
			self::assertSame( $all, array_column( AB_MCP_Put_Live::names( 'any' )['code'], 'ref' ), $case );
		}
	}

	/**
	 * How many units of one file a round of a click brings. Prüft, with two
	 * files a round, nine of the three kinds, a plugin and a new page: the
	 * question lists them all, and its fetching brings the first two; each
	 * round names the next two to its fetching and asks the entrance for them
	 * alone, beside the plugin as before; once no file is left that no round
	 * brought, the click ends, and where the last round has room, a file that
	 * was not written has its turn again.
	 * Sonst: a run of too many steps is refused whole, and nothing goes live.
	 */
	public function testAClickBringsItsFilesInAsManyRoundsAsTheyNeed(): void {
		self::new_pages( 1 );
		$files = array( 'font|a.woff2', 'font|b.woff2', 'language|plugins/a.mo', 'language|plugins/b.mo', 'language|plugins/c.json', 'upload|2026/a.pdf', 'upload|2026/b.pdf', 'upload|2026/c.pdf', 'upload|2026/d.pdf' );
		$units = array_map(
			static function ( string $key ): array {
				list( $kind, $ref ) = explode( '|', $key );
				return compact( 'kind', 'ref' );
			},
			array_merge( array_reverse( $files ), array( 'plugin|ab-it-aktiv' ) )
		);
		$keys  = static fn( array $of ): array => array_values( array_intersect( $files, array_map( static fn( array $one ): string => $one['kind'] . '|' . $one['ref'], $of ) ) );
		self::entrance( self::listing( array_merge( $files, array( 'plugin|ab-it-aktiv' ) ) ) );
		PutLiveTestEntrance::$names         = static fn(): array => array( 'code' => $units );
		$rounds                             = array();
		PutLiveTestEntrance::$parts['code'] = static function ( array $click ) use ( &$rounds, $files, $keys ) {
			$named = AB_MCP_Put_Live::names( 'any' )['code'];
			self::assertContains( 'plugin', array_column( $named, 'kind' ) );
			self::assertArrayHasKey( 'plugin|ab-it-aktiv', $click['list'] );
			$rounds[ $click['round'] ] = array_values( array_intersect( $files, array_keys( $click['list'] ) ) );
			self::assertSame( $rounds[ $click['round'] ], $keys( $named ), 'What it fetches is what it asks for.' );
			return 'skip';
		};
		AB_MCP_Put_Live::$round_files       = 2;
		try {
			$click = self::asked();
			self::assertCount( 10, self::click_now()['pro']['list'] );
			self::assertSame( array_slice( $files, 0, 2 ), $keys( AB_MCP_Put_Live::names( 'any' )['code'] ) );
			self::put_live( (string) $click['print'] );
		} finally {
			AB_MCP_Put_Live::$round_files = AB_MCP_Put_Live::ROUND_FILES;
		}
		self::assertSame( array( 'done', array( 'neu1' ) ), array( self::click_now()['phase'], self::published() ) );
		self::assertSame( array_combine( range( 1, 5 ), array( ...array_chunk( array_slice( $files, 0, 8 ), 2 ), array( $files[0], $files[8] ) ) ), $rounds );
	}

	/**
	 * Test (i) of «Pro-Klick», second part (E3, Pz). Prüft, without an
	 * entrance, with a new page on the copy, a plugin the copy has in
	 * another version (no pair) and one only the copy has: the question
	 * counts them in the sentence of what stays, with the way to «More
	 * settings» → «Takeover», and where Pro is offered Pz with «Get Pro»
	 * for the plugin a takeover would make; where Pro runs no Pz; the click
	 * puts only the page live, the plugins stay as they are.
	 * Sonst: red at d5c0219a, the question says nothing of them.
	 */
	public function testTheQuestionOfFreeNamesTheUnitsAsStayingWithTheWay(): void {
		self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.1.0' );
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-aktiv', '1.0.0' );
			$click = self::asked();
			self::assertSame( 1, $click['count']['n'] );
			self::assertNull( $click['pro'] );
			self::assertGreaterThanOrEqual( 2 + self::UNCLEAR, $click['stay'], 'Both plugins stay.' );
			self::assertGreaterThanOrEqual( 1, $click['more'], 'The plugin only the copy has would go with Pro.' );
			$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
			$text = self::text( $html );
			self::assertStringContainsString( sprintf( '%d changes will not go live. See why under More settings → Takeover. With Pro, %d of them go%s live with this button. Get Pro', $click['stay'], $click['more'], 1 === $click['more'] ? 'es' : '' ), $text );
			self::assertLessThanOrEqual( $click['stay'], $click['more'], 'A part of what stays.' );
			self::assertStringContainsString( '<a href="#' . AB_MCP_Transfer::ANCHOR . '">' . $click['stay'] . ' changes will not go live', $html );
			\AB_MCP_IT_Edition::pro();
			$text = self::card();
			self::assertStringNotContainsString( 'With Pro,', $text );
			self::assertStringContainsString( $click['stay'] . ' changes will not go live.', $text );
			\AB_MCP_IT_Edition::reset();
			self::put_live( (string) $click['print'] );
			self::assertSame( 'done', self::click_now()['phase'] );
			self::assertSame( array( 'neu1' ), self::published() );
			self::assertSame( '1.0.0', \AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-inaktiv' ) );
			self::assertSame( '', \AB_MCP_IT_Code::fassung( 'a', 'plugin', 'ab-it-aktiv' ), 'Not made on the live site.' );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/* ------------------------- F4 and F5 of «Pro-Klick»: the binding, the way back */

	/** The entry of the setting blogdescription as the report has it, for the list of the attrappe. */
	private static function setting(): array {
		return array(
			'kind'    => 'option',
			'subtype' => 'blogdescription',
			'staging' => array( 'ref' => 'blogdescription' ),
			'live'    => array( 'ref' => 'blogdescription' ),
		);
	}

	/** What the attrappe lists: the entries $list by key, one setting counted. */
	private static function listing_of( array $list ): array {
		return self::listing(
			array(),
			array(
				'list'   => $list,
				'groups' => array( 'settings' => 1 ),
				'new'    => array(),
				'gone'   => array(),
				'stay'   => 0,
			)
		);
	}

	/**
	 * R2 and test (iii) of «Pro-Klick», F4 (live_of() for names as keys,
	 * confirmed(), sentence 21 for what the entrance listed). Prüft, with a
	 * writer of settings by name and an entrance that lists the setting
	 * blogdescription: the question binds it by its name and the version of
	 * its value on the live site; confirmed() says no outside a step of the
	 * entrance and yes in the first step of the part code; then the live
	 * site changes it; in each later step confirmed() says no, the entrance
	 * does not write it, the value stays as the live site set it, and
	 * sentence 21 names it.
	 * Sonst: red at 3efc92a4, the ref of a name reads as 0 (nothing bound of
	 * the live site), there is no confirmed(), and sentence 17 counts it.
	 */
	public function testASettingTheLiveSiteChangedAfterTheQuestionStaysAndIsNamed(): void {
		$writers = new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		$before  = get_option( 'blogdescription' );
		try {
			self::assertTrue( \AB_MCP_Sync_Writers::register( 'option', \AB_MCP_Sync_Writers::WHOLE, PutLiveTestOptionWriter::class ) );
			self::new_pages( 1 );
			$entry = self::setting();
			self::entrance( self::listing_of( array( 'option|blogdescription' => $entry ) ) );
			$said                               = array();
			PutLiveTestEntrance::$parts['code'] = static function () use ( &$said, $entry ): string {
				$said[] = AB_MCP_Put_Live::confirmed( $entry );
				return 1 === count( $said ) ? 'step' : 'end';
			};
			$click = self::asked();
			$bound = $click['pro']['list']['option|blogdescription']['bound'];
			self::assertSame( 'blogdescription', $bound['ref'], 'Bound by its name.' );
			self::assertSame( hash( 'sha256', (string) wp_json_encode( $before ) ), $bound['live'] );
			self::assertFalse( AB_MCP_Put_Live::confirmed( $entry ), 'Not outside a step of the entrance.' );

			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertSame( array( true ), $said, 'As the question confirmed it.' );
			update_option( 'blogdescription', 'Live geändert' );
			self::put_live( (string) $click['print'], null, false );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertGreaterThan( 1, count( $said ) );
			self::assertNotContains( true, array_slice( $said, 1 ), 'Changed on the live site: no longer confirmed.' );
			self::assertSame( 'Live geändert', get_option( 'blogdescription' ) );
			self::assertSame( array( 'neu1' ), self::published() );
			self::assertSame( array( 'blogdescription' ), $click['named'] );
			$text = self::card();
			self::assertStringContainsString( 'Not replaced: blogdescription. It was changed on the live site after you confirmed.', $text );
			self::assertStringContainsString( self::waits( 1 ), $text, 'It is still only on the copy.' );
		} finally {
			$writers->setValue( null, $kept );
			update_option( 'blogdescription', $before );
		}
	}

	/**
	 * N3 (b) of «Pro-Klick», F4, B3 of the probe K1. Prüft, with a plugin
	 * only the copy has, listed by the entrance as a unit: the question
	 * binds both of its parts by part_hash() of the line of the copy (files
	 * and activation, also where the live site lacks it: B3) and nothing of
	 * the live site; confirmed() says yes in the step of the part code over
	 * the report of the question; the copy then gets another version of the
	 * plugin, and over the report of the fresh fetching confirmed() says no
	 * in every later step; it waits (sentence 17), sentence 21 does not name
	 * it.
	 * Sonst: red at 3efc92a4, the list binds nothing of code.
	 */
	public function testTheListBindsBothPartsOfAUnitTheLiveSiteLacks(): void {
		self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			$entry = array(
				'kind'    => 'environment',
				'subtype' => 'plugin',
				'ref'     => 'ab-it-inaktiv',
			);
			self::entrance( self::listing_of( array( 'plugin|ab-it-inaktiv' => $entry ) ) );
			$said = array();
			$ask  = static function () use ( &$said, $entry ): string {
				$said[] = AB_MCP_Put_Live::confirmed( $entry );
				return 'end';
			};
			PutLiveTestEntrance::$parts['code']    = $ask;
			PutLiveTestEntrance::$parts['content'] = $ask;
			$click = self::asked();
			$bound = $click['pro']['list']['plugin|ab-it-inaktiv']['bound'];
			self::assertSame( array( 'files', 'activation' ), array_keys( (array) $bound['staging'] ), (string) wp_json_encode( $bound ) );
			self::assertMatchesRegularExpression( '/^(sha256:)?[0-9a-f]{64}$/', (string) $bound['staging']['files'] );
			self::assertMatchesRegularExpression( '/^(sha256:)?[0-9a-f]{64}$/', (string) $bound['staging']['activation'], 'The part activation of the line of the copy (B3).' );
			self::assertSame( array( '', array() ), array( $bound['ref'], $bound['live'] ), 'Not on the live site.' );

			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertSame( array( true ), $said );
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.1.0' );
			self::put_live( (string) $click['print'], null, false );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertGreaterThan( 1, count( $said ) );
			self::assertNotContains( true, array_slice( $said, 1 ), 'Another version on the copy: no longer confirmed.' );
			self::assertSame( array(), $click['named'] );
			self::assertStringContainsString( self::waits( 1 ), self::card() );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * Test (v) of «Pro-Klick», N3 (a), F4 (T6: the compare of what goes
	 * with a piece). Prüft, with an entrance: the child the question counted
	 * gets a new featured image on the copy while round 1 goes on (what
	 * goes with it, single.with, as a pattern does); it waits for the next
	 * click, the new image with it, as without an entrance: the pieces are
	 * bound once, by the question, for the round of the entrance as well.
	 * Sonst: red where goes() leaves the compare of with out.
	 */
	public function testWithAnEntranceAPieceWhoseImageTheCopyChangedWaits(): void {
		$said = self::two_rounds(
			static function ( array $b ): void {
				$image = self::upload_b( 'neubild.jpg', 'image/jpeg', self::jpeg( 300, 200, array( 200, 40, 40 ) ), array( 'post_title' => 'Neubild' ), 'Ein neues Bild' );
				self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['kind'], 'key' => '_thumbnail_id', 'value' => (string) $image ) ) );
			},
			array(),
			self::listing( array( 'option|blogdescription' ) )
		);
		self::assertNotSame( array(), PutLiveTestEntrance::$steps, 'The rounds of the entrance.' );
		self::assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'title' => 'Neubild' ) ), 'The new image is not live.' );
		self::assertSame( array( 'eltern' ), self::published(), 'The child waits for the next click.' );
		self::assertSame( 'Live. Your visitors see it now.', end( $said ) );
	}

	/**
	 * F5 of «Pro-Klick» (N5; T6 «accept im Zustand des Rückwegs»; B1 of the
	 * probe K1). Prüft: the Undo asks accept_back() of the entrance for its
	 * run and plans its way back with the answer as it is; one the core
	 * refuses (not a list of numbers) leaves that run as it is, counted as
	 * not undone in full (sentence 26), not tried again with other numbers in
	 * this click, while the run of the chain goes back; «Undo» stays, as the
	 * next click asks anew. The begin of a way back takes
	 * the numbers as well (begin_run_back() to begin_for_person()): refused
	 * with what the core refuses, begun with the numbers of its steps.
	 * Sonst: red at 3efc92a4, accept_back() is never asked and the Undo is
	 * whole.
	 */
	public function testTheUndoPlansTheRunsOfTheEntranceWithAcceptBackAsItAnswers(): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'] ) ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu2' );
		$click                              = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		$pro = array_keys( $click['pro']['runs'] );
		self::assertCount( 1, $pro );
		$run = (int) $pro[0];

		PutLiveTestEntrance::$accept = array( 'x' );
		self::undo_all( (string) $click['print'] );
		self::assertContains( $run, PutLiveTestEntrance::$back, 'Asked for its run.' );
		$e = self::click_now();
		self::assertSame( 0, (int) $e['undone'], 'Not at its end: a run is left.' );
		self::assertSame( 1, AB_MCP_Transfer_All::undo_said( $e['undo'] )['unread'], 'Its plan refused that accept.' );
		self::assertSame( array( $run => 0 ), self::ways( array( $run ) ), 'Not tried again.' );
		self::assertSame( array( 'neu2' ), self::published(), 'The chain went back, the run of the entrance stays.' );
		$text = self::card();
		self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
		self::assertStringNotContainsString( 'Your live site is as it was before.', $text );
		self::assertStringContainsString( '· Undo', $text );

		$seqs = array();
		foreach ( (array) AB_MCP_Sync_Run::steps( $run ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$seqs[] = (int) $step['seq'];
			}
		}
		$plan = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run, 'accept' => $seqs ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$refused = AB_MCP_Transfer::begin_run_back( $run, (string) $plan['state'], true, null, array( 'x' ) );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertSame( 'ab_mcp_sync_revert_accept', $refused->get_error_code() );
		$way = AB_MCP_Transfer::begin_run_back( $run, (string) $plan['state'], true, null, $seqs );
		self::assertIsInt( $way, is_wp_error( $way ) ? $way->get_error_message() : '' );
		AB_MCP_Transfer::go_on( $way );
		self::assertSame( array(), self::published() );
	}

	/**
	 * B2 of the probe K1 (decision of the steering 20.12.: a limit, G2, not
	 * built; the sentence after «Undo» says it). Prüft: a new page the click
	 * put live, to which a new menu item of the live site points (it stays
	 * after the Undo, G2), stays published after the Undo, not in the trash;
	 * the line after «Undo» says so with the way («1 change could not be
	 * fully undone. More settings → Takeover shows which one and what to
	 * do.»), never «Undone. Your live site is as it was before.». The Undo is
	 * not at its end (L1-3): once the menu item is gone, the same Undo lays
	 * the page into the trash, and the card says that all is as before.
	 */
	public function testAPageAMenuItemStillPointsToStaysAndTheUndoSaysSoWithTheWay(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		self::assertSame( array( 'neu1' ), self::published() );
		$page = get_page_by_path( 'neu1' );
		self::assertInstanceOf( \WP_Post::class, $page );
		$menu = wp_create_nav_menu( 'B2 ' . wp_generate_password( 8, false ) );
		self::assertIsInt( $menu );
		try {
			$item = wp_update_nav_menu_item(
				$menu,
				0,
				array(
					'menu-item-object-id' => (int) $page->ID,
					'menu-item-object'    => 'page',
					'menu-item-type'      => 'post_type',
					'menu-item-status'    => 'publish',
					'menu-item-title'     => 'Neu 1',
				)
			);
			self::assertIsInt( $item );
			self::undo_all( (string) $click['print'] );
			self::assertSame( 0, (int) self::click_now()['undone'] );
			self::assertSame( array( 'neu1' ), self::published(), 'Published still: a menu item points to it.' );
			$text = self::card();
			self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
			self::assertStringNotContainsString( 'Your live site is as it was before.', $text );

			self::assertInstanceOf( \WP_Post::class, wp_delete_post( $item, true ) );
			self::undo_all( (string) $click['print'] );
			self::assertSame( array( array(), 'trash' ), array( self::published(), get_post_status( $page->ID ) ) );
			self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
			$text = self::card();
			self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
			self::assertStringNotContainsString( 'could not be fully undone', $text );
		} finally {
			wp_delete_nav_menu( $menu );
		}
	}

	/* -------------------------- after Codex and Prüfstelle 2 on 107682e2 (20.12.) */

	/** A step of the card with the fetcher of a copy of an older version (no environment, no code). */
	private static function put_older() {
		return AB_MCP_Put_Live::step( '', '', true, new SyncPickupOlderCopyFetcher() );
	}

	/** The steps of the page while the click goes on and does not stop, at most $max: how many. */
	private static function steps_until_end( int $max ): int {
		for ( $i = 0; $i < $max; $i++ ) {
			$e = self::click_now();
			if ( 'take' !== ( $e['phase'] ?? null ) || ! empty( $e['stop'] ) ) {
				return $i;
			}
			self::put();
		}
		return $max;
	}

	/** The entry of the unit ab-it-inaktiv as the report has it, for the list of the attrappe. */
	private static function unit(): array {
		return array(
			'kind'    => 'environment',
			'subtype' => 'plugin',
			'ref'     => 'ab-it-inaktiv',
		);
	}

	/**
	 * A after Codex on 107682e2 (Undo, later_of()). Prüft: the pair of the
	 * page the click put live names an earlier run as its last run, as a
	 * removal of Pro leaves its pair (set unclear, the run before kept);
	 * «Undo» takes the page back all the same, sentence 14: no later run
	 * wrote it.
	 * Sonst: red at 107682e2, the Undo reads another number as a later run
	 * and leaves the page live.
	 */
	public function testUndoTakesBackWhatAPairWithAnEarlierRunNames(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		self::assertSame( array( 'neu1' ), self::published() );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 1, $runs );
		$page = get_page_by_path( 'neu1' );
		$pair = \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $page->ID );
		self::assertIsArray( $pair );
		self::assertSame( $runs[0], (int) $pair['last_run'] );
		global $wpdb;
		$wpdb->update( AB_MCP_Sync_Schema::table( 'pairs' ), array( 'last_run' => $runs[0] - 1 ), array( 'id' => (int) $pair['id'] ) ); // phpcs:ignore WordPress.DB

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array( $runs[0] => 1 ), self::ways( $runs ) );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * A after Codex on 107682e2 (K5, confirmed()). Prüft, with a plugin only
	 * the copy has, listed by the entrance as a unit: a run of the entrance
	 * in round 1 makes it on the live site with the files of the copy (its
	 * runs() say so); in round 2, over a fresh fetching, confirmed() says
	 * yes for it (its activation as bound.staging.activation), and no once
	 * the live site holds other files of it.
	 * Sonst: red at 107682e2, the empty live ref of the question is never
	 * the one now: confirmed() says no in round 2.
	 */
	public function testAUnitTheClickMadeOnTheLiveSiteIsConfirmedForItsNextStep(): void {
		$b = self::new_pages( 2 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			$entry = self::unit();
			self::entrance(
				self::listing_of(
					array(
						'plugin|ab-it-inaktiv'     => $entry,
						'post|' . (int) $b['neu2'] => array( 'group' => 'design' ),
					)
				)
			);
			$take = self::take_piece( 'neu2' );
			$said = array();
			PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $take, $entry, &$said ) {
				if ( 1 !== (int) $click['round'] ) {
					$said[] = AB_MCP_Put_Live::confirmed( $entry );
					\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.1.0' );
					$said[] = AB_MCP_Put_Live::confirmed( $entry );
					return 'end';
				}
				$did = $take( $click, $keep );
				if ( 'wrote' === $did ) {
					// The run made the plugin on the live site as well.
					\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
					$runs                                      = array_keys( (array) self::click_now()['pro']['runs'] );
					PutLiveTestEntrance::$wrote[ max( $runs ) ] = array( 'plugin|ab-it-inaktiv' => true );
				}
				return $did;
			};
			$click = self::asked();
			self::assertSame( array( '', array() ), array( $click['pro']['list']['plugin|ab-it-inaktiv']['bound']['ref'], $click['pro']['list']['plugin|ab-it-inaktiv']['bound']['live'] ), 'Not on the live site at the question.' );
			self::put_live( (string) $click['print'] );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertArrayHasKey( 'plugin|ab-it-inaktiv', $click['pro']['took'] );
			self::assertSame( array( true, false ), $said, 'Made by the click: confirmed with the files of the copy, not with others.' );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * A after Codex on 107682e2 (the line after «Undo»). Prüft: what the
	 * line says comes from what the way back of a run did, not from its
	 * preview: a run taken back whole whose preview counted a change on
	 * the live site (as a name of a setting read as 0 did) says sentence
	 * 14.
	 * Sonst: red at 107682e2, «Undone, except for 1 change» after a way back
	 * that took everything back.
	 */
	public function testTheLineAfterUndoSaysWhatItsWayBackDid(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::undo_all( (string) $click['print'] );
		$e = self::click_now();
		self::assertGreaterThan( 0, (int) $e['undone'] );
		self::assertSame( array( 'back' ), array_column( $e['undo']['runs'], 'is' ) );
		self::assertSame( array(), self::published() );
		self::keep_click( array( 'undo' => array( 'runs' => array( 0 => array( 'changed' => 1 ) ) ) ) );
		$text = self::card();
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertStringNotContainsString( 'Undone, except for', $text );
	}

	/**
	 * A after Codex on ce0127a3 (the line after «Undo», one source). Prüft:
	 * a new page the click put live and the live site changed since stays
	 * after the Undo (not in the trash), and the line names it once, from
	 * what its way back did (a rest: sentence 26 with the way), not a second
	 * time from the preview as a change of the live site (sentence 15).
	 * Sonst: red at ce0127a3, «Undone, except for 1 change» and «1 change
	 * could not be fully undone» for the one page.
	 */
	public function testANewPageTheLiveSiteChangedSinceIsNamedOnceAfterTheUndo(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		$page = get_page_by_path( 'neu1' );
		self::assertInstanceOf( \WP_Post::class, $page );
		wp_update_post( wp_slash( array( 'ID' => (int) $page->ID, 'post_content' => 'Auf Live geändert.' ) ) );

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array( 'neu1' ), self::published(), 'Changed on the live site since: it stays.' );
		$text = self::card();
		self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
		self::assertStringNotContainsString( 'Undone, except for', $text );
		self::assertStringNotContainsString( 'Your live site is as it was before.', $text );
	}

	/**
	 * After «Take all back» (Codex and the reading of the ways to fail on
	 * 2f65527a). Prüft: a new page changed on the live site since stays when
	 * its takeover is taken back under «Takeover»; the Undo of the click
	 * finds that run taken back already, and the line names what it left.
	 * Sonst: «Undone. Your live site is as it was before.», with the page live.
	 */
	public function testAnUndoAfterTakeAllBackNamesWhatThatLeft(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		$page  = get_page_by_path( 'neu1' );
		self::assertInstanceOf( \WP_Post::class, $page );
		wp_update_post( wp_slash( array( 'ID' => (int) $page->ID, 'post_content' => 'Auf Live geändert.' ) ) );
		$print   = (string) AB_MCP_Transfer_All::put_chains( (string) $click['id'] )[0]['print'];
		$preview = AB_MCP_Transfer::view()['chain']['back']['preview'] ?? null;
		self::assertIsArray( $preview );
		self::until( static fn() => AB_MCP_Transfer_All::back( $print, (string) $preview['print'], true ), '/^Undone completely/' );
		self::assertSame( array( 'neu1' ), self::published(), 'Changed on the live site since: it stays.' );

		self::undo_all( (string) $click['print'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertSame( array( 'neu1' ), self::published() );
		$text = self::card();
		self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
		self::assertStringNotContainsString( 'Your live site is as it was before.', $text );
	}

	/** @return array<string,array{0:bool}> */
	public static function kept_undos(): array {
		return array(
			'its run is planned'    => array( true ),
			'its run did not read' => array( false ),
		);
	}

	/**
	 * The option of the chains does not read for one request (Codex on
	 * 2f65527a). Prüft: an Undo whose plan is kept and whose way back was not
	 * begun is not at its end in such a request; the button stays and the
	 * next one takes the page back. Sonst: undone, with the page live.
	 *
	 * @param bool $planned Whether the kept plan holds the run; else the run did not read then.
	 */
	#[DataProvider( 'kept_undos' )]
	public function testAnUndoIsNotAtItsEndWhereItsChainsDoNotRead( bool $planned ): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		$run   = self::click_runs( (string) $click['id'] )[0];
		$plan  = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::keep_click(
			array(
				'phase' => 'undone',
				'moved' => time(),
				'undo'  => array(
					'print'   => (string) $click['print'],
					'begun'   => time(),
					'moved'   => time(),
					'held'    => '',
					'code'    => '',
					'ids'     => $planned ? array() : array( $run ),
					'runs'    => $planned ? array( array( 'run' => $run, 'state' => (string) $plan['state'], 'way' => 0, 'is' => '' ) ) : array(),
					'gone'    => 0,
					'unread'  => $planned ? 0 : 1,
					'already' => 0,
					'later'   => array(),
					'left'    => 0,
					'anew'    => false,
				),
			)
		);
		add_filter( 'pre_option_' . AB_MCP_Transfer_All::OPTION, '__return_empty_array' );
		AB_MCP_Put_Live::undo( (string) $click['print'], true );
		remove_filter( 'pre_option_' . AB_MCP_Transfer_All::OPTION, '__return_empty_array' );
		if ( array() !== self::published() ) {
			self::assertSame( 0, (int) self::click_now()['undone'], 'The page is still live: no end.' );
		}
		self::undo_all( (string) $click['print'] );
		self::assertSame( array(), self::published() );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * A after Codex on ce0127a3 (the line after «Undo», a run of the code).
	 * Prüft, with a run of the entrance (the attrappe) shaped as Pro keeps a
	 * run of the code (its unit under code.units, objects empty;
	 * Pro class-sync-code-plan.php) and whose way back took it back whole:
	 * the line says sentence 14, even where its preview counted the plugin
	 * as a change of the live site (as the preview of a swap without a
	 * target in its journal does).
	 * Sonst: red at ce0127a3, «Undone, except for 1 change» after a way back
	 * that took the plugin back whole.
	 */
	public function testAPluginTakenBackWholeSaysTheLiveSiteIsAsBefore(): void {
		$b = self::new_pages( 1 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu1'] ) ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu1' );
		$click                              = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		$runs = array_map( 'intval', array_keys( (array) $click['pro']['runs'] ) );
		self::assertCount( 1, $runs );

		self::undo_all( (string) $click['print'] );
		$e = self::click_now();
		self::assertGreaterThan( 0, (int) $e['undone'] );
		self::assertSame( array( 'back' ), array_column( $e['undo']['runs'], 'is' ) );
		self::assertSame( array(), self::published() );

		// The run as Pro keeps a run of the code: its unit by the seq of its write step, no object.
		$run   = AB_MCP_Sync_Run::get( $runs[0] );
		$write = 0;
		foreach ( (array) AB_MCP_Sync_Run::steps( $runs[0] ) as $step ) {
			$write = 'write' === $step['op'] && 0 === $write ? (int) $step['seq'] : $write;
		}
		self::assertGreaterThan( 0, $write );
		$plan            = $run['plan'];
		$plan['objects'] = array();
		$plan['code']    = array(
			'env'      => array(),
			'packages' => array(),
			'units'    => array(
				array(
					'seq'     => $write,
					'op'      => 'swap',
					'kind'    => 'plugin',
					'ref'     => 'ab-it-inaktiv',
					'pair_id' => null,
				),
			),
		);
		global $wpdb;
		self::assertNotFalse( $wpdb->update( AB_MCP_Sync_Schema::table( 'runs' ), array( 'plan' => \AB_MCP_Sync_Canon::encode( $plan ) ), array( 'run_id' => $runs[0] ) ) ); // phpcs:ignore WordPress.DB
		self::assertSame( array(), AB_MCP_Sync_Run::get( $runs[0] )['plan']['objects'] );
		self::keep_click( array( 'undo' => array( 'runs' => array( 0 => array( 'changed' => 1 ) ) ) ) );

		$text = self::card();
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
		self::assertStringNotContainsString( 'Undone, except for', $text );
	}

	/**
	 * A1 of Prüfstelle 2 (kept(), undoable()). Prüft, with an entrance whose
	 * run took the only page over (no chain): the line offers «Undo» while
	 * the backups of that run are kept; once they are gone (past their
	 * period, no qualified close), it offers none, «Undo» changes nothing,
	 * and a new click no longer keeps that click.
	 * Sonst: red at 107682e2, a click with a run of its entrance is kept
	 * and offers «Undo» without end.
	 */
	public function testAClickWhoseRunsOfTheEntranceLostTheirBackupsIsNotKept(): void {
		$b = self::new_pages( 1 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu1'] ) ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu1' );
		$click                              = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertSame( array(), AB_MCP_Transfer_All::put_chains( (string) $click['id'] ), 'No chain.' );
		$runs = array_keys( (array) $click['pro']['runs'] );
		self::assertCount( 1, $runs );
		self::assertStringContainsString( '· Undo', self::card() );

		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$wpdb->update( $table, array( 'keep_until' => time() - 60, 'forward_closed_at' => 0 ), array( 'run_id' => (int) $runs[0] ) ); // phpcs:ignore WordPress.DB
		self::assertSame( 'gone', AB_MCP_Transfer::backups( AB_MCP_Sync_Run::get( (int) $runs[0] ), AB_MCP_Sync_Schema::backup_rows() )['state'] );
		self::assertStringNotContainsString( '· Undo', self::card() );
		$said = AB_MCP_Put_Live::undo( (string) $click['print'], true );
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertSame( 'ab_mcp_put_live_stale', $said->get_error_code() );
		self::assertSame( array( 'neu1' ), self::published() );

		PutLiveTestEntrance::$parts['code'] = null;
		self::put();
		wp_cache_delete( AB_MCP_Put_Live::OPTION, 'options' );
		self::assertCount( 1, (array) get_option( AB_MCP_Put_Live::OPTION, array() ), 'The new click only.' );
	}

	/**
	 * B1 of Prüfstelle 2, B after Codex on 107682e2 (since(), a list of
	 * parts). Prüft, with a plugin only the copy has, listed by the
	 * entrance as a unit: confirmed() says yes in the step over the report
	 * of the question; the copy then removes the plugin, and over the report
	 * of the fresh fetching confirmed() says no (no parts is not a smaller
	 * list of the same); it waits (sentence 17).
	 * Sonst: red at 107682e2, the empty list of parts passes the one-sided
	 * compare: an update confirmed becomes a removal.
	 */
	public function testAUnitTheCopyRemovedSinceIsNoLongerConfirmed(): void {
		self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			$entry = self::unit();
			self::entrance( self::listing_of( array( 'plugin|ab-it-inaktiv' => $entry ) ) );
			$said = array();
			$ask  = static function () use ( &$said, $entry ): string {
				$said[] = AB_MCP_Put_Live::confirmed( $entry );
				return 'end';
			};
			PutLiveTestEntrance::$parts['code']    = $ask;
			PutLiveTestEntrance::$parts['content'] = $ask;
			$click                                 = self::asked();
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertSame( array( true ), $said );
			\AB_MCP_IT_Code::remove( 'b', 'plugin', 'ab-it-inaktiv' );
			self::put_live( (string) $click['print'], null, false );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertGreaterThan( 1, count( $said ) );
			self::assertNotContains( true, array_slice( $said, 1 ), 'Gone from the copy: no longer confirmed.' );
			self::assertStringContainsString( self::waits( 1 ), self::card() );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * B2 of Prüfstelle 2 (context(), sentence 21). Prüft, with a plugin on
	 * both sites, listed by the entrance as a unit and bound by the question
	 * with its name on the live site: the rounds fetch from a copy of an
	 * older version (no environment in the report); at the end the plugin
	 * is not named as changed on the live site (sentence 21), it waits
	 * (sentence 17).
	 * Sonst: red at 107682e2, the empty environment reads as the unit gone
	 * from both sites, and sentence 21 names it.
	 */
	public function testAReportWithoutTheEnvironmentNamesNoUnitAsChangedOnTheLiveSite(): void {
		self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			self::entrance( self::listing_of( array( 'plugin|ab-it-inaktiv' => self::unit() ) ) );
			PutLiveTestEntrance::$parts['code'] = static fn(): string => 'end';
			$click                              = self::asked();
			self::assertSame( 'ab-it-inaktiv', $click['pro']['list']['plugin|ab-it-inaktiv']['bound']['ref'] );
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			for ( $i = 0; $i < 200 && 'take' === self::click_now()['phase'] && empty( self::click_now()['stop'] ); $i++ ) {
				self::put_older();
			}
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertSame( array(), $click['named'], 'Not named as changed on the live site.' );
			self::assertStringNotContainsString( 'Not replaced', self::card() );
			self::assertStringContainsString( self::waits( 1 ), self::card() );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/**
	 * B3 of Prüfstelle 2, B after Codex on 107682e2 (pro_found()). Prüft,
	 * with two new pages and an entrance that lists neu2: a request ended
	 * while a step of the entrance had begins kept; meanwhile the person
	 * took neu1 over by hand in its row (a takeover of one piece the list
	 * does not hold): the next step does not enter that run in the click,
	 * and «Undo» leaves it.
	 * Sonst: red at 107682e2, the run of the row is entered as a run of
	 * the entrance.
	 */
	public function testARowTakenOverByHandWhileAStepOfTheEntranceRanIsNotTheClicks(): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'] ) ) );
		$first                              = true;
		$take                               = self::take_piece( 'neu2' );
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( &$first, $take ) {
			if ( $first ) {
				$first = false;
				return 'step';
			}
			return $take( $click, $keep );
		};
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$in = self::entrance_now();
		self::keep_click(
			array(
				'pro' => array(
					'begins' => time(),
					'report' => (string) $in['report']['report_id'],
				),
			)
		);
		$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'neu1' ) ];
		$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		$hand = (int) $begun['run_id'];
		for ( $i = 0; $i < 10 && ! in_array( (string) AB_MCP_Sync_Run::get( $hand )['state'], AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			AB_MCP_Transfer::go_on( $hand );
		}
		self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $hand )['state'] );

		self::put();
		self::assertArrayNotHasKey( $hand, (array) self::click_now()['pro']['runs'], 'The run of the row is not the click\'s.' );
		self::put_live( (string) $click['print'], null, false );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertArrayNotHasKey( $hand, (array) $click['pro']['runs'] );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array( $hand => 0 ), self::ways( array( $hand ) ), 'The Undo leaves the run of the row.' );
		self::assertSame( array( 'neu1' ), self::published() );
	}

	/**
	 * B after Codex on 107682e2 (H1 with an entrance). Prüft, with two new
	 * pages and an entrance whose part code takes neu2 over: after it wrote,
	 * the chain begins only in a request after the one whose fetching ended,
	 * never in the same.
	 * Sonst: red at 107682e2, the request that ends the fetching begins the
	 * chain and its first piece.
	 */
	public function testWithAnEntranceTheChainNeverBeginsInTheRequestOfAFetching(): void {
		$b = self::new_pages( 2 );
		self::entrance( self::listing( array( 'post|' . (int) $b['neu2'] ) ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu2' );
		$click                              = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$both  = 0;
		$begun = 0;
		for ( $i = 0; $i < 200 && 'take' === self::click_now()['phase'] && empty( self::click_now()['stop'] ); $i++ ) {
			// A request fetches where the click fetches or a fetching of it stands.
			$e       = self::click_now();
			$fetches = ! empty( $e['fetch'] ) || ! empty( $e['pro']['fetch'] );
			$chains  = count( AB_MCP_Transfer_All::put_chains( (string) $click['id'] ) );
			self::put();
			$new    = count( AB_MCP_Transfer_All::put_chains( (string) $click['id'] ) ) > $chains;
			$both  += $new && $fetches ? 1 : 0;
			$begun += $new ? 1 : 0;
		}
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( 1, $begun, 'The chain of round 1 began.' );
		self::assertSame( 0, $both, 'Not in the request whose fetching ended (H1).' );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/**
	 * B after Codex on 107682e2 (the contract of step()). Prüft: a part of
	 * the entrance that answers no word of STEPS stops the click (sentence
	 * 16), asked once, never a step without end.
	 * Sonst: red at 107682e2, the answer counts as step and the part is
	 * asked again in every request.
	 */
	public function testAnAnswerOfTheEntranceOutsideTheContractStopsTheClick(): void {
		self::new_pages( 1 );
		self::entrance( self::listing( array( 'option|blogdescription' ) ) );
		PutLiveTestEntrance::$parts['code'] = static fn(): string => 'weiter';
		$click                              = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::steps_until_end( 20 );
		$e = self::click_now();
		self::assertNotEmpty( $e['stop'], 'Stopped.' );
		self::assertSame( '', (string) $e['held'] );
		self::assertSame( array( 'code 1' ), self::steps(), 'Asked once.' );
		self::assertStringContainsString( 'Stopped after 0 of 2 changes.', self::card() );
	}

	/**
	 * B after Codex on 107682e2 (confirmed(), the files on the live site
	 * read now). Prüft, with a plugin on both sites, listed by the entrance
	 * as a unit: confirmed() says yes in the step of the part code; the
	 * live site then gets other files of it after the fetching (the report
	 * still holds the old ones), and confirmed() says no in the same step.
	 * Sonst: red at 107682e2, confirmed() reads the files of the live site
	 * only from the report: a change after the fetching would be replaced.
	 */
	public function testAUnitTheLiveSiteChangedAfterTheFetchingIsNotConfirmed(): void {
		self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.1.0' );
			$entry = self::unit();
			self::entrance( self::listing_of( array( 'plugin|ab-it-inaktiv' => $entry ) ) );
			$said                               = array();
			PutLiveTestEntrance::$parts['code'] = static function () use ( &$said, $entry ): string {
				if ( array() === $said ) {
					$said[] = AB_MCP_Put_Live::confirmed( $entry );
					\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.1.0' );
					$said[] = AB_MCP_Put_Live::confirmed( $entry );
				}
				return 'end';
			};
			$click = self::asked();
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertSame( array( true, false ), $said );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/* --------------------- the end of the Undo as a rule («bau-undo-ende», 20.12.) */

	/** The run of the chains of the click $id that wrote the page of B $staging. */
	private static function run_of_page( string $id, int $staging ): int {
		foreach ( self::click_runs( $id ) as $run ) {
			foreach ( (array) ( AB_MCP_Sync_Run::get( $run )['plan']['objects'] ?? array() ) as $object ) {
				if ( (string) $staging === (string) ( $object['staging_ref'] ?? '' ) ) {
					return $run;
				}
			}
		}
		self::fail( 'No run of the click wrote ' . $staging );
	}

	/**
	 * The run $run_id as Pro keeps a run of the code that made the font file
	 * $name on the live site (as testAPluginTakenBackWholeSaysTheLiveSiteIsAsBefore
	 * shapes one): its unit by the seq of its write step, no object.
	 */
	private static function as_font_run( int $run_id, string $name ): void {
		$write = 0;
		foreach ( (array) AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			$write = 'write' === $step['op'] && 0 === $write ? (int) $step['seq'] : $write;
		}
		self::assertGreaterThan( 0, $write );
		$plan            = AB_MCP_Sync_Run::get( $run_id )['plan'];
		$plan['objects'] = array();
		$plan['code']    = array(
			'env'      => array(),
			'packages' => array(),
			'units'    => array(
				array(
					'seq'     => $write,
					'op'      => 'create',
					'kind'    => 'font',
					'ref'     => $name,
					'pair_id' => null,
				),
			),
		);
		global $wpdb;
		self::assertNotFalse( $wpdb->update( AB_MCP_Sync_Schema::table( 'runs' ), array( 'plan' => \AB_MCP_Sync_Canon::encode( $plan ) ), array( 'run_id' => $run_id ) ) ); // phpcs:ignore WordPress.DB
		self::assertArrayHasKey( 'code', AB_MCP_Sync_Run::get( $run_id )['plan'] );
	}

	/**
	 * Punkt 1 (a) of «bau-undo-ende» (the steering 20.12.2026: the Undo of a
	 * click ends only where a fresh plan after the end of its last way back
	 * has no run left, as anew in undo_one(); a rule, not a case of fonts).
	 * Prüft the case of a new font: of the two runs of the click, the one of
	 * neu1 stands for its family and faces, the one of neu2 is shaped as Pro
	 * keeps the run of the code that made its font file, whose way back the
	 * entrance of the code (PutLiveTestFontWayBack) plans only once no face
	 * names the file (neu1 gone). «Undo»: the run of the contents is the only
	 * one its first plan takes; after its way back the Undo plans anew in
	 * the same step, takes the run of the code back in the next, and only
	 * then ends: the font file is gone, neu1 in the trash, each run once,
	 * nothing open.
	 * Sonst: red at 025f84e3, the Undo ends with the way back of the run of
	 * the contents, and the font file stays on the live site.
	 */
	public function testTheUndoOfANewFontEndsOnlyOnceAFreshPlanAfterItsLastWayBackHasNoRun(): void {
		$b     = self::new_pages( 2 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['rounds'] ) ) );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		$faces = self::run_of_page( (string) $click['id'], (int) $b['neu1'] );
		$font  = self::run_of_page( (string) $click['id'], (int) $b['neu2'] );
		self::as_font_run( $font, 'ab-it-schrift.woff2' );
		$dir = wp_get_font_dir()['path'];
		self::assertTrue( wp_mkdir_p( $dir ) );
		PutLiveTestFontWayBack::$file = $dir . '/ab-it-schrift.woff2';
		PutLiveTestFontWayBack::$face = (int) get_page_by_path( 'neu1' )->ID;
		self::assertNotFalse( file_put_contents( PutLiveTestFontWayBack::$file, 'wOF2 ab-it' ) );
		\AB_MCP_Sync_Revert::admit( array( PutLiveTestFontWayBack::class, 'back' ) );

		$said = self::undo_all( (string) $click['print'] );
		self::assertSame( array(), array_filter( $said, 'is_wp_error' ) );
		$e = self::click_now();
		self::assertGreaterThan( 0, PutLiveTestFontWayBack::$refused, 'The first plan took the run of the contents alone.' );
		self::assertSame( array( $faces, $font ), array_map( 'intval', array_column( $e['undo']['runs'], 'run' ) ), 'The faces first, then the font file.' );
		self::assertSame( array( 'back', 'back' ), array_column( $e['undo']['runs'], 'is' ) );
		self::assertSame( array( $faces => 1, $font => 1 ), self::ways( array( $faces, $font ) ), 'Each run once.' );
		self::assertGreaterThan( 0, (int) $e['undone'] );
		self::assertFalse( AB_MCP_Transfer_All::undo_said( $e['undo'] )['open'] );
		self::assertFileDoesNotExist( PutLiveTestFontWayBack::$file, 'The font file is gone.' );
		self::assertNotContains( 'neu1', self::published(), 'The faces are gone.' );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ), 'A second Undo does nothing.' );
		self::assertSame( array( $faces => 1, $font => 1 ), self::ways( array( $faces, $font ) ) );
	}

	/**
	 * Punkt 1 (b) of «bau-undo-ende». Prüft: an Undo without such a run that
	 * is planned only after the last way back (two new pages, two runs, each
	 * planned at once) ends as before: one step a run, the end in the step of
	 * its last way back, both pages in the trash, sentence 14.
	 * Sonst: green at 025f84e3 as well (the case before the rule); red where
	 * the fresh plan after the last way back cost a step of its own.
	 */
	public function testAnUndoWithoutARunPlannedLaterEndsInTheStepOfItsLastWayBack(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'] );
		$runs = self::click_runs( (string) $click['id'] );
		self::assertCount( 2, $runs );

		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		$e = self::click_now();
		self::assertSame( array( 'back', '' ), array_column( $e['undo']['runs'], 'is' ), 'One run a step.' );
		self::assertSame( 0, (int) $e['undone'] );
		self::assertTrue( AB_MCP_Transfer_All::undo_said( $e['undo'] )['open'] );
		self::assertSame( '', AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		$e = self::click_now();
		self::assertSame( array( 'back', 'back' ), array_column( $e['undo']['runs'], 'is' ) );
		self::assertGreaterThan( 0, (int) $e['undone'], 'The end in the step of the last way back.' );
		self::assertFalse( AB_MCP_Transfer_All::undo_said( $e['undo'] )['open'] );
		self::assertSame( array_fill_keys( $runs, 1 ), self::ways( $runs ) );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/** The plugin ab-it-inaktiv switched on on $site, in a process of the site. */
	private static function switch_on( string $site ): void {
		$done = \AB_MCP_IT_Process::calls(
			$site,
			array(
				'calls' => array(
					array(
						'call'   => 'activate_plugin',
						'args'   => array( 'ab-it-inaktiv/ab-it-inaktiv.php' ),
						'as'     => 'on',
						'expect' => 'result',
					),
				),
			)
		);
		self::assertNull( $done['results']['on'], (string) wp_json_encode( $done['results'] ) );
	}

	/** Whether the run on the live site switched the plugin on: both cases of Punkt 3. */
	public static function switched(): array {
		return array(
			'not switched on' => array( false ),
			'switched on'     => array( true ),
		);
	}

	/**
	 * Punkt 3 of «bau-undo-ende» (the steering 20.12.2026 16:2x, Nachtrag 8
	 * of K5): a unit the click made on the live site whose activation there
	 * is not the one the question bound of the copy (bound.staging.
	 * activation) waits (sentence 17). Prüft, with the plugin ab-it-inaktiv
	 * only on the copy and running there, listed by the entrance as a unit:
	 * a run of the entrance in round 1 makes it on the live site (its runs()
	 * say so), switched on there or not; the part code of round 2 does
	 * nothing more. The click ends; not switched on, the plugin counts in
	 * sentence 17 beside the unclear pairs; switched on as on the copy, it
	 * does not.
	 * Sonst: red at 025f84e3 (not switched on), sentence 17 counts the
	 * unclear pairs only: a unit the click took never waits.
	 */
	#[DataProvider( 'switched' )]
	public function testAUnitTheClickMadeWaitsWhereItIsNotSwitchedOnAsOnTheCopy( bool $on ): void {
		$b = self::new_pages( 1 );
		\AB_MCP_IT_Code::clear();
		try {
			\AB_MCP_IT_Code::put( 'b', 'plugin', 'ab-it-inaktiv', '1.0.0' );
			self::switch_on( 'b' );
			$entry = self::unit();
			self::entrance(
				self::listing_of(
					array(
						'plugin|ab-it-inaktiv'     => $entry,
						'post|' . (int) $b['neu1'] => array( 'group' => 'design' ),
					)
				)
			);
			$take                               = self::take_piece( 'neu1' );
			PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $take, $on ) {
				if ( 1 !== (int) $click['round'] ) {
					return 'end';
				}
				$did = $take( $click, $keep );
				if ( 'wrote' === $did ) {
					// The run made the plugin on the live site as well.
					\AB_MCP_IT_Code::put( 'a', 'plugin', 'ab-it-inaktiv', '1.0.0' );
					if ( $on ) {
						self::switch_on( 'a' );
					}
					$runs                                       = array_keys( (array) self::click_now()['pro']['runs'] );
					PutLiveTestEntrance::$wrote[ max( $runs ) ] = array( 'plugin|ab-it-inaktiv' => true );
				}
				return $did;
			};
			$click = self::asked();
			$bound = $click['pro']['list']['plugin|ab-it-inaktiv']['bound'];
			self::assertSame( '', $bound['ref'], 'Not on the live site at the question.' );
			self::assertNotSame( '', (string) ( $bound['staging']['activation'] ?? '' ), 'Its activation on the copy is bound.' );
			self::put_live( (string) $click['print'] );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertEmpty( $click['stop'] );
			self::assertArrayHasKey( 'plugin|ab-it-inaktiv', $click['pro']['took'] );
			self::assertSame( $on ? array() : array( 'plugin|ab-it-inaktiv' => true ), $click['open'] );
			self::assertSame( ( $on ? 0 : 1 ) + self::UNCLEAR, self::left_now() );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/* ------------------ what the card says at the end of a click */

	/** The newest click and its chain as they stand after the tab was closed ten minutes ago: both rest. */
	private static function tab_closed(): void {
		$old = time() - AB_MCP_Transfer_All::FRESH - 60;
		self::keep_click( array( 'moved' => $old ) );
		$chains = self::chains();
		if ( isset( $chains[0] ) ) {
			$chains[0]['moved'] = $old;
			update_option( AB_MCP_Transfer_All::OPTION, $chains, false );
		}
	}

	/** The next step of the open run $run of the click, as the person: its state. */
	private static function next_step( int $run ): string {
		$next = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => $run ) ) );
		self::assertIsArray( $next, is_wp_error( $next ) ? $next->get_error_message() : '' );
		return (string) $next['step']['state'];
	}

	/**
	 * The end of a click, 1 (a chain). Prüft, with two new pages, the first
	 * live and the run of the second left open by a closed tab: before that
	 * run wrote the card says «Stopped after 1 of 2 changes.», after its page
	 * is written «Stopped after 2 of 2 changes.», while took and seen of the
	 * click stay as they are (the run is not closed); then the click goes on
	 * to its end, each page once: took holds two, the line says «(2
	 * changes)».
	 * Sonst: red at 8a30c71e, what the open run wrote is not counted.
	 */
	public function testAClickThatStoppedCountsWhatItsOpenRunWrote(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		$k = self::next_piece();
		self::keep_piece( 0, $k, array( 'begins' => time() ) );
		$run = self::begin_piece( $k );
		self::keep_piece( 0, $k, array( 'run' => $run ) );
		self::assertSame( 'done', self::next_step( $run ), 'The check.' );
		self::tab_closed();
		self::assertStringContainsString( 'Stopped after 1 of 2 changes.', self::card(), 'The open run wrote nothing yet.' );
		self::assertSame( 'done', self::next_step( $run ), 'The page written.' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		$before = self::click_now();
		self::assertStringContainsString( 'Stopped after 2 of 2 changes.', self::card() );
		self::assertSame( $before, self::click_now(), 'The card keeps nothing.' );
		self::assertCount( 1, $before['took'] );
		self::assertArrayNotHasKey( $run, $before['seen'], 'An open run is not read as closed.' );

		self::put_live( (string) $click['print'], null, false );
		$e = self::click_now();
		self::assertSame( 'done', $e['phase'], (string) wp_json_encode( array( $e['held'], $e['rounds'] ) ) );
		self::assertCount( 2, $e['took'], 'Each page once.' );
		self::assertArrayHasKey( $run, $e['seen'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
		self::assertStringContainsString( '(2 changes)', self::card() );
	}

	/** A step of $run beside its own as a run of the code holds one: it writes, in $state. */
	private static function code_step( int $run, int $seq, string $state ): void {
		global $wpdb;
		self::assertSame( 1, $wpdb->insert( AB_MCP_Sync_Schema::table( 'steps' ), array( 'run_id' => $run, 'seq' => $seq, 'op' => 'write', 'state' => $state, 'time' => time() ) ) ); // phpcs:ignore WordPress.DB
	}

	/** The plan of the run $run_id as $plan. */
	private static function keep_plan( int $run_id, array $plan ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->update( AB_MCP_Sync_Schema::table( 'runs' ), array( 'plan' => \AB_MCP_Sync_Canon::encode( $plan ) ), array( 'run_id' => $run_id ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * A click with the one page $slug and an entrance that lists $list, stopped by
	 * a closed tab after its entrance began a run and before a step of it,
	 * the run shaped as Pro keeps one of the code: $units under code.units,
	 * no object. The click, the run and the plan it began with; its part code
	 * goes on with the page.
	 *
	 * @return array{0:array,1:int,2:array}
	 */
	private static function click_with_an_open_run_of_code( array $list, array $units, string $slug = 'neu1' ): array {
		$run  = 0;
		$take = self::take_piece( $slug );
		self::entrance( self::listing_of( $list ) );
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( &$run, $take, $slug ) {
			if ( $run > 0 ) {
				return $take( $click, $keep );
			}
			// The run begun and kept; the tab is closed before its first step.
			$in    = self::entrance_now();
			$piece = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, $slug ) ];
			$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $piece['n'], (string) $piece['form'], true );
			self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
			$run = (int) $begun['run_id'];
			self::assertTrue( $keep( $run ) );
			return 'step';
		};
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::assertGreaterThan( 0, $run );
		$plan = AB_MCP_Sync_Run::get( $run )['plan'];
		self::keep_plan(
			$run,
			array(
				'objects' => array(),
				'code'    => array(
					'env'      => array(),
					'packages' => array(),
					'units'    => $units,
				),
			) + $plan
		);
		self::tab_closed();
		return array( $click, $run, $plan );
	}

	/**
	 * The end of a click, 1 (a run of the code of the entrance). Prüft, with
	 * an open run of the entrance shaped as Pro keeps one of the code (its
	 * units under code.units, no object) that a closed tab left: with no
	 * unit written the card says «Stopped after 0 of 4 changes.» (what is
	 * only staged, still planned or not in the confirmed list counts not); with a
	 * plugin swapped 1, with the theme chosen as well 2; took and seen stay
	 * empty, the entrance is not asked for the open run. Then the click goes
	 * on: once the run is closed, what runs() says counts, each once.
	 * Sonst: red at 8a30c71e, «Stopped after 0 of 4 changes.» after a plugin
	 * went live.
	 */
	public function testAClickThatStoppedCountsTheUnitsItsOpenRunWrote(): void {
		$b    = self::new_pages( 1 );
		$unit = static fn( int $seq, string $op, string $kind, string $ref, string $does ): array => array(
			'seq'     => $seq,
			'op'      => $op,
			'unit_op' => $does,
			'kind'    => $kind,
			'ref'     => $ref,
			'pair_id' => null,
		);
		list( $click, $run, $plan ) = self::click_with_an_open_run_of_code(
			array(
				'plugin|ab-it-inaktiv'      => self::unit(),
				'plugin|ab-it-zwei'         => array( 'ref' => 'ab-it-zwei' ) + self::unit(),
				'theme_choice|theme_choice' => array(
					'kind'    => 'environment',
					'subtype' => 'theme_choice',
					'ref'     => 'theme_choice',
				),
			),
			array(
				$unit( 91, 'stage', 'plugin', 'ab-it-inaktiv', 'update' ),
				$unit( 92, 'swap', 'plugin', 'ab-it-inaktiv', 'update' ),
				$unit( 93, 'theme_choice', 'theme', 'ab-it-thema', 'theme_choice' ),
				$unit( 94, 'swap', 'plugin', 'ab-it-zwei', 'update' ),
				$unit( 95, 'swap', 'plugin', 'ab-it-fremd', 'update' ),
			)
		);
		self::code_step( $run, 91, 'done' );
		self::code_step( $run, 94, 'planned' );
		self::code_step( $run, 95, 'done' );
		self::assertStringContainsString( 'Stopped after 0 of 4 changes.', self::card(), 'No unit of the list written.' );
		self::code_step( $run, 92, 'done' );
		self::assertStringContainsString( 'Stopped after 1 of 4 changes.', self::card(), 'The plugin is live.' );
		self::code_step( $run, 93, 'done' );
		self::assertStringContainsString( 'Stopped after 2 of 4 changes.', self::card(), 'The theme as well.' );
		$e = self::click_now();
		self::assertSame( array( array(), array() ), array( $e['pro']['took'], $e['pro']['seen'] ), 'Not read as closed.' );

		// On with the click: the run to its end, then what runs() says of it.
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d AND seq > 90', $run ) ); // phpcs:ignore WordPress.DB
		self::keep_plan( $run, $plan );
		PutLiveTestEntrance::$wrote[ $run ] = array(
			'plugin|ab-it-inaktiv'      => true,
			'theme_choice|theme_choice' => true,
		);
		self::put_live( (string) $click['print'], null, false );
		$e = self::click_now();
		self::assertSame( 'done', $e['phase'], (string) wp_json_encode( array( $e['held'], $e['pro'] ) ) );
		self::assertEqualsCanonicalizing( array( 'plugin|ab-it-inaktiv', 'theme_choice|theme_choice', 'post|' . (int) $b['neu1'] ), array_keys( $e['pro']['took'] ), 'Each once.' );
		self::assertSame( array( $run => true ), $e['pro']['seen'] );
		self::assertStringContainsString( '(3 changes)', self::card() );
	}

	/** The step $seq of $run in $state now, with $result. */
	private static function keep_step( int $run, int $seq, string $state, ?array $result = null ): void {
		global $wpdb;
		self::assertNotFalse( $wpdb->update( AB_MCP_Sync_Schema::table( 'steps' ), array( 'state' => $state, 'result' => null === $result ? null : \AB_MCP_Sync_Canon::encode( $result ) ), array( 'run_id' => $run, 'seq' => $seq ) ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * The end of a click, 1 (a unit written in part). Prüft, with a plugin
	 * the copy removed, which ran on the live site, and the run of the click
	 * that stopped: turned off, its removal still planned, then refused, then
	 * unclear, the plugin is no change that went live: «Stopped after 0 of 2
	 * changes.», with the way to go on and the way back in the same sentence,
	 * «To take back what went live, click Undo.», and «Undo» beside it. Once
	 * its last step is done it counts, 1 of 2. What steers the rounds stays
	 * as it was: read as closed (wrote() without $whole), an object counts by
	 * its first step, also an unclear one.
	 * Sonst: red at 27f2f93d, «Stopped after 1 of 2 changes.» for a plugin
	 * that is still there.
	 */
	public function testAUnitWrittenInPartIsNoChangeThatWentLiveYet(): void {
		self::new_pages( 1 );
		$unit = static fn( int $seq, string $op ): array => array(
			'seq'     => $seq,
			'op'      => $op,
			'unit_op' => $op,
			'kind'    => 'plugin',
			'ref'     => 'ab-it-inaktiv',
			'pair_id' => null,
		);
		list( , $run, $plan ) = self::click_with_an_open_run_of_code( array( 'plugin|ab-it-inaktiv' => self::unit() ), array( $unit( 91, 'deactivate' ), $unit( 92, 'remove' ) ) );
		self::code_step( $run, 91, 'done' );
		self::code_step( $run, 92, 'planned' );
		foreach ( array(
			'planned' => array( 'planned', null ),
			'refused' => array( 'failed', array( 'message' => 'Refused.' ) ),
			'unclear' => array( 'unclear', array( 'live_ref' => 7 ) ),
		) as $case => list( $state, $result ) ) {
			self::keep_step( $run, 92, $state, $result );
			self::assertStringContainsString( 'Stopped after 0 of 2 changes. To go on, click Put this state live. To take back what went live, click Undo. Undo', self::card(), $case );
		}
		self::keep_step( $run, 92, 'done' );
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. To go on, click Put this state live. To take back what went live, click Undo. Undo', self::card() );

		// An object in two steps, the second unclear: whole for no card, written for the rounds.
		$page = array( 'kind' => 'post', 'staging_ref' => (string) $plan['objects'][0]['staging_ref'] );
		self::keep_plan( $run, array( 'objects' => array( array( 'seq' => 91 ) + $page, array( 'seq' => 92 ) + $page ) ) + $plan );
		$wrote = new \ReflectionMethod( AB_MCP_Put_Live::class, 'wrote' );
		$key   = 'post|' . $page['staging_ref'];
		foreach ( array( 'planned' => null, 'unclear' => array( 'live_ref' => 7 ) ) as $state => $result ) {
			self::keep_step( $run, 92, $state, $result );
			self::assertSame( array( array(), array( $key => true ) ), array( $wrote->invoke( null, AB_MCP_Sync_Run::get( $run ), true ), $wrote->invoke( null, AB_MCP_Sync_Run::get( $run ) ) ), $state );
		}
		self::keep_step( $run, 91, 'planned' );
		self::assertSame( array( array(), array( $key => true ) ), array( $wrote->invoke( null, AB_MCP_Sync_Run::get( $run ), true ), $wrote->invoke( null, AB_MCP_Sync_Run::get( $run ) ) ), 'Only an unclear one.' );
	}

	/**
	 * A click whose one run is of the entrance ($class) and shaped as Pro
	 * keeps a run of the code: the units eins (its files, step 91, its
	 * switching, step 92, and its stage, step 90) and zwei (step 93), each a
	 * file of the live site as the click wrote it; beside it $pages - 1 pages
	 * its chain put live: the click and the run of the entrance.
	 *
	 * @return array{0:array,1:int}
	 */
	private static function click_with_units( string $class, int $pages = 1 ): array {
		$b = self::new_pages( $pages );
		PutLiveTestEntrance::reset();
		PutLiveTestEntrance::$listed = self::listing( array( 'post|' . (int) $b['neu1'] ) );
		self::assertTrue( AB_MCP_Put_Live::admit( $class ) );
		PutLiveTestEntrance::$parts['code'] = self::take_piece( 'neu1' );
		$click                              = self::asked();
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		$runs = array_map( 'intval', array_keys( (array) $click['pro']['runs'] ) );
		self::assertCount( 1, $runs );
		$unit = static fn( int $seq, string $op, string $ref ): array => array(
			'seq'     => $seq,
			'op'      => $op,
			'unit_op' => 'update',
			'kind'    => 'plugin',
			'ref'     => $ref,
			'pair_id' => null,
		);
		self::keep_plan(
			$runs[0],
			array(
				'objects' => array(),
				'code'    => array(
					'env'      => array(),
					'packages' => array(),
					'units'    => array( $unit( 91, 'swap', 'eins' ), $unit( 92, 'activate', 'eins' ), $unit( 93, 'swap', 'zwei' ), $unit( 90, 'stage', 'eins' ) ),
				),
			) + AB_MCP_Sync_Run::get( $runs[0] )['plan']
		);
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d', $runs[0] ) ); // phpcs:ignore WordPress.DB
		$dir = wp_upload_dir()['basedir'];
		self::assertTrue( wp_mkdir_p( $dir ) );
		foreach ( array( 90 => 'eins', 91 => 'eins', 92 => 'eins', 93 => 'zwei' ) as $seq => $name ) {
			self::code_step( $runs[0], $seq, 'done' );
			PutLiveTestUnitWayBack::$files[ $seq ] = $dir . '/ab-it-einheit-' . $name . '.txt';
			self::assertNotFalse( file_put_contents( PutLiveTestUnitWayBack::$files[ $seq ], PutLiveTestUnitWayBack::WROTE ) );
		}
		\AB_MCP_Sync_Revert::admit( array( PutLiveTestUnitWayBack::class, 'back' ) );
		return array( $click, $runs[0] );
	}

	/** A second run of the click, after $run and closed, that switched eins on (step 94), as the round after the one that made a plugin, and with $more made drei (step 95): the run. */
	private static function switched_in_a_second_run( int $run, bool $more = false ): int {
		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE run_id = %d", $run ), ARRAY_A ); // phpcs:ignore WordPress.DB
		unset( $row['run_id'] );
		self::assertSame( 1, $wpdb->insert( $table, $row ) ); // phpcs:ignore WordPress.DB
		$next                  = (int) $wpdb->insert_id;
		$plan                  = AB_MCP_Sync_Run::get( $next )['plan'];
		$plan['code']['units'] = array_merge( array( array( 'seq' => 94 ) + $plan['code']['units'][1] ), $more ? array( array( 'seq' => 95, 'ref' => 'drei' ) + $plan['code']['units'][2] ) : array() );
		self::keep_plan( $next, $plan );
		self::code_step( $next, 94, 'done' );
		PutLiveTestUnitWayBack::$files[94] = PutLiveTestUnitWayBack::$files[91];
		if ( $more ) {
			self::code_step( $next, 95, 'done' );
			PutLiveTestUnitWayBack::$files[95] = str_replace( 'zwei', 'drei', PutLiveTestUnitWayBack::$files[93] );
			self::assertNotFalse( file_put_contents( PutLiveTestUnitWayBack::$files[95], PutLiveTestUnitWayBack::WROTE ) );
		}
		self::keep_click( array( 'pro' => array( 'runs' => array( $next => 'code' ) ) ) );
		return $next;
	}

	/** The newest click as before its «Undo», where that took nothing back. */
	private static function undo_anew(): void {
		self::keep_click( array( 'phase' => 'done', 'undo' => null, 'undone' => 0 ) );
	}

	/** What $fn gives while the steps of $run do not read once $from() says so: the database answers with an error. */
	private static function steps_unread( int $run, callable $from, callable $fn ) {
		global $wpdb;
		$break = static function ( $query ) use ( $run, $from ) {
			$steps = str_starts_with( (string) $query, 'SELECT * FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = ' . $run . ' ORDER BY' );
			return $steps && $from() ? 'SELECT ab_it_unread' : $query;
		};
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		try {
			return $fn();
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $quiet );
		}
	}

	/** What the units hold now: eins, zwei. */
	private static function units_now(): array {
		return array( file_get_contents( PutLiveTestUnitWayBack::$files[91] ), file_get_contents( PutLiveTestUnitWayBack::$files[93] ) );
	}

	/**
	 * The end of a click, 2 (one unit). Prüft, with an entrance that has
	 * changed_since(): of two units the click wrote, a person changed one on
	 * the live site since: «Undo» leaves it as it is, with every step of it,
	 * and takes the other back, as the page its chain put live (of whose run
	 * the method is not asked); the line says «Undone, except for 1 change: it
	 * was edited on the live site since then and stays as it is.».
	 * Sonst: red at 8a30c71e, the work by hand is replaced by the version
	 * before the click, and the line says «Undone. Your live site is as it was
	 * before.».
	 */
	public function testUndoLeavesAUnitChangedByHandSinceTheClick(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class, 2 );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		self::undo_all( (string) $click['print'] );
		$e = self::click_now();
		self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertCount( 2, $e['undo']['runs'] );
		self::assertNotContains( 'neu2', self::published(), 'The page of the chain went back.' );
		self::assertGreaterThan( 0, (int) $e['undone'] );
		self::assertSame( array( array( 93 ) ), array_column( $e['undo']['runs'], 'steps' ), 'Planned without the steps named.' );
		self::assertSame( array( $run ), array_values( array_unique( PutLiveTestEntranceSince::$asked ) ), 'Asked for its run only.' );
		$text = self::card();
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
		self::assertStringNotContainsString( 'as it was before', $text );
	}

	/**
	 * The end of a click, 2 (every unit). Prüft: where a person changed both
	 * units since, no way back begins, both stay, the Undo is at its end, and
	 * the line says «Undone, except for 2 changes» (a unit once, whatever its
	 * steps). The same where the plan of the way back itself finds no step for
	 * them (ab_mcp_sync_revert_nothing): what is left out is never said as
	 * taken back already; where a second run of the click wrote one of them
	 * too (a plugin made in one, switched on in the next); and where a page
	 * its chain put live goes back, also in the plan after that way back.
	 * Sonst: red at 8a30c71e as above.
	 */
	#[DataProvider( 'silent' )]
	public function testUndoOfARunWhoseEveryUnitWasChangedSaysSo( bool $silent, bool $two, int $pages = 1 ): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class, $pages );
		if ( $two ) {
			self::switched_in_a_second_run( $run );
		}
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		file_put_contents( PutLiveTestUnitWayBack::$files[93], 'by hand as well' );
		PutLiveTestUnitWayBack::$silent = $silent;
		self::undo_all( (string) $click['print'] );
		$e = self::click_now();
		self::assertSame( array( 'by hand', 'by hand as well' ), self::units_now() );
		self::assertGreaterThan( 0, (int) $e['undone'] );
		self::assertCount( $pages - 1, $e['undo']['runs'] );
		self::assertSame( array( $run => 0 ), self::ways( array( $run ) ) );
		$text = self::card();
		self::assertStringContainsString( 'Undone, except for 2 changes: they were edited on the live site since then and stay as they are.', $text );
		self::assertStringNotContainsString( 'as it was before', $text );
	}

	/** Whether the plan of the way back finds no step for the units changed since, whether a second run wrote one of them too, and how many pages the click put live. */
	public static function silent(): array {
		return array(
			'every step left out'    => array( false, false ),
			'the plan finds no step' => array( true, false ),
			'in two runs'            => array( false, true ),
			'beside a page'          => array( false, false, 2 ),
		);
	}

	/**
	 * The end of a click, 2 (one unit in two runs). Prüft: one run of the
	 * click made the units eins and zwei, the next switched eins on; a person
	 * changed eins since. «Undo» takes zwei back alone: the first run goes
	 * back without eins, the second not at all, or, where it made another
	 * unit too, also without eins; the line counts eins once. An Undo an
	 * older version kept (how many, not which) keeps its number.
	 * Sonst: red at 27f2f93d, «Undone, except for 2 changes», once for what
	 * the first run left and once for the second.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAUnitTwoRunsWroteCountsOnceWhereTheyGoBackInPart( bool $more ): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		$next                = self::switched_in_a_second_run( $run, $more );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		self::undo_all( (string) $click['print'] );
		$undo = self::click_now()['undo'];
		self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertSame( array( $run => 1, $next => $more ? 1 : 0 ), self::ways( array( $run, $next ) ) );
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', self::card() );
		self::assertSame( array( 1, 2 ), array_values( array_intersect_key( AB_MCP_Transfer_All::undo_said( array( 'later' => 2 ) + $undo ), array( 'changed' => 1, 'later' => 1 ) ) ) );
	}

	/**
	 * The end of a click, 2 (what does not read). Prüft: where the steps of
	 * a run do not read, the line never says that all is as before: (a) where
	 * the plan of the way back finds no step and the steps do not read when
	 * it is asked whether one is left; (b) after an Undo that left a unit
	 * changed by hand, while the card reads the result of its run. Both say
	 * sentence 26 with its way; (b) sentence 15 again once they read.
	 * Sonst: red at 27f2f93d, «Undone. Your live site is as it was before.»
	 * in both.
	 */
	public function testWhatDoesNotReadIsNeverSaidAsUndoneWhole(): void {
		$partly              = '1 change could not be fully undone. More settings → Takeover shows which one and what to do.';
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		file_put_contents( PutLiveTestUnitWayBack::$files[93], 'by hand' );
		PutLiveTestUnitWayBack::$silent = true;
		self::steps_unread( $run, static fn(): bool => array() !== PutLiveTestEntranceSince::$asked, static fn() => self::undo_all( (string) $click['print'] ) );
		$undo = self::click_now()['undo'];
		self::assertSame( array( array(), 1, 0 ), array( $undo['runs'], (int) $undo['unread'], (int) $undo['already'] ), '(a)' );
		self::assertStringContainsString( $partly, self::card(), '(a)' );
		self::assertStringNotContainsString( 'as it was before', self::card(), '(a)' );

		PutLiveTestUnitWayBack::$silent = false;
		self::undo_anew();
		file_put_contents( PutLiveTestUnitWayBack::$files[93], PutLiveTestUnitWayBack::WROTE );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		$text = self::steps_unread( $run, static fn(): bool => true, static fn() => self::card() );
		self::assertStringContainsString( $partly, $text, '(b)' );
		self::assertStringNotContainsString( 'as it was before', $text, '(b)' );
		$undo = array_replace_recursive( self::click_now()['undo'], array( 'runs' => array( array( 'is' => 'findings' ) ) ) );
		$said = self::steps_unread( $run, static fn(): bool => true, static fn() => AB_MCP_Transfer_All::undo_said( $undo ) );
		self::assertSame( array( 1, 0 ), array( $said['unread'], $said['findings'] ), 'One run, one change.' );
		self::assertStringContainsString( 'Undone, except for 1 change: ', self::card(), 'They read again.' );
	}

	/**
	 * The end of a click, 2 (an answer of changed_since() that is none).
	 * Prüft: with an entrance that has the method, and it throws, no caller
	 * reaches it, it is no static one, or it answers a WP_Error, a single
	 * value, a list of numbers, or a map with a key or a value that is none:
	 * the Undo ends without an error, the run stays as it is, and the line
	 * says sentence 26, never that all is as before. With a right answer it
	 * goes back afterwards.
	 * Sonst: red at 27f2f93d, both units go back over the work by hand, or
	 * the request ends with the error.
	 */
	public function testAnAnswerOfChangedSinceThatIsNoneLeavesTheRunAsItIs(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		$cases = array(
			'private'    => array( PutLiveTestEntranceSincePrivate::class, null ),
			'not static' => array( PutLiveTestEntranceSinceOfAnObject::class, null ),
		);
		foreach ( array(
			'throws'            => static function () {
				throw new \RuntimeException( 'No answer.' );
			},
			'WP_Error'          => static fn() => new \WP_Error( 'ab_it', 'No answer.' ),
			'null'              => static fn() => null,
			'a single value'    => static fn() => true,
			'a list of numbers' => static fn() => array( 91, 92 ),
			'a list of yes'     => static fn() => array( true, true ),
			'a name as key'     => static fn() => array( 91 => true, 'eins' => true ),
			'1 for yes'         => static fn() => array( 91 => 1, 92 => 1 ),
		) as $case => $answer ) {
			$cases[ $case ] = array( PutLiveTestEntranceSince::class, $answer );
		}
		foreach ( $cases as $case => list( $class, $answer ) ) {
			AB_MCP_Put_Live::admit( null );
			self::assertTrue( AB_MCP_Put_Live::admit( $class ), $case );
			PutLiveTestEntranceSince::$answer = $answer;
			self::undo_all( (string) $click['print'] );
			$undo = self::click_now()['undo'];
			self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::WROTE ), self::units_now(), $case );
			self::assertSame( array( array(), 1, 0 ), array( $undo['runs'], (int) $undo['unread'], (int) $undo['already'] ), $case );
			$text = self::card();
			self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text, $case );
			self::assertStringNotContainsString( 'as it was before', $text, $case );
			self::undo_anew();
		}
		// Not even where the plan finds no step for what is left: never taken back already.
		file_put_contents( PutLiveTestUnitWayBack::$files[93], 'by hand' );
		PutLiveTestUnitWayBack::$silent = true;
		self::undo_all( (string) $click['print'] );
		$undo = self::click_now()['undo'];
		self::assertSame( array( 1, 0 ), array( (int) $undo['unread'], (int) $undo['already'] ) );
		self::undo_anew();
		file_put_contents( PutLiveTestUnitWayBack::$files[93], PutLiveTestUnitWayBack::WROTE );
		PutLiveTestUnitWayBack::$silent   = false;
		PutLiveTestEntranceSince::$answer = null;
		self::undo_all( (string) $click['print'] );
		self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ) );
	}

	/**
	 * The end of a click, 2 (taken back before). Prüft: a run whose way back
	 * went whole before the Undo counts as taken back already, also where the
	 * entrance names its units: they are not as the click wrote them, but as
	 * they were before it; and where its answer is none: nothing is left.
	 */
	public function testUndoOfARunTakenBackBeforeNamesNoUnitAsChanged(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		$plan = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertIsString( AB_MCP_Transfer::take_run_back( $run, (string) $plan['state'], true ) );
		self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertCount( 4, PutLiveTestUnitWayBack::changed(), 'The entrance would name each.' );
		foreach ( array( null, static fn() => null ) as $answer ) {
			PutLiveTestEntranceSince::$answer = $answer;
			self::undo_all( (string) $click['print'] );
			self::assertSame( 1, (int) self::click_now()['undo']['already'] );
			self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
			self::undo_anew();
		}
	}

	/**
	 * The end of a click, 2 (an older Pro). Prüft: with an entrance without
	 * changed_since() the Undo is as before: the run is planned whole, with
	 * the state of its whole plan and no steps, both units go back, sentence
	 * 14; and where the method names nothing, the plan of the Undo is the same,
	 * byte for byte, its print as well.
	 */
	public function testWithoutChangedSinceTheUndoIsAsBefore(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntrance::class );
		$backs = new \ReflectionMethod( AB_MCP_Transfer_All::class, 'backs' );
		$one   = \AB_MCP_Staging_Gate::as_person( static fn() => $backs->invoke( null, array( $run ), 'seed' ) );
		$none  = \AB_MCP_Staging_Gate::as_person( static fn() => $backs->invoke( null, array( $run ), 'seed', array(), static fn(): array => array() ) );
		$plan  = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) ) );
		self::assertSame( array( array( 'run' => $run, 'state' => (string) $plan['state'] ) ), $one['runs'] );
		self::assertSame( hash( 'sha256', (string) wp_json_encode( array( 'seed', $one['runs'] ) ) ), $one['print'] );
		self::assertSame( $one, $none );
		// A plan that finds no step counts as already, as before.
		PutLiveTestUnitWayBack::$silent = true;
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		file_put_contents( PutLiveTestUnitWayBack::$files[93], 'by hand' );
		self::assertSame( array( 1, array() ), array_values( array_intersect_key( \AB_MCP_Staging_Gate::as_person( static fn() => $backs->invoke( null, array( $run ), 'seed' ) ), array( 'already' => 1, 'each' => 1 ) ) ) );
		PutLiveTestUnitWayBack::$silent = false;

		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		self::undo_all( (string) $click['print'] );
		$e = self::click_now();
		self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertSame( array( array( 'run', 'state', 'way', 'is', 'begins' ) ), array_map( 'array_keys', $e['undo']['runs'] ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/** The plugin ab-it-inaktiv switched off on $site, in a process of the site. */
	private static function switch_off( string $site ): void {
		\AB_MCP_IT_Process::calls(
			$site,
			array(
				'calls' => array(
					array(
						'call' => 'deactivate_plugins',
						'args' => array( 'ab-it-inaktiv/ab-it-inaktiv.php' ),
						'as'   => 'off',
					),
				),
			)
		);
		self::assertStringNotContainsString( 'ab-it-inaktiv', (string) \AB_MCP_IT_Sites::option_row( $site, 'active_plugins' )['option_value'] );
	}

	/**
	 * The end of a click, 4 (B4 after Codex). Prüft: the first request of
	 * «Undo» ended hard (its time or memory) after it set the click undone
	 * and before it kept its plan: the line says no end, neither sentence 14
	 * nor its time, and offers «Undo»; clicked again, it takes the click
	 * back and says sentence 14.
	 * Sonst: red at 27f2f93d, «Undone. Your live site is as it was before.»
	 * beside the button, with everything still live.
	 */
	public function testAnUndoWhoseFirstRequestEndedSaysNoEndAndGoesOn(): void {
		self::new_pages( 1 );
		$click = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::keep_click( array( 'phase' => 'undone', 'fetch' => false ) );
		self::assertSame( array( 'neu1' ), self::published() );
		$text = self::card();
		self::assertStringEndsWith( '(1 change) · Undo', $text );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/** The theme ab-it-inaktiv switched to on $site, in a process of the site. */
	private static function switch_to_theme( string $site ): void {
		\AB_MCP_IT_Process::calls(
			$site,
			array(
				'calls' => array(
					array(
						'call' => 'switch_theme',
						'args' => array( 'ab-it-inaktiv' ),
						'as'   => 'theme',
					),
				),
			)
		);
		self::assertSame( 'ab-it-inaktiv', \AB_MCP_IT_Sites::option_row( $site, 'stylesheet' )['option_value'] );
	}

	/** The cases of units that were on the live site before the click: list, names of the question, what runs on staging and what the run of the entrance does on the live site, how many wait, whether that run brings the new version there, what sentence 21 names. */
	public static function switches(): array {
		$plugin = array( 'plugin|ab-it-inaktiv' );
		$theme  = array( 'theme|ab-it-inaktiv' );
		$choice = array( 'theme_choice|theme_choice' );
		$name   = array( 'ab-it-inaktiv' );
		return array(
			'plugin, turned on announced, failed'        => array( $plugin, array( 'on' => $name ), array( 'b on' ), array(), 1 ),
			'plugin, turned on announced, done'          => array( $plugin, array( 'on' => $name ), array( 'b on' ), array( 'a on' ), 0 ),
			'plugin, turned off announced, failed'       => array( $plugin, array( 'off' => $name ), array( 'a on' ), array(), 1 ),
			'plugin, off and new announced, only off'    => array( $plugin, array( 'off' => $name, 'new' => $name ), array( 'a on' ), array( 'a off' ), 1, false ),
			'plugin, off and its version announced, only off' => array( $plugin, array( 'off' => $name, 'new' => array( 'ab-it-inaktiv 1.1.0' ) ), array( 'a on' ), array( 'a off' ), 1, false, array(), 'ab-it-inaktiv 1.1.0' ),
			'plugin, off and new announced, neither'     => array( $plugin, array( 'off' => $name, 'new' => $name ), array( 'a on' ), array(), 1, false ),
			'plugin, off and new announced, done'        => array( $plugin, array( 'off' => $name, 'new' => $name ), array( 'a on' ), array( 'a off' ), 0 ),
			'plugin, only off announced, done'           => array( $plugin, array( 'off' => $name ), array( 'a on' ), array( 'a off' ), 0, false ),
			'plugin, removal announced, only off'        => array( $plugin, array( 'off' => $name, 'gone' => $name ), array( 'a on', 'b gone' ), array( 'a off' ), 1, false ),
			'plugin, removal announced, done'            => array( $plugin, array( 'off' => $name, 'gone' => $name ), array( 'a on', 'b gone' ), array( 'a gone' ), 0, false ),
			'plugin, removal announced, changed since'   => array( $plugin, array( 'off' => $name, 'gone' => $name ), array( 'a on', 'b gone' ), array( 'a off', 'a changed' ), 0, false, $name ),
			'plugin, not announced, switched otherwise'  => array( $plugin, array(), array( 'b on' ), array(), 0 ),
			'plugin, only a theme of its name announced' => array( $plugin, array( 'theme' => $name ), array( 'b on' ), array(), 0 ),
			'theme, its files only'                      => array( $theme, array(), array( 'b theme' ), array(), 0 ),
			'theme, its files and the switch, failed'    => array( array_merge( $theme, $choice ), array( 'theme' => $name ), array( 'b theme' ), array(), 1 ),
			'theme, its files and the switch, done'      => array( array_merge( $theme, $choice ), array( 'theme' => $name ), array( 'b theme' ), array( 'a theme' ), 0 ),
			'theme, the switch not announced'            => array( $choice, array(), array( 'b theme' ), array(), 0 ),
		);
	}

	/**
	 * The end of a click, 3 (sentence 17). Prüft, with a plugin and a theme
	 * on both sites, older on the live site: a run of the entrance writes
	 * the new version there (its runs() say so). Where the question announced
	 * the switch (on, off, theme) and the live site does not run it as the
	 * copy did at the question, that one change waits; switched as announced,
	 * nothing waits. A unit the question announced no switch of never waits,
	 * however the two sites differ, and the files of a theme never do: its
	 * switch is theme_choice. A plugin to be turned off and to go live in a
	 * new version waits, once, also where only its version did not come, and
	 * where the question names it with its version (new of its line); one
	 * to be removed waits where it was only turned off, and is named instead
	 * (sentence 21) where its files there were changed since the question.
	 * Sonst: red at 8a30c71e for the announced switches that failed, at
	 * 27f2f93d for the version that did not come and the removal that did not
	 * happen: the line says «Live. Your visitors see it now.» alone.
	 */
	#[DataProvider( 'switches' )]
	public function testAnAnnouncedSwitchThatFailedWaits( array $keys, array $names, array $before, array $run, int $waits, bool $new = true, array $named = array(), ?string $as = null ): void {
		$b  = self::new_pages( 1 );
		$do = static function ( array $what ): void {
			foreach ( $what as $one ) {
				list( $site, $is ) = explode( ' ', $one );
				array(
					'on'      => static fn() => self::switch_on( $site ),
					'off'     => static fn() => self::switch_off( $site ),
					'theme'   => static fn() => self::switch_to_theme( $site ),
					'gone'    => static fn() => \AB_MCP_IT_Code::remove( $site, 'plugin', 'ab-it-inaktiv' ),
					'changed' => static fn() => \AB_MCP_IT_Code::put( $site, 'plugin', 'ab-it-inaktiv', '1.1.0' ),
				)[ $is ]();
			}
		};
		\AB_MCP_IT_Code::clear();
		try {
			foreach ( array( 'plugin', 'theme' ) as $type ) {
				\AB_MCP_IT_Code::put( 'a', $type, 'ab-it-inaktiv', '1.0.0' );
				\AB_MCP_IT_Code::put( 'b', $type, 'ab-it-inaktiv', '1.1.0' );
			}
			$do( $before );
			$list = array( 'post|' . (int) $b['neu1'] => array( 'group' => 'design' ) );
			foreach ( $keys as $key ) {
				list( $kind, $ref ) = explode( '|', $key );
				$list[ $key ]       = array(
					'kind'    => 'environment',
					'subtype' => $kind,
					'ref'     => $ref,
					'name'    => 'ab-it-inaktiv',
				) + ( null === $as ? array() : array( 'new' => $as ) );
			}
			self::entrance( array_replace( self::listing_of( $list ), $names ) );
			$take                               = self::take_piece( 'neu1' );
			PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $take, $do, $run, $keys, $new ) {
				if ( 1 !== (int) $click['round'] ) {
					return 'end';
				}
				$did = $take( $click, $keep );
				if ( 'wrote' === $did ) {
					foreach ( $new ? array( 'plugin', 'theme' ) : array() as $type ) {
						\AB_MCP_IT_Code::put( 'a', $type, 'ab-it-inaktiv', '1.1.0' );
					}
					$do( $run );
					PutLiveTestEntrance::$wrote[ max( array_keys( (array) self::click_now()['pro']['runs'] ) ) ] = array_fill_keys( $keys, true );
				}
				return $did;
			};
			$click = self::asked();
			foreach ( $keys as $key ) {
				self::assertNotSame( '', $click['pro']['list'][ $key ]['bound']['ref'], 'On the live site at the question: ' . $key );
				self::assertSame( $as, $click['pro']['list'][ $key ]['new'] ?? null );
			}
			self::put_live( (string) $click['print'] );
			$click = self::click_now();
			self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
			self::assertEmpty( $click['stop'] );
			self::assertSame( array(), array_diff( $keys, array_keys( $click['pro']['took'] ) ) );
			self::assertCount( $waits, $click['open'] );
			self::assertGreaterThanOrEqual( $waits + self::UNCLEAR, self::left_now() );
			self::assertSame( $named, $click['named'] );
			self::assertSame( array() !== $named, str_contains( self::card(), 'It was changed on the live site after you confirmed.' ) );
		} finally {
			\AB_MCP_IT_Code::clear();
		}
	}

	/* ------------------------- the Undo to its end: work by hand while a way back is open */

	/**
	 * click_with_units() with its run holding $count units of one step each
	 * (e01 …, steps 101 …), each a file of the live site as the click wrote
	 * it. A way back goes from the last to the first, so past the calls of
	 * one request the first ones are left.
	 *
	 * @return array{0:array,1:int}
	 */
	private static function click_with_many_units( string $class, int $count ): array {
		list( $click, $run ) = self::click_with_units( $class );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d', $run ) ); // phpcs:ignore WordPress.DB
		$plan  = AB_MCP_Sync_Run::get( $run )['plan'];
		$one   = $plan['code']['units'][2];
		$dir   = dirname( PutLiveTestUnitWayBack::$files[93] );
		foreach ( array_unique( PutLiveTestUnitWayBack::$files ) as $file ) {
			unlink( $file );
		}
		$plan['code']['units']         = array();
		PutLiveTestUnitWayBack::$files = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$name                                      = sprintf( 'e%02d', $i );
			$plan['code']['units'][]                   = array( 'seq' => 100 + $i, 'ref' => $name ) + $one;
			PutLiveTestUnitWayBack::$files[ 100 + $i ] = $dir . '/ab-it-einheit-' . $name . '.txt';
			self::assertNotFalse( file_put_contents( PutLiveTestUnitWayBack::$files[ 100 + $i ], PutLiveTestUnitWayBack::WROTE ) );
			self::code_step( $run, 100 + $i, 'done' );
		}
		self::keep_plan( $run, $plan );
		return array( $click, $run );
	}

	/** How many units hold what they held before the click. */
	private static function units_back(): int {
		return count( array_filter( PutLiveTestUnitWayBack::$files, static fn( string $file ): bool => PutLiveTestUnitWayBack::BEFORE === file_get_contents( $file ) ) );
	}

	/**
	 * Work by hand while a way back is open. Prüft, with 22 units in the one
	 * run of the click: the first request of «Undo» ends with two of them
	 * left; a person changes one of these on the live site; the next step
	 * leaves it as it is, takes the other back with the same way back, and
	 * the line says «Undone, except for 1 change». Where the entrance gives no
	 * answer then, nothing more goes back, neither of the two, and the line
	 * keeps «Undo»; with an answer again it goes on. What was left can still
	 * be taken back: no step counts as taken back that was not.
	 * Sonst: red at 0dabf6ed, the version before the click goes over the work
	 * by hand.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testWorkByHandWhileAWayBackIsOpenStays( bool $unread ): void {
		list( $click, $run ) = self::click_with_many_units( PutLiveTestEntranceSince::class, 22 );
		$print               = (string) $click['print'];
		AB_MCP_Put_Live::undo( $print, true );
		self::assertSame( 20, self::units_back(), 'Two are left.' );
		file_put_contents( PutLiveTestUnitWayBack::$files[101], 'by hand' );
		if ( $unread ) {
			PutLiveTestEntranceSince::$answer = static fn() => null;
			AB_MCP_Put_Live::undo( $print, true );
			self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::WROTE ), array( file_get_contents( PutLiveTestUnitWayBack::$files[101] ), file_get_contents( PutLiveTestUnitWayBack::$files[102] ) ), 'Not known what changed: nothing more goes back.' );
			$text = self::card();
			self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
			self::assertStringContainsString( '· Undo', $text );
			PutLiveTestEntranceSince::$answer = null;
		}
		self::undo_all( $print );
		self::assertSame( 'by hand', file_get_contents( PutLiveTestUnitWayBack::$files[101] ) );
		self::assertSame( 21, self::units_back(), 'Every other one went back.' );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ), 'The same way back.' );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		$text = self::card();
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
		self::assertStringNotContainsString( 'as it was before', $text );
		$plan = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertSame( array( 101 ), array_column( $plan['items'], 'forward_seq' ), 'It alone counts not as taken back.' );
		$way = (int) self::click_now()['undo']['runs'][0]['way'];
		self::assertSame( 1, substr_count( \AB_MCP_Sync_Engine::closed_note( AB_MCP_Sync_Run::get( $way ) ), ' of the way back stayed as it is (skipped).' ), 'The way back names it.' );
	}

	/**
	 * Work by hand between the plan of the Undo and its way back. Prüft: a
	 * request ended after the Undo was planned and before the way back of its
	 * run was made; a person changes a unit since: the next step plans anew
	 * and leaves it as it is, the other goes back. The same where the way back
	 * was made and does not stand in the Undo yet.
	 * Sonst: red at 0dabf6ed, the kept plan goes over the work by hand.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testWorkByHandAfterTheUndoWasPlannedStays( bool $made ): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		$plan = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $run ) ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::keep_click(
			array(
				'phase' => 'undone',
				'moved' => time(),
				'undo'  => array(
					'print'   => (string) $click['print'],
					'begun'   => time(),
					'moved'   => time(),
					'held'    => '',
					'code'    => '',
					'runs'    => array( array( 'run' => $run, 'state' => (string) $plan['state'], 'way' => 0, 'is' => '', 'begins' => time() ) ),
					'gone'    => 0,
					'unread'  => 0,
					'already' => 0,
					'later'   => array(),
					'left'    => 0,
					'anew'    => false,
				),
			)
		);
		if ( $made ) {
			self::assertIsInt( AB_MCP_Transfer::begin_run_back( $run, (string) $plan['state'], true ) );
		}
		self::assertTrue( AB_MCP_Transfer_All::undo_said( self::click_now()['undo'] )['open'] );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		self::undo_all( (string) $click['print'] );
		self::assertSame( array( 'by hand', PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ) );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', self::card() );
	}

	/* ------------------------- the Undo to its end: past the calls of one request */

	/**
	 * The form of «Undo» on the card as the page shows it now, sent to its
	 * handler: whether it carried the mark (the page sends it by itself);
	 * null where the card has no such form. $html: the page it stands on,
	 * where that is not the card.
	 */
	private static function sent_undo( ?string $html = null ): ?bool {
		if ( 1 !== preg_match( '#<form[^>]*class="ab-ready__undo".*?</form>#s', $html ?? AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), $form ) ) {
			return null;
		}
		self::assertGreaterThan( 0, preg_match_all( '/ name="([^"]+)" value="([^"]*)"/', $form[0], $fields ) );
		$gone = static function ( $location ) {
			throw new \RuntimeException( (string) $location );
		};
		$die    = static fn() => static function ( $message ) {
			throw new \LogicException( is_wp_error( $message ) ? $message->get_error_message() : (string) $message );
		};
		$before = $_SERVER['REQUEST_METHOD'] ?? null;
		add_filter( 'wp_die_handler', $die );
		add_filter( 'wp_redirect', $gone );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array_combine( $fields[1], array_map( 'html_entity_decode', $fields[2] ) );
		$_REQUEST                  = $_POST;
		try {
			( new \AB_MCP_Admin() )->handle_put_live_undo();
			self::fail( 'The handler ended without a redirect.' );
		} catch ( \RuntimeException $e ) {
			self::assertStringContainsString( 'ab_notice=put_live', $e->getMessage() );
		} finally {
			remove_filter( 'wp_die_handler', $die );
			remove_filter( 'wp_redirect', $gone );
			$_POST    = array();
			$_REQUEST = array();
			unset( $_SERVER['REQUEST_METHOD'] );
			if ( null !== $before ) {
				$_SERVER['REQUEST_METHOD'] = $before;
			}
		}
		return false !== strpos( $form[0], ' data-ab-auto="undo' );
	}

	/** One click of the person on «Undo», then every step the page sends by itself: how many requests. */
	private static function undo_by_itself(): int {
		self::assertNotNull( self::sent_undo(), 'The card offers «Undo».' );
		for ( $i = 1; $i < 40; $i++ ) {
			if ( false === strpos( AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), ' data-ab-auto="undo' ) ) {
				return $i;
			}
			self::assertTrue( self::sent_undo() );
		}
		self::fail( 'The Undo did not end.' );
	}

	/**
	 * «Undo» of one run with more steps than one request takes. Prüft, with
	 * 21, 45 and 120 units, over the form of the card and its handler: one
	 * click of the person, then the page goes on by itself with the same way
	 * back, as after a tab was closed; until its end the card says nothing of
	 * a change that could not be undone, and another administrator sees no
	 * «Undo»; at its end every unit holds what it held before the click, and
	 * the line says «Undone. Your live site is as it was before.».
	 * Sonst: red at 4a30f340, after 20 steps the Undo stands as stopped, «1
	 * change could not be fully undone».
	 */
	#[TestWith( array( 21, 2 ) )]
	#[TestWith( array( 45, 3 ) )]
	#[TestWith( array( 120, 6 ) )]
	public function testUndoGoesOnByItselfPastTheCallsOfOneRequest( int $count, int $requests ): void {
		list( , $run ) = self::click_with_many_units( PutLiveTestEntranceSince::class, $count );
		self::assertFalse( self::sent_undo(), 'The click of the person.' );
		self::assertSame( 20, self::units_back() );
		$text = self::card();
		self::assertStringContainsString( '· Undo', $text );
		self::assertStringNotContainsString( 'could not be', $text );
		self::assertStringNotContainsString( 'as it was before', $text );
		$me    = get_current_user_id();
		$other = wp_insert_user( array( 'user_login' => 'ab-it-andere', 'user_pass' => wp_generate_password(), 'user_email' => 'andere@example.test', 'role' => 'administrator' ) );
		self::assertIsInt( $other );
		try {
			wp_set_current_user( $other );
			self::assertNull( self::sent_undo(), 'Another person has no «Undo» of it.' );
			self::assertStringNotContainsString( 'could not be', self::card() );
		} finally {
			wp_set_current_user( $me );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $other );
		}
		// The tab was closed for a while; the page opened again goes on.
		self::keep_click( array( 'moved' => time() - 500, 'undo' => array( 'moved' => time() - 500 ) ) );
		self::assertSame( $requests - 1, self::undo_by_itself() );
		self::assertSame( $count, self::units_back() );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ), 'One way back.' );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * «Undo» whose steps are slow. Prüft, with five units of 15 seconds each:
	 * a request begins no step its time does not carry (AB_MCP_Transfer::
	 * carries_step()), so two a request, and the page goes on by itself to
	 * the end.
	 * Sonst: red at 4a30f340, all five in one request.
	 */
	public function testUndoBeginsNoStepTheTimeOfItsRequestDoesNotCarry(): void {
		self::click_with_many_units( PutLiveTestEntranceSince::class, 5 );
		$at                          = 1000.0;
		\AB_MCP_Sync_Engine::$clock  = static function () use ( &$at ): float {
			return $at;
		};
		PutLiveTestUnitWayBack::$does = static function () use ( &$at ) {
			$at += 15;
			return null;
		};
		self::assertFalse( self::sent_undo() );
		self::assertSame( 2, self::units_back() );
		self::undo_by_itself();
		self::assertSame( 5, self::units_back() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * «Undo» with a step that gets nowhere. Prüft, with 43 units of which the
	 * 22nd to go back answers and stays planned: the request that takes others
	 * back goes on by itself, the next one, which gets nowhere, ends it: no
	 * mark, «1 change could not be fully undone» and «Undo»; a click tries once
	 * more, and once the step goes, one click takes the 22 left back, again by
	 * itself.
	 * Sonst: it goes round without an end, each request the one before.
	 */
	public function testUndoThatGetsNowhereStopsByItself(): void {
		self::click_with_many_units( PutLiveTestEntranceSince::class, 43 );
		$tries                        = 0;
		PutLiveTestUnitWayBack::$does = static function ( int $seq ) use ( &$tries ) {
			$tries += 122 === $seq ? 1 : 0;
			return 122 === $seq ? array( 'next' => 'Not yet.' ) : null;
		};
		self::assertSame( 3, self::undo_by_itself(), 'The click, one that takes one more back, and one that gets nowhere.' );
		self::assertSame( 21, self::units_back() );
		$text = self::card();
		self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
		self::assertStringContainsString( '· Undo', $text );
		$before = $tries;
		self::assertSame( 1, self::undo_by_itself(), 'A click of the person tries once.' );
		self::assertGreaterThan( $before, $tries );
		PutLiveTestUnitWayBack::$does = null;
		self::assertSame( 2, self::undo_by_itself() );
		self::assertSame( 43, self::units_back() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/* ------------------------- the Undo to its end: a run that does not read now */

	/**
	 * «Undo» while a run of the click does not read. Prüft, with a page and a
	 * run of the entrance, while changed_since() throws, and while Pro is off:
	 * the page goes back, the run stays, the card says «1 change could not be
	 * fully undone» and keeps «Undo»; nothing goes on by itself, also not
	 * where each further click finds the same; once it reads, one click takes
	 * the run back, and the line says «Undone. Your live site is as it was
	 * before.».
	 * Sonst: red at 4a30f340, the Undo is at its end with the run live and
	 * «Undo» gone.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testUndoStaysWhileARunOfTheClickDoesNotRead( bool $off ): void {
		list( , $run ) = self::click_with_units( PutLiveTestEntranceSince::class, 2 );
		if ( $off ) {
			AB_MCP_Put_Live::admit( null );
			\AB_MCP_Sync_Revert::admit( null );
		} else {
			PutLiveTestEntranceSince::$answer = static function () {
				throw new \RuntimeException( 'No answer.' );
			};
		}
		self::undo_by_itself();
		self::assertSame( array( 'neu1' ), self::published(), 'The page of the chain went back.' );
		foreach ( array( 'at once', 'a click later', 'and one more' ) as $case ) {
			$text = self::card();
			self::assertSame( 0, (int) self::click_now()['undone'], $case );
			self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text, $case );
			self::assertStringContainsString( '· Undo', $text, $case );
			self::assertSame( array( PutLiveTestUnitWayBack::WROTE, PutLiveTestUnitWayBack::WROTE ), self::units_now(), $case );
			self::assertSame( 1, self::undo_by_itself(), $case . ': one request, no further one by itself.' );
		}
		self::assertSame( array( $run => 0 ), self::ways( array( $run ) ) );
		if ( $off ) {
			self::assertTrue( AB_MCP_Put_Live::admit( PutLiveTestEntranceSince::class ) );
			\AB_MCP_Sync_Revert::admit( array( PutLiveTestUnitWayBack::class, 'back' ) );
		}
		PutLiveTestEntranceSince::$answer = null;
		self::undo_by_itself();
		self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ) );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * «Undo» whose run went back and whose result does not read then. Prüft:
	 * that is no run left to take back: the Undo is at its end, a further
	 * click makes no second way back, and the line says how it went once the
	 * steps read.
	 * Sonst: with unread of undo_said() in place of the one of the plan, the
	 * Undo never ends.
	 */
	public function testAResultThatDoesNotReadIsNoRunLeftToTakeBack(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		$closed              = static fn(): bool => in_array( (string) ( AB_MCP_Sync_Run::reverts_of( $run )[0]['state'] ?? '' ), AB_MCP_Sync_Schema::CLOSED, true );
		$said                = self::steps_unread(
			$run,
			$closed,
			static function () use ( $click ): array {
				self::undo_all( (string) $click['print'] );
				return AB_MCP_Transfer_All::undo_said( self::click_now()['undo'] );
			}
		);
		self::assertSame( 1, $said['unread'] );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		AB_MCP_Put_Live::undo( (string) $click['print'], true );
		self::assertSame( array( $run => 1 ), self::ways( array( $run ) ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/* ------------------------- the Undo to its end: why something stays */

	/** What a step of the way back of a unit ends as (PutLiveTestUnitWayBack::$does), by the seq of the step it takes back: its state and its result. */
	private static function ends_as( array $steps ): callable {
		return static function ( int $seq, int $run_id, int $step ) use ( $steps ) {
			if ( ! isset( $steps[ $seq ] ) ) {
				return null;
			}
			$ended = AB_MCP_Sync_Run::update_step( $run_id, $step, array( 'state' => $steps[ $seq ][0], 'result' => array( 'message' => 'It stays.' ) + $steps[ $seq ][1] ), 'planned' );
			return true === $ended ? array( 'next' => 'It stays.' ) : $ended;
		};
	}

	/** By what the steps of the way back of the unit eins (91, 92; 94 in a second run) end as: whether the line says a person edited it. */
	public static function stays(): array {
		$changed = array( 'stays' => 'changed' );
		return array(
			'failed'                                  => array( array( 91 => array( 'failed', array() ) ), false ),
			'unclear, no reason named'                => array( array( 91 => array( 'unclear', array() ) ), false ),
			'unclear, it did not read'                => array( array( 91 => array( 'unclear', array( 'stays' => 'unread' ) ) ), false ),
			'unclear, a person changed it'            => array( array( 91 => array( 'unclear', $changed ) ), true ),
			'failed, a person changed it'             => array( array( 91 => array( 'failed', $changed ), 92 => array( 'failed', $changed ) ), true ),
			'one step changed, another failed'        => array( array( 92 => array( 'unclear', $changed ), 91 => array( 'failed', array() ) ), false ),
			'the same, the other way round'           => array( array( 92 => array( 'failed', array() ), 91 => array( 'unclear', $changed ) ), false ),
			'changed in one run, failed in the other' => array( array( 94 => array( 'unclear', $changed ), 91 => array( 'failed', array() ) ), false ),
			'failed in one run, changed in the other' => array( array( 94 => array( 'failed', array() ), 91 => array( 'unclear', $changed ) ), false ),
		);
	}

	/**
	 * Why a unit stays after «Undo» (2e). Prüft: only a unit whose way back
	 * says that a person changed it is «edited on the live site»; one whose
	 * step failed, did not read or names no reason «could not be fully
	 * undone», with the way to «Takeover», also where another step of the same
	 * unit, in the same run or in another, says a person changed it; it counts
	 * once, and the other unit goes back.
	 * Sonst: red at ad9938d4, a plugin that could not be switched on again is
	 * said as edited on the live site.
	 */
	#[DataProvider( 'stays' )]
	public function testOnlyWhatAPersonChangedIsSaidAsEdited( array $steps, bool $edited ): void {
		list( , $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		if ( isset( $steps[94] ) ) {
			self::switched_in_a_second_run( $run );
		}
		PutLiveTestUnitWayBack::$does = self::ends_as( $steps );
		self::undo_by_itself();
		$text = self::card();
		$said = array(
			'Undone, except for 1 change: it was edited on the live site since then and stays as it is.' => $edited,
			'1 change could not be fully undone. More settings → Takeover shows which one and what to do.' => ! $edited,
			'as it was before' => false,
			'2 changes could not' => false,
		);
		foreach ( $said as $sentence => $stands ) {
			self::assertSame( $stands, str_contains( $text, $sentence ), $sentence . ' | ' . $text );
		}
		self::assertSame( PutLiveTestUnitWayBack::BEFORE, self::units_now()[1], 'The other unit went back.' );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'], 'At its end: a step that ended is not tried again.' );
	}

	/**
	 * Why a page stays after «Undo» (2e). Prüft, with two pages the click
	 * replaced: a person edited one on the live site since; the other this
	 * account may not put back: the line says each with its own sentence.
	 * Sonst: red at ad9938d4, «Undone, except for 2 changes: they were edited
	 * on the live site».
	 */
	public function testAPageThatCouldNotBePutBackIsNotSaidAsEdited(): void {
		list( $here ) = self::both_changed( array( 'eins', 'zwei' ) );
		$click        = self::asked();
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		wp_update_post( wp_slash( array( 'ID' => $here['eins'], 'post_content' => 'Nach dem Klick.' ) ) );
		$deny = static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && (int) ( $args[0] ?? 0 ) === $here['zwei'] ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		try {
			self::undo_by_itself();
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
		self::assertSame( 'Nach dem Klick.', get_post( $here['eins'] )->post_content );
		self::assertNotSame( 'Hier anders: zwei.', get_post( $here['zwei'] )->post_content, 'Not put back.' );
		$text = self::card();
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
		self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
	}

	/* ------------------------- the Undo to its end: what a way back left to take back */

	/** A request of «Undo» that ends in the middle of the step that takes $seq back. */
	private static function undo_that_ends_at( int $seq, string $print ): void {
		PutLiveTestUnitWayBack::$does = static function ( int $at, int $run_id, int $step ) use ( $seq ) {
			if ( $seq === $at ) {
				self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $step, array( 'state' => 'begun' ), 'planned' ) );
				throw new \RuntimeException( 'The request ended.' );
			}
			return null;
		};
		try {
			AB_MCP_Put_Live::undo( $print, true );
			self::fail( 'The request did not end.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ended.', $e->getMessage() );
		}
		PutLiveTestUnitWayBack::$does = null;
	}

	/** «Close as checked» on the way back a request left interrupted, as a person clicks it on the page. */
	private static function closed_as_checked(): void {
		$one = AB_MCP_Transfer::view()['interrupted'];
		self::assertIsArray( $one );
		$done = AB_MCP_Transfer::close_checked( (int) $one['run']['run_id'], $one['print'], true );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertSame( 'closed_checked', AB_MCP_Sync_Run::get( (int) $one['run']['run_id'] )['state'] );
	}

	/**
	 * «Undo» after its way back was closed as checked (1h). Prüft, with five
	 * units and a request that ended in the step of the third: a person closes
	 * the way back as checked, before the page went on ($tab) or after it
	 * stopped; «Undo» stays, nothing goes on by itself; one click takes back
	 * the two the way back did not reach, without those $by_hand a person
	 * edited since; the third, not known how far it went, could not be fully
	 * undone, and no step is tried twice; then the Undo is at its end.
	 * Sonst: red at a9a1817a, the run counts as done, the two stay live for
	 * good and, where the tab was open, «Undo» is gone.
	 */
	#[TestWith( array( false, array() ) )]
	#[TestWith( array( true, array() ) )]
	#[TestWith( array( false, array( 101 ) ) )]
	#[TestWith( array( false, array( 101, 102 ) ) )]
	public function testUndoTakesBackWhatAWayBackClosedAsCheckedDidNotReach( bool $tab, array $by_hand ): void {
		list( $click, $run ) = self::click_with_many_units( PutLiveTestEntranceSince::class, 5 );
		self::undo_that_ends_at( 103, (string) $click['print'] );
		self::assertSame( 2, self::units_back() );
		if ( ! $tab ) {
			self::assertTrue( self::sent_undo(), 'The page goes on, and meets the interrupted way back.' );
		}
		self::closed_as_checked();
		if ( $tab ) {
			self::assertTrue( self::sent_undo(), 'The page goes on, and meets the closed way back.' );
		}
		self::assertSame( 0, (int) self::click_now()['undone'] );
		$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		self::assertStringNotContainsString( ' data-ab-auto="undo', $html, 'Nothing goes on by itself.' );
		self::assertStringContainsString( 'could not be fully undone', self::text( $html ) );
		self::assertSame( 2, self::units_back() );
		foreach ( $by_hand as $seq ) {
			file_put_contents( PutLiveTestUnitWayBack::$files[ $seq ], 'by hand' );
		}
		self::assertFalse( self::sent_undo(), 'The click of the person.' );
		self::assertSame( 4 - count( $by_hand ), self::units_back() );
		foreach ( $by_hand as $seq ) {
			self::assertSame( 'by hand', file_get_contents( PutLiveTestUnitWayBack::$files[ $seq ] ) );
		}
		self::assertSame( PutLiveTestUnitWayBack::WROTE, file_get_contents( PutLiveTestUnitWayBack::$files[103] ), 'Its step began once.' );
		self::assertSame( array( $run => count( $by_hand ) < 2 ? 2 : 1 ), self::ways( array( $run ) ) );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		$text = self::card();
		self::assertStringContainsString( '1 change could not be fully undone.', $text );
		self::assertSame( 1 === count( $by_hand ), str_contains( $text, 'Undone, except for 1 change:' ), $text );
		self::assertSame( 2 === count( $by_hand ), str_contains( $text, 'Undone, except for 2 changes:' ), $text );
		self::assertStringNotContainsString( 'as it was before', $text );
	}

	/**
	 * «Undo» with a step that fails and may be tried again (again in its
	 * result). Prüft, with a page and two units of which one fails each time:
	 * each click tries it once, never the page by itself; the line says «1
	 * change could not be fully undone» and keeps «Undo», also where a try
	 * gets nowhere; what went back goes back no second time; once the step
	 * goes, one click ends the Undo, or, with $by_hand, where a person edited
	 * the unit meanwhile, which stays and is said so.
	 * Sonst: red at a9a1817a, the Undo is at its end after the first click;
	 * planned again by itself, it would begin the same step without an end.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAStepThatMayBeTriedAgainIsTriedOnceAClick( bool $by_hand ): void {
		list( , $run ) = self::click_with_units( PutLiveTestEntranceSince::class, 2 );
		$tries         = 0;
		$fails         = self::ends_as( array( 93 => array( 'failed', array( 'again' => true ) ) ) );
		PutLiveTestUnitWayBack::$does = static function ( int $seq, int $run_id, int $step ) use ( &$tries, $fails ) {
			$tries += 93 === $seq ? 1 : 0;
			return $fails( $seq, $run_id, $step );
		};
		for ( $clicks = 1; $clicks <= 3; $clicks++ ) {
			self::undo_by_itself();
			self::assertSame( $clicks, $tries, 'Once a click.' );
			self::assertSame( array( $run => $clicks ), self::ways( array( $run ) ) );
			self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::WROTE ), self::units_now() );
			self::assertSame( 0, (int) self::click_now()['undone'] );
			$text = self::card();
			self::assertStringContainsString( '1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
			self::assertStringContainsString( '· Undo', $text );
		}
		if ( $by_hand ) {
			file_put_contents( PutLiveTestUnitWayBack::$files[93], 'by hand' );
			self::undo_by_itself();
			self::assertSame( 'by hand', self::units_now()[1] );
			self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
			$text = self::card();
			self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', $text );
			self::assertStringNotContainsString( 'could not be fully undone', $text );
			return;
		}
		PutLiveTestUnitWayBack::$does = static fn(): array => array( 'next' => 'Not yet.' );
		self::undo_by_itself();
		self::assertStringContainsString( '1 change could not be fully undone.', self::card(), 'Counted once, not beside its try before.' );
		PutLiveTestUnitWayBack::$does = null;
		self::undo_by_itself();
		self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * Two runs with a step that may be tried again, planned again by one
	 * click. Prüft: the second run waits for the next step of the page; a
	 * person edits what is left of it before that: it stays as it is, and what
	 * its first way back could not take back (zwei, which no other run wrote)
	 * is still said.
	 * Sonst: the plan of the next step forgets the run, and the line says
	 * nothing of it.
	 */
	public function testARunPlannedAgainKeepsWhatItsFirstWayBackCouldNotTakeBack(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		$next                = self::switched_in_a_second_run( $run, true );
		$fails               = array( 'failed', array() );
		$again               = array( 'failed', array( 'again' => true ) );
		PutLiveTestUnitWayBack::$does = self::ends_as( array( 90 => $fails, 91 => $again, 92 => $again, 94 => $fails, 93 => $fails, 95 => $again ) );
		self::undo_by_itself();
		self::assertSame( array( $run => 1, $next => 1 ), self::ways( array( $run, $next ) ) );
		self::assertStringContainsString( '3 changes could not be fully undone.', self::card() );
		PutLiveTestUnitWayBack::$does = null;
		self::assertFalse( self::sent_undo(), 'The click: the younger run goes back.' );
		self::assertSame( array( $run => 1, $next => 2 ), self::ways( array( $run, $next ) ) );
		self::assertTrue( AB_MCP_Transfer_All::undo_said( self::click_now()['undo'] )['open'], 'The other one waits.' );
		file_put_contents( PutLiveTestUnitWayBack::$files[91], 'by hand' );
		self::undo_all( (string) $click['print'] );
		self::assertSame( 'by hand', self::units_now()[0] );
		self::assertSame( array( $run => 1, $next => 2 ), self::ways( array( $run, $next ) ) );
		self::assertGreaterThan( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( '2 changes could not be fully undone.', self::card(), 'eins, whose step failed in the younger run, and zwei.' );
	}

	/**
	 * A run another takeover began right after the last way back of the Undo
	 * closed. Prüft: whether something is left to take back cannot be planned
	 * then, so the Undo is not at its end and keeps «Undo»; the next click
	 * takes the rest back.
	 * Sonst: the Undo is at its end, and what may be tried again stays live.
	 */
	public function testARunBegunMeanwhileIsNoEndOfTheUndo(): void {
		list( $click, $run ) = self::click_with_units( PutLiveTestEntranceSince::class );
		PutLiveTestUnitWayBack::$does = self::ends_as( array( 93 => array( 'failed', array( 'again' => true ) ) ) );
		$table = AB_MCP_Sync_Schema::table( 'runs' );
		$asked = 0;
		$begun = static function ( $sql ) use ( $table, $run, &$asked ) {
			if ( ! str_starts_with( (string) $sql, "SELECT * FROM `$table` WHERE open_one = 1" ) || ! in_array( (string) ( AB_MCP_Sync_Run::reverts_of( $run )[0]['state'] ?? '' ), AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return $sql;
			}
			++$asked;
			return "SELECT * FROM `$table` WHERE run_id = $run";
		};
		add_filter( 'query', $begun );
		try {
			AB_MCP_Put_Live::undo( (string) $click['print'], true );
		} finally {
			remove_filter( 'query', $begun );
		}
		self::assertGreaterThan( 0, $asked );
		self::assertSame( 0, (int) self::click_now()['undone'] );
		self::assertStringContainsString( '· Undo', self::card() );
		PutLiveTestUnitWayBack::$does = null;
		self::undo_by_itself();
		self::assertSame( array( PutLiveTestUnitWayBack::BEFORE, PutLiveTestUnitWayBack::BEFORE ), self::units_now() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/* ------------------------- «Undo» and a stop belong to the right click */

	/**
	 * A click that stopped before it wrote, after one that went live. Prüft,
	 * over the form of the card: its sentence advises no «Undo», as the only
	 * one is that of the click before it; that one stands in its own line,
	 * with its time and its number, and takes back only what that click put
	 * live.
	 * Sonst: red at ea26bd85, «Stopped after 0 of 1 changes. … To take back
	 * what went live, click Undo.», which takes the click before it back.
	 */
	public function testAClickThatStoppedBeforeItWroteAdvisesNoUndo(): void {
		list( $first, $here ) = self::a_click_before();
		$click                = self::asked();
		self::chains_refused( static fn(): bool => true, static fn() => self::put( 'go', (string) $click['print'] ) );
		$text = self::card();
		self::assertMatchesRegularExpression( '/Stopped after 0 of 1 changes\. .*To go on, click Put this state live\. Put live \d{4}-\d{2}-\d{2} \d{2}:\d{2} \(2 changes\) · Undo/', $text );
		self::assertStringNotContainsString( 'click Undo', $text );
		self::undo_by_itself();
		self::assertSame( array(), self::published(), 'What the first click put live went back.' );
		self::assertSame( 'Gleich.', get_post( $here )->post_content );
		self::assertGreaterThan( 0, (int) self::click_of( (string) $first['id'] )['undone'] );
	}

	/** The section «Takeover» under «More settings» as the page draws it now. */
	private static function takeover(): string {
		return AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
	}

	/** The lock of the write boundary as another request holds it, or freed again. */
	private static function write_lock( bool $held ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", \AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB
		if ( $held ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO `{$wpdb->options}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", \AB_MCP_Change_Lock::OPTION, (string) time() ) ); // phpcs:ignore WordPress.DB
		}
		foreach ( array( \AB_MCP_Change_Lock::OPTION, 'alloptions', 'notoptions' ) as $key ) {
			wp_cache_delete( $key, 'options' );
		}
	}

	/** «Yes» of $click whose first run is made and kept, and refused its first step, as another request holds the lock: that run, open. */
	private static function stopped_with_an_open_run( array $click ): int {
		$hook = 'update_option_' . AB_MCP_Transfer_All::OPTION;
		$lock = static function ( $old, $value ): void {
			self::write_lock( array_sum( array_column( (array) ( $value[0]['goes'] ?? array() ), 'run' ) ) > 0 );
		};
		add_action( $hook, $lock, 10, 2 );
		try {
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		} finally {
			remove_action( $hook, $lock, 10 );
			self::write_lock( false );
		}
		self::assertSame( '', self::put() );
		self::assertNotEmpty( self::click_now()['stop'] );
		$open = AB_MCP_Sync_Run::open_run();
		self::assertIsArray( $open );
		self::assertSame( array( 'planned' ), array_values( array_unique( array_column( AB_MCP_Sync_Run::steps( (int) $open['run_id'] ), 'state' ) ) ), 'It wrote nothing.' );
		return (int) $open['run_id'];
	}

	/**
	 * After «Stopped» nothing goes on by itself (a chain this site did not
	 * keep as stopped). Prüft, with two new pages, the first live or none,
	 * where neither the time the next run begins nor the stop of its chain is
	 * kept: no form of the page carries the mark, «Takeover» says why it
	 * stopped, and the form of its chain, as a page shown before sends it,
	 * goes on with nothing of the click; a click on «Put this state live» goes
	 * on to the end.
	 * Sonst: red at ea26bd85, the form under «Takeover» carries the mark and
	 * puts the second page live under a card that says «Stopped».
	 */
	#[TestWith( array( 0 ) )]
	#[TestWith( array( 1 ) )]
	public function testNothingOfAStoppedClickGoesOnByItself( int $live ): void {
		self::new_pages( 2 );
		$click = self::asked();
		if ( 1 === $live ) {
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertStringContainsString( 'Putting live… 1 of 2', self::text( self::takeover() ), 'It goes on.' );
			self::chains_refused( static fn(): bool => true, static fn() => self::put() );
		} else {
			$kept = 0;
			self::chains_refused(
				static function () use ( &$kept ): bool {
					return ++$kept > 1;
				},
				static fn() => self::put( 'go', (string) $click['print'] )
			);
		}
		self::assertCount( $live, self::published() );
		$chain = self::chains()[0];
		self::assertSame( '', (string) $chain['held'], 'The chain does not know that it stopped.' );
		self::assertStringContainsString( 'Stopped after ' . $live . ' of 2 changes.', self::card() );
		$html = self::takeover();
		self::assertStringNotContainsString( ' data-ab-auto="', $html . AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) );
		self::assertStringNotContainsString( 'Click Go on to continue.', self::text( $html ) );
		self::assertStringContainsString( 'It stopped there: That did not work: your live site could not save its progress.', self::text( $html ) );
		self::assertStringNotContainsString( 'Nothing happened for ten minutes', self::text( $html ) );

		$runs = self::runs();
		$said = AB_MCP_Transfer_All::take( (string) $chain['report_id'], (string) $chain['print'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		// The click lists only what can go, so its choice is never the one «Take over all» shows: its form begins no chain of its own either.
		self::assertSame( $runs, self::runs() );
		self::assertCount( $live, self::published(), 'Nothing more is live.' );
		self::assertSame( '', self::put() );
		self::put_live( (string) $click['print'], null, false );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/**
	 * The same for the open run of a click that stopped. Prüft: its row under
	 * «Takeover» offers «Go on» without the mark.
	 * Sonst: red at ea26bd85, the page goes on with it by itself.
	 */
	public function testTheOpenRunOfAStoppedClickDoesNotGoOnByItself(): void {
		self::new_pages( 1 );
		self::stopped_with_an_open_run( self::asked() );
		self::assertStringContainsString( 'Stopped after 0 of 1 changes.', self::card() );
		$html = self::takeover();
		self::assertMatchesRegularExpression( '#value="ab_mcp_transfer_go_on">(?:(?!</form>).)*<button[^>]*>Go on</button>#s', $html );
		self::assertStringNotContainsString( ' data-ab-auto="', $html . AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) );
	}

	/** @return array<string,array{0:bool,1:bool}> Whether the number of the run stands in its piece, and whether «Undo» is clicked (else «Put this state live»). */
	public static function empty_runs(): array {
		return array(
			'its first step refused, then the click'               => array( true, false ),
			'its first step refused, then Undo'                    => array( true, true ),
			'a request that ended, ten minutes later, the click'   => array( false, false ),
			'a request that ended, ten minutes later, then «Undo»' => array( false, true ),
		);
	}

	/**
	 * An open run of a click that wrote nothing, after a click that went
	 * live. Prüft: «Put this state live» goes on to its end, or «Undo» takes
	 * the click before back; either closes that run, which wrote nothing.
	 * Sonst: red at ea26bd85, both stop at that run: «Stopped after 0 of 1
	 * changes.» again, and «Undo is on hold: another takeover is still open».
	 */
	#[DataProvider( 'empty_runs' )]
	public function testAnEmptyOpenRunOfTheClickHoldsNothingUp( bool $kept, bool $undo ): void {
		list( , $here ) = self::a_click_before();
		$run            = self::stopped_with_an_open_run( self::asked() );
		if ( ! $kept ) {
			$chains                          = self::chains();
			$chains[0]['held']               = '';
			$chains[0]['goes'][0]['run']     = 0;
			$chains[0]['goes'][0]['begins'] = (int) AB_MCP_Sync_Run::get( $run )['created'];
			update_option( AB_MCP_Transfer_All::OPTION, $chains, false );
			self::keep_click( array( 'stop' => false, 'held' => '' ) );
			self::tab_closed();
		}
		if ( $undo ) {
			self::undo_by_itself();
			self::assertSame( array(), self::published() );
			self::assertSame( 'Gleich.', get_post( $here )->post_content );
			$text = self::card();
			self::assertStringContainsString( 'Undone. Your live site is as it was before.', $text );
			self::assertStringNotContainsString( 'on hold', $text );
		} else {
			self::assertSame( '', self::put() );
			self::put_live( '', null, false );
			self::assertSame( 'done', self::click_now()['phase'], (string) self::click_now()['held'] );
			self::assertSame( 'Kopie.', get_post( $here )->post_content );
		}
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
	}

	/**
	 * The other side of it. Prüft: a run the same person began by hand in the
	 * row of the piece stays open, and «Undo» waits for it (sentence 22).
	 * Sonst: a click closes what is not its own.
	 */
	public function testARunBegunByHandIsNeverClosedByTheClick(): void {
		self::a_click_before();
		$click = self::asked();
		self::chains_refused( static fn(): bool => true, static fn() => self::put( 'go', (string) $click['print'] ) );
		$in    = AB_MCP_Transfer::view()['entrance'];
		$row   = array_column( $in['pieces'], null, 'n' )[ self::n_of( $in, 'extra' ) ];
		$begun = AB_MCP_Transfer::begin_piece( (string) $in['report']['report_id'], (int) $row['n'], (string) $row['form'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::sent_undo();
		self::assertStringContainsString( 'Undo is on hold: another takeover is still open on this site.', self::card() );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( (int) $begun['run_id'] )['state'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/**
	 * And a run of the click that wrote. Prüft: a click that stopped with it
	 * open does not close it when it is clicked again, and offers its own
	 * «Undo», which does.
	 * Sonst: the click goes on over what is half written.
	 */
	public function testAnOpenRunOfTheClickThatWroteIsNotClosedByIt(): void {
		self::new_pages( 1 );
		$run = self::stopped_with_an_open_run( self::asked() );
		self::keep_step( $run, 2, 'done' );
		self::assertSame( '', self::put() );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertStringContainsString( 'Stopped after 1 of 1 changes. A takeover is still open on this site: finish or abort it', self::card() );
		self::undo_by_itself();
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
	}

	/** @return array<string,array{0:bool}> */
	public static function failed_steps(): array {
		return array(
			'before it began'   => array( true ),
			'after it had begun' => array( false ),
		);
	}

	/**
	 * A click whose one write step failed. Prüft: where that step never began
	 * (its journal, which the begin writes with it, is missing: its pair did
	 * not read) the click wrote nothing and «Undo» of the click before it
	 * stays; where it had begun (the live page changed after the check)
	 * nothing says so, and it is gone, as before.
	 * Sonst: red at ea26bd85 for the first, the card offers no such «Undo».
	 */
	#[DataProvider( 'failed_steps' )]
	public function testAStepThatNeverBeganLeavesTheUndoOfTheClickBefore( bool $never ): void {
		list( $first, $here ) = self::a_click_before();
		$click                = self::asked();
		global $wpdb;
		$steps = AB_MCP_Sync_Schema::table( 'steps' );
		$pairs = AB_MCP_Sync_Schema::table( 'pairs' );
		$at    = 0;
		$fail  = static function ( $sql ) use ( $steps, $pairs, $never, $here, &$at, $wpdb ) {
			if ( 0 === $at && str_starts_with( (string) $sql, "UPDATE `$steps`" ) && str_contains( (string) $sql, "state = 'done'" ) ) {
				$at = 1; // The check is done; the write step is next.
			} elseif ( 1 === $at && $never && str_starts_with( (string) $sql, "SELECT * FROM $pairs WHERE id = " ) ) {
				$at = 2;
				return 'SELECT * FROM `ab_it_no_such_table`';
			} elseif ( 1 === $at && ! $never ) {
				$at = 2;
				wp_update_post( wp_slash( array( 'ID' => $here, 'post_content' => 'Von Hand.' ) ) );
			}
			return $sql;
		};
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $fail );
		try {
			self::put_live( (string) $click['print'] );
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $quiet );
		}
		self::assertSame( 2, $at );
		$run  = self::click_runs( (string) self::click_now()['id'] )[0];
		$step = AB_MCP_Sync_Run::step( $run, 2 );
		self::assertSame( array( 'failed', $never ), array( $step['state'], null === $step['parts'] ), (string) wp_json_encode( $step ) );
		self::assertSame( $never ? 1 : 0, preg_match( '/\(2 changes\) · Undo/', self::card() ), self::card() );
		if ( $never ) {
			self::undo_by_itself();
			self::assertSame( array(), self::published() );
			self::assertGreaterThan( 0, (int) self::click_of( (string) $first['id'] )['undone'] );
		}
	}

	/**
	 * A click whose run only staged the files of a plugin, away from the live
	 * site, after a click that went live. Prüft, with the steps as Pro keeps
	 * them: where each step says itself that it staged (its result, or its
	 * journal where the stage was refused after it) and no swap began, the
	 * «Undo» of the click before stays and takes it back whole; where a swap
	 * was made or begun, or nothing at the step says that it only staged, the
	 * click counts as one that wrote and offers its own.
	 * Sonst: red at e7588c64 for the staged ones, the «Undo» of the click
	 * before is gone although the live site is as that click left it.
	 */
	public function testAClickThatOnlyStagedLeavesTheUndoOfTheClickBefore(): void {
		list( $first, $here ) = self::a_click_before();
		$unit                 = static fn( int $seq, string $op ): array => array(
			'seq'     => $seq,
			'op'      => $op,
			'unit_op' => 'update',
			'kind'    => 'plugin',
			'ref'     => 'ab-it-inaktiv',
			'pair_id' => null,
		);
		list( $click, $run ) = self::click_with_an_open_run_of_code( array( 'plugin|ab-it-inaktiv' => self::unit() ), array( $unit( 91, 'stage' ), $unit( 92, 'swap' ) ), 'extra' );
		$journal             = static fn( string $op ): array => array( 'unit' => array( 'kind' => 'plugin', 'ref' => 'ab-it-inaktiv', 'op' => $op ) );
		$ready               = array( 'message' => 'Staged.', 'staged' => array( 'kind' => 'plugin', 'ref' => 'ab-it-inaktiv' ) );
		$no                  = array( 'message' => 'Refused.' );
		global $wpdb;
		$steps = AB_MCP_Sync_Schema::table( 'steps' );
		foreach ( array(
			'staged and swapped'                    => array( true, array( 'done', $ready, $journal( 'stage' ) ), array( 'done', $no, $journal( 'swap' ) ) ),
			'staged, its swap unclear'              => array( true, array( 'done', $ready, $journal( 'stage' ) ), array( 'unclear', $no, $journal( 'swap' ) ) ),
			'staged, its swap failed'               => array( true, array( 'done', $ready, $journal( 'stage' ) ), array( 'failed', $no, $journal( 'swap' ) ) ),
			'refused, nothing says what it was'     => array( true, array( 'failed', $no, null ), array( 'skipped', $no, null ) ),
			'its result does not read'              => array( true, array( 'done', '{', $journal( 'stage' ) ), array( 'planned', null, null ) ),
			'here already, so nothing staged'       => array( false, array( 'done', $ready, null ), array( 'skipped', $no, null ) ),
			'its stage refused after it was staged' => array( false, array( 'failed', $no, $journal( 'stage' ) ), array( 'skipped', $no, null ) ),
			'staged, its swap still planned'        => array( false, array( 'done', $ready, $journal( 'stage' ) ), array( 'planned', null, null ) ),
		) as $case => list( $wrote, $stage, $swap ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM `$steps` WHERE run_id = %d AND seq > 90", $run ) ); // phpcs:ignore WordPress.DB
			foreach ( array( 91 => $stage, 92 => $swap ) as $seq => list( $state, $result, $parts ) ) {
				self::code_step( $run, $seq, $state );
				$kept = array_map( static fn( $one ) => is_array( $one ) ? \AB_MCP_Sync_Canon::encode( $one ) : $one, array( 'result' => $result, 'parts' => $parts ) );
				self::assertNotFalse( $wpdb->update( $steps, $kept, array( 'run_id' => $run, 'seq' => $seq ) ) ); // phpcs:ignore WordPress.DB
			}
			$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
			self::assertSame( 1, preg_match_all( '/name="state" value="([^"]*)"/', $html, $of ), $case );
			self::assertSame( (string) ( $wrote ? $click : $first )['print'], $of[1][0], $case . ': ' . self::text( $html ) );
			self::assertSame( $wrote, str_contains( self::text( $html ), 'To take back what went live, click Undo.' ), $case );
		}
		self::undo_by_itself();
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'], 'It held the «Undo» up no more.' );
		self::assertSame( array(), self::published(), 'What the first click put live went back.' );
		self::assertSame( 'Gleich.', get_post( $here )->post_content );
		self::assertGreaterThan( 0, (int) self::click_of( (string) $first['id'] )['undone'] );
	}

	/** «Take all back» of the chain of the click $id, to its end. */
	private static function all_back( string $id ): void {
		$print   = (string) AB_MCP_Transfer_All::put_chains( $id )[0]['print'];
		$preview = AB_MCP_Transfer::view()['chain']['back']['preview'] ?? null;
		self::assertIsArray( $preview );
		self::until( static fn() => AB_MCP_Transfer_All::back( $print, (string) $preview['print'], true ), '/^Undone completely/' );
	}

	/**
	 * A click «Take all back» took back whole. Prüft: its line offers no
	 * «Undo» more, neither at once nor beside a later click that wrote
	 * nothing, and a form shown before is out of date.
	 * Sonst: red at ea26bd85, «Undo» again, which finds nothing to take back.
	 */
	public function testAClickTakenBackWholeOffersNoUndo(): void {
		list( $first ) = self::a_click_before();
		self::fetch();
		self::all_back( (string) $first['id'] );
		self::assertSame( array(), self::published() );
		self::assertNull( self::sent_undo(), 'At once.' );
		self::asked();
		self::keep_click( array( 'moved' => time() - AB_MCP_Transfer_All::FRESH - 1 ) );
		self::assertNull( self::sent_undo(), 'Beside a question that rests.' );
		$said = AB_MCP_Put_Live::undo( (string) $first['print'], true );
		self::assertSame( 'ab_mcp_put_live_stale', is_wp_error( $said ) ? $said->get_error_code() : $said );
	}

	/**
	 * The same for a click that stopped with one of two pages live. Prüft: its
	 * sentence advises «Undo» as long as it is offered beside it, and no more
	 * once «Take all back» took back what it put live.
	 * Sonst: red at c8ed8d86, «To take back what went live, click Undo.»
	 * without such a button.
	 */
	public function testAStoppedClickTakenBackWholeAdvisesNoUndo(): void {
		self::new_pages( 2 );
		$click = self::asked();
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		self::tab_closed();
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. To go on, click Put this state live. To take back what went live, click Undo. Undo', self::card() );
		self::all_back( (string) $click['id'] );
		self::assertSame( array(), self::published() );
		$text = self::card();
		self::assertStringContainsString( 'Stopped after 1 of 2 changes. To go on, click Put this state live.', $text );
		self::assertStringNotContainsString( 'Undo', $text );
	}

	/**
	 * An empty open run of a later click, closed by the «Undo» of the click
	 * before. Prüft: while another request holds the lock of the write
	 * boundary the Undo waits, as for its own runs, then runs to its end.
	 * Sonst: red at c8ed8d86, «Undo is on hold: another takeover is still
	 * open», though nothing holds it but that lock.
	 */
	public function testUndoWaitsToCloseTheEmptyRunOfALaterClick(): void {
		self::a_click_before();
		$run = self::stopped_with_an_open_run( self::asked() );
		self::write_lock( true );
		self::assertFalse( self::sent_undo(), 'The click of the person.' );
		$text = self::card();
		self::assertStringNotContainsString( 'on hold', $text );
		self::assertTrue( self::sent_undo(), 'The page goes on by itself.' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		self::write_lock( false );
		self::undo_by_itself();
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * The same run where another request writes a step of it right before the
	 * «Undo» gets the lock. Prüft: it is not closed, and nothing goes back
	 * under what it wrote.
	 * Sonst: red at c8ed8d86, closed as aborted, as it was read before the
	 * lock was taken.
	 */
	public function testARunThatWroteMeanwhileIsNotClosedAsEmpty(): void {
		self::a_click_before();
		$run   = self::stopped_with_an_open_run( self::asked() );
		$wrote = false;
		$write = static function ( $sql ) use ( $run, &$wrote ) {
			if ( ! $wrote && str_contains( (string) $sql, "'" . \AB_MCP_Change_Lock::OPTION . "'" ) && 1 === preg_match( '/^\s*INSERT/i', (string) $sql ) ) {
				$wrote = true;
				self::keep_step( $run, 2, 'done' );
			}
			return $sql;
		};
		add_filter( 'query', $write );
		try {
			self::sent_undo();
		} finally {
			remove_filter( 'query', $write );
		}
		self::assertTrue( $wrote );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run )['state'] );
		self::assertSame( array( 'neu1', 'neu2' ), self::published() );
	}

	/** @return array<string,array{0:string}> When the other request holds the lock. */
	public static function busy(): array {
		return array(
			'as a way back is to begin'      => array( 'begin' ),
			'as a way back begun is to go on' => array( 'way' ),
			'as an open run is to be closed' => array( 'open' ),
		);
	}

	/** A click with two pages live, and with $when open the run of a third left open; «Undo» clicked while another request holds the lock from $when on. */
	private static function undo_while_busy( string $when ): array {
		self::new_pages( 'open' === $when ? 3 : 2 );
		$click = self::asked();
		if ( 'open' === $when ) {
			self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
			self::assertSame( '', self::put() );
			$k = self::next_piece();
			self::keep_piece( 0, $k, array( 'begins' => time() ) );
			self::keep_piece( 0, $k, array( 'run' => self::begin_piece( $k ) ) );
			self::tab_closed();
		} else {
			self::put_live( (string) $click['print'] );
		}
		$hook = 'update_option_' . AB_MCP_Put_Live::OPTION;
		$lock = static function ( $old, $value ): void {
			if ( array_sum( array_column( (array) ( $value[0]['undo']['runs'] ?? array() ), 'way' ) ) > 0 ) {
				self::write_lock( true );
			}
		};
		if ( 'way' === $when ) {
			add_action( $hook, $lock, 10, 2 );
		} else {
			self::write_lock( true );
		}
		self::assertFalse( self::sent_undo(), 'The click of the person.' );
		remove_action( $hook, $lock, 10 );
		return self::click_runs( (string) $click['id'] );
	}

	/** The newest click, its Undo busy for $seconds more. */
	private static function busy_since( int $seconds ): void {
		self::keep_click( array( 'undo' => array( 'busy' => (int) self::click_now()['undo']['busy'] - $seconds ) ) );
	}

	/**
	 * «Undo» while another request writes on the live site. Prüft, over the
	 * form of the card, with the lock of the write boundary held as a way
	 * back is to begin, as one begun is to go on, and as an open run of the
	 * click is to be closed: the Undo shows that it goes on (the mark) and
	 * says nothing of a change that could not be undone; once the lock is
	 * free it runs to its end without a click, each run back once.
	 * Sonst: red at ea26bd85, it stops, «2 changes could not be fully undone».
	 */
	#[DataProvider( 'busy' )]
	public function testUndoWaitsWhileAnotherRequestWrites( string $when ): void {
		$runs = self::undo_while_busy( $when );
		self::busy_since( 50 );
		for ( $i = 0; $i < 2; $i++ ) {
			$text = self::card();
			self::assertStringNotContainsString( 'could not be', $text );
			self::assertStringNotContainsString( 'on hold', $text );
			self::assertTrue( self::sent_undo(), 'The page goes on by itself.' );
		}
		self::assertCount( 2, self::published(), 'Nothing went back so far.' );
		self::write_lock( false );
		self::undo_by_itself();
		self::assertSame( array(), self::published() );
		self::assertSame( array(), array_diff( self::ways( $runs ), array( 0, 1 ) ), 'Each run back once.' );
		self::assertArrayNotHasKey( 'busy', self::click_now()['undo'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * The same where the other request goes on. Prüft: a minute after the
	 * first busy try the Undo stops, without the mark, with «Undo is on hold:
	 * AlphaBridge is still busy …» and its button, and never «could not
	 * be fully undone»; a click tries for another minute, and once the lock is
	 * free it runs to its end, each run back once.
	 * Sonst: the page goes round without an end, or a click finds the minute
	 * used up.
	 */
	#[DataProvider( 'busy' )]
	public function testUndoStopsAMinuteAfterTheFirstBusyTry( string $when ): void {
		$runs = self::undo_while_busy( $when );
		self::busy_since( 61 );
		self::assertTrue( self::sent_undo() );
		$html = AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		$text = self::text( $html );
		self::assertStringContainsString( 'Undo is on hold: AlphaBridge is still busy with something else on this site. Click Undo again in a moment.', $text );
		self::assertStringNotContainsString( 'could not be', $text );
		self::assertStringContainsString( '· Undo', $text );
		self::assertCount( 2, self::published() );
		self::assertFalse( self::sent_undo(), 'A click of the person, no mark.' );
		self::assertTrue( self::sent_undo(), 'And it waits anew.' );
		self::write_lock( false );
		self::undo_by_itself();
		self::assertSame( array(), self::published() );
		self::assertSame( array(), array_diff( self::ways( $runs ), array( 0, 1 ) ), 'Each run back once.' );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/* ------------------------------------------ «Undo» without a report */

	/** The card of the click on the page «Staging» a day later, when the last report holds no more: its HTML, '' for none; $step: the page a step of the card opens; $fetch: the form of the fetching below it. */
	private static function a_day_later( bool $step = false, ?string &$fetch = null ): string {
		\AB_MCP_Sync_Report::$clock = static fn(): int => time() + DAY_IN_SECONDS + MINUTE_IN_SECONDS;
		$_GET                       = $step ? array( 'ab_notice' => 'put_live' ) : array();
		try {
			$transfer = AB_MCP_Transfer::view();
			self::assertTrue( $transfer['anchored'] );
			self::assertNull( $transfer['report'], 'No report holds.' );
			$html  = (string) ( new \ReflectionMethod( \AB_MCP_Admin::class, 'transfer_pickup_html' ) )->invokeArgs( new \AB_MCP_Admin(), array( &$transfer ) );
			$fetch = (string) ( new \ReflectionMethod( \AB_MCP_Admin::class, 'transfer_fetch_html' ) )->invokeArgs( new \AB_MCP_Admin(), array( &$transfer ) );
			return 1 === preg_match( '#<section class="ab-card ab-ready".*?</section>#s', $html, $card ) ? $card[0] : '';
		} finally {
			\AB_MCP_Sync_Report::$clock = null;
			$_GET                       = array();
		}
	}

	/**
	 * «Undo» a day after the click, when no report holds and the copy need not
	 * answer. Prüft, over the page and its form: the line of the click stands
	 * with «Undo» as long as its backup is kept, without a word on the copy
	 * and without a button for a new click; «Undo» goes to its end there, the
	 * page that follows its last step says so, and opened again it is gone.
	 * The page fetches by itself as before, only not that one, which would be
	 * gone after a second.
	 * Sonst: red at e7588c64, the page shows nothing of the click; at c8ed8d86
	 * the page that says the end fetches by itself.
	 */
	public function testUndoStaysOnThePageWithoutAReport(): void {
		self::new_pages( 2 );
		self::put_live( (string) self::asked()['print'] );
		$html = self::a_day_later( false, $fetch );
		self::assertStringContainsString( ' data-ab-auto-open', $fetch, 'It fetches by itself.' );
		self::assertMatchesRegularExpression( '/^Put live \d{4}-\d{2}-\d{2} \d{2}:\d{2} \(2 changes\) · Undo$/', self::text( $html ) );
		self::assertStringContainsString( 'id="ab-ready-title"', $html, 'The page comes back to it after a step.' );

		$chains = self::chains();
		update_option( AB_MCP_Transfer_All::OPTION, array(), false );
		self::assertSame( '', self::a_day_later(), 'Without its backup.' );
		update_option( AB_MCP_Transfer_All::OPTION, $chains, false );

		self::assertFalse( self::sent_undo( $html ), 'The click of the person.' );
		for ( $i = 0; $i < 10; $i++ ) {
			$html = self::a_day_later( true, $fetch );
			self::assertStringNotContainsString( ' data-ab-auto="', $fetch, 'It fetches beside no «Undo», nor beside its end.' );
			self::assertStringNotContainsString( 'Put this state live', self::text( $html ) );
			self::assertStringNotContainsString( 'Your staging copy is ready', self::text( $html ) );
			if ( null === self::sent_undo( $html ) ) {
				break;
			}
		}
		self::assertSame( array(), self::published() );
		self::assertMatchesRegularExpression( '/\(2 changes\) · undone at .* Undone\. Your live site is as it was before\.$/', self::text( $html ) );
		self::assertSame( '', self::a_day_later( false, $fetch ) );
		self::assertStringContainsString( ' data-ab-auto-open', $fetch, 'Opened again it does.' );
		AB_MCP_Transfer::keep_outcome( new \WP_Error( 'ab_it', 'Not reached.' ) );
		self::a_day_later( true, $fetch );
		self::assertStringContainsString( ' data-ab-auto-open', $fetch, 'And after the answer of another step.' );
	}

	/**
	 * «Undo» a day after the click, while the page still fetches. Prüft, with
	 * the lock of the fetching held: the Undo shows that it goes on and says
	 * nothing of a change that could not be undone; after a minute it stops
	 * with «Undo is on hold: AlphaBridge is still busy …» and its button; once
	 * the fetching is done a click runs it to its end.
	 * Sonst: red at c8ed8d86, «2 changes could not be fully undone».
	 */
	public function testUndoWaitsWhileTheStateIsFetched(): void {
		self::new_pages( 2 );
		self::put_live( (string) self::asked()['print'] );
		$lock = \AB_MCP_Sync_Order::lock( AB_MCP_Sync_Pickup::OPTION_LOCK, AB_MCP_Sync_Pickup::LOCK_TTL );
		self::assertIsString( $lock );
		try {
			self::assertFalse( self::sent_undo( self::a_day_later() ), 'The click of the person.' );
			$html = self::a_day_later( true );
			self::assertMatchesRegularExpression( '/\(2 changes\) · Undo/', self::text( $html ) );
			self::assertStringNotContainsString( 'could not be', self::text( $html ) );
			self::assertStringNotContainsString( 'on hold', self::text( $html ) );
			self::busy_since( 61 );
			self::assertTrue( self::sent_undo( $html ), 'The page goes on by itself.' );
			$html = self::a_day_later( true, $fetch );
			self::assertStringContainsString( ' data-ab-auto-open', $fetch, 'On hold, it fetches as before.' );
			self::assertStringContainsString( '· Undo Undo is on hold: AlphaBridge is still busy with something else on this site. Click Undo again in a moment.', self::text( $html ) );
			self::assertStringNotContainsString( 'could not be', self::text( $html ) );
			self::assertCount( 2, self::published() );
		} finally {
			\AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Pickup::OPTION_LOCK, (string) $lock );
		}
		self::assertFalse( self::sent_undo( $html ), 'A click of the person, no mark.' );
		self::undo_by_itself();
		self::assertSame( array(), self::published() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
	}

	/* ---------------- the theme switch of the click: widget areas and menu positions */

	/** What the two themes of these cases register: their widget areas, their menu positions. */
	private const THEMES = array(
		'twentyseventeen' => array( array( 'sidebar-1', 'sidebar-2', 'sidebar-3' ), array( 'top', 'social' ) ),
		'twentytwentyone' => array( array( 'sidebar-1' ), array( 'primary', 'footer' ) ),
	);

	/** The key of the theme switch in the list of an entrance. */
	private const SWITCH = 'theme_choice|theme_choice';

	/** @var array|null What this process had before loads() (areas, positions, widgets, the writers), put back by unloads(). */
	private static $had = null;

	/** @var array[] What the part content found of each thing of the list, by round and key: result and action of the report, whether confirmed(). */
	private static $found = array();

	/** @var string[] What the plan of the part content locks, by key: it names a menu that does not go along. */
	private static $locked = array();

	/** This process as a request of A that loaded its theme $theme: its areas, its positions, the widgets there now. */
	private static function loads( string $theme ): void {
		global $wp_registered_sidebars, $_wp_registered_nav_menus, $wp_registered_widgets, $wp_widget_factory;
		wp_cache_flush();
		self::assertSame( $theme, get_stylesheet() );
		$wp_registered_sidebars = array();
		foreach ( self::THEMES[ $theme ][0] as $area ) {
			register_sidebar( array( 'id' => $area, 'name' => 'Bereich ' . $area ) );
		}
		$_wp_registered_nav_menus = array_combine( self::THEMES[ $theme ][1], self::THEMES[ $theme ][1] );
		$wp_registered_widgets    = array();
		foreach ( $wp_widget_factory->widgets as $widget ) {
			$widget->_register();
		}
		if ( in_array( 'ab-it-pack.php', (array) get_option( 'active_plugins' ), true ) ) {
			( new \WP_Widget( 'pack', 'Pack' ) )->_register();
		}
	}

	/** On A a plugin with a widget of its own (pack), switched on or off in a process of the site. */
	private static function pack( bool $on ): void {
		$file = \AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/plugins/ab-it-pack.php';
		self::assertNotFalse( file_put_contents( $file, "<?php\n/* Plugin Name: AB IT Pack */\nadd_action( 'widgets_init', static function () {\n\tregister_widget( new WP_Widget( 'pack', 'Pack' ) );\n} );\n" ) );
		\AB_MCP_IT_Process::calls( 'a', array( 'calls' => array( array( 'call' => $on ? 'activate_plugin' : 'deactivate_plugins', 'args' => array( 'ab-it-pack.php' ) ) ) ) );
		self::assertSame( $on, str_contains( (string) \AB_MCP_IT_Sites::option_row( 'a', 'active_plugins' )['option_value'], 'ab-it-pack.php' ) );
		wp_cache_flush();
	}

	/** This process as it was before loads(). */
	private static function unloads(): void {
		$pack = \AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/plugins/ab-it-pack.php';
		if ( file_exists( $pack ) ) {
			unlink( $pack );
		}
		self::$found  = array();
		self::$locked = array();
		if ( null !== self::$had ) {
			list( $GLOBALS['wp_registered_sidebars'], $GLOBALS['_wp_registered_nav_menus'], $GLOBALS['wp_registered_widgets'], $writers ) = self::$had;
			( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $writers );
			self::$had = null;
			wp_cache_flush();
		}
	}

	/** The theme $theme switched to on $site in a process of the site, then $more in the same process, before any other request. */
	private static function theme( string $site, string $theme, array $more = array() ): void {
		\AB_MCP_IT_Process::calls( $site, array( 'calls' => array_merge( array( array( 'call' => 'switch_theme', 'args' => array( $theme ) ) ), $more ) ) );
		self::assertSame( $theme, \AB_MCP_IT_Sites::option_row( $site, 'stylesheet' )['option_value'] );
	}

	/** A page of A as a visitor opens it: WordPress moves widgets and menus after a switch. */
	private static function visited(): void {
		self::assertNotFalse( file_get_contents( \AB_MCP_IT_Sites::url( 'a', '/' ) ) );
	}

	/** The settings of the text widgets $numbers. */
	private static function texts( array $numbers ): array {
		$out = array( '_multiwidget' => 1 );
		foreach ( $numbers as $i => $n ) {
			$out[ $n ] = array( 'title' => 'T' . $i, 'text' => 'Text ' . $i . '.', 'filter' => true, 'visual' => true );
		}
		return $out;
	}

	/** Every entry of the report $id, as Pro reads them. */
	private static function entries_of( string $id ): array {
		$found = \AB_MCP_Sync_Report::find( $id, (string) \AB_MCP_Sync_Anchor::active()['source_id'] );
		self::assertIsArray( $found );
		$out = array();
		foreach ( (array) $found['index']['parts'] as $part ) {
			$out = array_merge( $out, \AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, \AB_MCP_Sync_Report::concurrent() ) );
		}
		return $out;
	}

	/**
	 * What the entrance lists of the report $id, as Pro will with this branch
	 * (K3c): the theme switch, each widget area, menu and menu item the copy
	 * changed or made; an area made there only with widgets, never the
	 * inactive ones.
	 */
	private static function moving( string $id ): array {
		$out = array();
		foreach ( self::entries_of( $id ) as $one ) {
			if ( 'environment' === $one['kind'] && 'theme_choice' === $one['subtype'] && $one['staging']['stylesheet'] !== $one['live']['stylesheet'] ) {
				$out[ self::SWITCH ] = array(
					'kind'    => 'environment',
					'subtype' => 'theme_choice',
					'ref'     => 'theme_choice',
					'name'    => (string) $one['staging']['stylesheet'],
				);
			}
			$ref = (string) ( $one['staging']['ref'] ?? '' );
			if ( ! in_array( $one['kind'], array( 'widget_area', 'menu', 'menu_item' ), true ) || 'wp_inactive_widgets' === $ref || ! in_array( $one['action'], array( 'take_over', 'create' ), true ) ) {
				continue;
			}
			if ( 'create' === $one['action'] && 'widget_area' === $one['kind'] && array() === (array) ( $one['staging']['instances'] ?? array() ) ) {
				continue;
			}
			$out[ $one['kind'] . '|' . $ref ] = array(
				'kind'    => $one['kind'],
				'subtype' => (string) ( $one['subtype'] ?? '' ),
				'staging' => array( 'ref' => $ref ),
				'live'    => array( 'ref' => $one['live']['ref'] ?? 0 ),
				'name'    => (string) ( $one['staging']['identity']['slug'] ?? $ref ),
			);
		}
		return $out;
	}

	/** The pairs of the widget areas and of the menus (by slug) of both sites, as wp_site_pairs makes them where they are equal, beside those the fetching made. */
	private static function areas_and_menus_paired(): void {
		$active = \AB_MCP_Sync_Anchor::active();
		$source = \AB_MCP_Sync_Inventory::source( array( home_url(), (string) \AB_MCP_Sync_Anchor::partner() ) );
		$lines  = \AB_MCP_Staging_Gate::as_person(
			static function () use ( $active ) {
				$found = \AB_MCP_Sync_Report::find( (string) \AB_MCP_Sync_Report::mine(), (string) $active['source_id'] );
				return is_wp_error( $found ) ? $found : \AB_MCP_Sync_Report::packages( (array) $found['head']['packages'] );
			}
		);
		self::assertNotWPError( $lines );
		foreach ( $lines['lines'] as $line ) {
			if ( ! in_array( $line['kind'], array( 'widget_area', 'menu' ), true ) ) {
				continue;
			}
			$menu = 'menu' === $line['kind'] ? wp_get_nav_menu_object( (string) $line['identity']['slug'] ) : null;
			$ref  = 'menu' === $line['kind'] ? ( $menu ? (string) $menu->term_id : '' ) : (string) $line['ref'];
			$here = '' === $ref ? null : \AB_MCP_Sync_Db_Kinds::for_pair( $line['kind'] )->canonical( array( 'ref' => $ref, 'source' => $source ) );
			if ( ! is_array( $here ) || is_array( \AB_MCP_Sync_Pairs::find_live( (string) $active['source_id'], $line['kind'], $ref ) ) ) {
				// Not here, or the fetching paired it, as it was the same.
				continue;
			}
			$pair = \AB_MCP_Sync_Pairs::create(
				array(
					'source_id'    => (string) $active['source_id'],
					'kind'         => $line['kind'],
					'live_ref'     => $ref,
					'staging_ref'  => (string) $line['ref'],
					'canon'        => $here['canon'],
					'base_live'    => $here['hash'],
					'base_staging' => $line['hash'],
					'base_origin'  => 'proposal',
					'base_extra'   => 'menu' === $line['kind'] ? null : array( 'instances' => array( 'live' => $here['instances'], 'staging' => $line['instances'] ) ),
				)
			);
			self::assertIsArray( $pair, is_wp_error( $pair ) ? $pair->get_error_message() : '' );
		}
	}

	/**
	 * Both sites on $from with $areas (the numbers of their text widgets, or
	 * a navigation widget with the menu Haupt; on the copy ten more, its
	 * menus with other ids too) and the menus $menus
	 * by name at their positions, everything paired; then the copy on $to,
	 * as WordPress moves it, with $steps, and a new page. The question with
	 * the entrance that lists what moves; its part code: a step that does
	 * nothing, then the page as a run of its own, and after it the switch
	 * with the calls of $during in the same process, visited after it ($visit). Its part
	 * content notes what it finds and takes what is confirmed. $before: what a
	 * person does on the live site before the question.
	 *
	 * @return array The click.
	 */
	private static function asked_with_a_switch( string $from, string $to, array $areas, array $menus, array $steps, ?callable $during = null, bool $visit = true, ?callable $before = null ): array {
		$writers   = new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' );
		self::$had = array( $GLOBALS['wp_registered_sidebars'], $GLOBALS['_wp_registered_nav_menus'] ?? array(), $GLOBALS['wp_registered_widgets'], $writers->getValue() );
		self::theme( 'a', $from );
		self::theme( 'b', $from );
		self::visited();
		wp_cache_flush();
		$numbers = array_filter( array_merge( ...array_values( $areas ) ), 'is_int' );
		$names   = static fn( int $more ): array => array_map( static fn( array $list ): array => array_map( static fn( $n ): string => is_int( $n ) ? 'text-' . ( $n + $more ) : 'nav_menu-' . ( (int) substr( $n, 9 ) + $more ), $list ), $areas ) + array( 'array_version' => 3 );
		update_option( 'widget_text', self::texts( $numbers ) );
		update_option( 'sidebars_widgets', $names( 0 ) );
		$on_b = array(
			array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => self::texts( array_map( static fn( int $n ): int => $n + 10, $numbers ) ) ),
			array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => $names( 10 ) ),
			array( 'op' => 'nav_menu', 'name' => 'Nur hier', 'as' => 'nurhier' ),
		);
		$at   = array();
		foreach ( $menus as $name => $position ) {
			$at[ $position ] = wp_create_nav_menu( $name );
			$on_b[]          = array( 'op' => 'nav_menu', 'name' => $name, 'as' => strtolower( $name ) );
		}
		set_theme_mod( 'nav_menu_locations', $at );
		update_option( 'widget_nav_menu', array( 2 => array( 'title' => '', 'nav_menu' => reset( $at ) ), '_multiwidget' => 1 ) );
		$on_b[] = array( 'op' => 'update_option', 'name' => 'widget_nav_menu', 'value' => array( 12 => array( 'title' => '', 'nav_menu' => '$haupt' ), '_multiwidget' => 1 ) );
		$on_b[] = array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array_combine( array_values( $menus ), array_map( static fn( string $name ): string => '$' . strtolower( $name ), array_keys( $menus ) ) ) );
		$b      = self::b( $on_b );
		self::pair();
		AB_MCP_Transfer::load();
		self::fetch();
		self::areas_and_menus_paired();
		self::theme( 'b', $to );
		self::b( array_merge( json_decode( strtr( (string) wp_json_encode( $steps ), array( '"$haupt"' => (string) (int) $b['haupt'], '"$nurhier"' => (string) (int) $b['nurhier'] ) ), true ), array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu1', 'Neu 1.' ), 'as' => 'neu1' ) ) ) );

		self::assertTrue( \AB_MCP_Sync_Writers::register( 'widget_area', \AB_MCP_Sync_Writers::WHOLE, PutLiveTestAreaWriter::class ) );
		self::assertTrue( \AB_MCP_Sync_Writers::register( 'menu', \AB_MCP_Sync_Writers::WHOLE, PutLiveTestMenuWriter::class ) );
		self::entrance( null );
		PutLiveTestEntrance::$listed           = static fn( $in ): array => self::listing_of( self::moving( (string) $in['report']['report_id'] ) );
		PutLiveTestEntrance::$names            = static fn( string $id ): array => array(
			'objects' => array_values( array_map( static fn( array $one ): array => array( 'kind' => $one['kind'], 'ref' => $one['staging']['ref'] ), array_diff_key( self::moving( $id ), array( self::SWITCH => true ) ) ) ),
		);
		$take                                  = self::take_piece( 'neu1' );
		$calls                                 = 0;
		PutLiveTestEntrance::$parts['code']    = static function ( array $click, callable $keep ) use ( $take, $to, $during, $visit, &$calls ) {
			if ( 0 === $calls++ ) {
				return 'step';
			}
			$did = $take( $click, $keep );
			if ( 'wrote' === $did ) {
				self::theme( 'a', $to, null === $during ? array() : $during() );
				if ( $visit ) {
					self::visited();
				}
				self::loads( $to );
				PutLiveTestEntrance::$wrote[ max( array_keys( (array) self::click_now()['pro']['runs'] ) ) ] = array( self::SWITCH => true );
			}
			return $did;
		};
		PutLiveTestEntrance::$parts['content'] = static fn( array $click, callable $keep ) => self::contents( $click, $keep );
		if ( null !== $before ) {
			$before();
		}
		return self::asked();
	}

	/** The part content of the attrappe: each thing of the list the click did not take yet noted (found); those confirmed taken by a closed run of their own. */
	private static function contents( array $click, callable $keep ) {
		$objects = array();
		foreach ( self::entries_of( (string) \AB_MCP_Sync_Report::mine() ) as $one ) {
			$key = $one['kind'] . '|' . (string) ( $one['staging']['ref'] ?? '' );
			if ( 'environment' === $one['kind'] || ! isset( $click['list'][ $key ] ) || isset( $click['took'][ $key ] ) ) {
				continue;
			}
			$yes = AB_MCP_Put_Live::confirmed( $one );
			self::$found[ (int) $click['round'] ][ $key ] = array( (string) $one['result'], (string) $one['action'], $yes );
			if ( $yes && in_array( $one['action'], array( 'take_over', 'create' ), true ) && ! in_array( $key, self::$locked, true ) ) {
				$objects[] = array(
					'seq'         => count( $objects ) + 1,
					'kind'        => $one['kind'],
					'staging_ref' => (string) $one['staging']['ref'],
				);
			}
		}
		if ( array() === $objects ) {
			return 'skip';
		}
		$like = AB_MCP_Sync_Run::get( max( array_keys( $click['runs'] ) ) );
		$run  = AB_MCP_Sync_Run::create( array( 'plan' => array( 'objects' => $objects ) ) + $like, array_map( static fn(): array => array( 'op' => 'write', 'phase' => 5, 'depends' => array() ), $objects ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertTrue( $keep( (int) $run['run_id'] ) );
		foreach ( $objects as $one ) {
			self::keep_step( (int) $run['run_id'], $one['seq'], 'done', array( 'message' => 'Written.' ) );
		}
		self::assertNotWPError( AB_MCP_Sync_Run::set_state( (int) $run['run_id'], 'open', 'closed_done' ) );
		return 'wrote';
	}

	private static function assertNotWPError( $value ): void {
		self::assertFalse( is_wp_error( $value ), is_wp_error( $value ) ? $value->get_error_message() : '' );
	}

	/** The key of the menu $slug in the list of the click. */
	private static function menu_key( array $click, string $slug ): string {
		return (string) array_search( $slug, array_map( static fn( array $one ): string => 'menu' === $one['kind'] ? $one['name'] : '', $click['pro']['list'] ), true );
	}

	/** The pair of the widget area $area. */
	private static function pair_of_area( string $area ) {
		return \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'widget_area', $area );
	}

	/** The switch from Twenty Seventeen of the cases below: widgets in two areas, of which WordPress makes one, and two menus; $third: those of the third area, which WordPress makes inactive. */
	private static function seventeen_to_twentyone( ?callable $during = null, bool $visit = true, ?callable $before = null, array $third = array() ): array {
		return self::asked_with_a_switch(
			'twentyseventeen',
			'twentytwentyone',
			array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 2 ), 'sidebar-2' => array( 3 ), 'sidebar-3' => $third ),
			array( 'Haupt' => 'top', 'Zweit' => 'social' ),
			array(
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => self::texts( array_merge( array( 12, 13 ), array_map( static fn( int $n ): int => $n + 10, $third ), array( 19 ) ) ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array_map( static fn( int $n ): string => 'text-' . ( $n + 10 ), $third ), 'sidebar-1' => array( 'text-12', 'text-13', 'text-19' ), 'array_version' => 3 ) ),
				array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array( 'primary' => '$haupt', 'footer' => '$haupt' ) ),
			),
			$during,
			$visit,
			$before
		);
	}

	/** The two directions of the switch: what makes the question, the areas and menus that go along, the area whose pair is asked, its instances on the live site and on the copy. */
	public static function directions(): array {
		return array(
			'two areas become one'          => array(
				static fn(): array => self::seventeen_to_twentyone(),
				'sidebar-1',
				array( 'live' => array( 'text-2', 'text-3' ), 'staging' => array( 'text-12', 'text-13' ) ),
			),
			'an area only the new theme has' => array(
				static fn(): array => self::asked_with_a_switch(
					'twentytwentyone',
					'twentyseventeen',
					array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 2 ) ),
					array( 'Haupt' => 'primary', 'Zweit' => 'footer' ),
					array(
						array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => self::texts( array( 12, 19 ) ) ),
						array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-12' ), 'sidebar-2' => array( 'text-19' ), 'sidebar-3' => array(), 'array_version' => 3 ) ),
						array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array( 'top' => '$haupt', 'social' => '$haupt' ) ),
					)
				),
				'sidebar-2',
				array( 'live' => array(), 'staging' => array() ),
			),
		);
	}

	/**
	 * What the theme switch of the click itself moves goes along. Prüft, in
	 * both directions, with a widget and a menu position the copy got after
	 * its own switch: once WordPress moved widgets and positions on the live
	 * site, the next report says of the area and of both menus take_over, and
	 * confirmed() yes; the pair of the area holds its widgets as they are now
	 * with their counterparts of the copy; nothing of the list waits nor is
	 * named, also not the menu that lost its position on both sites alike.
	 * Sonst: red at 46b4548b, a conflict (an area without a pair: on both
	 * sites), confirmed() no, and sentence 21 blames the live site.
	 */
	#[DataProvider( 'directions' )]
	public function testWhatTheThemeSwitchOfTheClickMovesGoesAlong( callable $ask, string $area, array $instances ): void {
		$click = $ask();
		$new   = self::menu_key( $click, 'nur-hier' );
		$keys  = array( 'widget_area|' . $area, self::menu_key( $click, 'haupt' ), self::menu_key( $click, 'zweit' ), $new );
		self::assertEqualsCanonicalizing( array_merge( $keys, array( self::SWITCH ) ), array_keys( $click['pro']['list'] ) );
		$extra = null;
		$take  = PutLiveTestEntrance::$parts['content'];
		PutLiveTestEntrance::$parts['content'] = static function ( array $click, callable $keep ) use ( $take, $area, &$extra ) {
			$extra = $extra ?? ( self::pair_of_area( $area )['base_extra'] ?? array() );
			return $take( $click, $keep );
		};
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		$first = self::$found[ min( array_keys( self::$found ) ) ];
		foreach ( $keys as $key ) {
			self::assertSame( $new === $key ? array( 'only_staging', 'create', true ) : array( 'changed_on_staging', 'take_over', true ), $first[ $key ], $key );
			self::assertArrayHasKey( $key, $click['pro']['took'] );
		}
		self::assertSame( $instances, $extra['instances'] ?? null );
		self::assertSame( $instances['live'], array_values( $extra['map'] ?? array( '-' ) ) );
		self::assertSame( $instances['staging'], array_map( 'strval', array_keys( $extra['map'] ) ) );
		self::assertSame( array(), $click['named'] );
		self::assertSame( self::UNCLEAR, self::left_now() );
	}

	/** What a person changes on the live site after «Yes», before the switch: the text of a widget (null: takes it out of its area). */
	public static function widgets_changed(): array {
		return array(
			'in the area listed'           => array( 2, 'Live geändert.' ),
			'in an area that goes into it' => array( 3, 'Live geändert.' ),
			'taken out of such an area'    => array( 3, null ),
		);
	}

	/**
	 * What was changed on the live site before the switch stays. Prüft, with
	 * a widget changed there after «Yes» and before the switch, in the area
	 * itself or in one WordPress makes part of it, or taken out of that one:
	 * the area is not confirmed and said by its name (behind); the menus go
	 * live all the same.
	 * Sonst: red at 46b4548b, the menus are not confirmed.
	 */
	#[DataProvider( 'widgets_changed' )]
	public function testAWidgetChangedOnTheLiveSiteBeforeTheSwitchStays( int $widget, ?string $text ): void {
		$click = self::seventeen_to_twentyone();
		self::put_live(
			(string) $click['print'],
			static function () use ( $widget, $text ): void {
				if ( null === $text ) {
					update_option( 'sidebars_widgets', array( 'sidebar-2' => array() ) + get_option( 'sidebars_widgets' ) );
					return;
				}
				$texts                    = get_option( 'widget_text' );
				$texts[ $widget ]['text'] = $text;
				update_option( 'widget_text', $texts );
			}
		);
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		foreach ( self::$found as $round ) {
			self::assertFalse( $round['widget_area|sidebar-1'][2] );
		}
		if ( null === $text ) {
			self::assertSame( array( 'text-2' ), get_option( 'sidebars_widgets' )['sidebar-1'] );
		} else {
			self::assertSame( $text, get_option( 'widget_text' )[ $widget ]['text'] );
		}
		self::assertArrayHasKey( self::menu_key( $click, 'haupt' ), $click['pro']['took'] );
		self::assertArrayHasKey( self::menu_key( $click, 'zweit' ), $click['pro']['took'] );
		self::assert_stays( array( array( 'widget_area', 'Bereich sidebar-1' ) ), $click );
	}

	/** What of the list stays for a check of the theme switch, by kind and name, and nothing else of the click waits nor is named. */
	private static function assert_stays( array $stays, array $click ): void {
		self::assertSame( array( $stays, array(), array() ), array( $click['behind'] ?? null, $click['named'], $click['open'] ) );
	}

	/** The widget areas of the live site as a person leaves them, $areas of them changed. */
	private static function left_so( array $areas ): void {
		wp_cache_flush();
		update_option( 'sidebars_widgets', $areas + get_option( 'sidebars_widgets' ) );
	}

	/** How a widget is taken off the live site by a person: before the question, after «Yes», right after the switch; the area sidebar-1 then. */
	public static function widgets_taken_away(): array {
		$inactive = static fn() => self::left_so( array( 'wp_inactive_widgets' => array( 'text-3' ), 'sidebar-2' => array() ) );
		$deleted  = static function (): void {
			update_option( 'widget_text', self::texts( array( 2 ) ) );
			self::left_so( array( 'sidebar-2' => array() ) );
		};
		$out      = static fn() => self::left_so( array( 'wp_inactive_widgets' => array( 'text-3' ), 'sidebar-1' => array( 'text-2' ) ) );
		$other    = static function (): void {
			update_option( 'widget_text', array( 4 => self::texts( array( 2 ) )[2] ) + self::texts( array( 2 ) ) );
			self::left_so( array( 'wp_inactive_widgets' => array( 'text-2' ), 'sidebar-1' => array( 'text-4' ) ) );
		};
		return array(
			'before the question'                    => array( $inactive, null, null, array( 'text-2' ) ),
			'deleted after it'                       => array( null, $deleted, null, array( 'text-2' ) ),
			'moved out again after the switch'       => array( null, null, $out, array( 'text-2' ) ),
			'replaced by one with the same settings' => array( $other, null, null, array( 'text-4' ), true ),
		);
	}

	/**
	 * A widget someone took off the live site does not come back. Prüft, with
	 * a widget of an area WordPress makes part of the one listed, taken away
	 * before the question, after it or after the switch, and with one replaced
	 * by another with the same settings: the area is not confirmed and said by
	 * its name, its widgets stay as the person left them; the menus go live
	 * all the same.
	 * Sonst: the copy has its counterpart, so the writer makes it anew, or
	 * refuses the area and with it all contents.
	 */
	#[DataProvider( 'widgets_taken_away' )]
	public function testAWidgetTakenOffTheLiveSiteDoesNotComeBack( ?callable $before, ?callable $then, ?callable $after, array $left, bool $alone = false ): void {
		$click = ! $alone ? self::seventeen_to_twentyone( null, true, $before ) : self::asked_with_a_switch(
			'twentyseventeen',
			'twentytwentyone',
			array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 2 ), 'sidebar-2' => array(), 'sidebar-3' => array() ),
			array( 'Haupt' => 'top', 'Zweit' => 'social' ),
			array(
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => self::texts( array( 12, 19 ) ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-12', 'text-19' ), 'array_version' => 3 ) ),
				array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array( 'primary' => '$haupt', 'footer' => '$haupt' ) ),
			),
			null,
			true,
			$before
		);
		self::assertArrayHasKey( 'widget_area|sidebar-1', $click['pro']['list'] );
		$code = PutLiveTestEntrance::$parts['code'];
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $code, $after ) {
			$did = $code( $click, $keep );
			if ( null !== $after && 'wrote' === $did ) {
				$after();
			}
			return $did;
		};
		self::put_live( (string) $click['print'], $then );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertSame( array( false ), array_unique( array_column( array_column( self::$found, 'widget_area|sidebar-1' ), 2 ) ) );
		self::assertSame( $left, get_option( 'sidebars_widgets' )['sidebar-1'] );
		foreach ( array( 'haupt', 'zweit', 'nur-hier' ) as $menu ) {
			self::assertArrayHasKey( self::menu_key( $click, $menu ), $click['pro']['took'] );
		}
		self::assert_stays( array( array( 'widget_area', 'Bereich sidebar-1' ) ), $click );
	}

	/** What is changed on the live site right after the switch, before WordPress moved anything: the calls there, what stays. */
	public static function changed_while_switching(): array {
		return array(
			'the text of a widget'    => array( static fn(): array => array( array( 'call' => 'update_option', 'args' => array( 'widget_text', array( 3 => array( 'title' => 'T1', 'text' => 'Live geändert.', 'filter' => true, 'visual' => true ) ) + self::texts( array( 2, 3 ) ) ) ) ), 'sidebar-1' ),
			'the order of the widgets' => array( static fn(): array => array( array( 'call' => 'update_option', 'args' => array( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-3', 'text-2' ), 'sidebar-3' => array(), 'array_version' => 3 ) ) ) ), 'sidebar-1' ),
			'a menu position'         => array( static fn(): array => array( array( 'call' => 'set_theme_mod', 'args' => array( 'nav_menu_locations', array( 'footer' => (int) wp_get_nav_menu_object( 'Haupt' )->term_id ) ) ) ), 'haupt' ),
		);
	}

	/**
	 * What is changed on the live site while the step switches stays. Prüft,
	 * with a change right after switch_theme(), before the request in which
	 * WordPress moves widgets and menus: what it changed is not confirmed and
	 * said by its name, the rest goes live. A change made while that
	 * request runs is overwritten by WordPress itself, as with every switch
	 * in wp-admin; no test here can show it.
	 * Sonst: red at 46b4548b, the rest is not confirmed either.
	 */
	#[DataProvider( 'changed_while_switching' )]
	public function testWhatIsChangedWhileTheClickSwitchesTheThemeStays( callable $during, string $stays ): void {
		$click = self::seventeen_to_twentyone( $during );
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assert_stays( array( 'haupt' === $stays ? array( 'menu', 'Haupt' ) : array( 'widget_area', 'Bereich ' . $stays ) ), $click );
		$rest = array_diff( array( 'widget_area|sidebar-1', self::menu_key( $click, 'haupt' ), self::menu_key( $click, 'zweit' ) ), array( 'widget_area|' . $stays, self::menu_key( $click, $stays ) ) );
		self::assertCount( 2, $rest );
		self::assertSame( array(), array_diff( $rest, array_keys( $click['pro']['took'] ) ) );
	}

	/**
	 * Before WordPress moved widgets and menus nothing is settled. Prüft, with
	 * no request to the live site between the switch and the next step of the
	 * click: the pair of the area is as before in that round and nothing is
	 * confirmed; once WordPress moved them, in the next round, all goes along.
	 * Sonst: red at 46b4548b for the next round.
	 */
	public function testNothingGoesAlongBeforeWordPressMovedTheWidgets(): void {
		$click = self::seventeen_to_twentyone( null, false );
		$area  = 'widget_area|sidebar-1';
		$pair  = self::pair_of_area( 'sidebar-1' );
		$pairs = array();
		$code  = PutLiveTestEntrance::$parts['code'];
		$take  = PutLiveTestEntrance::$parts['content'];
		PutLiveTestEntrance::$parts['code']    = static function ( array $click, callable $keep ) use ( $code ) {
			$did = $code( $click, $keep );
			if ( 'wrote' === $did ) {
				self::assertSame( 'twentyseventeen', \AB_MCP_IT_Sites::option_row( 'a', 'theme_switched' )['option_value'] );
			}
			return $did;
		};
		PutLiveTestEntrance::$parts['content'] = static function ( array $click, callable $keep ) use ( $take, &$pairs ) {
			$pairs[] = self::pair_of_area( 'sidebar-1' );
			return $take( $click, $keep );
		};
		self::put_live( (string) $click['print'] );
		$click  = self::click_now();
		$rounds = array_keys( self::$found );
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertSame( $pair, $pairs[0] );
		self::assertSame( array( 'conflict', 'choose', false ), self::$found[ $rounds[0] ][ $area ] );
		self::assertFalse( self::$found[ $rounds[0] ][ self::menu_key( $click, 'haupt' ) ][2] );
		self::assertSame( array( 'changed_on_staging', 'take_over', true ), self::$found[ $rounds[1] ][ $area ] );
		self::assertArrayHasKey( self::menu_key( $click, 'haupt' ), $click['pro']['took'] );
		self::assertSame( array(), $click['named'] );
		self::assertSame( self::UNCLEAR, self::left_now() );
	}

	/** When another menu comes to the position footer of the live site, which the copy gave Haupt. */
	public static function another_menu(): array {
		return array(
			'before the switch' => array( false ),
			'after it'          => array( true ),
		);
	}

	/**
	 * A menu that came to a position after the question is not replaced.
	 * Prüft, with another menu put on the position footer of the new theme
	 * after «Yes», which the copy gave Haupt: Haupt is not confirmed and said by
	 * its name, footer keeps that menu, all else goes live. A position
	 * given up by a menu the click itself wrote counts as held as before.
	 * Sonst: before the switch the reckoning of WordPress holds all the same
	 * (red without the fifth point): Haupt takes the position.
	 */
	#[DataProvider( 'another_menu' )]
	public function testAMenuThatCameToAPositionAfterTheQuestionIsNotReplaced( bool $after ): void {
		$click = self::seventeen_to_twentyone();
		$other = wp_create_nav_menu( 'Fremd' );
		$code  = PutLiveTestEntrance::$parts['code'];
		$put   = static function () use ( $other ): void {
			$mods                                 = (array) get_option( 'theme_mods_twentytwentyone', array() );
			$mods['nav_menu_locations']['footer'] = $other;
			update_option( 'theme_mods_twentytwentyone', $mods );
		};
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $code, $put, $after ) {
			$did = $code( $click, $keep );
			if ( $after && 'wrote' === $did ) {
				$put();
			}
			return $did;
		};
		self::put_live( (string) $click['print'], $after ? null : $put );
		$click = self::click_now();
		$haupt = self::menu_key( $click, 'haupt' );
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertSame( $other, (int) get_nav_menu_locations()['footer'] );
		self::assertSame( array( false ), array_unique( array_column( array_column( self::$found, $haupt ), 2 ) ) );
		self::assert_stays( array( array( 'menu', 'Haupt' ) ), $click );
		self::assertArrayHasKey( 'widget_area|sidebar-1', $click['pro']['took'] );
		self::assertArrayHasKey( self::menu_key( $click, 'nur-hier' ), $click['pro']['took'] );

		$list = array( 'menu|7' => array( 'kind' => 'menu', 'live' => array( 'ref' => 5 ) ) );
		$was  = array( 'places' => array( 'footer' => 5 ) );
		$now  = array( 'places' => array( 'footer' => 0 ) );
		self::assertSame( $was, \AB_MCP_Put_Live_Theme::given_up( $was, $now, $list, array( 'menu|7' => true ) ) );
		self::assertSame( $now, \AB_MCP_Put_Live_Theme::given_up( $was, $now, $list, array() ), 'Not one a person took away.' );
	}

	/**
	 * What needs a menu that stays is not said a second time. Prüft, with a
	 * menu the live site does not have, whose position another menu came to
	 * after «Yes»: it is said by its name; its link and the widget area with a
	 * navigation widget of it, which the plan locks for it, neither wait
	 * (sentence 17) nor get a sentence; the menus that are there go live.
	 * Sonst: the card counts them and names a reason that is not theirs.
	 */
	public function testWhatNeedsAMenuThatStaysIsNotSaidTwice(): void {
		$click = self::asked_with_a_switch(
			'twentyseventeen',
			'twentytwentyone',
			array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 2 ), 'sidebar-2' => array(), 'sidebar-3' => array() ),
			array( 'Haupt' => 'top', 'Zweit' => 'social' ),
			array(
				array( 'op' => 'update_option', 'name' => 'widget_nav_menu', 'value' => array( 14 => array( 'title' => '', 'nav_menu' => '$nurhier' ), '_multiwidget' => 1 ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-12', 'nav_menu-14' ), 'array_version' => 3 ) ),
				array( 'op' => 'nav_menu_item', 'menu' => '$nurhier', 'args' => array( 'menu-item-title' => 'Neu', 'menu-item-url' => 'https://example.org/', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish' ) ),
				array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array( 'primary' => '$haupt', 'footer' => '$nurhier' ) ),
			)
		);
		self::$locked = array( 'widget_area|sidebar-1', current( preg_grep( '/^menu_item\|/', array_keys( $click['pro']['list'] ) ) ) );
		self::assertIsString( self::$locked[1] );
		self::put_live(
			(string) $click['print'],
			static function (): void {
				update_option( 'theme_mods_twentytwentyone', array( 'nav_menu_locations' => array( 'footer' => wp_create_nav_menu( 'Fremd' ) ) ) + (array) get_option( 'theme_mods_twentytwentyone', array() ) );
			}
		);
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assert_stays( array( array( 'menu', 'Nur hier' ) ), $click );
		self::assertArrayHasKey( self::menu_key( $click, 'haupt' ), $click['pro']['took'] );
	}

	/**
	 * The same hash is not the same content. Prüft, with a navigation widget
	 * whose menu has on both sites the same number and is another menu: after
	 * the switch the area has the same hash on both, and still the click does
	 * not book it; the report says take_over, so its writer compares.
	 * Sonst: the live site keeps the navigation of another menu, and the click
	 * says it went live.
	 */
	public function testAnAreaWithTheSameHashIsLeftToItsWriter(): void {
		$click = self::asked_with_a_switch(
			'twentyseventeen',
			'twentytwentyone',
			array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 2 ), 'sidebar-2' => array( 'nav_menu-2' ), 'sidebar-3' => array() ),
			array( 'Haupt' => 'top', 'Zweit' => 'social' ),
			array( array( 'op' => 'update_option', 'name' => 'widget_nav_menu', 'value' => array( 12 => array( 'title' => '', 'nav_menu' => '$nurhier' ), '_multiwidget' => 1 ) ) )
		);
		$area  = 'widget_area|sidebar-1';
		$bound = array();
		$take  = PutLiveTestEntrance::$parts['content'];
		PutLiveTestEntrance::$parts['content'] = static function ( array $click, callable $keep ) use ( $take, $area, &$bound ) {
			$bound[] = array( $click['list'][ $area ]['bound'], isset( $click['took'][ $area ] ) );
			return $take( $click, $keep );
		};
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertSame( $bound[0][0]['staging'], $bound[0][0]['live'], 'The same hash on both sites.' );
		self::assertFalse( $bound[0][1], 'Not booked by the click.' );
		self::assertSame( array( 'changed_on_staging', 'take_over', true ), self::$found[ min( array_keys( self::$found ) ) ][ $area ] );
	}

	/** The pairs of the area only the new theme has and of the menu Haupt, without the time of their last write. */
	private static function pairs_of_the_switch(): array {
		$pairs = array( self::pair_of_area( 'sidebar-2' ), \AB_MCP_Sync_Pairs::find_live( (string) \AB_MCP_Sync_Anchor::active()['source_id'], 'menu', (string) wp_get_nav_menu_object( 'haupt' )->term_id ) );
		return array_map( static fn( $pair ) => is_array( $pair ) ? array_diff_key( $pair, array( 'updated' => true ) ) : $pair, $pairs );
	}

	/**
	 * A click that ends before its contents leaves the pairs as they were.
	 * Prüft, with the part content refused after the switch, or the tab closed
	 * there and «Undo»: the pair the click made for the new area is gone, that
	 * of the menu as before. A click that goes on gives them anew and takes
	 * both along.
	 * Sonst: the next report offers both as changed on the copy alone.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAClickThatEndsBeforeItsContentsLeavesThePairsAsTheyWere( bool $undo ): void {
		$click  = self::directions()['an area only the new theme has'][0]();
		$before = self::pairs_of_the_switch();
		$during = null;
		$take   = PutLiveTestEntrance::$parts['content'];
		self::assertNull( $before[0] );
		self::assertIsArray( $before[1] );
		PutLiveTestEntrance::$parts['content'] = static function () use ( &$during, $undo ) {
			$during = self::pairs_of_the_switch();
			return $undo ? 'step' : new \WP_Error( 'ab_it', 'Not now.' );
		};
		self::assertSame( '', self::put( 'go', (string) $click['print'] ) );
		for ( $i = 0; $i < 60 && null === $during; $i++ ) {
			self::put();
		}
		self::assertIsArray( $during[0] );
		self::assertNotSame( $before[1]['base_live'], $during[1]['base_live'] );
		if ( $undo ) {
			self::tab_closed();
			self::undo_all( (string) $click['print'] );
		} else {
			self::assertNotEmpty( self::click_now()['stop'] );
		}
		self::assertSame( $before, self::pairs_of_the_switch() );
		if ( $undo ) {
			return;
		}
		PutLiveTestEntrance::$parts['content'] = $take;
		self::put();
		self::put_live( (string) $click['print'], null, false );
		$click = self::click_now();
		self::assertSame( 'done', $click['phase'], (string) wp_json_encode( array( $click['held'], $click['pro'] ) ) );
		self::assertArrayHasKey( 'widget_area|sidebar-2', $click['pro']['took'] );
		self::assertArrayHasKey( self::menu_key( $click, 'haupt' ), $click['pro']['took'] );
	}

	/** The click up to its contents after the switch to a theme with an area more, where $fail answers the part content; the pairs before the switch and right before that answer. */
	private static function stopped_at_its_contents( callable $fail ): array {
		$click  = self::directions()['an area only the new theme has'][0]();
		$before = self::pairs_of_the_switch();
		$during = null;
		PutLiveTestEntrance::$parts['content'] = static function () use ( &$during, $fail ) {
			$during = self::pairs_of_the_switch();
			$fail();
			return new \WP_Error( 'ab_it', 'Not now.' );
		};
		self::put_live( (string) $click['print'] );
		self::assertNotEmpty( self::click_now()['stop'] );
		self::assertIsArray( $during[0] );
		return array( $before, $during );
	}

	/**
	 * A pair a run left as a rest keeps what the run made. Prüft, with the
	 * pair of the new area set to residual by a step that failed after it made
	 * a widget: once the click stops, that pair is there as the step left it;
	 * the pair of the menu, which no run wrote, is as before.
	 * Sonst: the mapping of the widget is lost and the next click makes it a
	 * second time.
	 */
	public function testAPairARunLeftAsARestStays(): void {
		list( $before, $during ) = self::stopped_at_its_contents(
			static function (): void {
				$id = (int) self::pair_of_area( 'sidebar-2' )['id'];
				self::assertNotWPError( \AB_MCP_Sync_Pairs::set_state( $id, 'residual', \AB_MCP_Sync_Pairs::snapshot_hash( \AB_MCP_Sync_Pairs::snapshot( $id ) ) ) );
			}
		);
		$now = self::pairs_of_the_switch();
		self::assertEquals( array( 'state' => 'residual' ) + $during[0], $now[0] );
		self::assertSame( $before[1], $now[1] );
	}

	/**
	 * The pairs go back all or none. Prüft, with a database that refuses the
	 * second of the two pairs as the click stops: the first is still as the
	 * click gave it; «Undo» then puts both back.
	 * Sonst: the click goes on with one pair of each kind and never settles
	 * them again.
	 */
	public function testThePairsGoBackAllOrNone(): void {
		$refuse = static fn( $sql ) => 0 === stripos( ltrim( (string) $sql ), 'UPDATE' ) && false !== strpos( (string) $sql, \AB_MCP_Sync_Schema::table( 'pairs' ) ) ? '' : $sql;
		try {
			list( $before, $during ) = self::stopped_at_its_contents( static fn() => add_filter( 'query', $refuse ) );
		} finally {
			remove_filter( 'query', $refuse );
		}
		self::assertSame( $during, self::pairs_of_the_switch() );
		self::undo_all( (string) self::click_now()['print'] );
		self::assertSame( $before, self::pairs_of_the_switch() );
	}

	/** What the switch of the click moves on the live site, as the database holds it: the theme, the widgets of each area, the menu positions of both themes, the pairs of the areas and menus. */
	private static function moved_rows(): array {
		global $wpdb;
		wp_cache_flush();
		$rows  = array(
			'stylesheet'       => \AB_MCP_IT_Sites::option_row( 'a', 'stylesheet' )['option_value'],
			'sidebars_widgets' => \AB_MCP_IT_Sites::option_row( 'a', 'sidebars_widgets' )['option_value'],
		);
		foreach ( array_keys( self::THEMES ) as $theme ) {
			$mods                       = (array) get_option( 'theme_mods_' . $theme, array() );
			$rows[ 'menus ' . $theme ]   = array_filter( (array) ( $mods['nav_menu_locations'] ?? array() ) );
			$rows[ 'widgets ' . $theme ] = $mods['sidebars_widgets']['data'] ?? null;
		}
		unset( $rows['widgets twentyseventeen'] );
		$rows['pairs'] = $wpdb->get_results( 'SELECT * FROM ' . \AB_MCP_Sync_Schema::table( 'pairs' ) . " WHERE kind IN ( 'widget_area', 'menu' ) ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB
		foreach ( $rows['pairs'] as $n => $pair ) {
			unset( $rows['pairs'][ $n ]['updated'] );
		}
		return $rows;
	}

	/**
	 * «Undo» of a click that switched to Twenty Twenty-One, each step a request
	 * of A with the theme that runs there. The way back of its page switches
	 * the theme back, as the step of Pro does; $after: what is done right then,
	 * before any other request. With $dies a request ends after that switch, at
	 * the hook of this name; $made: the runs of the contents wrote; $rest: what
	 * the way back does after the switch, in the same request of the page.
	 */
	private static function undone_with_the_switch( ?callable $after = null, string $dies = '', bool $made = false, ?callable $rest = null ): array {
		$click = self::click_now();
		$print = (string) $click['print'];
		if ( ! $made ) {
			// The attrappe wrote nothing in its runs of the contents.
			$click['pro']['runs'] = array_filter( $click['pro']['runs'], static fn( string $part ): bool => 'code' === $part );
			update_option( AB_MCP_Put_Live::OPTION, array( $click ) + get_option( AB_MCP_Put_Live::OPTION ), false );
		}
		$back  = static function () use ( $after, $rest ): void {
			if ( 'twentytwentyone' === \AB_MCP_IT_Sites::option_row( 'a', 'stylesheet' )['option_value'] ) {
				self::theme( 'a', 'twentyseventeen', null === $after ? array() : $after() );
				if ( null !== $rest ) {
					$rest();
				}
				wp_cache_flush();
			}
		};
		$hook  = $dies;
		$die   = static function ( $value ) use ( &$dies ) {
			if ( '' !== $dies && 'twentyseventeen' === \AB_MCP_IT_Sites::option_row( 'a', 'stylesheet' )['option_value'] ) {
				$dies = '';
				throw new \RuntimeException( 'The request ended.' );
			}
			return $value;
		};
		add_action( 'wp_trash_post', $back );
		add_action( 'before_delete_post', $back );
		add_filter( $hook, $die );
		try {
			for ( $i = 0; $i < 20 && 0 === (int) ( self::click_now()['undone'] ?? 0 ); $i++ ) {
				self::visited();
				wp_cache_flush();
				self::loads( get_option( 'stylesheet' ) );
				try {
					$said = AB_MCP_Put_Live::undo( $print, true );
					self::assertSame( '', $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
				} catch ( \RuntimeException $e ) {
					self::assertSame( 'The request ended.', $e->getMessage() );
				}
			}
		} finally {
			remove_action( 'wp_trash_post', $back );
			remove_action( 'before_delete_post', $back );
			remove_filter( $hook, $die );
		}
		self::assertSame( '', $dies, 'The request ended there.' );
		self::assertSame( 'twentyseventeen', \AB_MCP_IT_Sites::option_row( 'a', 'stylesheet' )['option_value'] );
		return self::click_now();
	}

	/**
	 * «Undo» of a click that switched the theme puts the widgets and menus
	 * back. Prüft, with widgets of two areas WordPress made one and two menus
	 * it moved, and a widget of a plugin that is turned off, which WordPress
	 * takes out of its area as it switches: theme, widgets of each area, menu
	 * positions and pairs are row for row as before the click, also where the
	 * request ended right after the theme was switched back, or once the
	 * widgets were back and before the settings of the theme left forgot them
	 * (the next one finishes it); the card says so, and a second click takes
	 * all along again.
	 * Sonst: red at e73861ca, the widgets stay in one area; at 4d0224fc
	 * the settings of the theme left keep them all in one, and WordPress turns
	 * a widget taken off since on again at the next switch.
	 */
	#[TestWith( array( '' ) )]
	#[TestWith( array( 'pre_update_option_ab_mcp_put_live' ) )]
	#[TestWith( array( 'update_option_sidebars_widgets' ) )]
	public function testUndoPutsTheWidgetsAndMenusOfAThemeSwitchBack( string $dies ): void {
		$click  = self::seventeen_to_twentyone( null, true, static fn() => update_option( 'sidebars_widgets', array( 'sidebar-3' => array( 'fremd-3' ) ) + get_option( 'sidebars_widgets' ) ) );
		$before = self::moved_rows();
		$keys   = array_keys( $click['pro']['list'] );
		self::put_live( (string) $click['print'] );
		self::assertSame( 'done', self::click_now()['phase'] );
		self::assertNotSame( $before['sidebars_widgets'], self::moved_rows()['sidebars_widgets'] );
		$click = self::undone_with_the_switch( null, $dies );
		self::assertGreaterThan( 0, (int) $click['undone'], (string) wp_json_encode( array( $click['undo'], $click['pro']['moved'] ) ) );
		self::assertSame( $before, self::moved_rows() );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::card() );
		if ( '' !== $dies ) {
			return;
		}
		$click = self::asked();
		self::assertSame( $keys, array_keys( $click['pro']['list'] ) );
		self::put_live( (string) $click['print'] );
		$click = self::click_now();
		self::assert_stays( array(), $click );
		self::assertSame( array(), array_diff( $keys, array_keys( $click['pro']['took'] ) ) );
	}

	/** What a person changes on the live site after the click: in the theme of the copy, or right after the Undo switched back; what stays as WordPress made it, the widgets (those of sidebar-1 then) or the menus. */
	public static function changed_after_the_click(): array {
		$lists = array( 'sidebar-1' => array( 'text-2' ), 'array_version' => 3 );
		return array(
			'a widget taken away'                => array( static fn() => update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array( 'text-3' ) ) + $lists ), null, 'sidebars_widgets' ),
			'the widgets in another order as it switched back' => array( null, static fn(): array => array( array( 'call' => 'update_option', 'args' => array( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-3', 'text-2' ) ) + $lists ) ) ), 'sidebars_widgets', array( 'text-3', 'text-2' ) ),
			'a menu at another position'         => array( static fn() => set_theme_mod( 'nav_menu_locations', array( 'primary' => (int) wp_get_nav_menu_object( 'Zweit' )->term_id ) ), null, 'menus twentyseventeen' ),
			'another menu at a position of the old theme' => array( static fn() => update_option( 'theme_mods_twentyseventeen', array( 'nav_menu_locations' => array( 'top' => (int) wp_get_nav_menu_object( 'Haupt' )->term_id, 'social' => wp_create_nav_menu( 'Dritt' ) ) ) + get_option( 'theme_mods_twentyseventeen' ) ), null, 'menus twentyseventeen' ),
			'a widget deleted as it switched back' => array(
				null,
				static fn(): array => array(
					array( 'call' => 'update_option', 'args' => array( 'widget_text', self::texts( array( 2 ) ) ) ),
					array( 'call' => 'update_option', 'args' => array( 'sidebars_widgets', array( 'wp_inactive_widgets' => array() ) + $lists ) ),
				),
				'sidebars_widgets',
			),
		);
	}

	/**
	 * What someone changed on the live site after the click stays at its
	 * «Undo». Prüft, with a widget taken away or a menu put at another
	 * position after the click, also at one of the theme of before, and with a
	 * widget deleted or moved right after the theme was switched back: that one
	 * stays as WordPress moved it and the line counts it, the other goes back.
	 * Sonst: the Undo, or WordPress from what the old theme remembers, brings
	 * back what the person took away; at 4d0224fc the menu at a position of
	 * the theme of before is replaced and not counted.
	 */
	#[DataProvider( 'changed_after_the_click' )]
	public function testUndoLeavesWhatWasChangedAfterTheClick( ?callable $then, ?callable $after, string $stays, array $first = array( 'text-2' ) ): void {
		$click  = self::seventeen_to_twentyone();
		$before = self::moved_rows();
		self::put_live( (string) $click['print'] );
		if ( null !== $then ) {
			$then();
		}
		$click = self::undone_with_the_switch( $after );
		$now   = self::moved_rows();
		self::assertGreaterThan( 0, (int) $click['undone'] );
		foreach ( array( 'sidebars_widgets', 'menus twentyseventeen' ) as $row ) {
			$stays === $row ? self::assertNotSame( $before[ $row ], $now[ $row ] ) : self::assertSame( $before[ $row ], $now[ $row ] );
		}
		if ( 'sidebars_widgets' === $stays ) {
			$areas = maybe_unserialize( $now['sidebars_widgets'] );
			self::assertSame( array( $first, array() ), array( $areas['sidebar-1'], $areas['sidebar-2'] ) );
		}
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', self::card() );
	}

	/**
	 * A widget someone adds on the live site after the click takes none of the
	 * others away at its «Undo». Prüft, with a widget in each of the three
	 * areas of Twenty Seventeen, of which WordPress makes the third one
	 * inactive as it switches: each is back in its area, the new one stays,
	 * and the card says so. With one taken away besides, only that one stays
	 * away; the one WordPress made inactive is back in its area, and the line
	 * counts the change.
	 * Sonst: red at 276f0f61, the widget of the third area is gone from the
	 * website, although WordPress alone puts it back.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAWidgetAddedAfterTheClickTakesNoOtherAwayAtItsUndo( bool $taken ): void {
		$click = self::seventeen_to_twentyone( null, true, null, array( 4 ) );
		self::put_live( (string) $click['print'] );
		wp_cache_flush();
		$off = get_option( 'sidebars_widgets' )['wp_inactive_widgets'];
		self::assertSame( array( 'text-2', 'text-3' ), get_option( 'sidebars_widgets' )['sidebar-1'] );
		self::assertContains( 'text-4', $off );
		update_option( 'widget_text', self::texts( array( 2, 3, 4, 5 ) ) );
		self::left_so( $taken ? array( 'sidebar-1' => array( 'text-2', 'text-5' ), 'wp_inactive_widgets' => array_merge( $off, array( 'text-3' ) ) ) : array( 'sidebar-1' => array( 'text-2', 'text-3', 'text-5' ) ) );
		$click = self::undone_with_the_switch();
		self::assertGreaterThan( 0, (int) $click['undone'] );
		wp_cache_flush();
		$areas = get_option( 'sidebars_widgets' );
		self::assertSame(
			array( array( 'text-2', 'text-5' ), $taken ? array() : array( 'text-3' ), array( 'text-4' ), $taken ? array( 'text-3' ) : array() ),
			array( $areas['sidebar-1'], $areas['sidebar-2'], $areas['sidebar-3'], array_values( array_intersect( $areas['wp_inactive_widgets'], array( 'text-2', 'text-3', 'text-4', 'text-5' ) ) ) )
		);
		self::assertStringContainsString( $taken ? 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.' : 'Undone. Your live site is as it was before.', self::card() );
	}

	/**
	 * «Undo» puts the widgets back also where the same click switched off a
	 * plugin whose widgets are in an area. Prüft, with one widget of it beside
	 * another and one alone in an area; the way back switches the theme back
	 * and then the plugin on again, with a request between the two that moves
	 * the widgets, and without: theme, widgets of each area and menu positions
	 * are as before the click, and the card does not say that someone edited
	 * the live site.
	 * Sonst: red at 276f0f61, the widgets stay in one area, those of the
	 * plugin are gone, and the card blames the live site.
	 */
	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testUndoPutsTheWidgetsBackWhereTheClickSwitchedAPluginOff( bool $visit ): void {
		$click  = self::seventeen_to_twentyone(
			null,
			true,
			static function (): void {
				self::pack( true );
				update_option( 'widget_pack', array( 2 => array(), 3 => array(), '_multiwidget' => 1 ) );
				self::left_so( array( 'sidebar-1' => array( 'text-2', 'pack-2' ), 'sidebar-3' => array( 'pack-3' ) ) );
			}
		);
		$before = self::moved_rows();
		$code   = PutLiveTestEntrance::$parts['code'];
		PutLiveTestEntrance::$parts['code'] = static function ( array $click, callable $keep ) use ( $code ) {
			self::pack( false );
			return $code( $click, $keep );
		};
		self::put_live( (string) $click['print'] );
		wp_cache_flush();
		self::assertSame( array( 'text-2', 'text-3' ), get_option( 'sidebars_widgets' )['sidebar-1'] );
		$click = self::undone_with_the_switch(
			null,
			'',
			false,
			static function () use ( $visit ): void {
				if ( $visit ) {
					self::visited();
				}
				self::pack( true );
			}
		);
		self::assertGreaterThan( 0, (int) $click['undone'] );
		self::assertSame( $before, self::moved_rows() );
		$card = self::card();
		self::assertStringNotContainsString( 'edited on the live site', $card );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', $card );
	}

	/**
	 * A widget the click made stays at its «Undo», where it is. Prüft, with
	 * the area written as its writer does it, a widget more, and its pair left
	 * as a rest by the way back: the widgets from before are back in their two
	 * areas, the new one stays in the first; its pair stays residual.
	 * Sonst: one new widget on the copy, and no widget goes back.
	 */
	public function testAWidgetTheClickMadeStaysAtItsUndo(): void {
		$click = self::seventeen_to_twentyone();
		$take  = PutLiveTestEntrance::$parts['content'];
		PutLiveTestEntrance::$parts['content'] = static function ( array $click, callable $keep ) use ( $take ) {
			$did = $take( $click, $keep );
			if ( 'wrote' === $did && array( 'text-2', 'text-3' ) === get_option( 'sidebars_widgets' )['sidebar-1'] ) {
				update_option( 'widget_text', self::texts( array( 2, 3, 19 ) ) );
				self::left_so( array( 'sidebar-1' => array( 'text-2', 'text-3', 'text-19' ) ) );
				$pair  = self::pair_of_area( 'sidebar-1' );
				$extra = array( 'instances' => array( 'live' => array( 'text-2', 'text-3', 'text-19' ), 'staging' => array( 'text-12', 'text-13', 'text-19' ) ), 'map' => array( 'text-12' => 'text-2', 'text-13' => 'text-3', 'text-19' => 'text-19' ) );
				$done  = \AB_MCP_Sync_Pairs::rebase( (int) $pair['id'], array( 'canon' => $pair['canon'], 'base_live' => $pair['base_live'], 'base_staging' => str_repeat( 'a', 64 ), 'base_origin' => 'push', 'base_extra' => $extra, 'last_run' => (int) max( array_keys( self::click_now()['pro']['runs'] ) ) ), \AB_MCP_Sync_Pairs::snapshot_hash( \AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) );
				self::assertNotWPError( $done );
				self::assertNotWPError( \AB_MCP_Sync_Pairs::set_state( (int) $pair['id'], 'residual', \AB_MCP_Sync_Pairs::snapshot_hash( \AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
			}
			return $did;
		};
		self::put_live( (string) $click['print'] );
		self::assertSame( array( 'text-2', 'text-3', 'text-19' ), get_option( 'sidebars_widgets' )['sidebar-1'] );
		$click = self::undone_with_the_switch( null, '', true );
		self::assertGreaterThan( 0, (int) $click['undone'] );
		wp_cache_flush();
		self::assertSame( array( array( 'text-2', 'text-19' ), array( 'text-3' ) ), array( get_option( 'sidebars_widgets' )['sidebar-1'], get_option( 'sidebars_widgets' )['sidebar-2'] ) );
		self::assertSame( 'residual', self::pair_of_area( 'sidebar-1' )['state'] );
	}

	/** The click until its run switched the theme and no further: the click, as a closed tab leaves it. */
	private static function until_it_switched(): array {
		$print = (string) self::seventeen_to_twentyone()['print'];
		self::assertSame( '', self::put( 'go', $print ) );
		for ( $i = 0; $i < 60 && 'twentytwentyone' !== get_option( 'stylesheet' ); $i++ ) {
			self::put();
			wp_cache_flush();
		}
		self::tab_closed();
		$click = self::click_now();
		self::assertArrayNotHasKey( 'made', $click['pro']['moved'], 'It did not work out yet what the switch moved.' );
		return $click;
	}

	/**
	 * A widget deleted after a click that ended right after its switch does
	 * not come back. Prüft, with a widget of the second area deleted with its
	 * settings, then «Undo»: it is in no area, the other one stays as
	 * WordPress moved it, and the line counts it.
	 * Sonst: red at 4d0224fc, the area names a widget that is not there, and
	 * the card says all is as before.
	 */
	public function testAWidgetDeletedAfterAClickThatEndedAtItsSwitchStaysDeleted(): void {
		self::until_it_switched();
		update_option( 'widget_text', self::texts( array( 2 ) ) );
		update_option( 'sidebars_widgets', array( 'sidebar-1' => array( 'text-2' ) ) + get_option( 'sidebars_widgets' ) );
		$click = self::undone_with_the_switch();
		self::assertGreaterThan( 0, (int) $click['undone'] );
		wp_cache_flush();
		$areas = get_option( 'sidebars_widgets' );
		self::assertSame( array( array( 'text-2' ), array() ), array( $areas['sidebar-1'], $areas['sidebar-2'] ) );
		self::assertStringContainsString( 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.', self::card() );
	}

	/**
	 * What the database did not take is not said to be back. Prüft, where the
	 * row of the widgets, or the settings of the theme with the menu
	 * positions, is not written: the Undo ends and the card says that one
	 * change could not be fully undone, not that all is as before.
	 * Sonst: red at 4d0224fc.
	 */
	#[TestWith( array( 'sidebars_widgets' ) )]
	#[TestWith( array( 'theme_mods_twentytwentyone' ) )]
	public function testWhatWasNotWrittenIsNotSaidToBeUndone( string $row ): void {
		self::put_live( (string) self::seventeen_to_twentyone()['print'] );
		$keeps = static fn( $value, $old ) => $old;
		add_filter( 'pre_update_option_' . $row, $keeps, 10, 2 );
		try {
			$click = self::undone_with_the_switch();
		} finally {
			remove_filter( 'pre_update_option_' . $row, $keeps, 10 );
		}
		self::assertGreaterThan( 0, (int) $click['undone'] );
		$card = self::card();
		self::assertStringContainsString( '1 change could not be fully undone.', $card );
		self::assertStringNotContainsString( 'as it was before', $card );
		self::assertStringNotContainsString( 'edited on the live site', $card );
	}

	/**
	 * A click kept by an older version, which did not note the theme of
	 * before. Prüft: its «Undo» goes the way it went then, to its end and
	 * without a warning of PHP.
	 */
	public function testAnOlderClickWithoutTheThemeOfBeforeIsUndoneWithoutAWarning(): void {
		self::put_live( (string) self::seventeen_to_twentyone()['print'] );
		$click = self::click_now();
		unset( $click['pro']['moved']['from'], $click['pro']['moved']['made'] );
		update_option( AB_MCP_Put_Live::OPTION, array( $click ) + get_option( AB_MCP_Put_Live::OPTION ), false );
		set_error_handler( static fn( $no, $text ) => 0 === ( error_reporting() & $no ) ? false : throw new \ErrorException( $text ), E_WARNING | E_DEPRECATED );
		try {
			$click = self::undone_with_the_switch();
		} finally {
			restore_error_handler();
		}
		self::assertGreaterThan( 0, (int) $click['undone'] );
	}
}
