<?php
/**
 * «Put this state live» on a website in two languages: nothing arrives in the
 * wrong one. A new page of the copy goes where its language is the main one of
 * the live site; any other stays, with its reason and the button to where the
 * person creates it. The language plugin is a stand-in
 * (support/languages-plugin.php) that keeps the rows of WPML or of Polylang.
 * The page, each step of the click and «Undo» go over HTTP, so that the plugin
 * runs as it does on a website.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use DOMXPath;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLivePluginSwitchTest.php';

final class PutLiveLanguagesTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	private const PLUGIN = 'ab-it-sprachen/ab-it-sprachen.php';
	private const LIST   = '//section[@id="ab-staging-transfer"]';
	private const CARD   = '//section[contains(@class,"ab-ready")]';

	/** The sentences, each with the name of the page: of a new one its address on the copy, as the list names it. */
	private const OTHER   = '“%1$s” stays on the copy, because it is new and not in the main language of the live site. This click cannot give it its language there yet. Create it on the live site yourself, in the same language as on the copy. What needs it waits with it; the other changes go live.';
	private const OFF     = '“%1$s” stays on the copy, because no language plugin is running on the live site. Turn on your language plugin there, then create “%1$s” on the live site yourself. What needs it waits with it; the other changes go live.';
	private const MISSING = '“%1$s” stays on the copy, because the live site does not have its language. Add the language in your language plugin there, then create “%1$s” on the live site yourself. What needs it waits with it; the other changes go live.';
	private const APART   = '“%1$s” stays on the copy, because it has another language there than on the live site. Give it the same language on both sites, then click Put this state live again.';
	private const WORDS   = 'Translations made with TranslatePress stay on the copy. On the translated pages of the live site, a new or changed text can therefore appear in its original language, or translated differently than on the copy, until you translate it there.';
	private const GENERAL = 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.';

	/** A step of the click in a request to A, over the address of the copy: what the click said. */
	private const STEP = <<<'PHP'
