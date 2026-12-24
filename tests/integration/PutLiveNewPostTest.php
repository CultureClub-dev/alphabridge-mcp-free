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

	/** The sentence of a new post of which the click left a draft on the live site. */
	private const L9 = 'This did not go live completely: on the live site it is a draft your visitors do not see. Open the draft, compare it with the copy and publish it.';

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
	 * asked: the ids on B, and the print of its question. $one: the image of
	 * the first is that of all.
	 *
	 * @return array{0:array<string,int>,1:string}
	 */
	private static function posts( array $names, array $over = array(), bool $one = false ): array {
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
			$image      = $one && $i > 0 ? $image : self::upload_b( $name . '-bild.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20 * $i, 90, 200 ) ) );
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
	 * Prüft, a filter of the live site that publishes every new post as its
	 * row is written (wp_insert_post_data, as late as a filter can say): the
	 * new post is a draft all the same until all of it stands, and one a
	 * plugin makes meanwhile is as its plugin made it.
	 * Sonst: red at 981c87bc, public at once with its row alone, and the
	 * click stops.
	 */
	public function testAFilterThatPublishesEveryNewPostWaitsToo(): void {
		list( , $print ) = self::posts( array( 'neu1' ) );
		$beside = 0;
		$this->hook( 'wp_insert_post_data', static fn( $data, $sent, $raw, $update ) => $update ? $data : array( 'post_status' => 'publish' ) + $data, PHP_INT_MAX );
		$this->hook(
			'wp_insert_post_empty_content',
			static function ( $empty, $sent ) use ( &$beside ) {
				if ( 'Neu1' === $sent['post_title'] && 0 === $beside ) {
					$beside = -1;
					$beside = (int) wp_insert_post( self::args( 'post', 'daneben', 'Daneben.' ) );
				}
				return $empty;
			}
		);
		$said = self::put( 'put_live', $print );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu1' ), 0 ) );
		self::assertSame( array( 'publish', self::WHOLE ), self::here( 'neu1' ) );
		self::assertSame( array( 'publish' ), array_column( $this->seen( 'Daneben' ), 0 ), 'Only this one row.' );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}

	/**
	 * Prüft, with two new posts of which a filter of the live site makes the
	 * first private as it is published: no visitor sees it, so it does not
	 * count as live, and the second goes live.
	 * Sonst: red at 981c87bc, it counts as taken over and the click stops.
	 */
	public function testAPostThatEndsPrivateDoesNotCountAsLive(): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->hook( 'wp_insert_post_data', static fn( $data ) => 'publish' === $data['post_status'] && 'Neu1' === $data['post_title'] ? array( 'post_status' => 'private' ) + $data : $data );
		$said  = self::put( 'put_live', $print );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'draft', 'private' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertArrayNotHasKey( 'post|' . $b['neu1'], $click['took'] );
		self::assertArrayHasKey( 'post|' . $b['neu1'], $click['refused'] );
		self::assertArrayHasKey( 'post|' . $b['neu2'], $click['took'] );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( $click ) );
	}

	/**
	 * Prüft, with two new posts of which the second stays a draft, on a live
	 * site that cannot call itself once the first is live: the card says
	 * under «Live. …» that the check could not run.
	 * Sonst: red at 981c87bc, «Live. …» alone, over a check that never ran.
	 */
	public function testADraftThatStaysDoesNotHideThatTheCheckCouldNotRun(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$second = false;
		$this->changes_another_field( 'Neu2', $second );
		$said = self::put(
			'answering',
			static function () use ( &$second ) {
				return $second ? new \WP_Error( 'http_request_failed', 'Connection refused' ) : null;
			},
			static fn(): array => self::put( 'put_live', $print )
		);
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu2' ), 0 ), 'Never public.' );
		self::assertSame( self::LIVE . "\n" . ( new \ReflectionClassConstant( PutLiveTest::class, 'UNCHECKED' ) )->getValue(), end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}

	/**
	 * Prüft, with two new posts of the first of which a field is refused at
	 * the draft: where the database refuses to note the pair of the draft,
	 * the click stops, as at every error of the database.
	 * Sonst: red at 981c87bc, the click goes on, and the next comparison
	 * knows nothing of the draft.
	 */
	public function testADraftWhosePairIsNotNotedStopsTheClick(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ) );
		global $wpdb;
		$pairs = 'INSERT INTO `' . \AB_MCP_Sync_Schema::table( 'pairs' ) . '`';
		$this->refuses_the_field();
		$times = 0;
		$this->hook(
			'query',
			function ( $sql ) use ( $pairs, &$times ) {
				// Once: the pair of the first post, never those of the images.
				return 0 === strpos( (string) $sql, $pairs ) && array() !== $this->seen( 'Neu1' ) && 1 === ++$times ? 'UPDATE `keine_tabelle` SET a = 1' : $sql;
			}
		);
		$shown = $wpdb->suppress_errors( true );
		$said  = self::put( 'put_live', $print );
		$wpdb->suppress_errors( $shown );
		$click = self::put( 'click_now' );
		self::assertNotSame( self::LIVE, end( $said ) );
		self::assertTrue( $click['stop'], (string) wp_json_encode( $click ) );
		self::assertSame( array( 1, 'draft' ), array( $times, self::here( 'neu1' )[0] ) );
		self::assertSame( array(), $this->seen( 'Neu2' ), 'The next one is not begun.' );
	}

	/** A plugin of the live site that changes the field form of $title as the step writes its field farbe; $did, set as it does. */
	private function changes_another_field( string $title, bool &$did = false ): void {
		$this->hook(
			'added_post_meta',
			static function ( $mid, $id, $key ) use ( $title, &$did ): void {
				if ( 'farbe' === $key && $title === get_post( $id )->post_title ) {
					$did = true;
					update_post_meta( $id, 'form', 'eckig' );
				}
			}
		);
	}

	/** A right of the live site that says no to the field form of Neu1, once the post is there. */
	private function refuses_the_field(): void {
		$this->hook(
			'map_meta_cap',
			static fn( $caps, $cap, $user, $args ) => 'add_post_meta' === $cap && 'form' === ( $args[1] ?? '' ) && 'Neu1' === ( get_post( $args[0] )->post_title ?? '' ) ? array( 'do_not_allow' ) : $caps
		);
	}

	/**
	 * Prüft, with two new posts and a plugin of the live site that changes a
	 * field of the first as the step writes another one: the first is never
	 * public, a draft stays; it does not count as live, «Takeover» says
	 * so and that it is a draft here, with the way to it, only while it is
	 * one, and the second goes live, which
	 * alone counts, with its image; «Undo» takes the second back and says
	 * that one is left.
	 * Sonst: red at ef403c32, the first is public without its fields and the
	 * click stops.
	 */
	public function testAPluginThatWritesAFieldLeavesADraftAndTheRestGoesLive(): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->changes_another_field( 'Neu1' );
		$said  = self::put( 'put_live', $print );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'done', false ), array( $click['phase'], $click['stop'] ) );
		self::assertArrayHasKey( 'post|' . $b['neu1'], $click['refused'] );
		self::assertArrayNotHasKey( 'post|' . $b['neu1'], $click['took'] );
		self::assertArrayHasKey( 'post|' . $b['neu2'], $click['took'] );
		self::assertSame( 2, $click['done'] );
		$text = self::put( 'text', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( '1 was not taken over: ' . self::L9, $text );
		$draft = self::put( 'post_a', 'neu1' );
		$html  = static fn(): string => AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$link  = '>' . self::L9 . '</p><ul><li><a href="' . esc_url( admin_url( 'post.php?post=' . $draft . '&action=edit' ) ) . '">post “Neu1”</a></li></ul>';
		self::assertStringContainsString( $link, $html(), 'In the list «Stayed on the copy», with the way to it.' );
		self::assertStringContainsString( 'post “Neu1”', self::put( 'card' ) );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'private' ), array( 'ID' => $draft ) );
		clean_post_cache( $draft );
		self::assertStringNotContainsString( self::L9, $html(), 'A private post is no draft.' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'draft' ), array( 'ID' => $draft ) );
		clean_post_cache( $draft );
		$second = self::put( 'post_a', 'neu2' );
		self::put( 'undo_all', $print );
		clean_post_cache( $second );
		self::assertSame( array( 'draft', 'trash' ), array( self::here( 'neu1' )[0], get_post_status( $second ) ) );
		self::assertStringContainsString( 'could not be fully undone', self::put( 'card' ) );
	}

	/**
	 * Prüft, the click that left a draft of the first of two new posts rests
	 * before the second, and the person comes back and goes on with it: at
	 * its end the list still names the draft, with the way to it.
	 * Sonst: red at 81dab75d, the draft lies on the live site and nobody says so.
	 */
	public function testADraftIsNamedAlsoWhereTheClickPausedAfterIt(): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->changes_another_field( 'Neu1' );
		$pause = static function () use ( $b ): void {
			for ( $i = 0; $i < 20 && ! isset( self::put( 'click_now' )['refused'][ 'post|' . $b['neu1'] ] ); $i++ ) {
				self::put( 'put' );
			}
			self::assertArrayNotHasKey( 'post|' . $b['neu2'], self::put( 'click_now' )['took'], 'The second is still to come.' );
			self::put( 'keep_click', array( 'moved' => time() - \AB_MCP_Transfer_All::FRESH - 60 ) );
		};
		self::put( 'put_live', $print, $pause );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'done', false ), array( $click['phase'], $click['stop'] ), (string) wp_json_encode( $click['held'] ) );
		self::assertArrayHasKey( 'post|' . $b['neu2'], $click['took'] );
		$draft = self::put( 'post_a', 'neu1' );
		self::assertSame( 'draft', get_post_status( $draft ) );
		self::assertStringContainsString( '>' . self::L9 . '</p><ul><li><a href="' . esc_url( admin_url( 'post.php?post=' . $draft . '&action=edit' ) ) . '">', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
	}

	/**
	 * Prüft, with one new post alone, which stays a draft as its image is
	 * there: nothing went live, so nothing says «Live. …», no change counts,
	 * and the card and «Takeover» say that one did not go live and why; its
	 * image is not taken again; after «Undo» both are left, the image not as
	 * one nothing uses.
	 * Sonst: red at 981c87bc, «Live. Your visitors see it now.» over an image
	 * in the media library.
	 */
	public function testNothingIsLiveWhereOnlyTheImageOfADraftArrived(): void {
		list( $b, $print ) = self::posts( array( 'neu1' ) );
		$this->changes_another_field( 'Neu1' );
		$said  = self::put( 'put_live', $print );
		$click = self::put( 'click_now' );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu1' ), 0 ), 'Never public.' );
		self::assertGreaterThan( 0, self::put( 'post_a', 'neu1-bild' ), 'Its image is there.' );
		self::assertSame( '', implode( '', $said ), (string) wp_json_encode( $click ) );
		self::assertSame( array( 'done', false, 0 ), array( $click['phase'], $click['stop'], $click['done'] ) );
		self::assertArrayHasKey( 'post|' . $b['neu1'], $click['refused'] );
		self::assertCount( 1, self::put( 'click_runs', (string) $click['id'] ), 'The image goes in no run of its own.' );
		$card = self::put( 'card' );
		self::assertStringNotContainsString( self::LIVE, $card );
		self::assertStringContainsString( '(0 changes)', $card );
		self::assertStringContainsString( ' still only on the copy: ', $card );
		self::assertStringContainsString( '1 was not taken over: ' . self::L9, self::put( 'text', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
		self::put( 'undo_all', $print );
		$card = self::put( 'card' );
		self::assertStringNotContainsString( 'Before you delete', $card );
		self::assertStringContainsString( '2 changes could not be fully undone.', $card );
	}

	/**
	 * Prüft, two new posts with the same new image, of which the second goes
	 * in the next round of the click and stays a draft: after «Undo» of both
	 * rounds the card does not say that nothing uses the image, for the draft
	 * does.
	 * Sonst: red at 211b62ac, «1 new image stays on the live site, but
	 * nothing uses it any more. Delete it under Media …».
	 */
	public function testAnImageADraftOfALaterRoundUsesIsNotSaidToBeUnused(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ), array(), true );
		$this->changes_another_field( 'Neu2' );
		$said = self::put( 'put_live', $print );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu1' ), 0 ) );
		self::assertSame( array( 'draft' ), array_column( $this->seen( 'Neu2' ), 0 ), 'Never public.' );
		self::assertCount( 2, self::put( 'click_runs', (string) self::put( 'click_now' )['id'] ), 'Two rounds.' );
		self::put( 'undo_all', $print );
		$card = self::put( 'card' );
		self::assertStringNotContainsString( 'Before you delete', $card );
		self::assertStringContainsString( '2 changes could not be fully undone.', $card );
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
	 * and the next one goes live; after «Undo» no image is one nothing uses,
	 * where the click left a draft.
	 * Sonst: public under an address nobody chose; or the card sends the
	 * person to delete the image of the draft (red at 981c87bc).
	 */
	public function testAnAddressTakenMeanwhileLeavesADraft(): void {
		list( , $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$taken = 0;
		$first = 0;
		$this->hook(
			'added_post_meta',
			static function ( $mid, $id, $key ) use ( &$taken, &$first ): void {
				if ( 'form' === $key && 0 === $taken && 'Neu1' === get_post( $id )->post_title ) {
					$first = (int) $id;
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
		self::put( 'undo_all', $print );
		self::assertSame( array( 'draft', self::WHOLE ), array( get_post_status( $first ), self::stands( $first ) ), 'With its image.' );
		$card = self::put( 'card' );
		self::assertStringNotContainsString( 'Before you delete', $card );
		self::assertStringContainsString( '3 changes could not be fully undone.', $card );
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
	 * Prüft, the database refuses the last write, the one that publishes, and
	 * from then on also to read the row: a draft with all of it stays,
	 * nothing counts as live, and the click stops, as at every error of the
	 * database.
	 * Sonst: the click goes on over a database that refuses, or counts it
	 * (red at 981c87bc where the row does not read).
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testThePublishingTheDatabaseRefusesLeavesADraftAndStops( bool $unread ): void {
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		global $wpdb;
		$refused = false;
		$this->hook(
			'query',
			static function ( $sql ) use ( $wpdb, $unread, &$refused ) {
				$last    = 0 === strpos( (string) $sql, "UPDATE `{$wpdb->posts}`" ) && false !== strpos( (string) $sql, "`post_status` = 'publish'" );
				$refused = $refused || $last;
				return $last || ( $unread && $refused && 0 === strpos( (string) $sql, 'SELECT ID, post_author, ' ) ) ? 'UPDATE `keine_tabelle` SET a = 1' : $sql;
			}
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
		list( $b, $print ) = self::posts( array( 'neu1', 'neu2' ) );
		$this->refuses_the_field();
		$said = self::put( 'put_live', $print );
		self::assertSame( array( 'draft', array( 'uncategorized', false, '' ) ), self::here( 'neu1' ) );
		self::assertSame( 'residual', \AB_MCP_Sync_Pairs::find_staging( (string) \AB_MCP_Sync_Run::get( self::put( 'click_runs', (string) self::put( 'click_now' )['id'] )[0] )['source_id'], 'post', (string) $b['neu1'] )['state'] ?? null, 'Its pair is a rest.' );
		self::assertSame( array( 'draft', 'publish' ), array_column( $this->seen( 'Neu2' ), 0 ) );
		self::assertSame( self::LIVE, end( $said ), (string) wp_json_encode( self::put( 'click_now' ) ) );
	}
}
