<?php
/**
 * The rules of the plan of the writers (the seam, first step T3, U3):
 * AB_MCP_Sync_Push::verdict() asks the registration for the writer of the
 * kind and subtype of an entry, then the rule plan_lock() of that writer. An
 * entry of a kind without a writer is locked with the sentence of the core
 * (Z8d), also a kind of the engine whose writer is not registered (here
 * only), as draft or not; with the writers this plugin registers, each kind
 * gives the lock or the item it gave before its rule went to its writer: a
 * type the engine does not write, as draft, made by a run; term, menu,
 * menu_item, widget_area, custom_css and option by classes of this test
 * without rules (the rules of their writers, a taxonomy not written, a
 * kind of the structure as draft and a new widget area, additional CSS
 * or option, are tested in Pro).
 * A writer of menus registered without the rule exchange_lock() (T2-4, B2):
 * order() locks the menus of an exchange with the lock of the core.
 *
 * The registrations made as the engine loads are kept before each test and
 * put back after it (reflection), for the other tests of the process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Option_Schema;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Said;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
// post_write() empties the page cache only where the class is loaded: the
// test of the hook type_post_write() reads which (Codex round 7.1).
require_once dirname( __DIR__ ) . '/includes/class-page-cache.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/support/class-sync-run-option-wpdb.php';
require_once __DIR__ . '/support/class-sync-run-post-wpdb.php';

/** A writer of menus as another plugin may register it: none of the rules of the plan, so no exchange_lock() (T2-4). */
final class MenuWriterWithoutExchangeLock {
}

/** A writer of menus with the rule places() (places_last()): its answer is set by the case, after_holders() is never asked. */
final class MenuWriterThatMovesPlaces {
	/** @var array */
	public static $answer = array();

	public static function places( array $items ): array {
		return array() === $items ? array() : self::$answer;
	}

	public static function after_holders( array $items ): array {
		throw new \LogicException( 'A writer with places() is not asked for ' . count( $items ) . ' items.' );
	}
}

/** A class of this test in the place of the term writer, which is in Pro: no rule of the plan. */
final class TermWriterOfTheRules {
}

/** A class of this test in the place of the menu writer, which is in Pro: no rule of the plan. */
final class MenuWriterOfTheRules {
}

/** A class of this test in the place of the menu item writer, which is in Pro: no rule of the plan. */
final class MenuItemWriterOfTheRules {
}

/** A class of this test in the place of the widget area writer, which is in Pro: no rule of the plan. */
final class WidgetAreaWriterOfTheRules {
}

/** A class of this test in the place of the writer of the additional CSS, which is in Pro: no rule of the plan. */
final class CssWriterOfTheRules {
}

/** A class of this test in the place of the option writer, which is in Pro: no rule of the plan. */
final class OptionWriterOfTheRules {
}

/** The same as it writes the logo (AB_MCP_Sync_Engine::writes_logo()). */
final class OptionWriterOfTheLogo {
	public static function logo() {
		return true;
	}
}

/**
 * A subclass of the post writer as Pro has one (Zweig 7 of the move), whose
 * hooks of the plan, of the check before the first part and of the way back
 * of the row answer true, outside their contract (P-T4b-1), and whose hook
 * of post_write() names a cache of its own. Its types and taxonomies are
 * those of this plugin and one more each, names of this test, as a subclass
 * adds its own.
 */
final class PostWriterWithHooksOutOfContract extends \AB_MCP_Sync_Post_Writer {
	const TYPES      = array( 'post', 'page', 'ab_test_type' );
	const TAXONOMIES = array( 'category', 'post_tag', 'post_format', 'ab_test_taxonomy' );

	protected static function type_plan_lock( array $entry, callable $lock ) {
		return true;
	}

	protected static function type_precheck( array $prepared, $live_id, $live, $current ) {
		return true;
	}

	protected static function type_restore( $live_id, array $backup, array $current ) {
		return true;
	}

	protected static function type_post_write( $type ) {
		return array(
			'done'  => array( 'ab_test_cache' ),
			'whole' => false,
		);
	}
}

/**
 * A subclass of the post writer as Pro has one (Zweig 7 of the move), whose
 * hooks answer what a test sets (Codex round 7.1, the one check of the
 * contract of the four hooks): a hook without an answer set answers as in
 * this plugin. What a hook answered is kept for the test.
 */
final class PostWriterWithHookAnswers extends \AB_MCP_Sync_Post_Writer {
	/** @var array<string,callable> Hook => what it answers, from the arguments of the hook. */
	public static $answers = array();

	/** @var array<string,mixed> Hook => what it answered last. */
	public static $gave = array();

	protected static function type_plan_lock( array $entry, callable $lock ) {
		return isset( self::$answers['type_plan_lock'] ) ? self::$gave['type_plan_lock'] = ( self::$answers['type_plan_lock'] )( $entry, $lock ) : parent::type_plan_lock( $entry, $lock );
	}

	protected static function type_precheck( array $prepared, $live_id, $live, $current ) {
		return isset( self::$answers['type_precheck'] ) ? self::$gave['type_precheck'] = ( self::$answers['type_precheck'] )() : parent::type_precheck( $prepared, $live_id, $live, $current );
	}

	protected static function type_restore( $live_id, array $backup, array $current ) {
		return isset( self::$answers['type_restore'] ) ? self::$gave['type_restore'] = ( self::$answers['type_restore'] )() : parent::type_restore( $live_id, $backup, $current );
	}

	protected static function type_post_write( $type ) {
		return isset( self::$answers['type_post_write'] ) ? self::$gave['type_post_write'] = ( self::$answers['type_post_write'] )() : parent::type_post_write( $type );
	}
}

final class SyncPlanLockTest extends TestCase {

	/** The overrides of an entry of an object new on the staging site. */
	private const MADE = array( 'action' => 'create', 'result' => 'only_staging', 'live' => null, 'pair' => null );

	/** @var array|null The table as the engine registered it. */
	private $kept = null;

	protected function setUp(): void {
		$this->kept = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		PostWriterWithHookAnswers::$answers = array();
		PostWriterWithHookAnswers::$gave    = array();
	}

