<?php
/**
 * The registration of the write side (AB_MCP_Sync_Writers, the seam, first
 * step T1): U1 the contract as a table of cases, each a series of
 * registrations, each refusal with its code and nothing registered; U2 the
 * table of equality, the writers this plugin registers as the engine loads
 * against AB_MCP_Sync_Engine::WRITERS, also in a fresh process, and
 * AB_MCP_Sync_Engine::writer() with a subtype asking the registration (T2),
 * AB_MCP_Sync_Writers::all() the table of the registration (T6); U3 the
 * action ab_mcp_sync_writers at the end of the engine, each case in a fresh
 * process: a kind registered there stands after the kinds of this plugin
 * and the action runs once (T2-1), a refusal there is readable from the
 * answer of register() and from AB_MCP_Sync_Writers::refused() (T2-2); U4
 * the counted list of the calls of AB_MCP_Sync_Engine::writer() in the
 * core, each with its function and the subtype it asks, four of them with
 * a substitute (a guard over the source, T7).
 *
 * The registrations made as the engine loads are kept before each case and
 * put back after it (reflection), for the other tests of the process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use WP_Error;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-writers.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';

/** A writer of this test whose take_in() is of an instance and whose take_out() is private (Codex on F6/F7, 8). */
final class SeamWriterOfTheCasesNotStatic {
	public function take_in( $live_id, array $journal, array $kept ) {
		unset( $live_id, $journal, $kept );
		return true;
	}

	private static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		unset( $live_id, $journal, $backup, $keep );
		return true;
	}
}

/** A writer of this test with both methods of the seam, public and static. */
final class SeamWriterOfTheCases {
	public static function take_in( $live_id, array $journal, array $kept ) {
		unset( $live_id, $journal, $kept );
		return true;
	}

	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		unset( $live_id, $journal, $backup, $keep );
		return true;
	}
}

/** A class of this test in the place of a second writer: the cases register it beside the post writer. */
final class SecondWriterOfTheCases {
}

/** A class of this test in the place of a writer of the kind menu, for the entries with a stage. */
final class MenuWriterOfTheCases {
}

final class SyncWritersTest extends TestCase {

	/** AB_MCP_Sync_Engine::WRITERS at f69155e, written out; without term, menu, menu_item, widget_area, custom_css and option since this plugin no longer registers them (another plugin does, at the action). */
	private const CLASSES = array(
		'post'        => 'AB_MCP_Sync_Post_Writer',
		'attachment'  => 'AB_MCP_Sync_Attachment_Writer',
	);

	/** The kinds this plugin registers by subtype as the engine loads (register_writers(), Zweig 7), written out: post by its subtypes post and page; every other kind of CLASSES whole. */
	private const BY_SUBTYPE = array( 'post' => array( 'post', 'page' ) );

	/** The subtypes plan and journal carry: post and page (Post_Writer::TYPES), the five types of Pro (since Zweig 7 no type of this plugin), the taxonomies of the term writer in Pro, the fixed ones, '' and a foreign one. */
	private const SUBTYPES = array( 'post', 'page', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'category', 'post_tag', 'wp_pattern_category', 'nav_menu', 'nav_menu_item', 'attachment', 'custom_css', 'widget_area', '', 'no_such_type' );

	/** The kinds Pro registers whole at the action: term and the five of the structure of a site (T9.1-1, T9.1-2). */
	private const PRO_KINDS = array( 'term', 'menu', 'menu_item', 'widget_area', 'custom_css', 'option' );

	/** The five types of the kind post Pro registers by subtype at the action (Zweig 7; T9.1-1, T9.1-2). */
	private const PRO_TYPES = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation' );

	private const PW = 'AB_MCP_Sync_Post_Writer';
	private const TW = SecondWriterOfTheCases::class;
	private const MW = MenuWriterOfTheCases::class;

	/** @var array|null The table as the engine registered it. */
	private $kept = null;

