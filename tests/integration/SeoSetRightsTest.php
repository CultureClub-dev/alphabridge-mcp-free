<?php
/**
 * wp_seo_set and the rights of the SEO fields, asked the way a connection
 * asks: over HTTP at the MCP endpoint, with the token of an account, on a
 * WordPress whose map_meta_cap() decides. The unit suite answers
 * current_user_can() with a stand-in and cannot show this.
 *
 * The cause it shows: WordPress lets nobody, administrators included, edit
 * a protected meta key for which no rule is registered (map_meta_cap(),
 * case 'edit_post_meta': the primitive capability edit_post_meta, which no
 * role has). Rank Math, once set up, calls its own keys protected through
 * is_protected_meta and registers no rule, so the default of WordPress
 * refuses, not Rank Math. Yoast SEO's keys are protected as well, but Yoast
 * grants edit_post_meta for them to whoever may edit the post (user_has_cap,
 * allow_custom_field_edits()). The stand-in for Rank Math is
 * fixtures/seo-rank-math/.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Settings;
use AB_MCP_Site_Mode;
use AB_MCP_Staging_Gate;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SeoSetRightsTest extends TestCase {

	/** The stand-in, a single file. */
	private const STAND_IN = 'ab-it-rank-math.php';

	/** @var array<string,string> Tokens by role. */
	private array $tokens = array();

	/** @var bool Whether this test made the folder mu-plugins. */
	private bool $made_folder = false;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		if ( ! is_dir( self::folder() ) ) {
			$this->made_folder = mkdir( self::folder(), 0755 );
		}
		if ( ! copy( __DIR__ . '/fixtures/seo-rank-math/' . self::STAND_IN, self::folder() . '/' . self::STAND_IN ) ) {
			throw new RuntimeException( 'Cannot put the stand-in for Rank Math on site a.' );
		}
		AB_MCP_Settings::set( AB_MCP_Site_Mode::KEY, AB_MCP_Site_Mode::FULL );
		AB_MCP_Settings::set( AB_MCP_Staging_Gate::SETTING, AB_MCP_Staging_Gate::OFF );
		// Rank Math gives these roles its own right to the fields at its activation.
		foreach ( array( 'administrator', 'editor', 'author' ) as $role ) {
			get_role( $role )->add_cap( 'rank_math_onpage_general' );
		}
		$this->tokens = array( 'administrator' => AB_MCP_IT_Sites::credential( 'a', 'mcp_token' ) );
		foreach ( array( 'editor', 'author' ) as $role ) {
			$user = wp_insert_user(
				array(
					'user_login' => "seo-$role",
					'user_pass'  => wp_generate_password( 24 ),
					'role'       => $role,
				)
			);
			self::assertIsInt( $user );
			$this->tokens[ $role ] = AB_MCP_Settings::add_token( $user, "SEO rights, $role", 'full' );
		}
	}

	protected function tearDown(): void {
		if ( is_file( self::folder() . '/' . self::STAND_IN ) ) {
			unlink( self::folder() . '/' . self::STAND_IN );
		}
		if ( $this->made_folder ) {
			rmdir( self::folder() );
		}
		AB_MCP_IT_Sites::reset( 'a' );
	}

	/**
	 * Prüft: with Rank Math set up, an administrator and an editor set the
	 * SEO fields of a post and a page they may edit, and wp_undo puts them
	 * back, as before Rank Math was set up.
	 * Sonst: wp_seo_set refuses every account on every site with Rank Math,
	 * and tells the person to connect as an administrator, who is refused too.
	 */
	public function testWhoMayEditThePostSetsTheFieldsOfRankMathOnceItIsSetUp(): void {
		$written = array(
			'administrator, post' => 'written, put back',
			'administrator, page' => 'written, put back',
			'editor, post'        => 'written, put back',
			'editor, page'        => 'written, put back',
		);
		self::assertSame( $written, $this->outcomes(), 'Before Rank Math is set up its keys are not protected.' );
		update_option( 'ab_it_rank_math_set_up', '1' );
		self::assertSame( $written, $this->outcomes(), 'Rank Math set up: its keys are protected and no rule is registered for them.' );
	}

	/**
	 * Prüft: with Rank Math set up, an account that may not edit the post, a
	 * rule of another plugin that says no for a field, and wp_update_post_meta
	 * for a key of Rank Math stay refused, and nothing is stored.
	 * Sonst: letting wp_seo_set past the default of WordPress would open the
	 * posts of others, overrule a plugin's rule, or open protected keys to the
	 * tool that takes any key.
	 */
	public function testAnAccountWithoutThePostARuleThatSaysNoAndAForeignKeyStayRefused(): void {
		update_option( 'ab_it_rank_math_set_up', '1' );
		$post = self::entry( 'post' );

		$author = $this->call( 'author', 'wp_seo_set', array( 'post_id' => $post, 'title' => 'Of an author' ) );
		self::assertTrue( $author['isError'], 'An author may not edit the post of the administrator.' );

		foreach ( array( 'rank_math_title', 'rank_math_robots' ) as $key ) {
			$meta = $this->call( 'administrator', 'wp_update_post_meta', array( 'id' => $post, 'key' => $key, 'value' => 'Any key' ) );
			self::assertTrue( $meta['isError'], "wp_update_post_meta does not write the protected key $key." );
		}

		update_option( 'ab_it_rank_math_rule', '1' );
		$rule = $this->call( 'administrator', 'wp_seo_set', array( 'post_id' => $post, 'title' => 'Against the rule' ) );
		self::assertTrue( $rule['isError'], 'The rule of a plugin for the key decides.' );
		self::assertStringContainsString( 'rank_math_title', $rule['content'][0]['text'], 'The refusal names the field.' );

		self::assertSame( array(), self::stored( $post ), 'Nothing is stored.' );
	}

	/**
	 * Prüft: with Rank Math set up, what Rank Math or a rule of the site
	 * forbids an account after it set a field holds for the undo with the old
	 * token too; the value stays, and goes back once both are gone.
	 * Sonst: an old token would write a field its account may no longer edit.
	 */
	public function testARightWithdrawnAndARuleMadeSinceHoldForTheUndoToo(): void {
		update_option( 'ab_it_rank_math_set_up', '1' );
		$post = self::entry( 'post' );
		$set  = $this->call( 'editor', 'wp_seo_set', array( 'post_id' => $post, 'title' => 'Fresh bread' ) );
		self::assertFalse( $set['isError'], $set['content'][0]['text'] );
		$undo = array( 'token' => (string) $set['structuredContent']['undo'] );
		$kept = array( 'rank_math_title' => 'Fresh bread' );
		self::assertSame( $kept, self::stored( $post ) );

		get_role( 'editor' )->remove_cap( 'rank_math_onpage_general' );
		$again = $this->call( 'editor', 'wp_seo_set', array( 'post_id' => $post, 'title' => 'Withdrawn' ) );
		self::assertTrue( $again['isError'] );
		self::assertStringContainsString( 'Rank Math does not let your role edit SEO titles and descriptions.', $again['content'][0]['text'] );
		$this->call( 'editor', 'wp_undo', $undo );
		self::assertSame( $kept, self::stored( $post ), 'Without Rank Math\'s own right the value stays.' );

		get_role( 'editor' )->add_cap( 'rank_math_onpage_general' );
		update_option( 'ab_it_rank_math_rule', '1' );
		$this->call( 'editor', 'wp_undo', $undo );
		self::assertSame( $kept, self::stored( $post ), 'Against a rule for the key the value stays.' );

		delete_option( 'ab_it_rank_math_rule' );
		$back = $this->call( 'editor', 'wp_undo', $undo );
		self::assertSame( array(), self::stored( $post ), $back['content'][0]['text'] );
	}

	/**
	 * What wp_seo_set and then wp_undo do, by account and type.
	 *
	 * @return array<string,string> 'written, put back', or what was said.
	 */
	private function outcomes(): array {
		$out = array();
		foreach ( array( 'administrator', 'editor' ) as $role ) {
			foreach ( array( 'post', 'page' ) as $type ) {
				$id     = self::entry( $type );
				$fields = array(
					'title'         => 'Fresh bread',
					'description'   => 'Baked daily',
					'focus_keyword' => 'bread',
				);
				$set    = $this->call( $role, 'wp_seo_set', array( 'post_id' => $id ) + $fields );
				if ( $set['isError'] ) {
					$out[ "$role, $type" ] = $set['content'][0]['text'];
					continue;
				}
				self::assertSame(
					array(
						'rank_math_description'   => 'Baked daily',
						'rank_math_focus_keyword' => 'bread',
						'rank_math_title'         => 'Fresh bread',
					),
					self::stored( $id )
				);
				$undo                  = $this->call( $role, 'wp_undo', array( 'token' => (string) $set['structuredContent']['undo'] ) );
				$out[ "$role, $type" ] = array() === self::stored( $id ) ? 'written, put back' : 'written, not put back: ' . $undo['content'][0]['text'];
			}
		}
		return $out;
	}

	/** A published entry of the administrator. */
	private static function entry( string $type ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => 'Bakery',
				'post_author' => AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'],
			)
		);
		self::assertIsInt( $id );
		self::assertGreaterThan( 0, $id );
		return $id;
	}

	/**
	 * The rows of Rank Math's keys of an entry, from the database.
	 *
	 * @return array<string,string>
	 */
	private static function stored( int $id ): array {
		$out = array();
		foreach ( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => $id ) ) as $row ) {
			if ( 0 === strpos( (string) $row['meta_key'], 'rank_math_' ) ) {
				$out[ $row['meta_key'] ] = (string) $row['meta_value'];
			}
		}
		ksort( $out );
		return $out;
	}

	/** The result of a tool called over HTTP with the token of an account. */
	private function call( string $role, string $tool, array $arguments ): array {
		$response = wp_remote_post(
			AB_MCP_IT_Sites::url( 'a', '/?rest_route=' . rawurlencode( AB_MCP_IT_Sites::MCP_ROUTE ) ),
			array(
				'timeout' => 60,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->tokens[ $role ],
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => (string) json_encode(
					array(
						'jsonrpc' => '2.0',
						'id'      => 1,
						'method'  => 'tools/call',
						'params'  => array(
							'name'      => $tool,
							'arguments' => $arguments,
						),
					)
				),
			)
		);
		self::assertIsArray( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$answer = json_decode( $raw, true );
		self::assertIsArray( $answer['result']['content'] ?? null, $raw );
		return $answer['result'] + array( 'isError' => false );
	}

	/** The folder of the must-use plugins of site A. */
	private static function folder(): string {
		return AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/mu-plugins';
	}
}
