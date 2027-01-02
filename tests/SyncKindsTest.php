<?php
/**
 * The kinds of the takeover (contract A, Z8 decision 25): who is
 * responsible for which object type, what Z8 locks with which stage, what
 * is never taken over, and the registry of the engines.
 *
 * One test per entry of AB_MCP_Sync_Kinds::OWNERSHIP, ::LOCKS and of each
 * list of AB_MCP_Sync_Exclusions: the answer the resolver gives for it is
 * written out here, not read from the table, so an entry taken out or
 * moved fails its own test. Why the entry stands there is
 * tests/fixtures/sync-reasons.php, one reason per entry with where
 * WordPress or this plugin shows it; the citations of this plugin are
 * checked here, those of the core against WordPress 7.1.3 in
 * tests/integration/SyncCoreReasonsTest.php, which also holds that every
 * post type and taxonomy of the core has its own entry.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests;

use AB_MCP_IT_WPForms;
use AB_MCP_Sync_Exclusions;
use AB_MCP_Sync_Kind;
use AB_MCP_Sync_Kinds;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WP_Error;

require_once __DIR__ . '/../includes/sync/class-sync-kinds.php';
require_once __DIR__ . '/integration/support/wpforms-lite.php';
require_once __DIR__ . '/shortcode-stubs.php';

/**
 * A kind for the registry: a name, a phase and what it claims.
 */
final class FakeSyncKind implements AB_MCP_Sync_Kind {
	private $name;
	private $phase;
	private $claims;

	public function __construct( $name, $phase, array $claims ) {
		$this->name   = $name;
		$this->phase  = $phase;
		$this->claims = $claims;
	}

	public function kind() {
		return $this->name;
	}

	public function phase() {
		return $this->phase;
	}

	public function responsibility() {
		return $this->claims;
	}

	public function inventory( $source, $cursor ) {
		return array();
	}

	public function canonical( $object ) {
		return array();
	}

	public function export( array $refs ) {
		return array();
	}

	public function rights( $op, $ref ) {
		return true;
	}

	public function core_effects( $op ) {
		return array();
	}

	public function fields() {
		return array();
	}

	public function parts( array $payload ) {
		return array();
	}

	public function backup( array $part ) {
		return array();
	}

	public function write( array $part ) {
		return true;
	}

	public function read_back( array $part ) {
		return '';
	}

	public function restore_part( array $part ) {
		return true;
	}

	public function post_write( array $parts ) {
		return true;
	}

	public function verify( array $pair ) {
		return true;
	}
}

final class SyncKindsTest extends TestCase {

	/** What each kind of Z8 owns, as the table must give it. */
	private const OWNS = array(
		'post'        => array( 'post_type:page', 'post_type:popup', 'post_type:popup_theme', 'post_type:post', 'post_type:wp_block', 'post_type:wp_font_face', 'post_type:wp_font_family', 'post_type:wp_global_styles', 'post_type:wp_navigation', 'post_type:wp_template', 'post_type:wp_template_part', 'post_type:wpcf7_contact_form', 'post_type:wpforms', 'taxonomy:post_format', 'taxonomy:wp_template_part_area', 'taxonomy:wp_theme' ),
		'attachment'  => array( 'files:attachment', 'post_type:attachment' ),
		'term'        => array( 'taxonomy:category', 'taxonomy:post_tag', 'taxonomy:wp_pattern_category' ),
		'menu'        => array( 'post_type:nav_menu_item', 'taxonomy:nav_menu', 'theme_mod:nav_menu_locations' ),
		'widget_area' => array( 'option:sidebars_widgets', 'option:widget_*' ),
		'custom_css'  => array( 'post_type:custom_css', 'theme_mod:custom_css_post_id' ),
		'option'      => array( 'option:*', 'theme_mod:custom_logo' ),
		'plugin_settings' => array( 'plugin_settings:*' ),
		'translations' => array( 'translations:*' ),
		// Z8b branch 5: the engine of the files of a plugin and of a theme
		// (the kind of the code, which Pro holds, with its test).
		'code'        => array( 'part:plugin:files', 'part:theme:files' ),
		// Z8b branch 7: the engine of the files of the site (must-use,
		// languages, uploads), a kind of its own beside code (L1), which Pro
		// holds.
		'file'        => array( 'part:language:files', 'part:mu_plugin:files', 'part:upload:files' ),
		'font'        => array( 'part:font:files' ),
	);

	protected function setUp(): void {
		ab_test_reset();
		AB_MCP_Sync_Kinds::reset();
		// WPForms runs here as Lite, whose forms are objects of their own.
		AB_MCP_IT_WPForms::$pro = false;
		// Popup Maker runs here, and something writes its popups.
		add_shortcode( 'popup_trigger', '__return_empty_string' );
		AB_MCP_Sync_Exclusions::$reads = array( 'popups' );
	}

	protected function tearDown(): void {
		AB_MCP_Sync_Kinds::reset();
		AB_MCP_IT_WPForms::$pro = true;
		AB_MCP_Sync_Exclusions::$reads = null;
		remove_shortcode( 'popup_trigger' );
	}

	private static function reasons(): array {
		return require __DIR__ . '/fixtures/sync-reasons.php';
	}

	private function assertReason( string $group, string $key ): void {
		$reasons = self::reasons()[ $group ];
		self::assertArrayHasKey( $key, $reasons, "No reason for $group $key in tests/fixtures/sync-reasons.php." );
		self::assertNotSame( '', trim( (string) ( $reasons[ $key ]['why'] ?? '' ) ), "$group $key: why" );
		self::assertNotSame( '', trim( (string) ( $reasons[ $key ]['plan'] ?? '' ) ), "$group $key: the decision of the plan" );
	}

	/* ------------------------------------------------------- ownership */

