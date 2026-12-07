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
require_once __DIR__ . '/sync-run-stubs.php';
require_once __DIR__ . '/support/class-sync-run-option-wpdb.php';
require_once __DIR__ . '/support/class-sync-run-post-wpdb.php';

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
			self::assertStringContainsString( '(post:lock_unread, from ', (string) $got['locked']['reason'] );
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
}
