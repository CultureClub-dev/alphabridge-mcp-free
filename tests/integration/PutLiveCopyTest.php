<?php
/**
 * «Put this state live» from a copy a person made with «Make a staging copy»,
 * from end to end («klick-anfangsstand»): the button on site A, then a real
 * copy of A at another address (every table with its address replaced, and
 * the files of the uploads), which reports to A by itself; the person works
 * on the copy, and only then fetches for the first time and clicks. No pair
 * is made by hand and no tool is called: what a pair needs comes from the
 * button alone.
 *
 * Site B is the copy, at the public https address COPY: a must-use plugin of
 * B names it as its address in every process and for its web server
 * (support/copy-site.php; nothing connects to that address). The fetcher of A
 * asks B where it would ask COPY.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Process;
use AB_MCP_IT_Sites;
use AB_MCP_Put_Live;
use AB_MCP_Staging;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use AB_MCP_Transfer_All;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/SyncCopyTest.php';

/** The fetcher of A for the copy: SyncPickupTestFetcher, with the address of site B for that of the copy. */
final class PutLiveCopyFetcher {

	/** @var SyncPickupTestFetcher */
	private $inner;

	public function __construct() {
		$this->inner = new SyncPickupTestFetcher( array(), true );
	}

	public function get( $url, array $args = array() ) {
		return $this->inner->get( str_replace( PutLiveCopyTest::COPY . '/', AB_MCP_IT_Sites::url( 'b' ) . '/', (string) $url ), $args );
	}
}

