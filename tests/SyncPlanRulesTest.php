<?php
/**
 * The rules of N-c of the seam at fixed inputs (first step T3, U4), where no
 * other test of the unit suite meets the place: the identity of an object
 * that is not here, for the reserve of its backup (no. 4: a term by the rule
 * absent_identity() of its writer, every other kind the form of a post the
 * core holds); the rank of order() (no. 5: a term first by the rule
 * first_by_depth(), no other kind has the rule); the objects of the space of
 * posts a run creates (no. 2: a post by the core, an attachment by the rule
 * made_in_posts(), no other kind); the parent a run gives a term here (no. 1,
 * P4-B2: AB_MCP_Sync_Term_Writer::planned_parent() gives null for a refused
 * line and for a parent the run makes first, else the parent's number, 0 as
 * well). And the depth of each term in the tree the run leaves (no. 6 to 8:
 * by the rule depths() of its writer through term_depths(), no other kind
 * has one), the test the build sheet puts in the place of the integration
 * tests it named for n-nc-1265, n-nc-1273 and n-nc-1288, which do not see
 * them. With the writers this plugin registers; but where term is registered
 * by subtype with two writers of this test, one with the rule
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
use AB_MCP_Sync_Term_Writer;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_Error;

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
	 * The term writer of this plugin registered for the kind term, for a case
	 * that holds a rule of that writer: this plugin no longer registers the
	 * kind, another plugin registers it at the action ab_mcp_sync_writers.
	 * tearDown() puts the table back.
	 */
	private static function term_writer(): void {
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, AB_MCP_Sync_Term_Writer::class ) );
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

	public function testTheTermsComeFirstInTheOrderByTheirDepth(): void {
		self::term_writer();
		self::assertSame( array( 0, 0, 7 ), AB_MCP_Sync_Term_Writer::first_by_depth( array(), 7 ), 'No depth set: 0.' );
		$items = array(
			1 => self::item( 'post', 'page', '10' ),
			2 => array( 'depth' => 1 ) + self::item( 'term', 'category', '5' ),
			3 => array( 'depth' => 0 ) + self::item( 'term', 'category', '6' ),
		);
		self::assertSame( array( 3, 2, 1 ), array_keys( self::push( 'order', $items )['items'] ), 'The root, its child, then the page.' );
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

	public function testThePlannedParentOfATermIsNullForARefusedLineOrAParentTheRunMakesFirstElseItsNumber(): void {
		$line = static fn( string $parent, string $taxonomy = 'category' ): array => array(
			'kind'     => 'term',
			'ref'      => '12',
			'identity' => array( 'taxonomy' => $taxonomy, 'slug' => 'news' ),
			'status'   => 'z8',
			'locks'    => array(),
			'refs'     => array(),
			'form'     => array( 'kind' => 'term', 'row' => array( 'name' => 'News', 'slug' => 'news' ), 'meta' => array() ),
			'content'  => array( 'row' => array( 'name' => 'News', 'slug' => 'news', 'term_group' => '0', 'taxonomy' => $taxonomy, 'description' => '', 'parent' => $parent ), 'meta' => array(), 'terms' => array() ),
		);
		$ctx  = static fn( array $pending = array() ): array => array(
			'map'       => array( 'post' => array(), 'term' => array( 7 => 70 ) ),
			'addresses' => array( 'https://staging.example.com' => 'https://www.example.com' ),
			'routes'    => null,
			'pending'   => $pending + array( 'post' => array(), 'term' => array() ),
		);
		$one  = array( 'op' => 'update', 'live_ref' => '34', 'as_draft' => false );
		self::assertNull( AB_MCP_Sync_Term_Writer::planned_parent( $one, new WP_Error( 'ab_mcp_sync_line', 'No line.' ), $ctx() ), 'A line the package refused.' );
		self::assertNull( AB_MCP_Sync_Term_Writer::planned_parent( $one, $line( '7', 'genre' ), $ctx() ), 'A line the term refuses.' );
		self::assertNull( AB_MCP_Sync_Term_Writer::planned_parent( $one, $line( '8' ), $ctx( array( 'term' => array( 8 => true ) ) ) ), 'A parent the run makes first.' );
		self::assertSame( 70, AB_MCP_Sync_Term_Writer::planned_parent( $one, $line( '7' ), $ctx() ), 'The parent by its pair.' );
		self::assertSame( 0, AB_MCP_Sync_Term_Writer::planned_parent( $one, $line( '0' ), $ctx() ), 'A root.' );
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
