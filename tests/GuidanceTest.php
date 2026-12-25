<?php
/**
 * Every refusal leads the person to what they wanted.
 *
 * An assistant that is refused passes it on to the person it works for. So
 * each refusal of the policy gate — write access off, an access level or a
 * role that does not reach, a tool switched off under Fine-tuning — says why
 * in one sentence, what the person can do, gives a direct link to the place
 * where it is done and asks the assistant to pass it on kindly and to try
 * again afterwards (AB_MCP_Guidance::compose()). The same holds where a
 * tool itself refuses because the role of the connection's account does not
 * allow it — this post, this user, publishing (AB_MCP_Guidance::
 * role_refusal()): every such refusal under includes/ goes through it, and
 * only refusals the assistant corrects in its own call stay plain.
 *
 * A tool of AlphaBridge MCP Pro or its Agency plan is not on a free site.
 * Its name is answered with the edition it belongs to instead of «Unknown
 * tool», from a fixed list of names (the Pro add-on's tests compare it with
 * what Pro registers); the add-on can answer for an inactive licence or a
 * plan without the tool. A site without Pro's tools tells the assistant in
 * its instructions what is not on it. Both are facts only: no steps to
 * install, no request to point the person to Pro, no link to the editions,
 * to prices or to the checkout — ChatGPT's directory reviews these texts and
 * forbids promoting upgrades. Nothing of Pro is in this plugin and nothing
 * here is locked: no Pro tool is registered or listed.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use PHPUnit\Framework\TestCase;
use AB_MCP_Audit_Log;
use AB_MCP_Auth;
use AB_MCP_Guidance;
use AB_MCP_REST_Controller;
use AB_MCP_Security;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Content;
use AB_MCP_Tools_Media;
use AB_MCP_Tools_Taxonomy_Comments;
use ReflectionMethod;
use ReflectionProperty;

require_once __DIR__ . '/../includes/class-preview-protection.php';

final class GuidanceTest extends TestCase {

	protected function setUp(): void {
		ab_test_reset();
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'full' );
	}

	/** Every tool of this plugin, as the plugin registers them. */
	private static function free_registry(): AB_MCP_Tool_Registry {
		foreach ( glob( dirname( __DIR__ ) . '/includes/tools/class-tools-*.php' ) as $file ) {
			require_once $file;
		}
		$r = new AB_MCP_Tool_Registry();
		foreach ( get_declared_classes() as $class ) {
			if ( 0 === strpos( $class, 'AB_MCP_Tools_' ) && ! ( new \ReflectionClass( $class ) )->isAbstract() && method_exists( $class, 'register' ) ) {
				$class::register( $r );
			}
		}
		return $r;
	}

	/** tools/call on this site, as the endpoint answers it. */
	private static function call( AB_MCP_Tool_Registry $r, string $name ): array {
		$m = new ReflectionMethod( AB_MCP_REST_Controller::class, 'tools_call' );
		return $m->invoke( new AB_MCP_REST_Controller( $r ), 7, array( 'name' => $name, 'arguments' => array() ) )['result'];
	}

	private static function assertLeadsTo( string $url, string $message ): void {
		self::assertStringContainsString( ' Direct link: ' . $url . ' ', $message );
		self::assertStringEndsWith( ' Pass this on to the person you are working for in a friendly way, with the steps and the link, and try again once it is done; do not look for a way around it.', $message );
	}

	/* ------------------------------------------------- the policy gate */

	public function testEveryRefusalOfThePolicyGateNamesReasonStepsLinkAndHandover(): void {
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$settings                        = 'https://example.test/wp-admin/admin.php?page=alphabridge-connection';

		$GLOBALS['ab_test_can'] = static fn(): bool => false;
		$role                   = AB_MCP_Security::authorize( 'wp_list_posts', array( 'capability' => 'edit_posts' ) );
		self::assertSame( 'ab_mcp_forbidden', $role->get_error_code() );
		self::assertLeadsTo( 'https://example.test/wp-admin/users.php', $role->get_error_message() );

		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$off                    = AB_MCP_Security::authorize( 'wp_update_post', array() );
		self::assertSame( 'ab_mcp_read_mode', $off->get_error_code() );
		self::assertLeadsTo( $settings . '#ab-mode', $off->get_error_message() );

		update_option( 'ab_mcp_options', array( 'site_mode' => 'full' ) );
		update_option( 'ab_mcp_tool_state', array( 'wp_update_post' => false ) );
		$switched = AB_MCP_Security::authorize( 'wp_update_post', array() );
		self::assertSame( 'ab_mcp_tool_disabled', $switched->get_error_code() );
		self::assertLeadsTo( $settings . '#ab-tool-wp_update_post', $switched->get_error_message() );

		update_option( 'ab_mcp_tool_state', array() );
		( new ReflectionProperty( AB_MCP_Auth::class, 'current_scope' ) )->setValue( null, 'content' );
		$scope = AB_MCP_Security::authorize( 'wp_update_option', array( 'capability' => 'manage_options' ) );
		self::assertSame( 'ab_mcp_scope', $scope->get_error_code() );
		self::assertStringStartsWith( 'This connection has the access level "Content", which does not include the tool "wp_update_option".', $scope->get_error_message() );
		self::assertLeadsTo( $settings . '#ab-connections', $scope->get_error_message() );

		foreach ( array( $role, $off, $switched, $scope ) as $res ) {
			$reason = substr( $res->get_error_message(), 0, (int) strpos( $res->get_error_message(), ' To allow it, ' ) );
			self::assertSame( 1, preg_match_all( '/[.!?](\s|$)/', $reason ), 'The reason in one sentence: ' . $reason );
			self::assertStringContainsString( ' To allow it, ', $res->get_error_message(), 'Then the steps.' );
		}
	}

	public function testTheLinkStaysOnThisSiteAndCarriesOnlyAnAnchor(): void {
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection', AB_MCP_Guidance::settings_url() );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-mode', AB_MCP_Guidance::settings_url( 'ab-mode' ) );
		self::assertSame( 'https://example.test/wp-admin/admin.php?page=alphabridge-connection#ab-tool-wp_xonclick', AB_MCP_Guidance::settings_url( 'ab-tool-wp_x"onclick=' ), 'Only letters, digits, «-» and «_» survive.' );
	}

	/* ------------------------------ the pages of the other site of a pair */

	/** What this site does with a request to its entry, at $path or at its address: where it leads and how, null where it goes on as without it. */
	private static function entry( array $query, bool $admin = false, string $script = 'index.php', ?string $path = null ): ?array {
		$before                       = array( $_GET, $GLOBALS['pagenow'] ?? null, $_SERVER );
		$_SERVER['REQUEST_URI']       = ( $path ?? parse_url( $GLOBALS['ab_test_home'], PHP_URL_PATH ) . '/' ) . '?' . http_build_query( $query );
		$_GET                         = $query;
		$GLOBALS['pagenow']           = $script;
		$GLOBALS['ab_test_is_admin']  = $admin;
		$GLOBALS['ab_test_nocache']   = 0;
		$options                      = $GLOBALS['ab_test_options'];
		try {
			AB_MCP_Guidance::open_page();
			self::assertSame( 0, $GLOBALS['ab_test_nocache'] );
			return null;
		} catch ( \AbTestExit $exit ) {
			return array( $exit->kind, $exit->status, $exit->detail, $GLOBALS['ab_test_nocache'] );
		} finally {
			self::assertSame( $options, $GLOBALS['ab_test_options'], 'Nothing is written.' );
			list( $_GET, $GLOBALS['pagenow'], $_SERVER ) = $before;
			unset( $GLOBALS['ab_test_is_admin'] );
		}
	}

	/** Where WordPress lies on this site, and the address of its admin. */
	public static function places(): array {
		return array(
			'at its address'                 => array( 'https://example.test', 'https://example.test' ),
			'in a folder of its own'         => array( 'https://example.test', 'https://example.test/wp' ),
			'in one of a site in a folder'   => array( 'https://example.test/copy', 'https://example.test/copy/wp' ),
		);
	}

	/**
	 * Prüft, one case for each place of WordPress: the entry leads to the very
	 * page of its word on this site, answers nothing else, writes nothing and
	 * is kept by no cache; what else the request carries does not go along.
	 * Sonst: the button on the other site of the pair leads nowhere where
	 * WordPress lies in a folder of its own.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'places' )]
	public function testTheEntryLeadsToThePageOfItsWordOnThisVerySite( string $home, string $core ): void {
		$GLOBALS['ab_test_home']     = $home;
		$GLOBALS['ab_test_site_url'] = $core;
		foreach ( AB_MCP_Guidance::PAGES as $word => $page ) {
			$there = array( 'redirect', 302, $core . '/wp-admin/admin.php?page=' . $page, 1 );
			self::assertSame( $there, self::entry( array( 'ab_mcp_open' => $word ) ) );
			self::assertSame( $there, self::entry( array( 'ab_mcp_open' => $word, 'page' => 'other', 'redirect_to' => 'https://other.test/', 'ab_notice' => 'saved' ) ), 'Its word alone counts.' );
		}
	}

	/** What is no word of the entry, or no request of its address. */
	public static function noEntry(): array {
		return array(
			'nothing'                => array( array() ),
			'an empty word'          => array( array( 'ab_mcp_open' => '' ) ),
			'another word'           => array( array( 'ab_mcp_open' => 'plugins' ) ),
			'the name of a page'     => array( array( 'ab_mcp_open' => 'alphabridge-staging' ) ),
			'another spelling'       => array( array( 'ab_mcp_open' => 'Staging' ) ),
			'an address'             => array( array( 'ab_mcp_open' => 'https://other.test/' ) ),
			'a list'                 => array( array( 'ab_mcp_open' => array( 'staging' ) ) ),
			'a word of another name' => array( array( 'open' => 'staging' ) ),
			'in the admin'           => array( array( 'ab_mcp_open' => 'staging' ), true ),
			'at another script'      => array( array( 'ab_mcp_open' => 'staging' ), false, 'wp-login.php' ),
		);
	}

	/**
	 * Prüft, one case for each: with anything else the site answers as
	 * without the entry.
	 * Sonst: an address someone sends leads a person where they want her.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'noEntry' )]
	public function testAnythingButAWordOfTheEntryChangesNothing( array $query, bool $admin = false, string $script = 'index.php' ): void {
		self::assertNull( self::entry( $query, $admin, $script ) );
	}

	/** home and siteurl of this site, the path of a request it answers, and whether that is its own address. */
	public static function requests(): array {
		$root   = array( 'https://example.test', 'https://example.test' );
		$folder = array( 'https://example.test/a', 'https://example.test/a' );
		return array(
			'its address'                               => array( ...$root, '/', true ),
			'without the slash'                         => array( ...$root, '', true ),
			'WordPress in a folder of its own'          => array( 'https://example.test', 'https://example.test/wp', '/', true ),
			'a folder that is not there'                => array( ...$root, '/copy/', false ),
			'without the slash there'                   => array( ...$root, '/copy', false ),
			'in a folder, its address'                  => array( ...$folder, '/a/', true ),
			'in a folder, without the slash'            => array( ...$folder, '/a', true ),
			'in a folder a server in front took away'   => array( ...$folder, '/', true ),
			'in a folder, WordPress in one of its own'  => array( 'https://example.test/a', 'https://example.test/a/wp', '/a/', true ),
			'in a folder, one in it that is not there'  => array( ...$folder, '/a/copy/', false ),
			'in a folder, one beside it'                => array( ...$folder, '/ab/', false ),
		);
	}

	/**
	 * Prüft, one case for each: the entry is at the address of this site
	 * alone, also where that is a folder. A request for a folder that is not
	 * there, which WordPress answers too, goes on as without it.
	 * Sonst: once the copy in a folder is deleted, its link opens the page
	 * «Staging» of the live site, and the person takes that for the copy.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'requests' )]
	public function testTheEntryIsAtTheAddressOfThisSiteAlone( string $home, string $core, string $path, bool $own ): void {
		$GLOBALS['ab_test_home']     = $home;
		$GLOBALS['ab_test_site_url'] = $core;
		self::assertSame( $own ? array( 'redirect', 302, $core . '/wp-admin/admin.php?page=alphabridge-staging', 1 ) : null, self::entry( array( 'ab_mcp_open' => 'staging' ), false, 'index.php', $path ) );
	}

	/** home and siteurl of the live site, and whether its links go over the entry of its copy. */
	public static function liveSites(): array {
		return array(
			'WordPress at its address'       => array( 'https://live.test', 'https://live.test', false ),
			'a slash more'                   => array( 'https://live.test', 'https://live.test/', false ),
			'http and https'                 => array( 'http://live.test', 'https://live.test', false ),
			'the whole site in a folder'     => array( 'https://live.test/shop', 'https://live.test/shop', false ),
			'WordPress in a folder'          => array( 'https://live.test', 'https://live.test/wp', true ),
			'and the site in another'        => array( 'https://live.test/shop', 'https://live.test/shop/core', true ),
		);
	}

	/**
	 * Prüft, one case for each live site: only where WordPress lies in a
	 * folder of its own there does a link to a page of the copy go over the
	 * entry of the copy, whether that is in a folder or on a subdomain;
	 * else it is the address of the page, as ever.
	 * Sonst: «Reconnect» leads nowhere, or an older copy that has no entry
	 * can no longer be opened from its live site.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'liveSites' )]
	public function testALinkToTheCopyGoesOverItsEntryWhereWordPressLiesInAFolderOfItsOwn( string $home, string $core, bool $entry ): void {
		update_option( 'home', $home );
		update_option( 'siteurl', $core );
		foreach ( array( 'https://live.test/copy', 'https://copy.live.test/' ) as $copy ) {
			$base = rtrim( $copy, '/' );
			self::assertSame( $base . ( $entry ? '/?ab_mcp_open=staging' : '/wp-admin/admin.php?page=alphabridge-staging' ) . '#ab-preview', AB_MCP_Guidance::page_of_other_site( $copy, 'staging', 'ab-preview' ) );
			self::assertSame( $base . ( $entry ? '/?ab_mcp_open=connection' : '/wp-admin/admin.php?page=alphabridge-connection' ), AB_MCP_Guidance::page_of_other_site( $copy, 'connection' ) );
		}
		self::assertSame( 'https://live.test/?ab_mcp_open=staging', AB_MCP_Guidance::page_of_other_site( 'https://live.test', 'staging', '', true ), 'To the live site always.' );
	}

	/* ----------------------------------------------- the tools of Pro */

	/**
	 * What a text for the assistant about Pro must not say: a request to
	 * point the person to Pro, steps to install or buy it, or a link to
	 * prices or the checkout.
	 */
	private static function assertNoPromotion( string $text ): void {
		foreach ( array( '#pricing', 'checkout', 'freemius', 'installs and activates', 'To use it', 'needs AlphaBridge MCP Pro', 'needs AlphaBridge Pro', 'where it is', 'try again', 'Direct link' ) as $phrase ) {
			self::assertStringNotContainsStringIgnoringCase( $phrase, $text );
		}
	}

	public function testAToolOfProIsNamedWithTheEditionInsteadOfUnknown(): void {
		$r      = self::free_registry();
		$result = self::call( $r, 'wp_db_query' );
		$text   = $result['content'][0]['text'];

		self::assertTrue( $result['isError'] );
		self::assertSame( 'The tool "wp_db_query" is not on this site: it belongs to AlphaBridge Pro, a separate plugin that is not active here.', $text );
		self::assertNoPromotion( $text );
		$last = AB_MCP_Audit_Log::recent( 1 )[0];
		self::assertSame( array( 'wp_db_query', 'denied' ), array( $last['tool'], $last['status'] ), 'Logged like every refusal.' );
	}

	public function testTheTakeoverInBundledStepsIsNamedAsNotInThisEdition(): void {
		// Z8, branch 12 (plan of the incentives, section 7, step 2): this
		// plugin carries a run over with wp_site_push, one step per call; a
		// call of wp_site_sync gets the edition, plainly, without a price,
		// a request or a link.
		$result = self::call( self::free_registry(), 'wp_site_sync' );
		$text   = $result['content'][0]['text'];

		self::assertTrue( $result['isError'] );
		self::assertSame( 'pro', AB_MCP_Guidance::edition_of( 'wp_site_sync' ) );
		self::assertSame( 'The tool "wp_site_sync" is not on this site: it belongs to AlphaBridge Pro, a separate plugin that is not active here.', $text );
		self::assertNoPromotion( $text );
		self::assertDoesNotMatchRegularExpression( '/\$|USD|\d+\s*days|try|upgrade|buy/i', $text, 'No price and no request.' );
	}

	public function testSharingACopyIsNamedAsNotInThisEdition(): void {
		// This plugin shares a copy on the page AlphaBridge → Staging; the tool
		// that does it for the assistant is one of Pro. A call of it gets the
		// edition, not «Unknown tool».
		$result = self::call( self::free_registry(), 'wp_share_staging_copy' );
		$text   = $result['content'][0]['text'];

		self::assertTrue( $result['isError'] );
		self::assertSame( 'pro', AB_MCP_Guidance::edition_of( 'wp_share_staging_copy' ) );
		self::assertSame( 'The tool "wp_share_staging_copy" is not on this site: it belongs to AlphaBridge Pro, a separate plugin that is not active here.', $text );
		self::assertNoPromotion( $text );
		self::assertSame( 'Share a staging copy with a password', \AB_MCP_Tool_Labels::english()['wp_share_staging_copy'] );
	}

	public function testAToolOfTheAgencyPlanSaysSo(): void {
		$text = self::call( self::free_registry(), 'wp_deploy_push_zip' )['content'][0]['text'];

		self::assertSame( 'The tool "wp_deploy_push_zip" is not on this site: it belongs to the Agency plan of AlphaBridge Pro, a separate plugin that is not active here.', $text );
		self::assertNoPromotion( $text );
	}

	public function testOnAGermanSiteTheAnswerForAToolOfProReadsGermanThroughout(): void {
		$GLOBALS['ab_test_translations'] = array(
			'The tool "%s" is not on this site: it belongs to AlphaBridge Pro, a separate plugin that is not active here.' => 'Das Werkzeug „%s“ gibt es auf dieser Website nicht: Es gehört zu AlphaBridge Pro, einem separaten Plugin, das hier nicht aktiv ist.',
			'The tool "%s" is not on this site: it belongs to the Agency plan of AlphaBridge Pro, a separate plugin that is not active here.' => 'Das Werkzeug „%s“ gibt es auf dieser Website nicht: Es gehört zum Agency-Plan von AlphaBridge Pro, einem separaten Plugin, das hier nicht aktiv ist.',
		);

		self::assertSame( 'Das Werkzeug „wp_db_query“ gibt es auf dieser Website nicht: Es gehört zu AlphaBridge Pro, einem separaten Plugin, das hier nicht aktiv ist.', AB_MCP_Guidance::unavailable_tool( 'wp_db_query' )->get_error_message() );
		self::assertSame( 'Das Werkzeug „wp_deploy_push_zip“ gibt es auf dieser Website nicht: Es gehört zum Agency-Plan von AlphaBridge Pro, einem separaten Plugin, das hier nicht aktiv ist.', AB_MCP_Guidance::unavailable_tool( 'wp_deploy_push_zip' )->get_error_message() );
	}

	public function testAnyOtherNameStaysUnknown(): void {
		$text = self::call( self::free_registry(), 'wp_frobnicate' )['content'][0]['text'];

		self::assertStringStartsWith( 'Unknown tool: wp_frobnicate.', $text );
		self::assertSame( array(), AB_MCP_Audit_Log::recent( 1 ), 'Nothing logged for a name nobody has.' );
		self::assertNull( AB_MCP_Guidance::unavailable_tool( 'wp_frobnicate' ) );
		self::assertNull( AB_MCP_Guidance::unavailable_tool( 'wp_get_post' ), 'A tool of this plugin is no tool of Pro.' );
	}

	public function testTheProAddOnAnswersForAnInactiveLicence(): void {
		$seen = array();
		add_filter(
			'ab_mcp_unavailable_tool_message',
			static function ( $message, $name, $edition ) use ( &$seen ) {
				$seen[] = array( $name, $edition, '' !== $message );
				return 'agency' === $edition ? '' : 'Activate the licence.';
			},
			10,
			3
		);

		self::assertSame( 'Activate the licence.', AB_MCP_Guidance::unavailable_tool( 'wp_db_query' )->get_error_message() );
		self::assertStringStartsWith( 'The tool "wp_deploy_list" is not on this site', AB_MCP_Guidance::unavailable_tool( 'wp_deploy_list' )->get_error_message(), 'An empty answer keeps the core\'s.' );
		self::assertSame( array( array( 'wp_db_query', 'pro', true ), array( 'wp_deploy_list', 'agency', true ) ), $seen );
		self::assertSame( 'ab_mcp_needs_pro', AB_MCP_Guidance::unavailable_tool( 'wp_db_query' )->get_error_code() );
	}

	public function testTheListsHoldNoToolOfThisPluginAndNothingTwice(): void {
		$free = array_keys( self::free_registry()->all() );
		$pro  = AB_MCP_Guidance::PRO_TOOLS;
		$agcy = AB_MCP_Guidance::AGENCY_TOOLS;

		self::assertSame( array(), array_values( array_intersect( $free, array_merge( $pro, $agcy ) ) ), 'A tool of this plugin runs here; it is never answered as one of Pro.' );
		self::assertSame( array(), array_values( array_intersect( $pro, $agcy ) ) );
		foreach ( array( $pro, $agcy ) as $list ) {
			self::assertSame( array_values( array_unique( $list ) ), $list );
			$sorted = $list;
			sort( $sorted );
			self::assertSame( $sorted, $list, 'Sorted, so a diff against Pro reads easily.' );
			foreach ( $list as $name ) {
				self::assertMatchesRegularExpression( '/^wp_[a-z_]+$/', $name );
			}
		}
		self::assertCount( 42, $pro, 'Pro 4.6.0 registers 103 tools of its own, 8 of them only with the Agency plan; 17 of them are free since 4.7.0, wp_seo_set since 4.8.0, 22 more since 4.9.0, 2 more since 4.10.0, 12 more since 4.11.0 and 2 more since 4.12.0, and they run here; Pro 4.17.0 adds wp_change_site_address, and Z8 names wp_site_sync and wp_share_staging_copy.' );
		self::assertContains( 'wp_change_site_address', $pro, 'Changing the site address is a tool of Pro (4.17.0).' );
		self::assertContains( 'wp_site_sync', $pro, 'The takeover in bundled steps is named as a tool of Pro (Z8, branch 12): a call of it gets the edition, not «Unknown tool».' );
		self::assertSame( array( 'wp_blueprint_apply', 'wp_deploy_delete', 'wp_deploy_diff', 'wp_deploy_list', 'wp_deploy_push_file', 'wp_deploy_push_zip', 'wp_deploy_read', 'wp_deploy_test' ), $agcy, 'Applying a blueprint and Site Deploy.' );
		self::assertContains( 'wp_blueprint_diff', $pro, 'Reading a blueprint stays in Pro.' );
		self::assertNotContains( 'wp_seo_set', $pro, 'Setting SEO fields is free since 4.8.0.' );
		foreach ( array( 'wp_update_widget', 'wp_add_widget', 'wp_delete_widget', 'wp_update_user_meta', 'wp_update_term_meta', 'wp_db_optimize', 'wp_cleanup_transients' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.9.0.' );
		}
		foreach ( array( 'wp_create_user', 'wp_update_user', 'wp_delete_user', 'wp_wc_update_order_status', 'wp_wc_update_product', 'wp_wc_create_coupon' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.9.0.' );
		}
		foreach ( array( 'wp_create_application_password', 'wp_revoke_application_password', 'wp_schedule_cron', 'wp_unschedule_cron', 'wp_set_transient', 'wp_delete_transient' ) as $name ) {
			self::assertContains( $name, $pro, $name . ' stays in Pro.' );
		}
		foreach ( array( 'wp_list_abilities', 'wp_run_ability' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.12.0.' );
		}
		foreach ( array( 'wp_db_query', 'wp_read_plugin_file', 'wp_update_option', 'wp_network_activate_plugin', 'wp_create_application_password', 'wp_upload_begin' ) as $name ) {
			self::assertContains( $name, $pro );
		}
		foreach ( array( 'wp_install_plugin', 'wp_install_theme', 'wp_install_plugin_zip', 'wp_install_theme_zip', 'wp_update_core', 'wp_update_plugin', 'wp_update_theme', 'wp_delete_plugin', 'wp_delete_theme', 'wp_activate_plugin', 'wp_deactivate_plugin', 'wp_activate_theme' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.11.0.' );
		}
		foreach ( array( 'wp_update_builder_element', 'wp_search_replace' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.10.0.' );
		}
		foreach ( array( 'wp_undo', 'wp_undo_list', 'wp_undo_discard', 'wp_wc_update_product', 'wp_create_user', 'wp_update_site_settings', 'wp_bulk_update_status', 'wp_clear_cache' ) as $name ) {
			self::assertNotContains( $name, $pro, $name . ' is free since 4.9.0.' );
		}
	}

	public function testNothingOfProIsRegisteredOrListedHere(): void {
		$r     = self::free_registry();
		$m     = new ReflectionMethod( AB_MCP_REST_Controller::class, 'tools_list' );
		$names = array_column( $m->invoke( new AB_MCP_REST_Controller( $r ) )['tools'], 'name' );

		foreach ( array_merge( AB_MCP_Guidance::PRO_TOOLS, AB_MCP_Guidance::AGENCY_TOOLS ) as $name ) {
			self::assertNull( $r->get( $name ), $name . ' is not a tool of this plugin.' );
			self::assertNotContains( $name, $names );
		}
	}

	/* ----------------------------------------------- the instructions */

	public function testWithoutProTheInstructionsSayWhatIsMissing(): void {
		$m         = new ReflectionMethod( AB_MCP_REST_Controller::class, 'instructions' );
		$paragraph = AB_MCP_Guidance::instructions_paragraph();

		self::assertStringContainsString( ' ' . $paragraph, $m->invoke( new AB_MCP_REST_Controller( self::free_registry() ) ) );
		self::assertSame( 'NOT ON THIS SITE: theme and plugin files, direct access to files in the uploads folder, PHP snippets, database queries, settings of other plugins, adding or removing scheduled tasks, exporting content to a file, multisite, applying blueprints and Site Deploy over FTP/SFTP. These tools belong to AlphaBridge Pro and its Agency plan, which are not active here. When the person asks for one of these, tell them what you can do here towards it, or how they can do it in wp-admin, and that the tool itself is part of AlphaBridge Pro, which this site does not have.', $paragraph, 'Word for word: a request to point the person to Pro, or to upgrade, would break the rules of ChatGPT\'s directory.' );
		self::assertNoPromotion( $paragraph );
		self::assertDoesNotMatchRegularExpression( '/\$|€|USD|CHF|price|licen[cs]e|trial|upgrade|buy|purchase|https?:/i', $paragraph, 'No price, no link and no request to buy.' );
		self::assertStringStartsWith( 'The tool "wp_blueprint_apply" is not on this site: it belongs to the Agency plan', AB_MCP_Guidance::unavailable_tool( 'wp_blueprint_apply' )->get_error_message() );
		self::assertLessThanOrEqual( 3, preg_match_all( '/[.!?](\s|$)/', $paragraph ), 'Short: it is loaded into every session.' );
		self::assertNotNull( self::free_registry()->get( 'wp_get_builder_layout' ), 'Reading builder pages is a tool of this plugin, so the paragraph names only changing them.' );

		$r = self::free_registry();
		$r->register( 'wp_db_query', array( 'capability' => 'manage_options' ) );
		self::assertStringNotContainsString( 'NOT ON THIS SITE', $m->invoke( new AB_MCP_REST_Controller( $r ) ), 'Where Pro\'s tools run, nothing about it.' );
	}

	public function testTheParagraphStaysAheadOfTheWriteAccessSentence(): void {
		$m    = new ReflectionMethod( AB_MCP_REST_Controller::class, 'instructions' );
		$text = $m->invoke( new AB_MCP_REST_Controller( self::free_registry() ) );

		self::assertLessThan( strpos( $text, 'WRITE ACCESS IS OFF' ), strpos( $text, 'NOT ON THIS SITE' ) );
		self::assertStringEndsWith( \AB_MCP_Site_Mode::instructions_sentence(), $text, 'The sentence on write access stays last, whatever an add-on adds.' );
	}

	public function testNoTextForTheAssistantLinksThePageAboutTheEditions(): void {
		// ChatGPT's review remarked on the link (October 2026): saying that a
		// tool needs another edition stays, a page about the editions does not.
		$texts = array(
			AB_MCP_Guidance::instructions_paragraph(),
			AB_MCP_Guidance::unavailable_tool( 'wp_db_query' )->get_error_message(),
			AB_MCP_Guidance::unavailable_tool( 'wp_deploy_push_zip' )->get_error_message(),
		);
		foreach ( $texts as $text ) {
			self::assertStringNotContainsString( 'alphabridge-mcp.com', $text );
			self::assertDoesNotMatchRegularExpression( '#https?://#', $text );
		}
	}

	public function testTheWayToStagingPromotesNothing(): void {
		// The question «staging first?» (4.15.0) is about how to work, not
		// about an edition: the same rules as above hold for its sentence
		// in the instructions and for the prompt staging_workflow, both
		// there for a connection that can write and an account that may
		// call wp_staging_status.
		\AB_MCP_Settings::set( 'site_mode', 'full' );
		$GLOBALS['ab_test_can'] = static fn(): bool => true;
		$r     = self::free_registry();
		$m     = new ReflectionMethod( AB_MCP_REST_Controller::class, 'instructions' );
		$text  = $m->invoke( new AB_MCP_REST_Controller( $r ) );
		$start = strpos( $text, ' Before the first change on this site' );
		self::assertNotFalse( $start, 'On a site with every tool of this plugin and write access on, the sentence is there.' );

		$texts = array( substr( $text, $start, strpos( $text, ' NOT ON THIS SITE' ) - $start ) );
		foreach ( apply_filters( 'ab_mcp_prompts', array(), $r ) as $prompt ) {
			if ( 'staging_workflow' === $prompt['name'] ) {
				$texts[] = $prompt['description'];
				$texts[] = $prompt['text'];
			}
		}
		self::assertCount( 3, $texts, 'The prompt is there too.' );
		foreach ( $texts as $one ) {
			self::assertNoPromotion( $one );
			self::assertStringNotContainsString( 'alphabridge-mcp.com', $one );
			self::assertDoesNotMatchRegularExpression( '#https?://#', $one );
		}
	}

	/* ------------------------------------------------- refusals for the role */

	/**
	 * Refusals with the code ab_mcp_forbidden that are no matter of the
	 * account's role but of the call, which the assistant corrects itself:
	 * file => the start of the message.
	 */
	private const FORBIDDEN_BY_THE_CALL = array(
		'tools/class-tools-search-bulk.php' => 'Revisions cannot be searched; use wp_list_revisions',
		'tools/class-tools-content.php'     => 'Revisions are listed per post, and only for an account that may edit that post: pass its id as parent.',
		'tools/class-tools-media.php'       => 'You cannot attach media to that post: it does not exist, or your account may not edit it. Leave post_id out',
	);

	public function testEveryRefusalForTheRoleLeadsToUsersAndAsksToPassItOn(): void {
		$root   = dirname( __DIR__ ) . '/includes/';
		$plain  = array();
		$routed = 0;
		foreach ( array_merge( glob( $root . '*.php' ), glob( $root . '*/*.php' ), glob( $root . '*/*/*.php' ) ) as $file ) {
			$rel = substr( $file, strlen( $root ) );
			$src = (string) file_get_contents( $file );
			$routed += preg_match_all( '/AB_MCP_Guidance::role_refusal\(/', $src );
			if ( 'class-security.php' === $rel ) {
				continue; // The gate composes its own, with the capability (testEveryRefusalOfThePolicyGate…).
			}
			preg_match_all( "/new WP_Error\(\s*'ab_mcp_forbidden',\s*(?:__\(\s*)?'((?:[^'\\\\]|\\\\.)*)'/", $src, $m );
			foreach ( $m[1] as $message ) {
				$allowed = isset( self::FORBIDDEN_BY_THE_CALL[ $rel ] ) && 0 === strpos( stripcslashes( $message ), self::FORBIDDEN_BY_THE_CALL[ $rel ] );
				if ( ! $allowed ) {
					$plain[] = $rel . ': ' . $message;
				}
			}
			self::assertSame( 0, preg_match( "/new WP_Error\(\s*'ab_mcp_forbidden',\s*\\$/", $src ), $rel . ': a refusal built from a variable goes through role_refusal() too.' );
		}
		self::assertSame( array(), $plain, 'Every refusal for the role goes through AB_MCP_Guidance::role_refusal().' );
		self::assertGreaterThan( 28, $routed, 'The scan finds them.' );
	}

	public function testARefusalForTheRoleNamesTheAccountTheWayAndTheLink(): void {
		ab_test_add_user( 3 );
		$GLOBALS['ab_test_current_user'] = 3;
		$users                           = 'https://example.test/wp-admin/users.php';
		$GLOBALS['ab_test_can']          = static fn( string $cap ): bool => 'read' === $cap;

		$create = AB_MCP_Tools_Content::create_post( array( 'type' => 'post', 'title' => 'X' ) );
		self::assertSame( 'ab_mcp_forbidden', $create->get_error_code() );
		self::assertStringStartsWith( 'Your account cannot create entries of this post type.', $create->get_error_message() );
		self::assertStringContainsString( 'If the account "user3" should be allowed to do this, an administrator can give it a role that allows it under Users.', $create->get_error_message() );
		self::assertLeadsTo( $users, $create->get_error_message() );

		ab_test_add_post( 12, array( 'post_status' => 'publish' ) );
		$update = AB_MCP_Tools_Content::update_post( array( 'id' => 12, 'title' => 'Y' ) );
		self::assertSame( 'ab_mcp_forbidden', $update->get_error_code() );
		self::assertStringStartsWith( 'Your account cannot edit this specific post.', $update->get_error_message() );
		self::assertLeadsTo( $users, $update->get_error_message() );

		$GLOBALS['ab_test_can'] = static fn( string $cap ): bool => 'publish_posts' !== $cap;
		$publish                = AB_MCP_Tools_Content::create_post( array( 'type' => 'post', 'title' => 'X', 'status' => 'publish' ) );
		self::assertSame( 'ab_mcp_forbidden', $publish->get_error_code() );
		self::assertStringStartsWith( 'You cannot publish; use status "draft" or "pending"', $publish->get_error_message(), 'A message built in a variable, too.' );
		self::assertLeadsTo( $users, $publish->get_error_message() );
	}

	public function testOneAnswerReadsInOneLanguage(): void {
		self::assertSame( AB_MCP_Guidance::HANDOVER, AB_MCP_Guidance::handover(), 'The English handover is the text handover() translates.' );
		$en = AB_MCP_Guidance::compose( 'Reason.', 'Steps.', 'https://example.test/x', false );
		self::assertSame( 'Reason. Steps. Direct link: https://example.test/x ' . AB_MCP_Guidance::HANDOVER, $en );
		self::assertSame( 'Reason. Direct link: https://example.test/x ' . AB_MCP_Guidance::HANDOVER, AB_MCP_Guidance::compose( 'Reason.', '', 'https://example.test/x' ), 'An empty part is left out.' );

		// With the German texts loaded, the core's own parts read German; an
		// add-on whose reason is English asks for the English frame.
		$GLOBALS['ab_test_translations'] = array(
			'Direct link: %s'            => 'Direkter Link: %s',
			AB_MCP_Guidance::HANDOVER    => 'Gib das freundlich weiter.',
			'If the account "%s" should be allowed to do this, an administrator can give it a role that allows it under Users.' => 'Soll das Konto „%s“ das dürfen, …',
		);
		self::assertSame( 'Reason. Steps. Direkter Link: https://example.test/x Gib das freundlich weiter.', AB_MCP_Guidance::compose( 'Reason.', 'Steps.', 'https://example.test/x' ) );
		self::assertSame( $en, AB_MCP_Guidance::compose( 'Reason.', 'Steps.', 'https://example.test/x', false ) );
		$role = AB_MCP_Guidance::role_refusal( 'Your account cannot edit this user.', array( 'translate' => false ) )->get_error_message();
		self::assertStringNotContainsString( 'Direkter', $role );
		self::assertStringNotContainsString( 'Soll das Konto', $role );
		self::assertStringEndsWith( AB_MCP_Guidance::HANDOVER, $role );
	}
}
