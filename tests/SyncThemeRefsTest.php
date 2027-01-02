<?php
/**
 * A setting of a theme on its way from the staging copy to the live site
 * (AB_MCP_Sync_Refs::rewrite_theme()): its addresses, its images and the
 * numbers of its pages and menus are those of the live site, or the answer
 * names what has no counterpart there. The rows are a stand-in that answers
 * the few questions asked; what their SQL does, tests/integration shows.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Field_Refs;
use AB_MCP_Sync_Refs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/sync/class-sync-refs.php';
require_once __DIR__ . '/../includes/sync/class-sync-field-refs.php';
require_once __DIR__ . '/../includes/sync/class-sync-post-writer.php';

/**
 * The rows of the live site: its options, its posts (type, status, file) and
 * its menus.
 */
final class SyncThemeRefsRows {
	public $posts         = 'wp_posts';
	public $postmeta      = 'wp_postmeta';
	public $terms         = 'wp_terms';
	public $term_taxonomy = 'wp_term_taxonomy';
	public $options       = 'wp_options';
	public $last_error    = '';
	public $last_result   = array();
	/** @var array<string,string> */
	public $option = array( 'siteurl' => 'https://www.live.test' );
	/** @var array<int,array{0:string,1:string,2:string}> id => type, status, file. */
	public $post = array();
	/** @var int[] */
	public $menus = array();
	/** @var string A part of a query that is not answered. */
	public $fails = '';

	public function prepare( $query, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
	}

	public function query( $query ) {
		$this->last_result = array();
		if ( '' !== $this->fails && false !== strpos( $query, $this->fails ) ) {
			return false;
		}
		$rows = array();
		if ( preg_match( "/FROM wp_options WHERE option_name = '([^']*)'/", $query, $m ) ) {
			$rows = isset( $this->option[ $m[1] ] ) ? array( array( 'option_name' => $m[1], 'option_value' => $this->option[ $m[1] ], 'autoload' => 'yes' ) ) : array();
		} elseif ( preg_match( "/_wp_attached_file' AND m\.meta_value = (?:BINARY )?'([^']*)'/", $query, $m ) ) {
			foreach ( $this->post as $id => $post ) {
				if ( 'attachment' === $post[0] && $m[1] === $post[2] ) {
					$rows[] = array( 'post_id' => $id );
				}
			}
		} elseif ( preg_match( '/FROM wp_posts WHERE ID IN \( ([\d, ]+) \)/', $query, $m ) ) {
			foreach ( array_map( 'intval', explode( ',', $m[1] ) ) as $id ) {
				if ( isset( $this->post[ $id ] ) ) {
					$rows[] = array( 'id' => $id, 'post_type' => $this->post[ $id ][0], 'post_status' => $this->post[ $id ][1] );
				}
			}
		} elseif ( 1 === preg_match( '/FROM wp_posts WHERE ID = (\d+)/', $query, $m ) && ! isset( $this->post[ (int) $m[1] ] ) ) {
			$rows = array();
		} elseif ( preg_match( "/WHERE t\.term_id = (\d+) AND tt\.taxonomy = BINARY 'nav_menu'/", $query, $m ) ) {
			$rows = in_array( (int) $m[1], $this->menus, true ) ? array( array( 'term_id' => $m[1], 'taxonomy' => 'nav_menu' ) ) : array();
		} elseif ( preg_match( '/FROM wp_term_taxonomy WHERE term_id IN \( ([\d, ]+) \)/', $query, $m ) ) {
			foreach ( array_intersect( array_map( 'intval', explode( ',', $m[1] ) ), $this->menus ) as $id ) {
				$rows[] = array( 'id' => $id );
			}
		} else {
			throw new \LogicException( 'A question the stand-in does not know: ' . $query );
		}
		$this->last_result = array_map( static fn( $row ) => (object) $row, $rows );
		return count( $rows );
	}
}

final class SyncThemeRefsTest extends TestCase {

	/** @var mixed */
	private $saved;

	protected function setUp(): void {
		$this->saved           = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']       = new SyncThemeRefsRows();
		$GLOBALS['wpdb']->post = array(
			120 => array( 'attachment', 'inherit', '2026/12/kopf.jpg' ),
			130 => array( 'attachment', 'inherit', '2026/12/anderes.jpg' ),
			200 => array( 'page', 'publish', '' ),
			210 => array( 'oceanwp_library', 'publish', '' ),
			220 => array( 'page', 'trash', '' ),
		);
		$GLOBALS['wpdb']->menus = array( 50 );
		$GLOBALS['ab_test_home'] = 'https://www.live.test';
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->saved;
		unset( $GLOBALS['ab_test_home'] );
	}

	private const ADDRESSES = array( 'https://staging.test' => 'https://www.live.test' );

