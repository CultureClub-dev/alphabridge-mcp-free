<?php
/**
 * The rules of the plan of the writers (the seam, first step T3, U3):
 * AB_MCP_Sync_Push::verdict() asks the registration for the writer of the
 * kind and subtype of an entry, then the rule plan_lock() of that writer. An
 * entry of a kind without a writer is locked with the sentence of the core
 * (Z8d), also a kind of the engine whose writer is not registered (here
 * only), as draft or not; with the writers this plugin registers, each kind
 * gives the lock or the item it gave before its rule went to its writer: a
 * type the engine does not write, as draft, made by a run; term, menu and
 * menu_item by classes of this test without rules (the rules of their
 * writers, a taxonomy not written and a menu or a menu item as draft, are
 * tested in Pro); widget_area, custom_css and option, which this plugin no
 * longer registers either, by their writers registered for the case.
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

use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Kinds;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Said;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';

/** A writer of menus as another plugin may register it: none of the rules of the plan, so no exchange_lock() (T2-4). */
final class MenuWriterWithoutExchangeLock {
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

	/** Each kind of AB_MCP_Sync_Engine::WRITERS at f69155e, written out: a subtype it writes, its writer (term, menu and menu_item a class of this test: their writers are in Pro, registered by another plugin at the action). */
	public static function kinds(): array {
		return array(
			'post'        => array( 'post', 'page', 'AB_MCP_Sync_Post_Writer' ),
			'term'        => array( 'term', 'category', TermWriterOfTheRules::class ),
			'attachment'  => array( 'attachment', 'attachment', 'AB_MCP_Sync_Attachment_Writer' ),
			'menu'        => array( 'menu', '', MenuWriterOfTheRules::class ),
			'menu_item'   => array( 'menu_item', '', MenuItemWriterOfTheRules::class ),
			'widget_area' => array( 'widget_area', '', 'AB_MCP_Sync_Widget_Area_Writer' ),
			'custom_css'  => array( 'custom_css', '', 'AB_MCP_Sync_Css_Writer' ),
			'option'      => array( 'option', '', 'AB_MCP_Sync_Option_Writer' ),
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
		$cases = array(
			'a page'                    => array( array(), false, array( 'item' => array( 'post', 'update' ) ) ),
			'a new page as draft'       => array( self::MADE, true, array( 'item' => array( 'post', 'create' ) ) ),
			'a type it does not write'  => array( array( 'subtype' => 'product' ), false, array( 'locked' => array( 'The engine of the kind post writes the types post, page, wp_block, wp_template, wp_template_part, wp_global_styles, wp_navigation; the type product waits for its field schema.', 'Z8d' ) ) ),
			'a category'                => array( array( 'kind' => 'term', 'subtype' => 'category' ), false, array( 'item' => array( 'term', 'update' ) ) ),
			'an attachment'             => array( array( 'kind' => 'attachment', 'subtype' => 'attachment' ), false, array( 'item' => array( 'attachment', 'update' ) ) ),
			'an attachment as draft'    => array( array( 'kind' => 'attachment', 'subtype' => 'attachment' ), true, array( 'locked' => array( 'An attachment has no status draft: leave it out of as_draft.', null ) ) ),
		);
		// The structure of the site (branch 11): each kind an item, never as
		// draft; a widget area, an option and the additional CSS not made.
		foreach ( array( 'menu' => null, 'menu_item' => null, 'widget_area' => 'widget_area:create', 'custom_css' => 'custom_css:create', 'option' => 'option:create' ) as $kind => $key ) {
			$entry                        = array( 'kind' => $kind, 'subtype' => '' );
			$cases[ $kind ]               = array( $entry, false, array( 'item' => array( $kind, 'update' ) ) );
			$cases[ $kind . ' as draft' ] = array( $entry, true, array( 'locked' => array( 'A ' . $kind . ' has no status draft: leave it out of as_draft.', null ) ) );
			$cases[ 'a new ' . $kind ]    = array( self::MADE + $entry, false, null === $key ? array( 'item' => array( $kind, 'create' ) ) : array( 'locked' => array( '(' . $key . ')', 'Z8d' ) ) );
		}
		// A menu and a menu item as draft are locked by the rule of their
		// writer, which is in Pro: tested there with these two cases.
		unset( $cases['menu as draft'], $cases['menu_item as draft'] );
		return $cases;
	}

	#[DataProvider( 'rules' )]
	public function testWithTheWritersOfThisPluginEachKindGivesTheLockOrTheItemOfBefore( array $over, bool $draft, array $want ): void {
		$kind = $over['kind'] ?? null;
		if ( in_array( $kind, array( 'term', 'menu', 'menu_item', 'widget_area', 'custom_css', 'option' ), true ) ) {
			// This plugin no longer registers these kinds, another plugin
			// registers their writers at the action ab_mcp_sync_writers: for
			// term, menu and menu_item a class of this test without rules in
			// their place, the rules of their writers are tested in Pro; for
			// widget_area, custom_css and option the writer of the kind, whose
			// rules the case holds (tearDown() puts the table back).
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
		$got  = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'order' ) )->invoke( null, array( 1 => $menu( '5', array( 2 ) ), 2 => $menu( '6', array( 1 ) ), 3 => $menu( '7' ) ) );
		self::assertSame( array( 3 ), array_keys( $got['items'] ), 'Neither menu of the exchange is left to write; the other menu goes on.' );
		$core = AB_MCP_Sync_Kinds::lock( 'menu', 'position_exchange' );
		$want = array();
		foreach ( array( 1, 2 ) as $n ) {
			$want[] = array( $n, 'menu', 'nav_menu', 'take_over', '', AB_MCP_Sync_Said::text( (string) $core['reason'] ) . ' (menu:position_exchange)', $core['stage'] );
		}
		self::assertSame( $want, array_map( static fn( array $one ): array => array( $one['n'], $one['kind'], $one['subtype'], $one['action'], $one['result'], $one['reason'], $one['stage'] ), $got['locked'] ), 'Both locked with the lock of the core.' );
	}
}