final class PutLiveCopyTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	/** The address of the copy (support/copy-site.php). */
	public const COPY = 'https://kopie.example';

	private const LIVE = 'Live. Your visitors see it now.';

	protected function setUp(): void {
		self::leave_copy();
		$this->media_set_up();
		AB_MCP_Transfer::load();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::cancel();
		self::leave_copy();
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A private helper of another class of the suite, by its name. */
	private static function of( string $class, string $helper, ...$args ) {
		return ( new \ReflectionMethod( $class, $helper ) )->invoke( null, ...$args );
	}

	/** The must-use plugin that makes site B the copy. */
	private static function mu(): string {
		return AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/ab-it-copy.php';
	}

	/** Site B is site B again. */
	private static function leave_copy(): void {
		if ( is_file( self::mu() ) ) {
			unlink( self::mu() );
			rmdir( dirname( self::mu() ) );
		}
	}

	/** «Make a staging copy» on A, its form sent as the page sends it. */
	private static function button(): void {
		wp_cache_flush();
		$end = self::of( SyncCopyTest::class, 'clicked', array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) );
		self::assertSame( 'redirect', $end[0], (string) $end[1] );
	}

	/** The copy as a hoster makes it: every table of A with the address replaced, the files of its uploads. */
	private static function copied(): void {
		global $wpdb;
		self::of( SyncCopyTest::class, 'cloned', self::COPY );
		$b = AB_MCP_IT_Sites::prefix( 'b' );
		foreach ( array( 'post_content', 'post_excerpt', 'guid' ) as $column ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$b}posts` SET `$column` = REPLACE( `$column`, %s, %s )", AB_MCP_IT_Sites::url( 'a' ), self::COPY ) ); // phpcs:ignore WordPress.DB
		}
		$from = self::uploads_root( 'a' );
		$to   = self::uploads_root( 'b' );
		if ( is_dir( $from ) ) {
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $from, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$path = $to . substr( (string) $file, strlen( $from ) );
				wp_mkdir_p( dirname( $path ) );
				self::assertTrue( copy( (string) $file, $path ) );
			}
		}
		// Its own address is COPY now, so WordPress asks the integration sites only where they are named (WP_HTTP_BLOCK_EXTERNAL).
		wp_mkdir_p( dirname( self::mu() ) );
		self::assertNotFalse( file_put_contents( self::mu(), "<?php\nrequire_once " . var_export( __DIR__ . '/support/copy-site.php', true ) . ";\nadd_filter( 'option_siteurl', static fn() => AB_IT_COPY_ADDRESS, 99 );\ndefine( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );\n" ) );
	}

	/** The first request to the copy: it reports to A by itself and is its staging site. */
	private static function first_visit(): void {
		$said = AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls' => array(
					array( 'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites', 'as' => 'fetcher' ),
					array( 'call' => 'AB_MCP_Sync_Copy::claim', 'args' => array( '$fetcher' ), 'as' => 'word' ),
				),
				'require' => array( __DIR__ . '/support/class-test-sync-fetcher.php' ),
			)
		)['results'];
		self::assertSame( 'ok', $said['word'] );
		wp_cache_flush();
		self::assertSame( array( self::COPY, 'copy' ), array( AB_MCP_Staging::record()['pair']['partner_url'] ?? null, AB_MCP_Staging::record()['pair']['source'] ?? null ) );
	}

	/** «Make a staging copy», the copy made, and its first request. */
	private static function a_copy(): void {
		self::button();
		self::copied();
		self::first_visit();
	}

	/** Fetching to its end, as the page goes on with it. */
	private static function fetched(): void {
		$fetcher = new PutLiveCopyFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		for ( $i = 0; $i < 120 && is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ); $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/** «Put this state live» clicked, then the steps the page sends until the question stands: the click; none where the copy has nothing for it. */
	private static function asked(): array {
		$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		for ( $i = 0; $i < 120 && 'check' === ( self::click()['phase'] ?? null ); $i++ ) {
			$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertContains( self::click()['phase'] ?? null, array( 'confirm', null ), $said );
		return self::click();
	}

	/** The newest click, past the cache of its option. */
	private static function click(): array {
		return self::of( PutLiveTest::class, 'click_now' );
	}

	/** «Yes, put live», then the steps the page sends until the click ends: the last answer. */
	private static function yes(): string {
		$click = self::click();
		if ( 'confirm' !== ( $click['phase'] ?? null ) ) {
			return '';
		}
		$said = AB_MCP_Put_Live::step( 'go', (string) $click['print'], true, new PutLiveCopyFetcher() );
		for ( $i = 0; $i < 600; $i++ ) {
			$click = self::click();
			if ( 'take' !== ( $click['phase'] ?? null ) || ! empty( $click['stop'] ) ) {
				self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
				return $said;
			}
			$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		}
		self::fail( 'The click did not end.' );
	}

	/** «Undo» of the click, to its end. */
	private static function undone(): void {
		self::of( PutLiveTest::class, 'undo_all', (string) self::click()['print'] );
	}

	/** The first fetching, then the click to its end: its last answer. */
	private static function first_click(): string {
		self::fetched();
		self::asked();
		return self::yes();
	}

	/**
	 * A page changed on both sites, the live one now «Auf der Live-Site
	 * geändert.»: nothing replaces it but the «Yes» of a person whom the
	 * question told that the live site changed it too.
	 */
	private static function assert_the_person_decides( int $page ): void {
		self::fetched();
		$click = self::asked();
		self::assertSame( 'Auf der Live-Site geändert.', self::text_a( $page ), 'Without «Yes» nothing changes.' );
		self::yes();
		if ( 'Auf der Live-Site geändert.' !== self::text_a( $page ) ) {
			self::assertSame( 1, $click['count']['m'] ?? null, 'Replaced only where the question said that the live site changed it too.' );
		}
	}

	/** A page of A: its id. */
	private static function page_a( string $name, string $content = 'Wie am Anfang.' ): int {
		$id = wp_insert_post( wp_slash( self::args( 'page', $name, $content ) ), true );
		self::assertIsInt( $id );
		return $id;
	}

	/** The contents of a page of A now. */
	private static function text_a( int $id ): string {
		clean_post_cache( $id );
		return (string) get_post( $id )->post_content;
	}

	/** Contents of pages of the copy changed there, as wp-admin saves them. */
	private static function edited( array $texts ): void {
		$steps = array();
		foreach ( $texts as $id => $text ) {
			$steps[] = array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => $text ) );
		}
		self::b( $steps );
	}

	/** The public pages of A by their slug, each with its contents. */
	private static function public_a(): array {
		$out = array();
		foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $page ) {
			$out[ $page->post_name ] = $page->post_content;
		}
		ksort( $out );
		return $out;
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, the whole way of a person: «Make a staging copy», the copy, work
	 * on it (a page, the alternative text of an image, the name of a
	 * category, a new page), and only then the first fetching and the
	 * click: all four are live, the click says so; «Undo» brings the live
	 * site back as it was.
	 * Sonst: red at d1bed43b, nothing but the new page goes live, and the
	 * card says «Live. Your visitors see it now.» all the same.
	 */
	public function testWhatWasChangedOnTheCopyBeforeTheFirstFetchingGoesLiveWithTheClick(): void {
		$page  = self::page_a( 'angebot' );
		$image = self::upload_a( 'haus.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Haus' );
		$term  = wp_insert_term( 'Neues', 'category', array( 'slug' => 'neues' ) );
		self::assertIsArray( $term );
		$term = (int) $term['term_id'];
		$live = static function () use ( $page, $image, $term ): array {
			wp_cache_flush();
			return array( self::text_a( $page ), get_post_meta( $image, '_wp_attachment_image_alt', true ), get_term( $term, 'category' )->name, isset( self::public_a()['neu'] ) );
		};
		$was = $live();

		self::a_copy();
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Auf der Kopie geändert.' ) ),
				array( 'op' => 'update_meta', 'post' => $image, 'key' => '_wp_attachment_image_alt', 'value' => 'Haus am See' ),
				array( 'op' => 'update_term', 'term' => $term, 'taxonomy' => 'category', 'args' => array( 'name' => 'Aktuelles' ) ),
				array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu auf der Kopie.' ), 'as' => 'neu' ),
			)
		);
		$said = self::first_click();
		self::assertSame( array( 'Auf der Kopie geändert.', 'Haus am See', 'Aktuelles', true ), $live(), 'What was changed on the copy is live; the click said: ' . $said );
		self::assertSame( self::LIVE, $said );
		self::undone();
		self::assertSame( $was, $live(), '«Undo» brings everything back.' );
	}

	/**
	 * Prüft, a page changed on the live site only, after the copy was made:
	 * the click leaves it as it is.
	 * Sonst: work on the live site is lost to an older state of the copy.
	 */
	public function testWhatOnlyTheLiveSiteChangedStays(): void {
		$page = self::page_a( 'oeffnungszeiten' );
		self::a_copy();
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::first_click();
		self::assertSame( 'Auf der Live-Site geändert.', self::text_a( $page ) );
	}

	/**
	 * Prüft, a page deleted on the copy, for good: it stays public on the
	 * live site.
	 * Sonst: a page visitors use is gone without a word.
	 */
	public function testAPageDeletedOnTheCopyStaysLive(): void {
		$page = self::page_a( 'bleibt' );
		self::a_copy();
		self::b( array( array( 'op' => 'delete_post', 'post' => $page ) ) );
		self::first_click();
		self::assertSame( 'Wie am Anfang.', self::public_a()['bleibt'] ?? null );
	}

	/**
	 * Prüft, a page whose address the copy changed before the first
	 * fetching: it is the same page on the live site, with its new address,
	 * and no second one.
	 * Sonst: red at d1bed43b, the click makes a second page, and the old one
	 * stays public.
	 */
	public function testAPageWithANewAddressIsTheSamePage(): void {
		$page = self::page_a( 'alt' );
		self::a_copy();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_name' => 'umbenannt' ) ) ) );
		self::first_click();
		clean_post_cache( $page );
		self::assertSame( array( 'umbenannt', false ), array( get_post( $page )->post_name, isset( self::public_a()['alt'] ) ) );
		self::assertCount( 1, preg_grep( '/^(alt|umbenannt)/', array_keys( self::public_a() ) ) );
	}

	/**
	 * Prüft, a new page on each site, both with the same new number: they
	 * are two pages, and the one of the live site is as it was.
	 * Sonst: the page of the copy is written over that of the live site.
	 */
	public function testTwoNewPagesWithTheSameNumberStayTwo(): void {
		self::a_copy();
		$here  = self::page_a( 'hier-neu', 'Neu auf der Live-Site.' );
		$there = self::on_b( self::args( 'page', 'dort-neu', 'Neu auf der Kopie.' ) );
		self::assertSame( $here, $there, 'The case: one number, two pages.' );
		self::first_click();
		self::assertSame( array( 'Neu auf der Kopie.', 'Neu auf der Live-Site.' ), array( self::public_a()['dort-neu'] ?? null, self::public_a()['hier-neu'] ?? null ) );
		self::assertSame( 'Neu auf der Live-Site.', self::text_a( $here ) );
	}

	/**
	 * Prüft, the button clicked once more while the copy of the first click
	 * stands and no new one has reported, after a page was changed on both
	 * sites: what the second click noted never counts for the first copy.
	 * Sonst: the live page as of the second click would pass for the start of
	 * the copy, and the copy would replace what the live site changed,
	 * without a question.
	 */
	public function testASecondClickOnTheButtonSaysNothingAboutTheCopyThatStands(): void {
		$page = self::page_a( 'preise' );
		self::a_copy();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::button();
		self::assert_the_person_decides( $page );
	}

	/**
	 * Prüft, a page changed on both sites after the copy was made: the
	 * version of the live site stays until a person decides.
	 * Sonst: work on the live site is lost without a question.
	 */
	public function testWhatBothSitesChangedWaitsForThePerson(): void {
		$page = self::page_a( 'team' );
		self::a_copy();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::assert_the_person_decides( $page );
	}

	/**
	 * Prüft, a page the live site changed after the button and before the
	 * copy was made, changed once more on the copy: the version of the live
	 * site stays until a person decides, for the button noted an older one.
	 * Sonst: as above.
	 */
	public function testWhatTheLiveSiteChangedBeforeTheCopyWasMadeWaitsForThePerson(): void {
		$page = self::page_a( 'team' );
		self::button();
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::copied();
		self::first_visit();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::assert_the_person_decides( $page );
	}
}
