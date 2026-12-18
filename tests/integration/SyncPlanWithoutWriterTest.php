<?php
/**
 * The rules of N-c of the seam without the registration of a kind (first
 * step T3, I6; D6 of the build sheet): what the core does where the writer
 * of a kind is not registered, here only (after the move, a kind this plugin
 * no longer has). One case for each function of N-c, on two WordPress sites
 * as tests/integration/SyncContentTest.php (B the staging site, A this
 * process); those whose run plans or writes a term are tested in Pro
 * (below):
 *
 * - (b) plan(): a new post and a new attachment under it (its weak parent),
 *   attachment not registered, all=true: the attachment is named as locked
 *   with «The kind attachment is not written by a run of this version.», not
 *   refused; the post is planned alone, without a parent step and without
 *   parent_later, and the reserve of the backup counts it alone (the bytes of
 *   the plan of the post alone).
 * - (e) I1, plan() with post alone, by its subtypes post and page (1a
 *   :775–:777): one entry of each other kind (term, attachment, menu,
 *   menu_item, widget_area, custom_css, option) and of each other type of
 *   post (wp_block, wp_template, wp_template_part, wp_global_styles,
 *   wp_navigation) beside a new post. Each is locked with «The kind … is
 *   not written by a run of this version.» (the types as post), the post
 *   alone is planned, plan() and the preview give no error.
 * - (h) T2-5, W2, plan(): the post and the image of (b), attachment
 *   registered by a writer that has the rules of the plan of the writer of
 *   this plugin but shared_paths(): the plan is made without an error and
 *   holds the image, not locked as attachment:shared_path, as with every
 *   writer of this plugin.
 * - T7-7 (Zweig 7, T5; r2-A12, Sol HOCH 7, P-T5-1), phase 7 of a run of
 *   posts with the registration as the plugin loads it, with the journals
 *   of some written steps filled
 *   as those of objects no writer here writes (a term under the id of a
 *   post, the additional CSS of the stylesheet tt5): phase 7 ends without an
 *   error, skips and names each of them with its kind, subtype and its
 *   reference as stored, and counts the skipped and the emptied apart, also
 *   over a call that ran out of time (the clock of the engine), with the
 *   object without a writer between two others or first.
 *
 * The cases whose run plans or writes a term with every writer, (a)
 * planned_parents(), (c) order() and (d) term_depths(), (f) boundary() and
 * (g) run_post(), C1, are tested in Pro, where the writer of term is. Here
 * a writer of term of this test that writes nothing
 * (SyncPlanWithoutWriterTestTermWriter) stands in its place in the table
 * of every writer.
 *
 * The registrations made as the engine loads are kept before each case and
 * put back after it (reflection), for the other tests of the process.
 *
 * R1 open (the seam, first step): where a case here asserts that a run
 * is closed or refused because a kind has no writer or the code has no
 * entrance, it describes the state of the first step, not what must hold
 * once the licence of the plugin that registered a kind ends. What
 * follows from R1 is open: once the licence is renewed and the kind is
 * registered again, a run left standing must go on or be taken back, and
 * its backups must not expire until then.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Attachment_Writer;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Push;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Schema;
use AB_MCP_Sync_Writers;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';

/**
 * A writer of attachments as another plugin may register it (case (h), T2-5):
 * the rules of the plan of the writer of this plugin, each handed to it, but
 * not shared_paths().
 */
final class AttachmentWriterWithoutSharedPaths {

	/** @return array|null As AB_MCP_Sync_Attachment_Writer::plan_lock(). */
	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		return AB_MCP_Sync_Attachment_Writer::plan_lock( $entry, $as_draft, $lock );
	}

	/** @return array As AB_MCP_Sync_Attachment_Writer::plan_item(). */
	public static function plan_item( array $item, array $line ) {
		return AB_MCP_Sync_Attachment_Writer::plan_item( $item, $line );
	}

	/** @return bool As AB_MCP_Sync_Attachment_Writer::made_in_posts(). */
	public static function made_in_posts( array $item ) {
		return AB_MCP_Sync_Attachment_Writer::made_in_posts( $item );
	}

	/** @return array As AB_MCP_Sync_Attachment_Writer::weak_parent(). */
	public static function weak_parent( array $item, $n, array $made_posts ) {
		return AB_MCP_Sync_Attachment_Writer::weak_parent( $item, $n, $made_posts );
	}
}

/**
 * A writer of term of this test in the place of the term writer, which is
 * in Pro: setUp() registers it for the kind term as the plugin that
 * registers the kind at the action ab_mcp_sync_writers. No case here asks
 * it: none plans or writes a term with it.
 */
final class SyncPlanWithoutWriterTestTermWriter {
}

final class SyncPlanWithoutWriterTest extends TestCase {

