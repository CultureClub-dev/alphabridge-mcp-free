<?php
/**
 * The write side of the object of a journal (AB_MCP_Sync_Engine::writer_of(),
 * the seam, first step T2, I5): a journal without a kind is of the post by
 * its type, at the registration of this plugin (with the type page the
 * writer of this plugin, without a type none; no journal with a backup is
 * so, P-T5-5 of Zweig 7); one of a kind registered whole gives its class as
 * before, with any
 * subtype or none (since Zweig 7 this plugin registers post by its subtypes
 * post and page, and its class writes no type of Pro: post whole here by a
 * writer of this test); one of a kind registered by subtype (here only, two
 * subtypes with different classes each) gives the class of its subtype as
 * the core reads it from the identity (post type, else taxonomy, else name),
 * also through writer( $kind, $subtype ), and none, without a warning, for
 * a subtype missing, unknown, empty or no string (T3, P4-B4). The way back
 * reads the object of this site a journal names
 * (AB_MCP_Sync_Revert::live_ref_of()) by the writer of its subtype (T2-7,
 * B2): post registered by subtype with two writers of this test, one with
 * the rule ref_of() and one without.
 *
 * The registrations made as the engine loads are kept before each test and
 * put back after it (reflection), for the other tests of the process.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Revert;
use AB_MCP_Sync_Writers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

require_once dirname( __DIR__ ) . '/includes/sync/class-sync-engine.php';
require_once dirname( __DIR__ ) . '/includes/sync/class-sync-revert.php';

/** A writer of one subtype of post with the rule ref_of() (T2-7): the object by a name, not by the number of the stored ref. */
final class PostWriterWithRefOf {

	/** @return string The object of this site the stored ref $raw names. */
	public static function ref_of( $raw ): string {
		return 'template ' . $raw;
	}
}

/** A writer of another subtype of post without the rule ref_of() (T2-7). */
final class PostWriterWithoutRefOf {
}

/** A writer of this test: the second class split() registers by subtype. */
final class SecondWriterOfASubtype {
}

/** A writer of this test: the third class split() registers by subtype. */
final class ThirdWriterOfASubtype {
}

/** A writer of this test in the place of a writer of post whole (Zweig 7: this plugin registers post by its subtypes post and page, its class writes no type of Pro); writer_of() asks no rule of it. */
final class PostWriterOfTheWholeKind {
}

final class SyncWriterOfTest extends TestCase {

	private const PW = 'AB_MCP_Sync_Post_Writer';
	private const TW = SecondWriterOfASubtype::class;
	private const MW = ThirdWriterOfASubtype::class;
	private const WHOLE_POST = PostWriterOfTheWholeKind::class;

	/** @var array|null The table as the engine registered it. */
	private $kept = null;

	protected function setUp(): void {
		$this->kept = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
	}

	private static function writer_of( array $journal ) {
		return ( new ReflectionMethod( AB_MCP_Sync_Engine::class, 'writer_of' ) )->invoke( null, $journal );
	}

	private static function subtype_in( array $journal ) {
		return ( new ReflectionMethod( AB_MCP_Sync_Engine::class, 'subtype_in' ) )->invoke( null, $journal );
	}

	/** Only here: post, term and option registered by subtype, two or three classes each. */
	private static function split(): void {
		AB_MCP_Sync_Writers::reset();
		$registrations = array(
			array( 'post', array( 'page' ), self::PW ),
			array( 'post', array( 'wp_block' ), self::TW ),
			array( 'post', array( 'category' ), self::MW ),
			array( 'term', array( 'post_tag' ), self::PW ),
			array( 'term', array( 'category' ), self::TW ),
			array( 'term', array( 'blogname' ), self::MW ),
			array( 'option', array( 'blogname' ), self::PW ),
			array( 'option', array( 'blogdescription' ), self::TW ),
		);
		foreach ( $registrations as list( $kind, $subtypes, $class ) ) {
			self::assertTrue( AB_MCP_Sync_Writers::register( $kind, $subtypes, $class ), $kind . ' ' . $subtypes[0] );
		}
	}