	private static function table(): array {
		return ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	protected function setUp(): void {
		$this->kept = self::table();
		AB_MCP_Sync_Writers::reset();
	}

	protected function tearDown(): void {
		$this->restore();
	}

	private function restore(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
	}

	/**
	 * Case => registrations in order (kind, subtypes, class, true or the
	 * code), then answers (kind, subtype or null for whole(), class or null).
	 */
	public static function cases(): array {
		$w = AB_MCP_Sync_Writers::WHOLE;
		return array(
			'one whole kind'                          => array( array( array( 'post', $w, self::PW, true ) ), array( array( 'post', 'page', self::PW ), array( 'post', '', self::PW ), array( 'post', null, self::PW ), array( 'term', 'category', null ), array( 'term', null, null ) ) ),
			'only post with post and page (D2)'       => array( array( array( 'post', array( 'post', 'page' ), self::PW, true ) ), array( array( 'post', 'page', self::PW ), array( 'post', 'post', self::PW ), array( 'post', 'wp_block', null ), array( 'post', '', null ), array( 'post', null, null ) ) ),
			'other subtypes from another class'       => array( array( array( 'post', array( 'post', 'page' ), self::PW, true ), array( 'post', array( 'wp_block' ), self::TW, true ) ), array( array( 'post', 'wp_block', self::TW ), array( 'post', 'page', self::PW ), array( 'post', null, null ) ) ),
			'the whole kind twice'                    => array( array( array( 'post', $w, self::PW, true ), array( 'post', $w, self::TW, 'ab_mcp_sync_writer_duplicate' ) ), array( array( 'post', 'page', self::PW ), array( 'post', null, self::PW ) ) ),
			'a subtype twice'                         => array( array( array( 'post', array( 'page' ), self::PW, true ), array( 'post', array( 'wp_block', 'page' ), self::TW, 'ab_mcp_sync_writer_duplicate' ) ), array( array( 'post', 'page', self::PW ), array( 'post', 'wp_block', null ) ) ),
			'a subtype twice in one registration'     => array( array( array( 'post', array( 'page', 'page' ), self::PW, 'ab_mcp_sync_writer_duplicate' ) ), array( array( 'post', 'page', null ) ) ),
			'whole after a subtype'                   => array( array( array( 'post', array( 'page' ), self::PW, true ), array( 'post', $w, self::TW, 'ab_mcp_sync_writer_whole' ) ), array( array( 'post', null, null ), array( 'post', 'post', null ), array( 'post', 'page', self::PW ) ) ),
			'a subtype after whole'                   => array( array( array( 'post', $w, self::PW, true ), array( 'post', array( 'wp_block' ), self::TW, 'ab_mcp_sync_writer_whole' ) ), array( array( 'post', 'wp_block', self::PW ) ) ),
			'no class, whole'                         => array( array( array( 'post', $w, 'AB_MCP_Sync_No_Such_Writer', 'ab_mcp_sync_writer_class' ) ), array( array( 'post', null, null ) ) ),
			'no class, a subtype'                     => array( array( array( 'post', array( 'page' ), 'AB_MCP_Sync_No_Such_Writer', 'ab_mcp_sync_writer_class' ), array( 'post', array( 'page' ), null, 'ab_mcp_sync_writer_class' ) ), array( array( 'post', 'page', null ) ) ),
			'an entry with a stage (Kinds :159)'      => array( array( array( 'menu', array( 'nav_menu_options' ), self::MW, 'ab_mcp_sync_writer_locked' ) ), array( array( 'menu', 'nav_menu_options', null ) ) ),
			'an entry with a stage beside a free one' => array( array( array( 'menu', array( 'nav_menu', 'nav_menu_options' ), self::MW, 'ab_mcp_sync_writer_locked' ) ), array( array( 'menu', 'nav_menu', null ) ) ),
			'a kind that is no name'                  => array( array( array( 'Post', $w, self::PW, 'ab_mcp_sync_writer_invalid' ), array( '', $w, self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'menu-item', $w, self::PW, 'ab_mcp_sync_writer_invalid' ), array( '1post', $w, self::PW, 'ab_mcp_sync_writer_invalid' ), array( str_repeat( 'k', 33 ), $w, self::PW, 'ab_mcp_sync_writer_invalid' ), array( 7, $w, self::PW, 'ab_mcp_sync_writer_invalid' ) ), array( array( 'Post', null, null ) ) ),
			'subtypes that are none'                  => array( array( array( 'post', array(), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', 'page', self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( '' ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( 'page', 'Page' ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( 'a b' ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( 1 ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( '*' ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', array( str_repeat( 's', 192 ) ), self::PW, 'ab_mcp_sync_writer_invalid' ), array( 'post', null, self::PW, 'ab_mcp_sync_writer_invalid' ) ), array( array( 'post', 'page', null ), array( 'post', null, null ) ) ),
			'the longest subtype'                     => array( array( array( 'option', array( str_repeat( 's', 191 ), 'my-option_2' ), self::PW, true ) ), array( array( 'option', str_repeat( 's', 191 ), self::PW ), array( 'option', 'my-option_2', self::PW ) ) ),
		);
	}

	#[DataProvider( 'cases' )]
	public function testARegistrationIsTakenOrRefusedWithItsCodeAndNothingRegistered( array $registrations, array $answers ): void {
		foreach ( $registrations as $n => list( $kind, $subtypes, $class, $expect ) ) {
			$before = self::table();
			$got    = AB_MCP_Sync_Writers::register( $kind, $subtypes, $class );
			if ( true === $expect ) {
				self::assertTrue( $got, 'registration ' . $n );
				continue;
			}
			self::assertInstanceOf( WP_Error::class, $got, 'registration ' . $n );
			self::assertSame( $expect, $got->get_error_code(), 'registration ' . $n );
			self::assertSame( $before, self::table(), 'registration ' . $n . ': nothing registered' );
		}
		foreach ( $answers as list( $kind, $subtype, $class ) ) {
			$got = null === $subtype ? AB_MCP_Sync_Writers::whole( $kind ) : AB_MCP_Sync_Writers::of( $kind, $subtype );
			self::assertSame( $class, $got, $kind . ' ' . var_export( $subtype, true ) );
		}
	}

	public function testTheRefusalOfAnEntryWithAStageNamesItsKeyAndStage(): void {
		$got = AB_MCP_Sync_Writers::register( 'menu', array( 'nav_menu_options' ), self::MW );
		self::assertInstanceOf( WP_Error::class, $got );
		self::assertSame( array( 'kind' => 'menu', 'key' => 'option:nav_menu_options', 'stage' => 'Z8d' ), $got->get_error_data() );
		self::assertStringStartsWith( 'option:nav_menu_options is locked until Z8d: ', $got->get_error_message() );
	}

	public function testResetForgetsEveryRegistration(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', AB_MCP_Sync_Writers::WHOLE, self::PW ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', array( 'category' ), self::TW ) );
		AB_MCP_Sync_Writers::reset();
		self::assertSame( array(), self::table() );
		self::assertNull( AB_MCP_Sync_Writers::of( 'post', 'page' ) );
		self::assertNull( AB_MCP_Sync_Writers::of( 'term', 'category' ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', AB_MCP_Sync_Writers::WHOLE, self::PW ), 'registered anew' );
	}

	public function testTheWritersOfThisPluginAreTheWritersOfTheEngineForEveryKindAndSubtype(): void {
		$this->restore();
		self::assertSame( self::CLASSES, AB_MCP_Sync_Engine::WRITERS );
		self::assertSame( array_keys( self::CLASSES ), array_keys( self::table() ), 'the two kinds, no other' );
		foreach ( self::CLASSES as $kind => $class ) {
			// Since Zweig 7 post by its subtypes post and page, never whole
			// (T7-1): the class of this plugin answers for no other type of
			// the kind, no type of Pro; every other kind whole.
			$subtypes = self::BY_SUBTYPE[ $kind ] ?? null;
			$whole    = null === $subtypes ? $class : null;
			self::assertSame( $whole, AB_MCP_Sync_Writers::whole( $kind ), $kind );
			foreach ( self::SUBTYPES as $subtype ) {
				$want = null === $subtypes || in_array( $subtype, $subtypes, true ) ? $class : null;
				self::assertSame( $want, AB_MCP_Sync_Writers::of( $kind, $subtype ), $kind . ' ' . $subtype );
				if ( null === $subtypes ) {
					self::assertSame( AB_MCP_Sync_Writers::whole( $kind ), AB_MCP_Sync_Writers::of( $kind, $subtype ), $kind . ' ' . $subtype );
				}
				self::assertSame( $want, AB_MCP_Sync_Engine::writer( $kind, $subtype ), 'writer() with the subtype: ' . $kind . ' ' . $subtype );
				self::assertSame( AB_MCP_Sync_Writers::of( $kind, $subtype ), AB_MCP_Sync_Engine::writer( $kind, $subtype ), $kind . ' ' . $subtype );
			}
			self::assertSame( $whole, AB_MCP_Sync_Writers::whole( $kind ), 'whole(): ' . $kind );
			self::assertSame( AB_MCP_Sync_Engine::part_orders( array( $kind ) )[ $kind ], AB_MCP_Sync_Engine::part_order( AB_MCP_Sync_Writers::whole( $kind ) ), $kind );
		}
		foreach ( array( 'code', 'environment', 'no_such_kind' ) as $kind ) {
			self::assertNull( AB_MCP_Sync_Writers::whole( $kind ), $kind );
			self::assertNull( AB_MCP_Sync_Writers::whole( $kind ), $kind );
			self::assertNull( AB_MCP_Sync_Writers::of( $kind, '' ), $kind );
			foreach ( self::SUBTYPES as $subtype ) {
				self::assertNull( AB_MCP_Sync_Engine::writer( $kind, $subtype ), $kind . ' ' . $subtype );
			}
		}
		// The taxonomies of the writers registered, a kind whole or by
		// subtype, as run_post() forms them (AB_MCP_Sync_Writers::all(); E4).
		$taxonomies = array();
		foreach ( AB_MCP_Sync_Writers::all() as $kind => $classes ) {
			foreach ( array_keys( $classes ) as $subtype ) {
				$w = AB_MCP_Sync_Engine::writer( $kind, $subtype );
				if ( is_string( $w ) && defined( $w . '::TAXONOMIES' ) ) {
					self::assertIsArray( constant( $w . '::TAXONOMIES' ), $w . '::TAXONOMIES is a list of taxonomies' );
					$taxonomies = array_merge( $taxonomies, constant( $w . '::TAXONOMIES' ) );
				}
			}
		}
		self::assertSame( array( 'category', 'post_tag', 'post_format' ), array_values( array_unique( $taxonomies ) ), 'the taxonomies of the registered writers, in the order run_post() forms them (E4): since Zweig 7 those of post and page, none of a type of Pro' );
	}

	public function testWriterAsksTheRegistrationBySubtype(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page' ), self::PW ) );
		self::assertSame( self::PW, AB_MCP_Sync_Engine::writer( 'post', 'page' ) );
		self::assertSame( self::PW, AB_MCP_Sync_Engine::writer( 'post', 'post' ) );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', 'wp_block' ), 'a subtype not registered' );
		self::assertNull( AB_MCP_Sync_Writers::whole( 'post' ), 'no whole kind' );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', '' ), 'no whole kind' );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'term', 'category' ), 'a kind not registered' );
	}

	public function testAllIsTheTableOfTheRegistrationByKindAndSubtype(): void {
		$this->restore();
		self::assertSame( array( 'post' => array( 'post' => self::CLASSES['post'], 'page' => self::CLASSES['post'] ), 'attachment' => array( AB_MCP_Sync_Writers::WHOLE => self::CLASSES['attachment'] ) ), AB_MCP_Sync_Writers::all(), 'this plugin: post by its subtypes post and page, attachment whole, each with its class, in the order of WRITERS (Zweig 7)' );
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page' ), self::PW ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', array( 'category' ), self::TW ) );
		self::assertSame( array( 'post' => array( 'post' => self::PW, 'page' => self::PW ), 'term' => array( 'category' => self::TW ) ), AB_MCP_Sync_Writers::all(), 'by subtype' );
	}

	/**
	 * Prüft: (T9.1-1) in a fresh process that loads the engine, the table and
	 * AB_MCP_Sync_Writers::all() are exactly post by its subtypes post and
	 * page with the class of this plugin and attachment whole; writer() is
	 * null for post without a subtype, for the five types of Pro of the kind
	 * post and for term, menu, menu_item, widget_area, custom_css and option
	 * with any subtype.
	 * Sonst: after the move this plugin alone would write a kind of Pro, or it
	 * would hold post whole and Pro could not register its five types.
	 */
	public function testAFreshProcessThatLoadsTheEngineHasEveryKindWhole(): void {
		$root  = dirname( __DIR__ );
		$asked = array( array( 'post', '' ) );
		foreach ( self::PRO_TYPES as $type ) {
			$asked[] = array( 'post', $type );
		}
		foreach ( self::PRO_KINDS as $kind ) {
			foreach ( self::SUBTYPES as $subtype ) {
				$asked[] = array( $kind, $subtype );
			}
		}
		$code = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . '; require ' . var_export( $root . '/includes/sync/class-sync-engine.php', true ) . ';'
			. ' $asked = array();'
			. ' foreach ( json_decode( ' . var_export( (string) json_encode( $asked ), true ) . ', true ) as $pair ) { $asked[ $pair[0] . " " . $pair[1] ] = AB_MCP_Sync_Engine::writer( $pair[0], $pair[1] ); }'
			. ' echo json_encode( array( "writers" => ( new ReflectionProperty( "AB_MCP_Sync_Writers", "writers" ) )->getValue(), "all" => AB_MCP_Sync_Writers::all(), "asked" => $asked ) );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, implode( "\n", $lines ) );
		$got = json_decode( implode( "\n", $lines ), true );
		// The name stays (naht/n-free-liste holds the method by it); since
		// Zweig 7 post is registered by its subtypes post and page.
		$table = array();
		foreach ( self::CLASSES as $kind => $class ) {
			$table[ $kind ] = 'post' === $kind ? array( 'post' => $class, 'page' => $class ) : array( AB_MCP_Sync_Writers::WHOLE => $class );
		}
		self::assertSame( $table, $got['writers'] ?? null, 'the two kinds with their classes, post by its subtypes post and page, attachment whole, no other' );
		self::assertSame( $table, $got['all'] ?? null, 'all() is that table' );
		$none = array();
		foreach ( $asked as list( $kind, $subtype ) ) {
			$none[ $kind . ' ' . $subtype ] = null;
		}
		self::assertSame( $none, $got['asked'] ?? null, 'no writer of this plugin for post without a subtype, a type of Pro or a kind of Pro' );
	}

	/**
	 * Prüft: (T9.1-2) in a fresh process, a callback at the action
	 * ab_mcp_sync_writers registers the six kinds of Pro whole (term, menu,
	 * menu_item, widget_area, custom_css, option) and post by the five types
	 * of Pro, each with a class of its own: register() takes each
	 * registration, AB_MCP_Sync_Writers::refused() is empty, and all() holds
	 * them after the two kinds of this plugin.
	 * Sonst: a rest of the list of this plugin would hold a kind, Pro could
	 * not register it, and nobody would see why.
	 */
	public function testTheKindsAndTypesOfProRegisteredAtTheActionAreEachTakenAndNothingIsRefused(): void {
		$root    = dirname( __DIR__ );
		$classes = array();
		foreach ( self::PRO_KINDS as $kind ) {
			$classes[ $kind ] = 'AB_MCP_Test_Pro_' . $kind . '_Writer';
		}
		$code = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . ';'
			. ' final class AB_MCP_Test_Pro_Post_Writer {}';
		foreach ( $classes as $class ) {
			$code .= ' final class ' . $class . ' {}';
		}
		$code .= ' $answers = array();'
			. ' add_action( "ab_mcp_sync_writers", static function () use ( &$answers ) {'
			. ' foreach ( ' . var_export( $classes, true ) . ' as $kind => $class ) { $answers[ $kind ] = AB_MCP_Sync_Writers::register( $kind, AB_MCP_Sync_Writers::WHOLE, $class ); }'
			. ' $answers["post"] = AB_MCP_Sync_Writers::register( "post", ' . var_export( self::PRO_TYPES, true ) . ', "AB_MCP_Test_Pro_Post_Writer" );'
			. ' } );'
			. ' require_once ' . var_export( $root . '/includes/sync/class-sync-engine.php', true ) . ';'
			. ' echo json_encode( array( "answers" => array_map( static fn( $a ) => $a instanceof WP_Error ? $a->get_error_code() : $a, $answers ), "refused" => AB_MCP_Sync_Writers::refused(), "all" => AB_MCP_Sync_Writers::all() ) );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, implode( "\n", $lines ) );
		$got = json_decode( implode( "\n", $lines ), true );
		self::assertSame( array_fill_keys( array_merge( self::PRO_KINDS, array( 'post' ) ), true ), $got['answers'] ?? null, 'register() takes each registration of Pro' );
		self::assertSame( array(), $got['refused'] ?? null, 'refused() is empty' );
		$table = array( 'post' => array( 'post' => self::CLASSES['post'], 'page' => self::CLASSES['post'] ) + array_fill_keys( self::PRO_TYPES, 'AB_MCP_Test_Pro_Post_Writer' ), 'attachment' => array( AB_MCP_Sync_Writers::WHOLE => self::CLASSES['attachment'] ) );
		foreach ( $classes as $kind => $class ) {
			$table[ $kind ] = array( AB_MCP_Sync_Writers::WHOLE => $class );
		}
		self::assertSame( $table, $got['all'] ?? null, 'post by its subtypes of this plugin and of Pro, attachment whole, then the six kinds of Pro whole, each with its class' );
	}

	/**
	 * Prüft: (T2-1) a callback hooked at the action ab_mcp_sync_writers
	 * before the engine loads registers a kind this plugin has not; as the
	 * planning (Push) and then the way back load the engine in a fresh
	 * process, that kind stands after the two kinds of this plugin, each
	 * with its class (post by its subtypes post and page, attachment whole;
	 * Zweig 7), and the action ran once.
	 * Sonst: the kinds of another plugin (Pro) would be missing depending on
	 * the entrance that loads the engine (a tool, the page «Staging», cron).
	 */
	public function testAKindRegisteredAtTheActionStandsAfterTheKindsOfThisPluginAndTheActionRunsOnceAsPushAndTheWayBackLoad(): void {
		$root = dirname( __DIR__ );
		$code = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . ';'
			. ' final class AB_MCP_Test_Pro_Writer {}'
			. ' add_action( "ab_mcp_sync_writers", static function () { AB_MCP_Sync_Writers::register( "pro_kind", AB_MCP_Sync_Writers::WHOLE, "AB_MCP_Test_Pro_Writer" ); } );'
			. ' require_once ' . var_export( $root . '/includes/sync/class-sync-push.php', true ) . ';'
			. ' require_once ' . var_export( $root . '/includes/sync/class-sync-revert.php', true ) . ';'
			. ' echo json_encode( array( "writers" => ( new ReflectionProperty( "AB_MCP_Sync_Writers", "writers" ) )->getValue(), "actions" => count( array_filter( $GLOBALS["ab_test_actions"] ?? array(), static fn( $call ) => "ab_mcp_sync_writers" === $call[0] ) ) ) );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, implode( "\n", $lines ) );
		$table = array();
		foreach ( self::CLASSES as $kind => $class ) {
			$table[ $kind ] = 'post' === $kind ? array( 'post' => $class, 'page' => $class ) : array( AB_MCP_Sync_Writers::WHOLE => $class );
		}
		$table['pro_kind'] = array( AB_MCP_Sync_Writers::WHOLE => 'AB_MCP_Test_Pro_Writer' );
		self::assertSame( array( 'writers' => $table, 'actions' => 1 ), json_decode( implode( "\n", $lines ), true ), 'the two kinds of this plugin with their classes, post by its subtypes post and page, attachment whole, then the kind registered at the action, whole; the action once' );
	}

	/**
	 * Prüft: (T2-2, C1) a callback at the action that registers post whole,
	 * which this plugin has registered by its subtypes post and page already
	 * (Zweig 7), with a class of its own is refused with
	 * ab_mcp_sync_writer_whole, and the refusal is readable: in the answer of
	 * register() and once in AB_MCP_Sync_Writers::refused(), with the kind,
	 * the code and the text of the answer; post has no whole writer, post and
	 * page keep the writer of this plugin, attachment keeps its writer whole
	 * (only post is concerned, T1); reset() forgets the refusal.
	 * Sonst: a kind would be missing, and nobody would see why.
	 */
	public function testARegistrationAtTheActionOfAKindRegisteredAlreadyIsRefusedReadablyAndOverwritesNothing(): void {
		$root = dirname( __DIR__ );
		$code = 'require ' . var_export( $root . '/tests/bootstrap.php', true ) . ';'
			. ' final class AB_MCP_Test_Other_Post_Writer {}'
			. ' $answer = null;'
			. ' add_action( "ab_mcp_sync_writers", static function () use ( &$answer ) { $answer = AB_MCP_Sync_Writers::register( "post", AB_MCP_Sync_Writers::WHOLE, "AB_MCP_Test_Other_Post_Writer" ); } );'
			. ' require_once ' . var_export( $root . '/includes/sync/class-sync-engine.php', true ) . ';'
			. ' $has = method_exists( "AB_MCP_Sync_Writers", "refused" );'
			. ' $out = array( "refused_exists" => $has, "answer" => $answer instanceof WP_Error ? array( "code" => $answer->get_error_code(), "message" => $answer->get_error_message() ) : $answer, "refused" => $has ? AB_MCP_Sync_Writers::refused() : null, "whole" => AB_MCP_Sync_Writers::whole( "post" ), "of" => array( AB_MCP_Sync_Writers::of( "post", "post" ), AB_MCP_Sync_Writers::of( "post", "page" ) ), "whole_attachment" => AB_MCP_Sync_Writers::whole( "attachment" ) );'
			. ' AB_MCP_Sync_Writers::reset();'
			. ' $out["refused_after_reset"] = $has ? AB_MCP_Sync_Writers::refused() : null;'
			. ' echo json_encode( $out );';
		$lines = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $lines, $status );
		self::assertSame( 0, $status, implode( "\n", $lines ) );
		$got = json_decode( implode( "\n", $lines ), true );
		self::assertTrue( $got['refused_exists'] ?? false, 'AB_MCP_Sync_Writers::refused() reads the refusals: ' . implode( "\n", $lines ) );
		self::assertSame( 'ab_mcp_sync_writer_whole', $got['answer']['code'] ?? null, 'register() answers the callback with the refusal of a whole kind registered by subtype already' );
		self::assertSame( array( array( 'kind' => 'post', 'code' => 'ab_mcp_sync_writer_whole', 'message' => $got['answer']['message'] ?? null ) ), $got['refused'], 'refused() holds the refusal once, with its kind, its code and the text of the answer' );
		self::assertNull( $got['whole'], 'nothing overwritten: post has no whole writer, not the class offered' );
		self::assertSame( array( self::PW, self::PW ), $got['of'] ?? null, 'nothing overwritten: post and page keep the writer of this plugin, not the class offered' );
		self::assertSame( self::CLASSES['attachment'], $got['whole_attachment'] ?? null, 'only post is concerned: attachment keeps the writer of this plugin, whole' );
		self::assertSame( array(), $got['refused_after_reset'], 'reset() forgets the refusal' );
	}

	/**
	 * Prüft: (the counted list, T7) every call of
	 * AB_MCP_Sync_Engine::writer() in the files of includes/sync, read
	 * token by token, by its file, the function it stands in and its second
	 * argument, the subtype (tokens without white space): those of
	 * this list and no other (a step remove, Z8b limit 10: boundary_out()
	 * font_out() and structure_out() with the subtype of the entry; written() asks for case
	 * 11 of the partial takeover whether a target created in the run has a
	 * writer; css_entry() of the copy whether anything here writes the
	 * additional CSS, a kind without subtypes, before it makes its empty entry; a line without a subtype answers as the others, and where it
	 * gets no writer the reference holds the entry back). Four give a substitute where the line names no
	 * subtype: writer_of() through subtype_in() (''), check_item() and
	 * planned_parents() (null), verdict() (''). '' and null answer from the
	 * whole kind where a kind is registered whole, and give no writer where
	 * it is registered by subtype: since Zweig 7 post, so a journal of post
	 * without a type has no writer (P-T5-5). W3 (T2-3, writer_of()) and
	 * B2 (planned_parents()) show two of them in behaviour, for the others
	 * this list holds the subtype each call asks.
	 * Sonst: a call added, or a subtype changed (?? 'page' for ?? ''), would
	 * give a line without a subtype the writer of another subtype (the
	 * page's), and nobody would see it.
	 */
	public function testEveryCallOfWriterInTheCoreIsCountedWithItsFunctionAndItsSubtypeAndFourGiveASubstitute(): void {
		$calls = self::calls_of_writer();
		$hint  = "\nA call of AB_MCP_Sync_Engine::writer() was added, removed or changed: enter it here and check its subtype (a line without one answers from the whole kind where the kind is registered whole, and gets no writer where it is registered by subtype, as post; a substitute other than '' or null gives it the writer of that subtype).\n" . var_export( $calls, true );
		self::assertSame(
			array(
				array( 'class-sync-copy.php', 'css_entry', "''" ),
				// Whether the writers of the menus and of the CSS write a row of a theme with a header image (both kinds are registered whole).
				array( 'class-sync-db-kinds.php', 'header_rows', "''" ),
				// Whether the writer of the options (registered whole) writes the logo.
				array( 'class-sync-engine.php', 'writes_logo', 'AB_MCP_Sync_Option_Schema::LOGO' ),
				array( 'class-sync-engine.php', 'writer_of', 'self::subtype_in($journal)' ),
				array( 'class-sync-engine.php', 'check_item', "\$item['subtype']??null" ),
				// The items a menu takes with it, before it goes and once the way back laid them in again.
				array( 'class-sync-engine.php', 'with_changed', "'nav_menu_item'" ),
				array( 'class-sync-engine.php', 'planned_parents', "\$one['subtype']??null" ),
				array( 'class-sync-engine.php', 'pending_named', "(string)\$one['subtype']" ),
				array( 'class-sync-engine.php', 'planned_by_rule', "(string)\$one['subtype']" ),
				array( 'class-sync-engine.php', 'boundary', "\$item['subtype']" ),
				array( 'class-sync-engine.php', 'boundary_out', "\$item['subtype']" ),
				array( 'class-sync-engine.php', 'with_whole', "'nav_menu_item'" ),
				array( 'class-sync-engine.php', 'run_post', '$subtype' ),
				array( 'class-sync-engine.php', 'pair_for_new', "\$item['subtype']" ),
				// Which types of forms have a writer that says where their messages go, and that of each line.
				array( 'class-sync-forms.php', 'mails', '$type' ),
				array( 'class-sync-forms.php', 'mails', '$type' ),
				// What of this site shows one of the site editor, asked of its writer before it goes into the trash.
				array( 'class-sync-out.php', 'users', '$post->post_type' ),
				// What of this site shows a menu, asked of its writer before it is taken out.
				array( 'class-sync-out.php', 'menu_shown', "'nav_menu'" ),
				// Whether anything writes the type of an entry taken out of the trash: where its plugin is off, its rows say whether it is as before.
				array( 'class-sync-out.php', 'returned', "\$now['row']['post_type']" ),
				// Whether this site writes the type of a post whose pair may name one made anew.
				array( 'class-sync-pickup.php', 'renews', '$subtype' ),
				// Whether this site reads popups as objects: where something writes them.
				array( 'class-sync-popups.php', 'on', 'self::POPUP' ),
				array( 'class-sync-post-writer.php', 'lets_back', '$type' ),
				array( 'class-sync-push.php', 'plan', "\$item['subtype']" ),
				array( 'class-sync-push.php', 'verdict', "(string)(\$entry['subtype']??'')" ),
				array( 'class-sync-push.php', 'font_out', "(string)\$entry['subtype']" ),
				array( 'class-sync-push.php', 'structure_out', "(string)\$entry['subtype']" ),
				array( 'class-sync-push.php', 'writer_rule', "(string)\$of['subtype']" ),
				array( 'class-sync-push.php', 'writers_rule', "(string)\$item['subtype']" ),
				// What a takeover of the choice writes, before the click (P2a of «Paaren»).
				array( 'class-sync-push.php', 'effect', "(string)\$item['subtype']" ),
				array( 'class-sync-single.php', 'written', '(string)$subtype' ),
				// Whether this site writes translations of TranslatePress, for the header of an order (registered whole).
				array( 'class-sync-translations.php', 'taken_here', "''" ),
				// Whether an entry of a type of its own goes here.
				array( 'class-sync-types.php', 'goes', '$type' ),
				// What the writer of such a type does beside writing over an entry.
				array( 'class-sync-types.php', 'can', '$type' ),
				// Whether AlphaBridge Pro writes the kind of an object here: of posts a type only Pro registers.
				array( 'class-sync-types.php', 'waits', "\$term?\$type:'wp_block'" ),
			),
			$calls,
			'the thirty-one calls, each in its function with the subtype it asks' . $hint
		);
		$substitute = array_values( array_filter( $calls, static fn( array $call ): bool => false !== strpos( $call[2], '??' ) || 0 === strpos( $call[2], 'self::subtype_in(' ) ) );
		self::assertSame( array( 'writer_of', 'check_item', 'planned_parents', 'verdict' ), array_column( $substitute, 1 ), 'four calls give a substitute for a missing subtype' . $hint );
	}

	/**
	 * Each call of AB_MCP_Sync_Engine::writer() in includes/sync/*.php (by
	 * that name in any file, by self:: or static:: in the file of the
	 * engine), in the order of the files and of the text: the file, the
	 * named function it stands in (a closure counts to its function) and
	 * the second argument, its tokens without white space and comments.
	 *
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	private static function calls_of_writer(): array {
		$out = array();
		foreach ( glob( dirname( __DIR__ ) . '/includes/sync/*.php' ) as $file ) {
			$base    = basename( $file );
			$tokens  = token_get_all( (string) file_get_contents( $file ) );
			$count   = count( $tokens );
			$depth   = 0;
			$within  = array();
			$pending = null;
			for ( $i = 0; $i < $count; $i++ ) {
				$token = $tokens[ $i ];
				$id    = is_array( $token ) ? $token[0] : $token;
				if ( T_FUNCTION === $id ) {
					$name    = self::next_token( $tokens, $i );
					$pending = is_array( $name ) && T_STRING === $name[0] ? $name[1] : $pending;
					continue;
				}
				if ( '{' === $id || T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id ) {
					++$depth;
					if ( null !== $pending ) {
						$within[] = array( $pending, $depth );
						$pending  = null;
					}
					continue;
				}
				if ( '}' === $id ) {
					if ( array() !== $within && end( $within )[1] === $depth ) {
						array_pop( $within );
					}
					--$depth;
					continue;
				}
				if ( ';' === $id && null !== $pending && array() === $within ) {
					$pending = null;
					continue;
				}
				if ( T_STRING !== $id || 'writer' !== $token[1] || '(' !== self::next_token( $tokens, $i ) ) {
					continue;
				}
				$colon = self::previous_index( $tokens, $i );
				if ( $colon < 0 || ! is_array( $tokens[ $colon ] ) || T_DOUBLE_COLON !== $tokens[ $colon ][0] ) {
					continue;
				}
				$at    = self::previous_index( $tokens, $colon );
				$class = $at >= 0 && is_array( $tokens[ $at ] ) ? ltrim( $tokens[ $at ][1], '\\' ) : '';
				if ( 'AB_MCP_Sync_Engine' !== $class && ! ( 'class-sync-engine.php' === $base && in_array( $class, array( 'self', 'static' ), true ) ) ) {
					continue;
				}
				$out[] = array( $base, array() === $within ? '' : end( $within )[0], self::second_argument( $tokens, $i ) );
			}
		}
		return $out;
	}

	/** The next token after $i that is no white space or comment, null for none. */
	private static function next_token( array $tokens, int $i ) {
		for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
			if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				return $tokens[ $j ];
			}
		}
		return null;
	}

	/** The index of the token before $i that is no white space or comment, -1 for none. */
	private static function previous_index( array $tokens, int $i ): int {
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( ! is_array( $tokens[ $j ] ) || ! in_array( $tokens[ $j ][0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				return $j;
			}
		}
		return -1;
	}

	/** The second argument of the call whose name stands at $i: its tokens without white space and comments, up to the comma or the closing parenthesis at its level. */
	private static function second_argument( array $tokens, int $i ): string {
		$level = 0;
		$arg   = 0;
		$text  = '';
		for ( $j = $i + 1; isset( $tokens[ $j ] ); $j++ ) {
			$token = $tokens[ $j ];
			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$piece = is_array( $token ) ? $token[1] : $token;
			if ( in_array( $piece, array( ')', ']', '}' ), true ) ) {
				--$level;
				if ( 0 === $level ) {
					break;
				}
			}
			if ( 1 === $level && ',' === $piece ) {
				++$arg;
				if ( 2 === $arg ) {
					break;
				}
				continue;
			}
			if ( 1 === $arg ) {
				$text .= $piece;
			}
			if ( in_array( $piece, array( '(', '[', '{' ), true ) || ( is_array( $token ) && in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$level;
			}
		}
		return $text;
	}

	/**
	 * Prüft: (T7-1, Zweig 7) as the engine loads, post is registered by its
	 * subtypes post and page, never whole: writer( 'post', 'post' ) and
	 * writer( 'post', 'page' ) are the class of this plugin,
	 * writer( 'post', 'wp_template' ) and writer( 'post', '' ) are null, and
	 * whole( 'post' ) is null.
	 * Sonst: with post registered whole, the class of this plugin would answer
	 * for every type of the kind post, also for the five types it no longer
	 * writes, and the core would refuse Pro's registration of them by
	 * subtype (ab_mcp_sync_writer_whole).
	 */
	public function testPostIsRegisteredBySubtypeAndNeverWhole(): void {
		$this->restore();
		self::assertSame( self::PW, AB_MCP_Sync_Engine::writer( 'post', 'post' ), 'post' );
		self::assertSame( self::PW, AB_MCP_Sync_Engine::writer( 'post', 'page' ), 'page' );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', 'wp_template' ), 'a type of Pro: no writer of this plugin' );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', '' ), 'no subtype: no whole kind answers' );
		self::assertNull( AB_MCP_Sync_Writers::whole( 'post' ), 'post is never registered whole' );
	}

	/**
	 * Prüft: a writer takes part in the seam «take out, lay in» (Z8b limits
	 * 10 and 15) only with take_out() and take_in() it can be called with
	 * statically, public and static (Codex on F6/F7, 8).
	 * Sonst: a take_in() of an instance or a private take_out() passes
	 * method_exists(): the object is taken out and its way back breaks.
	 */
	public function testAWriterTakesPartInTheSeamOnlyWithMethodsItCanBeCalledWithStatically(): void {
		self::assertFalse( AB_MCP_Sync_Engine::seam( SeamWriterOfTheCasesNotStatic::class, 'take_in' ), 'take_in() of an instance' );
		self::assertFalse( AB_MCP_Sync_Engine::seam( SeamWriterOfTheCasesNotStatic::class, 'take_out' ), 'a private take_out()' );
		self::assertFalse( AB_MCP_Sync_Engine::seam( null, 'take_out' ), 'no writer' );
		self::assertTrue( AB_MCP_Sync_Engine::seam( SeamWriterOfTheCases::class, 'take_in' ), 'public and static' );
		self::assertTrue( AB_MCP_Sync_Engine::seam( SeamWriterOfTheCases::class, 'take_out' ), 'public and static' );
	}

	/**
	 * Prüft: the answer of a way back that took a new object out says its
	 * pair is discarded only where the discard succeeded (Codex on F6/F7,
	 * 14); the rest of a way back without take_out() no longer claims that
	 * nothing is deleted in this version (13).
	 * Sonst: a failed discard is said to have succeeded, beside the error.
	 */
	public function testTheAnswerOfAWayBackThatTookANewObjectOutSaysItsPairIsDiscardedOnlyWhereItIs(): void {
		$said   = new \ReflectionMethod( AB_MCP_Sync_Engine::class, 'new_said' );
		$object = array( 'kind' => 'post' );
		$out    = array( 'backup' => array( array( 'file' => 'x' ) ) );
		self::assertStringContainsString( 'its pair is discarded', $said->invoke( null, $object, 7, $out, true ) );
		self::assertStringNotContainsString( 'discarded', $said->invoke( null, $object, 7, $out, false ), 'The discard failed: no word of it.' );
		self::assertStringNotContainsString( 'nothing is deleted in this version', $said->invoke( null, $object, 7, null ) );
	}
}
