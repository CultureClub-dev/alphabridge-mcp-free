<?php
/**
 * AB_MCP_Meta_Right::ask(): the default «no» of WordPress for a protected
 * key without a rule is told apart from the «no» of anybody else.
 *
 * What must hold, for edit, add and delete alike:
 *
 * - UNRULED only where that default alone stands in the way: the account may
 *   edit the post, the key is protected, nobody made a rule for it, and the
 *   capability of the question is the only one missing.
 * - Every rule, every veto at map_meta_cap or user_has_cap, and a capability
 *   denied by name win.
 * - Asking changes nothing: the key and every other key stay protected while
 *   ask() runs, after it, and after an error in a filter.
 *
 * map_meta_cap() and WP_User::has_cap() are WordPress' own (meta-cap-stubs.php).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Meta_Right;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/class-meta-right.php';
require_once __DIR__ . '/meta-cap-stubs.php';

final class MetaRightTest extends TestCase {

	private const KEY    = 'rank_math_title';
	private const EDITOR = array( 'edit_posts' => true, 'edit_others_posts' => true );

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_post( 12, array( 'post_author' => 1 ) );
		ab_test_add_post( 13, array( 'post_author' => 1 ) );
		ab_test_rank_math_set_up();
		ab_test_caps_user( 2, self::EDITOR );
	}

	/** @return array<string,array{0:string}> */
	public static function ops(): array {
		return array( 'edit' => array( 'edit' ), 'add' => array( 'add' ), 'delete' => array( 'delete' ) );
	}

	#[DataProvider( 'ops' )]
	public function testOnlyTheDefaultStandsInTheWay( string $op ): void {
		self::assertFalse( current_user_can( "{$op}_post_meta", 12, self::KEY ), 'WordPress refuses.' );
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ) );
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 12, '_any_protected_key', $op ), 'It answers for any key; the caller decides which keys count.' );
	}

	#[DataProvider( 'ops' )]
	public function testWhatWordPressAllowsIsYes( string $op ): void {
		self::assertSame( AB_MCP_Meta_Right::YES, AB_MCP_Meta_Right::ask( 12, 'subtitle', $op ), 'An unprotected key.' );
		ab_test_caps_user( 2, self::EDITOR + array( "{$op}_post_meta" => true ) );
		self::assertSame( AB_MCP_Meta_Right::YES, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), 'The capability granted, as Yoast SEO grants it.' );
	}

	#[DataProvider( 'ops' )]
	public function testWithoutTheRightToThePostItIsNo( string $op ): void {
		ab_test_caps_user( 3, array( 'edit_posts' => true ) );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), 'A post of somebody else.' );
		ab_test_caps_user( 2, self::EDITOR );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 99, self::KEY, $op ), 'No such post.' );

		add_filter( 'user_has_cap', static fn( array $all, array $caps, array $args ): array => 'edit_post' === $args[0] ? array() : $all );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), 'A plugin that refuses the post, and only that question.' );
	}

	/** @return array<string,array{0:string,1:string}> */
	public static function rules(): array {
		$out = array();
		foreach ( array_keys( self::ops() ) as $op ) {
			foreach ( array( 'auth_post_meta_rank_math_title_for_post', 'auth_post_meta_rank_math_title', 'auth_post_post_meta_rank_math_title' ) as $hook ) {
				$out[ "$op, $hook" ] = array( $op, $hook );
			}
		}
		return $out;
	}

	#[DataProvider( 'rules' )]
	public function testAnyRuleForTheKeyWins( string $op, string $hook ): void {
		self::assertFalse( AB_MCP_Meta_Right::has_rule( self::KEY, 'post' ) );
		add_filter( $hook, '__return_false' );
		self::assertTrue( AB_MCP_Meta_Right::has_rule( self::KEY, 'post' ) );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ) );
		self::assertFalse( AB_MCP_Meta_Right::has_rule( 'rank_math_description', 'post' ), 'A rule counts for its own key.' );
	}

	#[DataProvider( 'ops' )]
	public function testACapabilityDeniedByNameWins( string $op ): void {
		ab_test_caps_user( 2, self::EDITOR + array( "{$op}_post_meta" => false ) );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), 'Denied in the account.' );

		ab_test_caps_user( 2, self::EDITOR );
		add_filter( 'user_has_cap', static fn( array $all, array $caps, array $args ): array => "{$op}_post_meta" === $args[0] ? array( "{$op}_post_meta" => false ) + $all : $all );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), 'Denied by a filter.' );
	}

	/**
	 * Filters at map_meta_cap that say no to this question, or ask for more.
	 *
	 * @return array<string,array{0:callable}> fn( string[] $caps, string $cap, int $user, array $args ): string[]
	 */
	public static function vetoes(): array {
		$asked = static fn( string $cap ): bool => 1 === preg_match( '/^(edit|add|delete)_post_meta$/', $cap );
		return array(
			'do_not_allow instead'                         => array( static fn( $caps, $cap ) => $asked( $cap ) ? array( 'do_not_allow' ) : $caps ),
			'do_not_allow added'                           => array( static fn( $caps, $cap ) => $asked( $cap ) ? array_merge( $caps, array( 'do_not_allow' ) ) : $caps ),
			'do_not_allow while the key is protected'      => array( static fn( $caps, $cap, $user, $args ) => $asked( $cap ) && is_protected_meta( $args[1], 'post' ) ? array( 'do_not_allow' ) : $caps ),
			'another capability the account does not have' => array( static fn( $caps, $cap ) => $asked( $cap ) ? array_merge( $caps, array( 'manage_options' ) ) : $caps ),
		);
	}

	#[DataProvider( 'vetoes' )]
	public function testAVetoOnTheQuestionWins( callable $veto ): void {
		add_filter( 'map_meta_cap', $veto, 10, 4 );
		foreach ( array_keys( self::ops() ) as $op ) {
			self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ), $op );
		}
	}

	/**
	 * Checks: the meta of a revision is the meta of its post, for WordPress
	 * writes it there (update_post_meta(), delete_post_meta()), so the rule
	 * for the type of the post decides, and so does a veto on its id.
	 * Otherwise the id of a revision would lead past the rule.
	 */
	#[DataProvider( 'ops' )]
	public function testARevisionIsAnsweredForThePostItBelongsTo( string $op ): void {
		ab_test_add_post( 14, array( 'post_type' => 'revision', 'post_parent' => 12 ) );
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 14, self::KEY, $op ), 'No rule: as for the post.' );
		add_filter( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 12 === (int) ( $args[0] ?? 0 ) && "{$op}_post_meta" === $cap ? array( 'do_not_allow' ) : $caps, 10, 4 );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 14, self::KEY, $op ), 'A veto on the post.' );
		unset( $GLOBALS['ab_test_filters']['map_meta_cap'] );
		add_filter( 'auth_post_meta_' . self::KEY . '_for_post', '__return_false' );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 14, self::KEY, $op ), 'A rule for the type of the post.' );
	}

	/**
	 * Checks: a rule is looked for under the subtype WordPress uses, which a
	 * plugin may set for one post (get_object_subtype_post).
	 * Otherwise a rule WordPress applies would count as none.
	 */
	#[DataProvider( 'ops' )]
	public function testARuleForASubtypeOfAPluginWins( string $op ): void {
		add_filter( 'get_object_subtype_post', static fn( $subtype, $id ) => 12 === (int) $id ? 'event' : $subtype, 10, 2 );
		add_filter( 'auth_post_meta_' . self::KEY . '_for_event', '__return_false' );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY, $op ) );
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 13, self::KEY, $op ), 'The rule is not for this post.' );
	}

	/**
	 * Checks: with do_not_allow the answer is no at once, and user_has_cap is
	 * not asked again, as WordPress does not ask it for a network administrator.
	 */
	public function testDoNotAllowEndsTheQuestion(): void {
		$GLOBALS['ab_test_multisite']    = true;
		$GLOBALS['ab_test_super_admins'] = array( 2 );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'edit_post_meta' === $cap ? array_merge( $caps, array( 'do_not_allow' ) ) : $caps, 10, 4 );
		$asked = 0;
		add_filter(
			'user_has_cap',
			static function ( array $all, array $caps, array $args ) use ( &$asked ) {
				$asked += 'edit_post_meta' === $args[0] ? 1 : 0;
				return $all;
			}
		);
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
		self::assertSame( 0, $asked );
	}

	public function testDoNotAllowCannotBeHeld(): void {
		ab_test_caps_user( 2, self::EDITOR + array( 'do_not_allow' => true ) );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'edit_post_meta' === $cap ? array_merge( $caps, array( 'do_not_allow' ) ) : $caps, 10, 4 );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
	}

	public function testEverybodyMayExistAsForWordPress(): void {
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'edit_post_meta' === $cap ? array_merge( $caps, array( 'exist', 'edit_post_meta' ) ) : $caps, 10, 4 );
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 12, self::KEY ), 'exist is held by everyone, and a capability named twice is one.' );
	}

	public function testAnotherCapabilityTakenAwayForThisQuestionWins(): void {
		add_filter( 'user_has_cap', static fn( array $all, array $caps, array $args ): array => 'edit_post_meta' === $args[0] ? array_diff_key( $all, array( 'edit_others_posts' => true ) ) : $all );
		self::assertTrue( current_user_can( 'edit_post', 12 ), 'The post itself stays editable.' );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
	}

	public function testAFilterThatGuardsAnUnprotectedKeyIsNotTheDefault(): void {
		add_filter( 'map_meta_cap', static fn( $caps, $cap, $user, $args ) => 'edit_post_meta' === $cap && 'subtitle' === $args[1] ? array_merge( $caps, array( 'edit_post_meta' ) ) : $caps, 10, 4 );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, 'subtitle' ), 'The default never refuses an unprotected key.' );
	}

	public function testANetworkAdministratorIsAnsweredAsByWordPress(): void {
		$GLOBALS['ab_test_multisite']    = true;
		$GLOBALS['ab_test_super_admins'] = array( 2 );
		self::assertSame( AB_MCP_Meta_Right::YES, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'edit_post_meta' === $cap ? array( 'do_not_allow' ) : $caps, 10, 4 );
		self::assertSame( AB_MCP_Meta_Right::NO, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
	}

	public function testAskingLeavesEveryKeyProtected(): void {
		$seen = array();
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap ) use ( &$seen ) {
				if ( 'edit_post_meta' === $cap ) {
					$seen[] = array( is_protected_meta( self::KEY, 'post' ), is_protected_meta( 'rank_math_robots', 'post' ) );
				}
				return $caps;
			},
			10,
			4
		);
		$nested = array();
		add_filter(
			'user_has_cap',
			static function ( array $all, array $caps, array $args ) use ( &$nested ) {
				if ( 'edit_post_meta' === $args[0] && 12 === $args[2] ) {
					$nested[] = current_user_can( 'edit_post_meta', 13, self::KEY );
				}
				return $all;
			}
		);
		$before = $GLOBALS['ab_test_filters'];
		self::assertSame( AB_MCP_Meta_Right::UNRULED, AB_MCP_Meta_Right::ask( 12, self::KEY ) );
		self::assertNotSame( array(), $seen );
		self::assertNotContains( array( false, true ), $seen, 'This key stays protected while it is asked.' );
		self::assertNotContains( array( true, false ), $seen, 'So does another one.' );
		self::assertNotContains( array( false, false ), $seen );
		self::assertSame( array( false ), array_values( array_unique( $nested ) ), 'The same key of another post, asked meanwhile, is refused as ever.' );
		self::assertSame( $before, $GLOBALS['ab_test_filters'], 'No filter is left behind.' );
	}

	public function testAnErrorInAFilterLeavesTheKeyProtected(): void {
		$before = $GLOBALS['ab_test_filters'];
		$calls  = 0;
		add_filter(
			'user_has_cap',
			static function ( array $all, array $caps, array $args ) use ( &$calls ) {
				if ( 'edit_post_meta' === $args[0] && 2 === ++$calls ) {
					throw new \RuntimeException( 'A plugin failed.' );
				}
				return $all;
			}
		);
		try {
			AB_MCP_Meta_Right::ask( 12, self::KEY );
			self::fail( 'The error of the plugin is passed on.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'A plugin failed.', $e->getMessage() );
		}
		unset( $GLOBALS['ab_test_filters']['user_has_cap'] );
		self::assertSame( $before, $GLOBALS['ab_test_filters'] );
		self::assertTrue( is_protected_meta( self::KEY, 'post' ) );
	}
}
