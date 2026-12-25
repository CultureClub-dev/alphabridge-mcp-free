<?php
/**
 * A refusal names the way: what does not work, why, and what makes it work —
 * the switch and where it is, the right and who has it, the tool or
 * parameter to use instead. One case per kind of refusal, and for the
 * notes that are no WP_Error; on top, every literal WP_Error message under
 * includes/ is read from the source and must name a way, so a text that
 * loses its way fails even without a case of its own. Errors WordPress
 * itself returns are passed on as they come and are not checked here.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_Auth;
use AB_MCP_Builders;
use AB_MCP_REST_Controller;
use AB_MCP_Security;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Content;
use AB_MCP_Tools_Media;
use AB_MCP_Tools_Meta_Auth;
use AB_MCP_Tools_Seo;
use AB_MCP_Tools_Taxonomy_Comments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use WP_REST_Request;

require_once __DIR__ . '/../includes/tools/class-tools-meta-auth.php';
require_once __DIR__ . '/../includes/tools/class-tools-seo.php';
require_once __DIR__ . '/answer-way-stubs.php';

final class AnswerWayTest extends TestCase {

	protected function setUp(): void {
		ab_test_reset();
		$GLOBALS['ab_test_way'] = array();
		self::scope( 'full' );
	}

	protected function tearDown(): void {
		self::scope( 'full' );
	}

	private static function scope( string $scope ): void {
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, $scope );
	}

	private static function message( $res ): string {
		self::assertInstanceOf( \WP_Error::class, $res );
		return (string) $res->get_error_message();
	}

	private static function allow( string ...$caps ): void {
		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => array() === $caps || in_array( $cap, $caps, true );
	}

	/* ------------------------------------------------- the policy gate */

	/**
	 * Each refusal of the policy gate ends with the direct link and the
	 * request to pass it on and try again (AB_MCP_Guidance::compose()).
	 */
	private static function assertLeadsTo( string $url, string $msg ): void {
		self::assertStringContainsString( ' Direct link: ' . $url . ' ', $msg );
		self::assertStringEndsWith( \AB_MCP_Guidance::handover(), $msg );
		self::assertStringContainsString( 'Pass this on to the person you are working for in a friendly way', $msg );
		self::assertStringContainsString( 'try again once it is done', $msg );
	}

	public function testAMissingCapabilityNamesTheAccountAndTheRole(): void {
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$GLOBALS['ab_test_can']          = static fn(): bool => false;
		$msg = self::message( AB_MCP_Security::authorize( 'wp_list_posts', array( 'capability' => 'edit_posts' ) ) );
		self::assertStringStartsWith( 'The account of this connection lacks the capability "edit_posts" that the tool "wp_list_posts" needs.', $msg );
		self::assertStringContainsString( 'ask an administrator to give the account "user3" a role with the capability "edit_posts" under Users, or connect the app again with an account that has it', $msg );
		self::assertLeadsTo( 'https://example.test/wp-admin/users.php', $msg );
	}

	public function testADisabledToolNamesTheSwitch(): void {
		self::allow();
		update_option( 'ab_mcp_tool_state', array( 'wp_list_posts' => false ) );
		$res = AB_MCP_Security::authorize( 'wp_list_posts', array( 'capability' => 'edit_posts' ) );
		self::assertSame( 'ab_mcp_tool_disabled', $res->get_error_code() );
		self::assertStringContainsString( 'The tool "wp_list_posts" is switched off under Single tools of AlphaBridge MCP on this site.', self::message( $res ) );
		self::assertStringContainsString( 'an administrator switches "wp_list_posts" on under AlphaBridge → AI Connection → Single tools and saves the changes', self::message( $res ) );
		self::assertLeadsTo( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-tool-wp_list_posts', self::message( $res ) );
	}

	public function testReadModeNamesTheSwitchAndTheRisk(): void {
		self::allow();
		$res = AB_MCP_Security::authorize( 'wp_update_post', array( 'capability' => 'edit_posts' ) );
		self::assertSame( 'ab_mcp_read_mode', $res->get_error_code() );
		self::assertStringStartsWith( 'Write access is off on this site, so the tool "wp_update_post" did not run: it changes the site', self::message( $res ) );
		self::assertStringContainsString( 'an administrator can switch on write access at the top of AlphaBridge → AI Connection', self::message( $res ) );
		self::assertStringContainsString( 'at the site owner\'s own risk', self::message( $res ) );
		self::assertLeadsTo( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-mode', self::message( $res ) );
	}

	public function testANarrowAccessLevelNamesHowToWidenIt(): void {
		self::allow();
		self::scope( 'read' );
		// The scope is checked after the site mode; in Read the mode answers first.
		update_option( 'ab_mcp_options', array( 'site_mode' => 'full' ) );
		$res = AB_MCP_Security::authorize( 'wp_update_post', array( 'capability' => 'edit_posts' ) );
		self::assertSame( 'ab_mcp_scope', $res->get_error_code() );
		self::assertStringStartsWith( 'This connection has the access level "Read only", which does not include the tool "wp_update_post".', self::message( $res ) );
		self::assertStringContainsString( 'connect the app again and choose the access level "Full" on the consent screen', self::message( $res ) );
		self::assertStringContainsString( 'AlphaBridge → AI Connection', self::message( $res ) );
		self::assertLeadsTo( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-connections', self::message( $res ) );
	}

	public function testTheRateLimitSaysHowManyAndHowLongToWait(): void {
		self::allow();
		update_option( 'ab_mcp_options', array( 'rate_limit_per_min' => 1 ) );
		self::assertTrue( AB_MCP_Security::authorize( 'wp_list_posts', array( 'capability' => 'edit_posts' ) ) );
		$res = AB_MCP_Security::authorize( 'wp_list_posts', array( 'capability' => 'edit_posts' ) );
		self::assertSame( 'ab_mcp_rate_limited', $res->get_error_code() );
		self::assertStringContainsString( 'at most 1 tool calls per minute', self::message( $res ) );
		self::assertStringContainsString( 'Wait until the next minute', self::message( $res ) );
	}

	/* ------------------------------------------------------ the tools */

	public function testAMissingPostNamesTheToolsThatFindIt(): void {
		self::allow();
		$msg = self::message( AB_MCP_Tools_Content::get_post( array( 'id' => 404 ) ) );
		self::assertStringContainsString( 'wp_list_posts', $msg );
	}

	public function testAnUnknownPostTypeNamesTheList(): void {
		self::allow();
		$msg = self::message( AB_MCP_Tools_Content::create_post( array( 'type' => 'nope', 'title' => 'X' ) ) );
		self::assertStringContainsString( 'wp_get_post_types', $msg );
	}

	public function testAnUnsupportedStatusNamesTheStatusesAndTheFilter(): void {
		self::allow();
		$msg = self::message( AB_MCP_Tools_Content::create_post( array( 'title' => 'X', 'status' => 'archived' ) ) );
		self::assertStringContainsString( 'draft, pending, publish, private and future', $msg );
		self::assertStringContainsString( 'ab_mcp_allowed_post_statuses', $msg );
	}

	public function testARefusedTrashNamesTheCheckAndWhatRemains(): void {
		self::allow();
		ab_test_add_post( 9, array( 'post_status' => 'publish' ) );
		$GLOBALS['ab_test_trash_refused'] = true;
		$msg = self::message( AB_MCP_Tools_Content::delete_post( array( 'id' => 9 ) ) );
		self::assertStringContainsString( 'could not be moved to the trash', $msg );
		self::assertStringContainsString( 'Check it with wp_get_post', $msg );
		self::assertStringContainsString( 'force=true, which cannot be undone', $msg );
		// The tool clears the old trash notes first, so the post is not
		// promised to be as it was.
		self::assertStringNotContainsString( 'unchanged', $msg );
	}

	public function testARefusedDeletionPromisesNothingAboutWhatIsLeft(): void {
		// wp_delete_post() removes terms, comments and custom fields before
		// the post's row and says false when only that last step fails.
		self::allow();
		ab_test_add_post( 10, array( 'post_status' => 'draft' ) );
		$GLOBALS['ab_test_delete_refused'] = true;
		$res = AB_MCP_Tools_Content::delete_post( array( 'id' => 10, 'force' => true ) );
		self::assertSame( 'ab_mcp_delete_failed', $res->get_error_code() );
		self::assertStringContainsString( 'Check it with wp_get_post', self::message( $res ) );
		self::assertStringNotContainsString( 'unchanged', self::message( $res ) );
	}

	public function testARefusedCommentDeletionPromisesNothingAboutWhatIsLeft(): void {
		self::allow();
		$GLOBALS['ab_test_comments'][4] = (object) array( 'comment_ID' => 4 );
		$res = AB_MCP_Tools_Taxonomy_Comments::delete_comment( array( 'comment_id' => 4, 'force' => true ) );
		self::assertSame( 'ab_mcp_delete_failed', $res->get_error_code() );
		self::assertStringContainsString( 'wp_get_comment', self::message( $res ) );
		self::assertStringNotContainsString( 'unchanged', self::message( $res ) );
	}

	/**
	 * Each media tool, asked for an id that is no file, names the list.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function mediaTools(): array {
		return array(
			'wp_get_media'    => array( 'get_media' ),
			'wp_update_media' => array( 'update_media' ),
			'wp_delete_media' => array( 'delete_media' ),
		);
	}

	#[DataProvider( 'mediaTools' )]
	public function testAMissingFileNamesTheMediaList( string $method ): void {
		self::allow();
		$res = AB_MCP_Tools_Media::$method( array( 'id' => 404, 'title' => 'X' ) );
		self::assertSame( 'ab_mcp_not_found', $res->get_error_code() );
		self::assertStringContainsString( 'Look it up with wp_list_media', self::message( $res ) );
	}

	public function testDeletingAPostAsAFileNamesTheMediaListNotOnlyAPlugin(): void {
		// delete_media lets any existing post through to wp_delete_attachment(),
		// which says false for everything that is not a file.
		self::allow();
		ab_test_add_post( 11, array( 'post_type' => 'page' ) );
		$res = AB_MCP_Tools_Media::delete_media( array( 'id' => 11 ) );
		self::assertSame( 'ab_mcp_delete_failed', $res->get_error_code() );
		self::assertStringContainsString( 'the id is not a file in the media library', self::message( $res ) );
		self::assertStringContainsString( 'wp_list_media', self::message( $res ) );
	}

	public function testADeletedFileSaysItCannotBeUndoneAndWhatToKeepFirst(): void {
		// Since 4.13.0 a deletion without a way back says so (undo_note).
		self::allow();
		ab_test_add_post( 12, array( 'post_type' => 'attachment' ) );
		$GLOBALS['ab_test_way']['attachment_deleted'] = true;
		$res = AB_MCP_Tools_Media::delete_media( array( 'id' => 12 ) );
		self::assertSame( array( 'deleted' => true, 'id' => 12, 'undo' => null ), array_slice( $res, 0, 3 ) );
		self::assertStringStartsWith( 'not undoable: ', $res['undo_note'] );
		self::assertStringContainsString( 'wp_get_media', $res['undo_note'] );
	}

	public function testAnAddressThatIsNotHttpNamesTheOtherUpload(): void {
		self::allow();
		$res = AB_MCP_Tools_Media::upload_from_url( array( 'url' => 'ftp://example.com/photo.jpg' ) );
		self::assertSame( 'ab_mcp_bad_url', $res->get_error_code() );
		self::assertStringContainsString( 'wp_upload_media', self::message( $res ) );
	}

	public function testAUserMetaKeyOutsideTheListNamesTheList(): void {
		self::allow();
		ab_test_add_user( 5 );
		$res = AB_MCP_Tools_Meta_Auth::get_user_meta_tool( array( 'user_id' => 5, 'key' => 'billing_token' ) );
		self::assertSame( 'ab_mcp_protected_meta', $res->get_error_code() );
		self::assertStringContainsString( 'first_name, last_name, nickname', self::message( $res ) );
		self::assertStringContainsString( 'leave key out', self::message( $res ) );
	}

	/* ------------------------------------------- meta keys, application passwords */

	public function testAPostMetaKeyOfAPostOneMayOnlyReadNamesTheRightToEditThePost(): void {
		// WordPress maps edit_post_meta to edit_post on the post first; the
		// tool lets in accounts that may only read it.
		self::allow( 'read_post' );
		ab_test_add_post( 12, array( 'post_status' => 'publish' ) );
		$res = AB_MCP_Tools_Content::get_post_meta_tool( array( 'id' => 12, 'key' => 'subtitle' ) );
		self::assertSame( 'ab_mcp_forbidden', $res->get_error_code() );
		self::assertStringContainsString( 'the right to edit the post itself', self::message( $res ) );
		self::assertStringContainsString( 'can restrict it further', self::message( $res ) );
		self::assertStringNotContainsString( 'usually because the plugin', self::message( $res ) );
	}

	public function testAProtectedPostMetaKeyNamesTheAllowListOrTheRight(): void {
		// Since 4.14.0, as in Pro: a protected key outside the allow-list
		// names the filter that extends it and include_protected; one on it
		// names manage_options and the account to connect with; a credential
		// names the plugin it belongs to.
		self::allow();
		ab_test_add_post( 12, array( 'post_status' => 'publish' ) );
		$res = AB_MCP_Tools_Content::get_post_meta_tool( array( 'id' => 12, 'key' => '_edit_lock' ) );
		self::assertSame( 'ab_mcp_protected_meta', $res->get_error_code() );
		self::assertStringContainsString( 'the ab_mcp_pro_protected_meta_allowlist filter', self::message( $res ) );
		self::assertStringContainsString( 'include_protected=true lists the ones this post has', self::message( $res ) );
		$res = AB_MCP_Tools_Content::get_post_meta_tool( array( 'id' => 12, 'key' => 'api_key' ) );
		self::assertSame( 'ab_mcp_protected_meta', $res->get_error_code() );
		self::assertStringContainsString( 'They belong to the plugin that owns them.', self::message( $res ) );

		self::allow( 'edit_posts', 'read_post', 'edit_post' );
		$res = AB_MCP_Tools_Content::get_post_meta_tool( array( 'id' => 12, 'key' => '_elementor_data' ) );
		self::assertSame( 'ab_mcp_forbidden', $res->get_error_code() );
		self::assertStringContainsString( 'requires the manage_options capability, as include_protected does: connect with an administrator account', self::message( $res ) );
		foreach ( array( AB_MCP_Tools_Content::get_post_meta_tool( array( 'id' => 12, 'include_protected' => true ) ), AB_MCP_Tools_Content::get_post( array( 'id' => 12, 'include_protected' => true ) ) ) as $res ) {
			self::assertSame( 'ab_mcp_forbidden', $res->get_error_code() );
			self::assertStringContainsString( 'Leave it out, or connect with an administrator account.', self::message( $res ) );
			self::assertLeadsTo( 'https://example.test/wp-admin/users.php', self::message( $res ) );
		}
	}

	public function testATermMetaKeyOneMayOnlyAssignNamesTheRightToEditTheTerm(): void {
		self::allow( 'assign_categories' );
		$GLOBALS['ab_test_way']['terms'][3]             = (object) array( 'term_id' => 3, 'taxonomy' => 'category' );
		$GLOBALS['ab_test_way']['taxonomies']['category'] = (object) array(
			'name' => 'category',
			'cap'  => (object) array( 'assign_terms' => 'assign_categories' ),
		);
		$res = AB_MCP_Tools_Meta_Auth::get_term_meta_tool( array( 'term_id' => 3, 'key' => 'color' ) );
		self::assertSame( 'ab_mcp_forbidden', $res->get_error_code() );
		self::assertStringContainsString( 'the right to edit the term itself', self::message( $res ) );
		self::assertStringContainsString( 'manage_categories', self::message( $res ) );
		self::assertStringNotContainsString( 'usually because the plugin', self::message( $res ) );
	}

	public function testTheApplicationPasswordGuardNamesNoSingleAction(): void {
		// Pro runs the same guard before creating and revoking.
		self::allow();
		ab_test_add_user( 5 );
		$res = AB_MCP_Tools_Meta_Auth::list_app_passwords( array( 'user_id' => 5 ) );
		self::assertSame( 'ab_mcp_no_app_pw', $res->get_error_code() );
		self::assertStringContainsString( 'update WordPress to use them', self::message( $res ) );
		self::assertStringNotContainsString( 'list', self::message( $res ) );

		require_once __DIR__ . '/app-passwords-stub.php';
		$GLOBALS['ab_test_way']['app_pw_available'] = false;
		$res = AB_MCP_Tools_Meta_Auth::list_app_passwords( array( 'user_id' => 5 ) );
		self::assertSame( 'ab_mcp_app_pw_off', $res->get_error_code() );
		self::assertStringContainsString( 'only over HTTPS or in a local environment', self::message( $res ) );
		self::assertStringContainsString( 'wp_is_application_passwords_available', self::message( $res ) );
		self::assertStringNotContainsString( 'list', self::message( $res ) );
	}

	/* ------------------------------------------------- terms, SEO, builders, errors */

	public function testARefusedTermDeletionNamesTheListAndTheDefaultTerm(): void {
		self::allow();
		$GLOBALS['ab_test_way']['taxonomies']['category'] = (object) array(
			'name' => 'category',
			'cap'  => (object) array( 'delete_terms' => 'delete_categories' ),
		);
		$res = AB_MCP_Tools_Taxonomy_Comments::delete_term( array( 'taxonomy' => 'category', 'term_id' => 1 ) );
		self::assertSame( 'ab_mcp_delete_failed', $res->get_error_code() );
		self::assertStringContainsString( 'Check the id with wp_list_terms', self::message( $res ) );
		self::assertStringContainsString( 'Settings → Writing', self::message( $res ) );
	}

	public function testWithoutASupportedSeoPluginTheAnswerNamesWhatItReadsAndWhereTheTitleIs(): void {
		self::allow();
		ab_test_add_post( 13 );
		$out = AB_MCP_Tools_Seo::get_seo( array( 'post_id' => 13 ) );
		self::assertIsArray( $out );
		self::assertStringContainsString( 'Yoast SEO and Rank Math', $out['note'] );
		self::assertStringContainsString( 'wp_get_post', $out['note'] );
	}

	public function testAPageInABuildersOwnTablesNamesItsEditorAndPromisesNoMore(): void {
		$note = new ReflectionMethod( AB_MCP_Builders::class, 'note_for' );
		$text = (string) $note->invoke(
			null,
			array(
				'id'      => 'mosaic',
				'name'    => 'Mosaic',
				'active'  => true,
				'storage' => 'C',
			)
		);
		self::assertStringContainsString( 'change it in the Mosaic editor', $text );
		// With the Pro add-on a database tool can read such tables; where the
		// editor runs is not checked.
		self::assertStringContainsString( 'this plugin\'s page builder tools do not read', $text );
		self::assertStringNotContainsString( 'no tool', $text );
		self::assertStringNotContainsString( 'wp-admin', $text );
	}

	public function testAToolThatThrowsSaysWhereTheErrorWentAndHowToCheck(): void {
		self::allow();
		$registry = new AB_MCP_Tool_Registry();
		$registry->set_current_group( 'content', 'Posts & Pages' );
		$registry->register(
			'wp_get_broken',
			array(
				'description' => 'Fails.',
				'callback'    => static function (): array {
					throw new \RuntimeException( '/srv/www/secret/path.php' );
				},
			)
		);
		$request = new WP_REST_Request();
		$request->set_json_params(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'wp_get_broken',
					'arguments' => array(),
				),
			)
		);
		$data = ( new AB_MCP_REST_Controller( $registry ) )->handle( $request )->get_data();
		self::assertTrue( $data['result']['isError'] );
		$text = $data['result']['content'][0]['text'];
		self::assertStringContainsString( 'the AlphaBridge MCP log (the ab_mcp_audit option)', $text );
		self::assertStringContainsString( 'Check the result with a read tool', $text );
		self::assertStringNotContainsString( '/srv/www', $text );
	}

	/* ------------------------------------------------------ every message */

	/**
	 * Every refusal or failure AlphaBridge words itself, as a literal
	 * WP_Error message in includes/: file:line => [code, message]. Read from
	 * the source, so a new message is checked without a case of its own.
	 * Messages built from a variable are checked where they are built.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function ownMessages(): array {
		$root  = dirname( __DIR__ ) . '/includes';
		$cases = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( '.php' !== substr( (string) $file, -4 ) ) {
				continue;
			}
			$tokens = token_get_all( (string) file_get_contents( (string) $file ) );
			$count  = count( $tokens );
			for ( $i = 0; $i < $count; $i++ ) {
				// A refusal for the account's role: its message is the first
				// literal of AB_MCP_Guidance::role_refusal( … ), its code
				// ab_mcp_forbidden; the method adds the way to the role.
				if ( is_array( $tokens[ $i ] ) && T_STRING === $tokens[ $i ][0] && 'role_refusal' === $tokens[ $i ][1] && is_array( $tokens[ $i - 1 ] ) && T_DOUBLE_COLON === $tokens[ $i - 1 ][0] ) {
					$depth = 0;
					for ( $k = $i + 1; $k < $count; $k++ ) {
						if ( '(' === $tokens[ $k ] ) {
							++$depth;
						} elseif ( ')' === $tokens[ $k ] && 0 === --$depth ) {
							break;
						}
						if ( is_array( $tokens[ $k ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $k ][0] && preg_match( '/\s/', $tokens[ $k ][1] ) ) {
							$where           = substr( (string) $file, strlen( $root ) + 1 ) . ':' . $tokens[ $i ][2];
							$cases[ $where ] = array( 'ab_mcp_forbidden', stripcslashes( substr( $tokens[ $k ][1], 1, -1 ) ) );
							break;
						}
					}
					continue;
				}
				if ( ! is_array( $tokens[ $i ] ) || T_NEW !== $tokens[ $i ][0] ) {
					continue;
				}
				$j = $i + 1;
				while ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
					++$j;
				}
				if ( ! is_array( $tokens[ $j ] ) || 'WP_Error' !== $tokens[ $j ][1] ) {
					continue;
				}
				$strings = array();
				$depth   = 0;
				$compose = false;
				// The texts of the message in gettext under includes/sync/
				// (branch 13 text/z8): each variant a whole message, where a
				// condition chooses one, so none is left out of the check.
				$texts   = array();
				$gettext = 0;
				for ( $k = $j + 1; $k < $count; $k++ ) {
					if ( '(' === $tokens[ $k ] ) {
						++$depth;
					} elseif ( ')' === $tokens[ $k ] && 0 === --$depth ) {
						break;
					}
					if ( is_array( $tokens[ $k ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $k ][0] ) {
						$strings[] = stripcslashes( substr( $tokens[ $k ][1], 1, -1 ) );
						if ( $gettext > 0 ) {
							$texts[] = end( $strings );
							--$gettext;
						}
					} elseif ( is_array( $tokens[ $k ] ) && T_STRING === $tokens[ $k ][0] && 'compose' === $tokens[ $k ][1] ) {
						$compose = true;
					} elseif ( is_array( $tokens[ $k ] ) && T_STRING === $tokens[ $k ][0] && in_array( $tokens[ $k ][1], array( '__', '_n' ), true ) ) {
						$gettext = '_n' === $tokens[ $k ][1] ? 2 : 1;
					} elseif ( ! ( is_array( $tokens[ $k ] ) && in_array( $tokens[ $k ][0], array( T_WHITESPACE, T_COMMENT ), true ) ) && '(' !== $tokens[ $k ] && ',' !== $tokens[ $k ] ) {
						$gettext = 0;
					}
				}
				$where = substr( (string) $file, strlen( $root ) + 1 ) . ':' . $tokens[ $j ][2];
				if ( ! $compose && isset( $strings[0] ) && str_starts_with( $where, 'sync/' ) ) {
					foreach ( $texts as $n => $text ) {
						if ( ( $strings[1] ?? null ) !== $text && preg_match( '/\s/', $text ) ) {
							$cases[ $where . '#' . ( $n + 1 ) ] = array( $strings[0], $text );
						}
					}
				}
				// A literal of white space only joins parts; it is no text.
				$strings = array_values( array_filter( $strings, static fn( string $s ): bool => '' === $s || '' !== trim( $s ) ) );
				// A message built from a variable has no second literal.
				if ( count( $strings ) < 2 || ! preg_match( '/\s/', $strings[1] ) ) {
					continue;
				}
				// A message put together by AB_MCP_Guidance::compose() is its
				// reason and its steps: the steps name the way.
				$message = $strings[1];
				if ( $compose ) {
					$message = implode( ' ', array_filter( array_slice( $strings, 1 ), static fn( string $s ): bool => (bool) preg_match( '/\s/', $s ) ) );
				}
				$cases[ $where ] = array( $strings[0], $message );
			}
		}
		ksort( $cases );
		return $cases;
	}

	/**
	 * The ways a message can name: a tool or a filter by name, an account to
	 * connect with, a settings path, a parameter value, or a step to take.
	 */
	private const WAY = '/\b(wp_[a-z_]+|ab_mcp_[a-z_]+|[Cc]onnect with|Settings →|AlphaBridge →|force=true|allow_without_undo=true|[Pp]ass |[Uu]se |[Aa]sk |[Cc]heck |[Tt]ry again|[Cc]hoose |[Gg]ive |[Cc]onvert |[Aa]ttach it|[Ww]ait |[Ss]witch |[Uu]pdate WordPress|register with|the site administrator|plugin that owns|(?:[Cc]hange|[Ff]ill|[Aa]dd|[Rr]emove|[Dd]iscard|[Pp]ublish) (?:it|them|those|elements|one item of it once|(?:this|the) (?:field|element|image|page|draft)) in (?:[^\s.;]+ ){0,3}editor\b|Leave (?:publish )?out\b|Send (?:it|the words|the value) without\b|Name (?:the field|it once|the text to replace)\b|Encode them\b|[Oo]pen (?:and save )?the page in\b|[Cc]hange (?:the fields one|one field) at a time\b|[Cc]hange the remaining pages in a separate call\b|[Aa]n administrator changes it in wp-admin\b|In the SEO panel of the post editor\b|(?:Update|Delete|Deactivate|Activate) (?:it|AlphaBridge) in wp-admin\b|[Cc]all (?:it |this tool )?again\b|[Rr]un the ability again\b|(?:move it back|delete the (?:plugin|theme)|managed) over SFTP\b|can remove the constant\b|[Ff]ix the error and\b|Send the plugin or theme as a ZIP\b|Send the real value\b|[Rr]enew the licence or activate AlphaBridge Pro\b|Click Go on or Abort in its row\b)/';

	/**
	 * Messages whose way is what they list, or that report rather than refuse.
	 */
	private const WAY_IS_THE_LIST = array(
		'ab_mcp_missing_arg'        => 'names the arguments to pass',
		'ab_mcp_invalid_args'       => 'gives the expected schema',
		'ab_mcp_bad_status'         => 'names the statuses it accepts',
		'ab_mcp_elementor_not_json' => 'a note on a copy that was made, not a refusal',
		'ab_mcp_elementor_ids'      => 'a note on a copy that was made, not a refusal',
		// The staging record (4.15.0): the message is the list of what each
		// field must be (AB_MCP_Staging::problem()).
		'ab_mcp_staging_invalid'    => 'names what each field must be',
	);

	/**
	 * Literals that are never a message of their own: the reason a page-builder
	 * writer gives for a failed save or read-back, which
	 * AB_MCP_Builder_Writer::failed() always ends with the way (try again, the
	 * editor, wp_undo with the token); wrappers and lower-case reasons that go
	 * into a note; and frames whose way is the message they wrap. Free since
	 * 4.10.0, with the writers.
	 */
	private const REASON_ONLY = array(
		// wp_set_preview_protection outside a staging copy: the steps follow
		// from AB_MCP_Staging::role_steps(), the same as in the checklist
		// (PreviewProtectionTest holds the whole answer).
		'That did not work: only a staging copy can be shared or made private. Nothing was changed.',
		// The refusals of AB_MCP_Outbound::get() (4.15.0), which its caller
		// turns into a finding with the steps (AB_MCP_Staging::check_partner()).
		'The address was not asked: its host name has no address.',
		'The address was not asked: it is local or not public.',
		'The answer was discarded: the request went out without cURL, so it was not tied to the checked addresses.',
		'The address was not asked: the request would go through the proxy, which looks the name up itself.',
		'The address was not followed further: it redirected more often than allowed.',
		'The address was not followed: it redirects to something that is not an http(s) address.',
		'After the save %s did not hold what was written.',
		'After the save Beaver Builder\'s draft did not hold the same elements as before.',
		'After the save the page had %2$d elements instead of %1$d (missing: %3$s).',
		'After the save these fields do not show their new value: %s.',
		'After the save these fields of Beaver Builder\'s draft do not show their new value: %s.',
		'Beaver Builder did not return the processed settings.',
		'Beaver Builder returned no layout for this page.',
		'Elementor (%1$s) did not make the change: %2$s',
		'Elementor reported the change as saved, but its draft of this page cannot be found.',
		'Elementor\'s draft of this page was gone after the save.',
		'Note on this element: %s',
		'Nothing was written to read back.',
		'Post %1$d: not written, because its undo point could not be recorded: %2$s %3$s',
		'SiteOrigin\'s layout-update ability did not store the layout: %s',
		'The change carries no text to store.',
		'The page builder did not confirm the save.',
		'The page builder failed while saving (%s).',
		'The page builder\'s layout field was not stored as written.',
		'The post was gone after the save.',
		'The read-back gave no answer.',
		'This call wrote nothing.',
		'This is an atomic (V4) Elementor element. AlphaBridge changes those only through Elementor\'s own ability elementor/manage-elements; there is no other way for it, so the element is read only here.',
		'WordPress did not save Pagelayer\'s copy of the page (pagelayer-data).',
		'WordPress did not save the page.',
		'WordPress did not store the SiteOrigin layout.',
		'WordPress stored the page differently from what was written.',
		'the field would not read as the replacement predicts',
		'the replacement would empty a text that stands between other elements',
		// Free since 4.11.0, with the update and activation tools: what went
		// wrong while the previous version was put back, which the message
		// of the update names with the way (move it back over SFTP); the
		// error PHP threw, which not_switched_on() wraps with the way; and
		// a frame whose way is its last part.
		'WordPress\'s file access is not available.',
		'WordPress\'s copy of the previous version is not there.',
		'the new version could not be moved out of the way (file permissions?)',
		'the previous version could not be moved back into place, and the new version could not be moved back where it was either, so the folder may be incomplete (file permissions?)',
		'the previous version could not be moved back into place (file permissions?)',
		'%1$s in %2$s on line %3$d',
		'After %1$s was activated, %2$s — and the activation could NOT be taken back (%3$s), so the site may not answer. %4$s',
		// Free since 4.12.0, with wp_run_ability: an error the ability itself
		// reported, passed on in its plugin's words, and what it changed all
		// the same (the way, wp_undo with the token, follows in the same
		// message); and the frame of an undo point that could not be
		// recorded, whose reason before it names the way.
		'%1$s answered without an error of WordPress, but its result reports one: %2$s',
		'Nothing in post #%s changed.',
		'It changed the post all the same (%s).',
		'Without an undo point nothing ran.',
		// Z8b branch 5, part D1 of the rest: what failed after the renames of
		// a swap, OPcache (invalidated()) or the proof of the close of its
		// mark (at_target(), in_backup()); each reaches the customer only
		// through unclear() of the swap of the code, which names the way back
		// of the run (wp_site_revert) and the commands by hand.
		'The PHP files in %s could not all be listed (a folder or an entry not read, an entry neither a folder nor a file, or the time of this call over), so OPcache was not cleared for each file replaced, and this site may still run the code it had before.',
		'OPcache could not be cleared for %1$s (%2$s), so this site may still run the code it had before.',
		'The old version could not be proved whole in the backup %s (its device or inode differ, its tree did not read back as its hash, or the time of this call ran out before it was read).',
		// Z8b branch 5, part D3b-2 of the rest: the refusals of the rights of
		// the account in rights() of the kind of the code end with the one
		// sentence on the run, held there once (its abort, then a new plan
		// with wp_site_push); the test of the kind of the code checks it at their end.
		'Not taken over: this account may not change the files of the theme %1$s on this site in this way (%2$s; with DISALLOW_FILE_EDIT nobody has edit_themes, which the same version with other files takes).',
		'Not taken over: this account may not change the files of the plugin %1$s on this site in this way (%2$s; with DISALLOW_FILE_EDIT nobody has edit_plugins, which the same version with other files takes).',
		// Z8b branch 9, U1: the replacer of media files, moved from Pro with
		// its texts unchanged (wanderung-9.py). Its refusals of the way back
		// reach the customer only through files_back() of the writer, which
		// wraps them with the place of the backup and the way by hand (check
		// the attachment, put the old versions back from the backup); the note
		// not read back after a rename() only through the unclear end of the
		// step, whose replaced_note() names the backup and the way.
		'The file %s moved into its place, but the note that it is replaced (it tells an undo point of before from one of after) did not read back as written, so an undo point of the file from before may still be taken, and no further file of the attachment moves.',
		'Not put back (media:no_backup): the copy of the file %s in the backup of the run does not read back as the file was before the run, so no file of the attachment is put back.',
		'The old version of the file %s could not be moved into its place (rename() failed), so it stays as the run wrote it.',
		'The old version of the file %s was moved into its place but does not read back as it was before the run, so which version lies there is not proved.',
		'%1$s The way back of the files stopped there: the files %2$s lie as before the run, the others as the run wrote them (the journal of the step of the way back names each, back or written), and the attachment is put back only in part.',
		'Not put back (media:changed): the file %s of this site is not the version the step left there (another hand changed it since), so it keeps its bytes and no further file of the attachment is put back.',
	);

	/**
	 * The notes that say why an answer carries no undo point (4.13.0) are
	 * no WP_Error, so the reader above does not see them; each names a way.
	 */
	public function testEveryUndoNoteNamesAWay(): void {
		require_once dirname( __DIR__ ) . '/includes/undo/class-undo-answer.php';
		$notes = \AB_MCP_Undo_Answer::own_notes();
		self::assertGreaterThan( 5, count( $notes ) );
		foreach ( $notes as $note ) {
			self::assertMatchesRegularExpression( self::WAY, $note, $note );
		}
		self::assertSame( 'not undoable: Check it first.', \AB_MCP_Undo_Answer::not_undoable( 'Check it first.' ), 'A frame around the reason, which names the way.' );
	}

	/**
	 * The deletions without a way back (4.13.0) say so, each with the tool
	 * that notes the object first; and since 4.14.0 the changes without one
	 * (a coupon where the trash is off, the stock of a product, the status
	 * of an order, an order note).
	 */
	public function testEveryNoteOfADeletionWithoutUndoNamesAWay(): void {
		require_once dirname( __DIR__ ) . '/includes/undo/class-undo-objects.php';
		$notes = \AB_MCP_Undo_Objects::own_notes();
		self::assertSame( array( 'wp_delete_term', 'wp_delete_menu_item', 'wp_delete_media', 'wp_delete_user', 'wp_delete_comment', 'wp_moderate_comment', 'post-trashed', 'wp_wc_create_coupon', 'coupon-in-use', 'stock-managed', 'stock-unmanaged', 'wp_wc_update_order_status', 'order-note' ), array_keys( $notes ) );
		foreach ( $notes as $tool => $note ) {
			self::assertStringStartsWith( 'not undoable: ', $note, $tool );
			self::assertMatchesRegularExpression( self::WAY, substr( $note, strlen( 'not undoable: ' ) ), $tool );
		}
		$network = \AB_MCP_Undo_Objects::deleted_for_good( 'wp_delete_user', true );
		self::assertStringStartsWith( 'not undoable: On a multisite network', $network, 'On a network, wp_delete_user() takes the account off this site only.' );
		self::assertMatchesRegularExpression( self::WAY, $network );
		self::assertNotSame( $network, \AB_MCP_Undo_Objects::deleted_for_good( 'wp_delete_user', false ) );
		require_once dirname( __DIR__ ) . '/includes/undo/class-undo-terms.php';
		self::assertMatchesRegularExpression( self::WAY, \AB_MCP_Undo_Terms::not_created_note( 'wp_get_term' ), 'And the note of a term this call did not create.' );
		require_once dirname( __DIR__ ) . '/includes/undo/class-undo-widgets.php';
		self::assertMatchesRegularExpression( self::WAY, \AB_MCP_Undo_Widgets::object_note(), 'And the note of a widget row that holds an object.' );
	}

	public function testTheReadmesClaimTheWayOnlyForAlphaBridgesOwnChecks(): void {
		// WordPress' own errors (a duplicate term name, a failed insert) are
		// passed on as they come, so neither readme promises more.
		foreach ( array( 'readme.txt', 'README.md' ) as $file ) {
			$text = (string) preg_replace( '/\s+/', ' ', (string) file_get_contents( AB_MCP_PATH . $file ) );
			self::assertStringContainsString( 'Errors WordPress itself reports are passed on as WordPress words them.', $text, $file );
			self::assertStringNotContainsString( 'Every refusal names the way', $text, $file );
			self::assertStringNotContainsString( 'a refused or failed call says', $text, $file );
		}
	}

	public function testTheMessagesAreFoundAtAll(): void {
		// Guards the reader below: without it an empty provider would pass.
		self::assertGreaterThan( 80, count( self::ownMessages() ) );
	}

	#[DataProvider( 'ownMessages' )]
	public function testEveryOwnRefusalNamesAWay( string $code, string $message ): void {
		if ( in_array( $message, self::REASON_ONLY, true ) ) {
			self::assertNotSame( '', $message );
			return;
		}
		if ( isset( self::WAY_IS_THE_LIST[ $code ] ) ) {
			self::assertNotSame( '', $message );
			return;
		}
		self::assertMatchesRegularExpression( self::WAY, $message, $code . ': ' . $message );
	}
}