	/** The uploads of this class on site B (case (b)), under its WordPress folder. */
	private const UPLOADS = 'wp-content/uploads-ohne-schreiber';

	/** The date every object of these tests carries. */
	private const DATE = '2026-10-01 10:00:00';

	/** The kinds of the engine but post (I1). */
	private const OTHER_KINDS = array( 'term', 'attachment', 'menu', 'menu_item', 'widget_area', 'custom_css', 'option' );

	/** The types of post the engine writes but post and page (I1). */
	private const OTHER_TYPES = array( 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation' );

	/** @var array|null The table of the writers as the engine registered it. */
	private $kept = null;

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	protected function setUp(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( AB_MCP_Sync_Guard::OPTION );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		wp_set_current_user( self::admin() );
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
		$this->kept = ( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
		// Every writer, as with the plugin that registers the kind term at the
		// action ab_mcp_sync_writers (this plugin no longer does), with a
		// writer of term of this test in the place of the term writer, which
		// is in Pro: a case takes writers away itself (without(), only_post(),
		// loaded()).
		self::assertTrue( AB_MCP_Sync_Writers::register( 'term', AB_MCP_Sync_Writers::WHOLE, SyncPlanWithoutWriterTestTermWriter::class ) );
	}

	protected function tearDown(): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, $this->kept );
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( \AB_MCP_Change_Lock::OPTION );
	}

	public static function tearDownAfterClass(): void {
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
	}

	/* ------------------------------------------------------------ helpers */

	private static function admin(): int {
		return (int) AB_MCP_IT_Sites::site( 'a' )['admin']['user_id'];
	}

	/** The protected store of both sites and the uploads of this class on B removed. */
	private static function wipe(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/ab-mcp-store', $root );
		self::remove_tree( AB_MCP_IT_Sites::docroot( 'b' ) . '/' . self::UPLOADS, $root );
	}