	/**
	 * One case per entry of OWNERSHIP: the resolver, what is asked, and the
	 * answer (status, kind, stage).
	 */
	public static function ownership(): array {
		return array(
			// The post types of WordPress 7.1.3.
			'post_type:post'                 => array( 'post_type', 'post', 'z8', 'post', null ),
			'post_type:page'                 => array( 'post_type', 'page', 'z8', 'post', null ),
			'post_type:attachment'           => array( 'post_type', 'attachment', 'z8', 'attachment', null ),
			'post_type:nav_menu_item'        => array( 'post_type', 'nav_menu_item', 'z8', 'menu', null ),
			'post_type:custom_css'           => array( 'post_type', 'custom_css', 'z8', 'custom_css', null ),
			'post_type:customize_changeset'  => array( 'post_type', 'customize_changeset', 'locked', null, 'Z8d' ),
			'post_type:wp_block'             => array( 'post_type', 'wp_block', 'z8', 'post', null ),
			'post_type:wp_template'          => array( 'post_type', 'wp_template', 'z8', 'post', null ),
			'post_type:wp_template_part'     => array( 'post_type', 'wp_template_part', 'z8', 'post', null ),
			'post_type:wp_global_styles'     => array( 'post_type', 'wp_global_styles', 'z8', 'post', null ),
			'post_type:wp_navigation'        => array( 'post_type', 'wp_navigation', 'z8', 'post', null ),
			'post_type:wpcf7_contact_form'   => array( 'post_type', 'wpcf7_contact_form', 'z8', 'post', null ),
			'post_type:wpforms'              => array( 'post_type', 'wpforms', 'z8', 'post', null ),
			'post_type:popup'                => array( 'post_type', 'popup', 'z8', 'post', null ),
			'post_type:popup_theme'          => array( 'post_type', 'popup_theme', 'z8', 'post', null ),
			'post_type:wp_font_family'       => array( 'post_type', 'wp_font_family', 'z8', 'post', null ),
			'post_type:wp_font_face'         => array( 'post_type', 'wp_font_face', 'z8', 'post', null ),
			'post_type:*'                    => array( 'post_type', 'product', 'locked', null, 'Z8d' ),
			// The taxonomies of WordPress 7.1.3.
			'taxonomy:category'              => array( 'taxonomy', 'category', 'z8', 'term', null ),
			'taxonomy:post_tag'              => array( 'taxonomy', 'post_tag', 'z8', 'term', null ),
			'taxonomy:wp_pattern_category'   => array( 'taxonomy', 'wp_pattern_category', 'z8', 'term', null ),
			'taxonomy:nav_menu'              => array( 'taxonomy', 'nav_menu', 'z8', 'menu', null ),
			'taxonomy:link_category'         => array( 'taxonomy', 'link_category', 'locked', null, 'Z8d' ),
			'taxonomy:post_format'           => array( 'taxonomy', 'post_format', 'z8', 'post', null ),
			'taxonomy:wp_theme'              => array( 'taxonomy', 'wp_theme', 'z8', 'post', null ),
			'taxonomy:wp_template_part_area' => array( 'taxonomy', 'wp_template_part_area', 'z8', 'post', null ),
			'taxonomy:*'                     => array( 'taxonomy', 'product_cat', 'locked', null, 'Z8d' ),
			// Options.
			'option:sidebars_widgets'        => array( 'option', 'sidebars_widgets', 'z8', 'widget_area', null ),
			'option:widget_*'                => array( 'option', 'widget_text', 'z8', 'widget_area', null ),
			'option:theme_mods_*'            => array( 'option', 'theme_mods_twentytwentyfive', 'fields', null, null ),
			'option:{prefix}user_roles'      => array( 'option', 'wp_user_roles', 'locked', 'roles', 'Z8d' ),
			'option:users_can_register'      => array( 'option', 'users_can_register', 'locked', 'registration', 'Z8d' ),
			'option:default_role'            => array( 'option', 'default_role', 'locked', 'registration', 'Z8d' ),
			'option:active_plugins'          => array( 'option', 'active_plugins', 'locked', null, 'Z8b' ),
			'option:template'                => array( 'option', 'template', 'locked', null, 'Z8b' ),
			'option:stylesheet'              => array( 'option', 'stylesheet', 'locked', null, 'Z8b' ),
			'option:nav_menu_options'        => array( 'option', 'nav_menu_options', 'locked', 'menu', 'Z8d' ),
			'option:*'                       => array( 'option', 'blogname', 'z8', 'option', null ),
			// Settings of a plugin.
			'plugin_settings:*'              => array( 'plugin_settings', 'wordpress-seo', 'z8', 'plugin_settings', null ),
			// Translations a person made with TranslatePress.
			'translations:*'                 => array( 'translations', 'translatepress-multilingual/de_DE/en_US/a', 'z8', 'translations', null ),
			// Theme mods.
			'theme_mod:nav_menu_locations'   => array( 'theme_mod', 'nav_menu_locations', 'z8', 'menu', null ),
			'theme_mod:custom_css_post_id'   => array( 'theme_mod', 'custom_css_post_id', 'z8', 'custom_css', null ),
			'theme_mod:custom_logo'          => array( 'theme_mod', 'custom_logo', 'z8', 'option', null ),
			'theme_mod:*'                    => array( 'theme_mod', 'header_image', 'locked', 'theme_mods', 'Z8d' ),
			// Files.
			'files:attachment'               => array( 'files', 'attachment', 'z8', 'attachment', null ),
			'files:*'                        => array( 'files', 'languages', 'locked', null, 'Z8b' ),

			// The parts of the pairs of units and the core (Z8b branch 2).
			'part:plugin:files'              => array( 'part', 'plugin:files', 'z8', 'code', null ),
			'part:plugin:activation'         => array( 'part', 'plugin:activation', 'z8', 'activation', null ),
			'part:theme:files'               => array( 'part', 'theme:files', 'z8', 'code', null ),
			'part:theme_choice:activation'   => array( 'part', 'theme_choice:activation', 'z8', 'theme_choice', null ),
			'part:mu_plugin:files'           => array( 'part', 'mu_plugin:files', 'z8', 'file', null ),
			'part:language:files'            => array( 'part', 'language:files', 'z8', 'file', null ),
			'part:font:files'                => array( 'part', 'font:files', 'z8', 'font', null ),
			'part:upload:files'              => array( 'part', 'upload:files', 'z8', 'file', null ),
			'part:*'                         => array( 'part', 'theme:activation', 'locked', null, 'Z8b' ),
			'core:*'                         => array( 'core', 'files', 'locked', null, 'Z8' ),
		);
	}

	/**
	 * The kinds the table gives the parts of the pairs of units (Z8b, E2,
	 * Z38), whose engines come with the activation of the code of the site
	 * (branch 6): not registered in this version. The kind code came with
	 * branch 5 (OWNS).
	 */
	private const LATER = array( 'activation', 'theme_choice' );

	#[DataProvider( 'ownership' )]
	public function testEachObjectTypeHasTheOwnerTheTableGivesIt( string $resolver, string $asked, string $status, ?string $kind, ?string $stage ): void {
		$key    = (string) $this->dataName();
		$answer = 'option' === $resolver ? AB_MCP_Sync_Kinds::option( $asked, 'wp_' ) : call_user_func( array( AB_MCP_Sync_Kinds::class, $resolver ), $asked );
		self::assertSame( $key, $answer['key'] );
		self::assertSame( $status, $answer['status'] );
		self::assertSame( $kind, $answer['kind'] );
		self::assertSame( $stage, $answer['stage'] );
		if ( null !== $stage ) {
			self::assertNotSame( '', (string) $answer['reason'], 'A locked type says why.' );
		}
		self::assertMatchesRegularExpression( '/^A\d+\z/', (string) $answer['art'] );
		$this->assertReason( 'ownership', $key );
	}

	/* ------------------------------------------------------------ locks */

