<?php
/**
 * P1 of «Paaren» (match what is the same, while fetching): after the first
 * report of a fetching the stage pairs gives what is the same on both sites
 * a pair, without a click, and the report is made once more. Every case goes
 * through AB_MCP_Sync_Pickup::begin() and go_on() with the fetcher of the
 * integration sites, or through AB_MCP_Sync_Pickup::same() on real lines;
 * no helper makes a pair past the fetching.
 *
 * PA-1: a clone (the same image, category and post with both on each site)
 * and a new post on staging with that image and category: after fetching,
 * the three are paired and the new post goes, bound to both by their pairs
 * (red before: it waits, case 7).
 * PA-2: (a) same() on the real lines of both sites gives active in the
 * strict case only, each doubt unclear or none; (b) the whole fetching, in
 * steps of one entry: image, category and post active, a page that differs
 * unclear (choose in the second report), a category that differs without a
 * pair, every hash of the live site as before; a pair discarded on the page
 * is not paired again by the next fetching.
 * PA-3: a write that fails takes the part back, with a sentence and its way,
 * and Continue fetching goes on; one that keeps failing leaves the stage with
 * a note and fetching goes on; a part cut off after its commit counts its
 * pairs once; an open run lets the stage write nothing; the second report
 * that fails brings no second stage; a second fetching makes nothing twice.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Proposal;
use AB_MCP_Sync_Report;
use AB_MCP_Transfer;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

final class SyncPickupPairsTest extends TestCase {
	use SyncMediaHelpers;

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::$clock = null;
		AB_MCP_Sync_Pickup::cancel();
		\AB_MCP_Test_Seam::restore_all();
		parent::tearDown();
	}

	/* ------------------------------------------------------------ helpers */

	/** One step per request: the clock jumps past the budget after each. */
	private static function step_by_step(): void {
		$t                         = 0.0;
		AB_MCP_Sync_Pickup::$clock = static function () use ( &$t ) {
			return $t += 30.0;
		};
	}

	/** Continue fetching until the pickup is done: the stages it went through. */
	private static function until_done( object $fetcher, $said ): array {
		$stages = array();
		$clicks = 0;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 80 ) {
			$stages[] = AB_MCP_Sync_Pickup::state()['stage'] ?? null;
			$said     = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		return $stages;
	}

	/** Continue fetching (step by step) until the pickup stands at $stage. */
	private static function until_stage( object $fetcher, string $stage ): void {
		$said   = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks = 0;
		while ( is_string( $said ) && $stage !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 60 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( $stage, AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/**
	 * The clone: on both sites the same image, category and post (with that
	 * image as featured image and that category), the page kontakt and the
	 * category archiv with other contents; on staging a new post with the
	 * image and the category. Ids, each [A, B].
	 */
	private static function clone_with_new_post(): array {
		$bytes = self::jpeg( 640, 480, array( 30, 140, 90 ) );
		$image = array( self::upload_a( 'wiese.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Wiese' ) ), self::upload_b( 'wiese.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Wiese' ) ) );
		$term  = wp_insert_term( 'Anlaesse', 'category' );
		$other = wp_insert_term( 'Archiv', 'category', array( 'description' => 'Alt.' ) );
		self::assertIsArray( $term );
		self::assertIsArray( $other );
		$b    = self::b(
			array(
				array( 'op' => 'insert_term', 'name' => 'Anlaesse', 'taxonomy' => 'category', 'as' => 't' ),
				array( 'op' => 'insert_term', 'name' => 'Archiv', 'taxonomy' => 'category', 'args' => array( 'description' => 'Neu.' ), 'as' => 'o' ),
			)
		);
		$text = '<!-- wp:paragraph --><p>Das Sommerfest.</p><!-- /wp:paragraph -->';
		$post = wp_insert_post( wp_slash( self::args( 'post', 'sommerfest', $text, array( 'meta_input' => array( '_thumbnail_id' => $image[0] ) ) ) ), true );
		$page = wp_insert_post( wp_slash( self::args( 'page', 'kontakt', 'Schreiben Sie uns.' ) ), true );
		self::assertIsInt( $post );
		self::assertIsInt( $page );
		wp_set_object_terms( $post, array( (int) $term['term_id'] ), 'category' );
		$post_b = self::on_b( self::args( 'post', 'sommerfest', $text, array( 'meta_input' => array( '_thumbnail_id' => $image[1] ) ) ) );
		$page_b = self::on_b( self::args( 'page', 'kontakt', 'Rufen Sie uns an.' ) );
		$new_b  = self::on_b( self::args( 'post', 'neuigkeit', 'Neu im Verein.', array( 'meta_input' => array( '_thumbnail_id' => $image[1] ) ) ) );
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $post_b, 'terms' => array( (int) $b['t'] ), 'taxonomy' => 'category' ),
				array( 'op' => 'set_terms', 'post' => $new_b, 'terms' => array( (int) $b['t'] ), 'taxonomy' => 'category' ),
			)
		);
		return array(
			'image'  => $image,
			'term'   => array( (int) $term['term_id'], (int) $b['t'] ),
			'archiv' => array( (int) $other['term_id'], (int) $b['o'] ),
			'post'   => array( $post, $post_b ),
			'page'   => array( $page, $page_b ),
			'new'    => $new_b,
		);
	}

	/** The source of the confirmed key. */
	private static function source(): string {
		return (string) AB_MCP_Sync_Anchor::active()['source_id'];
	}

	/** The pair of the live object $kind $ref, or null. */
	private static function pair_of( string $kind, int $ref ) {
		$pair = AB_MCP_Sync_Pairs::find_live( self::source(), $kind, (string) $ref );
		self::assertFalse( is_wp_error( $pair ) );
		return $pair;
	}

	/** Every pair of the source: id => state. */
	private static function all_pairs(): array {
		$out   = array();
		$after = 0;
		do {
			$page = AB_MCP_Sync_Pairs::page_source( self::source(), $after );
			self::assertIsArray( $page );
			foreach ( $page['pairs'] as $pair ) {
				$out[ (int) $pair['id'] ] = $pair['kind'] . ' ' . $pair['staging_ref'] . ' ' . $pair['live_ref'] . ' ' . $pair['state'];
			}
			$after = $page['next'];
		} while ( null !== $after );
		return $out;
	}

	/** Every entry of the report the page reads. */
	private static function entries(): array {
		$report = AB_MCP_Transfer::view()['entrance']['report'] ?? null;
		self::assertIsArray( $report );
		$all    = array();
		$cursor = null;
		do {
			$args = array( 'report_id' => (string) $report['report_id'] ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) );
			$page = \AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::call( $args ) );
			self::assertIsArray( $page, is_wp_error( $page ) ? $page->get_error_message() : '' );
			$all    = array_merge( $all, $page['entries'] );
			$cursor = $page['cursor'];
		} while ( null !== $cursor );
		return $all;
	}

	/** The entry of the object $kind with the slug or file $key on either side. */
	private static function entry_of( array $entries, string $kind, string $key ): array {
		foreach ( $entries as $entry ) {
			foreach ( array( 'staging', 'live' ) as $side ) {
				$identity = $entry[ $side ]['identity'] ?? array();
				if ( $kind === $entry['kind'] && in_array( $key, array( $identity['post_name'] ?? null, $identity['file'] ?? null, $identity['slug'] ?? null ), true ) ) {
					return $entry;
				}
			}
		}
		self::fail( "No entry $kind:$key" );
	}

	/** The SHA-256 of each object of A named, read fresh. */
	private static function live_hashes( array $ids ): array {
		$objects = array();
		foreach ( array( 'image' => 'attachment', 'term' => 'term', 'archiv' => 'term', 'post' => 'post', 'page' => 'post' ) as $name => $kind ) {
			$objects[] = array(
				'kind' => $kind,
				'ref'  => (string) $ids[ $name ][0],
			);
		}
		$now = AB_MCP_Sync_Proposal::live_now( $objects );
		self::assertIsArray( $now );
		return $now;
	}

	/**
	 * Of each entry of the report $report_id: the entry, the staging line and
	 * the live line with their places (from the pairs of the source through
	 * paired() and places()), and the live object read fresh
	 * (live_lines_now()); by kind:slug or file.
	 */
	private static function table( string $report_id, array $entries ): array {
		$found = AB_MCP_Sync_Report::find( $report_id, self::source() );
		self::assertIsArray( $found, is_wp_error( $found ) ? $found->get_error_message() : '' );
		$staging = AB_MCP_Sync_Report::packages( $found['head']['packages'] );
		$live    = AB_MCP_Sync_Proposal::live( $found );
		self::assertIsArray( $staging );
		self::assertIsArray( $live );
		$pairs = array();
		$after = 0;
		do {
			$page  = AB_MCP_Sync_Pairs::page_source( self::source(), $after );
			$pairs = array_merge( $pairs, $page['pairs'] );
			$after = $page['next'];
		} while ( null !== $after );
		$paired = AB_MCP_Sync_Proposal::paired( $pairs );
		$index  = static function ( array $lines, array $by ): array {
			$out = array();
			foreach ( $lines as $line ) {
				if ( is_array( $line ) && isset( $line['kind'], $line['ref'] ) ) {
					$line['places'] = AB_MCP_Sync_Proposal::places( $line, $by );
					$out[ $line['kind'] . "\0" . \AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = $line;
				}
			}
			return $out;
		};
		$s       = $index( $staging['lines'], $paired['s'] );
		$l       = $index( $live['lines'], $paired['l'] );
		$objects = array();
		foreach ( $entries as $entry ) {
			if ( isset( $entry['live']['ref'] ) && is_string( $entry['live']['ref'] ) ) {
				$objects[] = array(
					'kind' => $entry['kind'],
					'ref'  => $entry['live']['ref'],
				);
			}
		}
		$now = AB_MCP_Sync_Proposal::live_lines_now( $objects );
		self::assertIsArray( $now );
		$out = array();
		foreach ( $entries as $entry ) {
			$identity = $entry['staging']['identity'] ?? array();
			$key      = $entry['kind'] . ':' . ( $identity['post_name'] ?? $identity['file'] ?? $identity['slug'] ?? '' );
			$out[ $key ] = array(
				'entry' => $entry,
				's'     => $s[ $entry['kind'] . "\0" . ( $entry['staging']['ref'] ?? '' ) ] ?? null,
				'l'     => $l[ $entry['kind'] . "\0" . ( $entry['live']['ref'] ?? '' ) ] ?? null,
				'now'   => $now[ $entry['kind'] . "\0" . ( $entry['live']['ref'] ?? '' ) ] ?? null,
			);
		}
		return $out;
	}

	/* -------------------------------------------------------------- PA-1 */

	/**
	 * PA-1. Prüft: after one fetching of a clone the same image, category
	 * and post are paired (active, from the clone), the new post on staging
	 * goes and is bound to the image and the category by their pairs, and
	 * the page says how many are the same. Sonst: the new post waits (case
	 * 7) and the first use of the page has no button.
	 */
	public function testAfterFetchingTheSameObjectsArePairedAndANewPostWithThemGoes(): void {
		self::pair();
		$ids = self::clone_with_new_post();
		AB_MCP_Transfer::load();
		$fetcher = new SyncPickupTestFetcher();
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		$entry = self::entry_of( self::entries(), 'post', 'neuigkeit' );
		self::assertSame( 'goes', $entry['single']['verdict'] ?? null, (string) wp_json_encode( $entry['single'] ?? null ) );
		$bound = array_map( static fn( array $one ): string => ( $one['kind'] ?? '' ) . ':' . $one['id'], $entry['single']['bound'] ?? array() );
		self::assertContains( 'attachment:' . $ids['image'][1], $bound, (string) wp_json_encode( $entry['single'] ) );
		self::assertContains( 'term:' . $ids['term'][1], $bound, (string) wp_json_encode( $entry['single'] ) );
		foreach ( array( 'image' => 'attachment', 'term' => 'term', 'post' => 'post' ) as $name => $kind ) {
			$pair = self::pair_of( $kind, $ids[ $name ][0] );
			self::assertIsArray( $pair, $name );
			self::assertSame( array( 'active', (string) $ids[ $name ][1], 'clone' ), array( $pair['state'], $pair['staging_ref'], $pair['base_origin'] ), $name );
		}
		$same = (int) AB_MCP_Sync_Pickup::state()['same'];
		self::assertGreaterThanOrEqual( 3, $same );
		$text = (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		self::assertStringNotContainsString( 'the same on both sites', $text, 'Nothing to do with them: the list says nothing of what is the same.' );
	}

	/* -------------------------------------------------------------- PA-2 */

	/**
	 * PA-2 (a). Prüft: same() on the real lines of both sites gives active in
	 * the strict case only; each doubt gives unclear (a page or image) or no
	 * pair. Sonst: a pair from an equality the lines do not hold.
	 */
	public function testSameGivesActiveOnlyInTheStrictCaseOnRealLines(): void {
		self::pair();
		self::clone_with_new_post();
		$report = self::report( self::staged() );
		$table  = self::table( (string) $report['report_id'], $report['all'] );
		$same   = static function ( array $row, array $over = array() ) {
			foreach ( array( 'entry', 's', 'l', 'now' ) as $part ) {
				foreach ( $over[ $part ] ?? array() as $field => $value ) {
					if ( null === $value ) {
						unset( $row[ $part ][ $field ] );
					} else {
						$row[ $part ][ $field ] = $value;
					}
				}
			}
			return AB_MCP_Sync_Pickup::same( $row['entry'], $row['s'], $row['l'], $row['now'], ! empty( $over['apart'] ) );
		};
		$post = $table['post:sommerfest'];
		self::assertSame( array( 'pair', 'equal' ), array( $post['entry']['action'], $post['entry']['proposal'] ), (string) wp_json_encode( $post['entry'] ) );
		// The strict case: active (the red evidence), for the post, its image and its category.
		self::assertSame( 'active', $same( $post ) );
		self::assertSame( 'active', $same( $table['attachment:2026/10/wiese.jpg'] ) );
		self::assertSame( 'active', $same( $table['term:anlaesse'] ) );
		// Other contents: a page waits for the click, a category gets none.
		self::assertSame( 'unclear', $same( $table['post:kontakt'] ) );
		self::assertNull( $same( $table['term:archiv'] ) );
		$other    = str_repeat( 'a', 64 );
		$language = $post['l']['identity'];
		$language['language'] = 'fr';
		$unsure   = $post['s']['identity'];
		$unsure['language'] = '?';
		$doubts   = array(
			'the same only by the possible references' => array( array( 'l' => array( 'mapped' => $other, 'mapped_possible' => $post['s']['mapped_possible'] ?? $post['s']['mapped'] ) ), 'unclear' ),
			'a line without places'                    => array( array( 's' => array( 'places' => null ) ), 'unclear' ),
			'a lock on a line (as an unread file list)' => array( array( 's' => array( 'locks' => array( array( 'key' => 'media_files_unread' ) ) ) ), null ),
			'a line not read whole'                    => array( array( 'l' => array( 'complete' => false ) ), null ),
			'twins'                                    => array( array( 'l' => array( 'twin' => 2 ) ), null ),
			'in the trash on staging'                  => array( array( 's' => array( 'post_status' => 'trash' ) ), null ),
			'in the trash here now'                    => array( array( 'now' => array( 'status' => 'trash' ) ), null ),
			'changed here since the report'            => array( array( 'now' => array( 'hash' => $other ) ), null ),
			'another language here since the report'   => array( array( 'now' => array( 'identity' => $language ) ), null ),
			'more than one language on both sites'     => array( array( 's' => array( 'identity' => $unsure ), 'l' => array( 'identity' => $unsure ), 'now' => array( 'identity' => $unsure ) ), null ),
			'a line of another canon'                  => array( array( 's' => array( 'canon' => 'canon/0' ) ), null ),
			'a template'                               => array( array( 'entry' => array( 'subtype' => 'wp_template' ) ), 'active' ),
			'a type of a plugin'                       => array( array( 'entry' => array( 'subtype' => 'product' ) ), null ),
			'with candidates'                          => array( array( 'entry' => array( 'candidates' => array( 'staging' => array(), 'live' => array() ) ) ), null ),
			'discarded on the page'                    => array( array( 'apart' => true ), null ),
		);
		foreach ( $doubts as $why => $case ) {
			self::assertSame( $case[1], $same( $post, $case[0] ), $why );
		}
		self::assertNull( AB_MCP_Sync_Pickup::same( $post['entry'], $post['s'], $post['l'], null, false ), 'Gone here.' );
	}

	/**
	 * PA-2 (b). Prüft: the whole fetching in steps of one entry pairs image,
	 * category and post active (the post in a later step than its image),
	 * the page that differs unclear (choose in the second report), the
	 * category that differs not; every hash of the live site is as before;
	 * the second report holds no pair a pair could be given; a pair
	 * discarded on the page is not paired again. Sonst: nothing is paired
	 * (red), or a click is needed for what is the same.
	 */
	public function testFetchingPairsInStepsWritesNothingOnLiveAndKeepsADiscardedPairApart(): void {
		self::pair();
		$ids    = self::clone_with_new_post();
		$hashes = self::live_hashes( $ids );
		AB_MCP_Transfer::load();
		self::step_by_step();
		AB_MCP_Sync_Pickup::$pairs_step = 1;
		try {
			$fetcher = new SyncPickupTestFetcher();
			$stages  = self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		} finally {
			AB_MCP_Sync_Pickup::$pairs_step = 200;
		}
		self::assertGreaterThan( 3, count( array_keys( $stages, 'pairs', true ) ), 'The stage went in several steps: ' . implode( ' ', $stages ) );
		self::assertSame( 1, count( array_keys( array_slice( $stages, (int) array_search( 'pairs', $stages, true ) ), 'report', true ) ), 'The report once more, once: ' . implode( ' ', $stages ) );
		foreach ( array( 'image' => 'attachment', 'term' => 'term', 'post' => 'post' ) as $name => $kind ) {
			self::assertSame( 'active', self::pair_of( $kind, $ids[ $name ][0] )['state'] ?? null, $name );
		}
		self::assertSame( 'unclear', self::pair_of( 'post', $ids['page'][0] )['state'] ?? null );
		self::assertNull( self::pair_of( 'term', $ids['archiv'][0] ), 'A category that differs has no row to decide.' );
		self::assertSame( $hashes, self::live_hashes( $ids ), 'Nothing written on the live site.' );
		$entries = self::entries();
		self::assertSame( 'choose', self::entry_of( $entries, 'post', 'kontakt' )['action'] );
		// No entry left that a pair could be given (the halt of the order).
		$report = AB_MCP_Transfer::view()['entrance']['report'];
		foreach ( \AB_MCP_Staging_Gate::as_person( static fn() => self::table( (string) $report['report_id'], $entries ) ) as $key => $row ) {
			self::assertNull( AB_MCP_Sync_Pickup::same( $row['entry'], $row['s'], $row['l'], $row['now'], false ), $key );
		}
		// Discarded on the page: the next fetching does not pair it again.
		$pair = self::pair_of( 'post', $ids['page'][0] );
		$shown = null;
		$after = 0;
		do {
			$view = AB_MCP_Transfer::view( array( 'pairs_after' => $after ) );
			foreach ( $view['pairs']['pairs'] as $one ) {
				$shown = (int) $one['id'] === (int) $pair['id'] ? $one['discard'] : $shown;
			}
			$after = $view['pairs']['next'];
		} while ( null === $shown && null !== $after );
		$done = AB_MCP_Transfer::discard( (int) $pair['id'], (string) $shown );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		AB_MCP_Sync_Pickup::$clock = null;
		$fetcher                   = new SyncPickupTestFetcher();
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		self::assertNull( self::pair_of( 'post', $ids['page'][0] ), 'Discarded stays apart.' );
	}

	/* -------------------------------------------------------------- PA-3 */

	/**
	 * PA-3 (failures). Prüft: a write of the stage that fails takes the
	 * whole part back with a sentence and its way; a write that keeps
	 * failing leaves the stage with a note and fetching goes on to its end;
	 * the next fetching, with the failure once only, goes on with Continue
	 * fetching and pairs. Sonst: half a part stays, or fetching stays held.
	 */
	public function testAFailingPartGoesBackAndALastingFailureLeavesTheStageWithANote(): void {
		self::pair();
		$ids = self::clone_with_new_post();
		AB_MCP_Transfer::load();
		self::step_by_step();
		$fails = array( array( 'method' => 'insert_row', 'kind' => 'return', 'value' => false ) );
		// A lasting failure: twice the sentence with its way, then the stage is left with a note.
		$fetcher = new SyncPickupTestFetcher();
		self::until_stage( $fetcher, 'pairs' );
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_Pairs::class, 'naht_sync_pairs', \AB_MCP_Sync_Pairs_Calls::class, $fails );
		for ( $i = 0; $i < 2; $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			self::assertSame( 'ab_mcp_sync_pickup_pairs', is_wp_error( $said ) ? $said->get_error_code() : $said, (string) $i );
			self::assertStringContainsString( 'use Continue fetching', $said->get_error_message() );
			self::assertNull( self::pair_of( 'attachment', $ids['image'][0] ), 'The part went back whole.' );
			self::assertSame( 'pairs', AB_MCP_Sync_Pickup::state()['stage'] );
		}
		$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		\AB_MCP_Test_Seam::restore_all();
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertContains( 'pairs_skipped', AB_MCP_Sync_Pickup::state()['notes'] );
		self::until_done( $fetcher, $said );
		self::assertNull( self::pair_of( 'attachment', $ids['image'][0] ) );
		$notes = AB_MCP_Transfer::view()['entrance']['pickup']['notes'] ?? array();
		self::assertContains( AB_MCP_Sync_Pickup::said( 'pairs_skipped' )->get_error_message(), $notes );

		// Once only: the part goes back, Continue fetching makes it whole.
		$fetcher = new SyncPickupTestFetcher();
		self::until_stage( $fetcher, 'pairs' );
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_Pairs::class, 'naht_sync_pairs', \AB_MCP_Sync_Pairs_Calls::class, $fails );
		$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		\AB_MCP_Test_Seam::restore_all();
		self::assertSame( 'ab_mcp_sync_pickup_pairs', is_wp_error( $said ) ? $said->get_error_code() : $said );
		self::assertNull( self::pair_of( 'attachment', $ids['image'][0] ) );
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		self::assertSame( 'active', self::pair_of( 'attachment', $ids['image'][0] )['state'] ?? null );
		self::assertNotContains( 'pairs_skipped', AB_MCP_Sync_Pickup::state()['notes'] );
		self::assertGreaterThanOrEqual( 3, (int) AB_MCP_Sync_Pickup::state()['same'] );
	}

	/**
	 * PA-3 (cut off, run, report, again). Prüft: while a run is open the
	 * stage writes nothing; a part cut off between its commit and the state
	 * kept is made once more and counts its pairs once; the second report
	 * that fails is made again on Continue fetching, without a second stage,
	 * and the pairs stay; a second fetching makes no pair twice. Sonst: a
	 * pair twice, a wrong count, or a stage over an open run.
	 */
	public function testACutPartCountsOnceAndNeitherARunNorASecondReportOrFetchingMakesMore(): void {
		self::pair();
		$ids = self::clone_with_new_post();
		AB_MCP_Transfer::load();
		self::step_by_step();
		$fetcher = new SyncPickupTestFetcher();
		self::until_stage( $fetcher, 'pairs' );
		$before = get_option( AB_MCP_Sync_Pickup::OPTION );
		self::assertIsArray( $before );

		// A run opens after the page looked: the stage writes nothing.
		$reads = 0;
		$open  = static function ( $query ) use ( &$reads ) {
			return false !== strpos( (string) $query, 'WHERE open_one = 1' ) && ++$reads > 1 ? 'SELECT * FROM `ab_mcp_no_such_table_pa3`' : $query;
		};
		add_filter( 'query', $open );
		try {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		} finally {
			remove_filter( 'query', $open );
		}
		self::assertSame( 'ab_mcp_sync_pickup_run', is_wp_error( $said ) ? $said->get_error_code() : $said );
		self::assertGreaterThan( 1, $reads, 'The stage asked again under the lock.' );
		self::assertNull( self::pair_of( 'attachment', $ids['image'][0] ) );

		// The part, then cut off after its commit: made once more, counted once.
		// The units of both sites first, then the entries of the report.
		$goes_on = static function () use ( $fetcher ): void {
			foreach ( array( 'pairs', 'report' ) as $stage ) {
				self::assertIsString( AB_MCP_Sync_Pickup::go_on( $fetcher ) );
				self::assertSame( $stage, AB_MCP_Sync_Pickup::state()['stage'] );
			}
		};
		$goes_on();
		$counted = array( AB_MCP_Sync_Pickup::state()['same'], AB_MCP_Sync_Pickup::state()['open'] );
		$pairs   = self::all_pairs();
		self::assertGreaterThanOrEqual( 3, $counted[0] );
		$cut                     = $before;
		$cut['paired']['begun']  = true;
		update_option( AB_MCP_Sync_Pickup::OPTION, $cut, false );
		$goes_on();
		self::assertSame( $counted, array( AB_MCP_Sync_Pickup::state()['same'], AB_MCP_Sync_Pickup::state()['open'] ), 'The count is right.' );
		self::assertSame( $pairs, self::all_pairs(), 'No pair twice.' );

		// The second report fails: Continue fetching makes it, no second stage.
		\AB_MCP_Test_Seam::install( \AB_MCP_Protected_Store::class, 'naht_protected_store', \AB_MCP_Protected_Store_Calls::class, array( array( 'method' => 'mkdir', 'kind' => 'return', 'value' => false ) ) );
		$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		\AB_MCP_Test_Seam::restore_all();
		self::assertTrue( is_wp_error( $said ), (string) wp_json_encode( $said ) );
		$stages = self::until_done( $fetcher, AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		self::assertNotContains( 'pairs', $stages, implode( ' ', $stages ) );
		self::assertSame( $pairs, self::all_pairs(), 'The pairs stay.' );

		// A second fetching: nothing twice.
		AB_MCP_Sync_Pickup::$clock = null;
		$fetcher                   = new SyncPickupTestFetcher();
		self::until_done( $fetcher, AB_MCP_Sync_Pickup::begin( true, $fetcher ) );
		self::assertSame( $pairs, self::all_pairs(), 'Nothing twice.' );
	}
}
