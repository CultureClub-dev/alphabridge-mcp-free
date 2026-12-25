<?php
/**
 * The run of one piece (the partial takeover, T2 of plan-t1t2.md, part P1)
 * on two WordPress sites, as tests/integration/SyncMediaTest.php (B the
 * staging site, A this process, SyncMediaHelpers). The mode of one piece is
 * an argument of AB_MCP_Sync_Push::plan() alone; T1 builds its entrance, so
 * the cases here plan through that function, and the run of T2-1 begins
 * through its begin() (reflection).
 *
 * - T2-1 (the red case of T0, as a test that stays): a post with a new
 *   image in its contents and as featured image, and with a new category;
 *   the piece is the post with its image. The report (goes, the image with
 *   it, the category left out) and the plan (accepted, three steps that
 *   write, nothing locked, the category named as left out) judge alike. The
 *   run (the check without a deviation, closed without findings, the post on
 *   this site with its image and files, new in the default category, the
 *   category named as left out in the result of its step) is a method of
 *   its own (P2a: before it, its check aborted on the category, T0 (4)).
 * - 1E-R2 (P1 of 1E, the rule «with» for three kinds): with a writer of
 *   terms (one of this test), a new post in a new category under a new
 *   parent category, with a new tag and a block core/query naming the
 *   category, goes with the three terms (with: kind, number, subtype,
 *   name), and the plan of one piece writes the parent, the category and
 *   the tag before the post, nothing left out; without the writer as
 *   before (case 11: left out, the block locks).
 * - T2-5 (P2a, «leaving out takes nothing away»): a paired post written
 *   over keeps the categories this site gives it where the piece leaves one
 *   out (a new one, or one whose pair names a term gone here), with no
 *   default category, reads back as its target and has its backup.
 * - T2-6 (P3): what the step of a piece left out stands alike in its
 *   result, its journal and at the pair of the post (base_extra), the post
 *   created (after T2-1) or written over (after T2-5 (a)); the next report
 *   gives it as equal (action none) and names the list at its pair.
 * - T2-8 (a) (P3): the post of T2-5 (a) with a new image, the run aborted by
 *   a person after the step of the image: the post and its pair as before
 *   (no list), the image on this site, named in the view of the run, the
 *   step of the post in its rest.
 * - T2-4 (P2c, «an image cannot come along»): the package of media lacks
 *   the file of a new image of the piece: (a) in its contents (and as
 *   featured image) the plan of one piece is refused, naming the image with
 *   its file and the way; (b) only as featured image it falls out of the
 *   run, the post goes, its featured image here stays (a new post has
 *   none), and its step names the image with why and the way.
 * - T2-9 (P2b, K6): a target the piece names by a pair (its parent page, a
 *   category) whose pair is set anew after the plan, before the check or
 *   between the check and the step: nothing written, the message names it;
 *   the same where an image the contents name by its pair is deleted here
 *   after the plan (the round of Codex on P2).
 * - T2-3: a piece that cannot go, the same verdict in report and plan, the
 *   message with the kind and identifier of the target and the way, nothing
 *   written: (a) its parent page is new; (b) its contents name a new page by
 *   number; (c) after question 1 A, a block names by number a synced
 *   pattern, a type this plugin does not write; (d) a post paired and
 *   changed on both sides whose only wait is a new category waits as a
 *   conflict.
 * - T2-7 (the core promise K3): without the mode a plan locks as before:
 *   case 7 in the same words; case 11 (a new category, no writer of its
 *   kind) and case 12 (the pair of the target the rest of a takeover taken
 *   back) hold the piece back in the report now and lock it in the plan
 *   with that reason, the report made in a process of its own in which
 *   nothing loaded the engine before; the mode as an argument of the tool
 *   is refused (state, preview, the confirmed call).
 * - T2-10 (P4a, the normal case of decision 3C): a person takes a run of
 *   one piece back (plan_for_person(), begin_for_person(), go_on()): (a)
 *   the post of T2-1 with its new image: the preview names the post
 *   «trash where unchanged» and the image a rest; then the post is in the
 *   trash of this site with its contents, meta and terms as its step left
 *   them, restorable, what it held in the backup of the way back, its
 *   pair gone, its step done without a rest; the image with its files
 *   stays as a rest with its way, its pair residual, the way back closed
 *   with findings. (b) a new page without an image: in the trash, the way
 *   back closed reverted, its sentence names the trash, and a new report
 *   gives the page as create without a wait.
 * - T2-11 (P4a, the core promise «never deletes on this site for good»):
 *   the seam says at the step that this site keeps no trash (the preview
 *   said trash): the post stays published and unchanged, a rest with why
 *   and the way, its pair residual, wp_trash_post() never called. The same
 *   for a new page this account may not delete (delete_post; GitHub Codex
 *   on free#184, P2), with no backup taken.
 * - T2-12 (P4b, the core promise «takes nothing away that was changed
 *   since or that something hangs on»; Thomas' word «a» of 15.12.2026: the
 *   way back of every run lays its new posts and pages into the trash, also
 *   that of a run of the AI): five new posts and pages of a run of the AI,
 *   one changed here, one named by a menu item, one with a comment, one
 *   with a page under it, one the front page: the preview of the tool names
 *   each «trash where unchanged», the way back leaves each published, a
 *   rest with its reason and the way, its pair residual, and what hangs on
 *   it in place. A new page and a new page under it, both unchanged, both
 *   end in the trash (N2 of Prüfstelle 2).
 * - The piece whole (the round of Codex on T2-P1, 2 and 3): where a lock of
 *   the plan leaves the piece or an entry that goes with it without its
 *   step (two images of the piece naming one file; the piece waiting for its
 *   parent page while its image would go), the plan of one piece is refused
 *   whole, naming each entry missing with its number and reason.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Run;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/support/class-test-seam.php';

/** A writer of terms of this test in the place of the term writer, which is in Pro (as in SyncPlanWithoutWriterTest): no rule of the plan, it writes nothing. */
final class SyncSinglePieceTestTermWriter {
}

final class SyncSinglePieceTest extends TestCase {

	use SyncMediaHelpers;

	/** A post or page of A, in this process. */
	private static function on_a( array $args ): int {
		$id = wp_insert_post( wp_slash( $args ), true );
		self::assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
		return $id;
	}