	/**
	 * One case per entry of LOCKS: the kinds and the operation it locks,
	 * and the stage that brings it.
	 */
	public static function locks(): array {
		$all = array_keys( self::OWNS );
		return array(
			'*:delete'                     => array( $all, 'delete', 'Z8d' ),
			'*:restore_deleted'            => array( $all, 'restore_deleted', 'Z8d' ),
			'menu:remove_item'             => array( array( 'menu' ), 'remove_item', 'Z8d' ),
			'widget_area:remove_instance'  => array( array( 'widget_area' ), 'remove_instance', 'Z8d' ),
			'*:language'                   => array( array( 'post', 'term' ), 'language', 'Z8' ),
			'*:language_apart'             => array( array( 'post', 'term', 'attachment' ), 'language_apart', 'Z8' ),
			'custom_css:create'            => array( array( 'custom_css' ), 'create', 'Z8d' ),
			'term:create_with_meta'        => array( array( 'term' ), 'create_with_meta', 'Z8d' ),
			'post:create_with_object_meta' => array( array( 'post' ), 'create_with_object_meta', 'Z8d' ),
			'*:meta_without_rule'          => array( array( 'post', 'term' ), 'meta_without_rule', 'Z8d' ),
			'*:meta_refused'               => array( array( 'post' ), 'meta_refused', 'Z8d' ),
			'post:builder'                 => array( array( 'post' ), 'builder', 'Z8c' ),
			'post:builder_unknown'         => array( array( 'post' ), 'builder_unknown', 'Z8c' ),
			'post:builder_right'            => array( array( 'post' ), 'builder_right', 'Z8' ),
			'post:builder_inactive'         => array( array( 'post' ), 'builder_inactive', 'Z8' ),
			'post:builder_site'             => array( array( 'post' ), 'builder_site', 'Z8' ),
			'post:builder_missing'          => array( array( 'post' ), 'builder_missing', 'Z8' ),
			'post:builder_off'              => array( array( 'post' ), 'builder_off', 'Z8' ),
			'post:builder_design'           => array( array( 'post' ), 'builder_design', 'Z8c' ),
			'post:builder_text'             => array( array( 'post' ), 'builder_text', 'Z8c' ),
			// Z8b branch 9: the media locks name the stage that keeps them
			// (Z8, the way by hand; Z11c for a path two
			// attachments share), never Z8b (testNoMediaLockNamesZ8b()).
			'attachment:replace_file'      => array( array( 'attachment' ), 'replace_file', 'Z8' ),
			'attachment:shared_path'       => array( array( 'attachment' ), 'shared_path', 'Z11c' ),
			// Branch 10: the files of an attachment.
			'attachment:file_type'         => array( array( 'attachment' ), 'file_type', 'Z8' ),
			'attachment:file_too_large'    => array( array( 'attachment' ), 'file_too_large', 'Z8' ),
			'option:unclassified'          => array( array( 'option' ), 'unclassified', 'Z8d' ),
			'*:mutual_references'          => array( $all, 'mutual_references', 'Z11c' ),
			'*:php_object'                 => array( $all, 'php_object', 'Z8d' ),
			'*:unreadable_value'           => array( $all, 'unreadable_value', 'Z8d' ),
			'*:possible_reference'         => array( $all, 'possible_reference', 'Z8d' ),
			'*:reference_spelling'         => array( $all, 'reference_spelling', 'Z8d' ),
			'*:credential_field'           => array( $all, 'credential_field', 'Z8d' ),
			'*:script'                     => array( $all, 'script', 'Z8d' ),
			'*:html_outside_kses'          => array( $all, 'html_outside_kses', 'Z8d' ),
			'*:unread_reference'           => array( $all, 'unread_reference', 'Z8d' ),
			'*:unread_credential'          => array( $all, 'unread_credential', 'Z8d' ),
			'post:password_protected'      => array( array( 'post' ), 'password_protected', 'Z8d' ),
			'attachment:missing_file'      => array( array( 'attachment' ), 'missing_file', 'Z8' ),
			'attachment:uploads_by_code'   => array( array( 'attachment' ), 'uploads_by_code', 'Z8' ),
			'attachment:unsafe_path'       => array( array( 'attachment' ), 'unsafe_path', 'Z8' ),
			'attachment:guarded_folder'    => array( array( 'attachment' ), 'guarded_folder', 'Z8' ),
			'option:off_schema'            => array( array( 'option' ), 'off_schema', 'Z8d' ),
			// Branches 8, 9 and 9b: the engines of the kinds post and term, and the engines to come.
			'post:other_kind'              => array( array( 'post' ), 'other_kind', 'Z8' ),
			'post:in_trash'                => array( array( 'post' ), 'in_trash', 'Z8d' ),
			'post:auto_draft'              => array( array( 'post' ), 'auto_draft', 'Z8' ),
			'post:status_rule'             => array( array( 'post' ), 'status_rule', 'Z8d' ),
			'post:content_missing'         => array( array( 'post' ), 'content_missing', 'Z8' ),
			'post:lock_unread'             => array( array( 'post' ), 'lock_unread', 'Z8' ),
			'post:type_unregistered'       => array( array( 'post' ), 'type_unregistered', 'Z8' ),
			'post:meta_rule'               => array( array( 'post' ), 'meta_rule', 'Z8d' ),
			'post:taxonomy_rule'           => array( array( 'post' ), 'taxonomy_rule', 'Z8d' ),
			'post:term_order'              => array( array( 'post' ), 'term_order', 'Z8d' ),
			'post:meta_spelling'           => array( array( 'post' ), 'meta_spelling', 'Z8d' ),
			'post:slug_collision'          => array( array( 'post' ), 'slug_collision', 'Z8' ),
			'post:sanitizer'               => array( array( 'post' ), 'sanitizer', 'Z8' ),
			'post:thumbnail'               => array( array( 'post' ), 'thumbnail', 'Z8' ),
			'post:menu_automatic'          => array( array( 'post' ), 'menu_automatic', 'Z8' ),
			'post:home'                    => array( array( 'post' ), 'home', 'Z8' ),
			'post:author_unknown'          => array( array( 'post' ), 'author_unknown', 'Z8' ),
			'post:status_date'             => array( array( 'post' ), 'status_date', 'Z8' ),
			'post:reference_unmapped'      => array( array( 'post' ), 'reference_unmapped', 'Z8' ),
			'post:field_unmapped'          => array( array( 'post' ), 'field_unmapped', 'Z8' ),
			'post:page_template'           => array( array( 'post' ), 'page_template', 'Z8' ),
			'post:theme_mismatch'          => array( array( 'post' ), 'theme_mismatch', 'Z8' ),
			'post:navigation_fallback'     => array( array( 'post' ), 'navigation_fallback', 'Z8' ),
			'post:css_markup'              => array( array( 'post' ), 'css_markup', 'Z8' ),
			'term:taxonomy_rule'           => array( array( 'term' ), 'taxonomy_rule', 'Z8d' ),
			'term:term_group'              => array( array( 'term' ), 'term_group', 'Z8d' ),
			'term:parent'                  => array( array( 'term' ), 'parent', 'Z8d' ),
			'term:slug_collision'          => array( array( 'term' ), 'slug_collision', 'Z8' ),
			'term:sanitizer'               => array( array( 'term' ), 'sanitizer', 'Z8' ),
			'term:reference_unmapped'      => array( array( 'term' ), 'reference_unmapped', 'Z8' ),
			'term:meta_rule'               => array( array( 'term' ), 'meta_rule', 'Z8d' ),
			'term:meta_spelling'           => array( array( 'term' ), 'meta_spelling', 'Z8d' ),
			// Branch 11: the engines of the structure of a site.
			'menu:location_unregistered'   => array( array( 'menu' ), 'location_unregistered', 'Z8' ),
			'menu:position_exchange'       => array( array( 'menu' ), 'position_exchange', 'Z8d' ),
			'menu:sanitizer'               => array( array( 'menu' ), 'sanitizer', 'Z8' ),
			'menu:item_shape'              => array( array( 'menu' ), 'item_shape', 'Z8d' ),
			'menu:reference_unmapped'      => array( array( 'menu' ), 'reference_unmapped', 'Z8' ),
			'widget_area:create'           => array( array( 'widget_area' ), 'create', 'Z8d' ),
			'widget_area:widget_unregistered' => array( array( 'widget_area' ), 'widget_unregistered', 'Z8' ),
			'widget_area:sanitizer'        => array( array( 'widget_area' ), 'sanitizer', 'Z8' ),
			'widget_area:instance_unmapped' => array( array( 'widget_area' ), 'instance_unmapped', 'Z8d' ),
			'widget_area:reference_unmapped' => array( array( 'widget_area' ), 'reference_unmapped', 'Z8' ),
			'custom_css:theme_mismatch'    => array( array( 'custom_css' ), 'theme_mismatch', 'Z8b' ),
			'custom_css:markup'            => array( array( 'custom_css' ), 'markup', 'Z8' ),
			'custom_css:field_rule'        => array( array( 'custom_css' ), 'field_rule', 'Z8d' ),
			'custom_css:reference_unmapped' => array( array( 'custom_css' ), 'reference_unmapped', 'Z8' ),
			'option:create'                => array( array( 'option' ), 'create', 'Z8d' ),
			'option:sanitizer'             => array( array( 'option' ), 'sanitizer', 'Z8' ),
			'option:reference_unmapped'    => array( array( 'option' ), 'reference_unmapped', 'Z8' ),
			'plugin_settings:stays' => array( array( 'plugin_settings' ), 'stays', 'Z8' ),
			'plugin_settings:version' => array( array( 'plugin_settings' ), 'version', 'Z8' ),
			'plugin_settings:off' => array( array( 'plugin_settings' ), 'off', 'Z8' ),
			'plugin_settings:create' => array( array( 'plugin_settings' ), 'create', 'Z8' ),
			'plugin_settings:value' => array( array( 'plugin_settings' ), 'value', 'Z8' ),
			'plugin_settings:reference_unmapped' => array( array( 'plugin_settings' ), 'reference_unmapped', 'Z8' ),
			'plugin_settings:refresh' => array( array( 'plugin_settings' ), 'refresh', 'Z8' ),
			'theme_mod:unregistered'       => array( array( 'theme_mod' ), 'unregistered', 'Z8' ),
			'theme_mod:sanitizer'          => array( array( 'theme_mod' ), 'sanitizer', 'Z8' ),
			'theme_mod:reference_unmapped' => array( array( 'theme_mod' ), 'reference_unmapped', 'Z8' ),
			'theme_mod:removed_here'       => array( array( 'theme_mod' ), 'removed_here', 'Z8' ),
			'theme_mod:version'            => array( array( 'theme_mod' ), 'version', 'Z8' ),
			'theme_mod:unoffered'          => array( array( 'theme_mod' ), 'unoffered', 'Z8' ),
		);
	}