	/** What verdict() makes of a page changed on the staging site (SyncRunTest::entry()) with $over. */
	private static function verdict( array $over, bool $draft = false ) {
		$entry = array_merge(
			array(
				'n'       => 1,
				'kind'    => 'post',
				'subtype' => 'page',
				'result'  => 'changed_on_staging',
				'action'  => 'take_over',
				'staging' => array( 'ref' => '12' ),
				'live'    => array( 'ref' => '34' ),
				'pair'    => array( 'id' => 5 ),
			),
			$over
		);
		return ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'verdict' ) )->invoke( null, $entry, null, $draft, false );
	}

	/** Each kind of AB_MCP_Sync_Engine::WRITERS at f69155e, written out: a subtype it writes, its writer (term, menu, menu_item, widget_area, custom_css and option a class of this test: their writers are in Pro, registered by another plugin at the action). */
	public static function kinds(): array {
		return array(
			'post'        => array( 'post', 'page', 'AB_MCP_Sync_Post_Writer' ),
			'term'        => array( 'term', 'category', TermWriterOfTheRules::class ),
			'attachment'  => array( 'attachment', 'attachment', 'AB_MCP_Sync_Attachment_Writer' ),
			'menu'        => array( 'menu', '', MenuWriterOfTheRules::class ),
			'menu_item'   => array( 'menu_item', '', MenuItemWriterOfTheRules::class ),
			'widget_area' => array( 'widget_area', '', WidgetAreaWriterOfTheRules::class ),
			'custom_css'  => array( 'custom_css', '', CssWriterOfTheRules::class ),
			'option'      => array( 'option', '', OptionWriterOfTheRules::class ),
		);
	}

	#[DataProvider( 'kinds' )]
	public function testAKindWithoutAWriterIsLockedWithTheSentenceOfTheCore( string $kind, string $subtype, string $class ): void {
		$entry = array( 'kind' => $kind, 'subtype' => $subtype );
		$none  = array( 'locked' => array( 'n' => 1, 'kind' => $kind, 'subtype' => $subtype, 'action' => 'take_over', 'result' => 'changed_on_staging', 'reason' => 'The kind ' . $kind . ' is not written by a run of this version.', 'stage' => 'Z8d' ) );
		if ( isset( AB_MCP_Sync_Engine::WRITERS[ $kind ] ) ) {
			self::assertSame( array( $kind, 'update' ), array( self::verdict( $entry )['item']['kind'], self::verdict( $entry )['item']['op'] ), 'With the writers of this plugin.' );
		} else {
			self::assertSame( $none, self::verdict( $entry ), 'With the writers of this plugin, which no longer registers ' . $kind . '.' );
		}
		AB_MCP_Sync_Writers::reset();
		self::assertSame( $none, self::verdict( $entry ), 'No writer registered.' );
		self::assertSame( $none, self::verdict( $entry, true ), 'As draft: the registration is asked before the rule.' );
		foreach ( self::kinds() as list( $other, , $writer ) ) {
			if ( $other !== $kind ) {
				self::assertTrue( AB_MCP_Sync_Writers::register( $other, AB_MCP_Sync_Writers::WHOLE, $writer ), $other );
			}
		}
		self::assertSame( $none, self::verdict( $entry ), 'Every other kind registered.' );
		self::assertTrue( AB_MCP_Sync_Writers::register( $kind, AB_MCP_Sync_Writers::WHOLE, $class ) );
		self::assertSame( array( $kind, 'update' ), array( self::verdict( $entry )['item']['kind'], self::verdict( $entry )['item']['op'] ), 'Registered again.' );
	}

	/**
	 * Prüft: the plan takes the logo only where the writer of the options says
	 * that it writes it, and any other option with every writer of them.
	 * Sonst: an older AlphaBridge Pro stops its run at a logo whose row this
	 * site does not have, or writes one it cannot put back.
	 */
	public function testTheLogoIsPlannedOnlyWithAWriterThatSaysItWritesIt(): void {
		$logo = array( 'kind' => 'option', 'subtype' => '', 'staging' => array( 'ref' => AB_MCP_Sync_Option_Schema::LOGO ) );
		foreach ( array( OptionWriterOfTheRules::class => false, OptionWriterOfTheLogo::class => true ) as $class => $takes ) {
			AB_MCP_Sync_Writers::reset();
			self::assertTrue( AB_MCP_Sync_Writers::register( 'option', AB_MCP_Sync_Writers::WHOLE, $class ) );
			$is = self::verdict( $logo );
			self::assertSame( $takes ? 'update' : 'The kind option is not written by a run of this version.', $is['item']['op'] ?? $is['locked']['reason'], $class );
			self::assertSame( 'update', self::verdict( array( 'staging' => array( 'ref' => 'blogname' ) ) + $logo )['item']['op'] ?? null, $class );
		}
	}

	public function testThePlanAsksTheWriterOfTheSubtypeOfAnEntry(): void {
		// Only here: post with post and page (D2), a kind registered by subtype.
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page' ), 'AB_MCP_Sync_Post_Writer' ) );
		self::assertSame( array( 'post', 'page', 'update' ), array_values( array_intersect_key( self::verdict( array() )['item'], array_flip( array( 'kind', 'subtype', 'op' ) ) ) ) );
		$block = self::verdict( array( 'subtype' => 'wp_block' ) );
		self::assertSame( array( 'The kind post is not written by a run of this version.', 'Z8d' ), array( $block['locked']['reason'], $block['locked']['stage'] ) );
	}

	/**
	 * Case => the overrides of the entry, as draft, and what verdict() gave
	 * before the rules went to the writers: the item (kind, op) or the lock
	 * (its reason or a part of it, its stage).
	 */
	public static function rules(): array {
		// Post is registered by its subtypes post and page (Zweig 7): a type the
		// writers of this plugin do not write has no writer, the core locks it.
		$cases = array(
			'a page'                    => array( array(), false, array( 'item' => array( 'post', 'update' ) ) ),
			'a new page as draft'       => array( self::MADE, true, array( 'item' => array( 'post', 'create' ) ) ),
			'a type it does not write'  => array( array( 'subtype' => 'product' ), false, array( 'locked' => array( 'The kind post is not written by a run of this version.', 'Z8d' ) ) ),
			'a category'                => array( array( 'kind' => 'term', 'subtype' => 'category' ), false, array( 'item' => array( 'term', 'update' ) ) ),
			'an attachment'             => array( array( 'kind' => 'attachment', 'subtype' => 'attachment' ), false, array( 'item' => array( 'attachment', 'update' ) ) ),
			'an attachment as draft'    => array( array( 'kind' => 'attachment', 'subtype' => 'attachment' ), true, array( 'locked' => array( 'An attachment has no status draft: leave it out of as_draft.', null ) ) ),
		);
		// The structure of the site (branch 11): each kind an item, a new menu
		// and a new menu item too. Each kind as draft, and a new widget area,
		// additional CSS or option, are locked by the rules of their writers,
		// which are in Pro: tested there.
		foreach ( array( 'menu' => true, 'menu_item' => true, 'widget_area' => false, 'custom_css' => false, 'option' => false ) as $kind => $made ) {
			$entry          = array( 'kind' => $kind, 'subtype' => '' );
			$cases[ $kind ] = array( $entry, false, array( 'item' => array( $kind, 'update' ) ) );
			if ( $made ) {
				$cases[ 'a new ' . $kind ] = array( self::MADE + $entry, false, array( 'item' => array( $kind, 'create' ) ) );
			}
		}
		return $cases;
	}

	#[DataProvider( 'rules' )]
	public function testWithTheWritersOfThisPluginEachKindGivesTheLockOrTheItemOfBefore( array $over, bool $draft, array $want ): void {
		$kind = $over['kind'] ?? null;
		if ( in_array( $kind, array( 'term', 'menu', 'menu_item', 'widget_area', 'custom_css', 'option' ), true ) ) {
			// This plugin no longer registers these kinds, another plugin
			// registers their writers at the action ab_mcp_sync_writers: a
			// class of this test without rules in their place, the rules of
			// their writers are tested in Pro (tearDown() puts the table back).
			self::assertTrue( AB_MCP_Sync_Writers::register( $kind, AB_MCP_Sync_Writers::WHOLE, self::kinds()[ $kind ][2] ) );
		}
		$got = self::verdict( $over, $draft );
		self::assertSame( array_keys( $want ), array_keys( (array) $got ) );
		if ( isset( $want['item'] ) ) {
			self::assertSame( array( $want['item'][0], $want['item'][1], $draft ), array( $got['item']['kind'], $got['item']['op'], $got['item']['as_draft'] ) );
			return;
		}
		self::assertStringContainsString( $want['locked'][0], $got['locked']['reason'] );
		self::assertSame( $want['locked'][1], $got['locked']['stage'] );
	}

	/**
	 * Prüft: (T2-4, B2) menu registered whole by a writer without the rule
	 * exchange_lock() (MenuWriterWithoutExchangeLock), the other kinds by the
	 * writers of this plugin: of three menus of a run, the two that take each
	 * other's position are locked by order(), each with the lock of the core
	 * AB_MCP_Sync_Kinds::lock( 'menu', 'position_exchange' ), and neither is
	 * left among the items to write; the third goes on.
	 * Sonst: an exchange of positions would write one menu halfway.
	 */
	public function testTwoMenusThatTakeEachOthersPositionAreLockedByTheLockOfTheCoreWhereTheirWriterHasNoRuleForIt(): void {
		AB_MCP_Sync_Writers::reset();
		foreach ( AB_MCP_Sync_Engine::WRITERS as $kind => $class ) {
			self::assertTrue( AB_MCP_Sync_Writers::register( $kind, AB_MCP_Sync_Writers::WHOLE, $class ), $kind );
		}
		// This plugin no longer registers menu: the writer of this test, as
		// another plugin may register one at the action ab_mcp_sync_writers.
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu', AB_MCP_Sync_Writers::WHOLE, MenuWriterWithoutExchangeLock::class ) );
		self::assertSame( array( AB_MCP_Sync_Writers::WHOLE => MenuWriterWithoutExchangeLock::class ), AB_MCP_Sync_Writers::all()['menu'], 'The writer of this test answers for menu.' );
		$menu = static fn( string $ref, array $after = array() ): array => array( 'kind' => 'menu', 'subtype' => 'nav_menu', 'op' => 'update', 'staging_ref' => $ref, 'action' => 'take_over', 'refs' => array(), 'menu_after' => $after );
		$got  = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'order' ) )->invoke( null, array( 1 => $menu( '5', array( 2 ) ), 2 => $menu( '6', array( 1 ) ), 3 => $menu( '7' ) ), '' );
		self::assertSame( array( 3 ), array_keys( $got['items'] ), 'Neither menu of the exchange is left to write; the other menu goes on.' );
		$core = AB_MCP_Sync_Kinds::lock( 'menu', 'position_exchange' );
		$want = array();
		foreach ( array( 1, 2 ) as $n ) {
			$want[] = array( $n, 'menu', 'nav_menu', 'take_over', '', AB_MCP_Sync_Said::text( (string) $core['reason'] ) . ' (menu:position_exchange)', $core['stage'] );
		}
		self::assertSame( $want, array_map( static fn( array $one ): array => array( $one['n'], $one['kind'], $one['subtype'], $one['action'], $one['result'], $one['reason'], $one['stage'] ), $got['locked'] ), 'Both locked with the lock of the core.' );
	}

	/**
	 * Prüft: places_last() with a writer of menus that has the rule places().
	 * A new menu (1) is made without its positions, a step of its own (p1)
	 * sets them after its item (2), then the menu of this site that gives the
	 * position up (3), then what goes out of that one (4), which waits for p1.
	 * Sonst: a visitor sees the position without a menu or with an empty one.
	 */
	public function testTheStepsThatMoveAPositionComeAfterTheItemsAndBeforeWhatGoesOut(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu', AB_MCP_Sync_Writers::WHOLE, MenuWriterThatMovesPlaces::class ) );
		$moves                             = array( 'gives' => array( 'top' => '5' ), 'hands' => array(), 'gets' => array() );
		MenuWriterThatMovesPlaces::$answer = array(
			'last' => array( 1 => array( 'after' => array( 2 ), 'moves' => array() ), 3 => array( 'after' => array( 1 ), 'moves' => $moves ) ),
			'out'  => array( 4 => array( 1 ) ),
		);
		$items = self::items_of_a_move();
		self::assertTrue( ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'moves_places' ) )->invoke( null, $items ) );
		$got = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'places_last' ) )->invoke( null, $items, 'quelle' );
		self::assertSame( array( 1, 2, 'p1', 3, 4 ), array_keys( $got ) );
		self::assertSame( array( array(), array( 1 ), array( 1, 2 ), array( 'p1' ), array( 'p1' ) ), array_column( $got, 'depends_on' ) );
		self::assertSame( array( true, 'attach', 'menu', 1, $moves ), array( $got[1]['places_later'], $got['p1']['op'], $got['p1']['kind'], $got['p1']['attach_of'], $got[3]['places'] ) );
	}

	/**
	 * Prüft: with a writer of menus without the rule places(), as an older
	 * AlphaBridge Pro registers it, the plan is the one of before: the items
	 * stay in their order, no step is added, and after_holders() orders them.
	 * Sonst: a new menu of that writer never gets its position.
	 */
	public function testWithAWriterThatDoesNotMovePlacesThePlanIsTheOneOfBefore(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'menu', AB_MCP_Sync_Writers::WHOLE, MenuWriterWithoutExchangeLock::class ) );
		$items = self::items_of_a_move();
		self::assertFalse( ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'moves_places' ) )->invoke( null, $items ) );
		self::assertSame( $items, ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'places_last' ) )->invoke( null, $items, 'quelle' ) );
	}

	/**
	 * Prüft: pages_end() waits after a position moved only with a writer that
	 * hands it over in one write (places()). With one that has the menu of
	 * before give it up first, as an older AlphaBridge Pro does, the next step
	 * follows at once. Sonst: a visitor sees no menu there for two seconds more.
	 */
	public function testAPositionGivenUpFirstIsNotWaitedFor(): void {
		$ends  = new ReflectionMethod( AB_MCP_Sync_Engine::class, 'pages_end' );
		$takes = static function ( string $w, array $moved ) use ( $ends ): float {
			$from = microtime( true );
			$ends->invoke( null, $w, $moved );
			return microtime( true ) - $from;
		};
		$moved = array( array( 'part' => 'location:top' ) );
		self::assertLessThan( 1.0, $takes( MenuWriterWithoutExchangeLock::class, $moved ) );
		self::assertLessThan( 1.0, $takes( MenuWriterThatMovesPlaces::class, array() ) );
		self::assertGreaterThan( 1.5, $takes( MenuWriterThatMovesPlaces::class, $moved ) );
	}

	/** The items of a plan, ordered: a new menu, its item, a menu of this site, an item of that one that goes out. */
	private static function items_of_a_move(): array {
		$one = static fn( int $n, string $kind, string $op, array $depends = array() ): array => array( 'n' => $n, 'kind' => $kind, 'subtype' => 'menu' === $kind ? 'nav_menu' : '', 'op' => $op, 'staging_ref' => (string) ( 4 + $n ), 'live_ref' => 'create' === $op ? null : (string) ( 40 + $n ), 'action' => 'take_over', 'staging_hash' => 'h', 'depends_on' => $depends );
		return array( 1 => $one( 1, 'menu', 'create' ), 2 => $one( 2, 'menu_item', 'create', array( 1 ) ), 3 => $one( 3, 'menu', 'update' ), 4 => $one( 4, 'menu_item', 'remove' ) );
	}

	/** The two answers of the class of this plugin to a type it does not write (T7-3): the rule of the plan and the target of a step. */
	public static function refusals(): array {
		return array(
			'plan_lock()' => array( 'plan_lock' ),
			'target_of()' => array( 'target_of' ),
		);
	}

	/**
	 * Prüft: (T7-3, Zweig 7, Z2) the class of this plugin, registered here
	 * for wp_template, refuses the type by its own types (TYPES: post and
	 * page): its rule plan_lock() locks the entry with the sentence of the
	 * types and the stage Z8d, target_of() refuses the line with
	 * post:other_kind. Every other check passes: the theme of the template
	 * is the active one here (else post:theme_mismatch locks first) and the
	 * line is complete (else post:content_missing refuses after the type).
	 * Sonst: as soon as anyone registers the class of this plugin for a type
	 * of Pro, this plugin alone would plan and write it.
	 */
	#[DataProvider( 'refusals' )]
	public function testTheClassOfThisPluginRegisteredForATypeOfProRefusesItByItsTypes( string $rule ): void {
		$wpdb    = $GLOBALS['wpdb'] ?? null;
		$options = $GLOBALS['ab_test_options'];
		$theme   = (string) get_stylesheet();
		// The active theme, as WordPress and the option row name it.
		$GLOBALS['wpdb']                          = new SyncRunOptionWpdb();
		$GLOBALS['ab_test_options']['stylesheet'] = $theme;
		try {
			AB_MCP_Sync_Writers::reset();
			self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_template' ), 'AB_MCP_Sync_Post_Writer' ) );
			$w = AB_MCP_Sync_Engine::writer( 'post', 'wp_template' );
			self::assertSame( 'AB_MCP_Sync_Post_Writer', $w, 'The class of this plugin answers for wp_template here.' );
			if ( 'plan_lock' === $rule ) {
				$got = self::verdict( array( 'subtype' => 'wp_template', 'staging' => array( 'ref' => '12', 'identity' => array( 'post_type' => 'wp_template', 'post_name' => 'index', 'theme' => $theme ) ) ) );
				self::assertSame(
					array( 'The engine of the kind post writes the types post, page; the type wp_template waits for its field schema.', 'Z8d' ),
					array( $got['locked']['reason'] ?? null, $got['locked']['stage'] ?? null ),
					'Locked by the types of the class: ' . json_encode( $got )
				);
				return;
			}
			$row  = array(
				'post_author'           => '0',
				'post_date'             => '2026-10-01 10:00:00',
				'post_date_gmt'         => '2026-10-01 10:00:00',
				'post_content'          => 'Hello.',
				'post_title'            => 'Index',
				'post_excerpt'          => '',
				'post_status'           => 'publish',
				'comment_status'        => 'closed',
				'ping_status'           => 'closed',
				'post_password'         => '',
				'post_name'             => 'index',
				'post_content_filtered' => '',
				'post_parent'           => '0',
				'menu_order'            => '0',
				'post_type'             => 'wp_template',
				'post_mime_type'        => '',
			);
			$line = array(
				'kind'     => 'post',
				'ref'      => '12',
				'identity' => array( 'post_type' => 'wp_template', 'post_name' => 'index', 'theme' => $theme ),
				'status'   => 'z8',
				'locks'    => array(),
				'hash'     => str_repeat( 'a', 64 ),
				'refs'     => array(),
				'form'     => array(
					'canon' => AB_MCP_Sync_Canon::VERSION,
					'kind'  => 'post',
					'row'   => array( 'post_status' => 'publish', 'post_title' => 'Index' ),
					'meta'  => array(),
					'terms' => array( '~set' => array() ),
				),
				'content'  => array( 'row' => $row, 'meta' => array(), 'terms' => array( array( 'name' => $theme, 'slug' => $theme, 'taxonomy' => 'wp_theme', 'term_id' => 4, 'term_order' => 0 ) ) ),
			);
			$ctx  = array(
				'map'       => array( 'post' => array(), 'term' => array() ),
				'addresses' => array( 'https://staging.example.com' => 'https://www.example.com' ),
				'routes'    => null,
				'now'       => 1700000000,
				'users'     => array(),
			);
			$got  = $w::target_of( $line, array( 'op' => 'update', 'live_ref' => '34', 'as_draft' => false ), $ctx );
			self::assertTrue( is_wp_error( $got ), 'Refused, not prepared: ' . ( is_array( $got ) ? 'a target of type ' . ( $got['type'] ?? '?' ) : gettype( $got ) ) );
			self::assertSame( 'ab_mcp_sync_locked', $got->get_error_code(), $got->get_error_message() );
			self::assertSame( 'post:other_kind', $got->get_error_data()['lock']['key'] ?? null, $got->get_error_message() );
		} finally {
			$GLOBALS['wpdb']            = $wpdb;
			$GLOBALS['ab_test_options'] = $options;
		}
	}

	/**
	 * The ways back of the class of this plugin into a post of a type it
	 * does not write (T7-3 on the way back; Codex R3, R3-1): the way in,
	 * the type of the backup (null: the backup holds none), the type of the
	 * row here.
	 */
	public static function wayBacks(): array {
		return array(
			'restore_row(), backup and row a navigation'                       => array( 'restore_row', 'wp_navigation', 'wp_navigation' ),
			'restore_row(), the row here a navigation'                         => array( 'restore_row', 'post', 'wp_navigation' ),
			'restore_part() of a meta key, backup and row a navigation'        => array( 'restore_part', 'wp_navigation', 'wp_navigation' ),
			'restore_part() of a meta key, a number as the type of the backup' => array( 'restore_part', 5, 'post' ),
			'restore_part() of a meta key, a backup without its type'          => array( 'restore_part', null, 'post' ),
			'restore_right() of the row, backup and row a navigation'          => array( 'restore_right', 'wp_navigation', 'wp_navigation' ),
		);
	}

	/**
	 * Prüft: (T7-3 on the way back, Zweig 7, Z2; Codex R3, R3-1) the class
	 * of this plugin, registered here for wp_navigation, puts nothing back
	 * of a post whose backup or row here is of a type it does not write:
	 * restore_row() and restore_part() leave the part with the sentence of
	 * the types, restore_right() answers with it; the row and the meta stay
	 * as they are (no wp_update_post(), no UPDATE of the meta). Fail closed:
	 * a backup whose type is a number, or that holds none, is left the same
	 * way (the sentence names the number, or no type).
	 * Sonst: a way back led by the class of this plugin for a type of Pro
	 * would put a navigation back by the rules of a post, a page whose row
	 * became a navigation as well, and a backup without its type would pass.
	 */
	#[DataProvider( 'wayBacks' )]
	public function testTheClassOfThisPluginPutsNothingBackOfAPostOfATypeItDoesNotWrite( string $entry, $backup_type, string $here ): void {
		$wpdb    = $GLOBALS['wpdb'] ?? null;
		$can     = $GLOBALS['ab_test_can'] ?? null;
		$updated = array_key_exists( 'ab_test_updated', $GLOBALS ) ? $GLOBALS['ab_test_updated'] : null;
		$row              = self::stored_post();
		$row['post_type'] = $here;
		$db               = new SyncRunPostWpdb();
		$db->rows[12]     = $row;
		$db->meta[12]     = array( array( 'meta_id' => 1, 'meta_key' => 'note', 'meta_value' => 'now' ) );
		$GLOBALS['wpdb']            = $db;
		$GLOBALS['ab_test_can']     = static fn(): bool => true;
		$GLOBALS['ab_test_updated'] = array();
		try {
			AB_MCP_Sync_Writers::reset();
			self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page', 'wp_navigation' ), 'AB_MCP_Sync_Post_Writer' ) );
			$w = AB_MCP_Sync_Engine::writer( 'post', 'wp_navigation' );
			self::assertSame( 'AB_MCP_Sync_Post_Writer', $w, 'The class of this plugin answers for wp_navigation here.' );
			$now = $w::current( 12 );
			self::assertIsArray( $now, is_wp_error( $now ) ? $now->get_error_message() : 'The post is read.' );
			// The backup: the post before the step, another title and another
			// value of the key, of the type of the case (none where null).
			$backup                      = $now;
			$backup['row']['post_title'] = 'Before';
			$backup['meta'][0]['value']  = 'before';
			unset( $backup['row']['post_type'] );
			if ( null !== $backup_type ) {
				$backup['row']['post_type'] = $backup_type;
			}
			$named    = in_array( $backup_type, array( 'post', 'page' ), true ) ? $here : ( null === $backup_type ? '' : (string) $backup_type );
			$sentence = 'The engine of the kind post writes the types post, page; the type ' . $named . ' waits for its field schema.';
			if ( 'restore_right' === $entry ) {
				self::assertSame( $sentence, $w::restore_right( 'row', 12, $backup, $now ), 'The answer is the sentence of the types, before any right.' );
			} else {
				$got = 'restore_row' === $entry
					? $w::restore_row( 12, $backup['row'], $w::row_hash( $backup['row'] ), $w::row_hash( $now['row'] ), 1800000000 )
					: $w::restore_part( 'meta:note', 12, $backup, $w::meta_hash( array( 'now' ) ), 1800000000 );
				self::assertSame(
					array(
						'state' => 'left',
						'note'  => $sentence,
					),
					$got,
					'Left with the sentence of the types: ' . ( is_wp_error( $got ) ? $got->get_error_message() : json_encode( $got ) )
				);
			}
			self::assertSame( array(), $GLOBALS['ab_test_updated'], 'No row is put back (wp_update_post()).' );
			self::assertSame( 'now', $db->meta[12][0]['meta_value'], 'No meta is put back.' );
		} finally {
			$GLOBALS['wpdb']        = $wpdb;
			$GLOBALS['ab_test_can'] = $can;
			if ( null === $updated ) {
				unset( $GLOBALS['ab_test_updated'] );
			} else {
				$GLOBALS['ab_test_updated'] = $updated;
			}
		}
	}

	/**
	 * Prüft: (D-C1 of Prüfstelle 2 of Zweig 7 on R3-1; decision of the
	 * steering 08.12.2026 23:11:41) a part of a post whose type cannot be
	 * read (post_type_of() null: the database answers no query) ends as
	 * the read of the post ends: restore_part() of the class of this plugin
	 * gives the error of current(), and the engine leaves the part unclear
	 * with the sentence of a row that could not be read (Try again), as
	 * before R3-1; nothing is written.
	 * Sonst: a read error on the way back would end as left with the
	 * sentence of the types and no type in it, and could not be tried
	 * again.
	 */
	public function testAPartOfAPostWhoseTypeCannotBeReadEndsUnclearWithTheSentenceOfTheRead(): void {
		$wpdb    = $GLOBALS['wpdb'] ?? null;
		$updated = array_key_exists( 'ab_test_updated', $GLOBALS ) ? $GLOBALS['ab_test_updated'] : null;
		// A database that answers no query (a lost connection).
		$db = new class() {
			public $prefix             = 'wp_';
			public $posts              = 'wp_posts';
			public $postmeta           = 'wp_postmeta';
			public $terms              = 'wp_terms';
			public $term_taxonomy      = 'wp_term_taxonomy';
			public $term_relationships = 'wp_term_relationships';
			public $options            = 'wp_options';
			public $last_error         = '';
			public $last_result        = array();
			/** @var string[] */
			public $asked = array();

			public function prepare( $query, ...$args ) {
				return ( new \AbTestSyncWpdb() )->prepare( $query, ...$args );
			}

			public function query( $sql ) {
				$this->asked[]     = (string) $sql;
				$this->last_result = array();
				$this->last_error  = 'Lost connection to server during query';
				return false;
			}
		};
		$GLOBALS['wpdb']            = $db;
		$GLOBALS['ab_test_updated'] = array();
		$backup                     = array(
			'row'   => array( 'post_type' => 'post' ),
			'meta'  => array( array( 'meta_id' => 1, 'key' => 'note', 'value' => 'before' ) ),
			'terms' => array(),
		);
		$sentence                   = 'A row of the post 12 could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause.';
		try {
			$got = \AB_MCP_Sync_Post_Writer::restore_part( 'meta:note', 12, $backup, \AB_MCP_Sync_Post_Writer::meta_hash( array( 'before' ) ), 1800000000 );
			self::assertSame( array( 'ab_mcp_sync_rows_unread', $sentence ), is_wp_error( $got ) ? array( $got->get_error_code(), $got->get_error_message() ) : array( null, json_encode( $got ) ), 'restore_part() gives the error of the read of the post.' );
			$engine = new ReflectionMethod( AB_MCP_Sync_Engine::class, 'restore_part' );
			$part   = $engine->invoke( null, array( 'part' => 'meta:note' ), 12, $backup, \AB_MCP_Sync_Post_Writer::meta_hash( array( 'before' ) ), 'AB_MCP_Sync_Post_Writer' );
			self::assertSame(
				array(
					'state' => 'unclear',
					'note'  => $sentence,
				),
				$part,
				'The engine leaves the part unclear with the sentence of the read: ' . json_encode( $part )
			);
			self::assertSame( array(), $GLOBALS['ab_test_updated'], 'No row is put back (wp_update_post()).' );
			self::assertSame( array(), preg_grep( '/^\s*(UPDATE|INSERT|DELETE|REPLACE)\b/i', $db->asked ), 'Nothing is written: ' . json_encode( $db->asked ) );
		} finally {
			$GLOBALS['wpdb'] = $wpdb;
			if ( null === $updated ) {
				unset( $GLOBALS['ab_test_updated'] );
			} else {
				$GLOBALS['ab_test_updated'] = $updated;
			}
		}
	}

	/**
	 * Phase 7 of a post by the class of this plugin (T7-3 in phase 7; Codex
	 * R3, R3-1): its type, the class that empties its caches, and whether
	 * the page cache of the whole site goes.
	 */
	public static function phaseSevens(): array {
		return array(
			'a global style, the class of this plugin registered for it' => array( 'wp_global_styles', 'AB_MCP_Sync_Post_Writer', true ),
			'an attachment, by its writer through this class'           => array( 'attachment', 'AB_MCP_Sync_Attachment_Writer', false ),
		);
	}

	/**
	 * Prüft: (T7-3 in phase 7, Zweig 7, Z2; Codex R3, R3-1) post_write() of
	 * the class of this plugin, registered here for wp_global_styles,
	 * empties the page cache of the whole site after a global style, a type
	 * it does not write (as after an answer of its hook outside the
	 * contract); an attachment, whose writer empties its caches through this
	 * class, empties the page cache of the post (the type attachment passes
	 * the check of the types).
	 * Sonst: the class of this plugin registered for the global styles would
	 * empty the page cache of their post alone, and other pages would show
	 * the old styles; or every attachment would empty the whole site.
	 */
	#[DataProvider( 'phaseSevens' )]
	public function testPhaseSevenOfTheClassOfThisPluginEmptiesTheWholeSiteAfterATypeItDoesNotWrite( string $type, string $by, bool $site ): void {
		$wpdb             = $GLOBALS['wpdb'] ?? null;
		$row              = self::stored_post();
		$row['post_type'] = $type;
		$db               = new SyncRunPostWpdb();
		$db->rows[12]     = $row;
		$GLOBALS['wpdb']  = $db;
		try {
			AB_MCP_Sync_Writers::reset();
			self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page', 'wp_global_styles' ), 'AB_MCP_Sync_Post_Writer' ) );
			if ( 'attachment' !== $type ) {
				self::assertSame( $by, AB_MCP_Sync_Engine::writer( 'post', $type ), 'The class of this plugin answers for ' . $type . ' here.' );
			}
			$done = $by::post_write( 12 );
			self::assertSame( array( $site, ! $site ), array( in_array( 'page_cache_site', $done, true ), in_array( 'page_cache', $done, true ) ), 'The page cache of the whole site (or of the post): ' . json_encode( $done ) );
		} finally {
			$GLOBALS['wpdb'] = $wpdb;
		}
	}

	/**
	 * Prüft: (P-T4b-1, Zweig 7 of the move) an answer of a hook of a subclass
	 * outside its contract refuses, fail closed, with post:lock_unread and
	 * the sentence of a lock this version does not read, and the data of the
	 * refusal name the hook and the type of its answer: true from
	 * type_plan_lock() locks the entry in the plan, true from
	 * type_precheck() refuses the check before the first part, true from
	 * type_restore() refuses the way back of the row. Each hook is asked of
	 * the class the core asks (static::), as are its types in the sentence
	 * of the plan and its taxonomies whose caches post_write() empties;
	 * post_write() empties what its hook names (P-T4b-2, P-T4b-3).
	 * Sonst: a subclass whose hook answers true would pass the plan, the
	 * check before the first part or the way back of the row unchecked.
	 */
	public function testAnAnswerOfAHookOfASubclassOutsideItsContractRefusesAndEachHookIsAskedOfTheSubclass(): void {
		$wpdb    = $GLOBALS['wpdb'] ?? null;
		$can     = $GLOBALS['ab_test_can'] ?? null;
		$deletes = array_key_exists( 'ab_test_cache_deletes', $GLOBALS ) ? $GLOBALS['ab_test_cache_deletes'] : null;
		$w       = PostWriterWithHooksOutOfContract::class;
		$hook    = static fn( $got ) => is_wp_error( $got ) ? ( $got->get_error_data()['hook'] ?? null ) : null;
		$key     = static fn( $got ) => is_wp_error( $got ) ? ( $got->get_error_data()['lock']['key'] ?? null ) : null;
		$GLOBALS['wpdb']        = new SyncRunOptionWpdb();
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		try {
			AB_MCP_Sync_Writers::reset();
			self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'page', 'wp_block' ), $w ) );
			// The plan: true from type_plan_lock() locks the entry.
			$got = self::verdict( array() );
			self::assertIsArray( $got, 'An answer of the plan: ' . gettype( $got ) );
			self::assertArrayHasKey( 'locked', $got, 'Locked, not planned: ' . json_encode( $got ) );
			self::assertStringContainsString( '(post:lock_unread): ', (string) $got['locked']['reason'] );
			self::assertStringContainsString( 'The object of the staging site carries a lock this version does not read.', (string) $got['locked']['reason'] );
			self::assertSame( array( 'name' => 'type_plan_lock', 'answer' => 'boolean' ), $got['locked']['hook'] ?? null, 'The hook and the type of its answer.' );
			// The sentence of the types names the types of the subclass.
			$got = self::verdict( array( 'subtype' => 'wp_block' ) );
			self::assertSame(
				array( 'The engine of the kind post writes the types post, page, ab_test_type; the type wp_block waits for its field schema.', 'Z8d' ),
				array( $got['locked']['reason'] ?? null, $got['locked']['stage'] ?? null ),
				json_encode( $got )
			);
			// The check before the first part of a new page: true from
			// type_precheck() refuses.
			$line     = array(
				'kind'     => 'post',
				'ref'      => '12',
				'identity' => array( 'post_type' => 'page', 'post_name' => 'about', 'theme' => '' ),
				'status'   => 'z8',
				'locks'    => array(),
				'hash'     => str_repeat( 'a', 64 ),
				'refs'     => array(),
				'form'     => array(
					'canon' => AB_MCP_Sync_Canon::VERSION,
					'kind'  => 'post',
					'row'   => array( 'post_status' => 'publish', 'post_title' => 'About' ),
					'meta'  => array(),
					'terms' => array( '~set' => array() ),
				),
				'content'  => array(
					'row'   => array(
						'post_author'           => '0',
						'post_date'             => '2026-10-01 10:00:00',
						'post_date_gmt'         => '2026-10-01 10:00:00',
						'post_content'          => 'Hello.',
						'post_title'            => 'About',
						'post_excerpt'          => '',
						'post_status'           => 'publish',
						'comment_status'        => 'closed',
						'ping_status'           => 'closed',
						'post_password'         => '',
						'post_name'             => 'about',
						'post_content_filtered' => '',
						'post_parent'           => '0',
						'menu_order'            => '0',
						'post_type'             => 'page',
						'post_mime_type'        => '',
					),
					'meta'  => array(),
					'terms' => array(),
				),
			);
			$ctx      = array(
				'map'       => array( 'post' => array(), 'term' => array() ),
				'addresses' => array( 'https://staging.example.com' => 'https://www.example.com' ),
				'routes'    => null,
				'now'       => 1700000000,
				'users'     => array(),
			);
			$prepared = $w::target_of( $line, array( 'op' => 'create', 'live_ref' => null, 'as_draft' => false ), $ctx );
			self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
			$got = $w::precheck( $prepared, null, 1700000000 );
			self::assertTrue( is_wp_error( $got ), 'Refused, not passed: ' . var_export( $got, true ) );
			self::assertSame( 'post:lock_unread', $key( $got ), $got->get_error_message() );
			self::assertStringContainsString( 'The object of the staging site carries a lock this version does not read.', $got->get_error_message() );
			self::assertSame( array( 'name' => 'type_precheck', 'answer' => 'boolean' ), $hook( $got ) );
			// The way back of the row of a post whose row is the one the step
			// wrote: true from type_restore() refuses.
			$db              = new SyncRunPostWpdb();
			$db->rows[12]    = array(
				'ID'                    => 12,
				'post_author'           => '0',
				'post_date'             => '2026-10-01 10:00:00',
				'post_date_gmt'         => '2026-10-01 10:00:00',
				'post_content'          => 'Hello.',
				'post_title'            => 'Hello',
				'post_excerpt'          => '',
				'post_status'           => 'publish',
				'comment_status'        => 'closed',
				'ping_status'           => 'closed',
				'post_password'         => '',
				'post_name'             => 'hello',
				'to_ping'               => '',
				'pinged'                => '',
				'post_modified'         => '2026-10-01 10:00:00',
				'post_modified_gmt'     => '2026-10-01 10:00:00',
				'post_content_filtered' => '',
				'post_parent'           => '0',
				'guid'                  => '',
				'menu_order'            => '0',
				'post_type'             => 'post',
				'post_mime_type'        => '',
				'comment_count'         => '0',
			);
			$GLOBALS['wpdb'] = $db;
			$now             = $w::current( 12 );
			self::assertIsArray( $now, is_wp_error( $now ) ? $now->get_error_message() : 'The post is read.' );
			$backup               = $now['row'];
			$backup['post_title'] = 'Before';
			$got                  = $w::restore_row( 12, $backup, $w::row_hash( $backup ), $w::row_hash( $now['row'] ), 1800000000 );
			self::assertTrue( is_wp_error( $got ), 'Refused, not put back: ' . var_export( $got, true ) );
			self::assertSame( 'post:lock_unread', $key( $got ), $got->get_error_message() );
			self::assertSame( array( 'name' => 'type_restore', 'answer' => 'boolean' ), $hook( $got ) );
			// post_write(): the caches of the taxonomies of the subclass and
			// what its hook names.
			$GLOBALS['ab_test_cache_deletes'] = array();
			$done                             = $w::post_write( 12 );
			self::assertContains( 'ab_test_cache', $done, 'What the hook of the subclass names is emptied: ' . json_encode( $done ) );
			self::assertContains( 'ab_test_taxonomy_relationships:12', $GLOBALS['ab_test_cache_deletes'], 'The caches of the terms of each taxonomy of the subclass: ' . json_encode( $GLOBALS['ab_test_cache_deletes'] ) );
		} finally {
			$GLOBALS['wpdb']        = $wpdb;
			$GLOBALS['ab_test_can'] = $can;
			if ( null === $deletes ) {
				unset( $GLOBALS['ab_test_cache_deletes'] );
			} else {
				$GLOBALS['ab_test_cache_deletes'] = $deletes;
			}
		}
	}

	/** The post 12 here as SyncRunPostWpdb keeps it: what the way back of the row and post_write() read. */
	private static function stored_post(): array {
		return array(
			'ID'                    => 12,
			'post_author'           => '0',
			'post_date'             => '2026-10-01 10:00:00',
			'post_date_gmt'         => '2026-10-01 10:00:00',
			'post_content'          => 'Hello.',
			'post_title'            => 'Hello',
			'post_excerpt'          => '',
			'post_status'           => 'publish',
			'comment_status'        => 'closed',
			'ping_status'           => 'closed',
			'post_password'         => '',
			'post_name'             => 'hello',
			'to_ping'               => '',
			'pinged'                => '',
			'post_modified'         => '2026-10-01 10:00:00',
			'post_modified_gmt'     => '2026-10-01 10:00:00',
			'post_content_filtered' => '',
			'post_parent'           => '0',
			'guid'                  => '',
			'menu_order'            => '0',
			'post_type'             => 'post',
			'post_mime_type'        => '',
			'comment_count'         => '0',
		);
	}

	/** The target of a new page, complete (target_of() of the class $w): what precheck() is asked with. */
	private static function new_page( string $w ): array {
		$line     = array(
			'kind'     => 'post',
			'ref'      => '12',
			'identity' => array( 'post_type' => 'page', 'post_name' => 'about', 'theme' => '' ),
			'status'   => 'z8',
			'locks'    => array(),
			'hash'     => str_repeat( 'a', 64 ),
			'refs'     => array(),
			'form'     => array(
				'canon' => AB_MCP_Sync_Canon::VERSION,
				'kind'  => 'post',
				'row'   => array( 'post_status' => 'publish', 'post_title' => 'About' ),
				'meta'  => array(),
				'terms' => array( '~set' => array() ),
			),
			'content'  => array(
				'row'   => array(
					'post_author'           => '0',
					'post_date'             => '2026-10-01 10:00:00',
					'post_date_gmt'         => '2026-10-01 10:00:00',
					'post_content'          => 'Hello.',
					'post_title'            => 'About',
					'post_excerpt'          => '',
					'post_status'           => 'publish',
					'comment_status'        => 'closed',
					'ping_status'           => 'closed',
					'post_password'         => '',
					'post_name'             => 'about',
					'post_content_filtered' => '',
					'post_parent'           => '0',
					'menu_order'            => '0',
					'post_type'             => 'page',
					'post_mime_type'        => '',
				),
				'meta'  => array(),
				'terms' => array(),
			),
		);
		$ctx      = array(
			'map'       => array( 'post' => array(), 'term' => array() ),
			'addresses' => array( 'https://staging.example.com' => 'https://www.example.com' ),
			'routes'    => null,
			'now'       => 1700000000,
			'users'     => array(),
		);
		$prepared = $w::target_of( $line, array( 'op' => 'create', 'live_ref' => null, 'as_draft' => false ), $ctx );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : 'The target of the new page.' );
		return $prepared;
	}

	/**
	 * Case => what the hook type_plan_lock() answers, from the entry and the
	 * lock of verdict(), and the type of that answer where it is outside the
	 * contract (null: a lock as verdict() makes it, the answer as it is).
	 */
	public static function planLocks(): array {
		$set     = static fn( string $field, $value ): \Closure => static function ( array $entry, callable $lock ) use ( $field, $value ) {
			$held                     = $lock( 'Locked by the subclass.', 'Z8' );
			$held['locked'][ $field ] = $value;
			return $held;
		};
		$without = static fn( string $field ): \Closure => static function ( array $entry, callable $lock ) use ( $field ) {
			$held = $lock( 'Locked by the subclass.', 'Z8' );
			unset( $held['locked'][ $field ] );
			return $held;
		};
		return array(
			'a lock as verdict() makes it'      => array( static fn( array $entry, callable $lock ) => $lock( 'Locked by the subclass.', 'Z8' ), null ),
			'a lock with the stage null'        => array( static fn( array $entry, callable $lock ) => $lock( 'Locked by the subclass.' ), null ),
			'a lock without its fields (Codex)' => array( static fn() => array( 'locked' => array() ), 'array' ),
			'a lock without its number'         => array( $without( 'n' ), 'array' ),
			'a lock without its reason'         => array( $without( 'reason' ), 'array' ),
			'a lock without its stage'          => array( $without( 'stage' ), 'array' ),
			'a reason that is no text'          => array( $set( 'reason', 5 ), 'array' ),
			'a stage that is no text'           => array( $set( 'stage', 8 ), 'array' ),
			'a lock of another entry'           => array( $set( 'n', 2 ), 'array' ),
			'a lock of another kind'            => array( $set( 'kind', 'term' ), 'array' ),
			'a lock with a field more'          => array( $set( 'why', 'more' ), 'array' ),
			'a lock beside an item'             => array( static fn( array $entry, callable $lock ) => $lock( 'Locked by the subclass.', 'Z8' ) + array( 'item' => array( 'n' => 1 ) ), 'array' ),
			'an item of the plan'               => array( static fn() => array( 'item' => array( 'n' => 1, 'kind' => 'post', 'op' => 'update' ) ), 'array' ),
			'locked as a text'                  => array( static fn() => array( 'locked' => 'Locked.' ), 'array' ),
			'true'                              => array( static fn() => true, 'boolean' ),
			'a text'                            => array( static fn() => 'Locked.', 'string' ),
		);
	}

	/**
	 * Prüft: (Codex round 7.1, KLEIN 1; Zweig 7 of the move, the one check of
	 * the contract of the four hooks) plan_lock() takes from the hook
	 * type_plan_lock() of a subclass null or a lock as verdict() makes it
	 * ($lock: its fields, their types, this entry), as it is; any other
	 * answer, a lock without its fields first, locks the entry with the
	 * sentence of post:lock_unread as a lock of this entry, and its field
	 * hook names the hook and the type of the answer.
	 * Sonst: a lock without its number, reason or stage, or one of another
	 * entry, would stand in the plan as the subclass gave it.
	 */
	#[DataProvider( 'planLocks' )]
	public function testThePlanTakesFromTheHookOfASubclassOnlyALockAsTheCoreMakesIt( \Closure $answer, ?string $type ): void {
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'page' ), PostWriterWithHookAnswers::class ) );
		PostWriterWithHookAnswers::$answers['type_plan_lock'] = $answer;
		$got = self::verdict( array() );
		self::assertArrayHasKey( 'type_plan_lock', PostWriterWithHookAnswers::$gave, 'The hook of the subclass is asked.' );
		if ( null === $type ) {
			self::assertSame( PostWriterWithHookAnswers::$gave['type_plan_lock'], $got, 'A lock as verdict() makes it is the answer, as it is.' );
			return;
		}
		self::assertIsArray( $got, 'An answer of the plan: ' . gettype( $got ) );
		self::assertSame( array( 'locked' ), array_keys( $got ), 'Locked, and nothing beside: ' . json_encode( $got ) );
		self::assertSame( array( 1, 'post', 'page', 'take_over', 'changed_on_staging' ), array( $got['locked']['n'] ?? null, $got['locked']['kind'] ?? null, $got['locked']['subtype'] ?? null, $got['locked']['action'] ?? null, $got['locked']['result'] ?? null ), 'The lock of this entry: ' . json_encode( $got ) );
		self::assertStringContainsString( '(post:lock_unread): ', (string) ( $got['locked']['reason'] ?? '' ) );
		self::assertStringContainsString( 'The object of the staging site carries a lock this version does not read.', (string) ( $got['locked']['reason'] ?? '' ) );
		self::assertSame( AB_MCP_Sync_Kinds::lock( 'post', 'lock_unread' )['stage'], $got['locked']['stage'] ?? null, 'The stage of post:lock_unread.' );
		self::assertSame( array( 'name' => 'type_plan_lock', 'answer' => $type ), $got['locked']['hook'] ?? null, 'The hook and the type of its answer.' );
	}

	/**
	 * Case => what the hook type_precheck() answers, and the type of that
	 * answer where it is outside the contract (null: a refusal, the answer
	 * as it is).
	 */
	public static function prechecks(): array {
		return array(
			'a refusal'                    => array( static fn() => new \WP_Error( 'ab_mcp_sync_locked', 'Refused by the subclass.' ), null ),
			'true (Codex)'                 => array( static fn() => true, 'boolean' ),
			'false'                        => array( static fn() => false, 'boolean' ),
			'a text'                       => array( static fn() => 'Refused.', 'string' ),
			'a number'                     => array( static fn() => 0, 'integer' ),
			'a lock of the plan'           => array( static fn() => array( 'locked' => array( 'reason' => 'Refused.' ) ), 'array' ),
			'an object that is no refusal' => array( static fn() => new \stdClass(), 'object' ),
		);
	}

	/**
	 * Prüft: (Codex round 7.1; Zweig 7 of the move, the one check of the
	 * contract of the four hooks) precheck() takes from the hook
	 * type_precheck() of a subclass null or a WP_Error, the refusal as it
	 * is; any other answer, true first, refuses with post:lock_unread and the
	 * sentence of a lock this version does not read, and the data of the
	 * refusal name the hook and the type of the answer.
	 * Sonst: a subclass whose hook answers true or a lock of the plan would
	 * pass the check before the first part.
	 */
	#[DataProvider( 'prechecks' )]
	public function testTheCheckBeforeTheFirstPartTakesFromTheHookOfASubclassOnlyNullOrARefusal( \Closure $answer, ?string $type ): void {
		$wpdb = $GLOBALS['wpdb'] ?? null;
		$can  = $GLOBALS['ab_test_can'] ?? null;
		$GLOBALS['wpdb']        = new SyncRunOptionWpdb();
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		try {
			$w        = PostWriterWithHookAnswers::class;
			$prepared = self::new_page( $w );
			PostWriterWithHookAnswers::$answers['type_precheck'] = $answer;
			$got = $w::precheck( $prepared, null, 1700000000 );
			self::assertArrayHasKey( 'type_precheck', PostWriterWithHookAnswers::$gave, 'The hook of the subclass is asked.' );
			if ( null === $type ) {
				self::assertSame( PostWriterWithHookAnswers::$gave['type_precheck'], $got, 'The refusal of the hook is the answer, as it is.' );
				return;
			}
			self::assertTrue( is_wp_error( $got ), 'Refused, not passed: ' . var_export( $got, true ) );
			self::assertSame( 'post:lock_unread', $got->get_error_data()['lock']['key'] ?? null, $got->get_error_message() );
			self::assertStringContainsString( 'The object of the staging site carries a lock this version does not read.', $got->get_error_message() );
			self::assertSame( array( 'name' => 'type_precheck', 'answer' => $type ), $got->get_error_data()['hook'] ?? null, 'The hook and the type of its answer.' );
		} finally {
			$GLOBALS['wpdb']        = $wpdb;
			$GLOBALS['ab_test_can'] = $can;
		}
	}

	/**
	 * Case => what the hook type_restore() answers, the type of that answer
	 * where it is outside the contract (null: a state that leaves the row,
	 * the answer as it is), and the state the data name where the way back
	 * does not leave the row in it.
	 */
	public static function restores(): array {
		return array(
			'left with its note'         => array( array( 'state' => 'left', 'note' => 'Left by the subclass.' ), null, null ),
			'check_needed with its note' => array( array( 'state' => 'check_needed', 'note' => 'Check needed, said the subclass.' ), null, null ),
			'restored (Codex)'           => array( array( 'state' => 'restored', 'note' => 'ok' ), 'array', 'restored' ),
			'unchanged'                  => array( array( 'state' => 'unchanged' ), 'array', 'unchanged' ),
			'left without its note'      => array( array( 'state' => 'left' ), 'array', null ),
			'left with an empty note'    => array( array( 'state' => 'left', 'note' => '' ), 'array', null ),
			'a note that is no text'     => array( array( 'state' => 'check_needed', 'note' => 5 ), 'array', null ),
			'a state that is no text'    => array( array( 'state' => 1, 'note' => 'Left.' ), 'array', null ),
			'left with a field more'     => array( array( 'state' => 'left', 'note' => 'Left.', 'value_before' => 'x' ), 'array', null ),
			'true'                       => array( true, 'boolean', null ),
			'a text'                     => array( 'left', 'string', null ),
		);
	}

	/**
	 * Prüft: (Codex round 7.1, HOCH 1; Zweig 7 of the move, the one check of
	 * the contract of the four hooks) restore_row() takes from the hook
	 * type_restore() of a subclass null or a state that leaves the row (left
	 * or check_needed) with its note, a text, as it is; any other answer, the
	 * state restored first, refuses with post:lock_unread, the data of the
	 * refusal name the hook, the type of the answer and a state the way back
	 * does not leave the row in, and nothing is put back.
	 * Sonst: a subclass whose hook answers restored would have the row named
	 * put back while it still holds the value of the run.
	 */
	#[DataProvider( 'restores' )]
	public function testTheWayBackOfTheRowTakesFromTheHookOfASubclassOnlyAStateThatLeavesTheRow( $answer, ?string $type, ?string $state ): void {
		$wpdb    = $GLOBALS['wpdb'] ?? null;
		$updated = array_key_exists( 'ab_test_updated', $GLOBALS ) ? $GLOBALS['ab_test_updated'] : null;
		$db           = new SyncRunPostWpdb();
		$db->rows[12] = self::stored_post();
		$GLOBALS['wpdb']            = $db;
		$GLOBALS['ab_test_updated'] = array();
		try {
			$w   = PostWriterWithHookAnswers::class;
			$now = $w::current( 12 );
			self::assertIsArray( $now, is_wp_error( $now ) ? $now->get_error_message() : 'The post is read.' );
			// The row is the one the step wrote: the way back would put it back.
			$backup               = $now['row'];
			$backup['post_title'] = 'Before';
			PostWriterWithHookAnswers::$answers['type_restore'] = static fn() => $answer;
			$got = $w::restore_row( 12, $backup, $w::row_hash( $backup ), $w::row_hash( $now['row'] ), 1800000000 );
			self::assertArrayHasKey( 'type_restore', PostWriterWithHookAnswers::$gave, 'The hook of the subclass is asked.' );
			self::assertSame( array(), $GLOBALS['ab_test_updated'], 'Nothing is put back.' );
			if ( null === $type ) {
				self::assertSame( $answer, $got, 'What the hook leaves the row in is the answer, as it is.' );
				return;
			}
			self::assertTrue( is_wp_error( $got ), 'Refused, not put back: ' . var_export( $got, true ) );
			self::assertSame( 'post:lock_unread', $got->get_error_data()['lock']['key'] ?? null, $got->get_error_message() );
			self::assertStringContainsString( 'The object of the staging site carries a lock this version does not read.', $got->get_error_message() );
			$hook = array( 'name' => 'type_restore', 'answer' => $type ) + ( null === $state ? array() : array( 'state' => $state ) );
			self::assertSame( $hook, $got->get_error_data()['hook'] ?? null, 'The hook, the type of its answer and a state the way back does not leave the row in.' );
		} finally {
			$GLOBALS['wpdb'] = $wpdb;
			if ( null === $updated ) {
				unset( $GLOBALS['ab_test_updated'] );
			} else {
				$GLOBALS['ab_test_updated'] = $updated;
			}
		}
	}

	/**
	 * Case => what the hook type_post_write() answers, whether the page
	 * cache of the whole site goes, and whether what the answer names is
	 * taken (an answer in the contract only).
	 */
	public static function postWrites(): array {
		return array(
			'the post'           => array( array( 'done' => array( 'ab_test_cache' ), 'whole' => false ), false, true ),
			'the whole site'     => array( array( 'done' => array( 'ab_test_cache' ), 'whole' => true ), true, true ),
			'whole as 1 (Codex)' => array( array( 'done' => array( 'ab_test_cache' ), 'whole' => 1 ), true, false ),
			'whole as a text'    => array( array( 'done' => array( 'ab_test_cache' ), 'whole' => 'yes' ), true, false ),
			'without whole'      => array( array( 'done' => array( 'ab_test_cache' ) ), true, false ),
			'without done'       => array( array( 'whole' => false ), true, false ),
			'done as a text'     => array( array( 'done' => 'ab_test_cache', 'whole' => false ), true, false ),
			'done with a number' => array( array( 'done' => array( 'ab_test_cache', 1 ), 'whole' => false ), true, false ),
			'done not a list'    => array( array( 'done' => array( 'cache' => 'ab_test_cache' ), 'whole' => false ), true, false ),
			'a field more'       => array( array( 'done' => array( 'ab_test_cache' ), 'whole' => false, 'purge' => 'posts' ), true, false ),
			'null'               => array( null, true, false ),
			'true'               => array( true, true, false ),
		);
	}

	/**
	 * Prüft: the page caches of the whole site go once where a step laid a post
	 * into the trash or brought one out: a step of a run, one of a way back that
	 * took one out again, and one that laid there what the run had made.
	 * Sonst: after «Undo» a cache shows visitors the page that is gone, and the
	 * menu that names it.
	 */
	public function testEachWayIntoTheTrashAndOutOfItEmptiesThePageCachesOfTheSite(): void {
		$moved = new \ReflectionMethod( \AB_MCP_Sync_Engine::class, 'trash_in' );
		$back  = static fn( array $result ): array => array( 'op' => 'revert', 'parts' => array(), 'result' => $result );
		$write = static fn( array $object ): array => array( 'op' => 'write', 'parts' => array( 'object' => $object, 'backup' => array( 'file' => 'x' ) ), 'result' => array() );
		self::assertSame(
			array( true, true, true, false, false ),
			array_map( static fn( array $step ): bool => $moved->invoke( null, array( $step ) ), array( $write( array( 'trash' => true ) ), $back( array( 'untrashed' => true ) ), $back( array( 'trash' => true ) ), $write( array() ), $back( array( 'message' => '' ) ) ) )
		);
	}

	/**
	 * Prüft: (Codex round 7.1, MITTEL 1; Zweig 7 of the move, the one check
	 * of the contract of the four hooks) post_write() takes from the hook
	 * type_post_write() of a subclass what it emptied, a list of strings,
	 * and whether the page cache of the whole site goes, a bool; any other
	 * answer, whole as 1 first, is not taken, and the page cache of the
	 * whole site goes, as a precaution. The purge itself is watched (Codex
	 * R3, R3-3): the purgers of the page cache are asked once, for the whole
	 * site (purge_site()) or for the post with its id (purge_posts()).
	 * Sonst: the global styles of a subclass answering whole as 1 would empty
	 * the page cache of the post alone, and other pages would show the old
	 * styles; or post_write() would name the whole site in its answer and
	 * purge the post alone.
	 */
	#[DataProvider( 'postWrites' )]
	public function testPostWriteTakesFromTheHookOfASubclassOnlyItsContractElseEmptiesThePageCacheOfTheWholeSite( $answer, bool $site, bool $named ): void {
		$wpdb         = $GLOBALS['wpdb'] ?? null;
		$db           = new SyncRunPostWpdb();
		$db->rows[12] = self::stored_post();
		$GLOBALS['wpdb'] = $db;
		// The post there for purge_posts() (get_post()), and a purger that
		// notes each call with its scope and arguments.
		$posts                        = $GLOBALS['ab_test_posts'] ?? null;
		$GLOBALS['ab_test_posts'][12] = (object) array( 'ID' => 12, 'post_type' => 'post', 'post_parent' => 0 );
		$purged                       = array();
		$spy                          = static function ( $all, $scope ) use ( &$purged ) {
			$all['ab_test_purger'] = static function ( ...$args ) use ( &$purged, $scope ): void {
				$purged[] = array( (string) $scope, array_map( 'intval', $args ) );
			};
			return $all;
		};
		add_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10, 2 );
		try {
			PostWriterWithHookAnswers::$answers['type_post_write'] = static fn() => $answer;
			try {
				$done = PostWriterWithHookAnswers::post_write( 12 );
			} catch ( \TypeError $e ) {
				self::fail( 'post_write() took the answer of the hook as it is and broke on it: ' . $e->getMessage() );
			}
			self::assertArrayHasKey( 'type_post_write', PostWriterWithHookAnswers::$gave, 'The hook of the subclass is asked.' );
			self::assertSame( array( $site, ! $site ), array( in_array( 'page_cache_site', $done, true ), in_array( 'page_cache', $done, true ) ), 'The page cache of the whole site (or of the post): ' . json_encode( $done ) );
			self::assertSame( $site ? array( array( 'site', array() ) ) : array( array( 'post', array( 12 ) ) ), $purged, 'The purgers asked once: for the whole site by purge_site(), else for the post by purge_posts(): ' . json_encode( $purged ) );
			self::assertSame( $named, in_array( 'ab_test_cache', $done, true ), 'What the hook names, taken from an answer in its contract only: ' . json_encode( $done ) );
		} finally {
			$GLOBALS['wpdb'] = $wpdb;
			remove_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10 );
			if ( null === $posts ) {
				unset( $GLOBALS['ab_test_posts'] );
			} else {
				$GLOBALS['ab_test_posts'] = $posts;
			}
		}
	}
}
