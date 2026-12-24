<?php
/**
 * What a release of WordPress brings of its own, with «Put this state live»:
 * its default theme. The suite click runs on the releases of the matrix in
 * .github/workflows/ci.yml, and every other case of it on Twenty Twenty-Five;
 * nothing here names a theme, so a new release needs no change. Site B is
 * the copy as PutLiveCopyTest makes it, whose helpers these cases use.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once __DIR__ . '/SyncPickupPairsTest.php';

final class ClickCoreReleaseTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const LIVE = 'Live. Your visitors see it now.';

	/** @var string[] The patterns a case registered in this process. */
	private $patterns = array();

	protected function setUp(): void {
		self::copy( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
	}

	protected function tearDown(): void {
		array_map( 'unregister_block_pattern', $this->patterns );
		$this->patterns = array();
		AB_MCP_Sync_Pickup::cancel();
		self::copy( 'leave_copy' );
		$this->media_tear_down();
		// The theme of before.
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/** A private helper of PutLiveCopyTest, by its name. */
	private static function copy( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/**
	 * The contents of pages built of the patterns of the theme this site has
	 * now, each pattern once, some to a page.
	 *
	 * @return string[]
	 */
	private function pages_of( string $theme ): array {
		$registry = \WP_Block_Patterns_Registry::get_instance();
		$before   = array_column( $registry->get_all_registered(), 'name' );
		_register_theme_block_patterns();
		$all            = array_column( $registry->get_all_registered(), 'content', 'name' );
		$this->patterns = array_diff( array_keys( $all ), $before );
		$own            = array_filter( $all, static fn( string $name ): bool => 0 === strpos( $name, $theme . '/' ), ARRAY_FILTER_USE_KEY );
		self::assertNotEmpty( $own, "The patterns of $theme." );
		return array_map( static fn( array $some ): string => implode( "\n\n", $some ), array_chunk( $own, 14 ) );
	}

	/**
	 * Prüft, on a live site with the default theme of this WordPress: pages
	 * built of every pattern the theme offers, changed on the copy, and a new
	 * page of the same go live with the click, byte for byte, the pictures of
	 * the theme under the address of the live site; a visitor sees the change
	 * in that theme; «Undo» brings the state of before back.
	 * Sonst: a block the new theme uses holds every page back that is made
	 * with it, on each site that takes WordPress as it comes.
	 */
	public function testPagesOfTheDefaultThemeOfThisWordPressGoLive(): void {
		$theme = \WP_Theme::get_core_default_theme();
		self::assertInstanceOf( \WP_Theme::class, $theme );
		$theme = $theme->get_stylesheet();
		( new \ReflectionMethod( PutLiveTest::class, 'theme' ) )->invoke( null, 'a', $theme );
		wp_cache_flush();
		self::assertSame( $theme, get_stylesheet() );
		$was = array();
		foreach ( $this->pages_of( $theme ) as $i => $text ) {
			$was[ self::copy( 'page_a', "muster-$i", $text ) ] = $text;
		}
		$now = static fn(): array => array_map( static fn( int $id ): string => self::copy( 'text_a', $id ), array_combine( array_keys( $was ), array_keys( $was ) ) );
		self::assertSame( $was, $now() );
		$new     = array_map( static fn( string $text ): string => "<!-- wp:paragraph -->\n<p>Auf der Kopie geändert.</p>\n<!-- /wp:paragraph -->\n\n" . $text, $was );
		$on_copy = static fn( string $text ): string => str_replace( AB_MCP_IT_Sites::url( 'a' ), PutLiveCopyTest::COPY, $text );

		self::copy( 'a_copy' );
		self::assertSame( $theme, AB_MCP_IT_Sites::option_row( 'b', 'stylesheet' )['option_value'] );
		self::copy( 'edited', array_map( $on_copy, $new ) );
		self::on_b( self::args( 'page', 'angebot', $on_copy( reset( $was ) ) ) );
		$said = self::copy( 'first_click' );
		$held = array();
		foreach ( ( new \ReflectionMethod( SyncPickupPairsTest::class, 'entries' ) )->invoke( null ) as $entry ) {
			if ( 'post' === $entry['kind'] ) {
				$held[ (string) ( $entry['staging']['ref'] ?? '' ) ] = implode( ' ', array_column( (array) ( $entry['locks'] ?? array() ), 'key' ) );
			}
		}
		self::assertSame( array(), array_keys( array_diff_assoc( $new, $now() ) ), "Every page is live as on the copy; the click said: $said Held: " . wp_json_encode( array_filter( $held ) ) );
		self::assertSame( self::LIVE, $said );
		self::assertSame( reset( $was ), self::copy( 'public_a' )['angebot'] ?? null, 'The new page.' );
		$seen = (string) file_get_contents( AB_MCP_IT_Sites::url( 'a', '/?page_id=' . key( $new ) ) );
		self::assertStringContainsString( 'Auf der Kopie geändert.', $seen );
		self::assertStringContainsString( "/wp-content/themes/$theme/", $seen );

		self::copy( 'undone' );
		self::assertSame( $was, $now(), '«Undo» brings everything back.' );
		self::assertArrayNotHasKey( 'angebot', self::copy( 'public_a' ) );
	}
}