	/**
	 * Only here (Zweig 7): each kind of AB_MCP_Sync_Engine::WRITERS registered
	 * whole, post by a writer of this test, as this plugin registers post by
	 * its subtypes post and page only.
	 *
	 * @return array<string,string> Kind => the class registered whole.
	 */
	private static function whole(): array {
		AB_MCP_Sync_Writers::reset();
		$classes = array( 'post' => self::WHOLE_POST ) + AB_MCP_Sync_Engine::WRITERS;
		foreach ( $classes as $kind => $class ) {
			self::assertTrue( AB_MCP_Sync_Writers::register( $kind, AB_MCP_Sync_Writers::WHOLE, $class ), $kind );
		}
		return $classes;
	}

	/**
	 * P-T5-5 (Zweig 7, T5). Prüft: at the registration of this plugin as the
	 * engine loaded it (post by its subtypes post and page, not whole), a
	 * journal without a kind is of the post by its type: with the type page
	 * the writer of this plugin; without a type, and without its object, no
	 * writer, as a journal of the kind post without a type (T3). No journal
	 * with a backup is so: each names its kind and, for post, its type, and
	 * the way back passes over a step without a backup before it asks
	 * writer_of() (SyncRunTest, integration,
	 * testAStepThatFailedBeforeItsBackupIsNoRestOnTheWayBack).
	 * Sonst: the test would hold a registration of post whole that neither
	 * this plugin nor Pro makes, and a journal without a kind and a type
	 * would seem to have the writer of post.
	 */
	public function testAJournalWithoutAKindIsOfThePostByItsTypeAndWithoutATypeOfNoWriter(): void {
		self::assertSame( self::PW, AB_MCP_Sync_Engine::WRITERS['post'] );
		self::assertSame( array( 'post' => self::PW, 'page' => self::PW ), AB_MCP_Sync_Writers::all()['post'] ?? null, 'the table as the engine loaded it: post by its subtypes post and page' );
		self::assertNull( AB_MCP_Sync_Writers::whole( 'post' ), 'post is not registered whole' );
		self::assertSame( self::PW, self::writer_of( array( 'object' => array( 'identity' => array( 'post_type' => 'page' ) ) ) ), 'without a kind, with the type page' );
		self::assertNull( self::writer_of( array( 'object' => array( 'op' => 'update', 'live_ref' => '5' ) ) ), 'without a kind and without a type' );
		self::assertNull( self::writer_of( array() ), 'a journal without its object' );
		self::assertNull( self::writer_of( array( 'object' => array( 'kind' => 'post' ) ) ), 'the kind post without a type' );
	}

	public function testAJournalOfAKindRegisteredWholeGivesItsClassAsBefore(): void {
		foreach ( self::whole() as $kind => $class ) {
			self::assertSame( $class, self::writer_of( array( 'object' => array( 'kind' => $kind ) ) ), $kind . ' without a subtype' );
			foreach ( array( array( 'post_type' => 'wp_block' ), array( 'taxonomy' => 'category' ), array( 'name' => 'blogname' ), array( 'post_type' => '' ) ) as $identity ) {
				self::assertSame( $class, self::writer_of( array( 'object' => array( 'kind' => $kind, 'identity' => $identity ) ) ), $kind . ' ' . key( $identity ) );
			}
		}
		self::assertNull( self::writer_of( array( 'object' => array( 'kind' => 'code' ) ) ), 'a kind no step writes' );
	}

