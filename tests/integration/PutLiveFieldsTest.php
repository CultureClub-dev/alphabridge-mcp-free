<?php
/**
 * The fields plugins keep at posts, with «Put this state live» («klick-
 * felder-ohne-regel»): those WordPress refuses to everyone by its default
 * alone go with their post, any rule and any explicit no wins, and what a
 * plugin of the live site writes into a new post as it is made does not hold
 * it back; on two WordPress sites: site B is the staging site, site A, this
 * process, the production site; a person in wp-admin of A. The click itself
 * is PutLiveTest's, whose helpers these cases use (put()).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use AB_MCP_Transfer_Held;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';

final class PutLiveFieldsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** The card where the copy has nothing that is not live. */
	private const NOTHING = 'No new pages, posts or media on the copy yet.';

	/** @var array[] The filters of a case, taken away after it: name, callback, priority. */
	private $hooks = array();

	protected function setUp(): void {
		$this->media_set_up();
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

	/**
	 * The posts $old (name => fields) on both sites, fetched once; then on
	 * staging their fields set to $now and their text changed, and the new
	 * posts $new (name => fields) made: the ids on B.
	 */
	private static function posts( array $new, array $old = array(), array $now = array() ): array {
		self::pair();
		$b = array();
		foreach ( $old as $name => $meta ) {
			$args = self::args( 'post', $name, 'Gleich.', array( 'meta_input' => $meta ) );
			self::assertIsInt( wp_insert_post( wp_slash( $args ), true ) );
			$b[ $name ] = self::on_b( $args );
		}
		AB_MCP_Transfer::load();
		self::put( 'fetch' );
		$steps = array();
		foreach ( $now as $name => $meta ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => $b[ $name ], 'post_content' => 'Neu.' ) );
			foreach ( $meta as $key => $value ) {
				$steps[] = array( 'op' => 'update_meta', 'post' => $b[ $name ], 'key' => $key, 'value' => $value );
			}
		}
		if ( array() !== $steps ) {
			self::b( $steps );
		}
		foreach ( $new as $name => $meta ) {
			$b[ $name ] = self::on_b( self::args( 'post', $name, 'Inhalt.', array( 'meta_input' => $meta ) ) );
		}
		return $b;
	}

	/** The click asked and confirmed: its last answer, the click and its print. */
	private static function click(): array {
		$print = (string) self::put( 'asked' )['print'];
		$said  = self::put( 'put_live', $print );
		return array( (string) end( $said ), self::put( 'click_now' ), $print );
	}

	/** The status of the post of A with this name and these of its fields; its status alone '' where it is not there. */
	private static function here( string $name, string ...$keys ): array {
		$found = get_posts( array( 'name' => $name, 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => 2, 'fields' => 'ids' ) );
		if ( array() === $found ) {
			return array( '' );
		}
		clean_post_cache( $found[0] );
		return array_merge( array( (string) get_post_status( $found[0] ) ), array_map( static fn( string $key ) => get_post_meta( $found[0], $key, true ), $keys ) );
	}

	/** Rank Math of the live site as it is once set up: its keys protected, without a rule. */
	private function rank_math(): void {
		$this->hook( 'is_protected_meta', static fn( $is, $key ) => 0 === strpos( (string) $key, 'rank_math_' ) ? true : $is );
	}

	/**
	 * Prüft, with a post both sites have and a new one: their fields nobody
	 * made a rule for go live with them, the ones of Rank Math with its own
	 * right, and one whose rule asks for the right at the post (Yoast SEO);
	 * the notes of WordPress for one site and a field named like a
	 * credential stay on the copy; a new comparison finds nothing left;
	 * «Undo» puts the values back and lays the new post into the trash.
	 * Sonst: red at 62a228ea, both stay on the copy.
	 */
	public function testAFieldWithoutARuleGoesLiveWithItsPost(): void {
		$this->rank_math();
		$this->hook( 'user_has_cap', static fn( $has ) => array( 'rank_math_onpage_general' => true ) + $has );
		$this->hook( 'auth_post_meta__yoast_wpseo_title', static fn( $may, $key, $id ) => current_user_can( 'edit_post', $id ) );
		$new = array( '_paket' => 'neu', 'rank_math_title' => 'Neu SEO', '_yoast_wpseo_title' => 'Neu Yoast' );
		$not = array( '_edit_last' => '1', '_wp_old_slug' => 'vorher', '_mailer_api_key' => 'geheim' );
		self::posts( array( 'neu1' => $new + $not ), array( 'alt' => array( '_paket' => 'alt', 'rank_math_title' => 'Alt' ) ), array( 'alt' => array( '_paket' => 'geändert', 'rank_math_title' => 'Alt SEO', '_dazu' => 'ja' ) ) );
		list( $said, $click, $print ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'publish', 'geändert', 'Alt SEO', 'ja' ), self::here( 'alt', '_paket', 'rank_math_title', '_dazu' ) );
		self::assertSame( array( 'publish', 'neu', 'Neu SEO', 'Neu Yoast', '', '', '' ), self::here( 'neu1', ...array_keys( $new + $not ) ) );
		self::put( 'fetch' );
		self::assertStringContainsString( self::NOTHING, self::put( 'card' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( 'publish', 'alt', 'Alt', '' ), self::here( 'alt', '_paket', 'rank_math_title', '_dazu' ) );
		self::assertSame( array( '' ), self::here( 'neu1' ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::put( 'card' ) );
	}

	/**
	 * Prüft, a plugin of the live site that writes into each new post as it
	 * is made: the value the copy has, another one, and a field the copy does
	 * not have. The post is published once, as on the copy, and keeps the
	 * field of its own; a new comparison finds nothing left; «Undo» lays it
	 * into the trash.
	 * Sonst: red at 62a228ea, the post stays an unpublished draft.
	 */
	public function testAPluginThatWritesFieldsAsThePostIsMadeDoesNotHoldItBack(): void {
		self::posts( array( 'neu1' => array( '_gleich' => 'ja', '_anders' => 'kopie', 'farbe' => 'rot' ) ) );
		$seen = array();
		$this->hook(
			'transition_post_status',
			static function ( $to, $from, $post ) use ( &$seen ): void {
				if ( 'Neu1' === $post->post_title && 'post' === $post->post_type ) {
					$seen[] = $to;
				}
			}
		);
		$this->hook(
			'save_post_post',
			static function ( $id, $post, $update ): void {
				if ( ! $update ) {
					update_post_meta( $id, '_gleich', 'ja' );
					update_post_meta( $id, '_anders', 'live' );
					update_post_meta( $id, '_eigen', array( 'live' => 1 ) );
				}
			}
		);
		$writes = array();
		$this->hook(
			'update_post_metadata',
			static function ( $check, $id, $key ) use ( &$writes ) {
				$writes[] = $key;
				return $check;
			}
		);
		list( $said, $click, $print ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'draft', 'publish' ), array_values( array_unique( $seen ) ) );
		self::assertSame( array( 'publish', 'ja', 'kopie', array( 'live' => 1 ), 'rot' ), self::here( 'neu1', '_gleich', '_anders', '_eigen', 'farbe' ) );
		self::assertSame( 1, count( array_keys( $writes, '_gleich', true ) ), 'Only the plugin wrote it.' );
		self::put( 'fetch' );
		self::assertStringContainsString( self::NOTHING, self::put( 'card' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( '' ), self::here( 'neu1' ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::put( 'card' ) );
	}

	/**
	 * Prüft, a plugin that writes the value of the copy as the post is made,
	 * into a field a rule of the live site refuses to the person: the step
	 * may not write it, so the post stays a draft, and the next one goes
	 * live.
	 * Sonst: the click counts as its own what the person may not write.
	 */
	public function testAFieldTheStepMayNotWriteHoldsTheDraftThoughItReadsAsOnTheCopy(): void {
		self::posts( array( 'neu1' => array( '_gleich' => 'ja' ), 'neu2' => array() ) );
		$this->hook( 'auth_post_meta__gleich', '__return_false' );
		$this->hook(
			'save_post_post',
			static function ( $id, $post ): void {
				if ( 'Neu1' === $post->post_title ) {
					update_post_meta( $id, '_gleich', 'ja' );
				}
			}
		);
		list( $said, $click ) = self::click();
		self::assertSame( array( 'draft', 'ja' ), self::here( 'neu1', '_gleich' ) );
		self::assertSame( array( 'publish' ), self::here( 'neu2' ) );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
	}

	/**
	 * Prüft, with a post both sites have: a field whose rule says no, one of
	 * Rank Math without its own right, one of a page builder without
	 * unfiltered_html; each post stays as it is on the live site, and the
	 * plain one beside them goes live.
	 * Sonst: the click writes past a rule of the live site.
	 */
	public function testARuleAnExplicitNoAndAMissingRightWinOverTheRightAtThePost(): void {
		$this->rank_math();
		$this->hook( 'auth_post_meta__regel', '__return_false' );
		$this->hook( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 'edit_post_meta' === $cap && '_nein' === ( $args[1] ?? '' ) ? array( 'do_not_allow' ) : $caps );
		$old = array( 'regel' => '_regel', 'nein' => '_nein', 'rank' => 'rank_math_title', 'schlicht' => '_paket' );
		self::posts( array(), array_map( static fn( string $key ): array => array( $key => 'alt' ), $old ), array_map( static fn( string $key ): array => array( $key => 'neu' ), $old ) );
		list( $said, $click ) = self::click();
		foreach ( array( 'regel', 'nein', 'rank' ) as $name ) {
			self::assertSame( array( 'publish', 'alt' ), self::here( $name, $old[ $name ] ), $name );
			self::assertSame( 'Gleich.', get_post( self::put( 'post_a', $name ) )->post_content, $name );
		}
		self::assertSame( array( 'publish', 'neu' ), self::here( 'schlicht', '_paket' ) );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertCount( 3, $click['refused'] );
	}

	/**
	 * Prüft, an ACF of the live site that lets no other tool write its
	 * fields: a new post with one it knows by its name, and one with a field
	 * only its reference (_name) names, are found before they are made, so
	 * no draft is left; the plain one goes live.
	 * Sonst: a draft without its fields stays on the live site at each click.
	 */
	public function testANewPostWithAFieldOfAcfIsNotEvenMadeADraft(): void {
		require_once __DIR__ . '/fixtures/acf-meta-caps.php';
		$b = self::posts( array( 'neu1' => array( 'preis' => '10' ), 'neu2' => array( 'fremd' => 'x', '_fremd' => 'field_fremd1' ), 'neu3' => array( '_paket' => 'ja' ) ) );
		$this->hook( 'map_meta_cap', 'acf_map_post_meta_caps' );
		list( $said, $click ) = self::click();
		self::assertSame( array( '' ), self::here( 'neu1' ) );
		self::assertSame( array( '' ), self::here( 'neu2' ) );
		self::assertSame( array( 'publish', 'ja' ), self::here( 'neu3', '_paket' ) );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'post|' . $b['neu1'], 'post|' . $b['neu2'] ), array_keys( $click['refused'] ) );
		self::assertStringContainsString( AB_MCP_Transfer_Held::text(), self::put( 'text', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) ) );
	}

	/**
	 * Prüft, what Spectra and Rank Math keep at a post for one site alone:
	 * a post of the copy that differs in nothing else is no change, and a new
	 * post goes live without it; the plugins of the live site write their
	 * own.
	 * Sonst: red at 62a228ea; every page Spectra showed on the copy counts
	 * as changed, no post of a site with Spectra goes live at all (its count
	 * names uagb/register-password, which reads as a credential), and the
	 * click stops where Rank Math counts the links of an older post again.
	 */
	public function testWhatAPluginMakesAnewForItsOwnSiteStaysThere(): void {
		$own = array( '_uag_page_assets' => array( 'css' => 'kopie' ), '_uag_css_file_name' => 'uag-css-9.css', '_uag_js_file_name' => 'uag-js-9.js', '_uagb_toc_options' => array( 'a' ), '_uagb_previous_block_counts' => array( 'uagb/register-password' => 0 ), 'rank_math_internal_links_processed' => '1' );
		$b   = self::posts( array( 'neu1' => $own ), array( 'alt' => array(), 'alt2' => array() ), array( 'alt2' => $own ) );
		$steps = array();
		foreach ( $own as $key => $value ) {
			$steps[] = array( 'op' => 'update_meta', 'post' => $b['alt'], 'key' => $key, 'value' => $value );
		}
		self::b( $steps );
		$this->hook(
			'save_post_post',
			static function ( $id ): void {
				update_post_meta( $id, 'rank_math_internal_links_processed', '1' );
				update_post_meta( $id, '_uagb_previous_block_counts', array( 'uagb/register-password' => 1 ) );
				delete_post_meta( $id, '_uag_page_assets' );
			}
		);
		list( $said, $click ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'post|' . $b['alt2'], 'post|' . $b['neu1'] ), array_keys( $click['took'] ), 'Not the one that differs in them alone.' );
		self::assertSame( array( 'publish', '', '', '', '', array( 'uagb/register-password' => 1 ), '1' ), self::here( 'neu1', ...array_keys( $own ) ) );
		self::assertSame( array( 'publish', '', '', '', '', array( 'uagb/register-password' => 1 ), '1' ), self::here( 'alt2', ...array_keys( $own ) ) );
		self::put( 'fetch' );
		self::assertStringContainsString( self::NOTHING, self::put( 'card' ) );
	}
}