	private static function plan( array $addresses = self::ADDRESSES ): array {
		return AB_MCP_Sync_Refs::plan(
			array(
				'post' => array( 12 => 120, 13 => 130, 20 => 200, 21 => 210, 22 => 220 ),
				'term' => array( 5 => 50 ),
			),
			$addresses,
			array( 'rules' => array(), 'verbose' => false, 'index' => false, 'pages' => static fn() => false )
		);
	}

	/** The image a place names on the copy, as the line of the package has it. */
	private static function image( string $at, int $id ): array {
		return array( 'space' => 'post', 'id' => $id, 'at' => 'theme_mod:' . $at, 'strength' => 'strong' );
	}

	/** What the numbers of a setting name on the copy: nothing, of a list that is whole. */
	private const NOTHING = array( 'whole' => true, 'at' => array() );

	/** @return mixed The value, or the missing where there is one. */
	private static function written( string $key, $value, array $refs = array(), array $hits = self::NOTHING, ?array $plan = null, string $row = 'theme_mods_ocean' ) {
		$out = AB_MCP_Sync_Refs::rewrite_theme( $row, $key, $value, $refs, $hits, $plan ?? self::plan() );
		self::assertSame( array() === $out['missing'] && $value !== $out['value'], array() === $out['missing'] && $out['changed'], 'changed says whether the value is another.' );
		return array() === $out['missing'] ? $out['value'] : $out['missing'];
	}

	/* --------------------------------------------- addresses and images */

	public function testASettingIsWrittenWithTheAddressesAndImagesOfThisSite(): void {
		self::assertSame( '#ff0000', self::written( 'background_color', '#ff0000' ) );
		self::assertSame( 'https://www.live.test/kontakt/', self::written( 'button_url', 'https://staging.test/kontakt/' ) );
		self::assertSame( 'https://www.live.test/?page_id=200', self::written( 'button_url', 'https://staging.test/?page_id=20' ) );
		self::assertSame( '/?page_id=200', self::written( 'button_url', '/?page_id=20' ), 'An address from the root as well.' );
		self::assertSame( array( 'desktop' => array( 'url' => 'https://www.live.test/a/', 'an' => true, 'x' => 1.5 ) ), self::written( 'button', array( 'desktop' => array( 'url' => 'https://staging.test/a/', 'an' => true, 'x' => 1.5 ) ) ) );
		// Packed once more, as some themes keep it.
		self::assertSame( serialize( array( 'url' => 'https://www.live.test/a/' ) ), self::written( 'button', serialize( array( 'url' => 'https://staging.test/a/' ) ) ) );
		self::assertSame( '{"url":"https:\/\/www.live.test\/a\/"}', self::written( 'button', '{"url":"https:\/\/staging.test\/a\/"}' ) );
		// An image by its number, by its address, and by both.
		self::assertSame( 120, self::written( 'header_sticky_logo', 12, array( self::image( 'header_sticky_logo', 12 ) ) ) );
		self::assertSame( '120', self::written( 'header_sticky_logo', '12', array( self::image( 'header_sticky_logo', 12 ) ) ) );
		self::assertSame( 'https://www.live.test/wp-content/uploads/2026/12/kopf.jpg', self::written( 'background_image', 'https://staging.test/wp-content/uploads/2026/12/kopf.jpg', array( self::image( 'background_image', 12 ) ) ) );
		self::assertSame( 'https://www.live.test/wp-content/uploads/2026/12/kopf.jpg?v=2#oben', self::written( 'background_image', 'https://staging.test/wp-content/uploads/2026/12/kopf.jpg?v=2#oben', array( self::image( 'background_image', 12 ) ) ) );
		self::assertSame(
			array( 'background-image' => 'https://www.live.test/wp-content/uploads/2026/12/kopf.jpg', 'background-media' => 120 ),
			self::written( 'bg', array( 'background-image' => 'https://staging.test/wp-content/uploads/2026/12/kopf.jpg', 'background-media' => 12 ), array( self::image( 'bg.background-image', 12 ), self::image( 'bg.background-media', 12 ) ), self::NOTHING, null, 'astra-settings' )
		);
		self::assertSame( 'a{background:url(https://www.live.test/wp-content/uploads/2026/12/kopf.jpg)}', self::written( 'css', 'a{background:url(https://staging.test/wp-content/uploads/2026/12/kopf.jpg)}' ), 'An image in a text, by its file here.' );
		self::assertSame( 0, self::written( 'header_sticky_logo', 0 ) );
		self::assertSame( '', self::written( 'header_sticky_logo', '' ) );
		$out = AB_MCP_Sync_Refs::rewrite_theme( 'theme_mods_ocean', 'header_sticky_logo', 12, array( self::image( 'header_sticky_logo', 12 ) ), self::NOTHING, self::plan() );
		self::assertSame( array( 12 => 120 ), $out['images'], 'The images it names, by their pairs.' );
	}