	/**
	 * Case => the object of a journal, the subtype the core reads, the class
	 * of writer_of() and of writer( $kind, $subtype ) (null: none).
	 */
	public static function cases(): array {
		return array(
			'post_type'                    => array( array( 'kind' => 'post', 'identity' => array( 'post_type' => 'wp_block', 'post_name' => 'x' ) ), 'wp_block', self::TW ),
			'post_type, the other'         => array( array( 'kind' => 'post', 'identity' => array( 'post_type' => 'page' ) ), 'page', self::PW ),
			'taxonomy'                     => array( array( 'kind' => 'term', 'identity' => array( 'taxonomy' => 'post_tag', 'slug' => 'x' ) ), 'post_tag', self::PW ),
			'taxonomy, the other'          => array( array( 'kind' => 'term', 'identity' => array( 'taxonomy' => 'category' ) ), 'category', self::TW ),
			'name'                         => array( array( 'kind' => 'option', 'identity' => array( 'name' => 'blogdescription' ) ), 'blogdescription', self::TW ),
			'name, the other'              => array( array( 'kind' => 'option', 'identity' => array( 'name' => 'blogname' ) ), 'blogname', self::PW ),
			'post_type before taxonomy'    => array( array( 'kind' => 'post', 'identity' => array( 'taxonomy' => 'category', 'post_type' => 'page' ) ), 'page', self::PW ),
			'taxonomy before name'         => array( array( 'kind' => 'term', 'identity' => array( 'name' => 'blogname', 'taxonomy' => 'category' ) ), 'category', self::TW ),
			'no kind: the post, by type'   => array( array( 'identity' => array( 'post_type' => 'wp_block' ) ), 'wp_block', self::TW ),
			'no subtype'                   => array( array( 'kind' => 'post', 'identity' => array( 'post_name' => 'x', 'slug' => 'x' ) ), '', null ),
			'no identity'                  => array( array( 'kind' => 'term' ), '', null ),
			'no kind and no subtype'       => array( array( 'op' => 'update' ), '', null ),
			'an unknown subtype'           => array( array( 'kind' => 'post', 'identity' => array( 'post_type' => 'wp_template' ) ), 'wp_template', null ),
			'an empty subtype'             => array( array( 'kind' => 'post', 'identity' => array( 'post_type' => '', 'taxonomy' => 'category' ) ), '', null ),
			'identity as a string'         => array( array( 'kind' => 'post', 'identity' => 'page' ), '', null ),
			'post_type as an array'        => array( array( 'kind' => 'post', 'identity' => array( 'post_type' => array( 'page' ), 'taxonomy' => 'category' ) ), '', null ),
		);
	}

	#[DataProvider( 'cases' )]
	public function testAJournalOfAKindRegisteredBySubtypeGivesTheClassOfItsSubtype( array $object, string $subtype, ?string $class ): void {
		self::split();
		$journal = array( 'object' => $object );
		self::assertSame( $subtype, self::subtype_in( $journal ), 'the subtype the core reads' );
		self::assertSame( $class, self::writer_of( $journal ), 'writer_of()' );
		self::assertSame( $class, AB_MCP_Sync_Engine::writer( $object['kind'] ?? 'post', $subtype ), 'writer( $kind, $subtype )' );
		self::assertNull( AB_MCP_Sync_Writers::whole( $object['kind'] ?? 'post' ), 'no whole kind' );
	}

	/**
	 * Prüft: (T2-7, B2) post registered by subtype, wp_template by a writer
	 * with the rule ref_of() and page by one without: the way back reads the
	 * object of this site a journal names (live_ref_of()) by the writer of
	 * the subtype of the journal, the template by the rule of its writer, the
	 * page as a number.
	 * Sonst: for a kind registered by subtype (templates, navigation) the way
	 * back would look for the object by the rule of a wrong writer or of
	 * none, and miss it.
	 */
	public function testTheWayBackReadsTheObjectOfAJournalByTheWriterOfItsSubtype(): void {
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'wp_template' ), PostWriterWithRefOf::class ) );
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'page' ), PostWriterWithoutRefOf::class ) );
		$live = static fn( array $object ) => ( new ReflectionMethod( AB_MCP_Sync_Revert::class, 'live_ref_of' ) )->invoke( null, $object );
		self::assertSame( 'template 7', $live( array( 'kind' => 'post', 'identity' => array( 'post_type' => 'wp_template', 'post_name' => 'single' ), 'live_ref' => '7' ) ), 'The template by the rule ref_of() of the writer of its subtype.' );
		self::assertSame( 8, $live( array( 'kind' => 'post', 'identity' => array( 'post_type' => 'page', 'post_name' => 'about' ), 'live_ref' => '8' ) ), 'The page, whose writer has no rule, by its number.' );
	}
}