	private static function remove_tree( string $path, string $root ): void {
		if ( 0 !== strpos( $path, $root . '/' ) ) {
			throw new RuntimeException( "Will not remove $path: it is not in AB_IT_ROOT." );
		}
		if ( is_link( $path ) || is_file( $path ) ) {
			unlink( $path );
			return;
		}
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $entry ) {
			self::remove_tree( $path . '/' . $entry, $root );
		}
		rmdir( $path );
	}

	/** Steps on site B. */
	private static function b( array $steps ): array {
		return AB_MCP_IT_Sync_Steps::run( 'b', $steps );
	}

	/** B the staging site of A, A the production site of B with B's key confirmed. */
	private static function pair(): void {
		$b = self::b(
			array(
				array( 'op' => 'write_access' ),
				array(
					'op'          => 'staging_save',
					'role'        => 'staging',
					'partner_url' => AB_MCP_IT_Sites::url( 'a' ),
					'source'      => 'form',
				),
				array(
					'op' => 'pairing_code',
					'as' => 'code',
				),
			)
		);
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
		$saved = AB_MCP_Staging::save( 'production', AB_MCP_IT_Sites::url( 'b' ), 'staging', self::admin(), 'form' );
		self::assertIsArray( $saved, is_wp_error( $saved ) ? $saved->get_error_message() : '' );
		$prepared = AB_MCP_Sync_Anchor::prepare_from_code( $b['code'], self::admin() );
		self::assertIsArray( $prepared, is_wp_error( $prepared ) ? $prepared->get_error_message() : '' );
		self::assertIsArray( AB_MCP_Sync_Anchor::confirm( $prepared['fingerprint'], self::admin() ) );
	}

	/** One step on B that makes an object: its id. */
	private static function on_b( array $step ): int {
		return (int) self::b( array( $step + array( 'as' => 'id' ) ) )['id'];
	}

	/** A post or page of B, published. */
	private static function post_b( string $type, string $name ): int {
		$args = array(
			'post_type'     => $type,
			'post_status'   => 'publish',
			'post_title'    => ucfirst( $name ),
			'post_name'     => $name,
			'post_content'  => 'Text.',
			'post_author'   => 1,
			'post_date'     => self::DATE,
			'post_date_gmt' => self::DATE,
		);
		return self::on_b( array( 'op' => 'insert_post', 'args' => $args ) );
	}

	/** B packs its inventory and A takes it over: the package ids. */
	private static function staged(): array {
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
		$ids    = array();
		$cursor = null;
		do {
			$step = array(
				'op'      => 'export',
				'purpose' => 'inventory',
				'as'      => 'package',
			);
			if ( null !== $cursor ) {
				$step['cursor'] = $cursor;
			}
			$package = self::b( array( $step ) )['package'];
			$cursor  = $package['cursor'];
			$ids[]   = self::import_package( $package, 'inventory', null );
		} while ( null !== $cursor && count( $ids ) < 50 );
		return $ids;
	}

	/** A package of B taken over here, chunk by chunk. */
	private static function import_package( array $package, string $purpose, ?string $report_hash ): string {
		$begin = array(
			'package_id' => $package['package_id'],
			'manifest'   => $package['manifest'],
			'purpose'    => $purpose,
		);
		if ( null !== $report_hash ) {
			$begin['report_hash'] = $report_hash;
		}
		$state = AB_MCP_Sync_Import::call( $begin );
		self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		$steps = array();
		foreach ( range( 0, $package['chunks'] - 1 ) as $i ) {
			$steps[] = array(
				'op'         => 'export_chunk',
				'package_id' => $package['package_id'],
				'chunk'      => $i,
				'as'         => 'c' . $i,
			);
		}
		$data = self::b( $steps );
		foreach ( range( 0, $package['chunks'] - 1 ) as $i ) {
			$state = AB_MCP_Sync_Import::call(
				array(
					'package_id' => $package['package_id'],
					'chunk'      => $i,
					'data'       => $data[ 'c' . $i ]['data'],
				)
			);
			self::assertIsArray( $state, is_wp_error( $state ) ? $state->get_error_message() : '' );
		}
		self::assertTrue( $state['complete'] );
		return (string) $package['package_id'];
	}

	/**
	 * A tool of the staging group through the gate of the plugin, in this process; Pro from the
	 * first call of wp_site_push or wp_site_revert on (AB_MCP_IT_Edition).
	 */
	private static function gated( string $name, array $a ) {
		\AB_MCP_IT_Edition::pro_for( $name );
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return AB_MCP_REST_Controller::run_tool( $name, $r->get( $name ), $a );
	}

	/** Every equal entry of a fresh proposal paired. */
	private static function paired( array $ids ): void {
		$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => $ids ) );
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'proposal_id' => $answer['proposal_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$args    = array(
			'action'      => 'confirm',
			'proposal_id' => $answer['proposal_id'],
			'categories'  => array( 'equal' ),
		);
		$preview = self::gated( 'wp_site_pairs', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$done = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
	}

	/** wp_site_diff in this process, worked out to its end and paged: every entry in all. */
	private static function report( array $ids ): array {
		$answer = AB_MCP_Sync_Report::call( array( 'packages' => $ids ) );
		for ( $calls = 1; is_array( $answer ) && false === $answer['done'] && $calls < 300; $calls++ ) {
			$answer = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertTrue( $answer['done'] );
		$all  = $answer['entries'];
		$page = $answer;
		for ( $pages = 0; null !== $page['cursor'] && $pages < 300; $pages++ ) {
			$page = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'], 'cursor' => $page['cursor'] ) );
			self::assertIsArray( $page );
			$all = array_merge( $all, $page['entries'] );
		}
		$answer['all'] = $all;
		return $answer;
	}

	/** The entry of an object of this kind and subtype by the name of its staging side (slug, or the file of an attachment). */
	private static function entry( array $report, string $kind, string $subtype, string $name ): array {
		foreach ( $report['all'] as $entry ) {
			$identity = $entry['staging']['identity'] ?? array();
			if ( $kind === $entry['kind'] && $subtype === $entry['subtype'] && in_array( $name, array( $identity['post_name'] ?? null, $identity['slug'] ?? null, $identity['file'] ?? null ), true ) ) {
				return $entry;
			}
		}
		self::fail( "No entry of the $kind $subtype $name in the report." );
	}

	/** The arguments of a plan of these entries of the report, with the package of their objects. */
	private static function args( array $report, array $entries ): array {
		$refs = array();
		foreach ( $entries as $entry ) {
			$refs[] = array(
				'kind' => $entry['kind'],
				'ref'  => (string) $entry['staging']['ref'],
			);
		}
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => $report['report_hash'],
					'refs'        => $refs,
					'as'          => 'package',
				),
			)
		)['package'];
		return array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array_map( static fn( $e ) => (int) $e['n'], $entries ),
			'packages'  => array( self::import_package( $package, 'objects', $report['report_hash'] ) ),
		);
	}

	/** The writers of this plugin registered again, all but the kind $kind (tearDown() puts the table back). */
	private static function without( string $kind ): void {
		AB_MCP_Sync_Writers::reset();
		foreach ( AB_MCP_Sync_Engine::WRITERS as $other => $class ) {
			if ( $kind !== $other ) {
				self::assertTrue( AB_MCP_Sync_Writers::register( $other, AB_MCP_Sync_Writers::WHOLE, $class ), $other );
			}
		}
		self::assertNull( AB_MCP_Sync_Engine::writer( $kind, '' ) );
	}

	/** Post alone registered, by its subtypes post and page, as U1 allows it (tearDown() puts the table back). */
	private static function only_post(): void {
		AB_MCP_Sync_Writers::reset();
		self::assertTrue( AB_MCP_Sync_Writers::register( 'post', array( 'post', 'page' ), AB_MCP_Sync_Engine::WRITERS['post'] ) );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'post', 'wp_block' ) );
	}

	/**
	 * The registration as the plugin loads it (the table kept before the
	 * case, without the writer of term of this test), each kind of $instead
	 * by the writers given there (tearDown() puts the table back).
	 *
	 * @param array<string,array<string,string>> $instead The writers of a kind by subtype, in place of those of the plugin.
	 */
	private function loaded( array $instead = array() ): void {
		( new ReflectionProperty( AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, array_replace( $this->kept, $instead ) );
	}

	/**
	 * One object of each other kind and type on B for a takeover, and a new
	 * post: the description, a text widget and the additional CSS equal on
	 * both sites and paired, then changed on B (a new additional CSS is
	 * locked in the report already); a category, an image, a menu with a
	 * link, a reusable block, a navigation, the template single, the part
	 * header and the global styles of the theme new on B (both sites run the
	 * same theme).
	 */
	private static function others_on_b(): void {
		$widget               = array(
			2              => array( 'title' => 'Hinweis', 'text' => 'Alt', 'filter' => false, 'visual' => false ),
			'_multiwidget' => 1,
		);
		$areas                = get_option( 'sidebars_widgets' );
		$areas['sidebar-1'][] = 'text-2';
		update_option( 'blogdescription', 'Things' );
		update_option( 'widget_text', $widget );
		update_option( 'sidebars_widgets', $areas );
		wp_update_custom_css_post( 'body { color: #111111; }' );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Things' ),
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => $widget ),
				array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => $areas ),
				array( 'op' => 'custom_css', 'css' => 'body { color: #111111; }' ),
			)
		);
		self::paired( self::staged() );
		$widget[2]['text'] = 'Neu';
		$menu              = self::on_b( array( 'op' => 'nav_menu', 'name' => 'Main' ) );
		$link              = array( 'menu-item-title' => 'Shop', 'menu-item-url' => 'https://example.test/shop/', 'menu-item-type' => 'custom', 'menu-item-status' => 'publish', 'menu-item-position' => 1 );
		$para              = array( 'content' => '<!-- wp:paragraph --><p>Neu</p><!-- /wp:paragraph -->' );
		self::b(
			array(
				array( 'op' => 'update_option', 'name' => 'blogdescription', 'value' => 'Other things' ),
				array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => $widget ),
				array( 'op' => 'custom_css', 'css' => 'body { color: #222222; }' ),
				array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ),
				array( 'op' => 'insert_term', 'name' => 'Topics', 'taxonomy' => 'category' ),
				array( 'op' => 'upload', 'name' => 'bild.jpg', 'mime' => 'image/jpeg', 'image' => array( 'w' => 8, 'h' => 8, 'rgb' => array( 10, 80, 160 ) ), 'args' => array( 'post_title' => 'Bild' ) ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => $link ),
				array( 'op' => 'global_styles_id' ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/templates/' . get_stylesheet() . '//single', 'body' => $para ),
				array( 'op' => 'rest', 'method' => 'POST', 'route' => '/wp/v2/template-parts/' . get_stylesheet() . '//header', 'body' => $para ),
			)
		);
		self::post_b( 'wp_block', 'hinweis' );
		self::post_b( 'wp_navigation', 'hauptmenu' );
		self::post_b( 'post', 'tips' );
	}

	/** The entries of the report of another kind or type that a takeover writes (take_over or create). */
	private static function others( array $report ): array {
		$other = static fn( array $e ): bool => in_array( $e['kind'], self::OTHER_KINDS, true ) || ( 'post' === $e['kind'] && in_array( $e['subtype'], self::OTHER_TYPES, true ) );
		// A menu item waits for its new menu since case 11 of the partial
		// takeover (the report knows no writer of menu here): chosen all the
		// same, and locked as a kind without a writer.
		return array_values( array_filter( $report['all'], static fn( $e ) => $other( $e ) && ( in_array( $e['action'], array( 'take_over', 'create' ), true ) || ( 'menu_item' === $e['kind'] && 'waits' === $e['action'] ) ) ) );
	}

	/** The why of the one wait of the entry of a kind, case 11: its new target has no writer here. */
	private static function waits_of( array $report, string $kind ): string {
		$entries = array_values( array_filter( $report['all'], static fn( $e ) => $kind === $e['kind'] && 'waits' === $e['action'] ) );
		self::assertCount( 1, $entries, $kind );
		self::assertCount( 1, $entries[0]['waits_for'], (string) json_encode( $entries[0] ) );
		self::assertStringContainsString( 'no writer of this site writes its kind', $entries[0]['waits_for'][0]['why'] );
		return $entries[0]['waits_for'][0]['why'];
	}

	/** The objects of a plan as kind:staging_ref, in the order of its steps. */
	private static function order_of( array $plan ): array {
		return array_map( static fn( $o ) => $o['kind'] . ':' . $o['staging_ref'], $plan['objects'] );
	}

	/* -------------------------------------------------------------- cases */

	public function testAnAttachmentWithoutAWriterIsNamedAsLockedAndThePostAboveItIsPlannedAlone(): void {
		// (b) plan(): the weak parent (N-c no. 3) and the objects of the
		// space of posts the run creates (no. 2) without the attachment.
		self::pair();
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ) ) );
		$post = self::post_b( 'post', 'tips' );
		self::on_b( array( 'op' => 'upload', 'name' => 'bild.jpg', 'mime' => 'image/jpeg', 'image' => array( 'w' => 8, 'h' => 8, 'rgb' => array( 10, 80, 160 ) ), 'args' => array( 'post_title' => 'Bild', 'post_parent' => $post ) ) );
		$report = self::report( self::staged() );
		$entry  = self::entry( $report, 'post', 'post', 'tips' );
		$bild   = self::entry( $report, 'attachment', 'attachment', '2026/10/bild.jpg' );
		$args   = self::args( $report, array( $entry ) );
		\AB_MCP_IT_Edition::pro();
		$alone  = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $alone, is_wp_error( $alone ) ? $alone->get_error_message() : '' );
		self::without( 'attachment' );
		$all = AB_MCP_Sync_Push::plan( array( 'all' => true ) + array_diff_key( $args, array( 'select' => true ) ) );
		self::assertIsArray( $all, is_wp_error( $all ) ? $all->get_error_message() : '' );
		self::assertSame( array(), $all['locked'] );
		// all=true names what a takeover does not write (here also two
		// options of the site); of the two entries of this case, the
		// attachment alone.
		$named = array_filter( $all['skipped'], static fn( $l ) => in_array( $l['n'], array( (int) $entry['n'], (int) $bild['n'] ), true ) );
		self::assertSame( array( array( (int) $bild['n'], 'attachment', 'The kind attachment is not written by a run of this version.', 'Z8d' ) ), array_values( array_map( static fn( $l ) => array( $l['n'], $l['kind'], $l['reason'], $l['stage'] ), $named ) ), 'Named, not refused.' );
		self::assertSame( array( 'post:' . $entry['staging']['ref'] ), self::order_of( $all ) );
		self::assertArrayNotHasKey( 'parent_later', $all['objects'][0] );
		// plan() removes refs from every object. A weak parent (no. 3) gives
		// refs or parent_later to the item of an attachment only, which
		// without its writer is no item (skipped above); the parent step and
		// the bytes of the reserve are checked below.
		self::assertArrayNotHasKey( 'refs', $all['objects'][0] );
		self::assertSame( array( 'check', 'write', 'post', 'verify' ), array_column( $all['steps'], 'op' ), 'No parent step.' );
		self::assertSame( $alone['bytes'], $all['bytes'], 'The reserve of the backup counts the post alone.' );
	}

	/**
	 * Prüft: (h, T2-5, W2) attachment registered whole by a writer with the
	 * rules of the plan of the writer of this plugin but shared_paths()
	 * (AttachmentWriterWithoutSharedPaths), the other kinds as the plugin
	 * loads them: the plan of a new post and a new image under it is made
	 * without an error, past the place that asks shared_paths() in plan();
	 * the image is in it, not locked as attachment:shared_path, and the plan
	 * has the objects and steps the writers of this plugin give it.
	 * Sonst: a writer without the rule would break every plan with media.
	 */
	public function testAnAttachmentWriterWithoutTheRuleSharedPathsLetsThePlanOfAnImageBeMade(): void {
		self::pair();
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'update_option', 'name' => 'upload_path', 'value' => self::UPLOADS ) ) );
		$post = self::post_b( 'post', 'tips' );
		self::on_b( array( 'op' => 'upload', 'name' => 'bild.jpg', 'mime' => 'image/jpeg', 'image' => array( 'w' => 8, 'h' => 8, 'rgb' => array( 10, 80, 160 ) ), 'args' => array( 'post_title' => 'Bild', 'post_parent' => $post ) ) );
		$report = self::report( self::staged() );
		$entry  = self::entry( $report, 'post', 'post', 'tips' );
		$bild   = self::entry( $report, 'attachment', 'attachment', '2026/10/bild.jpg' );
		$args   = self::args( $report, array( $entry, $bild ) );
		\AB_MCP_IT_Edition::pro();
		$with   = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $with, is_wp_error( $with ) ? $with->get_error_message() : '' );
		$this->loaded( array( 'attachment' => array( AB_MCP_Sync_Writers::WHOLE => AttachmentWriterWithoutSharedPaths::class ) ) );
		self::assertSame( array( AB_MCP_Sync_Writers::WHOLE => AttachmentWriterWithoutSharedPaths::class ), AB_MCP_Sync_Writers::all()['attachment'], 'The writer of this test answers for attachment.' );
		$plan = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertSame( array(), $plan['locked'], 'Nothing locked: the image not as attachment:shared_path.' );
		self::assertContains( 'attachment:' . $bild['staging']['ref'], self::order_of( $plan ), 'The image is in the plan.' );
		self::assertSame( array( array(), self::order_of( $with ), array_column( $with['steps'], 'op' ) ), array( $with['locked'], self::order_of( $plan ), array_column( $plan['steps'], 'op' ) ), 'The objects and steps the writers of this plugin give.' );
	}

	/**
	 * Prüft: (e) with post alone registered, by its subtypes post and page,
	 * plan() locks one entry of each other kind and of each other type of
	 * post with the sentence of verdict() and the stage Z8d (the menu item
	 * as well, which waits for its new menu, case 11 of the report: resolving
	 * its wait would not make it written), these twelve
	 * and no other entry (the message names each entry missing or too
	 * many); the post alone is planned, so no object of those kinds and
	 * types is in the plan, and none is written. plan() and the preview give
	 * no error.
	 * No run here: a run with post alone, by its subtypes, is (P3) in
	 * SyncWayBackWithoutWriterTest.
	 * Sonst: after the move a kind or type Free no longer has would stay
	 * writable in Free.
	 */
	public function testEveryOtherKindAndTypeIsLockedInThePlanWhereOnlyPostIsRegisteredByItsSubtypes(): void {
		self::pair();
		self::others_on_b();
		$report = self::report( self::staged() );
		$tips   = self::entry( $report, 'post', 'post', 'tips' );
		$args   = self::args( $report, array_merge( self::others( $report ), array( $tips ) ) );
		self::waits_of( $report, 'menu_item' );
		self::only_post();
		\AB_MCP_IT_Edition::pro();
		$plan = AB_MCP_Sync_Push::plan( $args );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$locked = array_map( static fn( $l ) => array( $l['kind'], $l['subtype'], $l['reason'], $l['stage'] ), $plan['locked'] );
		sort( $locked );
		$says     = static fn( string $kind ): array => array( "The kind $kind is not written by a run of this version.", 'Z8d' );
		$expected = array(
			array_merge( array( 'attachment', 'attachment' ), $says( 'attachment' ) ),
			array_merge( array( 'custom_css', '' ), $says( 'custom_css' ) ),
			array_merge( array( 'menu', 'nav_menu' ), $says( 'menu' ) ),
			array_merge( array( 'menu_item', '' ), $says( 'menu_item' ) ),
			array_merge( array( 'option', '' ), $says( 'option' ) ),
			array_merge( array( 'post', 'wp_block' ), $says( 'post' ) ),
			array_merge( array( 'post', 'wp_global_styles' ), $says( 'post' ) ),
			array_merge( array( 'post', 'wp_navigation' ), $says( 'post' ) ),
			array_merge( array( 'post', 'wp_template' ), $says( 'post' ) ),
			array_merge( array( 'post', 'wp_template_part' ), $says( 'post' ) ),
			array_merge( array( 'term', 'category' ), $says( 'term' ) ),
			array_merge( array( 'widget_area', '' ), $says( 'widget_area' ) ),
		);
		$rows     = static fn( array $list ): array => array_map( static fn( $row ) => (string) json_encode( $row ), $list );
		$missing  = implode( ' ', array_diff( $rows( $expected ), $rows( $locked ) ) );
		$surplus  = implode( ' ', array_diff( $rows( $locked ), $rows( $expected ) ) );
		self::assertSame( $expected, $locked, "Each other kind and type locked by the registration, and no other entry. Missing: $missing Too many: $surplus" );
		self::assertSame( array( 'post:' . $tips['staging']['ref'] ), self::order_of( $plan ), 'The post alone is planned.' );
		// T9.5-1 (BA9 9.5a, Ä22): only locked kinds chosen, nothing is written, and the way on names no kind this site does not write.
		$none = AB_MCP_Sync_Push::plan( self::args( $report, self::others( $report ) ) );
		self::assertSame( 'ab_mcp_sync_push_nothing', is_wp_error( $none ) ? $none->get_error_code() : 'planned' );
		self::assertStringEndsWith( 'Choose entries the report marks take_over or create of a kind this site writes; the preview names every other entry as locked, with its reason.', $none->get_error_message() );
	}

	/**
	 * The cases of T7-7: the written steps in their order (post: a post with
	 * the writer of this plugin; term: a term under the id of the first post;
	 * css: the additional CSS of the stylesheet tt5) and whether the clock
	 * ends the first call of phase 7 after its first object.
	 */
	public static function phase_seven(): array {
		return array(
			'a term with the id of a post and tt5, in one call' => array( array( 'post', 'term', 'css' ), false ),
			'tt5 between two posts, the first call ends after the first object' => array( array( 'post', 'css', 'post' ), true ),
			'tt5 first, the first call ends after it (P-T5-1)' => array( array( 'css', 'post', 'post' ), true ),
			'nothing skipped' => array( array( 'post', 'post' ), false ),
		);
	}

	/**
	 * T7-7 (Zweig 7, T5; r2-A12, Sol HOCH 7, P-T5-1). Prüft: a run of posts
	 * over wp_site_push with the registration as the plugin loads it, its
	 * steps check and write done;
	 * then the journals and results of some written steps filled as those of
	 * an object no writer here writes (a term of category under the id of
	 * the first post, the additional CSS of the stylesheet tt5, a reference
	 * that is a name). Phase 7 ends done without an error, in one call or,
	 * where the clock ends the first call after its first object, in two:
	 * the first call keeps the step planned, its message counts the objects
	 * emptied so far against those with a writer; the result names each
	 * skipped object with its kind, its subtype as the core reads it and its
	 * reference raw as stored (tt5, not 0; the term under the id of the
	 * post as a skipped term, not as that post), apart from the emptied ones
	 * (objects), and post_write() empties each of them once and no skipped
	 * one (its calls by id, through the purgers of the page cache; Codex
	 * R3, R3-2); each written object stands once in the result; its message
	 * counts the emptied ones only and, where one was skipped, holds the
	 * sentence on the skipped ones in the form of their number; without a
	 * skipped object, no such sentence.
	 * Sonst: phase 7 would end with an internal error where a writer is gone,
	 * lose the reference of an object named by a name (0 for tt5), take a
	 * term for the post with its id, forget a skipped object of a call that
	 * ran out of time, count skipped ones as emptied, say nothing of them,
	 * or book an object as emptied whose caches it never emptied.
	 */
	#[DataProvider( 'phase_seven' )]
	public function testPhaseSevenSkipsAndNamesAWrittenObjectWithoutAWriterAndCountsTheEmptiedApart( array $layout, bool $interrupted ): void {
		self::pair();
		self::paired( self::staged() );
		$names = array();
		foreach ( $layout as $i => $what ) {
			$names[ $i ] = 'phase-seven-' . $i;
			self::post_b( 'post', $names[ $i ] );
		}
		$this->loaded();
		$report  = self::report( self::staged() );
		$args    = self::args( $report, array_map( static fn( $name ) => self::entry( $report, 'post', 'post', $name ), $names ) );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		$run_id = (int) $run['run_id'];
		$next   = static fn() => self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
		foreach ( array_merge( array( 'check' ), array_fill( 0, count( $layout ), 'write' ) ) as $op ) {
			$answer = $next();
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			self::assertSame( array( $op, 'done' ), array( $answer['step']['op'], $answer['step']['state'] ), "The step $op, with the writer of post." );
		}
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		$writes = array_values( array_filter( $steps, static fn( $s ) => 'write' === $s['op'] ) );
		self::assertCount( count( $layout ), $writes );
		// The journals of the steps of the layout filled as those of an
		// object no writer here writes; the others stay posts.
		$first    = $writes[ array_search( 'post', $layout, true ) ]['result']['live_ref'];
		$emptied  = array();
		$skipped  = array();
		$with     = 0;
		foreach ( $layout as $i => $what ) {
			$step = $writes[ $i ];
			if ( 'post' === $what ) {
				$emptied[] = (string) $step['result']['live_ref'];
				++$with;
				continue;
			}
			$ref     = 'term' === $what ? $first : 'tt5';
			$journal = array(
				'object' => array(
					'kind'        => 'term' === $what ? 'term' : 'custom_css',
					'op'          => 'update',
					'staging_ref' => 'term' === $what ? '7' : 'tt5',
					'live_ref'    => (string) $ref,
					'identity'    => 'term' === $what ? array( 'taxonomy' => 'category', 'slug' => 'news' ) : array( 'stylesheet' => 'tt5' ),
				),
				'backup' => array( 'row' => array() ),
				'parts'  => array(),
			);
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, (int) $step['seq'], array( 'parts' => $journal, 'result' => array( 'live_ref' => $ref ) ), 'done' ) );
			// Kind, reference and subtype in the order of the stored result
			// (AB_MCP_Sync_Canon::encode() writes the keys of a step sorted).
			$skipped[] = array(
				'kind'    => $journal['object']['kind'],
				'ref'     => $ref,
				'subtype' => 'term' === $what ? 'category' : '',
			);
		}
		self::assertNull( AB_MCP_Sync_Engine::writer( 'term', 'category' ), 'No writer of term here.' );
		self::assertNull( AB_MCP_Sync_Engine::writer( 'custom_css', '' ), 'No writer of the additional CSS here.' );
		if ( $interrupted ) {
			// A limit of 30 s: the work of a call is 15 s; the clock goes on
			// 20 s with each reading in the first call, so it ends after its
			// first object; then it stands.
			$tick                         = true;
			$t                            = 1000.0;
			AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 30, 'after' => 30 );
			AB_MCP_Sync_Engine::$clock    = static function () use ( &$tick, &$t ): float {
				if ( $tick ) {
					$t += 20;
				}
				return $t;
			};
		}
		// The emptying itself (Codex R3, R3-2): a purger of the page cache
		// notes each call with its scope and the id it is given.
		$purged = array();
		$spy    = static function ( $all, $scope ) use ( &$purged ) {
			$all['ab_test_purger'] = static function ( ...$args ) use ( &$purged, $scope ): void {
				$purged[] = (string) $scope . ':' . implode( ',', array_map( 'intval', $args ) );
			};
			return $all;
		};
		add_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10, 2 );
		try {
			$post = $next();
			self::assertIsArray( $post, is_wp_error( $post ) ? $post->get_error_code() . ': ' . $post->get_error_message() : '' );
			if ( $interrupted ) {
				$tick = false;
				self::assertSame( array( 'post', 'planned' ), array( $post['step']['op'], $post['step']['state'] ), 'The first call of phase 7 ran out of time.' );
				self::assertSame( 1, $post['step']['result']['cursor'] ?? null, 'The cursor after the first object.' );
				$so_far = 'post' === $layout[0] ? 1 : 0;
				self::assertStringContainsString( "The caches of $so_far of $with written objects were emptied within the work of this call.", $post['next'], 'The objects emptied so far against those with a writer.' );
				$post = $next();
				self::assertIsArray( $post, is_wp_error( $post ) ? $post->get_error_code() . ': ' . $post->get_error_message() : '' );
			}
		} finally {
			AB_MCP_Sync_Engine::$clock    = null;
			AB_MCP_Sync_Resources::$time = null;
			remove_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10 );
		}
		self::assertSame( array( 'post', 'done' ), array( $post['step']['op'], $post['step']['state'] ), 'Phase 7 done, without an error.' );
		$result = $post['step']['result'];
		$zeig   = ' ' . json_encode( $result );
		self::assertSame( $emptied, array_map( 'strval', array_keys( $result['objects'] ?? array() ) ), 'The emptied objects, the posts with their writer, each once.' . $zeig );
		// The calls of post_write() by id: each emptied post once (the page
		// cache of the post), no skipped object (the term under the id of
		// the first post neither).
		$want = array();
		foreach ( $emptied as $id ) {
			$want[ 'post:' . $id ] = 1;
		}
		$calls = array_count_values( $purged );
		ksort( $want );
		ksort( $calls );
		self::assertSame( $want, $calls, 'Phase 7 calls post_write() of each emptied post once, of no skipped object: ' . json_encode( $purged ) );
		self::assertSame( $skipped, $result['skipped'] ?? null, 'The skipped objects with kind, subtype and the reference as stored.' . $zeig );
		self::assertSame( count( $layout ), count( $result['objects'] ) + count( $result['skipped'] ), 'Each written object once in the result.' . $zeig );
		self::assertArrayNotHasKey( 'cursor', $result );
		$message = (string) ( $result['message'] ?? '' );
		self::assertStringContainsString( sprintf( 1 === $with ? 'The caches of %d written object were emptied' : 'The caches of %d written objects were emptied', $with ), $message, 'The message counts the emptied ones.' );
		$n = count( $skipped );
		if ( 0 === $n ) {
			self::assertStringNotContainsString( 'Phase 7 skipped', $message, 'Without a skipped object, no sentence on skipped ones.' );
		} else {
			$sentence = 1 === $n
				? 'Phase 7 skipped 1 written object whose writer is not active on this site; its kind, subtype and reference are in the result. Check that the plugin that writes this kind is active before the next push.'
				: "Phase 7 skipped $n written objects whose writer is not active on this site; their kind, subtype and reference are in the result. Check that the plugin that writes these kinds is active before the next push.";
			self::assertStringContainsString( $sentence, $message, 'The sentence on the skipped ones, in the form of their number.' );
		}
	}

}
