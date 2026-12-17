<?php
/**
 * T2-2 of the partial takeover (plan-t1t2.md §4, part P1; a table of cases):
 * the rule of the run of one piece, a table of the places of the references
 * (AB_MCP_Sync_Single), without a database.
 *
 * - the table: the thirteen rows of §3 (cases 0 to 12; 0 by the kind of its
 *   target, 10 the plan's) at each place (E, I, B, Z, A) against the one
 *   function that reads it, and the class of each place;
 * - for each case a piece in a report (AB_MCP_Sync_Decision::report()) and
 *   in the plan (AB_MCP_Sync_Push::verdict(), in the mode and without it):
 *   the report and the plan give the piece the same verdict, and without the
 *   mode the plan locks as before, in the same words;
 * - the same held image once in the contents and as featured image (locked)
 *   and once only as featured image (left out), each place with its at;
 * - 1E-R1 (P1 of 1E): case 0 by kind and subtype, a category, a tag and a
 *   synced pattern go with the piece at E, I, B and Z, any other taxonomy or
 *   type of post as before; 1E-R3 (point 5 of the addendum of the Lead): a
 *   new category whose parent is still the rest of a takeover taken back
 *   makes the piece wait (case 12), not left out (case 9).
 *
 * Red before the build: the report holds no verdict of the piece, the
 * passing on knows no place (its at empty, a target named once), and a pair
 * that is the rest of a takeover taken back names its target (case 12).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Decision;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Single;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/site-info-stubs.php';
require_once __DIR__ . '/sync-stubs.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-report.php';

/** A class of this test in the place of the term writer, which is in Pro: no rule of the plan. */
final class SingleTermWriter {
}

final class SyncSingleTest extends TestCase {

	/** @var array|null The table of the writers as the engine registered it. */
	private $kept = null;

	protected function setUp(): void {
		ab_test_reset();
		AB_MCP_Sync_Kinds::reset();
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$this->kept             = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
	}

	/* ------------------------------------------------------------ helpers */

	private static function h( string $text ): string {
		return hash( 'sha256', $text );
	}

	/** A line as AB_MCP_Sync_Export::line() writes one. */
	private static function line( string $kind, string $ref, array $identity, string $hash, array $over = array() ): array {
		return array_merge(
			array(
				'kind'     => $kind,
				'ref'      => $ref,
				'identity' => $identity,
				'status'   => 'z8',
				'locks'    => array(),
				'canon'    => 'canon/1',
				'hash'     => $hash,
				'mapped'   => $hash,
				'size'     => 10,
				'complete' => true,
				'unread'   => array(),
				'refs'     => array(),
				'possible' => array(),
				'b9'       => array(),
			),
			$over
		);
	}

	private static function page( string $ref, string $name, string $state, array $over = array() ): array {
		return self::line( 'post', $ref, array( 'post_name' => $name, 'post_type' => 'page', 'theme' => '' ), self::h( $state ), array_merge( array( 'post_status' => 'publish', 'meta' => 0 ), $over ) );
	}

	private static function image( string $ref, array $over = array() ): array {
		return self::line( 'attachment', $ref, array( 'file' => '2026/10/i' . $ref . '.jpg', 'post_type' => 'attachment' ), self::h( 'i' . $ref ), array_merge( array( 'post_status' => 'inherit', 'meta' => 0 ), $over ) );
	}

	private static function term( string $ref ): array {
		return self::line( 'term', $ref, array( 'slug' => 'neu', 'taxonomy' => 'category' ), self::h( 't' . $ref ), array( 'meta' => 0 ) );
	}

	/** The piece: page 30, with its references. */
	private static function piece( array $refs, array $over = array(), string $state = 'a' ): array {
		return self::page( '30', 'stueck', $state, array_merge( array( 'refs' => $refs ), $over ) );
	}

	private static function ref( string $space, int $id, string $at = 'post_parent', string $strength = 'strong' ): array {
		return array(
			'at'       => $at,
			'id'       => $id,
			'space'    => $space,
			'strength' => $strength,
		);
	}