	public function testWhatHasNoCounterpartHereIsNamed(): void {
		$file = 'https://staging.test/wp-content/uploads/2026/12/';
		// The image has no pair yet: named by its number, which the same click may still bring.
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'header_sticky_logo', 77, array( self::image( 'header_sticky_logo', 77 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'background_image', $file . 'neu.jpg', array( self::image( 'background_image', 77 ) ) ) );
		// Deleted on the copy: no reference stands in the line, whatever its old pair says.
		self::assertSame( array( array( 'space' => 'post', 'id' => 12 ) ), self::written( 'header_sticky_logo', 12 ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'background_image', $file . 'kopf.jpg' ) );
		// The pair names another file here, or its counterpart is no image any more.
		self::assertSame( array( array( 'space' => 'post', 'id' => 13 ) ), self::written( 'background_image', $file . 'kopf.jpg', array( self::image( 'background_image', 13 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 20 ) ), self::written( 'header_sticky_logo', 20, array( self::image( 'header_sticky_logo', 20 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'css', 'a{background:url(' . $file . 'neu.jpg)}' ) );
		self::assertSame( array( array( 'space' => 'spelling', 'id' => 0 ) ), self::written( 'header_sticky_logo', '012' ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'button_url', 'https://staging.test/?page_id=77' ) );
		// The uploads of this site have another address: the file would not be there.
		$GLOBALS['wpdb']->option['upload_url_path'] = 'https://bilder.live.test';
		self::assertSame( array( array( 'space' => 'post', 'id' => 12 ) ), self::written( 'background_image', $file . 'kopf.jpg', array( self::image( 'background_image', 12 ) ) ) );
		self::assertSame( 'https://www.live.test/?page_id=200', self::written( 'button_url', 'https://staging.test/?page_id=20', array( self::image( 'button_url', 20 ) ) ), 'A page is no file.' );
		self::assertSame( 'https://www.live.test?page_id=200', self::written( 'button_url', 'https://staging.test?page_id=20', array( self::image( 'button_url', 20 ) ) ), 'The end of a host is no file either.' );
		// Uploads both sites share: nothing to rewrite, and the image needs its pair all the same.
		self::assertSame( 'https://bilder.live.test/2026/12/kopf.jpg', self::written( 'background_image', 'https://bilder.live.test/2026/12/kopf.jpg', array( self::image( 'background_image', 12 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'background_image', 'https://bilder.live.test/2026/12/neu.jpg', array( self::image( 'background_image', 77 ) ) ) );
	}

	public function testAnImageInATextIsLookedUpWhereverTheUploadsAre(): void {
		$GLOBALS['wpdb']->option['upload_path'] = 'wp-content/medien';
		self::assertSame( 'a{background:url(https://www.live.test/wp-content/medien/2026/12/kopf.jpg)}', self::written( 'css', 'a{background:url(https://staging.test/wp-content/medien/2026/12/kopf.jpg)}' ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'css', 'a{background:url(https://staging.test/wp-content/medien/2026/12/neu.jpg)}' ) );
	}

	/** An address from the root names the file of the site that shows it: here another than on the copy, unless its pair says it is the same. */
	public function testAnImageFromTheRootNeedsItsPairAsAnyOther(): void {
		$file = '/wp-content/uploads/2026/12/';
		self::assertSame( $file . 'kopf.jpg?v=2', self::written( 'background_image', $file . 'kopf.jpg?v=2', array( self::image( 'background_image', 12 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'background_image', $file . 'neu.jpg', array( self::image( 'background_image', 77 ) ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 13 ) ), self::written( 'background_image', $file . 'kopf.jpg', array( self::image( 'background_image', 13 ) ) ), 'The pair names another file here.' );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'background_image', $file . 'kopf.jpg' ), 'No reference stands in the line.' );
		self::assertSame( 'a{background:url(' . $file . 'kopf.jpg)}', self::written( 'css', 'a{background:url(' . $file . 'kopf.jpg)}' ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'css', 'a{background:url("' . $file . 'neu.jpg")}' ) );
		foreach ( array( '/kontakt/', '/wp-content/themes/ocean/a.jpg', 'x/wp-content/uploads/2026/12/neu.jpg', '10px/1.5' ) as $other ) {
			self::assertSame( $other, self::written( 'button_url', $other ), $other );
		}
		$else = 'https://bilder.test/?src=' . $file . 'neu.jpg';
		self::assertSame( $else, self::written( 'button_url', $else ), 'Inside the address of another site it names nothing here.' );
		$GLOBALS['wpdb']->option['upload_path'] = 'wp-content/medien';
		self::assertSame( array( array( 'space' => 'post', 'id' => 12 ) ), self::written( 'background_image', $file . 'kopf.jpg', array( self::image( 'background_image', 12 ) ) ), 'The uploads of this site are elsewhere: the file would not be there.' );
		$GLOBALS['wpdb']->option['upload_url_path'] = 'https://bilder.live.test';
		self::assertSame( '/a.jpg', self::written( 'background_image', '/a.jpg' ), 'From the root of this site nothing leads to uploads elsewhere.' );
		$GLOBALS['wpdb']->option['upload_url_path'] = 'https://bilder.live.test/medien';
		self::assertSame( array( array( 'space' => 'post', 'id' => 12 ) ), self::written( 'background_image', '/medien/2026/12/kopf.jpg', array( self::image( 'background_image', 12 ) ) ), 'Nor does a folder of the same name on the other host.' );
	}

	public function testARowThatIsNotReadIsNotTakenForNothing(): void {
		$GLOBALS['wpdb']->fails = 'wp_options';
		self::assertSame( array( array( 'space' => 'unread', 'id' => 0 ) ), self::written( 'background_image', 'https://staging.test/wp-content/uploads/2026/12/kopf.jpg', array( self::image( 'background_image', 12 ) ) ) );
		$GLOBALS['wpdb']->fails = 'wp_posts';
		self::assertSame( array( array( 'space' => 'unread', 'id' => 0 ) ), self::written( 'header_sticky_logo', 12, array( self::image( 'header_sticky_logo', 12 ) ) ) );
	}

	/** A text with a tag, a block or a shortcode, as the content of a text widget. */
	public function testATextWithATagOrAShortcodeIsWrittenAsTheContentOfAWidget(): void {
		self::assertSame( '<p>[gallery ids="120,130"]</p>', self::written( 'footer_text', '<p>[gallery ids="12,13"]</p>' ) );
		self::assertSame( '<!-- wp:image {"id":120} --><figure><img/></figure><!-- /wp:image -->[gallery ids="130"] https://www.live.test/a/', self::written( 'footer_text', '<!-- wp:image {"id":12} --><figure><img/></figure><!-- /wp:image -->[gallery ids="13"] https://staging.test/a/' ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'footer_text', '[gallery ids="77"]' ) );
		// A number nobody knows in a shortcode: the lock of the content, by what it names on the copy.
		self::assertSame( '[acme box="7"]', self::written( 'footer_text', '[acme box="7"]' ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 12 ) ), self::written( 'footer_text', '[acme box="12"]' ) );
		$new = array( 'whole' => true, 'at' => array( 'post' => array( 7 => array( 'type' => 'page', 'name' => 'neu' ) ) ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 7 ) ), self::written( 'footer_text', '[acme box="7"]', array(), $new ) );
		self::assertSame( array( 7 ), AB_MCP_Sync_Refs::theme_numbers( array( 'a' => '[acme box="7"]', 'b' => '9' ) ), 'What the plan asks the copy for beside the numbers of the fields.' );
		self::assertSame( array( 7 ), AB_MCP_Sync_Refs::theme_numbers( '{"rows":[{"text":"[acme box=\\"7\\"]"}],"b":9}' ), 'In a text of JSON as well.' );
		// The number of a form of WPForms: by its pair, else as one nobody knows.
		self::assertSame( array( '[wpforms id="120"]', '[wpforms id="7"]', array( array( 'space' => 'number', 'id' => 7 ) ) ), array( self::written( 'footer_text', '[wpforms id="12"]' ), self::written( 'footer_text', '[wpforms id="7"]' ), self::written( 'footer_text', '[wpforms id="7"]', array(), $new ) ) );
		self::assertSame( array( 7 ), AB_MCP_Sync_Refs::theme_numbers( '[wpforms id="7"]' ) );
		// Two references in a spelling that is not rewritten as the core reads it.
		self::assertContains( array( 'space' => 'spelling', 'id' => 0 ), self::written( 'footer_text', '[gallery ids="012"]' ) );
	}

	/** An image a content names by its address alone needs its counterpart at that address, as one in a rule of CSS does. */
	public function testAnImageAContentNamesByItsAddressNeedsItsCounterpartThere(): void {
		$text = static fn( string $site, string $file ): string => '[acme box="7"] ' . $site . '/wp-content/uploads/2026/12/' . $file . ' Wir';
		self::assertSame( $text( 'https://www.live.test', 'kopf.jpg' ), self::written( 'footer_text', $text( 'https://staging.test', 'kopf.jpg' ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'footer_text', $text( 'https://staging.test', 'neu.jpg' ) ), 'No image is there.' );
		$GLOBALS['wpdb']->post[140] = array( 'attachment', 'inherit', '2026/12/fremd.jpg' );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'footer_text', $text( 'https://staging.test', 'fremd.jpg' ) ), 'One the copy does not have.' );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'footer_text', $text( '', 'neu.jpg' ) ), 'From the root of the site.' );
		self::assertSame( '[acme box="7"] https://www.live.test/kontakt/', self::written( 'footer_text', '[acme box="7"] https://staging.test/kontakt/' ), 'A page is no file.' );
	}

