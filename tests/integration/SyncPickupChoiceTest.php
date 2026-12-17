<?php
/**
 * P2a of «Paaren» (the plan with the choice before the click): a page, post
 * or image on both sites that differs, its pair unclear after fetching, is
 * planned with the choice of the staging version for the piece itself
 * (AB_MCP_Sync_Push::plan_for_person() with choice), shows what a takeover
 * writes on live (effect) and the state of its form, and is begun with it
 * (begin_for_person() with choice: the pair confirmed with the staging
 * version counting, then the run of one piece). Every case goes through
 * AB_MCP_Sync_Pickup::begin() and go_on() with the fetcher of the
 * integration sites, the entrance of the person and AB_MCP_Transfer.
 *
 * PA-4: a post published here with featured image and category, a draft
 * without both on staging: the plan with the choice names all three, the
 * run takes the draft over, the pair is active with real bases; a new image
 * and category of staging come as new (H6); refused, with nothing written
 * and the pair byte for byte unclear: a category changed here after the
 * page was loaded, another language here since the report (H8), the post
 * here laid into the trash before a second fetching (H9).
 * PA-5: (i) an image of the contents without its file, and an image whose
 * own file does not come (H7): no plan, a click writes nothing; (ii) a
 * featured image without its file stays out and says so; (iii) an abort
 * after the begin leaves the pair active with the mark of the choice, and
 * the click goes again without a second alignment; (iv) Take back puts
 * contents and pair back as before the step, and the plan stands again.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Staging_Gate;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Writers;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once __DIR__ . '/support/class-sync-pickup-test-fetcher.php';

/** A writer of terms for the plan only (as in SyncPickupContentsTest): the category goes with the post. */
final class SyncPickupChoiceTestTermWriter {
}

final class SyncPickupChoiceTest extends TestCase {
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

