<?php
/**
 * wp_site_push and wp_site_revert on two WordPress sites (Z8, decisions 15
 * to 20, 23, 32 and 33 of the plan; branch 8): site B is the staging site,
 * in processes of its own; site A, this process, is the production site
 * with B's key confirmed, takes B's packages over, pairs, reports, plans a
 * run, writes it step by step, checks it and takes it back.
 *
 * - End to end: report → plan (preview and token in the same call) → run
 *   → one step per call (the check, a changed page, a new page, the caches,
 *   the check of the run) → the pairs with new bases → wp_site_revert: the
 *   changed page back byte for byte, the new page into the trash of this
 *   site with its pair discarded (Thomas' word «a», 15.12.2026; before, a
 *   rest with its pair residual), the way back closed reverted; a second confirmed plan
 *   gives the same run_id; a second plan while a run is open is refused;
 *   another connection is refused; the backups of the run lie in the
 *   protected store; a qualified close marks forward_closed_at.
 * - The check before the first write: a page changed here since the plan
 *   closes the run as aborted, nothing written.
 * - Interruption (decision 18): a request that exits inside a boundary
 *   leaves the step begun; once the lock is gone the run is interrupted, no
 *   next and no new run; wp_site_revert leads the same run to reverting and
 *   leaves the part never read back with its value before (a hash equal to
 *   the target proves no ownership), puts the parts read back back.
 * - The one boundary (the decision of 07.11.2026, «A mit altem Wert»):
 *   where anything of an object deviates within its step (a hook changed a
 *   part, a call was refused or failed, a part read back other than
 *   written), nothing of it is put back, within the boundary or by the way
 *   back: every part not as the backup is left with its value before in the
 *   answer (never a credential), the step and the pair are unclear. An
 *   object without a deviation goes over and back whole (a post with a
 *   category and a tag, a page with a template).
 * - Byte for byte (decision 23): a meta changed from abc to ABC and a title
 *   given a trailing space after the run are left by the way back.
 * - The lock matrix (decision 19): a REST save of another user during a
 *   boundary gets the message of the boundary; update_metadata_by_mid() is
 *   refused; the owner passes.
 * - The target (decision 21): a published page of the top level while a
 *   menu adds pages by itself is locked, with as_draft written as draft,
 *   its pair with the override; the next report shows it equal and names
 *   the target.
 * - The time-dependent status (decision 17, 23): a scheduled staging post
 *   whose date passed is refused by the check; the way back of a backed-up
 *   future after its date is «check needed», nothing published.
 * - The retention (decision 20): the fourth qualified close pushes the
 *   first run's backups out; a way back that is not closed keeps the
 *   backups it needs; unqualified closes count for nothing.
 * - The ownership rule (Codex round 6 of branch 8, N1 to N4): ownership is
 *   a mark of its own in the journal, set where a call of the step's own
 *   changed the part, never taken from its state; a change by another hand
 *   before a refused call stays, a template a hook changed with the row is
 *   left on the way back as well, terms a hook changed as the row went back
 *   are not written over, a put back refused within the boundary keeps the
 *   ownership for the way back.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_IT_Sync_Steps;
use AB_MCP_Plugin;
use AB_MCP_Protected_Store;
use AB_MCP_REST_Controller;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Backup;
use AB_MCP_Sync_Engine;
use AB_MCP_Sync_Guard;
use AB_MCP_Sync_Import;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Report;
use AB_MCP_Sync_Resources;
use AB_MCP_Sync_Run;
use AB_MCP_Sync_Said;
use AB_MCP_Sync_Schema;
use AB_MCP_Tool_Registry;
use AB_MCP_Tools_Staging;
use AB_MCP_Transfer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WP_Error;

require_once AB_MCP_DIR . 'includes/sync/class-sync-import.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs-tool.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-report.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-push.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-revert.php';
require_once AB_MCP_DIR . 'includes/tools/class-tools-staging.php';
require_once AB_MCP_DIR . 'includes/class-transfer.php';
require_once __DIR__ . '/support/class-it-store-calls.php';

final class SyncRunTest extends TestCase {

	/** The date every page of these tests carries, on both sites. */
	private const DATE = '2026-10-01 10:00:00';

	/** The refusal of a booking without room on the disk, as book() words it. */
	private const SPACE = 'No space was booked for this run: it needs %1$d bytes, other runs have booked %2$d, and %3$d must stay free, but the disk of the protected store has %4$d bytes free. No booking was written. Free some space on that disk, for example by deleting files you no longer need, or wait until packages and reports this site keeps are removed. Once enough space is free, plan again with wp_site_push and action=plan. If the report or its packages expired or were removed while you waited, make a fresh report and take over the packages needed for its selection before planning.';

	/** The refusal of a package this account cannot read here (AB_MCP_Sync_Import::taken()). */
	private const TAKEN = 'This account can read no package %s taken over here over this connection. The reason can be that this account did not take it over here over this connection (a package belongs to the account and connection that began its takeover), that its takeover broke off at its beginning, that it was removed, or that it cannot be read here. Take it over: on the staging site, call wp_site_export with this package_id while that site still gives it, or make a new package there; then call wp_site_import_chunk here with the package_id, manifest and purpose that call gave, with the report_hash the package was made for where it was made for a report, and pass the chunks (fetch, or chunk and data from wp_site_export_chunk) until complete is true. A new package has a new id: a report, proposal or run that names the old id does not take the new one, so make that anew with the new id. If the missing package belongs to an environment series and staging can no longer return it by ID, export the environment again from its first package. Take over every package of that new series in order and use the complete new list in environment when rebuilding the proposal or report.';

	/** The refusal of a report this site cannot read (AB_MCP_Sync_Report::unknown()). */
	private const REPORT = 'This site has no report of that id that can be read here: no id was passed or it is not one, a newer report of the same connection took its place, it was removed, it was never made whole, or it cannot be read here. Use a newer report from this connection if it is still valid here and covers the inventory and environment you need (starting another report on this connection replaces it). Otherwise make a report: call wp_site_diff with the packages of an inventory of the staging site that this site has taken over and that is still good, and, if the report had an environment, the packages of an environment that is still good in environment; if the inventory or the environment has expired, make it anew there with wp_site_export (purpose=inventory, purpose=env) and take it over here with wp_site_import_chunk first. While wp_site_diff answers done false, call it again with the report_id. When it answers done true, review the entries. If there are entries you can and want to select, call wp_site_push with action=plan, that report_id, your selection from that report and the packages required for that selection. Packages of objects and media taken over for an earlier report fit only a report with the same report_hash.';

	/** The refusal of a report whose day is over (AB_MCP_Sync_Report::find()). */
	private const EXPIRED = 'This report expired: it holds as long as the packages it was made from (a day at most). On the staging site export the inventory anew (wp_site_export with purpose=inventory), and the environment with purpose=env if the report had one; take each package over here (wp_site_import_chunk); then call wp_site_diff with the new packages and, if there are any, the new packages of the environment in environment. While wp_site_diff answers done false, call it again with the new report_id. When wp_site_diff answers done true, review the entries. If there are entries you can and want to select, call wp_site_push with action=plan, that report_id, your selection from that report and the packages required for that selection.';

	/** @var string|null DOCUMENT_ROOT before the case. */
	private $docroot_before;

	/** @var \WP_Hook|null The callbacks on set_object_terms before the case, the plugin's own among them. */
	private $terms_hook_before;

	protected function setUp(): void {
		global $wp_filter;
		AB_MCP_IT_Sites::reset( 'a' );
		AB_MCP_IT_Sites::reset( 'b' );
		self::wipe();
		$this->terms_hook_before  = isset( $wp_filter['set_object_terms'] ) ? clone $wp_filter['set_object_terms'] : null;
		$this->docroot_before     = $_SERVER['DOCUMENT_ROOT'] ?? null;
		$_SERVER['DOCUMENT_ROOT'] = AB_MCP_IT_Sites::docroot( 'a' );
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Schema::forget();
		AB_MCP_Sync_Guard::disarm();
		delete_option( AB_MCP_Sync_Guard::OPTION );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		wp_set_current_user( self::admin() );
		self::assertIsArray( AB_MCP_Sync_Schema::install() );
	}

	protected function tearDown(): void {
		global $wp_filter;
		self::s4_restore();
		if ( null === $this->docroot_before ) {
			unset( $_SERVER['DOCUMENT_ROOT'] );
		} else {
			$_SERVER['DOCUMENT_ROOT'] = $this->docroot_before;
		}
		AB_MCP_Protected_Store::forget();
		AB_MCP_Sync_Guard::disarm();
		AB_MCP_Sync_Run::$clock       = null;
		AB_MCP_Sync_Engine::$clock    = null;
		AB_MCP_Sync_Engine::$probe    = null;
		AB_MCP_Sync_Resources::$probe = null;
		AB_MCP_Sync_Resources::$time  = null;
		AB_MCP_Sync_Report::$page     = null;
		delete_option( \AB_MCP_Change_Lock::OPTION );
		if ( file_exists( WP_CONTENT_DIR . '/debug.log' ) ) {
			unlink( WP_CONTENT_DIR . '/debug.log' );
		}
		remove_all_filters( 'wp_insert_post_data' );
		remove_all_filters( 'sanitize_post_meta_note' );
		remove_all_filters( 'auth_post_meta_note' );
		remove_all_filters( 'map_meta_cap' );
		// What the case hooked on set_object_terms goes; the plugin's own
		// callback (the restore points' on_set_terms) stays for the classes
		// after this one, as it stood before the case.
		if ( null === $this->terms_hook_before ) {
			unset( $wp_filter['set_object_terms'] );
		} else {
			$wp_filter['set_object_terms'] = $this->terms_hook_before;
		}
		delete_option( 'nav_menu_options' );
	}

	/**
	 * The probe of a published object answers as the live page would: 200
	 * and the title of the object in the body (decision 33; the real request
	 * is the live probe, GRENZEN-LAUF.md).
	 */
	private static function probe_ok(): void {
		AB_MCP_Sync_Engine::$probe = static function ( string $url ): array {
			$id = url_to_postid( $url );
			return array(
				'status' => 200,
				'body'   => '<html><head><title>' . esc_html( $id > 0 ? (string) get_post_field( 'post_title', $id, 'raw' ) : '' ) . '</title></head></html>',
			);
		};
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

	private static function wipe(): void {
		$root = (string) AB_MCP_IT_Sites::state()['root'];
		self::remove_tree( $root . '/ab-mcp-store', $root );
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

	/** A tool over MCP on A: its structured answer, or the text of its error. */
	private static function tool( string $name, array $arguments ) {
		$answer = AB_MCP_IT_Sites::mcp(
			'a',
			'tools/call',
			array(
				'name'      => $name,
				'arguments' => $arguments,
			)
		);
		self::assertSame( 200, $answer['status'], $answer['raw'] );
		$result = $answer['body']['result'];
		return $result['isError'] ? $result['content'][0]['text'] : $result['structuredContent'];
	}

	/** The arguments of a page, the same on both sites but for $over. */
	private static function page( string $name, string $content, array $over = array() ): array {
		return array_merge(
			array(
				'post_type'     => 'page',
				'post_status'   => 'publish',
				'post_title'    => ucfirst( $name ),
				'post_name'     => $name,
				'post_content'  => $content,
				'post_author'   => 1,
				'post_date'     => self::DATE,
				'post_date_gmt' => self::DATE,
			),
			$over
		);
	}

	/** Pages on A, in this process. */
	private static function pages_on_a( array $pages ): array {
		$ids = array();
		foreach ( $pages as $name => $content ) {
			$id = wp_insert_post( wp_slash( self::page( $name, $content ) ), true );
			self::assertIsInt( $id, is_wp_error( $id ) ? $id->get_error_message() : '' );
			$ids[ $name ] = (string) $id;
		}
		return $ids;
	}

	/** Pages on B. */
	private static function pages_on_b( array $pages ): array {
		$steps = array();
		foreach ( $pages as $name => $content ) {
			$steps[] = array(
				'op'   => 'insert_post',
				'args' => self::page( $name, $content ),
				'as'   => $name,
			);
		}
		return array_map( 'strval', self::b( $steps ) );
	}

	/** A page of B changed, as wp-admin saves it. */
	private static function change_on_b( string $id, string $name, string $content, array $over = array() ): void {
		self::b(
			array(
				array(
					'op'   => 'insert_post',
					'args' => self::page( $name, $content, array( 'ID' => (int) $id ) + $over ),
				),
			)
		);
	}

	/** B's packages of before removed (an account keeps three open exports at most). */
	private static function clear_b(): void {
		self::b( array( array( 'op' => 'store_cleanup', 'now' => time() + 2 * DAY_IN_SECONDS ) ) );
	}

	/** B packs its inventory and A takes it over: the package ids. */
	private static function staged(): array {
		self::clear_b();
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

	/** A package of B taken over here, chunk by chunk (relay in this process). */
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

	/** B packs the objects of a report and A takes them over: the package id. */
	private static function objects( string $report_hash, array $refs ): string {
		self::clear_b();
		return self::import_package( self::exported( $report_hash, $refs ), 'objects', $report_hash );
	}

	/** B packs the objects of a report, A takes nothing over: the package as B gives it. */
	private static function exported( string $report_hash, array $refs ): array {
		$package = self::b(
			array(
				array(
					'op'          => 'export',
					'purpose'     => 'objects',
					'report_hash' => $report_hash,
					'refs'        => $refs,
					'as'          => 'package',
				),
			)
		)['package'];
		self::assertSame( 'objects', $package['purpose'] );
		return $package;
	}

	/** The groups of the protected store of A that hold the package taken over under this id, removed. */
	private static function gone( string $id ): void {
		$groups = array_filter( AB_MCP_Protected_Store::groups( 'in' ), static fn( $g ) => AB_MCP_Sync_Import::LABEL . $id === $g['label'] );
		self::assertNotSame( array(), $groups, 'The package was taken over here.' );
		foreach ( $groups as $group ) {
			self::assertTrue( AB_MCP_Protected_Store::remove( 'in', $group['gid'] ) );
		}
	}

	/** The definition of a tool of the staging group. */
	private static function def( string $name ): array {
		$r = new AB_MCP_Tool_Registry();
		AB_MCP_Tools_Staging::register( $r );
		return $r->get( $name );
	}

	/**
	 * A tool through the gate of the plugin, in this process; Pro from the
	 * first call of wp_site_push or wp_site_revert on (AB_MCP_IT_Edition).
	 */
	private static function gated( string $name, array $a ) {
		\AB_MCP_IT_Edition::pro_for( $name );
		return AB_MCP_REST_Controller::run_tool( $name, self::def( $name ), $a );
	}

	/** Every entry of these categories of a fresh proposal paired. */
	private static function paired( array $ids, array $categories = array( 'equal' ) ): void {
		$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => $ids ) );
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'proposal_id' => $answer['proposal_id'] ) );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$args    = array(
			'action'      => 'confirm',
			'proposal_id' => $answer['proposal_id'],
			'categories'  => $categories,
		);
		$preview = self::gated( 'wp_site_pairs', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		$done = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
	}

	/** wp_site_diff in this process, worked out to its end and paged: every entry. */
	private static function report( array $ids ): array {
		$answer = AB_MCP_Sync_Report::call( array( 'packages' => $ids ) );
		$calls  = 1;
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'] ) );
			++$calls;
			self::assertLessThan( 300, $calls );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		$all   = $answer['entries'];
		$page  = $answer;
		$pages = 0;
		while ( null !== $page['cursor'] ) {
			$page = AB_MCP_Sync_Report::call( array( 'report_id' => $answer['report_id'], 'cursor' => $page['cursor'] ) );
			self::assertIsArray( $page );
			$all = array_merge( $all, $page['entries'] );
			++$pages;
			self::assertLessThan( 300, $pages );
		}
		$answer['all'] = $all;
		return $answer;
	}

	/** The entry of a post by its slug, on either side. */
	private static function post_entry( array $entries, string $name ): array {
		foreach ( $entries as $entry ) {
			foreach ( array( 'staging', 'live' ) as $side ) {
				if ( 'post' === $entry['kind'] && isset( $entry[ $side ]['identity']['post_name'] ) && $name === $entry[ $side ]['identity']['post_name'] ) {
					return $entry;
				}
			}
		}
		self::fail( "No entry for $name." );
	}

	/** The staging refs of entries, as the export of objects takes them. */
	private static function refs_of( array $entries ): array {
		$refs = array();
		foreach ( $entries as $entry ) {
			if ( isset( $entry['staging']['ref'] ) ) {
				$refs[] = array(
					'kind' => $entry['kind'],
					'ref'  => (string) $entry['staging']['ref'],
				);
			}
		}
		return $refs;
	}

	/** The report, the objects package and the arguments of a plan for these entries. */
	private static function planned( array $names, array $extra = array() ): array {
		$ids    = self::staged();
		$report = self::report( $ids );
		$select = array();
		$chosen = array();
		foreach ( $names as $name ) {
			$entry    = self::post_entry( $report['all'], $name );
			$select[] = (int) $entry['n'];
			$chosen[] = $entry;
		}
		$package = self::objects( $report['report_hash'], self::refs_of( $chosen ) );
		return array(
			'report' => $report,
			'args'   => array(
				'action'    => 'plan',
				'report_id' => $report['report_id'],
				'select'    => $select,
				'packages'  => array( $package ),
			) + $extra,
		);
	}

	/** A plan confirmed in this process: the run. */
	private static function begun( array $args ): array {
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['confirm_required'] );
		self::assertArrayHasKey( 'steps', $preview['preview'] );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertSame( 'open', $run['state'] );
		return $run;
	}

	/** wp_site_push action=next, in this process. */
	private static function next( int $run_id ) {
		return self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) );
	}

	/** Steps until the run is closed, at most $max. */
	private static function finish( int $run_id, int $max = 12 ): array {
		$answer = null;
		for ( $i = 0; $i < $max; $i++ ) {
			$answer = self::next( $run_id );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return $answer;
			}
		}
		self::fail( 'The run did not close within ' . $max . ' steps: ' . json_encode( $answer ) );
	}

	/** The way back of a run planned and confirmed in this process. */
	private static function revert( ?int $run_id, array $extra = array() ): array {
		$args    = array( 'action' => 'plan' ) + ( null === $run_id ? array() : array( 'run_id' => $run_id ) ) + $extra;
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['confirm_required'] );
		$begun = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		return $begun;
	}

	/** wp_site_revert action=next until closed. */
	private static function revert_all( int $run_id, int $max = 12 ): array {
		$answer = null;
		for ( $i = 0; $i < $max; $i++ ) {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			if ( in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				return $answer;
			}
		}
		self::fail( 'The way back did not close within ' . $max . ' steps.' );
	}

	/**
	 * The row of a post of A, read past every cache, without the columns
	 * WordPress writes by itself on every save (post_modified, which the
	 * takeover never compares either, AB_MCP_Sync_Exclusions).
	 */
	private static function row_a( int $id ): array {
		$rows = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $id ) );
		self::assertCount( 1, $rows, "Post $id of A." );
		unset( $rows[0]['post_modified'], $rows[0]['post_modified_gmt'] );
		return $rows[0];
	}

	/** A meta value of a post of A, read past every cache. */
	private static function meta_a( int $id, string $key ): array {
		return array_column( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $id, 'meta_key' => $key ) ), 'meta_value' );
	}

	private static function refused( $result, string $code ): string {
		self::assertInstanceOf( WP_Error::class, $result, is_array( $result ) ? (string) json_encode( $result ) : ( is_scalar( $result ) ? (string) $result : gettype( $result ) ) );
		self::assertSame( $code, $result->get_error_code(), $result->get_error_message() );
		return $result->get_error_message();
	}

	/** The step of the way back (op revert) a shown run names: the step that ran, or the first one of its steps. */
	private static function revert_step( array $shown ): array {
		if ( isset( $shown['step']['op'] ) && 'revert' === $shown['step']['op'] ) {
			return $shown['step'];
		}
		foreach ( isset( $shown['steps'] ) && is_array( $shown['steps'] ) ? $shown['steps'] : array() as $step ) {
			if ( 'revert' === $step['op'] ) {
				return $step;
			}
		}
		self::fail( 'No step of the way back.' );
	}

	/** The step of a status (its steps) or of the answer of a step (the step that ran) by its seq. */
	private static function step( array $shown, int $seq ): array {
		foreach ( isset( $shown['steps'] ) && is_array( $shown['steps'] ) ? $shown['steps'] : array() as $step ) {
			if ( (int) $step['seq'] === $seq ) {
				return $step;
			}
		}
		if ( isset( $shown['step']['seq'] ) && (int) $shown['step']['seq'] === $seq ) {
			return $shown['step'];
		}
		self::fail( "No step $seq." );
	}

	/* ------------------------------------------------------- end to end */

	public function testARunWritesAChangedPageAndANewPageAndTheWayBackLeavesTheNewOneAsARest(): void {
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		// A plain meta key on both sides, so the row and the meta go together.
		add_post_meta( (int) $a['contact'], 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'staging-new', 'Only on staging.' ) ) ) );
		$planned = self::planned( array( 'contact', 'staging-new' ) );
		$before  = self::row_a( (int) $a['contact'] );

		// The preview names the steps; the confirmed call makes the run.
		$preview = self::gated( 'wp_site_push', $planned['args'] );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( array( 'check', 'write', 'write', 'post', 'verify' ), array_column( $preview['preview']['steps'], 'op' ) );
		self::assertSame( 2, $preview['preview']['objects'] );
		self::assertStringStartsWith( 'not compared', $preview['preview']['environment'], 'The report was made without the environment: said, not held back.' );
		self::assertSame( array(), $preview['preview']['locked'] );
		// A site without a run hooks nothing for the lock (N3); making the run
		// marks it, before its first step.
		update_option( AB_MCP_Sync_Guard::MARK, '0', true );
		$run = self::gated( 'wp_site_push', $planned['args'] + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::assertTrue( $run['created_now'] );
		$run_id = (int) $run['run_id'];
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'Making the run writes nothing.' );
		self::assertSame( '1', get_option( AB_MCP_Sync_Guard::MARK ), 'The site has a run: its requests hook the filters of the lock from here on.' );

		// The same confirmed call again: the same run (decision 15).
		$again = self::gated( 'wp_site_push', $planned['args'] + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_message() : '' );
		self::assertSame( $run_id, (int) $again['run_id'] );
		self::assertFalse( $again['created_now'] );
		// A second plan while the run is open is refused with the way.
		$other = self::gated( 'wp_site_push', array_merge( $planned['args'], array( 'select' => array( $planned['args']['select'][0] ) ) ) );
		self::assertStringContainsString( 'at most one run per site', self::refused( $other, 'ab_mcp_sync_run_open' ) );
		// Another connection (the token of MCP) is refused.
		$foreign = self::tool( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertIsString( $foreign );
		self::assertStringContainsString( 'another account or connection', $foreign );

		// Step 1: the check.
		$check = self::next( $run_id );
		self::assertIsArray( $check, is_wp_error( $check ) ? $check->get_error_message() : '' );
		self::assertSame( array( 1, 'check', 'done' ), array( $check['step']['seq'], $check['step']['op'], $check['step']['state'] ) );
		self::assertSame( 2, $check['step']['result']['checked'] );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'The check writes nothing.' );
		// action=step cannot run the caches (phase 7) before the write steps
		// (decision 16; B2): the phases go in order.
		self::assertStringContainsString( 'phase 7', self::refused( self::gated( 'wp_site_push', array( 'action' => 'step', 'seq' => 4, 'run_id' => $run_id ) ), 'ab_mcp_sync_step_waits' ) );
		self::assertSame( 'planned', self::step( self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) ), 4 )['state'] );
		// Step 2: the changed page.
		$write = self::next( $run_id );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( array( 2, 'write', 'done' ), array( $write['step']['seq'], $write['step']['op'], $write['step']['state'] ) );
		self::assertSame( (string) $a['contact'], $write['step']['result']['live_ref'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		// The field rule of decision 28 (branch 9): a key equal on both sides
		// (note) is no part of the step and stays untouched.
		self::assertSame( array( 'row' ), array_column( $write['step']['parts']['parts'], 'part' ) );
		self::assertSame( array( 'read' ), array_column( $write['step']['parts']['parts'], 'state' ) );
		self::assertMatchesRegularExpression( '/^step-0002$/', $write['step']['parts']['backup']['name'] );
		// Step 3: the new page.
		$create = self::next( $run_id );
		self::assertIsArray( $create );
		self::assertSame( array( 3, 'write', 'done' ), array( $create['step']['seq'], $create['step']['op'], $create['step']['state'] ) );
		self::assertTrue( $create['step']['result']['created'] );
		$new_id = (int) $create['step']['result']['live_ref'];
		self::assertSame( 'staging-new', self::row_a( $new_id )['post_name'] );
		self::assertSame( 'publish', self::row_a( $new_id )['post_status'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $new_id );
		self::assertIsArray( $pair );
		self::assertSame( array( 'active', 'push', $run_id ), array( $pair['state'], $pair['base_origin'], $pair['last_run'] ) );
		// Steps 4 and 5: the caches and the check, which closes the run.
		self::probe_ok();
		$post = self::next( $run_id );
		self::assertSame( array( 4, 'post', 'done' ), array( $post['step']['seq'], $post['step']['op'], $post['step']['state'] ) );
		$verify = self::next( $run_id );
		self::assertIsArray( $verify, is_wp_error( $verify ) ? $verify->get_error_message() : '' );
		self::assertSame( array( 5, 'verify', 'done' ), array( $verify['step']['seq'], $verify['step']['op'], $verify['step']['state'] ) );
		self::assertSame( array(), $verify['step']['result']['findings'], json_encode( $verify['step']['result'] ) );
		self::assertSame( 'closed_done', $verify['state'] );
		$stored = AB_MCP_Sync_Run::get( $run_id );
		self::assertGreaterThan( 0, $stored['forward_closed_at'], 'A qualified close (decision 20).' );
		self::assertNull( $stored['open_one'] );
		self::assertGreaterThanOrEqual( 6, $stored['calls'] );
		// The pair of the changed page moved on: the next report shows both equal.
		$report = self::report( self::staged() );
		self::assertSame( 'equal', self::post_entry( $report['all'], 'contact' )['result'] );
		self::assertSame( 'equal', self::post_entry( $report['all'], 'staging-new' )['result'] );
		// The backups lie in the protected store, bound to the run.
		$groups = array_values( array_filter( AB_MCP_Protected_Store::groups( 'backups' ), static fn( $g ) => (int) $g['run_id'] === $run_id ) );
		self::assertCount( 1, $groups );
		self::assertSame( array( 'step-0002', 'step-0003' ), array_keys( AB_MCP_Protected_Store::files( 'backups', $groups[0]['gid'] ) ) );

		// The way back: the changed page back byte for byte, the new page
		// into the trash of this site (Thomas' word «a», 15.12.2026: the way
		// back of every run, T2-P4b; before, a rest with its pair residual).
		$begun = self::revert( $run_id );
		self::assertFalse( $begun['same_run'] );
		self::assertSame( 'revert', $begun['type'] );
		$back = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], 'No rest remains: ' . json_encode( $back ) );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'The row is byte for byte what it was.' );
		self::assertSame( array( 'abc' ), self::meta_a( (int) $a['contact'], 'note' ) );
		self::assertSame( 'trash', self::row_a( $new_id )['post_status'], 'The new page is in the trash.' );
		self::assertSame( array(), $back['rests'] );
		self::assertNull( AB_MCP_Sync_Pairs::get( (int) $pair['id'] ), 'Its pair is discarded.' );
		$contact = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'active', $contact['state'] );
		self::assertSame( 'proposal', $contact['base_origin'], 'The pair went back to its snapshot before the step.' );
		// A run of the way back is no qualified close.
		self::assertSame( 0, AB_MCP_Sync_Run::get( (int) $begun['run_id'] )['forward_closed_at'] );
		// The next report: the new page is only on staging again.
		$report = self::report( self::staged() );
		self::assertSame( 'only_staging', self::post_entry( $report['all'], 'staging-new' )['result'] );
		self::assertSame( 'changed_on_staging', self::post_entry( $report['all'], 'contact' )['result'] );
	}

	public function testAReportIsPlannedInPartsOneRunAfterTheOther(): void {
		// More objects than one run takes go in parts (AB_MCP_Sync_Push::
		// MAX_OBJECTS; N4): a selection of this report, the run to its close,
		// then the next entries of the same report and the same package of
		// objects, as the refusal of a selection that is too large says.
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'about', 'contact' ) );
		self::probe_ok();
		list( $about, $contact ) = $planned['args']['select'];
		$first = self::begun( array_merge( $planned['args'], array( 'select' => array( $about ) ) ) );
		self::assertSame( 'closed_done', self::finish( (int) $first['run_id'] )['state'] );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'], 'The rest of the report is not written.' );
		// The next part: the same report_id and packages, the other entry.
		$second = self::begun( array_merge( $planned['args'], array( 'select' => array( $contact ) ) ) );
		self::assertNotSame( (int) $first['run_id'], (int) $second['run_id'] );
		self::assertSame( 'closed_done', self::finish( (int) $second['run_id'] )['state'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		// The next report shows both equal: nothing of the parts is left.
		$report = self::report( self::staged() );
		self::assertSame( 'equal', self::post_entry( $report['all'], 'about' )['result'] );
		self::assertSame( 'equal', self::post_entry( $report['all'], 'contact' )['result'] );
	}

	public function testTheCheckBeforeTheFirstWriteAbortsOnADeviationAndWritesNothing(): void {
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		// This site changes the page after the plan.
		wp_update_post( wp_slash( self::page( 'contact', 'Changed here after the plan.', array( 'ID' => (int) $a['contact'] ) ) ) );
		$before = self::row_a( (int) $a['contact'] );
		$check  = self::next( (int) $run['run_id'] );
		self::assertIsArray( $check, is_wp_error( $check ) ? $check->get_error_message() : '' );
		self::assertSame( 'failed', $check['step']['state'] );
		self::assertSame( 'closed_aborted', $check['state'] );
		self::assertStringContainsString( 'changed since the plan', $check['step']['result']['findings'][0]['message'] );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'Nothing written.' );
		self::assertSame( 0, AB_MCP_Sync_Run::get( (int) $run['run_id'] )['forward_closed_at'], 'No qualified close.' );
		self::assertStringContainsString( 'closed', self::refused( self::next( (int) $run['run_id'] ), 'ab_mcp_sync_run_state' ) );
		// No run holds a new plan back now; this report no longer holds for
		// the page, which changed since it was compared (GitHub Codex round
		// 1 on free#137): a new report, then a new plan.
		self::assertNull( AB_MCP_Sync_Run::open_run() );
		self::assertStringContainsString( 'new report', self::refused( self::gated( 'wp_site_push', $planned['args'] + array( 'confirm_token' => 'x' ) ), 'ab_mcp_sync_push_changed' ) );
	}

	/**
	 * Prüft: A6 over wp_site_push action=next: a run planned and confirmed,
	 * the means of the site carry it, and when its check books, the disk of
	 * the protected store has no room for the booking (its free space
	 * through the seam of the store). The step fails, and next and the
	 * result of the step carry the message with the numbers and the way.
	 * After the failed check returns, the run is closed_aborted and no
	 * booking for it remains. With space available, planning the same
	 * report creates another run whose check reaches done.
	 * Sonst: a person would read only that nothing was written, and would
	 * call the run again, which is closed, instead of planning anew.
	 */
	public function testARunWhoseBookingFindsNoRoomIsAbortedAndSaysToPlanAgain(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned     = self::planned( array( 'contact' ) );
		$run_id      = (int) self::begun( $planned['args'] )['run_id'];
		$needed      = AB_MCP_Sync_Resources::check( (int) AB_MCP_Sync_Run::get( $run_id )['plan']['bytes'] )['booked'];
		$calls       = new \AB_MCP_IT_Store_Calls();
		$calls->free = array( true, \AB_MCP_Store_Budget::RESERVE );
		\AB_MCP_Test_Seam::install( AB_MCP_Protected_Store::class, 'naht_protected_store', $calls );
		try {
			$answer = self::next( $run_id );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertSame( 'failed', $answer['step']['state'] );
		self::assertSame( 'closed_aborted', $answer['state'] );
		$said = sprintf( self::SPACE, $needed, 0, \AB_MCP_Store_Budget::RESERVE, \AB_MCP_Store_Budget::RESERVE );
		self::assertSame( $said, $answer['next'] );
		self::assertSame( $said, $answer['step']['result']['message'] );
		self::assertSame( array(), \AB_MCP_Store_Budget::bookings(), 'No booking remains.' );
		// The way: wp_site_push with action=plan, with room on the disk again.
		$again = (int) self::begun( $planned['args'] )['run_id'];
		self::assertNotSame( $run_id, $again );
		self::assertSame( 'done', self::next( $again )['step']['state'], 'The check of the new run reaches done.' );
	}

	/**
	 * Prüft: A6 over wp_site_push action=next, then action=plan after the
	 * wait: a run whose check finds no room for its booking on the disk of
	 * the protected store (its free space through the seam of the store)
	 * fails its step, is closed_aborted, and next carries the message with
	 * the numbers and the way. Once the report has expired (its clock at
	 * its expiry), planning the same report is refused with
	 * ab_mcp_sync_report_expired; a fresh report, with the package of
	 * objects for its selection taken over, plans another run whose check
	 * reaches done.
	 * Sonst: a person who waited for space would plan the same report
	 * again, as the text said before, and be refused where it expired
	 * meanwhile, without the text naming a fresh report and its packages.
	 */
	public function testARunWhoseBookingFindsNoRoomSaysToMakeAFreshReportWhereTheReportExpiredWhileWaiting(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned     = self::planned( array( 'contact' ) );
		$run_id      = (int) self::begun( $planned['args'] )['run_id'];
		$needed      = AB_MCP_Sync_Resources::check( (int) AB_MCP_Sync_Run::get( $run_id )['plan']['bytes'] )['booked'];
		$calls       = new \AB_MCP_IT_Store_Calls();
		$calls->free = array( true, \AB_MCP_Store_Budget::RESERVE );
		\AB_MCP_Test_Seam::install( AB_MCP_Protected_Store::class, 'naht_protected_store', $calls );
		try {
			$answer = self::next( $run_id );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertSame( array( 'failed', 'closed_aborted' ), array( $answer['step']['state'], $answer['state'] ) );
		self::assertSame( sprintf( self::SPACE, $needed, 0, \AB_MCP_Store_Budget::RESERVE, \AB_MCP_Store_Budget::RESERVE ), $answer['next'] );
		// Waited until the report expired: planning the same report is refused for that.
		AB_MCP_Sync_Report::$clock = static fn(): int => (int) $planned['report']['expires'];
		try {
			self::refused( self::gated( 'wp_site_push', $planned['args'] ), 'ab_mcp_sync_report_expired' );
		} finally {
			AB_MCP_Sync_Report::$clock = null;
		}
		// The way of the text: a fresh report, the package of objects for its selection taken over.
		$fresh = self::planned( array( 'contact' ) );
		self::assertNotSame( $planned['report']['report_id'], $fresh['report']['report_id'] );
		$again = (int) self::begun( $fresh['args'] )['run_id'];
		self::assertNotSame( $run_id, $again );
		self::assertSame( 'done', self::next( $again )['step']['state'] );
	}

	/**
	 * Prüft: T2b-4 over wp_site_diff, then wp_site_push action=plan: a
	 * report whose day is over is refused with the text that names the
	 * whole way. The inventory taken over anew, wp_site_diff with the new
	 * packages answers done false where it reads in parts, and that
	 * report_id plans nothing yet (ab_mcp_sync_report_not_done); called
	 * again with it until done true, the entry chosen from that report with
	 * the package of objects for that selection plans a run.
	 * Sonst: a person would plan with the new report_id after the first
	 * wp_site_diff, as the text said before, and be refused while the
	 * report is not worked out.
	 */
	public function testAnExpiredReportSaysToGoOnUntilDoneAndToPlanWithTheSelectionAndItsPackages(): void {
		self::pair();
		self::pages_on_b( array( 'contact' => 'Write to us on staging.' ) );
		$old                       = self::report( self::staged() );
		AB_MCP_Sync_Report::$clock = static fn(): int => (int) $old['expires'];
		try {
			self::assertSame( self::EXPIRED, self::refused( self::gated( 'wp_site_diff', array( 'report_id' => $old['report_id'] ) ), 'ab_mcp_sync_report_expired' ) );
		} finally {
			AB_MCP_Sync_Report::$clock = null;
		}
		// The way of the text: the inventory anew, then wp_site_diff again while it answers done false.
		\AB_MCP_Sync_Proposal::$limit = 1;
		$answer                       = self::gated( 'wp_site_diff', array( 'packages' => self::staged() ) );
		\AB_MCP_Sync_Proposal::$limit = null;
		self::assertFalse( $answer['done'], 'One object a call: not done at its beginning.' );
		self::refused( self::gated( 'wp_site_push', array( 'action' => 'plan', 'report_id' => $answer['report_id'] ) ), 'ab_mcp_sync_report_not_done' );
		while ( is_array( $answer ) && false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_diff', array( 'report_id' => $answer['report_id'] ) );
		}
		$entry = self::post_entry( $answer['entries'], 'contact' );
		$args  = array( 'action' => 'plan', 'report_id' => $answer['report_id'], 'select' => array( (int) $entry['n'] ), 'packages' => array( self::objects( $answer['report_hash'], self::refs_of( array( $entry ) ) ) ) );
		self::assertSame( 'open', self::begun( $args )['state'] );
	}

	/**
	 * Prüft: A8 over wp_site_push action=plan for the packages of the
	 * selection: a package of objects the staging site made for the report,
	 * which this site never took over, is refused with the text that names
	 * the reasons and the whole way (report_hash, the chunks); taken over
	 * that way, the same plan is begun.
	 * Sonst: a person would take the package over with package_id, manifest
	 * and purpose only, as the text said before, and would be refused again
	 * for the missing report_hash, or would pass no chunk at all.
	 */
	public function testAPlanWithAPackageOfObjectsNotTakenOverHereSaysHowToTakeItOver(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$report  = self::report( self::staged() );
		$entry   = self::post_entry( $report['all'], 'contact' );
		$package = self::exported( $report['report_hash'], self::refs_of( array( $entry ) ) );
		$args    = array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array( (int) $entry['n'] ),
			'packages'  => array( $package['package_id'] ),
		);
		self::assertSame( sprintf( self::TAKEN, $package['package_id'] ), self::refused( self::gated( 'wp_site_push', $args ), 'ab_mcp_sync_import_unknown' ) );
		// The way of the text: taken over with report_hash and its chunks, the plan is begun.
		self::import_package( $package, 'objects', $report['report_hash'] );
		self::assertSame( 'open', self::begun( $args )['state'] );
	}

	/**
	 * Prüft: A10 over wp_site_push action=plan: a report of this connection
	 * whose place a newer one of the same inventory took is refused with the
	 * text that names that reason and the way; the newer report has the same
	 * report_hash, so the package of objects taken over for the earlier one
	 * plans with the newer report_id.
	 * Sonst: a person would read that the report was kept a day and is gone,
	 * and would take a new inventory over and make a report anew, where the
	 * newer report plans at once.
	 */
	public function testAPlanOfAReportANewerOneTookThePlaceOfSaysToGoOnWithTheNewer(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$ids     = self::staged();
		$earlier = self::report( $ids );
		$entry   = self::post_entry( $earlier['all'], 'contact' );
		$package = self::objects( $earlier['report_hash'], self::refs_of( array( $entry ) ) );
		$newer   = self::report( $ids );
		self::assertNotSame( $earlier['report_id'], $newer['report_id'] );
		self::assertSame( $earlier['report_hash'], $newer['report_hash'], 'The same inventory and site: the same report_hash.' );
		$args = array(
			'action'    => 'plan',
			'report_id' => $earlier['report_id'],
			'select'    => array( (int) $entry['n'] ),
			'packages'  => array( $package ),
		);
		self::assertSame( self::REPORT, self::refused( self::gated( 'wp_site_push', $args ), 'ab_mcp_sync_report_unknown' ) );
		// The way of the text: the newer report from this connection, still valid here and of the same inventory, with the selection and the package of the same report_hash.
		self::assertSame( 'open', self::begun( array( 'report_id' => $newer['report_id'] ) + $args )['state'] );
	}

	/**
	 * Prüft: A10 over wp_site_diff and wp_site_push action=plan: a report
	 * with the environment whose place a newer report of the same connection
	 * without the environment took is refused with the text that names that
	 * reason and the way. The newer report is still valid here but compares
	 * no environment; a report made again with the environment in
	 * environment replaces it (its id is then refused the same way), is
	 * called again while it answers done false, and plans the entry selected
	 * from it with the package of objects for that selection; its report_id
	 * alone selects nothing.
	 * Sonst: a person would go on with the newer report, as the text said
	 * before, and find no environment in it, or would plan with the
	 * report_id alone and be refused.
	 */
	public function testAReportANewerOneWithoutTheEnvironmentReplacedIsMadeAgainWithItsEnvironmentAndPlansTheSelection(): void {
		self::pair();
		self::pages_on_b( array( 'contact' => 'Write to us on staging.' ) );
		$ids = self::staged();
		$env = self::b( array( array( 'op' => 'export', 'purpose' => 'env', 'as' => 'p' ) ) )['p'];
		self::assertNull( $env['cursor'], 'The environment of B in one package.' );
		$env     = array( self::import_package( $env, 'env', null ) );
		$earlier = self::gated( 'wp_site_diff', array( 'packages' => $ids, 'environment' => $env ) );
		$newer   = self::report( $ids );
		foreach ( array( 'wp_site_diff' => array( 'report_id' => $earlier['report_id'] ), 'wp_site_push' => array( 'action' => 'plan', 'report_id' => $earlier['report_id'] ) ) as $tool => $args ) {
			self::assertSame( self::REPORT, self::refused( self::gated( $tool, $args ), 'ab_mcp_sync_report_unknown' ), $tool );
		}
		// The way of the text: the newer report is still valid here, but it compares no environment.
		self::assertSame( 0, self::gated( 'wp_site_diff', array( 'report_id' => $newer['report_id'] ) )['environment']['packages'] );
		\AB_MCP_Sync_Proposal::$limit = 1;
		$answer                       = self::gated( 'wp_site_diff', array( 'packages' => $ids, 'environment' => $env ) );
		\AB_MCP_Sync_Proposal::$limit = null;
		self::assertSame( self::REPORT, self::refused( self::gated( 'wp_site_diff', array( 'report_id' => $newer['report_id'] ) ), 'ab_mcp_sync_report_unknown' ), 'Making a report again replaced it.' );
		self::assertFalse( $answer['done'], 'One object a call: not done at its beginning.' );
		while ( false === $answer['done'] ) {
			$answer = self::gated( 'wp_site_diff', array( 'report_id' => $answer['report_id'] ) );
		}
		self::assertSame( 1, $answer['environment']['packages'] );
		self::refused( self::gated( 'wp_site_push', array( 'action' => 'plan', 'report_id' => $answer['report_id'] ) ), 'ab_mcp_sync_push_selection' );
		$entry = self::post_entry( $answer['entries'], 'contact' );
		$args  = array( 'action' => 'plan', 'report_id' => $answer['report_id'], 'select' => array( (int) $entry['n'] ), 'packages' => array( self::objects( $answer['report_hash'], self::refs_of( array( $entry ) ) ) ) );
		self::assertSame( 'open', self::begun( $args )['state'] );
	}

	/**
	 * Prüft: A8 over wp_site_push action=plan for the inventory the report
	 * names in its head: a package of that inventory gone from the protected
	 * store of this site is refused with the text of the import only, no
	 * link and no handover (AB_MCP_Sync_Report::packages()); taken over
	 * again under the same package_id, as the staging site gives it again
	 * (wp_site_export with package_id), the same plan is begun.
	 * Sonst: a person would read that packages are kept a day and would make
	 * a new package there, whose new id the report does not take, where the
	 * same package_id plans again.
	 */
	public function testAPlanWhoseInventoryIsGoneHereSaysHowToTakeItOverAgain(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$ids     = self::staged();
		$report  = self::report( $ids );
		$entry   = self::post_entry( $report['all'], 'contact' );
		$package = self::exported( $report['report_hash'], self::refs_of( array( $entry ) ) );
		$args    = array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array( (int) $entry['n'] ),
			'packages'  => array( self::import_package( $package, 'objects', $report['report_hash'] ) ),
		);
		self::gone( $ids[0] );
		// Over the gate, and as the preview, the state of the token and the call each give it: the text of the import only.
		foreach ( array( self::gated( 'wp_site_push', $args ), AB_MCP_Tools_Staging::push_preview( $args ), AB_MCP_Tools_Staging::push_state( $args ), AB_MCP_Tools_Staging::site_push( $args ) ) as $answer ) {
			self::assertSame( sprintf( self::TAKEN, $ids[0] ), self::refused( $answer, 'ab_mcp_sync_import_unknown' ) );
		}
		// The way of the text: the same package_id, as the staging site gives it again, taken over.
		self::import_package( self::b( array( array( 'op' => 'export_again', 'package_id' => $ids[0], 'as' => 'again' ) ) )['again'], 'inventory', null );
		self::assertSame( 'open', self::begun( $args )['state'] );
	}

	/**
	 * Prüft: A8 over wp_site_push action=next, at the check of a run: the
	 * package of objects of its plan is gone from the protected store of this
	 * site before the check reads it. The step fails, the run is closed as
	 * aborted, and next holds the new text as abort_at() gives it; taken over
	 * again under the same package_id, the same plan begins a new run, whose
	 * check reads the package.
	 * Sonst: a person would read that packages are kept a day and would make
	 * a new package there, whose new id the plan does not take, where the
	 * same package_id plans again.
	 */
	public function testARunWhosePackageOfObjectsIsGoneAtItsCheckIsAbortedWithTheWayToTakeItOver(): void {
		self::pair();
		self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run_id  = (int) self::begun( $planned['args'] )['run_id'];
		$id      = $planned['args']['packages'][0];
		self::gone( $id );
		$answer = self::next( $run_id );
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertSame( array( 'failed', 'closed_aborted' ), array( $answer['step']['state'], $answer['state'] ) );
		self::assertSame( sprintf( self::TAKEN, $id ), $answer['next'] );
		// The way of the text: the same package_id, as the staging site gives it again, taken over.
		self::import_package( self::b( array( array( 'op' => 'export_again', 'package_id' => $id, 'as' => 'again' ) ) )['again'], 'objects', $planned['report']['report_hash'] );
		$again = (int) self::begun( $planned['args'] )['run_id'];
		self::assertNotSame( $run_id, $again );
		self::assertSame( 'done', self::next( $again )['step']['state'], 'The check of the new run reads the package.' );
	}

	public function testARequestThatExitsInABoundaryLeavesTheRunInterruptedAndTheWayBackLeadsTheSameRun(): void {
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'] );
		// The write step in a process of its own that exits once the row is
		// written (the hook wp_insert_post fires after the UPDATE).
		try {
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'push', 'args' => array( 'action' => 'next', 'run_id' => $run_id ), 'exit_at' => 'wp_insert_post' ) ) );
			self::fail( 'The process exits inside the boundary.' );
		} catch ( RuntimeException $e ) {
			self::assertStringContainsString( 'gave no JSON', $e->getMessage() );
		}
		AB_MCP_Protected_Store::forget();
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'The row was written before the exit.' );
		$step = AB_MCP_Sync_Run::step( $run_id, 2 );
		self::assertSame( 'begun', $step['state'] );
		self::assertSame( 'planned', $step['parts']['parts'][0]['state'], 'The journal was written ahead; the exit came before the read back.' );
		self::assertFalse( AB_MCP_Sync_Run::lock_fresh(), 'The shutdown of the process gave the lock back.' );
		// No next, no new run.
		$status = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertSame( 'interrupted', $status['state'] );
		self::assertStringContainsString( 'interrupted', self::refused( self::next( $run_id ), 'ab_mcp_sync_run_interrupted' ) );
		self::assertSame( 'ab_mcp_sync_run_open', self::gated( 'wp_site_push', $planned['args'] )->get_error_code() );
		self::assertSame( 'ab_mcp_sync_run_state', AB_MCP_Sync_Engine::abort( AB_MCP_Sync_Run::get( $run_id ) )->get_error_code(), 'An interrupted run is not aborted.' );
		// The way back leads the same run to reverting. The row was never read
		// back (the request ended in the call): a hash equal to the target
		// proves no ownership, so it is left with its value before and the run
		// closes with that finding (decision 18 (b); the decision of
		// 07.11.2026). Before, the one boundary C put it back by its target.
		$begun = self::revert( $run_id );
		self::assertTrue( $begun['same_run'] );
		self::assertSame( $run_id, (int) $begun['run_id'] );
		self::assertSame( 'reverting', $begun['state'] );
		$back = self::revert_all( $run_id );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$outcome = array_column( self::revert_step( $back )['result']['parts'], null, 'part' );
		self::assertSame( 'left', $outcome['row']['state'] );
		self::assertStringContainsString( 'never read it back', $outcome['row']['note'] );
		self::assertStringContainsString( 'post_content: 12 bytes', $outcome['row']['value_before'], 'The value before, from the backup.' );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Left as it is.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'unclear', $pair['state'] );
		// Closing as checked takes a person; it is no tool.
		self::assertSame( 'ab_mcp_sync_run_unconfirmed', AB_MCP_Sync_Run::close_checked( $run_id, self::admin(), false )->get_error_code() );
	}

	public function testTheWayBackOfARunThatIsNotClosedBeginsWithAllOfItsStepsOrNotAtAll(): void {
		// GitHub Codex round 2 on free#137 (P1): the run moved to reverting and
		// its forward steps were settled before the steps of the way back were
		// inserted one by one; an insert that failed, or a request that ended
		// between two inserts, left the run reverting with a part of its plan,
		// and close_revert() reported it reverted. Now the change of state, the
		// settling and every insert are one transaction: the run is reverting
		// with the whole plan of its way back, or stays as it was, and the
		// refusal names the way. A trigger of the database stands in for the
		// insert that fails (the second step of the way back).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$planned = self::planned( array( 'contact', 'about' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The first page.' );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The second page.' );
		$steps = AB_MCP_Sync_Run::steps( $run_id );
		self::assertIsArray( $steps );
		$count   = count( $steps );
		$planned = array();
		foreach ( $steps as $step ) {
			if ( 'planned' === $step['state'] ) {
				$planned[] = (int) $step['seq'];
			}
		}
		self::assertNotEmpty( $planned, 'The caches and the check of the run are still planned: the run is open.' );
		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'steps' );
		$wpdb->query( "DROP TRIGGER IF EXISTS ab_it_refuse_step" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( sprintf( "CREATE TRIGGER ab_it_refuse_step BEFORE INSERT ON `%s` FOR EACH ROW BEGIN IF NEW.run_id = %d AND NEW.op = 'revert' AND NEW.seq = %d THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END", $table, $run_id, $count + 2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( '', $wpdb->last_error, 'The trigger is there.' );
		try {
			$args    = array( 'action' => 'plan', 'run_id' => $run_id );
			$preview = self::gated( 'wp_site_revert', $args );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
			self::assertCount( 2, $preview['preview']['steps'] );
			$refused = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
			$message = self::refused( $refused, 'ab_mcp_sync_run_db' );
			self::assertStringContainsString( sprintf( 'The run %d stays open and nothing of its way back began', $run_id ), $message );
			self::assertStringContainsString( 'wp_site_revert action=plan', $message, 'The way.' );
		} finally {
			$wpdb->query( "DROP TRIGGER IF EXISTS ab_it_refuse_step" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		// The run as it was: open, no step of the way back, the forward steps
		// still planned, nothing skipped.
		$status = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertSame( 'open', $status['state'], json_encode( $status ) );
		self::assertSame( 0, $status['counts']['skipped'] );
		self::assertCount( $count, $status['steps'], 'No step of the way back stored.' );
		foreach ( $status['steps'] as $step ) {
			self::assertNotSame( 'revert', $step['op'] );
			if ( in_array( (int) $step['seq'], $planned, true ) ) {
				self::assertSame( 'planned', $step['state'] );
			}
		}
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing written.' );
		// Without the refusal the way back begins whole: reverting, both steps
		// of the way back stored, the forward steps skipped; then everything
		// goes back.
		$begun = self::revert( $run_id );
		self::assertSame( 'reverting', $begun['state'] );
		self::assertSame( $run_id, (int) $begun['run_id'] );
		$reverts = array_filter( $begun['steps'], static fn( array $s ): bool => 'revert' === $s['op'] );
		self::assertCount( 2, $reverts );
		self::assertSame( count( $planned ), $begun['counts']['skipped'] );
		$back = self::revert_all( $run_id );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'] );
		// The run of the way back for a closed run is made with all its steps
		// or not at all as well (AB_MCP_Sync_Run::create()): a second run
		// writes both pages again and closes; the trigger refuses the second
		// step of the run of its way back: no run is made (before, one stood
		// closed as aborted, or open with a part of its steps), the site has no
		// open run, the pages keep the staging content; without the trigger the
		// way back runs whole.
		$planned = self::planned( array( 'contact', 'about' ) );
		$second  = (int) self::begun( $planned['args'] )['run_id'];
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( $second )['state'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		$runs_table = AB_MCP_Sync_Schema::table( 'runs' );
		$runs       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$runs_table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( sprintf( "CREATE TRIGGER ab_it_refuse_step BEFORE INSERT ON `%s` FOR EACH ROW BEGIN IF NEW.run_id <> %d AND NEW.op = 'revert' AND NEW.seq = 2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END", $table, $second ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( '', $wpdb->last_error, 'The trigger is there.' );
		try {
			$args    = array( 'action' => 'plan', 'run_id' => $second );
			$preview = self::gated( 'wp_site_revert', $args );
			self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
			self::assertFalse( $preview['preview']['same_run'] );
			self::refused( self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) ), 'ab_mcp_sync_run_db' );
		} finally {
			$wpdb->query( "DROP TRIGGER IF EXISTS ab_it_refuse_step" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::assertSame( $runs, (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$runs_table`" ), 'No run was made.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run is open.' );
		self::assertSame( 'closed_done', self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $second ) )['state'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing written.' );
		$begun = self::revert( $second );
		self::assertSame( 'revert', $begun['type'] );
		self::assertCount( 2, $begun['steps'] );
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
	}

	public function testTwoMetaKeysTheDatabaseComparesAlikeLockThePageBeforeTheFirstWriteAndAnOrdinaryPageRuns(): void {
		// GitHub Codex round 6 on free#137 (P2): the test database compares
		// meta_key with utf8mb4_unicode_ci (Foo and foo are one key), and
		// update_metadata() for Foo changes foo too. A page of this site with
		// both spellings is locked before the first write (post:meta_spelling),
		// nothing written; an ordinary page runs.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$contact = (int) $a['contact'];
		add_post_meta( $contact, 'Foo', 'a' );
		add_post_meta( $contact, 'foo', 'b' );
		self::assertSame( array( 'a', 'b' ), array_column( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $contact ) ), 'meta_value' ), 'Two rows, two spellings.' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'Foo', 'value' => 'a' ), array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'foo', 'value' => 'b' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		// The step writes foo (it differs on staging; branch 9: a key equal on
		// both sides would be no part, decision 28), and the database matches Foo with it.
		global $wpdb;
		self::assertSame( 1, (int) $wpdb->query( $wpdb->prepare( 'UPDATE `' . AB_MCP_IT_Sites::table( 'b', 'postmeta' ) . '` SET meta_value = %s WHERE post_id = %d AND CAST( meta_key AS BINARY ) = CAST( %s AS BINARY )', 'c', (int) $b['contact'], 'foo' ) ) );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$check   = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'], json_encode( $check ) );
		$finding = json_encode( self::step( $check, 1 )['result']['findings'] );
		self::assertStringContainsString( 'post:meta_spelling', $finding );
		self::assertStringContainsString( 'are one key to the database', $finding );
		self::assertSame( 'Write to us.', self::row_a( $contact )['post_content'], 'Nothing written.' );
		self::assertSame( array( 'a', 'b' ), array_column( AB_MCP_IT_Sites::rows( 'a', 'postmeta', array( 'post_id' => (string) $contact ) ), 'meta_value' ), 'Both rows as they were.' );
		// An ordinary page runs.
		$planned = self::planned( array( 'about' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'] );
	}

	public function testTheReservationCountsTheBackupsOfTheObjectsOfThisSiteAndTheWriterHoldsTheRunToIt(): void {
		// GitHub Codex round 6 on free#137 (P2): the plan reserved from the
		// canonical size of the staging side only, while the backup holds the
		// rows of this site; large objects here with small replacements passed
		// the check and could fill the disk past the reserve. Now the plan
		// reserves from the rows of this site as they are (uncompressed, as the
		// store counts them), and the writer checks before each backup that it
		// fits what the run booked.
		self::pair();
		$big = str_repeat( 'Lorem ipsum dolor sit amet. ', 11000 );
		self::assertGreaterThan( 300000, strlen( $big ) );
		$a = self::pages_on_a( array( 'contact' => $big, 'about' => $big, 'team' => $big ) );
		$b = self::pages_on_b( array( 'contact' => $big, 'about' => $big, 'team' => $big ) );
		self::paired( self::staged() );
		foreach ( array( 'contact', 'about', 'team' ) as $name ) {
			self::change_on_b( $b[ $name ], $name, 'Short, on staging.' );
		}
		$planned = self::planned( array( 'contact', 'about', 'team' ) );
		// The disk: the reserve of the store, the test write and 400 KiB more.
		// From the staging side alone (three objects of a few hundred bytes
		// and the journals) that is enough; the backups of the three pages of
		// this site hold about 900 KB and do not fit.
		AB_MCP_Sync_Resources::$probe = static fn(): array => array(
			'free'                => \AB_MCP_Store_Budget::RESERVE + \AB_MCP_Store_Budget::TEST_WRITE + 400 * 1024,
			'time_limit'          => 0,
			'time_limit_settable' => false,
			'memory_limit'        => -1,
			'write_seconds'       => 0.01,
			'read_seconds'        => 0.01,
			'rows_seconds'        => 0.01,
		);
		try {
			$refused = self::gated( 'wp_site_push', $planned['args'] );
			$message = self::refused( $refused, 'ab_mcp_sync_run_resources' );
			self::assertStringContainsString( 'Free at least', $message );
		} finally {
			AB_MCP_Sync_Resources::$probe = null;
		}
		// With the disk as it is the run begins; its check books what the plan
		// reserved. A booking cut down afterwards (another run's bookings, say)
		// holds the writer: the backup of the first page does not fit, the step
		// fails before any mutation; with the booking back it writes.
		$run    = self::begun( $planned['args'] );
		$run_id = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check books.' );
		$booked = \AB_MCP_Store_Budget::bookings()[ $run_id ]['bytes'];
		self::assertGreaterThan( 900000, $booked, 'The booking holds the backups of this site.' );
		self::assertIsArray( \AB_MCP_Store_Budget::book( $run_id, 1000 ) );
		$failed = self::next( $run_id );
		self::assertSame( 'failed', $failed['step']['state'], json_encode( $failed['step'] ) );
		self::assertStringContainsString( 'would pass the booking, so nothing is written for the object', $failed['step']['result']['message'] );
		foreach ( $a as $id ) {
			self::assertSame( $big, self::row_a( (int) $id )['post_content'], 'Nothing written.' );
		}
		self::assertIsArray( \AB_MCP_Store_Budget::book( $run_id, $booked ) );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The next page, within the booking.' );
		// The backups the run holds already count: a booking that holds one more
		// backup alone (what the run holds, plus 1000 bytes) does not hold it
		// beside the one written, so the third page fails before any mutation.
		$groups = \AB_MCP_Protected_Store::groups( 'backups' );
		self::assertIsArray( $groups );
		$used = 0;
		foreach ( $groups as $entry ) {
			if ( (int) $entry['run_id'] === $run_id ) {
				$used += (int) $entry['used'];
			}
		}
		self::assertGreaterThan( 300000, $used, 'The backup of the page written holds the rows of this site.' );
		self::assertIsArray( \AB_MCP_Store_Budget::book( $run_id, $used + 1000 ) );
		$failed = self::next( $run_id );
		self::assertSame( 'failed', $failed['step']['state'], json_encode( $failed['step'] ) );
		self::assertStringContainsString( sprintf( 'its backups hold %d already', $used ), $failed['step']['result']['message'] );
		$written = 0;
		foreach ( $a as $id ) {
			if ( 'Short, on staging.' === self::row_a( (int) $id )['post_content'] ) {
				++$written;
			}
		}
		self::assertSame( 1, $written, 'The one page within the booking, no other.' );
	}

	public function testAPostWhoseTermHasAnOrderIsLockedBeforeTheFirstWriteAndOneWithoutGoesOverAndBack(): void {
		// GitHub Codex round 5 on free#137 (P2): a live relationship with a
		// term_order other than 0 (a plugin that sorts the terms) would lose
		// its order on the way back (wp_set_object_terms() makes every
		// relationship anew with 0), and the way back compared the keys only.
		// Such a post is locked before the first write (post:term_order,
		// nothing written); a post with the order 0, as the core writes it,
		// goes over and back as before.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		// A sorting plugin gives the relationship of News the order 3, past
		// every hook; the canonical form of the post carries it.
		global $wpdb;
		$ttid = (int) $news_a['term_taxonomy_id'];
		$wpdb->update( $wpdb->term_relationships, array( 'term_order' => 3 ), array( 'object_id' => $story_a, 'term_taxonomy_id' => $ttid ) );
		clean_object_term_cache( $story_a, 'post' );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		// The order is part of the canonical form: the post changed on both
		// sides, a conflict, chosen staging_wins; the check before the first
		// write locks it all the same.
		$ids    = self::staged();
		$report = self::report( $ids );
		$entry  = self::post_entry( $report['all'], 'story' );
		self::assertSame( 'choose', $entry['action'], json_encode( $entry ) );
		$package = self::objects( $report['report_hash'], self::refs_of( array( $entry ) ) );
		$run     = self::begun( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'choices' => array( array( 'entry' => (int) $entry['n'], 'choice' => 'staging_wins' ) ), 'packages' => array( $package ) ) );
		$check   = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'], json_encode( $check ) );
		$finding = json_encode( self::step( $check, 1 )['result']['findings'] );
		self::assertStringContainsString( 'post:term_order', $finding );
		self::assertStringContainsString( 'carries the term_order 3', $finding );
		self::assertSame( 'A story.', self::row_a( $story_a )['post_content'], 'Nothing written.' );
		self::assertSame( array( 'news' ), $slugs() );
		self::assertSame( '3', AB_MCP_IT_Sites::rows( 'a', 'term_relationships', array( 'object_id' => (string) $story_a, 'term_taxonomy_id' => (string) $ttid ) )[0]['term_order'], 'The order stands.' );
		// With the order 0 the post goes over and back as before, every part restored.
		$wpdb->update( $wpdb->term_relationships, array( 'term_order' => 0 ), array( 'object_id' => $story_a, 'term_taxonomy_id' => $ttid ) );
		clean_object_term_cache( $story_a, 'post' );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'other' ), $slugs() );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( array( 'news' ), $slugs() );
	}

	public function testAStagingPostWhoseTermHasAnOrderIsLockedBeforeTheFirstWriteAndOneWithoutGoesOverAndBack(): void {
		// GitHub Codex round 7 on free#137 (P2): a relationship of the staging
		// post with a term_order other than 0 is part of its canonical form
		// and of the target, but target_of() dropped the order and precheck()
		// asked the relationships of the post here only; the step wrote the
		// post and its terms with the order 0, the object as a whole did not
		// hash to its target, deviated, and its way back was gone. Such a post
		// is locked before the first write as well (post:term_order, the side,
		// the term and the order named; nothing written); a staging post with
		// the order 0 goes over and back as before.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		// On staging the post is changed and gets the category Other, which a
		// sorting plugin gives the order 7 there; the post here keeps 0.
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		self::assertSame( 1, self::b( array( array( 'op' => 'term_order', 'post' => $story_b, 'term' => $other_b, 'taxonomy' => 'category', 'order' => 7, 'as' => 'set' ) ) )['set'] );
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		$orders  = static fn(): array => array_column( AB_MCP_IT_Sites::rows( 'a', 'term_relationships', array( 'object_id' => (string) $story_a ) ), 'term_order' );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$check   = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'], json_encode( $check ) );
		$finding = json_encode( self::step( $check, 1 )['result']['findings'] );
		self::assertStringContainsString( 'post:term_order', $finding );
		self::assertStringContainsString( 'The term other of category on the post of the staging site carries the term_order 7', $finding );
		self::assertSame( 'A story.', self::row_a( $story_a )['post_content'], 'Nothing written.' );
		self::assertSame( array( 'news' ), $slugs() );
		self::assertSame( array( '0' ), $orders() );
		// With the order 0 on staging the post goes over and back as before.
		self::b( array( array( 'op' => 'term_order', 'post' => $story_b, 'term' => $other_b, 'taxonomy' => 'category', 'order' => 0 ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'] );
		self::assertSame( array( 'other' ), $slugs() );
		$begun = self::revert( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
		self::assertSame( array( 'news' ), $slugs() );
		self::assertSame( 'A story.', self::row_a( $story_a )['post_content'] );
	}

	public function testTheCachesOfPhaseSevenAreEmptiedInPartsWithinTheWorkOfEachCallEachObjectOnce(): void {
		// GitHub Codex round 5 on free#137 (P2): phase 7 emptied the caches of
		// every written object in one call, without a budget and without a
		// cursor; a call that ran out of time left the step planned, and the
		// next one began at the first object again. Now the caches are emptied
		// in parts within the work of each call, the cursor kept in the result
		// of the step; each object is emptied once; then the check closes the run.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		self::paired( self::staged() );
		foreach ( array( 'contact' => 'Write to us on staging.', 'about' => 'About us, on staging.', 'team' => 'Our team, on staging.' ) as $name => $content ) {
			self::change_on_b( $b[ $name ], $name, $content );
		}
		$planned = self::planned( array( 'contact', 'about', 'team' ) );
		$run_id  = (int) self::begun( $planned['args'] )['run_id'];
		for ( $i = 0; $i < 4; $i++ ) {
			self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check and the three pages.' );
		}
		// How often each page's cache is emptied (clean_post_cache fires the action).
		$cleaned = array();
		add_action(
			'clean_post_cache',
			static function ( $post_id ) use ( &$cleaned ) {
				$cleaned[ (int) $post_id ] = ( $cleaned[ (int) $post_id ] ?? 0 ) + 1;
			}
		);
		// A limit of 30 s, not raised: the work of a call is 15 s; with 20 s
		// passing per object one object is emptied per call.
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 30, 'after' => 30 );
		AB_MCP_Sync_Engine::$clock   = static function (): float {
			static $t = 1000.0;
			$t += 20;
			return $t;
		};
		try {
			$one = self::next( $run_id );
			self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
			self::assertSame( array( 'post', 'planned' ), array( $one['step']['op'], $one['step']['state'] ) );
			self::assertSame( 1, $one['step']['result']['cursor'] );
			self::assertCount( 1, $one['step']['result']['objects'] );
			self::assertCount( 1, $cleaned, 'One object emptied in the first call.' );
			$per = (int) max( $cleaned );
			self::assertGreaterThan( 0, $per, 'How often one emptying fires clean_post_cache.' );
			self::assertStringContainsString( 'caches of 1 of 3 written objects were emptied within the work of this call', $one['next'] );
			$two = self::next( $run_id );
			self::assertSame( 'planned', $two['step']['state'] );
			self::assertSame( 2, $two['step']['result']['cursor'] );
			self::assertCount( 2, $two['step']['result']['objects'] );
			$three = self::next( $run_id );
			self::assertSame( 'done', $three['step']['state'] );
			self::assertCount( 3, $three['step']['result']['objects'] );
			self::assertArrayNotHasKey( 'cursor', $three['step']['result'] );
			self::assertStringContainsString( 'caches of 3 written objects were emptied', $three['step']['result']['message'] );
		} finally {
			remove_all_actions( 'clean_post_cache' );
			AB_MCP_Sync_Engine::$clock   = null;
			AB_MCP_Sync_Resources::$time = null;
		}
		$ids = array_map( 'intval', array_values( $a ) );
		sort( $ids );
		ksort( $cleaned );
		self::assertSame( array_fill_keys( $ids, $per ), $cleaned, 'Each written object emptied exactly once over the three calls.' );
		self::probe_ok();
		$closed = self::finish( $run_id );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
	}

	public function testTheErrorLogIsCountedFromTheMarkOfTheCheckAndALogRotatedSinceIsAFinding(): void {
		// GitHub Codex round 4 on free#137 (P2): the check marks the error log
		// of the site (debug.log of wp-content) by its size; the verification
		// counts the lines it gained from there, in chunks (never the whole
		// file). Lines added during the run are a finding; a log smaller than
		// at the check (rotated or emptied) cannot be told from new lines and
		// is a finding as well, never «no new line».
		$log = WP_CONTENT_DIR . '/debug.log';
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		try {
			file_put_contents( $log, "[07-Nov-2026 10:00:00 UTC] PHP Notice: one\n[07-Nov-2026 10:00:01 UTC] PHP Notice: two\n" );
			// 1. Three lines added during the run: a finding with their count.
			$planned = self::planned( array( 'contact' ) );
			$run     = (int) self::begun( $planned['args'] )['run_id'];
			$check   = self::next( $run );
			self::assertSame( 'done', $check['step']['state'] );
			self::assertSame( filesize( $log ), $check['step']['result']['error_log_bytes'], 'The log marked by its size.' );
			self::assertSame( 'done', self::next( $run )['step']['state'], 'The page.' );
			file_put_contents( $log, "[07-Nov-2026 10:01:00 UTC] PHP Warning: three\n[07-Nov-2026 10:01:01 UTC] PHP Warning: four\n[07-Nov-2026 10:01:02 UTC] PHP Warning: five\n", FILE_APPEND );
			self::probe_ok();
			$closed = self::finish( $run );
			self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
			$messages = array_column( $closed['step']['result']['findings'], 'message' );
			self::assertCount( 1, $messages, json_encode( $messages ) );
			self::assertStringContainsString( 'has 3 new lines since the check', $messages[0] );
			self::assertSame( array( 'log_lines' => 'unchecked' ), array_column( $closed['step']['result']['findings'], 'class', 'key' ) );
			// 2. The log rotated (smaller than at the check): a finding, said so.
			$planned = self::planned( array( 'about' ) );
			$run     = (int) self::begun( $planned['args'] )['run_id'];
			self::assertSame( 'done', self::next( $run )['step']['state'] );
			self::assertSame( 'done', self::next( $run )['step']['state'] );
			file_put_contents( $log, "[07-Nov-2026 10:02:00 UTC] PHP Notice: after the rotation\n" );
			$closed = self::finish( $run );
			self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
			$messages = array_column( $closed['step']['result']['findings'], 'message' );
			self::assertCount( 1, $messages, json_encode( $messages ) );
			self::assertStringContainsString( 'smaller than at the check before the run (rotated or emptied in between); it holds 1 line now', $messages[0] );
			self::assertSame( array( 'log_rotated' => 'unchecked' ), array_column( $closed['step']['result']['findings'], 'class', 'key' ) );
		} finally {
			if ( file_exists( $log ) ) {
				unlink( $log );
			}
		}
		// 3. No log at the check, one made since: its lines are new whole.
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging, again.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = (int) self::begun( $planned['args'] )['run_id'];
		$check   = self::next( $run );
		self::assertSame( 0, $check['step']['result']['error_log_bytes'], 'No log yet: marked at 0.' );
		self::assertSame( 'done', self::next( $run )['step']['state'] );
		try {
			file_put_contents( $log, "[07-Nov-2026 10:03:00 UTC] PHP Fatal error:  made since\n" );
			$closed = self::finish( $run );
			self::assertSame( 'closed_findings', $closed['state'] );
			self::assertStringContainsString( 'has 1 new line since the check', array_column( $closed['step']['result']['findings'], 'message' )[0] );
			// A fatal error: only its key and class say so, nothing of the line («klick-pruefung-unklar», 3).
			self::assertSame( array( 'log_fatal' => 'wrong' ), array_column( $closed['step']['result']['findings'], 'class', 'key' ) );
			self::assertStringNotContainsString( 'made since', (string) json_encode( $closed ) );
		} finally {
			if ( file_exists( $log ) ) {
				unlink( $log );
			}
		}
	}

	public function testAnAbortTakesTheLockAndADelayedWriteStepFindsTheRunClosedAndWritesNothing(): void {
		// GitHub Codex round 4 on free#137 (P2): a next that had read the open
		// run and chosen a write step could still begin it after another call
		// aborted the run, and write into a run closed as aborted whose booking
		// was given back; the abort took no lock, and the boundary never read
		// the run again under it. Now the abort takes the lock of the boundary
		// (a step being written: busy, call again) and reads the run under it;
		// the boundary reads the run under the lock before a step is begun
		// (still()): not open, nothing is written.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		// The run as a delayed request read it: open, its write step planned.
		$read = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'open', $read['state'] );
		// An abort beside a step being written (another request holds the lock): busy.
		update_option( \AB_MCP_Change_Lock::OPTION, time() );
		self::assertStringContainsString( 'lock of the write boundary is held', self::refused( self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run_id ) ), 'ab_mcp_sync_run_busy' ) );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'] );
		// The abort.
		$closed = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run_id ) );
		self::assertIsArray( $closed, is_wp_error( $closed ) ? $closed->get_error_message() : '' );
		self::assertSame( 'closed_aborted', $closed['state'] );
		// The delayed request goes on with the run as it read it: the boundary
		// finds the run closed under the lock and writes nothing.
		$late = AB_MCP_Sync_Engine::next( $read, null );
		$text = self::refused( $late, 'ab_mcp_sync_run_state' );
		self::assertStringContainsString( 'was open when this call read it and is closed_aborted now', $text );
		self::assertStringContainsString( 'nothing was written', $text );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $run_id, 2 )['state'], 'The step was not begun.' );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing written.' );
		self::assertSame( 'closed_aborted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
		// A delayed abort with the run as it read it: the run is read again under the lock.
		self::assertStringContainsString( 'is closed_aborted now (another call moved it since this one read it as open): nothing was changed', self::refused( AB_MCP_Sync_Engine::abort( $read ), 'ab_mcp_sync_run_changed' ) );
	}

	public function testAnInterruptedRunOfTheWayBackIsLedOnWithTheTokenOrClosedAsCheckedAndFreesTheSite(): void {
		// GitHub Codex round 4 on free#137 (P1): a run of the way back whose
		// request ended inside a step became interrupted, took no next, and
		// the hint pointed to action=plan, which refused every run of the type
		// revert; abort takes open runs only, so the run held the site. Both
		// ways of decision 18 hold for a run of the way back as well: (b)
		// wp_site_revert action=plan with the token on this run leads it on
		// (the interrupted step stays unclear, its pair unclear, the steps
		// still planned go back one by one), (a) a person closes it as checked
		// (close_checked(); the button comes with branch 12). A request that
		// read the run before finds it moved under the lock and writes nothing.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		self::paired( self::staged() );
		foreach ( array( 'contact' => 'Write to us on staging.', 'about' => 'About us, on staging.', 'team' => 'Our team, on staging.' ) as $name => $content ) {
			self::change_on_b( $b[ $name ], $name, $content );
		}
		$planned = self::planned( array( 'contact', 'about', 'team' ) );
		$push    = (int) self::begun( $planned['args'] )['run_id'];
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( $push )['state'] );
		$begun = self::revert( $push );
		$r     = (int) $begun['run_id'];
		self::assertSame( 'revert', $begun['type'] );
		$seqs = array();
		foreach ( AB_MCP_Sync_Run::steps( $r ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$seqs[ (int) $step['parts']['forward_seq'] ] = (int) $step['seq'];
			}
		}
		// In the order the way back runs them, from the last step of the
		// run to the first (branch 9, Codex round 1, B4).
		asort( $seqs );
		self::assertCount( 3, $seqs );
		list( $s1, $s2, $s3 ) = array_values( $seqs );
		$objects = array();
		foreach ( AB_MCP_Sync_Run::steps( $push ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$objects[ (int) $step['seq'] ] = (int) $step['parts']['object']['live_ref'];
			}
		}
		$live = static fn( int $seq ) => $objects[ array_search( $seq, $seqs, true ) ];
		// The pages by their ids: what they held before the run, and on staging.
		$name_of  = array_flip( array_map( 'intval', $a ) );
		$before   = array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' );
		$staging  = array( 'contact' => 'Write to us on staging.', 'about' => 'About us, on staging.', 'team' => 'Our team, on staging.' );
		$first  = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $r ) );
		self::assertSame( 'done', $first['step']['state'], 'The first object back.' );
		$back_1 = $live( $s1 );
		// The run as a request read it before the interruption (open).
		$read = AB_MCP_Sync_Run::get( $r );
		self::assertSame( 'open', $read['state'] );
		// The interruption: the second step begun, its request gone (no lock).
		self::assertTrue( AB_MCP_Sync_Run::update_step( $r, $s2, array( 'state' => 'begun' ), 'planned' ) );
		$status = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => $r ) );
		self::assertSame( 'interrupted', $status['state'] );
		self::assertStringContainsString( 'closes it as checked', $status['next'] );
		self::assertStringContainsString( 'wp_site_revert action=plan with this run_id leads it on', $status['next'], 'Way (b) for a run of the way back.' );
		$refused = self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $r ) ), 'ab_mcp_sync_run_interrupted' );
		self::assertStringContainsString( '(a run of the way back)', $refused );
		self::assertStringContainsString( 'leads it on', $refused );
		// The request that read the run as open goes on: the boundary finds
		// the run interrupted under the lock and writes nothing.
		self::assertStringContainsString( 'is interrupted now', self::refused( AB_MCP_Sync_Engine::next( $read, null ), 'ab_mcp_sync_run_state' ) );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $r, $s3 )['state'] );
		self::assertSame( $staging[ $name_of[ $live( $s3 ) ] ], self::row_a( $live( $s3 ) )['post_content'], 'Nothing written.' );
		// Way (b): plan and token on the run of the way back lead it on.
		$args    = array( 'action' => 'plan', 'run_id' => $r );
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['preview']['same_run'] );
		self::assertSame( array( 'stays', 'back where own' ), array_column( $preview['preview']['steps'], 'will' ) );
		$led = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $led, is_wp_error( $led ) ? $led->get_error_message() : '' );
		self::assertSame( 'reverting', $led['state'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Run::step( $r, $s2 )['state'], 'The interrupted step stays, unclear.' );
		self::assertStringContainsString( 'nothing of it is put back again', AB_MCP_Sync_Run::step( $r, $s2 )['result']['message'] );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $r, $s3 )['state'], 'The step still planned goes back in its turn.' );
		self::assertSame( 1, $led['counts']['planned'] );
		$pair_2 = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $live( $s2 ) );
		self::assertSame( 'unclear', $pair_2['state'], 'The pair of the interrupted step.' );
		$third = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $r ) );
		self::assertSame( 'done', $third['step']['state'], 'The third object back.' );
		self::assertSame( 'closed_findings', $third['state'], json_encode( $third ) );
		self::assertSame( 1, $third['counts']['unclear'] );
		self::assertSame( $before[ $name_of[ $back_1 ] ], self::row_a( $back_1 )['post_content'] );
		self::assertSame( $before[ $name_of[ $live( $s3 ) ] ], self::row_a( $live( $s3 ) )['post_content'] );
		self::assertSame( $staging[ $name_of[ $live( $s2 ) ] ], self::row_a( $live( $s2 ) )['post_content'], 'The interrupted step: nothing put back again.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The site is free.' );
		// Way (a): another run of the way back (the object of the third step,
		// back on this site and still changed on staging, pushed again; the
		// object of the interrupted step has an unclear pair and is not planned
		// until a person aligns it), interrupted, closed as checked by a person
		// (close_checked(); the pair of its begun step unclear).
		$again   = $live( $s3 );
		$planned = self::planned( array( $name_of[ $again ] ) );
		$push_2  = (int) self::begun( $planned['args'] )['run_id'];
		self::assertSame( 'closed_done', self::finish( $push_2 )['state'] );
		self::assertSame( 'active', AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $again )['state'] );
		$r2 = (int) self::revert( $push_2 )['run_id'];
		$s  = null;
		foreach ( AB_MCP_Sync_Run::steps( $r2 ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$s = (int) $step['seq'];
			}
		}
		self::assertTrue( AB_MCP_Sync_Run::update_step( $r2, $s, array( 'state' => 'begun' ), 'planned' ) );
		self::assertSame( 'interrupted', self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => $r2 ) )['state'] );
		$closed = AB_MCP_Sync_Run::close_checked( $r2, self::admin(), true );
		self::assertIsArray( $closed, is_wp_error( $closed ) ? $closed->get_error_message() : '' );
		self::assertSame( 'closed_checked', $closed['state'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Run::step( $r2, $s )['state'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $again )['state'], 'The pair of the step taken back, unclear.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'open_one is free.' );
		self::assertSame( 'open', self::begun( self::planned( array( $name_of[ $back_1 ] ) )['args'] )['state'], 'A new run begins (the first object, back here and still changed on staging).' );
	}

	public function testTheWayBackOfARunDoesNotBeginBesideAStepBeingWrittenNorOnAPlanTheRunHasLeftBehind(): void {
		// GitHub Codex round 3 on free#137 (P1): between plan() and the
		// transaction of begin() a concurrent next could begin a write step; the
		// run still open, the transition succeeded, the step was marked unclear
		// though the plan did not take it back, and the writer's journal
		// updates failed. Now begin() runs under the lock of the write boundary
		// for the whole call (a step being written holds it: refused as busy,
		// call again, the run as it was), settles the run under it (a step
		// begun there is one a request that ended left: the run is interrupted,
		// the plan confirmed for the open run refused, plan again), and checks
		// the plan confirmed against the run as it is under the lock (a step
		// wrote in between: refused, plan again, the run as it was).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$planned = self::planned( array( 'contact', 'about' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The first page.' );
		$third = null;
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] && 'planned' === $step['state'] ) {
				$third = (int) $step['seq'];
			}
		}
		self::assertNotNull( $third, 'The second page is still planned.' );
		$args  = array( 'action' => 'plan', 'run_id' => $run_id );
		$begin = new \ReflectionMethod( \AB_MCP_Sync_Revert::class, 'begin' );
		$unchanged = static function ( string $when ) use ( $run_id, $third ): void {
			$run = AB_MCP_Sync_Run::get( $run_id );
			self::assertSame( 'open', $run['state'], $when );
			foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
				self::assertNotSame( 'revert', $step['op'], $when . ': no step of the way back.' );
				self::assertNotSame( 'unclear', $step['state'], $when . ': nothing marked unclear.' );
				self::assertNotSame( 'skipped', $step['state'], $when . ': nothing skipped.' );
			}
		};
		// 1. The plan made; then another request begins the write step and
		// holds the lock of the boundary: refused as busy.
		$plan = \AB_MCP_Sync_Revert::plan( $args );
		self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		self::assertCount( 1, $plan['items'] );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $third, array( 'state' => 'begun' ), 'planned' ) );
		update_option( \AB_MCP_Change_Lock::OPTION, time() );
		self::assertTrue( AB_MCP_Sync_Run::lock_fresh() );
		$refused = $begin->invoke( null, $plan, $args );
		self::assertStringContainsString( 'The lock of the write boundary is held', self::refused( $refused, 'ab_mcp_sync_run_busy' ) );
		self::assertSame( 'begun', AB_MCP_Sync_Run::step( $run_id, $third )['state'], 'The step being written is left to its writer.' );
		$unchanged( 'busy' );
		// 2. The lock given back, the step still begun (its request did not
		// answer): under the lock of the call it is a step a request that
		// ended left, so the run is settled as interrupted there, and the plan
		// confirmed for the open run is refused (plan again: the way back of
		// the interrupted run marks the step unclear). Before, begin() refused
		// the step as begun and left the settling to a status call.
		delete_option( \AB_MCP_Change_Lock::OPTION );
		$refused = $begin->invoke( null, $plan, $args );
		self::assertStringContainsString( 'was open when the way back was planned and is interrupted now', self::refused( $refused, 'ab_mcp_sync_revert_changed' ) );
		self::assertSame( 'interrupted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 'begun', AB_MCP_Sync_Run::step( $run_id, $third )['state'], 'Nothing of the way back began.' );
		// For the third case the run as before the step began (put back by the test).
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'interrupted', 'open' ) );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $third, array( 'state' => 'planned' ), 'begun' ) );
		$unchanged( 'begun' );
		// 3. The plan made; then the write step runs to its end: the plan
		// confirmed is not the run as it is, refused; planned anew, the way
		// back takes both steps back.
		$plan = \AB_MCP_Sync_Revert::plan( $args );
		self::assertIsArray( $plan );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The second page, written in between.' );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'] );
		$refused = $begin->invoke( null, $plan, $args );
		self::assertStringContainsString( 'the run changed while it was planned', self::refused( $refused, 'ab_mcp_sync_revert_changed' ) );
		$unchanged( 'changed' );
		self::assertFalse( \AB_MCP_Change_Lock::held(), 'The lock given back in every way.' );
		$begun = self::revert( $run_id );
		self::assertSame( 'reverting', $begun['state'] );
		self::assertCount( 2, array_filter( $begun['steps'], static fn( array $s ): bool => 'revert' === $s['op'] ) );
		self::assertSame( 'closed_reverted', self::revert_all( $run_id )['state'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'] );
	}

	/**
	 * What a call that changes a run may change, read past every cache: the
	 * run and its steps as rows, the bookings of the store, the groups of the
	 * backups with their files, and the rows of the pages named.
	 */
	private static function untouched( int $run_id, array $pages ): array {
		global $wpdb;
		$runs     = AB_MCP_Sync_Schema::table( 'runs' );
		$steps    = AB_MCP_Sync_Schema::table( 'steps' );
		$bookings = \AB_MCP_Store_Budget::bookings();
		$groups   = AB_MCP_Protected_Store::groups( 'backups' );
		$backups  = array();
		foreach ( is_array( $groups ) ? $groups : array() as $group ) {
			$backups[ (string) $group['gid'] ] = array( $group, AB_MCP_Protected_Store::files( 'backups', (string) $group['gid'] ) );
		}
		$rows = array();
		foreach ( $pages as $id ) {
			$rows[ (int) $id ] = self::row_a( (int) $id );
		}
		return array(
			'run'      => $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$runs` WHERE run_id = %d", $run_id ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'steps'    => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$steps` WHERE run_id = %d ORDER BY seq", $run_id ), ARRAY_A ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'bookings' => is_wp_error( $bookings ) ? $bookings->get_error_code() : $bookings,
			'backups'  => is_wp_error( $groups ) ? $groups->get_error_code() : $backups,
			'pages'    => $rows,
		);
	}

	public function testAnInterruptedWayBackOfTheSameRunIsLedOnWithTheTokenAndTheSiteIsFreeAfterwards(): void {
		// GitHub Codex round 6 on free#137 (P1, revert:212): the way back of a
		// run that was not closed runs in the same run, of the type push. A
		// request that ended inside one of its steps left the run interrupted;
		// wp_site_revert action=plan planned a new way back for it, found every
		// write step taken back already (the steps of the way back name them)
		// and refused, and neither next nor abort takes an interrupted run, so
		// it held the site. Way (b) of decision 18 is one way for every
		// interrupted run now (the decision of 07.11.2026 evening, Variante A):
		// where its way back has begun, exactly that way back is led on, of
		// either type: the step the interruption left begun stays unclear
		// (nothing of it is put back again), the steps still planned go back
		// one by one, no step is added; then the run closes with findings and
		// names the step that stayed, and the site is free.
		self::pair();
		$before  = array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' );
		$staging = array( 'contact' => 'Write to us on staging.', 'about' => 'About us, on staging.', 'team' => 'Our team, on staging.' );
		$a       = self::pages_on_a( $before );
		$b       = self::pages_on_b( $before );
		self::paired( self::staged() );
		foreach ( $staging as $name => $content ) {
			self::change_on_b( $b[ $name ], $name, $content );
		}
		$planned = self::planned( array( 'contact', 'about', 'team' ) );
		$run_id  = (int) self::begun( $planned['args'] )['run_id'];
		for ( $i = 0; $i < 4; $i++ ) {
			self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check and the three pages.' );
		}
		// The way back of the same run: it is open (the caches and the check
		// of the run still planned), so it stays a run of the type push.
		$begun = self::revert( $run_id );
		self::assertTrue( $begun['same_run'] );
		self::assertSame( $run_id, (int) $begun['run_id'] );
		self::assertSame( 'push', $begun['type'] );
		self::assertSame( 'reverting', $begun['state'] );
		$seqs    = array();
		$objects = array();
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$seqs[ (int) $step['parts']['forward_seq'] ] = (int) $step['seq'];
			} elseif ( 'write' === $step['op'] ) {
				$objects[ (int) $step['seq'] ] = (int) $step['parts']['object']['live_ref'];
			}
		}
		// In the order the way back runs them, from the last step of the
		// run to the first (branch 9, Codex round 1, B4).
		asort( $seqs );
		self::assertCount( 3, $seqs );
		list( $s1, $s2, $s3 ) = array_values( $seqs );
		$live    = static fn( int $seq ): int => $objects[ array_search( $seq, $seqs, true ) ];
		$name_of = array_flip( array_map( 'intval', $a ) );
		self::assertSame( 'done', self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) )['step']['state'], 'The first object back.' );
		self::assertSame( $before[ $name_of[ $live( $s1 ) ] ], self::row_a( $live( $s1 ) )['post_content'] );
		// The second step of the way back in a process of its own that exits
		// once its row went back (wp_update_post() fires wp_insert_post after
		// its UPDATE): the step stays begun, the shutdown gives the lock back.
		try {
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'revert', 'args' => array( 'action' => 'next', 'run_id' => $run_id ), 'exit_at' => 'wp_insert_post' ) ) );
			self::fail( 'The process exits inside the step of the way back.' );
		} catch ( RuntimeException $e ) {
			self::assertStringContainsString( 'gave no JSON', $e->getMessage() );
		}
		AB_MCP_Protected_Store::forget();
		self::assertSame( 'begun', AB_MCP_Sync_Run::step( $run_id, $s2 )['state'] );
		self::assertSame( 'reverting', AB_MCP_Sync_Run::get( $run_id )['state'], 'Nothing has settled it yet.' );
		self::assertFalse( AB_MCP_Sync_Run::lock_fresh(), 'The shutdown of the process gave the lock back.' );
		$left = self::row_a( $live( $s2 ) )['post_content'];
		// The first call after it changes the run: under its own lock it finds
		// the step a request that ended left begun, settles the run as
		// interrupted (no status call before) and names the way that goes.
		$refused = self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) ), 'ab_mcp_sync_run_interrupted' );
		self::assertStringContainsString( '(on its way back)', $refused );
		self::assertStringContainsString( 'wp_site_revert action=plan with this run_id leads it on', $refused );
		self::assertSame( 'interrupted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $run_id, $s3 )['state'], 'Nothing of the way back ran.' );
		$status = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertSame( 'interrupted', $status['state'] );
		self::assertStringContainsString( 'closes it as checked', $status['next'] );
		self::assertStringContainsString( 'wp_site_revert action=plan with this run_id leads it on', $status['next'], 'Way (b) for the way back of the same run.' );
		self::assertStringContainsString( 'leads it on', self::refused( self::next( $run_id ), 'ab_mcp_sync_run_interrupted' ) );
		// Way (b): plan and token on the run lead exactly its way back on;
		// steps is not taken (no step is added).
		$args    = array( 'action' => 'plan', 'run_id' => $run_id );
		self::refused( self::gated( 'wp_site_revert', $args + array( 'steps' => array( 2 ) ) ), 'ab_mcp_sync_revert_steps' );
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['preview']['same_run'] );
		self::assertSame( array( 'stays', 'back where own' ), array_column( $preview['preview']['steps'], 'will' ) );
		$led = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $led, is_wp_error( $led ) ? $led->get_error_message() : '' );
		self::assertSame( 'reverting', $led['state'] );
		self::assertSame( 'push', $led['type'] );
		self::assertCount( 3, array_filter( $led['steps'], static fn( array $s ): bool => 'revert' === $s['op'] ), 'No step of the way back added.' );
		self::assertSame( 1, $led['counts']['planned'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Run::step( $run_id, $s2 )['state'], 'The interrupted step stays, unclear.' );
		self::assertStringContainsString( 'nothing of it is put back again', AB_MCP_Sync_Run::step( $run_id, $s2 )['result']['message'] );
		$source = AB_MCP_Sync_Anchor::active()['source_id'];
		self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( $source, 'post', (string) $live( $s2 ) )['state'], 'The pair of the interrupted step.' );
		$third = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) );
		self::assertIsArray( $third, is_wp_error( $third ) ? $third->get_error_message() : '' );
		self::assertSame( 'done', $third['step']['state'], 'The third object back.' );
		self::assertSame( 'closed_findings', $third['state'], json_encode( $third ) );
		self::assertSame( 1, $third['counts']['unclear'] );
		self::assertStringContainsString( sprintf( 'Step %d of the way back stayed as it is', $s2 ), $third['next'], 'The close names what stayed.' );
		self::assertSame( $before[ $name_of[ $live( $s1 ) ] ], self::row_a( $live( $s1 ) )['post_content'] );
		self::assertSame( $before[ $name_of[ $live( $s3 ) ] ], self::row_a( $live( $s3 ) )['post_content'] );
		self::assertSame( $left, self::row_a( $live( $s2 ) )['post_content'], 'The interrupted step: as its request left it, nothing put back again.' );
		self::assertSame( 'active', AB_MCP_Sync_Pairs::find_live( $source, 'post', (string) $live( $s3 ) )['state'] );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The site is free.' );
		self::assertSame( 'open', self::begun( self::planned( array( $name_of[ $live( $s1 ) ] ) )['args'] )['state'], 'A new run begins (the first object, back here and still changed on staging).' );
	}

	public function testARunCallWhoseLockCannotBeTakenSaysTheDatabaseError(): void {
		// T27 of part 2a of the lock for changes (A3): the database refuses
		// the lock (the first reading of its row in claim() fails, as in T24
		// of ChangeLockTest). 1. A call that changes the run, through
		// under_lock() (wp_site_push next): the code of take() with what does
		// not happen before its sentence, not the sentence of a lock another
		// request holds; nothing changed. under_lock() itself gives the error
		// of the database in the data of its answer (db_error; the answer of
		// a tool carries none), and what was to run under it does not run.
		// 2. A reading call through settle() with a step begun: its error
		// comes back, not 'running'; nothing changed. Without the fault each
		// call goes.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$run_id = (int) self::begun( self::planned( array( 'contact', 'about' ) )['args'] )['run_id'];
		$pages  = array( (int) $a['contact'], (int) $a['about'] );
		$failed = static function ( callable $call ) {
			global $wpdb;
			add_filter(
				'query',
				static function ( $sql ) {
					return 0 === strpos( (string) $sql, 'SELECT option_id, option_value FROM ' ) && false !== strpos( (string) $sql, \AB_MCP_Change_Lock::OPTION ) ? 'SPOILT ' . $sql : $sql;
				}
			);
			$quiet = $wpdb->suppress_errors( true );
			try {
				return $call();
			} finally {
				$wpdb->suppress_errors( $quiet );
				remove_all_filters( 'query' );
			}
		};
		$was  = self::untouched( $run_id, $pages );
		$text = self::refused( $failed( static fn() => self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) ) ), 'ab_mcp_change_failed' );
		self::assertStringStartsWith( sprintf( 'Run %d takes no step. Not started: the database refused a read or write of AlphaBridge\'s lock', $run_id ), $text );
		self::assertStringNotContainsString( 'The lock of the write boundary is held', $text );
		self::assertSame( $was, self::untouched( $run_id, $pages ), '1: nothing changed.' );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
		$ran  = false;
		$lock = $failed(
			static function () use ( $run_id, &$ran ) {
				return AB_MCP_Sync_Run::under_lock(
					static function () use ( &$ran ) {
						$ran = true;
					},
					sprintf( 'Run %d takes no step.', $run_id )
				);
			}
		);
		self::refused( $lock, 'ab_mcp_change_failed' );
		self::assertStringContainsString( 'SPOILT', (string) ( $lock->get_error_data()['db_error'] ?? '' ), '1: under_lock() gives the error of the database in its data.' );
		self::assertFalse( $ran, '1: what was to run under the lock did not run.' );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], '1: without the fault the call goes (the check).' );
		$seq = 0;
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] && 'planned' === $step['state'] ) {
				$seq = (int) $step['seq'];
				break;
			}
		}
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' ) );
		$was     = self::untouched( $run_id, $pages );
		$settled = $failed( static fn() => AB_MCP_Sync_Run::settle( AB_MCP_Sync_Run::get( $run_id ) ) );
		self::assertStringStartsWith( 'Not started: the database refused a read or write', self::refused( $settled, 'ab_mcp_change_failed' ), '2: the error comes back, not running.' );
		self::assertSame( $was, self::untouched( $run_id, $pages ), '2: the run and its steps as they were.' );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
		$settled = AB_MCP_Sync_Run::settle( AB_MCP_Sync_Run::get( $run_id ) );
		self::assertIsArray( $settled, is_wp_error( $settled ) ? $settled->get_error_message() : '' );
		self::assertSame( 'interrupted', $settled['state'], '2: without the fault, the step a request that ended left.' );
		self::assertArrayNotHasKey( 'running', $settled );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
	}

	public function testACallThatChangesARunIsRefusedAsBusyWithoutAnyChangeWhileAnotherRequestHoldsTheLock(): void {
		// GitHub Codex rounds 3, 4 and 6 on free#137 found one change of a run
		// outside the lock each (the begin of the way back, the abort, the
		// close of the way back beside its last step). Now every call of
		// wp_site_push and wp_site_revert that can change a run takes the lock
		// of the write boundary at its start and holds it to its answer (the
		// decision of 07.11.2026 evening, Variante A): another request holding
		// it (a row of the lock with another owner) refuses next, abort, plan
		// with the token and the close of the way back as busy, and nothing of
		// the run, its steps, the bookings and the backups changes; once it is
		// free, each goes.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$planned = self::planned( array( 'contact', 'about' ) );
		$run_id  = (int) self::begun( $planned['args'] )['run_id'];
		$pages   = array( (int) $a['contact'], (int) $a['about'] );
		$revert  = array( 'action' => 'plan', 'run_id' => $run_id );
		$busy    = function ( string $when, bool $wrote ) use ( $run_id, $pages, $revert ): void {
			update_option( \AB_MCP_Change_Lock::OPTION, time() );
			$was = self::untouched( $run_id, $pages );
			foreach ( array( 'next' => array( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run_id ) ), 'abort' => array( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run_id ) ) ) as $what => $call ) {
				$text = self::refused( self::gated( $call[0], $call[1] ), 'ab_mcp_sync_run_busy' );
				self::assertStringContainsString( 'The lock of the write boundary is held', $text, "$when: $what" );
				self::assertStringContainsString( 'Call again', $text, "$when: $what" );
			}
			// The engine takes the lock itself as well (a request that reached it).
			self::refused( AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ), null ), 'ab_mcp_sync_run_busy' );
			self::refused( AB_MCP_Sync_Engine::abort( AB_MCP_Sync_Run::get( $run_id ) ), 'ab_mcp_sync_run_busy' );
			if ( $wrote ) {
				// The way back of the same run planned (a step wrote), its token refused as busy.
				$preview = self::gated( 'wp_site_revert', $revert );
				self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
				self::refused( self::gated( 'wp_site_revert', $revert + array( 'confirm_token' => $preview['confirm_token'] ) ), 'ab_mcp_sync_run_busy' );
			}
			self::assertSame( $was, self::untouched( $run_id, $pages ), "$when: nothing changed." );
			self::assertFalse( \AB_MCP_Change_Lock::held(), "$when: nothing is held." );
			delete_option( \AB_MCP_Change_Lock::OPTION );
		};
		// The check before the first write planned (before, it booked the
		// store for the run before it asked the lock), then a write step.
		$busy( 'the check', false );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check, once the lock is free.' );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The first page.' );
		$busy( 'a write step', true );
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The second page, once the lock is free.' );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'] );
		// The way back of the same run begins once the lock is free; its
		// first step goes back.
		$begun = self::revert( $run_id );
		self::assertSame( 'reverting', $begun['state'] );
		$reverts = array_values( array_filter( $begun['steps'], static fn( array $s ): bool => 'revert' === $s['op'] ) );
		self::assertCount( 2, $reverts );
		self::assertSame( 'done', self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) )['step']['state'] );
		$seq = (int) $reverts[1]['seq'];
		// Its last step being put back by another request (begun, the lock
		// held): a request that read the run before (reverting) reaches the
		// close of the way back. Before, pick() found no step planned and
		// close_revert() closed the run beside the step, gave its booking back
		// and cleaned up without the lock (GitHub Codex round 6, P1, engine:162).
		$read = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'reverting', $read['state'] );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' ) );
		update_option( \AB_MCP_Change_Lock::OPTION, time() );
		$was = self::untouched( $run_id, $pages );
		self::assertStringContainsString( 'The lock of the write boundary is held', self::refused( AB_MCP_Sync_Engine::next( $read, null ), 'ab_mcp_sync_run_busy' ) );
		self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) ), 'ab_mcp_sync_run_busy' );
		self::assertSame( $was, self::untouched( $run_id, $pages ), 'The close of the way back: nothing changed.' );
		$status = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertSame( 'reverting', $status['state'], 'A step begun under a lock another request holds is not interrupted.' );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		// The close itself, reached under a lock with a step of the way back
		// still begun (its own call, here): refused, nothing closed.
		$close = new \ReflectionMethod( AB_MCP_Sync_Engine::class, 'close_revert' );
		$kept  = AB_MCP_Sync_Run::under_lock( static fn() => $close->invoke( null, AB_MCP_Sync_Run::get( $run_id ) ), 'The test' );
		self::assertStringContainsString( sprintf( 'its step %d is begun', $seq ), self::refused( $kept, 'ab_mcp_sync_run_state' ) );
		self::assertSame( 'reverting', AB_MCP_Sync_Run::get( $run_id )['state'] );
		// The other request answered (its step as it was before it began, for
		// the test) and gave the lock back: the way back goes and closes.
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'planned' ), 'begun' ) );
		$back = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) );
		self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'] );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
	}

	public function testADelayedCallWithAnOldReadOfTheRunWritesNothingAfterAnAbortOrAfterTheWayBackClosed(): void {
		// The run is read once, under the lock of the call, before anything is
		// decided (the one place of still(); the decision of 07.11.2026
		// evening, Variante A): a request that read the run before another
		// call aborted it, or before its way back closed, finds it moved and
		// writes nothing. Before, only the boundaries read the run again; the
		// check before the first write booked the store for an aborted run and
		// marked itself done.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run_id  = (int) self::begun( $planned['args'] )['run_id'];
		$pages   = array( (int) $a['contact'] );
		$read    = AB_MCP_Sync_Run::get( $run_id );
		self::assertSame( 'open', $read['state'] );
		self::assertSame( 'closed_aborted', self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run_id ) )['state'] );
		$was  = self::untouched( $run_id, $pages );
		$text = self::refused( AB_MCP_Sync_Engine::next( $read, null ), 'ab_mcp_sync_run_state' );
		self::assertStringContainsString( 'was open when this call read it and is closed_aborted now', $text );
		self::assertStringContainsString( 'nothing was written', $text );
		self::assertSame( $was, self::untouched( $run_id, $pages ), 'After the abort: the check not run, nothing booked.' );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $run_id, 1 )['state'] );
		// The way back of a second run, read while it was reverting, closed in
		// between: the delayed next and abort write nothing.
		$second = (int) self::begun( self::planned( array( 'contact' ) )['args'] )['run_id'];
		self::assertSame( 'done', self::next( $second )['step']['state'], 'The check.' );
		self::assertSame( 'done', self::next( $second )['step']['state'], 'The page.' );
		self::assertSame( 'reverting', self::revert( $second )['state'] );
		$read = AB_MCP_Sync_Run::get( $second );
		self::assertSame( 'closed_reverted', self::revert_all( $second )['state'] );
		$was = self::untouched( $second, $pages );
		self::assertStringContainsString( 'was reverting when this call read it and is closed_reverted now', self::refused( AB_MCP_Sync_Engine::next( $read, null ), 'ab_mcp_sync_run_state' ) );
		self::refused( AB_MCP_Sync_Engine::abort( $read ), 'ab_mcp_sync_run_state' );
		self::assertSame( $was, self::untouched( $second, $pages ), 'After the close of the way back: nothing changed.' );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
	}

	public function testARecordOfTheRunThatDoesNotReadBackIsDecidedOnByNoCall(): void {
		// GitHub Codex round 8 on free#137 (P2), the side that fails closed:
		// the records of a run are read through AB_MCP_Sync_Canon::decode()
		// (AB_MCP_Sync_Run::records()), so bytes come back as bytes; a record
		// whose marker does not read back (no writer of this version stores
		// one; here written by SQL) is read as absent and named in unread, and
		// no call decides on it: the plan of the way back refuses a step whose
		// journal does not read back, with the way (the other steps); a call
		// that changes the run refuses a run whose plan does not read back.
		// Nothing is written.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$run_id = (int) self::begun( self::planned( array( 'contact', 'about' ) )['args'] )['run_id'];
		for ( $i = 0; $i < 3; $i++ ) {
			self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check and the two pages.' );
		}
		$writes = array();
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$writes[] = (int) $step['seq'];
			}
		}
		list( $w1, $w2 ) = $writes;
		global $wpdb;
		$steps = AB_MCP_Sync_Schema::table( 'steps' );
		$runs  = AB_MCP_Sync_Schema::table( 'runs' );
		// The journal of the first page: a marker of bytes that are UTF-8 after all.
		self::assertSame( 1, $wpdb->update( $steps, array( 'parts' => '{"object":{"~b":"YWJj"}}' ), array( 'run_id' => $run_id, 'seq' => $w1 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( array( 'parts' ), AB_MCP_Sync_Run::step( $run_id, $w1 )['unread'] );
		self::assertSame( array( 'parts' ), self::step( self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) ), $w1 )['unread'], 'The status names it.' );
		$text = self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run_id ) ), 'ab_mcp_sync_revert_unread' );
		self::assertStringStartsWith( sprintf( 'The record of step %1$d of run %2$d (parts) does not read back as it was written', $w1, $run_id ), $text, 'The one reader names the step.' );
		self::assertStringEndsWith( sprintf( 'pass steps without %d.', $w1 ), $text, 'The way.' );
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run_id, 'steps' => array( $w2 ) ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( array( $w2 ), array_column( $preview['preview']['steps'], 'seq' ), 'The other step that wrote is planned.' );
		// The plan of the run: a float marker, which no plan carries.
		$plan = (string) $wpdb->get_var( $wpdb->prepare( "SELECT plan FROM `$runs` WHERE run_id = %d", $run_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( 1, $wpdb->update( $runs, array( 'plan' => '{"objects":{"~f":"000000000000f03f"}}' ), array( 'run_id' => $run_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$was = self::untouched( $run_id, array( (int) $a['contact'], (int) $a['about'] ) );
		unset( $was['run'] );
		$text = self::refused( self::next( $run_id ), 'ab_mcp_sync_run_unread' );
		self::assertStringContainsString( 'its record (plan) does not read back as it was written', $text );
		$now = self::untouched( $run_id, array( (int) $a['contact'], (int) $a['about'] ) );
		unset( $now['run'] );
		self::assertSame( $was, $now, 'Nothing of the steps, the bookings, the backups or the pages changed.' );
		self::assertSame( 1, $wpdb->update( $runs, array( 'plan' => $plan ), array( 'run_id' => $run_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'With its plan read back, the run goes on (the caches).' );
	}

	/**
	 * Prüft: the one reader of the way back (AB_MCP_Sync_Run::wrote(),
	 * belege/z5r-leser-zettel.md S1 to S7; skeptic E1b, B1) on records that
	 * do not read back (written by SQL with a marker no writer stores): the
	 * plan of a run whose budget does not read refuses without the way over
	 * steps and without a word of plugins or themes, and the step of its way
	 * back stays planned (S1, C3); a closed run of the way back whose plan
	 * does not read refuses the plan of the run it takes back, not that of a
	 * run made after it (S2, F4 B); a step of a way back, closed or of the
	 * same run, whose entry does not read refuses the plan, and read again
	 * it is taken back already (S3); the continuation of an interrupted way
	 * back refuses with nothing written (S5); a step of the way back whose
	 * entry, or the journal of the step it takes back, does not read fails
	 * with the sentence of the reader, nothing put back, and the run goes on
	 * (S6, F2 B); way (a) refuses before anything is written, the pair
	 * active (S7); where only a step still planned does not read back, way
	 * (a) closes the run as checked, that step stays planned, and the way
	 * back of the run that wrote plans its step again: planned in a closed
	 * run, it took nothing back, whatever its entry (G-5-23; Codex R3 H1 of
	 * branch 9). The close of that way back names the failed step and
	 * no pair as unclear; its pair stays active (G2, closed_note()).
	 * Sonst: a step could go back a second time, a step of the way back
	 * would end with a wrong reason or be read as empty, way (a) would close
	 * a run with a pair left active, or keep a run open (and with it every
	 * new run of the site) on a step that put nothing back, or end that step
	 * as if it went back, the way back of the run that wrote would read its
	 * record as none, and the close would call the pair of a failed step
	 * unclear.
	 */
	#[DataProvider( 'way_back_unread' )]
	public function testAWayBackOnRecordsThatDoNotReadBackIsRefusedAndNoStepGoesBackTwice( string $case ): void {
		global $wpdb;
		$runs  = AB_MCP_Sync_Schema::table( 'runs' );
		$steps = AB_MCP_Sync_Schema::table( 'steps' );
		$float = '{"x":{"~f":"000000000000f03f"}}';
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$r1 = (int) self::begun( self::planned( array( 'contact', 'about' ) )['args'] )['run_id'];
		self::probe_ok();
		$pages = array( (int) $a['contact'], (int) $a['about'] );
		$plan  = static fn( int $run_id, array $more = array() ) => self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run_id ) + $more );
		$spoil = static function ( string $table, array $where, string $field, string $bytes ) use ( $wpdb ): void {
			self::assertSame( 1, $wpdb->update( $table, array( $field => $bytes ), $where ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};
		if ( 'the way back of the same run' === $case ) {
			self::assertSame( 'done', self::next( $r1 )['step']['state'], 'The check.' );
			self::assertSame( 'done', self::next( $r1 )['step']['state'], 'The first page.' );
			self::assertSame( 'closed_reverted', self::revert_all( (int) self::revert( $r1 )['run_id'] )['state'] );
			$own = array_key_first( self::backs( $r1 ) );
			$spoil( $steps, array( 'run_id' => $r1, 'seq' => $own ), 'parts', $float );
			self::assertStringStartsWith( sprintf( 'The record of step %1$d of run %2$d (parts) does not read back', $own, $r1 ), self::refused( $plan( $r1 ), 'ab_mcp_sync_revert_unread' ), 'S3: the way back of the same run counts.' );
			return;
		}
		self::assertSame( 'closed_done', self::finish( $r1 )['state'] );
		if ( 'budget, plan' === $case ) {
			$spoil( $runs, array( 'run_id' => $r1 ), 'budget', $float );
			$says = self::refused( $plan( $r1 ), 'ab_mcp_sync_run_unread' );
			self::assertStringStartsWith( sprintf( 'The record of run %d (budget) does not read back as it was written', $r1 ), $says );
			self::assertStringNotContainsString( 'plugins or themes', $says, 'C3: nothing is claimed of the code.' );
			self::assertStringNotContainsString( 'pass steps without', $says, 'A run names no way over steps.' );
			return;
		}
		$r2   = (int) self::revert( $r1 )['run_id'];
		$back = self::backs( $r2 );
		self::assertCount( 2, $back );
		list( $s1, $s2 ) = array_keys( $back );
		$live = (int) AB_MCP_Sync_Run::step( $r1, $back[ $s1 ] )['parts']['object']['live_ref'];
		$was  = self::row_a( $live )['post_content'];
		$pair = static fn(): string => AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $live )['state'];
		if ( in_array( $case, array( 'budget, next', 'entry, next', 'journal of the step it takes back, next' ), true ) ) {
			if ( 'budget, next' === $case ) {
				$spoil( $runs, array( 'run_id' => $r1 ), 'budget', $float );
				self::assertStringStartsWith( sprintf( 'The record of run %d (budget) does not read back', $r1 ), self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $r2 ) ), 'ab_mcp_sync_run_unread' ) );
				self::assertSame( 'planned', AB_MCP_Sync_Run::step( $r2, $s1 )['state'], 'S1: the step stays planned.' );
				self::assertSame( $was, self::row_a( $live )['post_content'] );
				return;
			}
			$named = 'entry, next' === $case ? array( $s1, $r2 ) : array( $back[ $s1 ], $r1 );
			$spoil( $steps, array( 'run_id' => $named[1], 'seq' => $named[0] ), 'parts', 'entry, next' === $case ? $float : '{"object":{"~b":"YWJj"}}' );
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $r2 ) );
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_code() . ': ' . $answer->get_error_message() : '' );
			self::assertSame( 'failed', AB_MCP_Sync_Run::step( $r2, $s1 )['state'], 'F2 B: the step fails.' );
			self::assertStringStartsWith( vsprintf( 'Not written: The record of step %1$d of run %2$d (parts) does not read back as it was written', $named ), AB_MCP_Sync_Run::step( $r2, $s1 )['result']['message'], 'With the sentence of the reader.' );
			self::assertSame( $was, self::row_a( $live )['post_content'], 'Nothing is put back.' );
			$closed = self::revert_all( $r2 );
			self::assertSame( 'closed_findings', $closed['state'], 'The run went on with the next step.' );
			self::assertSame( 'done', AB_MCP_Sync_Run::step( $r2, $s2 )['state'] );
			self::assertStringContainsString( sprintf( 'Step %d of the way back stayed as it is (failed).', $s1 ), (string) $closed['next'] );
			self::assertStringNotContainsString( 'pairs are unclear', (string) $closed['next'], 'G2: the close names no pair as unclear.' );
			self::assertSame( 'active', $pair(), 'The pair of the failed step stays as it was.' );
			return;
		}
		if ( in_array( $case, array( 'entry, continue', 'entry, way (a)', 'planned entry, way (a)' ), true ) ) {
			// The first step of the way back begun by a call that ended
			// without its end: the run of the way back is interrupted on it.
			self::assertTrue( AB_MCP_Sync_Run::update_step( $r2, $s1, array( 'state' => 'begun' ), 'planned' ) );
			self::assertSame( 'interrupted', self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => $r2 ) )['state'] );
			$spoil( $steps, array( 'run_id' => $r2, 'seq' => 'entry, way (a)' === $case ? $s1 : $s2 ), 'parts', $float );
			if ( 'planned entry, way (a)' === $case ) {
				$closed = AB_MCP_Sync_Run::close_checked( $r2, self::admin(), true );
				self::assertIsArray( $closed, is_wp_error( $closed ) ? $closed->get_error_code() . ': ' . $closed->get_error_message() : '' );
				self::assertSame( 'closed_checked', $closed['state'], 'Way (a) reads the steps left begun only: it closes the run.' );
				self::assertSame( 'planned', AB_MCP_Sync_Run::step( $r2, $s2 )['state'], 'The planned step stays planned in the closed run.' );
				$again = $plan( $r1 );
				self::assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_code() . ': ' . $again->get_error_message() : '' );
				self::assertSame( array( $back[ $s2 ] ), array_column( $again['preview']['steps'], 'seq' ), 'H1: the way back of the run that wrote plans the step of the planned step again, not that of the step left unclear.' );
				return;
			}
			$before = self::untouched( $r2, $pages );
			unset( $before['run'] );
			$answer = 'entry, continue' === $case ? $plan( $r2 ) : AB_MCP_Sync_Run::close_checked( $r2, self::admin(), true );
			self::assertStringStartsWith( sprintf( 'The record of step %1$d of run %2$d (parts) does not read back', 'entry, continue' === $case ? $s2 : $s1, $r2 ), self::refused( $answer, 'ab_mcp_sync_revert_unread' ) );
			$after = self::untouched( $r2, $pages );
			unset( $after['run'] );
			self::assertSame( $before, $after, 'S5, S7: nothing of the steps, the bookings, the backups or the pages changed.' );
			self::assertSame( 'interrupted', AB_MCP_Sync_Run::get( $r2 )['state'] );
			self::assertSame( 'active', $pair(), 'S7: the pair as it was.' );
			return;
		}
		self::assertSame( 'closed_reverted', self::revert_all( $r2 )['state'] );
		if ( 'plan of the way back' === $case ) {
			// A run made after the way back (F4 B): the contact page again.
			$r3 = (int) self::begun( self::planned( array( 'contact' ) )['args'] )['run_id'];
			self::assertSame( 'closed_done', self::finish( $r3 )['state'] );
			$spoil( $runs, array( 'run_id' => $r2 ), 'plan', $float );
			self::assertStringStartsWith( sprintf( 'The record of run %d (plan) does not read back', $r2 ), self::refused( $plan( $r1 ), 'ab_mcp_sync_run_unread' ), 'S2: the way back of the run it took back.' );
			$later = $plan( $r3 );
			self::assertIsArray( $later, is_wp_error( $later ) ? $later->get_error_code() . ': ' . $later->get_error_message() : '' );
			self::assertTrue( $later['confirm_required'], 'F4 B: a run made after it is not stopped.' );
			return;
		}
		$entry = (string) $wpdb->get_var( $wpdb->prepare( "SELECT parts FROM `$steps` WHERE run_id = %d AND seq = %d", $r2, $s1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$spoil( $steps, array( 'run_id' => $r2, 'seq' => $s1 ), 'parts', $float );
		self::assertStringStartsWith( sprintf( 'The record of step %1$d of run %2$d (parts) does not read back', $s1, $r2 ), self::refused( $plan( $r1 ), 'ab_mcp_sync_revert_unread' ), 'S3: never planned a second time.' );
		$spoil( $steps, array( 'run_id' => $r2, 'seq' => $s1 ), 'parts', $entry );
		self::assertStringContainsString( 'taken back already', self::refused( $plan( $r1, array( 'steps' => array( $back[ $s1 ] ) ) ), 'ab_mcp_sync_revert_steps' ), 'Read again, it is taken back already.' );
	}

	/** The cases of the records that do not read back, one way back each. */
	public static function way_back_unread(): array {
		$cases = array( 'budget, plan', 'budget, next', 'plan of the way back', 'entry, plan again', 'the way back of the same run', 'entry, continue', 'entry, next', 'journal of the step it takes back, next', 'entry, way (a)', 'planned entry, way (a)' );
		return array_combine( $cases, array_map( static fn( string $c ): array => array( $c ), $cases ) );
	}

	/** The steps of the way back of a run, seq => the forward_seq its entry names, by seq (the order they go back). */
	private static function backs( int $run_id ): array {
		$out = array();
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$out[ (int) $step['seq'] ] = (int) $step['parts']['forward_seq'];
			}
		}
		ksort( $out );
		return $out;
	}

	/** The seq of the write step of each page of a run, by the slug of its page here. */
	private static function write_seqs( int $run_id, array $a ): array {
		$by_live = array_flip( array_map( 'intval', $a ) );
		$out     = array();
		foreach ( AB_MCP_Sync_Run::get( $run_id )['plan']['objects'] as $item ) {
			if ( isset( $item['live_ref'], $by_live[ (int) $item['live_ref'] ] ) ) {
				$out[ $by_live[ (int) $item['live_ref'] ] ] = (int) $item['seq'];
			}
		}
		return $out;
	}

	public function testAStepSavedTwiceWithTheSameValuesInOneSecondIsSavedAndAStepAnotherCallMovedIsNot(): void {
		// update_step() with the state read ($from): the database counts a row
		// whose values stay the same as not affected, so a checkpoint of the
		// journal saved twice within one second changes no row although the
		// step is in the state read; that is a save, not a move by another
		// call (GitHub Codex round 9 on free#137). The clock of the runs is
		// held at one second for the whole case, so the second save writes
		// the time of the first: no second can pass in between (before, only
		// a test that happened to save twice within one second held this).
		$t                      = time();
		AB_MCP_Sync_Run::$clock = static fn(): int => $t;
		$step                   = static fn( string $op ): array => array(
			'op'      => $op,
			'phase'   => 0,
			'depends' => array(),
		);
		$made                   = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => 'source',
				'key_id'      => 'key',
				'pair_print'  => str_repeat( 'a', 64 ),
				'report_hash' => str_repeat( 'b', 64 ),
				'plan_hash'   => str_repeat( 'c', 64 ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => $t + 3600,
			),
			array( $step( 'check' ), $step( 'write' ), $step( 'write' ) )
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		$run_id  = (int) $made['run_id'];
		$journal = array(
			'object' => array( 'kind' => 'post' ),
			'parts'  => array(
				array(
					'part'  => 'row',
					'state' => 'read',
				),
			),
		);
		foreach ( array( 1, 2, 3 ) as $seq ) {
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' ), "Step $seq begun." );
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'parts' => $journal ), 'begun' ), "Step $seq: its journal saved, a row changed." );
		}
		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'steps' );

		// (a) Step 1 saved again with the same values in the same second: the
		// UPDATE changes no row (shown by running it once more), and the
		// answer is true; the step is as it was.
		$saved   = AB_MCP_Sync_Run::step( $run_id, 1 );
		$updates = array();
		$catch   = static function ( $query ) use ( &$updates, $table ) {
			if ( 0 === strpos( (string) $query, 'UPDATE `' . $table . '`' ) ) {
				$updates[] = (string) $query;
			}
			return $query;
		};
		add_filter( 'query', $catch );
		try {
			$again = AB_MCP_Sync_Run::update_step( $run_id, 1, array( 'parts' => $journal ), 'begun' );
		} finally {
			remove_filter( 'query', $catch );
		}
		self::assertTrue( $again, is_wp_error( $again ) ? $again->get_error_message() : 'The same values saved again are a save.' );
		self::assertCount( 1, $updates, 'One UPDATE of the step.' );
		self::assertSame( 0, $wpdb->query( $updates[0] ), 'The UPDATE of the second save changes no row: the same values, the same second.' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the query update_step() made.
		self::assertSame( '', $wpdb->last_error );
		self::assertSame( $saved, AB_MCP_Sync_Run::step( $run_id, 1 ), 'The step is as it was.' );
		self::assertSame( $t, (int) $saved['time'], 'The time of the held clock.' );
		self::assertSame( 'begun', $saved['state'] );
		self::assertSame( $journal, $saved['parts'] );

		// (b) Step 2 moved by another call in between (begun to done): the
		// save from begun changes no row either, but the step is no longer
		// in the state read: refused as changed, nothing written. A step that
		// is gone is refused the same way.
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 2, array( 'state' => 'done' ), 'begun' ), 'Another call ends step 2.' );
		$moved   = AB_MCP_Sync_Run::step( $run_id, 2 );
		$changed = AB_MCP_Sync_Run::update_step( $run_id, 2, array( 'parts' => $journal ), 'begun' );
		self::assertInstanceOf( WP_Error::class, $changed );
		self::assertSame( 'ab_mcp_sync_run_changed', $changed->get_error_code() );
		self::assertStringContainsString( 'it is done now', $changed->get_error_message() );
		self::assertSame( $moved, AB_MCP_Sync_Run::step( $run_id, 2 ), 'Nothing written.' );
		$gone = AB_MCP_Sync_Run::update_step( $run_id, 4, array( 'parts' => $journal ), 'begun' );
		self::assertInstanceOf( WP_Error::class, $gone );
		self::assertSame( 'ab_mcp_sync_run_changed', $gone->get_error_code() );
		self::assertStringContainsString( 'it is gone now', $gone->get_error_message() );

		// (c) Step 3 in the state read, no row changed, but the call sets
		// another state: no save of the same values (that would leave the
		// state as read), so another call moved the step away and back in
		// between. A trigger of the database keeps the row of step 3 as it
		// is on every UPDATE (the row found, no value changed), as such a
		// call in between would leave it: a move to done is refused as
		// changed; the same state with the same journal is a save.
		$kept = AB_MCP_Sync_Run::step( $run_id, 3 );
		$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_keep_step' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( sprintf( 'CREATE TRIGGER ab_it_keep_step BEFORE UPDATE ON `%s` FOR EACH ROW BEGIN IF OLD.run_id = %d AND OLD.seq = 3 THEN SET NEW.state = OLD.state, NEW.parts = OLD.parts, NEW.result = OLD.result, NEW.pair_id = OLD.pair_id, NEW.pair_before = OLD.pair_before, NEW.time = OLD.time; END IF; END', $table, $run_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( '', $wpdb->last_error, 'The trigger is there.' );
		try {
			$other = AB_MCP_Sync_Run::update_step( $run_id, 3, array( 'state' => 'done', 'parts' => $journal ), 'begun' );
			$same  = AB_MCP_Sync_Run::update_step( $run_id, 3, array( 'state' => 'begun', 'parts' => $journal ), 'begun' );
		} finally {
			$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_keep_step' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::assertInstanceOf( WP_Error::class, $other, 'Another state with no row changed is no save of the same values.' );
		self::assertSame( 'ab_mcp_sync_run_changed', $other->get_error_code() );
		self::assertTrue( $same, is_wp_error( $same ) ? $same->get_error_message() : 'The state read, set again, is a save.' );
		self::assertSame( $kept, AB_MCP_Sync_Run::step( $run_id, 3 ), 'The trigger kept the row.' );
		self::assertSame( 'begun', $kept['state'] );
	}

	public function testAJournalThatCannotBeSavedStopsTheStepBeforeAnyFurtherMutation(): void {
		// GitHub Codex round 9 on free#137 (P2): the checkpoints of the
		// journal within a write boundary (ahead of every meta and terms call,
		// after every part read back) dropped what update_step() answered; a
		// checkpoint that could not be saved (a database error, a journal past
		// MAX_PARTS) let the step write on with a journal behind it, which a
		// request ending in the next call left stale for the way back. Now
		// every checkpoint is checked, and the boundary stops before any
		// further mutation: nothing of the object is written without its
		// journal ahead (the step failed), and once the row is written the
		// object deviated (the decision of 07.11.2026: left whole, unclear).
		// A trigger of the database refuses one checkpoint of each step.
		self::pair();
		$a     = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		$b     = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.', 'team' => 'Our team.' ) );
		$steps = array();
		foreach ( array( 'contact', 'about' ) as $name ) {
			add_post_meta( (int) $a[ $name ], 'note', 'abc' );
			$steps[] = array( 'op' => 'add_meta', 'post' => (int) $b[ $name ], 'key' => 'note', 'value' => 'abc' );
		}
		self::b( $steps );
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a );
		self::assertIsArray( $other_a );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		foreach ( array( 'contact' => 'Write to us on staging.', 'about' => 'About us, on staging.', 'team' => 'Our team, on staging.' ) as $name => $content ) {
			self::change_on_b( $b[ $name ], $name, $content );
		}
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ), array( 'op' => 'update_meta', 'post' => (int) $b['about'], 'key' => 'note', 'value' => 'def' ) ) );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$run_id = (int) self::begun( self::planned( array( 'contact', 'about', 'team', 'story' ) )['args'] )['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		$seq = self::write_seqs( $run_id, $a + array( 'story' => (string) $story_a ) );
		self::assertCount( 4, $seq );
		// The checkpoints refused: of team the journal ahead of its first part
		// (every part still unread), of contact the one after its row was read
		// back, of about the one ahead of its meta call, of story the one ahead
		// of its terms call. Only while the step is begun: its end is saved.
		global $wpdb;
		$table = AB_MCP_Sync_Schema::table( 'steps' );
		$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_refuse_save' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( sprintf( "CREATE TRIGGER ab_it_refuse_save BEFORE UPDATE ON `%s` FOR EACH ROW BEGIN IF NEW.run_id = %d AND NEW.state = 'begun' AND ( ( NEW.seq = %d AND NEW.parts LIKE '%%\"part\":\"row\",\"post\":null,\"pre\":null%%' ) OR ( NEW.seq = %d AND NEW.parts LIKE '%%\"part\":\"row\",%%\"state\":\"read\"%%' ) OR ( NEW.seq = %d AND NEW.parts LIKE '%%\"part\":\"meta:note\",\"post\":null,\"pre\":\"%%' ) OR ( NEW.seq = %d AND NEW.parts LIKE '%%\"part\":\"terms:category\",\"post\":null,\"pre\":\"%%' ) ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END", $table, $run_id, $seq['team'], $seq['contact'], $seq['about'], $seq['story'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::assertSame( '', $wpdb->last_error, 'The trigger is there.' );
		$results = array();
		try {
			for ( $i = 0; $i < 4; $i++ ) {
				$answer = self::next( $run_id );
				self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
				$results[ (int) $answer['step']['seq'] ] = $answer['step'];
			}
		} finally {
			$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_refuse_save' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		// team: nothing written, the step failed with its reason.
		self::assertSame( 'failed', $results[ $seq['team'] ]['state'] );
		self::assertStringContainsString( 'could not be written ahead of its first part', $results[ $seq['team'] ]['result']['message'] );
		self::assertSame( 'Our team.', self::row_a( (int) $a['team'] )['post_content'], 'Nothing written.' );
		// contact: the row written and read back; then nothing more.
		self::assertSame( 'unclear', $results[ $seq['contact'] ]['state'] );
		self::assertStringContainsString( 'could not be saved after the call of the part row', $results[ $seq['contact'] ]['result']['message'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		self::assertSame( array( 'abc' ), self::meta_a( (int) $a['contact'], 'note' ), 'No meta call after the checkpoint failed.' );
		// about: the row written; the meta call not made.
		self::assertSame( 'unclear', $results[ $seq['about'] ]['state'] );
		self::assertStringContainsString( 'could not be saved before the call of the part meta:note', $results[ $seq['about'] ]['result']['message'] );
		self::assertSame( array( 'abc' ), self::meta_a( (int) $a['about'], 'note' ), 'The meta call was not made.' );
		$about = array_column( $results[ $seq['about'] ]['parts']['parts'], null, 'part' );
		self::assertStringContainsString( 'so the call was not made', $about['meta:note']['note'] );
		self::assertSame( 'left', $about['row']['state'], 'The row the step wrote stays, with its value before.' );
		// story: the row written; the terms call not made.
		self::assertSame( 'unclear', $results[ $seq['story'] ]['state'] );
		self::assertStringContainsString( 'could not be saved before the call of the part terms:category', $results[ $seq['story'] ]['result']['message'] );
		self::assertSame( array( 'news' ), array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) ), 'The terms call was not made.' );
		$source = AB_MCP_Sync_Anchor::active()['source_id'];
		foreach ( array( (int) $a['contact'], (int) $a['about'], $story_a ) as $id ) {
			self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( $source, 'post', (string) $id )['state'] );
		}
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( $run_id )['state'] );
	}

	public function testAStepWhoseEndCannotBeRecordedSaysSoAndLeavesTheRunInterrupted(): void {
		// GitHub Codex round 9 on free#137 (P2), the end of a step: where its
		// record cannot be saved, the call says so (ab_mcp_sync_run_journal)
		// instead of reporting an end it did not record; the step stays begun
		// and the next call finds the run interrupted, with its two ways. The
		// same for a step of the way back. Here a trigger of the database
		// refuses the end of the write step, then of the step of the way back.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$run_id = (int) self::begun( self::planned( array( 'contact', 'about' ) )['args'] )['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		$seq   = self::write_seqs( $run_id, $a );
		$first = min( $seq );
		global $wpdb;
		$table  = AB_MCP_Sync_Schema::table( 'steps' );
		$refuse = static function ( string $when ) use ( $wpdb, $table, $run_id ): void {
			$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_refuse_end' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( sprintf( "CREATE TRIGGER ab_it_refuse_end BEFORE UPDATE ON `%s` FOR EACH ROW BEGIN IF NEW.run_id = %d AND OLD.state = 'begun' AND NEW.state <> 'begun' AND %s THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'refused by the test'; END IF; END", $table, $run_id, $when ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::assertSame( '', $wpdb->last_error, 'The trigger is there.' );
		};
		$refuse( sprintf( 'NEW.seq = %d', $first ) );
		try {
			$text = self::refused( self::next( $run_id ), 'ab_mcp_sync_run_journal' );
		} finally {
			$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_refuse_end' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::assertStringContainsString( 'its end could not be recorded', $text );
		self::assertStringContainsString( 'the next call finds the run interrupted', $text );
		self::assertSame( 'begun', AB_MCP_Sync_Run::step( $run_id, $first )['state'] );
		$status = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) );
		self::assertSame( 'interrupted', $status['state'] );
		self::assertStringContainsString( 'begins its way back', $status['next'] );
		// Way (b): the way back begins; the parts the step read back as its own
		// (saved before its end) go back. Its end refused as well.
		$begun = self::revert( $run_id );
		self::assertSame( 'reverting', $begun['state'] );
		$back = (int) self::revert_step( $begun )['seq'];
		$refuse( sprintf( "NEW.op = 'revert' AND NEW.seq = %d", $back ) );
		try {
			$text = self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) ), 'ab_mcp_sync_run_journal' );
		} finally {
			$wpdb->query( 'DROP TRIGGER IF EXISTS ab_it_refuse_end' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		self::assertStringContainsString( 'its end could not be recorded', $text );
		self::assertSame( 'begun', AB_MCP_Sync_Run::step( $run_id, $back )['state'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'], 'The row went back before the end was refused.' );
		// The run interrupted on its way back, led on: the step stays unclear, the run closes, the site is free.
		self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $run_id ) ), 'ab_mcp_sync_run_interrupted' );
		$led = self::revert( $run_id );
		self::assertSame( 'reverting', $led['state'] );
		$closed = self::revert_all( $run_id );
		self::assertSame( 'closed_findings', $closed['state'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Run::step( $run_id, $back )['state'] );
		self::assertNull( AB_MCP_Sync_Run::open_run() );
	}

	public function testUnderTheLockOfItsCallAStepTheCallBeganIsItsOwnAndAStepAnEndedRequestLeftIsInterrupted(): void {
		// settle() under the lock of the call (the decision of 07.11.2026
		// evening, Variante A): no other request is in a step there, so a step
		// begun that this request did not begin belongs to a request that
		// ended (interrupted), and a step this call began is its own, running,
		// never interrupted. Before, under its own lock settle() took every
		// begun step as running, also one a request that ended had left. A
		// request that reached the engine with the run read before finds the
		// interruption under the lock and writes nothing; closing as checked
		// (way (a)) runs under the lock as well and settles the run itself.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$run_id = (int) self::begun( self::planned( array( 'contact', 'about' ) )['args'] )['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check.' );
		$writes = array();
		foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			if ( 'write' === $step['op'] ) {
				$writes[] = (int) $step['seq'];
			}
		}
		list( $mine, $other ) = $writes;
		// 1. A step this call begins under its lock is its own.
		$inside = AB_MCP_Sync_Run::under_lock(
			static function () use ( $run_id, $mine ) {
				self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $mine, array( 'state' => 'begun' ), 'planned' ) );
				return AB_MCP_Sync_Run::settle( AB_MCP_Sync_Run::get( $run_id ) );
			},
			'The test'
		);
		self::assertIsArray( $inside );
		self::assertSame( 'open', $inside['state'], 'The step this call began is its own.' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertFalse( \AB_MCP_Change_Lock::held() );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $mine, array( 'state' => 'planned' ), 'begun' ) );
		// 2. The same step begun by a request that ended (begun here without
		// the lock, as that request did before it ended; the call of step 1 is
		// over, its own steps forgotten): a request that read the run before
		// reaches the engine, finds the run interrupted under the lock, and
		// begins no other step.
		$read = AB_MCP_Sync_Run::get( $run_id );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $mine, array( 'state' => 'begun' ), 'planned' ) );
		$text = self::refused( AB_MCP_Sync_Engine::next( $read, null ), 'ab_mcp_sync_run_interrupted' );
		self::assertStringContainsString( 'begins its way back', $text, 'The way that goes for an interrupted forward run.' );
		self::assertSame( 'interrupted', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 'planned', AB_MCP_Sync_Run::step( $run_id, $other )['state'], 'No other step begun.' );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'], 'Nothing written.' );
		// 3. Closing as checked (way (a)) under the lock: refused as busy while
		// another request holds it; then it settles the run itself (put back
		// to open by the test, the step still begun) and closes it.
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'interrupted', 'open' ) );
		update_option( \AB_MCP_Change_Lock::OPTION, time() );
		$was = self::untouched( $run_id, array( (int) $a['contact'] ) );
		self::refused( AB_MCP_Sync_Run::close_checked( $run_id, self::admin(), true ), 'ab_mcp_sync_run_busy' );
		self::assertSame( $was, self::untouched( $run_id, array( (int) $a['contact'] ) ) );
		delete_option( \AB_MCP_Change_Lock::OPTION );
		$closed = AB_MCP_Sync_Run::close_checked( $run_id, self::admin(), true );
		self::assertIsArray( $closed, is_wp_error( $closed ) ? $closed->get_error_message() : '' );
		self::assertSame( 'closed_checked', $closed['state'] );
		self::assertSame( 'unclear', AB_MCP_Sync_Run::step( $run_id, $mine )['state'] );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'open_one is free.' );
	}

	public function testAWriteStepIsNotRunUnderATimeLimitThatDoesNotCarryItWhileTheCheckGoesOnWithASmallerWork(): void {
		// GitHub Codex round 3 on free#137 (P2): on a host with a short PHP
		// time limit the loops of the check worked 50 s before they saved
		// their cursor, and a write step could end halfway. Now every call
		// derives its work from the limit it has after the raise
		// (AB_MCP_Sync_Resources::time_for_call()): the check goes on with the
		// smaller work and saves its cursor in time; a write step, and a step
		// of the way back, is not run under a limit below MIN_TIME, with the
		// way, and stays planned.
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'about', 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		// A limit of 30 s that set_time_limit() does not raise: the work of
		// a call is 15 s; with 20 s passing per object the check saves its
		// cursor after the first one (before, it worked 50 s).
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 30, 'after' => 30 );
		AB_MCP_Sync_Engine::$clock   = static function (): float {
			static $t = 1000.0;
			$t += 20;
			return $t;
		};
		$one = self::next( $run_id );
		self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
		self::assertSame( 'planned', $one['step']['state'] );
		self::assertSame( 1, $one['step']['result']['cursor'], 'One object within the work of 15 s.' );
		self::assertLessThanOrEqual( 25, $one['remaining']['seconds'], 'The work and the reserve of this call, not 60 s.' );
		AB_MCP_Sync_Engine::$clock = null;
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check goes on and passes.' );
		// A limit of 20 s, not raised: a write step is not run, with the way;
		// it stays planned, nothing is written.
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 20, 'after' => 20 );
		$refused                     = self::next( $run_id );
		$message                     = self::refused( $refused, 'ab_mcp_sync_run_time' );
		self::assertStringContainsString( 'the PHP time limit of this request is 20 s', $message );
		self::assertStringContainsString( 'max_execution_time to at least 30 s', $message, 'The way.' );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'], 'Nothing written.' );
		self::assertSame( 'open', AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertSame( 1, AB_MCP_Sync_Run::shown( AB_MCP_Sync_Run::get( $run_id ) )['counts']['done'], 'The check only; the write step stays planned.' );
		// Raised to 120 s: the write runs; 30 s not raised carries a write as well.
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 20, 'after' => 120 );
		self::assertSame( 'done', self::next( $run_id )['step']['state'] );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'] );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 30, 'after' => 30 );
		self::assertSame( 'done', self::next( $run_id )['step']['state'] );
		AB_MCP_Sync_Resources::$time = null;
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( $run_id )['state'] );
		// A step of the way back is a write as well (the way back of the closed
		// run is a run of its own).
		$begun = self::revert( $run_id );
		AB_MCP_Sync_Resources::$time = static fn(): array => array( 'before' => 20, 'after' => 20 );
		self::refused( self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => (int) $begun['run_id'] ) ), 'ab_mcp_sync_run_time' );
		self::assertSame( 'About us, on staging.', self::row_a( (int) $a['about'] )['post_content'], 'Nothing put back.' );
		AB_MCP_Sync_Resources::$time = null;
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
		self::assertSame( 'About us.', self::row_a( (int) $a['about'] )['post_content'] );
	}

	public function testTheWayBackIsByteForByteAndLeavesWhatChangedSince(): void {
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		add_post_meta( (int) $a['contact'], 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.', array( 'post_title' => 'Contact us' ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'def' ), self::meta_a( (int) $a['contact'], 'note' ) );
		// Another writer: the meta to ABC (the collation calls it equal, the
		// bytes do not), the title with a space at its end, past every hook.
		global $wpdb;
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'DEF' ), array( 'post_id' => (int) $a['contact'], 'meta_key' => 'note' ) );
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Contact us ' ), array( 'ID' => (int) $a['contact'] ) );
		clean_post_cache( (int) $a['contact'] );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$step = self::step( $back, 1 );
		self::assertSame( 'unclear', $step['state'] );
		$parts = array_column( $step['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $parts['meta:note'], 'DEF is not def: left.' );
		self::assertSame( 'left', $parts['row'], 'A trailing space: left.' );
		// A part left names its value before, from the backup (the decision
		// of 07.11.2026): the note, and the columns of the row that differ.
		$values = array_column( $step['result']['parts'], 'value_before', 'part' );
		self::assertSame( '"abc"', $values['meta:note'] );
		self::assertStringContainsString( 'post_title: "Contact"', $values['row'] );
		self::assertStringContainsString( 'post_content: 12 bytes (', $values['row'] );
		self::assertSame( array( 'DEF' ), self::meta_a( (int) $a['contact'], 'note' ), 'Not written.' );
		self::assertSame( 'Contact us ', self::row_a( (int) $a['contact'] )['post_title'], 'Not written.' );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testTheLockOfABoundaryRefusesOtherWritersAndLetsTheOwnerPass(): void {
		self::pair();
		$a    = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$id   = (int) $a['contact'];
		$mid  = add_post_meta( $id, 'note', 'abc' );
		$slug = get_post( $id )->post_name;
		// This process passed plugins_loaded long before the boundary began,
		// as a request of a site that has had a run does (the mark, N3; a
		// site without one hooks nothing): armed with no record in sight.
		AB_MCP_Sync_Guard::mark();
		AB_MCP_Sync_Guard::arm();
		// A boundary over the page, as a step writes it (the record in the option).
		self::assertTrue( AB_MCP_Sync_Guard::begin( 77, 2, array( $id => 'page' ) ) );
		self::assertSame( array( 'run_id' => 77, 'seq' => 2 ), array_intersect_key( get_option( AB_MCP_Sync_Guard::OPTION ), array( 'run_id' => 1, 'seq' => 1 ) ) );
		// Another request (the REST API over HTTP, as the block editor saves):
		// refused with the message of the boundary.
		$answer = AB_MCP_IT_Sites::request( 'a', 'POST', '/wp/v2/pages/' . $id, array(), array( 'title' => 'Changed by another user' ) );
		self::assertSame( 423, $answer['status'], $answer['raw'] );
		self::assertSame( AB_MCP_Sync_Guard::CODE, $answer['body']['code'] );
		self::assertStringContainsString( 'A takeover from the staging site is writing this object', $answer['body']['message'] );
		self::assertStringContainsString( 'run 77, step 2', $answer['body']['message'] );
		self::assertSame( 'Contact', self::row_a( $id )['post_title'] );
		// Its meta over REST: not written either (the short-circuit of the meta API).
		$meta = AB_MCP_IT_Sites::request( 'a', 'POST', '/wp/v2/pages/' . $id, array(), array( 'meta' => array() ) );
		self::assertSame( 423, $meta['status'] );
		// Another page is free.
		$other = self::pages_on_a( array( 'free' => 'Free.' ) );
		$free  = AB_MCP_IT_Sites::request( 'a', 'POST', '/wp/v2/pages/' . $other['free'], array(), array( 'title' => 'Still free' ) );
		self::assertSame( 200, $free['status'], $free['raw'] );
		// This process passed plugins_loaded long before the boundary began
		// (its filters were armed with no record in sight, Codex round 1 of
		// branch 8, A1): update_metadata_by_mid(), the meta, a delete of the
		// key across every post and the trash are refused all the same; the
		// owner passes.
		AB_MCP_Sync_Guard::$owner = false;
		self::assertFalse( update_metadata_by_mid( 'post', (int) $mid, 'changed' ) );
		self::assertFalse( delete_metadata_by_mid( 'post', (int) $mid ) );
		self::assertFalse( update_post_meta( $id, 'note', 'changed' ) );
		self::assertFalse( delete_post_meta_by_key( 'note' ), 'delete_post_meta_by_key() would reach the covered page.' );
		self::assertFalse( wp_trash_post( $id ) );
		self::assertSame( array( 'abc' ), self::meta_a( $id, 'note' ) );
		self::assertSame( 'publish', self::row_a( $id )['post_status'] );
		$classic = wp_update_post( array( 'ID' => $id, 'post_title' => 'Classic' ), true );
		self::assertInstanceOf( WP_Error::class, $classic, 'The classic way meets the core text of an empty post.' );
		self::assertSame( 'empty_content', $classic->get_error_code() );
		AB_MCP_Sync_Guard::$owner = true;
		self::assertNotFalse( update_post_meta( $id, 'note', 'owner' ) );
		self::assertSame( array( 'owner' ), self::meta_a( $id, 'note' ) );
		AB_MCP_Sync_Guard::end( 77, 2 );
		self::assertFalse( get_option( AB_MCP_Sync_Guard::OPTION ) );
		self::assertSame( $slug, self::row_a( $id )['post_name'] );
		// With the record gone, the REST save goes through.
		$after = AB_MCP_IT_Sites::request( 'a', 'POST', '/wp/v2/pages/' . $id, array(), array( 'title' => 'Changed by another user' ) );
		self::assertSame( 200, $after['status'], $after['raw'] );
	}

	public function testAPageOfTheTopLevelWithTheMenuAutomaticIsLockedAndTakenOverAsDraftWithTheOverride(): void {
		self::pair();
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'landing', 'A new landing page.' ) ) ) );
		update_option( 'nav_menu_options', array( 'auto_add' => array( (int) wp_create_nav_menu( 'Haupt' ) ) ) );
		$planned = self::planned( array( 'landing' ) );
		$run     = self::begun( $planned['args'] );
		$check   = self::next( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'] );
		self::assertStringContainsString( 'post:menu_automatic', $check['step']['result']['findings'][0]['message'] );
		self::assertSame( array(), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'landing' ) ), 'Nothing created.' );
		// With the confirmed choice: written as draft, the pair with the override.
		$n       = $planned['args']['select'][0];
		$run     = self::begun( $planned['args'] + array( 'as_draft' => array( $n ) ) );
		self::probe_ok();
		$closed  = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$rows = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'landing' ) );
		self::assertCount( 1, $rows );
		self::assertSame( 'draft', $rows[0]['post_status'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', $rows[0]['ID'] );
		self::assertSame( array( 'post_status' => 'draft' ), $pair['override'] );
		self::assertNotSame( $pair['base_live'], $pair['base_staging'], 'base_live is the hash of the target, base_staging of the staging version.' );
		// The next report: equal against the target, which it names; no second takeover.
		$report = self::report( self::staged() );
		$entry  = self::post_entry( $report['all'], 'landing' );
		self::assertSame( array( 'equal', 'none' ), array( $entry['result'], $entry['action'] ) );
		self::assertStringContainsString( 'post_status draft', $entry['note'] );
		// Without the choice, draft instead of publish would be a deviation:
		// the run wrote publish only where no automatic holds.
		delete_option( 'nav_menu_options' );
	}

	public function testAScheduledStagingPostWhoseDatePassedIsRefusedAndTheWayBackAfterTheDateNeedsACheck(): void {
		self::pair();
		$future = gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS );
		$a      = self::pages_on_a( array( 'launch' => 'Soon.' ), );
		wp_update_post( wp_slash( array( 'ID' => (int) $a['launch'], 'post_status' => 'future', 'post_date' => $future, 'post_date_gmt' => $future, 'edit_date' => true ) ) );
		$b = self::pages_on_b( array( 'launch' => 'Soon.' ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['launch'], 'post_status' => 'future', 'post_date' => $future, 'post_date_gmt' => $future, 'edit_date' => true ) ) ) );
		self::paired( self::staged() );
		self::assertSame( 'future', self::row_a( (int) $a['launch'] )['post_status'] );
		// Staging: a scheduled post whose date passed, written by SQL (WordPress
		// itself would have stored publish): the check refuses it.
		$past = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		self::b( array( array( 'op' => 'raw_post', 'post' => (int) $b['launch'], 'set' => array( 'post_date' => $past, 'post_date_gmt' => $past, 'post_content' => 'Soon, on staging.' ) ) ) );
		$planned = self::planned( array( 'launch' ) );
		$run     = self::begun( $planned['args'] );
		$check   = self::next( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'] );
		self::assertStringContainsString( 'post:status_date', $check['step']['result']['findings'][0]['message'] );
		self::assertSame( 'future', self::row_a( (int) $a['launch'] )['post_status'], 'Nothing written.' );
		// Staging takes it to draft: the run writes draft; the backup holds future.
		self::b( array( array( 'op' => 'raw_post', 'post' => (int) $b['launch'], 'set' => array( 'post_date' => $future, 'post_date_gmt' => $future ) ), array( 'op' => 'update_post', 'args' => array( 'ID' => (int) $b['launch'], 'post_status' => 'draft', 'post_date' => $future, 'post_date_gmt' => $future, 'edit_date' => true ) ) ) );
		$planned = self::planned( array( 'launch' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'draft', self::row_a( (int) $a['launch'] )['post_status'] );
		// The way back after the date passed: not put back, check needed, nothing published.
		AB_MCP_Sync_Run::$clock = static fn(): int => time() + 3 * DAY_IN_SECONDS;
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$parts = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'check_needed', $parts['row'] );
		self::assertSame( 'draft', self::row_a( (int) $a['launch'] )['post_status'], 'Nothing published.' );
		AB_MCP_Sync_Run::$clock = null;
	}

	/**
	 * L1-3, 8h. A menu that added new pages by itself was deleted here, and
	 * its number stays in the option until WordPress saves another menu.
	 * Prüft: a new page of the top level goes live as the staging site has
	 * it, and no menu changes; beside a menu that is still there the lock
	 * holds, and it holds where the menus of the site do not read.
	 * Sonst: every run holds such a page back over a menu nobody can switch
	 * off.
	 */
	public function testAMenuThatIsGoneHoldsNoPageOfTheTopLevelBack(): void {
		self::pair();
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'landing', 'A new landing page.' ) ) ) );
		$gone = (int) wp_create_nav_menu( 'Alt' );
		$kept = (int) wp_create_nav_menu( 'Haupt' );
		$args = self::planned( array( 'landing' ) )['args'];
		$lock = static function () use ( $args ): array {
			$check = self::next( (int) self::begun( $args )['run_id'] );
			return array( $check['state'], array_column( $check['step']['result']['findings'] ?? array(), 'message' )[0] ?? '' );
		};
		update_option( 'nav_menu_options', array( 'auto_add' => array( $gone, $kept ) ) );
		self::assertTrue( wp_delete_nav_menu( $gone ) );
		self::assertSame( array( $gone, $kept ), get_option( 'nav_menu_options' )['auto_add'], 'WordPress leaves the number.' );
		list( $state, $why ) = $lock();
		self::assertSame( 'closed_aborted', $state );
		self::assertStringContainsString( 'post:menu_automatic', $why );

		update_option( 'nav_menu_options', array( 'auto_add' => array( $gone ) ) );
		$deaf = static fn( $sql ) => false !== strpos( $sql, 'term_id AS id FROM' ) ? 'SELECT nothing FROM nowhere' : $sql;
		add_filter( 'query', $deaf );
		try {
			list( $state, $why ) = $lock();
		} finally {
			remove_filter( 'query', $deaf );
		}
		self::assertSame( 'closed_aborted', $state );
		self::assertStringContainsString( 'nav_menu_options', $why, 'Not read: nothing is written.' );

		$run = self::begun( $args );
		self::probe_ok();
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) json_encode( $closed ) );
		$rows = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'landing' ) );
		self::assertSame( array( 'publish' ), array_column( $rows, 'post_status' ) );
		self::assertSame( array(), wp_get_nav_menu_items( $kept, array( 'post_status' => 'publish,draft' ) ) );
		wp_delete_nav_menu( $kept );
		delete_option( 'nav_menu_options' );
	}

	public function testANewParentPageAndItsNewChildPageAreWrittenInOneRun(): void {
		// The child refers to a parent the same run creates (B1): the check
		// before the first write takes the parent as pending, the boundary
		// of the child maps it by the pair the parent's step made.
		self::pair();
		$parent = self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'section', 'A new section.' ), 'as' => 'parent' ) ) )['parent'];
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'chapter', 'Its chapter.', array( 'post_parent' => (int) $parent ) ) ) ) );
		// A menu adds pages of the top level by itself: the parent is taken
		// over as draft (the confirmed choice); the child is no page of the top
		// level, pending parent or not, so it is published as on staging.
		update_option( 'nav_menu_options', array( 'auto_add' => array( (int) wp_create_nav_menu( 'Haupt' ) ) ) );
		$planned = self::planned( array( 'chapter', 'section' ) );
		$n       = (int) self::post_entry( $planned['report']['all'], 'section' )['n'];
		$args    = $planned['args'] + array( 'as_draft' => array( $n ) );
		$preview = self::gated( 'wp_site_push', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( array(), $preview['preview']['locked'] );
		$steps = $preview['preview']['steps'];
		self::assertSame( (string) $parent, $steps[1]['object']['staging_ref'], 'The parent first (the order of the graph).' );
		self::assertSame( array( 1, 2 ), $steps[2]['depends'], 'The child depends on the parent.' );
		$run = self::gated( 'wp_site_push', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $run, is_wp_error( $run ) ? $run->get_error_message() : '' );
		self::probe_ok();
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$section = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'section' ) );
		$chapter = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'chapter' ) );
		self::assertCount( 1, $section );
		self::assertCount( 1, $chapter );
		self::assertSame( 'draft', $section[0]['post_status'] );
		self::assertSame( 'publish', $chapter[0]['post_status'] );
		self::assertSame( $section[0]['ID'], $chapter[0]['post_parent'], 'The child under its new parent on this site.' );
		delete_option( 'nav_menu_options' );
	}

	/**
	 * «klick-pruefung-unklar», 4. Prüft: the check before the first write
	 * asks for the front page as a visitor gets it, once, after its objects,
	 * in a call of its own where no time is left, and keeps the status alone.
	 * Sonst: a maintenance mode before the run counts as a damage of the run,
	 * or the request goes past the time of the call.
	 */
	public function testTheCheckBeforeTheFirstWriteKeepsWhatAVisitorGets(): void {
		self::pair();
		self::pages_on_a( array( 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$run   = self::begun( self::planned( array( 'about' ) )['args'] );
		$asked = array();
		AB_MCP_Sync_Engine::$probe = static function ( string $url ) use ( &$asked ): array {
			$asked[] = $url;
			return array(
				'status' => 503,
				'body'   => 'We are back soon.',
			);
		};
		AB_MCP_Sync_Engine::$clock = static function (): float {
			static $t = 1000.0;
			$t += 60;
			return $t;
		};
		$one = self::next( (int) $run['run_id'] );
		self::assertSame( array( 'planned', 1, array() ), array( $one['step']['state'], $one['step']['result']['cursor'], $asked ), (string) json_encode( $one ) );
		$two = self::next( (int) $run['run_id'] );
		self::assertSame( array( 'done', 503, array( home_url( '/' ) ) ), array( $two['step']['state'], $two['step']['result']['visitor_status'], $asked ) );
		self::assertStringNotContainsString( 'back soon', (string) json_encode( $two ) );
	}

	public function testTheCheckBeforeTheFirstWriteKeepsItsFindingsAcrossCalls(): void {
		// A deviation found in one call of the check, then its time runs out:
		// the next call carries it on and the run is aborted, not passed (B3).
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'about', 'contact' ) );
		$run     = self::begun( $planned['args'] );
		// The object the check reaches first (the smaller entry) changes here.
		$first = min( $planned['args']['select'] ) === (int) self::post_entry( $planned['report']['all'], 'about' )['n'] ? 'about' : 'contact';
		wp_update_post( wp_slash( self::page( $first, 'Changed here after the plan.', array( 'ID' => (int) $a[ $first ] ) ) ) );
		// A clock that passes the budget after the first object of each call.
		AB_MCP_Sync_Engine::$clock = static function (): float {
			static $t = 1000.0;
			$t += 60;
			return $t;
		};
		$one = self::next( (int) $run['run_id'] );
		self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
		self::assertSame( 'open', $one['state'] );
		self::assertSame( 'planned', $one['step']['state'] );
		self::assertSame( 1, $one['step']['result']['cursor'] );
		self::assertCount( 1, $one['step']['result']['findings'], 'The finding of this call is kept with the cursor.' );
		$two = self::next( (int) $run['run_id'] );
		self::assertIsArray( $two, is_wp_error( $two ) ? $two->get_error_message() : '' );
		self::assertSame( 'closed_aborted', $two['state'], json_encode( $two ) );
		self::assertSame( 'failed', $two['step']['state'] );
		self::assertCount( 1, $two['step']['result']['findings'] );
		self::assertStringContainsString( 'changed since the plan', $two['step']['result']['findings'][0]['message'] );
		self::assertSame( 2, $two['step']['result']['checked'] );
		AB_MCP_Sync_Engine::$clock = null;
	}

	public function testTheCheckOfTheRunNeedsTheTitleBesides200AndGoesOnOverCalls(): void {
		// Decision 33 (B4): a published object has to answer 200 with its
		// title (an old page from a cache does not); the hashes of the written
		// objects are checked over calls where the budget runs out.
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'about', 'contact' ) );
		$run     = self::begun( $planned['args'] );
		AB_MCP_Sync_Engine::$probe = static fn( string $url ): array => array( 'status' => 200, 'body' => '<title>An old page from a cache</title>' );
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
		$findings = $closed['step']['result']['findings'];
		self::assertCount( 1, $findings, json_encode( $findings ) );
		self::assertStringContainsString( 'did not show the title', $findings[0]['message'] );
		self::assertSame( array( 'sample', 'unchecked' ), array( $findings[0]['key'], $findings[0]['class'] ) );
		self::assertSame( 'passed', $closed['step']['result']['probe'], 'The PHP probe passed whole.' );
		self::assertGreaterThan( 0, AB_MCP_Sync_Run::get( (int) $run['run_id'] )['forward_closed_at'], 'Every write step was written: a qualified close all the same.' );
		// The way back, then the run again with the budget running out after
		// the first object of the check: the check goes on in the next call.
		$begun = self::revert( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
		$planned = self::planned( array( 'about', 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		foreach ( range( 1, 4 ) as $seq ) {
			self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'], "step $seq" );
		}
		$advance                   = true;
		AB_MCP_Sync_Engine::$clock = static function () use ( &$advance ): float {
			static $t = 1000.0;
			$t += $advance ? 60 : 0;
			return $t;
		};
		$one = self::next( (int) $run['run_id'] );
		self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
		self::assertSame( 'open', $one['state'] );
		self::assertSame( array( 'hashes', 1 ), array( $one['step']['result']['stage'], $one['step']['result']['cursor'] ), 'One object checked, the cursor kept.' );
		$advance = false;
		$two     = self::next( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $two['state'], json_encode( $two ) );
		self::assertSame( 2, $two['step']['result']['written'] );
		self::assertTrue( $two['step']['result']['sample']['asked'] );
		AB_MCP_Sync_Engine::$clock = null;
	}

	public function testThePageTemplateGoesThroughTheCoreWayAndTheThemeHasToOfferIt(): void {
		// _wp_page_template through page_template of wp_insert_post() (decisions
		// 17 and 28; B7): a template the theme of this site offers is written
		// once; one it does not offer is refused before anything is written.
		self::pair();
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'landing', 'A landing page.', array( 'meta_input' => array( '_wp_page_template' => 'landing.php' ) ) ) ) ) );
		$planned = self::planned( array( 'landing' ) );
		$run     = self::begun( $planned['args'] );
		$check   = self::next( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'], json_encode( $check ) );
		self::assertStringContainsString( 'post:page_template', $check['step']['result']['findings'][0]['message'] );
		self::assertSame( array(), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'landing' ) ), 'Nothing created.' );
		// A template the theme offers for pages.
		$templates = wp_get_theme()->get_page_templates( null, 'page' );
		self::assertNotEmpty( $templates, 'The theme of the test site offers a template for pages: ' . get_stylesheet() );
		$template = (string) array_key_first( $templates );
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'cover', 'A cover page.', array( 'meta_input' => array( '_wp_page_template' => $template ) ) ) ) ) );
		$planned = self::planned( array( 'cover' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$rows = AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'post_name' => 'cover' ) );
		self::assertCount( 1, $rows );
		self::assertSame( array( $template ), self::meta_a( (int) $rows[0]['ID'], '_wp_page_template' ), 'One row, written by the core with the row of the post.' );
		$write = self::step( self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => (int) $run['run_id'] ) ), 2 );
		self::assertSame( array( 'row:draft' => 'read', 'meta:_wp_page_template' => 'read', 'status' => 'read' ), array_column( $write['parts']['parts'], 'state', 'part' ), 'A new page: the draft with its template, then published.' );
	}

	public function testADeviatingMetaPartLeavesTheObjectWholeWithTheOldValuesInTheAnswer(): void {
		// The one boundary (the decision of 07.11.2026, «A mit altem Wert»): a
		// hook of this site changes a value as it is written, so the
		// part reads back other than its target: the object deviated. Nothing
		// of it is put back: the row written before stays with the staging
		// content, the meta with what the sanitizer made of it, each left with
		// its value before in the journal of the answer; the step and the pair
		// are unclear. Before, the step turned and put both back (B8).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		add_post_meta( (int) $a['contact'], 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		// A hook of this site that changes the value right after it is written
		// (not a sanitizer the check ahead knows: since branch 9, a
		// sanitize_post_meta_note filter refuses the step before its first
		// part, decision 17).
		$hook = static function ( $meta_id, $object_id, $meta_key ) use ( $a ) {
			global $wpdb;
			if ( 'note' === $meta_key && (int) $a['contact'] === (int) $object_id ) {
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'X' ), array( 'meta_id' => (int) $meta_id ) );
				wp_cache_delete( (int) $object_id, 'post_meta' );
			}
		};
		add_action( 'updated_post_meta', $hook, 10, 3 );
		add_action( 'added_post_meta', $hook, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_action( 'updated_post_meta', $hook, 10 );
		remove_action( 'added_post_meta', $hook, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['meta:note']['state'] );
		self::assertSame( 'left', $parts['row']['state'], 'The row written before stays as well: nothing of a deviated object is put back.' );
		self::assertTrue( $parts['row']['deviated'] );
		self::assertTrue( $parts['meta:note']['deviated'] );
		self::assertSame( 'meta:note', $write['step']['parts']['object']['deviated']['part'] );
		self::assertStringContainsString( 'reads back other than its target', $write['step']['parts']['object']['deviated']['why'] );
		self::assertSame( '"abc"', $parts['meta:note']['value_before'], 'The value before, from the backup.' );
		self::assertStringContainsString( 'post_content: 12 bytes (', $parts['row']['value_before'] );
		self::assertStringContainsString( 'deviated within the step', $write['step']['result']['message'] );
		self::assertStringContainsString( 'Nothing of it is put back', $write['step']['result']['message'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Left as written.' );
		self::assertSame( array( 'X' ), self::meta_a( (int) $a['contact'], 'note' ), 'Left as the hook made it.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'unclear', $pair['state'] );
		self::assertSame( 'proposal', $pair['base_origin'], 'The pair keeps its bases of before: nothing was taken over.' );
	}

	public function testARowAFilterChangedLeavesTheObjectWithTheTemplateWrittenWithIt(): void {
		// The core stores _wp_page_template inside wp_insert_post(), with the
		// row (page_template, B7). A filter of this site that only
		// wp_insert_post_data applies changes the title as the row is written:
		// the row reads back other than its target, the object deviated. The
		// row stays as the filter wrote it, and so does the template the core
		// wrote with the row (with_row()): both left with their value before;
		// the step and the pair unclear. Before, the step turned and put both
		// back (Codex round 2, N2).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		$templates = wp_get_theme()->get_page_templates( null, 'page' );
		self::assertNotEmpty( $templates, 'The theme of the test site offers a template for pages: ' . get_stylesheet() );
		$template = (string) array_key_first( $templates );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.', array( 'meta_input' => array( '_wp_page_template' => $template ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( array(), self::meta_a( (int) $a['contact'], '_wp_page_template' ), 'No template here before.' );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		// The filter hits the one write of the step and takes itself out, as a
		// filter of a plugin that reacts to a saved post once.
		$once = static function ( array $data ) use ( &$once ): array {
			remove_filter( 'wp_insert_post_data', $once );
			$data['post_title'] = 'Changed by a filter';
			return $data;
		};
		add_filter( 'wp_insert_post_data', $once );
		$write = self::next( (int) $run['run_id'] );
		remove_all_filters( 'wp_insert_post_data' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( array( 'row', 'meta:_wp_page_template' ), array_keys( $parts ) );
		self::assertSame( 'left', $parts['row']['state'] );
		self::assertSame( 'left', $parts['meta:_wp_page_template']['state'], 'Written with the row by the core, left with the row.' );
		self::assertStringContainsString( 'Written with the row', (string) $parts['meta:_wp_page_template']['note'], 'The journal says the core wrote it with the row.' );
		self::assertSame( 'row', $write['step']['parts']['object']['deviated']['part'] );
		self::assertStringContainsString( 'post_title: "Contact"', $parts['row']['value_before'] );
		self::assertSame( 'none (no row of the key)', $parts['meta:_wp_page_template']['value_before'] );
		self::assertSame( 'Changed by a filter', self::row_a( (int) $a['contact'] )['post_title'], 'Left as the filter wrote it.' );
		self::assertSame( array( $template ), self::meta_a( (int) $a['contact'], '_wp_page_template' ), 'The template the core wrote with the row stays.' );
		self::assertStringContainsString( 'deviated within the step', $write['step']['result']['message'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testAStepThatFailedBeforeItsBackupIsNoRestOnTheWayBack(): void {
		// The target changes between the check and the write step: the step
		// fails before its backup and mutation. The way back has nothing to
		// take back for it, and never calls it a new object (B9).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		wp_update_post( wp_slash( self::page( 'contact', 'Changed here after the check.', array( 'ID' => (int) $a['contact'] ) ) ) );
		$write = self::next( (int) $run['run_id'] );
		self::assertSame( 'failed', $write['step']['state'] );
		self::assertStringContainsString( 'changed since the plan', $write['step']['result']['message'] );
		self::assertNull( $write['step']['parts']['backup'], 'Failed before the backup: nothing was written.' );
		// Why a journal without a type is no real case (P-T5-5 of Zweig 7):
		// the journal of a step that failed before its backup names its kind
		// but no identity, so writer_of() gives it no writer; the way back
		// passes over it before it asks (nothing to take back, below).
		self::assertSame( array( 'post', false ), array( $write['step']['parts']['object']['kind'] ?? null, isset( $write['step']['parts']['object']['identity'] ) ), 'The journal of the failed step: the kind post, no identity (no type).' );
		self::assertNull( AB_MCP_Sync_Engine::writer_of( (array) $write['step']['parts'] ), 'writer_of() gives the journal without a type no writer.' );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		self::assertStringContainsString( 'no written step to take back', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] ) ), 'ab_mcp_sync_revert_nothing' ) );
		self::assertStringContainsString( 'wrote nothing', self::refused( self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'], 'steps' => array( 2 ) ) ), 'ab_mcp_sync_revert_steps' ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertSame( 'active', $pair['state'], 'No rest, no residual pair.' );
		self::assertSame( 'Changed here after the check.', self::row_a( (int) $a['contact'] )['post_content'] );
	}

	public function testADeviatingTermPartLeavesTheObjectWhole(): void {
		// Terms are written on a way the lock does not refuse: another writer
		// adds a category in the moment of the step's own terms call, so the
		// part reads back other than its target: the object deviated. The row
		// written before stays with the staging content, the terms with the
		// foreign category, each left with its value before; the way back of
		// the closed run leaves the object whole (decisions 17 and 23; A2, now
		// within the one boundary of 07.11.2026).
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		// Another writer adds a category by SQL in the moment the step's own
		// terms call sets them (the second time the action fires for the
		// category: the first is the row call passing the categories back,
		// which is not the step's terms call).
		$foreign = wp_insert_term( 'Foreign', 'category' );
		$ttid    = (int) $foreign['term_taxonomy_id'];
		$fired   = 0;
		add_action(
			'set_object_terms',
			static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a, $ttid, &$fired ) {
				global $wpdb;
				if ( 'category' === $taxonomy && (int) $object_id === $story_a && 2 === ++$fired ) {
					$wpdb->insert( $wpdb->term_relationships, array( 'object_id' => $story_a, 'term_taxonomy_id' => $ttid, 'term_order' => 0 ) );
					clean_object_term_cache( $story_a, 'post' );
				}
			},
			10,
			4
		);
		$write = self::next( (int) $run['run_id'] );
		remove_all_actions( 'set_object_terms' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['terms:category']['state'], 'Written, deviating: left.' );
		self::assertStringContainsString( 'Written, deviating', (string) $parts['terms:category']['note'] );
		self::assertSame( 'left', $parts['row']['state'], 'The row written before stays as well.' );
		self::assertSame( '"news"', $parts['terms:category']['value_before'], 'The slug of the category before, as the backup holds it.' );
		self::assertSame( 'terms:category', $write['step']['parts']['object']['deviated']['part'] );
		self::assertStringContainsString( 'deviated within the step', $write['step']['result']['message'] );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::assertEqualsCanonicalizing( array( 'news', 'foreign' ), $slugs() );
		// The way back: the whole object is left, the row as well.
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], null, 'part' );
		self::assertSame( 'left', $outcome['terms:category']['state'], 'Not provably the run\'s own.' );
		self::assertSame( 'left', $outcome['row']['state'], 'The row of a deviated object is never put back by itself.' );
		self::assertStringContainsString( 'deviated within its step', (string) $outcome['row']['note'] );
		self::assertStringContainsString( 'post_content: 8 bytes (', $outcome['row']['value_before'] );
		self::assertEqualsCanonicalizing( array( 'news', 'foreign' ), $slugs(), 'The foreign category stays.' );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'], 'Left as written.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testACategoryAnotherHandSetToTheTargetIsNotTheStepsOwnAndIsLeft(): void {
		// The ownership rule (Codex round 3): a post in News here, planned to
		// Other. While the row is written, another hand sets the category to
		// Other on the way the lock does not refuse. The category reads as the
		// target now, yet the step has not written it (an update passes the
		// categories back unchanged): another hand's, so the object deviated
		// right there (the one boundary of 07.11.2026): the step makes no
		// further call, nothing of it is put back, the row stays with the
		// staging content, the category as the other hand set it, each left
		// with its value before; the step is unclear, and the way back of the
		// closed run leaves the object whole as well. Without the mark of
		// another hand the step's own terms call would write the target over
		// the other hand's change and the step would be done.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $story_a );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::assertSame( array( 'news' ), $slugs() );
		// The other hand sets the category once, as the core passes the
		// categories of the post back with the row (set_object_terms fires
		// inside).
		$other_id = (int) $other_a['term_id'];
		$hand     = static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a, $other_id, &$hand ) {
			if ( 'category' === $taxonomy && (int) $object_id === $story_a ) {
				remove_action( 'set_object_terms', $hand, 10 );
				wp_set_object_terms( $story_a, array( $other_id ), 'category', false );
			}
		};
		add_action( 'set_object_terms', $hand, 10, 4 );
		$write = self::next( (int) $run['run_id'] );
		remove_all_actions( 'set_object_terms' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], 'The row, written as its target, stays: nothing of a deviated object is put back.' );
		self::assertSame( 'left', $parts['terms:category']['state'], 'The category another hand set is not the step\'s own.' );
		self::assertFalse( $parts['terms:category']['own'] );
		self::assertNull( $parts['terms:category']['post'] ?? null, 'The step made no terms call: it ended with the row.' );
		self::assertStringContainsString( 'another hand', (string) $parts['terms:category']['note'] );
		self::assertSame( 'terms:category', $write['step']['parts']['object']['deviated']['part'] );
		self::assertStringContainsString( 'Another hand changed the part terms:category', $write['step']['parts']['object']['deviated']['why'] );
		self::assertStringContainsString( 'though the part reads as its target now', $write['step']['parts']['object']['deviated']['why'] );
		self::assertSame( '"news"', $parts['terms:category']['value_before'] );
		self::assertStringContainsString( 'post_content: 8 bytes (', $parts['row']['value_before'] );
		self::assertSame( array( 'other' ), $slugs(), 'The category stays as the other hand set it, not put back to News.' );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'], 'The row stays as written.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		// The way back of the closed run: the object deviated, so it is left
		// whole, the row as well.
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['terms:category'], 'Not the run\'s own.' );
		self::assertSame( 'left', $outcome['row'] );
		self::assertSame( array( 'other' ), $slugs(), 'The way back leaves the other hand\'s category.' );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'] );
		self::assertNotSame( $before, self::row_a( $story_a ) );
	}

	public function testTermsAHookChangedWithTheRowOtherThanTheCoreWouldAreAnotherHandsEvenOnAPostWithoutACategory(): void {
		// A post without a category here (set so past the editor), paired so;
		// staging gives it Other. wp_update_post() gives a post without a
		// category the default one with the row (with_row() names it), but a
		// hook of this site reacting to the row sets Third instead: the terms
		// read back with the row other than what the row was to write, so they
		// are another hand's (foreign), not the step's own, and the object
		// deviated right there: the step makes no terms call, the row stays
		// with the staging content, the terms with the hook's category, each
		// left with its value before. Were every change with the row the step's
		// own where the row was to write the part, the step's own terms call
		// would write Other over the hook's category and the step would be done.
		self::pair();
		$other_a = wp_insert_term( 'Other', 'category' );
		$third_a = wp_insert_term( 'Third', 'category' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		self::assertIsArray( $third_a, is_wp_error( $third_a ) ? $third_a->get_error_message() : '' );
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ) ), true );
		self::assertIsInt( $story_a );
		wp_set_object_terms( $story_a, array(), 'category', false );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ), 'as' => 'post' ) ) )['post'];
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array(), 'taxonomy' => 'category' ) ) );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::assertSame( array(), $slugs(), 'No category here.' );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$third_id = (int) $third_a['term_id'];
		$hand     = static function ( $post_id, $post, $update ) use ( $story_a, $third_id, &$hand ) {
			if ( $update && (int) $post_id === $story_a ) {
				remove_action( 'wp_insert_post', $hand, 10 );
				wp_set_object_terms( $story_a, array( $third_id ), 'category', false );
			}
		};
		add_action( 'wp_insert_post', $hand, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_action( 'wp_insert_post', $hand, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['terms:category']['state'], 'Read back with the row other than what the row was to write: another hand\'s.' );
		self::assertFalse( $parts['terms:category']['own'] );
		self::assertStringContainsString( 'other than what the row was to write', (string) $parts['terms:category']['note'] );
		self::assertSame( 'none (no term of the taxonomy)', $parts['terms:category']['value_before'] );
		self::assertSame( 'left', $parts['row']['state'] );
		self::assertSame( 'terms:category', $write['step']['parts']['object']['deviated']['part'] );
		self::assertSame( array( 'third' ), $slugs(), 'The hook\'s category stands; Other is not written over it.' );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testAPartTheStepNeverReachedIsNotTakenBackOnTheWayBack(): void {
		// Codex round 4: a post in News with a note, planned to Other and a new
		// note. The row is written and read back, then the meta call is refused:
		// the object deviated, the step ends before it reaches the terms. The
		// terms were never written by the step (not_reached, settled()); after
		// the step another hand sets the category to Other. The way back of the
		// closed run leaves the category as the other hand set it, and the row
		// of the deviated object as well.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		add_post_meta( $story_a, 'note', 'abc' );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::b( array( array( 'op' => 'add_meta', 'post' => $story_b, 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => $story_b, 'key' => 'note', 'value' => 'def' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$slugs  = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		$refuse = static fn( $check, $object_id, $meta_key ) => ( (int) $object_id === $story_a && 'note' === $meta_key ) ? false : $check;
		add_filter( 'update_post_metadata', $refuse, 10, 3 );
		add_filter( 'add_post_metadata', $refuse, 10, 3 );
		add_filter( 'delete_post_metadata', $refuse, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_filter( 'update_post_metadata', $refuse, 10 );
		remove_filter( 'add_post_metadata', $refuse, 10 );
		remove_filter( 'delete_post_metadata', $refuse, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], 'Written as its target, left: the object deviated.' );
		self::assertSame( 'failed', $parts['meta:note']['state'], 'The refused call changed nothing: the note is as the backup.' );
		self::assertArrayNotHasKey( 'value_before', $parts['meta:note'], 'A part as the backup carries no value before.' );
		self::assertSame( 'not_reached', $parts['terms:category']['state'], 'The step ended before it reached the terms.' );
		self::assertSame( 'meta:note', $write['step']['parts']['object']['deviated']['part'] );
		self::assertSame( array( 'news' ), $slugs() );
		self::assertSame( array( 'abc' ), self::meta_a( $story_a, 'note' ) );
		self::probe_ok();
		self::finish( (int) $run['run_id'] );
		// Another hand sets the category after the step.
		wp_set_object_terms( $story_a, array( (int) $other_a['term_id'] ), 'category', false );
		self::assertSame( array( 'other' ), $slugs() );
		// The way back of the closed run: the row (deviated object) is left,
		// the note is as the backup, the category (never written by the step)
		// is left as the other hand set it.
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], null, 'part' );
		self::assertSame( 'left', $outcome['terms:category']['state'], 'Never written by the step, so not the run\'s own.' );
		self::assertSame( '"news"', $outcome['terms:category']['value_before'] );
		self::assertSame( 'unchanged', $outcome['meta:note']['state'] );
		self::assertSame( 'left', $outcome['row']['state'] );
		self::assertSame( array( 'other' ), $slugs(), 'The way back leaves the other hand\'s category.' );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'], 'The row of the deviated object stays.' );
	}

	public function testARequestThatEndsInsideAMetaCallLeavesThePartForTheWayBackOfTheSameRun(): void {
		// Codex round 7, F1: the row is written and read back, then the meta
		// call writes the note and the request ends before its read back is
		// kept. The journal was written ahead of the call, so the part stands
		// without a read back (not with the row's read back of the old note),
		// for the display of the state reached. The way back of the interrupted
		// run puts the row back (read back, the step's own) and leaves the note
		// with its value before: never read back, a hash equal to the target
		// proves no ownership (decision 18 (b); the decision of 07.11.2026).
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		add_post_meta( (int) $a['contact'], 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'] );
		try {
			AB_MCP_IT_Sync_Steps::run( 'a', array( array( 'op' => 'push', 'args' => array( 'action' => 'next', 'run_id' => $run_id ), 'exit_at' => 'updated_post_meta', 'exit_key' => 'note' ) ) );
			self::fail( 'The process exits inside the meta call.' );
		} catch ( RuntimeException $e ) {
			self::assertStringContainsString( 'gave no JSON', $e->getMessage() );
		}
		AB_MCP_Protected_Store::forget();
		wp_cache_flush();
		self::assertSame( array( 'def' ), self::meta_a( (int) $a['contact'], 'note' ), 'The meta call wrote the note before the exit.' );
		$parts = array_column( AB_MCP_Sync_Run::step( $run_id, 2 )['parts']['parts'], null, 'part' );
		self::assertNull( $parts['meta:note']['post'], 'Written ahead of the call: no read back of the note.' );
		self::assertSame( 'interrupted', self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => $run_id ) )['state'] );
		$begun = self::revert( $run_id );
		self::assertTrue( $begun['same_run'] );
		$back = self::revert_all( $run_id );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$outcome = array_column( self::revert_step( $back )['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $outcome['row']['state'], 'Read back by the step and still its own: back.' );
		self::assertSame( 'left', $outcome['meta:note']['state'], 'Never read back: left, though it holds the target.' );
		self::assertStringContainsString( 'never read it back', $outcome['meta:note']['note'] );
		self::assertSame( '"abc"', $outcome['meta:note']['value_before'] );
		self::assertSame( array( 'def' ), self::meta_a( (int) $a['contact'], 'note' ), 'The note stays as the call wrote it.' );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'], 'The row went back.' );
		self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] )['state'] );
	}

	public function testAnOptionFilterAsTheRowCallIsPreparedIsReadBeforeTheCallAndItsChangeIsAnotherHands(): void {
		// Codex round 4 of branch 11, item 4: what the row call writes besides
		// the row (with_row()) reads the default category of a post without
		// one through get_option() and its filters. It ran after the read
		// right before the call: a filter there that changed the row was
		// written over unseen, and the step closed as done. Now it runs before
		// that read: the change reads as another hand's, the object deviates.
		self::pair();
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ), 'as' => 'post' ) ) )['post'];
		wp_set_object_terms( $story_a, array(), 'category' );
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array(), 'taxonomy' => 'category' ) ) );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post' ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		$changed = false;
		$filter  = static function ( $value ) use ( $story_a, &$changed ) {
			global $wpdb;
			$preparing = false;
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
				$preparing = $preparing || ( 'AB_MCP_Sync_Post_Writer' === ( $frame['class'] ?? '' ) && 'with_row' === $frame['function'] );
			}
			if ( $preparing && ! $changed ) {
				$changed = true;
				$wpdb->update( $wpdb->posts, array( 'post_excerpt' => 'Changed by the filter' ), array( 'ID' => $story_a ) );
				clean_post_cache( $story_a );
			}
			return $value;
		};
		add_filter( 'option_default_category', $filter );
		try {
			$closed = self::finish( (int) $run['run_id'] );
		} finally {
			remove_filter( 'option_default_category', $filter );
		}
		self::assertTrue( $changed, 'The filter ran as the row call was prepared.' );
		self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
		$write = null;
		foreach ( self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => (int) $run['run_id'] ) )['steps'] as $step ) {
			if ( 'write' === $step['op'] ) {
				$write = $step;
			}
		}
		self::assertIsArray( $write );
		self::assertSame( 'unclear', $write['state'], json_encode( $write ) );
		self::assertStringContainsString( 'Another hand changed the part row within the step', (string) $write['parts']['object']['deviated']['why'] );
	}

	public function testAHookAsTheJournalIsSavedBeforeTheCallOfTheTermsIsSeenAndNothingIsWritten(): void {
		// Codex round 4 of branch 11, item 4: the engine saves the journal
		// between its read and the call of a part (written ahead of the call,
		// decision 18), through $wpdb and its filter query. The terms of a
		// post went straight to wp_set_object_terms(): a hook there that set
		// other terms was written over unseen. Now the terms go through the
		// helper: its last read sees the change, nothing is written, the
		// change stays. The row goes first (its save after it is the first
		// one); the save ahead of the call of the terms is the second.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		$third_a = wp_insert_term( 'Third', 'category' );
		self::assertIsArray( $third_a, is_wp_error( $third_a ) ? $third_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		self::b( array( array( 'op' => 'insert_term', 'name' => 'Third', 'taxonomy' => 'category', 'as' => 'term' ) ) );
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array( $other_b ), 'taxonomy' => 'category' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		$changed = false;
		$saves   = 0;
		$third   = (int) $third_a['term_id'];
		$hook    = static function ( $query ) use ( $story_a, $third, &$changed, &$saves ) {
			if ( $changed || 0 !== stripos( ltrim( (string) $query ), 'UPDATE' ) ) {
				return $query;
			}
			$saving = false;
			$parts  = false;
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
				$saving = $saving || ( 'AB_MCP_Sync_Run' === ( $frame['class'] ?? '' ) && 'update_step' === $frame['function'] );
				$parts  = $parts || ( 'AB_MCP_Sync_Engine' === ( $frame['class'] ?? '' ) && 'write_parts' === $frame['function'] );
			}
			if ( $saving && $parts && 2 === ++$saves ) {
				$changed = true;
				wp_set_object_terms( $story_a, array( $third ), 'category' );
			}
			return $query;
		};
		add_filter( 'query', $hook );
		try {
			$closed = self::finish( (int) $run['run_id'] );
		} finally {
			remove_filter( 'query', $hook );
		}
		self::assertTrue( $changed, 'The hook ran as the journal was saved before the call.' );
		self::assertSame( array( 'third' ), $slugs(), 'Not written: the change of the hook stays.' );
		self::assertSame( 'closed_findings', $closed['state'], json_encode( $closed ) );
		$write = null;
		foreach ( self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => (int) $run['run_id'] ) )['steps'] as $step ) {
			if ( 'write' === $step['op'] ) {
				$write = $step;
			}
		}
		self::assertIsArray( $write );
		self::assertStringContainsString( 'The part terms:category was not written', (string) $write['parts']['object']['deviated']['why'], json_encode( $write ) );
	}

	public function testTheDefaultCategoryOfTheRowGoingBackDoesNotTakeBackTermsAnotherHandChanged(): void {
		// Codex round 7, F2: a post in News, taken over by the step to the
		// default category of this site (the one wp_update_post() gives a post
		// without one). Before the way back another hand takes every category
		// off. Putting the row back, wp_update_post() gives the post the
		// default category again: exactly what the step read back (own_after),
		// yet not the step's own: what the row put back changed besides the
		// row is another hand's (the decision of 07.11.2026, no ownership
		// passes). The terms are left with their value before (not put back to
		// News over the other hand's removal), the step of the way back is
		// unclear. Before, the default category made the terms the step's own
		// again and News was written over the other hand's change.
		self::pair();
		$news_a = wp_insert_term( 'News', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		$news_b    = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$default_a = (int) get_option( 'default_category' );
		$default_b = (int) AB_MCP_IT_Sites::option_row( 'b', 'default_category' )['option_value'];
		self::assertGreaterThan( 0, $default_a );
		self::assertGreaterThan( 0, $default_b );
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $default_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		$default = get_term( $default_a, 'category' )->slug;
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( $default ), $slugs(), 'Taken over to the default category.' );
		wp_set_object_terms( $story_a, array(), 'category', false );
		self::assertSame( array(), $slugs(), 'Another hand took every category off.' );
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$step    = self::step( $back, 1 );
		$outcome = array_column( $step['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $outcome['row']['state'] );
		self::assertSame( 'left', $outcome['terms:category']['state'], json_encode( $step['result'] ) );
		self::assertStringContainsString( 'Putting the part row back changed the part terms:category besides it', (string) $outcome['terms:category']['note'], 'The halt of the way back for the object (Codex round 16) names the cause.' );
		self::assertSame( '"news"', $outcome['terms:category']['value_before'] );
		self::assertSame( array( $default ), $slugs(), 'The default category the row gave stands; News is not written over the other hand\'s removal.' );
		self::assertSame( 'unclear', $step['state'] );
		self::assertSame( 'closed_findings', $back['state'] );
	}

	public function testTagsAHookSetsAsTheCategoryGoesBackAreLeftNotTakenBack(): void {
		// Codex round 12: a post in News with tag Old, taken over to Other with
		// tag New. Another hand then sets the tag Third. On the way back, a
		// hook that sets the tag New as the category goes back to News fires;
		// the tags it set are another hand's (not the step's own, though they
		// hash as what the step wrote): they are left, not put back to Old.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		foreach ( array( 'old', 'new', 'third' ) as $tag ) {
			self::assertIsArray( wp_insert_term( $tag, 'post_tag' ) );
			self::b( array( array( 'op' => 'insert_term', 'name' => $tag, 'taxonomy' => 'post_tag', 'as' => 'term' ) ) );
		}
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ), 'tags_input' => array( 'old' ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ), 'tags_input' => array( 'old' ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ), 'tags_input' => array( 'new' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$tags    = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'post_tag' ) ) );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'new' ), $tags() );
		wp_set_object_terms( $story_a, array( 'third' ), 'post_tag', false );
		$news_id = (int) $news_a['term_id'];
		$hook    = static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a, $news_id, &$hook ) {
			if ( 'category' === $taxonomy && (int) $object_id === $story_a && has_term( $news_id, 'category', $story_a ) ) {
				remove_action( 'set_object_terms', $hook, 10 );
				wp_set_object_terms( $story_a, array( 'new' ), 'post_tag', false );
			}
		};
		add_action( 'set_object_terms', $hook, 10, 4 );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		remove_all_actions( 'set_object_terms' );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['terms:post_tag'], json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( array( 'new' ), $tags(), 'The tags the hook set stay; not put back to Old.' );
	}

	public function testAHookThatChangesAWrittenPartAsALaterPartIsWrittenDeviatesTheObject(): void {
		// Codex round 13: a hook of this site sets the plain meta label from
		// the category and the tag whenever their terms are set. The step
		// writes the label first (other/new, its target), then the category:
		// the hook makes the label other/old, then the tag: other/new again,
		// as the target. The change of the label in between is another
		// hand's: the object deviated, and nothing of it goes back by itself.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		foreach ( array( 'old', 'new' ) as $tag ) {
			self::assertIsArray( wp_insert_term( $tag, 'post_tag' ) );
			self::b( array( array( 'op' => 'insert_term', 'name' => $tag, 'taxonomy' => 'post_tag', 'as' => 'term' ) ) );
		}
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ), 'tags_input' => array( 'old' ) ) ) ), true );
		self::assertIsInt( $story_a );
		add_post_meta( $story_a, 'label', 'news/old' );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ), 'tags_input' => array( 'old' ) ) ), 'as' => 'post' ) ) )['post'];
		self::b( array( array( 'op' => 'add_meta', 'post' => $story_b, 'key' => 'label', 'value' => 'news/old' ) ) );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ), 'tags_input' => array( 'new' ) ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => $story_b, 'key' => 'label', 'value' => 'other/new' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$label = static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a ) {
			if ( (int) $object_id !== $story_a || ! in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) {
				return;
			}
			$cat = wp_get_object_terms( $story_a, 'category', array( 'fields' => 'slugs' ) );
			$tag = wp_get_object_terms( $story_a, 'post_tag', array( 'fields' => 'slugs' ) );
			update_post_meta( $story_a, 'label', ( $cat[0] ?? '' ) . '/' . ( $tag[0] ?? '' ) );
		};
		add_action( 'set_object_terms', $label, 10, 4 );
		$write = self::next( (int) $run['run_id'] );
		remove_all_actions( 'set_object_terms' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		self::assertSame( 'terms:category', $write['step']['parts']['object']['deviated']['part'], 'The call that changed another part.' );
		self::assertStringContainsString( 'meta:label', $write['step']['parts']['object']['deviated']['why'] );
		self::probe_ok();
		self::finish( (int) $run['run_id'] );
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['meta:label'], json_encode( self::step( $back, 1 )['result'] ) );
		self::assertNotSame( array( 'news/old' ), self::meta_a( $story_a, 'label' ), 'The label the hook wrote is not put back.' );
	}

	public function testAHookThatChangesAPartStillToWriteAndBackAgainDeviatesTheObject(): void {
		// Codex round 14: a hook of this site keeps total = price × quantity.
		// The step writes price (total becomes 40 by the hook), then quantity
		// (total 20 again, as the backup and the target), then total. The
		// change of total in between is another hand's, though it reads as
		// before by its own call: the object deviated, nothing goes back.
		self::pair();
		$a = self::pages_on_a( array( 'order' => 'An order.' ) );
		$b = self::pages_on_b( array( 'order' => 'An order.' ) );
		foreach ( array( 'price' => '10', 'quantity' => '2', 'total' => '20' ) as $key => $value ) {
			add_post_meta( (int) $a['order'], $key, $value );
			self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['order'], 'key' => $key, 'value' => $value ) ) );
		}
		self::paired( self::staged() );
		self::change_on_b( $b['order'], 'order', 'An order, on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['order'], 'key' => 'price', 'value' => '20' ) ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['order'], 'key' => 'quantity', 'value' => '1' ) ) );
		$planned = self::planned( array( 'order' ) );
		$run     = self::begun( $planned['args'] );
		$order   = (int) $a['order'];
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$keep = static function ( $meta_id, $object_id, $meta_key ) use ( $order ) {
			if ( (int) $object_id !== $order || ! in_array( $meta_key, array( 'price', 'quantity' ), true ) ) {
				return;
			}
			update_post_meta( $order, 'total', (string) ( (int) get_post_meta( $order, 'price', true ) * (int) get_post_meta( $order, 'quantity', true ) ) );
		};
		add_action( 'updated_post_meta', $keep, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_all_actions( 'updated_post_meta' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		self::assertSame( 'meta:price', $write['step']['parts']['object']['deviated']['part'], 'The call that changed another part.' );
		self::assertStringContainsString( 'meta:total', $write['step']['parts']['object']['deviated']['why'] );
		self::probe_ok();
		self::finish( (int) $run['run_id'] );
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertNotSame( 'restored', $outcome['meta:price'] ?? 'absent', json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( array( '20' ), self::meta_a( $order, 'price' ), 'Nothing of the object that deviated goes back.' );
	}

	public function testAHookThatAddsAndTakesAwayAKeyThePlanDoesNotNameDeviatesTheObject(): void {
		// Codex round 15: a hook of this site sets shortage=yes while reserved
		// exceeds available and takes the key away otherwise. Writing
		// available=1 adds shortage, writing reserved=0 takes it away again:
		// the end is the target, yet a call changed a key the plan does not
		// name. The object deviated; nothing goes back by itself.
		self::pair();
		$a = self::pages_on_a( array( 'stock' => 'A stock.' ) );
		$b = self::pages_on_b( array( 'stock' => 'A stock.' ) );
		foreach ( array( 'available' => '10', 'reserved' => '2' ) as $key => $value ) {
			add_post_meta( (int) $a['stock'], $key, $value );
			self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['stock'], 'key' => $key, 'value' => $value ) ) );
		}
		self::paired( self::staged() );
		self::change_on_b( $b['stock'], 'stock', 'A stock, on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['stock'], 'key' => 'available', 'value' => '1' ) ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['stock'], 'key' => 'reserved', 'value' => '0' ) ) );
		$planned = self::planned( array( 'stock' ) );
		$run     = self::begun( $planned['args'] );
		$stock   = (int) $a['stock'];
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$keep = static function ( $meta_id, $object_id, $meta_key ) use ( $stock ) {
			if ( (int) $object_id !== $stock || ! in_array( $meta_key, array( 'available', 'reserved' ), true ) ) {
				return;
			}
			if ( (int) get_post_meta( $stock, 'reserved', true ) > (int) get_post_meta( $stock, 'available', true ) ) {
				update_post_meta( $stock, 'shortage', 'yes' );
			} else {
				delete_post_meta( $stock, 'shortage' );
			}
		};
		add_action( 'updated_post_meta', $keep, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_all_actions( 'updated_post_meta' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		self::assertStringContainsString( 'meta:shortage', $write['step']['parts']['object']['deviated']['why'] );
		self::probe_ok();
		self::finish( (int) $run['run_id'] );
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertNotSame( 'restored', $outcome['meta:available'] ?? 'absent', json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( array( '1' ), self::meta_a( $stock, 'available' ), 'Nothing of the object that deviated goes back.' );
	}

	public function testAKeyAHookAddsAsACategoryGoesBackStopsTheWayBackOfTheObject(): void {
		// Codex round 16: a hook sets review_needed while category News and
		// tag new are on the post together and takes the key away otherwise.
		// The step took the post to Other and tag new; on the way back News
		// goes back first and the hook adds the key: putting a part back
		// changed a key the plan does not name, so nothing more of the
		// object goes back by itself (the tag stays new), and the object is
		// not back as a whole.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		foreach ( array( 'old', 'new' ) as $tag ) {
			self::assertIsArray( wp_insert_term( $tag, 'post_tag' ) );
			self::b( array( array( 'op' => 'insert_term', 'name' => $tag, 'taxonomy' => 'post_tag', 'as' => 'term' ) ) );
		}
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ), 'tags_input' => array( 'old' ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ), 'tags_input' => array( 'old' ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ), 'tags_input' => array( 'new' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$tags    = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'post_tag' ) ) );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'new' ), $tags() );
		$news_id = (int) $news_a['term_id'];
		$review  = static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a, $news_id ) {
			if ( (int) $object_id !== $story_a || ! in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) {
				return;
			}
			$slugs = wp_get_object_terms( $story_a, 'post_tag', array( 'fields' => 'slugs' ) );
			if ( has_term( $news_id, 'category', $story_a ) && in_array( 'new', $slugs, true ) ) {
				update_post_meta( $story_a, 'review_needed', 'yes' );
			} else {
				delete_post_meta( $story_a, 'review_needed' );
			}
		};
		add_action( 'set_object_terms', $review, 10, 4 );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		remove_all_actions( 'set_object_terms' );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['terms:post_tag'], json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( array( 'new' ), $tags(), 'Nothing more of the object goes back once a part changed what the plan does not name.' );
		self::assertNotSame( 'closed_reverted', $back['state'] );
	}

	public function testTheDefaultCategoryOfANewPostIsWrittenWithTheRowAndTheJournalSaysSo(): void {
		// wp_insert_post() gives a new post the default category with the row
		// (with_row()): the step's own, written with the row, and written as
		// its target by the step's own terms call right after; the journal
		// says both, and never calls it another hand's.
		self::pair();
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'fresh', 'A fresh story.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) ), 'as' => 'post' ) ) );
		self::paired( self::staged() );
		$planned = self::planned( array( 'fresh' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$write = self::next( (int) $run['run_id'] );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'done', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], 'state', 'part' );
		$notes = array_column( $write['step']['parts']['parts'], 'note', 'part' );
		self::assertSame( 'read', $parts['terms:category'] );
		self::assertStringContainsString( 'Written with the row by the core', (string) ( $notes['terms:category'] ?? '' ), 'The default category: the step\'s own, with the row.' );
		self::assertStringContainsString( 'Written as its target by the step after that', (string) ( $notes['terms:category'] ?? '' ) );
		self::assertStringNotContainsString( 'another hand', (string) ( $notes['terms:category'] ?? '' ) );
		$live = (int) $write['step']['result']['live_ref'];
		self::assertSame( array( 'other' ), array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $live, 'category' ) ) ) );
	}

	public function testTheWayBackDoesNotRepublishATopLevelPageWhileAMenuAddsPages(): void {
		// A published page taken over as draft; the way back would publish it
		// again while a menu adds pages by itself (decisions 21 and 23; A3):
		// the row is left as «check needed», nothing is published.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		update_option( 'nav_menu_options', array( 'auto_add' => array( (int) wp_create_nav_menu( 'Haupt' ) ) ) );
		$planned = self::planned( array( 'contact' ) );
		$n       = $planned['args']['select'][0];
		$run     = self::begun( $planned['args'] + array( 'as_draft' => array( $n ) ) );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'draft', self::row_a( (int) $a['contact'] )['post_status'] );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$parts = self::step( $back, 1 )['result']['parts'];
		$row   = array_values( array_filter( $parts, static fn( $p ) => 'row' === $p['part'] ) )[0];
		self::assertSame( 'check_needed', $row['state'] );
		self::assertStringContainsString( 'add it by itself', $row['note'] );
		self::assertSame( 'draft', self::row_a( (int) $a['contact'] )['post_status'], 'Nothing published.' );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		// The automatic off: the way back of another run puts it back.
		delete_option( 'nav_menu_options' );
	}

	/**
	 * «klick-rest-geht-live», Teil 4, b. A real menu of the live site adds new
	 * pages by itself. Prüft: a page of the top level published here that
	 * stays published is taken over and goes back, and the menu has its
	 * entries as before (_wp_auto_add_pages_to_menu() returns where the page
	 * was published already, wp-includes/nav-menu.php); a new page, a draft
	 * here that staging published and a page here published that staging
	 * scheduled stay locked.
	 * Sonst: red at 4516bf6f, the published page is locked; or a page is
	 * published into a menu nobody planned.
	 */
	public function testAPublishedPageThatStaysPublishedTouchesNoMenuThatAddsPages(): void {
		self::pair();
		$draft = array( 'post_status' => 'draft' );
		$later = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
		$a     = self::pages_on_a( array( 'contact' => 'Write to us.', 'termin' => 'Bald.' ) );
		$b     = self::pages_on_b( array( 'contact' => 'Write to us.', 'termin' => 'Bald.' ) );
		self::assertIsInt( wp_insert_post( wp_slash( self::page( 'entwurf', 'Noch nicht.', $draft ) ), true ) );
		$b['entwurf'] = (string) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'entwurf', 'Noch nicht.', $draft ), 'as' => 'id' ) ) )['id'];
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::change_on_b( $b['entwurf'], 'entwurf', 'Jetzt schon.' );
		self::change_on_b( $b['termin'], 'termin', 'Bald.', array( 'post_status' => 'future', 'post_date' => $later, 'post_date_gmt' => $later ) );
		$b['neu'] = self::pages_on_b( array( 'neu' => 'Neu.' ) )['neu'];
		$menu     = wp_create_nav_menu( 'Hauptmenü' );
		self::assertIsInt( $menu );
		wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => (int) $a['termin'], 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
		update_option( 'nav_menu_options', array( 'auto_add' => array( $menu ) ) );
		$entries = static fn(): array => array_map( static fn( $item ): int => (int) $item->object_id, wp_get_nav_menu_items( $menu, array( 'post_status' => 'publish,draft' ) ) );
		self::assertSame( array( (int) $a['termin'] ), $entries() );

		$check = self::next( (int) self::begun( self::planned( array( 'contact', 'entwurf', 'termin', 'neu' ) )['args'] )['run_id'] );
		self::assertSame( 'closed_aborted', $check['state'] );
		$locks = array_column( $check['step']['result']['findings'], 'lock', 'staging_ref' );
		ksort( $locks );
		$want = array_fill_keys( array( $b['entwurf'], $b['termin'], $b['neu'] ), 'post:menu_automatic' );
		ksort( $want );
		self::assertSame( $want, $locks, (string) json_encode( $check['step']['result']['findings'] ) );

		$run = self::begun( self::planned( array( 'contact' ) )['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$row = self::row_a( (int) $a['contact'] );
		self::assertSame( array( 'publish', 'Write to us on staging.' ), array( $row['post_status'], $row['post_content'] ) );
		wp_cache_flush();
		self::assertSame( array( (int) $a['termin'] ), $entries(), 'The menu as before.' );
		self::assertSame( 'closed_reverted', self::revert_all( (int) self::revert( (int) $run['run_id'] )['run_id'] )['state'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
		wp_cache_flush();
		self::assertSame( array( (int) $a['termin'] ), $entries() );
		wp_delete_nav_menu( $menu );
		delete_option( 'nav_menu_options' );
	}

	/* ----------------------------- GitHub Codex round 1 on free#137 */

	public function testAMetaCallThatChangedThePartAndThenFailedLeavesTheObjectWithTheOldValues(): void {
		// P1: a key of two rows here, two on staging with another value:
		// write_meta() removes the rows here, then a filter of this site
		// refuses the new ones. The call answers with an error after it
		// changed the part: the object deviated (the one boundary of
		// 07.11.2026), nothing of it is put back: the rows stay removed, the
		// row written before stays with the staging content, each left with
		// its value before in the answer; the journal says the call failed
		// after it changed the part. Before, the step turned and put both back.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		add_post_meta( (int) $a['contact'], 'note', 'abc' );
		add_post_meta( (int) $a['contact'], 'note', 'def' );
		self::b(
			array(
				array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ),
				array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ),
			)
		);
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		// update_post_meta() without a previous value sets every row of the key.
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'xyz' ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$contact = (int) $a['contact'];
		self::assertSame( array( 'abc', 'def' ), self::meta_a( $contact, 'note' ) );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$refuse = static fn( $check, $object_id, $meta_key ) => ( (int) $object_id === $contact && 'note' === $meta_key ) ? false : $check;
		add_filter( 'add_post_metadata', $refuse, 10, 3 );
		$write = self::next( (int) $run['run_id'] );
		remove_filter( 'add_post_metadata', $refuse, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['meta:note']['state'], 'The rows the failed call removed stay removed.' );
		self::assertSame( 'left', $parts['row']['state'], 'The row written before stays as well.' );
		self::assertStringContainsString( 'after it changed the part', (string) $parts['meta:note']['note'], 'The journal says the call failed after it changed the part.' );
		self::assertTrue( $parts['meta:note']['own'], 'Its own call changed it (a description; nothing of a deviated object goes back).' );
		self::assertSame( '"abc", "def"', $parts['meta:note']['value_before'], 'The two values before, in the order of their rows.' );
		self::assertStringContainsString( 'failed', $write['step']['parts']['object']['deviated']['why'] );
		self::assertStringContainsString( 'after it changed the part', $write['step']['parts']['object']['deviated']['why'] );
		self::assertStringContainsString( 'deviated within the step', $write['step']['result']['message'] );
		self::assertSame( array(), self::meta_a( $contact, 'note' ), 'Nothing is put back by itself: the rows stay removed.' );
		self::assertSame( 'Write to us on staging.', self::row_a( $contact )['post_content'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact );
		self::assertSame( 'unclear', $pair['state'] );
		self::assertSame( 'proposal', $pair['base_origin'], 'The pair keeps its bases of before.' );
	}

	public function testTheWayBackPutsTheRowBackBeforeTheTermsSoAPostWithoutACategoryStaysWithout(): void {
		// P2: a post without a category here and on staging (set so past the
		// editor), paired; staging gives it a category. wp_update_post() gives
		// a post without a category the default one with the row (with_row()),
		// so the way back puts the row back first and the terms after it,
		// which undo that side effect; then every part is read again against
		// the backup. Before, the terms went back first and the row after
		// them, which gave the post the default category once more while the
		// way back said restored.
		self::pair();
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ) ), true );
		self::assertIsInt( $story_a );
		wp_set_object_terms( $story_a, array(), 'category', false );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post' ) ), 'as' => 'post' ) ) )['post'];
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array(), 'taxonomy' => 'category' ) ) );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::assertSame( array(), $slugs(), 'No category here.' );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $story_a );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$write = self::next( (int) $run['run_id'] );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'done', $write['step']['state'], json_encode( $write['step'] ) );
		self::assertSame( array( 'other' ), $slugs() );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( self::step( $back, 1 )['result'] ) );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'restored', $outcome['row'] );
		self::assertSame( 'restored', $outcome['terms:category'] );
		self::assertSame( array(), $slugs(), 'No category, as before the run: the default category wp_update_post() gave the post with the row was undone by the terms put back after it, and read so.' );
		self::assertSame( $before, self::row_a( $story_a ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'active', $pair['state'] );
	}

	public function testTheDefaultCategoryTheRowGivesBackLeavesTheTermsOfAPostTheStepEmptied(): void {
		// A post in News here, paired so; staging takes its category away (set
		// so past the editor: WordPress itself gives every post a category).
		// The step writes the row (which keeps News with it) and then the
		// terms: none. On the way back the row goes first: wp_update_post()
		// gives the post, which has no category then, the default one. That
		// change is another hand's (the core's side effect), never the step's
		// own (the decision of 07.11.2026 after Codex round 7, F2: no
		// ownership passes to the row put back): the terms are left with their
		// value before, the step of the way back is unclear, and a person sets
		// the category by hand. Before, the terms went back to News. This is the
		// one case of an ordinary way back the one boundary reaches (reported to
		// the lead).
		self::pair();
		$news_a = wp_insert_term( 'News', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		// The content first (wp_update_post() would give a post without a
		// category the default one), then the category taken away.
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post' ) );
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array(), 'taxonomy' => 'category' ) ) );
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $story_a );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array(), $slugs(), 'The step wrote the target: no category.' );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		$step  = self::step( $back, 1 );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $step['result'] ) );
		$outcome = array_column( $step['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $outcome['row']['state'] );
		self::assertSame( 'left', $outcome['terms:category']['state'], 'The default category the row gave back is not the step\'s own: left.' );
		self::assertStringContainsString( 'Putting the part row back changed the part terms:category besides it', (string) $outcome['terms:category']['note'], 'The halt names the cause.' );
		self::assertSame( '"news"', $outcome['terms:category']['value_before'] );
		self::assertSame( 'unclear', $step['state'] );
		$default = get_term( (int) get_option( 'default_category' ), 'category' );
		self::assertSame( array( $default->slug ), $slugs(), 'The default category the row gave stands; News is not written over it.' );
		self::assertSame( $before, self::row_a( $story_a ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testAPartAHookChangedAfterItWasPutBackIsUnclearNotRestored(): void {
		// The check after the parts went back: a post in News with a note,
		// changed on staging in content, note and category. The way back puts
		// the row, the meta and then the terms back; a hook of this site
		// reacting to the terms (set_object_terms) writes the note once more.
		// Every part is read again against the backup: the note reads other
		// than the backup, so it is unclear, the object went back only in
		// part, the pair is unclear. Before, the way back said restored.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		add_post_meta( $story_a, 'note', 'abc' );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::b( array( array( 'op' => 'add_meta', 'post' => $story_b, 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		self::b( array( array( 'op' => 'update_meta', 'post' => $story_b, 'key' => 'note', 'value' => 'def' ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $story_a );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'def' ), self::meta_a( $story_a, 'note' ) );
		// The hook reacts to the terms put back (News again; the row put back
		// before passes the categories of the moment, Other, through the same
		// action) and writes the note once more, as a plugin keeping a field
		// of its own in step with the category would.
		$news_id = (int) $news_a['term_id'];
		$hook    = static function ( $object_id, $terms, $tt_ids, $taxonomy ) use ( $story_a, $news_id, &$hook ) {
			if ( 'category' === $taxonomy && (int) $object_id === $story_a && in_array( $news_id, array_map( 'intval', (array) $terms ), true ) ) {
				remove_action( 'set_object_terms', $hook, 10 );
				update_post_meta( $story_a, 'note', 'set by a hook' );
			}
		};
		add_action( 'set_object_terms', $hook, 10, 4 );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		remove_all_actions( 'set_object_terms' );
		self::assertSame( 'closed_findings', $back['state'] );
		$step    = self::step( $back, 1 );
		$outcome = array_column( $step['result']['parts'], 'state', 'part' );
		$notes   = array_column( $step['result']['parts'], 'note', 'part' );
		self::assertSame( 'restored', $outcome['row'] );
		self::assertSame( 'restored', $outcome['terms:category'] );
		self::assertSame( 'unclear', $outcome['meta:note'], 'Put back, then changed by the hook: read again, other than the backup.' );
		self::assertStringContainsString( 'after the parts went back', (string) ( $notes['meta:note'] ?? '' ) );
		self::assertSame( 'unclear', $step['state'] );
		self::assertStringContainsString( 'went back only in part', $step['result']['message'] );
		self::assertSame( array( 'set by a hook' ), self::meta_a( $story_a, 'note' ), 'What the hook wrote stands; the way back writes nothing twice.' );
		self::assertSame( $before, self::row_a( $story_a ) );
		self::assertSame( array( 'news' ), array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	/* --------- Codex round 6 on branch 8: ownership a mark of its own */

	public function testAChangeByAnotherHandBeforeARefusedMetaCallIsNotTheStepsOwnAndStays(): void {
		// N1: a note of alt here, neu on staging. A hook of this site reacting
		// to the row sets the note to fremd (another hand); the filter that
		// would refuse the step's own meta call is never reached. Before, the
		// step compared the read back with the backup, took the other hand's
		// value for its own change, put it back to alt and said restored. Now
		// the note reads back with the row other than before the row call and
		// other than what the row was to write: another hand's (foreign), and
		// the object deviated right there (the one boundary of 07.11.2026):
		// the step makes no further call, the other hand's value stands, the
		// row written before stays as well, each left with its value before,
		// the step is unclear, and the way back leaves the object whole.
		self::pair();
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		add_post_meta( $contact, 'note', 'alt' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'alt' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'neu' ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $contact );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$refuse = static fn( $check, $object_id, $meta_key ) => ( (int) $object_id === $contact && 'note' === $meta_key ) ? false : $check;
		$hand   = static function ( $post_id ) use ( $contact, $refuse, &$hand ) {
			if ( (int) $post_id !== $contact ) {
				return;
			}
			remove_action( 'save_post', $hand, 10 );
			update_post_meta( $contact, 'note', 'fremd' );
			add_filter( 'update_post_metadata', $refuse, 10, 3 );
			add_filter( 'add_post_metadata', $refuse, 10, 3 );
			add_filter( 'delete_post_metadata', $refuse, 10, 3 );
		};
		add_action( 'save_post', $hand, 10, 1 );
		$write = self::next( (int) $run['run_id'] );
		remove_action( 'save_post', $hand, 10 );
		remove_filter( 'update_post_metadata', $refuse, 10 );
		remove_filter( 'add_post_metadata', $refuse, 10 );
		remove_filter( 'delete_post_metadata', $refuse, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['meta:note']['state'], 'Changed by another hand with the row: the other hand\'s value stays.' );
		self::assertFalse( $parts['meta:note']['own'], 'The step owns nothing of the note: what it holds is the other hand\'s.' );
		self::assertStringContainsString( 'another hand', (string) $parts['meta:note']['note'] );
		self::assertNull( $parts['meta:note']['post'] ?? null, 'The step made no call for the note: it ended with the row.' );
		self::assertSame( 'meta:note', $write['step']['parts']['object']['deviated']['part'] );
		self::assertStringContainsString( 'Another hand changed the part meta:note', $write['step']['parts']['object']['deviated']['why'] );
		self::assertSame( '"alt"', $parts['meta:note']['value_before'] );
		self::assertSame( array( 'fremd' ), self::meta_a( $contact, 'note' ), 'The other hand\'s value stands; it is not put back to the backup.' );
		self::assertSame( 'left', $parts['row']['state'], 'The row written before stays: nothing of a deviated object is put back.' );
		self::assertTrue( $parts['row']['own'], 'The row is the step\'s own: its call changed it (a description).' );
		self::assertStringContainsString( 'post_content: 12 bytes (', $parts['row']['value_before'] );
		self::assertSame( 'Write to us on staging.', self::row_a( $contact )['post_content'] );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		// The way back of the closed run: the object deviated, so the row is
		// left as well as the note.
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['row'] );
		self::assertSame( 'left', $outcome['meta:note'], 'Not the run\'s own.' );
		self::assertSame( array( 'fremd' ), self::meta_a( $contact, 'note' ), 'The way back leaves the other hand\'s value.' );
		self::assertSame( 'Write to us on staging.', self::row_a( $contact )['post_content'], 'The way back leaves the row of the deviated object.' );
		self::assertNotSame( $before, self::row_a( $contact ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testATemplateAHookChangedWithTheRowIsNotTheStepsOwnAndTheWayBackLeavesIt(): void {
		// N2: the core stores _wp_page_template with the row (page_template,
		// B7); a hook of this site reacting to the saved page sets another
		// template right after. The template reads back other than what the
		// row was to write: not provably the step's own, the object deviated,
		// left with the row, the step unclear. Before, the way back took the
		// hash it had read back for the step's own (left did not exclude it)
		// and put the hook's template back to none. Now the step owns nothing
		// of the part, and the way back leaves the object whole.
		self::pair();
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		self::paired( self::staged() );
		$templates = wp_get_theme()->get_page_templates( null, 'page' );
		self::assertNotEmpty( $templates, 'The theme of the test site offers a template for pages: ' . get_stylesheet() );
		$template = (string) array_key_first( $templates );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.', array( 'meta_input' => array( '_wp_page_template' => $template ) ) );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $contact );
		self::assertSame( array(), self::meta_a( $contact, '_wp_page_template' ), 'No template here before.' );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		// The hook stores default (a name the theme does not offer would make
		// wp_update_post() refuse the row on the way back, invalid_page_template,
		// a case of its own).
		$hand = static function ( $post_id ) use ( $contact, &$hand ) {
			if ( (int) $post_id === $contact ) {
				remove_action( 'save_post', $hand, 10 );
				update_post_meta( $contact, '_wp_page_template', 'default' );
			}
		};
		add_action( 'save_post', $hand, 10, 1 );
		$write = self::next( (int) $run['run_id'] );
		remove_action( 'save_post', $hand, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], 'Written as its target, left: the object deviated.' );
		self::assertSame( 'left', $parts['meta:_wp_page_template']['state'], 'Read back other than what the row was to write: not provably the step\'s own.' );
		self::assertFalse( $parts['meta:_wp_page_template']['own'], 'The step owns nothing of the template.' );
		self::assertStringContainsString( 'not provably', (string) $parts['meta:_wp_page_template']['note'] );
		self::assertSame( 'none (no row of the key)', $parts['meta:_wp_page_template']['value_before'] );
		self::assertSame( 'meta:_wp_page_template', $write['step']['parts']['object']['deviated']['part'] );
		self::assertSame( array( 'default' ), self::meta_a( $contact, '_wp_page_template' ), 'The hook\'s template stands.' );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		// The way back of the closed run: the object deviated, so the row is
		// left as well as the template, whatever hash the step read back.
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['row'] );
		self::assertSame( 'left', $outcome['meta:_wp_page_template'], 'Not the run\'s own: the way back never takes it back.' );
		self::assertSame( array( 'default' ), self::meta_a( $contact, '_wp_page_template' ), 'The way back leaves the hook\'s template.' );
		self::assertSame( 'Write to us on staging.', self::row_a( $contact )['post_content'], 'The way back leaves the row of the deviated object.' );
		self::assertNotSame( $before, self::row_a( $contact ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact );
		self::assertSame( 'unclear', $pair['state'] );
	}

	/** @param bool $by_hand Whether a person changed the terms before the way back began. */
	#[TestWith( array( false ) )]
	#[TestWith( array( true ) )]
	public function testTermsAHookChangedAsTheRowWentBackAreLeftNotWrittenOver( bool $by_hand ): void {
		// N3: a post in News here, taken over with Other. On the way back a
		// hook of this site reacting to the row put back sets a third
		// category. The terms are decided afresh after the row went back: they
		// hold the hook's category, not what the step wrote, so they are left
		// and the object is unclear. Before, the terms were decided on the
		// state read before the row went back (Other, the step's own): News
		// was written over the hook's category and the way back said restored.
		// Why they stay (stays): changed only where a person had changed them
		// before the way back began, else it failed at its own hook.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		$third_a = wp_insert_term( 'Third', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		self::assertIsArray( $third_a, is_wp_error( $third_a ) ? $third_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $story_a );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::assertSame( array( 'other' ), $slugs() );
		// The hook reacts to the row put back (wp_update_post() fires
		// wp_insert_post) and sets the third category once.
		$third_id = (int) $third_a['term_id'];
		if ( $by_hand ) {
			wp_set_object_terms( $story_a, array( (int) $other_a['term_id'], (int) $news_a['term_id'] ), 'category', false );
		}
		$hand     = static function ( $post_id, $post, $update ) use ( $story_a, $third_id, &$hand ) {
			if ( $update && (int) $post_id === $story_a ) {
				remove_action( 'wp_insert_post', $hand, 10 );
				wp_set_object_terms( $story_a, array( $third_id ), 'category', false );
			}
		};
		add_action( 'wp_insert_post', $hand, 10, 3 );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		remove_action( 'wp_insert_post', $hand, 10 );
		$step = self::step( $back, 1 );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $step['result'] ) );
		$outcome = array_column( $step['result']['parts'], 'state', 'part' );
		$notes   = array_column( $step['result']['parts'], 'note', 'part' );
		self::assertSame( $by_hand ? 'changed' : 'failed', $step['result']['stays'] );
		self::assertSame( 'restored', $outcome['row'] );
		self::assertSame( 'left', $outcome['terms:category'], 'Decided afresh after the row went back: the hook\'s category, not the step\'s own.' );
		self::assertStringContainsString( 'changed since the step wrote it', (string) ( $notes['terms:category'] ?? '' ) );
		self::assertStringContainsString( 'The way back stopped for this object. Putting the part row back changed the part terms:category besides it', (string) ( $notes['terms:category'] ?? '' ), 'The halt names the cause (a hook of this site).' );
		self::assertSame( 'unclear', $step['state'] );
		self::assertSame( array( 'third' ), $slugs(), 'The hook\'s category stands; News is not written over it.' );
		self::assertSame( $before, self::row_a( $story_a ) );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testADeviatedObjectIsLeftWholeOnTheWayBackOfTheClosedRunToo(): void {
		// The one boundary on the way back (the decision of 07.11.2026): a
		// filter of this site changes the title as the row is written, so the
		// row deviates and the object is left within the boundary. The run
		// closes with findings; wp_site_revert for the closed run names the
		// object as left in its preview, and its way back leaves every part
		// of the object with its value before, though the row still holds what
		// the step read back (own_after): decide() answers left for every part
		// of a deviated object. Before (N4), the step turned, and the way back
		// put the row back where it still held the step's own hash.
		self::pair();
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $contact );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$once = static function ( array $data ) use ( &$once ): array {
			remove_filter( 'wp_insert_post_data', $once );
			$data['post_title'] = 'Changed by a filter';
			return $data;
		};
		add_filter( 'wp_insert_post_data', $once );
		$write = self::next( (int) $run['run_id'] );
		remove_all_filters( 'wp_insert_post_data' );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'unclear', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'] );
		self::assertTrue( $parts['row']['own'], 'The step\'s own call changed the row (a description).' );
		self::assertSame( 'Changed by a filter', self::row_a( $contact )['post_title'], 'Left as the filter wrote it.' );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact );
		self::assertSame( 'unclear', $pair['state'] );
		// The preview of the way back names what will happen: left.
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( 'stays', $preview['preview']['steps'][0]['will'] );
		self::assertCount( 6, $preview['preview']['limits'], 'The limits of the way back name the one boundary (and, since Z8b limit 10, the font a run took out; since T2-P4b, the trash).' );
		// The way back: every part of the deviated object is left, the row
		// though it holds what the step read back.
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$step    = self::step( $back, 1 );
		$outcome = array_column( $step['result']['parts'], null, 'part' );
		self::assertSame( 'left', $outcome['row']['state'], json_encode( $step['result'] ) );
		self::assertStringContainsString( 'deviated within its step', (string) $outcome['row']['note'] );
		self::assertStringContainsString( 'post_title: "Contact"', $outcome['row']['value_before'] );
		self::assertStringContainsString( 'post_content: 12 bytes (', $outcome['row']['value_before'] );
		self::assertSame( 'unclear', $step['state'] );
		self::assertStringContainsString( 'deviated within its step', $step['result']['message'] );
		self::assertSame( 'closed_findings', $back['state'] );
		self::assertSame( 'Changed by a filter', self::row_a( $contact )['post_title'], 'The way back leaves the row of the deviated object.' );
		self::assertNotSame( $before, self::row_a( $contact ) );
		self::assertSame( 'unclear', AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact )['state'] );
	}

	public function testARowCallRefusedBeforeItWroteFailsTheStepAndNothingIsLeft(): void {
		// A filter of this site refuses the one wp_update_post() of the step
		// (wp_insert_post_empty_content, as a plugin that fails on one save
		// would): the call answered with an error and changed nothing, so the
		// object deviated, but no part differs from the backup: the step is
		// failed, nothing is left, the pair stays as it was. The way back of
		// the closed run finds every part as the backup.
		self::pair();
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$before  = self::row_a( $contact );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$refuse = static function ( $maybe_empty, $postarr ) use ( $contact, &$refuse ) {
			if ( isset( $postarr['ID'] ) && (int) $postarr['ID'] === $contact ) {
				remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );
				return true;
			}
			return $maybe_empty;
		};
		add_filter( 'wp_insert_post_empty_content', $refuse, 10, 2 );
		$write = self::next( (int) $run['run_id'] );
		remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );
		self::assertIsArray( $write, is_wp_error( $write ) ? $write->get_error_message() : '' );
		self::assertSame( 'failed', $write['step']['state'], json_encode( $write['step'] ) );
		$parts = array_column( $write['step']['parts']['parts'], null, 'part' );
		self::assertSame( 'failed', $parts['row']['state'] );
		self::assertStringContainsString( 'changed nothing of the part', (string) $parts['row']['note'] );
		self::assertArrayNotHasKey( 'value_before', $parts['row'], 'Nothing is left: no value before.' );
		self::assertSame( 'row', $write['step']['parts']['object']['deviated']['part'], 'The object keeps its mark although nothing differs from the backup (Codex round 9).' );
		self::assertStringContainsString( 'Nothing was written', $write['step']['result']['message'] );
		self::assertSame( $before, self::row_a( $contact ), 'The object is as before the step.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $contact );
		self::assertSame( 'active', $pair['state'], 'Nothing was written: the pair stays as it was.' );
		self::probe_ok();
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		// The way back of the closed run: every part is as the backup; the
		// preview says the object stays (nothing of it goes back by itself),
		// the way back names every part unchanged (Codex rounds 8, 11).
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( 'stays', $preview['preview']['steps'][0]['will'] );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( 'unchanged', array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' )['row'] );
		self::assertSame( $before, self::row_a( $contact ) );
	}

	public function testThePreviewOfAStepFailedAsTheBackupSaysLeftOnceAnotherHandChangedTheObject(): void {
		// Codex rounds 10 and 11: the row call refused before it wrote, the
		// step failed with its object as the backup; then another hand edits
		// the title. The preview says the object stays (it claims nothing of
		// what it holds now), and the way back leaves the edited row.
		self::pair();
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::assertSame( 'done', self::next( (int) $run['run_id'] )['step']['state'] );
		$refuse = static function ( $maybe_empty, $postarr ) use ( $contact, &$refuse ) {
			if ( isset( $postarr['ID'] ) && (int) $postarr['ID'] === $contact ) {
				remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );
				return true;
			}
			return $maybe_empty;
		};
		add_filter( 'wp_insert_post_empty_content', $refuse, 10, 2 );
		$write = self::next( (int) $run['run_id'] );
		remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );
		self::assertSame( 'failed', $write['step']['state'], json_encode( $write['step'] ) );
		self::probe_ok();
		self::finish( (int) $run['run_id'] );
		$edited = wp_update_post( array( 'ID' => $contact, 'post_title' => 'Edited by hand' ), true );
		self::assertSame( $contact, $edited );
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( 'stays', $preview['preview']['steps'][0]['will'] );
		$begun   = self::revert( (int) $run['run_id'] );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['row'] );
		self::assertSame( 'Edited by hand', self::row_a( $contact )['post_title'] );
	}

	public function testAJournalThatMarksAPartForeignLeavesTheWholeObjectOnTheWayBack(): void {
		// Codex round 8: a step whose request ended after a part was marked as
		// changed by another hand (seen_before(), written ahead of the call)
		// and before the object was marked deviated. The way back reads the
		// mark: the object deviated all the same, nothing of it goes back,
		// the row included. Simulated on the journal of a written step.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		$run_id  = (int) $run['run_id'];
		self::assertSame( 'closed_done', self::finish( $run_id )['state'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		$step    = AB_MCP_Sync_Run::step( $run_id, 2 );
		$journal = $step['parts'];
		self::assertArrayHasKey( 'deviated', $journal['object'] );
		$journal['object']['deviated'] = null;
		foreach ( $journal['parts'] as $k => $part ) {
			if ( 'row' !== $part['part'] ) {
				$journal['parts'][ $k ]['foreign'] = true;
			}
		}
		$any = false;
		foreach ( $journal['parts'] as $part ) {
			$any = $any || ! empty( $part['foreign'] );
		}
		if ( ! $any ) {
			$journal['parts'][0]['foreign'] = true;
		}
		$set = AB_MCP_Sync_Run::update_step( $run_id, 2, array( 'parts' => $journal ), 'done' );
		self::assertNotInstanceOf( WP_Error::class, $set );
		$preview = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run_id ) );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertSame( 'stays', $preview['preview']['steps'][0]['will'] );
		$begun   = self::revert( $run_id );
		$back    = self::revert_all( (int) $begun['run_id'] );
		$outcome = array_column( self::step( $back, 1 )['result']['parts'], 'state', 'part' );
		self::assertSame( 'left', $outcome['row'], json_encode( self::step( $back, 1 )['result'] ) );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing of the object goes back.' );
	}

	public function testAPostWithACategoryAndATagAndAPageWithATemplateGoOverAndBackWithEveryPartRestored(): void {
		// The ordinary case under the one boundary (the decision of
		// 07.11.2026, to be checked: does the boundary reach ordinary content?):
		// a post with a category and a tag, changed on staging in content,
		// category and tag, and a page given a template on staging, go over in
		// one run without a deviation (every part read as its target, no mark
		// of another hand, no deviation), and the way back puts every part back
		// (restored where the step wrote it, unchanged where it did not); the
		// objects are byte for byte as before, the pairs back to their
		// snapshots, the run closed as reverted.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		$tip_a   = wp_insert_term( 'Tip', 'post_tag' );
		$hint_a  = wp_insert_term( 'Hint', 'post_tag' );
		foreach ( array( $news_a, $other_a, $tip_a, $hint_a ) as $term ) {
			self::assertIsArray( $term, is_wp_error( $term ) ? $term->get_error_message() : '' );
		}
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		self::b( array( array( 'op' => 'insert_term', 'name' => 'Tip', 'taxonomy' => 'post_tag', 'as' => 'term' ) ) );
		self::b( array( array( 'op' => 'insert_term', 'name' => 'Hint', 'taxonomy' => 'post_tag', 'as' => 'term' ) ) );
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ), 'tags_input' => array( 'Tip' ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ), 'tags_input' => array( 'Tip' ) ) ), 'as' => 'post' ) ) )['post'];
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		$contact = (int) $a['contact'];
		self::paired( self::staged() );
		$templates = wp_get_theme()->get_page_templates( null, 'page' );
		self::assertNotEmpty( $templates, 'The theme of the test site offers a template for pages: ' . get_stylesheet() );
		$template = (string) array_key_first( $templates );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ), 'tags_input' => array( 'Hint' ) ) );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.', array( 'meta_input' => array( '_wp_page_template' => $template ) ) );
		$slugs = static fn( string $taxonomy ): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, $taxonomy ) ) );
		self::assertSame( array( 'news' ), $slugs( 'category' ) );
		self::assertSame( array( 'tip' ), $slugs( 'post_tag' ) );
		$planned      = self::planned( array( 'story', 'contact' ) );
		$run          = self::begun( $planned['args'] );
		$story_before = self::row_a( $story_a );
		$page_before  = self::row_a( $contact );
		self::probe_ok();
		$closed = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], json_encode( $closed ) );
		$closed = self::gated( 'wp_site_push', array( 'action' => 'status', 'run_id' => (int) $run['run_id'] ) );
		foreach ( $closed['steps'] as $step ) {
			if ( 'write' !== $step['op'] ) {
				continue;
			}
			self::assertSame( 'done', $step['state'], json_encode( $step ) );
			self::assertNull( $step['parts']['object']['deviated'], 'No deviation.' );
			foreach ( $step['parts']['parts'] as $part ) {
				self::assertSame( 'read', $part['state'], $part['part'] );
				self::assertArrayNotHasKey( 'deviated', $part );
				self::assertArrayNotHasKey( 'value_before', $part );
			}
		}
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'] );
		self::assertSame( array( 'other' ), $slugs( 'category' ) );
		self::assertSame( array( 'hint' ), $slugs( 'post_tag' ) );
		self::assertSame( array( $template ), self::meta_a( $contact, '_wp_page_template' ) );
		// The way back: every part back, the objects as before.
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], json_encode( $back ) );
		$back = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => (int) $begun['run_id'] ) );
		foreach ( $back['steps'] as $step ) {
			self::assertSame( 'done', $step['state'] );
			foreach ( $step['result']['parts'] as $part ) {
				self::assertContains( $part['state'], array( 'restored', 'unchanged' ), json_encode( $part ) );
			}
		}
		self::assertSame( $story_before, self::row_a( $story_a ) );
		self::assertSame( $page_before, self::row_a( $contact ) );
		self::assertSame( array( 'news' ), $slugs( 'category' ) );
		self::assertSame( array( 'tip' ), $slugs( 'post_tag' ) );
		self::assertSame( array(), self::meta_a( $contact, '_wp_page_template' ) );
		foreach ( array( $story_a, $contact ) as $id ) {
			$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $id );
			self::assertSame( array( 'active', 'proposal' ), array( $pair['state'], $pair['base_origin'] ), 'The pair went back to its snapshot.' );
		}
	}

	public function testTheWayBackAsksTheRightsAtTheObjectAndLeavesAPartTheAccountMayNotWrite(): void {
		// GitHub Codex round 2 on free#137 (P2): the way back checked the owner
		// of the run, never the rights at the object, so an account that lost
		// the right to a post, a key or a term since the run wrote could still
		// put them back. Now every part asks the rights of the forward write
		// right before it goes back (decision 28): a key a filter of this site
		// protects (auth_post_meta_note), a page the account may not edit, a
		// term it may not assign are left with their values before; the other
		// parts go back, the run closes with findings.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		$a       = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b       = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$contact = (int) $a['contact'];
		$about   = (int) $a['about'];
		add_post_meta( $contact, 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ) ) );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.' );
		$planned = self::planned( array( 'story', 'contact', 'about' ) );
		$run     = self::begun( $planned['args'] );
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'def' ), self::meta_a( $contact, 'note' ) );
		self::assertSame( array( 'other' ), $slugs() );
		self::assertSame( 'About us, on staging.', self::row_a( $about )['post_content'] );
		// The account loses three rights before the way back: the key note (a
		// filter of this site, as WordPress protects a key), the page about
		// (edit_post), the term News (assign_term).
		add_filter( 'auth_post_meta_note', '__return_false' );
		$news_id = (int) $news_a['term_id'];
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $about, $news_id ) {
				if ( 'edit_post' === $cap && isset( $args[0] ) && (int) $args[0] === $about ) {
					return array( 'do_not_allow' );
				}
				if ( 'assign_term' === $cap && isset( $args[0] ) && (int) $args[0] === $news_id ) {
					return array( 'do_not_allow' );
				}
				return $caps;
			},
			10,
			4
		);
		self::assertFalse( current_user_can( 'edit_post_meta', $contact, 'note' ) );
		self::assertFalse( current_user_can( 'edit_post', $about ) );
		self::assertFalse( current_user_can( 'assign_term', $news_id ) );
		self::assertTrue( current_user_can( 'edit_post', $contact ) );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$back  = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => (int) $begun['run_id'] ) );
		$steps = array();
		foreach ( $back['steps'] as $step ) {
			if ( 'revert' === $step['op'] ) {
				$steps[ (int) $step['result']['live_ref'] ] = $step;
			}
		}
		// contact: the row back, the key left with its value before.
		$parts = array_column( $steps[ $contact ]['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $parts['row']['state'], json_encode( $parts ) );
		self::assertSame( 'left', $parts['meta:note']['state'] );
		self::assertStringContainsString( 'This account may not edit the meta key note of the post on this site (edit_post_meta)', $parts['meta:note']['note'] );
		self::assertStringContainsString( 'wp-admin', $parts['meta:note']['note'], 'The way.' );
		self::assertSame( '"abc"', $parts['meta:note']['value_before'] );
		self::assertSame( 'unclear', $steps[ $contact ]['state'] );
		self::assertSame( array( 'def' ), self::meta_a( $contact, 'note' ), 'Not written.' );
		self::assertSame( 'Write to us.', self::row_a( $contact )['post_content'], 'The row went back.' );
		// about: the row left.
		$parts = array_column( $steps[ $about ]['result']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], json_encode( $parts ) );
		self::assertStringContainsString( sprintf( 'This account may not edit the post %d on this site (edit_post)', $about ), $parts['row']['note'] );
		self::assertStringContainsString( 'post_content: 9 bytes', $parts['row']['value_before'] );
		self::assertSame( 'About us, on staging.', self::row_a( $about )['post_content'], 'Not written.' );
		// story: the row back, the category left.
		$parts = array_column( $steps[ $story_a ]['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $parts['row']['state'], json_encode( $parts ) );
		self::assertSame( 'left', $parts['terms:category']['state'] );
		self::assertStringContainsString( sprintf( 'This account may not assign the term %d of category on this site (assign_term)', $news_id ), $parts['terms:category']['note'] );
		self::assertSame( '"news"', $parts['terms:category']['value_before'] );
		self::assertSame( array( 'other' ), $slugs(), 'Not written.' );
		self::assertSame( 'A story.', self::row_a( $story_a )['post_content'] );
		foreach ( array( $contact, $about, $story_a ) as $id ) {
			$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $id );
			self::assertSame( 'unclear', $pair['state'], "Pair of $id." );
		}
	}

	public function testWithoutEditPostNothingOfThePostGoesBackNotEvenItsTerms(): void {
		// Codex round 18 of branch 8 (GitHub Codex round 2, P2, in part): the
		// owner of the run loses edit_post on the post but keeps the rights of
		// the taxonomy (assign_term asks nothing of the post itself); before,
		// the row was left and the category went back all the same
		// (wp_set_object_terms()). Every part is the post's: edit_post first,
		// whatever the part; the row and the category stay with their values
		// before.
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ), 'post_title' => 'Story, on staging' ) );
		$planned = self::planned( array( 'story' ) );
		$run     = self::begun( $planned['args'] );
		$slugs   = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'other' ), $slugs() );
		self::assertSame( 'Story, on staging', self::row_a( $story_a )['post_title'] );
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $story_a ) {
				return 'edit_post' === $cap && isset( $args[0] ) && (int) $args[0] === $story_a ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);
		self::assertFalse( current_user_can( 'edit_post', $story_a ) );
		self::assertTrue( current_user_can( 'assign_term', (int) $news_a['term_id'] ), 'The rights of the taxonomy stay.' );
		self::assertTrue( current_user_can( get_taxonomy( 'category' )->cap->assign_terms ) );
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$step  = self::revert_step( $back );
		$parts = array_column( $step['result']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], json_encode( $parts ) );
		self::assertStringContainsString( sprintf( 'This account may not edit the post %d on this site (edit_post)', $story_a ), $parts['row']['note'] );
		self::assertSame( 'left', $parts['terms:category']['state'], 'The terms of a post the account may not edit stay as well.' );
		self::assertStringContainsString( sprintf( 'This account may not edit the post %d on this site (edit_post, for the part terms:category)', $story_a ), $parts['terms:category']['note'] );
		self::assertSame( '"news"', $parts['terms:category']['value_before'] );
		self::assertSame( 'unclear', $step['state'] );
		self::assertSame( array( 'other' ), $slugs(), 'Not written.' );
		self::assertSame( 'Story, on staging', self::row_a( $story_a )['post_title'], 'Not written.' );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $story_a );
		self::assertSame( 'unclear', $pair['state'] );
	}

	public function testAHookOfTheRightsCheckThatChangesAPartAsItGoesBackIsCaughtByTheSecondReadOfTheKind(): void {
		// Codex round 18 of branch 8: between the hash put_back() decides a part
		// on (decide(), read right before its turn) and the write of the kind,
		// the rights at the object are asked (restore_right()), and a site may
		// hook them (map_meta_cap, user_has_cap). A hook that changes the part
		// there is caught by the second read of the kind as it writes
		// (restore_row(), restore_meta() against what the step read back,
		// decision 23): the part is left, the hook's value stands, nothing is
		// written over it. (The entries writer-restore-row-own and
		// writer-restore-meta-own of the mutation list hold these clauses here.)
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.', 'about' => 'About us.' ) );
		$contact = (int) $a['contact'];
		$about   = (int) $a['about'];
		add_post_meta( $contact, 'note', 'abc' );
		self::b( array( array( 'op' => 'add_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'abc' ) ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		self::b( array( array( 'op' => 'update_meta', 'post' => (int) $b['contact'], 'key' => 'note', 'value' => 'def' ) ) );
		self::change_on_b( $b['about'], 'about', 'About us, on staging.', array( 'post_title' => 'About, on staging' ) );
		$planned = self::planned( array( 'contact', 'about' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( 'def' ), self::meta_a( $contact, 'note' ) );
		self::assertSame( 'About, on staging', self::row_a( $about )['post_title'] );
		// The hook: as the rights of the row of about are asked, the title is
		// changed once, past every lock (SQL); as the rights of the key note of
		// contact are asked, the value is changed once.
		$fired = array();
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( $about, $contact, &$fired ) {
				global $wpdb;
				if ( 'edit_post' === $cap && isset( $args[0] ) && (int) $args[0] === $about && ! isset( $fired['row'] ) ) {
					$fired['row'] = true;
					$wpdb->update( $wpdb->posts, array( 'post_title' => 'Changed by a hook' ), array( 'ID' => $about ) );
					clean_post_cache( $about );
				}
				if ( 'edit_post_meta' === $cap && isset( $args[0], $args[1] ) && (int) $args[0] === $contact && 'note' === $args[1] && ! isset( $fired['meta'] ) ) {
					$fired['meta'] = true;
					$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'xyz' ), array( 'post_id' => $contact, 'meta_key' => 'note' ) );
					wp_cache_delete( $contact, 'post_meta' );
				}
				return $caps;
			},
			10,
			4
		);
		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		ksort( $fired );
		self::assertSame( array( 'meta' => true, 'row' => true ), $fired, 'The hook fired as the rights were asked.' );
		self::assertSame( 'closed_findings', $back['state'], json_encode( $back ) );
		$back  = self::gated( 'wp_site_revert', array( 'action' => 'status', 'run_id' => (int) $begun['run_id'] ) );
		$steps = array();
		foreach ( $back['steps'] as $step ) {
			if ( 'revert' === $step['op'] ) {
				$steps[ (int) $step['result']['live_ref'] ] = $step;
			}
		}
		$parts = array_column( $steps[ $about ]['result']['parts'], null, 'part' );
		self::assertSame( 'left', $parts['row']['state'], json_encode( $parts ) );
		self::assertStringContainsString( 'The row was changed since the step wrote it', $parts['row']['note'] );
		self::assertStringContainsString( 'post_title: "About"', $parts['row']['value_before'] );
		self::assertSame( 'Changed by a hook', self::row_a( $about )['post_title'], 'The hook\'s title stands; the backup was not written over it.' );
		self::assertSame( 'About us, on staging.', self::row_a( $about )['post_content'] );
		$parts = array_column( $steps[ $contact ]['result']['parts'], null, 'part' );
		self::assertSame( 'restored', $parts['row']['state'], json_encode( $parts ) );
		self::assertSame( 'left', $parts['meta:note']['state'] );
		self::assertStringContainsString( 'The meta note was changed since the step wrote it', $parts['meta:note']['note'] );
		self::assertSame( '"abc"', $parts['meta:note']['value_before'] );
		self::assertSame( array( 'xyz' ), self::meta_a( $contact, 'note' ), 'The hook\'s value stands.' );
		self::assertSame( 'Write to us.', self::row_a( $contact )['post_content'], 'The row went back.' );
		foreach ( array( $contact, $about ) as $id ) {
			$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $id );
			self::assertSame( 'unclear', $pair['state'], "Pair of $id." );
		}
	}

	public function testAFormatNamedByItsSlugAndATaxonomyOnlyThisSiteHasAskTheRightToAssignBeforeTheFirstWrite(): void {
		// GitHub Codex round 2 on free#137 (P2): a format is written by its
		// slug (post_format), so the check before the first write never asked
		// assign_term for it, and a taxonomy only the post of this site carries,
		// which the step clears, was never asked at all. Now (decision 28): a
		// slug this site has no term of asks the right of the taxonomy to make
		// one; a slug it has a term of asks assign_term for that term; a
		// taxonomy only this site has asks its right to assign. Each refusal
		// closes the run before the first write, nothing written.
		self::pair();
		$news_a = wp_insert_term( 'News', 'category' );
		self::assertIsArray( $news_a, is_wp_error( $news_a ) ? $news_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		// On staging the story gets the format aside and new content.
		$aside_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'post-format-aside', 'taxonomy' => 'post_format', 'as' => 'term' ) ) )['term'];
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array( $aside_b ), 'taxonomy' => 'post_format' ) ) );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) );
		$format = static fn(): string|false => get_post_format( $story_a );
		self::assertFalse( $format() );
		$deny = null;
		add_filter(
			'map_meta_cap',
			static function ( $caps, $cap, $user_id, $args ) use ( &$deny ) {
				return null !== $deny && $deny( (string) $cap, (array) $args ) ? array( 'do_not_allow' ) : $caps;
			},
			10,
			4
		);
		$aborted = function ( array $args, string $needs ) use ( $story_a ): void {
			$run = self::begun( $args );
			$closed = self::finish( (int) $run['run_id'] );
			self::assertSame( 'closed_aborted', $closed['state'], json_encode( $closed ) );
			$check = self::step( $closed, 1 );
			self::assertStringContainsString( 'This account may not ' . $needs, json_encode( $check['result'] ) );
			self::assertSame( 'A story.', self::row_a( $story_a )['post_content'], 'Nothing written.' );
		};
		// 1. This site has no term of the format yet: the right of post_format
		// to make one (manage_categories), asked before the first write.
		$planned = self::planned( array( 'story' ) );
		$deny    = static fn( string $cap, array $args ): bool => 'manage_categories' === $cap;
		self::assertFalse( current_user_can( 'manage_categories' ) );
		$aborted( $planned['args'], 'make the term post-format-aside of post_format on this site, which has no term of it yet (manage_categories)' );
		// 2. This site has the term: assign_term for it, by the id its slug names.
		$aside_a = wp_insert_term( 'post-format-aside', 'post_format' );
		self::assertIsArray( $aside_a, is_wp_error( $aside_a ) ? $aside_a->get_error_message() : '' );
		$aside_id = (int) $aside_a['term_id'];
		$deny     = static fn( string $cap, array $args ): bool => 'assign_term' === $cap && isset( $args[0] ) && (int) $args[0] === $aside_id;
		$aborted( $planned['args'], sprintf( 'assign the term %d of post_format on this site (assign_term)', $aside_id ) );
		// With the rights the run writes the format.
		$deny = null;
		$run  = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'aside', $format() );
		self::assertSame( 'A story, on staging.', self::row_a( $story_a )['post_content'] );
		// 3. Staging takes the format off again: post_format is now a taxonomy
		// only this site's post carries, which the step clears; the right of
		// the taxonomy to assign its terms (edit_posts) is asked for it.
		self::b( array( array( 'op' => 'set_terms', 'post' => $story_b, 'terms' => array(), 'taxonomy' => 'post_format' ) ) );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging, again.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) );
		$planned = self::planned( array( 'story' ) );
		$deny    = static fn( string $cap, array $args ): bool => 'edit_posts' === $cap && array() === $args;
		$run     = self::begun( $planned['args'] );
		$closed  = self::finish( (int) $run['run_id'] );
		self::assertSame( 'closed_aborted', $closed['state'], json_encode( $closed ) );
		self::assertStringContainsString( 'may not assign the terms of post_format on this site (edit_posts)', json_encode( self::step( $closed, 1 )['result'] ) );
		self::assertSame( 'aside', $format(), 'Nothing written.' );
		$deny = null;
		$run  = self::begun( $planned['args'] );
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertFalse( $format(), 'The format taken off, as on staging.' );
	}

	public function testATargetThatChangedSinceTheReportIsNotPlannedWhateverTheReportSaid(): void {
		// P1: the report says take_over for a page this site had not changed;
		// then this site changes it, before the plan. The plan read the page
		// as it is now and bound that hash, so the check and the boundary
		// passed and the change here was written over without a choice. The
		// plan compares the page with the state the report compared and
		// refuses with the way; a new report shows the conflict and asks for
		// the choice.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		self::assertSame( 'take_over', self::post_entry( $planned['report']['all'], 'contact' )['action'] );
		wp_update_post( wp_slash( self::page( 'contact', 'Changed here after the report.', array( 'ID' => (int) $a['contact'] ) ) ) );
		$before  = self::row_a( (int) $a['contact'] );
		$message = self::refused( self::gated( 'wp_site_push', $planned['args'] ), 'ab_mcp_sync_push_changed' );
		self::assertStringContainsString( 'changed since the report', $message );
		self::assertStringContainsString( 'new report', $message );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'Nothing written.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'No run was made.' );
		// A new report compares the page as it is now: a conflict, which asks
		// for the choice.
		$report = self::report( self::staged() );
		self::assertSame( 'choose', self::post_entry( $report['all'], 'contact' )['action'] );
	}

	public function testAStepGoesBackOnceAlsoAcrossRunsOfTheWayBack(): void {
		// P2: the way back of a closed run is a run of its own (decision 15).
		// A second plan for the same run looked for steps of the way back in
		// the run that wrote only, found none, and took the step back once
		// more: after a later takeover of the same object, that undid the
		// later one. Every run of the way back that names the run counts now:
		// a step goes back once.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$begun = self::revert( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'] );
		// The same run again: nothing is left to take back.
		$again = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] ) );
		self::assertStringContainsString( 'taken back already', self::refused( $again, 'ab_mcp_sync_revert_nothing' ) );
		// The step named: refused, with the run of the way back that took it.
		$named   = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => (int) $run['run_id'], 'steps' => array( 2 ) ) );
		$message = self::refused( $named, 'ab_mcp_sync_revert_steps' );
		self::assertStringContainsString( 'taken back already', $message );
		self::assertStringContainsString( sprintf( 'run %d', (int) $begun['run_id'] ), $message );
		self::assertSame( 'Write to us.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing written.' );
	}

	/**
	 * Prüft: a way back of a closed run, planned and confirmed, then closed
	 * with wp_site_push action=abort before its step ran, took nothing back:
	 * a new plan of the way back offers the same step again, and the page
	 * (AB_MCP_Transfer::way_back_open()) names it open.
	 * Sonst: the abort uses the way back up: the plan refuses with
	 * ab_mcp_sync_revert_nothing and the page offers none, while the backup
	 * is still kept (Codex R3 H1 of branch 9).
	 */
	public function testAWayBackAbortedBeforeItsStepRanLeavesTheStepToGoBack(): void {
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$run = (int) self::begun( self::planned( array( 'contact' ) )['args'] )['run_id'];
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( $run )['state'] );
		$back  = (int) self::revert( $run )['run_id'];
		$steps = self::backs( $back );
		self::assertSame( array( 'revert', 'open', 1 ), array( AB_MCP_Sync_Run::get( $back )['type'], AB_MCP_Sync_Run::get( $back )['state'], count( $steps ) ), 'A run of the way back of its own, one step (the setup).' );
		self::assertSame( 'closed_aborted', self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $back ) )['state'] );
		self::assertSame( array_fill_keys( array_keys( $steps ), 'planned' ), array_intersect_key( array_column( AB_MCP_Sync_Run::steps( $back ), 'state', 'seq' ), $steps ), 'The abort changes no step.' );
		$again = self::gated( 'wp_site_revert', array( 'action' => 'plan', 'run_id' => $run ) );
		self::assertIsArray( $again, is_wp_error( $again ) ? $again->get_error_code() . ': ' . $again->get_error_message() : '' );
		self::assertSame( array_values( $steps ), array_column( $again['preview']['steps'], 'seq' ), 'The same step is offered again.' );
		self::assertTrue( AB_MCP_Transfer::way_back_open( AB_MCP_Sync_Run::get( $run ) ), 'The page names it open.' );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'], 'Nothing was put back.' );
	}

	/** A pair ended as a person ends it: wp_site_pairs action=discard, confirmed with its token. */
	private static function discard_pair( int $id ): void {
		$args    = array( 'action' => 'discard', 'pair_ids' => array( $id ) );
		$preview = self::gated( 'wp_site_pairs', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		self::assertTrue( $preview['confirm_required'] );
		$done = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		self::assertIsArray( $done, is_wp_error( $done ) ? $done->get_error_message() : '' );
		self::assertNull( AB_MCP_Sync_Pairs::get( $id ), 'The pair is gone.' );
	}

	public function testTheWayBackOfAStepWhosePairWasDiscardedSincePutsTheObjectBackAndSaysThatNoBasesWentBack(): void {
		// The pre-check of Z8b branch 5, V12 (it meets the ordinary case: a
		// takeover, its pair discarded by a person, then the way back): the
		// way back hashed the error of the missing pair as if it were its
		// snapshot, which threw after the parts had gone back; the tool
		// answered with an internal error and the step stayed begun. A pair
		// that is no longer there is a state: the parts go back, the step
		// ends, and the answer says that no bases went back, with the way.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$before  = self::row_a( (int) $a['contact'] );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( 'Write to us on staging.', self::row_a( (int) $a['contact'] )['post_content'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertIsArray( $pair );
		self::discard_pair( (int) $pair['id'] );

		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], 'Every part went back and nothing is left.' );
		$step = self::step( $back, 1 );
		self::assertSame( 'done', $step['state'], 'The step ended; it is not left begun.' );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'The row is byte for byte what it was.' );
		self::assertSame( array( 'restored' ), array_values( array_unique( array_column( $step['result']['parts'], 'state' ) ) ) );
		self::assertSame( 'gone', $step['result']['pair'] );
		self::assertStringContainsString( 'was discarded since the run', $step['result']['message'] );
		self::assertStringContainsString( 'no bases were put back', $step['result']['message'] );
		self::assertStringContainsString( 'wp_site_pairs', $step['result']['message'], 'With the way.' );
		self::assertStringNotContainsString( 'the pair has its bases of before', $step['result']['message'] );
		self::assertNull( AB_MCP_Sync_Pairs::get( (int) $pair['id'] ), 'No pair is made for it.' );
		self::assertNull( AB_MCP_Sync_Run::open_run(), 'The site is free.' );
	}

	public function testTheWayBackOfAStepWhosePairWasDiscardedSinceLeavesAChangedPartAndNamesNoPairAsUnclear(): void {
		// V12, the other answer of a pair that is gone: a part another hand
		// changed since is left as ever, the step is unclear by its parts,
		// and the answer names no pair as unclear, for there is none.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_content' => 'Write to us on staging. ' ), array( 'ID' => (int) $a['contact'] ) );
		clean_post_cache( (int) $a['contact'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertIsArray( $pair );
		self::discard_pair( (int) $pair['id'] );

		$begun = self::revert( (int) $run['run_id'] );
		$back  = self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $back['state'] );
		$step = self::step( $back, 1 );
		self::assertSame( 'unclear', $step['state'], 'By its parts; ended, not left begun.' );
		self::assertSame( 'left', array_column( $step['result']['parts'], 'state', 'part' )['row'] );
		self::assertSame( 'Write to us on staging. ', self::row_a( (int) $a['contact'] )['post_content'], 'Not written.' );
		self::assertSame( 'gone', $step['result']['pair'] );
		self::assertStringContainsString( 'went back only in part', $step['result']['message'] );
		self::assertStringContainsString( 'was discarded since the run', $step['result']['message'] );
		self::assertStringContainsString( 'no pair to mark unclear', $step['result']['message'] );
		self::assertStringContainsString( 'wp_site_pairs', $step['result']['message'], 'With the way.' );
		self::assertStringNotContainsString( 'the pair is unclear', $step['result']['message'] );
		self::assertNull( AB_MCP_Sync_Pairs::get( (int) $pair['id'] ), 'No pair is made for it.' );
	}

	public function testTheWayBackOfAStepWhosePairCannotBeReadPutsThePartsBackWritesNothingOfThePairAndIsNotDone(): void {
		// V12, a reading that fails (Lesefehler) is not a pair that is gone:
		// what the pair holds is not known, so nothing of it is written, the
		// step is not reported as done, and the answer names state and way.
		// Before, the error was hashed as a snapshot and threw.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$planned = self::planned( array( 'contact' ) );
		$before  = self::row_a( (int) $a['contact'] );
		$run     = self::begun( $planned['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$pair = AB_MCP_Sync_Pairs::find_live( AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $a['contact'] );
		self::assertIsArray( $pair );
		$row   = AB_MCP_IT_Sites::rows( 'a', 'ab_mcp_staging_pairs', array( 'id' => (string) $pair['id'] ) );
		$begun = self::revert( (int) $run['run_id'] );
		// The pair reads until the parts of the object went back (the caches
		// of the post emptied by the step), then no more.
		$calls = new class() {
			/** @var bool */
			public $fails = false;
			/** @var int */
			public $failed = 0;
			/** @var \AB_MCP_Sync_Pairs_Calls */
			private $real;
			public function __construct() {
				$this->real = new \AB_MCP_Sync_Pairs_Calls();
			}
			public function row( $sql ) {
				if ( $this->fails && 0 === strpos( (string) $sql, 'SELECT * FROM ' . \AB_MCP_Sync_Schema::table( 'pairs' ) . ' WHERE id = ' ) ) {
					++$this->failed;
					return false;
				}
				return $this->real->row( $sql );
			}
			public function __call( $method, array $args ) {
				return $this->real->$method( ...$args );
			}
		};
		$after = static function () use ( $calls, $a ): void {
			$calls->fails = $calls->fails || 'Write to us.' === get_post_field( 'post_content', (int) $a['contact'], 'raw' );
		};
		add_action( 'clean_post_cache', $after );
		\AB_MCP_Test_Seam::install( AB_MCP_Sync_Pairs::class, 'naht_sync_pairs', $calls );
		try {
			$answer = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => (int) $begun['run_id'] ) );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
			remove_action( 'clean_post_cache', $after );
		}
		self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
		self::assertGreaterThan( 0, $calls->failed, 'The reading of the pair failed in the step.' );
		$step = self::step( $answer, 1 );
		self::assertSame( 'unclear', $step['state'], 'Not done, and not left begun.' );
		self::assertSame( 'unknown', $step['result']['pair'] );
		self::assertSame( $before, self::row_a( (int) $a['contact'] ), 'The parts went back.' );
		self::assertStringContainsString( 'its pair could not be read', $step['result']['message'] );
		self::assertStringContainsString( 'this step is not done', $step['result']['message'] );
		self::assertStringContainsString( 'wp_site_pairs action=list', $step['result']['message'], 'With the way.' );
		self::assertStringNotContainsString( 'the pair has its bases of before', $step['result']['message'] );
		self::assertSame( $row, AB_MCP_IT_Sites::rows( 'a', 'ab_mcp_staging_pairs', array( 'id' => (string) $pair['id'] ) ), 'Nothing of the pair was written.' );
		$closed = in_array( $answer['state'], AB_MCP_Sync_Schema::CLOSED, true ) ? $answer : self::revert_all( (int) $begun['run_id'] );
		self::assertSame( 'closed_findings', $closed['state'], 'A step that is not done: no run reverted clean.' );
	}

	public function testAWayBackForAClosedRunIsMadeUnderTheLockOfTheStore(): void {
		// The clean-up reads the runs whose backups it keeps and removes
		// groups under the lock of the store; a way back for a closed run is
		// made under the same lock, so no sweep removes the backups it needs
		// beside its making (decision 20, rule 4; A6): while another request
		// holds the lock, the making waits.
		self::pair();
		$a = self::pages_on_a( array( 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'contact' => 'Write to us.' ) );
		self::paired( self::staged() );
		self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
		$run = self::begun( self::planned( array( 'contact' ) )['args'] );
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( (int) $run['run_id'] )['state'] );
		$args    = array( 'action' => 'plan', 'run_id' => (int) $run['run_id'] );
		$preview = self::gated( 'wp_site_revert', $args );
		self::assertIsArray( $preview, is_wp_error( $preview ) ? $preview->get_error_message() : '' );
		// Another process of site A holds the lock for three seconds.
		$command = array( PHP_BINARY, dirname( __DIR__ ) . '/integration/bin/sync-site.php', AB_MCP_IT_Sites::state_file(), 'a' );
		$holder  = proc_open( $command, array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		self::assertIsResource( $holder );
		fwrite( $pipes[0], (string) json_encode( array( array( 'op' => 'store_hold_lock', 'seconds' => 3, 'as' => 'held' ) ) ) );
		fclose( $pipes[0] );
		usleep( 1200000 );
		$started = microtime( true );
		$begun   = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
		$waited  = microtime( true ) - $started;
		$out     = stream_get_contents( $pipes[1] );
		$err     = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		self::assertSame( 0, proc_close( $holder ), $err . $out );
		self::assertIsArray( $begun, is_wp_error( $begun ) ? $begun->get_error_message() : '' );
		self::assertSame( 'revert', $begun['type'] );
		self::assertGreaterThan( 1.0, $waited, 'The making waited for the lock the other request held.' );
		self::assertSame( 'closed_reverted', self::revert_all( (int) $begun['run_id'] )['state'] );
	}

	public function testABackupGivesBytesThatAreNoUtf8BackAsBytesNotAsTheMarkerOfTheCanon(): void {
		// GitHub Codex round 2 on free#137 (P2): a backup is written in the one
		// spelling of AB_MCP_Sync_Canon::encode(), which writes bytes that are
		// no UTF-8 as {"~b":"<base64>"}. Read back with json_decode() alone, the
		// value was an array: meta_hash() hashed it as «Array» and the way back
		// handed the array to the SQL of restore_meta(). The backup reads back
		// through AB_MCP_Sync_Canon::decode(): the bytes are the bytes again,
		// and the hash of the backed-up part is the hash of the row as it was.
		global $wpdb;
		$wpdb->insert(
			AB_MCP_Sync_Schema::table( 'runs' ),
			array( 'run_id' => 9, 'type' => 'push', 'source_id' => 'src', 'state' => 'open', 'created' => time(), 'updated' => time(), 'closed' => 0, 'open_one' => 1, 'forward_closed_at' => 0, 'keep_until' => 0 )
		);
		self::assertSame( '', $wpdb->last_error );
		$current = array(
			'row'   => array( 'post_title' => "Caf\xE9", 'post_content' => 'Hello.', 'post_status' => 'publish' ),
			'meta'  => array( array( 'meta_id' => 7, 'key' => 'note', 'value' => "raw\xE9" ), array( 'meta_id' => 8, 'key' => 'other', 'value' => 'abc' ) ),
			'terms' => array( array( 'taxonomy' => 'category', 'term_id' => 3, 'slug' => 'news', 'term_order' => 0 ) ),
		);
		$ref = AB_MCP_Sync_Backup::put( 9, 'step-0002', $current );
		self::assertIsArray( $ref, is_wp_error( $ref ) ? $ref->get_error_message() : '' );
		$text = AB_MCP_Protected_Store::get( 'backups', AB_MCP_Sync_Backup::group( 9 ), $ref['name'], $ref['sha256'] );
		self::assertIsString( $text );
		self::assertStringContainsString( '{"~b":"' . base64_encode( "raw\xE9" ) . '"}', $text, 'Kept as the marker of the canon.' );
		$back = AB_MCP_Sync_Backup::get( 9, $ref );
		self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertSame( array( "raw\xE9", 'abc' ), array_column( $back['meta'], 'value' ), 'The bytes, not an array.' );
		self::assertSame( "Caf\xE9", $back['row']['post_title'] );
		self::assertSame( \AB_MCP_Sync_Post_Writer::meta_hash( array( "raw\xE9" ) ), \AB_MCP_Sync_Post_Writer::part_hash( $back, 'meta:note' ), 'The hash the way back compares with is the hash of the row as it was.' );
		self::assertSame( \AB_MCP_Sync_Post_Writer::row_hash( $current['row'] ), \AB_MCP_Sync_Post_Writer::part_hash( $back, 'row' ) );
		self::assertEquals( $current['terms'], $back['terms'] );
		self::assertSame( 'none (no row of the key)', \AB_MCP_Sync_Post_Writer::before_value( 'meta:gone', $back, $back, 1 ) );
		self::assertSame( '(4 bytes, not UTF-8)', \AB_MCP_Sync_Post_Writer::before_value( 'meta:note', $back, array( 'row' => $back['row'], 'meta' => array(), 'terms' => array() ), 1 ), 'The value before of bytes that are no UTF-8: by their count.' );
	}

	public function testTheRetentionKeepsTheLastThreeQualifiedClosesAndWhatAWayBackNeeds(): void {
		global $wpdb;
		$runs   = AB_MCP_Sync_Schema::table( 'runs' );
		$now    = time();
		$make   = static function ( int $id, string $state, int $forward, string $type = 'push', ?array $plan = null, ?int $keep_until = null ) use ( $wpdb, $runs, $now ): void {
			$closed = in_array( $state, AB_MCP_Sync_Schema::CLOSED, true ) ? $now - 10 * $id : 0;
			$wpdb->insert(
				$runs,
				array(
					'run_id'            => $id,
					'type'              => $type,
					'source_id'         => 'src',
					'state'             => $state,
					'created'           => $now - 100 * $id,
					'updated'           => $now,
					'closed'            => $closed,
					'open_one'          => $closed > 0 ? null : 1,
					'forward_closed_at' => $forward,
					// The period a close stored in Free before «alles
					// übernehmen» (set_state()): the time of the close for a
					// qualified one, seven days for the rest. Stored periods
					// stay as they are (N2 of the Fable check 1), so the last
					// three alone keep such a qualified close; the period of a
					// qualified close today, kept_days(), TransferAllTest.
					'keep_until'        => null !== $keep_until ? $keep_until : ( $closed > 0 ? ( $forward > 0 ? $closed : AB_MCP_Sync_Schema::keep_until( $closed, false, 0 ) ) : 0 ),
					'plan'              => null === $plan ? null : json_encode( $plan ),
				)
			);
			self::assertSame( '', $wpdb->last_error );
		};
		// The backups of a run lie in a group of the store, bound to the run
		// (opened after the run exists, as the engine does; opening a group
		// sweeps the store).
		$backup = static function ( int $id ): void {
			$group = AB_MCP_Sync_Backup::group( $id );
			self::assertIsString( $group, is_wp_error( $group ) ? $group->get_error_message() : '' );
			self::assertIsArray( AB_MCP_Sync_Backup::put( $id, 'step-0002', array( 'x' => $id ) ) );
		};
		// Three qualified closes: all kept.
		$make( 1, 'closed_done', $now - 300 );
		$backup( 1 );
		$make( 2, 'closed_findings', $now - 200 );
		$backup( 2 );
		$make( 3, 'closed_done', $now - 100 );
		$backup( 3 );
		// An aborted run of long ago: its backups go (unqualified, 7 days).
		$make( 4, 'closed_aborted', 0 );
		$wpdb->update( $runs, array( 'closed' => $now - 8 * DAY_IN_SECONDS, 'keep_until' => $now - 1 * DAY_IN_SECONDS ), array( 'run_id' => 4 ) );
		$backup( 4 );
		$named = AB_MCP_Sync_Schema::backup_runs( $now, 0 );
		ksort( $named );
		self::assertSame( array( 1 => true, 2 => true, 3 => true ), $named, 'The retention names the three qualified closes.' );
		AB_MCP_Protected_Store::cleanup();
		$kept = static function (): array {
			$groups = AB_MCP_Protected_Store::groups( 'backups' );
			self::assertIsArray( $groups, is_wp_error( $groups ) ? $groups->get_error_message() : '' );
			return array_values( array_map( 'intval', array_column( $groups, 'run_id' ) ) );
		};
		self::assertEqualsCanonicalizing( array( 1, 2, 3 ), $kept(), 'Three qualified closes stay; the old aborted run goes.' );
		// The fourth qualified close pushes the first out.
		$make( 5, 'closed_done', $now - 50 );
		$backup( 5 );
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 2, 3, 5 ), $kept() );
		// A way back that is not closed needs run 2: kept, whatever comes.
		$make( 6, 'open', 0, 'revert', array( 'reverts' => array( 2 ) ) );
		$backup( 6 );
		$make( 7, 'closed_done', $now - 20 );
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 2, 3, 5, 6 ), $kept(), 'Run 2 stays for the way back; run 7 has no backups yet.' );
		// The way back closes: run 2 goes with the next clean-up.
		$wpdb->update( $runs, array( 'state' => 'closed_reverted', 'open_one' => null, 'closed' => $now, 'keep_until' => $now + 7 * DAY_IN_SECONDS ), array( 'run_id' => 6 ) );
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 3, 5, 6 ), $kept(), 'Run 6 closed just now: seven days; run 2 pushed out.' );
		// Every close stores the period it got (decision 20, rules 3 and 5;
		// A7): seven days in Free, thirty under Pro's filter, for a close that
		// does not qualify as well.
		$make( 8, 'open', 0 );
		self::assertTrue( AB_MCP_Sync_Run::set_state( 8, 'open', 'closed_aborted' ) );
		$closed = AB_MCP_Sync_Run::get( 8 );
		self::assertSame( $closed['closed'] + 7 * DAY_IN_SECONDS, $closed['keep_until'], 'Free: seven days for an unqualified close.' );
		add_filter( AB_MCP_Protected_Store::BACKUP_DAYS_FILTER, static fn(): int => 30 );
		$make( 9, 'open', 0 );
		self::assertTrue( AB_MCP_Sync_Run::set_state( 9, 'open', 'closed_aborted' ) );
		$closed = AB_MCP_Sync_Run::get( 9 );
		self::assertSame( $closed['closed'] + 30 * DAY_IN_SECONDS, $closed['keep_until'], 'Pro: 30 days for an unqualified close (rule 5).' );
		$make( 10, 'open', 0 );
		self::assertTrue( AB_MCP_Sync_Run::set_state( 10, 'open', 'closed_done', true ) );
		$closed = AB_MCP_Sync_Run::get( 10 );
		self::assertSame( $closed['closed'] + 30 * DAY_IN_SECONDS, $closed['keep_until'], 'Pro: 30 days for a qualified close (rule 3).' );
		self::assertGreaterThan( 0, $closed['forward_closed_at'] );
		remove_all_filters( AB_MCP_Protected_Store::BACKUP_DAYS_FILTER );
		// Pro → Free (rule 6): the periods stay with the runs. Runs 3 and 5
		// closed under Pro, say, and two new qualified closes (11, 12) push
		// them out of the last three: their backups stay until their
		// keep_until, as do those of run 9, closed as aborted 8 days ago.
		$wpdb->update( $runs, array( 'keep_until' => $now + 20 * DAY_IN_SECONDS ), array( 'run_id' => 3 ) );
		$wpdb->update( $runs, array( 'keep_until' => $now + 20 * DAY_IN_SECONDS ), array( 'run_id' => 5 ) );
		$wpdb->update( $runs, array( 'closed' => $now - 8 * DAY_IN_SECONDS, 'keep_until' => $now + 22 * DAY_IN_SECONDS ), array( 'run_id' => 9 ) );
		$backup( 9 );
		$make( 11, 'closed_done', $now - 4 );
		$make( 12, 'closed_done', $now - 3 );
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 3, 5, 6, 9 ), $kept(), 'The last three qualified closes are 10, 11 and 12 (no backups); 3, 5 and 9 stay by the period their close got.' );
		// Their periods reached: gone, whatever the filter says now.
		foreach ( array( 3, 5, 9 ) as $id ) {
			$wpdb->update( $runs, array( 'keep_until' => $now - 1 ), array( 'run_id' => $id ) );
		}
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 6 ), $kept(), 'Run 6 within its seven days; 3, 5 and 9 go.' );
		// A row of version 2 (closed before the period was stored, keep_until
		// 0) is kept as long as it is there, fail closed (N1): an aborted run
		// of a year ago and a qualified close past the last three alike.
		$make( 13, 'closed_aborted', 0, 'push', null, 0 );
		$wpdb->update( $runs, array( 'closed' => $now - 365 * DAY_IN_SECONDS ), array( 'run_id' => 13 ) );
		$backup( 13 );
		$make( 14, 'closed_done', $now - 300 * DAY_IN_SECONDS, 'push', null, 0 );
		$wpdb->update( $runs, array( 'closed' => $now - 300 * DAY_IN_SECONDS ), array( 'run_id' => 14 ) );
		$backup( 14 );
		AB_MCP_Protected_Store::cleanup();
		self::assertEqualsCanonicalizing( array( 6, 13, 14 ), $kept(), 'Rows without a stored period stay.' );
	}

	/**
	 * Codex round 6 on branch 13: the four tools for an ordinary case on a
	 * site in another language (de_CH, the bundled catalogue). Under reason,
	 * why, words and note of every answer (the previews among them) no
	 * English text of the source stays unsaid.
	 */
	public function testTheAnswersOfTheToolsSayTheirProseInTheLanguageOfTheSite(): void {
		self::pair();
		$a = self::pages_on_a( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		$b = self::pages_on_b( array( 'about' => 'About us.', 'contact' => 'Write to us.' ) );
		unset( $a );
		$msgids = array();
		foreach ( file( AB_MCP_DIR . 'languages/alphabridge-mcp-de_CH.po' ) as $line ) {
			if ( 1 === preg_match( '/^msgid "(.+)"$/', rtrim( $line, "\n" ), $m ) ) {
				$msgids[ stripcslashes( $m[1] ) ] = true;
			}
		}
		$answers = array();
		unload_textdomain( 'alphabridge-mcp' );
		self::assertTrue( AB_MCP_Plugin::load_bundled_translations( 'de_CH' ) );
		try {
			// wp_site_pairs: propose, the preview of confirm, confirm.
			$ids     = self::staged();
			$propose = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => $ids ) );
			while ( is_array( $propose ) && false === $propose['done'] ) {
				$propose = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'proposal_id' => $propose['proposal_id'] ) );
			}
			self::assertIsArray( $propose, is_wp_error( $propose ) ? $propose->get_error_message() : '' );
			$args      = array(
				'action'      => 'confirm',
				'proposal_id' => $propose['proposal_id'],
				'categories'  => array( 'equal' ),
			);
			$preview   = self::gated( 'wp_site_pairs', $args );
			$answers[] = $propose;
			$answers[] = $preview;
			$answers[] = self::gated( 'wp_site_pairs', $args + array( 'confirm_token' => $preview['confirm_token'] ) );
			// wp_site_diff, without the environment: its why and the words of each entry.
			self::change_on_b( $b['contact'], 'contact', 'Write to us on staging.' );
			$ids  = self::staged();
			$diff = self::gated( 'wp_site_diff', array( 'packages' => $ids ) );
			while ( is_array( $diff ) && false === $diff['done'] ) {
				$diff = self::gated( 'wp_site_diff', array( 'report_id' => $diff['report_id'] ) );
			}
			self::assertIsArray( $diff, is_wp_error( $diff ) ? $diff->get_error_message() : '' );
			$answers[] = $diff;
			// wp_site_push: the preview of the plan, the run to its close.
			$planned   = self::planned( array( 'contact' ) );
			$push      = self::gated( 'wp_site_push', $planned['args'] );
			$answers[] = $push;
			$run       = self::gated( 'wp_site_push', $planned['args'] + array( 'confirm_token' => $push['confirm_token'] ) );
			$answers[] = $run;
			self::probe_ok();
			$answers[] = self::finish( (int) $run['run_id'] );
			// wp_site_revert: the preview of the plan, the way back to its close.
			$args      = array(
				'action' => 'plan',
				'run_id' => (int) $run['run_id'],
			);
			$back      = self::gated( 'wp_site_revert', $args );
			$answers[] = $back;
			$begun     = self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $back['confirm_token'] ) );
			$answers[] = $begun;
			$answers[] = self::revert_all( (int) $begun['run_id'] );
		} finally {
			unload_textdomain( 'alphabridge-mcp' );
			AB_MCP_Plugin::load_bundled_translations();
		}
		$prose = array();
		$walk  = static function ( $value ) use ( &$walk, &$prose ) {
			if ( ! is_array( $value ) ) {
				return;
			}
			foreach ( $value as $key => $inner ) {
				if ( is_string( $inner ) && in_array( $key, AB_MCP_Sync_Said::PROSE, true ) ) {
					$prose[] = $inner;
				} else {
					$walk( $inner );
				}
			}
		};
		foreach ( $answers as $answer ) {
			self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
			$walk( $answer );
		}
		self::assertGreaterThan( 5, count( $prose ), json_encode( $answers ) );
		self::assertContains( 'Auf beiden Seiten gleich: nichts zu übernehmen.', $prose, 'The words of an equal entry, said.' );
		foreach ( array_unique( $prose ) as $text ) {
			self::assertArrayNotHasKey( $text, $msgids, 'An English text of the source, unsaid: ' . $text );
			if ( '' !== $text ) {
				self::assertFalse( AB_MCP_Sync_Said::knows( $text ), 'Known to Said, yet English: ' . $text );
			}
		}
	}

	/* ------------------------------ S4: the condition of the lock (3-0) */

	/** S4: how the waiting command ends at the wait limit of its session: rows, error number, error text. */
	private const S4_WAITED = array( false, 1205, 'Lock wait timeout exceeded; try restarting transaction' );

	/** @var array|null S4: the other connection and what both connections had first (s4_restore()). */
	private static $s4 = null;

	public function testTheUpdateOfAStepWithTheConditionOfTheLockWaitsForATakeoverNotDoneAndATakeoverWaitsBehindIt(): void {
		// S4 of part 3 of the lock for changes (3-0): the update of a step
		// from begun, with AND and the condition of AB_MCP_Change_Lock::
		// proof(), as the product sends it since 3-2: AB_MCP_Sync_Run::
		// update_step() asked for the own row (s4_update(); in 3-0 built by
		// hand); another connection in this process (as between() of
		// SyncPairsTest); each case on a step begun under the own lock.
		// Case 1: nothing in between, 1 row. Case 2: the other connection
		// takes the row of the lock over before the command begins, 0 rows.
		// Way 1: the update waits for a takeover whose transaction is open;
		// way 2: a takeover waits behind the update whose transaction is
		// open; the waiting command ends with the error of the wait limit of
		// its session (S4_WAITED), so the condition is not read from a
		// snapshot. All in the levels the connections have; then both ways
		// under READ COMMITTED, bound the same (proof() reads the row with a
		// shared lock), and both in the report (s4_report()). Measured on
		// this database and engine only; it holds the form of the command.
		global $wpdb;
		$report = self::s4_open();
		try {
			$run_id           = self::s4_run();
			$own              = self::s4_begun( $run_id, 1 );
			$report['case 1'] = self::s4_update( $run_id, 1 );
			self::assertSame( array( 1, 0, '' ), $report['case 1'], 'Case 1: nothing in between, 1 row.' );
			self::assertSame( array( 'done', $own ), array( self::s4_state( $run_id, 1 ), self::s4_row() ), 'Case 1: the step done, the row of the lock the own.' );
			self::s4_end();
			$own    = self::s4_begun( $run_id, 2 );
			$before = 'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` SET ';
			$taken  = null;
			$filter = static function ( $query ) use ( $before, &$taken ) {
				if ( null === $taken && 0 === strpos( (string) $query, $before ) ) {
					$taken = self::s4_take_over();
				}
				return $query;
			};
			add_filter( 'query', $filter );
			try {
				$report['case 2'] = self::s4_update( $run_id, 2 );
			} finally {
				remove_filter( 'query', $filter );
			}
			$row = self::s4_row();
			self::assertSame( array( 0, 0, '' ), $report['case 2'], 'Case 2: taken over before the command began, 0 rows.' );
			self::assertSame( array( 'begun', $taken ), array( self::s4_state( $run_id, 2 ), $row[1] ), 'Case 2: the step stays begun; the other command ran.' );
			self::assertNotSame( $own[0], $row[0], 'Case 2: another option_id.' );
			self::assertNotSame( $own[1], $row[1], 'Case 2: another value.' );
			self::s4_end();
			foreach ( array( 1 => 3, 2 => 4 ) as $way => $seq ) {
				$own                = self::s4_begun( $run_id, $seq );
				$report["way $way"] = self::s4_way( $way, $run_id, $seq );
				self::assertSame( self::S4_WAITED, $report["way $way"], "Way $way: the waiting command ends with the error of the wait limit." );
				self::assertSame( array( 'begun', $own ), array( self::s4_state( $run_id, $seq ), self::s4_row() ), "Way $way: the step stays begun, the row of the lock the own." );
				self::s4_end();
			}
			foreach ( array( $wpdb, self::$s4['other'] ) as $db ) {
				self::assertSame( 0, $db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED' ) );
				self::assertSame( 'READ-COMMITTED', self::s4_read( $db )['level'], 'READ COMMITTED, read back.' );
			}
			foreach ( array( 1 => 5, 2 => 6 ) as $way => $seq ) {
				$own  = self::s4_begun( $run_id, $seq );
				$sent = self::s4_way( $way, $run_id, $seq );
				$report[ "read committed, way $way" ] = array( $sent, self::s4_state( $run_id, $seq ), self::s4_row() );
				self::assertSame( self::S4_WAITED, $sent, "Read committed, way $way: the waiting command ends with the error of the wait limit." );
				self::assertSame( array( 'begun', $own ), array( self::s4_state( $run_id, $seq ), self::s4_row() ), "Read committed, way $way: the step stays begun, the row of the lock the own." );
				self::s4_end();
			}
		} finally {
			self::s4_report( $report );
			self::s4_restore();
		}
	}

	/**
	 * S4: the other connection (as between() of SyncPairsTest), the errors
	 * of wpdb unsaid on both (as in T27); what both had first (level, wait
	 * limit), the engine of both tables and the database, for the report.
	 */
	private static function s4_open(): array {
		global $wpdb;
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$other->suppress_errors( true );
		self::$s4 = array(
			'other' => $other,
			'quiet' => $wpdb->suppress_errors( true ),
			'first' => array( 'main' => self::s4_read( $wpdb ), 'other' => self::s4_read( $other ) ),
		);
		$engine   = static fn( string $table ): string => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
		$report   = array(
			'database' => $wpdb->get_row( 'SELECT VERSION() AS version, @@version_comment AS comment', ARRAY_A ),
			'engines'  => array( 'options' => $engine( $wpdb->options ), 'steps' => $engine( AB_MCP_Sync_Schema::table( 'steps' ) ) ),
			'first'    => self::$s4['first'],
		);
		self::assertSame( array( 'options' => 'InnoDB', 'steps' => 'InnoDB' ), $report['engines'], 'S4 needs an engine with locks of rows.' );
		return $report;
	}

	/** @return array{level:string,wait:string} S4: the level and the wait limit of the session of $db. */
	private static function s4_read( \wpdb $db ): array {
		return (array) $db->get_row( 'SELECT @@SESSION.transaction_isolation AS level, @@SESSION.innodb_lock_wait_timeout AS wait', ARRAY_A );
	}

	/** S4: the wait limit of the session of $db set and read back. */
	private static function s4_limit( \wpdb $db, int $wait ): void {
		self::assertSame( 0, $db->query( $db->prepare( 'SET SESSION innodb_lock_wait_timeout = %d', $wait ) ) );
		self::assertSame( (string) $wait, self::s4_read( $db )['wait'], 'S4: the wait limit, read back.' );
	}

	/** S4: a run of six steps, each planned. */
	private static function s4_run(): int {
		$made = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => 's4',
				'key_id'      => 's4',
				'pair_print'  => str_repeat( 'a', 64 ),
				'report_hash' => str_repeat( 'a', 64 ),
				'plan_hash'   => str_repeat( 'a', 64 ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
				'budget'      => array( 'bytes' => 0 ),
				'plan'        => array( 'reverts' => array(), 'items' => array() ),
			),
			array_fill( 0, 6, array( 'op' => 'check', 'phase' => 0, 'depends' => array() ) )
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return (int) $made['run_id'];
	}

	/**
	 * S4: the lock taken, the step $seq begun under it.
	 *
	 * @return array{0:string,1:string} The own row of the lock: option_id, value.
	 */
	private static function s4_begun( int $run_id, int $seq ): array {
		self::assertTrue( \AB_MCP_Change_Lock::take() );
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' ) );
		return self::s4_row();
	}

	/** S4: the lock given back, a row another connection left removed. */
	private static function s4_end(): void {
		self::assertTrue( \AB_MCP_Change_Lock::release() );
		delete_option( \AB_MCP_Change_Lock::OPTION );
	}

	/**
	 * S4: the step $seq from begun to done through AB_MCP_Sync_Run::
	 * update_step() asked for the own row (3-2): its one UPDATE carries AND
	 * and the condition of AB_MCP_Change_Lock::proof(). Rows, error number
	 * and text of that UPDATE are read before the next command of $wpdb
	 * (the reading of the step after 0 rows) or after the call; its answer
	 * goes with them: true for 1 row, lock_lost() for 0, db_error() with
	 * the text of the database for an error.
	 *
	 * @return array{0:int|false,1:int,2:string} Rows, error number, error text.
	 */
	private static function s4_update( int $run_id, int $seq ): array {
		global $wpdb;
		$table  = AB_MCP_Sync_Schema::table( 'steps' );
		$sent   = array();
		$got    = null;
		$filter = static function ( $query ) use ( $table, &$sent, &$got ) {
			global $wpdb;
			if ( 0 === strpos( (string) $query, 'UPDATE `' . $table . '` SET ' ) ) {
				$sent[] = (string) $query;
			} elseif ( null === $got && array() !== $sent && 0 === strpos( (string) $query, 'SELECT * FROM `' . $table . '` WHERE run_id = ' ) ) {
				$got = self::s4_got( $wpdb );
			}
			return $query;
		};
		add_filter( 'query', $filter );
		try {
			$answer = AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'done' ), 'begun', true );
		} finally {
			remove_filter( 'query', $filter );
		}
		$got  = $got ?? self::s4_got( $wpdb );
		$said = is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_data()['db_error'] ?? null ) : $answer;
		self::assertCount( 1, $sent, 'S4: one UPDATE of the steps.' );
		self::assertStringEndsWith( ' AND ' . \AB_MCP_Change_Lock::proof(), $sent[0], 'S4: the UPDATE carries the condition of the lock.' );
		self::assertSame( match ( $got[0] ) { 1 => true, 0 => array( 'ab_mcp_sync_run_lock_lost', null ), default => array( 'ab_mcp_sync_run_db', $got[2] ) }, $said, 'S4: the answer goes with the UPDATE.' );
		return $got;
	}

	/**
	 * S4: rows, error number and text of the last command of $db, as its
	 * query() gives them: false where the database refused it.
	 *
	 * @return array{0:int|false,1:int,2:string}
	 */
	private static function s4_got( \wpdb $db ): array {
		return array( '' !== (string) $db->last_error ? false : (int) $db->rows_affected, mysqli_errno( $db->dbh ), (string) $db->last_error );
	}

	/**
	 * S4: $sql on $db, the error number and text read right after it.
	 *
	 * @return array{0:int|false,1:int,2:string} Rows, error number, error text.
	 */
	private static function s4_sent( \wpdb $db, string $sql ): array {
		$rows = $db->query( $sql );
		return array( $rows, mysqli_errno( $db->dbh ), (string) $db->last_error );
	}

	/**
	 * S4: the other connection takes the row of the lock over as a real
	 * takeover does (taken_over_anew() of ChangeLockTest): deleted and
	 * written anew with a fresh time, so another option_id and value.
	 *
	 * @return string The value it wrote.
	 */
	private static function s4_take_over(): string {
		global $wpdb;
		$other = self::$s4['other'];
		$value = (string) time();
		self::assertSame( 1, $other->query( $other->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", \AB_MCP_Change_Lock::OPTION ) ) );
		self::assertSame( 1, $other->query( $other->prepare( "INSERT INTO `{$wpdb->options}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", \AB_MCP_Change_Lock::OPTION, $value ) ) );
		return $value;
	}

	/**
	 * S4, a way on the step $seq begun under the own lock. 1: the other
	 * connection takes the row over in a transaction it leaves open, then
	 * the update is sent. 2: the update is sent in a transaction left open,
	 * then the other connection deletes the row. The waiting connection has
	 * the wait limit 1 s for its command; then the wait limit is set back
	 * and the open transaction taken back.
	 *
	 * @return array{0:int|false,1:int,2:string} The waiting command: rows, error number, error text.
	 */
	private static function s4_way( int $way, int $run_id, int $seq ): array {
		global $wpdb;
		$other = self::$s4['other'];
		$holds = 1 === $way ? $other : $wpdb;
		$waits = 1 === $way ? $wpdb : $other;
		$wait  = (int) self::s4_read( $waits )['wait'];
		self::assertSame( 0, $holds->query( 'START TRANSACTION' ) );
		try {
			if ( 1 === $way ) {
				self::s4_take_over();
			} else {
				self::assertSame( array( 1, 0, '' ), self::s4_update( $run_id, $seq ), 'Way 2: the update, its transaction open.' );
			}
			self::s4_limit( $waits, 1 );
			return 1 === $way ? self::s4_update( $run_id, $seq ) : self::s4_sent( $other, $other->prepare( "DELETE FROM `{$wpdb->options}` WHERE option_name = %s", \AB_MCP_Change_Lock::OPTION ) );
		} finally {
			self::s4_limit( $waits, $wait );
			self::assertSame( 0, $holds->query( 'ROLLBACK' ) );
		}
	}

	/** @return array{0:string,1:string}|null S4: the row of the lock as the table has it: option_id, value. */
	private static function s4_row(): ?array {
		$row = AB_MCP_IT_Sites::option_row( 'a', \AB_MCP_Change_Lock::OPTION );
		return null === $row ? null : array( (string) $row['option_id'], (string) $row['option_value'] );
	}

	/** S4: the state of the step $seq as the table has it. */
	private static function s4_state( int $run_id, int $seq ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM `' . AB_MCP_Sync_Schema::table( 'steps' ) . '` WHERE run_id = %d AND seq = %d', $run_id, $seq ) );
	}

	/**
	 * S4: what was read and how each case and way ended, written to the
	 * file AB_IT_S4_REPORT names (the report under READ COMMITTED is read
	 * there, not from an output); nothing without it.
	 */
	private static function s4_report( array $report ): void {
		$file = getenv( 'AB_IT_S4_REPORT' );
		if ( is_string( $file ) && '' !== $file ) {
			file_put_contents( $file, (string) wp_json_encode( $report, JSON_PRETTY_PRINT ) );
		}
	}

	/**
	 * S4: every transaction of both connections taken back, the lock given
	 * back, then level and wait limit of both as read first, read back; the
	 * whole run shares $wpdb. Also in tearDown(), for a case that failed.
	 * What each command gave and both readings are gathered before any
	 * assertion; the errors of $wpdb said as before and the other connection
	 * closed in finally. self::$s4 stays for tearDown() until $wpdb is set
	 * back and checked (the other connection, closed, is left out then);
	 * what did not come back fails the test.
	 */
	private static function s4_restore(): void {
		global $wpdb;
		if ( null === self::$s4 ) {
			return;
		}
		$s4   = self::$s4;
		$dbs  = array_filter( array( 'main' => $wpdb, 'other' => $s4['other'] ) );
		$got  = array();
		$want = array();
		try {
			$wpdb->suppress_errors( true );
			foreach ( $dbs as $name => $db ) {
				$got[ $name ]  = array( 'rollback' => $db->query( 'ROLLBACK' ) );
				$want[ $name ] = array( 'rollback' => 0, 'set' => 0, 'read' => $s4['first'][ $name ] );
			}
			$got['release']  = ! \AB_MCP_Change_Lock::held() || \AB_MCP_Change_Lock::release();
			$want['release'] = true;
			foreach ( $dbs as $name => $db ) {
				$got[ $name ]['set']  = $db->query( $db->prepare( 'SET SESSION transaction_isolation = %s, innodb_lock_wait_timeout = %d', $s4['first'][ $name ]['level'], (int) $s4['first'][ $name ]['wait'] ) );
				$got[ $name ]['read'] = self::s4_read( $db );
			}
		} finally {
			$wpdb->suppress_errors( $s4['quiet'] );
			if ( null !== $s4['other'] ) {
				$s4['other']->close();
				self::$s4['other'] = null;
			}
		}
		if ( $want['main'] === $got['main'] && true === $got['release'] ) {
			self::$s4 = null;
		}
		self::assertSame( $want, $got, 'S4: taken back, given back, set back and read back on both connections.' );
	}

	public function testAStepAskedUnderTheLockIsWrittenOnlyOnTheOwnRow(): void {
		// T10 of part 3-1 of the lock for changes (Z5): update_step() asked
		// to write only on this request's own row of the lock ($own_row),
		// each step begun under the lock, then asked from begun to done, the
		// row of the lock set straight in the table before. Rows: «own»
		// writes; «wish without the state read» sends no UPDATE of the steps
		// and says its own reason (B2); «value changed» answers the lost
		// lock, whose sentence names no target and leads to the status;
		// «read back spoilt» (0 rows, the reading of the step refused)
		// answers the error of the database (B3); «no own row» (the lock
		// given back) answers the lost lock and sends no UPDATE either. Rows
		// of 3-2, under the lock taken anew: «new option_id» (the row taken
		// over as a real takeover does, taken_over_anew()) and «row missing»
		// answer the lost lock; «state since another» (step 7 moved by
		// another call, the row not the own) answers ab_mcp_sync_run_changed,
		// not the lost lock: the move is told before the lock (C7). Rows of
		// 3-3 (B1): «wish without a new state» ($set without state)
		// and «wish with the same state» (the state read) send no UPDATE of
		// the steps and say their own reason; both are asked before either is
		// checked, so that one check names both. Only «own» writes; every
		// other step stays as it was.
		global $wpdb;
		$made = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => 'source',
				'key_id'      => 'key',
				'pair_print'  => str_repeat( 'a', 64 ),
				'report_hash' => str_repeat( 'b', 64 ),
				'plan_hash'   => str_repeat( 'c', 64 ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
			),
			array_fill( 0, 10, array( 'op' => 'check', 'phase' => 0, 'depends' => array() ) )
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		$run_id = (int) $made['run_id'];
		$table  = AB_MCP_Sync_Schema::table( 'steps' );
		$sent   = array();
		$spoil  = false;
		$filter = static function ( $sql ) use ( &$sent, &$spoil, $table ) {
			if ( 0 === strpos( (string) $sql, 'UPDATE `' . $table . '`' ) ) {
				$sent[] = (string) $sql;
			}
			return $spoil && 0 === strpos( (string) $sql, 'SELECT * FROM `' . $table . '` WHERE run_id = ' ) ? 'SPOILT ' . $sql : $sql;
		};
		$ask    = static function ( int $seq, ?string $from = 'begun', array $set = array( 'state' => 'done' ) ) use ( $run_id, $filter, &$sent ) {
			global $wpdb;
			$sent  = array();
			$quiet = $wpdb->suppress_errors( true );
			add_filter( 'query', $filter );
			try {
				return AB_MCP_Sync_Run::update_step( $run_id, $seq, $set, $from, true );
			} finally {
				remove_filter( 'query', $filter );
				$wpdb->suppress_errors( $quiet );
			}
		};
		$state  = static fn( int $seq ): string => (string) AB_MCP_Sync_Run::step( $run_id, $seq )['state'];
		$lost   = static function ( $answer, int $seq, string $row ) use ( $run_id ): void {
			$text = self::refused( $answer, 'ab_mcp_sync_run_lock_lost' );
			self::assertStringStartsWith( sprintf( 'Step %d of run %d is not written: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own', $seq, $run_id ), $text, $row );
			self::assertStringContainsString( 'Ask for the status of the run (wp_site_push action=status)', $text, $row );
			self::assertStringNotContainsString( 'another call moved it', $text, $row );
			self::assertStringNotContainsString( 'target', $text, $row );
		};
		self::assertTrue( \AB_MCP_Change_Lock::take() );
		foreach ( range( 1, 10 ) as $seq ) {
			self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, $seq, array( 'state' => 'begun' ), 'planned' ), "Step $seq begun." );
		}

		self::assertTrue( $ask( 1 ), 'own: written.' );
		self::assertSame( array( 'done', 1 ), array( $state( 1 ), count( $sent ) ), 'own: one UPDATE, the step done.' );

		$text = self::refused( $ask( 2, null ), 'ab_mcp_sync_run_no_state' );
		self::assertStringStartsWith( 'Step 2 of run ' . $run_id . ' is not written: the call asked to write it only on its own row of AlphaBridge\'s lock for changes, but named no state it read the step in', $text );
		self::assertSame( array( 'begun', array() ), array( $state( 2 ), $sent ), 'wish without the state read: no UPDATE of the steps sent, the step unchanged.' );

		$got  = array();
		$none = $ask( 9, 'begun', array( 'result' => array( 'kept' => true ) ) );
		$got['wish without a new state'] = array( is_wp_error( $none ) ? $none->get_error_code() : $none, count( $sent ), $state( 9 ) );
		$same = $ask( 10, 'begun', array( 'state' => 'begun' ) );
		$got['wish with the same state'] = array( is_wp_error( $same ) ? $same->get_error_code() : $same, count( $sent ), $state( 10 ) );
		$want = array( 'ab_mcp_sync_run_no_state_change', 0, 'begun' );
		self::assertSame( array( 'wish without a new state' => $want, 'wish with the same state' => $want ), $got, 'Per row [the answer, the UPDATEs of the steps sent, the state of the step]: the own reason, no UPDATE sent, the step unchanged.' );
		foreach ( array( 9 => $none, 10 => $same ) as $seq => $refusal ) {
			self::assertStringStartsWith( "Step $seq of run $run_id is not written: the call asked to write it only on its own row of AlphaBridge's lock for changes, but requested no change from the state it read.", $refusal->get_error_message() );
		}

		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", 'changed', \AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$lost( $ask( 3 ), 3, 'value changed' );
		self::assertSame( array( 'begun', 1 ), array( $state( 3 ), count( $sent ) ), 'value changed: the UPDATE sent, the step unchanged.' );

		$spoil = true;
		$read  = $ask( 4 );
		$spoil = false;
		self::refused( $read, 'ab_mcp_sync_run_db' );
		self::assertStringContainsString( 'SPOILT', $read->get_error_data()['db_error'], 'read back spoilt: the error of the database.' );
		self::assertSame( 'begun', $state( 4 ), 'read back spoilt: the step unchanged.' );

		self::assertFalse( \AB_MCP_Change_Lock::release(), 'The row is not this request\'s own: it stays.' );
		$lost( $ask( 5 ), 5, 'no own row' );
		self::assertSame( array( 'begun', array() ), array( $state( 5 ), $sent ), 'no own row: no UPDATE of the steps sent, the step unchanged.' );

		delete_option( \AB_MCP_Change_Lock::OPTION );
		self::assertTrue( \AB_MCP_Change_Lock::take(), 'The lock taken anew.' );
		$id = (string) AB_MCP_IT_Sites::option_row( 'a', \AB_MCP_Change_Lock::OPTION )['option_id'];
		self::assertNotSame( $id, self::taken_over_anew(), 'new option_id: another option_id.' );
		$lost( $ask( 6 ), 6, 'new option_id' );
		self::assertSame( array( 'begun', 1 ), array( $state( 6 ), count( $sent ) ), 'new option_id: the UPDATE sent, the step unchanged.' );

		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 7, array( 'state' => 'failed' ), 'begun' ), 'Another call moves step 7.' );
		self::assertStringContainsString( 'another call moved it', self::refused( $ask( 7 ), 'ab_mcp_sync_run_changed' ), 'state since another: the move, not the lost lock.' );
		self::assertSame( array( 'failed', 1 ), array( $state( 7 ), count( $sent ) ), 'state since another: the UPDATE sent, the step as the other call left it.' );

		delete_option( \AB_MCP_Change_Lock::OPTION );
		self::assertNull( AB_MCP_IT_Sites::option_row( 'a', \AB_MCP_Change_Lock::OPTION ), 'row missing: no row of the lock.' );
		$lost( $ask( 8 ), 8, 'row missing' );
		self::assertSame( array( 'begun', 1 ), array( $state( 8 ), count( $sent ) ), 'row missing: the UPDATE sent, the step unchanged.' );
		self::assertTrue( \AB_MCP_Change_Lock::release(), 'No row of this call stays: the lock given back.' );
	}

	/**
	 * Another request takes the row of the lock over as a real takeover does
	 * (taken_over_anew() of ChangeLockTest): deleted and written anew with a
	 * fresh time, so another option_id and value.
	 *
	 * @return string Its option_id.
	 */
	private static function taken_over_anew(): string {
		global $wpdb;
		delete_option( \AB_MCP_Change_Lock::OPTION );
		$wpdb->query( $wpdb->prepare( "INSERT INTO `{$wpdb->options}` ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", \AB_MCP_Change_Lock::OPTION, (string) time() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (string) AB_MCP_IT_Sites::option_row( 'a', \AB_MCP_Change_Lock::OPTION )['option_id'];
	}

	public function testAnIdenticalRowInAnotherOptionsTableDoesNotSatisfyTheProof(): void {
		// T13 of part 3-2 of the lock for changes (Z5, B5): site A is no
		// network, so T13 stands on AB_MCP_Change_Lock::proof(); the switch
		// from a real subsite is held in ChangeLockTest (E2, its network). The
		// subsite is its options table with its prefix, as a network names
		// that of site 2 (<base prefix>2_options), holding the row of the
		// lock under the same name, option_id and value as the own row of
		// the main site. While that row is the own, proof() holds; with it
		// gone, the same row of the subsite does not make it hold. Each SELECT
		// with the condition of proof() is counted strictly (query()) and runs
		// without an error.
		global $wpdb;
		$sub   = $wpdb->base_prefix . '2_options';
		$holds = static function () use ( $wpdb ): mixed {
			$proof = \AB_MCP_Change_Lock::proof();
			self::assertIsString( $proof, 'proof() gives its condition while its own pair stands.' );
			self::assertNotSame( '', $proof, "proof() never gives ''." );
			$wpdb->last_error = '';
			$rows             = $wpdb->query( 'SELECT 1 FROM DUAL WHERE ' . $proof ); // phpcs:ignore WordPress.DB
			self::assertSame( '', $wpdb->last_error, 'The SELECT with the condition of proof() ran.' );
			return $rows;
		};
		$row   = static fn( string $table ): ?array => $wpdb->get_row( $wpdb->prepare( "SELECT option_id, option_value FROM `$table` WHERE option_name = %s", \AB_MCP_Change_Lock::OPTION ), ARRAY_A ); // phpcs:ignore WordPress.DB
		self::assertTrue( \AB_MCP_Change_Lock::take() );
		try {
			self::assertTrue( $wpdb->query( "CREATE TABLE `$sub` LIKE `{$wpdb->options}`" ) ); // phpcs:ignore WordPress.DB
			self::assertSame( 1, $wpdb->query( $wpdb->prepare( "INSERT INTO `$sub` SELECT * FROM `{$wpdb->options}` WHERE option_name = %s", \AB_MCP_Change_Lock::OPTION ) ) ); // phpcs:ignore WordPress.DB
			self::assertSame( $row( $wpdb->options ), $row( $sub ), 'The subsite has the same row: name, option_id, value.' );
			self::assertSame( 1, $holds(), 'The row of the main site holds.' );
			delete_option( \AB_MCP_Change_Lock::OPTION );
			self::assertNull( $row( $wpdb->options ), 'The row of the main site is gone.' );
			self::assertNotNull( $row( $sub ), 'That of the subsite stays.' );
			self::assertSame( 0, $holds(), 'The same row of the subsite does not hold.' );
		} finally {
			$wpdb->query( "DROP TABLE IF EXISTS `$sub`" ); // phpcs:ignore WordPress.DB
			\AB_MCP_Change_Lock::release();
		}
	}

	public function testARunAskedUnderTheLockIsClosedOnlyOnTheOwnRow(): void {
		// T11 of part 3-3 of the lock for changes (Z6): set_state() asked to
		// write only on this request's own row of the lock ($own_row), as T10
		// for a step: an interrupted run closed as checked, as
		// close_checked_on() does, the row of the lock set straight in the
		// table before. Rows: «value changed» answers the lost lock with the
		// sentence for the run, which names no target and leads to the
		// status; «read back spoilt» (0 rows, the reading of the run refused)
		// answers the error of the database (B3); «no own row» (the lock given
		// back) answers the lost lock and sends no UPDATE of the runs. Until
		// then the run stays interrupted; «own», under the lock taken anew,
		// closes it. Row of 3-6 (C1 after 3-3), after «value changed»:
		// «state since another» (another call moved the run to open after it
		// was read interrupted, the own state stored, the row not the own)
		// sends the UPDATE, leaves the run open and answers
		// ab_mcp_sync_run_changed, not the lost lock; then the run is set back
		// to interrupted.
		global $wpdb;
		$run_id = self::run_of_one_step();
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'open', 'interrupted' ), 'The run interrupted.' );
		$table  = AB_MCP_Sync_Schema::table( 'runs' );
		$sent   = array();
		$spoil  = false;
		$filter = static function ( $sql ) use ( &$sent, &$spoil, $table ) {
			if ( 0 === strpos( (string) $sql, 'UPDATE `' . $table . '`' ) ) {
				$sent[] = (string) $sql;
			}
			return $spoil && 0 === strpos( (string) $sql, 'SELECT * FROM `' . $table . '` WHERE run_id = ' ) ? 'SPOILT ' . $sql : $sql;
		};
		$close  = static function () use ( $run_id, $filter, &$sent ) {
			global $wpdb;
			$sent  = array();
			$quiet = $wpdb->suppress_errors( true );
			add_filter( 'query', $filter );
			try {
				return AB_MCP_Sync_Run::set_state( $run_id, 'interrupted', 'closed_checked', false, true );
			} finally {
				remove_filter( 'query', $filter );
				$wpdb->suppress_errors( $quiet );
			}
		};
		$state  = static fn(): string => (string) AB_MCP_Sync_Run::get( $run_id )['state'];
		$lost   = static function ( $answer, string $row ) use ( $run_id ): void {
			$text = self::refused( $answer, 'ab_mcp_sync_run_lock_lost' );
			self::assertStringStartsWith( sprintf( 'The run %d is not moved to its new state: when it was to be written, the row of AlphaBridge\'s lock for changes was not this call\'s own', $run_id ), $text, $row );
			self::assertStringContainsString( 'Ask for the status of the run (wp_site_push action=status)', $text, $row );
			self::assertStringNotContainsString( 'another call moved it', $text, $row );
			self::assertStringNotContainsString( 'target', $text, $row );
		};
		self::assertTrue( \AB_MCP_Change_Lock::take() );

		$wpdb->query( $wpdb->prepare( "UPDATE `{$wpdb->options}` SET option_value = %s WHERE option_name = %s", 'changed', \AB_MCP_Change_Lock::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$lost( $close(), 'value changed' );
		self::assertSame( array( 'interrupted', 1 ), array( $state(), count( $sent ) ), 'value changed: the UPDATE sent, the run still interrupted.' );

		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'interrupted', 'open' ), 'Another call moves the run to open.' );
		self::assertStringContainsString( 'another call moved it', self::refused( $close(), 'ab_mcp_sync_run_changed' ), 'state since another: the move, not the lost lock.' );
		self::assertSame( array( 'open', 1 ), array( $state(), count( $sent ) ), 'state since another: the UPDATE sent, the run as the other call left it.' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'open', 'interrupted' ), 'state since another: the run interrupted again.' );

		$spoil = true;
		$read  = $close();
		$spoil = false;
		self::refused( $read, 'ab_mcp_sync_run_db' );
		self::assertStringContainsString( 'SPOILT', $read->get_error_data()['db_error'], 'read back spoilt: the error of the database.' );
		self::assertSame( 'interrupted', $state(), 'read back spoilt: the run still interrupted.' );

		self::assertFalse( \AB_MCP_Change_Lock::release(), 'The row is not this request\'s own: it stays.' );
		$lost( $close(), 'no own row' );
		self::assertSame( array( 'interrupted', array() ), array( $state(), $sent ), 'no own row: no UPDATE of the runs sent, the run still interrupted.' );

		delete_option( \AB_MCP_Change_Lock::OPTION );
		self::assertTrue( \AB_MCP_Change_Lock::take(), 'The lock taken anew.' );
		self::assertTrue( $close(), 'own: closed.' );
		self::assertSame( array( 'closed_checked', 1 ), array( $state(), count( $sent ) ), 'own: one UPDATE, the run closed as checked.' );
		self::assertTrue( \AB_MCP_Change_Lock::release(), 'The lock given back.' );
	}

	public function testAConditionalWriteTheDatabaseRefusesSaysItsError(): void {
		// T12 of part 3-3 of the lock for changes (Z5, Z6): the database
		// refuses the UPDATE that carries the condition of the lock (filter
		// query), of the steps (update_step()) and of the runs (set_state()),
		// both asked for the own row under the lock: each answers db_error()
		// with the error of the database, not «another call moved it» nor the
		// lost lock; the step stays begun, the run interrupted. So does the
		// same UPDATE that wpdb refuses before it is sent (an empty command,
		// as unasked() of ChangeLockTest): false without an error text.
		// Without the fault each write goes.
		global $wpdb;
		$run_id = self::run_of_one_step();
		self::assertTrue( AB_MCP_Sync_Run::update_step( $run_id, 1, array( 'state' => 'begun' ), 'planned' ), 'The step begun.' );
		self::assertTrue( AB_MCP_Sync_Run::set_state( $run_id, 'open', 'interrupted' ), 'The run interrupted.' );
		$writes = array(
			'steps' => static fn() => AB_MCP_Sync_Run::update_step( $run_id, 1, array( 'state' => 'done' ), 'begun', true ),
			'runs'  => static fn() => AB_MCP_Sync_Run::set_state( $run_id, 'interrupted', 'closed_checked', false, true ),
		);
		$states = static fn(): array => array( AB_MCP_Sync_Run::step( $run_id, 1 )['state'], AB_MCP_Sync_Run::get( $run_id )['state'] );
		self::assertTrue( \AB_MCP_Change_Lock::take() );
		foreach ( $writes as $name => $write ) {
			$spoilt = array();
			$spoil  = static function ( $sql ) use ( &$spoilt, $name ) {
				if ( 0 !== strpos( (string) $sql, 'UPDATE `' . AB_MCP_Sync_Schema::table( $name ) . '`' ) ) {
					return $sql;
				}
				$spoilt[] = (string) $sql;
				return 'SPOILT ' . $sql;
			};
			$quiet  = $wpdb->suppress_errors( true );
			add_filter( 'query', $spoil );
			try {
				$answer = $write();
			} finally {
				remove_filter( 'query', $spoil );
				$wpdb->suppress_errors( $quiet );
			}
			self::refused( $answer, 'ab_mcp_sync_run_db' );
			self::assertStringContainsString( 'SPOILT', $answer->get_error_data()['db_error'], "$name: the error of the database." );
			self::assertCount( 1, $spoilt, "$name: one UPDATE, refused." );
			self::assertStringEndsWith( ' AND ' . \AB_MCP_Change_Lock::proof(), $spoilt[0], "$name: the UPDATE carries the condition of the lock." );
			self::assertSame( array( 'begun', 'interrupted' ), $states(), "$name: the step and the run unchanged." );
			$emptied = array();
			$empty   = static function ( $sql ) use ( &$emptied, $name ) {
				global $wpdb;
				if ( 0 !== strpos( (string) $sql, 'UPDATE `' . AB_MCP_Sync_Schema::table( $name ) . '`' ) ) {
					return $sql;
				}
				self::assertSame( '', (string) $wpdb->last_error, "$name, empty: the command before ran without an error." );
				$emptied[] = (string) $sql;
				return '';
			};
			add_filter( 'query', $empty );
			try {
				$answer = $write();
			} finally {
				remove_filter( 'query', $empty );
			}
			self::refused( $answer, 'ab_mcp_sync_run_db' );
			self::assertSame( array( 1, '' ), array( count( $emptied ), $answer->get_error_data()['db_error'] ), "$name, empty: one UPDATE, refused before it was sent, without an error text." );
			self::assertSame( array( 'begun', 'interrupted' ), $states(), "$name, empty: the step and the run unchanged." );
		}
		foreach ( $writes as $name => $write ) {
			self::assertTrue( $write(), "$name: without the fault the write goes." );
		}
		self::assertSame( array( 'done', 'closed_checked' ), $states(), 'The step done, the run closed as checked.' );
		self::assertTrue( \AB_MCP_Change_Lock::release(), 'The lock given back.' );
	}

	/**
	 * A run of one step check, open, made through create() (T11, T12).
	 *
	 * @return int Its run_id.
	 */
	private static function run_of_one_step(): int {
		$made = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => 'source',
				'key_id'      => 'key',
				'pair_print'  => str_repeat( 'a', 64 ),
				'report_hash' => str_repeat( 'b', 64 ),
				'plan_hash'   => str_repeat( 'c', 64 ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
			),
			array( array( 'op' => 'check', 'phase' => 0, 'depends' => array() ) )
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return (int) $made['run_id'];
	}

	/**
	 * T23 (part 4-3 of the lock for changes, 4c-E): a post in News here and
	 * on staging, paired; staging moves it to Other with a new content. Its
	 * run begun and its check done: the next step writes the row, then the
	 * terms (the row call passes the categories the post has unchanged).
	 *
	 * @return array{0:int,1:callable,2:int} The post here, the slugs of its categories now, the run.
	 */
	private static function story_to_other(): array {
		self::pair();
		$news_a  = wp_insert_term( 'News', 'category' );
		$other_a = wp_insert_term( 'Other', 'category' );
		self::assertIsArray( $other_a, is_wp_error( $other_a ) ? $other_a->get_error_message() : '' );
		$news_b  = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'News', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$other_b = (int) self::b( array( array( 'op' => 'insert_term', 'name' => 'Other', 'taxonomy' => 'category', 'as' => 'term' ) ) )['term'];
		$story_a = wp_insert_post( wp_slash( self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( (int) $news_a['term_id'] ) ) ) ), true );
		self::assertIsInt( $story_a );
		$story_b = (int) self::b( array( array( 'op' => 'insert_post', 'args' => self::page( 'story', 'A story.', array( 'post_type' => 'post', 'post_category' => array( $news_b ) ) ), 'as' => 'post' ) ) )['post'];
		self::paired( self::staged() );
		self::change_on_b( (string) $story_b, 'story', 'A story, on staging.', array( 'post_type' => 'post', 'post_category' => array( $other_b ) ) );
		$run_id = (int) self::begun( self::planned( array( 'story' ) )['args'] )['run_id'];
		self::assertSame( 'done', self::next( $run_id )['step']['state'], 'The check of the run.' );
		$slugs = static fn(): array => array_values( array_map( static fn( $t ) => $t->slug, wp_get_object_terms( $story_a, 'category' ) ) );
		return array( $story_a, $slugs, $run_id );
	}

	/**
	 * T23 (4c-E): $call, up to $calls times, under the lock its call takes
	 * (a row of its own in the table), until another request takes the lock
	 * over (taken_over_anew()) right before the first command $at( query,
	 * frames ) names; in the same move the last try of touch() is set
	 * HEARTBEAT back (as ChangeLockTest ages it, no waiting), so the next
	 * touch() writes anew. The filter that takes over is removed before it
	 * does. Seen before the cleanup: the row of the lock and the own pair
	 * right before the takeover, $then() there, the row taken over, the
	 * caller of touch() of every UPDATE of keep() after it, the row after
	 * the call, then $end(): the end of the case, read without assertions
	 * (C1 after 4c). Then the filters and the row taken over are removed,
	 * and asserted: one UPDATE of keep() (core's upgrader there, or touch()
	 * sends none), from touch() in $place; the row of the other request
	 * stands; the row of the lock is as before the case. The case asserts
	 * its end on $end(), seen before the cleanup.
	 *
	 * @return array{answer:mixed,then:mixed,end:mixed} The answer of the last call, $then() at the takeover, and $end() after the call.
	 */
	private static function lock_lost_at( callable $at, callable $call, int $calls, callable $then, callable $end, string $place ): array {
		global $wpdb;
		$lock   = \AB_MCP_Change_Lock::class;
		$row    = static fn(): ?array => AB_MCP_IT_Sites::option_row( 'a', $lock::OPTION );
		$frames = static fn(): array => array_map( static fn( $f ) => ( $f['class'] ?? '' ) . '::' . $f['function'], debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) );
		$seen   = array( 'before' => $row(), 'taken' => null, 'kept' => array(), 'answer' => null );
		$keep   = 'UPDATE `' . $wpdb->options . '` SET option_value = ';
		$watch  = static function ( $query ) use ( &$seen, $frames, $keep, $lock ) {
			if ( null !== $seen['taken'] && 0 === strpos( (string) $query, $keep ) && false !== strpos( (string) $query, "option_name = '" . $lock::OPTION . "'" ) ) {
				$all            = $frames();
				$k              = array_search( $lock . '::touch', $all, true );
				$seen['kept'][] = false === $k ? 'keep() without touch()' : $all[ $k + 1 ];
			}
			return $query;
		};
		$take   = static function ( $query ) use ( &$take, &$seen, $at, $then, $row, $frames, $lock ) {
			if ( null === $seen['taken'] && $at( (string) $query, $frames() ) ) {
				remove_filter( 'query', $take );
				$seen['held'] = $row();
				$seen['own']  = ( new \ReflectionProperty( $lock, 'own' ) )->getValue();
				$seen['then'] = $then();
				self::taken_over_anew();
				( new \ReflectionProperty( $lock, 'touched' ) )->setValue( null, time() - $lock::HEARTBEAT );
				$seen['taken'] = $row();
			}
			return $query;
		};
		add_filter( 'query', $take );
		add_filter( 'query', $watch );
		try {
			for ( $i = 0; $i < $calls && null === $seen['taken']; $i++ ) {
				$seen['answer'] = $call();
			}
			$seen['row'] = $row();
			$seen['end'] = $end();
		} finally {
			remove_filter( 'query', $take );
			remove_filter( 'query', $watch );
			if ( null !== $seen['taken'] ) {
				delete_option( $lock::OPTION );
			}
		}
		self::assertIsArray( $seen['taken'], 'The lock was taken over.' );
		self::assertIsArray( $seen['held'], 'Held: a row of its own in the table.' );
		self::assertSame( array( 'option_id' => (int) $seen['held']['option_id'], 'value' => (string) $seen['held']['option_value'] ), $seen['own'], 'The own pair was that row.' );
		self::assertSame( array( $place ), $seen['kept'], "After the takeover one UPDATE of keep(), from touch() in $place." );
		self::assertSame( $seen['taken'], $seen['row'], 'The row of the other request stands as it wrote it.' );
		self::assertSame( $seen['before'], $row(), 'The row of the lock as before the case.' );
		self::assertIsArray( $seen['answer'], is_wp_error( $seen['answer'] ) ? $seen['answer']->get_error_message() : '' );
		return $seen;
	}

	public function testALockTakenOverAsAPartIsWrittenGetsOneRefreshAndTheStepWritesOn(): void {
		// T23 (part 4-3 of the lock for changes, 4c-E), write_parts() (Z3,
		// F3 (a)): as the journal is saved after the row was read back (the
		// first save of write_parts()), another request takes the lock over.
		// The touch() right after it sends the one UPDATE of keep(), which
		// finds no own row; boundary() and the touch() after the terms send
		// none (that try set the brake anew). The step writes on: the terms
		// are written, the step is done (the engine writes its steps without
		// asking for the own row).
		list( $story_a, $slugs, $run_id ) = self::story_to_other();
		$steps = 'UPDATE `' . AB_MCP_Sync_Schema::table( 'steps' ) . '`';
		$seen  = self::lock_lost_at(
			static fn( string $query, array $frames ): bool => 0 === strpos( $query, $steps ) && in_array( 'AB_MCP_Sync_Engine::write_parts', $frames, true ),
			static fn() => self::next( $run_id ),
			3,
			$slugs,
			static fn(): array => array( $slugs(), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $story_a ) ) ),
			'AB_MCP_Sync_Engine::write_parts'
		);
		self::assertSame( array( 'news' ), $seen['then'], 'Taken over after the row, before the terms.' );
		self::assertSame( 'done', $seen['answer']['step']['state'], (string) json_encode( $seen['answer']['step'] ) );
		list( $terms, $rows ) = $seen['end'];
		self::assertSame( array( 'other' ), $terms, 'The terms, after the row, written all the same.' );
		self::assertCount( 1, $rows, "Post $story_a of A." );
		self::assertSame( 'A story, on staging.', $rows[0]['post_content'] );
	}

	public function testALockTakenOverAsAPartGoesBackGetsOneRefreshAndTheWayBackGoesOn(): void {
		// T23 (part 4-3 of the lock for changes, 4c-E), put_back() (Z3,
		// F3 (a)): the way back of that step puts the row back, then the
		// terms. At the first command of putting the row back
		// (restore_part()) another request takes the lock over; the touch()
		// right after it sends the one UPDATE of keep(), which finds no own
		// row. The way back puts back on: the terms go back, its step is
		// done.
		list( $story_a, $slugs, $run_id ) = self::story_to_other();
		self::probe_ok();
		self::assertSame( 'closed_done', self::finish( $run_id )['state'] );
		$back_id = (int) self::revert( $run_id )['run_id'];
		$seen    = self::lock_lost_at(
			static fn( string $query, array $frames ): bool => in_array( 'AB_MCP_Sync_Engine::restore_part', $frames, true ),
			static fn() => self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $back_id ) ),
			3,
			$slugs,
			static fn(): array => array( $slugs(), AB_MCP_IT_Sites::rows( 'a', 'posts', array( 'ID' => (string) $story_a ) ) ),
			'AB_MCP_Sync_Engine::put_back'
		);
		self::assertSame( array( 'other' ), $seen['then'], 'Taken over as the row went back, before the terms.' );
		$step  = self::revert_step( $seen['answer'] );
		$parts = array_column( $step['result']['parts'], 'state', 'part' );
		self::assertSame( 'done', $step['state'], (string) json_encode( $step ) );
		self::assertSame( 'restored', $parts['row'] );
		self::assertSame( 'restored', $parts['terms:category'], 'The terms, after the row, put back all the same.' );
		list( $terms, $rows ) = $seen['end'];
		self::assertSame( array( 'news' ), $terms );
		self::assertCount( 1, $rows, "Post $story_a of A." );
		self::assertSame( 'A story.', $rows[0]['post_content'] );
	}

	/* ------------------------- Z8b limit 14: steps of files in one call */

	/**
	 * Z8b limit 14 (F3): a run of the code with thirty-one steps of files of
	 * the site (language, upload and font files), the class of the code of
	 * this test in the place of the engine, half a second a step, no limit.
	 * Prüft: action=step runs the step it names alone; one call of
	 * action=next then runs the other thirty one after the other, each a
	 * step of its own, begun and done with its own journal, and the answer
	 * shows the last and says how many ran.
	 * Sonst: a hundred language files of a relaunch take two hundred calls
	 * of the assistant, one for each step.
	 */
	public function testThirtyStepsOfFilesRunInOneCallEachWithItsOwnJournalAndANamedStepRunsAlone(): void {
		self::pair();
		$run_id = self::files_run( array_merge( array_fill( 0, 11, 'language' ), array_fill( 0, 10, 'upload' ), array_fill( 0, 10, 'font' ) ) );
		self::with_files(
			0.5,
			0,
			static function () use ( $run_id ): void {
				$one = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ), 1 );
				self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
				self::assertSame( array( 1 ), SyncRunTrialFiles::$ran, 'action=step: the step it names, alone.' );
				$all = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
				self::assertIsArray( $all, is_wp_error( $all ) ? $all->get_error_message() : '' );
				self::assertSame( range( 1, 31 ), SyncRunTrialFiles::$ran, 'One call of next: the other thirty, in their order.' );
				foreach ( AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
					self::assertSame( 'done', $step['state'], 'Step ' . $step['seq'] );
					self::assertSame( 'step ' . $step['seq'], $step['parts']['journal'] ?? null, 'Step ' . $step['seq'] . ': its own journal.' );
				}
				self::assertSame( 31, $all['step']['seq'] ?? null, 'The answer shows the last.' );
				self::assertSame( 0, $all['remaining']['planned'] );
				self::assertStringContainsString( 'This call ran 30 steps of files of the site one after the other', $all['next'] );
			}
		);
	}

	/**
	 * Z8b limit 14 (the Lead at the end of the Free bundle, after Pro P1): a
	 * run of the code with five steps of language files, the class of the
	 * code of this test in the place of the engine, without its promise
	 * (files_in_one_call() false), then with it.
	 * Prüft: without the promise each call of action=next runs one step of a
	 * file, as before limit 14; with it, one call runs the rest.
	 * Sonst: a version of Pro that expects the swap of a unit in a call
	 * after its stage (files_ready()) finds both in one call and refuses
	 * (rot: the five in one call).
	 */
	public function testStepsOfFilesRunSeveralInOneCallOnlyWhereTheEntranceOfTheCodePromisesIt(): void {
		self::pair();
		$run_id = self::files_run( array_fill( 0, 5, 'language' ) );
		self::with_files(
			0.5,
			0,
			static function () use ( $run_id ): void {
				SyncRunTrialFiles::$promise = false;
				foreach ( array( array( 1 ), array( 1, 2 ) ) as $want ) {
					$one = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
					self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
					self::assertSame( $want, SyncRunTrialFiles::$ran, 'Without the promise: one step a call.' );
					self::assertStringNotContainsString( 'This call ran', (string) $one['next'] );
				}
				SyncRunTrialFiles::$promise = true;
				$all                        = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
				self::assertIsArray( $all, is_wp_error( $all ) ? $all->get_error_message() : '' );
				self::assertSame( range( 1, 5 ), SyncRunTrialFiles::$ran, 'With it: the rest in one call.' );
			}
		);
	}

	/**
	 * Z8b limit 14 (F3): a run of the code of a language file, a plugin and
	 * twelve language files, four seconds a step, under a time limit of 60
	 * seconds.
	 * Prüft: a step of a plugin runs alone, neither after a step of a file
	 * nor with the files after it; steps of files go on in one call only
	 * while the limit minus the time the call used still carries MIN_TIME
	 * and the reserve: there the call ends, the run stays open and the next
	 * call goes on.
	 * Sonst: a plugin swapped in the request of files, or a step begun that
	 * the limit of PHP ends halfway, and the run interrupted.
	 */
	public function testAPluginStepRunsAloneAndStepsOfFilesGoOnInTheNextCallWhereTheRestOfTheLimitCarriesNoMore(): void {
		self::pair();
		$run_id = self::files_run( array_merge( array( 'language', 'plugin' ), array_fill( 0, 12, 'language' ) ) );
		self::with_files(
			4.0,
			60,
			static function () use ( $run_id ): void {
				$next = static function () use ( $run_id ): array {
					$answer = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
					self::assertIsArray( $answer, is_wp_error( $answer ) ? $answer->get_error_message() : '' );
					return $answer;
				};
				$next();
				self::assertSame( array( 1 ), SyncRunTrialFiles::$ran, 'A file whose next step is a plugin: alone.' );
				$next();
				self::assertSame( array( 1, 2 ), SyncRunTrialFiles::$ran, 'The plugin: alone, though files follow.' );
				// One more begins while 60 - used >= MIN_TIME + reserve.
				$k    = intdiv( 60 - AB_MCP_Sync_Resources::MIN_TIME - AB_MCP_Sync_Engine::FILE_RESERVE, 4 ) + 1;
				$more = $next();
				self::assertSame( range( 1, 2 + $k ), SyncRunTrialFiles::$ran, 'Files while the rest of the limit carries one more.' );
				self::assertSame( 'open', $more['state'] );
				self::assertSame( 12 - $k, $more['remaining']['planned'], 'The rest stays planned.' );
				self::assertStringContainsString( 'action=next', $more['next'] );
				$next();
				self::assertSame( range( 1, 2 + min( 12, 2 * $k ) ), SyncRunTrialFiles::$ran, 'The next call goes on.' );
			}
		);
	}

	/**
	 * Z8b limit 14 (Codex on F3): a run of the code of three language files,
	 * one second a step, under a time limit of 60 seconds, where reading the
	 * unit of step 2 for the pick takes 25 seconds once.
	 * Prüft: the rest of the call is checked again right before a further
	 * step begins: after the pick there are 34 seconds left, under MIN_TIME
	 * and the reserve, so step 2 does not begin in this call; it stays
	 * planned, the run open, and the next call runs steps 2 and 3.
	 * Sonst: a further step, a swap of the way back as well, begun with less
	 * than the time one step needs, the limit of PHP ends it halfway and the
	 * step stays begun (a swap of the way back unclear, never repeated).
	 */
	public function testAFurtherStepOfFilesDoesNotBeginWhereThePickLeftTooLittleOfTheCall(): void {
		self::pair();
		$run_id = self::files_run( array( 'language', 'language', 'language' ) );
		self::with_files(
			1.0,
			60,
			static function () use ( $run_id ): void {
				SyncRunTrialFiles::$slow = array( 2 => 25.0 );
				$one                     = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
				self::assertIsArray( $one, is_wp_error( $one ) ? $one->get_error_message() : '' );
				self::assertSame( array(), SyncRunTrialFiles::$slow, 'The unit of step 2 was read for the pick.' );
				self::assertSame( array( 1 ), SyncRunTrialFiles::$ran, 'Step 2 does not begin with 34 seconds left.' );
				self::assertSame( 'planned', AB_MCP_Sync_Run::step( $run_id, 2 )['state'] );
				self::assertSame( 'open', $one['state'] );
				self::assertSame( 2, $one['remaining']['planned'] );
				$two = AB_MCP_Sync_Engine::next( AB_MCP_Sync_Run::get( $run_id ) );
				self::assertIsArray( $two, is_wp_error( $two ) ? $two->get_error_message() : '' );
				self::assertSame( array( 1, 2, 3 ), SyncRunTrialFiles::$ran, 'The next call goes on.' );
			}
		);
	}

	/**
	 * A run of the code made through create(), open, with one write step for
	 * each kind in $kinds (step n the unit n of its plan).
	 *
	 * @param string[] $kinds The kinds of the units, in their order.
	 * @return int Its run_id.
	 */
	private static function files_run( array $kinds ): int {
		$units = array();
		$steps = array();
		foreach ( array_values( $kinds ) as $i => $kind ) {
			$units[] = array(
				'seq'  => $i + 1,
				'op'   => 'swap',
				'kind' => $kind,
				'ref'  => $kind . '-' . ( $i + 1 ),
			);
			$steps[] = array(
				'op'      => 'write',
				'phase'   => 5,
				'depends' => array(),
			);
		}
		$anchor = AB_MCP_Sync_Anchor::active();
		$made   = AB_MCP_Sync_Run::create(
			array(
				'type'        => 'push',
				'source_id'   => (string) $anchor['source_id'],
				'key_id'      => (string) $anchor['key_id'],
				'pair_print'  => (string) AB_MCP_Sync_Anchor::pair_print(),
				'report_hash' => str_repeat( 'a', 64 ),
				'plan_hash'   => hash( 'sha256', 'files' . microtime() ),
				'user_id'     => self::admin(),
				'connection'  => AB_MCP_Sync_Run::connection(),
				'expires'     => time() + 3600,
				'budget'      => array( 'bytes' => 0 ),
				'plan'        => array( 'code' => array( 'units' => $units ) ),
			),
			$steps
		);
		self::assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		return (int) $made['run_id'];
	}

	/**
	 * $case with the class of the code of this test in the place of the
	 * engine, $per seconds a step on the clock of the engine and a time
	 * limit of the request of $limit seconds (0 none); the place as before
	 * afterwards.
	 */
	private static function with_files( float $per, int $limit, callable $case ): void {
		$place                         = new \ReflectionProperty( AB_MCP_Sync_Engine::class, 'code' );
		$before                        = $place->getValue();
		SyncRunTrialFiles::$ran        = array();
		SyncRunTrialFiles::$slow       = array();
		SyncRunTrialFiles::$promise    = true;
		SyncRunTrialFiles::$per        = $per;
		SyncRunTrialFiles::$at         = 1000.0;
		AB_MCP_Sync_Engine::$clock     = static fn(): float => SyncRunTrialFiles::$at;
		AB_MCP_Sync_Resources::$time   = static fn(): array => array(
			'before' => $limit,
			'after'  => $limit,
		);
		AB_MCP_Sync_Engine::admit_code( SyncRunTrialFiles::class );
		try {
			$case();
		} finally {
			$place->setValue( null, $before );
		}
	}
}

/**
 * The class of the code of the cases of Z8b limit 14, in the place of the
 * engine (AB_MCP_Sync_Engine::admit_code()): item() gives the unit the plan
 * names for a step; run() runs one step as the operations of the code do,
 * begun and done under the lock of the call with a journal of its own, and
 * moves the clock of the engine on by $per seconds.
 */
final class SyncRunTrialFiles {

	/** @var int[] The steps run() ran, in their order. */
	public static $ran = array();

	/** @var float The time of the clock of the engine. */
	public static $at = 1000.0;

	/** @var float Seconds one step takes. */
	public static $per = 0.0;

	/** @var array<int,float> Seconds reading the unit of a step takes, once (seq => seconds). */
	public static $slow = array();

	/** @var bool What files_in_one_call() answers: the promise that steps of files may run several in one call. */
	public static $promise = true;

	/** @return bool The promise of this class (AB_MCP_Sync_Engine::files_promised()). */
	public static function files_in_one_call() {
		return self::$promise;
	}

	/** @return array|null|WP_Error The unit of the step. */
	public static function item( array $plan, $seq ) {
		if ( ! array_key_exists( 'code', $plan ) ) {
			return null;
		}
		if ( isset( self::$slow[ (int) $seq ] ) ) {
			self::$at += self::$slow[ (int) $seq ];
			unset( self::$slow[ (int) $seq ] );
		}
		foreach ( $plan['code']['units'] as $unit ) {
			if ( (int) $seq === (int) $unit['seq'] ) {
				return array( 'unit' => $unit );
			}
		}
		return new WP_Error( 'ab_test_trial_unit', 'No unit for step ' . (int) $seq . '.' );
	}

	/** @return bool Whether the check counts the step. */
	public static function counts( array $run, array $one ): bool {
		return 'write' === $one['op'];
	}

	/** @return array|WP_Error next. */
	public static function run( array $run, array $step, array $item ) {
		$seq   = (int) $step['seq'];
		$begun = AB_MCP_Sync_Run::update_step( (int) $run['run_id'], $seq, array( 'state' => 'begun' ), 'planned' );
		if ( true !== $begun ) {
			return $begun;
		}
		self::$at   += self::$per;
		self::$ran[] = $seq;
		$done        = AB_MCP_Sync_Run::update_step(
			(int) $run['run_id'],
			$seq,
			array(
				'state'  => 'done',
				'parts'  => array(
					'unit'    => $item['unit'],
					'journal' => 'step ' . $seq,
				),
				'result' => array( 'message' => 'The file of step ' . $seq . ' was swapped.' ),
			),
			'begun'
		);
		return true === $done ? array( 'next' => 'The file of step ' . $seq . ' was swapped. Call action=next for the next step.' ) : $done;
	}

	/** @return null No finding. */
	public static function finding( ...$args ) {
		return null;
	}
}
