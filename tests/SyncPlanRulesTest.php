<?php
/**
 * The rules of N-c of the seam at fixed inputs (first step T3, U4), where no
 * other test of the unit suite meets the place: the identity of an object
 * that is not here, for the reserve of its backup (no. 4: a term by the rule
 * absent_identity() of its writer, every other kind the form of a post the
 * core holds); the rank of order() (no. 5: a term first by the rule
 * first_by_depth(), no other kind has the rule); the objects of the space of
 * posts a run creates (no. 2: a post by the core, an attachment by the rule
 * made_in_posts(), no other kind); the parent a run gives a term here (no. 1:
 * by the rule planned_parent() of the writer of its subtype, T2-6 below).
 * And the depth of each term in the tree the run leaves (no. 6 to 8:
 * by the rule depths() of its writer through term_depths(), no other kind
 * has one), the test the build sheet puts in the place of the integration
 * tests it named for n-nc-1265, n-nc-1273 and n-nc-1288, which do not see
 * them. With the writers this plugin registers and, for term, a writer of
 * this test that answers absent_identity(), first_by_depth() and depths()
 * as the cases expect (the term writer is in Pro; its own rules, the order
 * by depth and planned_parent(), P4-B2, are tested there); but where term is
 * registered by subtype with two writers of this test, one with the rule
 * planned_parent() and one without (T2-6, B2): planned_parents() in the
 * engine asks the writer of the subtype of each item. The registrations made
 * as the engine loads are kept before each test and put back after it
 * (reflection), for the other tests of the process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-push.php';
require_once __DIR__ . '/sync-run-stubs.php';

/** A writer of one subtype of term with the rule planned_parent() (T2-6): the parent 900 for each term it is asked for. */
final class TermWriterWithPlannedParent {

	/** @return int The parent of $one here. */
	public static function planned_parent( array $one, $line, array $ctx ): int {
		unset( $one, $line, $ctx );
		return 900;
	}
}

/** A writer of another subtype of term without the rule planned_parent() (T2-6). */
final class TermWriterWithoutPlannedParent {
}

/**
 * A writer of term of this test (M-1) in the place of the term writer, which
 * is in Pro: the rules absent_identity(), first_by_depth() and depths(), each
 * with the fixed answer its case expects, so the cases hold the way of the
 * push to the rule of the writer of the kind.
 */
final class TermWriterWithFixedAnswers {

	/** @return array The identity of the term 12 of category. */
	public static function absent_identity( array $item ): array {
		unset( $item );
		return array( 'taxonomy' => 'category', 'slug' => '12' );
	}

	/** @return int[] The rank of a term at depth 3, entry 7. */
	public static function first_by_depth( array $item, $n ): array {
		unset( $item, $n );
		return array( 0, 3, 7 );
	}

	/** @return array<int,int> The depths of the terms 1 and 2 of the case. */
	public static function depths( array $items, callable $mapped ): array {
		unset( $items, $mapped );
		return array( 1 => 3, 2 => 1 );
	}
}

final class SyncPlanRulesTest extends TestCase {

	/** @var array|null The table as the engine registered it. */
	private $kept = null;

	protected function setUp(): void {
		$this->kept = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
	}

	/** What the private method $name of AB_MCP_Sync_Push gives for $args. */
	private static function push( string $name, ...$args ) {
		return ( new ReflectionMethod( AB_MCP_Sync_Push::class, $name ) )->invoke( null, ...$args );
	}

	/** An item of the plan of the kind and subtype, new on the staging site as $ref. */
	private static function item( string $kind, string $subtype, string $ref = '12' ): array {
		return array( 'kind' => $kind, 'subtype' => $subtype, 'op' => 'create', 'staging_ref' => $ref, 'action' => 'create', 'refs' => array() );
	}

