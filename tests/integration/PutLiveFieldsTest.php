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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';

final class PutLiveFieldsTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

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

	/** What the card says where no post of the case is left on the copy: only what is there in every case (the title of the site and the pages WordPress was installed with). */
	private static function nothing(): string {
		return self::put( 'waits' );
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
		self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( 'publish', 'alt', 'Alt', '' ), self::here( 'alt', '_paket', 'rank_math_title', '_dazu' ) );
		self::assertSame( array( '' ), self::here( 'neu1' ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::put( 'card' ) );
	}

	/**
	 * Prüft, texts that end inside of a comment, a tag or a formula, as the
	 * title of a post, in its contents and in a field, and a script that is
	 * more than data: each post stays as it was on the live site, and the
	 * others go live with the same click.
	 * Sonst: red at 5a3c4463, all of them go live.
	 */
	public function testATextThatIsNotCompleteStaysAndTheOthersGoLive(): void {
		$open = array(
			'neu1' => array( 'post_title' => 'Angebot <!--', 'post_content' => '<p title="Ende --> hier">Text</p>' ),
			'neu2' => array( 'post_content' => '<math><mtext>x' ),
			'neu3' => array( 'meta_input' => array( '_paket' => "Text</p title='" ) ),
			'neu4' => array( 'post_content' => '<p>x</p><script type="importmap">{"imports":{}}</script>' ),
		);
		$b    = self::posts( array( 'neu9' => array( '_paket' => '5 < 6' ) ), array( 'alt' => array( '_paket' => 'alt' ) ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $b['alt'], 'post_title' => 'Angebot <!--', 'post_content' => 'Neu.' ) ) ) );
		foreach ( $open as $name => $over ) {
			$b[ $name ] = self::on_b( self::args( 'post', $name, 'Inhalt.', $over ) );
		}
		list( $said, $click ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'publish', '5 < 6' ), self::here( 'neu9', '_paket' ) );
		self::assertSame( array_fill( 0, 4, array( '' ) ), array_map( static fn( string $name ): array => self::here( $name ), array_keys( $open ) ) );
		$alt = get_posts( array( 'name' => 'alt', 'numberposts' => 1 ) )[0];
		self::assertSame( array( 'Alt', 'Gleich.' ), array( $alt->post_title, $alt->post_content ) );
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
		self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( '' ), self::here( 'neu1' ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::put( 'card' ) );
	}

	/**
	 * Prüft, a plugin that writes the value of the copy as the post is made,
	 * into a field a rule of the live site with a check of its own refuses to
	 * the person: the step may not write it, so the post stays a draft, and
	 * the next one goes live.
	 * Sonst: the click counts as its own what the person may not write.
	 */
	public function testAFieldTheStepMayNotWriteHoldsTheDraftThoughItReadsAsOnTheCopy(): void {
		self::posts( array( 'neu1' => array( '_gleich' => 'ja' ), 'neu2' => array() ) );
		$this->hook( 'auth_post_meta__gleich', static fn(): bool => false );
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
	 * Rank Math without its own right, and one the person took away on the
	 * copy whose rule lets nobody delete it; each post stays as it is on the
	 * live site, and the plain one beside them goes live. Where a rule or a
	 * no protects the field, the page says so and names it, for a post that is
	 * there; for a missing right (Rank Math) and a new post it says the
	 * general sentence.
	 * Sonst: the click writes past a rule of the live site; or the page names
	 * a plugin that protects nothing.
	 */
	public function testARuleAnExplicitNoAndAMissingRightWinOverTheRightAtThePost(): void {
		$this->rank_math();
		$this->hook( 'auth_post_meta__regel', '__return_false' );
		$this->hook( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 'edit_post_meta' === $cap && '_nein' === ( $args[1] ?? '' ) ? array( 'do_not_allow' ) : $caps );
		$this->hook( 'auth_post_meta__fest', static fn( $may, $key, $id, $user, $cap ) => 'delete_post_meta' !== $cap );
		$old = array( 'regel' => '_regel', 'nein' => '_nein', 'fest' => '_fest', 'rank' => 'rank_math_title', 'schlicht' => '_paket' );
		$b   = self::posts( array( 'neu1' => array( '_regel' => 'neu' ) ), array_map( static fn( string $key ): array => array( $key => 'alt' ), $old ), array_map( static fn( string $key ): array => array( $key => 'neu' ), array_diff_key( $old, array( 'fest' => true ) ) ) );
		self::change_b( $b['fest'], 'Neu.', '_fest' );
		list( $said, $click ) = self::click();
		foreach ( array( 'regel', 'nein', 'fest', 'rank' ) as $name ) {
			self::assertSame( array( 'publish', 'alt' ), self::here( $name, $old[ $name ] ), $name );
			self::assertSame( 'Gleich.', get_post( self::put( 'post_a', $name ) )->post_content, $name );
		}
		self::assertSame( array( 'publish', 'neu' ), self::here( 'schlicht', '_paket' ) );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertCount( 5, $click['refused'] );
		$page = self::put( 'text', AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		foreach ( array( 'regel', 'nein', 'fest' ) as $name ) {
			self::assertStringContainsString( sprintf( '"%s" was not changed on the live site. A plugin there protects the field "%s", so everything stayed as it is. Please make this change directly on the live site.', ucfirst( $name ), $old[ $name ] ), $page );
		}
		foreach ( array( 'Rank', 'Neu1' ) as $name ) {
			self::assertStringNotContainsString( '"' . $name . '" was not changed', $page );
		}
		self::assertStringNotContainsString( 'the field "rank_math_title"', $page );
		self::assertStringContainsString( AB_MCP_Transfer_Held::text(), $page );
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
	 * Prüft, a plugin of the live site that registers a protected field
	 * without a rule for who may write it, so that WordPress refuses it to
	 * everyone: a new post with it stays on the copy and leaves no draft;
	 * without the field it goes live.
	 * Sonst: red at 869bfaaf, the first click leaves a draft on the live site.
	 */
	public function testANewPostWithAFieldNobodyMayWriteIsNotEvenMadeADraft(): void {
		$b = self::posts( array( 'neu1' => array( '_gesperrt' => 'ja' ), 'neu2' => array( '_paket' => 'ja' ) ) );
		register_meta( 'post', '_gesperrt', array( 'type' => 'string', 'single' => true ) );
		try {
			self::assertSame( self::LIVE, self::click()[0] );
			self::assertSame( array( '' ), self::here( 'neu1' ) );
			self::assertSame( array( 'publish', 'ja' ), self::here( 'neu2', '_paket' ) );
			self::change_b( $b['neu1'], 'Ohne.', '_gesperrt' );
			self::put( 'fetch' );
			list( $said, $click ) = self::click();
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			self::assertSame( array( 'publish' ), self::here( 'neu1' ) );
		} finally {
			unregister_meta_key( 'post', '_gesperrt' );
		}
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
		self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
	}

	/** WP-PostViews on these sites, as the click tells it: by the option it keeps (the one before 2.0.0 on the copy). */
	private static function post_views( bool $a, bool $b ): void {
		$a ? update_option( 'wp_postviews_options', array( 'count' => 1 ) ) : delete_option( 'wp_postviews_options' );
		\AB_MCP_Sync_Exclusions::forget();
		self::b( array( array( 'op' => $b ? 'update_option' : 'delete_option', 'name' => 'views_options' ) + ( $b ? array( 'value' => array( 'count' => 1 ) ) : array() ) ) );
	}

	/**
	 * Prüft, the counters of page views of four plugins: they rise on the live
	 * site while the post changes on the copy. The question does not say that
	 * both sites changed it, and after the click and «Undo» the live site has
	 * its own count, also where a text stands under the same name.
	 * Sonst: red at 5d16fe59, every post a visitor opened counts as changed on
	 * both sites, and the click sets its count back; at e215e4ee it deletes the
	 * count beside a text.
	 */
	public function testACounterOfPageViewsStaysThatOfTheLiveSite(): void {
		$counted = array( '_eael_post_view_count', '_ultp_post_views_count', 'tpg-post-view-count', 'views' );
		try {
			self::post_views( true, true );
			self::posts( array(), array( 'alt' => array_fill_keys( $counted, '3' ) ), array( 'alt' => array( 'views' => 'Talblick' ) ) );
			$post = self::put( 'post_a', 'alt' );
			foreach ( $counted as $key ) {
				update_post_meta( $post, $key, '17' );
			}
			add_post_meta( $post, 'views', 'Bergblick' );
			self::assertSame( 0, (int) ( self::put( 'asked' )['count']['m'] ?? 0 ), 'No post is said to be changed on both sites.' );
			list( $said, $click, $print ) = self::click();
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			self::assertSame( array( 'Neu.', '17', '17', '17', '17' ), self::text_and( 'alt', ...$counted ) );
			update_post_meta( $post, 'views', '18', '17' );
			self::put( 'undo_all', $print );
			self::assertSame( array( 'Gleich.', '18' ), self::text_and( 'alt', 'views' ) );
			self::assertSame( array( '18', 'Bergblick' ), get_post_meta( $post, 'views' ) );
		} finally {
			self::post_views( false, false );
		}
	}

	public static function sites_with_post_views(): array {
		return array(
			'on none'          => array( false, false ),
			'on the copy only' => array( false, true ),
			'on the live only' => array( true, false ),
		);
	}

	/**
	 * Prüft, fields named views someone made (a text, a number, two rows, one
	 * taken away on the copy, one of Advanced Custom Fields with its
	 * reference): without WP-PostViews they go along like any field; where it
	 * is on one of the two sites, none on the live site is changed or taken
	 * away, though the pair proves what the person took away, and each post
	 * goes live. One missing on the copy stays in any case. A new comparison
	 * finds nothing left; «Undo» brings all of it back.
	 * Sonst: red at e215e4ee, a whole number never goes along; and by the name
	 * alone, without the rule for one missing on the copy, the text of the
	 * live site would be deleted.
	 */
	#[DataProvider( 'sites_with_post_views' )]
	public function testAFieldNamedViewsGoesAlongOnlyWhereNoSiteCountsInIt( bool $a, bool $b ): void {
		$names = array( 'alt1', 'alt2', 'alt3', 'alt4', 'alt5' );
		$all   = static fn(): array => array_map( static fn( string $name ): array => array( get_post( self::put( 'post_a', $name ) )->post_content, get_post_meta( self::put( 'post_a', $name ), 'views' ), get_post_meta( self::put( 'post_a', $name ), '_views' ), get_post_meta( self::put( 'post_a', $name ), 'weg' ) ), $names );
		try {
			self::post_views( false, false );
			$ids = self::posts( array(), array( 'alt1' => array( 'views' => 'Bergblick' ), 'alt2' => array( 'views' => '10' ), 'alt3' => array( 'views' => '734' ), 'alt4' => array( 'views' => 'Bergblick', 'weg' => 'eins' ), 'alt5' => array( 'views' => 'Bergblick', '_views' => 'field_views' ) ) );
			add_post_meta( self::put( 'post_a', 'alt3' ), 'views', 'Bergblick' );
			self::b( array( array( 'op' => 'add_meta', 'post' => $ids['alt3'], 'key' => 'views', 'value' => 'Bergblick' ) ) );
			self::put( 'fetch' );
			$was = $all();
			foreach ( array( 'alt1' => 'Seesicht', 'alt2' => '25', 'alt3' => 'Seesicht' ) as $name => $value ) {
				self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[ $name ], 'post_content' => 'Neu.' ) ), array( 'op' => 'update_meta', 'post' => $ids[ $name ], 'key' => 'views', 'value' => $value ) ) );
			}
			self::change_b( $ids['alt4'], 'Neu.', 'views', 'weg' );
			self::change_b( $ids['alt5'], 'Neu.', 'views', '_views' );
			self::post_views( $a, $b );
			self::put( 'fetch' );
			list( $said, $click, $print ) = self::click();
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			$go = ! $a && ! $b;
			self::assertSame(
				array(
					array( 'Neu.', array( $go ? 'Seesicht' : 'Bergblick' ), array(), array() ),
					array( 'Neu.', array( $go ? '25' : '10' ), array(), array() ),
					array( 'Neu.', $go ? array( 'Seesicht', 'Seesicht' ) : array( '734', 'Bergblick' ), array(), array() ),
					// Once this site alone counts in it, it reads as changed since: no proof that weg was taken away.
					array( 'Neu.', array( 'Bergblick' ), array(), $a ? array( 'eins' ) : array() ),
					array( 'Neu.', array( 'Bergblick' ), array( 'field_views' ), array() ),
				),
				$all()
			);
			self::put( 'fetch' );
			self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
			self::put( 'undo_all', $print );
			self::assertSame( $was, $all() );
		} finally {
			self::post_views( false, false );
		}
	}

	/** The text of the post of A with this name, and these of its fields. */
	private static function text_and( string $name, string ...$keys ): array {
		return array_merge( array( get_post( self::put( 'post_a', $name ) )->post_content ), array_slice( self::here( $name, ...$keys ), 1 ) );
	}

	/** On staging: the text of this post, and these fields of it taken away. */
	private static function change_b( int $id, string $text, string ...$gone ): void {
		$steps = array( array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => $text ) ) );
		foreach ( $gone as $key ) {
			$steps[] = array( 'op' => 'delete_meta', 'post' => $id, 'key' => $key );
		}
		self::b( $steps );
	}

	/**
	 * Prüft, two fields a plugin of the live site wrote itself as the new
	 * post was made, one of them protected: the copy never had them, so they
	 * stay as the post, changed on the copy, goes live a second and a third
	 * time; one the copy got meanwhile and gave up again is the copy's and
	 * goes.
	 * Sonst: red at bff6db47, they read as removed on the copy: the plain one
	 * is deleted on the live site, the protected one holds the post back.
	 */
	public function testWhatAPluginWroteAsThePostWasMadeStaysAtEveryLaterClick(): void {
		$b = self::posts( array( 'neu1' => array( 'farbe' => 'rot' ) ) );
		$this->hook(
			'save_post_post',
			static function ( $id, $post, $update ): void {
				if ( ! $update ) {
					update_post_meta( $id, 'eigen', 'live' );
					update_post_meta( $id, '_eigen', array( 'live' => 1 ) );
				}
			}
		);
		list( $said, $click ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		foreach ( array( 'Zwei.', 'Drei.' ) as $text ) {
			self::change_b( $b['neu1'], $text );
			self::put( 'fetch' );
			list( $said, $click ) = self::click();
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			self::assertSame( array( $text, 'live', array( 'live' => 1 ), 'rot' ), self::text_and( 'neu1', 'eigen', '_eigen', 'farbe' ) );
			self::put( 'fetch' );
			self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		}
		self::b( array( array( 'op' => 'update_meta', 'post' => $b['neu1'], 'key' => 'eigen', 'value' => 'kopie' ) ) );
		self::put( 'fetch' );
		self::assertSame( self::LIVE, self::click()[0] );
		self::assertSame( array( 'Drei.', 'kopie', array( 'live' => 1 ) ), self::text_and( 'neu1', 'eigen', '_eigen' ) );
		self::change_b( $b['neu1'], 'Vier.', 'eigen' );
		self::put( 'fetch' );
		self::assertSame( self::LIVE, self::click()[0] );
		self::assertSame( array( 'Vier.', '', array( 'live' => 1 ) ), self::text_and( 'neu1', 'eigen', '_eigen' ) );
	}

	/**
	 * Prüft, a plugin of the live site that writes two fields into a post
	 * only after the click put it there (it counts its visitors), one of them
	 * protected: the post, changed on the copy since, is changed on both
	 * sites and the copy wins; the fields stay, now and at the click after,
	 * when the live site did not change any more.
	 * Sonst: red at bff6db47, the plain counter is deleted with the click.
	 */
	public function testWhatAPluginWroteAfterTheClickStaysThoughTheCopyWins(): void {
		$b = self::posts( array( 'neu1' => array( 'farbe' => 'rot' ) ) );
		self::assertSame( self::LIVE, self::click()[0] );
		$here = self::put( 'post_a', 'neu1' );
		update_post_meta( $here, 'aufrufe', '17' );
		update_post_meta( $here, '_aufrufe', '18' );
		foreach ( array( 'Zwei.', 'Drei.' ) as $text ) {
			self::change_b( $b['neu1'], $text );
			self::put( 'fetch' );
			list( $said, $click ) = self::click();
			self::assertSame( array( '17', '18', 'rot' ), array_slice( self::text_and( 'neu1', 'aufrufe', '_aufrufe', 'farbe' ), 1 ), $text );
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			self::assertSame( $text, self::text_and( 'neu1' )[0] );
			self::put( 'fetch' );
			self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		}
	}

	/**
	 * Prüft, two fields both sites had, one of them protected, which the
	 * person took away on the copy while the live site stayed as it was: the
	 * click takes them away there too; a new comparison finds nothing left;
	 * «Undo» gives both back.
	 * Sonst: red at bff6db47, the protected one holds the post back.
	 */
	public function testAFieldThePersonRemovedOnTheCopyGoesOnTheLiveSiteToo(): void {
		$b = self::posts( array(), array( 'alt' => array( 'weg' => 'eins', '_weg' => 'zwei', '_bleibt' => 'drei' ) ) );
		self::change_b( $b['alt'], 'Neu.', 'weg', '_weg' );
		self::put( 'fetch' );
		list( $said, $click, $print ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'Neu.', '', '', 'drei' ), self::text_and( 'alt', 'weg', '_weg', '_bleibt' ) );
		self::put( 'fetch' );
		self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( 'Gleich.', 'eins', 'zwei', 'drei' ), self::text_and( 'alt', 'weg', '_weg', '_bleibt' ) );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::put( 'card' ) );
	}

	/**
	 * Prüft, a pair as an earlier version left it after its click, without the
	 * names of the fields only this site has: what a plugin of the live site
	 * wrote as the post was made may be such a field, so it stays; the next
	 * click names it, and what the person takes away on the copy after that
	 * goes on the live site too.
	 * Sonst: red at cc82d572, the field of the plugin is deleted.
	 */
	public function testAPairOfAnEarlierVersionDoesNotProveAFieldTakenAway(): void {
		$b = self::posts( array( 'neu1' => array( 'farbe' => 'rot' ) ) );
		$this->hook(
			'save_post_post',
			static function ( $id, $post, $update ): void {
				if ( ! $update ) {
					update_post_meta( $id, 'eigen', 'live' );
				}
			}
		);
		self::assertSame( self::LIVE, self::click()[0] );
		$GLOBALS['wpdb']->query( 'UPDATE `' . \AB_MCP_Sync_Schema::table( 'pairs' ) . '` SET base_extra = NULL' );
		self::change_b( $b['neu1'], 'Zwei.' );
		self::put( 'fetch' );
		self::assertSame( self::LIVE, self::click()[0] );
		self::assertSame( array( 'Zwei.', 'live', 'rot' ), self::text_and( 'neu1', 'eigen', 'farbe' ) );
		self::change_b( $b['neu1'], 'Drei.', 'farbe' );
		self::put( 'fetch' );
		self::assertSame( self::LIVE, self::click()[0] );
		self::assertSame( array( 'Drei.', 'live', '' ), self::text_and( 'neu1', 'eigen', 'farbe' ) );
	}

	/**
	 * Prüft, two fields both sites had: the copy counts the name of one as
	 * one of a credential since (ab_mcp_redact_keys there) and leaves it out
	 * of what it gives, the other the person took away there. Only the second
	 * goes on the live site; a new comparison finds nothing left.
	 * Sonst: red at cc82d572, the first is deleted as well.
	 */
	public function testAFieldTheCopyOnlyLeavesOutAsACredentialStays(): void {
		$b    = self::posts( array(), array( 'alt' => array( 'tarif' => 'eins', 'weg' => 'zwei' ) ) );
		$dir  = \AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins';
		$file = $dir . '/ab-it-felder.php';
		$made = ! is_dir( $dir ) && mkdir( $dir );
		try {
			self::assertNotFalse( file_put_contents( $file, "<?php\nadd_filter( 'ab_mcp_redact_keys', static fn( \$keys ) => array_merge( \$keys, array( 'tarif' ) ) );\n" ) );
			self::change_b( $b['alt'], 'Neu.', 'weg' );
			self::put( 'fetch' );
			list( $said, $click ) = self::click();
			self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
			self::assertSame( array( 'Neu.', 'eins', '' ), self::text_and( 'alt', 'tarif', 'weg' ) );
			self::put( 'fetch' );
			self::assertStringContainsString( self::nothing(), self::put( 'card' ) );
		} finally {
			unlink( $file );
			if ( $made ) {
				rmdir( $dir );
			}
		}
	}

	/** A run of an AI assistant for these entries, with the staging version chosen for $wins, to its close. */
	private static function run_of_the_ai( array $names, string ...$wins ): int {
		$plan = self::planned( $names );
		foreach ( $wins as $name ) {
			$plan['args']['choices'][] = array( 'entry' => (int) self::entry( $plan['report']['all'], $name )['n'], 'choice' => 'staging_wins' );
		}
		$run = self::begun( $plan['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'], (string) wp_json_encode( self::run_status( (int) $run['run_id'] ) ) );
		return (int) $run['run_id'];
	}

	/**
	 * Prüft, the same rule where an AI assistant takes over, with two posts
	 * whose pairs were confirmed: a confirmation is no proof that both sites
	 * were ever the same, so two fields missing on the copy stay at the first
	 * run and at every one after; after a run wrote the other post, its
	 * fields taken away on the copy since go here too, and come back with the
	 * way back; of a post changed on both sites the staging version is
	 * chosen, and what only this site has stays.
	 * Sonst: red at bff6db47, the protected one stops the run before it
	 * writes anything.
	 */
	public function testTheRunOfAnAiKeepsWhatOnlyTheLiveSiteHasToo(): void {
		self::pair();
		$both = array( 'meta_input' => array( 'weg' => 'eins', '_weg' => 'zwei' ) );
		$b    = array();
		foreach ( array( 'hand', 'lauf' ) as $name ) {
			self::assertIsInt( wp_insert_post( wp_slash( self::args( 'post', $name, 'Gleich.', $both ) ), true ) );
			$b[ $name ] = self::on_b( self::args( 'post', $name, 'Gleich.', $both ) );
		}
		self::paired( self::staged() );
		self::change_b( $b['hand'], 'Eins.', 'weg', '_weg' );
		self::change_b( $b['lauf'], 'Eins.' );
		self::run_of_the_ai( array( 'post:hand', 'post:lauf' ) );
		self::assertSame( array( 'Eins.', 'eins', 'zwei' ), self::text_and( 'hand', 'weg', '_weg' ) );
		update_post_meta( self::put( 'post_a', 'hand' ), 'aufrufe', '17' );
		self::change_b( $b['hand'], 'Zwei.' );
		self::change_b( $b['lauf'], 'Zwei.', 'weg', '_weg' );
		$run = self::run_of_the_ai( array( 'post:hand', 'post:lauf' ), 'post:hand' );
		self::assertSame( array( 'Zwei.', 'eins', 'zwei', '17' ), self::text_and( 'hand', 'weg', '_weg', 'aufrufe' ) );
		self::assertSame( array( 'Zwei.', '', '' ), self::text_and( 'lauf', 'weg', '_weg' ) );
		self::back( $run );
		self::assertSame( array( 'Eins.', 'eins', 'zwei' ), self::text_and( 'lauf', 'weg', '_weg' ) );
	}

	/**
	 * Prüft, a new image of the copy, live since the click before, into which
	 * a plugin of the live site wrote two fields of its own since, one of
	 * them protected; its alternative text, changed on the copy, goes live,
	 * and the fields stay.
	 * Sonst: red at bff6db47, the protected one holds the image back.
	 */
	public function testTheFieldsOfAnImageAPluginWroteSinceStayToo(): void {
		self::posts( array() );
		$image = self::upload_b( 'bild.jpg', 'image/jpeg', self::jpeg( 44, 40, array( 90, 9, 200 ) ), array( 'post_title' => 'Bild', 'post_name' => 'bild' ), 'Alt' );
		self::assertSame( self::LIVE, self::click()[0] );
		$here = self::put( 'post_a', 'bild' );
		update_post_meta( $here, 'verkleinert', '12' );
		update_post_meta( $here, '_verkleinert', '13' );
		self::b( array( array( 'op' => 'update_meta', 'post' => $image, 'key' => '_wp_attachment_image_alt', 'value' => 'Neu' ) ) );
		self::put( 'fetch' );
		list( $said, $click ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		clean_post_cache( $here );
		self::assertSame( array( 'Neu', '12', '13' ), array_map( static fn( string $key ) => get_post_meta( $here, $key, true ), array( '_wp_attachment_image_alt', 'verkleinert', '_verkleinert' ) ) );
	}

	/**
	 * Prüft, «Undo» asks the rights of now: since the click a rule of the
	 * live site refuses one field, and its rules count the name of another as
	 * one of a credential. Both stay as the click left them, the third goes
	 * back, the card says that something could not be fully undone, and the
	 * list of the run names both, without the shorthand of the code (B9).
	 * Sonst: red at bff6db47, the one named like a credential is written.
	 */
	public function testUndoAsksTheRightsOfNow(): void {
		$old = array( '_regel' => 'alt', 'mailer' => 'alt', '_paket' => 'alt' );
		self::posts( array(), array( 'alt' => $old ), array( 'alt' => array_fill_keys( array_keys( $old ), 'neu' ) ) );
		list( $said, $click, $print ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		$this->hook( 'auth_post_meta__regel', '__return_false' );
		$this->hook( 'ab_mcp_redact_keys', static fn( $keys ) => array_merge( $keys, array( 'mailer' ) ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( 'Gleich.', 'neu', 'neu', 'alt' ), self::text_and( 'alt', ...array_keys( $old ) ) );
		$card = self::put( 'card' );
		self::assertStringContainsString( '1 change could not be fully undone.', $card );
		$notes = array();
		foreach ( self::put( 'click_runs', (string) $click['id'] ) as $run ) {
			foreach ( \AB_MCP_Sync_Run::reverts_of( $run ) as $back ) {
				foreach ( \AB_MCP_Sync_Run::steps( (int) $back['run_id'] ) as $step ) {
					$notes += array_column( (array) ( $step['result']['parts'] ?? array() ), 'note', 'part' );
				}
			}
		}
		self::assertStringContainsString( 'may not edit the meta key _regel', $notes['meta:_regel'] ?? '', (string) wp_json_encode( $notes ) );
		self::assertStringContainsString( 'The part meta:mailer is of a name this version does not write.', $notes['meta:mailer'] ?? '' );
		self::assertStringNotContainsString( 'B9', (string) wp_json_encode( $notes ) );
	}

	/** A new post with a new featured image, and this field, on the copy: the id of the post there. */
	private static function with_image( string $name, array $meta ): int {
		$image = self::upload_b( $name . '-bild.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ) );
		return self::on_b( self::args( 'post', $name, 'Inhalt.', array( 'meta_input' => array( '_thumbnail_id' => $image ) + $meta ) ) );
	}

	/**
	 * Prüft, a new post with a new image which a plugin changed as it was
	 * published: it is public and whole but for that field, so «Undo» leaves
	 * it, and the image with it; the card does not say that nothing uses the
	 * image, but that two changes could not be fully undone.
	 * Sonst: red at f0ca99db, «1 new image stays on the live site, but
	 * nothing uses it any more. Delete it under Media …»: whoever does takes
	 * the image from a public post.
	 */
	public function testAnImageAPublicPostStillUsesIsNotSaidToBeUnused(): void {
		self::posts( array() );
		self::with_image( 'neu1', array( 'stand' => 'kopie' ) );
		$this->hook(
			'transition_post_status',
			static function ( $to, $from, $post ): void {
				if ( 'publish' === $to && 'publish' !== $from && 'Neu1' === $post->post_title ) {
					update_post_meta( $post->ID, 'stand', 'live' );
				}
			}
		);
		$print = self::click()[2];
		self::assertSame( array( 'publish', 'live' ), self::here( 'neu1', 'stand' ) );
		self::put( 'undo_all', $print );
		self::assertSame( array( 'publish', 'live' ), self::here( 'neu1', 'stand' ) );
		$card = self::put( 'card' );
		self::assertStringNotContainsString( 'Before you delete', $card );
		self::assertStringContainsString( '2 changes could not be fully undone.', $card );
	}

	/**
	 * Prüft, the same post without the plugin: «Undo» takes it back whole,
	 * and the image that stays is one nothing uses. The card says so only as
	 * long as every step of the click and of its way back is there, reads and
	 * is done: not where the result of either step of the post does not read,
	 * nor where a person closed the step that wrote it as checked, nor where
	 * a step is missing; what stayed is not known then. A way back before it
	 * that took nothing back changes nothing of that.
	 * Sonst: red at f0ca99db for the step of the click that does not read, at
	 * 4fb2303a for the other three, at 39e43d53 for the way back before.
	 */
	public function testAnImageIsUnusedOnlyWhereEveryStepOfTheClickAndItsWayBackIsDone(): void {
		global $wpdb;
		self::posts( array() );
		self::with_image( 'neu1', array() );
		list( $said, $click, $print ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::put( 'undo_all', $print );
		$whole = '1 new image stays on the live site. Before you delete it under Media, check whether you still need it.';
		self::assertStringContainsString( $whole, self::put( 'card' ) );
		$runs = self::put( 'click_runs', (string) $click['id'] );
		self::assertCount( 1, $runs );
		$there = max( array_column( array_filter( \AB_MCP_Sync_Run::steps( $runs[0] ), static fn( array $step ): bool => 'write' === $step['op'] ), 'seq' ) );
		$back  = \AB_MCP_Sync_Run::reverts_of( $runs[0] );
		self::assertCount( 1, $back );
		$gone  = array_values( array_filter( \AB_MCP_Sync_Run::steps( (int) $back[0]['run_id'] ), static fn( array $step ): bool => $there === (int) ( $step['parts']['forward_seq'] ?? 0 ) ) );
		$table = \AB_MCP_Sync_Schema::table( 'steps' );
		$forth = array(
			'run_id' => $runs[0],
			'seq'    => $there,
		);
		foreach ( array(
			'The step does not read.'             => array( $forth, array( 'result' => '{kaputt' ) ),
			'The step was closed as checked.'     => array( $forth, array( 'state' => 'unclear', 'result' => '{"closed_checked_by":1}' ) ),
			'The step is missing.'                => array( $forth, array( 'run_id' => 999999 ) ),
			'The step of the way back is unread.' => array( array( 'run_id' => (int) $back[0]['run_id'], 'seq' => (int) $gone[0]['seq'] ), array( 'result' => '{kaputt' ) ),
		) as $why => list( $where, $set ) ) {
			$was = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE run_id = %d AND seq = %d", $where['run_id'], $where['seq'] ), ARRAY_A );
			self::assertSame( 1, $wpdb->update( $table, $set, $where ), $why );
			$card = self::put( 'card' );
			self::assertStringNotContainsString( 'Before you delete', $card, $why );
			self::assertStringContainsString( 'could not be fully undone.', $card, $why );
			self::assertSame( 1, $wpdb->update( $table, array_intersect_key( $was, $set ), array_intersect_key( $set, $where ) + $where ), $why );
			self::assertStringContainsString( $whole, self::put( 'card' ), $why );
		}

		// A way back before that one that took nothing back: no writer here laid the pieces back then.
		$runs = \AB_MCP_Sync_Schema::table( 'runs' );
		$way  = (int) $back[0]['run_id'];
		$old  = array(
			$runs  => $wpdb->get_results( "SELECT * FROM `$runs` WHERE run_id = $way", ARRAY_A ),
			$table => $wpdb->get_results( "SELECT * FROM `$table` WHERE run_id = $way", ARRAY_A ),
		);
		foreach ( $old as $in => $rows ) {
			self::assertSame( count( $rows ), $wpdb->update( $in, array( 'run_id' => $way + 1 ), array( 'run_id' => $way ) ) );
			foreach ( $rows as $row ) {
				$row = 'revert' === ( $row['op'] ?? '' ) ? array( 'state' => 'skipped', 'result' => '{"unwritten":{"kind":"post","subtype":"post"}}' ) + $row : $row;
				self::assertSame( 1, $wpdb->insert( $in, $row ) );
			}
		}
		self::assertCount( 2, \AB_MCP_Sync_Run::reverts_of( $forth['run_id'] ) );
		self::assertStringContainsString( $whole, self::put( 'card' ), 'What the later one took back is back.' );
	}

	/**
	 * Prüft, a plugin that writes a field of its own as the new post is made,
	 * where the meta of the post does not read once right after it (an error
	 * of the database): the click stops, nothing after the post goes live.
	 * Sonst: red at f0ca99db, the error counts as a cause of the post alone,
	 * and the next one goes live.
	 */
	public function testAnErrorOfTheDatabaseAtAFieldOfThePluginStopsTheClick(): void {
		self::posts( array( 'neu1' => array(), 'neu2' => array() ) );
		$made = 0;
		$this->hook(
			'save_post_post',
			static function ( $id, $post, $update ) use ( &$made ): void {
				if ( ! $update && 'Neu1' === $post->post_title ) {
					update_post_meta( $id, 'eigen', 'live' );
					$made = $id;
				}
			}
		);
		// Only the read of the whole post that takes the field of the plugin into its target.
		$this->hook(
			'query',
			static function ( $sql ) use ( &$made ) {
				return $made > 0 && 0 === strpos( ltrim( (string) $sql ), 'SELECT meta_id' ) && false !== strpos( (string) $sql, "post_id = $made ORDER" )
					&& in_array( 'with_site', array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' ), true )
					? 'SELECT no_such_column FROM ' . $GLOBALS['wpdb']->postmeta . ' WHERE 0 = 1' : $sql;
			}
		);
		$GLOBALS['wpdb']->suppress_errors( true );
		self::click();
		$GLOBALS['wpdb']->suppress_errors( false );
		self::assertGreaterThan( 0, $made );
		self::assertSame( array( 'draft', 'live' ), self::here( 'neu1', 'eigen' ) );
		self::assertSame( array( '' ), self::here( 'neu2' ), 'Not live either.' );
	}

	/**
	 * Prüft, a rule of the live site that lets a field be changed but not
	 * added, and a plugin that writes another value into it as the post is
	 * made: the step changes it, as it may, and the post goes live.
	 * Sonst: red at f0ca99db, the step is asked for the right to add, and the
	 * post stays a draft.
	 */
	public function testAFieldThePluginWroteAsksTheRightToChangeNotToAdd(): void {
		self::posts( array( 'neu1' => array( '_farbe' => 'rot' ) ) );
		$this->hook( 'save_post_post', static fn( $id, $post, $update ) => $update ? null : update_post_meta( $id, '_farbe', 'blau' ) );
		$this->hook( 'auth_post_meta__farbe', static fn( $may, $key, $id, $user, $cap ) => 'edit_post_meta' === $cap );
		list( $said, $click ) = self::click();
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( $click ) );
		self::assertSame( array( 'publish', 'rot' ), self::here( 'neu1', '_farbe' ) );
	}
}
