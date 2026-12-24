<?php
/**
 * «Put this state live» with pages of the free Elementor
 * («klick-elementor»): on a real copy (PutLiveCopyTest) a person changes a
 * page and clicks once. Elementor itself is not here: the pages are stored
 * as it stores them (tests/fixtures/builders/elementor), which is all
 * AB_MCP_Sync_Elementor reads.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Elementor;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/elementor-plugin-stub.php';
require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';

final class PutLiveElementorTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** Contents of the block editor. */
	private const BLOCKS = '<!-- wp:paragraph --><p>Im Block-Editor geschrieben.</p><!-- /wp:paragraph -->';

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		self::elementor();
	}

	protected function tearDown(): void {
		\Elementor\Plugin::$instance  = null;
		post_type_exists( 'elementor_library' ) && unregister_post_type( 'elementor_library' );
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * «Elementor runs on the live site»: it knows every element but these, and
	 * makes the text of a page (plain()), or throws as it does.
	 */
	private static function elementor( array $unknown = array(), bool $throws = false ): void {
		defined( 'ELEMENTOR_VERSION' ) || define( 'ELEMENTOR_VERSION', '4.4.4' );
		$plugin                   = new \Elementor\Plugin();
		$plugin->elements_manager = new class( $unknown ) {
			public function __construct( private array $unknown ) {}
			public function get_element( string $type, ?string $widget = null ): ?object {
				return in_array( $widget ?? $type, $this->unknown, true ) ? null : $this;
			}
		};
		$plugin->db               = new class( $throws ) {
			public function __construct( private bool $throws ) {}
			public function get_plain_text_from_data( $data ): string {
				ob_start();
				echo 'Angefangen';
				if ( $this->throws ) {
					throw new \Error( 'A widget broke.' );
				}
				ob_end_clean();
				return PutLiveElementorTest::plain( $data );
			}
		};
		$plugin->documents           = self::kits();
		\Elementor\Plugin::$instance = $plugin;
	}

	/** The documents of «Elementor»: a site kit whose controls have these defaults, as Elementor has its colours and fonts. */
	public static function kits(): object {
		return new class() {
			public function get( int $id ): self {
				return $this;
			}
			public function get_controls( string $key ): ?array {
				$default = array(
					'system_typography'   => array( array( '_id' => 'primary', 'title' => 'Primary', 'typography_font_family' => 'Roboto' ), array( '_id' => 'secondary', 'title' => 'Secondary', 'typography_font_family' => 'Roboto Slab' ) ),
					'page_title_selector' => 'h1.entry-title',
				)[ $key ] ?? null;
				return 'fremder_regler' === $key ? null : array( 'type' => 'x' ) + ( null === $default ? array() : array( 'default' => $default ) );
			}
		};
	}

	/**
	 * What «Elementor» here makes of a tree as the text of its page: its texts,
	 * and each image with its number and address in Base64, as the link of a
	 * gallery has them (Frontend::create_action_hash()).
	 */
	public static function plain( $tree ): string {
		$out = array();
		array_walk_recursive(
			$tree,
			static function ( $value, $key ) use ( &$out ): void {
				if ( in_array( $key, array( 'title', 'editor', 'text' ), true ) ) {
					$out[] = $value;
				} elseif ( in_array( $key, array( 'id', 'url' ), true ) && ( is_int( $value ) || str_contains( (string) $value, '/uploads/' ) ) ) {
					$out[] = '<a href="#box-' . base64_encode( (string) $value ) . '"></a>';
				}
			}
		);
		return implode( "\n", $out );
	}

	/** plain() of a tree as it is stored. */
	private static function text_of( string $tree ): string {
		return self::plain( json_decode( $tree, true ) );
	}

	/** A helper of PutLiveCopyTest, by its name; on a copy just made Elementor runs as on the live site. */
	private static function copy( string $helper, ...$args ) {
		$out = ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
		if ( 'a_copy' === $helper ) {
			self::elementor_b();
		}
		return $out;
	}

	/** «Elementor runs on the copy», in this version and without these elements, in every request to it; null: it is off there. */
	private static function elementor_b( ?string $version = '4.4.4', array $unknown = array() ): void {
		$file = self::copy( 'mu' );
		$code = explode( "// Elementor\n", (string) file_get_contents( $file ) )[0];
		$runs = "// Elementor\nrequire_once " . var_export( dirname( __DIR__ ) . '/elementor-plugin-stub.php', true ) . ";\ndefine( 'ELEMENTOR_VERSION', " . var_export( $version, true ) . " );\n"
			. "\\Elementor\\Plugin::\$instance = new \\Elementor\\Plugin();\n\\Elementor\\Plugin::\$instance->elements_manager = new class { public function get_element( \$type, \$widget = null ) { return in_array( \$widget ?? \$type, " . var_export( $unknown, true ) . ", true ) ? null : \$this; } };\n"
			. "\\Elementor\\Plugin::\$instance->documents = new class { public function get( \$id ) { return \$this; } public function get_controls( \$key ) { return 'fremder_regler' === \$key ? null : array( 'default' => " . var_export( array( 'system_typography' => self::kits()->get_controls( 'system_typography' )['default'], 'page_title_selector' => 'h1.entry-title' ), true ) . "[ \$key ] ?? null ); } };\n"
			. "\\Elementor\\Plugin::\$instance->db = new class { public function get_plain_text_from_data( \$data ) { return ''; } };\n";
		self::assertNotFalse( file_put_contents( $file, $code . ( null === $version ? '' : $runs ) ) );
	}

	/** Where a page of the copy stands on the page of the live site as staying there: its sentence; '' where it does not. */
	private static function stays_with( string $name ): string {
		foreach ( self::copy( 'stayed' ) as $said => $names ) {
			if ( array() !== array_filter( $names, static fn( string $one ): bool => str_contains( strtolower( $one ), '“' . $name . '”' ) ) ) {
				return (string) $said;
			}
		}
		return '';
	}

	/** A tree as Elementor stores it: a container with a heading, a text and more widgets (type => settings). */
	private static function tree( string $title, array $more = array() ): string {
		$widgets = array();
		foreach ( array( 'heading' => array( 'title' => $title ), 'text-editor' => array( 'editor' => '<p>Zürich, «' . $title . '» und "mehr".</p>' ) ) + $more as $type => $settings ) {
			$widgets[] = array( 'id' => substr( md5( $type ), 0, 7 ), 'elType' => 'widget', 'settings' => $settings, 'elements' => array(), 'widgetType' => $type );
		}
		return (string) wp_json_encode( array( array( 'id' => 'c0ffee1', 'elType' => 'container', 'settings' => array( 'background_color' => '#F4EFE6' ), 'elements' => $widgets, 'isInner' => false ) ) );
	}

	/** The fields of a page built with Elementor. */
	private static function built( string $tree ): array {
		return array( '_elementor_edit_mode' => 'builder', '_elementor_template_type' => 'wp-page', '_elementor_version' => '4.4.4', '_elementor_data' => $tree );
	}

	/** A page of A built with Elementor, before the copy is made: its id, the same on both sites. */
	private static function page( string $name, string $tree, string $content = '<h2>Abzug</h2>' ): int {
		$id = self::copy( 'page_a', $name, $content );
		foreach ( self::built( $tree ) as $key => $value ) {
			update_post_meta( $id, $key, wp_slash( $value ) );
		}
		return $id;
	}

	/** A page of the copy saved there: fields set, or taken away (null), and its contents. */
	private static function saved( int $id, array $meta, ?string $content = null ): void {
		$steps = array();
		foreach ( $meta as $key => $value ) {
			$steps[] = array( 'op' => null === $value ? 'delete_meta' : 'update_meta', 'post' => $id, 'key' => $key ) + ( null === $value ? array() : array( 'value' => $value ) );
		}
		self::b( $steps );
		if ( null !== $content ) {
			self::copy( 'edited', array( $id => $content ) );
		}
	}

	/** Fields of a page of A as they are stored now, and its contents last. */
	private static function on_a( int $id, string ...$keys ): array {
		wp_cache_flush();
		return array( ...array_map( static fn( string $key ): string => (string) get_post_meta( $id, $key, true ), $keys ), self::copy( 'text_a', $id ) );
	}

	/** Why the click left pages of the copy behind: id there => lock. */
	private static function refused(): array {
		$out = array();
		foreach ( self::copy( 'click' )['refused'] ?? array() as $key => $why ) {
			$out[ (int) substr( (string) $key, 5 ) ] = $why['lock'];
		}
		ksort( $out );
		return $out;
	}

	/** The locks of a page of the copy, as its line in the inventory names them: each its key and its at. */
	private static function locks_b( int $id ): array {
		$home = PutLiveCopyTest::COPY;
		$read = self::b( array( array( 'op' => 'canonical', 'kind' => 'post', 'ref' => $id, 'addresses' => array( 'home' => $home, 'siteurl' => $home ), 'as' => 'page' ) ) )['page'];
		return array_map( static fn( array $lock ): string => $lock['key'] . ' ' . $lock['at'], $read['locks'] );
	}

	/** A new image of a site: its id. */
	private static function image( string $site, string $name ): int {
		$bytes = self::jpeg( 60, 40, array( crc32( $name ) % 200, 90, 20 ) );
		return 'a' === $site ? self::upload_a( $name, 'image/jpeg', $bytes, array(), $name ) : self::upload_b( $name, 'image/jpeg', $bytes, array(), $name );
	}

	/** The post of A with this name (a file for an image): its id, 0 for none. */
	private static function found( string $name, string $type = 'page' ): int {
		$ids = get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'inherit' ), 'numberposts' => 1, 'fields' => 'ids' ) + ( 'page' === $type ? array( 'name' => $name ) : array( 'meta_key' => '_wp_attached_file', 'meta_value' => '2026/10/' . $name ) ) );
		return (int) ( $ids[0] ?? 0 );
	}

	/** An image as Elementor names it in a setting. */
	private static function media( int $id, string $file, string $site ): array {
		return array( 'url' => $site . '/wp-content/uploads/2026/10/' . $file, 'id' => $id, 'size' => '', 'alt' => '', 'source' => 'library' );
	}

	/** Elements in a container, stored as Elementor stores them. */
	private static function stored( array $elements, array $settings = array() ): string {
		return (string) wp_json_encode( array( array( 'id' => 'c0ffee1', 'elType' => 'container', 'settings' => $settings, 'elements' => $elements, 'isInner' => false ) ) );
	}

	/** A widget. */
	private static function widget( string $type, $settings = array() ): array {
		return array( 'id' => substr( md5( $type ), 0, 7 ), 'elType' => 'widget', 'settings' => $settings, 'elements' => array(), 'widgetType' => $type );
	}

	/**
	 * A page that names two images and a page in every way the widgets of
	 * before do: as an image, in a gallery and a carousel, behind the
	 * container, as an icon of its own, in a text (class and shortcode), and
	 * the page by its number and by its address; with an empty object and an
	 * empty list.
	 */
	private static function naming( int $one, int $two, int $goal, string $site ): string {
		return self::stored(
			array(
				self::widget( 'image', array( 'image' => self::media( $one, 'eins.jpg', $site ), 'link' => array( 'url' => $site . '/?page_id=' . $goal, 'is_external' => '', 'nofollow' => '' ) ) ),
				self::widget( 'image-gallery', array( 'wp_gallery' => array( array( 'id' => $one, 'url' => $site . '/wp-content/uploads/2026/10/eins.jpg' ), array( 'id' => (string) $two, 'url' => $site . '/wp-content/uploads/2026/10/zwei.jpg' ) ) ) ),
				self::widget( 'image-carousel', array( 'carousel' => array( array( 'id' => $two, 'url' => $site . '/wp-content/uploads/2026/10/zwei.jpg' ) ) ) ),
				self::widget( 'icon', array( 'selected_icon' => array( 'value' => array( 'url' => $site . '/wp-content/uploads/2026/10/zwei.jpg', 'id' => $two ), 'library' => 'svg' ) ) ),
				self::widget( 'text-editor', array( 'editor' => "<p>Zürich, «eins» und \"zwei\" 1/2 😀</p>\n<p><img class=\"wp-image-$one\" src=\"$site/wp-content/uploads/2026/10/eins.jpg\"></p>\n[gallery ids=\"$one,$two\"]" ) ),
				self::widget( 'button', array( 'text' => 'Los', 'link' => array( 'url' => $site . '/ziel/#team' ) ) ),
				self::widget( 'divider', new \stdClass() ),
				self::widget( 'spacer', array() ),
			),
			array( 'background_image' => self::media( $two, 'zwei.jpg', $site ), 'padding' => array( 'unit' => 'px', 'top' => '1', 'isLinked' => true ) )
		);
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, the whole way of a person: a page of a heading, a text and an
	 * image both sites have, changed on the copy, and a new one there; one
	 * click brings both, the tree byte for byte as Elementor stored it, and
	 * «Undo» brings the old one back.
	 * Sonst: red at 5a3c4463, every page of Elementor stays on the copy.
	 */
	public function testAPageOfTheFreeElementorGoesLive(): void {
		$old = self::tree( 'Alt' );
		$id  = self::page( 'team', $old );
		self::copy( 'a_copy' );
		$new = self::tree( 'Neu', array( 'button' => array( 'text' => 'Los' ) ) );
		self::saved( $id, array( '_elementor_data' => $new ), '<h2>Neuer Abzug</h2>' );
		self::on_b( self::args( 'page', 'ganz-neu', '<h2>Abzug</h2>', array( 'meta_input' => self::built( $new ) ) ) );

		self::assertSame( self::LIVE, self::copy( 'first_click' ), (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array(), self::refused() );
		self::assertSame( array( $new, 'builder', self::text_of( $new ) ), self::on_a( $id, '_elementor_data', '_elementor_edit_mode' ) );
		$made = get_posts( array( 'name' => 'ganz-neu', 'post_type' => 'page', 'post_status' => 'publish', 'fields' => 'ids' ) );
		self::assertCount( 1, $made );
		self::assertSame( array( $new, 'builder', self::text_of( $new ) ), self::on_a( (int) $made[0], '_elementor_data', '_elementor_edit_mode' ) );
		self::copy( 'undone' );
		self::assertSame( array( $old, 'builder', '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_data', '_elementor_edit_mode' ) );
	}

	/**
	 * Prüft, three pages changed on the copy the takeover does not bring (an
	 * element that names a sidebar of the site, HTML with a frame, a field of
	 * Elementor Pro): each stays with its lock, the live site keeps its
	 * version, and the plain page beside them goes live in the same click.
	 * Sonst: a page goes live that would look otherwise there, or the click
	 * ends at the first of them.
	 */
	public function testAPageOfElementorTheTakeoverDoesNotBringHoldsBackNoOther(): void {
		$ids = array();
		foreach ( array( 'leiste', 'rahmen', 'pro' ) as $name ) {
			$ids[ $name ] = self::page( $name, self::tree( 'Alt' ) );
		}
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::saved( $ids['leiste'], array( '_elementor_data' => self::tree( 'Neu', array( 'sidebar' => array( 'sidebar' => 'sidebar-1' ) ) ) ) );
		self::saved( $ids['rahmen'], array( '_elementor_data' => self::tree( 'Neu', array( 'html' => array( 'html' => '<iframe src="https://example.org/karte"></iframe>' ) ) ) ) );
		self::saved( $ids['pro'], array( '_elementor_data' => self::tree( 'Neu' ), '_elementor_pro_version' => '4.4.0' ) );
		self::copy( 'edited', array( $plain => 'Neu.' ) );

		self::copy( 'first_click' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		self::assertSame( array( 'leiste' => 'type:sidebar', 'rahmen' => 'html', 'pro' => 'pro' ), array_map( static fn( int $id ): string => str_replace( 'post:builder builder:elementor:', '', self::locks_b( $id )[0] ), $ids ) );
		foreach ( $ids as $name => $id ) {
			self::assertSame( array( self::tree( 'Alt' ), '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_data' ), $name );
		}
	}

	/**
	 * Prüft, a page only opened in Elementor (the mode, an empty tree) that is
	 * written in the block editor, and one whose tree the person emptied on
	 * the copy to write there: Elementor shows post_content for both, so both
	 * go live with it; the same page with nothing in post_content stays.
	 * Sonst: red at 5a3c4463, all three stay; or a page goes live empty.
	 */
	public function testAPageWithAnEmptyTreeGoesLiveWithItsContents(): void {
		$opened  = self::page( 'geoeffnet', '[]', self::BLOCKS );
		$emptied = self::page( 'geleert', self::tree( 'Alt' ) );
		$nothing = self::page( 'nichts', self::tree( 'Alt' ) );
		self::copy( 'a_copy' );
		$new = str_replace( 'geschrieben', 'geändert', self::BLOCKS );
		self::saved( $opened, array(), $new );
		self::saved( $emptied, array( '_elementor_data' => '[]' ), $new );
		self::saved( $nothing, array( '_elementor_data' => '[]' ), '' );

		self::copy( 'first_click' );
		self::assertSame( array( 'post:builder builder:elementor:empty' ), self::locks_b( $nothing ) );
		self::assertSame( array( '[]', $new ), self::on_a( $opened, '_elementor_data' ) );
		self::assertSame( array( '[]', $new ), self::on_a( $emptied, '_elementor_data' ) );
		self::assertSame( array( self::tree( 'Alt' ), '<h2>Abzug</h2>' ), self::on_a( $nothing, '_elementor_data' ) );
	}

	/**
	 * Prüft, a page the person took back to the block editor on the copy
	 * (Elementor deletes the mode there and leaves the tree): it goes live
	 * where the mode goes there too. Where the live site was changed
	 * meanwhile, nothing proves that the mode was taken away (keeping()), so
	 * it would stay, and Elementor would go on showing the old tree over the
	 * new contents: the page stays, also after «Yes».
	 * Sonst: the click says «Live», and the visitor sees the old page.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageTakenBackToTheBlockEditorGoesOnlyWithItsMode( bool $changed ): void {
		$id    = self::page( 'zurueck', self::tree( 'Alt' ) );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_edit_mode' => null ), self::BLOCKS );
		self::copy( 'edited', array( $plain => 'Neu.' ) );
		if ( $changed ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => 'Hier geändert' ) );
		}

		self::copy( 'first_click' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ), 'The other page goes in either case.' );
		self::assertSame( $changed ? array( 'builder', '<h2>Abzug</h2>' ) : array( '', self::BLOCKS ), self::on_a( $id, '_elementor_edit_mode' ) );
		self::assertSame( $changed ? array( $id => 'post:builder' ) : array(), self::refused() );
	}

	/**
	 * Prüft, a page with a centred paragraph of Elementor, taken back to the
	 * block editor on the copy: it goes live with its blocks, its old tree still
	 * stored under the mode that is off, and so does a later change of it. One
	 * whose old tree holds an element the takeover does not bring stays, as
	 * before, and the plain page goes live.
	 * Sonst: red at 0ce952a0, every page that was built with Elementor once
	 * stays for the tag of a paragraph nobody sees any more.
	 */
	public function testAnOldTreeIsReadAsThatOfAPageWithTheModeOn(): void {
		$tree  = static fn( string ...$more ): string => self::stored( array( self::widget( 'text-editor', array( 'editor' => '<p style="text-align: center;">Alt</p>' ) ), ...array_map( static fn( string $type ): array => self::widget( $type ), $more ) ) );
		$id    = self::page( 'zurueck', $tree() );
		$early = self::page( 'frueher', $tree() );
		$other = self::page( 'fremd', $tree( 'shortcode' ) );
		foreach ( array( $early, $other ) as $page ) {
			delete_post_meta( $page, '_elementor_edit_mode' );
		}
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_edit_mode' => null ), self::BLOCKS );
		self::copy( 'edited', array( $early => self::BLOCKS, $other => self::BLOCKS, $plain => 'Neu.' ) );

		self::assertSame( array(), self::locks_b( $id ) );
		self::assertSame( '*:html_outside_kses meta:_elementor_data', self::locks_b( $other )[0] ?? '' );
		self::copy( 'first_click' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		foreach ( array( $id, $early ) as $page ) {
			self::assertSame( array( '', $tree(), self::BLOCKS ), self::on_a( $page, '_elementor_edit_mode', '_elementor_data' ) );
		}
		self::assertSame( '<h2>Abzug</h2>', self::copy( 'text_a', $other ) );
		self::copy( 'undone' );
		self::assertSame( array( 'builder', $tree(), '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_edit_mode', '_elementor_data' ) );
	}

	/**
	 * Prüft, a page in the block editor whose old tree is another one on the
	 * copy: the click brings both, and what Elementor made of the old tree is
	 * gone with it. Once somebody opened the page with Elementor on the live
	 * site since (it turns the mode on), «Undo» leaves the whole of it.
	 * Sonst: red at 4909f7c1, «Undo» puts the old tree alone under the mode that
	 * is on now, and the new tree stands beside the styles of the old one.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testTheOldTreeOfAPageInTheBlockEditorBelongsToItToo( bool $opened ): void {
		$state = '_elementor_migrations_state_' . substr( md5( '_elementor_data' ), 0, 4 );
		$id    = self::page( 'frueher', self::tree( 'Alt' ) );
		delete_post_meta( $id, '_elementor_edit_mode' );
		update_post_meta( $id, $state, 'Live' );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ) ), self::BLOCKS );
		self::copy( 'first_click' );
		self::assertSame( array( '', self::tree( 'Neu' ), '', self::BLOCKS ), self::on_a( $id, '_elementor_edit_mode', '_elementor_data', $state ) );
		if ( $opened ) {
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		}
		self::copy( 'undone' );
		self::assertSame( $opened ? array( 'builder', self::tree( 'Neu' ), self::BLOCKS ) : array( '', self::tree( 'Alt' ), '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_edit_mode', '_elementor_data' ) );
	}

	/** The HTML of the widget for it, and whether a page with it goes. */
	#[TestWith( array( '<p class="a">Text <strong>fett</strong> &amp; mehr<br></p>', '' ) )]
	#[TestWith( array( '<script>let a = 1;</script>', 'html' ) )]
	#[TestWith( array( '<script type="application/ld+json">{"a":1}</script>', 'html' ) )]
	#[TestWith( array( '<p>x</p><IFRAME src="https://example.org"></IFRAME>', 'html' ) )]
	#[TestWith( array( '<form action="/"><input name="s"></form>', 'html' ) )]
	#[TestWith( array( '<style>body{color:red}</style>', 'html' ) )]
	#[TestWith( array( '<svg viewBox="0 0 1 1"></svg>', 'html' ) )]
	#[TestWith( array( '<p>Abgeschnitten <a href="', 'html' ) )]
	public function testTheWidgetForHtmlGoesOnlyWithTagsOfTheCore( string $html, string $why ): void {
		$meta = array( array( 'meta_id' => 1, 'key' => '_elementor_data', 'value' => self::tree( 'Neu', array( 'html' => array( 'html' => $html ) ) ) ) );
		self::assertSame( $why, AB_MCP_Sync_Elementor::judge( array( 'post_content' => '' ), $meta ) );
	}

	/* ------------------------------------- numbers, links and addresses */

	/**
	 * Prüft, a page both sites have and a new one that name two new images
	 * and a new page in every way the widgets of before do, their numbers
	 * those of other images and of another page on the live site by then: one
	 * click brings them, every number that of the image and the page of the
	 * copy, every address that of the live site, and every other byte as
	 * Elementor stored it; so do the settings of the page. «Undo» brings the
	 * old tree back.
	 * Sonst: red at 379abc2b, the pages stay behind for a number nobody
	 * knows; or foreign images are live.
	 */
	public function testTheImagesAndLinksOfAPageAreThoseOfTheCopy(): void {
		$old = self::tree( 'Alt' );
		$id  = self::page( 'team', $old );
		self::copy( 'a_copy' );
		$here  = array( self::image( 'a', 'hier-eins.jpg' ), self::image( 'a', 'hier-zwei.jpg' ), self::copy( 'page_a', 'hier' ) );
		$there = array( self::image( 'b', 'eins.jpg' ), self::image( 'b', 'zwei.jpg' ), self::on_b( self::args( 'page', 'ziel', 'Das Ziel.' ) ) );
		self::assertSame( $here, $there, 'The case: one number, two objects.' );
		$look = static fn( int $two, string $site ): array => array( 'background_image' => self::media( $two, 'zwei.jpg', $site ), 'padding' => array( 'unit' => 'px', 'top' => '1' ) );
		$new  = self::naming( $there[0], $there[1], $there[2], PutLiveCopyTest::COPY );
		self::saved( $id, array( '_elementor_data' => $new, '_elementor_page_settings' => $look( $there[1], PutLiveCopyTest::COPY ) ) );
		self::on_b( self::args( 'page', 'ganz-neu', '<h2>Abzug</h2>', array( 'meta_input' => self::built( $new ) ) ) );

		self::assertSame( array(), self::locks_b( $id ) );
		$said = self::copy( 'first_click' );
		self::assertSame( array(), self::refused() );
		self::assertSame( self::LIVE, $said, (string) wp_json_encode( self::copy( 'click' ) ) );
		$now = array( self::found( 'eins.jpg', 'attachment' ), self::found( 'zwei.jpg', 'attachment' ), self::found( 'ziel' ) );
		self::assertSame( array(), array_intersect( $now, $there ), 'The case: the numbers part.' );
		$want = self::naming( $now[0], $now[1], $now[2], \AB_MCP_IT_Sites::url( 'a' ) );
		self::assertSame( $want, self::on_a( $id, '_elementor_data' )[0] );
		self::assertSame( $look( $now[1], \AB_MCP_IT_Sites::url( 'a' ) ), get_post_meta( $id, '_elementor_page_settings', true ) );
		self::assertSame( $want, self::on_a( self::found( 'ganz-neu' ), '_elementor_data' )[0] );
		self::copy( 'undone' );
		self::assertSame( array( $old, '' ), array_slice( self::on_a( $id, '_elementor_data', '_elementor_page_settings' ), 0, 2 ) );
	}

	/**
	 * Prüft, pages of the elements of Elementor 4, which store every number with
	 * its type: one that names a new image and a new page of the copy goes live
	 * with the numbers they have there; one whose image is deleted on the copy
	 * stays, and the live site keeps its version.
	 * Sonst: red at 0ce952a0, the first stays behind for a number nobody knows,
	 * and the second is live with a foreign image.
	 */
	public function testTheImagesAndLinksOfElementor4AreThoseOfTheCopy(): void {
		$id   = self::page( 'team', self::tree( 'Alt' ) );
		$gone = self::page( 'weg', self::tree( 'Alt' ) );
		self::copy( 'a_copy' );
		$here  = array( self::image( 'a', 'hier.jpg' ), self::image( 'a', 'auch-hier.jpg' ), self::copy( 'page_a', 'hier' ) );
		$there = array( self::image( 'b', 'eins.jpg' ), self::image( 'b', 'weg.jpg' ), self::on_b( self::args( 'page', 'ziel', 'Das Ziel.' ) ) );
		self::assertSame( $here, $there, 'The case: one number, two objects.' );
		$typed = static fn( string $type, $value ): array => array( '$$type' => $type, 'value' => $value );
		$new   = static function ( int $image, int $goal ) use ( $typed ): string {
			$one = static fn( string $type, array $settings ): array => array( 'id' => substr( md5( $type ), 0, 7 ), 'elType' => 'widget', 'settings' => $settings, 'elements' => array(), 'widgetType' => $type, 'styles' => array(), 'editor_settings' => array(), 'interactions' => array(), 'version' => '0.0' );
			return self::stored(
				array(
					$one( 'e-image', array( 'image' => $typed( 'image', array( 'src' => $typed( 'image-src', array( 'id' => $typed( 'image-attachment-id', $image ), 'url' => null ) ), 'size' => $typed( 'string', 'full' ) ) ) ) ),
					$one( 'e-button', array( 'link' => $typed( 'link', array( 'destination' => $typed( 'query', array( 'id' => $typed( 'number', $goal ), 'label' => $typed( 'string', 'Ziel' ) ) ), 'isTargetBlank' => null, 'tag' => $typed( 'string', 'a' ) ) ) ) ),
				)
			);
		};
		self::saved( $id, array( '_elementor_data' => $new( $there[0], $there[2] ) ) );
		self::saved( $gone, array( '_elementor_data' => $new( $there[1], $gone ) ) );
		self::b( array( array( 'op' => 'delete_post', 'post' => $there[1] ) ) );

		self::copy( 'first_click' );
		$now = array( self::found( 'eins.jpg', 'attachment' ), self::found( 'ziel' ) );
		self::assertSame( array(), array_intersect( $now, $there ), 'The case: the numbers part.' );
		self::assertSame( $new( ...$now ), self::on_a( $id, '_elementor_data' )[0], (string) wp_json_encode( self::refused() ) );
		self::assertSame( self::tree( 'Alt' ), self::on_a( $gone, '_elementor_data' )[0] );
		self::assertSame( array( 'post|' . $gone ), array_keys( self::copy( 'click' )['open'] ), 'It is named as still on the copy.' );
	}

	/**
	 * Prüft, a page of the live site in the block editor whose old tree the copy
	 * shows again as it is, with a link to a page somebody put in the trash of
	 * the live site after the report: it stays, since the tree would come to be
	 * seen with a dead link; so does a draft of Elementor the copy publishes.
	 * Sonst: red at 4909f7c1, only a field that differs is judged, and the page
	 * is live with it; the draft at ed1e5ca2.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testATreeThatComesToBeSeenIsJudgedAlsoWhereItIsTheSame( bool $draft ): void {
		$typed = static fn( string $type, $value ): array => array( '$$type' => $type, 'value' => $value );
		$goal  = self::copy( 'page_a', 'ziel' );
		$tree  = self::stored( array( array( 'id' => 'abcdef1', 'elType' => 'widget', 'settings' => array( 'link' => $typed( 'link', array( 'destination' => $typed( 'query', array( 'id' => $typed( 'number', $goal ), 'label' => $typed( 'string', 'Ziel' ) ) ), 'isTargetBlank' => null, 'tag' => $typed( 'string', 'a' ) ) ) ), 'elements' => array(), 'widgetType' => 'e-button', 'styles' => array(), 'editor_settings' => array(), 'interactions' => array(), 'version' => '0.0' ) ) );
		$id    = self::page( 'wieder', $tree, self::BLOCKS );
		$draft ? wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ) : delete_post_meta( $id, '_elementor_edit_mode' );
		self::copy( 'a_copy' );
		$draft ? self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_status' => 'publish' ) ) ) ) : self::saved( $id, array( '_elementor_edit_mode' => 'builder' ), '<h2>Abzug</h2>' );
		self::copy( 'fetched' );
		self::copy( 'asked' );
		wp_trash_post( $goal );
		self::copy( 'yes' );
		self::assertSame( array( $draft ? 'builder' : '', $tree, self::BLOCKS ), self::on_a( $id, '_elementor_edit_mode', '_elementor_data' ), (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( $draft ? 'draft' : 'publish', get_post( $id )->post_status );
	}

	/**
	 * Prüft, links of Elementor 4 to a product, a kind the click does not bring:
	 * one that is the same product under its number on the live site (its kind
	 * and address) goes with its page; one that is new on the copy, whose number
	 * is another product there, and one deleted on the copy keep theirs.
	 * Sonst: red at 86de5011, no page with a link to a product goes live; or a
	 * link leads to a foreign one, since the number alone is the same.
	 */
	public function testALinkOfElementor4ToAProductGoesWhereItIsTheSameOne(): void {
		$product = static fn( string $name ): array => array( 'post_type' => 'produkt', 'post_title' => $name, 'post_name' => $name, 'post_status' => 'publish' );
		$both    = array( (int) wp_insert_post( $product( 'hut' ) ), (int) wp_insert_post( $product( 'weg' ) ) );
		$pages   = array();
		foreach ( array( 'selbes', 'neues', 'geloeschtes' ) as $name ) {
			$pages[ $name ] = self::page( $name, self::tree( 'Alt' ) );
		}
		self::copy( 'a_copy' );
		$new = self::on_b( $product( 'schal' ) );
		self::assertSame( (int) wp_insert_post( $product( 'schirm' ) ), $new, 'The case: one number, two products.' );
		$typed = static fn( string $type, $value ): array => array( '$$type' => $type, 'value' => $value );
		$link  = static fn( int $to ): string => self::stored( array( array( 'id' => 'abcdef1', 'elType' => 'widget', 'settings' => array( 'link' => $typed( 'link', array( 'destination' => $typed( 'query', array( 'id' => $typed( 'number', $to ), 'label' => $typed( 'string', 'Hut' ) ) ), 'isTargetBlank' => null, 'tag' => $typed( 'string', 'a' ) ) ) ), 'elements' => array(), 'widgetType' => 'e-button', 'styles' => array(), 'editor_settings' => array(), 'interactions' => array(), 'version' => '0.0' ) ) );
		foreach ( array( 'selbes' => $both[0], 'neues' => $new, 'geloeschtes' => $both[1] ) as $name => $to ) {
			self::saved( $pages[ $name ], array( '_elementor_data' => $link( $to ) ) );
		}
		self::b( array( array( 'op' => 'delete_post', 'post' => $both[1] ) ) );

		self::copy( 'first_click' );
		self::assertSame( $link( $both[0] ), self::on_a( $pages['selbes'], '_elementor_data' )[0], (string) wp_json_encode( self::copy( 'click' ) ) );
		foreach ( array( 'neues', 'geloeschtes' ) as $name ) {
			self::assertSame( self::tree( 'Alt' ), self::on_a( $pages[ $name ], '_elementor_data' )[0], $name );
			self::assertArrayHasKey( 'post|' . $pages[ $name ], self::copy( 'click' )['open'] + self::copy( 'click' )['refused'], $name );
		}
	}

	/**
	 * Prüft, a page that names an image deleted on the copy, and one whose
	 * number for an image is a page there: both stay, the live site keeps its
	 * version, and the plain page beside them goes live.
	 * Sonst: a page goes live with the number of the copy, a foreign image.
	 */
	public function testAPageThatNamesNoImageOfTheCopyStays(): void {
		$gone  = self::page( 'weg', self::tree( 'Alt' ) );
		$wrong = self::page( 'falsch', self::tree( 'Alt' ) );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$image = self::image( 'b', 'weg.jpg' );
		$named = static fn( int $id ): array => array( '_elementor_data' => self::stored( array( self::widget( 'image', array( 'image' => self::media( $id, 'weg.jpg', PutLiveCopyTest::COPY ) ) ) ) ) );
		self::saved( $gone, $named( $image ) );
		self::saved( $wrong, $named( $plain ) );
		self::b( array( array( 'op' => 'delete_post', 'post' => $image ) ) );
		self::copy( 'edited', array( $plain => 'Neu.' ) );

		self::copy( 'first_click' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		foreach ( array( $gone, $wrong ) as $id ) {
			self::assertSame( self::tree( 'Alt' ), self::on_a( $id, '_elementor_data' )[0] );
		}
		self::assertSame( 'post:field_unmapped', self::refused()[ $wrong ] ?? null );
	}

	/**
	 * Prüft, a number in a page that is a new image of the copy and another
	 * one here: as a distance, a size, a weight and a time of Elementor it
	 * names none, and the page goes live as it is; in a setting nobody knows
	 * here, or in the shortcode of a plugin, it may name that image, and the
	 * page stays.
	 * Sonst: red at 77572554, a page with an ordinary distance stays behind; or
	 * a field of an add-on names a foreign image on the live site.
	 */
	public function testANumberNobodyKnowsStaysAndADistanceGoes(): void {
		$ids = array();
		foreach ( array( 'abstand', 'fremd', 'kurzform' ) as $name ) {
			$ids[ $name ] = self::page( $name, self::tree( 'Alt' ) );
		}
		self::copy( 'a_copy' );
		$n = self::image( 'b', 'dort.jpg' );
		self::assertSame( self::image( 'a', 'hier.jpg' ), $n, 'The case: one number, two images.' );
		$new = array(
			'abstand'  => self::stored( array( self::widget( 'heading', array( 'title' => 'Neu', '_padding_mobile' => array( 'unit' => 'px', 'top' => (string) $n, 'isLinked' => false ), 'typography_font_size' => array( 'unit' => 'px', 'size' => $n, 'sizes' => array() ), 'typography_font_weight' => (string) $n, '_animation_delay' => $n ) ) ) ),
			'fremd'    => self::stored( array( self::widget( 'heading', array( 'title' => 'Neu', 'addon_image' => $n ) ) ) ),
			'kurzform' => self::stored( array( self::widget( 'text-editor', array( 'editor' => '<p>Siehe [foo id="' . $n . '"].</p>' ) ) ) ),
		);
		foreach ( $new as $name => $tree ) {
			self::saved( $ids[ $name ], array( '_elementor_data' => $tree ) );
		}

		self::copy( 'first_click' );
		self::assertSame( $new['abstand'], self::on_a( $ids['abstand'], '_elementor_data' )[0] );
		foreach ( array( 'fremd', 'kurzform' ) as $name ) {
			self::assertSame( self::tree( 'Alt' ), self::on_a( $ids[ $name ], '_elementor_data' )[0], $name );
			self::assertSame( '*:possible_reference', self::refused()[ $ids[ $name ] ] ?? null, $name );
		}
	}

	/**
	 * Prüft, the account of the live site may not store unfiltered HTML, so
	 * not write a field of a page builder: a page of Elementor changed on the
	 * copy and one taken back to the block editor there stay with the lock of
	 * the builder, and the plain page goes live.
	 * Sonst: red at 77572554, the click stops at the first of them, at every
	 * click again.
	 */
	public function testWithoutTheRightToUnfilteredHtmlOnlyThePagesOfElementorStay(): void {
		$page  = self::page( 'team', self::tree( 'Alt' ) );
		$back  = self::page( 'zurueck', self::tree( 'Alt' ) );
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		self::saved( $page, array( '_elementor_data' => self::tree( 'Neu' ) ) );
		self::saved( $back, array( '_elementor_edit_mode' => null ), self::BLOCKS );
		self::copy( 'edited', array( $plain => 'Neu.' ) );
		$deny = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		kses_init();
		try {
			self::copy( 'first_click' );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
			kses_init();
		}
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		self::assertSame( array( $back => 'post:builder_right' ), self::refused(), 'The other one stays before the click.' );
		self::assertSame( array( self::tree( 'Alt' ), 'builder' ), array( self::on_a( $page, '_elementor_data' )[0], self::on_a( $back, '_elementor_edit_mode' )[0] ) );
	}

	/* --------------------------- what Elementor makes, and the whole page */

	/**
	 * Prüft, the text Elementor keeps of a page in post_content: that of the
	 * copy never comes along, whatever stands in it (an icon as svg, the number
	 * and address of the copy inside Base64, where no rewriting reaches them);
	 * the live site makes its own from the tree with its own
	 * numbers, the same for a page there and for a new one, which was a draft
	 * first. «Undo» brings the old text back.
	 * Sonst: red at c821b6cd, the number and address of an image of the copy
	 * stand in the page of the live site.
	 */
	public function testTheTextOfAPageIsMadeOnTheLiveSite(): void {
		$old = self::tree( 'Alt' );
		$id  = self::page( 'team', $old );
		self::copy( 'a_copy' );
		$here  = self::image( 'a', 'hier.jpg' );
		$there = self::image( 'b', 'eins.jpg' );
		self::assertSame( $here, $there, 'The case: one number, two images.' );
		$new  = static fn( int $image, string $site ): string => self::stored( array( self::widget( 'heading', array( 'title' => 'Neu' ) ), self::widget( 'image-gallery', array( 'wp_gallery' => array( array( 'id' => $image, 'url' => $site . '/wp-content/uploads/2026/10/eins.jpg' ) ) ) ) ) );
		$tree = $new( $there, PutLiveCopyTest::COPY );
		$text = self::text_of( $tree ) . "\n<svg viewBox=\"0 0 1 1\"><path d=\"M0 0\"></path></svg>";
		self::saved( $id, array( '_elementor_data' => $tree ), $text );
		self::on_b( self::args( 'page', 'ganz-neu', $text, array( 'meta_input' => self::built( $tree ) ) ) );

		self::assertSame( array(), self::locks_b( $id ) );
		self::assertSame( self::LIVE, self::copy( 'first_click' ), (string) wp_json_encode( self::copy( 'click' ) ) );
		$want = $new( self::found( 'eins.jpg', 'attachment' ), \AB_MCP_IT_Sites::url( 'a' ) );
		self::assertStringContainsString( base64_encode( (string) self::found( 'eins.jpg', 'attachment' ) ), self::text_of( $want ) );
		foreach ( array( $id, self::found( 'ganz-neu' ) ) as $page ) {
			self::assertSame( array( $want, self::text_of( $want ) ), self::on_a( $page, '_elementor_data' ) );
		}
		self::copy( 'undone' );
		self::assertSame( array( $old, '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_data' ) );
	}

	/**
	 * Prüft, a live site where Elementor does not run, does not have an element
	 * of the page, or breaks as it makes the text of it: the page stays as it
	 * is, a new one is not made, and the plain page goes live.
	 * Sonst: red at c821b6cd, the page is live without its design, or without
	 * the element; and at daeeed53, the click stops at the page whose text
	 * breaks off, at every click again, where it comes before the plain one.
	 */
	#[TestWith( array( 'aus' ) )]
	#[TestWith( array( 'Element fehlt' ) )]
	#[TestWith( array( 'bricht ab' ) )]
	public function testAPageElementorCannotShowOnTheLiveSiteStays( string $case ): void {
		$id    = self::page( 'team', self::tree( 'Alt' ) );
		$plain = self::copy( 'page_a', 'zuletzt' );
		self::copy( 'a_copy' );
		$new = self::tree( 'Neu', array( 'button' => array( 'text' => 'Los' ) ) );
		self::saved( $id, array( '_elementor_data' => $new ) );
		self::on_b( self::args( 'page', 'ganz-neu', 'Abzug', array( 'meta_input' => self::built( $new ) ) ) );
		self::copy( 'edited', array( $plain => 'Neu.' ) );
		self::elementor( 'Element fehlt' === $case ? array( 'button' ) : array(), 'bricht ab' === $case );
		if ( 'aus' === $case ) {
			\Elementor\Plugin::$instance = null;
		}
		$level = ob_get_level();

		self::assertSame( self::LIVE, self::copy( 'first_click' ) );
		self::assertSame( $level, ob_get_level(), 'What Elementor began to print is closed.' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		self::assertSame( array( self::tree( 'Alt' ), '<h2>Abzug</h2>' ), self::on_a( $id, '_elementor_data' ) );
		self::assertSame( 0, self::found( 'ganz-neu' ) );
		self::assertSame( 'bricht ab' === $case ? 'post:builder_text' : null, self::refused()[ $id ] ?? null, 'The others stay before the click.' );
		self::assertSame( array( 'aus' => self::INACTIVE, 'Element fehlt' => self::APART, 'bricht ab' => self::APART )[ $case ], str_replace( 'Team', '%s', self::stays_with( 'team' ) ) );
	}

	/** What the person reads of a page that stays: Elementor is off on the live site; it is not in the same version; an element is not there, or switched off; it could look different there. */
	private const INACTIVE = '“%s” stays on the copy: it is built with Elementor, and Elementor is not active on the live site. Install and activate Elementor there, then click Put this state live again.';
	private const VERSIONS = 'This page is built with Elementor and does not go live with the click, because Elementor is not active in the same version on both sites. The other changes are not affected. Please make sure Elementor is active on the copy and on the live site, in the same version, then click Put this state live again.';
	private const MISSING  = '“%s” stays on the copy: Elementor on the live site does not have one of its elements. Update Elementor there to the version of the copy, then click Put this state live again.';
	private const OFF      = '“%s” stays on the copy: one of its elements is switched off in Elementor on the live site. Switch it on there, then click Put this state live again.';
	private const APART    = 'This page is built with Elementor and does not go live with the click, because it could look different there than on the copy. The other changes are not affected. Please add or change this page directly on the live site.';

	/**
	 * Prüft, before the click, one difference of the two sites after the
	 * other: Elementor off on one of them, in another version, an element of
	 * the page not there or switched off, other settings of its site kit,
	 * Google fonts off on one. A page changed on the copy and a new one stay,
	 * counted and named, each time with the one sentence that holds; the plain
	 * page is not among them. An image of the kit under the address of each
	 * site, and a site name of its own, are no difference; nor is what
	 * Elementor writes besides as somebody saves the site settings on one site
	 * (its defaults, and two values made from others), a colour renamed or
	 * moved in its list, also in one of defaults, or when a variable of Elementor 4 was saved. Once both
	 * sites are alike, both go live with the next click, saved by nobody again.
	 * Sonst: red at daeeed53, both go live and look otherwise there; at
	 * ed1e5ca2, saving the logo on one site holds back every page.
	 */
	public function testAPageGoesLiveOnlyWhereElementorShowsItAlikeOnBothSites(): void {
		$kit = static fn( string $site, string $name, string $colour ): array => array( 'site_name' => $name, 'system_colors' => array( array( '_id' => 'primary', 'title' => 'Primary', 'color' => $colour ) ), 'custom_colors' => array( array( '_id' => 'a', 'title' => 'Eins', 'color' => '#111111' ), array( '_id' => 'b', 'title' => 'Zwei', 'color' => '#222222' ) ), 'body_background_image' => array( 'url' => $site . '/wp-content/uploads/2026/10/grund.jpg', 'id' => 'Live' === $name ? 7 : 8 ) );
		$id  = self::page( 'team', self::tree( 'Alt' ) );
		$of  = self::copy( 'page_a', 'kit', '' );
		update_post_meta( $of, '_elementor_page_settings', $kit( \AB_MCP_IT_Sites::url( 'a' ), 'Live', '#111111' ) );
		register_post_type( 'elementor_library', array( 'public' => false ) );
		set_post_type( $of, 'elementor_library' );
		update_option( 'elementor_active_kit', $of );
		$plain = self::copy( 'page_a', 'zuletzt' );
		self::copy( 'a_copy' );
		$saved = array( 'viewport_md' => 768, 'viewport_lg' => 1025, 'custom_typography' => array(), 'page_title_selector' => 'h1.entry-title', 'system_typography' => array( array( '_id' => 'secondary', 'title' => 'Zweite', 'typography_font_family' => 'Roboto Slab' ), array( '_id' => 'primary', 'title' => 'Haupt', 'typography_font_family' => 'Roboto' ) ), 'custom_colors' => array( array( '_id' => 'b', 'title' => 'Zwei', 'color' => '#222222' ), array( '_id' => 'a', 'title' => 'Umbenannt', 'color' => '#111111' ) ) );
		$there = static fn( string $colour, array $more = array() ): mixed => self::b( array( array( 'op' => 'update_meta', 'post' => $of, 'key' => '_elementor_page_settings', 'value' => $more + $saved + $kit( PutLiveCopyTest::COPY, 'Kopie', $colour ) ) ) );
		$there( '#111111' );
		$variable = static fn( string $colour, string $at, int $count ): string => (string) wp_json_encode( array( 'data' => array( 'e-gv-1' => array( 'type' => 'global-color-variable', 'label' => 'ton', 'value' => array( '$$type' => 'color', 'value' => $colour ), 'order' => $count, 'created_at' => $at, 'updated_at' => $at ) ), 'watermark' => $count, 'version' => 2 ) );
		$vary     = static fn( string $colour ): mixed => self::b( array( array( 'op' => 'update_meta', 'post' => $of, 'key' => '_elementor_global_variables', 'value' => $variable( $colour, '2026-12-24 10:00:00', 5 ) ) ) );
		update_post_meta( $of, '_elementor_global_variables', $variable( '#333333', '2026-12-01 09:00:00', 1 ) );
		$vary( '#333333' );
		$new = self::tree( 'Neu', array( 'button' => array( 'text' => 'Los' ) ) );
		self::saved( $id, array( '_elementor_data' => $new ) );
		self::on_b( self::args( 'page', 'ganz-neu', 'Abzug', array( 'meta_input' => self::built( $new ) ) ) );
		self::copy( 'edited', array( $plain => 'Neu.' ) );

		$fonts = static fn( string $on ): mixed => self::copy( 'set_on_the_copy', array( 'elementor_google_font' => $on ) );
		$deny  = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		$right = static function ( bool $may ) use ( $deny ): void {
			$may ? remove_filter( 'map_meta_cap', $deny, 10 ) : add_filter( 'map_meta_cap', $deny, 10, 2 );
			kses_init();
		};
		foreach ( array(
			'off on the live site'               => array( self::INACTIVE, static function (): void { \Elementor\Plugin::$instance = null; }, static fn() => self::elementor() ),
			'off on the copy'                    => array( self::VERSIONS, static fn() => self::elementor_b( null ), static fn() => self::elementor_b() ),
			'older on the copy'                  => array( self::VERSIONS, static fn() => self::elementor_b( '4.3.6' ), static fn() => self::elementor_b() ),
			'older on the live site, an element' => array( self::MISSING, static fn() => array( self::elementor_b( '4.5.0' ), self::elementor( array( 'button' ) ) ), static fn() => array( self::elementor_b(), self::elementor() ) ),
			'switched off on the live site'      => array( self::OFF, static fn() => array( update_option( 'elementor_disabled_elements', array( 'button' ) ), self::elementor( array( 'button' ) ) ), static fn() => array( delete_option( 'elementor_disabled_elements' ), self::elementor() ) ),
			'switched off on the copy'           => array( self::APART, static fn() => self::elementor_b( '4.4.4', array( 'button' ) ), static fn() => self::elementor_b() ),
			'another value of a variable'        => array( self::APART, static fn() => $vary( '#444444' ), static fn() => $vary( '#333333' ) ),
			'another width of a phone'           => array( self::APART, static fn() => $there( '#111111', array( 'viewport_mobile' => 600 ) ), static fn() => $there( '#111111' ) ),
			'a setting Elementor does not know'  => array( self::APART, static fn() => $there( '#111111', array( 'fremder_regler' => array() ) ), static fn() => $there( '#111111' ) ),
			'another font than the default'      => array( self::APART, static fn() => $there( '#111111', array( 'system_typography' => array( array( '_id' => 'primary', 'title' => 'Haupt', 'typography_font_family' => 'Lora' ) ) ) ), static fn() => $there( '#111111' ) ),
			'other colours'                      => array( self::APART, static fn() => $there( '#ff0000' ), static fn() => $there( '#111111' ) ),
			'Google fonts'                       => array( self::APART, static fn() => $fonts( '0' ), static fn() => $fonts( '1' ) ),
			'no right to unfiltered HTML'        => array( 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.', static fn() => $right( false ), static fn() => $right( true ) ),
		) as $case => list( $said, $apart, $alike ) ) {
			$apart();
			try {
				self::copy( 'fetched' );
				$click = self::copy( 'asked' );
				self::assertSame( array( sprintf( $said, 'Team' ), sprintf( $said, 'ganz-neu' ), '' ), array( self::stays_with( 'team' ), self::stays_with( 'ganz-neu' ), self::stays_with( 'zuletzt' ) ), $case );
				self::assertSame( array( 'post|' . $plain ), array_keys( $click['goes'] ?? array() ), $case . ': only the plain page goes.' );
			} finally {
				$alike();
			}
			( new \ReflectionMethod( PutLiveTest::class, 'put' ) )->invoke( null, 'cancel', (string) $click['print'] );
		}
		self::assertSame( self::LIVE, self::copy( 'first_click' ), (string) wp_json_encode( self::copy( 'click' ) ) );
		self::assertSame( array( $new, 'Neu.' ), array( self::on_a( $id, '_elementor_data' )[0], self::copy( 'text_a', $plain ) ) );
		self::assertNotSame( 0, self::found( 'ganz-neu' ) );
	}

	/**
	 * Prüft, a page of another page builder: it stays, and the person reads
	 * the name of that builder.
	 * Sonst: red at daeeed53, only the general sentence.
	 */
	public function testAPageOfAnotherBuilderStaysWithTheNameOfIt(): void {
		$id = self::copy( 'page_a', 'divi' );
		update_post_meta( $id, '_et_pb_use_builder', 'on' );
		self::copy( 'a_copy' );
		self::copy( 'edited', array( $id => 'Neu.' ) );
		self::copy( 'fetched' );
		self::assertSame( str_replace( 'built with Elementor', 'built with Divi 4', self::APART ), self::stays_with( 'divi' ) );
	}

	/**
	 * Prüft, a package the copy made without an order, as the AI asks for it
	 * (wp_site_export): it says how Elementor is there, and which elements the
	 * page has, so the live site compares and the page goes. Without what the
	 * copy says it stays.
	 * Sonst: red at daeeed53, nothing says it.
	 */
	public function testAnExportWithoutAnOrderSaysHowElementorIsOnTheCopy(): void {
		self::pair();
		$file = \AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/ab-it-copy.php';
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, "<?php\n" );
		self::elementor_b();
		self::on_b( self::args( 'page', 'ganz-neu', 'Abzug', array( 'meta_input' => self::built( self::tree( 'Neu' ) ) ) ) );
		$ids   = self::staged();
		$entry = self::entry( self::report( $ids )['all'], 'post:ganz-neu' );
		self::assertSame( array( 'create', array() ), array( $entry['action'], $entry['locks'] ?? array() ) );
		$taken = \AB_MCP_Sync_Import::taken( $ids[0] );
		self::assertSame( array( array(), '4.4.4' ), array( $taken['manifest']['builders']['off'] ?? null, $taken['manifest']['builders']['version'] ?? null ) );
		self::assertSame( 'builder_design', AB_MCP_Sync_Elementor::apart( array( 'heading' ), null, AB_MCP_Sync_Elementor::here() ) );
	}

	/**
	 * Prüft, a page of the block editor rebuilt with Elementor on the copy: it
	 * goes live, and «Undo» brings its blocks back and takes the fields of
	 * Elementor away. Where a plugin of the live site refuses the tree, the
	 * visitor still sees the blocks as before: the tree and what belongs to it
	 * go first, while the mode is off, the text of the page last.
	 * Sonst: red at c821b6cd, the visitor sees the bare text of the new page.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testAPageTurnedToElementorIsNeverSeenHalf( bool $refused ): void {
		$id = self::copy( 'page_a', 'umbau', self::BLOCKS );
		self::copy( 'a_copy' );
		$new = self::tree( 'Neu' );
		self::saved( $id, self::built( $new ), '<h2>Abzug</h2>' );
		$seen = array();
		$look = static function ( $check, $post, $key ) use ( $id, $refused, &$seen ) {
			if ( $id === (int) $post && 0 === strpos( $key, '_elementor_' ) ) {
				$seen[ $key ] = self::on_a( $id, '_elementor_edit_mode' );
				return $refused && '_elementor_data' === $key ? false : $check;
			}
			return $check;
		};
		add_filter( 'add_post_metadata', $look, 10, 3 );
		try {
			self::copy( 'first_click' );
		} finally {
			remove_filter( 'add_post_metadata', $look, 10 );
		}
		self::assertSame( array( '', self::BLOCKS ), $seen['_elementor_data'] );
		if ( $refused ) {
			self::assertSame( array( '', '', self::BLOCKS ), self::on_a( $id, '_elementor_data', '_elementor_edit_mode' ) );
			return;
		}
		self::assertSame( array( '', self::BLOCKS ), $seen['_elementor_edit_mode'] );
		self::assertSame( array( $new, 'builder', self::text_of( $new ) ), self::on_a( $id, '_elementor_data', '_elementor_edit_mode' ) );
		self::copy( 'undone' );
		self::assertSame( array( '', '', '', self::BLOCKS ), self::on_a( $id, '_elementor_data', '_elementor_edit_mode', '_elementor_template_type' ) );
	}

	/**
	 * Prüft, a page changed on the live site after the click, its tree or its
	 * title alone: «Undo» leaves the whole of it, tree, settings and row, as
	 * the person has it now, and takes the plain page back.
	 * Sonst: red at c821b6cd, the new tree stands with the old settings.
	 */
	#[TestWith( array( '_elementor_data' ) )]
	#[TestWith( array( 'post_title' ) )]
	public function testUndoTakesAPageBackAsAWholeOrNotAtAll( string $changed ): void {
		$id    = self::page( 'team', self::tree( 'Alt' ) );
		$plain = self::copy( 'page_a', 'schlicht' );
		update_post_meta( $id, '_elementor_page_settings', array( 'background_color' => '#111111' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ), '_elementor_page_settings' => array( 'background_color' => '#222222' ) ) );
		self::copy( 'edited', array( $plain => 'Neu.' ) );
		self::copy( 'first_click' );
		self::assertSame( self::tree( 'Neu' ), self::on_a( $id, '_elementor_data' )[0] );
		if ( 'post_title' === $changed ) {
			wp_update_post( array( 'ID' => $id, 'post_title' => 'Danach geändert' ) );
		} else {
			update_post_meta( $id, '_elementor_data', wp_slash( self::tree( 'Danach geändert' ) ) );
		}
		$state = static fn(): array => array( array_diff_key( get_post_meta( $id ), array( '_edit_lock' => 1 ) ), get_post( $id )->post_title, self::on_a( $id ) );
		$now   = $state();

		self::copy( 'undone' );
		self::assertSame( 'Wie am Anfang.', self::copy( 'text_a', $plain ) );
		self::assertSame( $now, $state() );
	}

	/**
	 * Prüft, a page planned for tomorrow on the live site, which the copy
	 * published and rebuilt in the other editor: the click brings it, and
	 * «Undo» after that day leaves the whole of it, since its row cannot go
	 * back to a day that is over; both ways between the editors. The version
	 * of Elementor noted at it shows no visitor anything and goes back alone.
	 * Sonst: red at 0ce952a0, the mode goes back without the row, and the
	 * visitor sees the bare text of the page, or the old tree over the new
	 * contents.
	 */
	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testUndoLeavesAPageWholeWhoseDayOfBeforeIsOver( bool $to_elementor ): void {
		$id   = $to_elementor ? self::copy( 'page_a', 'termin', self::BLOCKS ) : self::page( 'termin', self::tree( 'Alt' ) );
		$at   = static fn( int $days ): array => array( 'ID' => $id, 'post_date' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ), 'edit_date' => true );
		wp_update_post( array( 'post_status' => 'future' ) + $at( 1 ) );
		self::assertSame( 'future', get_post( $id )->post_status );
		self::copy( 'a_copy' );
		self::saved( $id, $to_elementor ? self::built( self::tree( 'Neu' ) ) : array( '_elementor_edit_mode' => null ), $to_elementor ? '<h2>Abzug</h2>' : self::BLOCKS );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'post_status' => 'publish' ) + $at( -1 ) ) ) );
		self::copy( 'first_click' );
		$state = static fn(): array => array( array_diff_key( get_post_meta( $id ), array( '_edit_lock' => 1, '_elementor_version' => 1 ) ), get_post( $id )->post_status, self::on_a( $id ) );
		$now   = $state();
		self::assertSame( array( 'publish', array( $to_elementor ? self::text_of( self::tree( 'Neu' ) ) : self::BLOCKS ) ), array_slice( $now, 1 ), (string) wp_json_encode( self::copy( 'click' ) ) );

		\AB_MCP_Sync_Run::$clock = static fn(): int => time() + 2 * DAY_IN_SECONDS;
		try {
			self::copy( 'undone' );
		} finally {
			\AB_MCP_Sync_Run::$clock = null;
		}
		self::assertSame( $now, $state() );
	}

	/**
	 * Prüft, what Elementor makes by itself of a page on each site (its CSS,
	 * the title and picture of a video, the page as HTML): another one on the
	 * copy is no change of the page and does not come along; after the click
	 * and after «Undo» that of the live site is gone, so the next visitor gets
	 * it anew, that of Elementor 4 too, with the mark that the old tree was
	 * brought to its types of values; also with Elementor switched off since.
	 * Sonst: red at c821b6cd, the CSS of the copy is live; or the page shows
	 * the old picture of a video beside the new title.
	 */
	public function testWhatElementorMakesOfAPageStaysOnItsSiteAndIsMadeAnew(): void {
		$state = '_elementor_migrations_state_' . substr( md5( '_elementor_data' ), 0, 4 );
		$made  = static fn( string $site ): array => array( '_elementor_css' => array( 'time' => 1, 'css' => $site ), '_elementor_oembed_cache' => array( 'x' => $site ), '_elementor_element_cache' => $site, $state => $site );
		$id    = self::page( 'team', self::tree( 'Alt' ) );
		$same  = self::page( 'gleich', self::tree( 'Gleich' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ) ) + $made( 'Kopie' ) );
		self::saved( $same, $made( 'Kopie' ) );
		$put = static function () use ( $id, $same, $made ): void {
			foreach ( $made( 'Live' ) as $key => $value ) {
				update_post_meta( $id, $key, $value );
				update_post_meta( $same, $key, $value );
			}
		};
		$left    = static fn( int $page ): array => array_map( static fn( string $key ) => get_post_meta( $page, $key, true ), array( '_elementor_css', '_elementor_oembed_cache', '_elementor_element_cache', $state ) );
		$cleared = array();
		$clear   = static function ( $keys ) use ( &$cleared ): void {
			$cleared[] = $keys;
		};
		add_action( 'elementor/atomic-widgets/styles/clear', $clear );
		try {
			$put();
			self::copy( 'first_click' );
			self::assertSame( self::tree( 'Neu' ), self::on_a( $id, '_elementor_data' )[0] );
			self::assertSame( array( '', '', '', '' ), $left( $id ) );
			self::assertSame( array_values( $made( 'Live' ) ), $left( $same ), 'The page that did not change keeps its own.' );
			self::assertSame( array( array( 'local', $id ) ), array_unique( $cleared, SORT_REGULAR ) );
			$cleared = array();
			$put();
			\Elementor\Plugin::$instance = null;
			self::copy( 'undone' );
			self::assertSame( self::tree( 'Alt' ), self::on_a( $id, '_elementor_data' )[0] );
			self::assertSame( array( '', '', '', '' ), $left( $id ) );
			self::assertSame( array( array( 'local', $id ) ), array_unique( $cleared, SORT_REGULAR ) );
		} finally {
			remove_action( 'elementor/atomic-widgets/styles/clear', $clear );
		}
	}

	/**
	 * Prüft, a click that ends right after this page, or in the middle of it,
	 * and an «Undo» in the middle of it: what Elementor made of the page before
	 * is gone with the first part written, so no visitor gets the old page out
	 * of it, and nothing waits for the end of the run.
	 * Sonst: red at 0ce952a0, the new page shows with the old CSS and the old
	 * HTML until somebody goes on with the click, or for good.
	 */
	#[TestWith( array( 'danach' ) )]
	#[TestWith( array( 'mittendrin' ) )]
	#[TestWith( array( 'im Undo' ) )]
	public function testWhatWasMadeOfAPageIsGoneAsSoonAsAPartOfItIsWritten( string $ends ): void {
		$id = self::page( 'team', self::tree( 'Alt' ) );
		update_post_meta( $id, '_elementor_page_settings', array( 'background_color' => '#111111' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ), '_elementor_page_settings' => array( 'background_color' => '#222222' ) ) );
		$put  = static function () use ( $id ): void {
			update_post_meta( $id, '_elementor_css', array( 'css' => 'Live' ) );
			update_post_meta( $id, '_elementor_element_cache', 'Live' );
		};
		$at   = array( 'danach' => 'was written as', 'mittendrin' => '#222222', 'im Undo' => '#111111' )[ $ends ];
		$stop = static function ( $query ) use ( $at ) {
			if ( 1 === preg_match( '/^\s*UPDATE\b.*(?:postmeta|steps)`? /s', $query ) && str_contains( $query, $at ) ) {
				throw new \RuntimeException( 'The request ended.' );
			}
			return $query;
		};
		if ( 'im Undo' === $ends ) {
			self::copy( 'first_click' );
		}
		$put();
		add_filter( 'query', $stop );
		try {
			self::copy( 'im Undo' === $ends ? 'undone' : 'first_click' );
			self::fail( 'The case: it ends there.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ended.', $e->getMessage() );
		} finally {
			remove_filter( 'query', $stop );
		}
		self::assertSame( self::tree( 'im Undo' === $ends ? 'Alt' : 'Neu' ), self::on_a( $id, '_elementor_data' )[0] );
		self::assertSame( array( '', '' ), array( get_post_meta( $id, '_elementor_css', true ), get_post_meta( $id, '_elementor_element_cache', true ) ) );
	}

	/**
	 * Prüft, a page of which only a colour changed, and an «Undo» that ends in
	 * the very write of its tree, the first part that goes back: what Elementor
	 * made of the page is gone all the same.
	 * Sonst: red at 4909f7c1, the old page shows in the new colour, since no step
	 * that ended so is put back again.
	 */
	public function testWhatWasMadeOfAPageIsGoneBeforeItsFirstPartGoesBack(): void {
		$id  = self::page( 'team', self::tree( 'Alt' ), self::text_of( self::tree( 'Alt' ) ) );
		$new = str_replace( '#F4EFE6', '#00AA77', self::tree( 'Alt' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => $new ) );
		self::copy( 'first_click' );
		self::assertSame( $new, self::on_a( $id, '_elementor_data' )[0] );
		update_post_meta( $id, '_elementor_css', array( 'css' => 'Neu' ) );
		$written = false;
		$stop    = static function ( $query ) use ( &$written ) {
			if ( $written ) {
				throw new \RuntimeException( 'The request ended.' );
			}
			$written = 1 === preg_match( '/^\s*UPDATE \S+postmeta SET meta_value = .*#F4EFE6/s', $query );
			return $query;
		};
		add_filter( 'query', $stop );
		try {
			self::copy( 'undone' );
			self::fail( 'The case: it ends there.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ended.', $e->getMessage() );
		} finally {
			remove_filter( 'query', $stop );
		}
		self::assertSame( array( self::tree( 'Alt' ), '' ), array( self::on_a( $id, '_elementor_data' )[0], get_post_meta( $id, '_elementor_css', true ) ) );
	}

	/**
	 * Prüft, a plugin of the live site that notes how long a page takes to read
	 * in a field of its own as the page is saved: the step ends with the row
	 * alone, and what Elementor made of the page before is gone all the same.
	 * Sonst: red at 4909f7c1, the visitor gets the old page out of the cache
	 * for good, since the end of the run takes no step that ended so.
	 */
	public function testWhatWasMadeOfAPageIsGoneWhereAPluginWritesBesideItsRow(): void {
		$id = self::page( 'team', self::tree( 'Alt' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ) ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_title' => 'Neuer Titel' ) ) ) );
		update_post_meta( $id, '_elementor_css', array( 'css' => 'Live' ) );
		$note = static function ( int $post ) use ( $id ): void {
			$id === $post && update_post_meta( $id, 'lesedauer', '3' );
		};
		add_action( 'save_post', $note );
		try {
			self::copy( 'first_click' );
		} finally {
			remove_action( 'save_post', $note );
		}
		self::assertSame( array( 'Neuer Titel', self::tree( 'Alt' ), '' ), array( get_post( $id )->post_title, self::on_a( $id, '_elementor_data' )[0], get_post_meta( $id, '_elementor_css', true ) ), (string) wp_json_encode( self::copy( 'click' ) ) );
	}

	/**
	 * Prüft, a plugin of the live site that refuses the settings of a page once
	 * its tree is written: the step ends half, and what Elementor made of the
	 * page before is gone all the same.
	 * Sonst: red at 0ce952a0, the visitor gets the old page out of the cache.
	 */
	public function testWhatWasMadeOfAPageWrittenInPartIsGoneToo(): void {
		$id = self::page( 'team', self::tree( 'Alt' ) );
		update_post_meta( $id, '_elementor_page_settings', array( 'background_color' => '#111111' ) );
		self::copy( 'a_copy' );
		self::saved( $id, array( '_elementor_data' => self::tree( 'Neu' ), '_elementor_page_settings' => array( 'background_color' => '#222222' ) ) );
		update_post_meta( $id, '_elementor_css', array( 'css' => 'Live' ) );
		$refuse = static fn( $check, $post, $key ) => '_elementor_page_settings' === $key ? false : $check;
		add_filter( 'update_post_metadata', $refuse, 10, 3 );
		try {
			self::copy( 'first_click' );
		} finally {
			remove_filter( 'update_post_metadata', $refuse, 10 );
		}
		self::assertSame( array( self::tree( 'Neu' ), array( 'background_color' => '#111111' ), '' ), array( self::on_a( $id, '_elementor_data' )[0], get_post_meta( $id, '_elementor_page_settings', true ), get_post_meta( $id, '_elementor_css', true ) ) );
	}

	/* ------------------------------------- the general check of the tree */

	/** The locks of a page of A with this tree, as its canonical form has them: each its key and its at. */
	private static function locks_of( string $tree, array $more = array() ): array {
		$id = self::page( 'geprueft', $tree );
		foreach ( $more as $key => $value ) {
			null === $value ? delete_post_meta( $id, $key ) : update_post_meta( $id, $key, wp_slash( $value ) );
		}
		$read = \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $id, 'source' => \AB_MCP_Sync_Inventory::source( array( \AB_MCP_IT_Sites::url( 'a' ) ) ) ) );
		return array_map( static fn( array $lock ): string => $lock['key'] . ' ' . $lock['at'], $read['locks'] );
	}

	/** A page with this text in the widget for text, and one with it deep in a list. */
	private static function holding( string $text ): array {
		return array(
			'text'  => self::stored( array( self::widget( 'text-editor', array( 'editor' => $text ) ) ) ),
			'liste' => self::stored( array( self::widget( 'divider', new \stdClass() ), self::widget( 'accordion', array( 'tabs' => array( array( '_id' => 'a1', 'tab_title' => 'Eins', 'tab_content' => 'x' ), array( '_id' => 'a2', 'tab_title' => 'Zwei', 'tab_content' => $text ) ) ) ) ) ),
		);
	}

	/**
	 * Prüft, what an ordinary text holds goes, and what the general check
	 * takes nowhere stays, in the widget for text and deep in a list alike;
	 * the first lock is the one of the builder with its reason, or that of a
	 * credential.
	 * Sonst: red at 81580f53 for the first three, the check read the quotes of
	 * the stored JSON as part of the attributes; or a page with a script goes.
	 */
	#[TestWith( array( '<p style="text-align: center;">Neu</p>', '' ) )]
	#[TestWith( array( '<p><a href="https://example.org/a" target="_blank" rel="noopener noreferrer">mehr</a></p>', '' ) )]
	#[TestWith( array( '<p><img class="alignnone size-medium" src="https://example.org/a.jpg" alt="Ein Bild" width="300"></p>', '' ) )]
	#[TestWith( array( '<p onclick="x()">Neu</p>', 'post:builder builder:elementor:unread:script' ) )]
	#[TestWith( array( '<p class="a b" onclick="x( 1 )">Neu</p>', 'post:builder builder:elementor:unread:script' ) )]
	#[TestWith( array( '<p><a href="javascript:alert(1)">Neu</a></p>', 'post:builder builder:elementor:unread:script' ) )]
	#[TestWith( array( '<p>Neu</p><script>alert(1)</script>', 'post:builder builder:elementor:unread:script' ) )]
	#[TestWith( array( '<p><iframe src="https://example.org/video"></iframe></p>', 'post:builder builder:elementor:frame' ) )]
	#[TestWith( array( '<p>Neu</p><!--', 'post:builder builder:elementor:unread:unreadable_value' ) )]
	#[TestWith( array( '<p>Neu</p><script type="importmap">{"imports":{}}</script>', 'post:builder builder:elementor:unread:script' ) )]
	#[TestWith( array( '<p data-api-key="abcdef">Neu</p>', '*:credential_field meta:_elementor_data' ) )]
	#[TestWith( array( '<p>TOKEN</p>', '*:unread_credential meta:_elementor_data:net:raw' ) )]
	public function testTheGeneralCheckReadsATextAsItIsShown( string $text, string $first ): void {
		foreach ( self::holding( str_replace( 'TOKEN', 'ghp' . '_' . str_repeat( 'a1B2c3', 6 ), $text ) ) as $where => $tree ) {
			self::assertSame( $first, self::locks_of( $tree )[0] ?? '', $where );
		}
	}

	/**
	 * Prüft, the class of an image is read in any case, as the reader of HTML
	 * and the browser read it: its number is a reference of the page.
	 * Sonst: red at the commit before for the capital letters, the image of
	 * the copy would stand on the live site under a foreign number.
	 */
	#[TestWith( array( 'wp-image-' ) )]
	#[TestWith( array( 'WP-IMAGE-' ) )]
	public function testTheClassOfAnImageNamesItInAnyCase( string $class ): void {
		$image = self::image( 'a', 'klasse.jpg' );
		$id    = self::page( 'klasse', self::holding( '<p><img class="' . $class . $image . '" src="https://example.org/klasse.jpg" alt=""></p>' )['liste'] );
		$read  = \AB_MCP_Sync_Db_Kinds::for_pair( 'post' )->canonical( array( 'kind' => 'post', 'ref' => (string) $id, 'source' => \AB_MCP_Sync_Inventory::source( array( \AB_MCP_IT_Sites::url( 'a' ) ) ) ) );
		self::assertContains( $image, array_map( 'intval', array_column( array_filter( $read['refs'], static fn( array $ref ): bool => 0 === strpos( $ref['at'], 'meta:_elementor_data' ) ), 'id' ) ) );
	}

	/** An ordinary text the net does not follow to its end in the stored JSON: an umlaut, a link and an &amp;. */
	private const DEEP = '<p>Zürich &amp; Umgebung, <a href="https://example.org/a">mehr</a></p>';

	/** A text that gives another after so many decodings. */
	private static function wrapped( string $text, int $times ): string {
		for ( $i = 0; $i < $times; $i++ ) {
			$text = addslashes( $text );
		}
		return $text;
	}

	/**
	 * Prüft, ordinary texts whose stored JSON the net does not follow to its
	 * end: each is read to its end by itself, and the page goes. What is found
	 * beside them keeps the page all the same: a token near the surface, a
	 * credential by its name or by the name an entry gives it, one the stored
	 * text holds a decoding deeper than the net goes there, and a text that is
	 * nested deeper than that by itself; in the text and deep in a list. So
	 * does an address in a text in base64.
	 * Sonst: red at the commit before for the first ones, nearly every page in
	 * German with a link and an «&» stays; or a credential goes live.
	 */
	public function testATextTheNetFollowsToItsEndGoesAndWhatItFindsStays(): void {
		$goes = array(
			self::DEEP,
			'<p>Zürich <a href="https://example.org/?q=Bahnhofstrasse+1%2C+Bern&amp;z=1">Karte</a></p>',
			'<p>Zürich <a href="mailto:a@example.org?subject=Hallo%20Welt&amp;body=x">mehr</a></p>',
			"<p>Zürich <a href=\"https://example.org/a\">mehr</a> \\ 1/2 😀</p>\n",
		);
		foreach ( $goes as $text ) {
			foreach ( self::holding( $text ) as $where => $tree ) {
				self::assertSame( array(), self::locks_of( $tree ), $where . ': ' . $text );
			}
		}
		$code = '{"api_key":"geheim123"}';
		foreach ( array(
			'a token'                                => array( self::DEEP . ' ' . 'ghp' . '_' . str_repeat( 'a1B2c3', 6 ), '*:unread_credential' ),
			'in the stored text one deeper than read' => array( self::wrapped( $code, 4 ), '*:unread_credential' ),
			'deeper by itself'                       => array( self::wrapped( $code, 5 ), 'post:builder builder:elementor:unread:unreadable_value' ),
		) as $name => $case ) {
			foreach ( self::holding( $case[0] ) as $where => $tree ) {
				self::assertStringStartsWith( $case[1], self::locks_of( $tree )[0] ?? '', "$name, $where" );
			}
		}
		$beside = array( self::widget( 'text-editor', array( 'editor' => self::DEEP ) ) );
		foreach ( array( array( 'api_key' => 'geheim123' ), array( 'icon_list' => array( array( 'key' => 'api_key', 'value' => 'geheim123' ) ) ), array( 'icon_list' => array( array( 'name' => 'api_key', 'value' => 'geheim123' ) ) ) ) as $settings ) {
			self::assertSame( '*:credential_field meta:_elementor_data', self::locks_of( self::stored( array_merge( $beside, array( self::widget( 'icon-list', $settings ) ) ) ) )[0] ?? '' );
		}
		self::assertStringStartsWith( '*:unread_credential', self::locks_of( self::stored( array_merge( array( self::widget( 'heading', array( 'title' => 'ghp' . '_' . str_repeat( 'a1B2c3', 6 ) ) ) ), $beside ) ) )[0] ?? '', 'Found near the surface, the end not reached elsewhere.' );
		$coded = base64_encode( '<p><a href="' . \AB_MCP_IT_Sites::url( 'a' ) . '/?page_id=5">Zur Seite</a></p>' );
		self::assertStringStartsWith( '*:unread_reference', self::locks_of( self::stored( array_merge( $beside, array( self::widget( 'heading', array( 'title' => $coded ) ) ) ) ) )[0] ?? '', 'An address in base64, which nobody rewrites, counted in the stored text alone.' );
	}

	/**
	 * Prüft, no name and no value of a tree turns off the check of what stands
	 * beside it: with a name that reads like a stored value, with a text the
	 * net does not follow to its end, before a credential or after it, the
	 * credential is found and the page stays; the lock of what was not read
	 * stays too.
	 * Sonst: red at a56767bb, the first lock ended the check, and the clause
	 * for the end of the stored text took that lock away.
	 */
	public function testNothingInATreeTurnsOffTheCheckOfWhatStandsBesideIt(): void {
		foreach ( array(
			'a name like a stored value' => array( 'b:5;' => 'x' ),
			'a text deeper than read'    => array( 'title' => self::wrapped( '{"farbe":"rot"}', 6 ) ),
		) as $name => $settings ) {
			// The second one the net reads in its own text alone, not in the stored tree.
			foreach ( array( '<p>ghp' . '_' . str_repeat( 'a1B2c3', 6 ) . '</p>', self::wrapped( '{"api_key":"geheim123"}', 4 ) ) as $n => $found ) {
				$one = self::widget( 'heading', $settings );
				$two = self::widget( 'text-editor', array( 'editor' => $found ) );
				foreach ( array( 'before' => array( $one, $two ), 'after' => array( $two, $one ), 'beside' => array( self::widget( 'text-editor', $settings + array( 'editor' => $found ) ) ) ) as $where => $widgets ) {
					$locks = self::locks_of( self::stored( $widgets ) );
					self::assertContains( 'post:builder builder:elementor:unread:unreadable_value', $locks, "$name, $where, $n" );
					self::assertNotSame( array(), preg_grep( '/^\*:unread_credential /', $locks ), "$name, $where, $n" );
				}
			}
		}
	}

	/**
	 * Prüft, the name an entry gives its value (name or key) counts for every
	 * text under that value, in a list and in an object too, also where the name
	 * itself is encoded; an ordinary entry goes.
	 * Sonst: red at a56767bb for the encoded name, it stood beside a plain
	 * value alone.
	 */
	public function testTheNameOfAnEntryCountsForEveryTextOfItsValue(): void {
		$name = 'api' . str_repeat( '\\', 8 ) . 'u005fkey';
		foreach ( array( 'geheim123', array( 'geheim123' ), array( 'a' => array( 'b' => 'geheim123' ) ) ) as $value ) {
			foreach ( array( 'key', 'name' ) as $by ) {
				$entry = array( $by => $name, 'value' => $value );
				self::assertStringStartsWith( '*:unread_credential', self::locks_of( self::stored( array( self::widget( 'icon-list', array( 'icon_list' => array( $entry ) ) ) ) ) )[0] ?? '', (string) wp_json_encode( $entry ) );
			}
		}
		self::assertSame( array(), self::locks_of( self::stored( array( self::widget( 'icon-list', array( 'icon_list' => array( array( 'key' => 'farbe', 'value' => array( 'rot', 'blau' ) ) ) ) ) ) ) ) );
	}

	/**
	 * Prüft, a key stored twice whose first value unpacking drops, a tree in
	 * another spelling, the old tree of a page taken back to the block editor
	 * which judge() would not let go with the mode on, and the JSON of another
	 * plugin: all of them are read as they are stored, as before. A tag in a
	 * name keeps the page by itself.
	 * Sonst: a script stands in the bytes that go live, and nobody read it.
	 */
	public function testOnlyTheTreeOfAPageInTheSpellingOfElementorIsReadUnpacked(): void {
		$tree  = self::holding( '<p style="text-align: center;">Neu</p>' )['text'];
		$twice = str_replace( '"editor":', '"editor":"<script>alert(1)<\/script>","editor":', self::holding( '<p>Neu</p>' )['text'] );
		self::assertSame( array( 'post:builder builder:elementor:json', 'post:builder builder:elementor:unread:unreadable_value' ), array_slice( self::locks_of( $twice ), 0, 2 ) );
		self::assertSame( 'post:builder builder:elementor:unread:html_outside_kses', self::locks_of( str_replace( '\/', '/', $tree ) )[0] ?? '' );
		self::assertStringStartsWith( 'post:builder builder:elementor:name', self::locks_of( str_replace( '"editor":', '"<script>alert(1)<\/script>":"x","editor":', $tree ) )[0] ?? '', 'A tag in a name.' );
		// The old tree of a page taken back to the block editor, by the very same judge() as with the mode on.
		$off = array( '_elementor_edit_mode' => null );
		self::assertSame( array(), self::locks_of( $tree, $off ) );
		self::assertSame( '*:script meta:_elementor_data', self::locks_of( self::holding( '<p class="a b" onclick="x( 1 )">Neu</p>' )['text'], $off )[0] ?? '' );
		foreach ( array( array( str_replace( '"widgetType":"text-editor"', '"widgetType":"shortcode"', $tree ), array() ), array( $tree, array( '_elementor_unbekannt' => '1' ) ), array( $tree, array( '_elementor_pro_version' => '3.0' ) ), array( str_replace( '\/', '/', $tree ), array() ) ) as list( $other, $more ) ) {
			self::assertSame( '*:html_outside_kses meta:_elementor_data', self::locks_of( $other, $off + $more )[0] ?? '', (string) wp_json_encode( $more ) );
		}
		self::assertSame( '*:html_outside_kses meta:_andere_daten', self::locks_of( self::tree( 'Neu' ), array( '_andere_daten' => $tree ) )[0] ?? '' );
	}

	/** What the live site holds a page of a package for as it takes it in, by the rows of the package: its tree, more fields, its kind and the locks of its line. */
	private static function held( string $tree, array $meta = array( '_elementor_edit_mode' => 'builder' ), string $kind = 'post', array $locks = array() ): ?string {
		$rows = array();
		foreach ( $meta + array( '_elementor_data' => $tree ) as $key => $value ) {
			$rows[] = array( $key, $value );
		}
		return ( new \ReflectionMethod( \AB_MCP_Sync_Import::class, 'content_held' ) )->invoke( null, array( 'row' => array( 'post_content' => 'x' ), 'meta' => $rows, 'terms' => array() ), array(), $kind, $locks );
	}

	/**
	 * Prüft, a package the copy let through: the live site unpacks the tree by
	 * the rows of the package itself and holds the one with a script in an
	 * attribute; one whose text is centred it takes, but not where the rows
	 * name no page of Elementor, nor where the object is no post.
	 */
	public function testTheLiveSiteReadsTheTreeOfAPackageItself(): void {
		$text = static fn( string $text ): string => self::holding( $text )['liste'];
		self::assertSame( 'unreadable_name', self::held( $text( '<p class="a b" onclick="x( 1 )">Neu</p>' ) ) );
		self::assertNull( self::held( $text( '<p style="text-align: center;">Neu</p>' ) ) );
		// An old tree under a mode that is off: the same, but as it is stored where judge() would not let the page go.
		self::assertNull( self::held( $text( '<p style="text-align: center;">Neu</p>' ), array() ) );
		self::assertSame( 'unreadable_name', self::held( $text( '<p class="a b" onclick="x( 1 )">Neu</p>' ), array() ) );
		self::assertSame( 'unreadable_name', self::held( $text( '<p style="text-align: center;">Neu</p>' ), array( '_elementor_pro_version' => '3.0' ) ) );
		self::assertSame( 'unreadable_name', self::held( $text( '<p style="text-align: center;">Neu</p>' ), array( '_elementor_edit_mode' => 'builder' ), 'term' ) );
	}

	/**
	 * Prüft, what the copy decides about a page of Elementor the live site
	 * decides again as it takes the package in: a frame, an address that runs
	 * a script, an element and a field on no list, settings of the page, and
	 * what the net alone finds in the tree, in the spelling of Elementor and
	 * in another. A page the copy locked for the builder is held already and
	 * keeps its name, and a page of another builder is read as before.
	 * Sonst: red at a56767bb, the live site asked the general check alone.
	 */
	public function testTheLiveSiteDecidesAgainAboutThePageOfAPackage(): void {
		$one   = static fn( string $type, array $settings ): string => self::stored( array( self::widget( $type, $settings ) ) );
		$token = $one( 'text-editor', array( 'editor' => '<p>ghp' . '_' . str_repeat( 'a1B2c3', 6 ) . '</p>' ) );
		$mode  = array( '_elementor_edit_mode' => 'builder' );
		foreach ( array(
			'a frame'                => array( 'page_builder', $one( 'text-editor', array( 'editor' => '<p><iframe src="https://example.org/video"></iframe></p>' ) ) ),
			'an address'             => array( 'page_builder', $one( 'button', array( 'text' => 'Los', 'link' => array( 'url' => 'javascript:alert(1)' ) ) ) ),
			'an element on no list'  => array( 'page_builder', $one( 'sidebar', array() ) ),
			'a field on no list'     => array( 'page_builder', $one( 'heading', array( 'title' => 'Neu' ) ), $mode + array( '_elementor_conditions' => 'x' ) ),
			'the settings'           => array( 'page_builder', $one( 'heading', array( 'title' => 'Neu' ) ), $mode + array( '_elementor_page_settings' => serialize( array( 'custom_css' => 'a{}' ) ) ) ),
			'a token'                => array( 'credential_field', $token ),
			'in another spelling'    => array( 'credential_field', str_replace( '\/', '/', $token ) ),
			'a text deeper than read' => array( 'unreadable_name', $one( 'heading', array( 'title' => self::wrapped( '{"farbe":"rot"}', 6 ) ) ) ),
			'an ordinary page'       => array( null, $one( 'text-editor', array( 'editor' => self::DEEP ) ) ),
		) as $name => $case ) {
			self::assertSame( $case[0], self::held( $case[1], $case[2] ?? $mode ), $name );
		}
		$frame = $one( 'sidebar', array() );
		self::assertNull( self::held( $frame, $mode, 'post', array( array( 'key' => 'post:builder', 'at' => 'builder:elementor:type:sidebar' ) ) ), 'Locked by the copy for the builder.' );
		self::assertNull( self::held( $frame, array( '_fl_builder_enabled' => '1' ) ), 'Another builder.' );
		// What the click says of one it holds: the builder, not a credential.
		$held = \AB_MCP_Sync_Engine::line_of( array( 'kind' => 'post', 'staging_ref' => '7' ), array( 'lines' => array( "post\0007" => array( 'hash' => 'x' ) ), 'held' => array( "post\0" . hash( 'sha256', \AB_MCP_Sync_Canon::encode( '7' ) ) => 'page_builder' ) ) );
		self::assertInstanceOf( \WP_Error::class, $held );
		self::assertSame( self::APART, \AB_MCP_Transfer_Held::text( (array) \AB_MCP_Transfer_Held::why_refused( $held, 0 ), 'Team' ) );
	}

	/**
	 * Prüft, the additional CSS of a package is read as CSS by the live site,
	 * as the copy reads it: a «<» or a comment of HTML in a value holds
	 * nothing, a credential in a property holds it, and so does an end of
	 * STYLE, with a tag behind it or without; the same text in a post is read
	 * as HTML.
	 * Sonst: red at the commit before, the first one was held and the
	 * credential was not.
	 */
	public function testTheLiveSiteReadsTheAdditionalCssOfAPackageAsCss(): void {
		$held = static fn( string $css, string $kind = 'custom_css' ): ?string => ( new \ReflectionMethod( \AB_MCP_Sync_Import::class, 'content_held' ) )->invoke( null, array( 'row' => array( 'post_content' => $css ), 'meta' => array(), 'terms' => array() ), array(), $kind, array() );
		self::assertNull( $held( '.a>b::before{content:"a<b"}' ) );
		self::assertNull( $held( '.a::before{content:"<!--"}' ) );
		self::assertSame( 'credential_field', $held( '.a{--api-key:geheim123}' ) );
		self::assertSame( 'unreadable_name', $held( '.a::before{content:"<!--"}</style><script>x()</script>' ) );
		self::assertSame( 'unreadable_name', $held( '.a{color:red}</STYLE>' ) );
		self::assertSame( 'unreadable_name', $held( '.a>b::before{content:"a<b"}', 'post' ) );
	}

	/**
	 * Prüft, the whole way: a page with a centred text and an image with
	 * classes and a text goes live with one click, the image that of the
	 * copy; beside it stay a page with an event attribute and one with an
	 * address that runs JavaScript, each in the widget for text and in the one
	 * for HTML, and one with a frame; the plain page goes live, so the click
	 * never stops.
	 * Sonst: red at 81580f53, the first lock is one the click stops at.
	 */
	public function testAPageWithAScriptOrAFrameStaysAndTheClickGoesOn(): void {
		$cases = array(
			'text-klick'  => array( 'text-editor', 'editor', '<p onclick="x()">Neu</p>' ),
			'text-link'   => array( 'text-editor', 'editor', '<p><a href="javascript:alert(1)">Neu</a></p>' ),
			'text-rahmen' => array( 'text-editor', 'editor', '<p><iframe src="https://example.org/video"></iframe></p>' ),
			'html-klick'  => array( 'html', 'html', '<p onclick="x()">Neu</p>' ),
			'html-link'   => array( 'html', 'html', '<p><a href="javascript:alert(1)">Neu</a></p>' ),
		);
		$ids   = array( 'mitte' => self::page( 'mitte', self::tree( 'Alt' ) ) );
		foreach ( array_keys( $cases ) as $name ) {
			$ids[ $name ] = self::page( $name, self::tree( 'Alt' ) );
		}
		$plain = self::copy( 'page_a', 'schlicht' );
		self::copy( 'a_copy' );
		$here  = self::image( 'a', 'hier.jpg' );
		$image = self::image( 'b', 'eins.jpg' );
		self::assertSame( $here, $image, 'The case: one number, two images.' );
		$text = static fn( int $image, string $site ): string => self::holding( '<p style="text-align: center;">Neu <img class="alignnone size-medium wp-image-' . $image . '" src="' . $site . '/wp-content/uploads/2026/10/eins.jpg" alt="Ein Bild"></p>' )['liste'];
		self::saved( $ids['mitte'], array( '_elementor_data' => $text( $image, PutLiveCopyTest::COPY ) ) );
		foreach ( $cases as $name => $case ) {
			self::saved( $ids[ $name ], array( '_elementor_data' => self::stored( array( self::widget( $case[0], array( $case[1] => $case[2] ) ) ) ) ) );
		}
		self::copy( 'edited', array( $plain => 'Neu.' ) );

		self::copy( 'first_click' );
		self::assertSame( 'Neu.', self::copy( 'text_a', $plain ) );
		self::assertSame( $text( self::found( 'eins.jpg', 'attachment' ), \AB_MCP_IT_Sites::url( 'a' ) ), self::on_a( $ids['mitte'], '_elementor_data' )[0] );
		foreach ( array_keys( $cases ) as $name ) {
			self::assertSame( 'post:builder builder:elementor:' . ( 'text-rahmen' === $name ? 'frame' : 'unread:script' ), self::locks_b( $ids[ $name ] )[0] ?? null, $name );
			self::assertSame( self::tree( 'Alt' ), self::on_a( $ids[ $name ], '_elementor_data' )[0], $name );
		}
	}
}