	/**
	 * A writer of this test registered for the kind term
	 * (TermWriterWithFixedAnswers), for a case that holds a rule of the writer
	 * of term: this plugin no longer registers the kind, another plugin
	 * registers its writer at the action ab_mcp_sync_writers. tearDown() puts
	 * the table back.
	 */
	private static function term_writer(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, TermWriterWithFixedAnswers::class ) );
	}

	/** Each kind of AB_MCP_Sync_Engine::WRITERS at f69155e, written out, with a subtype it writes (term since registered by another plugin: term_writer()). */
	public static function kinds(): array {
		return array(
			'post'        => array( 'post', 'page' ),
			'term'        => array( 'term', 'category' ),
			'attachment'  => array( 'attachment', 'attachment' ),
			'menu'        => array( 'menu', 'nav_menu' ),
			'menu_item'   => array( 'menu_item', 'nav_menu_item' ),
			'widget_area' => array( 'widget_area', '' ),
			'custom_css'  => array( 'custom_css', 'custom_css' ),
			'option'      => array( 'option', '' ),
		);
	}

	#[DataProvider( 'kinds' )]
	public function testTheIdentityOfAnObjectThatIsNotHereIsByTheRuleOfATermElseTheFormOfAPost( string $kind, string $subtype ): void {
		self::term_writer();
		$want = 'term' === $kind
			? array( 'taxonomy' => $subtype, 'slug' => '12' )
			: array( 'post_type' => $subtype, 'post_name' => '12', 'theme' => '' );
		self::assertSame( $want, self::push( 'absent_identity', self::item( $kind, $subtype ) ) );
	}

	#[DataProvider( 'kinds' )]
	public function testATermRanksFirstByItsDepthAndNoOtherKindHasTheRule( string $kind, string $subtype ): void {
		self::term_writer();
		$item = self::item( $kind, $subtype ) + array( 'depth' => 3 );
		$want = 'term' === $kind ? array( 0, 3, 7 ) : null;
		self::assertSame( $want, self::push( 'writer_rule', $item, 'first_by_depth', array( $item, 7 ) ) );
	}

	public function testTheDepthOfATermInTheTreeTheRunLeavesIsByTheRuleOfItsWriter(): void {
		// Here 11 and 13 are roots, 12 is under 11. The run makes 5 under 12
		// (staging 2, not in the run) and puts 11 (staging 1) under 13
		// (staging 3): 5 stands under 12, 11 and 13 (depth 3), 11 under 13
		// (depth 1). The page has no depth.
		self::term_writer();
		$GLOBALS['ab_test_parents'] = array( 11 => 0, 12 => 11, 13 => 0 );
		$mapped                     = static fn( string $staging ): ?int => array( '1' => 11, '2' => 12, '3' => 13 )[ $staging ] ?? null;
		$items                      = array(
			1 => array( 'parent_ref' => '2' ) + self::item( 'term', 'category', '5' ),
			2 => array( 'op' => 'update', 'live_ref' => '11', 'parent_ref' => '3' ) + self::item( 'term', 'category', '1' ),
			3 => self::item( 'post', 'page', '9' ),
		);
		self::assertSame( array( 1 => 3, 2 => 1 ), self::push( 'term_depths', $items, $mapped ) );
		unset( $GLOBALS['ab_test_parents'] );
	}

	#[DataProvider( 'kinds' )]
	public function testOnlyAPostAndAnAttachmentAreObjectsTheRunCreatesInTheSpaceOfPosts( string $kind, string $subtype ): void {
		self::assertSame( in_array( $kind, array( 'post', 'attachment' ), true ), self::push( 'made_in_posts', self::item( $kind, $subtype ) ) );
	}

	/**
	 * Prüft: (T2-6, B2) term registered by subtype, category by a writer
	 * with the rule planned_parent() and post_tag by one without: the check
	 * before the first write (planned_parents() of the engine) asks the
	 * writer of the subtype of each updated term, so the category has the
	 * parent the rule of its writer gives, and the tag has none.
	 * Sonst: for a kind registered by subtype (templates, navigation) the
	 * rule of a wrong writer or of none would hold after the move.
	 */
	public function testThePlannedParentsAskTheWriterOfTheSubtypeOfEachTerm(): void {
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', array( 'category' ), TermWriterWithPlannedParent::class ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', array( 'post_tag' ), TermWriterWithoutPlannedParent::class ) );
		self::assertSame( array( 'category' => TermWriterWithPlannedParent::class, 'post_tag' => TermWriterWithoutPlannedParent::class ), AB_MCP_Sync_Writers::all()['term'] );
		$items = array(
			1 => array( 'op' => 'update', 'live_ref' => '34', 'staging_hash' => 'h5' ) + self::item( 'term', 'category', '5' ),
			2 => array( 'op' => 'update', 'live_ref' => '35', 'staging_hash' => 'h6' ) + self::item( 'term', 'post_tag', '6' ),
		);
		$lines = array(
			'lines' => array(
				"term\0" . '5' => array( 'hash' => 'h5' ),
				"term\0" . '6' => array( 'hash' => 'h6' ),
			),
			'held'  => array(),
		);
		$got   = ( new ReflectionMethod( AB_MCP_Sync_Engine::class, 'planned_parents' ) )->invoke( null, $items, $lines, array() );
		self::assertSame( array( 34 => 900 ), $got, 'The category by the rule of the writer of its subtype; the tag, whose writer has none, without.' );
	}
}
