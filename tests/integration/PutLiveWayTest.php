<?php
/**
 * The link under a sentence of «Takeover» that sends a person somewhere in
 * wp-admin of the live site (AB_MCP_Put_Live_Way): it looks like a button, leads
 * to the very place the sentence means and changes nothing. None where this
 * person may not go there, or what it leads to is not there.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Code;
use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Put_Live_Way;
use AB_MCP_Sync_Out;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use AB_MCP_Transfer_Held;
use AB_MCP_Transfer_View;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLivePluginSwitchTest.php';
require_once __DIR__ . '/PutLivePopupsTest.php';
require_once __DIR__ . '/PutLiveElementorTest.php';
require_once __DIR__ . '/SyncRemoveTest.php';
require_once __DIR__ . '/support/wpforms-lite.php';

final class PutLiveWayTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Open it on the live site';

	private const COPY = 'Open it on the copy';

	/** What the page says of the field of a_protected_page(). */
	private const PROTECTED = 'A plugin there protects the field "_regel", so everything stayed as it is. Please make this change directly on the live site.';

	/** What the link of every way says after its name, for whoever hears the page. */
	private const TAB = ' (opens in a new tab)';

	/** @var array[] The filters of a case, taken away after it. */
	private $hooks = array();

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		AB_MCP_IT_Code::start();
		wp_cache_flush();
	}

	protected function tearDown(): void {
		foreach ( $this->hooks as $hook ) {
			remove_filter( ...$hook );
		}
		$this->hooks = array();
		unset( $GLOBALS['_parent_pages'], $GLOBALS['menu'] );
		\AB_MCP_IT_WPForms::$pro = true;
		AB_MCP_Sync_Out::admit( null );
		AB_MCP_Put_Live::admit( null );
		AB_MCP_Sync_Pickup::cancel();
		$loader = AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/' . \AB_MCP_Preview_Protection::LOADER_FILE;
		if ( is_file( $loader ) ) {
			unlink( $loader );
		}
		AB_MCP_IT_Code::clear();
		self::of( 'leave_copy' );
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	private function hook( string $name, callable $callback, int $priority = 10 ): void {
		add_filter( $name, $callback, $priority, 9 );
		$this->hooks[] = array( $name, $callback, $priority );
	}

	/** Every way «Takeover» shows this person now, as the row it stands in, its name and where it leads. */
	private static function ways( string $html = '' ): array {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . ( '' === $html ? AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) : $html ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$out = array();
		foreach ( ( new \DOMXPath( $doc ) )->query( '//a[contains(@class, "ab-btn--ghost") and contains(@class, "ab-btn--sm")]' ) as $a ) {
			self::assertSame( array( '_blank', 'noopener' ), array( $a->getAttribute( 'target' ), $a->getAttribute( 'rel' ) ) );
			self::assertStringEndsWith( self::TAB, $a->textContent );
			$out[] = array( substr( trim( $a->textContent ), 0, -strlen( self::TAB ) ), $a->getAttribute( 'href' ) );
		}
		return $out;
	}

	/** A page of both sites, changed on the copy, whose field a rule of the live site protects: the click left it there. Its number. */
	private function a_protected_page(): int {
		$id = self::of( 'page_a', 'preise' );
		update_post_meta( $id, '_regel', 'alt' );
		self::of( 'a_copy' );
		$this->hook( 'auth_post_meta__regel', '__return_false' );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => 'Neu.' ) ),
				array( 'op' => 'update_meta', 'post' => $id, 'key' => '_regel', 'value' => 'neu' ),
			)
		);
		self::of( 'first_click' );
		self::assertSame( 'Wie am Anfang.', self::of( 'text_a', $id ) );
		return $id;
	}

	/** A helper of another case, by its class and name. */
	private static function by( string $test, string $helper, ...$args ) {
		return ( new \ReflectionMethod( $test, $helper ) )->invoke( null, ...$args );
	}

	/** One thing of the list «Stayed on the copy» as the page shows it: its links. */
	private static function shown( string $kind, string $subtype, $live, string $out ): array {
		return self::ways( '<section>' . AB_MCP_Transfer_View::stays_html( array( 'x' => array( 'kind' => $kind, 'subtype' => $subtype, 'live' => (string) $live, 'ref' => (string) $live, 'name' => 'x', 'why' => 'out', 'out' => $out ) ), array() ) . '</section>' );
	}

	/** The line of a click that ended, with what it left: its links. */
	private static function line( array $left ): array {
		$line = $left + array( 'id' => 'x', 'phase' => 'done', 'done' => 1, 'ended' => 1766150000, 'stop' => false, 'named' => array(), 'undo' => null, 'mine' => true );
		return self::ways( '<section>' . ( new \ReflectionMethod( AB_MCP_Transfer_View::class, 'put_line' ) )->invoke( null, $line ) . '</section>' );
	}

	/** One request of the browser of the administrator of A to where a link leads: the status and the page. */
	private static function opened( string $url ): array {
		list( $status, , $page ) = self::by( PutLivePluginSwitchTest::class, 'asks', substr( strtok( $url, '#' ), strlen( AB_MCP_IT_Sites::url( 'a' ) ) ) );
		return array( $status, $page );
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: a page stays as it is, as a plugin of the live site protects a
	 * field of it, and the sentence asks to change it there. The link under it
	 * leads to this very page in the editor of the live site, which opens.
	 * Sonst: the person looks for the page herself.
	 */
	public function testAPageAPluginProtectsHasTheWayToItsEditing(): void {
		$id   = $this->a_protected_page();
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$url  = admin_url( "post.php?post=$id&action=edit" );
		self::assertStringContainsString( self::PROTECTED, html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		// In the list and in the row of the page.
		self::assertSame( array( array( self::LIVE, $url ), array( self::LIVE, $url ) ), self::ways( $html ) );
		list( $status, $page ) = self::opened( $url );
		self::assertSame( 200, $status );
		self::assertStringContainsString( 'Preise', $page );
		self::assertStringContainsString( 'post-php', $page );
	}

	/**
	 * Prüft: without the right to change this very page, once it lies in the
	 * trash of the live site, and once it is deleted there, the sentence stands
	 * as before and has no link.
	 * Sonst: the link ends at an error of WordPress.
	 */
	public function testWithoutTheRightOrThePageThereIsNoLink(): void {
		$id    = $this->a_protected_page();
		$shown = static function (): array {
			wp_cache_flush();
			$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
			return array( str_contains( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ), self::PROTECTED ), self::ways( $html ) );
		};
		$never = static fn( $caps, $cap, $user, $args ) => 'edit_post' === $cap && $id === (int) ( $args[0] ?? 0 ) ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $never, 10, 4 );
		$this->hooks[] = array( 'map_meta_cap', $never, 10 );
		self::assertSame( array( true, array() ), $shown() );
		remove_filter( 'map_meta_cap', $never, 10 );
		self::assertCount( 2, $shown()[1] );
		wp_trash_post( $id );
		self::assertSame( array( true, array() ), $shown() );
		wp_delete_post( $id, true );
		self::assertSame( array( true, array() ), $shown() );
	}

	/**
	 * Prüft: the home page of the live site is deleted on the copy, and its
	 * posts page only a draft there. Both stay, and under the sentence of each
	 * one link leads to Settings → Reading, in the question as in the list.
	 */
	public function testTheHomePageHasTheWayToSettingsReading(): void {
		$home = self::by( SyncRemoveTest::class, 'on_a', 'page', 'startseite' );
		$blog = self::by( SyncRemoveTest::class, 'on_a', 'page', 'blog' );
		$goes = self::by( SyncRemoveTest::class, 'on_a', 'page', 'angebot' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );
		update_option( 'page_for_posts', $blog );
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		SyncRemoveTestClick::reset();
		self::by( SyncRemoveTest::class, 'a_copy' );
		self::by( SyncRemoveTest::class, 'with_the_click' );
		self::by( SyncRemoveTest::class, 'trashed_on_copy', $home );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $blog, 'post_status' => 'draft' ) ), array( 'op' => 'update_post', 'args' => array( 'ID' => $goes, 'post_content' => 'Neu.' ) ) ) );
		self::of( 'asked' );
		$way = array( 'Open Settings → Reading', admin_url( 'options-reading.php' ) );
		self::assertSame( array( $way ), self::ways( AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) ) );
		$list = self::ways();
		self::assertSame( array( $way ), array_values( array_unique( $list, SORT_REGULAR ) ) );
		self::assertCount( 3, $list, 'Two sentences of the list, and the row of the posts page.' );
	}

	/**
	 * Prüft: two categories deleted on the copy stay, as posts of the live site
	 * use them. In the question each has its own link to its own page.
	 * Sonst: the question names what a person does there, and only the list
	 * after the click has the way.
	 */
	public function testInTheQuestionEachThingThatStaysHasItsOwnWay(): void {
		$all  = array();
		$ways = array();
		foreach ( array( 'Rezepte', 'Reisen' ) as $name ) {
			$id = (int) wp_insert_term( $name, 'category' )['term_id'];

			$all[ "term-$id" ] = array( 'kind' => 'term', 'subtype' => 'category', 'live' => $id, 'line' => 'stays', 'why' => 'used' );
			$ways[]            = array( self::LIVE, AB_MCP_Put_Live_Way::url( 'term', 'category', $id ) );
		}
		self::assertStringContainsString( 'term.php', $ways[0][1] );
		self::assertNotSame( $ways[0], $ways[1] );
		$html = ( new \ReflectionMethod( AB_MCP_Transfer_View::class, 'put_trash' ) )->invoke( null, $all );
		self::assertSame( $ways, self::ways( '<section>' . $html . '</section>' ) );
	}

	/**
	 * Prüft: each thing that stays has the way to where a person changes it: a
	 * menu whose items changed to this very menu, a menu a theme switch left as
	 * well, or to the menus where it is not here; the widgets of an area to the
	 * widgets; what the site editor keeps to itself there; a category to its
	 * page, the default one to Settings → Writing. Of several things in one
	 * line none is chosen. A theme without menus has no way to them.
	 */
	public function testMenusWidgetsCategoriesAndTheEditorHaveTheirWays(): void {
		$menu  = (int) wp_create_nav_menu( 'Haupt' );
		$item  = (int) wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Kontakt', 'menu-item-url' => 'https://example.org/', 'menu-item-status' => 'publish' ) );
		$term  = (int) wp_insert_term( 'Aktionen', 'category' )['term_id'];
		$block = (int) wp_insert_post( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Vorlage' ) );
		$to    = admin_url( "nav-menus.php?action=edit&menu=$menu" );
		$of    = static fn( string $kind, string $subtype, int $live ): array => array( 'kind' => $kind, 'subtype' => $subtype, 'live' => (string) $live );
		add_theme_support( 'menus' );
		add_theme_support( 'widgets' );
		self::assertSame( array( array( 'Open the menus', $to ) ), self::shown( 'menu', '', $menu, 'menu_items' ) );
		self::assertSame( array( array( self::LIVE, $to ) ), self::shown( 'menu_item', '', $item, 'edited' ) );
		self::assertSame( array( array( self::LIVE, get_edit_term_link( $term, 'category' ) ) ), self::shown( 'term', 'category', $term, 'used' ) );
		self::assertSame( array( array( 'Open Settings → Writing', admin_url( 'options-writing.php' ) ) ), self::shown( 'term', 'category', $term, 'default' ) );
		self::assertSame( array( array( 'Open it in the editor', admin_url( "post.php?post=$block&action=edit" ) ) ), self::shown( 'post', 'wp_block', $block, 'site_changed' ) );
		self::assertSame( array(), self::shown( 'post', 'page', $block, 'comments' ), 'A sentence that sends nobody anywhere.' );
		self::assertSame(
			array( array( 'Open the widgets', admin_url( 'widgets.php' ) ), array( 'Open the menus', $to ), array( 'Open the menus', admin_url( 'nav-menus.php' ) ) ),
			self::line( array( 'behind' => array( array( 'widget_area', 'Fuss', 0 ), array( 'menu', 'Haupt', $menu ), array( 'menu', 'Neu', 0 ) ) ) )
		);
		self::assertSame( array( array( self::LIVE, get_edit_term_link( $term, 'category' ) ) ), self::line( array( 'still' => array( 'category “Aktionen”' ), 'where' => array( $of( 'term', 'category', $term ) ) ) ) );
		self::assertSame( array(), self::line( array( 'still' => array( 'a', 'b' ), 'where' => array( $of( 'term', 'category', $term ), $of( 'menu_item', '', $item ) ) ) ) );
		self::assertSame( array(), self::line( array( 'still' => array( 'category “Aktionen”' ) ) ), 'The line of a click of an earlier version.' );
		$this->hook( 'current_theme_supports-menus', '__return_false' );
		self::assertSame( array(), self::shown( 'menu', '', $menu, 'menu_items' ) );
	}

	/**
	 * Prüft: a page «Undo» brought back at another address, a menu something
	 * was removed from on the copy, and a page that needs an image both sites
	 * have apart each have the way to this very one; none a menu item that is
	 * in no menu any more, nor a page that is only on the copy.
	 */
	public function testWhatUndoMovedAndWhatWaitsHaveTheirWays(): void {
		$page  = self::of( 'page_a', 'team' );
		$menu  = (int) wp_create_nav_menu( 'Haupt' );
		$to    = array( array( self::LIVE, admin_url( "post.php?post=$page&action=edit" ) ) );
		$part  = static fn( string $method, array $of, ...$args ): array => self::ways( '<section>' . ( new \ReflectionMethod( AB_MCP_Transfer_View::class, $method ) )->invoke( null, $of, ...$args ) . '</section>' );
		$back  = static fn( string $at ): array => $part( 'not_back_html', array( array( 'at' => $at, 'kind' => 'post', 'live' => $page ) ) );
		$piece = static fn( int $live ): array => $part( 'piece_row', array( 'n' => 4, 'kind' => 'post', 'subtype' => 'page', 'ref' => '9', 'live' => $live, 'identity' => array( 'post_name' => 'team' ), 'action' => $live > 0 ? 'take_over' : 'create', 'form' => null, 'refused' => null, 'result' => null, 'held' => array( array( 'case' => 7, 'kind' => 'attachment', 'subtype' => '', 'id' => '8', 'name' => 'team.jpg' ) ) ), null, array() );
		self::assertSame( array( $to, array() ), array( $back( 'moved' ), $back( 'loose' ) ) );
		self::assertSame( array( $to, array() ), array( $piece( $page ), $piece( 0 ) ) );
		add_theme_support( 'menus' );
		$left = array( 'kind' => 'menu', 'subtype' => '', 'live' => (string) $menu, 'ref' => '7', 'name' => 'x', 'why' => 'part', 'parts' => array( array( 'kind' => 'menu_item', 'subtype' => '', 'live' => '0', 'ref' => '3', 'name' => 'Kontakt' ) ) );
		self::assertSame( array( array( self::LIVE, admin_url( "nav-menus.php?action=edit&menu=$menu" ) ) ), $part( 'stays_html', array( 'menu|7' => $left ), array() ) );
	}

	/**
	 * Prüft: a page of the copy opens a popup that is switched off on the live
	 * site: the link under its sentence opens this very popup there. In the
	 * answer to an assistant nothing says its number.
	 */
	public function testAPopupThatIsOffHasTheWayToIt(): void {
		register_post_type( 'popup', array( 'public' => false, 'show_ui' => true ) );
		add_shortcode( 'popup_trigger', '__return_empty_string' );
		try {
			self::by( PutLivePopupsTest::class, 'popup', 'a', 'Andere Aktion', '2026-10-01 08:00:00' );
			$popup = self::by( PutLivePopupsTest::class, 'popup', 'a', 'Sommeraktion', '2026-10-01 08:00:00' );
			self::of( 'a_copy' );
			self::by( PutLivePopupsTest::class, 'fields', 'a', $popup, array( 'enabled' => '0' ) );
			self::on_b( self::args( 'page', 'angebot', self::by( PutLivePopupsTest::class, 'opens', $popup ) ) );
			self::of( 'fetched' );
			$ways = array_filter( self::ways(), static fn( array $way ): bool => 'Open this popup' === $way[0] );
			self::assertSame( array( admin_url( "post.php?post=$popup&action=edit" ) ), array_values( array_unique( array_column( $ways, 1 ) ) ) );
			$source = (string) \AB_MCP_Sync_Anchor::active()['source_id'];
			$told   = \AB_MCP_Staging_Gate::as_person( static fn() => wp_json_encode( self::by( \AB_MCP_Sync_Report::class, 'page', \AB_MCP_Sync_Report::find( \AB_MCP_Sync_Report::mine(), $source ), null ) ) );
			self::assertStringContainsString( '"form":"popup_off"', $told );
			self::assertStringNotContainsString( '"popup":', $told );
		} finally {
			unregister_post_type( 'popup' );
			remove_shortcode( 'popup_trigger' );
		}
	}

	/**
	 * Prüft: an element of a page is switched off in Elementor on the live
	 * site: the link leads to the Element Manager of Elementor, where somebody
	 * switched it off there, else to the features in its settings, at the
	 * address Elementor gives.
	 */
	public function testAnElementThatIsOffHasTheWayToTheSettingsOfElementor(): void {
		$elementor = static fn( string $helper, ...$args ) => self::by( PutLiveElementorTest::class, $helper, ...$args );
		$elementor( 'elementor' );
		try {
			$id = $elementor( 'page', 'team', $elementor( 'tree', 'Alt' ) );
			$elementor( 'copy', 'a_copy' );
			$elementor( 'saved', $id, array( '_elementor_data' => $elementor( 'tree', 'Neu', array( 'button' => array( 'text' => 'Los' ) ) ) ) );
			update_option( 'elementor_disabled_elements', array( 'button' ) );
			$elementor( 'elementor', array( 'button' ) );
			self::of( 'fetched' );
			$way = static fn( string $page ): array => array( array( 'Open the settings of Elementor', admin_url( 'admin.php?page=' . $page ) ) );
			$now = static fn(): array => array_values( array_unique( self::ways(), SORT_REGULAR ) );
			self::assertStringContainsString( 'is switched off in Elementor on the live site', $elementor( 'stays_with', 'team' ) );
			self::assertSame( $way( 'elementor-element-manager' ), $now() );
			delete_option( 'elementor_disabled_elements' );
			self::assertSame( $way( 'elementor#tab-experiments' ), $now() );
			$own = new class() {
				public static function get_settings_tab_url( $tab ): string {
					return admin_url( "admin.php?page=elementor-settings#tab-$tab" );
				}
			};
			class_alias( get_class( $own ), 'Elementor\Settings' );
			self::assertSame( $way( 'elementor-settings#tab-experiments' ), $now() );
			\Elementor\Plugin::$instance = null;
			self::assertSame( array(), self::by( self::class, 'ways', '<section>' . \AB_MCP_Put_Live_Way::button( \AB_MCP_Put_Live_Way::ELEMENTOR ) . '</section>' ) );
		} finally {
			\Elementor\Plugin::$instance = null;
			delete_option( 'elementor_disabled_elements' );
		}
	}

	/**
	 * Two pages of the copy whose address an image of the live site has: one of
	 * both sites that got it on the copy, and a new one. The click left both.
	 *
	 * @param array $over What the new one has of its own.
	 * @return int[] Their numbers on the copy.
	 */
	private static function pages_whose_address_is_taken( array $over = array() ): array {
		$old = self::of( 'page_a', 'alt' );
		self::of( 'a_copy' );
		foreach ( array( 'belegt', 'besetzt' ) as $slug ) {
			self::upload_a( 'bild-' . $slug . '.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 9, 90, 200 ) ), array( 'post_name' => $slug ) );
		}
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $old, 'post_name' => 'besetzt' ) ) ) );
		$new = self::on_b( self::args( 'page', 'belegt', 'Neu.', $over ) );
		self::of( 'first_click' );
		return array( $old, $new );
	}

	/** The way to a page of the copy, in wp-admin of the address this site is connected with. */
	private static function on_the_copy( int $id ): array {
		return array( self::COPY, PutLiveCopyTest::COPY . "/wp-admin/post.php?post=$id&action=edit" );
	}

	/** The link of a way by itself. */
	private static function link( string $way, array $one = array() ): array {
		return self::ways( '<section>' . AB_MCP_Put_Live_Way::button( $way, $one ) . '</section>' );
	}

	/**
	 * Prüft: the address of a page is taken on the live site, and the sentence
	 * asks for another one on the copy. The link under it leads to the editing
	 * of this very page there, for a new page as for one of both sites; whoever
	 * is not signed in on the copy signs in first and comes to it then.
	 * Sonst: the person looks for the page on the copy herself.
	 */
	public function testAPageWhoseAddressIsTakenHasTheWayToItOnTheCopy(): void {
		list( $old, $new ) = self::pages_whose_address_is_taken();
		$html              = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$text              = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		self::assertStringContainsString( 'Its address "belegt" is not free there', $text );
		self::assertStringContainsString( 'Its address "besetzt" is not free there', $text );
		// Each in the list and in its row.
		$ways = array( self::on_the_copy( $old ), self::on_the_copy( $old ), self::on_the_copy( $new ), self::on_the_copy( $new ) );
		self::assertEqualsCanonicalizing( $ways, self::ways( $html ) );
		$path   = substr( self::on_the_copy( $new )[1], strlen( PutLiveCopyTest::COPY ) );
		$answer = wp_remote_get( AB_MCP_IT_Sites::url( 'b', $path ), array( 'redirection' => 0, 'timeout' => 60, 'headers' => array( 'X-Forwarded-Proto' => 'https' ) ) );
		self::assertSame( 302, wp_remote_retrieve_response_code( $answer ) );
		parse_str( (string) wp_parse_url( (string) wp_remote_retrieve_header( $answer, 'location' ), PHP_URL_QUERY ), $asks );
		self::assertStringEndsWith( $path, $asks['redirect_to'] ?? '' );
	}

	/**
	 * Prüft: the row of a page both sites changed knows its number on the copy,
	 * so that a sentence in it that sends the person there has the link as well.
	 */
	public function testAPageBothSitesChangedHasTheWayToItOnTheCopy(): void {
		$id = self::of( 'page_a', 'zwei' );
		self::of( 'a_copy' );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Neu auf Live.' ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => 'Neu auf der Kopie.' ) ) ) );
		self::of( 'fetched' );
		$rows = array_values( array_filter( AB_MCP_Transfer::view()['entrance']['unpaired']['rows'], static fn( array $row ): bool => $id === $row['live'] ) );
		self::assertCount( 1, $rows );
		self::assertSame( 'choose', $rows[0]['why'] );
		self::assertSame( array( self::on_the_copy( $id ) ), self::link( AB_MCP_Put_Live_Way::COPY, $rows[0] ) );
	}

	/**
	 * Prüft: the address of the way to the copy is that of the connection
	 * alone. A page of the copy that names another website as its own (guid)
	 * has the way to the copy, with its number and nothing else of what the
	 * copy says. No link where the pair names another address than the one
	 * whose key a person confirmed, where the copy answered with another key,
	 * and where WordPress of this site lies in a folder of its own, so that
	 * where it lies on the copy is not known.
	 * Sonst: a copy sends the person to another website, or the link ends at
	 * a page that is not there.
	 */
	public function testTheWayToTheCopyHasTheAddressOfTheConnectionAlone(): void {
		list( $old, $new ) = self::pages_whose_address_is_taken( array( 'guid' => 'https://fremd.example/?page_id=9' ) );
		$html              = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		self::assertContains( self::on_the_copy( $new ), self::ways( $html ) );
		self::assertStringNotContainsString( 'fremd.example', $html );
		$one = array( 'kind' => 'post', 'subtype' => 'page', 'ref' => (string) $new, 'live' => 0 );
		$now = static fn( array $over = array() ): array => self::link( AB_MCP_Put_Live_Way::COPY, $over + $one );
		self::assertSame( array( self::on_the_copy( $new ) ), $now() );
		self::assertSame( array( self::on_the_copy( $new ) ), $now( array( 'ref' => $new . '@fremd.example/?x=' ) ) );
		self::assertSame( array( array(), array(), array() ), array( $now( array( 'ref' => 'https://fremd.example' ) ), $now( array( 'kind' => 'option', 'ref' => 'home' ) ), $now( array( 'subtype' => 'wp_template' ) ) ) );

		$apart = static fn(): string => PutLiveCopyTest::COPY . '/wp';
		add_filter( 'option_siteurl', $apart );
		self::assertSame( array(), $now() );
		remove_filter( 'option_siteurl', $apart );
		self::assertCount( 1, $now() );
		self::by( AB_MCP_Sync_Pickup::class, 'keep_lost', 'key' );
		self::assertSame( array( 'key', array() ), array( AB_MCP_Sync_Pickup::lost(), $now() ) );
		self::by( AB_MCP_Sync_Pickup::class, 'keep_lost', '' );
		self::assertCount( 1, $now() );
		self::assertFalse( is_wp_error( \AB_MCP_Staging::save( 'production', 'https://fremd.example', 'staging', get_current_user_id(), 'form' ) ) );
		wp_cache_flush();
		self::assertSame( array(), $now() );
	}

	/**
	 * Prüft: an image whose file did not come along and a page an image of
	 * which did not have the way to themselves on the copy; a navigation a
	 * block without a menu of its own would show the way to the editor there;
	 * a widget WordPress took out on the copy, that to the widgets there, and
	 * only where something else of its area waits for it. A plugin and a theme
	 * whose old version went back at once, as the new one broke the live site,
	 * have the way to the plugins and the themes there, and their sentence comes
	 * before any other reason they stay for.
	 */
	public function testAnImageANavigationAndAWidgetHaveTheirWaysOnTheCopy(): void {
		self::by( SyncRemoveTest::class, 'a_copy' );
		self::by( SyncRemoveTest::class, 'with_the_click' );
		$part  = static fn( string $method, array $of, ...$args ): array => self::ways( '<section>' . ( new \ReflectionMethod( AB_MCP_Transfer_View::class, $method ) )->invoke( null, $of, ...$args ) . '</section>' );
		$piece = static fn( string $kind, string $subtype, array $refused ): array => $part( 'piece_row', array( 'n' => 4, 'kind' => $kind, 'subtype' => $subtype, 'ref' => '9', 'live' => 0, 'identity' => array( 'post_name' => 'team' ), 'action' => 'create', 'form' => null, 'refused' => $refused, 'result' => null, 'held' => array() ), null, array() );
		self::assertSame( array( self::on_the_copy( 9 ) ), $piece( 'attachment', '', array( 'code' => 'x', 'text' => '', 'file' => 'team.jpg' ) ) );
		self::assertSame( array( self::on_the_copy( 9 ) ), $piece( 'post', 'page', array( 'code' => 'x', 'text' => '', 'image' => true ) ) );
		$stays = static fn( array $one ): array => $part( 'stays_html', array( 'x' => $one + array( 'subtype' => '', 'live' => '0', 'ref' => '12', 'name' => 'x', 'why' => '' ) ), array() );
		self::assertSame( array( array( 'Open the editor on the copy', PutLiveCopyTest::COPY . '/wp-admin/site-editor.php' ) ), $stays( array( 'kind' => 'post', 'subtype' => 'wp_navigation', 'held' => array( 'lock' => 'post:navigation_fallback', 'facts' => array() ) ) ) );
		$back = array( 'lock' => AB_MCP_Transfer_Held::BROKE, 'facts' => array() );
		self::assertSame( array( array( self::COPY, PutLiveCopyTest::COPY . '/wp-admin/plugins.php' ) ), $stays( array( 'kind' => 'plugin', 'ref' => 'acme/acme.php', 'held' => $back ) ) );
		self::assertSame( array( array( self::COPY, PutLiveCopyTest::COPY . '/wp-admin/themes.php' ) ), $stays( array( 'kind' => 'theme', 'ref' => 'acme', 'why' => 'both', 'held' => $back ) ) );
		$said = new \ReflectionMethod( AB_MCP_Transfer_View::class, 'stays_text' );
		foreach ( array( '', 'both', 'differs', 'switch', 'pro' ) as $why ) {
			self::assertStringStartsWith( 'With the new version, the live site showed an error, so AlphaBridge put the previous version back at once.', $said->invoke( null, 'x', array( 'kind' => 'plugin', 'ref' => 'acme/acme.php', 'live' => '0', 'name' => 'Acme', 'why' => $why, 'held' => $back ), array() ), $why );
		}
		// Another plugin that needs it waits for it, and is not sent to the live site.
		$more = static fn( array $base, string $why = '' ): string => html_entity_decode( AB_MCP_Transfer_View::stays_html( array_map( static fn( array $one ): array => $one + array( 'kind' => 'plugin', 'subtype' => '', 'live' => '0', 'name' => '', 'why' => $why ), array( 'a' => $base + array( 'ref' => 'acme/acme.php' ), 'b' => array( 'ref' => 'acme-more/acme-more.php', 'needs' => array( 'other', 'acme' ) ) ) ), array() ), ENT_QUOTES );
		self::assertStringContainsString( 'It needs the plugin “acme/acme.php”, which stays on the copy. It can only go live once that one is live.', $more( array( 'held' => $back ) ) );
		self::assertStringNotContainsString( 'do the same on the live site', $more( array( 'held' => $back ) ) );
		self::assertStringNotContainsString( 'It needs the plugin', $more( array() ) );
		foreach ( array( 'both', 'differs', 'gone' ) as $why ) {
			self::assertStringContainsString( 'It needs the plugin', $more( array( 'held' => $back ), $why ), 'Never the advice to do it on the live site.' );
		}
		self::assertStringNotContainsString( 'It needs the plugin', $more( array( 'held' => $back ), 'switch' ), 'Turned off on the copy it does not go live.' );
		$area = static fn( bool $alone ): array => $stays( array( 'kind' => 'widget_area', 'live' => 'sidebar-1', 'ref' => 'sidebar-1', 'why' => 'struck', 'struck' => array( 'alone' => $alone, 'widgets' => array( 'acme-2' ) ) ) );
		self::assertSame( array( array( 'Open the widgets on the copy', PutLiveCopyTest::COPY . '/wp-admin/widgets.php' ) ), $area( false ) );
		self::assertSame( array(), $area( true ) );
	}

	/**
	 * Prüft: two settings of the theme changed on the copy stay there, and the
	 * sentence sends the person to Appearance → Customize. One link under it
	 * leads there, and WordPress opens the Customizer; without the right to it
	 * there is none, and none under the sentence that asks for the same version
	 * of the theme on both sites.
	 * Sonst: the person looks for the menu, which a block theme does not show.
	 */
	public function testTheSettingsOfTheThemeHaveTheWayToTheCustomizer(): void {
		set_theme_mod( 'zz_farbe', 'rot' );
		set_theme_mod( 'zz_rand', 'rot' );
		self::by( SyncRemoveTest::class, 'a_copy' );
		self::by( SyncRemoveTest::class, 'with_the_click' );
		self::b( array( array( 'op' => 'theme_mod', 'name' => 'zz_farbe', 'value' => 'gelb' ), array( 'op' => 'theme_mod', 'name' => 'zz_rand', 'value' => 'gelb' ) ) );
		self::of( 'fetched' );
		$html = AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		$way  = array( array( 'Open the Customizer', admin_url( 'customize.php' ) ) );
		self::assertStringContainsString( 'under Appearance → Customize.', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		self::assertSame( $way, self::ways( $html ) );
		list( $status, $page ) = self::opened( $way[0][1] );
		self::assertSame( array( 200, true ), array( $status, str_contains( $page, 'wp-customizer' ) ) );
		$stays = static fn( array $held ): array => self::ways( '<section>' . AB_MCP_Transfer_View::stays_html( array( 'x' => array( 'kind' => 'theme_mod', 'subtype' => '', 'live' => '0', 'ref' => 'zz_farbe', 'name' => '', 'why' => 'theme', 'held' => $held ) ), array() ) . '</section>' );
		self::assertSame( $way, $stays( array( 'lock' => 'theme_mod:not_offered', 'facts' => array() ) ) );
		self::assertSame( array(), $stays( array( 'lock' => \AB_MCP_Transfer_Held::VERSION, 'facts' => array( 'theme' => 'Twenty Twenty-Five' ) ) ) );
		self::assertSame( $way, $stays( array( 'lock' => \AB_MCP_Transfer_Held::UNOFFERED, 'facts' => array() ) ) );
		$this->hook( 'user_has_cap', static fn( array $all ): array => array( 'edit_theme_options' => false ) + $all );
		self::assertSame( array(), $stays( array() ) );
	}

	/** The pages a plugin registers in wp-admin, each slug with the right it asks for, as WordPress has them once the menu stands. */
	private function pages_of_plugins( array $pages ): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		foreach ( $pages as $slug => $right ) {
			add_menu_page( $slug, $slug, $right, $slug, '__return_empty_string' );
		}
	}

	/**
	 * Prüft: settings of Yoast SEO and of Rank Math stay on the copy, and the
	 * sentence sends the person to them in the same plugin: one link leads to
	 * the page this plugin has for them here. None where the plugin does not
	 * run here or this person may not go there, under a sentence that asks for
	 * something else first, and for a plugin the list does not have.
	 */
	public function testTheSettingsOfAPluginHaveTheWayToItsPage(): void {
		$stays = static fn( string $ref, string $lock = '' ): array => self::ways( '<section>' . AB_MCP_Transfer_View::stays_html( array( 'x' => array( 'kind' => 'plugin_settings', 'subtype' => '', 'live' => $ref, 'ref' => $ref, 'name' => '', 'why' => 'plugin_settings', 'held' => array( 'lock' => $lock, 'facts' => array() ) ) ), array() ) . '</section>' );
		$all   = static fn(): array => array( $stays( 'wordpress-seo/stays' ), $stays( 'wordpress-seo', 'plugin_settings:x' ), $stays( 'seo-by-rank-math/stays' ), $stays( 'seo-by-rank-math', 'plugin_settings:x' ) );
		self::assertSame( array( array(), array(), array(), array() ), $all(), 'No plugin runs here.' );
		$this->pages_of_plugins( array( 'wpseo_page_settings' => 'manage_options', 'rank-math-options-titles' => 'manage_options', 'other-seo' => 'manage_options' ) );
		$yoast = array( array( 'Open the settings of Yoast SEO', admin_url( 'admin.php?page=wpseo_page_settings' ) ) );
		$rank  = array( array( 'Open the settings of Rank Math SEO', admin_url( 'admin.php?page=rank-math-options-titles' ) ) );
		self::assertSame( array( $yoast, $yoast, $rank, $rank ), $all() );
		self::assertSame( array( array(), array(), array() ), array( $stays( 'wordpress-seo', \AB_MCP_Sync_Plugin_Settings::LOCK_VERSION ), $stays( 'wordpress-seo', \AB_MCP_Sync_Plugin_Settings::LOCK_OFF ), $stays( 'other-seo' ) ) );
	}

	/**
	 * Prüft: the question says that the messages of a form still go to the
	 * address of the live site, and where to change it: the link under it opens
	 * this very form in its plugin, one of Contact Form 7 as one of WPForms.
	 * None under the sentence that sends nobody anywhere, for a form that is
	 * not here or in the trash, without the right to it, and in a question of
	 * an earlier version.
	 */
	public function testAFormWhoseMessagesStayHasTheWayToIt(): void {
		\AB_MCP_IT_WPForms::$pro = false;
		$cf7   = (int) wp_insert_post( array( 'post_type' => 'wpcf7_contact_form', 'post_status' => 'publish', 'post_title' => 'Kontakt' ) );
		$wp    = (int) wp_insert_post( array( 'post_type' => 'wpforms', 'post_status' => 'publish', 'post_title' => 'Anfrage' ) );
		$asks  = static fn( array $over ): array => self::ways( '<section>' . ( new \ReflectionMethod( AB_MCP_Transfer_View::class, 'mails_html' ) )->invoke( null, array( $over + array( 'name' => 'Kontakt', 'to' => array( 'info@example.org' ), 'stays' => true ) ) ) . '</section>' );
		$first = array( 'type' => 'wpcf7_contact_form', 'live' => $cf7 );
		$this->hook( 'user_has_cap', static fn( array $all ): array => $all + array( 'wpcf7_edit_contact_form' => true ) );
		self::assertSame( array(), $asks( $first ), 'The plugin does not run here.' );
		$this->pages_of_plugins( array( 'wpcf7' => 'manage_options', 'wpforms-builder' => 'manage_options' ) );
		self::assertSame( array( array( 'Open this form', admin_url( "admin.php?page=wpcf7&post=$cf7&action=edit" ) ) ), $asks( $first ) );
		self::assertSame( array( array( 'Open this form', admin_url( "admin.php?page=wpforms-builder&view=settings&form_id=$wp" ) ) ), $asks( array( 'type' => 'wpforms', 'live' => $wp ) ) );
		self::assertSame( array( array(), array(), array(), array() ), array( $asks( array( 'stays' => false ) + $first ), $asks( array( 'live' => 0 ) + $first ), $asks( array( 'live' => $wp ) + $first ), $asks( array() ) ) );
		$this->hook( 'user_has_cap', static fn( array $all ): array => array( 'wpcf7_edit_contact_form' => false ) + $all, 20 );
		self::assertSame( array(), $asks( $first ) );
		wp_trash_post( $wp );
		self::assertSame( array(), $asks( array( 'type' => 'wpforms', 'live' => $wp ) ) );
	}
}
