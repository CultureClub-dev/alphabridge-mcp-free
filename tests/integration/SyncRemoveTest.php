<?php
/**
 * What a person puts into the trash of the staging copy goes into the trash
 * of the live site, and the way back brings it back (L1-1): the way in the
 * core, from a copy made with «Make a staging copy» (PutLiveCopyTest), its
 * pairs made by the fetching, then the report, the run and its way back
 * through the tools on one connection. No pair is confirmed by hand.
 *
 * The entrance that puts a post into the trash (AB_MCP_Sync_Out::admit())
 * is in Pro; here a class of this test stands in its place. Without it
 * nothing is taken out.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_IT_Sites;
use AB_MCP_Post_Status;
use AB_MCP_Staging;
use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Out;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/support/trait-sync-media-helpers.php';
require_once __DIR__ . '/PutLiveTest.php';
require_once __DIR__ . '/PutLiveCopyTest.php';
require_once AB_MCP_DIR . 'includes/class-post-status.php';

/** The entrance as Pro gives it: it only puts a post into the trash, by the function of this plugin that clears older notes first. */
final class SyncRemoveTestEntrance {

	/** @var int[] What it was asked to take out. */
	public static $asked = array();

	/** @var callable|null What it does instead; null for its work. */
	public static $does = null;

	public static function takes( $kind, $subtype ) {
		return 'post' === $kind && in_array( $subtype, array( 'post', 'page' ), true );
	}

	public static function take_out( $live_id ) {
		self::$asked[] = (int) $live_id;
		return null === self::$does ? AB_MCP_Post_Status::trash_post( (int) $live_id ) : ( self::$does )( (int) $live_id );
	}
}

/**
 * A writer of the settings of Settings → Reading as Pro has one: it writes the
 * value with update_option(), the page it names by its number here, and puts
 * the value of the backup back raw, only where the row holds what the step
 * left, asking nothing about the page. So what keeps a setting is of the core.
 */
final class SyncRemoveTestOptionWriter {

	const WAY_ROW     = 'refusable';
	const VALUE_RULES = \AB_MCP_Sync_Post_Writer::VALUE_RULES;
	const PART_ORDER  = array( 'row' );

	/** @var bool|string Whether it refuses every setting, as Pro does where a rule of this site holds it; or the one it refuses. */
	public static $refuses = false;

	/** @var string|null The setting it refuses with the lock of Pro, as the page it names is not published on this site. */
	public static $unpublished = null;

	/** @var bool Whether it refuses every setting already as the plan is made (the rule plan_check()). */
	public static $plans = false;

	public static function ref_of( $raw ) {
		return is_scalar( $raw ) && '' !== (string) $raw ? (string) $raw : null;
	}

	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		return null;
	}

	public static function plan_check( array $item, array $line ) {
		return self::$plans ? new \WP_Error( 'ab_mcp_sync_locked', 'A rule of this site holds the setting.' ) : null;
	}

	public static function target_of( array $line, array $item, array $ctx ) {
		$name    = (string) $line['identity']['name'];
		$plan    = \AB_MCP_Sync_Refs::plan( $ctx['map'], $ctx['addresses'], $ctx['routes'] ?? null );
		$changed = false;
		$written = \AB_MCP_Sync_Refs::rewrite_option( \AB_MCP_Sync_Option_Schema::CORE[ $name ], \AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['value'] ), $plan, $changed );
		$target  = \AB_MCP_Sync_Canon::mapped( $line['form'], $ctx['map'] );
		return array() !== \AB_MCP_Sync_Post_Writer::unresolved( $plan['missing'], $ctx['pending'] ?? array() ) ? \AB_MCP_Sync_Post_Writer::locked( 'option:reference_unmapped', $name ) : array(
			'type'        => $name,
			'name'        => $name,
			'status'      => null,
			'value'       => $written,
			'columns'     => array( 'value' => $written ),
			'target_form' => $target,
			'target_hash' => \AB_MCP_Sync_Canon::hash( $target ),
			'identity'    => $line['identity'],
			'as_draft'    => false,
		);
	}

	public static function precheck( array $prepared, $live_id, $now ) {
		if ( self::$unpublished === $prepared['name'] ) {
			return new \WP_Error( 'ab_mcp_sync_locked', 'The page is not published here.', array( 'lock' => array( 'key' => 'option:page_unpublished', 'stage' => 'Z8', 'reason' => 'The page is not published here.' ) ) );
		}
		return true === self::$refuses || self::$refuses === $prepared['name'] ? new \WP_Error( 'ab_mcp_sync_locked', 'A rule of this site holds the setting.' ) : true;
	}

	public static function live_rule( $live_id, array $source ) {
		return true;
	}

	public static function journal_parts( array $prepared, $current ) {
		return array(
			array(
				'part'   => 'row',
				'way'    => self::WAY_ROW,
				'before' => self::part_hash( $current, 'row' ),
				'target' => self::row_hash( $prepared['columns'] ),
			),
		);
	}

	public static function current( $live_id ) {
		$row = \AB_MCP_Sync_Rows::option( (string) $live_id );
		return ! is_array( $row ) ? null : array(
			'row'   => array( 'value' => (string) $row['value'] ),
			'meta'  => array(),
			'terms' => array(),
		);
	}

	public static function part_hash( $current, $part ) {
		return 'row' === $part && is_array( $current ) ? self::row_hash( $current['row'] ) : null;
	}

	public static function row_hash( array $columns ) {
		return \AB_MCP_Sync_Canon::hash( (string) $columns['value'] );
	}

	public static function live_hash( $live_id, array $source ) {
		$read = \AB_MCP_Sync_Db_Kinds::for_pair( 'option' )->canonical( array( 'kind' => 'option', 'ref' => (string) $live_id, 'source' => $source ) );
		return ! empty( $read['complete'] ) ? (string) $read['hash'] : null;
	}

	public static function with_row( array $prepared, $live_id, $current = null ) {
		return array();
	}

	public static function through_row( array $prepared, $name ) {
		return false;
	}

	public static function write_row( array $prepared, $live_id, $pre = null ) {
		$name = (string) $prepared['name'];
		\AB_MCP_Sync_Guard::only( $name, $prepared['value'], static fn() => update_option( $name, $prepared['value'] ) );
		return $name;
	}

	public static function write_part( $live_id, $name, array $prepared, $pre ) {
		return new \WP_Error( 'ab_mcp_sync_write_failed', 'A setting has its row only.' );
	}

	public static function post_write( $live_id ) {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( (string) $live_id, 'options' );
		return array( 'options' );
	}

	public static function guard_of( $live_id, $subtype ) {
		return array( 'posts' => array(), 'taxonomies' => array(), 'terms' => array(), 'options' => array( (string) ( $live_id ?? $subtype ) ) );
	}

	public static function subtype_of( array $object ) {
		return (string) ( $object['identity']['name'] ?? '' );
	}

	public static function title_of( array $prepared ) {
		return (string) $prepared['name'];
	}

	public static function restore_right( $part, $live_id, array $backup, array $now ) {
		return true;
	}

	public static function restore_part( $name, $live_id, array $backup, $hash, $now ) {
		global $wpdb;
		$is = self::current( $live_id );
		if ( ! is_array( $is ) || ! hash_equals( (string) $hash, self::row_hash( $is['row'] ) ) ) {
			return array( 'state' => 'left', 'note' => 'The setting was changed since the step wrote it.' );
		}
		$wpdb->update( $wpdb->options, array( 'option_value' => $backup['row']['value'] ), array( 'option_name' => (string) $live_id, 'option_value' => $is['row']['value'] ) );
		self::post_write( $live_id );
		return array( 'state' => self::current( $live_id )['row'] === $backup['row'] ? 'restored' : 'unclear' );
	}

	public static function before_value( $part, $backup, $now, $live_id ) {
		return 'value: ' . (string) ( $backup['row']['value'] ?? '' );
	}
}

/** A writer of navigations as Pro has one, on a site where the navigation would move the one shown in a block without a menu of its own: its check before the first write refuses it. */
final class SyncRemoveTestNavigationWriter extends \AB_MCP_Sync_Post_Writer {

	const TYPES = array( 'wp_navigation' );

	public static function precheck( array $prepared, $live_id, $now ) {
		return self::locked( 'post:navigation_fallback', 'It would show there.' );
	}
}

/**
 * The entrance of «Put this state live» as Pro has it (L1-2): it lists what a
 * case sets beside the pieces, and its part content takes out what the list of
 * the click holds with the line TRASH, each confirmed once more, in one run of
 * the core. With $settings it also lists the settings of that name the copy
 * changed, has them fetched, and writes them in the same part
 * (SyncRemoveTestOptionWriter).
 */
final class SyncRemoveTestClick {

	/** @var array<string,array> What it lists beside the pieces and the trash, by key. */
	public static $list = array();

	/** @var string[] The settings it takes over, by their names. */
	public static $settings = array();

	/** @var string[] What else of the copy it takes over like them, by key; each once a click, as Pro leaves what its run refused. */
	public static $also = array();

	/** @var string|false With which code it answers a run whose check let nothing go, as Pro does (ab_mcp_sync_run_aborted) where that is more than its own piece; false for none. */
	public static $stops = false;

	/** @var bool Whether it leaves the plugin that makes the copy of this test out of what stays, so that a click can bring everything. */
	public static $whole = false;

	/** @var callable|null What its part content does before the trash, once: function ( array $click ): ?WP_Error, which stops the click. */
	public static $first = null;

	/** @var string[] What the click would take out of the live site and it holds back, by key (KEEPS). */
	public static $keeps = array();

	/** @var array[] The list of the click each step was given. */
	public static $given = array();

	public static function reset(): void {
		self::$list     = array();
		self::$settings = array();
		self::$also     = array();
		self::$stops    = false;
		self::$whole    = false;
		self::$keeps    = array();
		self::$first    = null;
		self::$given    = array();
	}

	/** The entries of a report, by the key of a list of the click. */
	private static function entries( string $id ): array {
		$found = \AB_MCP_Sync_Report::find( $id, (string) AB_MCP_Sync_Anchor::active()['source_id'] );
		$out   = array();
		foreach ( $found['index']['parts'] as $one ) {
			foreach ( \AB_MCP_Sync_Proposal::read_part( $found['gid'], $one, \AB_MCP_Sync_Report::concurrent() ) as $entry ) {
				$out[ $entry['kind'] . '|' . ( $entry['staging']['ref'] ?? '' ) ] = $entry;
			}
		}
		return $out;
	}

	/** The settings of $settings the copy changed, and what $also names, by their key. */
	private static function changed( string $id ): array {
		$keys = array_merge( array_map( static fn( string $name ): string => 'option|' . $name, self::$settings ), self::$also );
		return array() === $keys ? array() : array_filter( array_intersect_key( self::entries( $id ), array_fill_keys( $keys, true ) ), static fn( array $entry ): bool => in_array( $entry['action'], array( 'take_over', 'create' ), true ) );
	}

	public static function names( $report_id ) {
		$set = array_map( static fn( array $entry ): array => array( 'kind' => $entry['kind'], 'ref' => $entry['staging']['ref'] ), array_values( self::changed( (string) $report_id ) ) );
		return array() === $set ? null : array( 'objects' => $set, 'media' => array(), 'code' => array() );
	}

	public static function listed( $in ) {
		if ( ! is_array( $in ) || empty( $in['report']['done'] ) ) {
			return null;
		}
		$set = self::changed( (string) $in['report']['report_id'] );
		return array(
			'list'                     => self::$list + $set,
			'groups'                   => array( 'design' => count( self::$list ), 'settings' => count( $set ) ),
			\AB_MCP_Put_Live::QUIET    => self::$whole ? array_values( preg_grep( '/^mu_plugin\|/', array_map( 'strval', array_keys( $in['unpaired']['put']['names'] ) ) ) ) : array(),
		) + ( array() === self::$keeps ? array() : array( 'keeps' => self::$keeps ) );
	}

	public static function runs( $ids ): array {
		return array();
	}

	public static function accept_back( $run_id ): array {
		return array();
	}

	public static function step( $part, $click, $keep ) {
		if ( 'content' !== $part ) {
			return 'skip';
		}
		self::$given[] = $click['list'];
		$open          = \AB_MCP_Sync_Run::open_run();
		if ( is_array( $open ) && isset( $click['runs'][ (int) $open['run_id'] ] ) ) {
			$said = \AB_MCP_Sync_Push::call( array( 'action' => 'next', 'run_id' => (int) $open['run_id'] ) );
			if ( self::$stops && is_array( $said ) && 'closed_aborted' === $said['state'] ) {
				return new \WP_Error( self::$stops, 'The check refused it.' );
			}
			return is_wp_error( $said ) ? $said : ( in_array( (string) $said['state'], \AB_MCP_Sync_Schema::CLOSED, true ) ? 'wrote' : 'step' );
		}
		if ( ! empty( $click['finish'] ) ) {
			return 'skip';
		}
		if ( null !== self::$first ) {
			$first       = self::$first;
			self::$first = null;
			$said        = $first( $click );
			if ( is_wp_error( $said ) ) {
				return $said;
			}
		}
		$id     = (string) \AB_MCP_Sync_Report::mine();
		$set    = array_intersect_key( self::changed( $id ), $click['list'] );
		foreach ( array_keys( $click['runs'] ) as $run ) {
			$did = array_map( static fn( array $one ): string => $one['kind'] . '|' . $one['staging_ref'], (array) \AB_MCP_Sync_Run::get( (int) $run )['plan']['objects'] );
			$set = array_diff_key( $set, array_fill_keys( array_intersect( self::$also, $did ), true ) );
		}
		$select = array();
		foreach ( self::entries( $id ) as $key => $entry ) {
			$out = \AB_MCP_Put_Live::TRASH === ( $click['list'][ $key ][ \AB_MCP_Put_Live::LINE ] ?? null ) && 'remove' === $entry['action'];
			if ( ( $out || isset( $set[ $key ] ) ) && \AB_MCP_Put_Live::confirmed( $entry ) ) {
				$select[] = (int) $entry['n'];
			}
		}
		$packages = array() === $set ? array() : array( 'packages' => \AB_MCP_Sync_Import::own_for( (string) \AB_MCP_Sync_Report::find( $id, (string) AB_MCP_Sync_Anchor::active()['source_id'] )['index']['report_hash'] ) );
		do {
			if ( array() === $select ) {
				return 'skip';
			}
			$args   = array( 'action' => 'plan', 'report_id' => $id, 'select' => $select ) + $packages;
			$plan   = \AB_MCP_Sync_Push::plan( $args );
			$locked = is_wp_error( $plan ) ? array() : array_column( $plan['locked'], 'n' );
			$select = array_values( array_diff( $select, $locked ) );
		} while ( array() !== $locked );
		if ( is_wp_error( $plan ) ) {
			return 'ab_mcp_sync_push_nothing' === $plan->get_error_code() ? 'skip' : $plan;
		}
		$state = (string) \AB_MCP_Sync_Push::state( $args );
		$now   = time();
		\AB_MCP_Confirm_Token::check( 'wp_site_push', $args, $state, \AB_MCP_Confirm_Token::issue( 'wp_site_push', $args, $state, $now ), $now );
		$run  = \AB_MCP_Sync_Push::call( $args );
		$kept = is_wp_error( $run ) ? $run : $keep( (int) $run['run_id'] );
		return true === $kept ? 'step' : $kept;
	}
}

final class SyncRemoveTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	protected function setUp(): void {
		self::copy_of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		SyncRemoveTestEntrance::$asked = array();
		SyncRemoveTestEntrance::$does  = null;
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		SyncRemoveTestClick::reset();
		SyncRemoveTestOptionWriter::$refuses     = false;
		SyncRemoveTestOptionWriter::$plans       = false;
		SyncRemoveTestOptionWriter::$unpublished = null;
		self::$writers = ( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
	}

	/** @var array The writers of the core, put back after each case. */
	private static $writers = array();