<?php
add_action( 'admin_post_ab_mcp_put_live', static function () {
	putenv( 'AB_IT_STATE=' . THE_FILE );
	foreach ( array( 'class-it-sites', 'class-it-sync-steps', 'class-test-sync-fetcher', 'class-sync-pickup-test-fetcher' ) as $file ) {
		require_once THE_FOLDER . $file . '.php';
	}
	AB_MCP_Transfer::load();
	$fetcher = new class() {
		public function get( $url, array $args = array() ) {
			return ( new AlphaBridge\Tests\Integration\SyncPickupTestFetcher( array(), true ) )->get( str_replace( THE_COPY, AB_MCP_IT_Sites::url( 'b' ) . '/', (string) $url ), $args );
		}
	};
	$said = AB_MCP_Put_Live::step( (string) ( $_POST['do'] ?? '' ), (string) ( $_POST['state'] ?? '' ), true, $fetcher, (string) ( $_POST['language'] ?? '' ) );
	wp_send_json( array( 'said' => is_wp_error( $said ) ? $said->get_error_message() : $said ) );
}, 1 );
PHP;

	protected function setUp(): void {
		self::of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-start.php';
		wp_cache_flush();
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Pickup::cancel();
		$mu = dirname( self::of( 'mu' ) );
		foreach ( array( self::step_file(), self::of( 'mu' ), $mu . '/' . \AB_MCP_Preview_Protection::LOADER_FILE ) as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		if ( is_dir( $mu ) && array( '.', '..' ) === scandir( $mu ) ) {
			rmdir( $mu );
		}
		self::web( 'stand_in', 'a', self::PLUGIN, null );
		self::web( 'stand_in', 'b', self::PLUGIN, null );
		$this->media_tear_down();
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		wp_cache_flush();
	}

	private static function of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A helper of PutLivePluginSwitchTest: page(), press(), asks(), text(). */
	private static function web( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLivePluginSwitchTest::class, $helper ) )->invoke( null, ...$args );
	}

	private static function step_file(): string {
		return AB_MCP_IT_Sites::docroot( 'a' ) . '/wp-content/mu-plugins/ab-it-languages-step.php';
	}

	/* ------------------------------------------------------- the two sites */

	/** The language plugin installed on both sites and turned on on A, with German and English, German the main one. */
	private static function plugin( string $is ): void {
		global $wpdb;
		foreach ( array( 'a', 'b' ) as $site ) {
			self::web( 'stand_in', $site, self::PLUGIN, (string) file_get_contents( __DIR__ . '/support/languages-plugin.php' ) );
		}
		if ( 'wpml' === $is ) {
			$table = $wpdb->prefix . 'icl_translations';
			$wpdb->query( "CREATE TABLE `$table` ( translation_id bigint(20) NOT NULL AUTO_INCREMENT, element_type varchar(60) NOT NULL DEFAULT 'post_post', element_id bigint(20) DEFAULT NULL, trid bigint(20) NOT NULL, language_code varchar(7) NOT NULL, source_language_code varchar(7) DEFAULT NULL, PRIMARY KEY (translation_id) )" ); // phpcs:ignore WordPress.DB
			$wpdb->query( "INSERT INTO `$table` ( element_type, element_id, trid, language_code ) SELECT CONCAT( 'post_', post_type ), ID, ID, 'de' FROM {$wpdb->posts} WHERE post_type IN ( 'page', 'post' )" ); // phpcs:ignore WordPress.DB
		}
		update_option( 'ab_it_languages', array( 'is' => $is, 'main' => 'de', 'all' => array( 'de', 'en' ) ) );
		self::web( 'on', 'a', 'activate_plugin', self::PLUGIN );
	}

	/** What the plugin of a site is set to. */
	private static function set( string $site, array $to ): array {
		return array( 'op' => 'update_option', 'name' => 'ab_it_languages', 'value' => $to + (array) get_option( 'ab_it_languages' ) );
	}

	/** A page of A in a language, as the person made it there. */
	private static function page_in( string $code, string $name ): int {
		$was = (array) get_option( 'ab_it_languages' );
		$id  = \AB_MCP_IT_Sync_Steps::run( 'a', array( self::set( 'a', array( 'now' => $code ) ), array( 'op' => 'insert_post', 'args' => self::args( 'page', $name, 'Wie am Anfang.' ), 'as' => 'id' ) ) )['id'];
		wp_cache_flush();
		update_option( 'ab_it_languages', $was );
		return (int) $id;
	}

	/** New pages of the copy, by name => language. */
	private static function new_on_copy( array $pages, string $type = 'page' ): void {
		$steps = array();
		foreach ( $pages as $name => $code ) {
			$steps[] = self::set( 'b', array( 'now' => $code ) );
			$steps[] = array( 'op' => 'insert_post', 'args' => self::args( $type, $name, "Text von $name." ) );
		}
		self::b( $steps );
	}

	/** Every post of A with this name, in whatever status: status, and the language its rows say. */
	private static function there( string $name, string $type = 'page' ): array {
		global $wpdb;
		wp_cache_flush();
		$out = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_title = %s AND post_type = %s ORDER BY ID", ucfirst( $name ), $type ) ) as $row ) { // phpcs:ignore WordPress.DB
			$out[] = array( $row->post_status, \AB_MCP_Sync_Rows::language_now( (int) $row->ID ) );
		}
		return $out;
	}

	/** What a visitor of A reads on a page; '' where it is not public. */
	private static function visited( string $name ): string {
		$answer = wp_remote_get( AB_MCP_IT_Sites::url( 'a', '/?page_id=' . (int) ( get_page_by_path( $name )->ID ?? 0 ) ), array( 'timeout' => 30 ) );
		return 200 === wp_remote_retrieve_response_code( $answer ) ? wp_strip_all_tags( (string) wp_remote_retrieve_body( $answer ) ) : '';
	}

	/* ------------------------------------------------------------ the click */

	/** One step of the click. */
	private static function step( string $do = '', string $print = '' ): array {
		wp_mkdir_p( dirname( self::step_file() ) );
		file_put_contents( self::step_file(), strtr( self::STEP, array( 'THE_FILE' => var_export( AB_MCP_IT_Sites::state_file(), true ), 'THE_FOLDER' => var_export( __DIR__ . '/support/', true ), 'THE_COPY' => var_export( PutLiveCopyTest::COPY . '/', true ) ) ) );
		list( $status, , $body ) = self::web( 'asks', '/wp-admin/admin-post.php', array( 'action' => 'ab_mcp_put_live', 'do' => $do, 'state' => $print ) );
		self::assertIsArray( json_decode( $body, true ), $status . ' ' . substr( wp_strip_all_tags( $body ), 0, 800 ) );
		wp_cache_flush();
		return (array) self::of( 'click' ) + array( 'said' => json_decode( $body, true )['said'] );
	}

	/** «Put this state live», until the question stands: the page with it. */
	private static function asked(): DOMXPath {
		self::web( 'asks', '/wp-admin/' );
		$click = self::step();
		for ( $i = 0; $i < 200 && 'check' === ( $click['phase'] ?? null ); $i++ ) {
			$click = self::step();
		}
		$page = self::web( 'page' );
		self::assertSame( 'confirm', $click['phase'] ?? null, $click['said'] . ' ' . self::web( 'text', $page, self::CARD ) );
		return $page;
	}

	/** The whole click, with its «Yes» where it asks; where nothing can go, it does not ask. The page after it. */
	private static function ended(): DOMXPath {
		self::web( 'asks', '/wp-admin/' );
		$click = self::step();
		for ( $i = 0; $i < 200 && 'check' === ( $click['phase'] ?? null ); $i++ ) {
			$click = self::step();
		}
		return 'confirm' === ( $click['phase'] ?? null ) ? self::yes() : self::web( 'page' );
	}

	/** «Yes, put live», until the click ends: the page after it. */
	private static function yes(): DOMXPath {
		$click = self::step( 'go', (string) self::of( 'click' )['print'] );
		for ( $i = 0; $i < 300 && 'take' === $click['phase'] && empty( $click['stop'] ); $i++ ) {
			$click = self::step();
		}
		$page = self::web( 'page' );
		self::assertSame( array( 'done', true ), array( $click['phase'], empty( $click['stop'] ) ), $click['said'] . ' ' . self::web( 'text', $page, self::CARD ) );
		return $page;
	}

	/** What the list «Stayed on the copy» says. */
	private static function says( DOMXPath $page ): string {
		return self::web( 'text', $page, self::LIST );
	}

	/** Where a button of the list leads, under wp-admin; '' where it is not there. */
	private static function leads( DOMXPath $page, string $button ): string {
		$at = $page->query( self::LIST . '//a[starts-with(normalize-space(.),"' . $button . '")]' )->item( 0 );
		return null === $at ? '' : str_replace( AB_MCP_IT_Sites::url( 'a', '/wp-admin/' ), '', $at->getAttribute( 'href' ) );
	}

	/* --------------------------------------------------------------- cases */

	/**
	 * Prüft: a new English page stays on the copy of a German website, with its
	 * sentence and the button to the pages; nothing of it is on the live site.
	 * In the same click a new German page and a changed English one go, each in
	 * its language. A draft without an address stays with the same sentence, by
	 * its number.
	 * Sonst: red at 16b94f89, the English page goes live as a German one.
	 */
	public function testANewPageInAnotherLanguageStaysAndTheOthersGo(): void {
		self::plugin( 'wpml' );
		$about = self::page_in( 'en', 'about-us' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'services' => 'en', 'leistungen' => 'de' ) );
		$draft = (int) self::b( array( self::set( 'b', array( 'now' => 'en' ) ), array( 'op' => 'insert_post', 'args' => self::args( 'page', 'idea', 'An idea.', array( 'post_status' => 'draft', 'post_name' => '' ) ), 'as' => 'draft' ) ) )['draft'];
		self::of( 'edited', array( $about => 'We build houses.' ) );
		$page = self::asked();
		self::assertStringContainsString( sprintf( self::OTHER, 'services' ), self::says( $page ) );
		self::assertStringContainsString( sprintf( self::OTHER, '#' . $draft ), self::says( $page ) );
		self::assertSame( 'edit.php?post_type=page', self::leads( $page, 'Open Pages on the live site' ) );
		$page = self::yes();
		self::assertStringContainsString( sprintf( self::OTHER, 'services' ), self::says( $page ) );
		self::assertSame( array(), self::there( 'services' ) );
		self::assertSame( array( array( 'publish', 'de' ) ), self::there( 'leistungen' ) );
		self::assertSame( array( array( 'publish', 'en' ) ), self::there( 'about-us' ) );
		self::assertStringContainsString( 'We build houses.', self::visited( 'about-us' ) );
		self::assertStringContainsString( 'Text von leistungen.', self::visited( 'leistungen' ) );
	}

	/**
	 * Prüft: with no language plugin running on a German live site a new
	 * English page stays, with the button to the plugins, and a German one goes.
	 * Sonst: red at 16b94f89, the English page goes live without a language.
	 */
	public function testWithoutALanguagePluginOnTheLiveSiteOnlyItsOwnLanguageGoes(): void {
		self::plugin( 'wpml' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'services' => 'en', 'leistungen' => 'de' ) );
		self::web( 'on', 'a', 'deactivate_plugins', array( self::PLUGIN ) );
		// WordPress takes only a language whose files are here.
		$GLOBALS['wpdb']->replace( $GLOBALS['wpdb']->options, array( 'option_name' => 'WPLANG', 'option_value' => 'de_DE', 'autoload' => 'on' ) ); // phpcs:ignore WordPress.DB
		update_user_meta( (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'], 'locale', 'en_US' );
		$page = self::asked();
		self::assertStringContainsString( sprintf( self::OFF, 'services' ), self::says( $page ) );
		self::assertSame( 'plugins.php', self::leads( $page, 'Open Plugins on the live site' ) );
		self::yes();
		self::assertSame( array(), self::there( 'services' ) );
		self::assertSame( 'publish', self::there( 'leistungen' )[0][0] ?? null );
	}

	/**
	 * Prüft: Polylang on both sites. A new page in a language the live site
	 * does not have stays, with the button to the languages; a changed page
	 * stays with the general sentence, and nothing names the terms Polylang
	 * keeps its languages in.
	 * Sonst: red at 16b94f89, both pages name such a term they wait for, and
	 * the list has it as a change of the person.
	 */
	public function testALanguageTheLiveSiteDoesNotHaveIsNamed(): void {
		self::plugin( 'polylang' );
		$about = self::page_in( 'de', 'ueber-uns' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'nouvelles' => 'fr', 'leistungen' => 'de' ) );
		self::of( 'edited', array( $about => 'Neu.' ) );
		$page = self::ended();
		self::assertStringContainsString( sprintf( self::MISSING, 'nouvelles' ), self::says( $page ) );
		self::assertSame( 'admin.php?page=mlang', self::leads( $page, 'Open the settings of Polylang' ) );
		self::assertStringContainsString( self::GENERAL, self::says( $page ) );
		self::assertStringNotContainsString( 'language “', self::says( $page ), 'The terms Polylang keeps its languages in are named nowhere.' );
		self::assertSame( array( array(), array() ), array( self::there( 'nouvelles' ), self::there( 'leistungen' ) ) );
		self::assertSame( 'Wie am Anfang.', self::of( 'text_a', $about ) );
	}

	/**
	 * Prüft: with Polylang a changed page that waits for its new parent as well
	 * says what it waits for, without a term Polylang keeps a language in.
	 */
	public function testAPageThatWaitsForItsParentTooNamesNoTermOfPolylang(): void {
		self::plugin( 'polylang' );
		$contact = self::page_in( 'de', 'kontakt' );
		self::of( 'a_copy' );
		$parent = (int) self::b( array( self::set( 'b', array( 'now' => 'de' ) ), array( 'op' => 'insert_post', 'args' => self::args( 'page', 'firma', 'Text.' ), 'as' => 'parent' ) ) )['parent'];
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $contact, 'post_parent' => $parent, 'post_content' => 'Neu.' ) ) ) );
		$says = self::says( self::ended() );
		self::assertStringContainsString( 'Kontakt', $says );
		self::assertDoesNotMatchRegularExpression( '/(?:Tag|language|translations?) “/i', $says );
	}

	/**
	 * Prüft: Polylang runs on the live site alone. A new page without a
	 * language stays, and no draft of it is on the live site.
	 * Sonst: red at 16b94f89, a draft stays there and the card asks to publish it.
	 */
	public function testAPageWithoutALanguageStaysWhereTheLiveSiteGivesItOne(): void {
		self::plugin( 'polylang' );
		self::of( 'a_copy' );
		self::web( 'on', 'b', 'deactivate_plugins', array( self::PLUGIN ) );
		self::new_on_copy( array( 'ohne-sprache' => 'de' ) );
		self::assertStringContainsString( self::GENERAL, self::says( self::ended() ) );
		self::assertSame( array(), self::there( 'ohne-sprache' ) );
	}

	/**
	 * Prüft: the admin bar of the live site is set to English. A new German
	 * page is German there.
	 * Sonst: red at 16b94f89, they are English.
	 */
	public function testWhatIsNewGetsTheMainLanguageWhateverTheAdminBarIsSetTo(): void {
		self::plugin( 'wpml' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'leistungen' => 'de' ) );
		update_option( 'ab_it_languages', array( 'now' => 'en' ) + (array) get_option( 'ab_it_languages' ) );
		self::asked();
		self::yes();
		self::assertSame( array( array( 'publish', 'de' ) ), self::there( 'leistungen' ) );
	}

	/**
	 * Prüft: the language plugin gives a new page English all the same. Nothing
	 * of it is on the live site after the click, in whatever status; the
	 * changed page goes, a page with the same name that was here stays as it
	 * is, and «Undo» brings back what was.
	 * Sonst: red at 16b94f89, they go live as English ones; or a draft stays,
	 * or the page that was here is gone.
	 */
	public function testWhatArrivesInTheWrongLanguageIsTakenAwayAgain(): void {
		self::plugin( 'wpml' );
		$about = self::page_in( 'de', 'ueber-uns' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'leistungen' => 'de' ) );
		self::of( 'edited', array( $about => 'Neu.' ) );
		\AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'leistungen', 'Von früher.', array( 'post_name' => 'leistungen-frueher' ) ) ) ) );
		update_option( 'ab_it_languages', array( 'force' => 'en' ) + (array) get_option( 'ab_it_languages' ) );
		self::asked();
		$page = self::yes();
		self::assertSame( array( array( 'publish', 'de' ) ), self::there( 'leistungen' ) );
		self::assertStringContainsString( 'Von früher.', self::visited( 'leistungen-frueher' ) );
		self::assertSame( 'Neu.', self::of( 'text_a', $about ) );
		self::assertStringNotContainsString( 'is a draft your visitors do not see', self::says( $page ) );
		self::web( 'press', $page, self::CARD, 'Undo' );
		self::assertSame( 'Wie am Anfang.', self::of( 'text_a', $about ) );
	}

	/**
	 * Prüft: the person gave a page another language on the live site since the
	 * copy was made. Its change stays on the copy, with its sentence and the
	 * button to the page; once both have the same language, the next click
	 * takes it.
	 * Sonst: red at 16b94f89, the German text stands on the English page.
	 */
	public function testAPageWithAnotherLanguageOnEachSiteStaysUntilTheyAgree(): void {
		global $wpdb;
		self::plugin( 'wpml' );
		$about = self::page_in( 'de', 'ueber-uns' );
		$other = self::page_in( 'de', 'kontakt' );
		self::of( 'a_copy' );
		self::of( 'edited', array( $other => 'Neu.' ) );
		self::asked();
		self::yes();
		$to = static fn( string $code ) => $wpdb->update( $wpdb->prefix . 'icl_translations', array( 'language_code' => $code ), array( 'element_type' => 'post_page', 'element_id' => $about ) ); // phpcs:ignore WordPress.DB
		$to( 'en' );
		self::of( 'edited', array( $about => 'Neu.', $other => 'Nochmals neu.' ) );
		$page = self::asked();
		self::assertStringContainsString( sprintf( self::APART, 'Ueber-uns' ), self::says( $page ) );
		self::assertSame( "post.php?post=$about&action=edit", self::leads( $page, 'Open it on the live site' ) );
		self::yes();
		self::assertSame( array( 'Wie am Anfang.', 'Nochmals neu.' ), array( self::of( 'text_a', $about ), self::of( 'text_a', $other ) ) );
		$to( 'de' );
		self::asked();
		self::yes();
		self::assertSame( 'Neu.', self::of( 'text_a', $about ) );
	}

	/**
	 * Prüft: TranslatePress shows the live site in two languages. The question
	 * says that its translations stay on the copy, with the button to its
	 * settings; not where it shows one language only. Where the second one is
	 * published between the question and «Yes», that «Yes» puts nothing live and
	 * the question comes anew, with the sentence.
	 * Sonst: red at 16b94f89, the translated page shows the new text in the
	 * original language, and nobody said so.
	 */
	public function testTheQuestionSaysThatTranslationsOfTranslatePressStay(): void {
		self::plugin( 'translatepress' );
		$set = static fn( string ...$codes ) => update_option( 'trp_settings', array( 'default-language' => 'de_DE', 'translation-languages' => array( 'de_DE', 'en_US' ), 'publish-languages' => $codes ) );
		$set( 'de_DE' );
		$about = self::of( 'page_a', 'Ueber-uns' );
		self::of( 'a_copy' );
		self::of( 'edited', array( $about => 'Neu.' ) );
		$card = self::web( 'text', self::asked(), self::CARD );
		self::assertStringNotContainsString( 'TranslatePress', $card );
		$set( 'de_DE', 'en_US' );
		$click = self::step( 'go', (string) self::of( 'click' )['print'] );
		self::assertSame( 'Wie am Anfang.', self::of( 'text_a', $about ), (string) $click['said'] );
		$page = self::asked();
		self::assertStringContainsString( self::WORDS, self::web( 'text', $page, self::CARD ) );
		$at = $page->query( self::CARD . '//a[starts-with(normalize-space(.),"Open the settings of TranslatePress")]' )->item( 0 );
		self::assertSame( AB_MCP_IT_Sites::url( 'a', '/wp-admin/options-general.php?page=translate-press' ), null === $at ? '' : $at->getAttribute( 'href' ) );
		self::yes();
		self::assertSame( 'Neu.', self::of( 'text_a', $about ) );
	}

	/**
	 * Prüft: the main language of the live site changes between the question and
	 * the write. A new page that went by the question stays then, with its
	 * sentence, and nothing of it is there; the changed page goes.
	 * Sonst: red at 16b94f89, the German page goes live as an English one.
	 */
	public function testWhatLosesItsLanguageBetweenTheQuestionAndTheWriteStays(): void {
		self::plugin( 'wpml' );
		$about = self::page_in( 'de', 'ueber-uns' );
		self::of( 'a_copy' );
		self::new_on_copy( array( 'leistungen' => 'de' ) );
		self::of( 'edited', array( $about => 'Neu.' ) );
		self::asked();
		update_option( 'ab_it_languages', array( 'main' => 'en' ) + (array) get_option( 'ab_it_languages' ) );
		$page = self::yes();
		self::assertSame( array( array(), 'Neu.' ), array( self::there( 'leistungen' ), self::of( 'text_a', $about ) ) );
		self::assertStringContainsString( sprintf( self::OTHER, 'leistungen' ), self::says( $page ) );
	}
}
