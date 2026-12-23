<?php
/**
 * wp_seo_set and the rights of the SEO fields, with map_meta_cap() and
 * WP_User::has_cap() of WordPress deciding (meta-cap-stubs.php).
 *
 * The cause it shows: WordPress lets nobody, administrators included, edit
 * a protected meta key for which no rule is registered (map_meta_cap(),
 * case 'edit_post_meta': the primitive capability edit_post_meta, which no
 * role has). Rank Math, once set up, calls its own keys protected through
 * is_protected_meta and registers no rule, so the default of WordPress
 * refuses, not Rank Math. Yoast SEO's keys are protected as well, but Yoast
 * grants edit_post_meta for them to whoever may edit the post (user_has_cap,
 * allow_custom_field_edits()).
 *
 * The SEO plugin is told by its constant, which cannot be taken back in a
 * process, so the tests run in processes of their own.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Tools_Content;
use AB_MCP_Tools_Seo;
use AB_MCP_Undo_Meta;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/tools/class-tools-content.php';
require_once __DIR__ . '/../includes/tools/class-tools-seo.php';
require_once __DIR__ . '/../includes/undo/class-undo-meta.php';
require_once __DIR__ . '/meta-cap-stubs.php';

final class SeoSetRightsTest extends TestCase {

	private const ADMIN  = array( 'edit_posts' => true, 'edit_others_posts' => true, 'manage_options' => true, 'rank_math_onpage_general' => true );
	private const EDITOR = array( 'edit_posts' => true, 'edit_others_posts' => true, 'rank_math_onpage_general' => true );
	private const AUTHOR = array( 'edit_posts' => true, 'rank_math_onpage_general' => true );

	private const HANDOVER          = ' Pass this on to the person you are working for in a friendly way, with the steps and the link, and try again once it is done; do not look for a way around it.';
	private const RANK_MATH_SAYS_NO = 'Rank Math does not let your role edit SEO titles and descriptions. An administrator can allow it under Rank Math → Role Manager ("On-Page General Settings"). If Role Manager is not listed there, switch it on in the Rank Math dashboard first. Direct link: https://example.test/wp-admin/admin.php?page=rank-math' . self::HANDOVER;
	private const RULE_SAYS_NO      = 'The SEO field rank_math_title was not changed: a rule on this site keeps this tool from writing it. In the SEO panel of the post editor the person can still change it. Direct link: https://example.test/wp-admin/post.php?post=12&action=edit' . self::HANDOVER;

	protected function setUp(): void {
		ab_test_reset();
		ab_test_add_post( 12, array( 'post_author' => 1 ) );
		ab_test_add_post( 13, array( 'post_author' => 1, 'post_type' => 'page' ) );
	}

	/**
	 * Checks: with Rank Math set up, an administrator and an editor set the
	 * SEO fields of a post and a page they may edit, as before it was set up.
	 * Otherwise wp_seo_set refuses every account on every site with Rank Math,
	 * and tells the person to connect as an administrator, who is refused too.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWhoMayEditThePostSetsTheFieldsOfRankMathOnceItIsSetUp(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		$written = array(
			'administrator, post' => 'written',
			'administrator, page' => 'written',
			'editor, post'        => 'written',
			'editor, page'        => 'written',
		);
		self::assertSame( $written, self::outcomes(), 'Before Rank Math is set up its keys are not protected.' );
		ab_test_rank_math_set_up();
		self::assertSame( $written, self::outcomes(), 'Rank Math set up: its keys are protected and no rule is registered for them.' );
	}

	/**
	 * Checks: with Rank Math set up, an account that may not edit the post, a
	 * rule of another plugin that says no for a field, and wp_update_post_meta
	 * for a key of Rank Math stay refused, and nothing is stored.
	 * Otherwise letting wp_seo_set past the default of WordPress would open
	 * the posts of others, overrule a plugin's rule, or open protected keys to
	 * the tool that takes any key.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testAnAccountWithoutThePostARuleThatSaysNoAndAForeignKeyStayRefused(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		ab_test_rank_math_set_up();

		ab_test_caps_user( 3, self::AUTHOR );
		$author = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Of an author' ) );
		self::assertInstanceOf( \WP_Error::class, $author, 'An author may not edit the post of the administrator.' );
		self::assertSame( 'ab_mcp_forbidden', $author->get_error_code() );

		ab_test_caps_user( 1, self::ADMIN );
		foreach ( array( 'rank_math_title', 'rank_math_robots' ) as $key ) {
			$meta = AB_MCP_Tools_Content::update_post_meta_tool( array( 'id' => 12, 'key' => $key, 'value' => 'Any key' ) );
			self::assertInstanceOf( \WP_Error::class, $meta, "wp_update_post_meta does not write the protected key $key." );
			self::assertSame( 'ab_mcp_forbidden_meta', $meta->get_error_code() );
		}

		add_filter( 'auth_post_meta_rank_math_title', '__return_false' );
		$rule = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Against the rule' ) );
		self::assertInstanceOf( \WP_Error::class, $rule, 'The rule of a plugin for the key decides.' );
		self::assertSame( 'ab_mcp_forbidden_meta', $rule->get_error_code() );
		self::assertSame( self::RULE_SAYS_NO, $rule->get_error_message(), 'It names the field, and the panel that still writes it.' );

		self::assertSame( array(), $GLOBALS['ab_test_meta_updated'], 'Nothing is stored.' );
	}

	/**
	 * Checks: a field the post does not have yet is created, so a plugin that
	 * forbids to add it is asked as well; the field the post has is changed.
	 * Otherwise the first value of a field would be written against a veto.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testAVetoOnAddingAFieldCountsWhileThePostHasNone(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		ab_test_rank_math_set_up();
		ab_test_caps_user( 1, self::ADMIN );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'add_post_meta' === $cap ? array( 'do_not_allow' ) : $caps, 10, 4 );
		$none = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'First' ) );
		self::assertInstanceOf( \WP_Error::class, $none );
		self::assertSame( self::RULE_SAYS_NO, $none->get_error_message() );
		self::assertSame( array(), $GLOBALS['ab_test_meta_updated'], 'Nothing is stored.' );

		$GLOBALS['ab_test_meta'][12]['rank_math_title'] = array( 'There' );
		self::assertIsArray( AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Changed' ) ) );
		self::assertSame( 'Changed', get_post_meta( 12, 'rank_math_title', true ) );
	}

	/**
	 * Checks: the id of a revision does not lead past the rule for its post.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testARevisionDoesNotLeadPastTheRuleOfItsPost(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		ab_test_rank_math_set_up();
		ab_test_caps_user( 1, self::ADMIN );
		ab_test_add_post( 14, array( 'post_type' => 'revision', 'post_parent' => 12 ) );
		add_filter( 'auth_post_meta_rank_math_title_for_post', '__return_false' );
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 14, 'title' => 'Through the revision' ) ) );
		self::assertSame( array(), $GLOBALS['ab_test_meta_updated'], 'Nothing is stored.' );
		unset( $GLOBALS['ab_test_filters']['auth_post_meta_rank_math_title_for_post'] );

		$GLOBALS['ab_test_meta'][12]['rank_math_title'] = array( 'There' );
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'add_post_meta' === $cap ? array( 'do_not_allow' ) : $caps, 10, 4 );
		self::assertIsArray( AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 14, 'title' => 'Changed' ) ), 'The post has the field, so nothing is added.' );
		self::assertSame( 'Changed', get_post_meta( 12, 'rank_math_title', true ), 'Written where WordPress writes it.' );
	}

	/**
	 * Checks: Rank Math's own right decides once its keys are protected, and
	 * the refusal says where it is given; a right withdrawn after a value was
	 * set leaves that value.
	 * Otherwise wp_seo_set would allow more than Rank Math does in its panel.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testWithoutRankMathsOwnRightTheFieldsStay(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		$without = array_diff_key( self::EDITOR, array( 'rank_math_onpage_general' => true ) );

		ab_test_caps_user( 2, $without );
		self::assertIsArray( AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Before' ) ), 'Before Rank Math is set up WordPress says yes, as until now.' );

		ab_test_rank_math_set_up();
		$no = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'After' ) );
		self::assertInstanceOf( \WP_Error::class, $no );
		self::assertSame( 'ab_mcp_forbidden_meta', $no->get_error_code() );
		self::assertSame( self::RANK_MATH_SAYS_NO, $no->get_error_message() );
		self::assertSame( 'Before', get_post_meta( 12, 'rank_math_title', true ) );

		ab_test_caps_user( 2, self::EDITOR );
		self::assertIsArray( AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Allowed' ) ) );
		ab_test_caps_user( 2, array( 'rank_math_onpage_general' => false ) + self::EDITOR );
		self::assertInstanceOf( \WP_Error::class, AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'Withdrawn' ) ) );
		self::assertSame( 'Allowed', get_post_meta( 12, 'rank_math_title', true ) );
	}

	/**
	 * Checks: the exception is for the three fields of Rank Math, not for its
	 * other keys and not for those of another SEO plugin.
	 * Otherwise a provider that keeps its keys closed would be opened as well.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testOnlyTheThreeFieldsOfRankMathAreMeant(): void {
		define( 'WPSEO_VERSION', '29.1' );
		ab_test_rank_math_set_up();
		ab_test_caps_user( 1, self::ADMIN );
		foreach ( array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) as $key ) {
			self::assertNull( AB_MCP_Tools_Seo::field_refusal( 12, $key ), $key );
		}
		foreach ( array( 'rank_math_robots', '_yoast_wpseo_title', '_edit_lock' ) as $key ) {
			self::assertInstanceOf( \WP_Error::class, AB_MCP_Tools_Seo::field_refusal( 12, $key ), $key );
		}

		$yoast = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'T' ) );
		self::assertInstanceOf( \WP_Error::class, $yoast, 'Yoast SEO grants the right itself; where it does not, nothing is written.' );
		add_filter( 'user_has_cap', static fn( array $all, array $caps, array $args ): array => 'edit_post_meta' === $args[0] ? array( 'edit_post_meta' => true ) + $all : $all );
		self::assertSame( array( 'title' ), AB_MCP_Tools_Seo::set_seo( array( 'post_id' => 12, 'title' => 'T' ) )['changed'], 'As Yoast SEO grants it.' );
	}

	/**
	 * Checks: the undo of wp_seo_set asks the rule wp_seo_set asks, for the
	 * account and the site as they are now: it may put back what the tool may
	 * write, and a right withdrawn, a rule made since, the post of somebody
	 * else, another key and the undo of wp_update_post_meta stay refused.
	 * Otherwise wp_seo_set would hand out an undo token wp_undo then refuses,
	 * or an old token would write a field the account may no longer edit.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function testTheUndoAsksTheSameRuleNow(): void {
		define( 'RANK_MATH_VERSION', '1.0.285' );
		ab_test_rank_math_set_up();
		$why = static fn( string $tool, string $key ): string => AB_MCP_Undo_Meta::refusal( $tool, array( 'type' => 'post', 'id' => 12, 'keys' => array( $key => array( 'existed' => false ) ) ) );

		ab_test_caps_user( 2, self::EDITOR );
		foreach ( array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) as $key ) {
			self::assertSame( '', $why( 'wp_seo_set', $key ), $key );
			self::assertSame( 'forbidden', $why( 'wp_update_post_meta', $key ), "The undo of the tool that takes any key: $key" );
		}
		self::assertSame( 'forbidden', $why( 'wp_seo_set', '_yoast_wpseo_title' ), 'Yoast SEO grants the right itself.' );
		self::assertSame( 'protected_now', $why( 'wp_seo_set', 'rank_math_robots' ) );

		ab_test_caps_user( 2, array( 'rank_math_onpage_general' => false ) + self::EDITOR );
		self::assertSame( 'forbidden', $why( 'wp_seo_set', 'rank_math_title' ), 'Rank Math took its right back.' );
		ab_test_caps_user( 3, self::AUTHOR );
		self::assertSame( 'forbidden', $why( 'wp_seo_set', 'rank_math_title' ), 'The post of somebody else.' );

		ab_test_caps_user( 1, self::ADMIN );
		self::assertSame( '', $why( 'wp_seo_set', 'rank_math_title' ) );
		add_filter( 'auth_post_meta_rank_math_title', '__return_false' );
		self::assertSame( 'forbidden', $why( 'wp_seo_set', 'rank_math_title' ), 'A rule made since.' );
		self::assertSame( '', $why( 'wp_seo_set', 'rank_math_description' ), 'It counts for its own key.' );
	}

	/**
	 * What wp_seo_set does, by account and type.
	 *
	 * @return array<string,string> 'written', or what was said.
	 */
	private static function outcomes(): array {
		$out = array();
		foreach ( array( 'administrator' => array( 1, self::ADMIN ), 'editor' => array( 2, self::EDITOR ) ) as $role => $account ) {
			ab_test_caps_user( $account[0], $account[1] );
			foreach ( array( 'post' => 12, 'page' => 13 ) as $type => $id ) {
				$GLOBALS['ab_test_meta'][ $id ] = array();
				$set = AB_MCP_Tools_Seo::set_seo( array( 'post_id' => $id, 'title' => 'Fresh bread', 'description' => 'Baked daily', 'focus_keyword' => 'bread' ) );
				if ( $set instanceof \WP_Error ) {
					$out[ "$role, $type" ] = $set->get_error_message();
					continue;
				}
				self::assertSame( array( 'title', 'description', 'focus_keyword' ), $set['changed'] );
				self::assertSame( 'Fresh bread', get_post_meta( $id, 'rank_math_title', true ) );
				self::assertSame( 'Baked daily', get_post_meta( $id, 'rank_math_description', true ) );
				self::assertSame( 'bread', get_post_meta( $id, 'rank_math_focus_keyword', true ) );
				$out[ "$role, $type" ] = 'written';
			}
		}
		return $out;
	}
}