	#[DataProvider( 'locks' )]
	public function testEachLockedOperationNamesItsStage( array $kinds, string $op, string $stage ): void {
		$key = (string) $this->dataName();
		foreach ( $kinds as $kind ) {
			$lock = AB_MCP_Sync_Kinds::lock( $kind, $op );
			self::assertIsArray( $lock, "$kind:$op" );
			self::assertSame( $key, $lock['key'] );
			self::assertSame( $stage, $lock['stage'] );
			self::assertNotSame( '', $lock['reason'] );
		}
		$this->assertReason( 'locks', $key );
	}

	/**
	 * Z8b branch 9 (P1): no lock of the kind attachment names Z8b, the
	 * stage that replaces media files; each names the
	 * stage that keeps it and its way.
	 */
	public function testNoMediaLockNamesZ8b(): void {
		$media = array_filter( AB_MCP_Sync_Kinds::LOCKS, static fn( $key ) => 0 === strpos( (string) $key, 'attachment:' ), ARRAY_FILTER_USE_KEY );
		self::assertCount( 8, $media, (string) json_encode( array_keys( $media ) ) );
		foreach ( $media as $key => $lock ) {
			self::assertNotSame( 'Z8b', $lock['stage'], (string) $key );
		}
	}

	public function testWhatIsNotLockedHasNoLock(): void {
		foreach ( array( array( 'post', 'create' ), array( 'post', 'update' ), array( 'term', 'create' ), array( 'menu', 'create' ), array( 'menu', 'add_item' ), array( 'custom_css', 'update' ), array( 'option', 'update' ), array( 'term', 'remove_item' ) ) as list( $kind, $op ) ) {
			self::assertNull( AB_MCP_Sync_Kinds::lock( $kind, $op ), "$kind:$op" );
		}
	}

	/* ------------------------------------------------------- exclusions */

