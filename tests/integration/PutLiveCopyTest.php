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
use AB_MCP_Protected_Store;
use AB_MCP_Put_Live;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Copy;
use AB_MCP_Sync_Order;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Sync_Start;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/SyncCopyTest.php';
require_once __DIR__ . '/SyncPickupPairsTest.php';
require_once __DIR__ . '/SyncPickupContentsTest.php';

/** The fetcher of A for the copy: SyncPickupTestFetcher, with the address of site B for that of the copy. */
final class PutLiveCopyFetcher {

	/** @var SyncPickupTestFetcher */
	private $inner;

	/** @param bool $accepts False: the copy gets no announcement of what this site takes besides, so its lines are those of an older version. */
	public function __construct( bool $accepts = true ) {
		$this->inner = new SyncPickupTestFetcher( array(), $accepts );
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

	/** @var string What the click answered before its question, or where it asked none (asked()). */
	private static $answer = '';

	protected function setUp(): void {
		self::leave_copy();
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
	}

	protected function tearDown(): void {
		\AB_MCP_Sync_Proposal::$limit = null;
		AB_MCP_Sync_Start::$clock     = null;
		AB_MCP_Sync_Pickup::$clock    = null;
		AB_MCP_Sync_Pickup::cancel();
		self::leave_copy();
		foreach ( array( 'a', 'b' ) as $site ) {
			foreach ( self::THEMES as $theme ) {
				self::remove_tree( AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/themes/' . $theme, AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/themes' );
			}
		}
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
			// The copy made itself private: its loader is a file beside it.
			$loader = dirname( self::mu() ) . '/' . \AB_MCP_Preview_Protection::LOADER_FILE;
			if ( is_file( $loader ) ) {
				unlink( $loader );
			}
			rmdir( dirname( self::mu() ) );
		}
	}

	/** «Make a staging copy» on A, its form sent as the page sends it, then «Go on» as long as the page goes on by itself. */
	private static function button(): void {
		$step = array();
		do {
			self::step( $step );
			$step = array( 'step' => 'go_on' );
		} while ( 'taking' === AB_MCP_Sync_Copy::state()['state'] );
		self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
	}