	protected function tearDown(): void {
		if ( class_exists( 'AB_MCP_Sync_Out' ) ) {
			AB_MCP_Sync_Out::admit( null );
			\AB_MCP_Put_Live::admit( null );
			( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, self::$writers );
		}
		remove_filter( 'content_save_pre', array( self::class, 'stored_otherwise' ) );
		AB_MCP_Sync_Pickup::cancel();
		self::copy_of( 'leave_copy' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A helper of PutLiveCopyTest: the copy and its fetching. */
	private static function copy_of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** «Make a staging copy», the copy, and the first fetching, which makes the pairs. Its processes answer the tools as over https, its address. */
	private static function a_copy(): void {
		self::copy_of( 'a_copy' );
		self::assertNotFalse( file_put_contents( self::copy_of( 'mu' ), "if ( 'cli' === PHP_SAPI ) {\n\t\$_SERVER['HTTPS'] = 'on';\n}\n", FILE_APPEND ) );
		self::copy_of( 'fetched' );
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
	}

	/** An object of A: its id. */
	private static function on_a( string $type, string $name, array $over = array() ): int {
		$id = wp_insert_post( wp_slash( self::args( $type, $name, 'Wie am Anfang.', $over ) ), true );
		self::assertIsInt( $id );
		return $id;
	}

	/** Objects put into the trash of the copy, as wp-admin does it. */
	private static function trashed_on_copy( int ...$ids ): void {
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'trash_post', 'post' => $id ), $ids ) );
	}

	/** Objects deleted for good on the copy out of its trash, as «Empty Trash» does it. */
	private static function emptied_on_copy( int ...$ids ): void {
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'delete_post', 'post' => $id ), $ids ) );
	}

	/** An object of A as the comparison and the visitor have it, and its pair, read past every cache; its notes of the trash beside them (not the former address WordPress notes at every way out of the trash). */
	private static function state( int $id ): array {
		wp_cache_flush();
		$post = get_post( $id, ARRAY_A );
		$pair = AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], 'post', (string) $id );
		self::assertFalse( is_wp_error( $pair ) );
		$meta = get_post_meta( $id );
		unset( $post['post_modified'], $post['post_modified_gmt'], $post['filter'], $meta['_edit_lock'], $meta['_wp_old_slug'], $pair['updated'] );
		return array(
			'post'   => $post,
			'meta'   => $meta,
			'terms'  => is_array( $post ) ? wp_get_object_terms( $id, get_object_taxonomies( $post['post_type'] ), array( 'fields' => 'slugs' ) ) : null,
			'sticky' => is_sticky( $id ),
			'pair'   => $pair,
		);
	}

	private static function status_of( int $id ): string {
		wp_cache_flush();
		return (string) get_post_field( 'post_status', $id );
	}

	/** The entry of the report of an object of A. */
	private static function entry_of( array $report, int $id ): array {
		foreach ( $report['all'] as $entry ) {
			if ( 'post' === $entry['kind'] && (string) $id === (string) ( $entry['live']['ref'] ?? '' ) ) {
				return $entry;
			}
		}
		self::fail( "No entry for post $id." );
	}

	/** The arguments of the plan that names these objects of A by their numbers. */
	private static function plan_for( array $report, int ...$ids ): array {
		return array(
			'action'    => 'plan',
			'report_id' => $report['report_id'],
			'select'    => array_map( static fn( int $id ): int => (int) self::entry_of( $report, $id )['n'], $ids ),
		);
	}

	/** A new report of the copy, these objects of A chosen by their numbers, the run to its close: its status. */
	private static function taken_out( int ...$ids ): array {
		$run = self::begun( self::plan_for( self::report( self::staged() ), ...$ids ) );
		self::finish( (int) $run['run_id'], 60 );
		return self::run_status( (int) $run['run_id'] );
	}

	/** A new report of the copy, what changed there of these objects of A put live by a run of the tool to its close: its number. */
	private static function put_live( int ...$ids ): int {
		$report = self::report( self::staged() );
		$refs   = array_map( static fn( int $id ): array => array( 'kind' => 'post', 'ref' => (string) $id ), $ids );
		$run    = (int) self::begun( self::plan_for( $report, ...$ids ) + array( 'packages' => array( self::packed( 'objects', $report['report_hash'], $refs ) ) ) )['run_id'];
		self::assertSame( 'closed_done', self::finish( $run )['state'] );
		return $run;
	}

	/** A new page of the copy put live by a run of the tool to its close: its number. */
	private static function put_new( int $staging ): int {
		$report = self::report( self::staged() );
		$entry  = array_values( array_filter( $report['all'], static fn( array $one ): bool => 'post' === $one['kind'] && (string) $staging === (string) ( $one['staging']['ref'] ?? '' ) ) )[0];
		$run    = (int) self::begun( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array( (int) $entry['n'] ), 'packages' => array( self::packed( 'objects', $report['report_hash'], array( array( 'kind' => 'post', 'ref' => (string) $staging ) ) ) ) ) )['run_id'];
		self::assertSame( 'closed_done', self::finish( $run )['state'] );
		return $run;
	}

	/** What $fn gives while the database answers with an error to each query $which picks. */
	private static function unread( callable $which, callable $fn ) {
		global $wpdb;
		$break = static fn( $query ) => $which( (string) $query ) ? 'SELECT ab_it_unread' : $query;
		$quiet = $wpdb->suppress_errors( true );
		add_filter( 'query', $break );
		try {
			return $fn();
		} finally {
			remove_filter( 'query', $break );
			$wpdb->suppress_errors( $quiet );
		}
	}

	/** Whether a query comes from this function of the plugin. */
	private static function within( string $name ): bool {
		return in_array( $name, array_column( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), 'function' ), true );
	}

	/** How often $fn emptied the page cache of the whole site. */
	private static function purges( callable $fn ): int {
		$purged = 0;
		$spy    = static function ( $all, $scope ) use ( &$purged ) {
			return 'site' === $scope ? array( 'probe' => static function () use ( &$purged ) {
				++$purged;
			} ) : $all;
		};
		add_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10, 2 );
		try {
			$fn();
		} finally {
			remove_filter( 'ab_mcp_pro_page_cache_purgers', $spy, 10 );
		}
		return $purged;
	}

	/** The states of the write steps of a run by the object of A. */
	private static function steps_of( array $status ): array {
		$out = array();
		foreach ( self::writes( $status ) as $step ) {
			$out[ (int) $step['parts']['object']['live_ref'] ] = $step['state'];
		}
		return $out;
	}

	/* -------------------------------------------------------------- cases */

	/**
	 * Prüft, the whole way: a page, and a sticky post with a category and a
	 * field, put into the trash of the copy. The report offers both by their
	 * numbers; the run puts them into the trash of the live site, never away
	 * for good; the next report has nothing to do for them. The way back
	 * brings both back as they were: row, fields, categories, sticky and
	 * pair, and no note of the trash stays.
	 * Sonst: what a person deleted on the copy stays public, or does not
	 * come back as it was.
	 */
	public function testWhatIsInTheTrashOfTheCopyGoesIntoTheTrashOfTheLiveSiteAndComesBack(): void {
		$page = self::on_a( 'page', 'altes-angebot' );
		$term = wp_insert_term( 'Neues', 'category', array( 'slug' => 'neues' ) );
		self::assertIsArray( $term );
		$post = self::on_a( 'post', 'aktion', array( 'post_category' => array( (int) $term['term_id'] ), 'meta_input' => array( 'untertitel' => 'Nur im März' ) ) );
		stick_post( $post );
		self::a_copy();
		$was = array( self::state( $page ), self::state( $post ) );
		self::assertSame( array( 'clone', 'clone' ), array( $was[0]['pair']['base_origin'], $was[1]['pair']['base_origin'] ) );
		self::trashed_on_copy( $page, $post );

		$report = self::report( self::staged() );
		foreach ( array( $page, $post ) as $id ) {
			$entry = self::entry_of( $report, $id );
			self::assertSame( array( 'deleted_on_staging', 'remove' ), array( $entry['result'], $entry['action'] ) );
			self::assertStringContainsString( 'goes into the trash of this site only where select names its entry by its number', $entry['words'] );
		}
		$run    = self::begun( self::plan_for( $report, $page, $post ) );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) wp_json_encode( $status['steps'] ) );
		self::assertEquals( array( $page => 'done', $post => 'done' ), self::steps_of( $status ) );
		self::assertSame( array( 'trash', 'trash', false ), array( self::status_of( $page ), self::status_of( $post ), is_sticky( $post ) ) );
		self::assertStringContainsString( 'It is in the trash of this site, not deleted for good.', self::writes( $status )[0]['result']['message'] );

		$next = self::report( self::staged() );
		foreach ( array( $page, $post ) as $id ) {
			self::assertSame( array( 'deleted_both_trash', 'none' ), array( self::entry_of( $next, $id )['result'], self::entry_of( $next, $id )['action'] ) );
		}

		$back = self::back( (int) $run['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], (string) wp_json_encode( $back['steps'] ) );
		self::assertSame( $was, array( self::state( $page ), self::state( $post ) ) );
		foreach ( array( $page, $post ) as $id ) {
			self::assertSame( array(), self::notes_of( $id ) );
		}
	}

	/**
	 * Prüft, the whole way for a trash that was emptied: a page, and a sticky
	 * post with a category and a field, put into the trash of the copy and
	 * deleted there for good. Both are offered and go as from the trash of
	 * the copy, on the live site into the trash and never away for good; the
	 * next report has nothing to do for them. The way back brings both back
	 * as they were, and the next report offers them again. One changed on the
	 * live site since stays.
	 * Sonst: what a person deleted on the copy stays public because she
	 * emptied its trash, or does not come back as it was.
	 */
	public function testWhatWasDeletedOutOfTheTrashOfTheCopyGoesIntoTheTrashOfTheLiveSiteAndComesBack(): void {
		$page = self::on_a( 'page', 'altes-angebot' );
		$term = wp_insert_term( 'Neues', 'category', array( 'slug' => 'neues' ) );
		self::assertIsArray( $term );
		$post = self::on_a( 'post', 'aktion', array( 'post_category' => array( (int) $term['term_id'] ), 'meta_input' => array( 'untertitel' => 'Nur im März' ) ) );
		stick_post( $post );
		self::a_copy();
		$was = array( self::state( $page ), self::state( $post ) );
		self::trashed_on_copy( $page, $post );
		self::emptied_on_copy( $page, $post );
		self::assertSame( array( false, false ), self::on_copy( $page, $post ), 'The case: the copy has neither any more.' );

		foreach ( array( $page, $post ) as $id ) {
			self::assertSame( array( 'deleted_on_staging', 'remove' ), self::said_of( $id ) );
		}
		$status = self::taken_out( $page, $post );
		self::assertSame( 'closed_done', $status['state'], (string) wp_json_encode( $status['steps'] ) );
		self::assertSame( array( 'trash', 'trash', false ), array( self::status_of( $page ), self::status_of( $post ), is_sticky( $post ) ) );
		foreach ( array( $page, $post ) as $id ) {
			self::assertSame( array( 'deleted_both_trash', 'none' ), self::said_of( $id ) );
		}

		$back = self::back( (int) $status['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], (string) wp_json_encode( $back['steps'] ) );
		self::assertSame( $was, array( self::state( $page ), self::state( $post ) ) );
		self::assertSame( array( 'deleted_on_staging', 'remove' ), self::said_of( $post ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::assertSame( array( 'deleted_against_changed_live', 'keep' ), self::said_of( $page ) );
	}

	/** The line of an object of the copy in the packages of a new fetching, as this site took them over; null for none. */
	private static function line_of( int $id ): ?array {
		self::copy_of( 'fetched' );
		$staging = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Proposal::staging( get_option( AB_MCP_Sync_Pickup::OPTION )['packages'] ) );
		self::assertIsArray( $staging );
		foreach ( $staging['lines'] as $line ) {
			if ( 'post' === $line['kind'] && (string) $id === $line['ref'] ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * Prüft: a page went from the trash of the copy into that of the live
	 * site, and only then is the trash of the copy emptied: there is nothing
	 * to do. The person takes it back on the live site: the line of the copy
	 * is the one from before, with the time the page had in the trash and not
	 * the one of the emptying, so it says no more than the page in the trash
	 * did.
	 * Sonst: the emptying, by WordPress after thirty days too, counts as a
	 * new deletion and takes a page away again that she kept.
	 */
	public function testATrashEmptiedLaterLeavesTheLineOfThePageAsItWas(): void {
		$page = self::on_a( 'page', 'angebot' );
		self::a_copy();
		self::trashed_on_copy( $page );
		self::b( array( array( 'op' => 'raw_post', 'post' => $page, 'set' => array( 'post_modified_gmt' => '2026-10-01 08:00:00' ) ) ) );
		$says = static fn( ?array $line ): array => array( $line['modified'] ?? null, $line['post_status'] ?? null, $line['status'] ?? null, $line['locks'] ?? null, $line['identity']['post_type'] ?? null, $line['identity']['language'] ?? '' );
		$was  = $says( self::line_of( $page ) );
		self::assertSame( array( gmmktime( 8, 0, 0, 10, 1, 2026 ), 'trash', 'z8', array(), 'page', '' ), $was );
		$run = (int) self::taken_out( $page )['run_id'];
		self::emptied_on_copy( $page );
		self::assertSame( array( 'deleted_both_trash', 'none' ), self::said_of( $page ) );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( $was, $says( self::line_of( $page ) ) );
		self::assertSame( array( false ), self::on_copy( $page ) );
	}

	/**
	 * Prüft: pages deleted out of the trash of the copy, its inventory read in
	 * several packages, the first of them only the index: one that comes back
	 * there with its number before its place is read counts as there; one that
	 * comes back after that counts as it was read. The fetching goes through,
	 * and with the next one neither is deleted.
	 * Sonst: the live site refuses the whole fetching, or a page that is there
	 * goes.
	 */
	public function testAPageThatComesBackWhileTheInventoryIsReadStopsNothing(): void {
		$ids = array();
		foreach ( range( 1, 6 ) as $n ) {
			$ids[ $n ] = self::on_a( 'page', 'seite-' . $n );
		}
		self::a_copy();
		self::trashed_on_copy( $ids[1], $ids[5] );
		self::emptied_on_copy( $ids[1], $ids[5] );
		self::clear_b();
		$read   = array();
		$cursor = null;
		$back   = false;
		do {
			$package = self::b( array( array( 'op' => 'export', 'purpose' => 'inventory', 'as' => 'package', 'slow_index' => true, 'objects' => 2, 'cursor' => $cursor ) ) )['package'];
			$cursor  = $package['cursor'];
			$read[]  = $package;
			if ( ! $back && 'post' === ( $cursor['kind'] ?? '' ) && ( $cursor['inner']['after'] ?? 0 ) > $ids[1] ) {
				self::assertLessThan( $ids[5], $cursor['inner']['after'], 'The case: the second package of posts is still to come.' );
				$back = true;
				self::b( array_map( static fn( int $id ): array => array( 'op' => 'insert_post', 'args' => self::args( 'page', 'wieder-' . $id, 'Wieder da.', array( 'import_id' => $id ) ) ), array( $ids[1], $ids[5] ) ) );
			}
			self::import_package( $package, 'inventory', null );
		} while ( null !== $cursor && count( $read ) < 60 );
		self::assertNull( $cursor );
		self::assertTrue( $back );
		self::assertSame( 0, $read[0]['objects'], 'The case: the index only.' );
		self::assertSame( array( true, true ), self::on_copy( $ids[1], $ids[5] ) );
		$report = self::report( array_column( $read, 'package_id' ) );
		self::assertSame( array( 'deleted_on_staging', 'remove' ), array( self::entry_of( $report, $ids[1] )['result'], self::entry_of( $report, $ids[1] )['action'] ) );
		self::assertSame( 'changed_on_staging', self::entry_of( $report, $ids[5] )['result'] );
		self::assertSame( array( $ids[1] ), array_keys( (array) self::noted() ) );
		foreach ( array( $ids[1], $ids[5] ) as $id ) {
			self::assertSame( 'changed_on_staging', self::said_of( $id )[0] );
		}
		self::assertNull( self::noted() );
	}

	/**
	 * Prüft: a page in a language (the data of Polylang, nachgebildet) deleted
	 * out of the trash of the copy before its first fetching is offered, and
	 * without the entrance named as removed there, as one in the trash is.
	 * Sonst: its line names another object, and even the hint of today goes.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testAPageInALanguageDeletedOutOfTheTrashIsTheSamePage( bool $with ): void {
		register_taxonomy( 'language', array( 'page' ), array( 'public' => false ) );
		try {
			$page = self::on_a( 'page', 'ueber-uns' );
			self::assertIsArray( wp_set_object_terms( $page, array( (int) wp_insert_term( 'Deutsch', 'language', array( 'slug' => 'de' ) )['term_id'] ), 'language' ) );
			self::a_fresh_copy();
			self::trashed_on_copy( $page );
			self::b( array( array( 'op' => 'register_taxonomy', 'name' => 'language', 'types' => array( 'page' ) ), array( 'op' => 'delete_post', 'post' => $page ) ) );
			self::assertSame( 'de', self::noted()[ $page ][1] ?? null );
			if ( ! $with ) {
				AB_MCP_Sync_Out::admit( null );
			}
			self::copy_of( 'fetched' );
			$removed = \AB_MCP_Sync_Start::removed_on( AB_MCP_Sync_Anchor::active()['source_id'] );
			self::assertSame( array( "post|$page" ), array_keys( $removed ) );
			self::assertSame( $with ? array( 'deleted_on_staging', 'remove' ) : array( 'only_live', 'keep' ), self::said_of( $page ) );
		} finally {
			unregister_taxonomy( 'language' );
		}
	}

	/** Whether the copy has each of these posts, in its table. */
	private static function on_copy( int ...$ids ): array {
		global $wpdb;
		return array_map( static fn( int $id ): bool => null !== $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM `' . AB_MCP_IT_Sites::prefix( 'b' ) . 'posts` WHERE ID = %d', $id ) ), $ids ); // phpcs:ignore WordPress.DB
	}

	/** The notes of the copy of what was deleted out of its trash, by number; null without the row. */
	private static function noted(): ?array {
		$row = AB_MCP_IT_Sites::option_row( 'b', \AB_MCP_Sync_Gone::OPTION );
		return null === $row ? null : json_decode( (string) $row['option_value'], true )['gone'];
	}

	/**
	 * Prüft, on the database: the very first page deleted out of the trash of
	 * a copy is noted, with its type and the time its row had there, and
	 * without a word of it, in a row WordPress does not load with every
	 * request. Of two requests that write the first note at once, and of two
	 * that change the notes at once, both pages are noted.
	 * Sonst: the row that is not there yet is never made, and no page ever
	 * goes; or one of two pages stays live.
	 */
	public function testTheFirstNoteOfACopyIsKeptAndSoAreThoseOfTwoRequestsAtOnce(): void {
		$ids = array();
		foreach ( range( 1, 6 ) as $n ) {
			$ids[ $n ] = self::on_a( 'page', 'seite-' . $n );
		}
		self::a_copy();
		self::trashed_on_copy( ...$ids );
		self::b( array( array( 'op' => 'raw_post', 'post' => $ids[1], 'set' => array( 'post_modified_gmt' => '2026-10-01 08:00:00' ) ) ) );
		self::assertNull( self::noted() );
		self::emptied_on_copy( $ids[1] );
		self::assertSame( array( $ids[1] => array( 'page', '', gmmktime( 8, 0, 0, 10, 1, 2026 ) ) ), self::noted() );
		$row = AB_MCP_IT_Sites::option_row( 'b', \AB_MCP_Sync_Gone::OPTION );
		self::assertSame( 'no', $row['autoload'] );
		self::assertStringNotContainsStringIgnoringCase( 'seite', $row['option_value'] );

		$at_once = static fn( int $one, int $other ) => self::b( array( array( 'op' => 'delete_post', 'post' => $one, 'meanwhile' => $other ) ) );
		self::b( array( array( 'op' => 'delete_option', 'name' => \AB_MCP_Sync_Gone::OPTION ) ) );
		$at_once( $ids[2], $ids[3] );
		self::assertSame( array( $ids[3], $ids[2] ), array_keys( (array) self::noted() ), 'The first note of both.' );
		$at_once( $ids[4], $ids[5] );
		self::assertSame( array( $ids[3], $ids[2], $ids[5], $ids[4] ), array_keys( (array) self::noted() ) );
		self::assertSame( array( false, false, false, false, false, true ), self::on_copy( ...$ids ) );
	}

	/**
	 * Prüft: a public page an AI assistant deleted for good on the copy on the
	 * word of a person (wp_delete_post with force) is offered, with the time
	 * of that deletion.
	 * Sonst: only what a person deletes in wp-admin goes along.
	 */
	public function testWhatTheToolDeletedForGoodOnTheCopyIsOffered(): void {
		$page = self::on_a( 'page', 'altes-angebot' );
		self::a_copy();
		$now  = time();
		$said = \AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls' => array(
					array( 'call' => 'wp_set_current_user', 'args' => array( (int) AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'] ), 'as' => 'who' ),
					array( 'call' => 'AB_MCP_Tools_Content::delete_post', 'args' => array( array( 'id' => $page, 'force' => true ) ), 'as' => 'said' ),
				),
			)
		)['results']['said'];
		self::assertSame( array( 'deleted' => true, 'permanent' => true, 'id' => $page ), $said );
		self::assertSame( array( 'deleted_on_staging', 'remove' ), self::said_of( $page ) );
		self::assertGreaterThanOrEqual( $now, self::line_of( $page )['modified'] ?? 0 );
	}

	/** The notes WordPress keeps on an object of A for the trash: the status, the time, the address it had. */
	private static function notes_of( int $id ): array {
		wp_cache_flush();
		return array_intersect_key( get_post_meta( $id ), array_flip( array( '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' ) ) );
	}

	/** An object of A taken out of the trash as wp-admin does it, with the status it had. */
	private static function untrashed( int $id ): void {
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		self::assertInstanceOf( \WP_Post::class, wp_untrash_post( $id ) );
		remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
	}

	/**
	 * Prüft: a page the way back took out of the trash and a person gave
	 * another address since keeps that address when she lays it into the
	 * trash in wp-admin and takes it out again.
	 * Sonst: a note of the first stay gives it its old address back.
	 */
	public function testAPageBackFromTheTrashKeepsItsNewAddressThroughALaterStayThere(): void {
		list( $page, $run ) = self::one_out( 'angebot' );
		self::assertSame( array( 'angebot__trashed', array( 'angebot' ) ), array( get_post_field( 'post_name', $page ), get_post_meta( $page, '_wp_desired_post_slug' ) ), 'The case: WordPress notes the address.' );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( array(), self::notes_of( $page ) );
		wp_update_post( array( 'ID' => $page, 'post_name' => 'neues-angebot' ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $page ) );
		self::untrashed( $page );
		self::assertSame( array( 'publish', 'neues-angebot' ), array( self::status_of( $page ), get_post_field( 'post_name', $page ) ) );
	}

	/**
	 * Prüft: a page with a template only the theme from before has comes back
	 * from the trash with it, whenever the theme changes: between two steps of
	 * the run that takes the page out, before that run and back only after its
	 * way back, or between the run and its way back. The step of the way back
	 * is done each time.
	 * Sonst: after the relaunch is undone, the page shows without its
	 * template, or the way back counts as not whole.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'within' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'before' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'after' ) )]
	public function testAPageKeepsItsTemplateThroughTheTrashWhateverThemeIsActive( string $when ): void {
		$themes = array( 'twentytwentyfive', 'twentytwentyone' );
		self::assertSame( $themes[0], get_stylesheet() );
		$page = self::on_a( 'page', 'angebot', array( 'page_template' => 'page-no-title' ) );
		self::a_copy();
		$was = self::state( $page );
		self::assertSame( array( 'page-no-title' ), $was['meta']['_wp_page_template'], 'The case.' );
		self::trashed_on_copy( $page );
		$turn = static function ( int $to ) use ( $themes ): void {
			switch_theme( $themes[ $to ] );
			self::assertSame( 0 === $to, isset( wp_get_theme()->get_page_templates( null, 'page' )['page-no-title'] ), 'The case.' );
		};
		if ( 'before' === $when ) {
			$turn( 1 );
		}
		$run = (int) self::begun( self::plan_for( self::report( self::staged() ), $page ) )['run_id'];
		self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
		if ( 'within' === $when ) {
			$turn( 1 );
		}
		self::assertSame( 'closed_done', self::finish( $run )['state'], (string) wp_json_encode( self::run_status( $run )['steps'] ) );
		self::assertSame( 'trash', self::status_of( $page ) );
		if ( 'before' !== $when ) {
			$turn( 'after' === $when ? 1 : 0 );
		}
		$back = self::back( $run );
		self::assertSame( array( 'done', 'closed_reverted' ), array( self::said_back( $back, $page, $run )[0], $back['state'] ), self::said_back( $back, $page, $run )[1] );
		if ( 'within' !== $when ) {
			$turn( 0 );
		}
		self::assertSame( $was, self::state( $page ) );
	}

	/**
	 * Prüft: a post a plugin gives another title as the way back saves it is
	 * out of the trash, and the way back says that it is not whole: it is
	 * sticky again, and no note of the trash stays.
	 * Sonst: at its next stay in the trash WordPress reads the time of this
	 * one and deletes it for good too early.
	 */
	public function testAPostThatComesBackWithAnotherTitleKeepsNoNoteOfTheTrash(): void {
		$post = self::on_a( 'post', 'aktion' );
		stick_post( $post );
		self::a_copy();
		self::trashed_on_copy( $post );
		$run   = (int) self::taken_out( $post )['run_id'];
		$title = static fn( array $data ): array => array_merge( $data, array( 'post_title' => 'Von einem Plugin' ) );
		add_filter( 'wp_insert_post_data', $title );
		$back = self::back( $run );
		remove_filter( 'wp_insert_post_data', $title );
		self::assertSame( array( 'unclear', 'publish', 'Von einem Plugin' ), array( self::said_back( $back, $post, $run )[0], self::status_of( $post ), get_post_field( 'post_title', $post ) ), 'The case.' );
		self::assertSame( array( array(), true ), array( self::notes_of( $post ), is_sticky( $post ) ) );
	}

	/** What a plan locks, by its own answer: the entries, whether it takes others or none. */
	private static function locked_in( array $args ): array {
		\AB_MCP_IT_Edition::pro_for( 'wp_site_push' );
		$said = \AB_MCP_Sync_Push::plan( $args );
		if ( ! is_wp_error( $said ) ) {
			return $said['locked'];
		}
		self::assertSame( 'ab_mcp_sync_push_nothing', $said->get_error_code(), $said->get_error_message() );
		return $said->get_error_data()['locked'];
	}

	/**
	 * Prüft: only what the read inventory of the copy holds with the status
	 * trash goes, by its number, through the entrance. A page deleted there
	 * for good, one changed on the live site since, one whose pair a person
	 * confirmed, all=true (also with its number beside it) and a run without
	 * the entrance leave the live site as it is. Without the entrance the
	 * entry is word for word as before.
	 * Sonst: a page visitors use disappears though nobody chose that.
	 */
	public function testOnlyWhatTheCopyHasInItsTrashGoesByItsNumberAndThroughTheEntrance(): void {
		$trash = self::on_a( 'page', 'papierkorb' );
		$gone  = self::on_a( 'page', 'endgueltig' );
		$here  = self::on_a( 'page', 'hier-geaendert' );
		$asked = self::on_a( 'page', 'bestaetigt' );
		self::a_copy();
		self::trashed_on_copy( $trash, $here, $asked );
		self::b( array( array( 'op' => 'delete_post', 'post' => $gone ) ) );
		wp_update_post( array( 'ID' => $here, 'post_content' => 'Auf der Live-Site geändert.' ) );
		global $wpdb;
		$wpdb->update( \AB_MCP_Sync_Schema::table( 'pairs' ), array( 'base_origin' => 'proposal' ), array( 'kind' => 'post', 'live_ref' => (string) $asked ) );
		$was = array_map( array( self::class, 'state' ), array( $trash, $gone, $here, $asked ) );

		$report = self::report( self::staged() );
		$says   = static fn( int $id ): array => array( self::entry_of( $report, $id )['result'], self::entry_of( $report, $id )['action'] );
		self::assertSame( array( 'deleted_on_staging', 'remove' ), $says( $trash ) );
		self::assertSame( array( 'deleted_on_staging', 'locked' ), $says( $gone ), 'Not there at all is never enough.' );
		self::assertSame( array( 'deleted_against_changed_live', 'keep' ), $says( $here ) );
		self::assertSame( array( 'deleted_on_staging', 'locked' ), $says( $asked ), 'The base a person confirmed.' );

		$plan = array( 'action' => 'plan', 'report_id' => $report['report_id'], 'all' => true, 'packages' => array( self::packed( 'objects', $report['report_hash'], array( array( 'kind' => 'post', 'ref' => (string) $trash ) ) ) ) );
		self::assertSame( array(), self::locked_in( $plan ), 'all=true chooses it not, and refuses nothing.' );
		$beside = self::locked_in( $plan + array( 'select' => array( (int) self::entry_of( $report, $trash )['n'] ) ) );
		self::assertStringContainsString( 'never with all=true', $beside[0]['reason'] ?? '' );

		// Bound to the pair as it is at the plan, not as the report read it.
		$wpdb->update( \AB_MCP_Sync_Schema::table( 'pairs' ), array( 'base_origin' => 'proposal' ), array( 'kind' => 'post', 'live_ref' => (string) $trash ) );
		$refused = self::gated( 'wp_site_push', self::plan_for( $report, $trash ) );
		self::assertSame( 'ab_mcp_sync_push_changed', is_wp_error( $refused ) ? $refused->get_error_code() : wp_json_encode( $refused ) );
		$wpdb->update( \AB_MCP_Sync_Schema::table( 'pairs' ), array( 'base_origin' => 'clone' ), array( 'kind' => 'post', 'live_ref' => (string) $trash ) );

		// The entrance gone after the plan: the check before the first write.
		$run = self::begun( self::plan_for( $report, $trash ) );
		AB_MCP_Sync_Out::admit( null );
		self::assertSame( 'closed_aborted', self::finish( (int) $run['run_id'] )['state'] );
		$locked = self::locked_in( self::plan_for( $report, $trash ) );
		self::assertStringContainsString( 'Renew the licence or activate AlphaBridge Pro', $locked[0]['reason'] ?? '' );
		$without = self::entry_of( self::report( self::staged() ), $trash );
		self::assertSame( array( 'locked', \AB_MCP_Sync_Decision::WORDS['deleted_on_staging'], array( '*:delete' ) ), array( $without['action'], $without['words'], array_column( $without['locks'], 'key' ) ) );
		self::assertSame( array(), SyncRemoveTestEntrance::$asked );
		self::assertSame( $was, array_map( array( self::class, 'state' ), array( $trash, $gone, $here, $asked ) ) );
	}

	/** What a plan that names these objects of A locks: by the object, its key (none: '') . */
	private static function kept( array $report, int ...$ids ): array {
		$of = array();
		foreach ( $ids as $id ) {
			$of[ (int) self::entry_of( $report, $id )['n'] ] = $id;
		}
		$out = array();
		foreach ( self::locked_in( self::plan_for( $report, ...$ids ) ) as $one ) {
			$out[ $of[ $one['n'] ] ] = $one['key'] ?? '';
		}
		ksort( $out );
		return $out;
	}

	/** An item of a classic menu of A that names a page: its id. */
	private static function menu_item( int $page, string $menu = 'Haupt' ): int {
		$at = wp_get_nav_menu_object( $menu );
		$id = wp_update_nav_menu_item( $at ? (int) $at->term_id : (int) wp_create_nav_menu( $menu ), 0, array( 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
		self::assertIsInt( $id );
		return $id;
	}

	/**
	 * Prüft: a page above, the page under it, which stands in a menu, and one
	 * under that go in one run, the lowest first, each step after the one of
	 * the page under it, and all after what the run writes; the way back
	 * brings the upper one back first, then the others.
	 * Sonst: the item of the menu counts as a page under it (WordPress gives
	 * it the number above its page) and holds both, or an address of a page
	 * that stays changes.
	 */
	public function testPagesUnderAPageGoBeforeItAndComeBackAfterIt(): void {
		$top    = self::on_a( 'page', 'verein' );
		$middle = self::on_a( 'page', 'vorstand', array( 'post_parent' => $top ) );
		$low    = self::on_a( 'page', 'praesidium', array( 'post_parent' => $middle ) );
		$item   = self::menu_item( $middle );
		self::assertSame( $top, (int) get_post_field( 'post_parent', $item ), 'The case: WordPress puts the item under the page above.' );
		self::a_copy();
		$was = array_map( array( self::class, 'state' ), array( $top, $middle, $low ) );
		self::trashed_on_copy( $low, $middle, $top );
		$run    = self::begun( self::plan_for( self::report( self::staged() ), $top, $middle, $low ) );
		$closed = self::finish( (int) $run['run_id'] );
		$status = self::run_status( (int) $run['run_id'] );
		self::assertSame( 'closed_done', $closed['state'], (string) wp_json_encode( $status['steps'] ) );
		self::assertSame( array( $low, $middle, $top ), SyncRemoveTestEntrance::$asked );
		self::assertSame( array( 6, 6, 6 ), array_column( self::writes( $status ), 'phase' ) );
		self::assertSame( 'closed_reverted', self::back( (int) $run['run_id'] )['state'] );
		self::assertSame( $was, array_map( array( self::class, 'state' ), array( $top, $middle, $low ) ) );
	}

	/**
	 * Prüft: a page above stays where one page under it stays, however many
	 * go: eleven of twelve in the trash of the copy; where the only one under
	 * it has a comment, or is not chosen; and so does the page above that.
	 * Sonst: the address of a page that is still public changes.
	 */
	public function testAPageStaysWhereAPageUnderItStays(): void {
		$many  = self::on_a( 'page', 'viele' );
		$under = array();
		foreach ( range( 1, 12 ) as $n ) {
			$under[] = self::on_a( 'page', 'kind-' . $n, array( 'post_parent' => $many ) );
		}
		$last = array_pop( $under );
		$over = self::on_a( 'page', 'darueber' );
		$top  = self::on_a( 'page', 'oben', array( 'post_parent' => $over ) );
		$said = self::on_a( 'page', 'besprochen', array( 'post_parent' => $top ) );
		self::a_copy();
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $said, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		self::trashed_on_copy( $many, $over, $top, $said, ...$under );
		$report = self::report( self::staged() );
		self::assertSame( array( $many => 'under' ), self::kept( $report, $many, ...$under ), 'The twelfth stays.' );
		self::assertSame( array( $over => '', $top => 'under', $said => 'comments' ), self::kept( $report, $over, $top, $said ) );
		self::assertSame( array( $many => 'under' ), self::kept( $report, $many, $under[0] ), 'Not chosen stays as well.' );
		self::assertSame( 'publish', self::status_of( $last ) );
	}

	/**
	 * Prüft: the front page, the page of posts, the one a plugin names as
	 * either for this request (a language plugin its translation), a page
	 * this account may not delete, and every page of a site that keeps no
	 * trash stay, each with its key.
	 * Sonst: the front page is reset, or WordPress deletes for good.
	 */
	public function testWhatTheTrashWouldChangeBesideThePageStaysWithItsKey(): void {
		$front = self::on_a( 'page', 'start' );
		$posts = self::on_a( 'page', 'blog' );
		$page  = self::on_a( 'page', 'seite' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		update_option( 'page_for_posts', $posts );
		self::a_copy();
		self::trashed_on_copy( $front, $posts, $page );
		$report = self::report( self::staged() );
		self::assertSame( array( $front => 'front', $posts => 'posts_page' ), self::kept( $report, $front, $posts, $page ) );
		$names = static fn(): int => $page;
		foreach ( array( 'page_on_front' => 'front', 'page_for_posts' => 'posts_page' ) as $option => $key ) {
			add_filter( "option_$option", $names );
			self::assertSame( array( $page => $key ), self::kept( $report, $page ), "As WordPress reads $option in this request." );
			remove_filter( "option_$option", $names );
		}
		$deny = static fn( $caps, $cap, $user, $args ) => 'delete_post' === $cap && $page === (int) ( $args[0] ?? 0 ) ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 4 );
		self::assertSame( array( $page => 'right' ), self::kept( $report, $page ) );
		remove_filter( 'map_meta_cap', $deny, 10 );
		\AB_MCP_Test_Seam::install( \AB_MCP_Sync_Post_Writer::class, 'naht_sync_post_trash', new \AB_MCP_Sync_Post_Trash_Calls(), array( array( 'method' => 'has_trash', 'kind' => 'return', 'value' => false ) ) );
		try {
			self::assertSame( array( $page => 'trash' ), self::kept( $report, $page ) );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
	}

	/**
	 * Prüft: a page under it that the same run only changes, even away from
	 * there, holds the page above, which goes with the next run; the change
	 * goes live, and the preview says the sentence on the trash only where a
	 * step lays something there.
	 * Sonst: the address of the page the person changed breaks.
	 */
	public function testAPageUnderItThatTheRunOnlyChangesHoldsIt(): void {
		$over  = self::on_a( 'page', 'oben' );
		$under = self::on_a( 'page', 'unten', array( 'post_parent' => $over ) );
		self::a_copy();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $under, 'post_parent' => 0, 'post_content' => 'Auf der Kopie geändert.' ) ) ) );
		self::trashed_on_copy( $over );
		$report = self::report( self::staged() );
		$args   = self::plan_for( $report, $over, $under ) + array( 'packages' => array( self::packed( 'objects', $report['report_hash'], array( array( 'kind' => 'post', 'ref' => (string) $under ) ) ) ) );
		self::assertSame( array( 'under' ), array_column( self::locked_in( $args ), 'key' ) );
		$says = static fn( array $of ): bool => str_contains( \AB_MCP_Sync_Push::shown( \AB_MCP_Sync_Push::plan( $of ) )['effect'], \AB_MCP_Sync_Decision::TO_TRASH );
		self::assertFalse( $says( $args ) );
		self::assertSame( 'closed_done', self::finish( (int) self::begun( $args )['run_id'] )['state'] );
		self::assertSame( array( 'publish', 'Auf der Kopie geändert.' ), array( self::status_of( $over ), get_post_field( 'post_content', $under ) ) );

		$alone = self::plan_for( self::report( self::staged() ), $over );
		self::assertTrue( $says( $alone ) );
		$steps = \AB_MCP_Sync_Push::shown( \AB_MCP_Sync_Push::plan( $alone ) )['steps'];
		self::assertSame( \AB_MCP_Sync_Decision::TO_TRASH, $steps[1]['object']['takes_out'] );
	}

	/** The plan of the way back of a run as the preview shows it: by the object of A, what it does. */
	private static function wills( int $run_id ): array {
		\AB_MCP_IT_Edition::pro_for( 'wp_site_revert' );
		$plan = \AB_MCP_Sync_Revert::plan( array( 'action' => 'plan', 'run_id' => $run_id ) );
		return is_wp_error( $plan ) ? array( $plan->get_error_code() ) : array_column( $plan['shown'], 'will', 'live_ref' );
	}

	/**
	 * Prüft: a page changed on the live site between the plan and the run
	 * stays; the other one of the run goes.
	 * Sonst: a change nobody saw in the preview disappears with the page.
	 */
	public function testAPageChangedSinceThePlanStaysAndTheOtherOneGoes(): void {
		$page  = self::on_a( 'page', 'seite' );
		$other = self::on_a( 'page', 'andere' );
		self::a_copy();
		self::trashed_on_copy( $page, $other );
		$run = self::begun( self::plan_for( self::report( self::staged() ), $page, $other ) );
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Eben noch geändert.' ) );
		self::assertSame( 'closed_findings', self::finish( (int) $run['run_id'] )['state'] );
		self::assertSame( array( array( $other ), 'publish', 'trash' ), array( SyncRemoveTestEntrance::$asked, self::status_of( $page ), self::status_of( $other ) ) );
	}

	/**
	 * Prüft: a comment that comes after the plan holds this page and the two
	 * above it, each step above skipped in turn; the page beside them goes,
	 * and the run comes to its check and closes with findings.
	 * Sonst: the comment goes into the trash with the page, a page above goes
	 * though one under it stayed, or the run stands still.
	 */
	public function testAPageHeldUnderTheLockHoldsThePagesAboveItAndTheRunGoesOn(): void {
		$top    = self::on_a( 'page', 'eins' );
		$middle = self::on_a( 'page', 'zwei', array( 'post_parent' => $top ) );
		$low    = self::on_a( 'page', 'drei', array( 'post_parent' => $middle ) );
		$beside = self::on_a( 'page', 'daneben' );
		self::a_copy();
		self::trashed_on_copy( $low, $middle, $top, $beside );
		$run = (int) self::begun( self::plan_for( self::report( self::staged() ), $top, $middle, $low, $beside ) )['run_id'];
		$was = self::state( $low );
		self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $low, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		for ( $i = 0; $i < 8 && 'open' === ( $answer['state'] ?? 'open' ); $i++ ) {
			$answer = self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
			self::assertIsArray( $answer['step'], 'No call says that no step is left while one is: ' . $answer['next'] );
		}
		self::assertSame( 'closed_findings', $answer['state'] );
		$status = self::run_status( $run );
		self::assertEquals( array( $low => 'failed', $middle => 'skipped', $top => 'skipped', $beside => 'done' ), self::by_plan( $run, $status ) );
		self::assertStringContainsString( 'It has comments', self::writes( $status )[0]['result']['message'] . self::writes( $status )[1]['result']['message'] );
		self::assertSame( array( $beside ), SyncRemoveTestEntrance::$asked );
		self::assertSame( $was['pair'], self::state( $low )['pair'] );
		self::assertSame( array( $beside => 'back' ), self::wills( $run ) );
	}

	/** The states of the write steps of a run by the object of A its plan names. */
	private static function by_plan( int $run_id, array $status ): array {
		$of = array_column( \AB_MCP_Sync_Run::get( $run_id )['plan']['objects'], 'live_ref', 'seq' );
		return array_combine( array_map( static fn( array $step ): string => (string) $of[ $step['seq'] ], self::writes( $status ) ), array_column( self::writes( $status ), 'state' ) );
	}

	/**
	 * Prüft: where the entrance does nothing, the step failed and wrote
	 * nothing: the page, its pair and its sticky mark are as before, and the
	 * way back names no step of the run.
	 * Sonst: the way back of the run would take back what nobody did.
	 */
	public function testAStepWhoseEntranceDoesNothingWroteNothing(): void {
		$post = self::on_a( 'post', 'beitrag' );
		stick_post( $post );
		self::a_copy();
		self::trashed_on_copy( $post );
		$was = self::state( $post );

		SyncRemoveTestEntrance::$does = static fn() => true;
		$status = self::taken_out( $post );
		self::assertSame( array( 'closed_findings', 'failed', $was ), array( $status['state'], self::writes( $status )[0]['state'], self::state( $post ) ) );
		self::assertSame( array( 'ab_mcp_sync_revert_nothing' ), self::wills( (int) $status['run_id'] ) );
		self::assertSame( 'nothing', \AB_MCP_Sync_Revert::reach( \AB_MCP_Sync_Run::get( (int) $status['run_id'] ) )['back'] );
	}

	/**
	 * Prüft: an entrance that does something else than asked leaves a step
	 * that is unclear and a way back that lays nothing.
	 * Sonst: a page nobody laid into the trash counts as laid there.
	 */
	public function testAStepThatDoesNotReadTheTrashBackIsUnclear(): void {
		$page = self::on_a( 'page', 'entwurf' );
		self::a_copy();
		self::trashed_on_copy( $page );
		SyncRemoveTestEntrance::$does = static fn( int $id ) => wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$status = self::taken_out( $page );
		self::assertSame( 'unclear', self::writes( $status )[0]['state'] );
		self::back( (int) $status['run_id'] );
		self::assertSame( 'draft', self::status_of( $page ) );
	}

	/**
	 * Prüft: a request that ends right after the entrance laid the page into
	 * the trash: the step stays begun, and the way back lays nothing back and
	 * makes nothing new.
	 * Sonst: what nobody read back is taken for the step's own.
	 */
	public function testARequestThatEndsAfterTheTrashLeavesThePageThere(): void {
		$page = self::on_a( 'page', 'abbruch' );
		self::a_copy();
		self::trashed_on_copy( $page );
		$run = (int) self::begun( self::plan_for( self::report( self::staged() ), $page ) )['run_id'];
		self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
		SyncRemoveTestEntrance::$does = static function ( int $id ) {
			AB_MCP_Post_Status::trash_post( $id );
			throw new \RuntimeException( 'The request ends here.' );
		};
		try {
			\AB_MCP_Sync_Engine::next( \AB_MCP_Sync_Run::get( $run ) );
			self::fail( 'The request did not end.' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( 'The request ends here.', $e->getMessage() );
		}
		$count = wp_count_posts( 'page' );
		self::assertSame( 'begun', self::writes( self::run_status( $run ) )[0]['state'] );
		$back = self::back( $run );
		self::assertSame( 'closed_findings', $back['state'] );
		self::assertSame( 'trash', self::status_of( $page ) );
		wp_cache_flush();
		self::assertEquals( $count, wp_count_posts( 'page' ) );
	}

	/**
	 * Prüft: a page with notes of an earlier stay in the trash, older than
	 * thirty days, is still there after the daily clean-up of WordPress.
	 * Sonst: WordPress reads the old note first and deletes the page for good.
	 */
	public function testAPageWithOldNotesOfTheTrashIsNotDeletedForGood(): void {
		$page = self::on_a( 'page', 'frueher' );
		add_post_meta( $page, '_wp_trash_meta_status', 'draft' );
		add_post_meta( $page, '_wp_trash_meta_time', time() - 40 * DAY_IN_SECONDS );
		self::a_copy();
		self::trashed_on_copy( $page );
		self::assertSame( 'closed_done', self::taken_out( $page )['state'] );
		wp_scheduled_delete();
		self::assertSame( 'trash', self::status_of( $page ) );
		self::assertSame( array( 'publish' ), get_post_meta( $page, '_wp_trash_meta_status' ) );
	}

	/** What the step of a way back says of an object of A: its state and its sentence. */
	private static function said_back( array $back, int $id, int $run_id ): array {
		$seqs = array();
		foreach ( \AB_MCP_Sync_Run::steps( $run_id ) as $step ) {
			$seqs[ (int) $step['seq'] ] = (int) ( $step['parts']['object']['live_ref'] ?? 0 );
		}
		foreach ( \AB_MCP_Sync_Run::steps( (int) $back['run_id'] ) as $step ) {
			if ( 'revert' === $step['op'] && $id === $seqs[ (int) $step['parts']['forward_seq'] ] ) {
				return array( $step['state'], (string) $step['result']['message'] );
			}
		}
		self::fail( "No step of the way back for $id." );
	}

	/** One page of A in the trash of the copy and, by a run, of the live site: its id and the run. */
	private static function one_out( string $name, array $over = array(), string $type = 'page' ): array {
		$id = self::on_a( $type, $name, $over );
		self::a_copy();
		self::trashed_on_copy( $id );
		return array( $id, (int) self::taken_out( $id )['run_id'] );
	}

	/**
	 * Prüft: a page whose address another one took since stays in the trash
	 * with the reason, and nothing of it changes; once the address is free,
	 * the way back planned again brings it back as it was.
	 * Sonst: it comes back under another address, and the way back counts as
	 * done.
	 */
	public function testAPageWhoseAddressIsTakenStaysInTheTrashUntilItIsFree(): void {
		list( $page, $run ) = self::one_out( 'angebot' );
		$there = self::state( $page );
		$new   = self::on_a( 'page', 'angebot' );
		self::assertSame( 'angebot', get_post_field( 'post_name', $new ) );
		$back = self::back( $run );
		list( $state, $why ) = self::said_back( $back, $page, $run );
		self::assertSame( array( 'closed_findings', 'failed' ), array( $back['state'], $state ) );
		self::assertStringContainsString( 'post:slug_collision', $why );
		self::assertSame( $there, self::state( $page ) );

		wp_delete_post( $new, true );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( array( 'publish', 'angebot' ), array( self::status_of( $page ), get_post_field( 'post_name', $page ) ) );
	}

	/**
	 * Prüft: a page under another never comes back while that one is still in
	 * the trash: where the address of the upper one is taken, both stay, the
	 * lower one with the number of the upper; free, the second way back
	 * brings both.
	 * Sonst: a public page hangs under one nobody can open, under another
	 * address.
	 */
	public function testAPageStaysInTheTrashAsLongAsThePageAboveIt(): void {
		$over  = self::on_a( 'page', 'team' );
		$under = self::on_a( 'page', 'leitung', array( 'post_parent' => $over ) );
		self::a_copy();
		$was = array( self::state( $over ), self::state( $under ) );
		self::trashed_on_copy( $under, $over );
		$run = (int) self::taken_out( $over, $under )['run_id'];
		$new = self::on_a( 'page', 'team' );
		$back = self::back( $run );
		self::assertSame( array( 'trash', 'trash' ), array( self::status_of( $over ), self::status_of( $under ) ) );
		self::assertSame( array( 'failed', "Not written: Its parent page $over is in the trash of this site, so this page stays as it is. Take the parent page out of the trash first, then plan the way back again." ), self::said_back( $back, $under, $run ) );

		wp_delete_post( $new, true );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( $was, array( self::state( $over ), self::state( $under ) ) );
	}

	/**
	 * Prüft: a scheduled post whose day passed, a page a menu would take in
	 * by itself, and one this account may not publish stay in the trash with
	 * the reason, and the way back stays open.
	 * Sonst: a post goes public at once, or a menu gains an entry.
	 */
	public function testWhatWouldComeBackOtherThanItWasStaysInTheTrash(): void {
		$day  = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$post = self::on_a( 'post', 'termin', array( 'post_status' => 'future', 'post_date' => $day, 'post_date_gmt' => $day ) );
		$page = self::on_a( 'page', 'seite' );
		self::a_copy();
		self::trashed_on_copy( $post, $page );
		$run   = (int) self::taken_out( $post, $page )['run_id'];
		$there = array( self::state( $post ), self::state( $page ) );

		update_option( 'nav_menu_options', array( 'auto_add' => array( (int) wp_create_nav_menu( 'Haupt' ) ) ) );
		\AB_MCP_Sync_Run::$clock = static fn(): int => time() + 2 * DAY_IN_SECONDS;
		try {
			$back = self::back( $run );
		} finally {
			\AB_MCP_Sync_Run::$clock = null;
		}
		self::assertStringContainsString( 'the scheduled date passed', self::said_back( $back, $post, $run )[1] );
		self::assertStringContainsString( 'automatic page addition', self::said_back( $back, $page, $run )[1] );

		delete_option( 'nav_menu_options' );
		$deny = static fn( $caps, $cap ) => in_array( $cap, array( 'publish_pages', 'publish_posts' ), true ) ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$back = self::back( $run );
		remove_filter( 'map_meta_cap', $deny, 10 );
		self::assertStringContainsString( 'may not publish', self::said_back( $back, $page, $run )[1] );
		self::assertSame( $there, array( self::state( $post ), self::state( $page ) ) );

		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( array( 'future', 'publish' ), array( self::status_of( $post ), self::status_of( $page ) ) );
	}

	/**
	 * Prüft: what a person changed since stays as it is: a page she took out
	 * of the trash herself, and in the trash one with another title and one
	 * where only the address of one site stands in place of the other's in a
	 * field, which the comparison takes as the same.
	 * Sonst: the way back writes over her work.
	 */
	public function testWhatAPersonChangedInTheTrashStays(): void {
		$own   = self::on_a( 'page', 'selbst' );
		$title = self::on_a( 'page', 'titel' );
		$field = self::on_a( 'page', 'feld', array( 'meta_input' => array( 'ziel' => AB_MCP_IT_Sites::url( 'a' ) . '/kontakt/' ) ) );
		self::a_copy();
		self::trashed_on_copy( $own, $title, $field );
		$run = (int) self::taken_out( $own, $title, $field )['run_id'];
		wp_untrash_post( $own );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Neuer Titel' ), array( 'ID' => $title ) );
		update_post_meta( $field, 'ziel', PutLiveCopyTest::COPY . '/kontakt/' );
		$was  = array_map( static fn( int $id ): array => array_diff_key( self::state( $id ), array( 'pair' => 1 ) ), array( $own, $title, $field ) );
		$back = self::back( $run );
		self::assertSame( 'closed_findings', $back['state'] );
		self::assertSame( $was, array_map( static fn( int $id ): array => array_diff_key( self::state( $id ), array( 'pair' => 1 ) ), array( $own, $title, $field ) ) );
		self::assertSame( array( 'draft', 'trash', 'trash' ), array_map( array( self::class, 'status_of' ), array( $own, $title, $field ) ) );
		$notes = array();
		foreach ( \AB_MCP_Sync_Run::steps( (int) $back['run_id'] ) as $step ) {
			if ( 'revert' === $step['op'] ) {
				$notes[] = array( $step['state'], $step['result']['stays'] ?? null, $step['result']['parts'][0]['note'] ?? '' );
			}
		}
		self::assertContains( array( 'unclear', 'changed', 'The part meta:ziel was changed since the step wrote it, so it is left as it is.' ), $notes );
		self::assertSame( 3, count( array_keys( array_column( $notes, 1 ), 'changed', true ) ) );
	}

	/**
	 * Prüft: a click puts a changed page live, a later run lays it into the
	 * trash. «Undo» of the click leaves it there; the way back of the later
	 * run brings it back as the click left it, and after that the way back of
	 * the click brings back what was before it.
	 * Sonst: «Undo» of the click takes the page out of the trash, or its way
	 * back is used up.
	 */
	public function testTheUndoOfAnEarlierClickLeavesThePageOfALaterRunInTheTrash(): void {
		$page = self::on_a( 'page', 'angebot', array( 'meta_input' => array( 'untertitel' => 'Alt' ) ) );
		self::a_copy();
		$was = self::state( $page );
		self::b(
			array(
				array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Auf der Kopie geändert.' ) ),
				array( 'op' => 'update_meta', 'post' => $page, 'key' => 'untertitel', 'value' => 'Neu' ),
			)
		);
		self::copy_of( 'first_click' );
		$click = self::state( $page );
		self::assertSame( array( 'Auf der Kopie geändert.', array( 'Neu' ), 'push' ), array( $click['post']['post_content'], $click['meta']['untertitel'], $click['pair']['base_origin'] ) );
		self::trashed_on_copy( $page );
		$run = (int) self::taken_out( $page )['run_id'];
		$out = self::state( $page );
		self::assertSame( array( 'trash', $run ), array( $out['post']['post_status'], (int) $out['pair']['last_run'] ) );
		$bases = array_fill_keys( array( 'last_run', 'base_time' ), 1 );
		self::assertSame( array_diff_key( $click['pair'], $bases ), array_diff_key( $out['pair'], $bases ), 'Nothing else of the pair is another.' );

		self::copy_of( 'undone' );
		self::assertSame( $out, self::state( $page ), '«Undo» of the click leaves it in the trash.' );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( $click, self::state( $page ) );
		// The way back of the run of the click, which its person begins and goes on with.
		$of   = array( 'run_id' => (int) $click['pair']['last_run'] );
		$back = \AB_MCP_Sync_Revert::begin_for_person( $of, \AB_MCP_Sync_Revert::plan_for_person( $of )['state'], true );
		self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertIsString( \AB_MCP_Transfer::go_on( (int) $back['run_id'] ) );
		self::assertSame( 'closed_reverted', \AB_MCP_Sync_Run::get( (int) $back['run_id'] )['state'] );
		self::assertSame( $was, self::state( $page ) );
	}

	/**
	 * Prüft: a run or a click puts a page to the top level that stood under
	 * another one, a later run lays that other one into the trash. The way
	 * back of the first leaves the page as it is, with the number of the
	 * upper one, and stays open; once the upper one is back, it brings the
	 * page back under it.
	 * Sonst: a public page hangs under one nobody can open.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	public function testAPageNeverGoesBackUnderAPageInTheTrash( bool $click ): void {
		$over  = self::on_a( 'page', 'team' );
		$under = self::on_a( 'page', 'leitung', array( 'post_parent' => $over ) );
		self::a_copy();
		$was = self::state( $under );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $under, 'post_parent' => 0 ) ) ) );
		if ( $click ) {
			self::copy_of( 'first_click' );
			$first = (int) self::state( $under )['pair']['last_run'];
		} else {
			$first = self::put_live( $under );
		}
		$top = self::state( $under );
		self::assertSame( 0, $top['post']['post_parent'] );
		self::trashed_on_copy( $over );
		$second = (int) self::taken_out( $over )['run_id'];
		self::assertSame( 'trash', self::status_of( $over ) );
		$goes = static function () use ( $first ): array {
			$of   = array( 'run_id' => $first );
			$back = \AB_MCP_Sync_Revert::begin_for_person( $of, \AB_MCP_Sync_Revert::plan_for_person( $of )['state'], true );
			self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
			\AB_MCP_Transfer::go_on( (int) $back['run_id'] );
			return \AB_MCP_Sync_Run::get( (int) $back['run_id'] );
		};
		if ( $click ) {
			self::copy_of( 'undone' );
			$back = \AB_MCP_Sync_Run::reverts_of( $first )[0];
		} else {
			$back = self::back( $first );
		}
		self::assertSame( $top, self::state( $under ) );
		self::assertSame( array( 'failed', "Not written: Its parent page $over is in the trash of this site, so this page stays as it is. Take the parent page out of the trash first, then plan the way back again." ), self::said_back( $back, $under, $first ) );

		self::assertSame( 'closed_reverted', self::back( $second )['state'] );
		self::assertSame( 'closed_reverted', ( $click ? $goes() : self::back( $first ) )['state'] );
		self::assertSame( $was, self::state( $under ) );
	}

	/**
	 * Prüft: the way back of an earlier run asked for by its number leaves a
	 * page a later run laid into the trash whole, its fields and its pair as
	 * well, whether the earlier run changed or made the page, says that a later
	 * run laid it there and goes back first, and stays open; the way back of the later run still brings it back
	 * as it was, and after that the one of the earlier run goes.
	 * Sonst: a field goes back under the later run, which then takes the page
	 * for one a person changed, and the page stays in the trash.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	public function testTheWayBackOfAnEarlierRunLeavesAPageOfALaterRunWhole( bool $made ): void {
		$page = $made ? 0 : self::on_a( 'page', 'angebot', array( 'meta_input' => array( 'untertitel' => 'Alt' ) ) );
		self::a_copy();
		$was = $made ? null : self::state( $page );
		if ( $made ) {
			$there = self::on_b( self::args( 'page', 'angebot', 'Auf der Kopie neu.', array( 'meta_input' => array( 'untertitel' => 'Neu' ) ) ) );
			$first = self::put_new( $there );
			$page  = (int) get_page_by_path( 'angebot' )->ID;
		} else {
			$there = $page;
			self::b(
				array(
					array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Auf der Kopie geändert.' ) ),
					array( 'op' => 'update_meta', 'post' => $page, 'key' => 'untertitel', 'value' => 'Neu' ),
				)
			);
			$first = self::put_live( $page );
		}
		$then = self::state( $page );
		self::assertSame( array( 'Neu' ), $then['meta']['untertitel'] );
		self::trashed_on_copy( $there );
		$second = (int) self::taken_out( $page )['run_id'];
		$out    = self::state( $page );
		self::assertSame( 'trash', $out['post']['post_status'] );

		$back = self::back( $first );
		self::assertSame( array( 'closed_findings', $out ), array( $back['state'], self::state( $page ) ) );
		self::assertSame( array( 'skipped', 'A later run laid it into the trash of this site, so this way back leaves it as it is. Take the later run back first, then this one again.' ), self::said_back( $back, $page, $first ) );

		self::assertSame( 'closed_reverted', self::back( $second )['state'] );
		self::assertSame( $then, self::state( $page ) );
		self::back( $first );
		$made ? self::assertSame( 'trash', self::status_of( $page ) ) : self::assertSame( $was, self::state( $page ) );
	}

	/**
	 * Prüft: two runs change a page, then a person lays it into the trash on
	 * the live site. The way back of the first leaves it there and says where
	 * it is, not that a run laid it there.
	 * Sonst: the sentence sends the person to the way back of a run that does
	 * not bring the page back.
	 */
	public function testAPageAPersonLaidIntoTheTrashIsNotSaidToBeOfARun(): void {
		$page = self::on_a( 'page', 'angebot' );
		self::a_copy();
		$runs = array();
		foreach ( array( 'Zuerst.', 'Danach.' ) as $text ) {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => $text ) ) ) );
			$runs[] = self::put_live( $page );
		}
		wp_trash_post( $page );
		self::assertSame( array( 'skipped', 'The way back stopped for this object. It is in the trash of this site, not deleted for good.' ), self::said_back( self::back( $runs[0] ), $page, $runs[0] ) );
		self::assertSame( 'trash', self::status_of( $page ) );
	}

	/**
	 * Prüft: a page whose content WordPress would shorten for this account as
	 * it saves it stays in the trash, with the field, and comes back whole by
	 * an account that may store it.
	 * Sonst: the page goes public without a part of its content.
	 */
	public function testAPageWordPressWouldShortenStaysInTheTrash(): void {
		$html = '<p>Karte</p><iframe src="https://example.org/karte"></iframe>';
		list( $page, $run ) = self::one_out( 'anfahrt', array( 'post_content' => $html ) );
		$there = self::state( $page );
		$deny  = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		add_filter( 'map_meta_cap', $deny, 10, 2 );
		kses_init();
		try {
			$back = self::back( $run );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
			kses_init();
		}
		list( $state, $why ) = self::said_back( $back, $page, $run );
		self::assertSame( array( 'failed', $there ), array( $state, self::state( $page ) ) );
		self::assertStringContainsString( 'post:sanitizer', $why );
		self::assertStringContainsString( 'Field post_content.', $why );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( array( 'publish', $html ), array( self::status_of( $page ), get_post_field( 'post_content', $page ) ) );
	}

	/**
	 * Prüft: a page in the trash that does not read whole there: the step is
	 * unclear and says that it is in the trash and that it does not read
	 * whole, its pair names the run, and the way back brings it back.
	 * Sonst: the step says WordPress did not lay it there, or the way back of
	 * an earlier run takes the page for its own.
	 */
	public function testAPageThatDoesNotReadWholeInTheTrashSaysThatItIsThere(): void {
		$page = self::on_a( 'page', 'seite' );
		self::a_copy();
		$was = self::state( $page );
		self::trashed_on_copy( $page );
		$plan   = self::plan_for( self::report( self::staged() ), $page );
		$run    = (int) self::begun( $plan )['run_id'];
		$status = self::unread(
			static fn( string $query ): bool => array() !== SyncRemoveTestEntrance::$asked && self::within( 'trashed' ) && self::within( 'live_hash' ),
			static function () use ( $run ): array {
				self::finish( $run );
				return self::run_status( $run );
			}
		);
		$step = self::writes( $status )[0];
		self::assertSame( array( 'trash', 'unclear', $run ), array( self::status_of( $page ), $step['state'], (int) self::state( $page )['pair']['last_run'] ) );
		self::assertSame( 'It is in the trash of this site, not deleted for good. Every part read back as written, but the object as a whole does not hash to its target (a filter of this site changed what the rows hold, or the object cannot be read whole).', $step['result']['message'] );
		self::back( $run );
		self::assertSame( $was, self::state( $page ) );
	}

	/**
	 * Prüft: a page that does not read as the way back asks whether it may
	 * come out stays in the trash with the reason, and the way back stays
	 * open.
	 * Sonst: it goes out unasked, here under another address than it had.
	 */
	public function testAPageThatDoesNotReadStaysInTheTrashAndMayGoBackLater(): void {
		list( $page, $run ) = self::one_out( 'angebot' );
		$there = self::state( $page );
		$new   = self::on_a( 'page', 'angebot' );
		$back  = self::unread( static fn( string $query ): bool => self::within( 'back' ) && self::within( 'current' ) && self::within( 'revert_boundary' ) && ! self::within( 'put_back' ), static fn(): array => self::back( $run ) );
		self::assertSame( array( 'failed', "Not written: A row of the post $page could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause." ), self::said_back( $back, $page, $run ) );
		self::assertSame( $there, self::state( $page ) );
		wp_delete_post( $new, true );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
	}

	/**
	 * Prüft: where it does not read whether a post is sticky, it stays, and
	 * nothing of it is written.
	 * Sonst: it goes, and does not come back sticky.
	 */
	public function testAPostStaysWhereItDoesNotReadWhetherItIsSticky(): void {
		$post = self::on_a( 'post', 'beitrag' );
		stick_post( $post );
		self::a_copy();
		self::trashed_on_copy( $post );
		$was    = self::state( $post );
		$run    = (int) self::begun( self::plan_for( self::report( self::staged() ), $post ) )['run_id'];
		$times  = 0;
		$status = self::unread(
			static function ( string $query ) use ( &$times ): bool {
				return str_contains( $query, "'sticky_posts'" ) && self::within( 'sticky' ) && self::within( 'boundary_out' ) && 1 === ++$times;
			},
			static function () use ( $run ): array {
				self::finish( $run );
				return self::run_status( $run );
			}
		);
		self::assertSame( array( 'failed', $was, array() ), array( self::writes( $status )[0]['state'], self::state( $post ), SyncRemoveTestEntrance::$asked ) );
		self::assertSame( 'Not written: Whether it is a sticky post of this site (the option sticky_posts) could not be read, so it is not laid into the trash.', self::writes( $status )[0]['result']['message'] );
	}

	/**
	 * Prüft: a step skipped for the one it waits for counts as skipped only
	 * once that is saved: where the database does not take it, the call runs
	 * nothing of a later phase, and the next call goes on.
	 * Sonst: the clean-up and the check of the run begin while a step before
	 * them is still planned.
	 */
	public function testAStepCountsAsSkippedOnlyOnceThatIsSaved(): void {
		$over  = self::on_a( 'page', 'eins' );
		$under = self::on_a( 'page', 'zwei', array( 'post_parent' => $over ) );
		self::a_copy();
		self::trashed_on_copy( $under, $over );
		$run  = (int) self::begun( self::plan_for( self::report( self::staged() ), $over, $under ) )['run_id'];
		$next = static fn() => self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
		$next();
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $under, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		$next();
		$said = self::unread( static fn( string $query ): bool => str_contains( $query, 'UPDATE' ) && str_contains( $query, 'skipped' ) && self::within( 'pick' ), $next );
		self::assertNull( $said['step'] ?? null, 'Nothing of a later phase runs.' );
		self::assertEquals( array( $under => 'failed', $over => 'planned' ), self::by_plan( $run, self::run_status( $run ) ) );
		self::assertSame( 'closed_findings', self::finish( $run )['state'] );
		self::assertEquals( array( $under => 'failed', $over => 'skipped' ), self::by_plan( $run, self::run_status( $run ) ) );
	}

	/**
	 * Prüft: every revision of the page is still there after the run and its
	 * way back, on a site that keeps two.
	 * Sonst: the save into the trash makes a new one and WordPress deletes
	 * the oldest for good.
	 */
	public function testNoRevisionIsDeletedOnTheWayIntoTheTrashAndBack(): void {
		$page = self::on_a( 'page', 'seite' );
		foreach ( array( 'Eins.', 'Zwei.', 'Drei.' ) as $text ) {
			wp_update_post( array( 'ID' => $page, 'post_content' => $text ) );
		}
		$old = array_keys( wp_get_post_revisions( $page, array( 'order' => 'ASC' ) ) );
		self::assertGreaterThan( 2, count( $old ) );
		self::a_copy();
		self::trashed_on_copy( $page );
		$two = static fn(): int => 2;
		add_filter( 'wp_revisions_to_keep', $two );
		add_filter( 'wp_save_post_revision_check_for_changes', '__return_false' );
		try {
			$run = (int) self::taken_out( $page )['run_id'];
			self::assertSame( 'trash', self::status_of( $page ) );
			self::assertSame( array(), array_diff( $old, array_keys( wp_get_post_revisions( $page ) ) ) );
			self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		} finally {
			remove_filter( 'wp_revisions_to_keep', $two );
			remove_filter( 'wp_save_post_revision_check_for_changes', '__return_false' );
		}
		self::assertSame( array(), array_diff( $old, array_keys( wp_get_post_revisions( $page ) ) ) );
	}

	/**
	 * Prüft: a note of an earlier stay in the trash that did not go before
	 * goes after, read back; where it cannot go at all, the step is unclear
	 * and sends the person to wp-admin. The way back goes either way.
	 * Sonst: WordPress reads the old time and deletes the page for good, and
	 * the step says it does not.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 1, 'done' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( PHP_INT_MAX, 'unclear' ) )]
	public function testAnOldNoteOfTheTrashThatStaysIsNeverPassedOver( int $times, string $state ): void {
		$page = self::on_a( 'page', 'frueher' );
		self::a_copy();
		self::trashed_on_copy( $page );
		add_post_meta( $page, '_wp_trash_meta_time', time() - 40 * DAY_IN_SECONDS );
		$hold = static function ( $goes, $id, $key ) use ( $page, &$times ) {
			return $page === (int) $id && '_wp_trash_meta_time' === $key && $times-- > 0 ? false : $goes;
		};
		add_filter( 'delete_post_metadata', $hold, 10, 3 );
		try {
			$status = self::taken_out( $page );
		} finally {
			remove_filter( 'delete_post_metadata', $hold, 10 );
		}
		$step = self::writes( $status )[0];
		self::assertSame( array( 'trash', $state ), array( self::status_of( $page ), $step['state'] ) );
		if ( 'done' === $state ) {
			self::assertCount( 1, get_post_meta( $page, '_wp_trash_meta_time' ) );
			wp_scheduled_delete();
			self::assertSame( 'trash', self::status_of( $page ) );
		} else {
			self::assertSame( 'WordPress did not lay it into the trash as asked, and it no longer reads as it was. Check it in wp-admin.', $step['result']['message'] );
		}
		self::back( (int) $status['run_id'] );
		self::assertSame( array( 'publish', array() ), array( self::status_of( $page ), self::notes_of( $page ) ) );
	}

	/**
	 * Prüft: a post with notes of an earlier stay that another plugin keeps
	 * out of the trash stays as it was, and the step says so.
	 */
	public function testAPageWithOldNotesThatAPluginKeepsOutOfTheTrashStays(): void {
		$page = self::on_a( 'page', 'frueher' );
		self::a_copy();
		self::trashed_on_copy( $page );
		add_post_meta( $page, '_wp_trash_meta_status', 'draft' );
		add_post_meta( $page, '_wp_trash_meta_time', time() - 40 * DAY_IN_SECONDS );
		add_filter( 'pre_trash_post', '__return_false' );
		$status = self::taken_out( $page );
		remove_filter( 'pre_trash_post', '__return_false' );
		self::assertSame( array( 'publish', 'failed', array() ), array( self::status_of( $page ), self::writes( $status )[0]['state'], self::notes_of( $page ) ) );
	}

	/**
	 * Prüft: a page in a classic menu and in a navigation of the block editor
	 * goes all the same; a visitor finds it in neither after that, and in
	 * both again after the way back. The page cache of the whole site is
	 * emptied once at the end of the run and once at the end of its way back,
	 * however many pages went.
	 * Sonst: the menu on every page leads to a page that is not there.
	 */
	public function testAPageInAMenuLeavesTheMenuWithItAndTheCacheIsEmptiedOnce(): void {
		$page  = self::on_a( 'page', 'angebot' );
		$other = self::on_a( 'page', 'zweite' );
		$stays = self::on_a( 'page', 'bleibt' );
		self::menu_item( $page );
		self::menu_item( $stays );
		$links = '';
		foreach ( array( $page, $stays ) as $id ) {
			$links .= '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => get_the_title( $id ), 'type' => 'page', 'id' => $id, 'url' => get_permalink( $id ), 'kind' => 'post-type' ) ) . ' /-->';
		}
		$nav  = wp_insert_post( wp_slash( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => 'Navigation', 'post_content' => $links ) ) );
		$sees = static function () use ( $nav ): array {
			wp_cache_flush();
			$who = get_current_user_id();
			wp_set_current_user( 0 );
			$both = array( wp_nav_menu( array( 'menu' => 'Haupt', 'echo' => false, 'fallback_cb' => false ) ), do_blocks( '<!-- wp:navigation {"ref":' . $nav . '} /-->' ) );
			wp_set_current_user( $who );
			return array_map( static fn( string $html ): array => array( str_contains( $html, 'Angebot' ), str_contains( $html, 'Bleibt' ) ), $both );
		};
		self::a_copy();
		$whole = array( array( true, true ), array( true, true ) );
		self::assertSame( $whole, $sees() );
		self::trashed_on_copy( $page, $other );
		$run  = 0;
		$goes = self::purges(
			static function () use ( $page, $other, &$run ) {
				$run = (int) self::taken_out( $page, $other )['run_id'];
			}
		);
		self::assertSame( array( array( array( false, true ), array( false, true ) ), 1 ), array( $sees(), $goes ) );
		$back = self::purges( static fn() => self::back( $run ) );
		self::assertSame( array( $whole, 1 ), array( $sees(), $back ) );
	}

	/**
	 * Prüft: a run aborted after its first page went empties the page cache
	 * of the whole site once at its close; one aborted before anything went,
	 * and one aborted after its own clean-up emptied it, do not.
	 * Sonst: the menu on every cached page leads to a page that is not there.
	 */
	public function testARunAbortedAfterAPageWentEmptiesTheCacheOnce(): void {
		$page  = self::on_a( 'page', 'angebot' );
		$other = self::on_a( 'page', 'zweite' );
		self::a_copy();
		self::trashed_on_copy( $page, $other );
		foreach ( array( 1 => 0, 2 => 1, 4 => 1 ) as $calls => $times ) {
			$run = (int) self::begun( self::plan_for( self::report( self::staged() ), $page, $other ) )['run_id'];
			self::assertSame(
				$times,
				self::purges(
					static function () use ( $run, $calls ) {
						for ( $i = 0; $i < $calls; $i++ ) {
							self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) );
						}
						$closed = self::gated( 'wp_site_push', array( 'action' => 'abort', 'run_id' => $run ) );
						self::assertSame( 'closed_aborted', is_wp_error( $closed ) ? $closed->get_error_message() : $closed['state'] );
					}
				),
				"After $calls calls."
			);
			self::assertSame( 1 === $calls ? 'publish' : 'trash', self::status_of( $page ) );
			if ( $calls > 1 ) {
				self::assertSame( 'closed_reverted', self::back( $run )['state'] );
			}
		}
	}

	/** «Make a staging copy» and the copy, before its first fetching. */
	private static function a_fresh_copy(): void {
		self::copy_of( 'a_copy' );
		self::assertNotFalse( file_put_contents( self::copy_of( 'mu' ), "if ( 'cli' === PHP_SAPI ) {\n\t\$_SERVER['HTTPS'] = 'on';\n}\n", FILE_APPEND ) );
		\AB_MCP_Settings::set( \AB_MCP_Site_Mode::KEY, \AB_MCP_Site_Mode::FULL );
	}

	/** What the report of now says of an object of A: result and action. */
	private static function said_of( int $id ): array {
		$entry = self::entry_of( self::report( self::staged() ), $id );
		return array( $entry['result'], $entry['action'] );
	}

	/**
	 * Prüft: a page put into the trash of the copy before the first fetching
	 * gets its pair by the state the copy began from, and is offered, goes and
	 * comes back. One that lay in the trash when the site was copied and was
	 * taken out of it on the live site since gets none and stays live. Without
	 * the entrance neither has one.
	 * The same where the trash of the copy was emptied before that ($emptied).
	 * Sonst: what a person deleted first of all on the copy never goes; or a
	 * page she brought back disappears again.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true, false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true, true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, true ) )]
	public function testAPageInTheTrashBeforeTheFirstFetchingHasItsPairOnlyWithTheEntrance( bool $with, bool $emptied ): void {
		$page   = self::on_a( 'page', 'zuerst' );
		$before = self::on_a( 'page', 'schon-weg' );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $before ) );
		self::a_fresh_copy();
		self::trashed_on_copy( $page );
		if ( $emptied ) {
			self::emptied_on_copy( $page, $before );
			self::assertSame( array( $page, $before ), array_keys( (array) self::noted() ) );
		}
		self::untrashed( $before );
		self::assertSame( 'publish', self::status_of( $before ) );
		if ( ! $with ) {
			AB_MCP_Sync_Out::admit( null );
		}
		self::copy_of( 'fetched' );
		self::assertSame( array( $with, false ), array( null !== self::state( $page )['pair'], null !== self::state( $before )['pair'] ), 'The state holds nothing that lay in the trash then.' );
		if ( ! $with ) {
			self::assertSame( array( 'only_live', 'keep' ), self::said_of( $page ) );
			return;
		}
		self::assertSame( array( array( 'deleted_on_staging', 'remove' ), array( 'only_live', 'keep' ) ), array( self::said_of( $page ), self::said_of( $before ) ) );
		$was = self::state( $page );
		$run = (int) self::taken_out( $page )['run_id'];
		self::assertSame( array( 'trash', 'publish' ), array( self::status_of( $page ), self::status_of( $before ) ) );
		self::assertSame( 'closed_reverted', self::back( $run )['state'] );
		self::assertSame( $was, self::state( $page ) );
	}

	/**
	 * Prüft: a copy connected with a code, which has no state it began from:
	 * a page in its trash gets no pair, and nothing is offered; the same where
	 * that trash was emptied ($emptied), and no proposal puts such a page
	 * beside a draft of the live site that has no address yet.
	 * Sonst: a page goes though nothing says that it is the same one.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	public function testWithoutAStateAPageInTheTrashHasNoPairAndIsNotOffered( bool $emptied ): void {
		$page = self::on_a( 'page', 'ohne-stand' );
		self::copy_of( 'button' );
		self::copy_of( 'copied', AB_MCP_IT_Sites::url( 'b' ) );
		self::b( array_map( static fn( string $name ): array => array( 'op' => 'delete_option', 'name' => $name ), array( \AB_MCP_Sync_Copy::OPTION_SECRET, \AB_MCP_Sync_Copy::OPTION_MARK ) ) );
		self::pair();
		self::trashed_on_copy( $page );
		if ( $emptied ) {
			self::emptied_on_copy( $page );
			self::assertSame( array( $page ), array_keys( (array) self::noted() ) );
		}
		$draft = self::on_a( 'page', '', array( 'post_status' => 'draft' ) );
		self::assertSame( '', get_post_field( 'post_name', $draft ), 'The case.' );
		self::copy_of( 'fetched', new SyncPickupTestFetcher( array(), true ) );
		self::assertNull( self::state( $page )['pair'] );
		self::assertSame( array( 'only_live', 'keep' ), self::said_of( $page ) );
		$proposal = self::gated( 'wp_site_pairs', array( 'action' => 'propose', 'packages' => self::staged() ) );
		self::assertTrue( $proposal['done'] ?? null, (string) wp_json_encode( $proposal ) );
		self::assertNull( $proposal['next_after'] );
		$beside = array_values( array_filter( $proposal['entries'], static fn( array $one ): bool => 'post' === $one['kind'] && in_array( (string) $draft, array_map( 'strval', array_merge( array( $one['live']['ref'] ?? '' ), array_column( $one['candidates']['live'] ?? array(), 'ref' ) ) ), true ) ) );
		self::assertSame( array( 'live_only' ), array_column( $beside, 'category' ) );
	}

	/* ----------------------------------------- «Put this state live» (L1-2) */

	/** The click as with Pro: its entrance beside that of the trash; the wp_site_push of Pro its part content calls. */
	private static function with_the_click(): void {
		self::assertTrue( \AB_MCP_Put_Live::admit( SyncRemoveTestClick::class ) );
		\AB_MCP_IT_Edition::pro_for( 'wp_site_push' );
	}

	/** What the report says of the change of the copy, for the page (put of AB_MCP_Transfer). */
	private static function put_now(): array {
		return AB_MCP_Transfer::entrance( (string) AB_MCP_Sync_Anchor::active()['source_id'] )['unpaired']['put'];
	}

	/** Of put trash, the word for each of these objects of A. */
	private static function trash_of( array $ids ): array {
		$trash = self::put_now()['trash'] ?? null;
		self::assertIsArray( $trash );
		return array_map( static fn( int $id ) => $trash[ 'post|' . $id ] ?? null, $ids );
	}

	/** The keys the plan of the core gives for the same objects, those that go left out. */
	private static function planned_keys( int ...$ids ): array {
		return self::kept( self::report( self::staged() ), ...$ids );
	}

	/**
	 * Prüft: one place says of each page and post removed on the copy whether
	 * a click lays it into the trash of the live site ('') or why it stays,
	 * the first reason that holds, and the plan of the core holds the same
	 * ones for the same reason: comments, the front page, the page of posts,
	 * a page under it that stays, though it is on the copy's list itself;
	 * changed on the live site; and rest for one deleted there for good or
	 * with a base a person confirmed. Those that go stand in no list of what
	 * stays yet; without the entrance of the click nothing of it is said but
	 * that one that would go goes with AlphaBridge Pro.
	 * Sonst: the question, the list and the click each say another thing.
	 */
	public function testOnePlaceSaysOfEachPageWhetherItGoesOrWhyItStays(): void {
		$ids = array();
		foreach ( array( 'geht', 'besprochen', 'start', 'blog', 'geaendert', 'endgueltig', 'bestaetigt', 'oben', 'verein' ) as $name ) {
			$ids[ $name ] = self::on_a( 'page', $name );
		}
		$ids['aktion'] = self::on_a( 'post', 'aktion' );
		$ids['unten']  = self::on_a( 'page', 'unten', array( 'post_parent' => $ids['oben'] ) );
		$ids['team']   = self::on_a( 'page', 'team', array( 'post_parent' => $ids['verein'] ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['start'] );
		update_option( 'page_for_posts', $ids['blog'] );
		self::a_copy();
		foreach ( array( $ids['besprochen'], $ids['unten'] ) as $id ) {
			self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $id, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		}
		// Only the live site has it, under one that would go.
		$here = self::on_a( 'page', 'nur-hier', array( 'post_parent' => $ids['start'] ) );
		self::trashed_on_copy( ...array_values( array_diff_key( $ids, array( 'endgueltig' => 0 ) ) ) );
		self::b( array( array( 'op' => 'delete_post', 'post' => $ids['endgueltig'] ) ) );
		wp_update_post( array( 'ID' => $ids['geaendert'], 'post_content' => 'Auf der Live-Site geändert.' ) );
		global $wpdb;
		$wpdb->update( \AB_MCP_Sync_Schema::table( 'pairs' ), array( 'base_origin' => 'proposal' ), array( 'kind' => 'post', 'live_ref' => (string) $ids['bestaetigt'] ) );
		self::copy_of( 'fetched' );
		self::assertArrayNotHasKey( 'trash', self::put_now(), 'Without the entrance of the click.' );
		self::assertSame( array( 'pro', 'removed' ), array( self::put_now()['names'][ 'post|' . $ids['geht'] ]['why'], self::put_now()['names'][ 'post|' . $ids['besprochen'] ]['why'] ) );

		self::with_the_click();
		$says = array(
			'geht'       => '',
			'besprochen' => 'comments',
			'start'      => 'front',
			'blog'       => 'posts_page',
			'geaendert'  => 'changed',
			'endgueltig' => 'rest',
			'bestaetigt' => 'rest',
			'oben'       => 'under',
			'verein'     => '',
			'aktion'     => '',
			'unten'      => 'comments',
			'team'       => '',
		);
		self::copy_of( 'fetched' );
		self::assertSame( $says, self::trash_of( $ids ) );
		$goes = array_intersect_key( $ids, array_filter( $says, static fn( string $why ): bool => '' === $why ) );
		$held = array_intersect_key( $ids, array_flip( array( 'besprochen', 'start', 'blog', 'oben', 'unten' ) ) );
		$want = array();
		foreach ( $held as $name => $id ) {
			$want[ $id ] = $says[ $name ];
		}
		ksort( $want );
		self::assertSame( $want, self::planned_keys( ...array_values( $goes + $held ) ) );
		self::assertSame( 'publish', self::status_of( $here ) );

		// The front page is another one now: the page under it holds it.
		update_option( 'page_on_front', 0 );
		self::assertSame( 'under', self::trash_of( $ids )['start'], 'The next reason.' );
		wp_trash_post( $ids['geht'] );
		self::assertNull( self::trash_of( $ids )['geht'], 'In the trash here already: nothing to say of it.' );
		\AB_MCP_Test_Seam::install( \AB_MCP_Sync_Post_Writer::class, 'naht_sync_post_trash', new \AB_MCP_Sync_Post_Trash_Calls(), array( array( 'method' => 'has_trash', 'kind' => 'return', 'value' => false ) ) );
		try {
			self::assertSame( 'trash', self::trash_of( $ids )['aktion'] );
		} finally {
			\AB_MCP_Test_Seam::restore_all();
		}
	}

	/** The time of the last save of an object of A or of the copy set (UTC). */
	private static function saved_at( string $site, int $id, int $at ): void {
		global $wpdb;
		$row = array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $at ), 'post_modified' => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $at ) ) );
		$wpdb->update( AB_MCP_IT_Sites::prefix( $site ) . 'posts', $row, array( 'ID' => $id ) );
		wp_cache_flush();
	}

	/**
	 * Prüft: a page saved on the live site after the copy laid it into its
	 * trash stays, though nothing in it is another; one saved there before
	 * goes, also in the same second. Changed there counts before saved.
	 * Without one of the two times it stays, for no reason the page would
	 * name.
	 * Sonst: whoever took it back with «Undo» loses it again with the next
	 * click.
	 */
	public function testAPageSavedOnTheLiveSiteAfterTheCopyDeletedItStays(): void {
		$ids = array();
		foreach ( array( 'danach', 'davor', 'gleich', 'geaendert', 'ohne-zeit' ) as $name ) {
			$ids[ $name ] = self::on_a( 'page', $name );
		}
		self::a_copy();
		self::with_the_click();
		self::trashed_on_copy( ...array_values( $ids ) );
		$at = time() - 100;
		foreach ( $ids as $id ) {
			self::saved_at( 'b', $id, $at );
		}
		wp_update_post( array( 'ID' => $ids['geaendert'], 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::saved_at( 'a', $ids['danach'], $at + 1 );
		self::saved_at( 'a', $ids['davor'], $at - 1 );
		self::saved_at( 'a', $ids['gleich'], $at );
		self::saved_at( 'a', $ids['geaendert'], $at + 1 );
		self::copy_of( 'fetched' );
		$says = array( 'danach' => 'saved', 'davor' => '', 'gleich' => '', 'geaendert' => 'changed', 'ohne-zeit' => '' );
		self::assertSame( $says, self::trash_of( $ids ) );
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '0000-00-00 00:00:00' ), array( 'ID' => $ids['ohne-zeit'] ) );
		self::assertSame( 'rest', self::trash_of( $ids )['ohne-zeit'], 'The live site has no time.' );
		self::saved_at( 'a', $ids['ohne-zeit'], $at - 1 );
		$wpdb->update( AB_MCP_IT_Sites::prefix( 'b' ) . 'posts', array( 'post_modified_gmt' => '0000-00-00 00:00:00' ), array( 'ID' => $ids['ohne-zeit'] ) );
		self::copy_of( 'fetched' );
		self::assertSame( 'rest', self::trash_of( $ids )['ohne-zeit'], 'The copy has none.' );
	}

	/** What $run gave, and how many reports the fetchings in it made. */
	private static function reports_in( callable $run ): array {
		$ids  = array();
		$note = static function ( $old, $new ) use ( &$ids ): void {
			$ids[ (string) ( $new['report_id'] ?? '' ) ] = true;
		};
		add_action( 'update_option_' . AB_MCP_Sync_Pickup::OPTION, $note, 10, 2 );
		try {
			$out = $run();
		} finally {
			remove_action( 'update_option_' . AB_MCP_Sync_Pickup::OPTION, $note, 10 );
		}
		return array( $out, count( array_diff_key( $ids, array( '' => true ) ) ) );
	}

	/** «Make a staging copy» of these objects of A, all saved long before; then $gone laid into the trash of the copy, and fetched twice without the entrances: none has a pair. */
	private static function deleted_before_the_entrance( array $ids, array $gone ): void {
		AB_MCP_Sync_Out::admit( null );
		foreach ( $ids as $id ) {
			self::saved_at( 'a', $id, time() - 1000 );
		}
		self::a_fresh_copy();
		self::trashed_on_copy( ...array_values( $gone ) );
		foreach ( array( 'the first', 'the second' ) as $when ) {
			self::copy_of( 'fetched' );
			foreach ( $gone as $name => $id ) {
				self::assertNull( self::state( $id )['pair'], $name . ', ' . $when );
			}
		}
	}

	/** Both entrances from now on, as with Pro bought and turned on. */
	private static function with_pro_now(): void {
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		self::with_the_click();
	}

	/**
	 * Prüft, the whole way of a person who gets Pro after the first fetching:
	 * a page and a post she deleted on the copy before it are named by the
	 * next click, go into the trash of the live site with «Yes» and come back
	 * with «Undo». Only that one fetching makes its report twice; the next one
	 * makes one again.
	 * What is not proven the same stays live and has no pair: taken out of the
	 * trash of the live site unchanged since, changed there, brought back on
	 * the copy under another address, or deleted there past its trash.
	 * Sonst: what she deleted first of all never goes, though she has Pro; or
	 * a page goes a person took back.
	 */
	public function testWhatWasDeletedBeforeTheFirstFetchingGoesOnceTheEntranceIsThere(): void {
		$ids = array( 'aktion' => self::on_a( 'post', 'aktion', array( 'post_title' => 'Aktion' ) ) );
		foreach ( array( 'angebot', 'zurueck', 'geaendert', 'wieder', 'vorbei' ) as $name ) {
			$ids[ $name ] = self::on_a( 'page', $name, array( 'post_title' => ucfirst( $name ) ) );
		}
		self::deleted_before_the_entrance( $ids, $ids );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $ids['zurueck'] ) );
		self::untrashed( $ids['zurueck'] );
		self::assertSame( 'publish', self::status_of( $ids['zurueck'] ) );
		wp_update_post( array( 'ID' => $ids['geaendert'], 'post_content' => 'Auf der Live-Site geändert.' ) );
		// WordPress gives it its address back as it leaves the trash; another one after that, so that nothing pairs it by its name.
		foreach ( array( array( 'post_status' => 'draft' ), array( 'post_name' => 'wieder-da', 'post_title' => 'Wieder da' ) ) as $args ) {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $ids['wieder'] ) + $args ) ) );
		}
		global $wpdb;
		$wpdb->delete( AB_MCP_IT_Sites::prefix( 'b' ) . 'posts', array( 'ID' => $ids['vorbei'] ) );

		$goes = array_intersect_key( $ids, array( 'aktion' => 0, 'angebot' => 0 ) );
		self::with_pro_now();
		list( $click, $reports ) = self::reports_in( static fn(): array => self::copy_of( 'asked' ) );
		self::assertSame( array( 'confirm', 2 ), array( $click['phase'] ?? null, $reports ) );
		$pairs = array_map( static fn( int $id ): bool => null !== self::state( $id )['pair'], $ids );
		self::assertSame( array( 'aktion', 'angebot' ), array_keys( array_filter( $pairs ) ), 'Only these two.' );
		$keys = preg_filter( '/^/', 'post|', array_map( 'strval', array_values( $goes ) ) );
		sort( $keys );
		self::assertSame( $keys, self::trash_keys() );
		list( $text, $names ) = self::question();
		self::assertStringContainsString( '2 things you deleted on the copy will also be deleted on the live site. Pages, posts and other entries go to the trash there.', $text );
		self::assertArrayHasKey( 'page “Angebot”', $names );
		self::assertArrayHasKey( 'post “Aktion”', $names );

		$was = array_map( array( self::class, 'state' ), $goes );
		self::copy_of( 'yes' );
		self::assertSame( array( 'trash', 'publish', 'publish', 'publish', 'publish' ), array_values( array_map( array( self::class, 'status_of' ), array_diff_key( $ids, array( 'aktion' => 0 ) ) ) ) );
		self::assertSame( 'trash', self::status_of( $ids['aktion'] ) );
		self::copy_of( 'undone' );
		self::assertSame( $was, array_map( array( self::class, 'state' ), $goes ) );

		self::assertSame( 1, self::reports_in( static fn() => self::copy_of( 'fetched' ) )[1], 'It is done once.' );
		self::assertNull( self::state( $ids['zurueck'] )['pair'] );
	}

	/**
	 * Prüft, the same made up for in parts, one page each: a fetching left
	 * after the first part has its page paired and is not through; the next
	 * fetching pairs the others, and the one after that asks the state no more.
	 * Sonst: a fetching that was cut off keeps the other pages live for good.
	 */
	public function testAFetchingLeftBetweenThePartsPairsTheOtherPagesWithTheNextOne(): void {
		$ids = array();
		foreach ( array( 'eins', 'zwei', 'drei' ) as $name ) {
			$ids[ $name ] = self::on_a( 'page', $name );
		}
		self::deleted_before_the_entrance( $ids, $ids );
		self::with_pro_now();
		$source  = (string) AB_MCP_Sync_Anchor::active()['source_id'];
		$paired  = static fn(): int => count( array_filter( $ids, static fn( int $id ): bool => null !== self::state( $id )['pair'] ) );
		$fetcher = new PutLiveCopyFetcher();
		$step    = AB_MCP_Sync_Pickup::$pairs_step;
		AB_MCP_Sync_Pickup::$pairs_step = 1;
		try {
			( new \ReflectionMethod( SyncPickupPairsTest::class, 'step_by_step' ) )->invoke( null );
			( new \ReflectionMethod( SyncPickupPairsTest::class, 'until_stage' ) )->invoke( null, $fetcher, 'pairs' );
			self::assertIsString( AB_MCP_Sync_Pickup::go_on( $fetcher ) );
			self::assertSame( array( 1, 3 ), array( $paired(), count( \AB_MCP_Sync_Start::late( $source, 'post' ) ) ), 'Left after the first part.' );
			AB_MCP_Sync_Pickup::$clock = null;
			self::copy_of( 'fetched' );
		} finally {
			AB_MCP_Sync_Pickup::$pairs_step = $step;
			AB_MCP_Sync_Pickup::$clock      = null;
		}
		self::assertSame( array( 3, 0 ), array( $paired(), count( \AB_MCP_Sync_Start::late( $source, 'post' ) ) ) );
		self::assertSame( 1, self::reports_in( static fn() => self::copy_of( 'fetched' ) )[1] );
		self::assertSame( array( '', '', '' ), self::trash_of( array_values( $ids ) ) );
	}

	/**
	 * Prüft: where both entrances were there at the first fetching, that one
	 * paired what lay in the trash of the copy, and no later one goes back to
	 * the state: the second fetching makes its report once.
	 * Sonst: whoever has Pro all along waits twice as long the second time.
	 */
	public function testWhatTheFirstFetchingPairedIsNotMadeUpForLater(): void {
		$page = self::on_a( 'page', 'weg' );
		self::with_pro_now();
		self::a_fresh_copy();
		self::trashed_on_copy( $page );
		self::copy_of( 'fetched' );
		self::assertNotNull( self::state( $page )['pair'] );
		self::assertSame( 1, self::reports_in( static fn() => self::copy_of( 'fetched' ) )[1] );
		self::assertSame( array( '' ), self::trash_of( array( $page ) ) );
	}

	/**
	 * Prüft: without AlphaBridge Pro «With Pro, …» counts of the pages and
	 * posts deleted on the copy exactly those the click names once Pro is
	 * there, whether they were deleted before the first fetching or after it:
	 * none with a comment, changed or saved on the live site since, as the home
	 * page, or above a page that stays. With an older Pro, whose click lays
	 * nothing into the trash, nothing is said of it.
	 * Sonst: she buys Pro for a number the click does not keep.
	 */
	public function testWithoutTheEntranceTheNumberWithProIsThatOfTheClick(): void {
		$ids = array();
		foreach ( array( 'vorher', 'vorher-zurueck', 'nachher', 'besprochen', 'team', 'gespeichert', 'start', 'oben' ) as $name ) {
			$ids[ $name ] = self::on_a( 'page', $name );
		}
		$ids['aktion'] = self::on_a( 'post', 'aktion' );
		$bleibt        = self::on_a( 'page', 'bleibt', array( 'post_parent' => $ids['oben'] ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['start'] );
		$first = array_intersect_key( $ids, array( 'vorher' => 0, 'vorher-zurueck' => 0 ) );
		self::deleted_before_the_entrance( $ids + array( 'bleibt' => $bleibt ), $first );
		self::trashed_on_copy( ...array_values( array_diff_key( $ids, $first ) ) );
		self::assertInstanceOf( \WP_Post::class, wp_trash_post( $ids['vorher-zurueck'] ) );
		self::untrashed( $ids['vorher-zurueck'] );
		self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $ids['besprochen'], 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		wp_update_post( array( 'ID' => $ids['team'], 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::saved_at( 'a', $ids['gespeichert'], time() + 60 );
		// A new page, so that there is a question without Pro as well.
		self::b( array( array( 'op' => 'insert_post', 'args' => self::args( 'page', 'neu', 'Neu.' ) ) ) );

		$without = self::copy_of( 'asked' );
		self::assertSame( 'confirm', $without['phase'] ?? null );
		list( $text ) = self::question();
		$pros = static function (): array {
			$of  = array_filter( self::put_now()['names'], static fn( array $one ): bool => 'post' === $one['kind'] && 'pro' === $one['why'] );
			$ids = array_map( 'intval', array_values( array_column( $of, 'live' ) ) );
			sort( $ids );
			return $ids;
		};
		$said = $pros();
		self::with_the_click();
		self::assertSame( array(), $pros(), 'An older Pro: its click, without the trash.' );
		\AB_MCP_Put_Live::admit( null );
		self::assertIsString( \AB_MCP_Put_Live::step( 'cancel', (string) $without['print'], true, new PutLiveCopyFetcher() ) );

		self::with_pro_now();
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] ?? null );
		$goes = array_map( static fn( string $key ): int => (int) explode( '|', $key )[1], self::trash_keys() );
		sort( $goes );
		$want = array( $ids['vorher'], $ids['nachher'], $ids['aktion'] );
		sort( $want );
		self::assertSame( $want, $goes, 'What the click takes.' );
		self::assertSame( $goes, $said, 'What was counted without Pro.' );
		self::assertStringContainsString( 'With Pro, 5 of them go live with this button.', $text, 'With the two settings WordPress set back on the copy as its home page went.' );
	}

	/**
	 * Prüft: a copy with more objects than one package of its inventory
	 * holds, so that the report calls a page without a pair not compared. A
	 * page deleted there before the first fetching stands in the list without
	 * Pro, with the way to it, and with Pro the click takes it.
	 * Sonst: red at 9ff0b119, the list says nothing of it, and the person
	 * takes both sites for the same.
	 */
	public function testOnALargeSiteWhatWasDeletedBeforeTheFirstFetchingIsNamedWithoutProAndGoesWithIt(): void {
		global $wpdb;
		require_once AB_MCP_DIR . 'includes/sync/class-sync-order.php';
		$rows = array();
		for ( $i = 0; $i < \AB_MCP_Sync_Order::OBJECTS; $i++ ) {
			$rows[] = "( 'seite-$i', 'Seite $i', 'Wie am Anfang.', 'page', 'publish', '', '', '', '', '2026-01-01 10:00:00', '2026-01-01 10:00:00', '2026-01-01 10:00:00', '2026-01-01 10:00:00' )";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL -- numbers alone.
		self::assertSame( \AB_MCP_Sync_Order::OBJECTS, $wpdb->query( "INSERT INTO {$wpdb->posts} ( post_name, post_title, post_content, post_type, post_status, post_excerpt, to_ping, pinged, post_content_filtered, post_date, post_date_gmt, post_modified, post_modified_gmt ) VALUES " . implode( ', ', $rows ) ) );
		$gone = self::on_a( 'page', 'altes-angebot', array( 'post_title' => 'Altes Angebot' ) );
		self::deleted_before_the_entrance( array( 'altes-angebot' => $gone ), array( 'altes-angebot' => $gone ) );
		$found = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Report::find( (string) get_option( \AB_MCP_Sync_Pickup::OPTION )['report_id'], (string) AB_MCP_Sync_Anchor::active()['source_id'] ) );
		self::assertGreaterThan( 1, $found['index']['staging']['packages'] ?? 0 );
		$names = array_filter( self::put_now()['names'], static fn( array $one ): bool => 'post' === $one['kind'] );
		self::assertSame( array( array( (string) $gone, 'pro' ) ), array_map( static fn( array $one ): array => array( (string) $one['live'], $one['why'] ), array_values( $names ) ) );
		self::assertStringContainsString( '<a href="' . esc_url( get_edit_post_link( $gone, 'raw' ) ) . '">page “Altes Angebot”</a>', \AB_MCP_Transfer_View::stays_html( $names, array() ) );
		self::with_pro_now();
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] ?? null );
		self::assertSame( array( 'post|' . $gone ), self::trash_keys() );
	}

	/** The question of the card: its text, and by each name in a list of it the address the name leads to. */
	private static function question(): array {
		$html = \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		$doc  = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$out = array();
		foreach ( ( new \DOMXPath( $doc ) )->query( '//div[contains(@class, "ab-ready__ask")]//ul//a[not(contains(@class, "ab-btn"))]' ) as $a ) {
			$out[ trim( $a->textContent ) ] = $a->getAttribute( 'href' );
		}
		return array( self::text_of( $html ), $out );
	}

	private static function text_of( string $html ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/** The keys of what the list of the click lays into the trash. */
	private static function trash_keys(): array {
		$list = self::copy_of( 'click' )['pro']['list'] ?? array();
		$keys = array_keys( array_filter( $list, static fn( array $one ): bool => \AB_MCP_Put_Live::TRASH === ( $one[ \AB_MCP_Put_Live::LINE ] ?? null ) ) );
		sort( $keys );
		return $keys;
	}

	/**
	 * Prüft, the whole way of a person: a page and a post deleted on the copy;
	 * the question names both by their titles, each the way to it, «Yes» lays
	 * both into the trash of the live site, and «Undo» brings both back. Then
	 * the next click: both were saved here since, so they are not on its list
	 * and stay public, and another page deleted on the copy goes.
	 * Sonst: a page disappears nobody read the name of, or the next click
	 * takes away again what the person took back.
	 */
	public function testAPageAndAPostDeletedOnTheCopyGoWithTheClickComeBackWithUndoAndStayThen(): void {
		$page = self::on_a( 'page', 'altes-angebot', array( 'post_title' => 'Altes Angebot' ) );
		$post = self::on_a( 'post', 'aktion', array( 'post_title' => 'Aktion im März' ) );
		$more = self::on_a( 'page', 'team', array( 'post_title' => 'Team' ) );
		self::a_copy();
		$was = array( self::state( $page ), self::state( $post ) );
		self::with_the_click();
		self::trashed_on_copy( $page, $post );
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] );
		list( $text, $names ) = self::question();
		self::assertStringContainsString( '2 things you deleted on the copy will also be deleted on the live site. Pages, posts and other entries go to the trash there.', $text );
		self::assertStringContainsString( 'Undo puts files, plugins and the theme back and brings deleted pages and posts back from the trash. Some new things can stay, such as a new menu link or settings a plugin made when it was turned on.', $text );
		self::assertStringNotContainsString( 'visible to your visitors', $text );
		self::assertEquals( array( 'page “Altes Angebot”' => get_edit_post_link( $page, 'raw' ), 'post “Aktion im März”' => get_edit_post_link( $post, 'raw' ) ), $names );
		self::copy_of( 'yes' );
		self::assertSame( array( 'trash', 'trash', 'done' ), array( self::status_of( $page ), self::status_of( $post ), self::copy_of( 'click' )['phase'] ) );
		self::copy_of( 'undone' );
		self::assertSame( $was, array( self::state( $page ), self::state( $post ) ) );

		self::trashed_on_copy( $more );
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] );
		self::assertSame( array( 'post|' . $more ), self::trash_keys() );
		list( $text, $names ) = self::question();
		self::assertStringContainsString( '1 thing you deleted on the copy will also be deleted on the live site. Pages, posts and other entries go to the trash there.', $text );
		self::assertStringContainsString( '2 things you deleted on the copy stay on the live site. The list below says why. Stays on the live site, because it was saved there after you deleted it on the copy. To remove it, put it in the trash on the live site.', $text );
		self::assertCount( 3, $names );
		self::copy_of( 'yes' );
		self::assertSame( array( 'publish', 'publish', 'trash' ), array( self::status_of( $page ), self::status_of( $post ), self::status_of( $more ) ) );
	}

	/**
	 * Prüft: the question names every page it lays into the trash, however
	 * many, and the list of the click holds exactly these. Pages of the same
	 * title, without one, or alike up to where the name is cut can be told
	 * apart by their number on the live site.
	 * Sonst: past the first ones a page disappears nobody read of.
	 */
	public function testTheQuestionNamesEveryPageThatGoesSoThatEachCanBeToldApart(): void {
		$long = str_repeat( 'Unser grosses Sommerprogramm ', 3 );
		$ids  = array( self::on_a( 'page', 'kontakt', array( 'post_title' => 'Kontakt' ) ), self::on_a( 'page', 'kontakt-2', array( 'post_title' => 'Kontakt' ) ), self::on_a( 'page', 'ohne', array( 'post_title' => '' ) ), self::on_a( 'page', 'lang-1', array( 'post_title' => $long . 'eins' ) ), self::on_a( 'page', 'lang-2', array( 'post_title' => $long . 'zwei' ) ) );
		foreach ( range( 6, 101 ) as $n ) {
			$ids[] = self::on_a( 'page', 'seite-' . $n, array( 'post_title' => 'Seite ' . $n ) );
		}
		self::a_copy();
		self::with_the_click();
		self::trashed_on_copy( ...$ids );
		self::copy_of( 'asked' );
		$keys = array_map( static fn( int $id ): string => 'post|' . $id, $ids );
		sort( $keys );
		self::assertSame( $keys, self::trash_keys() );
		list( $text, $names ) = self::question();
		self::assertStringContainsString( '101 things you deleted on the copy will also be deleted', $text );
		self::assertStringContainsString( 'and 91 more', $text );
		self::assertCount( 101, $names, 'Each its own name.' );
		self::assertEqualsCanonicalizing( array_map( static fn( int $id ): string => (string) get_edit_post_link( $id, 'raw' ), $ids ), array_values( $names ) );
		foreach ( array( 0 => 'page “Kontakt” (#%d)', 1 => 'page “Kontakt” (#%d)', 2 => 'page “#%d”' ) as $i => $name ) {
			self::assertArrayHasKey( sprintf( $name, $ids[ $i ] ), $names );
		}
		self::assertArrayHasKey( 'page “Seite 101”', $names );
	}

	/**
	 * Prüft: a comment that comes while the question stands makes it another
	 * one: «Yes» changes nothing and says so; one that comes after «Yes»
	 * holds the page, the other goes.
	 * Sonst: the click does what the question did not say.
	 */
	public function testACommentThatComesInTheMeantimeKeepsThePage(): void {
		$page  = self::on_a( 'page', 'seite', array( 'post_title' => 'Seite' ) );
		$other = self::on_a( 'page', 'andere', array( 'post_title' => 'Andere' ) );
		self::a_copy();
		self::with_the_click();
		self::trashed_on_copy( $page, $other );
		$comment = static function () use ( $page ): int {
			return (int) wp_insert_comment( array( 'comment_post_ID' => $page, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) );
		};
		self::copy_of( 'asked' );
		$id = $comment();
		self::assertStringStartsWith( 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live.', self::copy_of( 'yes' ) );
		self::assertSame( array( 'publish', 'publish', array() ), array( self::status_of( $page ), self::status_of( $other ), SyncRemoveTestEntrance::$asked ) );
		wp_delete_comment( $id, true );

		self::copy_of( 'asked' );
		SyncRemoveTestClick::$first = static fn( array $click ) => $comment();
		self::copy_of( 'yes' );
		self::assertSame( array( 'publish', 'trash' ), array( self::status_of( $page ), self::status_of( $other ) ) );
		self::assertSame( 'comments', self::trash_of( array( $page ) )[0] );
	}

	/** The sentences of what stays with this click for what may change with it. */
	private const WITH_THIS_CLICK = array(
		'front'      => 'Stays on the live site with this click, because it is the home page there. Once another page is the home page there (Settings → Reading), click Put this state live again.',
		'posts_page' => 'Stays on the live site with this click, because it is the posts page there. Once another page is the posts page there (Settings → Reading), click Put this state live again.',
		'under'      => 'Stays on the live site with this click, because it has pages under it there. Once those pages have another parent page there or are gone, click Put this state live again.',
	);

	/** The home page the live site has now: its id and whether visitors see it. */
	private static function home_page(): array {
		wp_cache_flush();
		$id = (int) get_option( 'page_on_front' );
		return array( $id, self::status_of( $id ) );
	}

	/** The page of A with this slug, put live by a click: its id. */
	private static function live_page( string $slug ): int {
		$page = get_page_by_path( $slug );
		self::assertInstanceOf( \WP_Post::class, $page, $slug );
		return $page->ID;
	}

	/**
	 * Prüft: the home page, the posts page and a page above one the copy moved
	 * away are deleted on the copy, where other pages have their place. The
	 * first click puts the new pages and their settings live and leaves these
	 * three, each with its sentence, which stands whatever the click changes;
	 * the next one takes two of them, and the third, which has a page under it
	 * only the live site has, stays for that. The live site has a home page
	 * its visitors see after every step.
	 * Sonst: the live site is without a home page between two steps, or a
	 * sentence promises what the next click does not do.
	 */
	public function testTheHomePageThePostsPageAndAPageAboveGoWithTheClickAfterTheirPlaceIsFree(): void {
		$home  = self::on_a( 'page', 'alte-startseite', array( 'post_title' => 'Alte Startseite' ) );
		$blog  = self::on_a( 'page', 'altes-blog' );
		$above = self::on_a( 'page', 'oben' );
		$child = self::on_a( 'page', 'unten', array( 'post_parent' => $above ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );
		update_option( 'page_for_posts', $blog );
		self::a_copy();
		self::on_a( 'page', 'nur-hier', array( 'post_parent' => $home ) );
		self::with_the_click();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $child, 'post_parent' => 0 ) ) ) );
		$there = array( 'page_on_front' => self::on_b( self::args( 'page', 'neue-startseite', 'Willkommen.' ) ), 'page_for_posts' => self::on_b( self::args( 'page', 'neues-blog', 'Beiträge.' ) ) );
		self::copy_of( 'set_on_the_copy', $there );
		self::trashed_on_copy( $home, $blog, $above );
		$homes = array();
		$look  = static function () use ( &$homes ): void {
			$homes[] = self::home_page()[1];
		};
		add_action( 'save_post', $look );
		add_action( 'trashed_post', $look );
		add_action( 'update_option_page_on_front', $look );

		self::copy_of( 'asked' );
		self::assertSame( array(), self::trash_keys() );
		$text = self::question()[0];
		self::assertStringContainsString( '3 things you deleted on the copy stay on the live site. The list below says why. ' . self::WITH_THIS_CLICK['front'] . ' page “Alte Startseite”', $text );
		self::assertStringContainsString( self::WITH_THIS_CLICK['posts_page'], $text );
		self::assertStringContainsString( self::WITH_THIS_CLICK['under'], $text );
		self::assertStringNotContainsString( 'back from the trash', $text, 'Nothing goes there.' );
		self::copy_of( 'yes' );
		self::assertSame( array( 'publish', 'publish', 'publish', 0 ), array( self::status_of( $home ), self::status_of( $blog ), self::status_of( $above ), (int) get_post_field( 'post_parent', $child ) ) );
		// The setting, as the part of Pro in the same click writes it after the pages.
		update_option( 'page_on_front', self::live_page( 'neue-startseite' ) );
		update_option( 'page_for_posts', self::live_page( 'neues-blog' ) );

		self::copy_of( 'asked' );
		self::assertEqualsCanonicalizing( array( 'post|' . $blog, 'post|' . $above ), self::trash_keys() );
		$text = self::question()[0];
		self::assertStringContainsString( '1 thing you deleted on the copy stays on the live site. The list below says why. ' . self::WITH_THIS_CLICK['under'] . ' page “Alte Startseite”', $text );
		self::copy_of( 'yes' );
		self::assertSame( array( 'publish', 'trash', 'trash' ), array( self::status_of( $home ), self::status_of( $blog ), self::status_of( $above ) ) );
		self::copy_of( 'undone' );
		self::assertSame( array( 'publish', 'publish' ), array( self::status_of( $blog ), self::status_of( $above ) ) );
		// The later cases of this process save without this look, which empties the caches.
		remove_action( 'save_post', $look );
		remove_action( 'trashed_post', $look );
		remove_action( 'update_option_page_on_front', $look );
		self::assertSame( array( self::live_page( 'neue-startseite' ), 'publish' ), self::home_page() );
		self::assertNotSame( array(), $homes );
		self::assertSame( array( 'publish' ), array_values( array_unique( $homes ) ), 'After every step.' );
	}

	/** The list «Stayed on the copy» of what was deleted there: by its sentence the names, a line each, both in the order of the alphabet. */
	private static function out_list(): array {
		return self::sorted( array_filter( self::copy_of( 'stayed' ), static fn( string $text ): bool => 1 === preg_match( '/^(Stays on the live site|This goes to the trash|This is removed|This was removed)/', $text ), ARRAY_FILTER_USE_KEY ) );
	}

	private static function sorted( array $by ): array {
		ksort( $by );
		return array_map(
			static function ( array $names ): array {
				sort( $names );
				return $names;
			},
			$by
		);
	}

	/** The sentences of the other reasons a page deleted on the copy stays. */
	private const STAYS = array(
		'comments' => 'Stays on the live site, because it has comments there. To remove it, put it in the trash on the live site.',
		'changed'  => 'Stays on the live site, because it was changed there after you made the copy. To remove it, put it in the trash on the live site.',
		'rest'     => 'Stays on the live site. To remove it, put it in the trash there yourself.',
		'next'     => 'This goes to the trash on the live site with the next click on Put this state live.',
	);

	/**
	 * Prüft: «Stayed on the copy» names each page deleted there that stays
	 * with the sentence and the name of the question, two of one title by
	 * their numbers, each the way to it, before the click and after it; none
	 * that goes, and nowhere that a click deletes nothing. One the click could
	 * not lay into the trash, though nothing holds it, has the sentence
	 * without a reason. The home page, no more so after the click, is on the
	 * card with the way to the list, and there with what the next click does,
	 * which does it. Without the entrance of the click each has the one
	 * sentence that the click leaves it.
	 * Sonst: the page says of a page what the click does not do, or the card
	 * sends the person to a list that does not name it.
	 */
	public function testTheListSaysOfEachDeletedPageWhatTheQuestionSaysAndTheClickDoes(): void {
		$ids = array();
		foreach ( array( 'geht' => 'Geht', 'klemmt' => 'Klemmt', 'kontakt' => 'Kontakt', 'kontakt-2' => 'Kontakt', 'start' => 'Start' ) as $name => $title ) {
			$ids[ $name ] = self::on_a( 'page', $name, array( 'post_title' => $title ) );
		}
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['start'] );
		self::a_copy();
		$new = self::on_a( 'page', 'neue-startseite' );
		foreach ( array( $ids['kontakt'], $ids['kontakt-2'] ) as $id ) {
			self::assertIsInt( wp_insert_comment( array( 'comment_post_ID' => $id, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) ) );
		}
		self::trashed_on_copy( ...array_values( $ids ) );
		self::copy_of( 'fetched' );
		self::assertSame( array( 'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.' ), array_keys( self::out_list() ), 'Without the entrance of the click.' );
		self::with_the_click();
		self::copy_of( 'asked' );
		$held = array(
			self::STAYS['comments']         => array( 'page “Kontakt” (#' . $ids['kontakt'] . ')', 'page “Kontakt” (#' . $ids['kontakt-2'] . ')' ),
			self::WITH_THIS_CLICK['front'] => array( 'page “Start”' ),
		);
		self::assertSame( self::sorted( $held ), self::out_list() );
		$text = self::question()[0];
		foreach ( $held as $sentence => $names ) {
			self::assertSame( 1, preg_match( '/' . preg_quote( $sentence, '/' ) . ' (?:' . implode( ' ?|', array_map( static fn( string $name ): string => preg_quote( $name, '/' ), $names ) ) . ' ?){' . count( $names ) . '}/u', $text ), $text );
		}
		$html = \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() );
		self::assertStringNotContainsString( 'deletes no content', $html );
		self::assertStringContainsString( '<a href="' . esc_url( (string) get_edit_post_link( $ids['kontakt'], 'raw' ) ) . '">page “Kontakt” (#' . $ids['kontakt'] . ')</a>', $html );

		$keep = static fn( $goes, $post ) => 'klemmt' === $post->post_name ? false : $goes;
		add_filter( 'pre_trash_post', $keep, 10, 2 );
		self::copy_of( 'yes' );
		self::assertSame( array( 'trash', 'publish' ), array( self::status_of( $ids['geht'] ), self::status_of( $ids['klemmt'] ) ) );
		self::assertSame( self::sorted( $held + array( self::STAYS['rest'] => array( 'page “Klemmt”' ) ) ), self::out_list() );
		remove_filter( 'pre_trash_post', $keep, 10 );

		update_option( 'page_on_front', $new );
		self::assertStringContainsString( 'page “Start”', self::card()[0] );
		self::assertStringContainsString( 'Why, and what to do, is under More settings → Takeover.', self::card()[0] );
		self::assertSame( array( 'page “Start”' ), self::out_list()[ self::STAYS['next'] ] ?? null, (string) wp_json_encode( self::out_list(), JSON_UNESCAPED_UNICODE ) );
		self::copy_of( 'asked' );
		self::assertContains( 'post|' . $ids['start'], self::trash_keys() );
		self::copy_of( 'yes' );
		self::assertSame( 'trash', self::status_of( $ids['start'] ) );
	}

	/**
	 * Prüft: a click that stopped before the page deleted on the copy went;
	 * the card says how far it came and how to go on, the list says nothing of
	 * it, and the next click takes it.
	 * Sonst: the list tells the person to do by hand what the click goes on
	 * with.
	 */
	public function testAPageAStoppedClickDidNotReachGoesWithTheNextOne(): void {
		$page = self::on_a( 'page', 'altes-angebot', array( 'post_title' => 'Altes Angebot' ) );
		self::a_copy();
		self::with_the_click();
		SyncRemoveTestClick::$whole = true;
		self::trashed_on_copy( $page );
		self::copy_of( 'asked' );
		SyncRemoveTestClick::$first = static fn() => new \WP_Error( 'x', 'Stopped by the test.' );
		self::copy_of( 'yes' );
		self::assertSame( array( true, 'publish' ), array( self::copy_of( 'click' )['stop'], self::status_of( $page ) ) );
		self::assertSame( 'Put this state live Stopped after 0 of 1 changes. Stopped by the test. To go on, click Put this state live.', self::card()[0] );
		self::assertSame( array(), self::out_list() );
		for ( $i = 0; $i < 60 && 'publish' === self::status_of( $page ) && 'confirm' !== self::copy_of( 'click' )['phase']; $i++ ) {
			self::assertIsString( \AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() ) );
		}
		self::assertSame( 'trash', self::status_of( $page ) );
	}

	/** What the card says once, right after a click that put nothing before the visitors. */
	private const NOTHING = 'Nothing changed for your visitors.';

	/**
	 * Prüft: the copy deleted a draft of the live site; with it alone nothing
	 * goes live, so the click says once that nothing changed for the visitors,
	 * with what is still on the copy where something is. A new draft of the
	 * copy beside it goes to the live site unpublished, and only it is counted
	 * so. A page visitors saw is gone for them: «Live.».
	 * Sonst: «Live. Your visitors see it now.» of a draft in the trash, or that
	 * it «stays unpublished» on the live site.
	 */
	public function testADraftThatGoesIntoTheTrashChangesNothingForTheVisitors(): void {
		$draft = array( 'post_status' => 'draft' );
		$ids   = array( self::on_a( 'page', 'entwurf-1', $draft ), self::on_a( 'page', 'entwurf-2', $draft ), self::on_a( 'page', 'entwurf-3', $draft ), self::on_a( 'page', 'entwurf-4', $draft ), self::on_a( 'page', 'seite' ) );
		self::a_copy();
		self::with_the_click();
		$click = static function ( int ...$gone ): string {
			self::trashed_on_copy( ...$gone );
			self::copy_of( 'asked' );
			$said = self::copy_of( 'yes' );
			self::assertSame( array_fill( 0, count( $gone ), 'trash' ), array_map( array( self::class, 'status_of' ), $gone ) );
			return $said;
		};
		self::assertSame( self::NOTHING . ' 1 change is still only on the copy: must-use plugin “ab-it-copy.php”. Why, and what to do, is under More settings → Takeover.', $click( $ids[0] ), 'The plugin that makes the copy stays.' );
		SyncRemoveTestClick::$whole = true;
		self::assertSame( self::NOTHING, $click( $ids[1] ) );
		self::on_b( self::args( 'page', 'neuer-entwurf', 'Noch nicht fertig.', $draft ) );
		self::assertSame( '1 change goes to the live site but stays unpublished, as on the copy. Your visitors do not see it.', $click( $ids[2] ) );
		self::assertSame( 'Live. Your visitors see it now.', $click( $ids[3], $ids[4] ) );
	}

	/**
	 * Prüft: changed on the live site after «Yes», a page deleted on the copy
	 * stays, and the card says so by its title and with the way to remove it,
	 * not that something was «not replaced»; the list says the same. One a
	 * person put into the trash there meanwhile is neither changed nor open:
	 * the card and the list say nothing of it.
	 * Sonst: the card advises a click that would never take it.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 1 ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 2 ) )]
	public function testAPageChangedOnTheLiveSiteAfterYesStaysAndTheCardSaysSo( int $n ): void {
		$ids = array( self::on_a( 'page', 'preise', array( 'post_title' => 'Preise' ) ), self::on_a( 'post', 'aktion', array( 'post_title' => 'Aktion' ) ) );
		$own = self::on_a( 'page', 'von-hand', array( 'post_title' => 'Von Hand' ) );
		$out = self::on_a( 'page', 'geht' );
		self::a_copy();
		self::with_the_click();
		SyncRemoveTestClick::$whole = true;
		$ids = array_slice( $ids, 0, $n );
		self::trashed_on_copy( $own, $out, ...$ids );
		foreach ( $ids as $id ) {
			self::saved_at( 'b', $id, time() - 100 );
		}
		self::copy_of( 'asked' );
		SyncRemoveTestClick::$first = static function () use ( $ids, $own ): void {
			foreach ( $ids as $id ) {
				wp_update_post( array( 'ID' => $id, 'post_content' => 'Auf der Live-Site geändert.' ) );
			}
			wp_trash_post( $own );
		};
		self::copy_of( 'yes' );
		self::assertSame( array( 'trash', 'trash' ), array( self::status_of( $own ), self::status_of( $out ) ) );
		self::assertSame( array( array_fill( 0, $n, 'publish' ), array( $out ) ), array( array_map( array( self::class, 'status_of' ), $ids ), SyncRemoveTestEntrance::$asked ) );
		$text = self::card()[0];
		$said = array(
			1 => 'Stays on the live site: Preise. It was changed there after you confirmed. To remove it, put it in the trash on the live site.',
			2 => 'Stay on the live site: Preise and Aktion. They were changed there after you confirmed. To remove them, put them in the trash on the live site.',
		)[ $n ];
		self::assertStringContainsString( $said, $text );
		self::assertStringNotContainsString( 'Not replaced', $text );
		self::assertStringNotContainsString( 'Von Hand', $text . wp_json_encode( self::copy_of( 'stayed' ) ) );
		self::assertSame( array( self::STAYS['changed'] => 1 === $n ? array( 'page “Preise”' ) : array( 'page “Preise”', 'post “Aktion”' ) ), self::out_list() );
	}

	/**
	 * Prüft: the licence of Pro ends after «Yes», before the pages deleted on
	 * the copy went: they stay, and the card says once that they cannot go
	 * now either. Where only a setting is open, the sentence as before.
	 * Sonst: nobody says why the pages are still there.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testALicenceThatEndsInTheClickSaysThatDeletedPagesStay( bool $deleted ): void {
		$page = self::on_a( 'page', 'altes-angebot' );
		self::a_copy();
		self::with_the_click();
		if ( $deleted ) {
			self::trashed_on_copy( $page );
		} else {
			self::copy_of( 'set_on_the_copy', array( 'blogdescription' => 'Neu' ) );
			SyncRemoveTestClick::$settings = array( 'blogdescription' );
		}
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] );
		$ended = static fn(): bool => true;
		add_filter( 'ab_mcp_pro_licence_ended', $ended );
		try {
			self::assertIsString( \AB_MCP_Put_Live::step( 'go', (string) self::copy_of( 'click' )['print'], true, new PutLiveCopyFetcher() ) );
			self::without_licence();
			for ( $i = 0; $i < 60 && 'take' === self::copy_of( 'click' )['phase']; $i++ ) {
				self::assertIsString( \AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() ) );
			}
			$text = self::card()[0];
		} finally {
			remove_filter( 'ab_mcp_pro_licence_ended', $ended );
		}
		self::assertSame( array( 'done', 'publish' ), array( self::copy_of( 'click' )['phase'], self::status_of( $page ) ) );
		self::assertSame( 1, substr_count( $text, 'Your Pro licence has ended' ), $text );
		self::assertStringContainsString( $deleted ? 'Your Pro licence has ended, so design, plugins, settings and deleted pages and posts cannot go live now. Renew it first.' : 'Your Pro licence has ended, so design, plugins and settings cannot go live now. Renew it first.', $text );
	}

	/* ------------------------- the settings of the home page, and «Undo» */

	/** What visitors get as home page while $fn goes on, looked at before each write of the database and at the end: each «number status» once, in its order. */
	private static function homes( callable $fn ): array {
		global $wpdb;
		$seen = array();
		$busy = false;
		$look = static function ( $query ) use ( &$seen, &$busy, $wpdb ) {
			if ( ! $busy && 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)/i', (string) $query ) ) {
				$busy = true;
				foreach ( array( 'page_on_front', 'page_for_posts' ) as $name ) {
					$seen[ (string) $wpdb->get_var( "SELECT CONCAT( o.option_value, ' ', COALESCE( p.post_status, 'gone' ) ) FROM {$wpdb->options} o LEFT JOIN {$wpdb->posts} p ON p.ID = o.option_value WHERE o.option_name = '$name'" ) ] = true;
				}
				$busy = false;
			}
			return $query;
		};
		add_filter( 'query', $look );
		try {
			$fn();
			$look( 'UPDATE' );
		} finally {
			remove_filter( 'query', $look );
		}
		return array_keys( $seen );
	}

	/** Whether visitors had a home page and a page of posts all the time (homes()). */
	private static function assert_always_a_home( callable $fn ): void {
		$homes = self::homes( $fn );
		self::assertNotSame( array(), $homes );
		self::assertSame( array(), array_values( array_filter( $homes, static fn( string $one ): bool => ! str_ends_with( $one, ' publish' ) ) ), (string) wp_json_encode( $homes ) );
	}

	/**
	 * A site whose home page and page of posts the copy deleted, where two
	 * others have their places: new ones, or with $draft two that were drafts
	 * on both sites. With another $gone the old ones have that status there
	 * instead. The question of the first click is confirmed: these two and the
	 * settings are live, with a home page and a page of posts all the time. The
	 * four pages of A, the old ones first, and the click.
	 */
	private static function a_new_home( bool $draft = false, string $gone = 'trash' ): array {
		$old = array( self::on_a( 'page', 'alte-startseite', array( 'post_title' => 'Alte Startseite' ) ), self::on_a( 'page', 'altes-blog', array( 'post_title' => 'Altes Blog' ) ) );
		$new = $draft ? array( self::on_a( 'page', 'neue-startseite', array( 'post_status' => 'draft' ) ), self::on_a( 'page', 'neues-blog', array( 'post_status' => 'draft' ) ) ) : array();
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $old[0] );
		update_option( 'page_for_posts', $old[1] );
		self::a_copy();
		self::with_the_settings();
		if ( $draft ) {
			self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_status' => 'publish' ) ), $new ) );
			$there = $new;
		} else {
			$there = array( self::on_b( self::args( 'page', 'neue-startseite', 'Willkommen.' ) ), self::on_b( self::args( 'page', 'neues-blog', 'Beiträge.' ) ) );
		}
		self::copy_of( 'set_on_the_copy', array( 'page_on_front' => $there[0], 'page_for_posts' => $there[1] ) );
		'trash' === $gone ? self::trashed_on_copy( ...$old ) : self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_status' => $gone ) ), $old ) );
		$click = static function (): void {
			self::copy_of( 'asked' );
			self::copy_of( 'yes' );
		};
		self::assert_always_a_home( $click );
		$new = array( self::live_page( 'neue-startseite' ), self::live_page( 'neues-blog' ) );
		$there = 'trash' === $gone ? 'publish' : $gone;
		self::assertSame( array( $new, array( $there, $there ) ), array( self::places(), array_map( array( self::class, 'status_of' ), $old ) ) );
		return array_merge( $old, $new, array( self::copy_of( 'click' ) ) );
	}

	/** The home page and the page of posts the live site names now. */
	private static function places(): array {
		wp_cache_flush();
		return array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) );
	}

	/** What the steps of the last way back of a click say of the settings, by their name: state and sentence. */
	private static function settings_said( array $click ): array {
		$out = array();
		foreach ( array_keys( (array) $click['pro']['runs'] ) as $run ) {
			$name = array();
			foreach ( \AB_MCP_Sync_Run::steps( (int) $run ) as $step ) {
				$name[ (int) $step['seq'] ] = (string) ( $step['parts']['object']['live_ref'] ?? '' );
			}
			$ways = \AB_MCP_Sync_Run::reverts_of( (int) $run );
			usort( $ways, static fn( array $a, array $b ): int => (int) $a['run_id'] <=> (int) $b['run_id'] );
			foreach ( \AB_MCP_Sync_Run::steps( (int) end( $ways )['run_id'] ) as $step ) {
				if ( 'revert' === $step['op'] ) {
					$out[ $name[ (int) $step['parts']['forward_seq'] ] ] = array( $step['state'], (string) $step['result']['message'] );
				}
			}
		}
		ksort( $out );
		return $out;
	}

	/** The sentence of a setting that stays, as the page it named is not published (S7). */
	private static function stays_set( string $name, int $page ): array {
		return array( 'failed', "Not written: The setting $name named page $page before the run. That page is not published on this site now (it may be in the trash or deleted), so the setting stays as it is. Publish the page and plan the way back again, or choose a page under Settings → Reading." );
	}

	/**
	 * Prüft: the pages that were home page and page of posts before a click
	 * are not published on the live site any more, laid into the trash, made
	 * a draft or deleted there by hand. «Undo» of the click leaves both
	 * settings as they are, each with the page it named, and the two new
	 * pages that have these places, and stays open; once the old pages are
	 * published, «Undo» puts the settings back and the new pages into the
	 * trash. The live site has a home page and a page of posts its visitors
	 * see all the time.
	 * Sonst: the live site shows «not found» as its home page.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'trash' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'draft' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'gone' ) )]
	public function testASettingNeverGoesBackToAPageThatIsNotPublished( string $now ): void {
		list( $home, $blog, $new, $posts, $click ) = self::a_new_home();
		foreach ( array( $home, $blog ) as $id ) {
			'trash' === $now ? wp_trash_post( $id ) : ( 'draft' === $now ? wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ) : wp_delete_post( $id, true ) );
		}
		self::assert_always_a_home( static fn() => self::copy_of( 'undone' ) );
		self::assertSame( array( $new, $posts ), self::places() );
		self::assertSame( array( 'page_for_posts' => self::stays_set( 'page_for_posts', $blog ), 'page_on_front' => self::stays_set( 'page_on_front', $home ) ), self::settings_said( $click ) );
		self::assertSame( array( array( 'failed', self::HOME_NOW ), array( 'failed', self::HOME_NOW ) ), array( self::last_said( $new ), self::last_said( $posts ) ) );
		self::assertSame( array( 'undone', 0 ), array( self::copy_of( 'click' )['phase'], self::copy_of( 'click' )['undone'] ), 'Its way back is still open.' );
		if ( 'gone' === $now ) {
			return;
		}
		foreach ( array( $home, $blog ) as $id ) {
			wp_untrash_post( $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		}
		self::assert_always_a_home( static fn() => self::copy_of( 'undone' ) );
		self::assertSame( array( array( $home, $blog ), 'trash', 'trash' ), array( self::places(), self::status_of( $new ), self::status_of( $posts ) ) );
		self::assertGreaterThan( 0, self::copy_of( 'click' )['undone'] );
	}

	/** The sentence of a page that stays published, as it is the home page or the page of posts now. */
	private const HOME_NOW = 'Not written: It is the home page or the posts page of this site (Settings → Reading) and was not published before the run, so this page stays as it is. Choose another page there first, then plan the way back again.';

	/**
	 * Prüft: a click publishes two pages that were drafts on the live site
	 * and makes them home page and page of posts; the old ones lie in the
	 * trash there since. «Undo» leaves the settings, and with them both pages
	 * published, each with why, and stays open. Once the old ones are
	 * published, «Undo» brings the whole site back as it was, the two pages
	 * drafts again. The live site has both places all the time.
	 * Sonst: the home page visitors have becomes a draft under them.
	 */
	public function testThePageThatIsTheHomePageNeverGoesBackToADraft(): void {
		list( $home, $blog, $new, $posts, $click ) = self::a_new_home( true );
		wp_trash_post( $home );
		wp_trash_post( $blog );
		self::assert_always_a_home( static fn() => self::copy_of( 'undone' ) );
		self::assertSame( array( array( $new, $posts ), 'publish', 'publish' ), array( self::places(), self::status_of( $new ), self::status_of( $posts ) ) );
		self::assertSame( array( array( 'failed', self::HOME_NOW ), array( 'failed', self::HOME_NOW ) ), array( self::last_said( $new ), self::last_said( $posts ) ) );
		self::assertSame( 0, self::copy_of( 'click' )['undone'], 'Its way back is still open.' );
		foreach ( array( $home, $blog ) as $id ) {
			wp_untrash_post( $id );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		}
		self::assert_always_a_home( static fn() => self::copy_of( 'undone' ) );
		self::assertSame( array( array( $home, $blog ), 'draft', 'draft' ), array( self::places(), self::status_of( $new ), self::status_of( $posts ) ) );
		self::assertGreaterThan( 0, self::copy_of( 'click' )['undone'] );
		self::assertStringContainsString( 'Undone. Your live site is as it was before.', self::text_of( \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ) ) );
	}

	/**
	 * Prüft: the copy has a new home page and page of posts, and the old ones
	 * are drafts there, private or pending; all of it goes live with one click,
	 * the old ones after the settings, and nothing waits. One «Undo» brings
	 * the whole site back. The live site has a home page and a page of posts
	 * its visitors see all the time, through the click and through the «Undo».
	 * So it is where the new ones were drafts on both sites before the click.
	 * Sonst: the visitors have no home page until the settings are live, a page
	 * nobody wants stays public, or a second click or «Undo» is needed.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, 'trash', 'draft' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true, 'draft', 'draft' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, 'trash', 'private' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, 'trash', 'pending' ) )]
	public function testOneUndoBringsTheOldHomePageBackAndTakesTheNewOneAway( bool $draft, string $then, string $gone ): void {
		list( $home, $blog, $new, $posts, $click ) = self::a_new_home( $draft, $gone );
		self::assertSame( array( false, array() ), array( ! empty( $click['stop'] ), $click['open'] ) );
		self::assertSame( array(), self::home_list() );
		self::undo_of( $click );
		self::assertSame( array( array( $home, $blog ), 'publish', 'publish', $then, $then ), array( self::places(), self::status_of( $home ), self::status_of( $blog ), self::status_of( $new ), self::status_of( $posts ) ) );
		self::assertGreaterThan( 0, self::copy_of( 'click' )['undone'] );
		list( $text, $print ) = self::card();
		self::assertStringEndsWith( 'Undone. Your live site is as it was before.', $text );
		self::assertSame( '', $print );
	}

	/** The sentences of the home page and of the page of posts the copy unpublished, which stay as they are with this click. */
	private const HOME_STAYS = array(
		'front'      => 'This page stays as it is on the live site with this click, because it is the home page there and would no longer be published. Once another page is the home page there (Settings → Reading), click Put this state live again.',
		'posts_page' => 'This page stays as it is on the live site with this click, because it is the posts page there and would no longer be published. Once another page is the posts page there (Settings → Reading), click Put this state live again.',
	);

	/** Of «Stayed on the copy», the names under HOME_STAYS, by its key. */
	private static function home_list(): array {
		$list = self::copy_of( 'stayed' );
		return array_filter( array_map( static fn( string $text ): ?array => $list[ $text ] ?? null, self::HOME_STAYS ) );
	}

	/** A home page and a page of posts, a third page, and the copy with the first two in this status and the third changed. */
	private static function a_home_unpublished( string $status ): array {
		$ids = array( self::on_a( 'page', 'startseite', array( 'post_title' => 'Startseite' ) ), self::on_a( 'page', 'blog', array( 'post_title' => 'Blog' ) ), self::on_a( 'page', 'angebot', array( 'post_title' => 'Angebot' ) ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids[0] );
		update_option( 'page_for_posts', $ids[1] );
		self::a_copy();
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id ) + ( $id === $ids[2] ? array( 'post_content' => 'Auf der Kopie geändert.' ) : array( 'post_status' => $status ) ) ), $ids ) );
		return $ids;
	}

	private static function statuses( int ...$ids ): array {
		return array_map( array( self::class, 'status_of' ), $ids );
	}

	/**
	 * Prüft: the copy unpublished the home page and the page of posts, and no
	 * other page takes their place with the click, as without Pro. Both stay
	 * published, the rest goes; the question counts them among what does not
	 * go, and «Stayed on the copy» says of each why, before the click and
	 * after it. Once other pages have the places here, the next click takes
	 * both, and «Undo», click by click, brings the site back.
	 * Sonst: the visitors have no home page, for good.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'draft' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'private' ) )]
	public function testTheHomePageStaysAsItIsUntilAnotherPageHasItsPlace( string $status ): void {
		list( $home, $blog, $other ) = self::a_home_unpublished( $status );
		$names = array( 'front' => array( 'page “Startseite”' ), 'posts_page' => array( 'page “Blog”' ) );
		$was   = self::site();
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		self::assertStringContainsString( '3 changes will not go live.', $text );
		self::assertStringNotContainsString( 'stay unpublished, as on the copy', $text );
		self::assertSame( $names, self::home_list() );
		self::assert_always_a_home( static fn() => self::copy_of( 'yes' ) );
		$first = self::copy_of( 'click' );
		self::assertSame( array( 'done', false, array( 'publish', 'publish' ), 'Auf der Kopie geändert.' ), array( $first['phase'], ! empty( $first['stop'] ), self::statuses( $home, $blog ), get_post( $other )->post_content ) );
		self::assertSame( $names, self::home_list() );

		update_option( 'page_on_front', $other );
		update_option( 'page_for_posts', self::on_a( 'page', 'neuigkeiten' ) );
		self::assertSame( array(), self::home_list(), 'The next click takes them.' );
		self::clicked();
		self::assertSame( array( $status, $status ), self::statuses( $home, $blog ) );
		self::copy_of( 'undone' );
		self::assertSame( array( 'publish', 'publish' ), self::statuses( $home, $blog ) );
		self::undo_of( $first );
		self::assertSame( $was[ $other ], self::site()[ $other ] );
	}

	/**
	 * Prüft: a click with Pro that takes the settings, but the live site
	 * refuses them: the old pages stay published, the rest goes, the click
	 * comes to its end and the list says why. Once the settings go, the next
	 * click brings them and the old pages.
	 * Sonst: the visitors have no home page, or the click never ends.
	 */
	public function testTheHomePageStaysWhereItsSettingDoesNotGo(): void {
		list( $home, $blog, $other ) = self::a_home_unpublished( 'draft' );
		self::with_the_settings();
		self::copy_of( 'set_on_the_copy', array( 'page_on_front' => $other, 'page_for_posts' => self::on_b( self::args( 'page', 'neues-blog', 'Beiträge.' ) ) ) );
		SyncRemoveTestOptionWriter::$refuses = true;
		self::copy_of( 'asked' );
		self::assertSame( array(), self::home_list(), 'They go with the settings.' );
		self::assert_always_a_home( static fn() => self::copy_of( 'yes' ) );
		self::assertSame( array( 'done', array( $home, $blog ), array( 'publish', 'publish' ), 'Auf der Kopie geändert.' ), array( self::copy_of( 'click' )['phase'], self::places(), self::statuses( $home, $blog ), get_post( $other )->post_content ) );
		self::assertSame( array( 'front' => array( 'page “Startseite”' ), 'posts_page' => array( 'page “Blog”' ) ), self::home_list() );

		SyncRemoveTestOptionWriter::$refuses = false;
		self::clicked();
		self::assertSame( array( $other, array( 'draft', 'draft' ) ), array( self::places()[0], self::statuses( $home, $blog ) ) );
		self::assertSame( array(), self::home_list() );
	}

	/**
	 * Prüft: with the latest posts as home page, a page the setting still
	 * names is no home page: it goes with the click. So it is where the live
	 * site shows them already, and where the click switches to them.
	 * Sonst: the page stays for a reason that is not true.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testAPageGoesWhereTheLatestPostsAreTheHomePage( bool $already ): void {
		$home = self::on_a( 'page', 'startseite' );
		update_option( 'show_on_front', $already ? 'posts' : 'page' );
		update_option( 'page_on_front', $home );
		self::a_copy();
		self::with_the_settings();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $home, 'post_status' => 'draft' ) ) ) );
		self::copy_of( 'set_on_the_copy', array( 'show_on_front' => 'posts' ) );
		self::copy_of( 'asked' );
		self::assertSame( array(), self::home_list() );
		$drafts = array();
		$look   = static function () use ( &$drafts, $home ): void {
			$drafts[] = array( self::status_of( $home ), get_option( 'show_on_front' ) );
		};
		add_action( 'save_post', $look );
		self::copy_of( 'yes' );
		remove_action( 'save_post', $look );
		self::assertSame( array( 'draft', 'posts' ), array( self::status_of( $home ), get_option( 'show_on_front' ) ) );
		self::assertNotContains( array( 'draft', 'page' ), $drafts );
	}

	/**
	 * Prüft: the live site shows the latest posts, and its settings still name
	 * two pages from before, which the copy made drafts; there other pages are
	 * home page and page of posts. The click switches to them: the old ones
	 * stay published until the settings name the new ones, then they go. Where
	 * the new ones stay on the copy (a password), the live site shows the old
	 * ones now, so these stay published, and the list says why. «Undo» brings
	 * the site back.
	 * Sonst: the click makes a page the home page that no visitor finds.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( '' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'geheim' ) )]
	public function testAPageTheClickMakesTheHomePageIsPublished( string $password ): void {
		$old = array( self::on_a( 'page', 'startseite', array( 'post_title' => 'Startseite' ) ), self::on_a( 'page', 'blog', array( 'post_title' => 'Blog' ) ) );
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', $old[0] );
		update_option( 'page_for_posts', $old[1] );
		self::a_copy();
		self::with_the_settings();
		$new = array_map( static fn( string $name ): int => self::on_b( self::args( 'page', $name, 'Neu.', array( 'post_password' => $password ) ) ), array( 'neue-startseite', 'neues-blog' ) );
		self::copy_of( 'set_on_the_copy', array( 'show_on_front' => 'page', 'page_on_front' => $new[0], 'page_for_posts' => $new[1] ) );
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_status' => 'draft' ) ), $old ) );
		self::copy_of( 'asked' );
		self::assert_always_a_home( static fn() => self::copy_of( 'yes' ) );
		$names = array( 'front' => array( 'page “Startseite”' ), 'posts_page' => array( 'page “Blog”' ) );
		$now   = '' === $password ? array( array( self::live_page( 'neue-startseite' ), self::live_page( 'neues-blog' ) ), array( 'draft', 'draft' ), array() ) : array( $old, array( 'publish', 'publish' ), $names );
		self::assertSame( array( 'done', 'page', ...$now ), array( self::copy_of( 'click' )['phase'], get_option( 'show_on_front' ), self::places(), self::statuses( ...$old ), self::home_list() ) );
		self::assert_always_a_home( static fn() => self::copy_of( 'undone' ) );
		self::assertSame( array( 'posts', $old, array( 'publish', 'publish' ) ), array( get_option( 'show_on_front' ), self::places(), self::statuses( ...$old ) ) );
	}

	/**
	 * Prüft: a page becomes the home page after the check of its run and
	 * before the step that would unpublish it: under the lock of the step it
	 * is asked again, nothing is written, and only this page stays behind.
	 * Sonst: the visitors lose the home page a person chose a moment ago.
	 */
	public function testAPageThatBecomesTheHomePageBeforeItsStepStaysPublished(): void {
		$page = self::on_a( 'page', 'angebot' );
		self::a_copy();
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_status' => 'draft' ) ) ) );
		$report = self::report( self::staged() );
		$run    = (int) self::begun( self::plan_for( $report, $page ) + array( 'packages' => array( self::packed( 'objects', $report['report_hash'], array( array( 'kind' => 'post', 'ref' => (string) $page ) ) ) ) ) )['run_id'];
		self::assertIsArray( self::gated( 'wp_site_push', array( 'action' => 'next', 'run_id' => $run ) ) );
		self::assertSame( array( 'check' => 'done', 'write' => 'planned' ), array_intersect_key( array_column( \AB_MCP_Sync_Run::steps( $run ), 'state', 'op' ), array( 'check' => 1, 'write' => 1 ) ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $page );
		self::assertSame( array( 'closed_findings', 'publish' ), array( self::finish( $run )['state'], self::status_of( $page ) ) );
		$left = \AB_MCP_Transfer_Held::of( \AB_MCP_Sync_Run::get( $run ) );
		self::assertSame( array( 'post:home' ), array_column( (array) $left, 'lock' ) );
	}

	/* ------------------- a new page with the address of the home page */

	/**
	 * The home page «home» and the page of posts «blog», saved long ago. On the
	 * copy the one of $place has another name and address and is a draft, or
	 * with $how it is in the trash there (gone) or stays published (public),
	 * and a new page has its address and its place. With $how the old one has
	 * another address (name), the new one is under the page «angebot» (under),
	 * or it is «start» of both sites with another address on the copy (here).
	 * The ids of the two, the first the one of $place, and the new page on the
	 * copy.
	 */
	private static function a_page_of_the_same_address( string $place, array $new = array(), array $set = array(), array $how = array() ): array {
		$name = $how['name'] ?? self::ADDRESS[ $place ];
		$ids  = array();
		foreach ( array( 'page_on_front' => 'Home', 'page_for_posts' => 'Blog' ) as $at => $title ) {
			$ids[ $at ] = self::on_a( 'page', $at === $place ? $name : self::ADDRESS[ $at ], array( 'post_title' => $title ) );
		}
		$under = self::on_a( 'page', 'angebot', array( 'post_title' => 'Angebot' ) );
		$here  = isset( $how['here'] ) ? self::on_a( 'page', 'start', array( 'post_title' => 'Neu' ) ) : 0;
		$new  += isset( $how['under'] ) ? array( 'post_parent' => $under ) : array();
		update_option( 'show_on_front', 'page' );
		foreach ( $ids as $at => $id ) {
			update_option( $at, $id );
			self::saved_at( 'a', $id, time() - 3 * DAY_IN_SECONDS );
		}
		self::a_copy();
		self::with_the_settings();
		if ( isset( $how['gone'] ) ) {
			self::trashed_on_copy( $ids[ $place ] );
		} else {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[ $place ], 'post_name' => self::ADDRESS[ $place ] . '-alt', 'post_title' => 'Alt' ) ) ) );
		}
		if ( $here > 0 ) {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $here, 'post_name' => $name, 'post_content' => 'Neu.' ) ) ) );
		}
		$there = $here > 0 ? $here : self::on_b( self::args( 'page', $name, 'Neu.', $new + array( 'post_title' => 'Neu' ) ) );
		self::copy_of( 'set_on_the_copy', $set + array( $place => $there ) + ( isset( $how['gone'] ) ? array( 'show_on_front' => 'page' ) : array() ) );
		if ( ! isset( $how['gone'] ) && ! isset( $how['public'] ) ) {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[ $place ], 'post_status' => 'draft' ) ) ) );
		}
		return array( $ids[ $place ], $ids[ 'page_on_front' === $place ? 'page_for_posts' : 'page_on_front' ], $there );
	}

	private const ADDRESS = array( 'page_on_front' => 'home', 'page_for_posts' => 'blog' );

	/** The address, title, status and the two times of a page of A, as its row holds them. */
	private static function row_of( int $id ): array {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT post_name, post_title, post_status, post_modified, post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
	}

	/**
	 * Prüft: the copy has a new home page (or page of posts) with the address
	 * of the old one, which has another address there and is a draft. One click
	 * puts all of it live, the old page under its address of the copy, and
	 * nothing waits; one «Undo» brings the whole site back, the old page under
	 * its address and with its times. The question says what goes. The live
	 * site has both places after every write.
	 * Sonst: the three wait for each other, however often the person clicks.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_for_posts' ) )]
	public function testANewPageGoesLiveWithTheAddressOfTheOneWhosePlaceItTakes( string $place ): void {
		list( $old, $other ) = self::a_page_of_the_same_address( $place );
		$was   = self::site();
		$row   = self::row_of( $old );
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		self::assertStringContainsString( 'New on your live site: page “Neu”.', $text );
		self::assertStringContainsString( 'Also going live: 1 setting.', $text );
		$said = '';
		self::assert_always_a_home(
			static function () use ( &$said ): void {
				$said = self::copy_of( 'yes' );
			}
		);
		$click = self::copy_of( 'click' );
		$new   = self::live_page( self::ADDRESS[ $place ] );
		self::assertNotSame( $old, $new );
		self::assertSame( array( 'done', false, array() ), array( $click['phase'], ! empty( $click['stop'] ), $click['open'] ) );
		self::assertSame( array( $new, $other ), 'page_on_front' === $place ? self::places() : array_reverse( self::places() ) );
		self::assertSame( array( self::ADDRESS[ $place ] . '-alt', 'Alt', 'draft' ), array_slice( array_values( self::row_of( $old ) ), 0, 3 ) );
		self::assertSame( array(), array_intersect_key( self::copy_of( 'stayed' ), array_flip( self::HOME_STAYS ) ) );
		self::assertStringContainsString( 'Live. Your visitors see it now.', $said );
		self::assertSame( 3, $click['done'], 'The page, the setting and the old page; its other address is no change of its own.' );

		self::undo_of( $click );
		self::assertSame( $was, array_diff_key( self::site(), array( $new => true ) ) );
		self::assertSame( array( $row, 'trash' ), array( self::row_of( $old ), self::status_of( $new ) ) );
		list( $text, $print ) = self::card();
		self::assertStringEndsWith( 'Undone. Your live site is as it was before.', $text );
		self::assertSame( '', $print );
	}

	/**
	 * Prüft: on the copy the home page (or the page of posts) has another name
	 * and address and stays published, and a new page has its address and its
	 * place. The question counts both pages and the setting, one click puts all
	 * of it live, and one «Undo» brings the whole site back. The live site has
	 * both places after every write.
	 * Sonst: the question counts the old page alone, and the new one waits for
	 * a second click, though the first one frees its address.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_for_posts' ) )]
	public function testAHomePageThatStaysPublishedGivesItsAddressInTheSameClick( string $place ): void {
		list( $old, $other ) = self::a_page_of_the_same_address( $place, array(), array(), array( 'public' => true ) );
		$was = self::site();
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '2 changes from the copy become visible to your visitors. New on your live site: page “Neu”. Also going live: 1 setting.', $text );
		self::assertStringNotContainsString( self::KEEPS_ITS_ADDRESS[ $place ], self::page_said() );
		self::assert_always_a_home( static fn() => self::copy_of( 'yes' ) );
		$click = self::copy_of( 'click' );
		$new   = self::live_page( self::ADDRESS[ $place ] );
		self::assertSame( array( 'done', array(), 3 ), array( $click['phase'], $click['open'], $click['done'] ) );
		self::assertSame( array( $new, $other ), 'page_on_front' === $place ? self::places() : array_reverse( self::places() ) );
		self::assertSame( array( self::ADDRESS[ $place ] . '-alt', 'Alt', 'publish' ), array_slice( array_values( self::row_of( $old ) ), 0, 3 ) );

		self::undo_of( $click );
		self::assertSame( $was, array_diff_key( self::site(), array( $new => true ) ) );
		self::assertSame( 'trash', self::status_of( $new ) );
	}

	/**
	 * Prüft: the copy deleted the home page, and the new one has its name, but
	 * under another page. So nothing takes its address: it keeps it, in the
	 * first click, which puts the new page and the setting live.
	 * Sonst: the old page gets another address for nothing.
	 */
	public function testAPageUnderAnotherOneTakesNoAddressFromTheHomePage(): void {
		list( $old, $other ) = self::a_page_of_the_same_address( 'page_on_front', array(), array(), array( 'gone' => true, 'under' => true ) );
		$row = self::row_of( $old );
		$had = self::addresses_of( $old, static fn() => self::clicked() );
		$new = (int) ( get_page_by_path( 'angebot/home' )->ID ?? 0 );
		self::assertSame( array( array( 'home' ), $row, array( $new, $other ), array() ), array( $had, self::row_of( $old ), self::places(), self::copy_of( 'click' )['open'] ) );
	}

	/**
	 * Prüft: the page the copy made its home page is published here already,
	 * under another address, and its change waits, as the home page here has
	 * the one it wants and keeps it (a comment holds it). So the setting stays
	 * as well: the question counts neither, the list gives both the reason of
	 * the page, and the click brings only a third page.
	 * Sonst: visitors get the page as it was before its change as home page.
	 */
	public function testTheSettingsStayWithAPageThatWaitsForItsAddress(): void {
		list( $old, , $page ) = self::a_page_of_the_same_address( 'page_on_front', array(), array(), array( 'gone' => true, 'here' => true ) );
		wp_insert_comment( array( 'comment_post_ID' => $old, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) );
		$third = self::live_page( 'angebot' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $third, 'post_content' => 'Auf der Kopie geändert.' ) ) ) );
		$was = self::site();
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		self::assertStringNotContainsString( 'Also going live', $text );
		$waits = str_replace( 'is not on the live site yet', 'was not changed on the live site', self::KEEPS_ITS_ADDRESS['page_on_front'] );
		$said  = self::page_said();
		self::assertSame( array( 2, false ), array( substr_count( $said, $waits ), str_contains( $said, self::UNPUBLISHED ) ), $said );
		self::copy_of( 'yes' );
		$was[ $third ][3] = 'Auf der Kopie geändert.';
		self::assertSame( array( $was, 'start' ), array( self::site(), get_post_field( 'post_name', $page ) ) );
	}

	/** «Yes, put live», one step of a run in each request, until $done holds; then the click stands still, as after a request that ended. */
	private static function halted_once( callable $done ): void {
		$t = 0.0;
		\AB_MCP_Sync_Engine::$clock = static function () use ( &$t ): float {
			return $t += 1000;
		};
		try {
			$do = array( 'go', (string) self::copy_of( 'click' )['print'] );
			for ( $i = 0; $i < 60 && ! $done(); $i++ ) {
				self::assertIsString( \AB_MCP_Put_Live::step( $do[0], $do[1], true, new PutLiveCopyFetcher() ) );
				$do = array( '', '' );
			}
		} finally {
			\AB_MCP_Sync_Engine::$clock = null;
		}
		self::assertTrue( $done() );
		( new \ReflectionMethod( PutLiveTest::class, 'keep_click' ) )->invoke( null, array( 'stop' => true ) );
	}

	/**
	 * Prüft: the click stops right after the old page got its other address, or
	 * after the new page took the one it had. Until then of the old page only
	 * its address is another, not the time of its last save, and the next report
	 * says of it what the one before did. «Go on» brings all of it, «Undo» the
	 * site as it was, the old page under its address. The live site has both
	 * places after every write.
	 * The same where the copy deleted the old page (gone), which then stays
	 * published under the next free address until the next click.
	 * Sonst: the old page keeps an address nobody gave it, or waits for good as
	 * if a person had changed it on the live site.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'address', 'on' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'address', 'undo' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page', 'on' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page', 'undo' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'address', 'on', true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'address', 'undo', true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page', 'on', true ) )]
	public function testAClickThatStopsAfterTheOtherAddressGoesOnOrBackWhole( string $after, string $then, bool $gone = false ): void {
		list( $old, $other ) = self::a_page_of_the_same_address( 'page_on_front', array(), array(), $gone ? array( 'gone' => true ) : array() );
		$gets = $gone ? 'home-2' : 'home-alt';
		$was  = self::site();
		$row  = self::row_of( $old );
		$said = static function () use ( $old ): array {
			$put = self::put_now();
			return array( array_diff_key( $put['goal'][ 'post|' . $old ] ?? $put['placed'][ 'post|' . $old ] ?? array(), array( 'n' => true ) ), isset( $put['hidden'][ 'post|' . $old ] ), $put['trash'][ 'post|' . $old ] ?? null, $put['set'] );
		};
		self::copy_of( 'asked' );
		$report = $said();
		self::assert_always_a_home(
			static fn() => self::halted_once(
				static function () use ( $after, $old ): bool {
					wp_cache_flush();
					return 'home' !== self::row_of( $old )['post_name'] && ( 'address' === $after || ( null !== get_page_by_path( 'home' ) && null === \AB_MCP_Sync_Run::open_run() ) );
				}
			)
		);
		self::assertSame( array( 'post_name' => $gets ) + $row, array_replace( $row, self::row_of( $old ) ) );
		self::assertSame( array( $old, $other ), self::places() );
		if ( 'address' === $after ) {
			self::assertNull( get_page_by_path( 'home' ), 'Only the first step ran.' );
		} else {
			self::copy_of( 'fetched' );
			self::assertSame( $report, $said() );
		}
		if ( 'undo' === $then ) {
			self::undo_of( self::copy_of( 'click' ) );
			self::assertSame( $row, self::row_of( $old ) );
			self::assertSame( $was, array_diff_key( self::site(), array_filter( self::site(), static fn( array $one ): bool => 'Neu' === ( $one[2] ?? null ) ) ) );
			return;
		}
		self::assert_always_a_home(
			static function (): void {
				for ( $i = 0; 0 === $i || ( $i < 60 && 'take' === self::copy_of( 'click' )['phase'] && empty( self::copy_of( 'click' )['stop'] ) ); $i++ ) {
					self::assertIsString( \AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() ) );
				}
			}
		);
		$click = self::copy_of( 'click' );
		self::assertSame( array( 'done', array() ), array( $click['phase'], $click['open'] ) );
		self::assertSame( array( array( self::live_page( 'home' ), $other ), $gone ? array( 'home-2', 'Home', 'publish' ) : array( 'home-alt', 'Alt', 'draft' ) ), array( self::places(), array_slice( array_values( self::row_of( $old ) ), 0, 3 ) ) );
	}

	/**
	 * Prüft: after the click a person changes the new page on the live site.
	 * «Undo» leaves that page as it is, with its address; the old one is the
	 * home page again and published, keeps the other address, and its step says
	 * why and stays open. Once the address is free, «Undo» gives it back.
	 * Sonst: WordPress stores the old page under an address with a number.
	 */
	public function testTheOldPageKeepsItsOtherAddressWhereTheNewOneStays(): void {
		list( $old, $other ) = self::a_page_of_the_same_address( 'page_on_front' );
		$row   = self::row_of( $old );
		$click = self::clicked();
		$new   = self::live_page( 'home' );
		wp_update_post( array( 'ID' => $new, 'post_content' => 'Auf der Live-Site geändert.' ) );
		self::undo_of( $click );
		self::assertSame( array( array( $old, $other ), array( 'home-alt', 'Home', 'publish' ), 'publish', 'home' ), array( self::places(), array_slice( array_values( self::row_of( $old ) ), 0, 3 ), self::status_of( $new ), get_post_field( 'post_name', $new ) ) );
		self::assertSame( array( 'failed', 'Not written: The address this page had before the run, home, is not free on this site now, so the page keeps the one it has. Give the page that has that address another one, then plan the way back again.' ), self::last_said( $old ) );
		self::assertSame( 0, self::copy_of( 'click' )['undone'], 'Its way back is still open.' );

		wp_trash_post( $new );
		self::undo_of( $click );
		self::assertSame( $row, self::row_of( $old ) );
	}

	/**
	 * Prüft: the ways back of the runs of the click are taken one by one under
	 * «Takeover», that of the run which gave the old page another address
	 * first, while a later run made it a draft. Its step says why the page
	 * stays and stays open; once the later run is back, it gives the page its
	 * address again, and the whole site is as before.
	 * Sonst: in this order the old page keeps the other address for good.
	 */
	public function testTheOldPageGetsItsAddressBackWhicheverRunGoesBackFirst(): void {
		list( $old ) = self::a_page_of_the_same_address( 'page_on_front' );
		$was   = self::site();
		$row   = self::row_of( $old );
		$click = self::clicked();
		$new   = self::live_page( 'home' );
		$runs  = array_merge( array_keys( $click['pro']['runs'] ), ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) $click['id'] ) );
		sort( $runs );
		self::assertCount( 3, $runs, 'The new page with the step before it, the setting, the old page.' );
		self::assert_always_a_home(
			static function () use ( $runs, $old ): void {
				self::assertSame( 'closed_findings', self::by_hand( $runs[0] ) );
				$ways = \AB_MCP_Sync_Run::reverts_of( $runs[0] );
				self::assertSame( array( 'skipped', 'The part row was changed since the step wrote it, so it is left as it is. Once that is no longer so, plan the way back again.' ), self::said_back( end( $ways ), $old, $runs[0] ) );
				foreach ( array( 2, 1, 0 ) as $k ) {
					self::by_hand( $runs[ $k ] );
				}
			}
		);
		self::assertSame( array( $row, $was ), array( self::row_of( $old ), array_diff_key( self::site(), array( $new => true ) ) ) );
	}

	/** Every address a page of A gets while a call runs, in turn. */
	private static function addresses_of( int $id, callable $fn ): array {
		$out  = array( self::row_of( $id )['post_name'] );
		$hear = static function ( $at, $after ) use ( &$out, $id ): void {
			if ( (int) $at === $id && end( $out ) !== $after->post_name ) {
				$out[] = $after->post_name;
			}
		};
		add_action( 'post_updated', $hear, 10, 2 );
		try {
			$fn();
		} finally {
			remove_action( 'post_updated', $hear, 10 );
		}
		return $out;
	}

	/** A filter of this site that changes the content of the new page as it is saved. */
	public static function stored_otherwise( $content ): string {
		return str_replace( 'Neu.', 'Anders.', (string) $content );
	}

	/** What the whole page «Staging» says. */
	private static function page_said(): string {
		return self::text_of( \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ) );
	}

	private const KEEPS_ITS_ADDRESS = array(
		'page_on_front'  => '“Neu” is not on the live site yet: its address “home” belongs to the home page there. Please give it another address on the copy, then click Put this state live again.',
		'page_for_posts' => '“Neu” is not on the live site yet: its address “blog” belongs to the posts page there. Please give it another address on the copy, then click Put this state live again.',
	);

	/** What the list says of the old page the copy deleted, by what holds it here beside its place; '' for its place, which it names before a comment, a page under it or a change here. */
	private const OUT_WHY = array(
		'comment'  => '',
		'under'    => '',
		'saved'    => '',
		'changed'  => '',
		'no_trash' => 'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.',
	);

	/** The home page and the page of posts of a_page_of_the_same_address(): the title of each, and its key in WITH_THIS_CLICK. */
	private const PLACE = array(
		'page_on_front'  => array( 'page “Home”', 'front' ),
		'page_for_posts' => array( 'page “Blog”', 'posts_page' ),
	);

	/**
	 * Prüft: the new page has the address of the home page (or the page of
	 * posts) here, and this click does not free it: no entrance takes the
	 * setting (setting), or another one of the home page the copy changed
	 * (part), nothing but the pages goes (alone), the new page has a password
	 * (password) or a content this site would store otherwise (stored), a
	 * person changed the old one here as well (both), or the copy deleted it
	 * (OUT_WHY) and more than its place holds it here: a comment, a page under
	 * it, a person saved or changed it here since, or no entrance lays it into
	 * the trash. The question
	 * counts neither the new page nor the setting, only the third page the copy
	 * changed, and the list says before any write why the new page waits; the
	 * click brings that third page and changes nothing else here.
	 * Sonst: the question says a page becomes visible that no click brings.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'setting' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_for_posts', 'setting' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'alone' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'password' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'comment' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_for_posts', 'comment' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'under' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'saved' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'changed' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'no_trash' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'part' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'stored' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front', 'both' ) )]
	public function testTheQuestionCountsNoPageWhoseAddressTheHomePageKeeps( string $place, string $case ): void {
		list( $old, $other ) = self::a_page_of_the_same_address( $place, 'password' === $case ? array( 'post_password' => 'geheim' ) : array(), array(), isset( self::OUT_WHY[ $case ] ) ? array( 'gone' => true ) : array() );
		if ( 'comment' === $case ) {
			wp_insert_comment( array( 'comment_post_ID' => $old, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) );
		}
		if ( 'under' === $case ) {
			self::on_a( 'page', 'darunter', array( 'post_parent' => $old ) );
		}
		if ( 'saved' === $case ) {
			self::saved_at( 'a', $old, time() + 60 );
		}
		if ( 'changed' === $case ) {
			wp_update_post( array( 'ID' => $old, 'post_content' => 'Auf der Live-Site geändert.' ) );
		}
		if ( 'no_trash' === $case ) {
			AB_MCP_Sync_Out::admit( null );
		}
		if ( 'setting' === $case ) {
			SyncRemoveTestClick::$settings = array();
		}
		if ( 'alone' === $case ) {
			\AB_MCP_Put_Live::admit( null );
		}
		$page = self::live_page( 'angebot' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Auf der Kopie geändert.' ) ) ) );
		if ( 'part' === $case ) {
			self::copy_of( 'set_on_the_copy', array( 'page_for_posts' => $page ) );
			SyncRemoveTestClick::$settings = array( 'page_on_front' );
		}
		if ( 'stored' === $case ) {
			add_filter( 'content_save_pre', array( self::class, 'stored_otherwise' ) );
		}
		if ( 'both' === $case ) {
			wp_update_post( array( 'ID' => $old, 'post_title' => 'Home von heute' ) );
		}
		$was = self::site();
		$row = self::row_of( $old );
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		foreach ( array( 'New on your live site', 'Also going live' ) as $said ) {
			self::assertStringNotContainsString( $said, $text );
		}
		$said = self::page_said();
		self::assertSame( 'password' !== $case, str_contains( $said, self::KEEPS_ITS_ADDRESS[ $place ] ), $said );
		self::assertStringNotContainsString( 'an image or something in the trash', $said );
		if ( isset( self::OUT_WHY[ $case ] ) ) {
			self::assertSame( array( '' !== self::OUT_WHY[ $case ] ? self::OUT_WHY[ $case ] : self::WITH_THIS_CLICK[ self::PLACE[ $place ][1] ] => array( self::PLACE[ $place ][0] ) ), self::out_list() );
		}
		// One that is here already, and one of another type, which the home page does not keep from its address.
		$text = static fn( string $type ): string => \AB_MCP_Transfer_Held::text( array( 'lock' => 'post:slug_collision', 'facts' => array( 'slug' => self::ADDRESS[ $place ], 'id' => (string) $page, 'type' => $type, 'parent' => '0' ) ), 'Neu' );
		self::assertSame( str_replace( 'is not on the live site yet', 'was not changed on the live site', self::KEEPS_ITS_ADDRESS[ $place ] ), $text( 'page' ) );
		self::assertStringStartsWith( '"Neu" was not changed on the live site. Its address', $text( 'post' ) );
		self::assertSame( array( self::row_of( $old )['post_name'] ), self::addresses_of( $old, static fn() => self::copy_of( 'yes' ) ) );
		$was[ $page ][3] = 'Auf der Kopie geändert.';
		self::assertSame( array( $was, $row ), array( self::site(), self::row_of( $old ) ) );
		self::assertSame( 'password' !== $case, str_contains( self::page_said(), self::KEEPS_ITS_ADDRESS[ $place ] ) );
	}

	/**
	 * Prüft: the address the old page has on the copy is not free here, so it
	 * gets the next free one, as WordPress counts on: -2; where a published page
	 * has that one, -3; a page in the trash has only the address it carries
	 * there; one as long as an address can be is shortened first. All of it goes
	 * live with one click. One the copy deleted is counted on from the address
	 * it has here, not from the one it has in the trash there.
	 * Sonst: the old page gets an address WordPress changes, or none.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( array( 'home-alt' ), array(), 'home', 'home-2' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( array( 'home-alt', 'home-2' ), array(), 'home', 'home-3' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( array( 'home-alt' ), array( 'home-2' ), 'home', 'home-2' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( array( 'home-alt' ), array(), 'long', 'long-2' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( array( 'home-2' ), array(), 'home', 'home-3', true ) )]
	public function testTheOldPageGetsTheNextFreeAddress( array $taken, array $trashed, string $name, string $gets, bool $gone = false ): void {
		$long = static fn( string $of ): string => 'long' === $of ? str_repeat( 'a', 200 ) : ( 'long-2' === $of ? str_repeat( 'a', 198 ) . '-2' : $of );
		$old  = self::a_page_of_the_same_address( 'page_on_front', array(), array(), array( 'name' => $long( $name ) ) + ( $gone ? array( 'gone' => true ) : array() ) )[0];
		foreach ( $taken as $one ) {
			self::on_a( 'page', $one );
		}
		foreach ( $trashed as $one ) {
			$id = self::on_a( 'page', $one );
			wp_trash_post( $id );
			self::assertSame( $one . '__trashed', get_post_field( 'post_name', $id ) );
		}
		$had = self::addresses_of( $old, static fn() => self::clicked() );
		self::assertSame( array_merge( array( $long( $name ), $long( $gets ) ), $gone ? array() : array( 'home-alt' ) ), $had );
		self::assertSame( array( self::live_page( $long( $name ) ), array() ), array( self::places()[0], self::copy_of( 'click' )['open'] ) );
	}

	/**
	 * Wächter: on the copy a page that has no place in the settings is renamed
	 * or deleted, and a new page has its address. One click brings all of it as
	 * ever: the old page goes from its address straight to where the copy has
	 * it, and one «Undo» takes it back.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'draft' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'publish' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'trash' ) )]
	public function testAPageWithoutAPlaceGivesUpItsAddressAsEver( string $status ): void {
		$ids = array( self::on_a( 'page', 'startseite' ), self::on_a( 'page', 'blog' ), self::on_a( 'page', 'home', array( 'post_title' => 'Home' ) ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids[0] );
		update_option( 'page_for_posts', $ids[1] );
		self::a_copy();
		self::with_the_settings();
		if ( 'trash' === $status ) {
			self::trashed_on_copy( $ids[2] );
		} else {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $ids[2], 'post_name' => 'home-alt', 'post_status' => $status ) ) ) );
		}
		self::on_b( self::args( 'page', 'home', 'Neu.', array( 'post_title' => 'Neu' ) ) );
		$was = self::site();
		self::copy_of( 'asked' );
		self::assertStringContainsString( 'New on your live site: page “Neu”.', self::question()[0] );
		$had   = self::addresses_of( $ids[2], static fn() => self::copy_of( 'yes' ) );
		$click = self::copy_of( 'click' );
		$new   = self::live_page( 'home' );
		self::assertSame( array( array( 'home', 'trash' === $status ? 'home__trashed' : 'home-alt' ), $status, 'publish' ), array( $had, self::status_of( $ids[2] ), self::status_of( $new ) ) );
		self::assertSame( array( 'done', array() ), array( $click['phase'], $click['open'] ) );
		self::undo_of( $click );
		self::assertSame( $was, array_diff_key( self::site(), array( $new => true ) ) );
	}

	/**
	 * Prüft: the copy deleted the home page (or the page of posts) and has a
	 * new one with its address. The first click puts the new page live under
	 * that address and in its place, the old one stays published under the next
	 * free one, with the time of its last save, and the next report says of it
	 * what the one before did: deleted on the copy. The second click lays it
	 * into the trash. The question of each says so. Two «Undo» bring the whole
	 * site back, the old page under its address and with its times. The live
	 * site has both places after every write.
	 * Sonst: no click brings any of it, or the old page stays for good, as if a
	 * person had saved or changed it on the live site.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_on_front' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'page_for_posts' ) )]
	public function testANewPageGoesLiveWithTheAddressOfAHomePageTheCopyDeleted( string $place ): void {
		list( $old, $other ) = self::a_page_of_the_same_address( $place, array(), array(), array( 'gone' => true ) );
		list( $title, $stays ) = self::PLACE[ $place ];
		$name  = self::ADDRESS[ $place ];
		$was   = self::site();
		$row   = self::row_of( $old );
		self::copy_of( 'asked' );
		$text = self::question()[0];
		self::assertStringContainsString( '1 change from the copy becomes visible to your visitors.', $text );
		self::assertStringContainsString( 'New on your live site: page “Neu”.', $text );
		self::assertStringContainsString( 'Also going live: 1 setting. 1 thing you deleted on the copy stays on the live site. The list below says why. ' . self::WITH_THIS_CLICK[ $stays ] . ' ' . $title, $text );
		self::assertSame( array( self::WITH_THIS_CLICK[ $stays ] => array( $title ) ), self::out_list() );

		$first = self::clicked();
		$new   = self::live_page( $name );
		self::assertNotSame( $old, $new );
		self::assertSame( array( false, array(), 2 ), array( ! empty( $first['stop'] ), $first['open'], $first['done'] ), 'The page and the setting; the other address of the old page is no change of its own.' );
		self::assertSame( array( $new, $other ), 'page_on_front' === $place ? self::places() : array_reverse( self::places() ) );
		self::assertSame( array( 'post_name' => $name . '-2' ) + $row, array_replace( $row, self::row_of( $old ) ) );
		self::assertSame( array( self::STAYS['next'] => array( $title ) ), self::out_list() );
		$between = self::site();

		self::copy_of( 'asked' );
		self::assertSame( array( '' ), self::trash_of( array( $old ) ) );
		self::assertStringContainsString( '1 thing you deleted on the copy will also be deleted on the live site. Pages, posts and other entries go to the trash there. ' . $title, self::question()[0] );
		$second = self::clicked();
		self::assertSame( array( 'trash', array( $new, $other ), array() ), array( self::status_of( $old ), 'page_on_front' === $place ? self::places() : array_reverse( self::places() ), self::out_list() ) );

		self::undo_of( $second );
		self::assertSame( $between, self::site() );
		self::undo_of( $first );
		self::assertSame( $was, array_diff_key( self::site(), array( $new => true ) ) );
		self::assertSame( array( $row, 'trash' ), array( self::row_of( $old ), self::status_of( $new ) ) );
		self::assertSame( '', self::card()[1], 'No Undo is left.' );
	}

	/** The click as with Pro, with the settings of the home page (SyncRemoveTestOptionWriter). */
	private static function with_the_settings(): void {
		self::with_the_click();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-engine.php';
		self::assertTrue( \AB_MCP_Sync_Writers::register( 'option', \AB_MCP_Sync_Writers::WHOLE, SyncRemoveTestOptionWriter::class ) );
		SyncRemoveTestClick::$settings = array( 'show_on_front', 'page_on_front', 'page_for_posts' );
	}

	/** What the last way back of the run that wrote an object of A last says of it: state and sentence. */
	private static function last_said( int $id ): array {
		$run  = (int) self::state( $id )['pair']['last_run'];
		$ways = \AB_MCP_Sync_Run::reverts_of( $run );
		usort( $ways, static fn( array $a, array $b ): int => (int) $a['run_id'] <=> (int) $b['run_id'] );
		return self::said_back( end( $ways ), $id, $run );
	}

	/* ------------------------------------------- «Undo», click by click */

	/** The next click of the person to its end, live with a home page all the time: the click. */
	private static function clicked(): array {
		self::assert_always_a_home(
			static function (): void {
				self::copy_of( 'asked' );
				self::copy_of( 'yes' );
			}
		);
		$click = self::copy_of( 'click' );
		self::assertSame( 'done', $click['phase'] );
		return $click;
	}

	/** The card: its text, and the print of the click its one «Undo» takes back ('' for none). */
	private static function card(): array {
		$html = \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() );
		self::assertLessThanOrEqual( 1, substr_count( $html, 'value="ab_mcp_put_live_undo"' ), 'One Undo.' );
		preg_match( '/value="ab_mcp_put_live_undo"><input type="hidden" name="state" value="([^"]+)"/', $html, $found );
		return array( self::text_of( $html ), (string) ( $found[1] ?? '' ) );
	}

	/** The click of this id as the option keeps it now. */
	private static function click_of( array $click ): array {
		return ( new \ReflectionMethod( PutLiveTest::class, 'click_of' ) )->invoke( null, (string) $click['id'] );
	}

	/** «Undo» of a click by its form, steps until it does not go on, live with a home page all the time. */
	private static function undo_of( array $click ): void {
		self::assert_always_a_home(
			static function () use ( $click ): void {
				for ( $i = 0; $i < 60; $i++ ) {
					self::assertSame( '', \AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
					if ( ! \AB_MCP_Transfer_All::undo_said( self::click_of( $click )['undo'] ?? null )['open'] ) {
						return;
					}
				}
				self::fail( 'The Undo did not end.' );
			}
		);
	}

	/** The licence of Pro ended: no entrance of the click and none into the trash; the writers stay for the «Undo» of the person (Pro admits them for that). */
	private static function without_licence(): void {
		\AB_MCP_Put_Live::admit( null );
		AB_MCP_Sync_Out::admit( null );
	}

	/** The pages, their addresses and the settings of the live site as its visitors have them. */
	private static function site(): array {
		wp_cache_flush();
		$out = array( 'places' => self::places() );
		foreach ( get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => array( 'publish', 'draft' ), 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$out[ $post->ID ] = array( $post->post_name, $post->post_status, $post->post_title, $post->post_content, $post->post_parent );
		}
		return $out;
	}

	/**
	 * Prüft: the first click puts a new home page and page of posts live, the
	 * second lays the old ones into the trash, then the licence of Pro ends.
	 * The card offers «Undo» of the second alone; once that is whole, that of
	 * the first, by its own form, and says beside it that the second is
	 * undone. After it the live site is as before both, its settings too, and
	 * no «Undo» is left. It has a home page and a page of posts all the time.
	 * A form of the second click sent once more changes nothing.
	 * Sonst: whoever clicked twice gets back only the second click.
	 */
	public function testUndoGoesBackClickByClick(): void {
		list( $home, $blog, $new, $posts, $first ) = self::a_new_home();
		$was = array( $home => array( 'alte-startseite', 'publish' ), $blog => array( 'altes-blog', 'publish' ) );
		self::assertSame( $first['print'], self::card()[1] );
		$between = self::site();
		$second  = self::clicked();
		self::assertSame( array( 'trash', 'trash', array( $new, $posts ) ), array( self::status_of( $home ), self::status_of( $blog ), self::places() ) );
		self::assertSame( $second['print'], self::card()[1], 'Before it, that of the newest click alone.' );
		self::without_licence();

		self::undo_of( $second );
		self::assertSame( $between, self::site() );
		list( $text, $print ) = self::card();
		self::assertSame( $first['print'], $print );
		self::assertMatchesRegularExpression( '/Put live [^·]+\(2 changes\) · undone at \S+ \S+ Undone\. Your live site is as it was before\. Put live [^·]+\(4 changes\) · Undo$/', $text );

		self::assertSame( '', \AB_MCP_Put_Live::undo( (string) $second['print'], true ) );
		self::assertSame( array( $between, 'done' ), array( self::site(), self::click_of( $first )['phase'] ), 'Nothing twice, and nothing of the first.' );

		self::undo_of( $first );
		$is = self::site();
		self::assertSame( array( $home, $blog ), $is['places'] );
		self::assertSame( $was, array( $home => array_slice( $is[ $home ], 0, 2 ), $blog => array_slice( $is[ $blog ], 0, 2 ) ) );
		self::assertSame( array( 'trash', 'trash' ), array( self::status_of( $new ), self::status_of( $posts ) ) );
		list( $text, $print ) = self::card();
		self::assertSame( '', $print );
		self::assertMatchesRegularExpression( '/Put live [^·]+\(4 changes\) · undone at \S+ \S+ Undone\. Your live site is as it was before\.$/', $text );
	}

	/** The form of this click refused as out of date, the live site as it is. */
	private static function assert_out_of_date( array $click ): void {
		$is   = self::site();
		$said = \AB_MCP_Put_Live::undo( (string) $click['print'], true );
		self::assertSame( array( 'ab_mcp_put_live_stale', $is ), array( is_wp_error( $said ) ? $said->get_error_code() : $said, self::site() ) );
	}

	/** The backups of every run of a click kept until then, or gone. */
	private static function backups_of( array $click, bool $kept ): void {
		global $wpdb;
		foreach ( ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) $click['id'] ) as $run ) {
			$wpdb->update( \AB_MCP_Sync_Schema::table( 'runs' ), array( 'keep_until' => time() + ( $kept ? DAY_IN_SECONDS : -60 ), 'forward_closed_at' => 0 ), array( 'run_id' => $run ) ); // phpcs:ignore WordPress.DB
			self::assertSame( $kept ? 'until' : 'gone', AB_MCP_Transfer::backups( \AB_MCP_Sync_Run::get( $run ), \AB_MCP_Sync_Schema::backup_rows() )['state'] );
		}
	}

	/**
	 * Prüft: a click changes two pages, the next lays one of them into the
	 * trash. As long as the «Undo» of the second leaves that page there, whose
	 * address another one took, the card offers this «Undo» only, and the form
	 * of the first is out of date. Once it is whole, that of the first, but
	 * not without its backups. Stopped after one of the two pages it goes on
	 * where it stood, and no new click begins before. After it both pages are
	 * as before the first click.
	 * Sonst: the first click goes back under what the second left, or the card
	 * offers an «Undo» that can bring nothing back.
	 */
	public function testNoOlderUndoBeforeTheNewerOneIsWhole(): void {
		$page  = self::on_a( 'page', 'angebot' );
		$other = self::on_a( 'page', 'team' );
		self::a_copy();
		$was = array( self::state( $page ), self::state( $other ) );
		self::with_the_click();
		self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => 'Auf der Kopie geändert.' ) ), array( $page, $other ) ) );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$first = self::copy_of( 'click' );
		$then  = self::state( $page );
		self::trashed_on_copy( $page );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$second = self::copy_of( 'click' );
		self::assertSame( 'trash', self::status_of( $page ) );
		self::assert_out_of_date( $first );

		$taker = self::on_a( 'page', 'angebot' );
		self::copy_of( 'undone' );
		self::assertSame( 'trash', self::status_of( $page ) );
		list( $text, $print ) = self::card();
		self::assertSame( $second['print'], $print );
		self::assertStringEndsWith( '(1 change) · Undo 1 change could not be fully undone. More settings → Takeover shows which one and what to do.', $text );
		self::assert_out_of_date( $first );

		wp_delete_post( $taker, true );
		self::copy_of( 'undone' );
		self::assertSame( $then, self::state( $page ) );
		self::assertSame( $first['print'], self::card()[1] );
		self::backups_of( $first, false );
		self::assertSame( '', self::card()[1] );
		self::assertStringNotContainsString( '(2 changes)', self::card()[0] );
		self::assert_out_of_date( $first );
		self::backups_of( $first, true );
		self::assertSame( $first['print'], self::card()[1] );

		self::assertSame( '', \AB_MCP_Put_Live::undo( (string) $first['print'], true ) );
		$half = array( self::state( $page ), self::state( $other ) );
		self::assertCount( 1, array_filter( array_keys( $was ), static fn( int $i ): bool => $was[ $i ] === $half[ $i ] ), 'One page a step.' );
		self::assertSame( '', \AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() ) );
		self::assertSame( $second['id'], self::copy_of( 'click' )['id'], 'No new click while it goes on.' );
		self::keep_click( $first, array( 'moved' => time() - \AB_MCP_Transfer_All::FRESH - 1 ) );
		list( $text, $print ) = self::card();
		self::assertSame( $first['print'], $print );
		self::assertStringEndsWith( '(2 changes) · Undo', $text, 'Stopped: the button, and nothing said yet.' );
		self::copy_of_undo( $first );
		self::assertSame( $was, array( self::state( $page ), self::state( $other ) ) );
		self::assertSame( '', self::card()[1] );
	}

	/** Fields of a click set in the option, its Undo with them: a page nobody reloaded for a while. */
	private static function keep_click( array $click, array $over ): void {
		$list = (array) get_option( \AB_MCP_Put_Live::OPTION );
		foreach ( $list as $i => $one ) {
			if ( $one['id'] === $click['id'] ) {
				$list[ $i ]         = array_merge( $one, $over );
				$list[ $i ]['undo'] = array_merge( (array) $one['undo'], $over );
			}
		}
		update_option( \AB_MCP_Put_Live::OPTION, $list, false );
	}

	/** «Undo» of a click by its form to its end. */
	private static function copy_of_undo( array $click ): void {
		for ( $i = 0; $i < 60 && 0 === (int) self::click_of( $click )['undone']; $i++ ) {
			self::assertSame( '', \AB_MCP_Put_Live::undo( (string) $click['print'], true ) );
		}
		self::assertGreaterThan( 0, self::click_of( $click )['undone'] );
	}

	/**
	 * Prüft: three clicks that each change the same page. «Undo» goes back
	 * through all of them, each time to the text before that click, and the
	 * card says of the one just taken back that it is, before it offers the
	 * next.
	 * Sonst: the person does not see that a click went back, clicks «Undo»
	 * again and loses one more.
	 */
	public function testUndoOfThreeClicksSaysEachTimeWhichOneWentBack(): void {
		$page = self::on_a( 'page', 'angebot' );
		self::a_copy();
		$texts  = array( get_post( $page )->post_content );
		$clicks = array();
		foreach ( array( 'Eins.', 'Zwei.', 'Drei.' ) as $text ) {
			self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => $text ) ) ) );
			self::copy_of( 'asked' );
			self::copy_of( 'yes' );
			$clicks[] = self::copy_of( 'click' );
			$texts[]  = $text;
		}
		$undone = 'Put live [^·]+\(1 change\) · undone at \S+ \S+ Undone\. Your live site is as it was before\.';
		$next   = ' Put live [^·]+\(1 change\) · Undo';
		$lines  = array( 2 => "/ $undone$next$/", 1 => "/ $undone $undone$next$/", 0 => "/ $undone $undone $undone$/" );
		foreach ( array( 2, 1, 0 ) as $i ) {
			self::assertSame( $clicks[ $i ]['print'], self::card()[1] );
			self::copy_of_undo( $clicks[ $i ] );
			self::assertSame( $texts[ $i ], self::state( $page )['post']['post_content'] );
			self::assertMatchesRegularExpression( $lines[ $i ], self::card()[0] );
		}
		self::assertSame( '', self::card()[1] );
	}

	/**
	 * Prüft: two clicks, then a person changes on the live site the page both
	 * wrote. «Undo» of the second leaves her version, says so, and offers the
	 * first, as nothing of the second is left to go back; that one brings the
	 * other page back and leaves her version as well.
	 * Sonst: the way back click by click takes her work away, or ends for good
	 * at the first page she touched.
	 */
	public function testWhatAPersonChangedSinceStaysThroughBothUndos(): void {
		$page  = self::on_a( 'page', 'angebot' );
		$other = self::on_a( 'page', 'team' );
		self::a_copy();
		$was    = self::state( $other );
		$clicks = array();
		foreach ( array( array( $page, $other ), array( $page ) ) as $n => $ids ) {
			self::b( array_map( static fn( int $id ): array => array( 'op' => 'update_post', 'args' => array( 'ID' => $id, 'post_content' => "Kopie $n." ) ), $ids ) );
			self::copy_of( 'asked' );
			self::copy_of( 'yes' );
			$clicks[] = self::copy_of( 'click' );
		}
		wp_update_post( array( 'ID' => $page, 'post_content' => 'Von Hand.' ) );
		$said = 'Undone, except for 1 change: it was edited on the live site since then and stays as it is.';
		self::copy_of_undo( $clicks[1] );
		self::assertMatchesRegularExpression( '/undone at \\S+ \\S+ ' . preg_quote( $said, '/' ) . ' Put live [^·]+\\(2 changes\\) · Undo$/', self::card()[0] );
		self::assertSame( $clicks[0]['print'], self::card()[1] );
		self::copy_of_undo( $clicks[0] );
		self::assertSame( array( 'Von Hand.', $was ), array( self::state( $page )['post']['post_content'], self::state( $other ) ) );
		self::assertStringEndsWith( $said, self::card()[0] );
	}

	/** The way back of one run of a click as its person takes it under «More settings» → «Takeover» → «Details»: how it closed. */
	private static function by_hand( int $run ): string {
		$of   = array( 'run_id' => $run );
		$back = \AB_MCP_Sync_Revert::begin_for_person( $of, \AB_MCP_Sync_Revert::plan_for_person( $of )['state'], true );
		self::assertIsArray( $back, is_wp_error( $back ) ? $back->get_error_message() : '' );
		self::assertIsString( AB_MCP_Transfer::go_on( (int) $back['run_id'] ) );
		return (string) \AB_MCP_Sync_Run::get( (int) $back['run_id'] )['state'];
	}

	/**
	 * Prüft: two clicks as above, the pages that became home page and page of
	 * posts drafts before. The ways back of the runs of the first click are
	 * taken first, one by one, while the old pages lie in the trash of the
	 * second: the settings and the pages stay, each says why. Then «Undo» of
	 * the second click and of the first bring the whole site back. It has a
	 * home page and a page of posts all the time. So it is where the first
	 * click made the old pages drafts.
	 * Sonst: in this order the live site has no home page, or the first click
	 * can never go back whole.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'trash' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'draft' ) )]
	public function testTheFirstClickTakenBackFirstLeavesTheHomePage( string $gone ): void {
		list( $home, $blog, $new, $posts, $first ) = self::a_new_home( true, $gone );
		'trash' === $gone || self::trashed_on_copy( $home, $blog );
		$second = self::clicked();
		$is     = self::site();
		$runs   = array_merge( array_keys( $first['pro']['runs'] ), ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) $first['id'] ) );
		self::assert_always_a_home(
			static function () use ( $runs ): void {
				foreach ( $runs as $run ) {
					self::assertSame( 'closed_findings', self::by_hand( (int) $run ) );
				}
			}
		);
		self::assertSame( $is, self::site() );
		self::assertSame( array( 'page_for_posts' => self::stays_set( 'page_for_posts', $blog ), 'page_on_front' => self::stays_set( 'page_on_front', $home ) ), self::settings_said( $first ) );
		self::assertSame( array( 'failed', self::HOME_NOW ), self::last_said( $new ) );

		self::assertSame( $second['print'], self::card()[1] );
		self::undo_of( $second );
		self::assertSame( $first['print'], self::card()[1] );
		self::undo_of( $first );
		self::assertSame( array( array( $home, $blog ), 'publish', 'publish', 'draft', 'draft' ), array( self::places(), self::status_of( $home ), self::status_of( $blog ), self::status_of( $new ), self::status_of( $posts ) ) );
		self::assertStringEndsWith( 'Undone. Your live site is as it was before.', self::card()[0] );
	}

	/* --------------------------- what the check of a run of Pro refused */

	/** The rows of the list «What went live so far», the newest first: the number of the run and its state. */
	private static function run_list(): array {
		preg_match_all( '/<tr><td>No\. (\d+),.*?<\/td><td>([^<]*)<\/td>/s', \AB_MCP_Transfer_View::html( AB_MCP_Transfer::view() ), $found, PREG_SET_ORDER );
		return array_map( static fn( array $one ): array => array( (int) $one[1], $one[2] ), $found );
	}

	/** Why a navigation of the copy stays that would move the one of a block without a menu of its own. */
	private const NAVIGATION = 'This navigation does not go live with the click, because a Navigation block of the site has no menu of its own. It always shows the newest menu, so your visitors would suddenly see a different one there. What needs this navigation waits with it; the other changes go live. On the copy, under Appearance → Editor, click that block (often in the header), choose its menu and save, then click Put this state live again.';

	/** Why the settings of the home page stay while the page one of them names is not published on the live site. */
	private const UNPUBLISHED = 'This setting stays as it is on the live site with this click, because the page it names is not published there. Once that page is live there, click Put this state live again.';

	/** A click with a page and a new navigation the check of the run of Pro refuses. */
	private static function a_navigation_refused( $stops = false ): array {
		self::a_copy();
		self::with_the_click();
		self::assertTrue( \AB_MCP_Sync_Writers::register( 'post', array( 'wp_navigation' ), SyncRemoveTestNavigationWriter::class ) );
		self::on_b( self::args( 'page', 'angebot', 'Neu.' ) );
		$there = self::on_b( self::args( 'wp_navigation', 'hauptmenue', '<!-- wp:home-link /-->', array( 'post_title' => 'Hauptmenü' ) ) );
		SyncRemoveTestClick::$also  = array( 'post|' . $there );
		SyncRemoveTestClick::$whole = true;
		SyncRemoveTestClick::$stops = $stops;
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$click = self::copy_of( 'click' );
		self::assertSame( array( $stops ? 'take' : 'done', (bool) $stops ), array( $click['phase'], ! empty( $click['stop'] ) ) );
		return $click;
	}

	/**
	 * Prüft: the click puts a page live, and the run of Pro refuses a new
	 * navigation, as a navigation block without a menu of its own would show it.
	 * «Stayed on the copy» names it with its own sentence, which sends the
	 * person to that block on the copy, not to the live site.
	 * Sonst: the person makes the navigation by hand on the live site, and there
	 * the block shows another menu than before.
	 */
	public function testANavigationThatWouldShowInAnotherPlaceSaysWhatToDoOnTheCopy(): void {
		self::a_navigation_refused();
		self::assertSame( 'publish', self::status_of( self::live_page( 'angebot' ) ) );
		self::assertSame( array( self::NAVIGATION => array( 'navigation “Hauptmenü”' ) ), self::copy_of( 'stayed' ) );
	}

	/**
	 * Prüft: the copy shows a home page and a posts page, and on the live site
	 * the home page is a draft: the run of Pro refuses the setting that names
	 * it, and the three settings, which go together, wait. «Stayed on the copy»
	 * says so in one line, as WordPress shows the three as one, with what to
	 * do; the card counts three as before. Once the page is live, the next
	 * click takes them. Where the run refuses them for something else, the
	 * list is as before.
	 * Sonst: the person sets the home page by hand, and the visitors find a
	 * page that is not there, or she reads one name three times.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testASettingWhosePageIsNotPublishedOnTheLiveSiteSaysSoInOneLine( bool $draft ): void {
		$home = self::on_a( 'page', 'startseite' );
		$blog = self::on_a( 'page', 'blog' );
		$page = self::on_a( 'page', 'angebot' );
		self::a_copy();
		self::with_the_settings();
		SyncRemoveTestClick::$also     = preg_filter( '/^/', 'option|', SyncRemoveTestClick::$settings );
		SyncRemoveTestClick::$settings = array();
		SyncRemoveTestClick::$whole    = true;
		wp_update_post( array( 'ID' => $home, 'post_status' => 'draft' ) );
		self::copy_of( 'set_on_the_copy', array( 'show_on_front' => 'page', 'page_on_front' => $home, 'page_for_posts' => $blog ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Neu.' ) ) ) );
		SyncRemoveTestOptionWriter::$unpublished = $draft ? 'page_on_front' : null;
		SyncRemoveTestOptionWriter::$refuses     = ! $draft;
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		self::assertSame( array( 'done', 'Neu.', array( 0, 0 ) ), array( self::copy_of( 'click' )['phase'], get_post( $page )->post_content, self::places() ) );
		$name = 'setting “Your homepage displays”';
		self::assertSame( $draft ? array( self::UNPUBLISHED => array( $name ) ) : array( 'Please make this change directly on the live site.' => array( $name, $name, $name ) ), self::copy_of( 'stayed' ) );
		self::assertStringContainsString( '3 changes are still only on the copy: ' . $name . ' and 2 more.', \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), 'The card counts them as before.' );

		wp_publish_post( $home );
		SyncRemoveTestOptionWriter::$unpublished = null;
		SyncRemoveTestOptionWriter::$refuses     = false;
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		self::assertSame( array( array( $home, $blog ), array() ), array( self::places(), self::copy_of( 'stayed' ) ) );
	}

	/**
	 * Prüft: the copy changed three settings and a page, and this site refuses
	 * one of the settings, or all three, in the check of the run or already as
	 * the plan is made (plan): what it refuses stays, once, and is told in the
	 * list; the others and the page go live with the same click, which comes to
	 * its end. Pro answers a run that let nothing go, and a plan nothing is left
	 * of, with its refusal, as today.
	 * Sonst: one setting a site does not take holds every other change of the click.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'posts_per_rss' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'plan' ) )]
	public function testASettingThisSiteRefusesStaysAndTheRestOfTheClickGoesLive( $refuses ): void {
		$all  = 'posts_per_rss' !== $refuses;
		$page = self::on_a( 'page', 'angebot' );
		update_option( 'posts_per_page', '5' );
		update_option( 'posts_per_rss', '6' );
		update_option( 'start_of_week', '1' );
		self::a_copy();
		self::with_the_settings();
		SyncRemoveTestClick::$settings       = array( 'posts_per_page', 'posts_per_rss', 'start_of_week' );
		SyncRemoveTestClick::$whole          = true;
		SyncRemoveTestClick::$stops          = 'ab_mcp_sync_run_aborted';
		SyncRemoveTestOptionWriter::$refuses = 'plan' === $refuses ? false : $refuses;
		SyncRemoveTestOptionWriter::$plans   = 'plan' === $refuses;
		self::copy_of( 'set_on_the_copy', array( 'posts_per_page' => '7', 'posts_per_rss' => '8', 'start_of_week' => '0' ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Neu.' ) ) ) );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$click = self::copy_of( 'click' );
		self::assertSame( array( 'done', false ), array( $click['phase'], ! empty( $click['stop'] ) ), (string) wp_json_encode( $click ) );
		wp_cache_flush();
		$now = static fn(): array => array( get_option( 'posts_per_page' ), get_option( 'posts_per_rss' ), get_option( 'start_of_week' ), get_post( $page )->post_content );
		self::assertEquals( $all ? array( '5', '6', '1', 'Neu.' ) : array( '7', '6', '0', 'Neu.' ), $now() );
		self::assertCount( 'plan' === $refuses ? 0 : ( $all ? 3 : 1 ), $click['pro']['fell'] );
		self::assertCount( 'plan' === $refuses ? 0 : 1, $click['pro']['runs'], 'What stays is tried once, and a plan nothing is left of makes no run.' );
		self::assertCount( $all ? 3 : 1, array_merge( ...array_values( self::copy_of( 'stayed' ) ) ) );
		self::copy_of( 'undone' );
		wp_cache_flush();
		self::assertEquals( array( '5', '6', '1', 'Wie am Anfang.' ), $now() );
	}

	/**
	 * Prüft: a run of a click whose check refused everything wrote nothing,
	 * and the click went on: «What went live so far» does not list it, also
	 * once the click is undone. The run that wrote stands there, and the Undo.
	 * Sonst: beside «Live. Your visitors see it now.» the person reads
	 * «aborted, 0 of 4 done» without a name, and looks for a failure.
	 */
	public function testARunThatWroteNothingStandsInNoListWhereItsClickWentOn(): void {
		$click = self::a_navigation_refused();
		$empty = (int) array_key_first( $click['pro']['runs'] );
		self::assertSame( 'closed_aborted', \AB_MCP_Sync_Run::get( $empty )['state'] );
		$wrote = ( new \ReflectionMethod( PutLiveTest::class, 'click_runs' ) )->invoke( null, (string) $click['id'] );
		self::assertSame( array( array( $wrote[0], 'done' ) ), self::run_list() );
		self::copy_of( 'undone' );
		$rows = self::run_list();
		self::assertSame( array( 2, array( $wrote[0], 'done' ), false ), array( count( $rows ), $rows[1], in_array( $empty, array_column( $rows, 0 ), true ) ) );
	}

	/**
	 * Prüft: the same run where the click stopped at it stands in the list, as
	 * the person looks there for why. Once she let the click go on to its end,
	 * it stands there no more.
	 * Sonst: a click that stopped leaves no trace of why, or one that came to
	 * its end one of a failure.
	 */
	public function testTheRunAClickStoppedAtStaysInTheList(): void {
		$click = self::a_navigation_refused( 'another_cause' );
		$empty = (int) array_key_last( $click['pro']['runs'] );
		self::assertContains( array( $empty, 'aborted' ), self::run_list() );
		SyncRemoveTestClick::$stops = false;
		for ( $i = 0; $i < 60 && 'take' === self::copy_of( 'click' )['phase']; $i++ ) {
			self::assertIsString( \AB_MCP_Put_Live::step( '', '', true, new PutLiveCopyFetcher() ) );
		}
		self::assertSame( 'done', self::copy_of( 'click' )['phase'] );
		self::assertNotContains( array( $empty, 'aborted' ), self::run_list() );
	}

	/* -------------------------------- what is new and still used here */

	/** The sentence of something new that stays as long as something here uses it, after its reason. */
	private const USED = ' Once that is no longer so, plan the way back again.';

	/** The number and status of a new page of a click on the live site. */
	private static function new_page( string $slug ): array {
		$id = self::live_page( $slug );
		return array( $id, self::status_of( $id ) );
	}

	/**
	 * Prüft: the copy has a new home page under a new page, and the old one is
	 * a draft there; all of it goes live with one click. One «Undo» takes both
	 * new pages away: the parent, which only the new home page held, goes with
	 * the one turn that takes that one.
	 * Sonst: the parent stays published for good, and the card says so to
	 * nobody.
	 */
	public function testOneUndoTakesTheNewHomePageAndThePageAboveItAway(): void {
		$old = self::on_a( 'page', 'alte-startseite', array( 'post_title' => 'Alte Startseite' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $old );
		self::a_copy();
		self::with_the_settings();
		$above = self::on_b( self::args( 'page', 'ueber-uns', 'Oben.' ) );
		$there = self::on_b( self::args( 'page', 'neue-startseite', 'Willkommen.', array( 'post_parent' => $above ) ) );
		self::copy_of( 'set_on_the_copy', array( 'page_on_front' => $there ) );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $old, 'post_status' => 'draft' ) ) ) );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		list( $new, $is )   = self::new_page( 'ueber-uns/neue-startseite' );
		list( $over, $was ) = self::new_page( 'ueber-uns' );
		self::assertSame( array( $new, 'publish', 'publish', 'draft' ), array( (int) get_option( 'page_on_front' ), $is, $was, self::status_of( $old ) ) );
		$click = self::copy_of( 'click' );
		self::copy_of( 'undone' );
		self::assertSame( array( $old, 'publish', 'trash', 'trash' ), array( (int) get_option( 'page_on_front' ), self::status_of( $old ), self::status_of( $new ), self::status_of( $over ) ) );
		self::assertGreaterThan( 0, self::click_of( $click )['undone'] );
		self::assertStringEndsWith( 'Undone. Your live site is as it was before.', self::card()[0] );
	}

	/**
	 * Prüft: a new page of a click got a menu item on the live site since, or
	 * a page under it. «Undo» leaves it, says why and what to do, and stays
	 * open; the pair stays as it is. Once nothing uses the page, the same
	 * «Undo» lays it into the trash. A comment holds it as before: it stays as
	 * a rest, and the «Undo» is at its end.
	 * Sonst: the page stays for good, though nothing uses it any more.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'item' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'under' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'comment' ) )]
	public function testANewPageSomethingUsesGoesWithTheSameUndoOnceNothingDoes( string $by ): void {
		self::a_copy();
		self::with_the_click();
		self::on_b( self::args( 'page', 'angebot', 'Neu.' ) );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$new = self::live_page( 'angebot' );
		if ( 'item' === $by ) {
			$user = wp_update_nav_menu_item( wp_create_nav_menu( 'Hauptmenü' ), 0, array( 'menu-item-object-id' => $new, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
			$why  = "Menu items name it ($user), which the backup of its step does not hold, so it is not laid into the trash.";
		} elseif ( 'under' === $by ) {
			$user = self::on_a( 'page', 'darunter', array( 'post_parent' => $new ) );
			$why  = "The posts $user hang under it, and their addresses would change with it in the trash, so it is not laid into the trash.";
		} else {
			$user = wp_insert_comment( array( 'comment_post_ID' => $new, 'comment_content' => 'Schön.', 'comment_approved' => 1 ) );
		}
		self::assertIsInt( $user );
		$click = self::copy_of( 'click' );
		self::copy_of( 'undone' );
		self::assertSame( 'publish', self::status_of( $new ) );
		if ( 'comment' === $by ) {
			self::assertSame( 'residual', self::state( $new )['pair']['state'] );
			self::assertGreaterThan( 0, self::click_of( $click )['undone'] );
			return;
		}
		self::assertSame( array( 'failed', 'Not written: ' . $why . self::USED ), self::last_said( $new ) );
		self::assertSame( array( 'active', 0 ), array( self::state( $new )['pair']['state'], self::click_of( $click )['undone'] ) );
		list( $text, $print ) = self::card();
		self::assertStringContainsString( '1 change is still there because your live site uses it now.', $text );
		self::assertSame( $click['print'], $print );
		wp_delete_post( $user, true );
		self::copy_of( 'undone' );
		self::assertSame( 'trash', self::status_of( $new ) );
		self::assertGreaterThan( 0, self::click_of( $click )['undone'] );
	}
}