	/**
	 * One case per entry of the lists of AB_MCP_Sync_Exclusions: the list
	 * and a name it must answer.
	 */
	public static function exclusions(): array {
		return array(
			'post_type:revision'               => array( 'post_type', 'revision' ),
			'post_type:oembed_cache'           => array( 'post_type', 'oembed_cache' ),
			'post_type:user_request'           => array( 'post_type', 'user_request' ),
			'option:siteurl'                   => array( 'option', 'siteurl' ),
			'option:home'                      => array( 'option', 'home' ),
			'option:blog_public'               => array( 'option', 'blog_public' ),
			'option:admin_email'               => array( 'option', 'admin_email' ),
			'option:cron'                      => array( 'option', 'cron' ),
			'option:rewrite_rules'             => array( 'option', 'rewrite_rules' ),
			'option:recently_activated'        => array( 'option', 'recently_activated' ),
			'option:recently_edited'           => array( 'option', 'recently_edited' ),
			'option:uninstall_plugins'         => array( 'option', 'uninstall_plugins' ),
			'option:db_version'                => array( 'option', 'db_version' ),
			'option:initial_db_version'        => array( 'option', 'initial_db_version' ),
			'option:fresh_site'                => array( 'option', 'fresh_site' ),
			'option:upload_path'               => array( 'option', 'upload_path' ),
			'option:upload_url_path'           => array( 'option', 'upload_url_path' ),
			'option:finished_splitting_shared_terms' => array( 'option', 'finished_splitting_shared_terms' ),
			'option:admin_email_lifespan'      => array( 'option', 'admin_email_lifespan' ),
			'option:auto_plugin_theme_update_emails' => array( 'option', 'auto_plugin_theme_update_emails' ),
			'option:wp_force_deactivated_plugins' => array( 'option', 'wp_force_deactivated_plugins' ),
			'option:category_children'         => array( 'option', 'category_children' ),
			'option_prefix:_transient_'        => array( 'option', '_transient_timeout_feed_x' ),
			'option_prefix:_site_transient_'   => array( 'option', '_site_transient_update_plugins' ),
			'option_prefix:ab_mcp_'            => array( 'option', 'ab_mcp_staging_db_version' ),
			'option_suffix:.lock'              => array( 'option', 'core_updater.lock' ),
			'post_meta:_edit_lock'             => array( 'post_meta', '_edit_lock' ),
			'post_meta:_edit_last'             => array( 'post_meta', '_edit_last' ),
			'post_meta:_wp_old_slug'           => array( 'post_meta', '_wp_old_slug' ),
			'post_meta:_wp_old_date'           => array( 'post_meta', '_wp_old_date' ),
			'post_meta:_wp_desired_post_slug'  => array( 'post_meta', '_wp_desired_post_slug' ),
			'post_meta:_encloseme'             => array( 'post_meta', '_encloseme' ),
			'post_meta:_pingme'                => array( 'post_meta', '_pingme' ),
			'post_meta:_trackbackme'           => array( 'post_meta', '_trackbackme' ),
			'post_meta:rank_math_og_content_image' => array( 'post_meta', 'rank_math_og_content_image' ),
			'post_meta:yoast-structured-data-blocks-images-cache' => array( 'post_meta', 'yoast-structured-data-blocks-images-cache' ),
			'post_meta:rank_math_analytic_object_id' => array( 'post_meta', 'rank_math_analytic_object_id' ),
			'post_meta:rank_math_internal_links_processed' => array( 'post_meta', 'rank_math_internal_links_processed' ),
			'post_meta:_uag_page_assets' => array( 'post_meta', '_uag_page_assets' ),
			'post_meta:_uag_css_file_name' => array( 'post_meta', '_uag_css_file_name' ),
			'post_meta:_uag_js_file_name' => array( 'post_meta', '_uag_js_file_name' ),
			'post_meta:_uagb_toc_options' => array( 'post_meta', '_uagb_toc_options' ),
			'post_meta:_uagb_previous_block_counts' => array( 'post_meta', '_uagb_previous_block_counts' ),
			'post_meta:_acf_changed' => array( 'post_meta', '_acf_changed' ),
			'post_meta:_eael_post_view_count' => array( 'post_meta', '_eael_post_view_count' ),
			'post_meta:_ultp_post_views_count' => array( 'post_meta', '_ultp_post_views_count' ),
			'post_meta:tpg-post-view-count' => array( 'post_meta', 'tpg-post-view-count' ),
			'post_meta:_vp_views_count' => array( 'post_meta', '_vp_views_count' ),
			'post_meta:_vp_words_count' => array( 'post_meta', '_vp_words_count' ),
			'post_meta:_config_validation' => array( 'post_meta', '_config_validation' ),
			'post_meta:_flamingo' => array( 'post_meta', '_flamingo' ),
			'post_meta:wpforms_form_locations' => array( 'post_meta', 'wpforms_form_locations' ),
			'post_meta:wpforms_entries_count' => array( 'post_meta', 'wpforms_entries_count' ),
			'post_meta:wpforms_entries_count_previous_week' => array( 'post_meta', 'wpforms_entries_count_previous_week' ),
			'post_meta:wpforms_entries_count_previous_week_skip_trends' => array( 'post_meta', 'wpforms_entries_count_previous_week_skip_trends' ),
			'post_meta:wpforms_lite_connect_form_entries_count' => array( 'post_meta', 'wpforms_lite_connect_form_entries_count' ),
			'post_meta:wpforms_iif_checkboxes' => array( 'post_meta', 'wpforms_iif_checkboxes' ),
			'post_meta:wpforms_product_events_integrations' => array( 'post_meta', 'wpforms_product_events_integrations' ),
			'post_meta:wpforms_product_events_entries' => array( 'post_meta', 'wpforms_product_events_entries' ),
			'post_meta:wpforms_product_events_entry_day' => array( 'post_meta', 'wpforms_product_events_entry_day' ),
			'post_meta:wpforms_product_events_published' => array( 'post_meta', 'wpforms_product_events_published' ),
			'post_meta:_wpforms_antispam_upgraded' => array( 'post_meta', '_wpforms_antispam_upgraded' ),
			'post_meta:_wpforms_ai_revisions' => array( 'post_meta', '_wpforms_ai_revisions' ),
			'post_meta_views:views'  => array( 'post_meta_views', 'views' ),
			'post_meta_views:_views' => array( 'post_meta_views', '_views' ),
			'post_meta_prefix:_wp_trash_meta_' => array( 'post_meta', '_wp_trash_meta_comments_status' ),
			'post_meta_prefix:_oembed_'        => array( 'post_meta', '_oembed_time_0123456789abcdef0123456789abcdef' ),
			'post_meta_prefix:_ab_mcp_'        => array( 'post_meta', '_ab_mcp_sha256' ),
			'column:posts.ID'                  => array( 'column', 'posts.ID' ),
			'column:posts.guid'                => array( 'column', 'posts.guid' ),
			'column:posts.post_modified'       => array( 'column', 'posts.post_modified' ),
			'column:posts.post_modified_gmt'   => array( 'column', 'posts.post_modified_gmt' ),
			'column:posts.comment_count'       => array( 'column', 'posts.comment_count' ),
			'column:posts.to_ping'             => array( 'column', 'posts.to_ping' ),
			'column:posts.pinged'              => array( 'column', 'posts.pinged' ),
			'column:term_taxonomy.count'       => array( 'column', 'term_taxonomy.count' ),
		);
	}

	#[DataProvider( 'exclusions' )]
	public function testEachExcludedNameIsNeverTakenOver( string $list, string $name ): void {
		$key = (string) $this->dataName();
		switch ( $list ) {
			case 'post_type':
				self::assertTrue( AB_MCP_Sync_Exclusions::post_type( $name ) );
				self::assertSame( 'excluded', AB_MCP_Sync_Kinds::post_type( $name )['status'], 'The owner table answers the exclusion first.' );
				break;
			case 'option':
				self::assertTrue( AB_MCP_Sync_Exclusions::option( $name ) );
				self::assertSame( 'excluded', AB_MCP_Sync_Kinds::option( $name, 'wp_' )['status'] );
				break;
			case 'post_meta':
				self::assertTrue( AB_MCP_Sync_Exclusions::post_meta( $name ) );
				break;
			case 'post_meta_views':
				self::assertSame( array( false, true, true, true ), array_map( static fn( $options ) => self::with_options( $options, static fn() => AB_MCP_Sync_Exclusions::post_meta( $name ) ), array( array( 'views' ), array( 'wp_postviews_options' ), array( 'views_options' ), null ) ), 'Only with an option of WP-PostViews, or where the table could not be read.' );
				break;
			case 'column':
				self::assertTrue( AB_MCP_Sync_Exclusions::column( strtok( $name, '.' ), substr( $name, strpos( $name, '.' ) + 1 ) ) );
				break;
		}
		$this->assertReason( 'exclusions', $key );
	}