	/** The arguments of a plan of the entries $names of a report made elsewhere, with their packages. */
	private static function plan_args( array $report, array $names ): array {
		$select = array();
		$refs   = array();
		$media  = array();
		foreach ( $names as $name ) {
			$entry    = self::entry( $report['all'], $name );
			$select[] = (int) $entry['n'];
			$refs[]   = array( 'kind' => $entry['kind'], 'ref' => (string) $entry['staging']['ref'] );
			if ( 'attachment' === $entry['kind'] ) {
				$media[] = array( 'kind' => 'attachment', 'ref' => (string) $entry['staging']['ref'] );
			}
		}
		self::clear_b();
		$packages = array( self::packed( 'objects', $report['report_hash'], $refs ) );
		if ( array() !== $media ) {
			$packages[] = self::packed( 'media', $report['report_hash'], $media );
		}
		return array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => $select,
			'packages'  => $packages,
		);
	}

	/** The locked entries of a plan that writes nothing, by number. */
	private static function nothing( $plan ): array {
		self::assertInstanceOf( \WP_Error::class, $plan, (string) json_encode( $plan ) );
		self::assertSame( 'ab_mcp_sync_push_nothing', $plan->get_error_code(), $plan->get_error_message() );
		return array_column( $plan->get_error_data()['locked'], null, 'n' );
	}

	/* -------------------------------------------------------------- T2-1 */

	/**
	 * T2-1, report and plan. Prüft: the post with a new image and a new
	 * category goes as a piece: the report gives it «goes», the image with
	 * it, the category left out (its place, target and case 11); the plan in
	 * the mode accepts it with three steps that write (the image, the post,
	 * the parent of the image), nothing locked, the category named as left
	 * out at the step of the post; the mode is part of its selection.
	 * Sonst: the page says «goes» and the run aborts (T0 (4)), or the
	 * category holds the post back although only a run of one piece may
	 * leave it out.
	 */
	public function testAPostWithANewImageAndANewCategoryGoesAsAPieceUpToThePlan(): void {
		self::pair();
		self::paired( self::staged() );
		$b       = self::herbstfest();
		$planned = self::planned( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$post    = self::entry( $planned['report']['all'], 'post:herbstfest' );
		self::assertSame( array( 'goes', 'create' ), array( $post['single']['verdict'] ?? null, $post['single']['action'] ?? null ), (string) json_encode( $post ) );
		self::assertSame( array( array( 'kind' => 'attachment', 'name' => 'attachment 2026/10/herbst.jpg', 'ref' => (string) $b['image'], 'subtype' => 'attachment' ) ), $post['single']['with'] );
		self::assertEquals(
			array(
				array(
					'at'      => 'term:category',
					'space'   => 'term',
					'id'      => $b['term'],
					'kind'    => 'term',
					'subtype' => 'category',
					'class'   => 'Z',
					'case'    => 11,
				),
			),
			$post['single']['out']
		);
		self::assertArrayNotHasKey( 'held', $post['single'] );
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $planned['args'], (int) $post['n'] );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() . ' ' . json_encode( $plan->get_error_data() ) : '' );
		self::assertSame( array(), $plan['locked'] );
		self::assertSame( (int) $post['n'], $plan['selection']['single_item'] ?? null, 'The mode is part of the selection.' );
		$writes = array_values( array_filter( $plan['steps'], static fn( $s ) => 'write' === $s['op'] ) );
		self::assertCount( 3, $writes );
		$objects = array_map( static fn( $o ) => $o['kind'] . ' ' . $o['op'], $plan['objects'] );
		sort( $objects );
		self::assertSame( array( 'attachment attach', 'attachment create', 'post create' ), $objects );
		$step = array_values( array_filter( $plan['objects'], static fn( $o ) => 'post' === $o['kind'] ) )[0];
		self::assertSame( $post['single']['out'], $step['single']['out'] ?? null, 'The category is named as left out, at the step of the post.' );
	}

	/**
	 * T2-1, the run. Prüft: the run of the piece checks without a deviation,
	 * closes without findings, and the post is on this site with its image
	 * (in its contents and as featured image) and its files, new in the
	 * default category of this site; the step names the category as left
	 * out, with its case, and the default category as what it has there.
	 * Sonst: the page says «goes», the run aborts, nothing arrives.
	 */
	public function testTheRunOfThePieceWritesThePostWithItsImageAndFiles(): void {
		self::pair();
		self::paired( self::staged() );
		$b    = self::herbstfest();
		$step = self::ran( 'herbstfest', array( 'attachment:2026/10/herbst.jpg' ) );
		$live = get_page_by_path( 'herbstfest', OBJECT, 'post' );
		self::assertIsObject( $live );
		$image = self::attachment_a( '2026/10/herbst.jpg' );
		self::assertSame( (string) $image, (string) get_post_meta( (int) $live->ID, '_thumbnail_id', true ) );
		self::assertStringContainsString( 'wp-image-' . $image, $live->post_content );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		$default = (int) get_option( 'default_category' );
		self::assertSame( array( $default ), array_map( 'intval', wp_get_post_categories( (int) $live->ID ) ) );
		self::assertSame( array( array( 'term:category', 'term', $b['term'], 11, array( $default ) ) ), self::left( $step ), 'The step names the category as left out.' );
	}

	/* -------------------------------------------------------------- 1E-R2 */

	/** The entry of a term by its slug on the staging site. */
	private static function term_entry( array $entries, string $slug ): array {
		foreach ( $entries as $entry ) {
			if ( 'term' === $entry['kind'] && $slug === ( $entry['staging']['identity']['slug'] ?? null ) ) {
				return $entry;
			}
		}
		self::fail( "No entry for the term $slug." );
	}

	/** The post of 1E-R2 on B: in a new category under a new parent category, with a new tag and a block core/query that names the category. Their ids. */
	private static function neuigkeit(): array {
		$parent = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Verein', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$child  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Feste', 'taxonomy' => 'category', 'args' => array( 'parent' => $parent ), 'as' => 't' ) ) )['t'];
		$tag    = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Laub', 'taxonomy' => 'post_tag', 'as' => 't' ) ) )['t'];
		$post   = self::on_b( self::args( 'post', 'neuigkeit', '<!-- wp:paragraph --><p>Neu.</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:query {"query":{"perPage":3,"taxQuery":{"category":[' . $child . ']}}} --><div class="wp-block-query"></div><!-- /wp:query -->' ) );
		self::b(
			array(
				array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $child ), 'taxonomy' => 'category' ),
				array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $tag ), 'taxonomy' => 'post_tag' ),
			)
		);
		return compact( 'parent', 'child', 'tag', 'post' );
	}

	/**
	 * 1E-R2 (the rule «with» for three kinds, P1 of 1E). Prüft: with a writer
	 * of terms here, a new post in a new category under a new parent
	 * category, with a new tag and a block core/query that names the
	 * category, goes as a piece: the report gives it «goes», with names the
	 * three terms (kind, number, subtype, name), nothing left out or held;
	 * the plan of one piece has the steps of the parent category, the
	 * category and the tag before the post, and the step of the post leaves
	 * nothing out. The same staging site without the writer judges as
	 * before: the category and the tag left out (case 11), the block locks.
	 * Sonst: with Pro the click does no more than without it, takes along
	 * what is not decided, writes a term before its parent or the post
	 * before its terms, or runs without Pro change.
	 */
	public function testWithAWriterOfTermsANewCategoryItsParentAndATagGoWithThePost(): void {
		self::pair();
		self::paired( self::staged() );
		$b    = self::neuigkeit();
		$kept = ( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
		try {
			self::assertTrue( \AB_MCP_Sync_Writers::register( 'term', \AB_MCP_Sync_Writers::WHOLE, SyncSinglePieceTestTermWriter::class ) );
			$report = self::report( self::staged() );
			$post   = self::entry( $report['all'], 'post:neuigkeit' );
			self::assertSame( array( 'goes', 'create' ), array( $post['single']['verdict'] ?? null, $post['single']['action'] ?? null ), (string) json_encode( $post ) );
			$with = $post['single']['with'] ?? array();
			usort( $with, static fn( array $x, array $y ): int => strcmp( (string) $x['name'], (string) $y['name'] ) );
			self::assertEquals(
				array(
					array( 'kind' => 'term', 'ref' => (string) $b['child'], 'subtype' => 'category', 'name' => 'category feste' ),
					array( 'kind' => 'term', 'ref' => (string) $b['parent'], 'subtype' => 'category', 'name' => 'category verein' ),
					array( 'kind' => 'term', 'ref' => (string) $b['tag'], 'subtype' => 'post_tag', 'name' => 'post_tag laub' ),
				),
				$with
			);
			self::assertSame( array(), array_intersect_key( $post['single'], array_flip( array( 'out', 'held' ) ) ), 'Nothing left out or held.' );
			$entries = array( $post, self::term_entry( $report['all'], 'verein' ), self::term_entry( $report['all'], 'feste' ), self::term_entry( $report['all'], 'laub' ) );
			$select  = array_map( static fn( array $e ): int => (int) $e['n'], $entries );
			sort( $select );
			self::clear_b();
			$args = array(
				'action'    => 'plan',
				'report_id' => $report['report_id'],
				'select'    => $select,
				'packages'  => array( self::packed( 'objects', $report['report_hash'], array_map( static fn( array $e ): array => array( 'kind' => $e['kind'], 'ref' => (string) $e['staging']['ref'] ), $entries ) ) ),
			);
			\AB_MCP_IT_Edition::pro();
			$plan = AB_MCP_Sync_Push::plan( $args, (int) $post['n'] );
			self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() . ' ' . json_encode( $plan->get_error_data() ) : '' );
			self::assertSame( array(), $plan['locked'] );
			$order = array_map( static fn( array $o ): string => $o['kind'] . ' ' . $o['op'] . ' ' . $o['staging_ref'], array_values( array_filter( $plan['objects'], static fn( $o ) => isset( $o['staging_ref'] ) ) ) );
			$at    = array_flip( $order );
			foreach ( array( 'parent', 'child', 'tag', 'post' ) as $key ) {
				self::assertArrayHasKey( ( 'post' === $key ? 'post' : 'term' ) . ' create ' . $b[ $key ], $at, implode( ', ', $order ) );
			}
			self::assertCount( 4, $order, implode( ', ', $order ) );
			self::assertLessThan( $at[ 'term create ' . $b['child'] ], $at[ 'term create ' . $b['parent'] ], 'The parent category before the category: ' . implode( ', ', $order ) );
			self::assertLessThan( $at[ 'post create ' . $b['post'] ], $at[ 'term create ' . $b['child'] ], 'The category before the post.' );
			self::assertLessThan( $at[ 'post create ' . $b['post'] ], $at[ 'term create ' . $b['tag'] ], 'The tag before the post.' );
			$step = array_values( array_filter( $plan['objects'], static fn( $o ) => 'post' === $o['kind'] ) )[0];
			self::assertSame( array(), $step['single']['out'] ?? null, 'The step of the post leaves nothing out.' );
		} finally {
			( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $kept );
		}
		// The same staging site without the writer: as before.
		$post = self::entry( self::report( self::staged() )['all'], 'post:neuigkeit' );
		self::assertSame( 'locked', $post['single']['verdict'] ?? null, (string) json_encode( $post ) );
		self::assertArrayNotHasKey( 'with', $post['single'] );
		self::assertEqualsCanonicalizing( array( array( 'term:category', $b['child'], 11 ), array( 'term:post_tag', $b['tag'], 11 ) ), array_map( static fn( array $o ): array => array( $o['at'], $o['id'], $o['case'] ), $post['single']['out'] ) );
		self::assertSame( array( array( $b['child'], 11, 'locked' ) ), array_map( static fn( array $h ): array => array( $h['id'], $h['case'], $h['verdict'] ), $post['single']['held'] ) );
		self::assertStringStartsWith( 'post_content', $post['single']['held'][0]['at'] );
	}

	/* ------------------------------------------------------ T2-10, T2-11 */

	/** The run of the piece post:$name (with $with) planned in the mode and closed done: its number. */
	private static function done_piece( string $name, array $with = array() ): int {
		$run    = self::piece( $name, $with );
		$closed = self::finish( (int) $run['run_id'], 20 );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		return (int) $run['run_id'];
	}

	/** The way back of run $push as a person takes it on the page (plan_for_person(), begin_for_person()): the preview by kind and op, and the run of the way back. */
	private static function person_back( int $push ): array {
		$plan = \AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $push ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$wills = array();
		foreach ( $plan['shown'] as $shown ) {
			$wills[ $shown['kind'] . ' ' . $shown['op'] ] = $shown['will'];
		}
		$begun = \AB_MCP_Sync_Revert::begin_for_person( array( 'run_id' => $push ), $plan['state'], true );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		return array( $wills, (int) $begun['run_id'] );
	}

	/** The step of the way back $back that took back the object $live_id. */
	private static function back_step( int $back, int $live_id ): array {
		foreach ( AB_MCP_Sync_Run::steps( $back ) as $step ) {
			if ( 'revert' === $step['op'] && (string) $live_id === (string) ( $step['result']['live_ref'] ?? '' ) ) {
				return $step;
			}
		}
		self::fail( "No step of the way back $back took back $live_id." );
	}

	/** What current() reads of a post, without what WordPress changes as it lays it into the trash (status, slug, the meta of the trash). */
	private static function held( int $id ): array {
		$now = \AB_MCP_Sync_Post_Writer::current( $id );
		self::assertIsArray( $now );
		unset( $now['row']['post_status'], $now['row']['post_name'] );
		$now['meta'] = array_values( array_filter( $now['meta'], static fn( $m ) => ! in_array( $m['key'], array( '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' ), true ) ) );
		return $now;
	}

	/**
	 * T2-10 (a). Prüft: the post of T2-1 (a new image in its contents and as
	 * featured image), its run of one piece taken back by a person: the
	 * preview names the post «trash where unchanged» and the image a rest;
	 * then the post is in the trash (_wp_trash_meta_status publish), its
	 * contents, meta and terms as its step left them, wp_untrash_post()
	 * brings it back; what it held is in the backup of the way back and
	 * reads; its pair is gone, its step done with trash and without a rest;
	 * the image with its files stays, its pair residual, named as a rest
	 * with its way; the way back closed with findings.
	 * Sonst: «Zurück» leaves the new post public.
	 */
	public function testTakingBackARunOfOnePieceLaysItsNewPostIntoTheTrashAndLeavesItsImageAsARest(): void {
		self::pair();
		self::paired( self::staged() );
		$b    = self::herbstfest();
		$push = self::done_piece( 'herbstfest', array( 'attachment:2026/10/herbst.jpg' ) );
		$post = (int) get_page_by_path( 'herbstfest', OBJECT, 'post' )->ID;
		$was  = self::held( $post );
		list( $wills, $back ) = self::person_back( $push );
		self::assertSame( array( 'trash where unchanged', 'rest' ), array( $wills['post create'] ?? null, $wills['attachment create'] ?? null ), (string) json_encode( $wills ) );
		$said = \AB_MCP_Transfer::go_on( $back );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'closed_findings', AB_MCP_Sync_Run::get( $back )['state'], $said );
		self::assertSame( 'trash', get_post_status( $post ), $said );
		self::assertSame( 'publish', get_post_meta( $post, '_wp_trash_meta_status', true ) );
		self::assertEquals( $was, self::held( $post ), 'Contents, meta and terms as its step left them.' );
		$step = self::back_step( $back, $post );
		self::assertSame( 'done', $step['state'], (string) json_encode( $step ) );
		self::assertTrue( $step['result']['trash'] ?? null );
		self::assertArrayNotHasKey( 'rest', $step['result'] );
		self::assertStringContainsString( 'is laid into the trash of this site by the way back', $step['result']['message'] );
		$kept = \AB_MCP_Sync_Backup::get( $back, $step['result']['backup'][0] );
		self::assertIsArray( $kept, is_wp_error( $kept ) ? $kept->get_error_message() : '' );
		self::assertSame( 'Herbstfest', $kept['row']['post_title'] ?? null, 'The backup of the way back reads.' );
		$source = \AB_MCP_Sync_Anchor::active()['source_id'];
		self::assertNull( AB_MCP_Sync_Pairs::find_staging( $source, 'post', (string) $b['post'] ), 'Its pair is gone.' );
		$image = self::attachment_a( '2026/10/herbst.jpg' );
		self::assertSame( 'inherit', get_post( $image )->post_status ?? null, 'The image stays on this site.' );
		self::assertArrayHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
		self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_staging( $source, 'attachment', (string) $b['image'] )['state'] ?? null );
		self::assertCount( 1, array_filter( AB_MCP_Sync_Run::steps( $back ), static fn( $s ) => 'revert' === $s['op'] && (string) $image === (string) ( $s['result']['live_ref'] ?? '' ) && isset( $s['result']['rest'] ) ), 'The image is named as a rest.' );
		self::assertStringContainsString( 'remove it by hand in wp-admin', $said );
		self::assertNotFalse( wp_untrash_post( $post ) );
		self::assertNotSame( 'trash', get_post_status( $post ), 'Restorable from the trash.' );
	}

	/**
	 * T2-10 (b). Prüft: a new page without an image, its run of one piece
	 * taken back by a person: in the trash, the way back closed reverted, its
	 * sentence names the trash; a new report gives the page as create, goes,
	 * without a wait.
	 * Sonst: «Zurück» leaves the new page public, or it cannot go again.
	 */
	public function testTakingBackANewPageLaysItIntoTheTrashAndTheNextReportCreatesItAgain(): void {
		self::pair();
		self::paired( self::staged() );
		self::on_b( self::args( 'page', 'ueber-uns', '<!-- wp:paragraph --><p>Wir.</p><!-- /wp:paragraph -->' ) );
		$push = self::done_piece( 'ueber-uns' );
		$page = (int) get_page_by_path( 'ueber-uns', OBJECT, 'page' )->ID;
		list( $wills, $back ) = self::person_back( $push );
		self::assertSame( array( 'post create' => 'trash where unchanged' ), $wills );
		$said = \AB_MCP_Transfer::go_on( $back );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'closed_reverted', AB_MCP_Sync_Run::get( $back )['state'], $said );
		self::assertSame( 'trash', get_post_status( $page ) );
		self::assertStringContainsString( 'is in the trash of this site', $said );
		$entry = self::entry( self::report( self::staged() )['all'], 'post:ueber-uns' );
		self::assertSame( array( 'goes', 'create' ), array( $entry['single']['verdict'] ?? null, $entry['single']['action'] ?? null ), (string) json_encode( $entry ) );
		self::assertArrayNotHasKey( 'held', $entry['single'] );
	}

	/**
	 * T2-11 (the core promise «never deletes on this site for good»). Prüft:
	 * the preview named the post «trash where unchanged», then the seam says
	 * at the step that this site keeps no trash (EMPTY_TRASH_DAYS 0): the
	 * post stays published and unchanged, a rest with why and the way, its
	 * pair residual, wp_trash_post() never called.
	 * Sonst: with EMPTY_TRASH_DAYS 0 wp_trash_post() deletes it for good: data
	 * lost on this site.
	 */
	public function testWithoutATrashAtTheStepThePostStaysPublishedAsARest(): void {
		self::pair();
		self::paired( self::staged() );
		$b    = self::on_b( self::args( 'post', 'ohne-korb', '<!-- wp:paragraph --><p>Bleibt.</p><!-- /wp:paragraph -->' ) );
		$push = self::done_piece( 'ohne-korb' );
		$post = (int) get_page_by_path( 'ohne-korb', OBJECT, 'post' )->ID;
		$was  = \AB_MCP_Sync_Post_Writer::current( $post );
		list( $wills, $back ) = self::person_back( $push );
		self::assertSame( array( 'post create' => 'trash where unchanged' ), $wills );
		$seam = \AB_MCP_Test_Seam::install( \AB_MCP_Sync_Post_Writer::class, 'naht_sync_post_trash', new \AB_MCP_Sync_Post_Trash_Calls(), array( array( 'method' => 'has_trash', 'kind' => 'return', 'value' => false ) ) );
		try {
			$said = \AB_MCP_Transfer::go_on( $back );
			$asked = array_column( $seam->calls, 'method' );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( array( 'has_trash' ), $asked, 'Asked right before, never laid.' );
		self::assertSame( 'publish', get_post_status( $post ), $said );
		self::assertSame( $was, \AB_MCP_Sync_Post_Writer::current( $post ), 'Unchanged.' );
		$step = self::back_step( $back, $post );
		self::assertArrayHasKey( 'rest', $step['result'] );
		self::assertStringContainsString( 'This site keeps no trash (EMPTY_TRASH_DAYS is 0)', $step['result']['message'] );
		self::assertStringContainsString( 'remove it by hand where it should go', $step['result']['message'] );
		self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_staging( \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $b )['state'] ?? null );
		self::assertSame( 'closed_findings', AB_MCP_Sync_Run::get( $back )['state'] );
	}

	/**
	 * T2-11, the right (GitHub Codex on free#184, P2). Prüft: the preview
	 * named the new page «trash where unchanged»; at the step the account
	 * of the way back has manage_options but not delete_post for this page
	 * (a rule of the site, through map_meta_cap): the page stays published
	 * and unchanged, a rest with why and the way, its pair residual, and no
	 * backup is taken for it.
	 * Sonst: wp_trash_post(), which asks no right, lays a page into the
	 * trash that this account may not delete.
	 */
	public function testWithoutTheRightToDeleteItThePageStaysPublishedAsARest(): void {
		self::pair();
		self::paired( self::staged() );
		$b    = self::on_b( self::args( 'page', 'ohne-recht', '<!-- wp:paragraph --><p>Bleibt.</p><!-- /wp:paragraph -->' ) );
		$push = self::done_piece( 'ohne-recht' );
		$page = (int) get_page_by_path( 'ohne-recht', OBJECT, 'page' )->ID;
		$was  = \AB_MCP_Sync_Post_Writer::current( $page );
		list( $wills, $back ) = self::person_back( $push );
		self::assertSame( array( 'post create' => 'trash where unchanged' ), $wills );
		$deny = static function ( $caps, $cap, $user_id, $args ) use ( $page ) {
			return 'delete_post' === $cap && isset( $args[0] ) && (int) $args[0] === $page ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		try {
			self::assertTrue( current_user_can( 'manage_options' ) );
			self::assertFalse( current_user_can( 'delete_post', $page ) );
			$said = \AB_MCP_Transfer::go_on( $back );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		wp_cache_flush();
		self::assertSame( 'publish', get_post_status( $page ), $said );
		self::assertSame( $was, \AB_MCP_Sync_Post_Writer::current( $page ), 'Unchanged.' );
		$step = self::back_step( $back, $page );
		self::assertArrayHasKey( 'rest', $step['result'] );
		self::assertStringContainsString( 'This account may not delete it (delete_post), so it is not laid into the trash.', $step['result']['message'] );
		self::assertStringContainsString( 'Ask an account that may delete it to lay it into the trash in wp-admin.', $step['result']['message'] );
		self::assertArrayNotHasKey( 'backup', $step['result'], 'No backup taken.' );
		self::assertArrayNotHasKey( 'kept', is_array( $step['parts'] ) ? $step['parts'] : array(), 'No backup noted in the journal of the step.' );
		self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_staging( \AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $b )['state'] ?? null );
		self::assertSame( 'closed_findings', AB_MCP_Sync_Run::get( $back )['state'] );
	}

	/* -------------------------------------------------------------- T2-12 */

	/**
	 * T2-12 (P4b, the core promise «takes nothing away that was changed since
	 * or that something hangs on»; Thomas' word «a»: the way back of every
	 * run). Prüft: a run of the AI makes five new posts and pages here; then
	 * (a) one is changed here, (b) a menu item names one, (c) one gets a
	 * comment, (d) a page is made under one, (e) one becomes the front page;
	 * after the Codex round on T2-P4: (f) a navigation menu of the block
	 * editor links to one in a submenu, (g) one becomes sticky, (h) a link in
	 * one is changed here to the address of the staging site with the same
	 * path (the canonical hash reads both addresses as one).
	 * The preview of the tool names each «trash where unchanged»; the way
	 * back leaves each published as it was, a rest with its reason and the
	 * way, its pair residual (what is only used, as (b), (d), (e) and (f), no
	 * rest: its step stays open), and what hangs on it in place: the change, the
	 * menu item, the comment, the page under it, the front page, the block
	 * menu, the sticky post, the changed link.
	 * Sonst: a change or a menu item of the person (a comment, a page under
	 * it, the front page, a link of a block menu, the sticky post, a changed
	 * link) vanishes from the public site with the trash.
	 */
	public function testANewPostChangedOrHeldByWhatHangsOnItStaysOutOfTheTrash(): void {
		global $wpdb;
		self::pair();
		self::paired( self::staged() );
		$names = array(
			'geaendert'      => 'post',
			'im-menue'       => 'page',
			'mit-kommentar'  => 'post',
			'mit-unterseite' => 'page',
			'startseite'     => 'page',
			'im-blockmenue'  => 'page',
			'angeheftet'     => 'post',
			'link-geaendert' => 'post',
		);
		$b = array();
		foreach ( $names as $name => $type ) {
			$link       = 'link-geaendert' === $name ? '<a href="' . AB_MCP_IT_Sites::url( 'b', '/ziel/' ) . '">Ziel</a> ' : '';
			$b[ $name ] = self::on_b( self::args( $type, $name, '<!-- wp:paragraph --><p>' . $link . 'Neu.</p><!-- /wp:paragraph -->' ) );
		}
		$push   = self::begun( self::planned( array_map( static fn( $n ) => 'post:' . $n, array_keys( $names ) ) )['args'] );
		$closed = self::finish( (int) $push['run_id'], 30 );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		$id = array();
		foreach ( $names as $name => $type ) {
			$id[ $name ] = (int) get_page_by_path( $name, OBJECT, $type )->ID;
		}
		// (a) changed here, (b) named by a menu item, (c) a comment, (d) a page under it, (e) the front page.
		$wpdb->update( $wpdb->posts, array( 'post_content' => '<!-- wp:paragraph --><p>Hier.</p><!-- /wp:paragraph -->' ), array( 'ID' => $id['geaendert'] ) );
		clean_post_cache( $id['geaendert'] );
		$item    = wp_update_nav_menu_item(
			wp_create_nav_menu( 'Haupt' ),
			0,
			array(
				'menu-item-object-id' => $id['im-menue'],
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
			)
		);
		$comment = wp_insert_comment(
			array(
				'comment_post_ID'  => $id['mit-kommentar'],
				'comment_content'  => 'Schoen.',
				'comment_approved' => 1,
			)
		);
		$child   = self::on_a( self::args( 'page', 'darunter', '<!-- wp:paragraph --><p>Kind.</p><!-- /wp:paragraph -->', array( 'post_parent' => $id['mit-unterseite'] ) ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $id['startseite'] );
		// (f) a link of a block menu in a submenu, (g) sticky, (h) the link to the address of the staging site.
		$nav = self::on_a( self::args( 'wp_navigation', 'blockmenue', '<!-- wp:navigation-submenu {"label":"Mehr","type":"custom","url":"#","kind":"custom"} --><!-- wp:navigation-link {"label":"Im Blockmenue","type":"page","id":' . $id['im-blockmenue'] . ',"url":"' . get_permalink( $id['im-blockmenue'] ) . '","kind":"post-type"} /--><!-- /wp:navigation-submenu -->' ) );
		stick_post( $id['angeheftet'] );
		$live = get_post( $id['link-geaendert'] )->post_content;
		self::assertStringContainsString( AB_MCP_IT_Sites::url( 'a', '/ziel/' ), $live, 'The run wrote the link with the address of this site.' );
		$wpdb->update( $wpdb->posts, array( 'post_content' => str_replace( AB_MCP_IT_Sites::url( 'a', '/ziel/' ), AB_MCP_IT_Sites::url( 'b', '/ziel/' ), $live ) ), array( 'ID' => $id['link-geaendert'] ) );
		clean_post_cache( $id['link-geaendert'] );
		self::assertIsInt( $item );
		self::assertIsInt( $comment );
		$plan = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $push['run_id'] ) );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$will = array_column( $plan['preview']['steps'], 'will', 'live_ref' );
		foreach ( $id as $name => $live ) {
			self::assertSame( 'trash where unchanged', $will[ (string) $live ] ?? null, "$name: the preview of the tool names the trash: " . json_encode( $will ) );
		}
		$back   = self::back( (int) $push['run_id'] );
		$result = array();
		foreach ( $back['steps'] as $step ) {
			if ( 'revert' === $step['op'] ) {
				$result[ (string) ( $step['result']['live_ref'] ?? '' ) ] = $step['result'];
			}
		}
		self::assertSame( 'closed_findings', $back['state'], (string) json_encode( $result ) );
		$why    = array(
			'geaendert'      => 'no longer hashes to the target of step',
			'im-menue'       => 'Menu items name it (' . $item . ')',
			'mit-kommentar'  => 'It has comments (' . $comment . ')',
			'mit-unterseite' => 'The posts ' . $child . ' hang under it',
			'im-blockmenue'  => 'Navigation menus of the block editor link to it (' . $nav . ')',
			'angeheftet'     => 'It is a sticky post of this site',
			'link-geaendert' => 'Its part row:draft no longer reads as its step wrote it',
		);
		$source = \AB_MCP_Sync_Anchor::active()['source_id'];
		wp_cache_flush();
		// The front page, and what a menu, a navigation or a page under it uses, is no rest: its way back stays open until that ends (L1-2, L1-3).
		$used = array_flip( array( 'startseite', 'im-menue', 'mit-unterseite', 'im-blockmenue' ) );
		$open = array_column( array_filter( $back['steps'], static fn( array $step ): bool => 'failed' === $step['state'] ), 'result' );
		$said = implode( "\n", array_column( $open, 'message' ) );
		self::assertSame( array( true, true, true, true ), array_column( $open, 'again' ), $said );
		self::assertStringContainsString( 'Not written: It is the home page or the posts page of this site (Settings → Reading)', $said );
		foreach ( array_keys( $used ) as $name ) {
			self::assertStringContainsString( 'startseite' === $name ? '' : 'Not written: ' . $why[ $name ], $said, $name );
			self::assertSame( array( 'publish', 'active' ), array( get_post_status( $id[ $name ] ), AB_MCP_Sync_Pairs::find_staging( $source, 'post', (string) $b[ $name ] )['state'] ?? null ), $name );
		}
		foreach ( array_diff_key( $id, $used ) as $name => $live ) {
			$said = (string) ( $result[ (string) $live ]['message'] ?? '' );
			self::assertSame( 'publish', get_post_status( $live ), "$name stays published: $said" );
			self::assertArrayHasKey( 'rest', $result[ (string) $live ] ?? array(), "$name: a rest. $said" );
			self::assertStringContainsString( $why[ $name ], $said, "$name: the reason." );
			self::assertStringContainsString( 'remove it by hand where it should go', $said, "$name: the way." );
			self::assertSame( 'residual', AB_MCP_Sync_Pairs::find_staging( $source, 'post', (string) $b[ $name ] )['state'] ?? null, "$name: its pair residual." );
		}
		self::assertStringContainsString( 'Hier.', get_post( $id['geaendert'] )->post_content, 'The change stays.' );
		self::assertSame( 'publish', get_post_status( $item ), 'The menu item stays.' );
		self::assertSame( 'approved', wp_get_comment_status( $comment ), 'The comment stays approved.' );
		self::assertSame( array( 'publish', $id['mit-unterseite'] ), array( get_post_status( $child ), (int) get_post( $child )->post_parent ), 'The page under it stays.' );
		self::assertSame( array( 'page', (string) $id['startseite'] ), array( get_option( 'show_on_front' ), (string) get_option( 'page_on_front' ) ), 'The front page stays.' );
		self::assertStringContainsString( '"id":' . $id['im-blockmenue'] . ',', get_post( $nav )->post_content, 'The block menu still links to it.' );
		self::assertTrue( is_sticky( $id['angeheftet'] ), 'It stays sticky.' );
		self::assertStringContainsString( AB_MCP_IT_Sites::url( 'b', '/ziel/' ), get_post( $id['link-geaendert'] )->post_content, 'The changed link stays.' );
	}

	/**
	 * L1. Prüft: WordPress shows other pages as home page and page of posts in
	 * this request than the settings name (a language plugin its
	 * translations): one a run made here, and one it published. The way back
	 * of the run leaves both published and stays open for them. Without the
	 * plugin the next one lays the first into the trash, and the second is a
	 * draft again.
	 * Sonst: the visitors of that language have no home page.
	 */
	public function testThePagesWordPressShowsAsHomePageAndPageOfPostsStayPublishedOnTheWayBack(): void {
		self::pair();
		$text  = '<!-- wp:paragraph --><p>Start.</p><!-- /wp:paragraph -->';
		$draft = self::args( 'page', 'war-entwurf', $text, array( 'post_status' => 'draft' ) );
		$was   = self::on_a( $draft );
		$there = self::on_b( $draft );
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $there, 'post_status' => 'publish' ) ) ) );
		self::on_b( self::args( 'page', 'neu', $text ) );
		$push = self::begun( self::planned( array( 'post:neu', 'post:war-entwurf' ) )['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $push['run_id'] )['state'] );
		$new = (int) get_page_by_path( 'neu', OBJECT, 'page' )->ID;
		self::assertSame( array( 'publish', 'publish' ), array( get_post_status( $new ), get_post_status( $was ) ), 'The case.' );
		$shown = array( 'page_on_front' => static fn(): int => $new, 'page_for_posts' => static fn(): int => $was );
		foreach ( $shown as $name => $page ) {
			add_filter( "option_$name", $page );
		}
		try {
			$back = self::back( (int) $push['run_id'] );
		} finally {
			foreach ( $shown as $name => $page ) {
				remove_filter( "option_$name", $page );
			}
		}
		wp_cache_flush();
		self::assertSame( array( 'publish', 'publish' ), array( get_post_status( $new ), get_post_status( $was ) ), (string) json_encode( $back['steps'] ) );
		$open = array_column( array_filter( $back['steps'], static fn( array $step ): bool => 'failed' === $step['state'] ), 'result' );
		self::assertSame( array( true, true ), array_column( $open, 'again' ) );
		foreach ( $open as $said ) {
			self::assertStringStartsWith( 'Not written: It is the home page or the posts page of this site (Settings → Reading)', $said['message'] );
		}
		self::back( (int) $push['run_id'] );
		wp_cache_flush();
		self::assertSame( array( 'trash', 'draft' ), array( get_post_status( $new ), get_post_status( $was ) ) );
	}

	/**
	 * L1. Prüft: a run makes a page with a template of the theme, then another
	 * theme without it is active, and the way back lays the page into the
	 * trash: there it still has its template.
	 * Sonst: the page comes back from the trash without it, though the theme
	 * from before is active again.
	 */
	public function testANewPageKeepsItsTemplateInTheTrashWhateverThemeIsActive(): void {
		self::pair();
		self::paired( self::staged() );
		self::on_b( self::args( 'page', 'mit-vorlage', '<!-- wp:paragraph --><p>Neu.</p><!-- /wp:paragraph -->', array( 'page_template' => 'page-no-title' ) ) );
		$push = self::done_piece( 'mit-vorlage' );
		$page = (int) get_page_by_path( 'mit-vorlage', OBJECT, 'page' )->ID;
		self::assertSame( 'page-no-title', get_post_meta( $page, '_wp_page_template', true ), 'The case.' );
		switch_theme( 'twentytwentyone' );
		self::assertArrayNotHasKey( 'page-no-title', wp_get_theme()->get_page_templates( null, 'page' ), 'The case.' );
		$back = self::back( $push );
		wp_cache_flush();
		self::assertSame( array( 'closed_reverted', 'trash', 'page-no-title' ), array( $back['state'], get_post_status( $page ), get_post_meta( $page, '_wp_page_template', true ) ) );
	}

	/**
	 * T2-12, N2 of Prüfstelle 2 (Free). Prüft: a run of the AI makes a new
	 * page and a new page under it here, both unchanged since; the way back
	 * of the run goes from its last step to its first, so the page under it
	 * is in the trash before the page above it is asked, and both end in the
	 * trash, the way back closed reverted.
	 * Sonst: the page under it, already in the trash, still holds the page
	 * above it, which stays published as a rest with the wrong reason that
	 * addresses would change.
	 */
	public function testANewPageAndANewPageUnderItBothUnchangedGoIntoTheTrash(): void {
		self::pair();
		self::paired( self::staged() );
		$top = self::on_b( self::args( 'page', 'oben', '<!-- wp:paragraph --><p>Oben.</p><!-- /wp:paragraph -->' ) );
		self::on_b( self::args( 'page', 'unten', '<!-- wp:paragraph --><p>Unten.</p><!-- /wp:paragraph -->', array( 'post_parent' => $top ) ) );
		$push   = self::begun( self::planned( array( 'post:oben', 'post:unten' ) )['args'] );
		$closed = self::finish( (int) $push['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		$above = (int) get_page_by_path( 'oben', OBJECT, 'page' )->ID;
		$under = (int) get_page_by_path( 'oben/unten', OBJECT, 'page' )->ID;
		self::assertSame( $above, (int) get_post( $under )->post_parent, 'The run made the one page under the other.' );
		$back   = self::back( (int) $push['run_id'] );
		$result = array();
		foreach ( $back['steps'] as $step ) {
			if ( 'revert' === $step['op'] ) {
				$result[ (string) ( $step['result']['live_ref'] ?? '' ) ] = $step['result'];
			}
		}
		wp_cache_flush();
		self::assertSame( array( 'trash', 'trash' ), array( get_post_status( $under ), get_post_status( $above ) ), (string) json_encode( $result ) );
		self::assertSame( 'closed_reverted', $back['state'], (string) json_encode( $result ) );
	}

	/* -------------------------------------------------------------- T2-5 */

	/**
	 * The post of T2-5, the sites paired: on both in the categories g and d,
	 * the term x gone here (its pair stays), a new category on the staging
	 * site; there the post then in the categories $staging with the contents
	 * $content. Its ids and those of the terms on A and on B.
	 */
	private static function bericht( array $staging, string $content = '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->' ): array {
		$a = array();
		$b = array();
		foreach ( array( 'g' => 'Gepaart', 'd' => 'Drei', 'x' => 'Weg' ) as $k => $name ) {
			$made = wp_insert_term( $name, 'category' );
			self::assertIsArray( $made );
			$a[ $k ] = (int) $made['term_id'];
			$b[ $k ] = (int) self::b( array( array( 'op' => 'insert_term', 'name' => $name, 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		}
		$args      = self::args( 'post', 'bericht', '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
		$a['post'] = self::on_a( $args );
		self::assertIsArray( wp_set_object_terms( $a['post'], array( $a['g'], $a['d'] ), 'category' ) );
		$b['post'] = self::on_b( $args );
		self::b( array( array( 'op' => 'set_terms', 'post' => $b['post'], 'terms' => array( $b['g'], $b['d'] ), 'taxonomy' => 'category' ) ) );
		self::paired( self::staged() );
		self::assertTrue( (bool) wp_delete_term( $a['x'], 'category' ), 'The term x is gone here, its pair stays.' );
		$b['neu'] = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Neu', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $b['post'], 'post_content' => $content ) ),
				array( 'op' => 'set_terms', 'post' => $b['post'], 'terms' => array_map( static fn( $k ) => $b[ $k ], $staging ), 'taxonomy' => 'category' ),
			)
		);
		return array( $a, $b );
	}

	/** The cases of T2-5: the categories of the post on the staging site (g paired, d paired, x paired and gone here, neu new). */
	public static function overwrites(): array {
		return array(
			'(a) a paired and a new one' => array( array( 'g', 'neu' ), 'neu', 11 ),
			'(b) only the new one'       => array( array( 'neu' ), 'neu', 11 ),
			'(c) one whose pair is gone' => array( array( 'g', 'x' ), 'x', 4 ),
		);
	}

	/**
	 * T2-5. Prüft: a post paired, on both sites in the categories g and d,
	 * changed on the staging site, its categories there (a) g and a new one,
	 * (b) only the new one, (c) g and x, whose pair is active but whose term
	 * is gone here (case 4): the run of the piece writes its text over, sets
	 * g, leaves the new one or x out and names it with its case and what the
	 * post keeps here (g and d); the categories of the post here are g and d
	 * (no default category), the number of x is never written, the post
	 * reads back as its target (closed without a deviation), and the step
	 * has its backup for the way back.
	 * Sonst: categories of the live site are lost, or every partial takeover
	 * ends as a deviation and is put back.
	 */
	#[DataProvider( 'overwrites' )]
	public function testAPostWrittenOverKeepsWhatThePieceLeavesOutAsThisSiteHasIt( array $staging, string $out, int $case ): void {
		self::pair();
		list( $a, $b ) = self::bericht( $staging );
		$step          = self::ran( 'bericht' );
		self::assertSame( (string) $a['post'], (string) $step['result']['live_ref'] );
		self::assertStringContainsString( 'Zwei', get_post( $a['post'] )->post_content );
		$kept = array( $a['g'], $a['d'] );
		sort( $kept );
		$now = array_map( 'intval', wp_get_post_categories( $a['post'] ) );
		sort( $now );
		self::assertSame( $kept, $now, 'g and d stay, no default category, x not written.' );
		self::assertSame( array( array( 'term:category', 'term', $b[ $out ], $case, $kept ) ), self::left( $step ) );
		self::assertNotNull( $step['parts']['backup'] ?? null, 'The backup for the way back.' );
	}

	/* -------------------------------------------------------------- T2-6 */

	/** The cases of T2-6: the post of T2-1 created, the post of T2-5 (a) written over. */
	public static function recorded(): array {
		return array(
			'(a) created, after T2-1'          => array( false ),
			'(b) written over, after T2-5 (a)' => array( true ),
		);
	}

	/**
	 * T2-6. Prüft: what the step of a piece left out stands alike in its
	 * result, in its journal beside the target (parts.object.left_out) and at
	 * the pair of the post (base_extra.left_out), the category with its place,
	 * target and case: (a) the post of T2-1 created, (b) the post of T2-5 (a)
	 * written over (g and d kept). A new report with nothing changed since
	 * gives the post neither «changed» nor a conflict (equal, action none)
	 * and names the list at its pair.
	 * Sonst: every piece taken over in part stands in the next report as a
	 * change again, or nobody knows later what is missing.
	 */
	#[DataProvider( 'recorded' )]
	public function testWhatThePieceLeftOutStandsInTheJournalAtThePairAndInTheNextReport( bool $over ): void {
		self::pair();
		if ( $over ) {
			$b    = self::bericht( array( 'g', 'neu' ) )[1];
			$step = self::ran( 'bericht' );
			$name = 'post:bericht';
			$term = $b['neu'];
		} else {
			self::paired( self::staged() );
			$b    = self::herbstfest();
			$step = self::ran( 'herbstfest', array( 'attachment:2026/10/herbst.jpg' ) );
			$name = 'post:herbstfest';
			$term = $b['term'];
		}
		$keyed = static function ( $list ) {
			foreach ( is_array( $list ) ? $list : array() as $n => $one ) {
				ksort( $one );
				$list[ $n ] = $one;
			}
			return $list;
		};
		$list  = $keyed( $step['result']['left_out'] ?? null );
		self::assertSame( array( array( 'term:category', 'term', $term, 11 ) ), array_map( static fn( $o ) => array( $o['at'], $o['space'], $o['id'], $o['case'] ), $list ), 'The step names the category.' );
		self::assertSame( $list, $keyed( $step['parts']['object']['left_out'] ?? null ), 'The journal names it beside the target.' );
		$pair = AB_MCP_Sync_Pairs::get( (int) $step['result']['pair_id'] );
		self::assertSame( 'active', $pair['state'] );
		self::assertSame( $list, $keyed( $pair['base_extra']['left_out'] ?? null ), 'The pair holds it in base_extra.' );
		$entry = self::entry( self::report( self::staged() )['all'], $name );
		self::assertSame( array( 'equal', 'none' ), array( $entry['result'], $entry['action'] ), (string) json_encode( $entry ) );
		self::assertSame( $list, $keyed( $entry['pair']['left_out'] ?? null ), 'The next report names the list at the pair.' );
	}

	/* -------------------------------------------------------------- T2-8 */

	/**
	 * T2-8 (a). Prüft: the paired post of T2-5 (a) with a new image in its
	 * contents; the run ends after the step of the image, before that of the
	 * post (their order read from the plan): the run is open, not
	 * interrupted; the abort of a person (AB_MCP_Transfer::abort()) closes it
	 * as aborted; the post is untouched and its pair as before the run (the
	 * hash of its snapshot, no list in base_extra); the image stays on this
	 * site and the view of the run names it (its step with created and
	 * live_ref) and the step of the post in its rest.
	 * Sonst: the pair claims a takeover that never was.
	 */
	public function testAnAbortAfterTheImageLeavesThePairOfThePostWithoutAList(): void {
		self::pair();
		$image   = self::upload_b( 'see.jpg', 'image/jpeg', self::jpeg( 800, 600, array( 40, 90, 160 ) ), array( 'post_title' => 'See' ), 'Der See' );
		$url     = AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/';
		$content = '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:image {"id":' . $image . ',"sizeSlug":"full"} -->' . "\n" . '<figure class="wp-block-image size-full"><img src="' . $url . 'see.jpg" alt="Der See" class="wp-image-' . $image . '"/></figure>' . "\n" . '<!-- /wp:image -->';
		$a       = self::bericht( array( 'g', 'neu' ), $content )[0];
		$source  = \AB_MCP_Sync_Anchor::active()['source_id'];
		$pair    = AB_MCP_Sync_Pairs::find_live( $source, 'post', (string) $a['post'] );
		self::assertIsArray( $pair, 'The post is paired.' );
		$hash   = AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) );
		$run_id = (int) self::piece( 'bericht', array( 'attachment:2026/10/see.jpg' ) )['run_id'];
		$seq    = array();
		foreach ( AB_MCP_Sync_Run::get( $run_id )['plan']['objects'] as $item ) {
			$seq[ $item['kind'] . ' ' . $item['op'] ] = (int) $item['seq'];
		}
		self::assertLessThan( $seq['post update'] ?? 0, $seq['attachment create'] ?? PHP_INT_MAX, 'The image goes before the post: ' . json_encode( $seq ) );
		$states = array();
		for ( $i = 0; $i < 6 && 'done' !== ( $states[ $seq['attachment create'] ] ?? null ); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			$states = array_column( self::run_status( $run_id )['steps'], 'state', 'seq' );
		}
		self::assertSame( array( 'done', 'planned' ), array( $states[ $seq['attachment create'] ] ?? null, $states[ $seq['post update'] ] ?? null ), (string) json_encode( $states ) );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'], 'Open, not interrupted.' );
		$done = \AB_MCP_Transfer::abort( $run_id );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		$run = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'closed_aborted', $run['state'] );
		self::assertStringContainsString( 'Eins', get_post( $a['post'] )->post_content, 'The post is untouched.' );
		self::assertSame( $hash, AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ), 'Its pair is as before the run.' );
		self::assertArrayNotHasKey( 'left_out', (array) AB_MCP_Sync_Pairs::get( (int) $pair['id'] )['base_extra'] );
		$here = self::attachment_a( '2026/10/see.jpg' );
		$view = \AB_MCP_Transfer::run_view( $run );
		$made = array_values( array_filter( $view['shown']['steps'], static fn( $s ) => $seq['attachment create'] === (int) $s['seq'] ) )[0];
		self::assertSame( array( true, (string) $here ), array( $made['result']['created'] ?? null, (string) ( $made['result']['live_ref'] ?? '' ) ), 'The view names the image made.' );
		self::assertSame( array( 'post', 'update', (string) $a['post'] ), array_values( array_intersect_key( array_column( $view['rest'], 'object', 'seq' )[ $seq['post update'] ] ?? array(), array_flip( array( 'kind', 'op', 'live_ref' ) ) ) ), 'The step of the post is in the rest.' );
	}

	/* -------------------------------------------------------------- T2-4 */

	/**
	 * T2-4 (a). Prüft: the post of T2-1 (its new image in its contents and
	 * as featured image) planned as a piece without the package of media of
	 * its image: the plan of one piece is refused already, naming the image
	 * with its number and its file, and the way (the media exported and
	 * taken over); no run, nothing written.
	 * Sonst: the plan says «goes», and only the check of the run closes it,
	 * or a dead image is on the public page.
	 */
	public function testAPieceWhoseImageInItsContentsHasNoFileIsLockedInThePlan(): void {
		self::pair();
		self::paired( self::staged() );
		self::herbstfest();
		$planned = self::planned( array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg' ) );
		$planned['args']['packages'] = array_slice( $planned['args']['packages'], 0, 1 );
		$image   = (int) self::entry( $planned['report']['all'], 'attachment:2026/10/herbst.jpg' )['n'];
		\AB_MCP_IT_Edition::pro();
		$plan    = AB_MCP_Sync_Push::plan( $planned['args'], (int) self::entry( $planned['report']['all'], 'post:herbstfest' )['n'] );
		self::assertInstanceOf( \WP_Error::class, $plan, 'Planned although its image has no file: ' . json_encode( $plan ) );
		self::assertSame( 'ab_mcp_sync_push_piece', $plan->get_error_code(), $plan->get_error_message() );
		self::assertMatchesRegularExpression( '/Entry ' . $image . ' \(attachment attachment\): The packages of media of this run hold no file 2026\/10\/herbst[^ ]*\.jpg of the attachment /', $plan->get_error_message() );
		self::assertStringContainsString( 'wp_site_export with purpose=media', $plan->get_error_message() );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run.' );
		self::assertNull( get_page_by_path( 'herbstfest', OBJECT, 'post' ), 'Nothing written.' );
		self::assertArrayNotHasKey( '2026/10/herbst.jpg', self::uploads_of( 'a' ) );
	}

	/** The cases of T2-4 (b): whether the post is paired and has a featured image here (else it is new). */
	public static function featured(): array {
		return array(
			'(b) written over, its featured image here stays' => array( true ),
			'(b) new, without a featured image'               => array( false ),
		);
	}

	/**
	 * T2-4 (b). Prüft: a post whose new image is only its featured image,
	 * planned as a piece with the image but without its package of media:
	 * the image falls out of the run (no attachment, no file here), the post
	 * goes (its text written, closed without a deviation); written over, it
	 * keeps the featured image it has here, new, it has none; its step names
	 * the featured image as left out, with the image and its file, why and
	 * the way, and what this site keeps there.
	 * Sonst: a post waits for its featured image, or this site loses its
	 * featured image.
	 */
	#[DataProvider( 'featured' )]
	public function testAnImageOnlyAsFeaturedImageWithoutItsFileIsLeftOutAndThePostGoes( bool $paired ): void {
		self::pair();
		$args = self::args( 'post', 'titelbild', '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
		$here = '';
		if ( $paired ) {
			$bytes = self::jpeg( 300, 200, array( 20, 90, 160 ) );
			$here  = (string) self::upload_a( 'alt.jpg', 'image/jpeg', $bytes );
			$post  = self::on_b( $args + array( 'meta_input' => array( '_thumbnail_id' => self::upload_b( 'alt.jpg', 'image/jpeg', $bytes ) ) ) );
			self::on_a( $args + array( 'meta_input' => array( '_thumbnail_id' => (int) $here ) ) );
			self::paired( self::staged() );
		} else {
			self::paired( self::staged() );
			$post = self::on_b( $args );
		}
		$image = self::upload_b( 'neu.jpg', 'image/jpeg', self::jpeg( 400, 300, array( 160, 40, 90 ) ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $post, 'post_content' => '<!-- wp:paragraph --><p>Zwei</p><!-- /wp:paragraph -->', 'meta_input' => array( '_thumbnail_id' => $image ) ) ) ) );
		$step = self::ran( 'titelbild', array( 'attachment:2026/10/neu.jpg' ), false );
		$live = (int) $step['result']['live_ref'];
		self::assertStringContainsString( 'Zwei', get_post( $live )->post_content );
		self::assertSame( $here, (string) get_post_meta( $live, '_thumbnail_id', true ), 'The featured image of this site stays; a new post has none.' );
		self::assertArrayNotHasKey( '2026/10/neu.jpg', self::uploads_of( 'a' ), 'The image fell out of the run.' );
		self::assertSame( array( array( 'meta:_thumbnail_id', 'post', $image, 'file', '' === $here ? array() : array( $here ) ) ), self::left( $step ) );
		$left = $step['result']['left_out'][0];
		self::assertSame( 'attachment 2026/10/neu.jpg', $left['name'] ?? null );
		self::assertStringContainsString( 'The packages of media of this run hold no file 2026/10/neu', $left['why'] ?? '' );
		self::assertStringContainsString( 'wp_site_export with purpose=media', $left['why'] ?? '' );
	}

	/** The run of the piece post:$name (with the entries $with, and their package of media unless $media is false) planned in the mode and run to its close: the write step of the post. */
	private static function ran( string $name, array $with = array(), bool $media = true ): array {
		$run    = self::piece( $name, $with, $media );
		$closed = self::finish( (int) $run['run_id'], 20 );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) . self::check_message( $status ) );
		foreach ( self::writes( $status ) as $step ) {
			if ( isset( $step['result']['live_ref'] ) && 'post' === get_post_type( (int) $step['result']['live_ref'] ) ) {
				return $step;
			}
		}
		self::fail( 'No step wrote the post: ' . json_encode( $status ) );
	}

	/** What a step names as left out: place, space, number of the staging site, case, what this site keeps there. */
	private static function left( array $step ): array {
		return array_map( static fn( $o ) => array( $o['at'], $o['space'], $o['id'], $o['case'], $o['kept'] ), $step['result']['left_out'] ?? array() );
	}

	/* -------------------------------------------------------------- T2-9 */

	/** The cases of T2-9: the target whose pair is set anew, and whether between the check and the step (else before the check). */
	public static function rebound(): array {
		return array(
			'the parent page, before the check'               => array( 'parent', false ),
			'the parent page, between the check and the step' => array( 'parent', true ),
			'a category, before the check'                    => array( 'category', false ),
			'a category, between the check and the step'      => array( 'category', true ),
		);
	}

	/**
	 * T2-9 (K6). Prüft: a new page under a paired parent page, or a new
	 * post in a paired category, planned as a piece; after the plan the
	 * pair of the parent page or of the category is discarded and set anew
	 * to another object of this site (the seam of the test), before the
	 * check or between the check and the step: nothing is written (no page
	 * or post of that name here), the check closes the run or the step
	 * fails, and its message names the target (its type and slug) and the
	 * place, with the way.
	 * Sonst: the page hangs under another parent page, or the post sits in
	 * another category, than the page named.
	 */
	#[DataProvider( 'rebound' )]
	public function testATargetWhosePairIsSetAnewAfterThePlanStopsThePieceBeforeAnythingIsWritten( string $target, bool $between ): void {
		self::pair();
		if ( 'parent' === $target ) {
			$args  = self::args( 'page', 'eltern', '' );
			$named = self::on_b( $args );
			self::on_a( $args );
			$other = self::on_a( self::args( 'page', 'andere', '' ) );
			$piece = array( 'kind', 'page', 'post', 'The target page eltern this piece names at post_parent is no longer bound' );
		} else {
			$named = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Gepaart', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
			self::assertIsArray( wp_insert_term( 'Gepaart', 'category' ) );
			$made = wp_insert_term( 'Andere', 'category' );
			self::assertIsArray( $made );
			$other = (int) $made['term_id'];
			$piece = array( 'meldung', 'post', 'term', 'The target category gepaart this piece names at term:category is no longer bound' );
		}
		self::paired( self::staged() );
		$new = self::on_b( self::args( $piece[1], $piece[0], '', 'parent' === $target ? array( 'post_parent' => $named ) : array() ) );
		if ( 'category' === $target ) {
			self::b( array( array( 'op' => 'set_terms', 'post' => $new, 'terms' => array( $named ), 'taxonomy' => 'category' ) ) );
		}
		$planned = self::planned( array( 'post:' . $piece[0] ) );
		\AB_MCP_IT_Edition::pro();
		$plan    = AB_MCP_Sync_Push::plan( $planned['args'], (int) self::entry( $planned['report']['all'], 'post:' . $piece[0] )['n'] );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() . ' ' . json_encode( $plan->get_error_data() ) : '' );
		$run = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'begin' ) )->invoke( null, $plan );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		if ( $between ) {
			$checked = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => (int) $run['run_id'] ) );
			self::assertIsArray( $checked );
			self::assertSame( 'open', $checked['state'], 'The check passed: ' . json_encode( $checked ) );
		}
		// The seam of the test: the pair discarded, its object of the staging site paired with another one here.
		$source = \AB_MCP_Sync_Anchor::active()['source_id'];
		$pair   = AB_MCP_Sync_Pairs::find_staging( $source, $piece[2], (string) $named );
		self::assertIsArray( $pair );
		self::assertTrue( AB_MCP_Sync_Pairs::discard( (int) $pair['id'], AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
		$anew = AB_MCP_Sync_Pairs::create( array( 'live_ref' => (string) $other ) + array_intersect_key( $pair, array_flip( array( 'source_id', 'kind', 'staging_ref', 'canon', 'base_live', 'base_staging', 'base_origin' ) ) ) );
		self::assertIsArray( $anew, is_wp_error( $anew ) ? $anew->get_error_message() : '' );
		$closed = self::finish( (int) $run['run_id'], 20 );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertNull( get_page_by_path( $piece[0], OBJECT, $piece[1] ), 'Nothing written: ' . json_encode( $status ) );
		if ( $between ) {
			$step = self::writes( $status )[0];
			self::assertSame( 'failed', $step['state'], (string) json_encode( $step ) );
			$said = (string) $step['result']['message'];
		} else {
			self::assertSame( 'closed_aborted', $closed['state'], (string) json_encode( $closed ) );
			$said = self::check_message( $status );
		}
		self::assertStringContainsString( $piece[3], $said );
		self::assertStringContainsString( 'wp_site_diff', $said );
	}

	/**
	 * T2-9 (K6, the round of Codex on P2). Prüft: a new post whose contents
	 * name a paired image of this site, planned as a piece; after the plan
	 * that image is deleted here (its pair stays active): the check closes
	 * the run, nothing is written (no post of that name here), and its
	 * message names the image (its file) and the place, with the way.
	 * Sonst: the post goes and shows a dead image on the live site.
	 */
	public function testAnImageOfTheContentsDeletedHereAfterThePlanStopsThePieceBeforeAnythingIsWritten(): void {
		self::pair();
		$bytes = self::jpeg( 300, 200, array( 20, 90, 160 ) );
		$here  = self::upload_a( 'bild.jpg', 'image/jpeg', $bytes );
		$image = self::upload_b( 'bild.jpg', 'image/jpeg', $bytes );
		self::paired( self::staged() );
		$url = AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/';
		self::on_b( self::args( 'post', 'bildtext', '<!-- wp:image {"id":' . $image . '} -->' . "\n" . '<figure class="wp-block-image"><img src="' . $url . 'bild.jpg" alt="" class="wp-image-' . $image . '"/></figure>' . "\n" . '<!-- /wp:image -->' ) );
		$planned = self::planned( array( 'post:bildtext' ) );
		\AB_MCP_IT_Edition::pro();
		$plan    = AB_MCP_Sync_Push::plan( $planned['args'], (int) self::entry( $planned['report']['all'], 'post:bildtext' )['n'] );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() . ' ' . json_encode( $plan->get_error_data() ) : '' );
		$run = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'begin' ) )->invoke( null, $plan );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		// The seam of the test: the image of this site deleted after the plan.
		self::assertInstanceOf( \WP_Post::class, wp_delete_attachment( $here, true ) );
		$closed = self::finish( (int) $run['run_id'], 20 );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertNull( get_page_by_path( 'bildtext', OBJECT, 'post' ), 'Nothing written: ' . json_encode( $status ) );
		self::assertSame( 'closed_aborted', $closed['state'], (string) json_encode( $closed ) );
		$said = str_replace( '\/', '/', self::check_message( $status ) );
		self::assertStringContainsString( 'The target attachment 2026/10/bild.jpg this piece names at post_content', $said );
		self::assertStringContainsString( 'is gone on this site since the plan', $said );
		self::assertStringContainsString( 'wp_site_diff', $said );
	}

	/* -------------------------------------------------------------- T2-3 */

	/**
	 * T2-3 (a) to (c). Prüft: a page whose parent page is new, a page whose
	 * contents name a new page by number, and a page with a block that names
	 * a new synced pattern by number (a type this plugin does not write) are
	 * each locked: in the report and in the plan of one piece alike, the
	 * message names the kind and identifier of the target and the way, and
	 * nothing is written.
	 * Sonst: the page hangs on the live site under no parent or the wrong
	 * one, or a block shows another object of that number.
	 */
	public function testAPieceWhoseTargetCannotComeAlongIsLockedWithItsNameAndTheWay(): void {
		self::pair();
		self::paired( self::staged() );
		$parent  = self::on_b( self::args( 'page', 'eltern', '' ) );
		$linked  = self::on_b( self::args( 'page', 'ziel', '' ) );
		$pattern = self::on_b( self::args( 'wp_block', 'muster', '<!-- wp:paragraph --><p>Muster</p><!-- /wp:paragraph -->' ) );
		self::on_b( self::args( 'page', 'kind', '', array( 'post_parent' => $parent ) ) );
		self::on_b( self::args( 'page', 'liste', '<!-- wp:page-list {"parentPageID":' . $linked . '} /-->' ) );
		self::on_b( self::args( 'page', 'mit-muster', '<!-- wp:block {"ref":' . $pattern . '} /-->' ) );
		$planned = self::planned( array( 'post:kind', 'post:liste', 'post:mit-muster' ) );
		$cases   = array(
			'post:kind'       => array( 'page eltern', 0, 'post_parent' ),
			'post:liste'      => array( 'page ziel', 0, 'post_content' ),
			'post:mit-muster' => array( 'wp_block muster', 11, 'post_content' ),
		);
		foreach ( $cases as $name => list( $target, $case, $at ) ) {
			$entry = self::entry( $planned['report']['all'], $name );
			self::assertSame( 'locked', $entry['single']['verdict'] ?? null, $name . ': ' . json_encode( $entry ) );
			$held = $entry['single']['held'][0];
			self::assertSame( array( $target, $case, 'locked' ), array( $held['name'], $held['case'], $held['verdict'] ), $name );
			self::assertStringStartsWith( $at, $held['at'], $name );
			$args           = $planned['args'];
			$args['select'] = array( (int) $entry['n'] );
			\AB_MCP_IT_Edition::pro();
			$locked         = self::nothing( AB_MCP_Sync_Push::plan( $args, (int) $entry['n'] ) );
			$reason         = $locked[ (int) $entry['n'] ]['reason'];
			self::assertStringContainsString( $target . ', named at ' . $held['at'], $reason, $name );
			self::assertStringContainsString( 'wp_site_diff', $reason, $name . ': the way.' );
		}
		foreach ( array( 'kind', 'liste', 'mit-muster' ) as $slug ) {
			self::assertNull( get_page_by_path( $slug, OBJECT, 'page' ), $slug . ': nothing written.' );
		}
	}

	/**
	 * T2-3 (d). Prüft: a post paired and changed on both sides, whose only
	 * wait is a new category (which the mode would leave out), waits as a
	 * conflict: the report keeps the action before the waiting (choose), the
	 * plan of one piece locks it as changed on both sides with the way, and
	 * the post of this site keeps its title.
	 * Sonst: a change on the live site is written over without a choice.
	 */
	public function testAPostChangedOnBothSidesWaitsAsAConflictAlthoughItsWaitIsLeftOut(): void {
		self::pair();
		$args = self::args( 'post', 'bericht', '<!-- wp:paragraph --><p>Eins</p><!-- /wp:paragraph -->' );
		$on_b = self::on_b( $args );
		$on_a = self::on_a( $args );
		self::paired( self::staged() );
		$term = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Neu', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $on_b, 'post_title' => 'Bericht B' ) ),
				array( 'op' => 'set_terms', 'post' => $on_b, 'terms' => array( $term ), 'taxonomy' => 'category' ),
			)
		);
		self::assertSame( $on_a, wp_update_post( wp_slash( array( 'ID' => $on_a, 'post_title' => 'Bericht A' ) ) ) );
		$planned = self::planned( array( 'post:bericht' ) );
		$entry   = self::entry( $planned['report']['all'], 'post:bericht' );
		self::assertSame( array( 'waits', 'waits', 'choose' ), array( $entry['action'], $entry['single']['verdict'] ?? null, $entry['single']['action'] ?? null ), (string) json_encode( $entry ) );
		self::assertSame( array( 'term:category' ), array_column( $entry['single']['out'], 'at' ), 'Its only wait the mode would leave out.' );
		\AB_MCP_IT_Edition::pro();
		$locked = self::nothing( AB_MCP_Sync_Push::plan( $planned['args'], (int) $entry['n'] ) );
		self::assertStringContainsString( 'changed on both sides', $locked[ (int) $entry['n'] ]['reason'] );
		self::assertStringContainsString( 'wp_site_diff', $locked[ (int) $entry['n'] ]['reason'] );
		self::assertSame( 'Bericht A', get_post( $on_a )->post_title );
	}

	/* ----------------------------------------------------- the piece whole */

	/**
	 * Prüft: a post whose two images in its contents name one file goes as a
	 * piece in the report, with both images; the plan locks both after the
	 * verdict of the piece (attachment:shared_path), so the plan of one
	 * piece is refused whole, naming each image with its number and that
	 * reason, and the way; the plan without the mode stays as before (the
	 * post planned, both images locked).
	 * Sonst: the post is written without its images, and its contents name
	 * other objects or dead images on this site.
	 */
	public function testAPieceWhoseImagesAreLockedAfterItsVerdictIsRefusedWhole(): void {
		self::pair();
		self::paired( self::staged() );
		$eins = self::upload_b( 'eins.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 5, 5, 5 ) ), array(), null );
		$zwei = self::upload_b( 'zwei.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 6, 6, 6 ) ), array(), null );
		// The second names the file of the first as its thumb: one path.
		self::b( array( array( 'op' => 'update_meta', 'post' => $zwei, 'key' => '_wp_attachment_metadata', 'value' => array( 'file' => '2026/10/zwei.jpg', 'width' => 120, 'height' => 90, 'thumb' => 'eins.jpg', 'sizes' => array() ) ) ) );
		$image = static fn( int $id, string $file ): string => '<!-- wp:image {"id":' . $id . '} -->' . "\n" . '<figure class="wp-block-image"><img src="' . AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/' . $file . '" alt="" class="wp-image-' . $id . '"/></figure>' . "\n" . '<!-- /wp:image -->';
		self::on_b( self::args( 'post', 'doppelbild', $image( $eins, 'eins.jpg' ) . "\n\n" . $image( $zwei, 'zwei.jpg' ) ) );
		$planned = self::planned( array( 'post:doppelbild', 'attachment:2026/10/eins.jpg', 'attachment:2026/10/zwei.jpg' ) );
		$post    = self::entry( $planned['report']['all'], 'post:doppelbild' );
		self::assertSame( 'goes', $post['single']['verdict'] ?? null, (string) json_encode( $post ) );
		self::assertEqualsCanonicalizing( array( (string) $eins, (string) $zwei ), array_column( $post['single']['with'], 'ref' ) );
		$images = array();
		foreach ( array( 'eins', 'zwei' ) as $name ) {
			$images[] = (int) self::entry( $planned['report']['all'], 'attachment:2026/10/' . $name . '.jpg' )['n'];
		}
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $planned['args'], (int) $post['n'] );
		self::assertInstanceOf( \WP_Error::class, $plan, 'The post without its images: ' . json_encode( $plan ) );
		self::assertSame( 'ab_mcp_sync_push_piece', $plan->get_error_code(), $plan->get_error_message() );
		foreach ( $images as $n ) {
			self::assertMatchesRegularExpression( '/Entry ' . $n . ' \(attachment attachment\): [^()]*\(attachment:shared_path\)/', $plan->get_error_message() );
		}
		self::assertStringNotContainsString( 'Entry ' . $post['n'] . ' ', $plan->get_error_message(), 'The post itself is not locked.' );
		self::assertStringContainsString( 'wp_site_diff', $plan->get_error_message() );
		// Without the mode, as before: the post planned, both images locked.
		$before = AB_MCP_Sync_Push::plan( $planned['args'] );
		self::assertIsArray( $before, is_wp_error( $before ) ? $before->get_error_message() : '' );
		self::assertSame( array( 'post' ), array_column( $before['objects'], 'kind' ) );
		self::assertEqualsCanonicalizing( $images, array_column( $before['locked'], 'n' ) );
	}

	/**
	 * Prüft: a new page that waits for its parent page (new on both sides,
	 * case 7) with a new image in its contents that hangs under it: the plan
	 * of one piece of the page and its image is refused whole, naming the
	 * page with its number and why it waits, and the way; the image is not
	 * planned alone.
	 * Sonst: the image is written alone, and its reference to the page the
	 * plan left out is in neither list of its step.
	 */
	public function testAPieceThatWaitsIsRefusedWholeAndItsImageIsNotPlannedAlone(): void {
		self::pair();
		self::paired( self::staged() );
		$twin_b = self::on_b( self::args( 'page', 'eltern-zwilling', 'B' ) );
		self::on_a( self::args( 'page', 'eltern-zwilling', 'A' ) );
		$bild   = self::upload_b( 'kindbild.jpg', 'image/jpeg', self::jpeg( 120, 90, array( 7, 7, 7 ) ), array(), null );
		$page = self::on_b( self::args( 'page', 'kind-seite', '<!-- wp:image {"id":' . $bild . '} -->' . "\n" . '<figure class="wp-block-image"><img src="' . AB_MCP_IT_Sites::url( 'b' ) . '/' . self::UPLOADS . '/2026/10/kindbild.jpg" alt="" class="wp-image-' . $bild . '"/></figure>' . "\n" . '<!-- /wp:image -->', array( 'post_parent' => $twin_b ) ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $bild, 'post_parent' => $page ) ) ) );
		$planned = self::planned( array( 'post:kind-seite', 'attachment:2026/10/kindbild.jpg' ) );
		$entry   = self::entry( $planned['report']['all'], 'post:kind-seite' );
		self::assertSame( array( 'waits', 'create' ), array( $entry['single']['verdict'] ?? null, $entry['single']['action'] ?? null ), (string) json_encode( $entry ) );
		self::assertSame( array( array( 'kind' => 'attachment', 'name' => 'attachment 2026/10/kindbild.jpg', 'ref' => (string) $bild, 'subtype' => 'attachment' ) ), $entry['single']['with'] );
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $planned['args'], (int) $entry['n'] );
		self::assertInstanceOf( \WP_Error::class, $plan, 'The image alone: ' . json_encode( $plan ) );
		self::assertSame( 'ab_mcp_sync_push_piece', $plan->get_error_code(), $plan->get_error_message() );
		self::assertStringContainsString( 'Entry ' . $entry['n'] . ' (post page): This piece does not go on its own.', $plan->get_error_message() );
		self::assertStringContainsString( 'pair them first (wp_site_pairs)', $plan->get_error_message() );
		self::assertNull( get_page_by_path( 'kind-seite', OBJECT, 'page' ), 'Nothing written.' );
	}

	/* -------------------------------------------------------------- T2-7 */

	/**
	 * T2-7. Prüft: without the mode a plan judges as before: case 7 locked in
	 * the same words; case 11 (a new category, no writer of the term) holds
	 * the post back in a report made in a process of its own in which nothing
	 * loaded the engine before (its image not: it has a writer), and the plan
	 * locks the post with that reason, its image after it; case 12 (the pair
	 * of the parent the rest of a takeover taken back) holds the page back
	 * with its way, and the plan locks it.
	 * Sonst: runs of an assistant and of Pro leave references out silently,
	 * or the check of the run aborts where the plan said «goes».
	 */
	public function testWithoutTheModeAPlanLocksAsBeforeAndCasesElevenAndTwelveAreHeldBackInTheReport(): void {
		self::pair();
		$rest_args = self::args( 'page', 'rest', '' );
		$rest_b    = self::on_b( $rest_args );
		self::on_a( $rest_args );
		self::paired( self::staged() );
		$source = \AB_MCP_Sync_Anchor::active()['source_id'];
		$pair   = AB_MCP_Sync_Pairs::find_staging( $source, 'post', (string) $rest_b );
		self::assertIsArray( $pair, 'The page rest is paired.' );
		self::assertIsArray( AB_MCP_Sync_Pairs::set_state( (int) $pair['id'], 'residual', AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) ) );
		$b      = self::herbstfest();
		$twin_b = self::on_b( self::args( 'page', 'zwilling', 'B' ) );
		self::on_a( self::args( 'page', 'zwilling', 'A' ) );
		self::on_b( self::args( 'page', 'unter-zwilling', '', array( 'post_parent' => $twin_b ) ) );
		self::on_b( self::args( 'page', 'unter-rest', '', array( 'post_parent' => $rest_b ) ) );
		$report = AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'report', 'packages' => self::staged(), 'as' => 'r' ) ) )['r'];
		self::assertFalse( $report['engine_before'], 'Nothing loaded the engine before the report.' );
		// Case 11: the post waits for its category alone.
		$post = self::entry( $report['all'], 'post:herbstfest' );
		self::assertSame( 'waits', $post['action'], (string) json_encode( $post ) );
		$eleven = array_values( array_filter( $post['waits_for'], static fn( $w ) => false !== strpos( $w['why'], 'no writer of this site' ) ) );
		self::assertSame( array( array( 'term', $b['term'], 'term:category' ) ), array_map( static fn( $w ) => array( $w['space'], $w['id'], $w['at'] ), $eleven ), 'Its image has a writer: case 11 for the category alone.' );
		$why11 = 'Its target, the term ' . $b['term'] . ' of the staging site, is created in the same run, but no writer of this site writes its kind (term category): create it on this site by hand and pair it (wp_site_pairs), then make a new report (wp_site_diff).';
		self::assertSame( $why11, $eleven[0]['why'] );
		// Case 12 and case 7.
		$under_rest = self::entry( $report['all'], 'post:unter-rest' );
		$why12      = 'Its target, the post ' . $rest_b . ' of the staging site, has a pair that is the rest of a takeover taken back (pair ' . $pair['id'] . '): remove the object on this site by hand where it should go, discard the pair on the page AlphaBridge → Staging, then make a new report (wp_site_diff).';
		self::assertSame( array( 'waits', $why12 ), array( $under_rest['action'], $under_rest['waits_for'][0]['why'] ?? null ), (string) json_encode( $under_rest ) );
		$under_twin = self::entry( $report['all'], 'post:unter-zwilling' );
		$why7       = 'Its target, the post ' . $twin_b . ' of the staging site, has no pair yet but an object of its identity on this site: pair them first (wp_site_pairs).';
		self::assertSame( array( 'waits', $why7 ), array( $under_twin['action'], $under_twin['waits_for'][0]['why'] ?? null ) );
		// The plan without the mode, here: each locked with the words of the report.
		\AB_MCP_IT_Edition::pro();
		$locked = self::nothing( AB_MCP_Sync_Push::plan( self::plan_args( $report, array( 'post:herbstfest', 'attachment:2026/10/herbst.jpg', 'post:unter-rest', 'post:unter-zwilling' ) ) ) );
		self::assertStringStartsWith( 'Waits in the report: ' . $why11, $locked[ (int) $post['n'] ]['reason'] );
		self::assertSame( 'Waits in the report: It needs the post ' . $b['post'] . ' of the staging site, which is created in the same run but is held back itself (locked, or waiting for another).', $locked[ (int) self::entry( $report['all'], 'attachment:2026/10/herbst.jpg' )['n'] ]['reason'] );
		self::assertSame( 'Waits in the report: ' . $why12, $locked[ (int) $under_rest['n'] ]['reason'] );
		self::assertSame( 'Waits in the report: ' . $why7, $locked[ (int) $under_twin['n'] ]['reason'] );
	}

	/**
	 * T2-7, the argument. Prüft: wp_site_push takes no mode of one piece:
	 * state(), preview() and call() refuse single_item in the arguments, and
	 * the tool refuses it at the preview and at the confirmed call with the
	 * token of a preview without it; no run begins.
	 * Sonst: an assistant plans and runs a piece with the references the
	 * mode leaves out, which only a person may.
	 */
	public function testTheToolTakesNoModeOfOnePieceAsAnArgument(): void {
		self::pair();
		self::paired( self::staged() );
		self::on_b( self::args( 'page', 'einfach', '' ) );
		$planned = self::planned( array( 'post:einfach' ) );
		$mode    = array( 'single_item' => (int) self::entry( $planned['report']['all'], 'post:einfach' )['n'] );
		\AB_MCP_IT_Edition::pro();
		foreach ( array( 'state', 'preview', 'call' ) as $fn ) {
			$got = AB_MCP_Sync_Push::$fn( $planned['args'] + $mode );
			self::assertInstanceOf( \WP_Error::class, $got, $fn . ': ' . json_encode( $got ) );
			self::assertSame( 'ab_mcp_sync_push_selection', $got->get_error_code(), $fn );
			self::assertStringContainsString( 'single_item', $got->get_error_message(), $fn );
		}
		self::assertInstanceOf( \WP_Error::class, self::gated( 'wp_site_push', $planned['args'] + $mode ), 'The preview through the tool.' );
		$preview = self::gated( 'wp_site_push', $planned['args'] );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertInstanceOf( \WP_Error::class, self::gated( 'wp_site_push', $planned['args'] + $mode + array( 'confirm_token' => $preview['confirm_token'] ) ), 'The confirmed call through the tool.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run began.' );
		self::assertNull( get_page_by_path( 'einfach', OBJECT, 'page' ) );
	}
}
