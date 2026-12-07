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
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Said;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
require_once __DIR__ . '/sync-stubs.php';
require_once __DIR__ . '/support/class-sync-run-option-wpdb.php';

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

/** A class of this test in the place of the widget area writer, which is in Pro: no rule of the plan. */
final class WidgetAreaWriterOfTheRules {
}

/** A class of this test in the place of the writer of the additional CSS, which is in Pro: no rule of the plan. */
final class CssWriterOfTheRules {
}

/** A class of this test in the place of the option writer, which is in Pro: no rule of the plan. */
final class OptionWriterOfTheRules {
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
		$got  = ( new ReflectionMethod( AB_MCP_Sync_Push::class, 'order' ) )->invoke( null, array( 1 => $menu( '5', array( 2 ) ), 2 => $menu( '6', array( 1 ) ), 3 => $menu( '7' ) ) );
		self::assertSame( array( 3 ), array_keys( $got['items'] ), 'Neither menu of the exchange is left to write; the other menu goes on.' );
		$core = AB_MCP_Sync_Kinds::lock( 'menu', 'position_exchange' );
		$want = array();
		foreach ( array( 1, 2 ) as $n ) {
			$want[] = array( $n, 'menu', 'nav_menu', 'take_over', '', AB_MCP_Sync_Said::text( (string) $core['reason'] ) . ' (menu:position_exchange)', $core['stage'] );
		}
		self::assertSame( $want, array_map( static fn( array $one ): array => array( $one['n'], $one['kind'], $one['subtype'], $one['action'], $one['result'], $one['reason'], $one['stage'] ), $got['locked'] ), 'Both locked with the lock of the core.' );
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
}