	/** What $ask says with these options in the table, null for a table that cannot be read. */
	private static function with_options( ?array $names, callable $ask ) {
		$was             = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class( $names ) {
			public $options     = 'wp_options';
			public $last_error  = '';
			public $last_result = array();
			private $names;
			public function __construct( ?array $names ) {
				$this->names = $names;
			}
			public function prepare( $query, ...$args ) {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}
			public function query( $query ) {
				preg_match( "/option_name = '([^']*)'/", $query, $m );
				$this->last_result = in_array( $m[1], (array) $this->names, true ) ? array( (object) array( 'option_name' => $m[1], 'option_value' => '', 'autoload' => 'yes' ) ) : array();
				return null === $this->names ? false : count( $this->last_result );
			}
		};
		AB_MCP_Sync_Exclusions::forget();
		try {
			return $ask();
		} finally {
			$GLOBALS['wpdb'] = $was;
			AB_MCP_Sync_Exclusions::forget();
		}
	}

	public function testWhatDescribesTheContentIsNotExcluded(): void {
		// The keys wp_duplicate_post copies because they describe the content
		// (tools/class-duplicate-meta.php:25): the template and the featured
		// image have their own way (decision 28), the hooked blocks the editor
		// removed are content; none of them is excluded.
		$line = file( dirname( __DIR__ ) . '/includes/tools/class-duplicate-meta.php' )[24];
		self::assertStringContainsString( "const WORDPRESS_KEYS = array( '_wp_page_template', '_thumbnail_id', '_wp_ignored_hooked_blocks' );", $line );
		foreach ( array( '_wp_page_template', '_thumbnail_id', '_wp_ignored_hooked_blocks', '_wp_attached_file', '_wp_attachment_metadata', '_menu_item_object_id', 'footnotes', '_EDIT_LOCK', '_edit_lock ', 'x_wp_old_slug' ) as $key ) {
			self::assertFalse( AB_MCP_Sync_Exclusions::post_meta( $key ), $key );
		}
		// A navigation and a changeset are no group B (the one is A6 in Z8,
		// the other locked until Z8d); the options of the core with a
		// schema go to the option kind; the columns of content are compared.
		foreach ( array( 'wp_navigation', 'customize_changeset', 'nav_menu_item', 'post' ) as $type ) {
			self::assertFalse( AB_MCP_Sync_Exclusions::post_type( $type ), $type );
		}
		foreach ( array( 'blogname', 'page_on_front', 'permalink_structure', 'sticky_posts', 'show_on_front', '.lock', 'ab_mcp', 'transient_x', 'SITEURL' ) as $option ) {
			self::assertFalse( AB_MCP_Sync_Exclusions::option( $option ), $option );
		}
		foreach ( array( array( 'posts', 'post_content' ), array( 'posts', 'post_status' ), array( 'posts', 'post_date' ), array( 'posts', 'post_name' ), array( 'posts', 'id' ), array( 'term_taxonomy', 'parent' ), array( 'term_taxonomy', 'description' ), array( 'terms', 'count' ) ) as list( $table, $column ) ) {
			self::assertFalse( AB_MCP_Sync_Exclusions::column( $table, $column ), "$table.$column" );
		}
	}

	/* ------------------------------------------------- one reason each */

	public function testEveryEntryHasItsTestAndItsReasonAndNoOtherIsThere(): void {
		$reasons = self::reasons();
		$sorted  = static function ( array $keys ): array {
			sort( $keys );
			return $keys;
		};
		self::assertSame( $sorted( array_keys( AB_MCP_Sync_Kinds::OWNERSHIP ) ), $sorted( array_keys( self::ownership() ) ), 'A test per entry of OWNERSHIP.' );
		self::assertSame( $sorted( array_keys( AB_MCP_Sync_Kinds::OWNERSHIP ) ), $sorted( array_keys( $reasons['ownership'] ) ), 'A reason per entry of OWNERSHIP.' );
		self::assertSame( $sorted( array_keys( AB_MCP_Sync_Kinds::LOCKS ) ), $sorted( array_keys( self::locks() ) ), 'A test per lock.' );
		self::assertSame( $sorted( array_keys( AB_MCP_Sync_Kinds::LOCKS ) ), $sorted( array_keys( $reasons['locks'] ) ), 'A reason per lock.' );

		$listed = array();
		foreach ( array(
			'post_type'        => AB_MCP_Sync_Exclusions::POST_TYPES,
			'option'           => AB_MCP_Sync_Exclusions::OPTIONS,
			'option_prefix'    => AB_MCP_Sync_Exclusions::OPTION_PREFIXES,
			'option_suffix'    => AB_MCP_Sync_Exclusions::OPTION_SUFFIXES,
			'post_meta'        => array_merge( AB_MCP_Sync_Exclusions::POST_META_KEYS, ...array_values( AB_MCP_Sync_Exclusions::FORM_META_KEYS ) ),
			'post_meta_views'  => AB_MCP_Sync_Exclusions::VIEWS,
			'post_meta_prefix' => AB_MCP_Sync_Exclusions::POST_META_PREFIXES,
		) as $list => $names ) {
			foreach ( $names as $name ) {
				$listed[] = $list . ':' . $name;
			}
		}
		foreach ( AB_MCP_Sync_Exclusions::COLUMNS as $table => $columns ) {
			foreach ( $columns as $column ) {
				$listed[] = 'column:' . $table . '.' . $column;
			}
		}
		self::assertSame( $sorted( $listed ), $sorted( array_keys( self::exclusions() ) ), 'A test per excluded name.' );
		self::assertSame( $sorted( $listed ), $sorted( array_keys( $reasons['exclusions'] ) ), 'A reason per excluded name.' );

		// Every reason that is not the rule for the others points somewhere.
		foreach ( $reasons as $group => $entries ) {
			foreach ( $entries as $key => $entry ) {
				if ( '*' !== substr( $key, -1 ) && 'locks' !== $group ) {
					self::assertNotEmpty( array_merge( $entry['core'] ?? array(), $entry['plugin'] ?? array() ), "$group $key names where WordPress or this plugin shows it." );
				}
			}
		}
	}

	public function testTheCitationsOfThisPluginHold(): void {
		$count = 0;
		foreach ( self::reasons() as $group => $entries ) {
			foreach ( $entries as $key => $entry ) {
				foreach ( $entry['plugin'] ?? array() as list( $file, $line, $text ) ) {
					$lines = file( dirname( __DIR__ ) . '/' . $file );
					self::assertIsArray( $lines, $file );
					self::assertStringContainsString( $text, (string) ( $lines[ $line - 1 ] ?? '' ), "$group $key: $file:$line" );
					++$count;
				}
			}
		}
		self::assertGreaterThan( 15, $count, 'The scan finds them.' );
	}

	/* --------------------------------------------------------- registry */