	/** A whole fetching. */
	private static function fetch(): void {
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks  = 0;
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 80 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/** Fetching step by step until the stage media, then $between, then on to the end. */
	private static function fetch_with( callable $between ): void {
		self::step_by_step();
		$fetcher = new SyncPickupTestFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		$clicks  = 0;
		while ( is_string( $said ) && ! in_array( AB_MCP_Sync_Pickup::state()['stage'] ?? null, array( 'media', 'done' ), true ) && $clicks < 80 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertSame( 'media', AB_MCP_Sync_Pickup::state()['stage'] ?? null );
		$between();
		while ( is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ) && $clicks < 120 ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			++$clicks;
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
		AB_MCP_Sync_Pickup::$clock = null;
	}

	/** The report the page reads. */
	private static function report_id(): string {
		$report = AB_MCP_Transfer::view()['entrance']['report'] ?? null;
		self::assertIsArray( $report );
		return (string) $report['report_id'];
	}

	/** Every entry of the report the page reads. */
	private static function entries(): array {
		$all    = array();
		$cursor = null;
		do {
			$args = array( 'report_id' => self::report_id() ) + ( null === $cursor ? array() : array( 'cursor' => $cursor ) );
			$page = AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Report::call( $args ) );
			self::assertIsArray( $page, is_wp_error( $page ) ? $page->get_error_message() : '' );
			$all    = array_merge( $all, $page['entries'] );
			$cursor = $page['cursor'];
		} while ( null !== $cursor );
		return $all;
	}

	/** The entry of the object $kind with the slug or file $key on either side. */
	private static function entry_of( string $kind, string $key ): array {
		foreach ( self::entries() as $entry ) {
			foreach ( array( 'staging', 'live' ) as $side ) {
				$identity = $entry[ $side ]['identity'] ?? array();
				if ( $kind === $entry['kind'] && ( in_array( $key, array( $identity['post_name'] ?? null, $identity['slug'] ?? null ), true ) || ( isset( $identity['file'] ) && false !== strpos( (string) $identity['file'], $key ) ) ) ) {
					return $entry;
				}
			}
		}
		self::fail( "No entry $kind:$key" );
	}

	/** The pair of the live object $kind $ref, as stored. */
	private static function pair_of( string $kind, int $ref ): array {
		$pair = AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], $kind, (string) $ref );
		self::assertIsArray( $pair, "A pair of $kind $ref." );
		$row = AB_MCP_Sync_Pairs::get( (int) $pair['id'] );
		self::assertIsArray( $row );
		return $row;
	}

	/** The plan with the choice of the staging version for entry $n. */
	private static function plan( int $n ) {
		$report = self::report_id();
		return AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::plan_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ) ) );
	}

	/** The click on the form of entry $n with the choice of the staging version. */
	private static function click( int $n, string $form ) {
		$report = self::report_id();
		return AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Push::begin_for_person( array( 'report_id' => $report, 'entry' => $n, 'choice' => 'staging' ), $form, true ) );
	}

	/** The plan of entry $n, which must be there. */
	private static function planned( int $n ): array {
		$plan = self::plan( $n );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_code() . ': ' . $plan->get_error_message() : '' );
		self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) ( $plan['form'] ?? '' ) );
		self::assertIsArray( $plan['effect'] ?? null );
		return $plan;
	}

	/** The run begun by the click and taken to its end; the sentence of the end. */
	private static function taken( int $n, string $form ): string {
		$begun = self::click( $n, $form );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_code() . ': ' . $begun->get_error_message() : '' );
		$done = AB_MCP_Transfer::go_on( (int) $begun['run_id'] );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), $done );
		return $done;
	}

	/** The effect of the piece itself (its entry). */
	private static function effect_of( array $plan, int $n ): array {
		foreach ( $plan['effect']['objects'] ?? array() as $one ) {
			if ( $n === (int) $one['n'] ) {
				return $one;
			}
		}
		self::fail( 'No effect for entry ' . $n . ': ' . wp_json_encode( $plan['effect'] ) );
	}

	/** The published post bericht here with featured image and category, on staging another text. Ids. */
	private static function bericht( array $over_b, string $text_b = 'Der Bericht, neu.' ): array {
		$bytes = self::jpeg( 640, 480, array( 30, 140, 90 ) );
		$image = array( self::upload_a( 'wiese.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Wiese' ) ), self::upload_b( 'wiese.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Wiese' ) ) );
		$term  = wp_insert_term( 'Anlaesse', 'category' );
		self::assertIsArray( $term );
		$b    = self::b( array( array( 'op' => 'insert_term', 'name' => 'Anlaesse', 'taxonomy' => 'category', 'as' => 't' ) ) );
		$post = wp_insert_post( wp_slash( self::args( 'post', 'bericht', '<!-- wp:paragraph --><p>Der Bericht.</p><!-- /wp:paragraph -->', array( 'meta_input' => array( '_thumbnail_id' => $image[0] ) ) ) ), true );
		self::assertIsInt( $post );
		wp_set_object_terms( $post, array( (int) $term['term_id'] ), 'category' );
		$post_b = self::on_b( self::args( 'post', 'bericht', '<!-- wp:paragraph --><p>' . $text_b . '</p><!-- /wp:paragraph -->', $over_b ) );
		return array(
			'image' => $image,
			'term'  => array( (int) $term['term_id'], (int) $b['t'] ),
			'post'  => array( $post, $post_b ),
		);
	}

	/* -------------------------------------------------------------- PA-4 */

	/**
	 * PA-4, case 1. Prüft: after fetching, the post published here with
	 * featured image and category, a draft without both on staging, is a
	 * plan with the choice: effect names status, featured image and
	 * category; a category changed here after loading, or another language
	 * here since the report, refuses the click with nothing written and the
	 * pair byte for byte unclear; the click takes the draft over and the
	 * pair is active with real bases. Sonst (red at the head of P1): the
	 * entrance knows no choice and refuses the plan.
	 */
	public function testTheChoiceOfTheStagingVersionShowsWhatChangesAndTakesTheDraftOver(): void {
		self::pair();
		$ids = self::bericht( array( 'post_status' => 'draft' ) );
		AB_MCP_Transfer::load();
		self::fetch();
		$entry = self::entry_of( 'post', 'bericht' );
		self::assertSame( array( 'choose', 'unclear' ), array( $entry['single']['action'] ?? null, $entry['result'] ), (string) wp_json_encode( $entry ) );
		$n    = (int) $entry['n'];
		$pair = self::pair_of( 'post', $ids['post'][0] );
		self::assertSame( 'unclear', $pair['state'] );

		$plan   = self::planned( $n );
		$effect = self::effect_of( $plan, $n );
		self::assertSame( array( 'live' => 'publish', 'staging' => 'draft' ), $effect['columns']['post_status'] ?? null, (string) wp_json_encode( $effect ) );
		self::assertSame( 'removed', $effect['featured']['change'] ?? null, (string) wp_json_encode( $effect ) );
		self::assertContains( 'Anlaesse', $effect['terms']['removed'] ?? array(), (string) wp_json_encode( $effect ) );

		// A category changed here after the page was loaded.
		$extra = wp_insert_term( 'Extra', 'category' );
		self::assertIsArray( $extra );
		wp_set_object_terms( $ids['post'][0], array( (int) $extra['term_id'] ), 'category', true );
		$refused = self::click( $n, (string) $plan['form'] );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertSame( $pair, self::pair_of( 'post', $ids['post'][0] ), 'The pair byte for byte.' );
		self::assertSame( 'publish', self::row_a( $ids['post'][0] )['post_status'] );
		wp_remove_object_terms( $ids['post'][0], array( (int) $extra['term_id'] ), 'category' );

		// Another language here since the report (H8).
		register_taxonomy( 'language', array( 'post', 'page', 'attachment' ), array( 'public' => false ) );
		$fr = wp_insert_term( 'Français', 'language', array( 'slug' => 'fr' ) );
		self::assertIsArray( $fr );
		wp_set_object_terms( $ids['post'][0], array( (int) $fr['term_id'] ), 'language' );
		$refused = self::plan( $n );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertStringContainsString( 'Fetch the state from staging', $refused->get_error_message() );
		$refused = self::click( $n, (string) $plan['form'] );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertSame( $pair, self::pair_of( 'post', $ids['post'][0] ), 'The pair byte for byte.' );
		wp_delete_object_term_relationships( $ids['post'][0], 'language' );
		unregister_taxonomy( 'language' );

		// The click.
		$plan = self::planned( $n );
		self::taken( $n, (string) $plan['form'] );
		self::assertSame( 'draft', self::row_a( $ids['post'][0] )['post_status'] );
		self::assertSame( array(), self::meta_a( $ids['post'][0], '_thumbnail_id' ), 'No featured image, as on staging.' );
		self::assertNotContains( (int) $ids['term'][0], wp_get_object_terms( $ids['post'][0], 'category', array( 'fields' => 'ids', 'update_term_meta_cache' => false ) ) );
		$pair = self::pair_of( 'post', $ids['post'][0] );
		self::assertSame( 'active', $pair['state'] );
		self::assertNotSame( AB_MCP_Sync_Push::STAGING_COUNTS, $pair['base_staging'], 'Real bases after the run.' );
	}

	/**
	 * PA-4, case 2 and H9. Prüft: a new featured image and a new category of
	 * staging come as new in effect (H6) and the plan is not refused; the run
	 * takes the post over with its new image; the post here laid into the
	 * trash before a second fetching has no plan with the choice, the pair
	 * stays byte for byte unclear. Sonst: the new image reads as removed, or
	 * the trashed post is written over.
	 */
	public function testANewImageAndCategoryComeAsNewAndATrashedPostHasNoPlan(): void {
		self::pair();
		$bytes = self::jpeg( 320, 240, array( 200, 40, 40 ) );
		$image = self::upload_b( 'neu.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Neu' ) );
		$cat   = self::b( array( array( 'op' => 'insert_term', 'name' => 'Neues', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		$ids   = self::bericht( array( 'meta_input' => array( '_thumbnail_id' => $image ) ) );
		self::b( array( array( 'op' => 'set_terms', 'post' => $ids['post'][1], 'terms' => array( (int) $cat ), 'taxonomy' => 'category' ) ) );
		AB_MCP_Transfer::load();

		// With a writer of terms (the plan only): image and category new.
		$writers = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		try {
			self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SyncPickupChoiceTestTermWriter::class ) );
			self::fetch();
			$n      = (int) self::entry_of( 'post', 'bericht' )['n'];
			$plan   = self::planned( $n );
			$effect = self::effect_of( $plan, $n );
			self::assertSame( array( 'new', 'neu.jpg' ), array( $effect['featured']['change'] ?? null, basename( (string) ( $effect['featured']['file'] ?? '' ) ) ), (string) wp_json_encode( $effect ) );
			self::assertContains( 'Neues', $effect['terms']['added'] ?? array(), (string) wp_json_encode( $effect ) );
		} finally {
			$writers->setValue( null, $kept );
		}

		// The post here in the trash before a second fetching (H9).
		$pair = self::pair_of( 'post', $ids['post'][0] );
		self::assertSame( 'unclear', $pair['state'] );
		wp_update_post( array( 'ID' => $ids['post'][0], 'post_status' => 'trash' ) );
		self::fetch();
		$refused = self::plan( (int) self::entry_of( 'post', 'bericht' )['n'] );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertSame( $pair, self::pair_of( 'post', $ids['post'][0] ), 'The pair byte for byte.' );
		self::assertSame( 'trash', self::row_a( $ids['post'][0] )['post_status'] );
		wp_update_post( array( 'ID' => $ids['post'][0], 'post_status' => 'publish' ) );

		// Without the writer of terms: the post with its new image.
		self::fetch();
		$n    = (int) self::entry_of( 'post', 'bericht' )['n'];
		$plan = self::planned( $n );
		self::taken( $n, (string) $plan['form'] );
		$thumb = self::meta_a( $ids['post'][0], '_thumbnail_id' );
		self::assertCount( 1, $thumb );
		self::assertNotSame( (string) $ids['image'][0], $thumb[0], 'The new image of staging.' );
		self::assertSame( 'image/jpeg', get_post_mime_type( (int) $thumb[0] ) );
		self::assertSame( 'active', self::pair_of( 'post', $ids['post'][0] )['state'] );
	}

	/* -------------------------------------------------------------- PA-5 */

	/**
	 * PA-5 (i) and (ii). Prüft: an image in the contents whose file does not
	 * come gives no plan and a click with an older state writes nothing, the
	 * pair byte for byte unclear; the same for an image that is the piece
	 * itself (H7); a featured image without its file stays out, effect says
	 * so, and the run takes the post over without it. Sonst: the alignment
	 * before the file is known to be missing, or the run fails on it.
	 */
	public function testAnImageWithoutItsFileGivesNoPlanAndAFeaturedImageStaysOut(): void {
		self::pair();
		$bytes   = self::jpeg( 200, 200, array( 90, 90, 200 ) );
		$inline  = self::upload_b( 'inhalt.jpg', 'image/jpeg', $bytes, array( 'post_title' => 'Inhalt' ) );
		$cover   = self::upload_b( 'titel.jpg', 'image/jpeg', self::jpeg( 210, 200, array( 10, 200, 10 ) ), array( 'post_title' => 'Umschlag' ) );
		$photo   = array( self::upload_a( 'foto.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 1, 2, 3 ) ), array( 'post_title' => 'Foto' ) ), self::upload_b( 'foto.jpg', 'image/jpeg', self::jpeg( 100, 100, array( 200, 2, 3 ) ), array( 'post_title' => 'Foto' ) ) );
		$gallery = wp_insert_post( wp_slash( self::args( 'page', 'galerie', 'Bilder folgen.' ) ), true );
		$cover_a = wp_insert_post( wp_slash( self::args( 'page', 'titel', 'Der Titel.' ) ), true );
		self::assertIsInt( $gallery );
		self::assertIsInt( $cover_a );
		$url = AB_MCP_IT_Sites::url( 'b' ) . '/wp-content/uploads/2026/10/inhalt.jpg';
		self::on_b( self::args( 'page', 'galerie', '<!-- wp:image {"id":' . $inline . '} --><figure class="wp-block-image"><img src="' . $url . '" class="wp-image-' . $inline . '"/></figure><!-- /wp:image -->' ) );
		self::on_b( self::args( 'page', 'titel', 'Der Titel, neu.', array( 'meta_input' => array( '_thumbnail_id' => $cover ) ) ) );
		AB_MCP_Transfer::load();
		self::fetch_with(
			static function () {
				// After the objects came: the files change on staging, so none comes.
				$files = array();
				foreach ( array( 'inhalt.jpg', 'titel.jpg', 'foto.jpg' ) as $name ) {
					$files[] = array( 'op' => 'put_file', 'path' => '2026/10/' . $name, 'bytes' => base64_encode( 'anders' ) );
				}
				self::b( $files );
			}
		);

		// (i) The image in the contents.
		$n    = (int) self::entry_of( 'post', 'galerie' )['n'];
		$pair = self::pair_of( 'post', $gallery );
		$plan = self::plan( $n );
		self::assertInstanceOf( \WP_Error::class, $plan, (string) wp_json_encode( $plan ) );
		self::assertStringContainsString( 'inhalt', $plan->get_error_message() );
		$refused = self::click( $n, str_repeat( 'a', 64 ) );
		self::assertInstanceOf( \WP_Error::class, $refused );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertSame( $pair, self::pair_of( 'post', $gallery ), 'The pair byte for byte.' );
		self::assertSame( 'Bilder folgen.', self::row_a( $gallery )['post_content'] );

		// (i) The image as the piece itself (H7).
		$n    = (int) self::entry_of( 'attachment', 'foto.jpg' )['n'];
		$pair = self::pair_of( 'attachment', $photo[0] );
		self::assertSame( 'unclear', $pair['state'] );
		$plan = self::plan( $n );
		self::assertInstanceOf( \WP_Error::class, $plan, (string) wp_json_encode( $plan ) );
		self::assertStringContainsString( 'foto', $plan->get_error_message() );
		self::assertSame( $pair, self::pair_of( 'attachment', $photo[0] ), 'The pair byte for byte.' );

		// (ii) The featured image without its file.
		$n      = (int) self::entry_of( 'post', 'titel' )['n'];
		$plan   = self::planned( $n );
		$out    = (string) wp_json_encode( $plan['effect']['out'] ?? array() );
		self::assertStringContainsString( 'titel', $out, (string) wp_json_encode( $plan['effect'] ) );
		self::taken( $n, (string) $plan['form'] );
		self::assertSame( 'Der Titel, neu.', self::row_a( $cover_a )['post_content'] );
		self::assertSame( array(), self::meta_a( $cover_a, '_thumbnail_id' ), 'The featured image stays out.' );
	}

	/**
	 * PA-5 (iii) and (iv). Prüft: an abort after the click before the first
	 * write leaves the contents, and the pair active with the canon of now
	 * and the mark of the choice (H4); the plan is there again and the second
	 * click runs to the end without a second alignment; Take back puts the
	 * contents and the pair back as before the step, and the plan stands
	 * again. Sonst: the abort loses the choice, or Take back leaves no way
	 * to the click.
	 */
	public function testAnAbortAndTakeBackKeepTheChoiceAndTheClickGoesAgain(): void {
		self::pair();
		$page = wp_insert_post( wp_slash( self::args( 'page', 'kontakt', 'Schreiben Sie uns.' ) ), true );
		self::assertIsInt( $page );
		self::on_b( self::args( 'page', 'kontakt', 'Rufen Sie uns an.' ) );
		AB_MCP_Transfer::load();
		self::fetch();
		$n    = (int) self::entry_of( 'post', 'kontakt' )['n'];
		$plan = self::planned( $n );

		// (iii) Abort after the click, before the first write.
		$begun = self::click( $n, (string) $plan['form'] );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertIsString( AB_MCP_Transfer::abort( (int) $begun['run_id'] ) );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );
		$pair = self::pair_of( 'post', $page );
		self::assertSame( array( 'active', \AB_MCP_Sync_Canon::VERSION, AB_MCP_Sync_Push::STAGING_COUNTS ), array( $pair['state'], $pair['canon'], $pair['base_staging'] ), (string) wp_json_encode( $pair ) );
		$plan  = self::planned( $n );
		$begun = self::click( $n, (string) $plan['form'] );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertSame( $pair, self::pair_of( 'post', $page ), 'No second alignment.' );
		$done = AB_MCP_Transfer::go_on( (int) $begun['run_id'] );
		self::assertIsString( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertSame( 'Rufen Sie uns an.', self::row_a( $page )['post_content'] );

		// (iv) Take back.
		$run_id = (int) $begun['run_id'];
		$view   = AB_MCP_Transfer::view( array( 'run' => $run_id ) );
		$back   = null;
		foreach ( $view['run']['pairs'] ?? array() as $one ) {
			$back = $one;
		}
		self::assertIsArray( $back, (string) wp_json_encode( $view['run'] ?? null ) );
		$said = AB_MCP_Transfer::take_back( $run_id, (int) $back['seq'], (string) $back['plan_state'], true );
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		self::assertSame( 'Schreiben Sie uns.', self::row_a( $page )['post_content'] );
		$after = self::pair_of( 'post', $page );
		unset( $after['updated'], $pair['updated'] );
		self::assertSame( $pair, $after, 'The pair as before the step.' );
		self::planned( $n );
	}
}