	private static function pair( int $id, string $kind, string $live, string $staging, string $state = 'active' ): array {
		return array(
			'id'           => $id,
			'source_id'    => str_repeat( 'a', 32 ),
			'kind'         => $kind,
			'live_ref'     => $live,
			'staging_ref'  => $staging,
			'state'        => $state,
			'override'     => null,
			'canon'        => 'canon/1',
			'base_live'    => self::h( 'l0' ),
			'base_staging' => self::h( 's0' ),
			'base_extra'   => null,
			'base_time'    => 100,
			'base_origin'  => 'proposal',
			'last_run'     => null,
			'updated'      => 100,
		);
	}

	/** A lock of a line, as the inventory writes one. */
	private static function locked(): array {
		return array(
			'locks' => array(
				array(
					'key'    => 'post:builder',
					'stage'  => 'Z8c',
					'reason' => AB_MCP_Sync_Kinds::LOCKS['post:builder']['reason'],
					'at'     => 'type',
				),
			),
		);
	}

	/** The entries of a report, by number. */
	private static function report( array $s, array $l, array $pairs ): array {
		$report = AB_MCP_Sync_Decision::report( $s, $l, $pairs, static fn(): bool => true );
		return array_column( $report['entries'], null, 'n' );
	}

	private static function of( array $entries, string $kind, string $ref ): array {
		foreach ( $entries as $entry ) {
			if ( $kind === $entry['kind'] && $ref === ( $entry['staging']['ref'] ?? null ) ) {
				return $entry;
			}
		}
		self::fail( "No entry for $kind $ref: " . json_encode( $entries ) );
	}