	/** One request of the form of «Make a staging copy», over https (at_https()). */
	private static function step( array $post = array() ): void {
		self::at_https(
			static function () use ( $post ): void {
				$end = self::of( SyncCopyTest::class, 'clicked', $post + array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) );
				self::assertSame( 'redirect', $end[0], (string) $end[1] );
			}
		);
	}

	/** The copy as a hoster makes it: every table of A with the address replaced, the files of its uploads. */
	private static function copied( string $address = self::COPY ): void {
		global $wpdb;
		self::of( SyncCopyTest::class, 'cloned', $address );
		$b = AB_MCP_IT_Sites::prefix( 'b' );
		foreach ( array( 'post_content', 'post_excerpt', 'guid' ) as $column ) {
			$wpdb->query( $wpdb->prepare( "UPDATE `{$b}posts` SET `$column` = REPLACE( `$column`, %s, %s )", AB_MCP_IT_Sites::url( 'a' ), $address ) ); // phpcs:ignore WordPress.DB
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
		if ( self::COPY !== $address ) {
			return;
		}
		// Its own address is COPY now, so WordPress asks the integration sites only where they are named (WP_HTTP_BLOCK_EXTERNAL).
		wp_mkdir_p( dirname( self::mu() ) );
		self::assertNotFalse( file_put_contents( self::mu(), "<?php\nrequire_once " . var_export( __DIR__ . '/support/copy-site.php', true ) . ";\nadd_filter( 'option_siteurl', static fn() => AB_IT_COPY_ADDRESS, 99 );\ndefine( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );\n" ) );
	}

	/**
	 * $run while A is its https address: a preparation and a report go over
	 * https only, and the sites of the tests have no TLS. This process is a
	 * request over https meanwhile (SyncCopyTest::live_over_https()), and
	 * what A stores names that address too, as the state that is noted then
	 * is compared with the contents later (contents_at()); before and after
	 * it A is the http address that every case names.
	 *
	 * @return mixed What $run gave.
	 */
	private static function at_https( callable $run ) {
		$http  = AB_MCP_IT_Sites::url( 'a' );
		$https = self::of( SyncCopyTest::class, 'live' );
		self::contents_at( $http, $https );
		self::live_at( $http, $https );
		$_SERVER['HTTPS'] = 'on';
		try {
			return $run();
		} finally {
			unset( $_SERVER['HTTPS'] );
			self::contents_at( $https, $http );
			self::live_at( $https, $http );
		}
	}

	/** The posts of A, their fields and its options name $to instead of $from, serialized values unpacked and packed again; the options of the plugin are those of live_at(). */
	private static function contents_at( string $from, string $to ): void {
		global $wpdb;
		$pairs = array( $from => $to, str_replace( '/', '\\/', $from ) => str_replace( '/', '\\/', $to ) );
		$rows  = array(
			'posts'    => array( 'ID', array( 'post_content', 'post_excerpt', 'guid' ), '' ),
			'postmeta' => array( 'meta_id', array( 'meta_value' ), '' ),
			'options'  => array( 'option_id', array( 'option_value' ), " AND option_name NOT IN ( 'home', 'siteurl', 'cron' ) AND option_name NOT LIKE 'ab\\_mcp%' AND option_name NOT LIKE '%\\_transient\\_%'" ),
		);
		foreach ( $rows as $table => list( $key, $columns, $but ) ) {
			foreach ( $columns as $column ) {
				$found = $wpdb->get_results( $wpdb->prepare( "SELECT `$key` AS k, `$column` AS v FROM `{$wpdb->prefix}$table` WHERE `$column` LIKE %s$but", '%' . $wpdb->esc_like( substr( $from, strpos( $from, '//' ) + 2 ) ) . '%' ) ); // phpcs:ignore WordPress.DB
				foreach ( $found as $row ) {
					$new = maybe_serialize( map_deep( maybe_unserialize( $row->v ), static fn( $part ) => is_string( $part ) ? strtr( $part, $pairs ) : $part ) );
					$wpdb->update( $wpdb->prefix . $table, array( $column => $new ), array( $key => $row->k ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
	}

	/** The live site at $to instead of $from wherever a preparation or a report names it: the rows home and siteurl of A, the origin of the noting and of the preparation on both sites, the pair the copy stores. */
	private static function live_at( string $from, string $to ): void {
		global $wpdb;
		$copy = array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK, AB_MCP_Sync_Start::OPTION_TAKING );
		foreach ( array( 'a' => array_merge( array( 'home', 'siteurl' ), $copy ), 'b' => array_merge( array( 'ab_mcp_options' ), $copy ) ) as $site => $names ) {
			foreach ( $names as $name ) {
				$row = AB_MCP_IT_Sites::option_row( $site, $name );
				if ( null === $row ) {
					continue;
				}
				$value = array( maybe_unserialize( $row['option_value'] ) );
				array_walk_recursive(
					$value,
					static function ( &$part ) use ( $from, $to ): void {
						$part = array( $from => $to, bin2hex( $from ) => bin2hex( $to ) )[ is_string( $part ) ? $part : '' ] ?? $part;
					}
				);
				$wpdb->update( AB_MCP_IT_Sites::prefix( $site ) . 'options', array( 'option_value' => maybe_serialize( $value[0] ) ), array( 'option_id' => $row['option_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		wp_cache_flush();
	}

	/** A request to the copy, which reports to A at its end: the word of that, whether the copy is private, and what its place says. */
	private static function reports(): array {
		return AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls' => array(
					array( 'call' => 'AB_MCP_Test_Sync_Fetcher::for_sites', 'as' => 'fetcher' ),
					array( 'call' => 'AB_MCP_Sync_Copy::claim', 'args' => array( '$fetcher' ), 'as' => 'word' ),
					array( 'call' => 'AB_MCP_Preview_Protection::is_on', 'as' => 'private' ),
					array( 'call' => 'AB_MCP_Sync_Copy::copy_line', 'as' => 'line' ),
				),
				'require' => array( __DIR__ . '/support/class-test-sync-fetcher.php' ),
			)
		)['results'];
	}

	/** The first request to the copy: it reports to A by itself and is its staging site, private, so every fetching of this class asks a private copy. */
	private static function first_visit(): void {
		$said = self::at_https( static fn(): array => self::reports() );
		self::assertSame( array( 'ok', true ), array( $said['word'], $said['private'] ) );
		wp_cache_flush();
		self::assertSame( array( self::COPY, 'copy' ), array( AB_MCP_Staging::record()['pair']['partner_url'] ?? null, AB_MCP_Staging::record()['pair']['source'] ?? null ) );
	}

	/** «Make a staging copy», the copy made, and its first request. */
	private static function a_copy(): void {
		self::button();
		self::copied();
		self::first_visit();
	}

	/** The pair of an object of A with the copy, by its kind and ref; null for none. */
	private static function pair_of( string $kind, $ref ): ?array {
		$pair = AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], $kind, (string) $ref );
		self::assertFalse( is_wp_error( $pair ) );
		return $pair;
	}

	/** Fetching to its end, as the page goes on with it. */
	private static function fetched( ?object $fetcher = null ): void {
		$fetcher = $fetcher ?? new PutLiveCopyFetcher();
		$said    = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		for ( $i = 0; $i < 120 && is_string( $said ) && 'done' !== ( AB_MCP_Sync_Pickup::state()['stage'] ?? null ); $i++ ) {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertSame( 'done', AB_MCP_Sync_Pickup::state()['stage'] );
	}

	/** «Put this state live» clicked, then the steps the page sends until the question stands: the click; the one before, or none, where the copy has nothing for it. */
	private static function asked(): array {
		$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		for ( $i = 0; $i < 120 && 'check' === ( self::click()['phase'] ?? null ); $i++ ) {
			$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		}
		self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
		self::assertContains( self::click()['phase'] ?? null, array( 'confirm', 'done', null ), $said );
		self::$answer = $said;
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
	 * geändert.»: the question says that the live site changed it too, and
	 * without «Yes» nothing changes; after it the version of the copy is
	 * live («13b»), and «Undo» brings that of the live site back.
	 */
	private static function assert_the_question_names_it( int $page ): void {
		self::fetched();
		$click = self::asked();
		self::assertSame( 'Auf der Live-Site geändert.', self::text_a( $page ), 'Without «Yes» nothing changes.' );
		self::assertSame( 1, $click['count']['m'] ?? null, 'The question names it.' );
		self::yes();
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
		self::undone();
		self::assertSame( 'Auf der Live-Site geändert.', self::text_a( $page ), '«Undo» brings it back.' );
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
	 * on it (a page, the alternative text of an image, a new page), and only
	 * then the first fetching and the click: all three are live, the click
	 * says so; «Undo» brings the live site back as it was. The name of a
	 * category, changed as well, stays on the copy: nothing writes a term
	 * without AlphaBridge Pro (AB_MCP_Sync_Engine::WRITERS).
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
		self::assertSame( array( 'Auf der Kopie geändert.', 'Haus am See', 'Neues', true ), $live(), 'What was changed on the copy is live; the click said: ' . $said );
		self::assertSame( self::LIVE, $said );
		self::undone();
		self::assertSame( $was, $live(), '«Undo» brings everything back.' );
	}

	/** What a block plugin stored (tests/fixtures/sync-block-markup.json): its content, with $new for the text $was of it. */
	private static function markup( string $name, string $was = '', string $new = '' ): string {
		$text = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/sync-block-markup.json' ), true )['contents'][ $name ];
		self::assertSame( 1, '' === $was ? 1 : substr_count( $text, $was ), $was );
		return '' === $was ? $text : str_replace( $was, $new, $text );
	}

	/**
	 * Prüft, a page with an icon of Spectra and an ordinary paragraph after
	 * it, one with a form of Kadence Blocks and one with an accordion of
	 * Stackable, their text changed on the copy, and a new page with an icon:
	 * all of it goes live with the click, byte for byte as on the copy, and
	 * «Undo» brings the state of before back.
	 * Sonst: red at 745e79a4, none of them goes live and nothing says so.
	 */
	public function testAPageWithAnIconOrAFormGoesLive(): void {
		$after = "\n\n<!-- wp:paragraph {\"style\":{\"spacing\":{\"margin\":{\"top\":\"0\",\"bottom\":\"0\"}}}} -->\n<p style=\"margin-top:0;margin-bottom:0\">Text</p>\n<!-- /wp:paragraph -->";
		$word  = 'Auf der Kopie geändert.';
		$new   = array(
			self::page_a( 'leistungen', self::markup( 'Spectra Info Box' ) . $after )      => self::markup( 'Spectra Info Box', '>Info Box<', ">$word<" ) . $after,
			self::page_a( 'fragen', self::markup( 'Stackable Accordion mit Inhalt' ) )     => self::markup( 'Stackable Accordion mit Inhalt', 'Title for This Block', $word ),
		);
		// The form names its page by its number, which is the same on the copy.
		$form = self::page_a( 'kontakt' );
		self::assertSame( $form, wp_update_post( wp_slash( array( 'ID' => $form, 'post_content' => self::form_of( $form ) ) ) ) );
		$new[ $form ] = str_replace( '>Submit<', ">$word<", self::form_of( $form ) );
		$now          = static fn(): array => array_map( array( self::class, 'text_a' ), array_combine( array_keys( $new ), array_keys( $new ) ) );
		$was          = $now();
		self::a_copy();
		self::edited( $new );
		self::on_b( self::args( 'page', 'angebot', self::markup( 'Spectra Info Box' ) ) );
		self::assertSame( self::LIVE, self::first_click() );
		self::assertSame( $new, $now() );
		self::assertSame( self::markup( 'Spectra Info Box' ), self::public_a()['angebot'] ?? null, 'The new page.' );
		self::undone();
		self::assertSame( $was, $now(), '«Undo» brings everything back.' );
		self::assertArrayNotHasKey( 'angebot', self::public_a() );
	}

	/** The form of Kadence Blocks as the editor stores it on the page of this number, which it names four times over. */
	private static function form_of( int $page ): string {
		$text = str_replace( array( '"40"', '40_' ), array( '"' . $page . '"', $page . '_' ), self::markup( 'Kadence Form (alt)' ) );
		self::assertStringContainsString( '{"uniqueID":"' . $page . '_315f45-b4","postID":"' . $page . '"}', $text );
		self::assertStringContainsString( 'name="_kb_form_post_id" value="' . $page . '"', $text );
		return $text;
	}

	/**
	 * Prüft, a new page with a form of Kadence Blocks, which names its page
	 * by the number it has on the copy, where that number is another page on
	 * the live site: it stays on the copy and is named under «Stayed on the
	 * copy» with its reason; the new page beside it goes live.
	 * Sonst: red at 64388cb2, it goes live and its form names a foreign page.
	 */
	public function testANewPageWhoseFormNamesItsNumberStays(): void {
		self::a_copy();
		$here  = self::page_a( 'hier-neu' );
		$there = self::on_b( self::args( 'page', 'kontakt', 'Neu.' ) );
		self::assertSame( $here, $there, 'The case: that number is another page on the live site.' );
		self::edited( array( $there => self::form_of( $there ) ) );
		self::on_b( self::args( 'page', 'angebot', self::markup( 'Spectra Info Box' ) ) );
		self::assertStringStartsWith( self::LIVE, self::first_click() );
		self::assertArrayHasKey( 'angebot', self::public_a() );
		self::assertArrayNotHasKey( 'kontakt', self::public_a() );
		self::assertSame( '*:possible_reference', self::click()['refused'][ 'post|' . $there ]['lock'] ?? null );
		self::assertSame( array( 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.' ), array_keys( self::stayed(), array( 'page “Kontakt”' ), true ) );
	}

	/**
	 * Prüft, the same page where the account of the live site may not store
	 * such HTML (without unfiltered_html): WordPress would take the icon out,
	 * so the page stays as it is and is named with its reason.
	 */
	public function testAnIconStaysWhereTheAccountMayNotStoreIt(): void {
		$was  = self::markup( 'Spectra Info Box' );
		$page = self::page_a( 'leistungen', $was );
		self::a_copy();
		self::edited( array( $page => self::markup( 'Spectra Info Box', '>Info Box<', '>Auf der Kopie geändert.<' ) ) );
		self::fetched();
		$deny = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		kses_init();
		try {
			self::asked();
			$said = self::yes();
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
			kses_init();
		}
		self::assertSame( $was, self::text_a( $page ) );
		self::assertStringStartsWith( 'Nothing changed for your visitors. ', $said );
		self::assertContains( array( 'page “Leistungen”' ), self::stayed() );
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
	 * Prüft, a new image on each site, both with the same new number and
	 * each the featured image of the same page: the page is changed on both
	 * sites. The question names it; after «Yes» the live site shows the image
	 * of the copy, and «Undo» brings that of the live site back.
	 * Sonst: red at b9a9286e, the page passes for the same on both sites, the
	 * image of the copy stays there without a word, and a later click
	 * replaces that of the live site without a question.
	 */
	public function testTwoNewImagesWithTheSameNumberAreAChangeOnBothSites(): void {
		$page = self::page_a( 'angebot' );
		self::a_copy();
		$here  = self::upload_a( 'hier.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Hier' );
		$there = self::upload_b( 'dort.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 200, 90, 20 ) ), array(), 'Dort' );
		self::assertSame( $here, $there, 'The case: one number, two images.' );
		set_post_thumbnail( $page, $here );
		self::b( array( array( 'op' => 'update_meta', 'post' => $page, 'key' => '_thumbnail_id', 'value' => (string) $there ) ) );
		$shows = static function () use ( $page ): string {
			wp_cache_flush();
			return basename( (string) get_attached_file( (int) get_post_thumbnail_id( $page ) ) );
		};
		self::fetched();
		$click = self::asked();
		self::assertSame( 1, $click['count']['m'] ?? null, 'The question names the page as changed on both sites. ' . self::$answer );
		self::assertSame( 'hier.jpg', $shows(), 'Without «Yes» nothing changes.' );
		self::yes();
		self::assertSame( 'dort.jpg', $shows() );
		self::undone();
		self::assertSame( 'hier.jpg', $shows(), '«Undo» brings it back.' );
	}

	/**
	 * Prüft, on a shop: on both sites code hangs on the filter of the uploads
	 * that gives another folder for an upload of its own alone, and the shop
	 * writes its logs, receipts, reports and exports into the uploads by
	 * itself. Where nobody changed anything, the click has nothing and the
	 * list is empty. A new page with a new image goes live with it; of what
	 * the shop wrote, the list of its customers among it, and of a file given
	 * to an import with its entry in the media library, nothing is named
	 * and nothing comes to the live site. A file of the same name in another
	 * folder is a file like any other.
	 * Sonst: red at 2fefcaf8, the image and its page stay on the copy, each
	 * telling the person to do the other first; and with the filter alone
	 * the list names a log nobody wrote, and the import goes live where the
	 * live site guards the same folder.
	 */
	public function testOnAShopANewImageGoesLiveAndWhatTheShopWritesByItselfStays(): void {
		$shop = static fn( $up ) => isset( $_POST['type'] ) ? array( 'basedir' => $up['basedir'] . '/woocommerce_uploads' ) + $up : $up; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the filter of the test.
		$put  = static function ( string $site, array $files ): void {
			foreach ( $files as $file => $text ) {
				wp_mkdir_p( dirname( self::uploads_root( $site ) . '/' . $file ) );
				self::assertNotFalse( file_put_contents( self::uploads_root( $site ) . '/' . $file, $text ) );
			}
		};
		$here = static function (): array {
			$out = array();
			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::uploads_root( 'a' ), \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				$out[] = substr( (string) $file, strlen( self::uploads_root( 'a' ) ) + 1 );
			}
			sort( $out );
			return $out;
		};
		// What the list names, without the must-use plugin that makes site B the copy.
		$stay = static fn(): array => array_values( array_diff( array_merge( array(), ...array_values( self::stayed() ) ), array( 'must-use plugin “ab-it-copy.php”' ) ) );
		add_filter( 'upload_dir', $shop );
		try {
			$put( 'a', array( 'wc-logs/a.log' => 'One.', 'woocommerce_uploads/.htaccess' => 'deny from all', 'woocommerce_uploads/reports/.htaccess' => 'deny from all', 'wc-imports/.htaccess' => 'deny from all', 'product-feeds/.htaccess' => 'deny from all' ) );
			self::a_copy();
			self::assertNotFalse( file_put_contents( self::mu(), "add_filter( 'upload_dir', static fn( \$up ) => isset( \$_POST['type'] ) ? array( 'basedir' => \$up['basedir'] . '/woocommerce_uploads' ) + \$up : \$up );\n", FILE_APPEND ) );
			// The address of the copy comes from a filter of the test (mu()) over the constant of site B: the address of its uploads stands in its row.
			self::b( array( array( 'op' => 'update_option', 'name' => 'upload_url_path', 'value' => self::COPY . '/' . self::UPLOADS ) ) );
			$put( 'a', array( 'wc-logs/a.log' => 'One. Two.' ) );
			$put(
				'b',
				array(
					'wc-logs/a.log'                                    => 'One. Three.',
					'wc-logs/b.log'                                    => 'One.',
					'woocommerce_transient_files/2026-12-27/ab'        => 'A receipt.',
					'woocommerce_uploads/reports/customers.csv'        => "Name,Email\nAnna,anna@example.test\n",
					'woocommerce_uploads/reports/customers.csv.headers' => 'Name,Email',
					'wc-product-export-1.csv'                          => "ID,Name\n1,Cup\n",
					'wc-product-export-1.csv.headers'                  => 'ID,Name',
					'wc-imports/orders.csv'                            => "Order,Email\n7,anna@example.test\n",
					'product-feeds/feed.json'                          => '[]',
					'woocommerce_uploads/Ab1-GeoLite2-Country.mmdb'    => 'Countries.',
				)
			);
			// As wp_import_handle_upload() makes its entry.
			$import = self::on_b( array( 'post_type' => 'attachment', 'post_status' => 'private', 'post_title' => 'orders.csv', 'post_mime_type' => 'text/csv' ) );
			self::b( array( array( 'op' => 'update_meta', 'post' => $import, 'key' => '_wp_attached_file', 'value' => 'wc-imports/orders.csv' ) ) );
			$library = static fn(): array => array_map( static fn( $id ) => basename( (string) get_attached_file( $id ) ), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1 ) ) );
			$before  = $library();
			$files   = $here();
			self::fetched();
			self::assertSame( array(), self::asked(), 'Nobody changed anything: no question. ' . self::$answer );
			self::assertSame( array(), $stay() );

			$image = self::upload_b( 'neu.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 200, 90, 20 ) ), array(), 'Neu' );
			$page  = self::on_b( self::args( 'page', 'angebot', 'Neu auf der Kopie.' ) );
			self::b( array( array( 'op' => 'update_meta', 'post' => $page, 'key' => '_thumbnail_id', 'value' => (string) $image ) ) );
			self::fetched();
			$click = self::asked();
			self::assertSame( array( 'confirm', 2 ), array( $click['phase'] ?? null, $click['count']['n'] ?? null ), self::$answer );
			self::assertStringNotContainsString( 'orders', self::$answer . self::of( PutLiveTest::class, 'card' ) );
			self::assertSame( array(), $stay(), 'Nothing stays.' );
			self::assertSame( self::LIVE, self::yes() );
			self::assertArrayHasKey( 'angebot', self::public_a() );
			$live = get_page_by_path( 'angebot' );
			self::assertSame( 'neu.jpg', basename( (string) get_attached_file( (int) get_post_thumbnail_id( $live ) ) ) );
			self::assertSame( array(), array_values( preg_grep( '#(^|/)neu[^/]*\.jpg$#', array_diff( $here(), $files ), PREG_GREP_INVERT ) ), 'Only the files of the image came.' );
			self::assertSame( array( 'neu.jpg' ), array_values( array_diff( $library(), $before ) ), 'And its entry alone.' );
			self::assertSame( array(), $stay() );

			$put( 'b', array( '2026/12/wc-logs/list.pdf' => self::PDF ) );
			self::fetched();
			self::assertSame( array( 'file “2026/12/wc-logs/list.pdf” in the uploads folder' ), $stay(), 'Of the same name elsewhere: a file like any other.' );
		} finally {
			remove_filter( 'upload_dir', $shop );
		}
	}

	/**
	 * Prüft, the button clicked once more while the copy of the first click
	 * stands and no new one has reported, after a page was changed on both
	 * sites: what the second click noted never counts for the first copy, so
	 * the question names the page.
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
		self::assert_the_question_names_it( $page );
	}

	/**
	 * Prüft, a page deleted on the live site after the copy was made, for
	 * good and into the trash, unchanged and changed on the copy: the click
	 * does not bring it back.
	 * Sonst: a page a person took off the live site is public again.
	 */
	#[TestWith( array( true, false ) )]
	#[TestWith( array( false, false ) )]
	#[TestWith( array( true, true ) )]
	public function testAPageDeletedOnTheLiveSiteDoesNotComeBack( bool $for_good, bool $changed ): void {
		$page = self::page_a( 'weg' );
		self::a_copy();
		if ( $changed ) {
			self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		}
		self::assertInstanceOf( \WP_Post::class, $for_good ? wp_delete_post( $page, true ) : wp_trash_post( $page ) );
		self::first_click();
		self::assertSame( array(), preg_grep( '/^weg/', array_keys( self::public_a() ) ) );
	}

	/**
	 * Prüft, a page that lay in the trash of the live site at the button,
	 * restored on the copy: it goes live with the click, as a page made
	 * there.
	 * Sonst: red at 14426ff5, it counts as deleted on the live site since,
	 * stays on the copy, and the card says that there is nothing new.
	 */
	public function testAPageFromTheTrashRestoredOnTheCopyGoesLive(): void {
		$page = self::page_a( 'aktion' );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $page ) );
		self::a_copy();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_status' => 'publish', 'post_name' => 'aktion' ) ) ) );
		$said = self::first_click();
		self::assertSame( 'Wie am Anfang.', self::public_a()['aktion'] ?? null, 'The click said: ' . $said );
		self::assertSame( self::LIVE, $said );
	}

	/**
	 * Prüft, a page deleted on the live site and changed on the copy, the
	 * only change of a person: the card counts it once and names it, before a
	 * click and after one that put another page live; nowhere does it count
	 * as changed only on the live site.
	 * Sonst: red at 14426ff5, «No new pages, posts or media on the copy yet.»
	 * (here only the must-use plugin that makes the copy counts), and the
	 * work on it stays there without a word.
	 */
	public function testAPageDeletedOnTheLiveSiteAndChangedOnTheCopyIsNamed(): void {
		$gone = self::page_a( 'weg' );
		$page = self::page_a( 'angebot' );
		self::a_copy();
		self::edited( array( $gone => 'Auf der Kopie geändert.' ) );
		self::assertInstanceOf( \WP_Post::class, wp_delete_post( $gone, true ) );
		self::fetched();
		$still = '2 changes are still only on the copy: page “weg”, must-use plugin “ab-it-copy.php”. ';
		self::assertStringContainsString( 'Nothing changed for your visitors. ' . $still, self::of( PutLiveTest::class, 'card' ), 'The page and the must-use plugin that makes the copy.' );
		self::assertSame( 0, AB_MCP_Transfer::view()['entrance']['unpaired']['live'] ?? null );

		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::fetched();
		self::assertStringContainsString( '3 changes on the copy, not live yet.', self::of( PutLiveTest::class, 'card' ) );
		self::asked();
		self::assertSame( self::LIVE, self::yes() );
		$text = self::of( PutLiveTest::class, 'card' );
		self::assertStringContainsString( $still, $text );
		self::assertSame( 1, preg_match_all( '/\d+ changes? (?:on the copy|are still|is still|did not)/', $text ), $text );
		self::assertArrayNotHasKey( 'weg', self::public_a() );
	}

	/**
	 * Prüft, a copying tool that left out the file of an image: on a copy
	 * nobody changed the card counts nothing (but the must-use plugin that
	 * makes the copy here). A page that shows the image, changed on the copy
	 * then, goes live with the click, and the image of the live site stays as
	 * it is.
	 * Sonst: red at 14426ff5, the image counts as changed on the copy, and
	 * the page stays there for its sake.
	 */
	public function testAnImageWhoseFileTheCopyLacksIsNoChange(): void {
		$image = self::upload_a( 'gross.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Gross' );
		$shows = static fn( string $site ): string => '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . str_replace( AB_MCP_IT_Sites::url( 'a' ), $site, (string) wp_get_attachment_url( $image ) ) . '" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->';
		$page  = self::page_a( 'angebot', $shows( AB_MCP_IT_Sites::url( 'a' ) ) );
		$file  = (string) get_attached_file( $image );
		$was   = array( hash_file( 'sha256', $file ), self::meta_a( $image, '_wp_attachment_image_alt' ), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $image ) ) );
		self::button();
		self::copied();
		self::assertTrue( unlink( self::uploads_root( 'b' ) . substr( $file, strlen( self::uploads_root( 'a' ) ) ) ) );
		self::first_visit();
		self::fetched();
		self::assertStringContainsString( 'Nothing changed for your visitors. 1 change is still only on the copy: must-use plugin “ab-it-copy.php”.', self::of( PutLiveTest::class, 'card' ), 'Only the must-use plugin that makes the copy.' );

		self::edited( array( $page => $shows( self::COPY ) . '<p>Neu auf der Kopie.</p>' ) );
		self::fetched();
		$click = self::asked();
		self::assertSame( array( 1, 0 ), array( $click['count']['n'] ?? null, $click['count']['m'] ?? null ), 'The page alone. ' . self::$answer );
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( $shows( AB_MCP_IT_Sites::url( 'a' ) ) . '<p>Neu auf der Kopie.</p>', self::text_a( $page ) );
		self::assertSame( $was, array( hash_file( 'sha256', $file ), self::meta_a( $image, '_wp_attachment_image_alt' ), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $image ) ) ) );
	}

	/**
	 * Prüft: a copy of a preparation from before the button asked for https,
	 * whose origin is the http address of the live site, says that the live
	 * site has no https address and sends nothing. Once the live site has
	 * one, the way that sentence names connects the two: the copy saved as
	 * the staging site of that address, its pairing code pasted on the live
	 * site, which pairs and fetches to the end.
	 * Sonst: the sentence sends the person a way that does not connect.
	 */
	public function testACopyOfASiteWithoutHttpsConnectsWithItsCodeOnceThatSiteHasHttps(): void {
		self::page_a( 'angebot' );
		self::button();
		self::copied();
		$said = self::reports();
		self::assertSame( array( 'address', false, 'The live site ' . AB_MCP_IT_Sites::url( 'a' ) . ' has no https address, and the two sites connect over https only. Switch on https there, then use Other ways to connect this copy with a key.' ), array( $said['word'], $said['private'], $said['line'] ) );
		self::assertNull( AB_MCP_Staging::record()['pair'] );

		$live = self::of( SyncCopyTest::class, 'live' );
		self::of( SyncCopyTest::class, 'live_over_https' );
		try {
			$b    = self::b(
				array(
					array( 'op' => 'staging_save', 'role' => 'staging', 'partner_url' => $live, 'source' => 'form' ),
					array( 'op' => 'pairing_code', 'as' => 'code' ),
				)
			);
			$said = AB_MCP_Sync_Copy::save_code( $b['code'], self::admin(), new PutLiveCopyFetcher() );
			self::assertIsString( $said, is_wp_error( $said ) ? $said->get_error_code() . ': ' . $said->get_error_message() : '' );
			self::assertSame( array( self::COPY, 'code' ), array( AB_MCP_Staging::record()['pair']['partner_url'], AB_MCP_Staging::record()['pair']['source'] ) );
			self::assertSame( self::COPY, AB_MCP_Sync_Anchor::active()['partner_url'] ?? null );
			self::fetched();
			self::assertSame( array( null, null ), array( AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Copy::OPTION_SECRET ), AB_MCP_IT_Sites::option_row( 'b', AB_MCP_Sync_Copy::OPTION_MARK ) ), 'The copy waits for nothing any more.' );
		} finally {
			unset( $_SERVER['HTTPS'] );
		}
	}

	/* ------------------------------------------------ the state it began from */

	/** A row of the options of A past every cache, unpacked; null for none. */
	private static function row_a( string $name ): ?array {
		$row = AB_MCP_Sync_Order::row_read( $name );
		return is_string( $row ) ? (array) maybe_unserialize( $row ) : null;
	}

	/** Whether A has the mark and the secret of a preparation, and the group of its state. */
	private static function prepared(): array {
		$secret = self::row_a( AB_MCP_Sync_Copy::OPTION_SECRET );
		return array( null !== self::row_a( AB_MCP_Sync_Copy::OPTION_MARK ), null !== $secret, $secret['start'] ?? null );
	}

	/** The groups of the states and of the readings of A. */
	private static function kept_states(): array {
		return array( array_column( AB_MCP_Protected_Store::groups( 'base' ), 'gid' ), count( AB_MCP_Protected_Store::groups( 'reports' ) ) );
	}

	/** The place of the button as the page draws it, its HTML. */
	private static function place(): string {
		return self::of( SyncCopyTest::class, 'place' )[0];
	}

	/**
	 * Prüft, on a site that is read in more than one request: until its
	 * state is whole there is no secret and no mark, the page says not to
	 * copy yet and goes on by itself with «Go on»; a preparation that waited
	 * is withdrawn with the click; at the end the secret names the state,
	 * the reading is gone, and the state holds no text of the site.
	 * Sonst: a copy made in between reports with a state that is not whole.
	 */
	public function testTheCopyIsPreparedOnlyOnceTheStateIsWhole(): void {
		self::page_a( 'geheimtipp', 'Ein Text nur für Gäste.' );
		self::button();
		self::assertTrue( self::prepared()[1] );
		$first = self::prepared()[2];
		\AB_MCP_Sync_Proposal::$limit = 20;
		$t = 0;
		AB_MCP_Sync_Start::$clock = static function () use ( &$t ): int {
			return $t += 15;
		};
		self::step();
		self::assertSame( array( false, false, null ), self::prepared(), 'No secret before the state is whole.' );
		$place = self::place();
		self::assertStringContainsString( 'Do not make the copy yet.', $place );
		self::assertStringContainsString( 'data-ab-auto="start:', $place );
		self::assertStringContainsString( 'name="step" value="go_on"', $place );
		self::assertStringNotContainsString( 'name="copy_consent"', $place );
		for ( $steps = 1; $steps < 60 && 'taking' === AB_MCP_Sync_Copy::state()['state']; $steps++ ) {
			self::step( array( 'step' => 'go_on' ) );
		}
		self::assertGreaterThan( 2, $steps );
		list( $mark, $secret, $gid ) = self::prepared();
		self::assertSame( array( true, true ), array( $mark, $secret ) );
		self::assertNotSame( $first, $gid );
		self::assertSame( array( array( $gid ), 0 ), self::kept_states(), 'One state, no reading left.' );
		self::assertNull( self::row_a( AB_MCP_Sync_Start::OPTION_TAKING ) );
		self::assertNotNull( \AB_MCP_Site_Mode::copy_consent( AB_MCP_Sync_Copy::state()['until'], self::row_a( AB_MCP_Sync_Copy::OPTION_SECRET )['secret'] ), 'The agreement of the click is bound to it.' );
		self::step( array( 'step' => 'go_on' ) );
		self::assertSame( array( true, true, $gid ), self::prepared(), 'An old «Go on» of another tab begins nothing anew.' );
		foreach ( AB_MCP_Protected_Store::files( 'base', $gid ) as $name => $size ) {
			$text = AB_MCP_Protected_Store::get( 'base', $gid, $name, \AB_MCP_Sync_Proposal::parse_name( $name )['sha'] );
			self::assertDoesNotMatchRegularExpression( '/geheimtipp|Gäste/i', $text );
		}
	}

	/**
	 * Prüft, where the database does not answer while the state is read: no
	 * secret, the page says not to copy yet and does not go on by itself;
	 * «Go on» ends it. Where it stops at the same place at the third «Go on»
	 * too, the copy is prepared without the state.
	 * Sonst: a person stands before a page that never lets her copy.
	 */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testWhereReadingStopsOneClickGoesOnAndNeverEndless( bool $always ): void {
		global $wpdb;
		$fails = static fn( $sql ) => false !== strpos( (string) $sql, "FROM {$wpdb->term_taxonomy} AS tt INNER JOIN {$wpdb->terms}" ) ? "SELECT no_such_column FROM {$wpdb->options} WHERE 0 = 1" : $sql;
		add_filter( 'query', $fails );
		$shown = $wpdb->suppress_errors( true );
		try {
			self::step();
			self::assertSame( 'stopped', AB_MCP_Sync_Copy::state()['state'] );
			self::assertSame( array( false, false, null ), self::prepared() );
			$place = self::place();
			self::assertStringContainsString( 'Click Go on, and it continues where it stopped.', $place );
			self::assertStringNotContainsString( 'data-ab-auto=', $place );
			if ( $always ) {
				self::step( array( 'step' => 'go_on' ) );
				self::step( array( 'step' => 'go_on' ) );
				self::assertSame( array( false, false, null ), self::prepared() );
			} else {
				remove_filter( 'query', $fails );
			}
			self::step( array( 'step' => 'go_on' ) );
		} finally {
			remove_filter( 'query', $fails );
			$wpdb->suppress_errors( $shown );
		}
		self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
		self::assertSame( $always, '' === self::prepared()[2] );
	}

	/**
	 * Prüft, on a site without a protected store: the copy is prepared all
	 * the same, without a state, and the page says at the button, before
	 * the copy is made, what is missing.
	 * Sonst: «Make a staging copy» is refused where it worked before.
	 */
	public function testWithoutAProtectedStoreTheCopyIsPreparedWithoutAState(): void {
		$root = $_SERVER['DOCUMENT_ROOT'];
		unset( $_SERVER['DOCUMENT_ROOT'] );
		delete_option( AB_MCP_Protected_Store::OPTION_PROOF );
		AB_MCP_Protected_Store::forget();
		try {
			$place = ( new \ReflectionMethod( \AB_MCP_Admin::class, 'place_html' ) )->invoke( new \AB_MCP_Admin(), AB_MCP_Sync_Copy::state() );
			self::assertStringContainsString( 'There is no protected store', $place );
			self::step();
		} finally {
			$_SERVER['DOCUMENT_ROOT'] = $root;
			AB_MCP_Protected_Store::forget();
		}
		self::assertSame( array( true, true, '' ), self::prepared() );
	}

	/**
	 * Prüft, the state belongs to the copy that reported with the secret of
	 * its click: it is bound to that copy, a further click leaves it, and a
	 * pairing code gives none.
	 * Sonst: a copy is compared with a state it never began from.
	 */
	public function testTheStateBelongsToTheCopyOfItsClick(): void {
		$bound = static fn() => self::row_a( AB_MCP_Sync_Start::OPTION );
		self::button();
		$gid = self::prepared()[2];
		self::copied();
		self::assertNull( $bound() );
		self::first_visit();
		$source = AB_MCP_Sync_Anchor::active()['source_id'];
		self::assertSame( array( 'gid' => $gid, 'source_id' => $source ), $bound() );
		self::assertNotSame( array(), AB_MCP_Sync_Start::of( $source ) );
		self::assertSame( array(), AB_MCP_Sync_Start::of( str_repeat( '0', 32 ) ) );
		self::button();
		self::assertSame( $gid, $bound()['gid'], 'Until the new copy reports.' );
		self::assertCount( 2, self::kept_states()[0] );
	}

	/**
	 * Prüft, the request of a copy that reports ends, or its write is
	 * refused, right before the state is bound to the copy: the same report
	 * sent again, as the copy sends it, binds it and only then gets ok.
	 * Sonst: red at 1fa77ca8, the copy is connected without the state it
	 * began from, and nothing changed on it before the first fetching goes
	 * live.
	 */
	#[TestWith( array( 'cut off' ) )]
	#[TestWith( array( 'refused' ) )]
	public function testAReportThatEndsBeforeTheStateIsBoundBindsItWhenItIsRepeated( string $how ): void {
		global $wpdb;
		self::button();
		$gid    = self::prepared()[2];
		$copy   = self::of( SyncCopyTest::class, 'keypair' );
		$header = self::of( SyncCopyTest::class, 'claim', self::of( SyncCopyTest::class, 'key' ), array( 'to' => AB_MCP_IT_Sites::url( 'a' ) ) + $copy );
		$stops  = static function ( $sql ) use ( $how, $wpdb ) {
			if ( ! preg_match( '/^\s*(INSERT|UPDATE).*' . AB_MCP_Sync_Start::OPTION . "'/s", (string) $sql ) ) {
				return $sql;
			}
			if ( 'cut off' === $how ) {
				throw new \RuntimeException( 'cut off' );
			}
			return "UPDATE {$wpdb->options} SET no_such_column = 1 WHERE 0 = 1";
		};
		$shown = $wpdb->suppress_errors( true );
		add_filter( 'query', $stops );
		try {
			$first = self::of( SyncCopyTest::class, 'report', $header )[1]['result'] ?? null;
		} catch ( \RuntimeException $e ) {
			$first = null;
		} finally {
			remove_filter( 'query', $stops );
			$wpdb->suppress_errors( $shown );
		}
		wp_cache_flush();
		self::assertNull( $first, 'No ok without the state.' );
		self::assertNull( self::row_a( AB_MCP_Sync_Start::OPTION ), 'The case.' );
		self::assertSame( 'ok', self::of( SyncCopyTest::class, 'report', $header )[1]['result'] ?? null );
		self::assertSame( array( 'gid' => $gid, 'source_id' => $copy['source_id'] ), self::row_a( AB_MCP_Sync_Start::OPTION ) );
	}

	/**
	 * Prüft, a page changed on both sites after the copy was made: the
	 * question of the click names it, as for every pair, and «Undo» brings
	 * the version of the live site back.
	 * Sonst: work on the live site is lost without a question; red at
	 * d1bed43b, the page has no common base and waits.
	 */
	public function testWhatBothSitesChangedIsNamedByTheQuestion(): void {
		$page = self::page_a( 'team' );
		self::a_copy();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::assert_the_question_names_it( $page );
	}

	/**
	 * Prüft, a page the live site changed after the button and before the
	 * copy was made, changed once more on the copy: the question names it,
	 * for the button noted an older version.
	 * Sonst: as above.
	 */
	public function testWhatTheLiveSiteChangedBeforeTheCopyWasMadeIsNamedByTheQuestion(): void {
		$page = self::page_a( 'team' );
		self::button();
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::copied();
		self::first_visit();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::assert_the_question_names_it( $page );
	}

	/**
	 * Prüft, the first additional CSS of a site, written on its copy: with
	 * something here that takes CSS over, «Make a staging copy» makes the
	 * empty entry WordPress keeps it in before it notes the state, once, so
	 * the CSS of the copy is a change of an entry both sites have. A page
	 * shows nothing of it. Without such a writer nothing is made.
	 * Sonst: a run changes CSS and never makes it, so the first CSS stays on
	 * the copy.
	 */
	public function testTheFirstAdditionalCssHasItsEntryBeforeTheCopyIsMade(): void {
		$entries = static function (): array {
			wp_cache_flush();
			return get_posts( array( 'post_type' => 'custom_css', 'post_status' => 'any', 'numberposts' => -1 ) );
		};
		$writers = new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' );
		$kept    = $writers->getValue();
		remove_theme_mod( 'custom_css_post_id' );
		try {
			self::button();
			self::assertSame( array(), $entries(), 'Nothing here writes CSS.' );

			self::assertTrue( \AB_MCP_Sync_Writers::register( 'custom_css', \AB_MCP_Sync_Writers::WHOLE, PutLiveTestAreaWriter::class ) );
			self::button();
			self::a_copy();
			self::assertCount( 1, $entries(), 'Once, however often the button is clicked.' );
			$css = $entries()[0];
			self::assertSame( array( '', get_stylesheet(), $css->ID ), array( $css->post_content, $css->post_name, get_theme_mod( 'custom_css_post_id' ) ) );
			ob_start();
			wp_custom_css_cb();
			self::assertSame( '', ob_get_clean() );

			self::edited( array( $css->ID => 'body { color: #123456; }' ) );
			self::fetched();
			$found = array_values( array_filter( self::of( SyncPickupPairsTest::class, 'entries' ), static fn( array $one ): bool => 'custom_css' === $one['kind'] ) );
			self::assertSame( array( 'changed_on_staging' ), array_column( $found, 'result' ) );
			self::assertNotNull( self::pair_of( 'custom_css', get_stylesheet() ), 'The state holds it.' );
		} finally {
			$writers->setValue( null, $kept );
			remove_theme_mod( 'custom_css_post_id' );
		}
	}

	/* ---------------------------------------------- the pairs of the state */

	/**
	 * Prüft, a copy that did not report with the secret of the click and was
	 * connected with a pairing code, though the button was clicked: nothing
	 * is concluded from the state of that click. What is the same on both
	 * sites is paired; the page changed on the copy waits for the person,
	 * and the live page stays.
	 * Sonst: a copy of an unknown origin is compared with a state it never
	 * began from, and its older pages replace those of the live site.
	 */
	public function testACopyConnectedWithACodeHasNoStateAndThePersonDecides(): void {
		$page  = self::page_a( 'team' );
		$equal = self::page_a( 'gleich' );
		self::button();
		self::copied( AB_MCP_IT_Sites::url( 'b' ) );
		self::b( array_map( static fn( string $name ): array => array( 'op' => 'delete_option', 'name' => $name ), array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK ) ) );
		self::pair();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::assertSame( '', AB_MCP_Sync_Start::group( AB_MCP_Sync_Anchor::active()['source_id'] ) );
		self::fetched( new SyncPickupTestFetcher( array(), true ) );
		self::assertSame( array( 'unclear', 'active' ), array( self::pair_of( 'post', $page )['state'] ?? null, self::pair_of( 'post', $equal )['state'] ?? null ) );
		self::assertNull( self::asked()['phase'] ?? null, 'Nothing goes without a decision.' );
		self::assertSame( 'Wie am Anfang.', self::text_a( $page ) );
	}

	/**
	 * Prüft, without AlphaBridge Pro, a menu with a link of its own renamed on
	 * the copy, a widget and the tagline changed there, and the permalinks
	 * emptied as a tool that copies sites does: each has its pair by its
	 * number or name (the renamed link is one entry, changed on the copy, not
	 * a new and an old one; the widget area names its widgets, so nothing is
	 * taken for removed), the permalinks have none. Nothing of it is live
	 * after the click, and none of it counts in the numbers and the list of
	 * the page.
	 * Sonst: with Pro the renamed link would come a second time, and the
	 * permalinks of the live site would break.
	 */
	public function testWhatFreeDoesNotWriteIsPairedStaysOnTheCopyAndIsNotCounted(): void {
		$page  = self::page_a( 'angebot' );
		$block = wp_insert_post( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Gruss', 'post_name' => 'gruss', 'post_content' => 'Willkommen.' ) );
		$menu  = wp_create_nav_menu( 'Haupt' );
		$item = static fn( string $title ): array => array(
			'menu-item-title'  => $title,
			'menu-item-url'    => 'https://example.org/kontakt',
			'menu-item-status' => 'publish',
			'menu-item-type'   => 'custom',
		);
		$link = wp_update_nav_menu_item( $menu, 0, $item( 'Kontakt' ) );
		update_option( 'widget_block', array( 2 => array( 'content' => 'Montag geschlossen' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'block-2' ), 'array_version' => 3 ) );
		update_option( 'permalink_structure', '/%postname%/' );
		update_option( 'blogdescription', 'Seit 1950' );
		$live = static function () use ( $link ): array {
			wp_cache_flush();
			return array( get_post( $link )->post_title, get_option( 'widget_block' )[2]['content'], get_option( 'permalink_structure' ), get_option( 'blogdescription' ) );
		};
		$was = $live();

		self::a_copy();
		self::b(
			array(
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'item' => $link, 'args' => $item( 'Schreib uns' ) ),
				array( 'op' => 'update_option', 'name' => 'widget_block', 'value' => array( 2 => array( 'content' => 'Montag offen' ), '_multiwidget' => 1 ) ),
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Seit 1950, jetzt neu' ),
				array( 'op' => 'update_option', 'name' => 'permalink_structure', 'value' => '' ),
			)
		);
		self::fetched();
		$found = array();
		foreach ( self::of( SyncPickupPairsTest::class, 'entries' ) as $entry ) {
			$ref = (string) ( $entry['live']['ref'] ?? $entry['staging']['ref'] ?? '' );
			if ( in_array( $entry['kind'] . ' ' . $ref, array( "menu_item $link", 'widget_area sidebar-1', 'option blogdescription', 'option permalink_structure' ), true ) || 'menu_item' === $entry['kind'] ) {
				$found[ $entry['kind'] . ' ' . $ref ][] = array( $entry['result'], array_column( (array) ( $entry['locks'] ?? array() ), 'key' ) );
			}
		}
		ksort( $found );
		self::assertSame(
			array(
				"menu_item $link"            => array( array( 'changed_on_staging', array() ) ),
				'option blogdescription'     => array( array( 'changed_on_staging', array() ) ),
				'option permalink_structure' => array( array( 'new_both', array() ) ),
				'widget_area sidebar-1'      => array( array( 'changed_on_staging', array() ) ),
			),
			$found
		);
		self::assertSame( array( 'instances' => array( 'live' => array( 'block-2' ), 'staging' => array( 'block-2' ) ) ), self::pair_of( 'widget_area', 'sidebar-1' )['base_extra'] ?? null );
		self::assertNotNull( self::pair_of( 'menu', $menu ) );

		// The numbers and the list of the page: only what Free takes over.
		$counted = array();
		foreach ( self::of( SyncPickupPairsTest::class, 'all_pairs' ) as $one ) {
			list( $kind, $ref ) = explode( ' ', $one );
			if ( 'attachment' === $kind || ( 'post' === $kind && in_array( get_post_type( (int) $ref ), array( 'post', 'page' ), true ) ) || ( 'term' === $kind && in_array( get_term( (int) $ref )->taxonomy, array( 'category', 'post_tag' ), true ) ) ) {
				$counted[] = $one;
			}
		}
		self::assertContains( "post $page $page active", $counted );
		self::assertSame( count( $counted ), AB_MCP_Sync_Pickup::state()['same'] );
		$view = AB_MCP_Transfer::view();
		self::assertSame( array(), array_intersect( array( 'menu', 'menu_item', 'widget_area', 'custom_css', 'option' ), array_column( $view['pairs']['pairs'], 'kind' ) ) );
		$posts = array_column( array_filter( $view['pairs']['pairs'], static fn( array $one ): bool => 'post' === $one['kind'] ), 'live_ref' );
		self::assertNotNull( self::pair_of( 'post', $block ) );
		self::assertSame( array( true, false ), array( in_array( (string) $page, $posts, true ), in_array( (string) $block, $posts, true ) ), 'The page stands in the list, the pattern does not.' );
		self::assertSame( 0, $view['report']['takeable'], 'The menu item, the widgets and the tagline are none Free takes over.' );
		self::asked();
		$way = 'Why, and what to do, is under More settings → Takeover.';
		$all = 'Nothing changed for your visitors. 5 changes are still only on the copy: menu item “Kontakt”, tagline, widgets in “sidebar-1”, setting “Permalink structure”, must-use plugin “ab-it-copy.php”. ' . $way;
		self::assertSame( $all, self::$answer, 'What no person changed (its server, the roles under its table prefix) does not count; the must-use plugin that makes the copy is only counted.' );
		self::assertStringContainsString( $all, self::of( PutLiveTest::class, 'card' ), 'The card says it also without the answer.' );
		self::yes();
		self::assertSame( $was, $live() );
	}

	/**
	 * Prüft, a click that brings only a draft of the copy: it says that its
	 * visitors do not see it, that nothing changed for them, and what is
	 * still only on the copy, as the copy is then: settings changed there
	 * while the click went on count, one set back does not. The next click,
	 * with a page visitors see, says «Live. Your visitors see it now.». The
	 * card holds one number for what is still only on the copy, always that
	 * of the newest fetching: also after a click that had nothing to bring;
	 * after «Undo» none until the next one, which counts the page again.
	 * Sonst: red at dcfc8c83, «Live. Your visitors see it now.» after the
	 * draft, and no word of the tagline afterwards; red at a30e2c72, the
	 * number of the question, and after the second click that of the first.
	 */
	public function testLiveIsSaidOnlyWhereAVisitorSeesSomething(): void {
		$page    = self::page_a( 'angebot' );
		$tagline = (string) get_option( 'blogdescription' );
		self::a_copy();
		$draft = self::args( 'page', 'entwurf', 'Noch nicht fertig.' );
		self::b(
			array(
				array( 'op' => 'insert_post', 'args' => array( 'post_status' => 'draft' ) + $draft ),
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Seit 1950, jetzt neu' ),
			)
		);
		self::fetched();
		self::asked();
		$text = self::of( PutLiveTest::class, 'card' );
		self::assertStringContainsString( '1 change goes to the live site but stays unpublished, as on the copy. Your visitors do not see it.', $text );
		self::assertStringContainsString( '2 changes will not go live.', $text, 'The tagline and the must-use plugin that makes the copy.' );
		self::set_on_the_copy( array( 'blogdescription' => $tagline, 'blogname' => 'Neuer Titel', 'posts_per_page' => '7' ) );
		$still = '3 changes are still only on the copy: site title, setting “Number of recent posts shown on archive pages”, must-use plugin “ab-it-copy.php”. Why, and what to do, is under More settings → Takeover.';
		self::assertSame(
			"1 change goes to the live site but stays unpublished, as on the copy. Your visitors do not see it.\n"
			. 'Nothing changed for your visitors. ' . $still,
			self::yes(),
			'As the copy is at the end of the click, not as it was at the question.'
		);
		$text = self::of( PutLiveTest::class, 'card' );
		self::assertStringContainsString( $still, $text );
		self::assertStringNotContainsString( 'did not go live', $text );
		self::assertStringNotContainsString( 'No new pages, posts or media', $text );

		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::fetched();
		self::assertStringContainsString( '4 changes on the copy, not live yet.', self::of( PutLiveTest::class, 'card' ) );
		self::asked();
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
		$text = self::of( PutLiveTest::class, 'card' );
		self::assertStringContainsString( $still, $text );
		self::assertSame( 1, preg_match_all( '/\d+ changes? (?:on the copy|are still|is still|did not)/', $text ), $text );

		// A click that has nothing to bring, and the page opened again after it.
		self::set_on_the_copy( array( 'blogdescription' => 'Seit 1950, jetzt neu' ) );
		self::asked();
		self::assertStringContainsString( 'Nothing changed for your visitors. 4 changes are still only on the copy: ', self::$answer );
		self::assertStringContainsString( '4 changes are still only on the copy: ', self::of( PutLiveTest::class, 'card' ) );

		self::undone();
		self::assertSame( 'Wie am Anfang.', self::text_a( $page ) );
		$text = self::of( PutLiveTest::class, 'card' );
		self::assertSame( array( 0, 0 ), array( preg_match_all( '/\d+ changes? (?:on the copy|are still|is still|did not)/', $text ), substr_count( $text, 'No new pages' ) ), $text );
		self::fetched();
		self::assertStringContainsString( '5 changes on the copy, not live yet.', self::of( PutLiveTest::class, 'card' ), 'The page is one of them again.' );
	}

	/** The sentence of what was removed on the copy. */
	private const L4 = 'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.';

	/** The list «Stayed on the copy» of the page: by its sentence what it holds for, a line each. */
	private static function stayed(): array {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$x   = new \DOMXPath( $doc );
		$out = array();
		foreach ( $x->query( '//h3[.="Stayed on the copy"]/following-sibling::ul[1]/li' ) as $li ) {
			$text         = trim( (string) $x->query( './p[@class]', $li )->item( 0 )?->textContent );
			$out[ $text ] = array_map( static fn( $node ): string => trim( $node->textContent ), iterator_to_array( $x->query( './p/strong | ./ul/li', $li ) ) );
		}
		return $out;
	}

	/** The rows under «Different on the copy and on the live site» that say why the click leaves them: by their sentence the names. */
	private static function in_rows(): array {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$x   = new \DOMXPath( $doc );
		$out = array();
		foreach ( $x->query( '//ul[contains(@class, "list-of-pairs")]/li[not(.//button)]' ) as $li ) {
			$out[ trim( (string) $x->query( './p[@class="ab-direct__status"]', $li )->item( 0 )?->textContent ) ][] = trim( (string) $x->query( './p/strong', $li )->item( 0 )?->textContent );
		}
		return $out;
	}

	/** How many the list «Stayed on the copy» names, and the rows under «Different on the copy and on the live site» that say why, together. */
	private static function named(): int {
		return count( array_merge( array(), ...array_values( self::stayed() ), ...array_values( self::in_rows() ) ) );
	}

	/**
	 * Prüft, on a copy with a menu whose items are renamed and removed, the
	 * tagline and the permalinks changed, a page changed there and deleted on
	 * the live site, and a new post with a new category: the question counts
	 * what stays, the list under «Takeover» names the same changes, each under
	 * its reason, and after the click the card counts and the list names them
	 * again. The menu is one change with what was removed from it, until the
	 * person removes the same on the live site; the
	 * category stays, as nothing writes one without AlphaBridge Pro, and the
	 * question does not name it as new.
	 * Sonst: red at 4084c871, the card and the question give a number and send
	 * the person to a page that does not say what it is, nor why.
	 */
	public function testWhatStaysIsNamedWithItsReasonAndIsTheSameEverywhere(): void {
		$gone = self::page_a( 'weg' );
		$menu = wp_create_nav_menu( 'Haupt' );
		$item = static fn( string $title ): array => array(
			'menu-item-title'  => $title,
			'menu-item-url'    => 'https://example.org/' . strtolower( $title ),
			'menu-item-status' => 'publish',
			'menu-item-type'   => 'custom',
		);
		$one  = wp_update_nav_menu_item( $menu, 0, $item( 'Kontakt' ) );
		$two  = wp_update_nav_menu_item( $menu, 0, $item( 'Anfahrt' ) );
		update_option( 'permalink_structure', '/%postname%/' );
		self::a_copy();
		self::set_on_the_copy( array( 'blogdescription' => 'Seit 1950, jetzt neu', 'permalink_structure' => '' ) );
		self::edited( array( $gone => 'Auf der Kopie geändert.' ) );
		wp_delete_post( $gone, true );
		$post = self::on_b( self::args( 'post', 'neu', 'Neu auf der Kopie.' ) );
		$term = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Frisch', 'taxonomy' => 'category', 'as' => 't' ) ) )['t'];
		self::b( array( array( 'op' => 'set_terms', 'post' => $post, 'terms' => array( $term ), 'taxonomy' => 'category' ) ) );
		self::fetched();
		// Only now, so the pairs of the menu are there.
		self::b(
			array(
				array( 'op' => 'delete_post', 'post' => $one ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'item' => $two, 'args' => $item( 'Wegbeschreibung' ) ),
			)
		);

		$stays = array(
			'This was deleted on the live site, so the click does not bring it back. If you want it there again, restore it from the trash on the live site or create it there anew.' => array( 'page “weg”' ),
			'Removed from it on the copy: menu item “Kontakt”. The click does not remove this on the live site, so all of it stays there as it is. Please make your changes to it directly on the live site.' => array( 'menu “Haupt”' ),
			'This setting is made for each website separately, so it never goes live by itself. If you want it on the live site too, set it there under Settings → Permalinks.' => array( 'setting “Permalink structure”' ),
			// The one that makes the copy.
			'This must-use plugin stays on the copy, because WordPress runs such a plugin at once, without turning it on first. A tool that copies a site may have put it there. If you added or changed it yourself, do the same on the live site.' => array( 'must-use plugin “ab-it-copy.php”' ),
			'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.' => array( 'tagline', 'category “frisch”' ),
		);
		$click = self::asked();
		$text  = self::of( PutLiveTest::class, 'card' );
		self::assertSame( array( 1, 6 ), array( $click['count']['n'] ?? null, $click['stay'] ?? null ), self::$answer );
		self::assertStringContainsString( '6 changes will not go live.', $text );
		self::assertStringContainsString( 'New on your live site: post “Neu”. 6 changes will not go live. See why under More settings → Takeover. With Pro, 2 of them go live with this button.', $text );
		self::assertSame( $stays, self::stayed(), 'At the question.' );
		self::assertStringStartsWith( self::LIVE, self::yes(), 'With the permalinks set here its check does not reach the page.' );
		self::assertStringContainsString( '6 changes are still only on the copy: ', self::of( PutLiveTest::class, 'card' ) );
		self::assertSame( $stays, self::stayed(), 'After the click.' );
		self::assertCount( 6, AB_MCP_Transfer::view()['put']['stays'] );

		// Followed: the menu stays no longer as a whole, only the item renamed on the copy does, which goes with AlphaBridge Pro.
		wp_delete_post( $one, true );
		self::fetched();
		$said = self::stayed();
		self::assertStringNotContainsString( 'Remove the same', implode( ' ', array_keys( $said ) ) );
		self::assertContains( 'menu item “Anfahrt”', $said['AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.'] ?? array() );
	}

	/** The sentences of what no click may read. */
	private const SHUT = array(
		'script'   => 'This contains something the click cannot check, a script for example, so it stays on the copy. Please make this change directly on the live site.',
		'password' => 'This is protected by a password. The click never takes passwords along, so it stays on the copy. Please make this change directly on the live site.',
	);

	/** The arguments of a page no click may read: with a script, or protected by a password. */
	private static function shut( string $by, string $name, string $text = 'Wie am Anfang.' ): array {
		return 'password' === $by ? self::args( 'page', $name, $text, array( 'post_password' => 'geheim' ) ) : self::args( 'page', $name, self::with_script( $text ) );
	}

	/** A text beside a script, as the block HTML holds one. */
	private static function with_script( string $text ): string {
		return "<!-- wp:html -->\n<script>document.title = 'Leistungen';</script>\n<!-- /wp:html -->\n\n<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
	}

	/**
	 * Prüft, with a script and with a password: a page no click may read,
	 * changed on the copy and the only change there, is named on the card, by
	 * the answer of the click and in the list, with its sentence and the way
	 * to it; never «No new pages …». One nobody changed and one changed only
	 * on the live site are not. Beside another change and a new page of the
	 * same kind the question, the card and the list count and name the same,
	 * before and after the click, which says «Live.» of the other. The change
	 * made on the live site as well, the page is named no more; changed on
	 * the copy once more, it is again.
	 * Sonst: red at 0b130b83, the page stays on the copy and nobody says so.
	 */
	#[TestWith( array( 'script' ) )]
	#[TestWith( array( 'password' ) )]
	public function testAPageNoClickMayReadIsNamedWhereItWasChangedOnTheCopy( string $by ): void {
		$make = static fn( string $name ): int => (int) wp_insert_post( wp_slash( self::shut( $by, $name ) ), true );
		$text = static fn( string $text ): string => self::shut( $by, '', $text )['post_content'];
		$page = $make( 'leistungen' );
		$make( 'ruhig' );
		$here = $make( 'hier' );
		$else = self::page_a( 'kontakt' );
		self::a_copy();
		self::edited( array( $page => $text( 'Auf der Kopie geändert.' ) ) );
		wp_update_post( wp_slash( array( 'ID' => $here, 'post_content' => $text( 'Auf der Live-Site geändert.' ) ) ) );
		self::fetched();
		$all = 'Nothing changed for your visitors. 2 changes are still only on the copy: must-use plugin “ab-it-copy.php”, page “Leistungen”. Why, and what to do, is under More settings → Takeover.';
		self::assertStringContainsString( $all, self::of( PutLiveTest::class, 'card' ), 'With the must-use plugin that makes the copy.' );
		self::assertSame( array( 'page “Leistungen”' ), self::stayed()[ self::SHUT[ $by ] ] ?? null );
		self::assertStringContainsString( '<a href="' . esc_url( admin_url( 'post.php?post=' . $page . '&action=edit' ) ) . '">page “Leistungen”</a>', \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertNull( self::asked()['phase'] ?? null, 'Nothing to ask.' );
		self::assertSame( $all, self::$answer );

		self::edited( array( $else => 'Auf der Kopie geändert.' ) );
		self::on_b( self::shut( $by, 'neu' ) );
		$two = array( 'page “Leistungen”', 'page “neu”' );
		self::assertSame( array( 1, 3 ), array( self::asked()['count']['n'] ?? null, self::click()['stay'] ?? null ), self::$answer );
		self::assertStringContainsString( '3 changes will not go live.', self::of( PutLiveTest::class, 'card' ) );
		self::assertSame( $two, self::stayed()[ self::SHUT[ $by ] ] ?? null, 'At the question.' );
		self::assertSame( self::LIVE, self::yes() );
		self::assertStringContainsString( '3 changes are still only on the copy: must-use plugin “ab-it-copy.php”, page “Leistungen”, page “neu”.', self::of( PutLiveTest::class, 'card' ) );
		self::assertSame( $two, self::stayed()[ self::SHUT[ $by ] ] ?? null, 'After the click.' );
		self::assertCount( 3, AB_MCP_Transfer::view()['put']['stays'] );
		self::assertSame( array( $text( 'Wie am Anfang.' ), 'Auf der Kopie geändert.', false ), array( self::text_a( $page ), self::text_a( $else ), isset( self::public_a()['neu'] ) ) );

		wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => $text( 'Auf der Kopie geändert.' ) ) ) );
		self::fetched();
		self::assertSame( array( 'page “neu”' ), self::stayed()[ self::SHUT[ $by ] ] ?? null, 'Made on the live site as well.' );
		self::edited( array( $page => $text( 'Noch einmal geändert.' ) ) );
		self::fetched();
		self::assertSame( $two, self::stayed()[ self::SHUT[ $by ] ] ?? null, 'Changed on the copy once more.' );

		$hand = (int) wp_insert_post( wp_slash( array_diff_key( self::shut( $by, 'neu' ), array( 'post_date' => 0, 'post_date_gmt' => 0 ) ) ), true );
		self::assertSame( 'neu', get_post( $hand )->post_name );
		self::fetched();
		self::assertSame( array( 'page “Leistungen”' ), self::stayed()[ self::SHUT[ $by ] ] ?? null, 'The new page made by hand on the live site.' );
	}

	/**
	 * Prüft, a page with a script changed on the copy, and on the live site
	 * by hand before anything named it: the first fetching (with its two
	 * reports), a second one and a question left with «Cancel» name it, as
	 * nothing says that the person read it; so does the click that takes
	 * another page live, to its end. After that click it is named no more,
	 * until the copy saves it again. The same after a click with nothing to
	 * ask, whose answer names it.
	 * Sonst: red at 2ac7612f, «1 change is still only on the copy» for ever,
	 * though the live site has the change.
	 */
	public function testAPageChangedOnTheLiveSiteBeforeItWasNamedIsNamedByOneClick(): void {
		$text = static fn( string $text ): string => self::with_script( $text );
		$make = static fn( string $name ): int => (int) wp_insert_post( wp_slash( self::shut( 'script', $name ) ), true );
		$hand = static function ( int $page ) use ( $text ): void {
			sleep( 1 );
			wp_update_post( wp_slash( array( 'ID' => $page, 'post_content' => $text( 'Von Hand nachgezogen.' ) ) ) );
		};
		$page = $make( 'leistungen' );
		$next = $make( 'preise' );
		$else = self::page_a( 'kontakt' );
		$list = static fn(): ?array => self::stayed()[ self::SHUT['script'] ] ?? null;
		self::a_copy();
		self::edited( array( $page => $text( 'Auf der Kopie geändert.' ) ) );
		$hand( $page );
		$one = array( 'page “Leistungen”' );
		self::fetched();
		self::assertSame( $one, $list(), 'The first fetching.' );
		self::edited( array( $else => 'Auf der Kopie geändert.' ) );
		self::fetched();
		self::assertSame( $one, $list(), 'The second one: no click named it yet.' );
		self::assertSame( 2, self::asked()['stay'] ?? null, 'With the must-use plugin that makes the copy.' );
		self::of( PutLiveTest::class, 'put', 'cancel', (string) self::click()['print'] );
		self::fetched();
		self::assertSame( $one, $list(), 'After «Cancel».' );
		self::assertSame( 2, self::asked()['stay'] ?? null );
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( $one, $list(), 'At the end of the click.' );
		self::fetched();
		self::assertNull( $list(), 'After it.' );

		self::edited( array( $page => $text( 'Noch einmal geändert.' ), $next => $text( 'Auf der Kopie geändert.' ) ) );
		$hand( $next );
		self::assertSame( 'done', self::asked()['phase'] ?? null, 'Nothing to ask: still the click before.' );
		self::assertStringContainsString( '3 changes are still only on the copy: must-use plugin “ab-it-copy.php”, page “Leistungen”, page “Preise”.', self::$answer );
		self::assertSame( array( 'page “Leistungen”', 'page “Preise”' ), $list() );
		self::fetched();
		self::assertSame( $one, $list(), 'Changed on the copy once more, it stays named.' );
	}

	/**
	 * Prüft, the name of a change as the card and the list say it: the title
	 * of a private page only for an account that may read it, else the name of
	 * its address; that of a public page for everybody; and for an
	 * administrator also that of a type whose right to read nobody has, as
	 * Advanced Custom Fields registers its own.
	 * Sonst: red at e003a91a, the list shows an account the title of a page it
	 * may not open.
	 */
	public function testATitleTheAccountMayNotReadIsNotShown(): void {
		register_post_type( 'ab_it_field', array( 'public' => false, 'label' => 'Feld', 'capabilities' => array( 'edit_post' => 'manage_options', 'delete_post' => 'manage_options', 'edit_posts' => 'manage_options', 'delete_posts' => 'manage_options' ) ) );
		$admin = get_current_user_id();
		$word  = static function ( int $id ): string {
			$post = get_post( $id );
			return \AB_MCP_Transfer_View::change_word( array( 'kind' => 'post', 'subtype' => $post->post_type, 'live' => (string) $id, 'ref' => (string) $id, 'name' => $post->post_name ) );
		};
		$page  = self::page_a( 'angebot' );
		$shut  = self::page_a( 'intern' );
		$field = (int) wp_insert_post( array( 'post_type' => 'ab_it_field', 'post_status' => 'publish', 'post_title' => 'Preisliste', 'post_name' => 'field_1' ) );
		wp_update_post( array( 'ID' => $shut, 'post_status' => 'private', 'post_title' => 'Kündigung' ) );
		try {
			self::assertFalse( current_user_can( 'read_post', $field ), 'The case.' );
			self::assertSame( array( 'page “Angebot”', 'page “Kündigung”' ), array( $word( $page ), $word( $shut ) ) );
			self::assertStringContainsString( '“Preisliste”', $word( $field ) );
			wp_set_current_user( (int) wp_insert_user( array( 'user_login' => 'ab-it-leser', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) ) );
			self::assertSame( array( 'page “Angebot”', 'page “intern”' ), array( $word( $page ), $word( $shut ) ) );
			self::assertStringNotContainsString( 'Preisliste', $word( $field ) );
		} finally {
			wp_set_current_user( $admin );
			unregister_post_type( 'ab_it_field' );
		}
	}

	/** A widget saved on a site as a person saves it (support/class-it-widgets.php): by rest, by added or by customizer. */
	private static function widget_saved( string $site, string $by, int $n, string $text ) {
		return AB_MCP_IT_Process::calls(
			$site,
			array(
				'calls'   => array( array( 'call' => 'AB_MCP_IT_Widgets::' . $by, 'args' => array( $n, $text ), 'as' => 'got' ) ),
				'require' => array( __DIR__ . '/support/class-it-widgets.php' ),
			)
		)['results']['got'];
	}

	/**
	 * Prüft, with a script in two widget areas, one of them with the address
	 * of the live site in it, which the tool that copies the site rewrites:
	 * nothing is named while nobody changed them on the copy. Changed there on
	 * the block screen of the widgets (REST), the footer is named on the card,
	 * by the answer of the click and in the list, by its name and its
	 * sentence, and the other is not. Changed on the live site as well (in the
	 * Customizer), it is named no more; changed on the copy once more (in the
	 * Customizer), it is again. A script put into an area of the theme that
	 * never held a widget is named as well.
	 * Sonst: red at 2ac7612f, the footer stays on the copy and nobody says so.
	 */
	public function testAWidgetAreaNoClickMayReadIsNamedWhereAPersonChangedItOnTheCopy(): void {
		$html = static fn( string $text ): string => '<p>' . $text . '</p><script>document.title = "Fuss";</script>';
		$list = static fn(): ?array => self::stayed()[ self::SHUT['script'] ] ?? null;
		// Without the widgets of the installation, in no area here: WordPress would put them among the inactive ones on the copy.
		update_option( 'widget_block', array( '_multiwidget' => 1 ) );
		update_option( 'widget_custom_html', array( 2 => array( 'title' => '', 'content' => $html( 'Wie am Anfang.' ) ), 3 => array( 'title' => '', 'content' => $html( AB_MCP_IT_Sites::url( 'a' ) ) ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'footer-1' => array( 'custom_html-2' ), 'footer-2' => array( 'custom_html-3' ), 'array_version' => 3 ) );
		register_sidebar( array( 'id' => 'footer-1', 'name' => 'Fusszeile' ) );
		register_sidebar( array( 'id' => 'footer-3', 'name' => 'Newsletter' ) );
		try {
			self::a_copy();
			self::fetched();
			self::assertNull( $list(), 'As the copy was made.' );
			self::assertSame( 200, self::widget_saved( 'b', 'rest', 2, $html( 'Auf der Kopie geändert.' ) ) );
			self::fetched();
			self::assertSame( array( 'widgets in “Fusszeile”' ), $list() );
			self::assertNull( self::asked()['phase'] ?? null, 'Nothing to ask.' );
			self::assertSame( 'Nothing changed for your visitors. 2 changes are still only on the copy: must-use plugin “ab-it-copy.php”, widgets in “Fusszeile”. Why, and what to do, is under More settings → Takeover.', self::$answer, 'With the must-use plugin that makes the copy.' );
			self::assertStringContainsString( self::$answer, self::of( PutLiveTest::class, 'card' ) );
			// Into an area of the theme that never held a widget: the live site has no line of it.
			self::assertSame( 201, self::widget_saved( 'b', 'added', 3, $html( 'Newsletter' ) ) );
			self::fetched();
			self::assertSame( array( 'widgets in “Fusszeile”', 'widgets in “Newsletter”' ), $list() );
			sleep( 1 );
			self::assertSame( $html( 'Auf der Kopie geändert.' ), self::widget_saved( 'a', 'customizer', 2, $html( 'Auf der Kopie geändert.' ) ) );
			self::fetched();
			self::assertSame( array( 'widgets in “Newsletter”' ), $list(), 'Made on the live site as well.' );
			sleep( 1 );
			self::assertSame( $html( 'Noch einmal geändert.' ), self::widget_saved( 'b', 'customizer', 2, $html( 'Noch einmal geändert.' ) ) );
			self::fetched();
			self::assertSame( array( 'widgets in “Fusszeile”', 'widgets in “Newsletter”' ), $list(), 'Changed on the copy once more.' );
		} finally {
			unregister_sidebar( 'footer-1' );
			unregister_sidebar( 'footer-3' );
		}
	}

	/**
	 * Prüft, what no visitor sees of the widgets: those in no area (the
	 * inactive ones, and those of an area no theme has any more), and an empty
	 * area WordPress wrote on the copy, which the live site has no line of:
	 * changed there, none of it counts or stands in the list. The same area
	 * with a widget in it does, and so does one emptied on the copy.
	 * Sonst: red at 789e510d, «widgets in “wp_inactive_widgets”» and «widgets
	 * in “Newsletter”» stand among the changes, with nothing in them to see.
	 */
	public function testWidgetsNobodySeesAreNoChangeOfTheCopy(): void {
		$text  = static fn( array $of ): array => array_map( static fn( string $one ): array => array( 'content' => $one ), $of ) + array( '_multiwidget' => 1 );
		$areas = static fn( array $of ): array => $of + array( 'wp_inactive_widgets' => array(), 'footer-1' => array( 'block-2' ), 'array_version' => 3 );
		update_option( 'widget_block', $text( array( 2 => 'Montag geschlossen', 3 => 'Alt', 4 => 'Verwaist', 5 => 'Newsletter' ) ) );
		update_option( 'sidebars_widgets', $areas( array( 'wp_inactive_widgets' => array( 'block-3' ), 'orphaned_widgets_1' => array( 'block-4' ) ) ) );
		register_sidebar( array( 'id' => 'footer-1', 'name' => 'Fusszeile' ) );
		register_sidebar( array( 'id' => 'footer-3', 'name' => 'Newsletter' ) );
		$named = static function (): array {
			self::fetched();
			$put  = AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put'];
			$list = array_values( preg_grep( '/^widgets/', array_merge( array(), ...array_values( self::stayed() ) ) ) );
			sort( $list );
			return array( $list, $put['stay'] );
		};
		try {
			self::a_copy();
			list( $list, $stay ) = $named();
			self::assertSame( array(), $list, 'As the copy was made.' );
			self::set_on_the_copy(
				array(
					'widget_block'     => $text( array( 2 => 'Montag geschlossen', 3 => 'Anders', 4 => 'Auch anders', 5 => 'Newsletter' ) ),
					'sidebars_widgets' => $areas( array( 'wp_inactive_widgets' => array( 'block-3' ), 'orphaned_widgets_1' => array( 'block-4' ), 'footer-3' => array() ) ),
				)
			);
			self::assertSame( array( array(), $stay ), $named() );
			self::set_on_the_copy( array( 'sidebars_widgets' => $areas( array( 'footer-1' => array(), 'footer-3' => array( 'block-5' ), 'wp_inactive_widgets' => array( 'block-2', 'block-3', 'block-4' ) ) ) ) );
			self::assertSame( array( array( 'widgets in “Fusszeile”', 'widgets in “Newsletter”' ), $stay + 2 ), $named() );
		} finally {
			unregister_sidebar( 'footer-1' );
			unregister_sidebar( 'footer-3' );
		}
	}

	/**
	 * Prüft, settings each website has for itself, which no click takes along:
	 * one only the live site changed since the copy was made is no change of
	 * the copy and stands in no list; one changed on the copy is, also where
	 * the live site changed it too. The same at a later fetching, when the
	 * state the copy began from is used up. With a pair the base of that pair
	 * says it, not the state. Without that state nothing says
	 * which site changed it, and it counts.
	 * Sonst: red at 656bf610, the list tells the person to set on the live
	 * site what they have just changed there.
	 */
	public function testASettingOnlyTheLiveSiteChangedIsNoChangeOfTheCopy(): void {
		$page = self::page_a( 'angebot' );
		update_option( 'permalink_structure', '/%postname%/' );
		self::a_copy();
		$named = static function (): array {
			self::fetched();
			$list = array_values( preg_grep( '/^setting/', array_merge( array(), ...array_values( self::stayed() ) ) ) );
			sort( $list );
			return array( $list, AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put']['stay'] );
		};
		update_option( 'permalink_structure', '/%year%/%postname%/' );
		update_option( 'category_base', 'thema' );
		list( $list, $stay ) = $named();
		self::assertSame( array(), $list, 'Changed on the live site only.' );
		self::set_on_the_copy( array( 'category_base' => 'rubrik', 'tag_base' => 'wort' ) );
		$both = array( 'setting “Category base”', 'setting “Tag base”' );
		self::assertSame( array( $both, $stay + 2 ), $named(), 'Changed on the copy, one of them on both.' );
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::first_click();
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
		self::assertSame( array( $both, $stay + 2 ), $named(), 'After a click.' );

		// Set alike on both and paired by the person (over the assistant); then set back on the copy alone: that is a change since the pair.
		self::set_on_the_copy( array( 'category_base' => 'thema' ) );
		self::assertSame( array( array( 'setting “Tag base”' ), $stay + 1 ), $named(), 'Alike.' );
		$source = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$lines  = \AB_MCP_Staging_Gate::as_person(
			static fn() => \AB_MCP_Sync_Report::packages( (array) \AB_MCP_Sync_Report::find( (string) \AB_MCP_Sync_Report::mine(), $source )['head']['packages'] )
		)['lines'];
		$line   = array_values( array_filter( $lines, static fn( array $one ): bool => 'category_base' === ( $one['ref'] ?? null ) ) )[0];
		self::assertIsArray(
			\AB_MCP_Sync_Pairs::create(
				array(
					'source_id'    => $source,
					'kind'         => 'option',
					'live_ref'     => 'category_base',
					'staging_ref'  => 'category_base',
					'canon'        => $line['canon'],
					'base_live'    => $line['hash'],
					'base_staging' => $line['hash'],
					'base_origin'  => 'proposal',
					'base_extra'   => null,
				)
			)
		);
		self::set_on_the_copy( array( 'category_base' => '' ) );
		self::assertSame( array( $both, $stay + 2 ), $named(), 'Set back on the copy after it was paired.' );
		delete_option( AB_MCP_Sync_Start::OPTION );
		self::assertContains( 'setting “Permalink structure”', $named()[0], 'Without the state.' );
	}

	/** After a fetching, the settings of the theme the card counts as changes of the copy, and how many changes it counts in all. */
	private static function theme_named(): array {
		self::fetched();
		$put  = AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put'];
		$list = array_filter( $put['names'], static fn( array $one ): bool => 'theme_mod' === $one['kind'] );
		$refs = array_map( static fn( string $key ): string => str_replace( array( 'theme_mod|' . get_stylesheet() . '/', 'theme_mod|' ), '', $key ), array_keys( $list ) );
		sort( $refs );
		self::assertSame( array() === $refs ? array() : array( 'theme' ), array_values( array_unique( array_column( $list, 'why' ) ) ) );
		return array( $refs, $put['stay'] );
	}

	/**
	 * Prüft, settings of the theme, all in the one row of the theme: one only
	 * the live site changed or removed since the copy was made is no change of
	 * the copy and is not named; one changed on the copy is, also where the
	 * live site changed it too, and one set on the copy for the first time. The
	 * same after a click, when the state the copy began from is used up.
	 * Without that state nothing says which site changed it, and it is named.
	 * Sonst: red at 2a3db685, the list tells the person to set on the live
	 * site what they have just changed there.
	 */
	public function testASettingOfTheThemeOnlyTheLiveSiteChangedIsNoChangeOfTheCopy(): void {
		$page = self::page_a( 'angebot' );
		foreach ( array( 'zz_live', 'zz_live_weg', 'zz_kopie', 'zz_beide' ) as $name ) {
			set_theme_mod( $name, 'rot' );
		}
		self::a_copy();
		$named = static fn(): array => self::theme_named();
		set_theme_mod( 'zz_live', 'blau' );
		remove_theme_mod( 'zz_live_weg' );
		list( $refs, $stay ) = $named();
		self::assertSame( array(), $refs, 'Changed or removed on the live site only.' );

		set_theme_mod( 'zz_beide', 'blau' );
		$steps = array();
		foreach ( array( 'zz_kopie', 'zz_beide', 'zz_neu' ) as $name ) {
			$steps[] = array( 'op' => 'theme_mod', 'name' => $name, 'value' => 'gelb' );
		}
		self::b( $steps );
		$there = array( array( 'zz_beide', 'zz_kopie', 'zz_neu' ), $stay + 3 );
		self::assertSame( $there, $named(), 'Changed on the copy, one of them on both, one new there.' );

		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::first_click();
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
		self::assertSame( $there, $named(), 'After a click.' );

		delete_option( AB_MCP_Sync_Start::OPTION );
		self::assertSame( array( array( 'zz_beide', 'zz_kopie', 'zz_live', 'zz_live_weg', 'zz_neu' ), $stay + 5 ), $named(), 'Without the state.' );
	}

	/**
	 * Prüft, what WordPress or a theme notes among the settings of the theme
	 * for itself, changed or new on the copy: none of it is named, also not
	 * inside a setting with several fields; another field of that setting
	 * changed there is.
	 * Sonst: red at 566b2a89, the card tells the person to set on the live
	 * site what nobody can set there.
	 */
	public function testWhatAThemeNotesForItselfIsNoChangeOfTheCopy(): void {
		$own = array( 'sidebars_widgets' => array( 'time' => 1, 'data' => array( 'sidebar-1' => array( 'text-2' ) ) ), 'initial_version' => '1.0', 'zz_license_status' => 'alt', 'zz_kopf' => array( 'farbe' => 'rot', 'license_status' => 'alt' ) );
		foreach ( $own as $name => $value ) {
			set_theme_mod( $name, $value );
		}
		self::a_copy();
		list( $refs, $stay ) = self::theme_named();
		self::assertSame( array(), $refs );
		$steps = array();
		foreach ( array( 'sidebars_widgets' => array( 'time' => 2, 'data' => array() ), 'initial_version' => '2.0', 'zz_license_status' => 'neu', 'wp_classic_sidebars' => array( 'zz-alt' => array( 'id' => 'zz-alt', 'name' => 'Alt' ) ), 'zz_kopf' => array( 'farbe' => 'rot', 'license_status' => 'neu' ) ) as $name => $value ) {
			$steps[] = array( 'op' => 'theme_mod', 'name' => $name, 'value' => $value );
		}
		self::b( $steps );
		self::assertSame( array( array(), $stay ), self::theme_named() );
		self::b( array( array( 'op' => 'theme_mod', 'name' => 'zz_kopf', 'value' => array( 'farbe' => 'blau', 'license_status' => 'neu' ) ) ) );
		self::assertSame( array( array( 'zz_kopf' ), $stay + 1 ), self::theme_named() );
	}

	/** Themes by the names the table has them under (AB_MCP_Sync_Kinds::THEME_ROWS), empty ones, and a child theme. */
	private const THEMES = array( 'astra', 'kadence', 'astra-kind' );

	/** Site A, and with it a copy made of it, runs a theme of THEMES. */
	private static function runs_theme( string $template, string $stylesheet = '' ): void {
		foreach ( array( 'a', 'b' ) as $site ) {
			foreach ( array( $template, $stylesheet ) as $theme ) {
				$dir = AB_MCP_IT_Sites::docroot( $site ) . '/wp-content/themes/' . $theme;
				if ( '' !== $theme && ! is_dir( $dir ) ) {
					self::assertTrue( mkdir( $dir ) );
					self::assertNotFalse( file_put_contents( $dir . '/style.css', "/*\nTheme Name: $theme\nVersion: 1.0\n" . ( $theme === $template ? '' : "Template: $template\n" ) . "*/\n" ) );
					self::assertNotFalse( file_put_contents( $dir . '/index.php', "<?php\n" ) );
				}
			}
		}
		update_option( 'template', $template );
		update_option( 'stylesheet', '' === $stylesheet ? $template : $stylesheet );
	}

	/** Colours of a theme that are one setting: of Astra an array, of Kadence a text of JSON. */
	private static function palette( string $first, bool $json = false ) {
		$colours = array( 'palettes' => array( 'eins' => array( $first, '#222222' ) ), 'active' => 'eins' );
		return $json ? (string) wp_json_encode( $colours ) : $colours;
	}

	/**
	 * Prüft, a site with Astra (as its child theme) and its settings in
	 * astra-settings, a row of its own: what only the live site changed is not
	 * named; what the copy changed or set for the first time is, each setting
	 * by itself, and its palette as one; the same after a click. A setting
	 * that holds a script, one with the name of a credential and what the
	 * theme notes for itself are not named, nor the palette of a theme that
	 * does not run. Without the state the copy began from nothing says who
	 * changed one, and none is named.
	 * Sonst: red at ceb9af60, the card is silent about a colour of Astra
	 * changed on the copy.
	 */
	public function testASettingAThemeKeepsInAnOptionOfItsOwnIsCountedLikeAnyOther(): void {
		self::runs_theme( 'astra', 'astra-kind' );
		$page = self::page_a( 'angebot' );
		$had  = array( 'zz-live' => 'rot', 'zz-kopie' => 'rot', 'zz-beide' => 'rot', 'zz-gleich' => array( 'desktop' => 12, 'tablet' => '' ), 'zz-skript' => '<script>a()</script>', 'google_maps_api_key' => 'Zitronenfalter4711', 'theme-auto-version' => '4.14.4' );
		update_option( 'astra-settings', $had );
		update_option( 'astra-color-palettes', self::palette( '#111111' ) );
		update_option( 'kadence_global_palette', self::palette( '#111111', true ) );
		self::a_copy();
		update_option( 'astra-settings', array( 'zz-live' => 'blau', 'zz-beide' => 'blau', 'zz-nur-live' => 'blau' ) + $had );
		list( $refs, $stay ) = self::theme_named();
		self::assertSame( array(), $refs, 'Changed on the live site only.' );

		self::set_on_the_copy(
			array(
				'astra-settings'         => array( 'zz-kopie' => 'gelb', 'zz-beide' => 'gelb', 'zz-neu' => 'gelb', 'zz-skript' => '<script>b()</script>', 'google_maps_api_key' => 'Admiral4712', 'theme-auto-version' => '4.14.5', 'is_theme_queue_running' => true ) + $had,
				'astra-color-palettes'   => self::palette( '#c0392b' ),
				'kadence_global_palette' => self::palette( '#c0392b', true ),
			)
		);
		$there = array( array( 'option:astra-color-palettes', 'option:astra-settings/zz-beide', 'option:astra-settings/zz-kopie', 'option:astra-settings/zz-neu' ), $stay + 4 );
		self::assertSame( $there, self::theme_named(), 'Changed on the copy, one of them on both, one new there.' );

		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		self::first_click();
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
		self::assertSame( $there, self::theme_named(), 'After a click.' );
		self::assertSame( 'rot', get_option( 'astra-settings' )['zz-kopie'], 'Nothing of it goes live.' );

		delete_option( AB_MCP_Sync_Start::OPTION );
		self::assertSame( array( array(), $stay ), self::theme_named(), 'Without the state.' );
	}

	/**
	 * Prüft, a copy that runs another theme than the live site: a setting of
	 * that theme changed there is not named, as nobody can set it on the live
	 * site; once the live site runs it, it is. The palette of Kadence, a text
	 * of JSON, is one setting.
	 * Sonst: the list sends the person to settings the live site does not have.
	 */
	public function testASettingInAnOptionOfAThemeIsNamedOnlyWhereTheLiveSiteRunsThatTheme(): void {
		self::runs_theme( 'kadence' );
		self::runs_theme( 'astra' );
		update_option( 'template', 'twentytwentyfive' );
		update_option( 'stylesheet', 'twentytwentyfive' );
		update_option( 'astra-settings', array( 'zz-farbe' => 'rot' ) );
		update_option( 'kadence_global_palette', self::palette( '#111111', true ) );
		self::a_copy();
		self::set_on_the_copy( array( 'template' => 'astra', 'stylesheet' => 'astra', 'astra-settings' => array( 'zz-farbe' => 'gelb', 'zz-neu' => 'gelb' ), 'kadence_global_palette' => self::palette( '#c0392b', true ) ) );
		self::assertSame( array(), self::theme_named()[0], 'Astra runs only on the copy.' );
		self::runs_theme( 'astra' );
		self::assertSame( array( 'option:astra-settings/zz-farbe', 'option:astra-settings/zz-neu' ), self::theme_named()[0] );
		self::runs_theme( 'kadence' );
		self::assertSame( array( 'option:kadence_global_palette' ), self::theme_named()[0] );
	}

	/**
	 * Prüft, a copy connected with a pairing code, so without a state it began
	 * from: a colour of Astra that is the same on both sites at the first
	 * fetching and that only the live site changes after it is not named; nor
	 * is one the copy changed, as nothing says who did.
	 * Sonst: the card calls a change of the live site one of the copy.
	 */
	public function testWithoutAStateNoSettingInAnOptionOfAThemeIsNamed(): void {
		self::runs_theme( 'astra' );
		update_option( 'astra-settings', array( 'zz-farbe' => 'rot', 'zz-rand' => 'rot' ) );
		self::copied( AB_MCP_IT_Sites::url( 'b' ) );
		self::pair();
		$named = static function (): array {
			self::fetched( new SyncPickupTestFetcher( array(), true ) );
			$put = AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put'];
			return array( array_keys( array_filter( $put['names'], static fn( array $one ): bool => 'theme_mod' === $one['kind'] ) ), $put['stay'] );
		};
		$at_first = $named();
		self::assertSame( array(), $at_first[0] );
		update_option( 'astra-settings', array( 'zz-farbe' => 'blau', 'zz-rand' => 'rot' ) );
		self::assertSame( $at_first, $named(), 'Changed on the live site only.' );
		self::set_on_the_copy( array( 'astra-settings' => array( 'zz-farbe' => 'rot', 'zz-rand' => 'gelb' ) ) );
		self::assertSame( $at_first, $named(), 'Changed on the copy as well.' );
	}

	/**
	 * Prüft, an option of a theme without settings on the live site (no row,
	 * an empty text, an empty array): those of the copy are new there. One
	 * that does not read, on the live site or on the copy, or a palette that
	 * is a broken text: none of its settings is named, those of the other
	 * options are; nor after it reads again, where it did not when the copy
	 * was made.
	 * Sonst: a setting is named that nobody changed.
	 */
	public function testAnOptionOfAThemeThatDoesNotReadIsNotOneWithoutSettings(): void {
		self::runs_theme( 'astra' );
		$raw   = static function ( string $name, ?string $value ): void {
			global $wpdb;
			delete_option( $name );
			if ( null !== $value ) {
				$wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => $value, 'autoload' => 'off' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			wp_cache_flush();
		};
		$there = static fn( string $name, string $value ) => self::b( array( array( 'op' => 'raw_option', 'name' => $name, 'value' => $value ) ) );
		$some  = serialize( array( 'zz-eins' => 'gelb' ) );
		$bad   = serialize( array( 'zz-eins' => 'rot', 'zz-objekt' => new \stdClass() ) );
		$raw( 'generate_settings', $bad );
		self::a_copy();
		$there( 'astra-settings', $some );
		$there( 'astra-color-palettes', serialize( self::palette( '#c0392b' ) ) );
		$new   = 'option:astra-settings/zz-eins';
		$both  = array( 'option:astra-color-palettes', $new );
		foreach ( array( null, '', 'a:0:{}', 'b:0;' ) as $none ) {
			$raw( 'astra-settings', $none );
			self::assertSame( $both, self::theme_named()[0], 'No settings on the live site: ' . var_export( $none, true ) );
		}
		$raw( 'astra-color-palettes', '' );
		self::assertSame( $both, self::theme_named()[0], 'No palette on the live site.' );
		foreach ( array( 'kein JSON', '{"palettes":[', serialize( new \stdClass() ), 'a:1:{s:3' ) as $broken ) {
			$raw( 'astra-color-palettes', $broken );
			self::assertSame( array( $new ), self::theme_named()[0], 'A palette that does not read: ' . $broken );
		}
		$raw( 'astra-settings', $bad );
		self::assertSame( array(), self::theme_named()[0], 'Settings that do not read on the live site.' );
		$raw( 'astra-settings', serialize( array( 'zz-eins' => 'rot' ) ) );
		$there( 'astra-settings', $bad );
		self::assertSame( array(), self::theme_named()[0], 'Settings that do not read on the copy.' );

		update_option( 'template', 'generatepress' );
		$raw( 'generate_settings', serialize( array( 'zz-eins' => 'rot' ) ) );
		$there( 'generate_settings', $some );
		self::assertSame( array(), self::theme_named()[0], 'They did not read when the copy was made.' );
	}

	/** The row of the settings of the theme in use on site A, as it stands in the database. */
	private static function theme_row_a( string $value ): void {
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => $value ), array( 'option_name' => 'theme_mods_' . get_stylesheet() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();
	}

	/**
	 * Prüft, a site whose row of the settings of the theme does not read (a
	 * plugin stored an object in it), on the live site and on the copy: the
	 * card names no setting of it, with the state the copy began from and
	 * without; once the row reads again it names the one changed on the copy.
	 * A row that reads and holds no settings is one without any: what the
	 * copy has is new there.
	 * Sonst: red at 66f06ee3, every setting of the copy is named where the
	 * row of the live site does not read, or none where that row is a text.
	 */
	public function testNoSettingOfARowThatDoesNotReadIsNamed(): void {
		$row   = 'theme_mods_' . get_stylesheet();
		$with  = static fn( string $blue, array $more = array() ): string => serialize( array( 'zz_eins' => $blue, 'zz_zwei' => 'rot' ) + $more );
		$there = static fn( string $value ) => self::b( array( array( 'op' => 'raw_option', 'name' => $row, 'value' => $value ) ) );
		$bad   = array( 'zz_objekt' => new \stdClass() );
		update_option( $row, array( 'zz_eins' => 'rot', 'zz_zwei' => 'rot' ) );
		self::a_copy();
		$there( $with( 'blau' ) );
		self::assertSame( array( 'zz_eins' ), self::theme_named()[0] );
		self::theme_row_a( $with( 'rot', $bad ) );
		self::assertSame( array(), self::theme_named()[0], 'Not read on the live site.' );
		$there( $with( 'blau', $bad ) );
		self::assertSame( array(), self::theme_named()[0], 'On neither.' );
		self::theme_row_a( $with( 'rot' ) );
		self::assertSame( array(), self::theme_named()[0], 'Not read on the copy.' );

		$there( $with( 'blau' ) );
		foreach ( array( '', 'kein Array', 'b:0;', 'a:0:{}' ) as $none ) {
			self::theme_row_a( $none );
			self::assertSame( array( 'zz_eins' ), self::theme_named()[0], 'No settings on the live site: ' . $none );
		}
		delete_option( AB_MCP_Sync_Start::OPTION );
		self::assertSame( array( 'zz_eins', 'zz_zwei' ), self::theme_named()[0], 'Both are only on the copy.' );
		self::theme_row_a( $with( 'rot', $bad ) );
		self::assertSame( array(), self::theme_named()[0], 'Not read on the live site, without the state.' );
	}

	/**
	 * Prüft, a setting of the theme that names an image by its number: the
	 * same image set on both sites, where it has two numbers, is no change of
	 * the copy; another image on each site with the same number is one. Both
	 * settings stay locked.
	 * Sonst: red at ed28bc08, the logo a person set on the live site by hand
	 * stays under «Stayed on the copy», and one with another image is named
	 * nowhere.
	 */
	public function testAnImageOfTheThemeIsComparedByTheImageNotByItsNumber(): void {
		self::a_copy();
		$image = static fn( int $red ): string => self::jpeg( 60, 40, array( $red, 90, 20 ) );
		$here  = self::upload_a( 'hier.jpg', 'image/jpeg', $image( 20 ) );
		$there = self::upload_b( 'dort.jpg', 'image/jpeg', $image( 200 ) );
		self::assertSame( $here, $there, 'The case: one number, two images.' );
		$here_logo = self::upload_a( 'logo.jpg', 'image/jpeg', $image( 100 ) );
		self::upload_b( 'nurdort.jpg', 'image/jpeg', $image( 140 ) );
		$there_logo = self::upload_b( 'logo.jpg', 'image/jpeg', $image( 100 ) );
		self::assertNotSame( $here_logo, $there_logo, 'The case: one image, two numbers.' );
		set_theme_mod( 'header_video', $here );
		set_theme_mod( 'custom_logo', $here_logo );
		self::b(
			array(
				array( 'op' => 'theme_mod', 'name' => 'header_video', 'value' => $there ),
				array( 'op' => 'theme_mod', 'name' => 'custom_logo', 'value' => $there_logo ),
			)
		);
		self::assertSame( array( 'header_video' ), self::theme_named()[0] );
		$locks = array();
		foreach ( self::of( SyncPickupPairsTest::class, 'entries' ) as $entry ) {
			if ( 'theme_mod' === $entry['kind'] ) {
				$locks[ str_replace( get_stylesheet() . '/', '', $entry['live']['ref'] ) ] = array_values( array_unique( array_column( $entry['locks'], 'key' ) ) );
			}
		}
		ksort( $locks );
		self::assertSame( array( 'custom_logo' => array( 'theme_mod:*' ), 'header_video' => array( 'theme_mod:*' ) ), $locks );
	}

	/**
	 * Prüft, a setting of the theme nobody changed, though its image did: one
	 * edited on the live site alone (it has another file there), one deleted
	 * on the copy alone, one deleted on both sites, a number that is no image
	 * on either, and a background only the live site finds among its images
	 * (wp-config.php of site B names another address than its contents, so
	 * the file is none of its uploads). None of them is named, with the state
	 * the copy began from; without it only the one whose number is another
	 * image on each site is, as nothing says then which of the two was set
	 * last.
	 * Sonst: red at e0d32f31, every one of them is named as a setting
	 * changed on the copy.
	 */
	public function testAnUnchangedSettingOfTheThemeIsNotNamedForWhatBecameOfItsImage(): void {
		$image = static fn( string $name, int $red ): int => self::upload_a( $name . '.jpg', 'image/jpeg', self::jpeg( 60, 40, array( $red, 90, 20 ) ) );
		$ids   = array( 'custom_logo' => $image( 'logo', 20 ), 'header_video' => $image( 'kopie', 60 ), 'header_sticky_logo' => $image( 'beide', 100 ), 'mobile_logo' => 999999 );
		foreach ( $ids as $name => $id ) {
			set_theme_mod( $name, $id );
		}
		set_theme_mod( 'background_image', wp_get_attachment_url( $image( 'grund', 140 ) ) );
		self::a_copy();
		self::assertSame( array(), self::theme_named()[0], 'As the copy began.' );

		$edited = (string) preg_replace( '/\.jpg\z/', '-e1766000000.jpg', (string) get_attached_file( $ids['custom_logo'] ) );
		self::assertNotFalse( file_put_contents( $edited, self::jpeg( 40, 40, array( 20, 90, 20 ) ) ) );
		update_attached_file( $ids['custom_logo'], $edited );
		wp_update_attachment_metadata( $ids['custom_logo'], wp_generate_attachment_metadata( $ids['custom_logo'], $edited ) );
		self::b( array( array( 'op' => 'delete_post', 'post' => $ids['header_video'] ), array( 'op' => 'delete_post', 'post' => $ids['header_sticky_logo'] ) ) );
		wp_delete_attachment( $ids['header_sticky_logo'], true );
		self::assertSame( array(), self::theme_named()[0] );

		delete_option( AB_MCP_Sync_Start::OPTION );
		self::assertSame( array( 'custom_logo' ), self::theme_named()[0], 'Without the state.' );
	}

	/**
	 * Prüft, a site with a header image chosen in the Customizer, and on its
	 * copy one colour of the theme changed: the card counts exactly this one,
	 * and the list under «Takeover» says what to do about it. Before it was
	 * changed nothing of the theme is named.
	 * Sonst: red at bb680e32, the card is silent about the colour.
	 */
	public function testAColourChangedBesideAHeaderImageIsNamed(): void {
		require_once ABSPATH . 'wp-admin/includes/class-custom-image-header.php';
		$image = self::upload_a( 'kopf.jpg', 'image/jpeg', self::jpeg( 100, 25, array( 20, 90, 200 ) ) );
		set_theme_mod( 'header_textcolor', '333333' );
		( new \Custom_Image_Header( '__return_null' ) )->set_header_image( array( 'attachment_id' => $image, 'url' => wp_get_attachment_url( $image ), 'height' => 25, 'width' => 100 ) );
		self::a_copy();
		$row = (string) AB_MCP_IT_Sites::option_row( 'b', 'theme_mods_' . get_stylesheet() )['option_value'];
		self::assertStringContainsString( 's:17:"header_image_data";O:8:"stdClass":', $row, 'The case, on the copy as well.' );
		list( $refs, $stay ) = self::theme_named();
		self::assertSame( array(), $refs );
		$said = 'The click does not take over the settings of your theme. If you changed one on the copy, set it on the live site yourself, under Appearance → Customize.';
		self::assertArrayNotHasKey( $said, self::stayed() );

		self::b( array( array( 'op' => 'theme_mod', 'name' => 'header_textcolor', 'value' => 'c0392b' ) ) );
		self::assertSame( array( array( 'header_textcolor' ), $stay + 1 ), self::theme_named() );
		self::assertSame( array(), self::stayed()[ $said ] ?? null, 'The sentence, without a list of the settings.' );
		self::assertSame( '333333', get_theme_mod( 'header_textcolor' ) );
	}

	/**
	 * Prüft, a draft with a script, which has no name in its address yet: as
	 * it was when the copy was made it counts nowhere and has no row; changed
	 * on the copy it counts once.
	 * Sonst: red at d15f7a51, the unchanged draft counts as one to decide, and
	 * the changed one twice.
	 */
	public function testADraftNoClickMayReadCountsOnlyOnceChanged(): void {
		$draft = (int) wp_insert_post( wp_slash( array( 'post_status' => 'draft', 'post_name' => '' ) + self::shut( 'script', 'entwurf' ) ), true );
		self::assertSame( '', get_post( $draft )->post_name, 'The case.' );
		self::a_copy();
		self::fetched();
		$view = AB_MCP_Transfer::view();
		self::assertSame( array( 0, 0, 1 ), array( $view['entrance']['unpaired']['count'], $view['entrance']['unpaired']['put']['wait'], $view['put']['rest']['n'] ?? null ), 'Only the must-use plugin that makes the copy.' );
		self::edited( array( $draft => self::with_script( 'Auf der Kopie geändert.' ) ) );
		self::fetched();
		$view = AB_MCP_Transfer::view();
		self::assertSame( array( 0, 0, 2 ), array( $view['entrance']['unpaired']['count'], $view['entrance']['unpaired']['put']['wait'], $view['put']['rest']['n'] ?? null ) );
		self::assertSame( array( 'page “Entwurf”' ), self::stayed()[ self::SHUT['script'] ] ?? null );
	}

	/**
	 * Prüft, with a copy connected with a code, which has no state it began
	 * from: of the pages with a script only the one saved on the copy last and
	 * the new one are named. An older copy, which sends no time of such a
	 * page, is fetched as before and nothing is said of one.
	 * Sonst: a page is named that nobody changed on the copy, or an older
	 * copy cannot be fetched.
	 */
	public function testWithoutAStateOnlyWhatIsCertainIsNamed(): void {
		$page = (int) wp_insert_post( wp_slash( self::shut( 'script', 'leistungen' ) ), true );
		$here = (int) wp_insert_post( wp_slash( self::shut( 'script', 'hier' ) ), true );
		wp_insert_post( wp_slash( self::shut( 'script', 'ruhig' ) ), true );
		self::button();
		self::copied( AB_MCP_IT_Sites::url( 'b' ) );
		self::b( array_map( static fn( string $name ): array => array( 'op' => 'delete_option', 'name' => $name ), array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK ) ) );
		self::pair();
		self::edited( array( $page => self::with_script( 'Auf der Kopie geändert.' ) ) );
		self::on_b( self::shut( 'script', 'neu' ) );
		wp_update_post( wp_slash( array( 'ID' => $here, 'post_content' => self::with_script( 'Auf der Live-Site geändert.' ) ) ) );
		self::fetched( new SyncPickupTestFetcher( array(), false ) );
		self::assertArrayNotHasKey( self::SHUT['script'], self::stayed(), 'An older copy.' );
		self::fetched( new SyncPickupTestFetcher( array(), true ) );
		self::assertSame( array( 'page “Leistungen”', 'page “neu”' ), self::stayed()[ self::SHUT['script'] ] ?? null );
	}

	/**
	 * Prüft, after the first fetching a page deleted on the copy, one put in
	 * the trash there and changed on the live site, and an image deleted
	 * there, nothing else: the card counts them, the list under «Takeover»
	 * says that they were removed there and stay, and none of them counts as
	 * changed only on the live site.
	 * Sonst: red at 85019040, «No new pages, posts or media on the copy yet.»
	 * (here only the must-use plugin that makes the copy counts).
	 */
	public function testWhatWasRemovedOnTheCopySinceItsPairIsNamed(): void {
		$page  = self::page_a( 'alt' );
		$both  = self::page_a( 'team' );
		$image = self::upload_a( 'haus.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Haus' );
		// Without an image left there nothing says that the images were read (AB_MCP_Sync_Proposal::complete()).
		self::upload_a( 'bleibt.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 200, 90, 20 ) ), array(), 'Bleibt' );
		self::a_copy();
		self::fetched();
		self::b(
			array(
				array( 'op' => 'delete_post', 'post' => $page ),
				array( 'op' => 'trash_post', 'post' => $both ),
				array( 'op' => 'delete_post', 'post' => $image ),
			)
		);
		wp_update_post( array( 'ID' => $both, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::fetched();
		self::assertStringContainsString( '4 changes ', self::of( PutLiveTest::class, 'card' ), 'With the must-use plugin that makes the copy.' );
		self::assertEqualsCanonicalizing( array( 'page “Alt”', 'page “Team”', 'image “haus”' ), self::stayed()[ self::L4 ] ?? null );
		self::assertSame( 0, AB_MCP_Transfer::view()['entrance']['unpaired']['live'] ?? null );
	}

	/**
	 * Prüft, before the first fetching a page deleted on the copy, one put in
	 * the trash there, an image, an item of a menu and a whole menu with its
	 * item deleted there: the card counts them and the list says that they
	 * were removed there and stay, the menu once, also after a second
	 * fetching and beside a changeset of the Customizer there; the state
	 * itself is used up; each page and image is the way to this very one here.
	 * A page made on the live site since is none of them. One restored on the copy, and one deleted on the
	 * live site too, are named no more.
	 * Sonst: red at 85019040, nobody says that they stay on the live site;
	 * they count as made there since.
	 */
	public function testWhatWasRemovedOnTheCopyBeforeTheFirstFetchingIsNamed(): void {
		$gone  = self::page_a( 'weg' );
		$trash = self::page_a( 'papierkorb' );
		$image = self::upload_a( 'haus.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Haus' );
		// Without an image left there nothing says that the images were read (AB_MCP_Sync_Proposal::complete()).
		self::upload_a( 'bleibt.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 200, 90, 20 ) ), array(), 'Bleibt' );
		$item  = static fn( int $menu, string $title ): int => wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => $title, 'menu-item-url' => 'https://example.org/' . strtolower( $title ), 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
		$menu  = wp_create_nav_menu( 'Haupt' );
		$one   = $item( $menu, 'Kontakt' );
		$item( $menu, 'Anfahrt' );
		$foot = wp_create_nav_menu( 'Fuss' );
		$item( $foot, 'Impressum' );
		self::a_copy();
		self::b(
			array(
				array( 'op' => 'delete_post', 'post' => $gone ),
				array( 'op' => 'trash_post', 'post' => $trash ),
				array( 'op' => 'delete_post', 'post' => $image ),
				array( 'op' => 'delete_post', 'post' => $one ),
				array( 'op' => 'delete_nav_menu', 'menu' => $foot ),
				// The Customizer opened there: its changeset is withheld from every account, and no page can be one.
				array( 'op' => 'insert_post', 'args' => array( 'post_type' => 'customize_changeset', 'post_status' => 'draft', 'post_name' => 'f2a6b3a4-1c8d-4b8a-9a3e-1d2c3b4a5f6e', 'post_content' => '{}' ) ),
			)
		);
		self::page_a( 'hier' );
		$named = array( 'page “Weg”', 'page “Papierkorb”', 'image “haus”', 'menu “Haupt”, menu item “Kontakt”', 'menu “Fuss”' );
		foreach ( array( 'the first fetching', 'the second' ) as $when ) {
			self::fetched();
			self::assertStringContainsString( '6 changes ', self::of( PutLiveTest::class, 'card' ), 'With the must-use plugin that makes the copy, ' . $when );
			self::assertEqualsCanonicalizing( $named, self::stayed()[ self::L4 ] ?? null, $when );
			self::assertSame( 1, AB_MCP_Transfer::view()['entrance']['unpaired']['live'] ?? null, 'The page made here, ' . $when );
		}
		$html = \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		foreach ( array( $gone, $trash, $image ) as $id ) {
			self::assertStringContainsString( '<a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">', $html, 'The way to this very one.' );
		}
		self::assertSame( array( 'source_id', 'dates', 'removed' ), array_keys( (array) self::row_a( AB_MCP_Sync_Start::OPTION ) ), 'Used up: only its times are asked.' );
		self::assertSame( array( self::row_a( AB_MCP_Sync_Start::OPTION )['dates'] ), self::kept_states()[0] );

		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $trash, 'post_status' => 'publish', 'post_name' => 'papierkorb' ) ) ) );
		wp_delete_post( $gone, true );
		self::fetched();
		self::assertEqualsCanonicalizing( array_slice( $named, 2 ), self::stayed()[ self::L4 ] ?? null );
	}

	/** The sentence of a change nothing more is known of. */
	private const GENERAL = 'Please make this change directly on the live site.';

	/**
	 * Prüft, on a copy without any post, as a tool that leaves them out makes
	 * it, a page put in the trash there and an image deleted there that the
	 * live site changed since: only the page is named as removed. Restored on
	 * the copy under another address, it is named no more, and nothing keeps
	 * it for a later fetching. Another theme there takes a widget area away,
	 * and a widget is replaced in another one: neither is called removed, nor
	 * is the person told to remove anything on the live site.
	 * Sonst: red at e4ee57be, she removes on the live site what nobody
	 * removed on the copy: every post, another image, a page that is there,
	 * her footer.
	 */
	public function testNothingNobodyRemovedOnTheCopyIsNamedAsRemoved(): void {
		$team  = self::page_a( 'team' );
		$image = self::upload_a( 'haus.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Haus' );
		self::upload_a( 'bleibt.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 200, 90, 20 ) ), array(), 'Bleibt' );
		self::assertIsInt( wp_insert_post( wp_slash( self::args( 'post', 'beitrag', 'Wie am Anfang.' ) ), true ) );
		update_option( 'widget_block', array( 2 => array( 'content' => 'Montag' ), 3 => array( 'content' => 'Dienstag' ), 4 => array( 'content' => 'Mittwoch' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array( 'block-3' ), 'sidebar-1' => array( 'block-2' ), 'sidebar-2' => array( 'block-4' ), 'array_version' => 3 ) );
		self::a_copy();
		$steps = array( array( 'op' => 'trash_post', 'post' => $team ), array( 'op' => 'delete_post', 'post' => $image ) );
		foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $post ) {
			$steps[] = array( 'op' => 'delete_post', 'post' => $post );
		}
		self::b( $steps );
		wp_update_post( array( 'ID' => $image, 'post_title' => 'Kampagne' ) );
		self::fetched();
		self::assertSame( array( 'page “Team”' ), self::stayed()[ self::L4 ] ?? null );
		self::assertSame( array( "post|$team" ), array_keys( AB_MCP_Sync_Start::removed_on( AB_MCP_Sync_Anchor::active()['source_id'] ) ) );

		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $team, 'post_status' => 'publish', 'post_name' => 'unser-team' ) ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array( 'block-2', 'block-4' ), 'sidebar-1' => array( 'block-3' ), 'array_version' => 3 ) ),
			)
		);
		self::fetched();
		$said = self::stayed();
		self::assertArrayNotHasKey( self::L4, $said );
		self::assertSame( array( 'widgets in “sidebar-1”', 'widgets in “sidebar-2”' ), array_values( array_intersect( $said[ self::GENERAL ] ?? array(), array( 'widgets in “sidebar-1”', 'widgets in “sidebar-2”' ) ) ), (string) wp_json_encode( $said ) );
		self::assertStringNotContainsString( 'Remove the same', implode( ' ', array_keys( $said ) ) );
		self::assertSame( array(), AB_MCP_Sync_Start::removed_on( AB_MCP_Sync_Anchor::active()['source_id'] ) );
	}

	/**
	 * Prüft, an image deleted on the live site that a page changed on the
	 * copy still uses: its row says so with the name of the image, and what
	 * to do there, and after a click that put another page live the list of
	 * what stayed says it too; the image taken out on the copy, the page
	 * goes live with the next click. One changed on the live site as well is
	 * counted among what stays, its row says this reason, and the list not
	 * once more; never is it among what the click replaces.
	 * Sonst: red at 85019040, «Take over … above first», and nothing above
	 * takes the image over; red at e4ee57be, the question says that the
	 * version of the copy replaces the other one.
	 */
	public function testAPageThatUsesAnImageDeletedOnTheLiveSiteSaysWhatToDo(): void {
		$image = self::upload_a( 'haus.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Haus' );
		$block = '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="' . wp_get_attachment_url( $image ) . '" alt="" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->';
		$page  = self::page_a( 'angebot', $block );
		$both  = self::page_a( 'beide', $block );
		self::a_copy();
		$there = str_replace( AB_MCP_IT_Sites::url( 'a' ), self::COPY, $block );
		self::edited( array( $page => $there . '<p>Neu.</p>', $both => $there . '<p>Dort neu.</p>' ) );
		wp_update_post( array( 'ID' => $both, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::on_b( self::args( 'page', 'neu', 'Neu auf der Kopie.' ) );
		self::assertInstanceOf( \WP_Post::class, wp_delete_attachment( $image, true ) );
		self::fetched();
		$says = 'Deleted on the live site but still used on the copy: image “haus.jpg”. On the copy, replace it or take it out, then click Put this state live again.';
		$text = self::of( PutLiveTest::class, 'text', \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
		self::assertStringContainsString( $says, $text );
		self::assertStringNotContainsString( 'above first', $text );
		// Changed on both sites as well: the click cannot replace it, so the question neither counts nor names it among what it replaces.
		$click = self::asked();
		self::assertSame( array( 1, 0, array() ), array( $click['asks'] ?? null, $click['count']['m'] ?? null, $click['lines']['both']['words'] ?? null ), self::$answer );
		// Both stay, and each says why in one place: the one changed on both sites in its row under «Different on the copy and on the live site».
		$said = static fn(): array => array( self::stayed()[ $says ] ?? null, count( self::in_rows()[ $says ] ?? array() ) );
		self::assertSame( array( array( 'page “Angebot”' ), 1 ), $said(), 'At the question.' );
		self::assertSame( 1, preg_match( '/(\d+) changes will not go live\./', self::of( PutLiveTest::class, 'card' ), $n ) );
		self::assertSame( (int) $n[1], self::named(), 'The number of the question is what the list and the rows name.' );
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( array( array( 'page “Angebot”' ), 1 ), $said(), 'After the click.' );
		self::assertSame( 1, preg_match( '/(\d+) changes are still only on the copy/', self::of( PutLiveTest::class, 'card' ), $n ) );
		self::assertSame( (int) $n[1], self::named(), 'And that of the card.' );
		self::assertSame( 'Auf der Live-Site geändert.', self::text_a( $both ) );

		self::edited( array( $page => '<p>Neu.</p>' ) );
		self::first_click();
		self::assertSame( '<p>Neu.</p>', self::text_a( $page ) );
	}

	/**
	 * Prüft, two new pages that link to each other: after a click that put
	 * another page live, the list says at one of them the way out, by the
	 * name of the other, and at the other that it waits for that one. The
	 * link taken out on the copy, the next click brings both; put back in,
	 * the one after it brings the link, to the page of the live site.
	 * Sonst: red at 4e92adb4, each says to take over the other one first.
	 */
	public function testTwoNewPagesThatLinkToEachOtherSayTheWayOut(): void {
		self::page_a( 'andere-nummern' );
		self::a_copy();
		self::page_a( 'nur-live' );
		$one  = self::on_b( self::args( 'page', 'eins', 'Neu.' ) );
		$two  = self::on_b( self::args( 'page', 'zwei', 'Neu.' ) );
		$link = static fn( string $to, int $id, string $site = self::COPY ): string => '<!-- wp:paragraph --><p><a href="' . $site . '/?page_id=' . $id . '">' . $to . '</a></p><!-- /wp:paragraph -->';
		self::edited( array( $one => $link( 'Zwei', $two ), $two => $link( 'Eins', $one ) ) );
		self::on_b( self::args( 'page', 'neu', 'Neu auf der Kopie.' ) );
		self::first_click();
		self::assertSame( array( 'neu' ), array_values( array_intersect( array_keys( self::public_a() ), array( 'neu', 'eins', 'zwei' ) ) ) );
		$said = array_filter( self::stayed(), static fn( array $names ): bool => array() !== array_intersect( $names, array( 'page “eins”', 'page “zwei”' ) ) );
		self::assertSame(
			array(
				'This page and “zwei” are both new and point to each other, so neither can go live first. On the copy, take every link to “zwei” out of this page, then click Put this state live. After that, put the links back in and click once more.' => array( 'page “eins”' ),
				'This page waits for “eins”. What to do is written there.' => array( 'page “zwei”' ),
			),
			$said
		);

		self::edited( array( $one => 'Neu.' ) );
		self::first_click();
		$live = static fn( string $name ): int => (int) ( get_page_by_path( $name )->ID ?? 0 );
		self::assertSame( array( 'Neu.', $link( 'Eins', $live( 'eins' ), AB_MCP_IT_Sites::url( 'a' ) ) ), array( self::public_a()['eins'] ?? null, self::public_a()['zwei'] ?? null ) );
		self::edited( array( $one => $link( 'Zwei', $two ) ) );
		self::first_click();
		self::assertSame( $link( 'Zwei', $live( 'zwei' ), AB_MCP_IT_Sites::url( 'a' ) ), self::public_a()['eins'] );
		self::assertNotSame( $two, $live( 'zwei' ), 'The case: another number on the live site.' );
	}

	/**
	 * Prüft, a new page, a page changed on both sites and one changed only on
	 * the copy: the question names the first as new and the second as
	 * replaced, never the third, and keeps the names: a title changed on the
	 * live site while it stands changes no word of it. Its «Yes» holds for
	 * these pages alone.
	 * Sonst: red at 4084c871, it says only how many.
	 */
	public function testTheQuestionNamesWhatIsNewAndWhatItReplaces(): void {
		$both = self::page_a( 'team' );
		$only = self::page_a( 'preise' );
		self::a_copy();
		self::on_b( self::args( 'page', 'ferien', 'Neu auf der Kopie.' ) );
		self::edited( array( $both => 'Auf der Kopie geändert.', $only => 'Auf der Kopie geändert.' ) );
		wp_update_post( array( 'ID' => $both, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::fetched();
		$click = self::asked();
		$text  = self::of( PutLiveTest::class, 'card' );
		$lines = 'New on your live site: page “Ferien”. Also changed on the live site: page “Team”. The version from the copy replaces them there.';
		self::assertStringContainsString( '3 changes from the copy become visible to your visitors. ' . $lines, $text );
		wp_update_post( array( 'ID' => $both, 'post_title' => 'Anderer Titel' ) );
		self::assertStringContainsString( $lines, self::of( PutLiveTest::class, 'card' ) );
		$print = $click['print'];
		self::assertStringContainsString( 'Nothing was put live.', (string) AB_MCP_Put_Live::step( 'go', (string) $print, true, new PutLiveCopyFetcher() ), 'The live page changed since the question.' );
		self::assertArrayNotHasKey( 'ferien', self::public_a() );
	}

	/**
	 * Prüft, a new page under a page that is in the trash on the live site
	 * while the question stands: the question does not name it, and it does
	 * not go live in this click, though its parent is back on the live site
	 * by the second round; the next question names it, and then it does. A
	 * new menu item to that parent waits for it as well: the question does
	 * not say that it would go with AlphaBridge Pro.
	 * Sonst: red at e4ee57be, the page goes live and nobody named it.
	 */
	public function testANewPageTheQuestionDidNotNameWaitsForTheNextClick(): void {
		$over = self::page_a( 'angebote' );
		$menu = wp_create_nav_menu( 'Haupt' );
		wp_update_nav_menu_item( $menu, 0, array( 'menu-item-title' => 'Kontakt', 'menu-item-url' => 'https://example.org/kontakt', 'menu-item-status' => 'publish', 'menu-item-type' => 'custom' ) );
		self::a_copy();
		self::fetched();
		self::on_b( self::args( 'page', 'preise', 'Neu auf der Kopie.', array( 'post_parent' => $over ) ) );
		self::on_b( self::args( 'page', 'ferien', 'Neu auf der Kopie.' ) );
		self::b( array( array( 'op' => 'nav_menu_item', 'menu' => $menu, 'item' => 0, 'args' => array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $over, 'menu-item-status' => 'publish' ) ) ) );
		wp_trash_post( $over );
		self::fetched();
		$click = self::asked();
		self::assertSame( array( 'page “Ferien”' ), $click['lines']['new']['words'] ?? null, self::$answer );
		self::assertSame( 0, $click['more'], 'Nor the must-use plugin that makes the copy.' );
		wp_untrash_post( $over );
		wp_publish_post( $over );
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( array( 'angebote', 'ferien' ), array_values( array_intersect( array_keys( self::public_a() ), array( 'angebote', 'ferien', 'preise' ) ) ) );
		$view = AB_MCP_Transfer::view( array( 'pieces_after' => 999 ) );
		self::assertSame( array( array(), array( true ) ), array( $view['entrance']['pieces'], array_column( array_filter( $view['put']['stays'], static fn( array $one ): bool => 'Preise' === $one['name'] ), 'next' ) ) );
		self::assertStringNotContainsStringIgnoringCase( 'preise', \AB_MCP_Transfer_View::html( $view ), 'Its row stands on another page of the list, with its button.' );

		$click = self::asked();
		self::assertSame( array( 'page “Preise”' ), $click['lines']['new']['words'] ?? null, self::$answer );
		self::yes();
		self::assertArrayHasKey( 'preise', self::public_a() );
	}

	/**
	 * Prüft, a page of both sites changed on the copy, whose parent is in the
	 * trash on the live site: where nothing else is there, no question, and
	 * the answer and the list name it with its reason; beside another change
	 * the question counts it among what will not go live, not among what
	 * becomes visible. The parent back while the click goes on, the page stays
	 * all the same, as the question said, the card counts it, and the next
	 * click takes it.
	 * Sonst: red at ea88e06b, «1 change from the copy becomes visible», the
	 * click brings nothing, and the list does not name it; or it goes live
	 * though the person read that it does not.
	 */
	public function testAPageTheQuestionSaysStaysDoesNotGoWithThisClick(): void {
		$over  = self::page_a( 'angebote' );
		$page  = (int) wp_insert_post( wp_slash( array( 'post_parent' => $over ) + self::args( 'page', 'preise', 'Wie am Anfang.' ) ) );
		$else  = self::page_a( 'kontakt' );
		self::a_copy();
		self::fetched();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		wp_trash_post( $over );
		self::fetched();
		$named = static fn(): array => array_keys( array_filter( self::stayed(), static fn( array $names ): bool => in_array( 'page “Preise”', $names, true ) ) );
		self::assertNull( self::asked()['phase'] ?? null, 'Nothing to ask.' );
		self::assertStringStartsWith( 'Nothing changed for your visitors. 2 changes are still only on the copy: page “Preise”, must-use plugin “ab-it-copy.php”.', self::$answer, 'With the must-use plugin that makes the copy.' );
		$why = $named();
		self::assertCount( 1, $why );
		self::assertSame( \AB_MCP_Transfer_Held::text(), $why[0], 'The sentence of its row.' );

		self::edited( array( $else => 'Auf der Kopie geändert.' ) );
		$click = self::asked();
		$text  = self::of( PutLiveTest::class, 'card' );
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		self::assertStringContainsString( '2 changes will not go live.', $text );
		self::assertSame( $why, $named(), 'At the question.' );
		self::assertIsString( AB_MCP_Put_Live::step( 'go', (string) $click['print'], true, new PutLiveCopyFetcher() ) );
		wp_untrash_post( $over );
		wp_publish_post( $over );
		self::fetched();
		for ( $i = 0; $i < 60 && 'take' === ( self::click()['phase'] ?? null ); $i++ ) {
			$said = AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() );
		}
		self::assertSame( self::LIVE, $said ?? null );
		self::assertSame( array( 'Wie am Anfang.', 'Auf der Kopie geändert.' ), array( self::text_a( $page ), self::text_a( $else ) ) );
		self::assertStringContainsString( '2 changes are still only on the copy: page “Preise”, must-use plugin “ab-it-copy.php”.', self::of( PutLiveTest::class, 'card' ) );

		self::assertSame( 1, self::asked()['asks'] ?? null );
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
	}

	/**
	 * Prüft, with a writer of categories, as AlphaBridge Pro has one: a new
	 * post with a new category are two changes, on the card before the click
	 * and in the question, which names the category by its name.
	 * Sonst: red at ea88e06b, 2 on the card and 1 in the question, which says
	 * category “kurse-2027”.
	 */
	public function testWhatGoesWithAPieceIsCountedAndNamedLikeIt(): void {
		$writers = new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' );
		$was     = $writers->getValue();
		self::a_copy();
		self::b( array( array( 'op' => 'insert_term', 'name' => 'Kurse', 'taxonomy' => 'category', 'args' => array( 'slug' => 'kurse-2027' ), 'as' => 'term' ), array( 'op' => 'insert_post', 'args' => self::args( 'post', 'start', 'Neu auf der Kopie.', array( 'post_category' => array( '$term' ) ) ) ) ) );
		try {
			self::assertTrue( \AB_MCP_Sync_Writers::register( 'term', \AB_MCP_Sync_Writers::WHOLE, SyncPickupContentsTestTermWriter::class ) );
			self::fetched();
			self::assertSame( 3, AB_MCP_Transfer::view()['put']['n'], 'With the must-use plugin that makes the copy.' );
			self::asked();
			$text = self::of( PutLiveTest::class, 'card' );
			self::assertStringContainsString( '2 changes from the copy become visible to your visitors. New on your live site: post “Start”, category “Kurse”.', $text );
			self::assertStringContainsString( '1 change will not go live.', $text );
		} finally {
			$writers->setValue( null, $was );
		}
	}

	/** Settings of the copy, as its settings screens keep them. */
	private static function set_on_the_copy( array $options ): void {
		$steps = array();
		foreach ( $options as $name => $value ) {
			$steps[] = array( 'op' => 'update_option', 'name' => $name, 'value' => $value );
		}
		self::b( $steps );
	}

	/**
	 * Prüft, the tables of this plugin are none a plugin of the site brought:
	 * each site keeps its own (the restore points, the takeover).
	 * Sonst: red at dcfc8c83, two changes more on every copy.
	 */
	public function testTheTablesOfThisPluginAreNoChangeOfACopy(): void {
		global $wpdb;
		$made = array( 'ab_mcp_it_eigen', 'it_laden' );
		foreach ( $made as $table ) {
			$wpdb->query( "CREATE TABLE IF NOT EXISTS `{$wpdb->prefix}$table` ( id int )" ); // phpcs:ignore WordPress.DB
		}
		try {
			self::assertSame( array( 'it_laden' ), \AB_MCP_Sync_Env::tables() );
		} finally {
			foreach ( $made as $table ) {
				$wpdb->query( "DROP TABLE `{$wpdb->prefix}$table`" ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/** The copy asks for a login on every route of its REST API, as WP Staging 4.25 does on a copy it made (Frontend.php, restAuthenticationErrorForStagingLogin()). */
	private static function behind_a_login(): void {
		$code = <<<'PHP'
add_filter(
	'rest_authentication_errors',
	static function ( $result ) {
		$route = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );
		if ( is_wp_error( $result ) || is_user_logged_in() || apply_filters( 'wpstg.frontend.allowRestRequestWithoutLogin', 0 === stripos( trailingslashit( $route ), '/wpstg/v1/' ), $route ) ) {
			return $result;
		}
		return new WP_Error( 'rest_not_logged_in', 'Log in to use the REST API of this staging site.', array( 'status' => 401 ) );
	},
	PHP_INT_MAX
);
PHP;
		self::assertNotFalse( file_put_contents( self::mu(), $code . "\n", FILE_APPEND ) );
	}

	/** What the copy answers without a login and without a signature: status and code. */
	private static function answered( string $route, string $method = 'GET' ): array {
		$said = wp_remote_request(
			add_query_arg( 'rest_route', $route, AB_MCP_IT_Sites::url( 'b' ) . '/' ),
			array(
				'method'             => $method,
				'reject_unsafe_urls' => false,
				'headers'            => array( 'Content-Type' => 'application/json' ),
				'body'               => 'POST' === $method ? '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' : null,
			)
		);
		self::assertIsArray( $said, is_wp_error( $said ) ? $said->get_error_message() : '' );
		return array( (int) wp_remote_retrieve_response_code( $said ), json_decode( (string) wp_remote_retrieve_body( $said ), true )['code'] ?? null );
	}

	/**
	 * Prüft, a copy that asks for a login on its REST API, as WP Staging
	 * does: the state of the copy is fetched and the click puts it live.
	 * Without a signature the two routes of the fetching answer as before,
	 * with no contents; the endpoint of the AI asks for its key itself; every
	 * other route, ours too, still asks for the login.
	 * Sonst: red at its commit before, the fetching stops (401), so nobody
	 * who copies with WP Staging can put anything live; or something of the
	 * copy is readable without a login.
	 */
	public function testACopyThatAsksForALoginLetsOnlyTheFetchingAndTheAiThrough(): void {
		$page = self::page_a( 'angebot' );
		self::a_copy();
		self::behind_a_login();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );

		self::assertSame( array( 404, 'rest_no_route' ), self::answered( '/alphabridge/v1/staging-order' ) );
		self::assertSame( array( 404, 'rest_no_route' ), self::answered( '/alphabridge/v1/staging-package' ) );
		self::assertSame( array( 401, 'ab_mcp_unauthorized' ), self::answered( '/alphabridge/v1/mcp', 'POST' ), 'Our own refusal, without the key.' );
		foreach ( array( '/', '/alphabridge/v1', '/alphabridge/v1/staging-key', '/alphabridge/v1/staging-pair', '/alphabridge/v1/mcp/abc' ) as $route ) {
			self::assertSame( array( 401, 'rest_not_logged_in' ), self::answered( $route ), $route );
		}
		foreach ( array( '/wp/v2/pages', '/wp/v2/pages/' . $page ) as $route ) {
			self::assertSame( array( 401, 'ab_mcp_preview_protected' ), self::answered( $route ), $route . ': the copy is private, so its own lock answers first.' );
		}

		self::assertSame( self::LIVE, self::first_click() );
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $page ) );
	}

	/**
	 * Prüft, a fetching cut off after the pairs of the state were written and
	 * before it noted that: it writes them no second time, counts them as
	 * its own by the bases they were to get (a page changed on both sites
	 * among them), and the state stays until the stage is through, then it is
	 * gone.
	 * Sonst: pairs twice, or a report made without them, and the page
	 * changed on the copy does not go live.
	 */
	public function testAFetchingCutOffAfterThePairsOfTheStateMakesNothingTwice(): void {
		$page = self::page_a( 'team' );
		self::a_copy();
		self::edited( array( $page => 'Auf der Kopie geändert.' ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		$source  = AB_MCP_Sync_Anchor::active()['source_id'];
		$was     = AB_MCP_Sync_Start::of( $source )[ "post\0" . $page ]['hash'];
		$fetcher = new PutLiveCopyFetcher();
		self::of( SyncPickupPairsTest::class, 'step_by_step' );
		self::of( SyncPickupPairsTest::class, 'until_stage', $fetcher, 'pairs' );
		$before = get_option( AB_MCP_Sync_Pickup::OPTION );
		self::assertIsString( AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		$pairs = self::of( SyncPickupPairsTest::class, 'all_pairs' );
		$made  = get_option( AB_MCP_Sync_Pickup::OPTION )['made'];
		$pair  = self::pair_of( 'post', $page );
		self::assertSame( array( $was, $was, 'active' ), array( $pair['base_live'], $pair['base_staging'], $pair['state'] ) );
		self::assertSame( count( $pairs ), $made );

		$before['paired']['begun'] = true;
		update_option( AB_MCP_Sync_Pickup::OPTION, $before, false );
		self::assertNotSame( '', AB_MCP_Sync_Start::group( $source ), 'It stays until the stage is through.' );
		self::assertIsString( AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		self::assertSame( $pairs, self::of( SyncPickupPairsTest::class, 'all_pairs' ), 'No pair twice.' );
		self::assertSame( $made, get_option( AB_MCP_Sync_Pickup::OPTION )['made'], 'Each counts once.' );
		AB_MCP_Sync_Pickup::$clock = null;
		self::of( SyncPickupPairsTest::class, 'until_done', $fetcher, AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		self::assertSame( '', AB_MCP_Sync_Start::group( $source ) );
		self::assertSame( array( self::row_a( AB_MCP_Sync_Start::OPTION )['dates'] ?? null ), self::kept_states()[0], 'Used up: only its times are asked.' );
		self::assertSame( 1, self::asked()['count']['m'] ?? null );
	}

	/**
	 * Prüft, where the row that names the state of the copy does not read, or
	 * its files do not, as the first fetching comes to the pairs: it stops
	 * with a sentence and tries again; read then, a page deleted on the live
	 * site does not come back.
	 * Sonst: one failed reading passes for a copy without a state, and the
	 * click publishes what the live site deleted.
	 */
	#[TestWith( array( 'row' ) )]
	#[TestWith( array( 'files' ) )]
	public function testAStateThatDoesNotReadStopsTheFetchingAndIsReadAgain( string $what ): void {
		global $wpdb;
		$page = self::page_a( 'weg' );
		self::a_copy();
		wp_delete_post( $page, true );
		$fetcher = new PutLiveCopyFetcher();
		self::of( SyncPickupPairsTest::class, 'step_by_step' );
		self::of( SyncPickupPairsTest::class, 'until_stage', $fetcher, 'files' === $what ? 'pairs' : 'report' );
		$fails = static fn( $sql ) => preg_match( "/option_name = '" . AB_MCP_Sync_Start::OPTION . "'/", (string) $sql ) ? "SELECT no_such_column FROM {$wpdb->options} WHERE 0 = 1" : $sql;
		$head  = '';
		if ( 'files' === $what ) {
			$gid    = self::kept_states()[0][0];
			$folder = self::of( AB_MCP_Protected_Store::class, 'root' ) . '/base/' . self::of( AB_MCP_Protected_Store::class, 'group_name', 'base', $gid, self::of( AB_MCP_Protected_Store::class, 'install_id' ) );
			$head   = $folder . '/' . implode( '', preg_grep( '/^h/', array_keys( AB_MCP_Protected_Store::files( 'base', $gid ) ) ) );
			self::assertTrue( rename( $head, dirname( $folder, 2 ) . '/ab-it-aside' ) );
		} else {
			add_filter( 'query', $fails );
		}
		try {
			for ( $i = 0, $said = ''; $i < 20 && is_string( $said ) && 'done' !== AB_MCP_Sync_Pickup::state()['stage']; $i++ ) {
				$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
			}
		} finally {
			remove_filter( 'query', $fails );
			self::assertTrue( '' === $head || rename( dirname( $head, 3 ) . '/ab-it-aside', $head ) );
		}
		self::assertInstanceOf( \WP_Error::class, $said );
		self::assertNotSame( '', $said->get_error_message() );
		AB_MCP_Sync_Pickup::$clock = null;
		self::of( SyncPickupPairsTest::class, 'until_done', $fetcher, AB_MCP_Sync_Pickup::go_on( $fetcher ) );
		self::asked();
		self::yes();
		self::assertArrayNotHasKey( 'weg', self::public_a() );
	}

	/* ------------------------------------ the noting beside what is newer */

	/** The row of the noting of the admin as a request that ended before leave() left it: whole, its state $gid, begun $ago seconds ago. */
	private static function row_left( string $gid, int $ago = 60 ): void {
		update_option(
			AB_MCP_Sync_Start::OPTION_TAKING,
			array(
				'gid'     => str_repeat( 'a', 32 ),
				'user_id' => get_current_user_id(),
				'origin'  => bin2hex( AB_MCP_Sync_Copy::own() ),
				'at'      => time() - $ago,
				'objects' => 40,
				'parts'   => 3,
				'base'    => $gid,
				'from'    => 3,
				'tries'   => 1,
				'code'    => '',
			),
			false
		);
	}

	/** The noting begun with the click, its first request over before the end: the page goes on by itself. */
	private static function begun( int $limit = 20 ): void {
		\AB_MCP_Sync_Proposal::$limit = $limit;
		$t = 0;
		AB_MCP_Sync_Start::$clock = static function () use ( &$t ): int {
			return $t += 15;
		};
		self::step();
		self::assertSame( 'taking', AB_MCP_Sync_Copy::state()['state'] );
	}

	/**
	 * Prüft, the report of a copy writes one row for the state it began from
	 * and does nothing in the protected store: the state of the copy before
	 * is still there after it, and goes with the next click.
	 * Sonst: where the store checks itself for longer than the copy waits
	 * for its answer, the live site confirmed a key the copy threw away.
	 */
	public function testTheReportOfACopyDoesNoWorkInTheProtectedStore(): void {
		self::a_copy();
		$old = self::kept_states()[0];
		self::button();
		$new = self::prepared()[2];
		AB_MCP_Sync_Start::bind( $new, str_repeat( 'b', 32 ) );
		$kept = self::kept_states()[0];
		sort( $kept );
		$both = array( $old[0], $new );
		sort( $both );
		self::assertSame( $both, $kept );
		self::button();
		self::assertNotContains( $old[0], self::kept_states()[0] );
		self::assertContains( $new, self::kept_states()[0], 'That of the copy that stands stays.' );
	}

	/**
	 * Prüft, a site so large that the index of its objects alone takes more
	 * requests than one place may stop (no object is read in them, each kept
	 * a part): the noting goes on to its end, with its state.
	 * Sonst: after four requests that went well it counts as stuck, and the
	 * copy is prepared without the state.
	 */
	public function testEveryPartKeptIsProgress(): void {
		self::begun( 8 );
		for ( $steps = 1; $steps < 60 && 'taking' === AB_MCP_Sync_Copy::state()['state']; $steps++ ) {
			// As while the index is built: no object yet.
			update_option( AB_MCP_Sync_Start::OPTION_TAKING, array( 'objects' => 0 ) + self::row_a( AB_MCP_Sync_Start::OPTION_TAKING ), false );
			self::step( array( 'step' => 'go_on' ) );
		}
		self::assertGreaterThan( AB_MCP_Sync_Start::TRIES + 1, $steps );
		self::assertNotSame( '', self::prepared()[2] );
	}

	/**
	 * Prüft, where the row that names the state of the copy does not read as
	 * the next click tidies up: no state is removed.
	 * Sonst: one failed reading takes the state of the copy that stands.
	 */
	public function testWhereItIsNotReadWhichStateIsNeededNoneIsRemoved(): void {
		global $wpdb;
		self::a_copy();
		$fails = static fn( $sql ) => preg_match( "/option_name = '" . AB_MCP_Sync_Start::OPTION . "'/", (string) $sql ) ? "SELECT no_such_column FROM {$wpdb->options} WHERE 0 = 1" : $sql;
		$old   = self::kept_states()[0];
		add_filter( 'query', $fails );
		try {
			AB_MCP_Sync_Start::clean();
		} finally {
			remove_filter( 'query', $fails );
		}
		self::assertSame( $old, self::kept_states()[0] );
	}

	/**
	 * Prüft, a row of the noting left behind by a request that ended before
	 * it removed it: it says nothing beside what is newer. With the secret
	 * that holds its state the page says «Ready»; once the copy reported,
	 * that it is connected; and an old «Go on» makes no second secret.
	 * Sonst: two copies report with one state, or the page offers only a «Go
	 * on» that is refused, for a day.
	 */
	public function testARowOfTheNotingSaysNothingBesideWhatIsNewer(): void {
		self::button();
		$made = self::prepared();
		self::row_left( $made[2] );
		self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
		self::copied();
		self::first_visit();
		self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'] );
		self::assertStringContainsString( 'name="copy_consent"', self::place() );
		self::step( array( 'step' => 'go_on' ) );
		self::assertFalse( self::prepared()[1], 'No second secret for the state.' );
		self::assertSame( 'connected', AB_MCP_Sync_Copy::state()['state'] );
	}

	/**
	 * Prüft, a noting under way as another person agrees with her own click,
	 * and as a person connects a copy with its code or changes the pair: it
	 * is over, and the page of the first person shows the button.
	 * Sonst: she sees only a «Go on» that is refused; or her noting goes on
	 * by itself and its copy replaces the one a person just connected.
	 */
	#[TestWith( array( 'agreement' ) )]
	#[TestWith( array( 'code' ) )]
	public function testANotingEndsWithADecisionMadeSince( string $by ): void {
		self::begun();
		if ( 'code' === $by ) {
			self::pair();
			self::assertNull( self::row_a( AB_MCP_Sync_Start::OPTION_TAKING ) );
		} else {
			$other = self::factory_admin();
			self::assertIsArray( \AB_MCP_Site_Mode::record_copy_consent( $other ) );
		}
		self::assertSame( 'none', AB_MCP_Sync_Copy::state()['state'] );
		self::assertStringContainsString( 'name="copy_consent"', self::place() );
	}

	/** Another administrator of A: the id. */
	private static function factory_admin(): int {
		$id = wp_insert_user( array( 'user_login' => 'bea', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
		self::assertIsInt( $id );
		return $id;
	}

	/* ------------------------------------------ the own address of a site */

	/**
	 * Prüft, a site reached over https whose rows say http:// (its server
	 * alone was moved), and one whose rows say https://, with a copy whose
	 * plugin replaces the address whatever its scheme, encoded too or not
	 * ($encoded): a page with an image of its own and one with a share link, both changed on
	 * the copy, go live, with the address of the live site in the image and
	 * in the share link; a page nobody changed, with an image, the number of
	 * a page, share links and a login link of its own, is the same on both
	 * sites and is not written. Nothing is named but the must-use plugin
	 * that makes the copy; the next fetching finds nothing left, and «Undo»
	 * brings the live pages back.
	 * Sonst: red at bb9a5190, with http:// the page with the image stays on
	 * the copy, and with both the share link leads the visitors to the copy.
	 * Red at c80cf12f where the plugin leaves the encoded ones: the page
	 * nobody changed passes for changed.
	 * Red at 69e1e582, a link typed on the copy with the address of the live
	 * site as it is: the click stops at that page.
	 */
	#[TestWith( array( 'http' ) )]
	#[TestWith( array( 'https' ) )]
	#[TestWith( array( 'http', false ) )]
	public function testPagesThatNameTheirOwnSiteGoLiveWhateverSchemeItsRowsSay( string $rows, bool $encoded = true ): void {
		global $wpdb;
		$live   = substr( AB_MCP_IT_Sites::url( 'a' ), 5 );
		$copy   = substr( self::COPY, 6 );
		$moved  = array( $live => $copy ) + ( $encoded ? array( rawurlencode( $live ) => rawurlencode( $copy ) ) : array() );
		$share  = static fn( string $scheme ): string => 'https://teilen.example/sharer.php?u=' . rawurlencode( "$scheme:$live/kontakt/" );
		$image  = self::upload_a( 'raum.jpg', 'image/jpeg', self::jpeg( 60, 40, array( 20, 90, 200 ) ), array(), 'Raum', '2026/12' );
		$figure = '<!-- wp:image {"id":' . $image . '} -->' . "\n" . '<figure class="wp-block-image"><img src="https:' . $live . '/wp-content/uploads/2026/12/raum.jpg" alt="Raum" class="wp-image-' . $image . '"/></figure>' . "\n" . '<!-- /wp:image -->';
		$text   = static fn( string $html ): string => "\n\n<!-- wp:paragraph -->\n<p>$html</p>\n<!-- /wp:paragraph -->";
		$with   = array(
			'raum'   => static fn( string $word ): string => $figure . $text( $word ),
			'teilen' => static fn( string $word ): string => $text( $word . ' <a href="' . $share( 'http' ) . '">Teilen</a>' ),
		);
		$page   = array_map( static fn( string $name ): int => self::page_a( $name, $with[ $name ]( 'Alt.' ) ), array_combine( array_keys( $with ), array_keys( $with ) ) );
		$still  = self::page_a( 'kontakt', $figure . $text( '<a href="https:' . $live . '/?page_id=' . $page['raum'] . '">Raum</a> <a href="' . $share( 'http' ) . '">Teilen</a> <a href="' . $share( 'https' ) . '">Teilen</a> <a href="http:' . $live . '/wp-login.php?redirect_to=' . rawurlencode( "http:$live/kontakt/" ) . '">Anmelden</a>' ) );
		$ids    = array( $page['raum'], $page['teilen'], $still );
		$was    = array_map( array( self::class, 'stored' ), $ids );

		self::of( SyncCopyTest::class, 'live_over_https' );
		try {
			$end = self::of( SyncCopyTest::class, 'clicked', array( '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) );
			self::assertSame( 'redirect', $end[0], (string) $end[1] );
			for ( $i = 0; $i < 20 && 'taking' === AB_MCP_Sync_Copy::state()['state']; $i++ ) {
				self::of( SyncCopyTest::class, 'clicked', array( 'step' => 'go_on', '_wpnonce' => wp_create_nonce( 'ab_mcp_staging_copy' ) ) );
			}
			self::assertSame( 'waiting', AB_MCP_Sync_Copy::state()['state'] );
			self::copied();
			foreach ( $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts}" ) as $post ) { // phpcs:ignore WordPress.DB
				$wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'posts', array( 'post_content' => strtr( $post->post_content, $moved ) ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB
			}
			self::assertSame( 'ok', self::reports()['word'] );
			// Only now: the button takes no http:// row beside a port, which the sites of the tests have (AB_MCP_Sync_Copy::own()).
			self::of( SyncCopyTest::class, 'rows_say', "$rows:$live" );
			self::assertSame( array( "$rows:$live", "https:$live" ), array( \AB_MCP_Sync_Canon::own_addresses()[0], home_url() ) );

			self::fetched();
			self::assertSame( array_fill_keys( $ids, 'equal' ), self::said_of( $ids ), 'Nobody changed a page.' );
			// On the copy the person types a link that names the live site as it is.
			$typed = static fn( string $html ): string => str_replace( '[typed]', '<a href="https://teilen.example/sharer.php?u=https:' . $live . '/kontakt/">Weitersagen</a>', $html );
			self::edited( array( $page['raum'] => strtr( $with['raum']( 'Neu.' ), $moved ), $page['teilen'] => $typed( strtr( $with['teilen']( 'Neu. [typed]' ), $moved ) ) ) );
			self::fetched();
			self::assertSame( array( $page['raum'] => 'changed_on_staging', $page['teilen'] => 'changed_on_staging', $still => 'equal' ), self::said_of( $ids ) );
			$click = self::asked();
			self::assertSame( array( 2, 0, 1 ), array( $click['count']['n'] ?? null, $click['count']['m'] ?? null, $click['stay'] ?? null ), self::$answer );
			self::assertSame( 1, self::named(), 'The must-use plugin that makes the copy.' );
			self::assertStringStartsWith( self::LIVE, self::yes(), 'The sites of the tests have no TLS, so its check does not reach the page.' );
			self::assertSame( array( $with['raum']( 'Neu.' ), $typed( $with['teilen']( 'Neu. [typed]' ) ) ), array( self::text_a( $page['raum'] ), self::text_a( $page['teilen'] ) ) );
			self::assertSame( $was[2], self::stored( $still ), 'The other page is not touched.' );
			self::fetched();
			self::assertSame( array_fill_keys( $ids, 'equal' ), self::said_of( $ids ), 'Nothing is left of it.' );
			self::undone();
			self::assertSame( $was, array_map( array( self::class, 'stored' ), $ids ), '«Undo» brings it back byte for byte.' );
		} finally {
			unset( $_SERVER['HTTPS'] );
		}
	}

	/* ------------------------------------------ the mail addresses of a copy */

	/** The mail address of the live site in the cases below, and what a copy plugin makes of it. */
	private const MAIL = array( 'live' => 'info@127.0.0.1', 'copy' => 'info@kopie.example' );

	/** A page that says when somebody is there and whom to write to: a link, its text and a field of a block. */
	private static function contact( string $mail, string $open ): string {
		return '<!-- wp:paragraph -->' . "\n" . '<p>Offen: ' . $open . '. Schreiben Sie an <a href="mailto:' . $mail . '?subject=Frage">' . $mail . '</a>.</p>' . "\n" . '<!-- /wp:paragraph -->'
			. "\n\n" . '<!-- wp:acme/contact {"to":"' . $mail . '","cc":["' . $mail . '"]} /-->';
	}

	/**
	 * A copy as All-in-One WP Migration makes it: «@» with the domain of the
	 * live site is «@» with that of the copy in every text, also in
	 * serialized values, their lengths with it.
	 */
	private static function a_copy_with_its_own_mails(): void {
		global $wpdb;
		self::button();
		self::copied();
		$from    = strstr( self::MAIL['live'], '@' );
		$to      = strstr( self::MAIL['copy'], '@' );
		$replace = static function ( $value ) use ( &$replace, $from, $to ) {
			if ( is_array( $value ) ) {
				return array_map( $replace, $value );
			}
			if ( ! is_string( $value ) ) {
				return $value;
			}
			return is_serialized( $value ) ? serialize( $replace( unserialize( $value ) ) ) : str_replace( $from, $to, $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- the copy, as a search and replace makes it.
		};
		$tables  = array(
			'posts'         => array( 'ID', 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered' ),
			'postmeta'      => array( 'meta_id', 'meta_value' ),
			'options'       => array( 'option_id', 'option_value' ),
			'terms'         => array( 'term_id', 'name' ),
			'term_taxonomy' => array( 'term_taxonomy_id', 'description' ),
			'termmeta'      => array( 'meta_id', 'meta_value' ),
			'users'         => array( 'ID', 'user_email' ),
		);
		foreach ( $tables as $name => $columns ) {
			$table = AB_MCP_IT_Sites::prefix( 'b' ) . $name;
			$id    = array_shift( $columns );
			foreach ( $columns as $column ) {
				foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT `$id` AS id, `$column` AS value FROM `$table` WHERE `$column` LIKE %s", '%' . $wpdb->esc_like( $from ) . '%' ) ) as $row ) { // phpcs:ignore WordPress.DB
					$wpdb->update( $table, array( $column => $replace( $row->value ) ), array( $id => $row->id ) ); // phpcs:ignore WordPress.DB
				}
			}
		}
		self::first_visit();
	}

	/** What the newest fetching says of posts of A, by their id. */
	private static function said_of( array $ids ): array {
		$out = array();
		foreach ( self::of( SyncPickupPairsTest::class, 'entries' ) as $entry ) {
			$ref = (int) ( $entry['live']['ref'] ?? 0 );
			if ( 'post' === $entry['kind'] && in_array( $ref, $ids, true ) ) {
				$out[ $ref ] = $entry['result'];
			}
		}
		ksort( $out );
		return $out;
	}

	/** A post of A as its rows hold it: every column but the time of the last save, and its fields. */
	private static function stored( int $id ): array {
		global $wpdb;
		$row = (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		unset( $row['post_modified'], $row['post_modified_gmt'] );
		return array( $row, $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE 'acme%%' ORDER BY meta_key", $id ), ARRAY_N ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Prüft, a copy whose plugin rewrote the mail addresses of the live site
	 * to its own domain: a page nobody changed there is the same on both
	 * sites and is not written. The contact page, changed on the copy, goes
	 * live with its new text and the mail address of the live site: in its
	 * title, excerpt, link, block and the fields of a plugin (serialized, and
	 * JSON). The next fetching finds nothing left of it; «Undo» brings the
	 * live page back byte for byte.
	 * Sonst: red at 664e6822, visitors write to an address nobody has, and
	 * every page with one passes for changed on the copy.
	 */
	public function testAMailAddressTheCopyPluginRewroteGoesLiveAsThatOfTheLiveSite(): void {
		$fields = static fn( string $mail, string $open ): array => array(
			'to'   => $mail,
			'open' => $open,
			'json' => wp_json_encode( array( 'reply' => $mail, 'url' => 'https://example.org/a' ) ),
		);
		$page  = wp_insert_post( wp_slash( self::args( 'page', 'kontakt', self::contact( self::MAIL['live'], 'Dienstag' ), array( 'post_title' => 'Kontakt ' . self::MAIL['live'], 'post_excerpt' => 'An ' . self::MAIL['live'] ) ) ), true );
		$still = self::page_a( 'impressum', self::contact( self::MAIL['live'], 'nie' ) );
		self::assertIsInt( $page );
		foreach ( array( $page, $still ) as $id ) {
			update_post_meta( $id, 'acme_form', wp_slash( $fields( self::MAIL['live'], 'Dienstag' ) ) );
		}
		$was = array( self::stored( $page ), self::stored( $still ) );

		self::a_copy_with_its_own_mails();
		self::fetched();
		self::assertSame( array( $page => 'equal', $still => 'equal' ), self::said_of( array( $page, $still ) ), 'Nobody changed either page.' );

		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => self::contact( self::MAIL['copy'], 'Montag' ) ) ),
				array( 'op' => 'update_meta', 'post' => $page, 'key' => 'acme_form', 'value' => $fields( self::MAIL['copy'], 'Montag' ) ),
			)
		);
		self::fetched();
		self::assertSame( array( $page => 'changed_on_staging', $still => 'equal' ), self::said_of( array( $page, $still ) ) );
		self::asked();
		self::assertSame( self::LIVE, self::yes() );

		$now = self::stored( $page );
		self::assertSame( self::contact( self::MAIL['live'], 'Montag' ), $now[0]['post_content'] );
		self::assertSame( array( 'Kontakt ' . self::MAIL['live'], 'An ' . self::MAIL['live'] ), array( $now[0]['post_title'], $now[0]['post_excerpt'] ) );
		self::assertSame( serialize( $fields( self::MAIL['live'], 'Montag' ) ), $now[1][0][1] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- as WordPress stores it.
		self::assertSame( $was[1], self::stored( $still ), 'The other page is not touched.' );
		foreach ( array( $page, $still ) as $id ) {
			self::assertSame( 'active', self::pair_of( 'post', $id )['state'] ?? null );
		}

		self::fetched();
		self::assertSame( array( $page => 'equal', $still => 'equal' ), self::said_of( array( $page, $still ) ), 'Nothing is left of it.' );

		self::undone();
		self::assertSame( $was, array( self::stored( $page ), self::stored( $still ) ), '«Undo» brings it back byte for byte.' );
	}

	/**
	 * Prüft, a page of the live site that names an address at the domain of
	 * the copy (that of the agency which keeps the copy in a folder of its
	 * own site) beside its own, with a copy plugin that rewrites mail
	 * addresses and with one that does not: where nobody changed the page on
	 * the copy, it is the same on both sites, the click that brings another
	 * page live leaves it alone, and so does the next one. Changed on the
	 * copy, it goes live with that address replaced too, a limit of the
	 * rule; «Undo» brings the live page back byte for byte.
	 * Sonst: red at 7ab1dab7, the click writes the page nobody changed, and
	 * who writes to the agency writes to the site.
	 */
	#[TestWith( array( true ) )]
	#[TestWith( array( false ) )]
	public function testAMailAddressAtTheDomainOfTheCopyStaysWhereNobodyChangedThePage( bool $rewritten ): void {
		$text  = self::contact( self::MAIL['live'], 'nie' ) . "\n\n" . 'Website: ' . self::MAIL['copy'];
		$page  = self::page_a( 'impressum', $text );
		$other = self::page_a( 'angebot' );
		$was   = self::stored( $page );

		$rewritten ? self::a_copy_with_its_own_mails() : self::a_copy();
		self::edited( array( $other => 'Auf der Kopie geändert.' ) );
		self::fetched();
		self::assertSame( array( $page => 'equal', $other => 'changed_on_staging' ), self::said_of( array( $page, $other ) ) );
		self::asked();
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( 'Auf der Kopie geändert.', self::text_a( $other ) );
		self::assertSame( $was, self::stored( $page ), 'Nobody changed it, nothing is written.' );

		$mail = $rewritten ? self::MAIL['copy'] : self::MAIL['live'];
		self::edited( array( $page => self::contact( $mail, 'Montag' ) . "\n\n" . 'Website: ' . self::MAIL['copy'] ) );
		self::fetched();
		self::assertSame( array( $page => 'changed_on_staging', $other => 'equal' ), self::said_of( array( $page, $other ) ) );
		self::asked();
		self::assertSame( self::LIVE, self::yes() );
		self::assertSame( self::contact( self::MAIL['live'], 'Montag' ) . "\n\n" . 'Website: ' . self::MAIL['live'], self::text_a( $page ) );
		self::undone();
		self::assertSame( $was, self::stored( $page ), '«Undo» brings it back byte for byte.' );
	}
}