	public function testAKindRegistersForExactlyWhatTheTableGivesIt(): void {
		foreach ( self::OWNS as $name => $owns ) {
			self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( $name, 5, array_reverse( $owns ) ) ), $name );
		}
		foreach ( array_keys( self::OWNS ) as $name ) {
			self::assertSame( $name, AB_MCP_Sync_Kinds::get( $name )->kind() );
		}
		self::assertNull( AB_MCP_Sync_Kinds::get( 'theme_mods' ) );
		self::assertSame( array_keys( self::OWNS ), array_map( static fn( $k ) => $k->kind(), AB_MCP_Sync_Kinds::all() ) );

		// Every entry without a stage that names a kind is one of these.
		$table = array();
		foreach ( AB_MCP_Sync_Kinds::OWNERSHIP as $key => $entry ) {
			if ( null !== $entry['kind'] && ! isset( $entry['stage'] ) && ! in_array( $entry['kind'], self::LATER, true ) ) {
				$table[ $entry['kind'] ][] = $key;
			}
		}
		foreach ( $table as $kind => $keys ) {
			sort( $keys );
			$owns = self::OWNS[ $kind ];
			sort( $owns );
			self::assertSame( $owns, $keys, $kind );
		}
		self::assertSame( array_keys( self::OWNS ), array_keys( array_intersect_key( self::OWNS, $table ) ) );
	}

	/**
	 * T7-F1-2 (Z8b branch 7, L1): the files of the site are a kind of their
	 * own. The kind code keeps exactly its two parts, so the engine code of
	 * a Pro of branch 6, which claims those two, still registers; the parts
	 * of must-use files, language files and files of the uploads belong to
	 * the kind file, never to code; the files of the font library are the
	 * kind font of branch 8 (SyncFontKindTest, T8-P1-8).
	 *
	 * Sonst: with a new Free a Pro of branch 6 no longer registers its code,
	 * and no plugin is swapped any more.
	 */
	public function testTheFilesOfTheSiteAreAKindOfTheirOwnAndCodeKeepsItsTwoParts(): void {
		$code  = array( 'part:plugin:files', 'part:theme:files' );
		$files = array( 'part:language:files', 'part:mu_plugin:files', 'part:upload:files' );
		self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'code', 2, $code ) ), 'The code of a Pro of branch 6.' );
		self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'file', 2, array_reverse( $files ) ) ) );
		self::assertSame( array( 'code', 'file' ), array_map( static fn( $k ) => $k->kind(), AB_MCP_Sync_Kinds::all() ) );
		foreach ( array( 'plugin' => 'code', 'theme' => 'code', 'mu_plugin' => 'file', 'language' => 'file', 'upload' => 'file' ) as $pair_kind => $kind ) {
			$answer = AB_MCP_Sync_Kinds::part( $pair_kind . ':files' );
			self::assertSame( array( 'z8', $kind, null ), array( $answer['status'], $answer['kind'], $answer['stage'] ), $pair_kind );
		}

		// Code that claims a file of the site as well is refused, with the
		// two parts it owns.
		AB_MCP_Sync_Kinds::reset();
		foreach ( $files as $part ) {
			$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'code', 2, array_merge( $code, array( $part ) ) ) );
			self::assertInstanceOf( WP_Error::class, $answer, $part );
			self::assertSame( 'ab_mcp_sync_kind_responsibility', $answer->get_error_code(), $part );
			self::assertSame( $code, $answer->get_error_data()['owned'], $part );
		}

		// The files of the font library: the kind font (Z8b branch 8), no part
		// of the kind file.
		$font = AB_MCP_Sync_Kinds::part( 'font:files' );
		self::assertSame( array( 'part:font:files', 'z8', 'font', null ), array( $font['key'], $font['status'], $font['kind'], $font['stage'] ) );
		$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'file', 2, array_merge( $files, array( 'part:font:files' ) ) ) );
		self::assertInstanceOf( WP_Error::class, $answer );
		self::assertSame( 'ab_mcp_sync_kind_responsibility', $answer->get_error_code() );
		self::assertSame( $files, $answer->get_error_data()['owned'] );
		self::assertSame( array(), AB_MCP_Sync_Kinds::all() );
	}

	public function testASecondKindOfTheSameNameIsRefused(): void {
		self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'term', 5, self::OWNS['term'] ) ) );
		$first  = AB_MCP_Sync_Kinds::get( 'term' );
		$second = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'term', 5, self::OWNS['term'] ) );
		self::assertInstanceOf( WP_Error::class, $second );
		self::assertSame( 'ab_mcp_sync_kind_duplicate', $second->get_error_code() );
		self::assertSame( $first, AB_MCP_Sync_Kinds::get( 'term' ), 'The first stays.' );
		self::assertCount( 1, AB_MCP_Sync_Kinds::all() );
	}

	public function testAKindThatClaimsMoreOrLessThanItsOwnIsRefused(): void {
		$cases = array(
			'less'      => array( 'menu', array( 'taxonomy:nav_menu', 'post_type:nav_menu_item' ) ),
			'more'      => array( 'term', array_merge( self::OWNS['term'], array( 'taxonomy:nav_menu' ) ) ),
			'another'   => array( 'post', array_merge( self::OWNS['post'], array( 'post_type:attachment' ) ) ),
			'unknown'   => array( 'option', array( 'option:*', 'option:blogname' ) ),
			'no owner'  => array( 'comments', array( 'post_type:post' ) ),
			'nothing'   => array( 'custom_css', array() ),
		);
		foreach ( $cases as $case => list( $name, $claims ) ) {
			$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( $name, 5, $claims ) );
			self::assertInstanceOf( WP_Error::class, $answer, $case );
			self::assertSame( 'ab_mcp_sync_kind_responsibility', $answer->get_error_code(), $case );
			self::assertNull( AB_MCP_Sync_Kinds::get( $name ), $case );
		}
	}

	public function testAKindForWhatZ8LocksIsRefusedWithItsStage(): void {
		foreach ( array(
			'theme_mods'   => array( array( 'theme_mod:*' ), 'theme_mod:*', 'Z8d' ),
			'roles'        => array( array( 'option:{prefix}user_roles' ), 'option:{prefix}user_roles', 'Z8d' ),
			'registration' => array( array( 'option:users_can_register', 'option:default_role' ), 'option:users_can_register', 'Z8d' ),
			'menu'         => array( array_merge( self::OWNS['menu'], array( 'option:nav_menu_options' ) ), 'option:nav_menu_options', 'Z8d' ),
		) as $name => list( $claims, $key, $stage ) ) {
			$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( $name, 5, $claims ) );
			self::assertInstanceOf( WP_Error::class, $answer, $name );
			self::assertSame( 'ab_mcp_sync_kind_locked', $answer->get_error_code(), $name );
			self::assertSame( $key, $answer->get_error_data()['key'], $name );
			self::assertSame( $stage, $answer->get_error_data()['stage'], $name );
		}
		// Claiming none of it: still nothing it may take over in Z8.
		$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'theme_mods', 5, array() ) );
		self::assertSame( 'ab_mcp_sync_kind_responsibility', $answer->get_error_code() );
		self::assertSame( array(), AB_MCP_Sync_Kinds::all() );
	}

	public function testAKindNeedsANameAndAPhaseItWritesIn(): void {
		foreach ( array( '', 'Term', 'term-x', '1term', str_repeat( 'a', 33 ) ) as $name ) {
			$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( $name, 5, array() ) );
			self::assertSame( 'ab_mcp_sync_kind_invalid', $answer->get_error_code(), $name );
		}
		foreach ( array( 1, 4, 6, 7, 8, 0, '5' ) as $phase ) {
			$answer = AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'term', $phase, self::OWNS['term'] ) );
			self::assertInstanceOf( WP_Error::class, $answer, var_export( $phase, true ) );
			self::assertSame( 'ab_mcp_sync_kind_phase', $answer->get_error_code(), var_export( $phase, true ) );
		}
		foreach ( array( 2, 3, 5 ) as $phase ) {
			AB_MCP_Sync_Kinds::reset();
			self::assertTrue( AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'term', $phase, self::OWNS['term'] ) ), (string) $phase );
		}
	}

	public function testAllListsTheKindsByPhaseThenInTheOrderTheyCame(): void {
		AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'post', 5, self::OWNS['post'] ) );
		AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'option', 3, self::OWNS['option'] ) );
		AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'menu', 5, self::OWNS['menu'] ) );
		AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'term', 2, self::OWNS['term'] ) );
		AB_MCP_Sync_Kinds::register( new FakeSyncKind( 'attachment', 5, self::OWNS['attachment'] ) );
		self::assertSame( array( 'term', 'option', 'post', 'menu', 'attachment' ), array_map( static fn( $k ) => $k->kind(), AB_MCP_Sync_Kinds::all() ) );
		AB_MCP_Sync_Kinds::reset();
		self::assertSame( array(), AB_MCP_Sync_Kinds::all() );
		self::assertNull( AB_MCP_Sync_Kinds::get( 'post' ) );
	}

	public function testAFormIsAnObjectOfItsOwnOnlyWhereThisSiteReadsItAsOne(): void {
		$of = static fn(): array => array( AB_MCP_Sync_Kinds::post_type( 'wpcf7_contact_form' )['key'], AB_MCP_Sync_Kinds::post_type( 'wpforms' )['key'], AB_MCP_Sync_Exclusions::post_meta( '_config_validation' ), AB_MCP_Sync_Exclusions::post_meta( 'wpforms_entries_count' ) );
		self::assertSame( array( 'post_type:wpcf7_contact_form', 'post_type:wpforms', true, true ), $of() );
		AB_MCP_IT_WPForms::$pro = true;
		self::assertSame( array( 'post_type:wpcf7_contact_form', 'post_type:*', true, false ), $of(), 'The paid version of WPForms.' );
		AB_MCP_IT_WPForms::$pro        = false;
		AB_MCP_Sync_Exclusions::$forms = false;
		try {
			self::assertSame( array( 'post_type:*', 'post_type:*', false, false ), $of(), 'For a live site of an older version.' );
		} finally {
			AB_MCP_Sync_Exclusions::$forms = true;
		}
	}

	public function testASettingOfAThemeIsNamedByTheOptionThatHoldsIt(): void {
		foreach (
			array(
				'eins/farbe'                   => array( 'theme_mods_eins', 'farbe' ),
				'eins'                         => array( 'theme_mods_eins', null ),
				'option:astra-settings/farbe'  => array( 'astra-settings', 'farbe' ),
				'option:astra-settings/a/b'    => array( 'astra-settings', 'a/b' ),
				'option:astra-color-palettes'  => array( 'astra-color-palettes', null ),
				'astra-settings/farbe'         => array( 'theme_mods_astra-settings', 'farbe' ),
			) as $ref => list( $row, $key )
		) {
			self::assertSame( $ref, AB_MCP_Sync_Kinds::theme_ref( $row, $key ) );
			self::assertSame( $row, AB_MCP_Sync_Kinds::theme_row_of( $ref ) );
		}
	}

	/** Prüft, each option of the table holds settings one by one, as theme_mods_<stylesheet> does; another option of the same theme stays one of a plugin. */
	public function testAnOptionOfAThemeHoldsSettingsAsItsThemeModsDo(): void {
		foreach ( AB_MCP_Sync_Kinds::THEME_ROWS as $name => $row ) {
			self::assertSame( AB_MCP_Sync_Kinds::option( 'theme_mods_eins' ), AB_MCP_Sync_Kinds::option( $name ), $name );
			self::assertMatchesRegularExpression( '/^[a-z]+\z/', $row['theme'] );
			self::assertIsBool( $row['whole'] );
		}
		self::assertSame( array( 'astra-color-palettes', 'kadence_global_palette' ), array_keys( array_filter( AB_MCP_Sync_Kinds::THEME_ROWS, static fn( array $row ): bool => $row['whole'] ) ) );
		foreach ( array( 'astra_partials_config_cache', 'generate_dynamic_css_output', 'astra-settings-2' ) as $name ) {
			self::assertSame( 'option:*', AB_MCP_Sync_Kinds::option( $name )['key'], $name );
		}
	}

	/** Prüft, what a theme or WordPress notes in the settings of a theme for itself is none a person set: by its name at any depth, a license in every spelling. */
	public function testWhatAThemeNotesForItselfIsNoSettingOfAPerson(): void {
		foreach ( array( 'theme-auto-version', 'is_theme_queue_running', 'initial_version', 'astra_font_url', 'sidebars_widgets', 'wp_classic_sidebars', 'license', 'zz_license_status', 'zzLicenseKey', 'licence_ok', 'envato_purchase_code' ) as $name ) {
			self::assertTrue( AB_MCP_Sync_Kinds::theme_never( $name ), $name );
		}
		foreach ( array( 'custom_logo', 'version', 'theme_auto_version', 'sidebar', 'zz_purchase', 0, '' ) as $name ) {
			self::assertFalse( AB_MCP_Sync_Kinds::theme_never( $name ), (string) $name );
		}
		$value = array( 'farbe' => 'rot', 'license_status' => 'a', 'tief' => array( array( 'initial_version' => '1', 'breite' => 3 ), 'initial_version' ) );
		self::assertSame( array( 'farbe' => 'rot', 'tief' => array( array( 'breite' => 3 ), 'initial_version' ) ), AB_MCP_Sync_Kinds::theme_kept( $value ), 'By the name, not by the value.' );
		self::assertSame( 'initial_version', AB_MCP_Sync_Kinds::theme_kept( 'initial_version' ) );
	}

	public function testTheRolesFollowThePrefixOfTheSite(): void {
		self::assertSame( 'locked', AB_MCP_Sync_Kinds::option( 'wp_2_user_roles', 'wp_2_' )['status'] );
		self::assertSame( 'option:*', AB_MCP_Sync_Kinds::option( 'wp_user_roles', 'wp_2_' )['key'], 'Another prefix: not the roles of this site.' );
		$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wpx_' );
		try {
			self::assertSame( 'option:{prefix}user_roles', AB_MCP_Sync_Kinds::option( 'wpx_user_roles' )['key'], 'Without a prefix, the one of $wpdb.' );
		} finally {
			unset( $GLOBALS['wpdb'] );
		}
		self::assertSame( 'option:*', AB_MCP_Sync_Kinds::option( 'widget_' )['key'], 'widget_ alone is no widget row.' );
		self::assertSame( 'option:*', AB_MCP_Sync_Kinds::option( 'theme_mods_' )['key'] );
	}
}