	/** What verdict() makes of an entry, in the mode ($one) or without it. */
	private static function verdict( array $entry, ?array $one ) {
		return ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'verdict' ) )->invoke( null, $entry, null, false, false, false, $one );
	}

	/** The plan in the mode for the piece: the selection the piece and what goes with it. */
	private static function one( array $entries, array $piece ): array {
		$select = array( (int) $piece['n'] );
		foreach ( $piece['single']['with'] ?? array() as $w ) {
			$select[] = (int) self::of( $entries, $w['kind'], $w['ref'] )['n'];
		}
		sort( $select );
		$one = AB_MCP_Sync_Single::context( (int) $piece['n'], $entries, array( 'all' => false, 'as_draft' => array(), 'choices' => array(), 'packages' => array(), 'select' => $select ) );
		self::assertIsArray( $one );
		return $one;
	}

	/* -------------------------------------------------------------- table */

	/** The table of §3, written out: case => kind and subtype of the target => class => verdict; «piece» a place that names the piece itself. */
	public static function rows(): array {
		$out   = array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' );
		$waits = array_fill_keys( array( 'E', 'I', 'B', 'Z', 'A' ), 'waits' );
		// 1E-R1: in case 0 a kind of the fixed list goes with the piece at E, I, B and Z.
		$with  = array( 'E' => 'with', 'I' => 'with', 'B' => 'with', 'Z' => 'with', 'A' => 'out' );
		$table = array(
			'0 image'               => array( 0, 'attachment', 'attachment', $with ),
			'0 category'            => array( 0, 'term', 'category', $with ),
			'0 tag'                 => array( 0, 'term', 'post_tag', $with ),
			'0 synced pattern'      => array( 0, 'post', 'wp_block', $with ),
			'0 page'                => array( 0, 'post', 'page', $out ),
			'0 navigation'          => array( 0, 'post', 'wp_navigation', $out ),
			'0 pattern category'    => array( 0, 'term', 'wp_pattern_category', $out ),
			'0 term'                => array( 0, 'term', null, $out ),
			'0 piece'               => array( 0, 'post', 'post', array_fill_keys( array( 'E', 'I', 'B', 'Z', 'A' ), 'with' ), true ),
			// At A out only where the attachment is on the live site already (place(); testTheParentOfAnImageIsLeftOutOnlyWhereTheImageIsOnTheLiveSite).
			'1'                     => array( 1, 'post', 'page', $waits ),
			'2'                     => array( 2, 'post', 'page', $out ),
			'3'                     => array( 3, null, null, $out ),
			'4'                     => array( 4, 'post', 'page', $out ),
			'5'                     => array( 5, 'post', 'page', $out ),
			'6'                     => array( 6, null, null, $out ),
			'7'                     => array( 7, 'post', 'page', $waits ),
			'8'                     => array( 8, 'post', 'page', $out ),
			'9'                     => array( 9, 'attachment', 'attachment', $out ),
			'11 category'           => array( 11, 'term', 'category', $out ),
			'11 synced pattern'     => array( 11, 'post', 'wp_block', $out ),
			'12'                    => array( 12, 'post', 'page', $waits ),
			'pair'                  => array( 'pair', 'post', 'page', array_fill_keys( array( 'E', 'I', 'B', 'Z', 'A' ), 'bound' ) ),
			'unknown'               => array( 13, 'post', 'page', array_fill_keys( array( 'E', 'I', 'B', 'Z', 'A' ), 'locked' ) ),
		);
		$rows = array();
		foreach ( $table as $name => $row ) {
			foreach ( $row[3] as $class => $verdict ) {
				$rows[ $name . ' ' . $class ] = array( $row[0], $class, $row[1], $row[2], $row[4] ?? false, $verdict );
			}
		}
		return $rows;
	}

	/**
	 * Prüft: each case at each place of §3 gives the verdict of the table
	 * through the one function that reads it (10 is the plan's, below).
	 * Sonst: one place is judged otherwise than the table, a reference in the
	 * contents left out (another object on the live site), or one that the
	 * table leaves out holds the piece back.
	 */
	#[DataProvider( 'rows' )]
	public function testTheTableJudgesEachPlaceOfEachCase( $case, string $class, ?string $kind, ?string $subtype, bool $piece, string $verdict ): void {
		self::assertSame( $verdict, AB_MCP_Sync_Single::judge( $case, $class, $kind, $subtype, $piece ) );
	}

	/**
	 * Prüft: the class of each place: B only at meta:_thumbnail_id, Z only at
	 * term:<taxonomy>, E and A only at post_parent (A the weak parent of an
	 * attachment); any other place, or none, is I.
	 * Sonst: a number in the contents counts as a featured image or an
	 * assignment and is left out: on the live site it names another object.
	 */
	public function testEachPlaceHasItsClassAndAnUnknownOneIsTheContents(): void {
		$places = array(
			array( 'meta:_thumbnail_id', 'strong', 'B' ),
			array( 'term:category', 'strong', 'Z' ),
			array( 'term:post_tag', 'strong', 'Z' ),
			array( 'post_parent', 'strong', 'E' ),
			array( 'post_parent', 'weak', 'A' ),
			array( 'post_content:html:wp-image', 'strong', 'I' ),
			array( 'post_content:query', 'strong', 'I' ),
			array( 'meta:_thumbnail', 'strong', 'I' ),
			array( 'meta:thumbnail_id', 'strong', 'I' ),
			array( 'term:', 'strong', 'I' ),
			array( 'term:category:x', 'strong', 'I' ),
			array( 'parent', 'strong', 'I' ),
			array( '', 'strong', 'I' ),
		);
		foreach ( $places as list( $at, $strength, $class ) ) {
			self::assertSame( $class, AB_MCP_Sync_Single::class_of( $at, $strength ), $at . ' ' . $strength );
		}
	}

	/* ------------------------------------------------- report and plan */

	/** A piece for each case: staging, live, pairs, the verdict of the piece, words of the reason, whether a term has a writer. */
	public static function pieces(): array {
		$content = 'post_content:html:wp-image';
		return array(
			'0 an image in the contents goes with it'  => array( array( self::piece( array( self::ref( 'post', 50, $content ), self::ref( 'post', 50, 'meta:_thumbnail_id' ) ) ), self::image( '50' ) ), array(), array(), 'goes', null ),
			'0 a new parent page: take it over first'   => array( array( self::piece( array( self::ref( 'post', 40 ) ) ), self::page( '40', 'eltern', 'b' ) ), array(), array(), 'locked', 'take it over first' ),
			'0 a new category with a writer goes'       => array( array( self::piece( array( self::ref( 'term', 7, 'term:category' ) ) ), self::term( '7' ) ), array(), array(), 'goes', null, true ),
			'0 the same in the contents goes as well'   => array( array( self::piece( array( self::ref( 'term', 7, 'post_content:query' ) ) ), self::term( '7' ) ), array(), array(), 'goes', null, true ),
			'1 an unclear pair: waits'                  => array( array( self::piece( array( self::ref( 'post', 41 ) ) ), self::page( '41', 'unklar', 's0' ) ), array( self::page( '14', 'unklar', 'l0' ) ), array( self::pair( 1, 'post', '14', '41', 'unclear' ) ), 'waits', 'unclear pair' ),
			'2 taken over as deleted: locked'           => array( array( self::piece( array( self::ref( 'post', 43 ) ) ) ), array( self::page( '16', 'deleted', 'l0' ) ), array( self::pair( 3, 'post', '16', '43', 'deleted' ) ), 'locked', 'taken over as deleted' ),
			'3 its pair names no staging object'        => array( array( self::piece( array( self::ref( 'post', 44 ) ) ) ), array( self::page( '18', 'missing', 'l0' ) ), array( self::pair( 4, 'post', '18', '44' ) ), 'locked', 'not in the inventory of the staging site' ),
			'4 gone on this site: locked'               => array( array( self::piece( array( self::ref( 'post', 42 ) ) ), self::page( '42', 'gone-here', 's0' ) ), array(), array( self::pair( 2, 'post', '15', '42' ) ), 'locked', 'gone on this site' ),
			'5 in the trash there: locked'              => array( array( self::piece( array( self::ref( 'post', 45 ) ) ), self::page( '45', 'trashed__trashed', 's7', array( 'post_status' => 'trash' ) ) ), array( self::page( '19', 'trashed', 'l0' ) ), array( self::pair( 5, 'post', '19', '45' ) ), 'locked', 'in the trash there' ),
			'6 not in the inventory: locked'            => array( array( self::piece( array( self::ref( 'post', 99 ) ) ) ), array(), array(), 'locked', 'not in its inventory' ),
			'6 as featured image only: left out'        => array( array( self::piece( array( self::ref( 'post', 99, 'meta:_thumbnail_id' ) ) ) ), array(), array(), 'goes', 'not in its inventory' ),
			'7 new on both sides: waits'                => array( array( self::piece( array( self::ref( 'post', 60 ) ) ), self::page( '60', 'twin', 't1' ) ), array( self::page( '70', 'twin', 't3' ) ), array(), 'waits', 'pair them first' ),
			'8 no pair, not created: locked'            => array( array( self::piece( array( self::ref( 'post', 46 ) ) ), self::page( '46', 'papierkorb__trashed', 't8', array( 'post_status' => 'trash' ) ) ), array(), array(), 'locked', 'has no pair and is not created here' ),
			'9 a held image in the contents: locked'    => array( array( self::piece( array( self::ref( 'post', 50, $content ) ) ), self::image( '50', self::locked() ) ), array(), array(), 'locked', 'held back itself' ),
			'9 as featured image only: left out'        => array( array( self::piece( array( self::ref( 'post', 50, 'meta:_thumbnail_id' ) ) ), self::image( '50', self::locked() ) ), array(), array(), 'goes', 'held back itself' ),
			'10 locked in the report stays locked'      => array( array( self::piece( array(), self::locked() ) ), array(), array(), 'locked', null ),
			'10 a conflict whose wait is left out'      => array( array( self::piece( array( self::ref( 'term', 7, 'term:category' ) ), array(), 's1' ), self::term( '7' ) ), array( self::page( '12', 'stueck', 'l1' ) ), array( self::pair( 8, 'post', '12', '30' ) ), 'waits', 'changed on both sides' ),
			'11 a new term without a writer: left out'  => array( array( self::piece( array( self::ref( 'term', 7, 'term:category' ) ) ), self::term( '7' ) ), array(), array(), 'goes', 'no writer of this site writes its kind' ),
			'11 the same in the contents: locked'       => array( array( self::piece( array( self::ref( 'term', 7, 'post_content:query' ) ) ), self::term( '7' ) ), array(), array(), 'locked', 'no writer of this site writes its kind' ),
			'12 the rest of a takeover: waits'          => array( array( self::piece( array( self::ref( 'post', 47 ) ) ), self::page( '47', 'rest', 's0' ) ), array( self::page( '17', 'rest', 'l0' ) ), array( self::pair( 6, 'post', '17', '47', 'residual' ) ), 'waits', 'rest of a takeover taken back' ),
			'12 the rest in the trash here: its way'    => array( array( self::piece( array( self::ref( 'post', 47 ) ) ), self::page( '47', 'rest', 's0' ) ), array( self::page( '17', 'rest__trashed', 'l0', array( 'post_status' => 'trash' ) ) ), array( self::pair( 6, 'post', '17', '47', 'residual' ) ), 'waits', 'discard the pair' ),
			'a target its pair names: bound'            => array( array( self::piece( array( self::ref( 'post', 48 ) ) ), self::page( '48', 'da', 's0' ) ), array( self::page( '20', 'da', 'l0' ) ), array( self::pair( 7, 'post', '20', '48' ) ), 'goes', null ),
		);
	}

	/**
	 * Prüft: for each case the report and the plan in the mode give the piece
	 * the same verdict (goes: a step; waits or locked: locked, with the
	 * words of its reason), and without the mode the plan locks a piece the
	 * report holds back as before, «Waits in the report» with the words of
	 * the report.
	 * Sonst: the page says «goes» and the run aborts, a reference is left
	 * out that must lock (another object on the live site), or a run of an
	 * assistant leaves out what only a run of one piece may.
	 */
	#[DataProvider( 'pieces' )]
	public function testTheReportAndThePlanGiveThePieceTheSameVerdict( array $s, array $l, array $pairs, string $expect, ?string $words, bool $terms = false ): void {
		if ( $terms ) {
			self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SingleTermWriter::class ) );
		}
		$entries = self::report( $s, $l, $pairs );
		$piece   = self::of( $entries, 'post', '30' );
		self::assertSame( $expect, $piece['single']['verdict'] ?? null, (string) json_encode( $piece ) );
		if ( 'changed on both sides' === $words ) {
			self::assertSame( 'choose', $piece['single']['action'], 'The report keeps the action before the waiting.' );
		} elseif ( null !== $words ) {
			self::assertStringContainsString( $words, (string) json_encode( $piece, JSON_UNESCAPED_SLASHES ), 'The report names why.' );
		}
		$got = self::verdict( $piece, self::one( $entries, $piece ) );
		if ( 'goes' === $expect ) {
			self::assertSame( array( 'post', '30', 'create' === $piece['single']['action'] ? 'create' : 'update' ), array( $got['item']['kind'] ?? null, $got['item']['staging_ref'] ?? null, $got['item']['op'] ?? null ), (string) json_encode( $got ) );
			self::assertSame( $piece['single']['out'] ?? array(), $got['item']['single']['out'], 'The step leaves out what the report leaves out.' );
			foreach ( $piece['single']['with'] ?? array() as $w ) {
				$with = self::verdict( self::of( $entries, $w['kind'], $w['ref'] ), self::one( $entries, $piece ) );
				self::assertSame( array( $w['kind'], 'create' ), array( $with['item']['kind'] ?? null, $with['item']['op'] ?? null ), 'What goes with it goes. ' . json_encode( $with ) );
			}
		} else {
			self::assertArrayHasKey( 'locked', $got, (string) json_encode( $got ) );
			if ( null !== $words ) {
				self::assertStringContainsString( $words, $got['locked']['reason'] );
			}
		}
		// Without the mode: as before.
		$before = self::verdict( $piece, null );
		if ( 'waits' === $piece['action'] ) {
			self::assertStringStartsWith( 'Waits in the report: ', $before['locked']['reason'] ?? '', (string) json_encode( $before ) );
		} elseif ( 'locked' === $piece['action'] || 'choose' === $piece['action'] ) {
			self::assertArrayHasKey( 'locked', $before );
		} else {
			self::assertSame( 'create', $before['item']['op'] ?? null, (string) json_encode( $before ) );
		}
		if ( 'goes' === $expect && array() !== ( $piece['waits_for'] ?? array() ) ) {
			self::assertArrayHasKey( 'locked', $before, 'A piece that goes only in the mode waits without it.' );
		}
	}

	/**
	 * Prüft: the same held image, in the contents and as featured image,
	 * locks the piece at the place of the contents and is left out at the
	 * other, each place with its at and case 9; only as featured image it is
	 * left out and the piece goes. Held back for a file of it lacking on the
	 * staging site (a size), both places name the image by its file and give
	 * the reason of its lock with the way (the round of Codex on T2-P2): the
	 * place left out in the report and in the step of the plan, the place
	 * of the contents in the reason the plan locks the piece with. The
	 * waiting of the report stays as before (one wait for the target, its at
	 * empty).
	 * Sonst: a featured image that cannot go holds the page back, or an image
	 * in the contents is left out and the page shows a dead image on the live
	 * site, or the message says only «held back itself» and not what to do.
	 */
	public function testAHeldImageLocksInTheContentsAndIsLeftOutAsFeaturedImage(): void {
		$lacks   = array(
			'locks' => array(
				array(
					'key'    => 'attachment:missing_file',
					'stage'  => 'Z8',
					'reason' => AB_MCP_Sync_Kinds::LOCKS['attachment:missing_file']['reason'],
					'at'     => 'file:2026/10/i50-150x150.jpg',
				),
			),
		);
		$way     = 'Upload the attachment anew by hand in the media library of the site that lacks the file';
		$entries = self::report( array( self::piece( array( self::ref( 'post', 50, 'post_content:html:wp-image' ), self::ref( 'post', 50, 'meta:_thumbnail_id' ) ) ), self::image( '50', $lacks ) ), array(), array() );
		$both    = self::of( $entries, 'post', '30' );
		$alone   = self::of( self::report( array( self::piece( array( self::ref( 'post', 50, 'meta:_thumbnail_id' ) ) ), self::image( '50', $lacks ) ), array(), array() ), 'post', '30' );
		self::assertSame( 'locked', $both['single']['verdict'] ?? null, (string) json_encode( $both ) );
		self::assertSame( array( array( 'post_content:html:wp-image', 9, 'locked', 'attachment 2026/10/i50.jpg' ) ), array_map( static fn( $h ) => array( $h['at'], $h['case'], $h['verdict'], $h['name'] ), $both['single']['held'] ) );
		self::assertStringContainsString( $way, $both['single']['held'][0]['why'] );
		self::assertStringContainsString( $way, self::verdict( $both, self::one( $entries, $both ) )['locked']['reason'] ?? '', 'The plan names the way.' );
		self::assertSame( array( array( 'meta:_thumbnail_id', 9 ) ), array_map( static fn( $o ) => array( $o['at'], $o['case'] ), $both['single']['out'] ) );
		self::assertSame( 'goes', $alone['single']['verdict'] );
		self::assertSame( array( array( 'meta:_thumbnail_id', 'post', 50, 'attachment', 9, 'attachment 2026/10/i50.jpg' ) ), array_map( static fn( $o ) => array( $o['at'], $o['space'], $o['id'], $o['kind'], $o['case'], $o['name'] ?? null ), $alone['single']['out'] ) );
		self::assertStringContainsString( 'held back itself', $alone['single']['out'][0]['why'] ?? '' );
		self::assertStringContainsString( $way, $alone['single']['out'][0]['why'] ?? '' );
		self::assertSame( array( array( 'post', 50, '' ) ), array_map( static fn( $w ) => array( $w['space'], $w['id'], $w['at'] ), $both['waits_for'] ), 'The waiting as before.' );
	}

	/**
	 * 1E-R3 (point 5 of the addendum of the Lead to the order of 1E; case 12
	 * → 9). Prüft: after «back» the new category of a piece was removed here
	 * by hand and its pair discarded, but the rest of its parent category is
	 * still paired (residual): with a writer of terms, the piece waits for
	 * that rest, as assignment and in a block alike (held: the category,
	 * case 12, the way of the rest), and the plan of one piece locks it with
	 * that way; without the mode the plan locks it as before.
	 * Sonst: the post goes without its category (left out as case 9), or its
	 * block locks without the way, while plan-1e §1 promises that a new
	 * takeover of the piece waits until the rests are removed.
	 */
	public function testAPieceWaitsForTheRestOfTheParentOfItsNewCategory(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SingleTermWriter::class ) );
		$category = static fn( string $ref, string $slug, array $refs = array() ): array => self::line( 'term', $ref, array( 'slug' => $slug, 'taxonomy' => 'category' ), self::h( 't' . $ref ), array( 'meta' => 0, 'refs' => $refs ) );
		$rest     = self::pair( 9, 'term', '16', '6', 'residual' );
		foreach ( array( 'term:category', 'post_content:core/query.query.taxQuery.category.0' ) as $at ) {
			$entries = self::report( array( self::piece( array( self::ref( 'term', 7, $at ) ) ), $category( '7', 'feste', array( self::ref( 'term', 6, 'parent' ) ) ), $category( '6', 'verein' ) ), array( $category( '16', 'verein' ) ), array( $rest ) );
			$piece   = self::of( $entries, 'post', '30' );
			self::assertSame( 'waits', $piece['single']['verdict'] ?? null, $at . ': ' . json_encode( $piece ) );
			self::assertSame( array( array( $at, 7, 'category feste', 12, 'waits' ) ), array_map( static fn( $h ) => array( $h['at'], $h['id'], $h['name'], $h['case'], $h['verdict'] ), $piece['single']['held'] ?? array() ), $at );
			self::assertStringContainsString( 'the term 6 of the staging site, has a pair that is the rest of a takeover taken back (pair 9)', $piece['single']['held'][0]['why'] );
			self::assertArrayNotHasKey( 'out', $piece['single'], $at . ': nothing left out.' );
			$got = self::verdict( $piece, self::one( $entries, $piece ) );
			self::assertStringContainsString( 'discard the pair on the page AlphaBridge → Staging', $got['locked']['reason'] ?? '', $at . ': ' . json_encode( $got ) );
			self::assertStringStartsWith( 'Waits in the report: ', self::verdict( $piece, null )['locked']['reason'] ?? '', $at . ': as before without the mode.' );
		}
	}

	/**
	 * Prüfstelle 4 of 1E. Prüft: with a writer of terms, a piece in a new
	 * category whose new parent category is held back (it carries meta, so
	 * it is locked; or it names a new page that does not go with the piece)
	 * leaves the category out (case 9), and the why of that place names the
	 * parent and its reason with the way, through each one behind it.
	 * Sonst: the piece says only that its category is held back itself
	 * (locked, or waiting for another), and nobody learns what to do.
	 */
	public function testAPieceNamesWhyTheParentOfItsNewCategoryHoldsTheCategoryBack(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SingleTermWriter::class ) );
		$category = static fn( string $ref, string $slug, array $over ): array => self::line( 'term', $ref, array( 'slug' => $slug, 'taxonomy' => 'category' ), self::h( 't' . $ref ), $over + array( 'meta' => 0 ) );
		$cases    = array(
			'parent with meta' => array(
				array( $category( '6', 'verein', array( 'meta' => 1 ) ) ),
				AB_MCP_Sync_Kinds::LOCKS['term:create_with_meta']['reason'],
			),
			'parent naming a new page' => array(
				array( $category( '6', 'verein', array( 'refs' => array( self::ref( 'post', 40, 'meta:seite' ) ) ) ), self::page( '40', 'seite', 's40' ) ),
				'Its target, the post 40 of the staging site, is new and does not go with this piece: take it over first in a run of its own, then make a new report (wp_site_diff).',
			),
		);
		foreach ( $cases as $name => list( $parent, $reason ) ) {
			$entries = self::report( array_merge( array( self::piece( array( self::ref( 'term', 7, 'term:category' ) ) ), $category( '7', 'feste', array( 'refs' => array( self::ref( 'term', 6, 'parent' ) ) ) ) ), $parent ), array(), array() );
			$piece   = self::of( $entries, 'post', '30' );
			self::assertSame( 'goes', $piece['single']['verdict'] ?? null, $name . ': ' . json_encode( $piece ) );
			self::assertSame( array( array( 'term:category', 7, 9 ) ), array_map( static fn( $o ) => array( $o['at'], $o['id'], $o['case'] ), $piece['single']['out'] ?? array() ), $name );
			$why = (string) ( $piece['single']['out'][0]['why'] ?? '' );
			self::assertStringContainsString( 'It needs the term 7 of the staging site', $why, $name );
			self::assertStringContainsString( 'It needs the term 6 of the staging site, which is created in the same run but is held back itself', $why, $name . ': the parent.' );
			self::assertStringContainsString( $reason, $why, $name . ': its reason and way.' );
		}
	}

	/**
	 * B3 of the Behebung at the end of «Paaren», after Codex. Prüft: an image
	 * attached (post_parent, weak) to the page 30 whose pair is unclear and
	 * shown in it: on the live site already (its own pair), its parent is
	 * left out with case 1 and the name of the page, nothing holds it back,
	 * and the page waits for it; new on the staging site, it waits for the
	 * page (case 1 at A, held), and the page holds nothing back for it and
	 * takes it with it. Sonst: the new image goes by its own button and is
	 * created on the live site without its parent, or the page and the new
	 * image wait for each other.
	 */
	public function testTheParentOfAnImageIsLeftOutOnlyWhereTheImageIsOnTheLiveSite(): void {
		$staging = array(
			self::piece( array( self::ref( 'post', 50, 'post_content:html:wp-image' ) ), array(), 's1' ),
			self::image( '50', array( 'refs' => array( self::ref( 'post', 30, 'post_parent', 'weak' ) ) ) ),
		);
		$page    = self::pair( 8, 'post', '12', '30', 'unclear' );
		$held    = static fn( array $single ): array => array_map( static fn( $h ) => array( $h['at'], $h['id'], $h['case'], $h['verdict'] ), $single['held'] ?? array() );

		// On the live site already: its parent left out, the page waits for it.
		$entries = self::report( $staging, array( self::page( '12', 'stueck', 'l1' ), self::image( '15' ) ), array( $page, self::pair( 9, 'attachment', '15', '50', 'unclear' ) ) );
		$image   = self::of( $entries, 'attachment', '50' )['single'];
		self::assertSame( array( 'choose', 'waits' ), array( $image['action'], $image['verdict'] ), (string) json_encode( $image ) );
		self::assertSame( array(), $held( $image ), 'Nothing holds the image back.' );
		self::assertSame( array( array( 'post_parent', 30, 1, 'page stueck' ) ), array_map( static fn( $o ) => array( $o['at'], $o['id'], $o['case'], $o['name'] ?? null ), $image['out'] ?? array() ) );
		self::assertSame( array( array( 'post_content:html:wp-image', 50, 1, 'waits' ) ), $held( self::of( $entries, 'post', '30' )['single'] ), 'The page waits for the image.' );

		// New on the staging site: it waits for the page, which takes it with it.
		$entries = self::report( $staging, array( self::page( '12', 'stueck', 'l1' ) ), array( $page ) );
		$image   = self::of( $entries, 'attachment', '50' )['single'];
		self::assertSame( array( 'create', 'waits' ), array( $image['action'], $image['verdict'] ), (string) json_encode( $image ) );
		self::assertSame( array( array( 'post_parent', 30, 1, 'waits' ) ), $held( $image ) );
		self::assertArrayNotHasKey( 'out', $image, 'Its parent is not left out.' );
		$piece = self::of( $entries, 'post', '30' )['single'];
		self::assertSame( array( 'choose', 'waits', array() ), array( $piece['action'], $piece['verdict'], $held( $piece ) ), (string) json_encode( $piece ) );
		self::assertSame( array( array( 'attachment', '50' ) ), array_map( static fn( $w ) => array( $w['kind'], $w['ref'] ), $piece['with'] ?? array() ), 'The page takes the image with it.' );
	}
}
