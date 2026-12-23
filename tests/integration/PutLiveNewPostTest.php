<?php
/**
 * A new post or page of «Put this state live» is made as a draft and
 * published as its last step, once all of it is there («klick-neu-erst-
 * fertig»), on two WordPress sites: site B is the staging site, site A, this
 * process, the production site; a person in wp-admin of A. The click itself
 * is PutLiveTest's, whose helpers these cases use (put()).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Run;
use AB_MCP_Transfer;
use AB_MCP_Transfer_Held;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';

final class PutLiveNewPostTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** @var array[] The filters of a case, taken away after it: name, callback, priority. */
	private $hooks = array();

	/** @var array[] Every status a post of A got: slug, status, and what stood at it then (stands()). */
	private $seen = array();

	protected function setUp(): void {
		$this->media_set_up();
		$this->seen = array();
		$this->hook(
			'transition_post_status',
			function ( $new, $old, $post ): void {
				if ( $new !== $old && in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
					$this->seen[] = array( $post->post_title, $new, self::stands( (int) $post->ID ) );
				}
			}
		);
	}

	protected function tearDown(): void {
		foreach ( $this->hooks as list( $name, $callback, $priority ) ) {
			remove_filter( $name, $callback, $priority );
		}
		$this->hooks = array();
		AB_MCP_Sync_Pickup::cancel();
		$this->media_tear_down();
	}

	private function hook( string $name, callable $callback, int $priority = 10 ): void {
		add_filter( $name, $callback, $priority, 9 );
		$this->hooks[] = array( $name, $callback, $priority );
	}

	/** A helper of PutLiveTest, by its name. */
	private static function put( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** What stands at a post of A now: its category and tag, whether it has a featured image, its fields farbe and form. */
	private static function stands( int $id ): array {
		return array(
			implode( ',', wp_list_pluck( wp_get_object_terms( $id, array( 'category', 'post_tag' ), array( 'orderby' => 'taxonomy' ) ), 'slug' ) ),
			(int) get_post_thumbnail_id( $id ) > 0,
			get_post_meta( $id, 'farbe', true ) . get_post_meta( $id, 'form', true ),
		);
	}

	/** The statuses the post $title of A got, with what stood at it: every one but the last a draft. */
	private function seen( string $title ): array {
		return array_values( array_map( static fn( array $one ): array => array_slice( $one, 1 ), array_filter( $this->seen, static fn( array $one ): bool => $title === $one[0] ) ) );
	}

	/**
	 * New posts on staging after a first fetching, each with a new featured
	 * image, a category and a tag both sites have and the fields farbe and
	 * form (the name of the tag is the slug of another tag); then the click
	 * asked: the ids on B, and the print of its question.
	 *
	 * @return array{0:array<string,int>,1:string}
	 */
	private static function posts( array $names, array $over = array() ): array {
		self::pair();
		$steps = array();
		foreach ( array( 'rezepte' => array( 'Rezepte', 'category' ), 'musik' => array( "Rock'n'Roll", 'post_tag' ), 'rocknroll' => array( 'Tanz', 'post_tag' ) ) as $slug => list( $name, $taxonomy ) ) {
			self::assertIsArray( wp_insert_term( wp_slash( $name ), $taxonomy, array( 'slug' => $slug ) ) );
			$steps[] = array( 'op' => 'insert_term', 'name' => $name, 'taxonomy' => $taxonomy, 'args' => array( 'slug' => $slug ), 'as' => $slug );
		}
		$terms = array_map( 'intval', self::b( $steps ) );
		AB_MCP_Transfer::load();
		self::put( 'fetch' );
		$b = array();
		foreach ( $names as $i => $name ) {
			$image      = self::upload_b( $name . '-bild.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20 * $i, 90, 200 ) ) );
			$b[ $name ] = self::on_b( self::args( 'post', $name, 'Inhalt.', $over + array( 'post_category' => array( $terms['rezepte'] ), 'tags_input' => array( $terms['musik'] ), 'meta_input' => array( '_thumbnail_id' => $image, 'farbe' => 'rot', 'form' => 'rund' ) ) ) );
		}
		$click = self::put( 'asked' );
		return array( $b, (string) $click['print'] );
	}

	/** The post of A with this name, its row anew: its status, and what stands at it. */
	private static function here( string $name ): array {
		$id = self::put( 'post_a', $name );
		clean_post_cache( $id );
		return array( get_post_status( $id ), self::stands( $id ) );
	}

	private const WHOLE = array( 'rezepte,musik', true, 'rotrund' );

	/**
	 * Prüft, with a new post of yesterday: it is a draft until its category,
	 * image and fields stand, which no other request changes meanwhile (the
	 * takeover lock has its number), then published once, with its date and
	 * address; the click says so and its run is done; «Undo» lays it into
	 * the trash and says the live site is as before.
	 * Sonst: red at ef403c32, public with «Uncategorized» and no field; or
	 * «Undo» leaves it public, where its journal keeps the row as a draft.
	 */
	public function testOnlyAWholePostIsPublishedAndUndoLaysItIntoTheTrash(): void {
		list( , $print ) = self::posts( array( 'neu1' ) );
		$held = null;
		$this->hook(
			'added_post_meta',
			static function ( $mid, $id, $key ) use ( &$held ): void {
				$held = 'farbe' === $key ? array( $id => 'post' ) === ( \AB_MCP_Sync_Guard::record()['posts'] ?? null ) : $held;
			}
		);
		$said = self::put( 'put_live', $print );
		self::assertTrue( $held, 'The takeover lock covers it.' );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
		$seen = $this->seen( 'Neu1' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $seen, 0 ) );
		self::assertSame( self::WHOLE, $seen[1][1], 'All of it is there as it is published.' );
		$id = self::put( 'post_a', 'neu1' );
		self::assertSame( array( 'publish', self::WHOLE ), self::here( 'neu1' ) );
		self::assertSame( array( 'neu1', self::DATE, self::DATE, 'Inhalt.' ), array( get_post( $id )->post_name, get_post( $id )->post_date, get_post( $id )->post_date_gmt, get_post( $id )->post_content ) );
		foreach ( self::put( 'click_runs', (string) self::put( 'click_now' )['id'] ) as $run ) {
			self::assertSame( 'closed_done', AB_MCP_Sync_Run::get( $run )['state'] );
		}
		self::put( 'undo_all', $print );
		clean_post_cache( $id );
		self::assertSame( 'trash', get_post_status( $id ) );
		self::assertStringNotContainsString( 'could not be fully undone', self::put( 'card' ) );
	}

	/**
	 * Prüft, with two new posts and a plugin of the live site that writes
	 * another value into a field of the first as it is saved: the first is
	 * never public, a draft stays; it does not count as live, «Takeover» says
	 * so with the sentence of what stays, and the second goes live; «Undo»
	 * takes the second back and says that one is left.
	 * Sonst: red at ef403c32, the first is public without its fields and the
	 * click stops.
	 */
	public function testAPluginThatWritesAFieldLeavesADraftAndTheRestGoesLive(): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->hook(
			'save_post_post',
			static function ( $id, $post ): void {
				if ( 'Neu1' === $post->post_title ) {
					update_post_meta( $id, 'farbe', 'blau' );
				}
			}
		);
		$said  = self::put( 'put_live', $print );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'done', false ), array( $click['phase'], $click['stop'] ) );
		self::assertArrayHasKey( 'post|' . $b['neu1'], $click['refused'] );
		self::assertArrayNotHasKey( 'post|' . $b['neu1'], $click['took'] );
		self::assertArrayHasKey( 'post|' . $b['neu2'], $click['took'] );
		$text = self::put( 'text', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( '1 was not taken over: ' . AB_MCP_Transfer_Held::text(), $text );
		$second = self::put( 'post_a', 'neu2' );
		self::put( 'undo_all', $print );
		clean_post_cache( $second );
		self::assertSame( array( 'draft', 'trash' ), array( self::here( 'neu1' )[0], get_post_status( $second ) ) );
		self::assertStringContainsString( 'could not be fully undone', self::put( 'card' ) );
	}

	/**
	 * Prüft, a new post scheduled for next month: a draft until all of it
	 * stands, then scheduled once for its time, never public; «Undo» lays it
	 * into the trash.
	 * Sonst: published at once (wp_publish_post()), or scheduled unfinished.
	 */
	public function testAScheduledPostIsScheduledOnceAllOfItIsThere(): void {
		$at = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
		list( , $print ) = self::posts( array( 'neu1' ), array( 'post_status' => 'future', 'post_date' => $at, 'post_date_gmt' => $at ) );
		self::put( 'put_live', $print );
		$seen = $this->seen( 'Neu1' );
		self::assertSame( array( 'draft', 'future' ), array_column( $seen, 0 ) );
		self::assertSame( self::WHOLE, $seen[1][1] );
		$id = self::put( 'post_a', 'neu1' );
		self::assertSame( $at, get_post( $id )->post_date_gmt );
		self::assertSame( strtotime( $at . ' UTC' ), wp_next_scheduled( 'publish_future_post', array( $id ) ) );
		self::put( 'undo_all', $print );
		clean_post_cache( $id );
		self::assertSame( 'trash', get_post_status( $id ) );
	}

	/**
	 * Prüft, another post of the live site takes the address while the draft
	 * is written (past WordPress, which keeps it for the draft): the new post stays a draft, is not published under «…-2»,
	 * and the next one goes live.
	 * Sonst: public under an address nobody chose.
	 */
	public function testAnAddressTakenMeanwhileLeavesADraft(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$taken = 0;
		$this->hook(
			'added_post_meta',
			static function ( $mid, $id, $key ) use ( &$taken ): void {
				if ( 'form' === $key && 0 === $taken && 'Neu1' === get_post( $id )->post_title ) {
					$taken = -1;
					$taken = (int) wp_insert_post( self::args( 'post', 'hand', 'Von Hand.' ) );
					// WordPress itself gives nobody the address the draft holds: a writer past it does.
					$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => 'neu1' ), array( 'ID' => $taken ) );
				}
			}
		);
		$said = self::put( 'put_live', $print );
		self::assertGreaterThan( 0, $taken );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}

	/**
	 * Prüft, a new post without a category on the copy, which WordPress puts
	 * into the default category of the live site: as a whole it is not the
	 * one of the copy, found before it is published, so it stays a draft and
	 * the next one goes live.
	 * Sonst: public in a category nobody chose, and out of reach of «Undo».
	 */
	public function testTheDraftThatIsNotTheOneOfTheCopyAsAWholeIsNotPublished(): void {
		self::pair();
		AB_MCP_Transfer::load();
		self::put( 'fetch' );
		$b = self::on_b( self::args( 'post', 'neu1', 'Ohne.' ) );
		self::on_b( self::args( 'post', 'neu2', 'Mit.' ) );
		self::b( array( array( 'op' => 'set_terms', 'post' => $b, 'terms' => array(), 'taxonomy' => 'category' ) ) );
		$said = self::put( 'put_live', (string) self::put( 'asked' )['print'] );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}

	/**
	 * Prüft, the database refuses the last write, the one that publishes: a
	 * draft with all of it stays, nothing counts as live, and the click
	 * stops, as at every error of the database.
	 * Sonst: the click goes on over a database that refuses, or counts it.
	 */
	public function testThePublishingTheDatabaseRefusesLeavesADraftAndStops(): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		global $wpdb;
		$this->hook(
			'query',
			static fn( $sql ) => 0 === strpos( (string) $sql, "UPDATE `{$wpdb->posts}`" ) && false !== strpos( (string) $sql, "`post_status` = 'publish'" ) ? 'UPDATE `keine_tabelle` SET a = 1' : $sql
		);
		$shown = $wpdb->suppress_errors( true );
		$said  = self::put( 'put_live', $print );
		$wpdb->suppress_errors( $shown );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'draft', self::WHOLE ), self::here( 'neu1' ) );
		self::assertSame( array(), self::put( 'published' ) );
		self::assertNotSame( self::LIVE, end( $said ) );
		self::assertTrue( $click['stop'], (string) wp_json_encode( $click ) );
		self::assertArrayNotHasKey( 'post|' . $b['neu1'], $click['took'] );
		self::assertSame( array(), $this->seen( 'Neu2' ), 'The next one is not begun.' );
	}

	/**
	 * Prüft, a request that ends while a part of the new post is written
	 * (its row, a field, its image, its category): only a draft is there, and
	 * no later step of the click publishes it.
	 * Sonst: the post stays public without the rest.
	 */
	#[TestWith( array( 'wp_after_insert_post', '' ) )]
	#[TestWith( array( 'added_post_meta', 'farbe' ) )]
	#[TestWith( array( 'added_post_meta', '_thumbnail_id' ) )]
	#[TestWith( array( 'set_object_terms', 'rezepte' ) )]
	public function testTheRequestThatEndsBetweenTwoPartsLeavesOnlyADraft( string $hook, string $part ): void {
		list( , $print ) = self::posts( array( 'neu1' ) );
		$ends = true;
		$this->hook(
			$hook,
			static function ( $first, $second, $third = null ) use ( $hook, $part, &$ends ): void {
				$id = 'added_post_meta' === $hook ? $second : $first;
				$is = 'wp_after_insert_post' === $hook || $part === $third || ( 'set_object_terms' === $hook && has_term( $part, 'category', $id ) );
				if ( $ends && $is && 'Neu1' === get_post( $id )->post_title ) {
					$ends = false;
					throw new \RuntimeException( 'The request ends here.' );
				}
			}
		);
		try {
			self::put( 'put_live', $print );
			self::fail( 'The request did not end.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ends here.', $e->getMessage() );
		}
		self::assertSame( 'draft', self::here( 'neu1' )[0] );
		self::put( 'put_live', $print, null, false );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertSame( array(), self::put( 'published' ) );
	}

	/**
	 * Prüft, a right of the live site that says no to one field, only once
	 * the post is there: every field is asked before the first is written,
	 * so the draft has none of them; it stays, and the next post goes live.
	 * Sonst: the fields before it are written, or the click stops.
	 */
	public function testAFieldRefusedAtTheDraftIsAskedBeforeAnyIsWritten(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->hook(
			'map_meta_cap',
			static fn( $caps, $cap, $user, $args ) => 'add_post_meta' === $cap && 'form' === ( $args[1] ?? '' ) && 'Neu1' === ( get_post( $args[0] )->post_title ?? '' ) ? array( 'do_not_allow' ) : $caps
		);
		$said = self::put( 'put_live', $print );
		self::assertSame( array( 'draft', array( 'uncategorized', false, '' ) ), self::here( 'neu1' ) );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}
}
