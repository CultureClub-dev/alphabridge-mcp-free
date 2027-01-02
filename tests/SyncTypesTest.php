<?php
/**
 * Which content types of other plugins the takeover takes like a page
 * (AB_MCP_Sync_Types): by the type and the plugin that registers it, once, and
 * with a page visitors can open. Who registers a type is given here; that it
 * is read from the call itself, the click of AlphaBridge Pro proves with
 * plugins of its own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Decision;
use AB_MCP_Sync_Exclusions;
use AB_MCP_Sync_Forms;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Post_Writer;
use AB_MCP_Sync_Start;
use AB_MCP_Sync_Types;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

require_once __DIR__ . '/answer-way-stubs.php';
require_once __DIR__ . '/shortcode-stubs.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-kinds.php';

final class SyncTypesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['ab_test_viewable'] = array();
		AB_MCP_Sync_Types::$answers  = true;
	}

	protected function tearDown(): void {
		unset( $GLOBALS['ab_test_viewable'], $GLOBALS['ab_test_way']['taxonomies'], $GLOBALS['ab_test_active'] );
		AB_MCP_Sync_Types::$answers     = false;
		AB_MCP_Sync_Exclusions::$forms = true;
		self::seen( array() );
		self::made( array() );
	}

	/** Who registered which type: its name and the folder of the plugin for each time. */
	private static function seen( array $types, array $taxonomies = array() ): void {
		( new ReflectionProperty( AB_MCP_Sync_Types::class, 'seen' ) )->setValue( null, array( 'type' => $types, 'taxonomy' => $taxonomies ) );
		$GLOBALS['ab_test_viewable'] = array_keys( $types );
	}

	/** What the person made, as read from the rows: the plugin and the types. */
	private static function made( array $types ): void {
		( new ReflectionProperty( AB_MCP_Sync_Types::class, 'made' ) )->setValue( null, array( 'type' => array_map( static fn( array $names ): array => array_fill_keys( $names, true ), $types ) ) );
	}

	/** The types, each with who registers it, what the person made there, and the plugin it goes as ('' where it stays). */
	public static function types(): array {
		$made = array( 'custom-post-type-ui' => array( 'referenz' ), 'advanced-custom-fields' => array( 'mitglied' ) );
		return array(
			'of the list'                                   => array( 'portfolio', array( 'portfolio-post-type' ), array(), 'portfolio-post-type' ),
			'of the list, of another plugin'                => array( 'portfolio', array( 'visual-portfolio' ), array(), 'visual-portfolio' ),
			'of the same name, of a plugin not in the list' => array( 'portfolio', array( 'auxin-portfolio' ), array(), '' ),
			'of the same name, of a theme'                  => array( 'portfolio', array( '' ), array(), '' ),
			'registered by two plugins'                     => array( 'portfolio', array( 'portfolio-post-type', 'visual-portfolio' ), array(), '' ),
			'registered twice by one'                       => array( 'portfolio', array( 'portfolio-post-type', 'portfolio-post-type' ), array(), '' ),
			'of another name, of a plugin of the list'      => array( 'vp_lists', array( 'visual-portfolio' ), array(), '' ),
			'made in Custom Post Type UI'                   => array( 'referenz', array( 'custom-post-type-ui' ), $made, 'custom-post-type-ui' ),
			'made in Advanced Custom Fields'                => array( 'mitglied', array( 'advanced-custom-fields' ), $made, 'advanced-custom-fields' ),
			'made there, with its other edition here'       => array( 'mitglied', array( 'advanced-custom-fields-pro' ), $made, 'advanced-custom-fields' ),
			'registered there from a file, in no row'       => array( 'projekt', array( 'advanced-custom-fields' ), $made, '' ),
			'in the row of one, registered by another'      => array( 'referenz', array( 'ein-plugin' ), $made, '' ),
			'of a plugin nobody measured'                   => array( 'inserat', array( 'inserate' ), array(), '' ),
		);
	}

	/**
	 * Prüft: a type goes only by its name and its one plugin, and the kind says
	 * the same; for a live site of an older version none does.
	 * Sonst: what visitors send in, or the entries of another plugin, go live.
	 */
	#[DataProvider( 'types' )]
	public function testATypeGoesByItsNameAndItsPlugin( string $type, array $by, array $made, string $as ): void {
		self::made( $made + array( 'custom-post-type-ui' => array(), 'advanced-custom-fields' => array() ) );
		self::seen( array( $type => $by ) );
		self::assertSame( array( $as, '' !== $as, '' !== $as ? array( $type ) : array() ), array( AB_MCP_Sync_Types::of( $type ), AB_MCP_Sync_Types::goes( $type ), AB_MCP_Sync_Types::all() ) );
		self::assertSame( '' !== $as ? array( 'post', 'z8' ) : array( null, 'locked' ), array( AB_MCP_Sync_Kinds::post_type( $type )['kind'], AB_MCP_Sync_Kinds::post_type( $type )['status'] ) );
		AB_MCP_Sync_Exclusions::$forms = false;
		self::assertFalse( AB_MCP_Sync_Types::goes( $type ), 'A live site of an older version is told what it was told before.' );
	}

	/**
	 * Prüft: a type nobody can open stays, and a type of WordPress is never
	 * asked here, whoever registers one of its name.
	 * Sonst: orders and logs of a plugin count as contents.
	 */
	public function testATypeWithoutAPageStays(): void {
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$GLOBALS['ab_test_viewable'] = array();
		self::assertSame( array( '', null ), array( AB_MCP_Sync_Types::of( 'portfolio' ), AB_MCP_Sync_Kinds::post_type( 'portfolio' )['kind'] ) );
		self::assertSame( 'post_type:page', AB_MCP_Sync_Kinds::post_type( 'page' )['key'] );
	}

	/**
	 * Prüft: a line of the copy keeps its state where the type goes here as of
	 * the same plugin; of another plugin, or where it does not go here, it has
	 * the lock of every other type, once, and the name this site gives it. A
	 * page and a category of posts are left as they are; a term of a taxonomy of
	 * this kind goes only with the plugin that has it here (categories()).
	 * Sonst: the fields of one plugin lie under the type of another.
	 */
	public function testALineOfTheCopyGoesOnlyWithTheSamePlugin(): void {
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$line = static fn( string $type, string $theme, array $locks = array() ): array => array( 'kind' => 'post', 'identity' => array( 'post_type' => $type, 'theme' => $theme ), 'locks' => $locks );
		$lock = AB_MCP_Sync_Types::lock() + array( 'at' => 'type' );
		self::assertSame( 'post_type:*', $lock['key'] );
		self::assertSame( $line( 'portfolio', 'portfolio-post-type' ), AB_MCP_Sync_Types::received( $line( 'portfolio', 'portfolio-post-type' ) ) );
		self::assertSame( $line( 'portfolio', 'portfolio-post-type', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'portfolio', 'visual-portfolio' ) ) );
		self::assertSame( $line( 'referenz', '', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'referenz', 'custom-post-type-ui' ) ) );
		self::assertSame( $line( 'inserat', '', array( $lock ) ), AB_MCP_Sync_Types::received( $line( 'inserat', '', array( $lock ) ) ) );
		foreach ( array( $line( 'page', '' ), array( 'kind' => 'term', 'identity' => array( 'taxonomy' => 'category' ) ) ) as $other ) {
			self::assertSame( $other, AB_MCP_Sync_Types::received( $other ) );
		}
	}

	/** Lines of terms of the copy, each with its taxonomy, the plugin it says and its locks, and whether it goes here. */
	public static function categories(): array {
		return array(
			'of the plugin that has it here'  => array( 'portfolio_category', 'portfolio-post-type', array(), true ),
			'of another plugin'               => array( 'portfolio_category', 'visual-portfolio', array(), false ),
			'of a copy that says no plugin'   => array( 'portfolio_category', null, array(), false ),
			'of a version before, locked'     => array( 'portfolio_category', null, array( 'taxonomy:*' ), false ),
			'of a taxonomy this site has not' => array( 'branche', 'custom-post-type-ui', array(), false ),
		);
	}

	/**
	 * Prüft: a term of the copy goes where the same plugin has its taxonomy on
	 * both sites, and has the lock of every other taxonomy otherwise, once.
	 * Sonst: the category of one plugin is made under the one of another.
	 */
	#[DataProvider( 'categories' )]
	public function testATermOfTheCopyGoesOnlyWithTheSamePlugin( string $taxonomy, ?string $plugin, array $locks, bool $goes ): void {
		$GLOBALS['ab_test_way']['taxonomies'] = array( 'portfolio_category' => (object) array( 'object_type' => array( 'portfolio' ) ) );
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ), array( 'portfolio_category' => array( 'portfolio-post-type' ) ) );
		$lock = AB_MCP_Sync_Types::lock( 'taxonomy:*' ) + array( 'at' => 'type' );
		$line = array( 'kind' => 'term', 'identity' => array( 'slug' => 'holz', 'taxonomy' => $taxonomy ) + ( null === $plugin ? array() : array( 'theme' => $plugin ) ), 'locks' => array() === $locks ? array() : array( $lock ) );
		self::assertSame( array( 'locks' => $goes ? array() : array( $lock ) ) + $line, array( 'locks' => AB_MCP_Sync_Types::received( $line )['locks'] ) + $line );
		self::assertSame( array( 'portfolio_category' === $taxonomy ? array( 'taxonomy:portfolio_category', 'term' ) : array( 'taxonomy:*', null ), 'taxonomy:category' ), array( array_values( array_intersect_key( AB_MCP_Sync_Kinds::taxonomy( $taxonomy ), array( 'key' => true, 'kind' => true ) ) ), AB_MCP_Sync_Kinds::taxonomy( 'category' )['key'] ) );
		// This site by itself: no writer says that it writes them.
		AB_MCP_Sync_Types::$answers = false;
		self::assertNull( AB_MCP_Sync_Kinds::taxonomy( $taxonomy )['kind'] );
	}

	/**
	 * Prüft: a testimonial with the field that says a visitor sent it in.
	 * Sonst: what a visitor wrote goes live with a click.
	 */
	public function testAnEntryAVisitorSentInIsKnownByItsField(): void {
		$meta = static fn( string ...$keys ): array => array_map( static fn( string $key ): array => array( 'key' => $key, 'value' => '1' ), $keys );
		self::assertSame( array( true, false, false ), array( AB_MCP_Sync_Types::sent_in( 'wpm-testimonial', $meta( 'email', 'submit_date' ) ), AB_MCP_Sync_Types::sent_in( 'wpm-testimonial', $meta( 'email' ) ), AB_MCP_Sync_Types::sent_in( 'portfolio', $meta( 'submit_date' ) ) ) );
	}

	/**
	 * Prüft: an object whose base a version before noted is unchanged where
	 * its hash as that version read it is the base, on either side, and changed
	 * where neither hash is. The fields that version compared are left out now,
	 * and for a live site of such a version they are not.
	 * Sonst: an update makes what only the live site changed a conflict, and the
	 * copy writes over it.
	 */
	public function testAnObjectIsUnchangedWhereTheVersionBeforeReadItAsItsBase(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-decision.php';
		$line  = static fn( string $hash, ?string $before ): array => array( 'post_status' => 'publish', 'complete' => true, 'canon' => AB_MCP_Sync_Canon::VERSION, 'hash' => str_repeat( $hash, 64 ) ) + ( null === $before ? array() : array( 'before' => array( str_repeat( 'd', 64 ), str_repeat( $before, 64 ) ) ) );
		$state = static fn( array $line, string $side ): string => AB_MCP_Sync_Decision::side_state( $side, $line, array( 'kind' => 'post', 'canon' => AB_MCP_Sync_Canon::VERSION ), str_repeat( 'a', 64 ), array(), 'page' )[0];
		foreach ( array( 's', 'l' ) as $side ) {
			self::assertSame( array( 'unchanged', 'unchanged', 'changed', 'changed' ), array( $state( $line( 'a', null ), $side ), $state( $line( 'b', 'a' ), $side ), $state( $line( 'b', 'c' ), $side ), $state( $line( 'b', null ), $side ) ) );
		}
		foreach ( array( '_vp_views_count', '_vp_words_count' ) as $key ) {
			self::assertTrue( AB_MCP_Sync_Exclusions::post_meta( $key ) );
			AB_MCP_Sync_Exclusions::$forms = false;
			self::assertFalse( AB_MCP_Sync_Exclusions::post_meta( $key ) );
			AB_MCP_Sync_Exclusions::$forms = true;
		}
	}

	/**
	 * Prüft: a new entry goes where the writer registered for its type says that
	 * it makes one. The one of a version before, which only writes over an entry
	 * both sites have, does not say so, and with it the new one keeps the lock of
	 * every other type, while an entry with a pair goes. A new page is asked
	 * nothing of it.
	 * Sonst: an older AlphaBridge Pro makes entries «Undo» cannot take away.
	 */
	public function testANewEntryGoesOnlyWithAWriterThatSaysItMakesOne(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-decision.php';
		AB_MCP_Sync_Types::$answers = false;
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$all    = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept   = $all->getValue();
		$before = new class() extends AB_MCP_Sync_Post_Writer {};
		$now    = new class() extends AB_MCP_Sync_Post_Writer {
			const CAN = array( 'new' );
		};
		$line   = static fn( string $type ): array => array( 'kind' => 'post', 'ref' => '7', 'identity' => array( 'post_type' => $type, 'post_name' => 'neu', 'theme' => '' ), 'post_status' => 'publish', 'complete' => true, 'canon' => AB_MCP_Sync_Canon::VERSION, 'hash' => str_repeat( 'a', 64 ), 'refs' => array() );
		$locks  = static fn( string $type ): array => array_column( AB_MCP_Sync_Decision::report( array( $line( $type ) ), array(), array(), static fn(): bool => true )['entries'][0]['locks'] ?? array(), 'key' );
		try {
			foreach ( array( array( get_class( $before ), false ), array( get_class( $now ), true ) ) as list( $writer, $makes ) ) {
				$all->setValue( null, array( 'post' => array( 'portfolio' => $writer ) + $kept['post'] ) + $kept );
				self::assertSame( array( true, $makes, false, false ), array( AB_MCP_Sync_Types::goes( 'portfolio' ), AB_MCP_Sync_Types::can( 'portfolio', 'new' ), AB_MCP_Sync_Types::can( 'portfolio', 'other' ), AB_MCP_Sync_Types::can( 'page', 'new' ) ) );
				self::assertSame( array( $makes ? array() : array( 'post_type:*' ), array() ), array( $locks( 'portfolio' ), $locks( 'page' ) ) );
			}
		} finally {
			$all->setValue( null, $kept );
		}
	}

	/** Objects of a journal nothing here writes: kind, type or taxonomy, the plugin its identity names, what is different from Pro running and the plugin being off, and whether it waits for its plugin alone. */
	public static function waiting(): array {
		return array(
			'a popup'                                   => array( 'post', 'popup', null, array(), true ),
			'a theme of popups'                         => array( 'post', 'popup_theme', null, array(), true ),
			'a form'                                    => array( 'post', 'wpcf7_contact_form', null, array(), true ),
			'an entry of a plugin of the list'          => array( 'post', 'portfolio', 'portfolio-post-type', array(), true ),
			'a category of it'                          => array( 'term', 'portfolio_category', 'portfolio-post-type', array(), true ),
			'an entry of a type the person made'        => array( 'post', 'referenz', 'custom-post-type-ui', array(), true ),
			'a popup without Pro or its licence'        => array( 'post', 'popup', null, array( 'pro' => false ), false ),
			'an entry without it'                       => array( 'post', 'portfolio', 'portfolio-post-type', array( 'pro' => false ), false ),
			'a category without it'                     => array( 'term', 'portfolio_category', 'portfolio-post-type', array( 'pro' => false ), false ),
			'a popup whose plugin runs'                 => array( 'post', 'popup', null, array( 'on' => 'popup-maker/popup-maker.php' ), false ),
			'an entry whose plugin runs'                => array( 'post', 'portfolio', 'portfolio-post-type', array( 'on' => 'portfolio-post-type/portfolio-post-type.php' ), false ),
			'one made in the other edition, which runs' => array( 'post', 'mitglied', 'advanced-custom-fields', array( 'on' => 'advanced-custom-fields-pro/acf.php' ), false ),
			'an entry of a plugin like its name'        => array( 'post', 'portfolio', 'portfolio-post-type', array( 'on' => 'portfolio-post-type-2/portfolio.php' ), true ),
			'a popup for who may not write any HTML'    => array( 'post', 'popup', null, array( 'html' => false ), false ),
			'an entry whose plugin is not known'        => array( 'post', 'portfolio', null, array(), false ),
			'a type the person made no more'            => array( 'post', 'altes', 'custom-post-type-ui', array(), false ),
			'a type of Pro'                             => array( 'post', 'wp_navigation', null, array(), false ),
			'another kind'                              => array( 'option', 'blogdescription', null, array(), false ),
		);
	}

	/**
	 * Prüft: a change nothing here writes waits for its plugin alone only where
	 * Pro runs with its licence, as it registers its writers then, and the plugin
	 * of the type is known and off.
	 * Sonst: the person reads that she needs the licence while only the plugin is
	 * off, or switches a plugin on and the change still does not go back.
	 */
	#[DataProvider( 'waiting' )]
	public function testAChangeWaitsForItsPluginOnlyWhereThatAloneIsMissing( string $kind, string $type, ?string $plugin, array $but, bool $waits ): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';
		\defined( 'WP_PLUGIN_DIR' ) || \define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/ab-mcp-uninstall-test-' . getmypid() );
		$all  = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept = $all->getValue();
		$may  = $GLOBALS['ab_test_can'] ?? null;
		( new ReflectionProperty( AB_MCP_Sync_Types::class, 'made' ) )->setValue( null, array( 'type' => array( 'custom-post-type-ui' => array( 'referenz' => true ), 'advanced-custom-fields' => array( 'mitglied' => true ) ), 'taxonomy' => array() ) );
		$GLOBALS['ab_test_active'] = isset( $but['on'] ) ? array( WP_PLUGIN_DIR . '/' . $but['on'] ) : array();
		$GLOBALS['ab_test_can']    = static fn( string $cap ): bool => 'unfiltered_html' !== $cap || ( $but['html'] ?? true );
		try {
			( $but['pro'] ?? true ) && $all->setValue( null, array( 'post' => array( 'wp_block' => AB_MCP_Sync_Post_Writer::class ) + $kept['post'], 'term' => array( AB_MCP_Sync_Writers::WHOLE => AB_MCP_Sync_Post_Writer::class ) ) + $kept );
			self::assertSame( $waits, AB_MCP_Sync_Types::waits( array( 'kind' => $kind, 'identity' => array( 'term' === $kind ? 'taxonomy' : ( 'post' === $kind ? 'post_type' : 'name' ) => $type ) + ( null === $plugin ? array() : array( 'theme' => $plugin ) ) ) ) );
		} finally {
			$all->setValue( null, $kept );
			$GLOBALS['ab_test_can'] = $may;
		}
	}

	/**
	 * Prüft: an entry in the trash of the copy and unchanged here goes into the
	 * trash where the writer of its type says that it lays one there. It stays
	 * with the writer of a version before, and where the line of either site has
	 * the lock of every other type: a visitor sent it in, or another plugin has the
	 * type there. A page goes with any writer, and with a lock of another kind.
	 * Sonst: a click takes what a visitor wrote, or what another plugin shows, off
	 * the live site.
	 */
	public function testADeletedEntryGoesOnlyWithAWriterThatSaysSoAndNeverALockedOne(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-decision.php';
		AB_MCP_Sync_Types::$answers = false;
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$all    = new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' );
		$kept   = $all->getValue();
		$before = new class() extends AB_MCP_Sync_Post_Writer {
			const CAN = array( 'new' );
		};
		$now    = new class() extends AB_MCP_Sync_Post_Writer {
			const CAN = array( 'new', 'trash' );
		};
		$takes  = new class() {
			public static function takes( $kind, $subtype ) {
				return 'post' === $kind && in_array( $subtype, array( 'post', 'page' ), true );
			}
			public static function take_out( $live_id ) {
				throw new \LogicException( 'A report takes nothing out.' );
			}
		};
		$line   = static fn( string $type, string $ref, string $status, array $locks ): array => array( 'kind' => 'post', 'ref' => $ref, 'identity' => array( 'post_type' => $type, 'post_name' => 'haus', 'theme' => 'page' === $type ? '' : 'portfolio-post-type' ), 'post_status' => $status, 'complete' => true, 'canon' => AB_MCP_Sync_Canon::VERSION, 'hash' => str_repeat( 'a', 64 ), 'refs' => array(), 'locks' => array_map( static fn( string $key ): array => array( 'key' => $key, 'stage' => 'Z8', 'reason' => 'r' ), $locks ) );
		$pair   = static fn(): array => array( 'id' => 1, 'source_id' => str_repeat( 'a', 32 ), 'kind' => 'post', 'live_ref' => '70', 'staging_ref' => '7', 'state' => 'active', 'override' => null, 'canon' => AB_MCP_Sync_Canon::VERSION, 'base_live' => str_repeat( 'a', 64 ), 'base_staging' => str_repeat( 'b', 64 ), 'base_extra' => null, 'base_time' => 1, 'base_origin' => 'clone', 'last_run' => null, 'updated' => 1 );
		$action = static fn( string $type, array $there = array(), array $here = array() ): string => AB_MCP_Sync_Decision::report( array( $line( $type, '7', 'trash', $there ) ), array( $line( $type, '70', 'publish', $here ) ), array( $pair() ), static fn(): bool => true )['entries'][0]['action'];
		\AB_MCP_Sync_Out::admit( get_class( $takes ) );
		try {
			foreach ( array( array( get_class( $before ), 'locked' ), array( get_class( $now ), 'remove' ) ) as list( $writer, $does ) ) {
				$all->setValue( null, array( 'post' => array( 'portfolio' => $writer ) + $kept['post'] ) + $kept );
				self::assertSame( array( $does, 'locked', 'locked', 'remove', 'remove' ), array( $action( 'portfolio' ), $action( 'portfolio', array( 'post_type:*' ) ), $action( 'portfolio', array(), array( 'post_type:*' ) ), $action( 'page' ), $action( 'page', array( 'post:other' ), array( 'post:other' ) ) ) );
				self::assertSame( 'remove' === $does, AB_MCP_Sync_Start::content( 'post', 'portfolio' ), 'What the page says of one removed on the copy follows it.' );
			}
		} finally {
			\AB_MCP_Sync_Out::admit( null );
			$all->setValue( null, $kept );
		}
	}

	/**
	 * Prüft: where nothing writes a type of its own any more, the way back still
	 * takes an entry out of the trash a step laid there, by the writer of pages. A
	 * change of such an entry waits for its writer, and so does a template in the
	 * trash, as before.
	 * Sonst: what a click laid into the trash stays there once the plugin of its
	 * type or the licence is gone.
	 */
	public function testAnEntryComesOutOfTheTrashWithoutAWriterOfItsType(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';
		$writer = static fn( string $type, array $more ): ?string => \AB_MCP_Sync_Engine::writer_of( array( 'object' => array( 'kind' => 'post', 'identity' => array( 'post_type' => $type ) ) + $more ) );
		$trash  = array( 'trash' => true );
		self::assertSame( array( AB_MCP_Sync_Post_Writer::class, null, null, AB_MCP_Sync_Post_Writer::class ), array( $writer( 'portfolio', $trash ), $writer( 'portfolio', array() ), $writer( 'wp_template', $trash ), $writer( 'page', array() ) ) );
	}

	/**
	 * Prüft: without a state of the copy, a page of this site that has the
	 * number and the name of an entry of the copy no pair names is that entry,
	 * turned into another type there: it gets the lock. One of another name is
	 * another one, as are two without a name, one with a pair is asked elsewhere,
	 * and a post turned into a page goes as before.
	 * Sonst: the live site has both, the page and the entry made of it.
	 */
	public function testAPageTurnedIntoAnEntryIsNoNewEntry(): void {
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-start.php';
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-order.php';
		require_once dirname( __DIR__ ) . '/includes/sync/class-sync-post-writer.php';
		self::seen( array( 'portfolio' => array( 'portfolio-post-type' ) ) );
		$line = static fn( string $type, string $name, string $ref = '7' ): array => array( 'kind' => 'post', 'ref' => $ref, 'identity' => array( 'post_type' => $type, 'post_name' => $name ) );
		$lock = static fn( array $copy, array $live, array $pairs = array() ): bool => isset( AB_MCP_Sync_Start::turned( '', array( $copy ), array( $live ), $pairs )[0]['locks'] );
		self::assertSame(
			array( true, true, false, false, false, false, false ),
			array(
				$lock( $line( 'portfolio', 'haus' ), $line( 'page', 'haus' ) ),
				$lock( $line( 'page', 'haus' ), $line( 'portfolio', 'haus' ) ),
				$lock( $line( 'portfolio', '' ), $line( 'page', '' ) ),
				$lock( $line( 'portfolio', 'haus' ), $line( 'page', 'anderes' ) ),
				$lock( $line( 'portfolio', 'haus' ), $line( 'page', 'haus', '8' ) ),
				$lock( $line( 'page', 'haus' ), $line( 'post', 'haus' ) ),
				$lock( $line( 'portfolio', 'haus' ), $line( 'page', 'haus' ), array( array( 'kind' => 'post', 'id' => 1, 'staging_ref' => '7', 'live_ref' => '7' ) ) ),
			)
		);
	}

	/**
	 * Prüft: on a host without the function that says who calls, a plugin
	 * registers its type and its taxonomy as on any other, and the type stays,
	 * as its plugin is not known.
	 * Sonst: every page of the site ends with a fatal error.
	 */
	public function testAHostWithoutTheFunctionThatSaysWhoCallsKnowsNoPlugin(): void {
		$trace = new ReflectionProperty( AB_MCP_Sync_Types::class, 'trace' );
		$trace->setValue( null, 'ab_nicht_auf_diesem_server' );
		try {
			AB_MCP_Sync_Types::type_registered( 'portfolio', (object) array() );
			AB_MCP_Sync_Types::taxonomy_registered( 'portfolio_category', 'portfolio', array() );
		} finally {
			$trace->setValue( null, 'debug_backtrace' );
		}
		$GLOBALS['ab_test_viewable'] = array( 'portfolio' );
		self::assertSame( array( 'type' => array( 'portfolio' => array( '' ) ), 'taxonomy' => array( 'portfolio_category' => array( '' ) ) ), ( new ReflectionProperty( AB_MCP_Sync_Types::class, 'seen' ) )->getValue() );
		self::assertSame( array( '', array() ), array( AB_MCP_Sync_Types::of( 'portfolio' ), AB_MCP_Sync_Types::all() ) );
	}

	/**
	 * Prüft: a line says the plugin of a category only to a live site that
	 * announced what it takes; a package an assistant asks for, and a site of an
	 * older version, are not told.
	 * Sonst: the live site refuses the whole package for a field it does not know.
	 */
	public function testThePluginOfACategoryIsSaidOnlyToASiteThatAnnouncedWhatItTakes(): void {
		$told = static fn( ?bool $open ): array => AB_MCP_Sync_Forms::for_order( $open, static fn(): array => array( AB_MCP_Sync_Types::$answers, AB_MCP_Sync_Forms::announced() ) );
		self::assertSame( array( array( true, true ), array( true, false ), array( true, false ) ), array_map( $told, array( true, null, false ) ) );
		self::assertStringContainsString( 'AB_MCP_Sync_Types::$answers && AB_MCP_Sync_Forms::announced() ?', (string) file_get_contents( dirname( __DIR__ ) . '/includes/sync/class-sync-db-kinds.php' ), 'the line of a term asks both' );
	}
}