	/** A rule of CSS with a selector of an attribute reads as content: the image it names is asked for as well. */
	public function testAnImageInARuleWithASelectorOfAnAttributeNeedsItsCounterpart(): void {
		$rule = static fn( string $site, string $file ): string => 'a[target="_blank"]{background:url(' . $site . '/wp-content/uploads/2026/12/' . $file . ')}';
		self::assertSame( $rule( 'https://www.live.test', 'kopf.jpg' ), self::written( 'css', $rule( 'https://staging.test', 'kopf.jpg' ) ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 0 ) ), self::written( 'css', $rule( 'https://staging.test', 'neu.jpg' ) ) );
	}

	/** In a text of JSON only addresses are written: what its place asks for beyond that stays with its whole setting. */
	public function testWhatATextOfJsonHoldsBeyondAddressesStays(): void {
		$stays = array( array( 'space' => 'value', 'id' => 0 ) );
		$link  = '{"text":"<b>Rot<\/b>","url":"https:\/\/staging.test\/a\/","rows":[{"icon":"fa-x","note":"[acme]"}]}';
		self::assertSame( str_replace( 'staging.test', 'www.live.test', $link ), self::written( 'features', $link ) );
		self::assertSame( '{"text":"[acme box=\\"7\\"]"}', self::written( 'features', '{"text":"[acme box=\\"7\\"]"}' ), 'A number that names nothing on either site.' );
		self::assertContains( $stays[0], self::written( 'features', '{"text":"[gallery ids=\\"12,13\\"]"}' ) );
		self::assertContains( $stays[0], self::written( 'features', (string) json_encode( array( array( 'text' => json_encode( array( 'a' => '<!-- wp:image {"id":12} /-->' ) ) ) ) ) ), 'One text of JSON in another.' );
		$packed = static fn( string $url ): string => (string) json_encode( array( 'a' => serialize( array( 'u' => $url ) ) ) );
		self::assertSame( $packed( 'rot' ), self::written( 'features', $packed( 'rot' ) ) );
		self::assertContains( $stays[0], self::written( 'features', $packed( 'https://staging.test/a/' ) ), 'Its lengths would no longer be right.' );
		// A number a table knows, whatever else its place is called.
		$astra = AB_MCP_Sync_Refs::rewrite_theme( 'astra-settings', 'hero-size', '{"background-media":12}', array(), self::NOTHING, self::plan() );
		self::assertContains( $stays[0], $astra['missing'] );
	}

	public function testTheAddressOfAFileIsReadWithoutItsQuery(): void {
		$uploads                 = 'https://staging.test/wp-content/uploads';
		$GLOBALS['ab_test_home'] = 'https://staging.test/blog';
		foreach ( array( '', '?v=2', '#oben', '?a=1#b' ) as $behind ) {
			self::assertSame( '2026/12/a b.jpg', AB_MCP_Sync_Refs::upload_file( 'http://staging.test/wp-content/uploads/2026/12/a b.jpg' . $behind, $uploads ) );
		}
		self::assertSame( '2026/12/a b.jpg', AB_MCP_Sync_Refs::upload_file( '/wp-content/uploads/2026/12/a b.jpg?v=2', $uploads ), 'From the root as well.' );
		self::assertSame( '', AB_MCP_Sync_Refs::upload_file( '/kontakt/', 'https://bilder.test' ) );
		self::assertSame( '', AB_MCP_Sync_Refs::upload_file( '/medien/a.jpg', 'https://bilder.test/medien' ), 'A folder of another host is none from the root of this site.' );
		foreach ( array( '//staging.test/wp-content/uploads', '/a/wp-content/uploads/a.jpg', 'https://staging.test/wp-content/uploads-2/a.jpg', 'Bild: ' . $uploads . '/a.jpg', 'https://staging.test/?x=' . $uploads . '/a.jpg', 12, null ) as $value ) {
			self::assertSame( '', AB_MCP_Sync_Refs::upload_file( $value, $uploads ) );
		}
		self::assertSame( '', AB_MCP_Sync_Refs::upload_file( $uploads . '/a.jpg', null ), 'Where the uploads are is not known.' );
	}

	/* --------------------------------------------- numbers and measures */

	/** What the numbers 7 and 50 name on the copy: a new page, and a new post. */
	private const NEW = array( 'whole' => true, 'at' => array( 'post' => array( 7 => array( 'type' => 'page', 'name' => 'neu' ), 50 => array( 'type' => 'post', 'name' => 'neu' ) ) ) );

	public function testAMeasureGoesAsItIsAndANumberByItsPair(): void {
		// 50 is a new post on the copy: a radius of 50 all the same.
		self::assertSame( 50, self::written( 'button-radius', 50, array(), self::NEW ) );
		self::assertSame( array( 'desktop' => array( 'top' => '50', 'left' => 7 ) ), self::written( 'container-padding', array( 'desktop' => array( 'top' => '50', 'left' => 7 ) ), array(), self::NEW ) );
		self::assertSame( '{"fontSize":50}', self::written( 'schrift', '{"fontSize":50}', array(), self::NEW ) );
		// In a field nobody knows the number may be that post.
		self::assertSame( array( array( 'space' => 'number', 'id' => 50 ) ), self::written( 'beitrag', 50, array(), self::NEW ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 50 ) ), self::written( 'scroll', array( 'top' => 50 ), array(), self::NEW ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 7 ) ), self::written( 'einstellung', '{"x":{"ziel":"7"}}', array(), self::NEW ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 50 ) ), self::written( 'footer_template_size', 50, array(), self::NEW ), 'A field that names a template is no measure.' );
		self::assertSame( array( array( 'space' => 'number', 'id' => 12 ) ), self::written( 'bild', 12 ), 'It has another number here.' );
		self::assertSame( 9, self::written( 'spalten', 9, array(), self::NEW ), 'It names nothing on the copy.' );
		// The click still brings post 50: the number stays another one, so it is never named as waiting for it.
		$out = AB_MCP_Sync_Refs::rewrite_theme( 'theme_mods_ocean', 'beitrag', 50, array(), self::NEW, self::plan() );
		self::assertSame( $out['missing'], \AB_MCP_Sync_Post_Writer::unresolved( $out['missing'], array( 'post' => array( 50 => true ) ) ) );
		self::assertSame( array( array( 'space' => 'number', 'id' => 9 ) ), self::written( 'spalten', 9, array(), array() ), 'What it names there is not known.' );
	}

	public function testATemplateAPageOrAMenuOfAThemeGoesByItsPair(): void {
		$on = array( 'whole' => true, 'at' => array( 'post' => array_fill_keys( array( 20, 21, 22, 77 ), array( 'type' => '', 'name' => '' ) ), 'term' => array( 5 => array( 'type' => 'menu', 'name' => 'a' ) ) ) );
		self::assertSame( '210', self::written( 'ocean_header_template', '21', array(), $on ) );
		self::assertSame( 200, self::written( 'op_portfolio_page', 20, array(), $on ) );
		self::assertSame( '50', self::written( 'ocean_center_header_left_menu', '5', array(), $on ) );
		self::assertSame( '0', self::written( 'ocean_header_template', '0', array(), $on ) );
		self::assertSame( array( array( 'space' => 'post', 'id' => 77 ) ), self::written( 'ocean_header_template', '77', array(), $on ), 'No pair.' );
		self::assertSame( array( array( 'space' => 'post', 'id' => 22 ) ), self::written( 'op_portfolio_page', '22', array(), $on ), 'Its counterpart lies in the trash.' );
		self::assertSame( array( array( 'space' => 'post', 'id' => 21 ) ), self::written( 'ocean_header_template', '21' ), 'Deleted on the copy, whatever its old pair says.' );
		self::assertSame( array( array( 'space' => 'spelling', 'id' => 0 ) ), self::written( 'ocean_header_template', '021', array(), $on ) );
	}

	/** @return array<string,array{0:string,1:mixed,2:string,3:int}> */
	public static function numbers(): array {
		return array(
			'a radius'                       => array( 'button-radius', 50, 'measure', 0 ),
			'a word in camel case'           => array( 'btn.borderRadius', '12', 'measure', 0 ),
			'below a field of a measure'     => array( 'container_padding.tablet.right', 12, 'measure', 0 ),
			'a duration'                     => array( 'animationDuration', 300, 'measure', 0 ),
			'the size of an image'           => array( 'header_image_size', 12, 'unknown', 0 ),
			'the width of a page'            => array( 'page2_width', 12, 'unknown', 0 ),
			'posts'                          => array( 'postsSize', 12, 'unknown', 0 ),
			'an id'                          => array( 'widthID', 12, 'unknown', 0 ),
			'a side alone'                   => array( 'scroll.top', 12, 'unknown', 0 ),
			'a word that holds one'          => array( 'resized', 12, 'unknown', 0 ),
			'an image with a pair'           => array( 'custom_logo', 12, 'mapped', 120 ),
			'an image without one'           => array( 'custom_logo', 77, 'unmapped', 77 ),
			'an image, whose pair is a page' => array( 'custom_logo', 20, 'unmapped', 20 ),
			'a template'                     => array( 'ocean_footer_widgets_template', '21', 'mapped', 210 ),
			'a menu'                         => array( 'ocean_center_header_left_menu', '5', 'mapped', 50 ),
			'a menu, never a post'           => array( 'ocean_center_header_left_menu', '12', 'unmapped', 12 ),
			'in another spelling'            => array( 'custom_logo', '012', 'unmapped', 0 ),
			'nothing'                        => array( 'custom_logo', '', 'none', 0 ),
			'no number'                      => array( 'beitrag', 'rot', 'none', 0 ),
			'a list of numbers'              => array( 'beitrag', '12, 13', 'unknown', 0 ),
		);
	}

	#[DataProvider( 'numbers' )]
	public function testWhatANumberInASettingOfAThemeIs( string $at, $value, string $is, int $id ): void {
		self::assertSame( array( 'is' => $is, 'id' => $id ), AB_MCP_Sync_Refs::theme_number( 'theme_mods_ocean', $at, $value, self::plan()['map'] ) );
	}

	public function testANumberWhoseRowIsNotReadIsNotTakenForNone(): void {
		$GLOBALS['wpdb']->fails = 'wp_posts';
		self::assertSame( array( 'is' => 'unread', 'id' => 0 ), AB_MCP_Sync_Refs::theme_number( 'theme_mods_ocean', 'custom_logo', 12, self::plan()['map'] ) );
	}

	/* ------------------------------------------------- the last barrier */

	/** @return array<string,array{0:array<string,string>,1:mixed,2:bool}> */
	public static function copies(): array {
		$host   = array( 'https://staging.test' => 'https://www.live.test' );
		$port   = array( 'http://localhost:8881' => 'http://localhost:8882' );
		$folder = array( 'https://kopie.test/probe' => 'https://www.live.test' );
		$same   = array( 'https://www.live.test/kopie' => 'https://www.live.test' );
		$both   = array( 'https://staging.test' => 'https://www.live.test', 'https://staging.test/wp' => 'https://www.live.test/wp' );
		$longer = array( 'https://live.test' => 'https://www.live.test' );
		$deeper = array( 'https://live.test/shop/kopie' => 'https://live.test/shop' );
		$behind = array( 'https://live.test.example' => 'https://live.test' );
		return array(
			'the host alone'               => array( $host, 'Siehe staging.test.', true ),
			'in capital letters'           => array( $host, 'HTTPS://Staging.TEST/x', true ),
			'with slashes of JSON'         => array( $host, 'x https:\\/\\/staging.test\\/x', true ),
			'percent-encoded'              => array( $host, 'https%3A%2F%2Fstaging%2Etest%2Fx', true ),
			'encoded twice'                => array( $host, 'https%253A%252F%252Fstaging.test%252Fx', true ),
			'as an entity'                 => array( $host, 'https:&#47;&#47;staging&#46;test/x', true ),
			'escaped by its code'          => array( $host, 'https:\\u002f\\u002fstaging\\u002etest', true ),
			'with the port of its scheme'  => array( $host, 'https://staging.test:443/x', true ),
			'a mail address'               => array( $host, 'info@staging.test', true ),
			'in a key'                     => array( $host, array( 'https://staging.test/a' => 1 ), true ),
			'in a packed text'             => array( $host, array( 'a' => serialize( array( 'b' => 'staging.test' ) ) ), true ),
			'another host'                 => array( $host, 'https://x.staging.test.example/ mystaging.test staging.testing', false ),
			'another port'                 => array( $host, 'https://staging.test:8443/', false ),
			'the live site'                => array( $host, array( 'https://www.live.test/a', 50, true, null, 1.5, 'https%3A%2F%2Fwww.live.test' ), false ),
			'a port of its own'            => array( $port, 'localhost:8881/x', true ),
			'a port, encoded'              => array( $port, 'localhost%3A8881', true ),
			'the port of the live site'    => array( $port, 'http://localhost:8882/x localhost localhost:88811', false ),
			'the folder'                   => array( $folder, '/probe/bild.jpg', true ),
			'the folder in CSS'            => array( $folder, 'a{background:url(/probe/bild.jpg)}', true ),
			'the folder, slashes of JSON'  => array( $folder, '{"a":"\\/probe\\/bild.jpg"}', true ),
			'the folder, encoded'          => array( $folder, '%2Fprobe%2Fbild.jpg', true ),
			'the folder as the whole path' => array( $folder, '/probe', true ),
			'the folder inside a path'     => array( $folder, array( '/a/probe/b', '/proben/', 'https://www.live.test/probe/a', 'https:\\/\\/www.live.test\\/probe\\/a', 'eine/probe/' ), false ),
			'one host, its folder'         => array( $same, 'www.live.test/kopie/x', true ),
			'one host, encoded'            => array( $same, 'https%3A%2F%2Fwww.live.test%2Fkopie', true ),
			'one host, the path'           => array( $same, '/kopie/x', true ),
			'one host, never it alone'     => array( $same, array( 'https://www.live.test/', 'www.live.test', 'https://www.live.test/kopieren/', '/kopieren' ), false ),
			'a folder both have'           => array( $both, '/wp/wp-content/a.jpg', false ),
			'a host inside the live one'   => array( $longer, 'https://www.live.test/a', false ),
			'the shorter host'             => array( $longer, 'https://live.test/a', true ),
			'a folder inside the live one' => array( $deeper, '/shop/kopie/kontakt', true ),
			'with its host, encoded'       => array( $deeper, 'https%3A%2F%2Flive.test%2Fshop%2Fkopie%2Fx', true ),
			'the live folder'              => array( $deeper, array( '/shop/kontakt', 'https://live.test/shop/x', '/shop' ), false ),
			'a host behind the live one'   => array( $behind, 'https%3A%2F%2Flive.test.example%2Fx', true ),
			'the live host before it'      => array( $behind, array( 'https://live.test/x', 'Siehe live.test.' ), false ),
			'another domain behind it'     => array( $host, 'https://staging.test.example/x', false ),
		);
	}

	#[DataProvider( 'copies' )]
	public function testAValueThatStillNamesTheCopyIsSeen( array $addresses, $value, bool $names ): void {
		self::assertSame( $names, AB_MCP_Sync_Refs::names_copy( $value, self::plan( $addresses ) ), (string) json_encode( $value ) );
	}

	/** @return array<string,array{0:string,1:mixed,2:bool}> The folder of this site on the disk, a value, and whether it leads to the copy in the folder staging. */
	public static function own_copies(): array {
		return array(
			'the folder of a short path'         => array( '/app/', '/app/staging', true ),
			'a file in it'                       => array( '/app/', 'It is /app/staging/index.php here.', true ),
			'with slashes of JSON'               => array( '/app/', '{"a":"\\/app\\/staging\\/x"}', true ),
			'percent-encoded'                    => array( '/app/', 'dir=%2Fapp%2Fstaging%2Fx', true ),
			'after a line break of JSON'         => array( '/app/', '{"a":"x\\n\\/app\\/staging"}', true ),
			'as an address of a file'            => array( '/app/', 'file:///app/staging/x', true ),
			'on a longer path'                   => array( '/var/www/', "Pfad /var/www/staging/wp-content/uploads/", true ),
			'on a disk with a letter'            => array( 'C:\\htdocs\\', 'C:\\htdocs\\staging\\x and C:/htdocs/staging', true ),
			'the end of another path'            => array( '/var/www/', '/opt/var/www/staging/', false ),
			'the end of another path, as JSON'   => array( '/var/www/', '"\\/opt\\/var\\/www\\/staging\\/"', false ),
			'a folder of a website'              => array( '/app/', 'https://docs.example.org/app/staging/', false ),
			'a folder that begins so'            => array( '/app/', array( '/app/staging-2/', '/app/stagings', '/app/staging.old/x' ), false ),
			'only this site'                     => array( '/app/', array( '/app/wp-content/x', '/app' ), false ),
			'at the root of the disk, a mention' => array( '/', 'The folder is called /staging here.', false ),
			'at the root of the disk, what lies in it' => array( '/', '/staging/wp-content/x', true ),
			'its address'                        => array( '/app/', 'See https://live.example.com/staging/x', true ),
			'its address, slashes of JSON'       => array( '/app/', 'https:\\/\\/live.example.com\\/staging\\/x', true ),
			'its address, JSON in JSON'          => array( '/app/', 'https:\\\\/\\\\/live.example.com\\\\/staging', true ),
			'its address, encoded'               => array( '/app/', '?u=https%3A%2F%2Flive.example.com%2Fstaging', true ),
			'its address without a scheme'       => array( '/app/', 'live.example.com/staging and //live.example.com/staging', true ),
			'its name in the path of another address' => array( '/app/', 'https://docs.example.org/sites/live.example.com/staging/', false ),
			'the same with slashes of JSON'      => array( '/app/', array( 'https:\\/\\/docs.example.org\\/sites\\/live.example.com\\/staging\\/', 'https:\\\\/\\\\/docs.example.org\\\\/sites\\\\/live.example.com\\\\/staging' ), false ),
			'another host'                       => array( '/app/', array( 'https://my-live.example.com/staging/', 'https://live.example.com.example.org/staging' ), false ),
			'this site'                          => array( '/app/', array( 'https://live.example.com/a/staging', 'https://live.example.com/staging-2/' ), false ),
		);
	}

	#[DataProvider( 'own_copies' )]
	public function testAValueThatLeadsToTheCopyThisSiteMadeOfItselfIsSeen( string $root, $value, bool $leads ): void {
		$of       = static fn( string $name ): \ReflectionMethod => new \ReflectionMethod( AB_MCP_Sync_Refs::class, $name );
		$patterns = $of( 'copy_patterns' )->invoke( null, self::plan( array( 'https://live.example.com/staging' => 'https://live.example.com' ) ), false );
		self::assertCount( 1, $patterns );
		$patterns[] = $of( 'disk_pattern' )->invoke( null, $root, 'staging' );
		self::assertSame( $leads, $of( 'matches_any' )->invoke( null, $value, $patterns ), (string) json_encode( array( $value, $patterns ) ) );
	}

	public function testWhatStillNamesTheCopyAfterTheRewriteDoesNotGo(): void {
		$copy = array( array( 'space' => 'address', 'id' => 0 ) );
		self::assertSame( $copy, self::written( 'footer_note', 'Siehe STAGING.test' ) );
		self::assertSame( $copy, self::written( 'share', 'https://teilen.test/?u=x%2Fstaging.test%2Fa' ) );
		self::assertSame( $copy, self::written( 'links', array( 'staging.test' => 'rot' ) ) );
		self::assertSame( $copy, self::written( 'footer_text', '<p>Siehe staging.test</p>' ) );
		self::assertSame( $copy, self::written( 'bild', '/probe/a.jpg', array(), self::NOTHING, self::plan( array( 'https://kopie.test/probe' => 'https://www.live.test' ) ) ) );
	}
}
