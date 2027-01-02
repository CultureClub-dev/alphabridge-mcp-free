<?php
/**
 * Menu items, menus, categories and tags on the way back and on their way
 * out of the live site (L1-3): what the core does with them, on the copy of
 * SyncRemoveTest. Their writers are in Pro; the classes of this test stand in
 * their place, each with the rows of WordPress as they are.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

namespace AlphaBridge\Tests\Integration;

use AB_MCP_Sync_Anchor;
use AB_MCP_Sync_Canon;
use AB_MCP_Sync_Out;
use AB_MCP_Sync_Pairs;
use AB_MCP_Sync_Pickup;
use AB_MCP_Transfer;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/SyncRemoveTest.php';

/**
 * What the writers of this test share: an object is one part, its row, with
 * every column its canonical form reads, and its hash is that of the kind of
 * the core, as in Pro.
 */
abstract class SyncStructureOutTestWriter {

	const WAY_ROW     = 'refusable';
	const VALUE_RULES = \AB_MCP_Sync_Post_Writer::VALUE_RULES;
	const PART_ORDER  = array( 'row', 'location:' );
	const KIND        = '';

	/** The columns of an object here; null where it is not there. */
	abstract protected static function columns( int $id ): ?array;

	/** The columns the step writes. */
	abstract protected static function wanted( array $line, array $map ): array;

	/** Write them; the id. */
	abstract protected static function put( ?int $id, array $columns );

	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		return null;
	}

	public static function target_of( array $line, array $item, array $ctx ) {
		$target = AB_MCP_Sync_Canon::mapped( $line['form'], $ctx['map'] );
		return array(
			'type'        => static::KIND,
			'status'      => null,
			'columns'     => static::wanted( $line, $ctx['map'] ),
			'locations'   => $line['form']['locations']['~set'] ?? array(),
			'target_form' => $target,
			'target_hash' => AB_MCP_Sync_Canon::hash( $target ),
			'identity'    => $line['identity'],
			'as_draft'    => false,
		);
	}

	public static function precheck( array $prepared, $live_id, $now ) {
		return true;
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
		wp_cache_flush();
		$row = static::columns( (int) $live_id );
		return null === $row ? null : array(
			'row'   => $row,
			'meta'  => array(),
			'terms' => array(),
		);
	}

	public static function part_hash( $current, $part ) {
		if ( ! is_array( $current ) || ( 'row' === $part && ! isset( $current['row'] ) ) ) {
			return null;
		}
		return 'row' === $part ? self::row_hash( $current['row'] ) : AB_MCP_Sync_Canon::hash( $current['parts'][ $part ] ?? null );
	}

	public static function row_hash( array $columns ) {
		return AB_MCP_Sync_Canon::hash( $columns );
	}

	public static function live_hash( $live_id, array $source ) {
		wp_cache_flush();
		$read = \AB_MCP_Sync_Db_Kinds::for_pair( static::KIND )->canonical( array( 'kind' => static::KIND, 'ref' => (string) $live_id, 'source' => $source ) );
		return is_array( $read ) && ! empty( $read['complete'] ) ? (string) $read['hash'] : null;
	}

	public static function with_row( array $prepared, $live_id, $current = null ) {
		return array();
	}

	public static function through_row( array $prepared, $name ) {
		return false;
	}

	public static function write_row( array $prepared, $live_id, $pre = null ) {
		return static::put( null === $live_id ? null : (int) $live_id, $prepared['columns'] );
	}

	public static function write_part( $live_id, $name, array $prepared, $pre ) {
		return new \WP_Error( 'ab_mcp_sync_write_failed', 'It has its row only.' );
	}

	public static function post_write( $live_id ) {
		wp_cache_flush();
		return array( 'options' );
	}

	public static function title_of( array $prepared ) {
		return (string) ( $prepared['columns']['name'] ?? $prepared['columns']['title'] );
	}

	public static function restore_right( $part, $live_id, array $backup, array $now ) {
		return true;
	}

	public static function restore_part( $name, $live_id, array $backup, $hash, $now ) {
		$is = static::current( $live_id );
		if ( ! is_array( $is ) || ! hash_equals( (string) $hash, self::row_hash( $is['row'] ) ) ) {
			return array( 'state' => 'left', 'note' => 'It was changed since the step wrote it.' );
		}
		static::put( (int) $live_id, $backup['row'] );
		return array( 'state' => self::row_hash( static::current( $live_id )['row'] ) === self::row_hash( $backup['row'] ) ? 'restored' : 'unclear' );
	}

	public static function before_value( $part, $backup, $now, $live_id ) {
		return $part . ': ' . wp_json_encode( $backup['row'] ?? null );
	}

	/** Every row of these tables that holds the object, as stored. */
	protected static function rows( array $where ): array {
		global $wpdb;
		$out = array();
		foreach ( $where as $table => $of ) {
			$out[ $table ] = $wpdb->get_results( "SELECT * FROM `{$wpdb->$table}` WHERE $of ORDER BY 1, 2", ARRAY_A ); // phpcs:ignore WordPress.DB
		}
		return $out;
	}
}

/** A menu with its positions, as AB_MCP_Pro_Sync_Menu_Writer. */
final class SyncStructureOutTestMenuWriter extends SyncStructureOutTestWriter {

	const KIND = 'menu';

	protected static function columns( int $id ): ?array {
		$term = get_term( $id, 'nav_menu' );
		return $term instanceof \WP_Term ? array( 'name' => $term->name, 'slug' => $term->slug ) : null;
	}

	protected static function wanted( array $line, array $map ): array {
		return array( 'name' => $line['content']['row']['name'], 'slug' => $line['content']['row']['slug'] );
	}

	protected static function put( ?int $id, array $columns ) {
		$done = null === $id ? wp_insert_term( $columns['name'], 'nav_menu', array( 'slug' => $columns['slug'] ) ) : wp_update_term( $id, 'nav_menu', $columns );
		return is_wp_error( $done ) ? $done : (int) $done['term_id'];
	}

	/** The positions as parts; those that name this menu read self. */
	public static function shared_state( int $self = 0 ): array {
		wp_cache_flush();
		$out = array();
		foreach ( get_nav_menu_locations() as $name => $menu ) {
			$out[ 'location:' . $name ] = $self > 0 && $self === (int) $menu ? 'self' : (int) $menu;
		}
		return $out;
	}

	public static function shared_part( $name ) {
		return 0 === strpos( (string) $name, 'location:' );
	}

	public static function current( $live_id ) {
		$is = parent::current( $live_id );
		return null === $is ? null : $is + array( 'parts' => self::shared_state( (int) $live_id ) );
	}

	public static function journal_parts( array $prepared, $current ) {
		$out = parent::journal_parts( $prepared, $current );
		foreach ( $prepared['locations'] as $name ) {
			$was = ( $current['parts'] ?? self::shared_state() )[ 'location:' . $name ] ?? null;
			if ( 'self' !== $was ) {
				$out[] = array( 'part' => 'location:' . $name, 'way' => self::WAY_ROW, 'before' => AB_MCP_Sync_Canon::hash( $was ), 'target' => AB_MCP_Sync_Canon::hash( 'self' ) );
			}
		}
		return $out;
	}

	public static function with_row( array $prepared, $live_id, $current = null ) {
		$is = self::shared_state();
		return null !== $live_id ? array() : array_map( array( AB_MCP_Sync_Canon::class, 'hash' ), $is + array_fill_keys( preg_filter( '/^/', 'location:', $prepared['locations'] ), null ) );
	}

	/** One position set, or taken away. */
	private static function position( string $name, $menu ): void {
		$mods = get_theme_mods();
		$mods['nav_menu_locations'][ $name ] = $menu;
		$mods['nav_menu_locations']          = array_filter( $mods['nav_menu_locations'], 'is_int' );
		\AB_MCP_Sync_Guard::only( 'theme_mods_' . get_stylesheet(), $mods, static fn() => update_option( 'theme_mods_' . get_stylesheet(), $mods ) );
		wp_cache_flush();
	}

	public static function write_part( $live_id, $name, array $prepared, $pre ) {
		self::position( substr( $name, 9 ), (int) $live_id );
		return true;
	}

	public static function restore_part( $name, $live_id, array $backup, $hash, $now ) {
		if ( 'row' === $name ) {
			return parent::restore_part( $name, $live_id, $backup, $hash, $now );
		}
		$was = $backup['parts'][ $name ] ?? null;
		self::position( substr( $name, 9 ), 'self' === $was ? (int) $live_id : $was );
		return array( 'state' => ( self::shared_state( (int) $live_id )[ $name ] ?? null ) === $was ? 'restored' : 'unclear' );
	}

	public static function guard_of( $live_id, $subtype ) {
		return array( 'posts' => array(), 'taxonomies' => array( 'nav_menu' ), 'terms' => null === $live_id ? array() : array( (int) $live_id => 'nav_menu' ), 'options' => array( 'theme_mods_' . get_stylesheet() ) );
	}

	public static function subtype_of( array $object ) {
		return 'nav_menu';
	}

	/** @var array[] What shows a menu here, as users() says it. */
	public static $shown = array();

	/** As Pro: what of this site shows a menu. */
	public static function users( $live_id, $there, array $after ) {
		return array( 'by' => self::$shown, 'later' => false );
	}

	/** As Pro: a menu with its items, its positions first, then the term, then the items. */
	private static function whole_out( int $id, array $journal, callable $keep ): bool {
		$kept  = self::rows( array( 'terms' => "term_id = $id", 'term_taxonomy' => "term_id = $id" ) );
		$kept += self::rows( array( 'term_relationships' => 'term_taxonomy_id = ' . (int) $kept['term_taxonomy'][0]['term_taxonomy_id'] ) );
		$items = array_map( 'intval', array_column( $journal['object']['with'], 'live' ) );
		foreach ( $items as $item ) {
			$own             = self::rows( array( 'posts' => "ID = $item", 'postmeta' => "post_id = $item" ) );
			$kept['items'][] = array( 'row' => $own['posts'][0], 'meta' => $own['postmeta'] );
		}
		$kept['places'] = array_keys( self::shared_state( $id ), 'self', true );
		$keep( $kept );
		foreach ( $kept['places'] as $place ) {
			self::position( substr( $place, 9 ), null );
		}
		return true === wp_delete_term( $id, 'nav_menu' ) && ! in_array( false, array_map( static fn( int $item ): bool => wp_delete_post( $item, true ) instanceof \WP_Post, $items ), true );
	}

	/** The same rows under the same numbers, the positions last. */
	public static function take_in( $live_id, array $journal, array $kept ) {
		global $wpdb;
		foreach ( $kept[0]['items'] as $item ) {
			$wpdb->insert( $wpdb->posts, $item['row'] );
			foreach ( $item['meta'] as $one ) {
				$wpdb->insert( $wpdb->postmeta, $one );
			}
		}
		foreach ( array( 'terms', 'term_taxonomy', 'term_relationships' ) as $table ) {
			foreach ( $kept[0][ $table ] as $one ) {
				$wpdb->insert( $wpdb->$table, $one );
			}
		}
		wp_cache_flush();
		foreach ( $kept[0]['places'] as $place ) {
			self::position( substr( $place, 9 ), (int) $live_id );
		}
		return true;
	}

	/** As Pro: only without an item, its positions back first; one deleted on the copy with its items. */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		if ( 'remove' === $journal['object']['op'] ) {
			return self::whole_out( (int) $live_id, $journal, $keep );
		}
		$items = get_objects_in_term( (int) $live_id, 'nav_menu' );
		if ( array() !== $items ) {
			return 'Something on this site still uses it (menu_item ' . implode( ', menu_item ', $items ) . '), so it stays.';
		}
		$keep( self::rows( array( 'terms' => 'term_id = ' . (int) $live_id, 'term_taxonomy' => 'term_id = ' . (int) $live_id ) ) );
		foreach ( $journal['parts'] as $part ) {
			if ( self::shared_part( $part['part'] ) ) {
				self::restore_part( $part['part'], $live_id, $backup, '', 0 );
			}
		}
		return true === wp_delete_term( (int) $live_id, 'nav_menu' );
	}
}

/** A category or a tag, as AB_MCP_Pro_Sync_Term_Writer once it takes one out and lays it in again (Pro 2). */
final class SyncStructureOutTestTermWriter extends SyncStructureOutTestWriter {

	const KIND = 'term';

	/** @var string|null Why it lays nothing in, null for its work. */
	public static $refuses = null;

	protected static function columns( int $id ): ?array {
		$term = get_term( $id );
		return $term instanceof \WP_Term && 'nav_menu' !== $term->taxonomy ? array( 'name' => $term->name, 'slug' => $term->slug, 'taxonomy' => $term->taxonomy, 'description' => $term->description, 'parent' => (string) $term->parent ) : null;
	}

	protected static function wanted( array $line, array $map ): array {
		$row = $line['content']['row'];
		return array( 'name' => $row['name'], 'slug' => $row['slug'], 'taxonomy' => $row['taxonomy'], 'description' => $row['description'], 'parent' => (string) ( $map['term'][ (int) $row['parent'] ] ?? 0 ) );
	}

	protected static function put( ?int $id, array $columns ) {
		$done = null === $id ? wp_insert_term( $columns['name'], $columns['taxonomy'], $columns ) : wp_update_term( $id, $columns['taxonomy'], $columns );
		return is_wp_error( $done ) ? $done : (int) $done['term_id'];
	}

	public static function guard_of( $live_id, $subtype ) {
		return array( 'posts' => array(), 'taxonomies' => array( $subtype ), 'terms' => null === $live_id ? array() : array( (int) $live_id => $subtype ), 'options' => array() );
	}

	public static function subtype_of( array $object ) {
		return (string) $object['identity']['taxonomy'];
	}

	/** As Pro: not while something outside the trash carries it; its rows, and the terms each object in the trash has with it. */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		global $wpdb;
		$id   = (int) $live_id;
		$ttid = (int) $wpdb->get_var( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = $id" ); // phpcs:ignore WordPress.DB
		$with = $wpdb->get_col( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = $ttid" ); // phpcs:ignore WordPress.DB
		$used = array_filter( $with, static fn( $post ): bool => 'trash' !== get_post_status( (int) $post ) );
		if ( array() !== $used ) {
			return 'Something on this site still uses it (post ' . implode( ', post ', $used ) . '), so it stays.';
		}
		$rows           = self::rows( array( 'terms' => "term_id = $id", 'term_taxonomy' => "term_id = $id", 'termmeta' => "term_id = $id" ) );
		$rows['objects'] = array() === $with ? array() : self::rows( array( 'term_relationships' => 'object_id IN ( ' . implode( ', ', $with ) . ' )' ) )['term_relationships'];
		$keep( $rows );
		return true === wp_delete_term( $id, $rows['term_taxonomy'][0]['taxonomy'] );
	}

	/** The same rows under the same numbers, and what WordPress changed of the objects in the trash back. */
	public static function take_in( $live_id, array $journal, array $kept ) {
		global $wpdb;
		$row = $kept[0]['terms'][0];
		if ( null !== self::$refuses || get_term_by( 'slug', $row['slug'], $kept[0]['term_taxonomy'][0]['taxonomy'] ) ) {
			return self::$refuses ?? 'Its address is taken by another one.';
		}
		foreach ( array( 'terms', 'term_taxonomy', 'termmeta' ) as $table ) {
			foreach ( $kept[0][ $table ] as $one ) {
				$wpdb->insert( $wpdb->$table, $one );
			}
		}
		foreach ( array_unique( array_column( $kept[0]['objects'], 'object_id' ) ) as $post ) {
			$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $post ) );
		}
		foreach ( $kept[0]['objects'] as $one ) {
			$wpdb->insert( $wpdb->term_relationships, $one );
		}
		wp_cache_flush();
		return true;
	}
}

/** An item of a menu, as AB_MCP_Pro_Sync_Menu_Item_Writer. */
final class SyncStructureOutTestItemWriter extends SyncStructureOutTestWriter {

	const KIND = 'menu_item';

	protected static function columns( int $id ): ?array {
		$post = get_post( $id );
		if ( null === $post || 'nav_menu_item' !== $post->post_type ) {
			return null;
		}
		$meta = static fn( string $key ): string => (string) get_post_meta( $id, '_menu_item_' . $key, true );
		$menu = wp_get_object_terms( $id, 'nav_menu', array( 'fields' => 'ids' ) );
		return self::whole( $post->post_title, $meta( 'type' ), $meta( 'object' ), (int) $meta( 'object_id' ), (int) $meta( 'menu_item_parent' ), $meta( 'url' ), (int) ( $menu[0] ?? 0 ), (int) $post->menu_order );
	}

	private static function whole( string $title, string $type, string $object, int $object_id, int $parent, string $url, int $menu, int $order ): array {
		return array( 'object' => $object, 'object_id' => 'custom' === $type ? 0 : $object_id ) + compact( 'title', 'type', 'parent', 'url', 'menu', 'order' );
	}

	protected static function wanted( array $line, array $map ): array {
		$row  = $line['content']['row'];
		$meta = array_column( $line['content']['meta'], 1, 0 );
		$of   = (int) $meta['_menu_item_object_id'];
		return self::whole( $row['post_title'], $meta['_menu_item_type'], $meta['_menu_item_object'], $map[ 'taxonomy' === $meta['_menu_item_type'] ? 'term' : 'post' ][ $of ] ?? 0, $map['post'][ (int) $meta['_menu_item_menu_item_parent'] ] ?? 0, $meta['_menu_item_url'], $map['term'][ (int) $line['content']['terms'][0]['term_id'] ] ?? 0, (int) $row['menu_order'] );
	}

	protected static function put( ?int $id, array $columns ) {
		return wp_update_nav_menu_item(
			$columns['menu'],
			(int) $id,
			array(
				'menu-item-title'     => wp_slash( $columns['title'] ),
				'menu-item-type'      => $columns['type'],
				'menu-item-object'    => $columns['object'],
				'menu-item-object-id' => $columns['object_id'],
				'menu-item-parent-id' => $columns['parent'],
				'menu-item-url'       => $columns['url'],
				'menu-item-position'  => $columns['order'],
				'menu-item-status'    => 'publish',
			) + ( null === $id ? array() : array( 'menu-item-post-date' => get_post( $id )->post_date, 'menu-item-post-date-gmt' => get_post( $id )->post_date_gmt ) )
		);
	}

	public static function guard_of( $live_id, $subtype ) {
		return array( 'posts' => null === $live_id ? array() : array( (int) $live_id => 'nav_menu_item' ), 'taxonomies' => array(), 'terms' => array(), 'options' => array() );
	}

	public static function subtype_of( array $object ) {
		return 'nav_menu_item';
	}

	/** As Pro: not with an item under it, nor where its menu stays for an item no run made. */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		global $wpdb;
		$id    = (int) $live_id;
		$under = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_menu_item_parent' AND meta_value = %s", (string) $id ) );
		foreach ( get_objects_in_term( wp_get_object_terms( $id, 'nav_menu', array( 'fields' => 'ids' ) ), 'nav_menu' ) as $other ) {
			if ( 'create' === $journal['object']['op'] && null === AB_MCP_Sync_Pairs::find_live( (string) AB_MCP_Sync_Anchor::active()['source_id'], 'menu_item', (string) $other ) ) {
				$under[] = $other;
			}
		}
		if ( array() !== $under ) {
			return 'Something on this site still uses it (menu_item ' . implode( ', menu_item ', $under ) . '), so it stays.';
		}
		$keep( self::rows( array( 'posts' => "ID = $id", 'postmeta' => "post_id = $id", 'term_relationships' => "object_id = $id" ) ) );
		return wp_delete_post( $id, true ) instanceof \WP_Post;
	}

	/** The same rows under the same number. */
	public static function take_in( $live_id, array $journal, array $kept ) {
		global $wpdb;
		foreach ( $kept[0] as $table => $rows ) {
			foreach ( $rows as $one ) {
				$wpdb->insert( $wpdb->$table, $one );
			}
		}
		wp_cache_flush();
		wp_update_term_count_now( array_column( $kept[0]['term_relationships'], 'term_taxonomy_id' ), 'nav_menu' );
		return true;
	}

	/** Its fields are written with its row. */
	public static function with_row( array $prepared, $live_id, $current = null ) {
		return array_fill_keys( preg_filter( '/^/', 'meta:', array_column( self::meta_of( 0 ), 'key' ) ), AB_MCP_Sync_Canon::hash( null ) );
	}

	/** Its fields as Pro reads them. */
	public static function current( $live_id ) {
		$is = parent::current( $live_id );
		return null === $is ? null : array_merge( $is, array( 'meta' => self::meta_of( (int) $live_id ) ) );
	}

	private static function meta_of( int $id ): array {
		$out = array();
		foreach ( array( '_menu_item_type', '_menu_item_object', '_menu_item_object_id', '_menu_item_menu_item_parent' ) as $key ) {
			$out[] = array( 'key' => $key, 'value' => (string) get_post_meta( $id, $key, true ) );
		}
		return $out;
	}
}

/** A widget area, as the plan asks its writer (AB_MCP_Pro_Sync_Widget_Writer); no case runs a step of it. */
final class SyncStructureOutTestAreaWriter {

	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		return null;
	}

	public static function ref_of( $raw ) {
		return (string) $raw;
	}

	public static function current( $live_id ) {
		return array( 'row' => array( 'widgets' => wp_json_encode( get_option( 'sidebars_widgets' )[ $live_id ] ) ), 'meta' => array(), 'terms' => array() );
	}
}

/** The entrance of Pro once it takes these kinds as well (Pro 2). */
final class SyncStructureOutTestEntrance {

	/** @var string[] The kinds it takes beside pages and posts. */
	public static $kinds = array( 'menu_item', 'term' );

	public static function takes( $kind, $subtype ) {
		return in_array( $kind, self::$kinds, true ) || SyncRemoveTestEntrance::takes( $kind, $subtype );
	}

	public static function take_out( $live_id ) {
		return SyncRemoveTestEntrance::take_out( $live_id );
	}
}

final class SyncStructureOutTest extends TestCase {

	use SyncMediaHelpers {
		setUp as private media_set_up;
		tearDown as private media_tear_down;
	}

	/** @var array The writers of the core, put back after each case. */
	private static $writers = array();

	protected function setUp(): void {
		self::copy_of( 'leave_copy' );
		$this->media_set_up();
		AB_MCP_Transfer::load();
		SyncRemoveTestEntrance::$asked = array();
		SyncRemoveTestEntrance::$does  = null;
		SyncStructureOutTestEntrance::$kinds     = array( 'menu_item', 'term' );
		SyncStructureOutTestTermWriter::$refuses = null;
		SyncStructureOutTestMenuWriter::$shown   = array();
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncStructureOutTestEntrance::class ) );
		SyncRemoveTestClick::reset();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-engine.php';
		self::$writers = ( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
		foreach ( array( 'menu' => SyncStructureOutTestMenuWriter::class, 'menu_item' => SyncStructureOutTestItemWriter::class, 'term' => SyncStructureOutTestTermWriter::class ) as $kind => $class ) {
			self::assertTrue( \AB_MCP_Sync_Writers::register( $kind, \AB_MCP_Sync_Writers::WHOLE, $class ) );
		}
		register_nav_menus( array( 'haupt' => 'Hauptmenü' ) );
	}

	protected function tearDown(): void {
		unregister_nav_menu( 'haupt' );
		AB_MCP_Sync_Out::admit( null );
		\AB_MCP_Put_Live::admit( null );
		( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->setValue( null, self::$writers );
		AB_MCP_Sync_Pickup::cancel();
		self::copy_of( 'leave_copy' );
		$this->media_tear_down();
	}

	/* ------------------------------------------------------------ helpers */

	/** A helper of PutLiveCopyTest: the copy and its fetching. */
	private static function copy_of( string $helper, ...$args ) {
		return ( new \ReflectionMethod( PutLiveCopyTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A helper of SyncRemoveTest: the live site, the click and its card. */
	private static function live( string $helper, ...$args ) {
		return ( new \ReflectionMethod( SyncRemoveTest::class, $helper ) )->invoke( null, ...$args );
	}

	/** A menu item that names an address, as the menu screen saves it. */
	private static function link( string $title, int $at = 1, int $under = 0 ): array {
		return array( 'menu-item-title' => $title, 'menu-item-url' => 'https://example.org/' . sanitize_title( $title ), 'menu-item-type' => 'custom', 'menu-item-status' => 'publish', 'menu-item-position' => $at, 'menu-item-parent-id' => $under );
	}

	/* -------------------------------------------- a new menu, its position */

	/**
	 * Prüft: a click brings a new menu with an item and gives it the main
	 * position; then a person adds an item of her own to it on the live site.
	 * The first «Undo» gives the position back to the old menu at once, and
	 * leaves the new one with both items, its step open. Once her item is
	 * gone, the same «Undo» takes the menu and its item away. Without her item
	 * the first «Undo» does all of it.
	 * Sonst: the visitors go on seeing the new menu after «Undo», or it stays
	 * for good as one changed since.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	public function testThePositionOfANewMenuGoesBackWithTheFirstUndo( bool $used ): void {
		$old = wp_create_nav_menu( 'Alt' );
		wp_update_nav_menu_item( $old, 0, self::link( 'Kontakt' ) );
		set_theme_mod( 'nav_menu_locations', array( 'haupt' => $old ) );
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		$made  = self::b(
			array(
				array( 'op' => 'nav_menu', 'name' => 'Neu', 'as' => 'menu' ),
				array( 'op' => 'nav_menu_item', 'menu' => '$menu', 'args' => self::link( 'Angebot' ), 'as' => 'item' ),
				array( 'op' => 'theme_mod', 'name' => 'nav_menu_locations', 'value' => array( 'haupt' => '$menu' ) ),
			)
		);
		SyncRemoveTestClick::$also = array( "menu|{$made['menu']}", "menu_item|{$made['item']}" );
		self::copy_of( 'asked' );
		self::copy_of( 'yes' );
		$shown = static function (): int {
			wp_cache_flush();
			return (int) get_nav_menu_locations()['haupt'];
		};
		$new   = (int) wp_get_nav_menu_object( 'Neu' )->term_id;
		self::assertSame( array( $new, array( 'Angebot' ) ), array( $shown(), wp_list_pluck( wp_get_nav_menu_items( $new ), 'title' ) ) );
		$click = self::copy_of( 'click' );
		$own   = $used ? wp_update_nav_menu_item( $new, 0, self::link( 'Von Hand', 2 ) ) : 0;

		self::copy_of( 'undone' );
		self::assertSame( $old, $shown() );
		if ( $used ) {
			self::assertSame( array( 'Angebot', 'Von Hand' ), wp_list_pluck( wp_get_nav_menu_items( $new ), 'title' ) );
			self::assertSame( 0, self::live( 'click_of', $click )['undone'] );
			wp_delete_post( $own, true );
			self::copy_of( 'undone' );
		}
		wp_cache_flush();
		self::assertSame( array( $old, false, array( 'Kontakt' ) ), array( $shown(), wp_get_nav_menu_object( $new ), wp_list_pluck( get_posts( array( 'post_type' => 'nav_menu_item', 'numberposts' => -1 ) ), 'post_title' ) ) );
		self::assertGreaterThan( 0, self::live( 'click_of', $click )['undone'] );
	}

	/* ------------------------------------- out of the live site and back */

	/** A term deleted on the copy as wp-admin does it. */
	private static function deleted_on_copy( int $term, string $taxonomy = 'category' ): void {
		\AB_MCP_IT_Process::calls(
			'b',
			array(
				'calls' => array(
					array( 'call' => 'wp_set_current_user', 'args' => array( (int) \AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'] ), 'as' => 'who' ),
					array( 'call' => 'wp_delete_term', 'args' => array( $term, $taxonomy ), 'as' => 'gone' ),
				),
			)
		);
	}

	/** The entry of a new report for an object of A, by kind and number; for a new one of B its number there. */
	private static function entry_for( array $report, string $kind, $id, string $side = 'live' ): array {
		foreach ( $report['all'] as $entry ) {
			if ( $kind === $entry['kind'] && (string) $id === (string) ( $entry[ $side ]['ref'] ?? '' ) && ( 'live' === $side || 'create' === $entry['action'] ) ) {
				return $entry;
			}
		}
		self::fail( "No entry for $kind $id." );
	}

	/** What a new report says of an object of A: result, action. */
	private static function said_of( string $kind, int $id ): array {
		$entry = self::entry_for( self::report( self::staged() ), $kind, $id );
		return array( $entry['result'], $entry['action'] );
	}

	/** These objects of A, each kind and number, chosen by their entries in one run of the tool to its close: its status. */
	private static function run_of( array ...$of ): array {
		$report = self::report( self::staged() );
		$chosen = array_map( static fn( array $one ): array => self::entry_for( $report, ...$one ), $of );
		$writes = array_filter( $chosen, static fn( array $entry ): bool => 'remove' !== $entry['action'] );
		$args   = array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array_column( $chosen, 'n' ) );
		if ( array() !== $writes ) {
			$args['packages'] = array( self::packed( 'objects', $report['report_hash'], array_map( static fn( array $entry ): array => array( 'kind' => $entry['kind'], 'ref' => $entry['staging']['ref'] ), array_values( $writes ) ) ) );
		}
		$run = (int) self::begun( $args )['run_id'];
		self::finish( $run, 60 );
		return self::run_status( $run );
	}

	/** Every row of A these cases touch, as stored, but the times of a save, and the navigation WordPress makes at the first visit. */
	private static function rows_a(): array {
		global $wpdb;
		$out = array();
		foreach ( array( 'posts' => "post_type NOT IN ( 'revision', 'wp_navigation' ) AND post_status <> 'auto-draft'", 'postmeta' => "meta_key NOT IN ( '_edit_lock', '_wp_old_slug' )", 'terms' => '1 = 1', 'term_taxonomy' => '1 = 1', 'term_relationships' => '1 = 1' ) as $table => $of ) {
			$out[ $table ] = array_map( static fn( array $row ): array => array_diff_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt', 'meta_id' ) ) ), $wpdb->get_results( "SELECT * FROM `{$wpdb->$table}` WHERE $of", ARRAY_A ) ); // phpcs:ignore WordPress.DB
			sort( $out[ $table ] );
		}
		return $out;
	}

	/** The steps of a status that wrote, in their order: kind, number here, state. */
	private static function order_of( array $status ): array {
		return array_map( static fn( array $step ): array => array( $step['parts']['object']['kind'], (int) $step['parts']['object']['live_ref'], $step['state'] ), self::writes( $status ) );
	}

	/**
	 * Prüft, the whole way: a page in the trash of the copy, its menu item and
	 * its category deleted there, in one run: the item goes first, then the
	 * page into the trash, then the category. The way back brings all three
	 * back under their numbers, every row as it was, the category of the page
	 * with its order too.
	 * Sonst: the page stays in the trash for good, as it lost its category
	 * while it lay there.
	 */
	public function testAPageItsMenuItemAndItsCategoryGoInOneRunAndComeBack(): void {
		register_taxonomy_for_object_type( 'category', 'page' );
		$term = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		$page = self::live( 'on_a', 'page', 'angebot', array( 'post_category' => array( $term ) ) );
		wp_set_object_terms( $page, array( $term ), 'category' );
		$menu = wp_create_nav_menu( 'Haupt' );
		$item = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-position' => 1 ) );
		wp_update_nav_menu_item( $menu, 0, self::link( 'Kontakt', 2 ) );
		self::live( 'a_copy' );
		$was = self::rows_a();
		self::live( 'trashed_on_copy', $page );
		self::live( 'emptied_on_copy', $item );
		self::deleted_on_copy( $term );

		$status = self::run_of( array( 'term', $term ), array( 'post', $page ), array( 'menu_item', $item ) );
		self::assertSame( array( array( 'menu_item', $item, 'done' ), array( 'post', $page, 'done' ), array( 'term', $term, 'done' ) ), self::order_of( $status ), (string) wp_json_encode( $status['steps'] ) );
		self::assertSame( 'closed_done', $status['state'] );
		wp_cache_flush();
		self::assertSame( array( null, 'trash', null ), array( get_post( $item ), get_post_status( $page ), get_term( $term ) ) );

		$back = self::back( (int) $status['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], (string) wp_json_encode( $back['steps'] ) );
		self::assertSame( $was, self::rows_a() );
	}

	/**
	 * Prüft: a category deleted on the copy went out of the live site, and the
	 * server ends the request of the way back right after its writer laid the
	 * category in, before the journal says so. The way back goes on with that
	 * step without a page in between, finds the category as it was, and closes
	 * as reverted, row by row. One a person changed in between stays as it is
	 * and is named; so is one that was on a post in the trash, as its rows do
	 * not say whether it is on that post again.
	 * Sonst: «Undo» says that a change could not be undone, though it was; or
	 * it lays the old category over the work of a person; or it says that all
	 * is as before, and the post in the trash lost its category.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, true ) )]
	public function testACategoryThatIsBackAlreadyIsNoFindingWhereTheRequestEndedThen( bool $changed, bool $used = false ): void {
		$term = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		if ( $used ) {
			wp_trash_post( self::live( 'on_a', 'post', 'rabatt', array( 'post_category' => array( $term ) ) ) );
		}
		self::live( 'a_copy' );
		$was = self::rows_a();
		self::deleted_on_copy( $term );
		$run   = (int) self::run_of( array( 'term', $term ) )['run_id'];
		$args  = array( 'action' => 'plan', 'run_id' => $run );
		$plan  = self::gated( 'wp_site_revert', $args );
		$way   = (int) self::gated( 'wp_site_revert', $args + array( 'confirm_token' => $plan['confirm_token'] ) )['run_id'];
		$steps = \AB_MCP_Sync_Run::steps( $way );
		$took  = \AB_MCP_Sync_Run::wrote( \AB_MCP_Sync_Run::get( $way ), $steps[0] );
		$kept  = array_map( static fn( $ref ) => \AB_MCP_Sync_Backup::get( $took['run'], $ref ), $took['record']['parts']['out'] );
		self::assertTrue( \AB_MCP_Sync_Run::update_step( $way, (int) $steps[0]['seq'], array( 'state' => 'begun' ), 'planned' ) );
		self::assertTrue( SyncStructureOutTestTermWriter::take_in( $term, $took['record']['parts'], $kept ) );
		if ( $changed ) {
			wp_update_term( $term, 'category', array( 'name' => 'Von Hand' ) );
		}

		self::assertTrue( \AB_MCP_Sync_Revert::begun_again( $way ) );
		for ( $i = 0; $i < 4 && ! in_array( \AB_MCP_Sync_Run::get( $way )['state'], \AB_MCP_Sync_Schema::CLOSED, true ); $i++ ) {
			$next = self::gated( 'wp_site_revert', array( 'action' => 'next', 'run_id' => $way ) );
			self::assertIsArray( $next, is_wp_error( $next ) ? $next->get_error_message() : '' );
		}
		wp_cache_flush();
		self::assertSame( $changed || $used ? 'closed_findings' : 'closed_reverted', \AB_MCP_Sync_Run::get( $way )['state'], (string) wp_json_encode( \AB_MCP_Sync_Run::steps( $way ) ) );
		self::assertSame( $changed ? 'Von Hand' : 'Aktionen', get_term( $term )->name );
		if ( ! $changed ) {
			self::assertSame( $was, self::rows_a() );
		}
	}

	/** What the plan locks of these objects of A chosen together: by kind and number the key. */
	private static function locked( array $report, array ...$of ): array {
		$args = array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array_map( static fn( array $one ): int => (int) self::entry_for( $report, ...$one )['n'], $of ) );
		\AB_MCP_IT_Edition::pro_for( 'wp_site_push' );
		$plan = \AB_MCP_Sync_Push::plan( $args );
		self::assertFalse( is_wp_error( $plan ) && ! isset( $plan->get_error_data()['locked'] ), is_wp_error( $plan ) ? $plan->get_error_message() : '' );
		$keys = array_column( is_wp_error( $plan ) ? $plan->get_error_data()['locked'] : $plan['locked'], 'key', 'n' );
		return array_map( static fn( int $n ) => $keys[ $n ] ?? null, $args['select'] );
	}

	/** A new menu on A with one item for each of these fields: its number and theirs. */
	private static function menu_a( string $name, array ...$items ): array {
		$menu = wp_create_nav_menu( $name );
		return array( $menu, array_map( static fn( array $item ): int => wp_update_nav_menu_item( $menu, 0, $item ), $items ) );
	}

	/** The fields of an item that names a category. */
	private static function to_term( int $term, int $at ): array {
		return array( 'menu-item-object-id' => $term, 'menu-item-object' => 'category', 'menu-item-type' => 'taxonomy', 'menu-item-status' => 'publish', 'menu-item-position' => $at );
	}

	/**
	 * Prüft: the person removes one menu item on the copy and nothing else: a
	 * run goes with its number alone, without a package of objects, and never
	 * with all=true; the next report has nothing to do for it. Without the
	 * entrance, or with one that takes no menu items yet, the report and the
	 * plan say what they said before.
	 * Sonst: the run asks for a package nobody can make, and the item stays.
	 */
	public function testARunThatOnlyTakesAMenuItemOutNeedsNoPackage(): void {
		list( , list( $item, $stays ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Kontakt', 2 ) );
		self::live( 'a_copy' );
		self::live( 'emptied_on_copy', $item );
		SyncStructureOutTestEntrance::$kinds = array();
		self::assertSame( array( 'deleted_on_staging', 'locked' ), self::said_of( 'menu_item', $item ) );
		AB_MCP_Sync_Out::admit( null );
		$report = self::report( self::staged() );
		self::assertSame( array( '*:delete', 'menu:remove_item' ), array_column( self::entry_for( $report, 'menu_item', $item )['locks'], 'key' ) );
		SyncStructureOutTestEntrance::$kinds = array( 'menu_item' );
		AB_MCP_Sync_Out::admit( SyncStructureOutTestEntrance::class );

		$report = self::report( self::staged() );
		$entry  = self::entry_for( $report, 'menu_item', $item );
		self::assertSame( array( 'remove', false ), array( $entry['action'], isset( $entry['locks'] ) ) );
		$all = \AB_MCP_Sync_Push::plan( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'all' => true, 'select' => array( $entry['n'] ) ) );
		self::assertInstanceOf( \WP_Error::class, $all );
		$status = self::run_of( array( 'menu_item', $item ) );
		self::assertSame( array( 'closed_done', array( array( 'menu_item', $item, 'done' ) ) ), array( $status['state'], self::order_of( $status ) ) );
		self::assertSame( array( null, 'Kontakt' ), array( get_post( $item ), get_post( $stays )->post_title ) );
		self::assertSame( array( 'deleted_both_trash', 'none' ), self::said_of( 'menu_item', $item ) );
	}

	/**
	 * Prüft: a menu deleted on the copy as a whole leaves its items on the live
	 * site, though each has its note.
	 * Sonst: an empty menu stays in the head of the site.
	 */
	public function testTheItemsOfAMenuDeletedAsAWholeStay(): void {
		list( $menu, list( $item ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ) );
		self::live( 'a_copy' );
		self::b( array( array( 'op' => 'delete_nav_menu', 'menu' => $menu ) ) );
		self::assertSame( array( $item ), array_keys( self::notes() ) );
		self::assertSame( array( 'deleted_on_staging', 'locked' ), self::said_of( 'menu_item', $item ) );
	}

	/**
	 * Prüft: with an entrance that takes whole menus, a menu deleted on the copy
	 * and the category only one of its items names go in one run: the menu with
	 * its three items and its position in ONE step, then the category, which
	 * stays without the menu. The next report has nothing to do for any of them.
	 * The way back brings every row back as it was, the category first, and
	 * the position; the report after it leaves the menu, as somebody brought it
	 * back. As long as something here shows the menu, or this site changed or
	 * added an item, all of it stays: in the plan, and in the step where that came
	 * after the plan.
	 * Sonst: an empty menu or loose items stay, or the site loses an item
	 * somebody added since.
	 */
	public function testAMenuDeletedOnTheCopyGoesWithItsItemsInOneStepAndComesBack(): void {
		SyncStructureOutTestEntrance::$kinds = array( 'menu_item', 'term', 'menu' );
		$term = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		list( $menu, $items ) = self::menu_a( 'Haupt', self::to_term( $term, 1 ), self::link( 'Kontakt', 2 ), self::link( 'Partner', 3 ) );
		set_theme_mod( 'nav_menu_locations', array( 'haupt' => $menu ) );
		self::live( 'a_copy' );
		$was = self::rows_a();
		self::calls_b( array( array( 'call' => 'ab_it_menu_deleted', 'args' => array( $menu ), 'as' => 'gone' ) ) );
		self::deleted_on_copy( $term );

		$report = self::report( self::staged() );
		$entry  = self::entry_for( $report, 'menu', $menu );
		self::assertSame( array( 'remove', array_map( 'strval', $items ) ), array( $entry['action'], array_column( $entry['with'] ?? array(), 'live' ) ) );
		self::assertSame( array( 'locked' ), array_values( array_unique( array_map( static fn( int $item ): string => self::entry_for( $report, 'menu_item', $item )['action'], $items ) ) ) );
		self::assertSame( array( 'menu' ), self::locked( $report, array( 'term', $term ) ) );
		self::assertSame( array( null, null ), self::locked( $report, array( 'term', $term ), array( 'menu', $menu ) ) );
		SyncStructureOutTestMenuWriter::$shown = array( array( 'kind' => 'widget', 'subtype' => 'sidebar-1', 'live' => 'nav_menu-2', 'name' => '' ) );
		self::assertSame( array( 'menu', 'shown' ), self::locked( $report, array( 'term', $term ), array( 'menu', $menu ) ) );
		SyncStructureOutTestMenuWriter::$shown = array();

		$select = array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array( (int) $entry['n'] ) );
		$run    = (int) self::begun( $select )['run_id'];
		$added  = wp_update_nav_menu_item( $menu, 0, self::link( 'Neu', 4 ) );
		self::finish( $run, 60 );
		$status = self::run_status( $run );
		self::assertSame( array( array( 'menu', $menu, 'failed' ) ), self::order_of( $status ), (string) wp_json_encode( $status['steps'] ) );
		self::assertStringContainsString( "menu_item $added", (string) wp_json_encode( $status['steps'] ) );
		$entry = self::entry_for( self::report( self::staged() ), 'menu', $menu );
		self::assertSame( array( 'locked', true ), array( $entry['action'], $entry['mixed'] ?? null ) );
		wp_delete_post( $added, true );
		self::assertSame( $was, self::rows_a() );

		$status = self::run_of( array( 'term', $term ), array( 'menu', $menu ) );
		self::assertSame( array( 'closed_done', array( array( 'menu', $menu, 'done' ), array( 'term', $term, 'done' ) ) ), array( $status['state'], self::order_of( $status ) ), (string) wp_json_encode( $status['steps'] ) );
		wp_cache_flush();
		self::assertSame( array( false, array(), 0 ), array( wp_get_nav_menu_object( $menu ), array_filter( $items, 'get_post' ), (int) ( get_nav_menu_locations()['haupt'] ?? 0 ) ) );
		self::assertSame( array( 'deleted_both_trash', 'none' ), self::said_of( 'menu', $menu ) );
		self::assertSame( array( 'deleted_both_trash', 'none' ), self::said_of( 'menu_item', $items[1] ) );

		$back = self::back( (int) $status['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], (string) wp_json_encode( $back['steps'] ) );
		self::assertSame( array( $was, $menu ), array( self::rows_a(), get_nav_menu_locations()['haupt'] ?? null ) );
		$entry = self::entry_for( self::report( self::staged() ), 'menu', $menu );
		self::assertSame( array( 'locked', 'revert', null ), array( $entry['action'], $entry['pair']['origin'] ?? null, $entry['mixed'] ?? null ) );
	}

	/**
	 * Prüft: a category with one under it, both deleted on the copy, a post in
	 * the first and a menu item that names it: the post goes live without the
	 * category, the item and both categories go, the lower one first. One
	 * chosen without what needs it is locked, by the reason. The way back
	 * brings the site back row by row.
	 * Sonst: WordPress moves the lower category up and deletes the item, and
	 * nothing brings that back.
	 */
	public function testACategoryGoesWithWhatHangsOnIt(): void {
		$over  = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		$under = (int) wp_insert_term( 'Sommer', 'category', array( 'slug' => 'sommer', 'parent' => $over ) )['term_id'];
		$post  = self::live( 'on_a', 'post', 'rabatt', array( 'post_category' => array( $over ) ) );
		list( , list( $item ) ) = self::menu_a( 'Haupt', self::to_term( $over, 1 ), self::link( 'Kontakt', 2 ) );
		self::live( 'a_copy' );
		$was = self::rows_a();
		self::deleted_on_copy( $under );
		self::deleted_on_copy( $over );
		$report = self::report( self::staged() );
		self::assertSame( array( 'under' ), self::locked( $report, array( 'term', $over ) ) );
		self::assertSame( array( 'menu', null ), self::locked( $report, array( 'term', $over ), array( 'term', $under ) ) );
		self::assertSame( array( 'used', null, null ), self::locked( $report, array( 'term', $over ), array( 'term', $under ), array( 'menu_item', $item ) ) );

		$status = self::run_of( array( 'term', $over ), array( 'term', $under ), array( 'menu_item', $item ), array( 'post', $post ) );
		self::assertSame( array( array( 'post', $post, 'done' ), array( 'menu_item', $item, 'done' ), array( 'term', $under, 'done' ), array( 'term', $over, 'done' ) ), self::order_of( $status ), (string) wp_json_encode( $status['steps'] ) );
		self::assertSame( 'closed_done', $status['state'] );
		wp_cache_flush();
		self::assertSame( array( 1 ), wp_get_post_categories( $post ) );
		$back = self::back( (int) $status['run_id'] );
		self::assertSame( 'closed_reverted', $back['state'], (string) wp_json_encode( $back['steps'] ) );
		self::assertSame( $was, self::rows_a() );
	}

	/**
	 * Prüft: what the live site has of its own holds what was deleted on the
	 * copy, each by its reason: an item somebody put under a menu item, a post
	 * and a menu item with the category; the default category; a category with
	 * a language; and one changed here since stays by the report. A post that
	 * gets the category after the plan keeps it: the step asks again.
	 * Sonst: a post nobody chose loses its category.
	 */
	public function testWhatTheLiveSiteStillNeedsStays(): void {
		$ids = array();
		foreach ( array( 'mit-beitrag', 'mit-punkt', 'standard', 'sprache', 'geaendert', 'spaeter' ) as $slug ) {
			$ids[ $slug ] = (int) wp_insert_term( $slug, 'category', array( 'slug' => $slug ) )['term_id'];
		}
		$own = self::live( 'on_a', 'post', 'eigener' );
		list( $menu, list( $item ) ) = self::menu_a( 'Haupt', self::link( 'Oben' ), self::link( 'Bleibt', 2 ) );
		self::live( 'a_copy' );
		self::live( 'emptied_on_copy', $item );
		foreach ( $ids as $id ) {
			self::deleted_on_copy( $id );
		}
		wp_update_nav_menu_item( $menu, 0, self::link( 'Neu darunter', 3, $item ) );
		wp_update_nav_menu_item( $menu, 0, self::to_term( $ids['mit-punkt'], 4 ) );
		wp_set_post_categories( $own, array( $ids['mit-beitrag'] ) );
		wp_update_term( $ids['geaendert'], 'category', array( 'name' => 'Umbenannt' ) );
		update_option( 'default_category', $ids['standard'] );
		register_taxonomy( 'term_language', array( 'term' ), array( 'public' => false ) );
		try {
			wp_set_object_terms( $ids['sprache'], array( (int) wp_insert_term( 'Deutsch', 'term_language', array( 'slug' => 'pll_de' ) )['term_id'] ), 'term_language' );
			$report = self::report( self::staged() );
			$terms  = array_diff_key( $ids, array( 'geaendert' => 0, 'sprache' => 0 ) );
			self::assertSame( array( 'under', 'used', 'menu', 'default', null ), self::locked( $report, array( 'menu_item', $item ), ...array_map( static fn( int $id ): array => array( 'term', $id ), array_values( $terms ) ) ) );
			self::assertSame( 'language', AB_MCP_Sync_Out::holds( 'term', 'category', $ids['sprache'] )['key'] );
			self::assertSame( 'keep', self::entry_for( $report, 'term', $ids['geaendert'] )['action'] );
		} finally {
			unregister_taxonomy( 'term_language' );
			update_option( 'default_category', 1 );
		}
		$run = (int) self::begun( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array( self::entry_for( $report, 'term', $ids['spaeter'] )['n'] ) ) )['run_id'];
		wp_set_post_categories( $own, array( $ids['spaeter'] ) );
		self::finish( $run );
		$step = self::writes( self::run_status( $run ) )[0];
		self::assertSame( array( 'failed', "Not written: Something that stays on this site still needs it (post $own), so it is not taken out." ), array( $step['state'], $step['result']['message'] ) );
		self::assertSame( array( $ids['spaeter'] ), wp_get_post_categories( $own ) );
	}

	/* -------------------------------- the way back, always two runs together */

	/** What the last way back of a run says of an object: state and sentence. */
	private static function back_said( array $back, string $kind ): array {
		foreach ( \AB_MCP_Sync_Run::steps( (int) $back['run_id'] ) as $step ) {
			$took = 'revert' === $step['op'] ? \AB_MCP_Sync_Run::wrote( \AB_MCP_Sync_Run::get( (int) $back['run_id'] ), $step ) : null;
			if ( is_array( $took ) && $kind === $took['record']['parts']['object']['kind'] ) {
				return array( $step['state'], $step['result']['message'] );
			}
		}
		self::fail( 'No step.' );
	}

	/**
	 * Prüft: a run renames a menu item, or makes it, a later one takes it out.
	 * The way back of the first, asked for first, leaves it out, says that a
	 * later run took it out, and stays open. That of the later run brings it
	 * back as the first left it, under its number; then that of the first
	 * brings the old name back, or takes the new item away. In the order of
	 * «Undo» it is the same. What was brought back stays: no later report
	 * offers it again, after both ways back either.
	 * Sonst: the item comes back under the later run, or never; or the next
	 * click takes away what «Undo» brought back.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( false, false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true, true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true, false ) )]
	public function testAMenuItemOfTwoRunsComesBackRunByRun( bool $made, bool $first_first ): void {
		list( $menu, list( $item ) ) = self::menu_a( 'Haupt', self::link( 'Alt' ) );
		self::live( 'a_copy' );
		$was   = self::rows_a();
		$there = self::b( array( array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => self::link( 'Neu', $made ? 2 : 1 ), 'as' => 'item' ) + ( $made ? array() : array( 'item' => $item ) ) ) )['item'];
		$first = self::run_of( array( 'menu_item', $there, $made ? 'staging' : 'live' ) );
		self::assertSame( 'closed_done', $first['state'], (string) wp_json_encode( $first['steps'] ) );
		$id   = self::order_of( $first )[0][1];
		$then = self::rows_a();
		self::live( 'emptied_on_copy', $there );
		$second = self::run_of( array( 'menu_item', $id ) );
		self::assertSame( array( 'closed_done', null ), array( $second['state'], get_post( $id ) ) );
		if ( $first_first ) {
			self::assertSame( array( 'skipped', 'A later run took it out of this site, so this way back leaves it as it is. Take the later run back first, then this one again.' ), self::back_said( self::back( (int) $first['run_id'] ), 'menu_item' ) );
			self::assertNull( get_post( $id ) );
		}
		self::assertSame( 'closed_reverted', self::back( (int) $second['run_id'] )['state'] );
		self::assertSame( $then, self::rows_a() );
		self::assertSame( array( 'deleted_on_staging', 'locked' ), self::said_of( 'menu_item', $id ) );
		self::assertSame( 'closed_reverted', self::back( (int) $first['run_id'] )['state'] );
		self::assertSame( $was, self::rows_a() );
		if ( ! $made ) {
			self::assertSame( array( 'deleted_on_staging', 'locked' ), self::said_of( 'menu_item', $id ) );
		}
	}

	/**
	 * Prüft: a run makes a category and a post in it, a later one takes the
	 * category out, which the post lost on the copy. The way back of the later
	 * run brings the category back and gives it to the post; that of the first
	 * lays the post into the trash and takes the category out.
	 * Sonst: the post comes back without its category.
	 */
	public function testACategoryAndAPostOfTwoRunsGoBackRunByRun(): void {
		self::live( 'a_copy' );
		$term = self::b( array( array( 'op' => 'insert_term', 'name' => 'Neues', 'taxonomy' => 'category', 'args' => array( 'slug' => 'neues' ), 'as' => 'term' ) ) )['term'];
		$post = self::on_b( self::args( 'post', 'aktion', 'Neu.', array( 'post_category' => array( $term ) ) ) );
		$first = self::run_of( array( 'term', $term, 'staging' ), array( 'post', $post, 'staging' ) );
		self::assertSame( 'closed_done', $first['state'], (string) wp_json_encode( $first['steps'] ) );
		$cat  = (int) get_term_by( 'slug', 'neues', 'category' )->term_id;
		$page = get_page_by_path( 'aktion', OBJECT, 'post' )->ID;
		$then = self::rows_a();
		self::deleted_on_copy( $term );
		$second = self::run_of( array( 'term', $cat ), array( 'post', $page ) );
		self::assertSame( 'closed_done', $second['state'], (string) wp_json_encode( $second['steps'] ) );
		wp_cache_flush();
		self::assertSame( array( null, array( 1 ) ), array( get_term( $cat ), wp_get_post_categories( $page ) ) );
		self::assertSame( 'closed_reverted', self::back( (int) $second['run_id'] )['state'] );
		self::assertSame( $then, self::rows_a() );
		self::assertSame( 'closed_reverted', self::back( (int) $first['run_id'] )['state'] );
		wp_cache_flush();
		self::assertSame( array( null, 'trash' ), array( get_term( $cat ), get_post_status( $page ) ) );
	}

	/**
	 * Prüft: a page in the trash and a post the run changed both had the
	 * category it took out, and a menu item named it. The category cannot come
	 * back, as another one has its address: its step stays open, and so do
	 * those of the three, which say what they wait for. Once the address is
	 * free, one more way back brings all of it back row by row.
	 * Sonst: the three count as brought back or as changed by a person, and
	 * never get their category again.
	 */
	public function testWhatNeedsACategoryThatIsNotBackWaitsForIt(): void {
		$term  = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		$trash = self::live( 'on_a', 'post', 'alt', array( 'post_category' => array( $term ) ) );
		$post  = self::live( 'on_a', 'post', 'rabatt', array( 'post_category' => array( $term ) ) );
		list( , list( $item ) ) = self::menu_a( 'Haupt', self::to_term( $term, 1 ), self::link( 'Kontakt', 2 ) );
		self::live( 'a_copy' );
		$was = self::rows_a();
		self::live( 'trashed_on_copy', $trash );
		self::deleted_on_copy( $term );
		$status = self::run_of( array( 'term', $term ), array( 'post', $trash ), array( 'post', $post ), array( 'menu_item', $item ) );
		self::assertSame( 'closed_done', $status['state'], (string) wp_json_encode( $status['steps'] ) );
		$gone = self::rows_a();

		SyncStructureOutTestTermWriter::$refuses = 'Its address is taken by another one.';
		$back = self::back( (int) $status['run_id'] );
		self::assertSame( $gone, self::rows_a() );
		$steps = array_values( array_filter( $back['steps'], static fn( array $step ): bool => 'revert' === $step['op'] ) );
		self::assertSame( array_fill( 0, 4, array( 'failed', true ) ), array_map( static fn( array $step ): array => array( $step['state'], $step['result']['again'] ?? null ), $steps ), (string) wp_json_encode( $steps ) );
		self::assertSame( "Not written: It needs the term $term, which a run took out of this site and which is not back yet, so it stays as it is. Once that one is back, plan the way back again.", self::back_said( $back, 'menu_item' )[1] );

		SyncStructureOutTestTermWriter::$refuses = null;
		self::assertSame( 'closed_reverted', self::back( (int) $status['run_id'] )['state'] );
		self::assertSame( $was, self::rows_a() );
	}

	/* --------------------------------- what of a menu or an area goes on */

	/** The widgets of both areas of A: two text widgets that say the same and one more, the second area empty. */
	private static function widgets_a(): void {
		update_option( 'widget_text', array( 2 => array( 'title' => 'Zeiten', 'text' => 'Mo bis Fr.' ), 3 => array( 'title' => 'Zeiten', 'text' => 'Mo bis Fr.' ), 4 => array( 'title' => 'Hallo', 'text' => 'Willkommen.' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-2', 'text-3', 'text-4' ), 'sidebar-2' => array(), 'array_version' => 3 ) );
	}

	/** Calls of support/widget-ways.php in a process of the copy as its administrator: what the last one gave. */
	private static function widgets_b( string $call, ...$args ) {
		$who = array( 'call' => 'wp_set_current_user', 'args' => array( (int) \AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'] ), 'as' => 'who' );
		return \AB_MCP_IT_Process::calls( 'b', array( 'calls' => array( $who, array( 'call' => $call, 'args' => $args, 'as' => 'gave' ) ), 'require' => array( __DIR__ . '/support/widget-ways.php' ) ) )['results']['gave'];
	}

	/** What a new report says of an area of A: result, action, the keys of its locks. */
	private static function area_said( string $area = 'sidebar-1' ): array {
		foreach ( self::report( self::staged() )['all'] as $entry ) {
			if ( 'widget_area' === $entry['kind'] && $area === ( $entry['live']['ref'] ?? null ) ) {
				return array( $entry['result'], $entry['action'], array_column( $entry['locks'] ?? array(), 'key' ) );
			}
		}
		self::fail( "No entry for $area." );
	}

	/**
	 * Prüft: a person takes one of two widgets that say the same out of its
	 * area on the copy, on the classic screen, in the block editor for widgets
	 * and in the Customizer with widget forms and with blocks: WordPress
	 * deletes it, or lays it with the inactive ones, at once or at the next
	 * visit. Each way the area goes, before that visit and after it, where the
	 * entrance takes widgets; without it the area stays whole as before.
	 * Sonst: a way of WordPress keeps the area on the copy for good.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'screen', false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'editor', false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'customizer', true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'customizer-blocks', true ) )]
	public function testAWidgetGoesOutOfItsAreaByEveryWayAPersonRemovesIt( string $way, bool $kept ): void {
		self::widgets_a();
		self::live( 'a_copy' );
		self::assertSame( array(), self::widgets_b( 'ab_it_widget_without', $way, 'sidebar-1', 'text-3' ) );
		self::assertSame( array( 'changed_on_staging', 'locked', array( 'widget_area:remove_instance' ) ), self::area_said() );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		self::assertSame( array( 'changed_on_staging', 'take_over', array() ), self::area_said() );
		list( $lists, $texts ) = self::widgets_b( 'ab_it_widgets_visited' );
		self::assertSame( array( array( 'text-2', 'text-4' ), array(), $kept, $kept ), array( array_values( $lists['sidebar-1'] ), $lists['sidebar-2'], in_array( 'text-3', $lists['wp_inactive_widgets'], true ), in_array( 3, $texts, true ) ) );
		self::assertSame( array( 'changed_on_staging', 'take_over', array() ), self::area_said() );
	}

	/**
	 * Prüft: a run with all=true leaves out an area a widget was removed from
	 * on the copy and says why, also where select names it beside all=true;
	 * named by its number alone it is not left out for that. An area whose
	 * widget only says something else goes with all=true as before.
	 * Sonst: whoever takes everything over loses a widget without having
	 * chosen it.
	 */
	public function testAnAreaAWidgetWasRemovedFromGoesOnlyByItsNumber(): void {
		self::widgets_a();
		self::live( 'a_copy' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		$verdict = static function ( bool $all, bool $named ): string {
			$entry = self::entry_for( self::report( self::staged() ), 'widget_area', 'sidebar-1' );
			self::assertSame( 'take_over', $entry['action'] );
			return (string) ( new \ReflectionMethod( \AB_MCP_Sync_Push::class, 'verdict' ) )->invoke( null, $entry, null, false, $all, $named )['locked']['reason'];
		};
		$no_writer = 'The kind widget_area is not written by a run of this version.';
		self::b( array( array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => array( 4 => array( 'title' => 'Hallo', 'text' => 'Neu.' ) ) + get_option( 'widget_text' ) ) ) );
		self::assertSame( $no_writer, $verdict( true, false ) );
		self::areas_b( array( 'text-2', 'text-4' ), array() );
		$why = 'A widget removed from it on staging would be taken out of it on this site as well, so it goes only where select names its entry by its number, never with all=true.';
		self::assertSame( array( $why, $why, $no_writer ), array( $verdict( true, false ), $verdict( true, true ), $verdict( false, true ) ) );
	}

	/**
	 * Prüft: the preview of a run that writes an area a widget was removed from
	 * on the copy, chosen by its number, says at its end that this widget goes
	 * out of it here as well and that the way back brings it back. Of an area
	 * whose widget only says something else it says the rest alone, as before.
	 * Sonst: the person confirms that nothing is deleted, and a widget goes.
	 */
	public function testThePreviewOfAnAreaSaysThatAWidgetGoesOutOfIt(): void {
		self::widgets_a();
		self::live( 'a_copy' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		self::assertTrue( \AB_MCP_Sync_Writers::register( 'widget_area', \AB_MCP_Sync_Writers::WHOLE, SyncStructureOutTestAreaWriter::class ) );
		$effect = static function (): string {
			$report = self::report( self::staged() );
			$entry  = self::entry_for( $report, 'widget_area', 'sidebar-1' );
			\AB_MCP_IT_Edition::pro_for( 'wp_site_push' );
			$plan   = \AB_MCP_Sync_Push::plan( array( 'action' => 'plan', 'report_id' => $report['report_id'], 'select' => array( $entry['n'] ), 'packages' => array( self::packed( 'objects', $report['report_hash'], array( array( 'kind' => 'widget_area', 'ref' => 'sidebar-1' ) ) ) ) ) );
			self::assertIsArray( $plan, is_wp_error( $plan ) ? $plan->get_error_message() : '' );
			$shown = \AB_MCP_Sync_Push::shown( $plan );
			self::assertSame( array( 1, array() ), array( $shown['objects'], $shown['locked'] ) );
			return $shown['effect'];
		};
		self::b( array( array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => array( 4 => array( 'title' => 'Hallo', 'text' => 'Neu.' ) ) + get_option( 'widget_text' ) ) ) );
		$before = $effect();
		self::assertStringNotContainsString( \AB_MCP_Sync_Decision::WIDGET_OUT, $before );
		self::areas_b( array( 'text-2', 'text-4' ), array() );
		self::assertSame( $before . ' ' . \AB_MCP_Sync_Decision::WIDGET_OUT, $effect() );
	}

	/**
	 * Prüft: one widget removed on the copy and another of the same area
	 * dragged into the other one: the area they left stays whole, with the
	 * entrance as without.
	 * Sonst: the widget dragged stands in both areas of the live site, or in
	 * none.
	 */
	public function testAnAreaAWidgetWasDraggedOutOfStaysWhole(): void {
		self::widgets_a();
		self::live( 'a_copy' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		self::b( array( array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => array( 'text-3' ), 'sidebar-1' => array( 'text-2' ), 'sidebar-2' => array( 'text-4' ), 'array_version' => 3 ) ) ) );
		self::assertSame( array( 'changed_on_staging', 'locked', array( 'widget_area:remove_instance' ) ), self::area_said() );
	}

	/**
	 * Prüft: a widget deleted on the copy and a new one put into the other
	 * area, to which WordPress gives the number of the deleted one: both areas
	 * go, and the report says which widget is new under an old number. With the
	 * settings of the one here it is that one, dragged: the area it left stays.
	 * Where the other site is of an older version, the lines of the copy have
	 * no hash of a widget, and both areas stay as before, each counted: an
	 * older live site does not order it, an older copy does not send it.
	 * Sonst: red at 9d4be283, both changes stay on the copy for good.
	 */
	public function testANewWidgetUnderTheNumberOfADeletedOneIsNoneThatWasDragged(): void {
		self::widgets_a();
		self::live( 'a_copy' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		self::assertSame( array(), self::widgets_b( 'ab_it_widget_without', 'editor', 'sidebar-1', 'text-4' ) );
		self::assertSame( 'text-4', self::widgets_b( 'ab_it_widget_new', 'sidebar-2', 'Neu', 'Ab Mai offen.' ) );
		$says = static function ( bool $sent = true ): array {
			self::copy_of( 'fetched', new PutLiveCopyFetcher( $sent ) );
			$source = (string) \AB_MCP_Sync_Anchor::active()['source_id'];
			$found  = \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Report::find( (string) AB_MCP_Transfer::entrance( $source )['report']['report_id'], $source ) );
			$out    = array();
			$lines  = array_filter( \AB_MCP_Staging_Gate::as_person( static fn() => \AB_MCP_Sync_Report::packages( $found['head']['packages'] ) )['lines'], static fn( array $line ): bool => 'widget_area' === $line['kind'] );
			self::assertCount( $sent ? count( $lines ) : 0, array_column( $lines, 'widgets' ) );
			self::assertNotSame( array(), $lines );
			foreach ( $found['index']['parts'] as $part ) {
				foreach ( \AB_MCP_Sync_Proposal::read_part( $found['gid'], $part ) as $entry ) {
					if ( 'widget_area' === $entry['kind'] && AB_MCP_Transfer::stayed( $entry ) > 0 ) {
						$out[ $entry['live']['ref'] ] = array( $entry['action'], $entry['gone'] ?? array(), $entry['anew'] ?? array() );
					}
				}
			}
			ksort( $out );
			return $out;
		};
		self::assertSame( array( 'sidebar-1' => array( 'take_over', array( 'text-4' ), array() ), 'sidebar-2' => array( 'take_over', array(), array( 'text-4' ) ) ), $says() );
		$before = array( 'sidebar-1' => array( 'locked', array(), array() ), 'sidebar-2' => array( 'take_over', array(), array() ) );
		self::assertSame( $before, $says( false ), 'Without the hashes: as a widget that was dragged.' );
		self::b( array( array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => get_option( 'widget_text' ) ) ) );
		self::assertSame( $before, $says(), 'The same settings: dragged.' );
	}

	/**
	 * Prüft: a menu item gone on the copy without a note (before it was
	 * connected, or by an older AlphaBridge) stays on the live site, and the
	 * item beside it that was renamed goes there; both ways the menu keeps its
	 * other items. Without the entrance the whole menu stays, as before.
	 * Sonst: one removed item keeps every other change of its menu away.
	 */
	public function testTheOtherItemsOfAMenuGoWhereOneIsGone(): void {
		list( $menu, list( $gone, $named ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Kontakt', 2 ) );
		self::live( 'a_copy' );
		self::calls_b( array( array( 'call' => 'wp_delete_post', 'args' => array( $gone, true ), 'as' => 'gone' ) ), false );
		self::assertSame( array(), self::notes() );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $named, 'post_title' => 'Schreib uns' ) ) ) );
		SyncStructureOutTestEntrance::$kinds = array();
		self::assertSame( array( array( 'deleted_on_staging', 'locked' ), array( 'changed_on_staging', 'locked' ) ), array( self::said_of( 'menu_item', $gone ), self::said_of( 'menu_item', $named ) ) );
		SyncStructureOutTestEntrance::$kinds = array( 'menu_item' );
		self::assertSame( array( 'deleted_on_staging', 'locked' ), self::said_of( 'menu_item', $gone ) );
		$status = self::run_of( array( 'menu_item', $named ) );
		self::assertSame( array( 'closed_done', array( array( 'menu_item', $named, 'done' ) ) ), array( $status['state'], self::order_of( $status ) ), (string) wp_json_encode( $status['steps'] ) );
		wp_cache_flush();
		self::assertSame( array( 'Aktion', 'Schreib uns' ), array_column( wp_get_nav_menu_items( $menu ), 'title' ) );
	}

	/* ------------------------------ what the question and the list say */

	/** The sentences of why something without a trash stays on the live site. */
	private const STAYS = array(
		'edited'  => 'Stays on the live site, because it was changed there after you made the copy. To remove it, delete it there yourself.',
		'above'   => 'Stays on the live site, because something there is still under it. To remove it, delete it there yourself.',
		'back'    => 'Stays on the live site, because Undo brought it back there. To remove it, delete it there yourself.',
		'other'   => 'Stays on the live site. To remove it, delete it there yourself.',
		'used'    => 'Stays on the live site, because posts there still use it. To remove it, delete it on the live site yourself.',
		'linked'  => 'Stays on the live site, because a menu there still links to it. Remove that menu item there, then click Put this state live again.',
		'default' => 'Stays on the live site, because it is the default category there. On the live site, choose another one under Settings → Writing, then click Put this state live again.',
		'removed' => 'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.',
		'held'    => 'Stays on the live site with this click, because its menu stays there as it is until the new menu or theme of the copy goes live.',
		'link'    => 'Stays on the live site with this click, because a menu there links to it, and that menu stays as it is until the new menu or theme of the copy goes live.',
	);

	/** The question of the card: how many it says go and stay, the names of those that go, and by its sentence the names of those that stay. */
	private static function asks(): array {
		$doc = new \DOMDocument();
		$doc->loadHTML( '<!doctype html><meta charset="utf-8"><body>' . \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), LIBXML_NOERROR | LIBXML_NOWARNING );
		$x   = new \DOMXPath( $doc );
		foreach ( iterator_to_array( $x->query( '//a[contains(@class, "ab-btn")]' ) ) as $button ) {
			$button->parentNode->removeChild( $button );
		}
		$out = array( 'goes' => 0, 'stay' => 0, 'names' => array(), 'stays' => array() );
		foreach ( $x->query( '//div[contains(@class, "ab-ready__ask")]//ul[contains(@class, "list-of-stays")]' ) as $list ) {
			$names = array_map( static fn( $li ): string => trim( $li->textContent ), iterator_to_array( $x->query( './li', $list ) ) );
			sort( $names );
			$head = trim( $x->query( './preceding-sibling::p[1]', $list )->item( 0 )->textContent );
			if ( str_ends_with( $head, 'Pages, posts and other entries go to the trash there.' ) ) {
				$out['goes']  = (int) $head;
				$out['names'] = $names;
			} else {
				$out['stays'][ $head ] = $names;
			}
		}
		foreach ( $x->query( '//div[contains(@class, "ab-ready__ask")]/p' ) as $p ) {
			$out['stay'] = str_ends_with( trim( $p->textContent ), 'The list below says why.' ) ? (int) trim( $p->textContent ) : $out['stay'];
		}
		ksort( $out['stays'] );
		return $out;
	}

	/** The list «Stayed on the copy» of what was deleted there: by its sentence the names. */
	private static function listed_out(): array {
		return self::live( 'out_list' );
	}

	/** Titles of the items of a menu of A, past every cache. */
	private static function titles_of( int $menu ): array {
		wp_cache_flush();
		return wp_list_pluck( (array) wp_get_nav_menu_items( $menu ), 'title' );
	}

	/**
	 * Prüft, the whole way of a person: a menu item, a category two posts have
	 * and a tag deleted on the copy, another item renamed there. The question
	 * counts and names the three, each the way to it, and nothing that stays;
	 * «Yes» takes them out of the live site, both posts lose the category, the
	 * other item has its new name; «Undo» brings all of it back. The next
	 * click names the three as what stays, as «Undo» brought them back, in the
	 * question and in the list, and takes none of them.
	 * Sonst: something disappears nobody read the name of, or it goes again
	 * right after the person took it back.
	 */
	public function testTheQuestionNamesTheMenuItemTheCategoryAndTheTagThatGo(): void {
		list( $menu, list( $gone, $named ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Kontakt', 2 ) );
		$term  = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		$tag   = (int) wp_insert_term( 'Sommer', 'post_tag', array( 'slug' => 'sommer' ) )['term_id'];
		$posts = array( self::live( 'on_a', 'post', 'eins' ), self::live( 'on_a', 'post', 'zwei' ) );
		foreach ( $posts as $post ) {
			wp_set_object_terms( $post, array( $term ), 'category' );
		}
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		$was = self::rows_a();
		self::live( 'emptied_on_copy', $gone );
		self::deleted_on_copy( $term );
		self::deleted_on_copy( $tag, 'post_tag' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $named, 'post_title' => 'Schreib uns' ) ) ) );
		SyncRemoveTestClick::$also = array( "menu_item|$named" );

		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] );
		$three = array( 'Tag “Sommer”', 'category “Aktionen”', 'menu item “Aktion”' );
		self::assertSame( array( 'goes' => 3, 'stay' => 0, 'names' => $three, 'stays' => array() ), self::asks() );
		self::assertSame( array( "menu_item|$gone", "term|$term", "term|$tag" ), self::live( 'trash_keys' ) );
		self::assertSame( array( 'Tag “Sommer”' => get_edit_term_link( $tag, 'post_tag' ), 'category “Aktionen”' => get_edit_term_link( $term, 'category' ), 'menu item “Aktion”' => admin_url( "nav-menus.php?action=edit&menu=$menu" ) ), self::sorted_keys( self::live( 'question' )[1] ) );
		self::assertSame( array(), self::listed_out() );

		self::assertSame( 'Live. Your visitors see it now.', self::copy_of( 'yes' ) );
		self::assertSame( array( array( 'Schreib uns' ), null, null ), array( self::titles_of( $menu ), get_term( $term ), get_term( $tag ) ) );
		self::assertSame( array( false, false ), array_map( static fn( int $post ): bool => has_category( 'aktionen', $post ), $posts ) );
		self::copy_of( 'undone' );
		self::assertSame( $was, self::rows_a() );

		self::copy_of( 'asked' );
		self::assertSame( array( 'goes' => 0, 'stay' => 3, 'names' => array(), 'stays' => array( self::STAYS['back'] => $three ) ), self::asks() );
		self::assertSame( array( self::STAYS['back'] => $three ), self::listed_out() );
		self::copy_of( 'yes' );
		self::assertSame( array( array( 'Aktion', 'Schreib uns' ), 'Aktionen', 'Sommer' ), array( self::titles_of( $menu ), get_term( $term )->name, get_term( $tag )->name ) );
	}

	/**
	 * Prüft: a person takes two items out of a menu on the copy and deletes a
	 * tag, and the entrance holds one of the items and the tag back. The
	 * question counts and names the other item alone as what goes, and these as
	 * what stays, each once: of the item, that its menu stays as it is, of the
	 * tag, that such a menu links to it, and no word of deleting either; so
	 * does the list. «Yes» takes out what the
	 * question named.
	 * Sonst: the question announces a deletion the click does not make, or a
	 * person empties the navigation of the live site by hand.
	 */
	public function testWhatTheEntranceHoldsBackIsNotAnnouncedAsDeleted(): void {
		list( $menu, list( $gone, $kept ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Kontakt', 2 ), self::link( 'Bleibt', 3 ) );
		$tag = (int) wp_insert_term( 'Sommer', 'post_tag', array( 'slug' => 'sommer' ) )['term_id'];
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		self::live( 'emptied_on_copy', $gone, $kept );
		self::deleted_on_copy( $tag, 'post_tag' );
		SyncRemoveTestClick::$keeps = array( "menu_item|$kept", 'menu_item|0', "term|$tag" );
		$stays = array( self::STAYS['held'] => array( 'menu item “Kontakt”' ), self::STAYS['link'] => array( 'Tag “Sommer”' ) );
		ksort( $stays );

		self::copy_of( 'asked' );
		self::assertSame( array( 'goes' => 1, 'stay' => 2, 'names' => array( 'menu item “Aktion”' ), 'stays' => $stays ), self::asks() );
		self::assertSame( array( "menu_item|$gone" ), self::live( 'trash_keys' ) );
		self::assertSame( $stays, self::sorted_keys( self::listed_out() ) );
		self::copy_of( 'yes' );
		self::assertSame( array( array( 'Kontakt', 'Bleibt' ), 'Sommer', $stays ), array( self::titles_of( $menu ), get_term( $tag )->name, self::sorted_keys( self::listed_out() ) ) );
	}

	private static function sorted_keys( array $by ): array {
		ksort( $by );
		return $by;
	}

	/**
	 * Prüft: everything deleted on the copy that stays is counted and named
	 * under its reason, in the question as in the list: changed on the live
	 * site; an item that has one under it only the live site has; a category
	 * only a post of the live site has, or that a menu item there names; the
	 * default one, with the way to another one; an item and a category without
	 * a note. An item whose
	 * sub-item the copy moved up goes, and so does a category whose post the
	 * click changes. A menu deleted as a whole stands in the list alone, once.
	 * Once the link is gone, the next click takes that category, and so it does
	 * with the default one once another is chosen there.
	 * Sonst: the person confirms something she did not read, or looks for a
	 * reason in vain, or is told to delete what WordPress does not let her.
	 */
	public function testTheQuestionSaysOfEverythingThatStaysWhy(): void {
		list( $menu, list( $edited, $above, $parent, $child, $no_note, $last ) ) = self::menu_a( 'Haupt', self::link( 'Geändert' ), self::link( 'Oben', 2 ), self::link( 'Geht', 3 ), self::link( 'Rückt auf', 4 ), self::link( 'Ohne Vermerk', 5 ), self::link( 'Bleibt', 6 ) );
		update_post_meta( $child, '_menu_item_menu_item_parent', (string) $parent );
		list( $whole, list( $in_whole ) ) = self::menu_a( 'Fuss', self::link( 'Impressum' ) );
		$ids = array();
		foreach ( array( 'Umbenannt', 'Gebraucht', 'Verlinkt', 'Standard', 'Unbekannt', 'Frei' ) as $name ) {
			$ids[ $name ] = (int) wp_insert_term( $name, 'category', array( 'slug' => strtolower( $name ) ) )['term_id'];
		}
		$post = self::live( 'on_a', 'post', 'eins' );
		wp_set_object_terms( $post, array( $ids['Frei'] ), 'category' );
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		self::live( 'emptied_on_copy', $edited, $above, $parent );
		self::b( array( array( 'op' => 'update_meta', 'post' => $child, 'key' => '_menu_item_menu_item_parent', 'value' => '0' ), array( 'op' => 'delete_nav_menu', 'menu' => $whole ) ) );
		self::calls_b( array( array( 'call' => 'wp_delete_post', 'args' => array( $no_note, true ), 'as' => 'one' ), array( 'call' => 'wp_delete_term', 'args' => array( $ids['Unbekannt'], 'category' ), 'as' => 'two' ) ), false );
		foreach ( array_diff_key( $ids, array( 'Unbekannt' => 0 ) ) as $id ) {
			self::deleted_on_copy( $id );
		}
		wp_update_post( array( 'ID' => $edited, 'post_title' => 'Von Hand geändert' ) );
		wp_update_term( $ids['Umbenannt'], 'category', array( 'description' => 'Von Hand.' ) );
		wp_update_nav_menu_item( $menu, 0, self::link( 'Nur hier', 7, $above ) );
		wp_set_object_terms( self::live( 'on_a', 'post', 'nur-hier' ), array( $ids['Gebraucht'] ), 'category' );
		$link = wp_update_nav_menu_item( $menu, 0, self::to_term( $ids['Verlinkt'], 8 ) );
		update_option( 'default_category', $ids['Standard'] );
		SyncRemoveTestClick::$also = array( "menu_item|$child" );

		self::copy_of( 'asked' );
		$stays = array(
			self::STAYS['edited']  => array( 'category “Umbenannt”', 'menu item “Von Hand geändert”' ),
			self::STAYS['above']   => array( 'menu item “Oben”' ),
			self::STAYS['used']    => array( 'category “Gebraucht”' ),
			self::STAYS['linked']  => array( 'category “Verlinkt”' ),
			self::STAYS['default'] => array( 'category “Standard”' ),
			self::STAYS['removed'] => array( 'menu item “Ohne Vermerk”' ),
			self::STAYS['other']   => array( 'category “Unbekannt”' ),
		);
		ksort( $stays );
		self::assertSame( array( 'goes' => 2, 'stay' => 8, 'names' => array( 'category “Frei”', 'menu item “Geht”' ), 'stays' => $stays ), self::asks() );
		$list = $stays;
		$list[ self::STAYS['removed'] ] = array( 'menu “Fuss”', 'menu “Haupt”, menu item “Ohne Vermerk”' );
		self::assertSame( $list, self::listed_out() );

		self::copy_of( 'yes' );
		self::assertSame( array( 'Von Hand geändert', 'Oben', 'Rückt auf', 'Ohne Vermerk', 'Bleibt', 'Nur hier', 'Verlinkt' ), self::titles_of( $menu ) );
		self::assertSame( array( false, array( 'Impressum' ) ), array( term_exists( $ids['Frei'], 'category' ) !== null, self::titles_of( $whole ) ) );
		wp_delete_post( $link, true );
		$next = 'This is removed from the live site with the next click on Put this state live.';
		self::assertSame( array( 'category “Verlinkt”' ), self::listed_out()[ $next ] ?? null );
		update_option( 'default_category', 1 );
		$both = array( 'category “Standard”', 'category “Verlinkt”' );
		self::assertSame( array( $both, false ), array( self::listed_out()[ $next ] ?? null, isset( self::listed_out()[ self::STAYS['default'] ] ) ) );
		self::copy_of( 'asked' );
		self::assertSame( $both, self::asks()['names'] );
	}

	/**
	 * Prüft: the default category and the one for posts by mail, which WordPress
	 * sets to the same one at the start, are the same on both sites. On the
	 * copy a person chooses another default category and deletes the former one.
	 * The first click brings the setting and leaves the category, with the
	 * sentence of the default one; the next click takes it out, as WordPress
	 * lets her delete it now, and «Undo» brings it back.
	 * Sonst: the setting for posts by mail holds it for good, and the sentence
	 * asks for what the person did already.
	 */
	public function testTheFormerDefaultCategoryGoesOnceAnotherOneIsTheDefault(): void {
		list( $old, $new ) = array_map( static fn( string $name ): int => (int) wp_insert_term( $name, 'category' )['term_id'], array( 'Allgemeines', 'Aktuelles' ) );
		$both = array( 'default_category', 'default_email_category' );
		foreach ( $both as $name ) {
			update_option( $name, $old );
		}
		self::live( 'a_copy' );
		self::live( 'with_the_settings' );
		SyncRemoveTestClick::$settings = array( 'default_category' );
		self::copy_of( 'set_on_the_copy', array( 'default_category' => $new ) );
		self::deleted_on_copy( $old );
		$name = array( 'category “Allgemeines”' );

		self::copy_of( 'asked' );
		self::assertSame( array( 'goes' => 0, 'stay' => 1, 'names' => array(), 'stays' => array( self::STAYS['default'] => $name ) ), self::asks() );
		self::copy_of( 'yes' );
		self::assertSame( array( $new, $old, 'Allgemeines' ), array( ...array_map( static fn( string $one ): int => (int) get_option( $one ), $both ), get_term( $old )->name ) );

		$was = self::rows_a();
		self::assertSame( array( 'This is removed from the live site with the next click on Put this state live.' => $name ), self::listed_out() );
		self::copy_of( 'asked' );
		self::assertSame( array( 'goes' => 1, 'stay' => 0, 'names' => $name, 'stays' => array() ), self::asks() );
		self::copy_of( 'yes' );
		wp_cache_flush();
		self::assertNull( get_term( $old ) );
		self::copy_of( 'undone' );
		self::assertSame( $was, self::rows_a() );
	}

	/**
	 * Prüft: after «Yes» an item deleted on the copy is changed on the live
	 * site, a category too in the second case, and a person deletes another
	 * item there herself: what was changed stays, and the card says so by name
	 * and what to do, nothing of a trash, of one thing alone with the way to
	 * it; the list says the same. Of the one
	 * that is gone neither says anything.
	 * Sonst: the card sends the person to a trash these things do not have.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	public function testWhatWasChangedAfterYesStaysAndTheCardSaysSo( bool $both ): void {
		list( $menu, list( $item, $own ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Von Hand', 2 ), self::link( 'Bleibt', 3 ) );
		$term = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		SyncRemoveTestClick::$whole = true;
		self::live( 'emptied_on_copy', $item, $own );
		self::deleted_on_copy( $term );
		self::copy_of( 'asked' );
		self::assertSame( 3, self::asks()['goes'] );
		SyncRemoveTestClick::$first = static function () use ( $item, $own, $term, $both ): void {
			wp_update_post( array( 'ID' => $item, 'post_title' => 'Aktion bis Mai' ) );
			wp_delete_post( $own, true );
			if ( $both ) {
				wp_update_term( $term, 'category', array( 'description' => 'Von Hand.' ) );
			}
		};
		self::copy_of( 'yes' );
		self::assertSame( array( array( 'Aktion bis Mai', 'Bleibt' ), $both ), array( self::titles_of( $menu ), term_exists( $term, 'category' ) !== null ) );
		$text = self::live( 'card' )[0];
		self::assertStringContainsString( $both ? 'Stay on the live site: category “Aktionen” and menu item “Aktion bis Mai”. They were changed there after you confirmed. To remove them, delete them there yourself.' : 'Stays on the live site: menu item “Aktion bis Mai”. It was changed there after you confirmed. To remove it, delete it there yourself.', str_replace( 'menu item “Aktion bis Mai” and category “Aktionen”', 'category “Aktionen” and menu item “Aktion bis Mai”', $text ) );
		// One thing has the way to it under the line, of two the list has each with its own.
		self::assertSame( $both ? 0 : 1, substr_count( \AB_MCP_Transfer_View::put_html( AB_MCP_Transfer::view() ), '<a class="ab-btn ab-btn--ghost ab-btn--sm" href="' . esc_url( admin_url( "nav-menus.php?action=edit&menu=$menu" ) ) . '"' ) );
		self::assertStringNotContainsString( 'trash', $text );
		self::assertStringNotContainsString( 'Von Hand', $text . wp_json_encode( self::copy_of( 'stayed' ) ) );
		self::assertSame( array( self::STAYS['edited'] => $both ? array( 'category “Aktionen”', 'menu item “Aktion bis Mai”' ) : array( 'menu item “Aktion bis Mai”' ) ), self::listed_out() );
	}

	/**
	 * Prüft: with a Pro that takes no menu items and terms yet, the question
	 * counts none, and the list says what it said before; with the entrance of
	 * the click gone, no category counts as one that goes with Pro.
	 * Sonst: something changes for whoever has not updated Pro.
	 */
	public function testWithoutAnEntranceForThemTheQuestionAndTheListAreAsBefore(): void {
		list( , list( $item ) ) = self::menu_a( 'Haupt', self::link( 'Aktion' ), self::link( 'Kontakt', 2 ) );
		$term = (int) wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) )['term_id'];
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		self::live( 'emptied_on_copy', $item );
		self::deleted_on_copy( $term );
		SyncStructureOutTestEntrance::$kinds = array();
		self::copy_of( 'fetched' );
		$list = self::copy_of( 'stayed' );
		self::assertSame( array( 'menu “Haupt”' ), $list['Removed from it on the copy: menu item “Aktion”. The click does not remove this on the live site, so all of it stays there as it is. Remove the same on the live site, then click Put this state live again.'] ?? null, (string) wp_json_encode( $list, JSON_UNESCAPED_UNICODE ) );
		self::assertContains( 'category “Aktionen”', $list['Please make this change directly on the live site.'] ?? array(), (string) wp_json_encode( $list, JSON_UNESCAPED_UNICODE ) );
		self::assertSame( array(), self::live( 'put_now' )['trash'] );

		SyncStructureOutTestEntrance::$kinds = array( 'menu_item', 'term' );
		\AB_MCP_Put_Live::admit( null );
		self::copy_of( 'fetched' );
		$put = self::live( 'put_now' );
		self::assertSame( array( '', 'removed', false ), array( $put['names'][ "term|$term" ]['why'], $put['names'][ "menu_item|$item" ]['why'], isset( $put['trash'] ) ) );
	}

	/**
	 * Prüft: a new menu item that waits on the copy has its name in the list:
	 * its own, or that of the page or category it leads to, of one new on the
	 * copy too; by its kind alone only where the contents were not fetched.
	 * Sonst: the list says «menu item» and nobody knows which.
	 */
	public function testANewMenuItemThatWaitsHasItsName(): void {
		list( $menu ) = self::menu_a( 'Haupt', self::link( 'Kontakt' ) );
		$page = self::live( 'on_a', 'page', 'angebot', array( 'post_title' => 'Unser Angebot' ) );
		self::live( 'a_copy' );
		self::live( 'with_the_click' );
		$to   = static fn( string $type, string $object, $id ): array => array( 'menu-item-object-id' => $id, 'menu-item-object' => $object, 'menu-item-type' => $type, 'menu-item-status' => 'publish' );
		$made = self::b(
			array(
				array( 'op' => 'insert_term', 'name' => 'Neuigkeiten', 'taxonomy' => 'category', 'args' => array( 'slug' => 'neuigkeiten' ), 'as' => 'term' ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => self::link( 'Anfahrt' ), 'as' => 'own' ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => $to( 'post_type', 'page', $page ), 'as' => 'page' ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => $to( 'taxonomy', 'category', '$term' ), 'as' => 'category' ),
				array( 'op' => 'nav_menu_item', 'menu' => $menu, 'args' => self::link( 'Nicht geholt' ), 'as' => 'not' ),
			)
		);
		SyncRemoveTestClick::$also = array( "menu_item|{$made['own']}", "menu_item|{$made['page']}", "menu_item|{$made['category']}", "term|{$made['term']}" );
		self::copy_of( 'asked' );
		SyncRemoveTestClick::$also = array();
		$names = self::copy_of( 'stayed' )['Please make this change directly on the live site.'] ?? array();
		$items = array_values( preg_grep( '/menu item/i', $names ) );
		sort( $items );
		self::assertSame( array( 'menu item', 'menu item “Anfahrt”', 'menu item “Neuigkeiten”', 'menu item “Unser Angebot”' ), $items, (string) wp_json_encode( $names, JSON_UNESCAPED_UNICODE ) );
	}

	/** The question that stands left with «Cancel», then a new one. */
	private static function asked_anew(): void {
		self::assertSame( '', \AB_MCP_Put_Live::step( 'cancel', (string) self::copy_of( 'click' )['print'], true ) );
		self::assertSame( 'confirm', self::copy_of( 'asked' )['phase'] );
	}

	/** The areas of the copy with these widgets, as the widgets screen saves them. */
	private static function areas_b( array $first, array $second = array( 'text-9' ), array $none = array() ): void {
		self::b( array( array( 'op' => 'update_option', 'name' => 'sidebars_widgets', 'value' => array( 'wp_inactive_widgets' => $none, 'sidebar-1' => array_values( $first ), 'sidebar-2' => $second, 'array_version' => 3 ) ) ) );
	}

	/**
	 * Prüft: the question names each widget removed on the copy whose area is
	 * in the list of the entrance, by its title, else by how its text begins,
	 * else by its kind (of a block that of the block), with the name of its
	 * area; two that read the same by their numbers. It names none whose area
	 * the entrance leaves out, none that was only dragged into another area,
	 * none out of the inactive ones, and none where the live site changed the
	 * area as well. What «Undo» does it says in full once the entrance takes
	 * every kind out, and as before until then.
	 * Sonst: a widget disappears nobody read the name of, or one is said to
	 * go that stays.
	 */
	public function testTheQuestionNamesEachWidgetThatGoesWithItsArea(): void {
		update_option( 'widget_text', array( 2 => array( 'title' => 'Zeiten', 'text' => 'Mo bis Fr.' ), 3 => array( 'title' => 'Zeiten', 'text' => 'Mo bis Sa.' ), 4 => array( 'title' => '', 'text' => '<p>Ruf uns an,   wir sind da.</p>' ), 5 => array( 'title' => 'Bleibt', 'text' => '' ), 7 => array( 'title' => 'Ungenutzt', 'text' => '' ), 9 => array( 'title' => 'Oben', 'text' => '' ), '_multiwidget' => 1 ) );
		update_option( 'widget_nav_menu', array( 2 => array( 'title' => '' ), '_multiwidget' => 1 ) );
		update_option( 'widget_block', array( 2 => array( 'content' => '<!-- wp:search {"label":"","buttonText":""} /-->' ), 3 => array( 'content' => "<!-- wp:heading -->\n<h2>Neues</h2>\n<!-- /wp:heading -->" ), '_multiwidget' => 1 ) );
		$all = array( 'text-2', 'text-3', 'text-4', 'nav_menu-2', 'block-2', 'block-3', 'text-5' );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array( 'text-7' ), 'sidebar-1' => $all, 'sidebar-2' => array( 'text-9' ), 'array_version' => 3 ) );
		$page = self::live( 'on_a', 'page', 'seite' );
		self::live( 'a_copy' );
		// Something else goes every time, so that a question stands.
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Neu.' ) ) ) );
		self::live( 'with_the_click' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		SyncRemoveTestClick::$also             = array( 'widget_area|sidebar-1', 'widget_area|sidebar-2' );
		register_sidebar( array( 'id' => 'sidebar-1', 'name' => 'Fussbereich' ) );
		try {
			self::areas_b( array( 'text-5' ) );
			self::copy_of( 'asked' );
			$six = array( 'widget “Navigation Menu” in “Fussbereich”', 'widget “Neues” in “Fussbereich”', 'widget “Ruf uns an, wir sind da.” in “Fussbereich”', 'widget “Search” in “Fussbereich”', 'widget “Zeiten” in “Fussbereich” (#text-2)', 'widget “Zeiten” in “Fussbereich” (#text-3)' );
			self::assertSame( array( 'goes' => 6, 'stay' => 0, 'names' => $six, 'stays' => array() ), self::asks() );
			self::assertSame( array(), self::live( 'trash_keys' ), 'The list has the area.' );
			$undo = array( 'Undo puts files, plugins and the theme back, brings back what was deleted and removes what was new. New images, and settings a plugin made when it was turned on, can stay.', 'Undo puts files, plugins and the theme back and brings deleted pages and posts back from the trash.' );
			self::assertSame( array( true, false ), array_map( static fn( string $one ): bool => str_contains( self::live( 'question' )[0], $one ), $undo ) );
			SyncStructureOutTestEntrance::$kinds = array( 'menu_item', 'term' );
			self::assertSame( array( false, true ), array_map( static fn( string $one ): bool => str_contains( self::live( 'question' )[0], $one ), $undo ), 'An entrance that does not take all of it out yet.' );
			SyncStructureOutTestEntrance::$kinds[] = 'widget_area';

			SyncRemoveTestClick::$also = array();
			self::areas_b( array( 'text-3', 'text-5' ) );
			self::asked_anew();
			self::assertSame( array(), self::asks()['names'], 'Its area is not in the list.' );

			SyncRemoveTestClick::$also = array( 'widget_area|sidebar-1', 'widget_area|sidebar-2' );
			self::areas_b( array_diff( $all, array( 'text-2', 'text-4' ) ), array( 'text-9', 'text-4' ) );
			self::asked_anew();
			self::assertSame( array(), self::asks()['names'], 'One went, one was dragged.' );

			self::areas_b( $all );
			self::asked_anew();
			self::assertSame( array(), self::asks()['names'], 'Out of the inactive ones.' );

			self::areas_b( array_diff( $all, array( 'text-2' ) ) );
			self::asked_anew();
			self::assertSame( array( 'widget “Zeiten” in “Fussbereich”' ), self::asks()['names'] );
			update_option( 'widget_text', array( 5 => array( 'title' => 'Bleibt', 'text' => 'Von Hand.' ) ) + get_option( 'widget_text' ) );
			self::asked_anew();
			self::assertSame( array(), self::asks()['names'], 'Both sites changed the area.' );
		} finally {
			unregister_sidebar( 'sidebar-1' );
			delete_option( 'widget_nav_menu' );
			delete_option( 'widget_block' );
		}
	}

	/* ------------------------------- a widget WordPress took out there */

	/** What the list says of the widget of a plugin WordPress took out of its area on the copy. */
	private const TAKEN_OUT = 'The widget “Kontaktformular” stays in “Fussbereich” on your live site. WordPress took it out on the copy; that happens when the plugin or theme of a widget is not active there.';

	/** And after it, where something else of that area is changed as well. */
	private const WAITS_FOR_IT = ' Your other changes in “Fussbereich” wait for it. Once its plugin or theme is active on the copy again, open Appearance → Widgets there and move the widget from “Inactive widgets” back into “Fussbereich”. The next click then takes them along. Or make these changes on your live site yourself.';

	/** An area with the widget of a plugin between two others, on both sites, a page changed on the copy so that a question stands, and the click that lists the area; the plugin runs here, unless a case says otherwise. */
	private static function with_the_widget_of_a_plugin( bool $here = true ): void {
		self::widgets_a();
		update_option( 'widget_acme', array( 2 => array( 'title' => 'Kontaktformular' ), '_multiwidget' => 1 ) );
		update_option( 'sidebars_widgets', array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-2', 'acme-2', 'text-4' ), 'sidebar-2' => array( 'text-3' ), 'array_version' => 3 ) );
		$page = self::live( 'on_a', 'page', 'seite' );
		self::live( 'a_copy' );
		self::b( array( array( 'op' => 'update_post', 'args' => array( 'ID' => $page, 'post_content' => 'Neu.' ) ) ) );
		self::live( 'with_the_click' );
		SyncRemoveTestClick::$whole            = true;
		SyncRemoveTestClick::$also             = array( 'widget_area|sidebar-1', 'widget_area|sidebar-2' );
		SyncStructureOutTestEntrance::$kinds[] = 'widget_area';
		register_sidebar( array( 'id' => 'sidebar-1', 'name' => 'Fussbereich' ) );
		if ( $here ) {
			require_once __DIR__ . '/support/widget-ways.php';
			ab_it_widget_plugin();
		}
	}

	/** After such a case: the area, the widget and its type are gone here. */
	private static function without_that_widget(): void {
		unregister_sidebar( 'sidebar-1' );
		unregister_widget( 'AB_IT_Acme_Widget' );
		unset( $GLOBALS['wp_registered_widgets']['acme-2'] );
		delete_option( 'widget_acme' );
	}

	/** A new question: the widgets it names, whether the click takes the area, how many changes it says stay, and what the list says of widgets. */
	private static function asked_of_widgets(): array {
		if ( 'confirm' === ( self::copy_of( 'click' )['phase'] ?? null ) ) {
			self::asked_anew();
		} else {
			self::copy_of( 'asked' );
		}
		return array(
			'names' => self::asks()['names'],
			'goes'  => isset( self::copy_of( 'click' )['pro']['list']['widget_area|sidebar-1'] ),
			'stay'  => 1 === preg_match( '/(\d+) changes? will not go live\./', self::live( 'question' )[0], $n ) ? (int) $n[1] : 0,
			'said'  => array_values( preg_grep( '/widget/i', array_keys( self::copy_of( 'stayed' ) ) ) ),
		);
	}

	/**
	 * Prüft: the plugin of a widget is off on the copy, and someone opens the
	 * widgets screen there or switches the theme, also while AlphaBridge is off
	 * there: WordPress takes the widget
	 * out of its area and keeps its settings. The question names nothing that
	 * is deleted and counts nothing that stays, the list says why the widget
	 * stays, and after «Yes» the areas here are as they were.
	 * Sonst: a widget nobody touched disappears from the live site.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'ab_it_widget_page' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'ab_it_widget_theme' ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'ab_it_widget_page_unnoted' ) )]
	public function testAWidgetWordPressTookOutOfItsAreaStaysHere( string $way ): void {
		self::with_the_widget_of_a_plugin();
		try {
			$was = get_option( 'sidebars_widgets' );
			self::assertSame( 'nowhere', self::widgets_b( $way, 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => false, 'stay' => 0, 'said' => array( self::TAKEN_OUT ) ), self::asked_of_widgets() );
			self::copy_of( 'yes' );
			wp_cache_flush();
			self::assertSame( $was, get_option( 'sidebars_widgets' ) );
		} finally {
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: the copy runs another theme. A widget of a plugin WordPress took
	 * out there stays here, as the list says; one of the theme that runs here
	 * is not said to stay, for it goes with its theme, and it counts as
	 * nothing. The one change that stays is the theme.
	 * Sonst: the list promises a widget that is gone after the «Yes».
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( true ) )]
	public function testAWidgetOfTheThemeTheCopyRunsNoMoreIsNotSaidToStay( bool $of_theme ): void {
		self::with_the_widget_of_a_plugin();
		$folder = static fn(): string => __DIR__ . '/support';
		try {
			self::b( array( array( 'op' => 'update_option', 'name' => 'stylesheet', 'value' => 'twentytwentyone' ), array( 'op' => 'update_option', 'name' => 'template', 'value' => 'twentytwentyone' ) ) );
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_theme', 'acme-2' ) );
			if ( $of_theme ) {
				add_filter( 'stylesheet_directory', $folder );
			}
			self::assertSame( array( 'names' => array(), 'goes' => false, 'stay' => 1, 'said' => $of_theme ? array() : array( self::TAKEN_OUT ) ), self::asked_of_widgets() );
		} finally {
			remove_filter( 'stylesheet_directory', $folder );
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: the plugin of that widget does not run here either: nobody sees
	 * the widget here, so its area goes as before, with the other changes in
	 * it, and the question names the widget.
	 * Sonst: the list says that a widget stays nobody sees, and the area waits
	 * for a plugin the person has no more.
	 */
	public function testAWidgetWhosePluginDoesNotRunHereEitherGoesWithItsArea(): void {
		self::with_the_widget_of_a_plugin( false );
		try {
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_page', 'acme-2' ) );
			self::assertSame( array( 'names' => array( 'widget “Kontaktformular” in “Fussbereich”' ), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );
		} finally {
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: the plugin is on again and the widgets screen lays the widget
	 * with the inactive ones: it still stays here. A person who moves it back
	 * into the area has it as before, its area goes with its new order; from
	 * then on her hand counts: moved to the inactive ones, it goes here as
	 * well, and the question names it.
	 * Sonst: switching the plugin on again takes the widget off the live site,
	 * or what a person removes herself stays for good.
	 */
	public function testAWidgetWordPressTookOutStaysHereUntilAPersonMovesIt(): void {
		self::with_the_widget_of_a_plugin();
		try {
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_page', 'acme-2' ) );
			self::assertSame( 'wp_inactive_widgets', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_page', 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => false, 'stay' => 0, 'said' => array( self::TAKEN_OUT ) ), self::asked_of_widgets() );
			self::assertSame( 'sidebar-1', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_saved', 'sidebar-1', array( 'acme-2', 'text-2', 'text-4' ), 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );
			self::assertSame( 'wp_inactive_widgets', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_saved', 'sidebar-1', array( 'text-2', 'text-4' ), 'acme-2' ) );
			self::assertSame( array( 'names' => array( 'widget “Kontaktformular” in “Fussbereich”' ), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );
		} finally {
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: a person deletes the widget of a plugin on the widgets screen,
	 * out of its area, or out of the inactive ones after WordPress took it out
	 * of there: it goes here as well, and the question names it.
	 * Sonst: what a person deletes on the copy stays on the live site.
	 */
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'screen', false ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'screen', true ) )]
	#[\PHPUnit\Framework\Attributes\TestWith( array( 'editor', true ) )]
	public function testAWidgetOfAPluginAPersonDeletesGoesHereAsWell( string $way, bool $taken_out ): void {
		self::with_the_widget_of_a_plugin();
		try {
			if ( $taken_out ) {
				self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_page', 'acme-2' ) );
				self::assertSame( 'wp_inactive_widgets', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_page', 'acme-2' ) );
			}
			self::assertSame( 'gone', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_deleted', $way, $taken_out ? 'wp_inactive_widgets' : 'sidebar-1', 'acme-2' ) );
			self::assertSame( array( 'names' => array( 'widget “Kontaktformular” in “Fussbereich”' ), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );
		} finally {
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: a person takes the widget of a plugin that is active there out of
	 * its area in the Customizer with blocks, which leaves it in no list: it
	 * goes here as well, and the question names it.
	 * Sonst: it stays here, and the list says that WordPress took it out.
	 */
	public function testAWidgetOfAPluginThatIsOnTakenOutInTheCustomizerGoesHereAsWell(): void {
		self::with_the_widget_of_a_plugin();
		$plugin = \AB_MCP_IT_Sites::docroot( 'b' ) . '/wp-content/mu-plugins/ab-it-acme.php';
		try {
			wp_mkdir_p( dirname( $plugin ) );
			file_put_contents( $plugin, '<?php require_once ' . var_export( __DIR__ . '/support/widget-ways.php', true ) . "; add_action( 'widgets_init', 'ab_it_widget_plugin' );" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- code for the copy.
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_deleted', 'customizer-blocks', 'sidebar-1', 'acme-2' ) );
			$asked = self::asked_of_widgets();
			self::assertSame( array( array( 'widget “Kontaktformular” in “Fussbereich”' ), true, array() ), array( $asked['names'], $asked['goes'], $asked['said'] ) );
		} finally {
			unlink( $plugin );
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: the same on the classic widgets screen, where WordPress drops the
	 * widget only as a person moves another one, and lays it with the inactive
	 * ones only where the theme was switched before: opened once the plugin is
	 * on again, the screen has it there; not while the plugin is off. Moved
	 * back, the area goes with the next click. On the live site the same
	 * screen changes nothing.
	 * Sonst: the list sends the person to a widget the screen does not show.
	 */
	public function testTheClassicScreenOfTheCopyShowsAWidgetWordPressTookOut(): void {
		self::with_the_widget_of_a_plugin();
		$classic = static fn(): bool => false;
		$page    = $GLOBALS['pagenow'] ?? null;
		try {
			self::assertSame( 'sidebar-1', self::widgets_b( 'ab_it_widget_page_classic', 'acme-2' ), 'Opened alone it takes nothing out.' );
			self::areas_b( array( 'text-4', 'text-2' ), array( 'text-3' ) );
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_page_classic', 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => false, 'stay' => 1, 'said' => array( self::TAKEN_OUT . self::WAITS_FOR_IT ) ), self::asked_of_widgets() );
			self::assertSame( 'wp_inactive_widgets', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_page_classic', 'acme-2' ) );
			self::assertSame( 'sidebar-1', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_saved', 'sidebar-1', array( 'text-4', 'acme-2', 'text-2' ), 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );

			// Here, with the widget in no list and its type registered.
			$lists = array( 'wp_inactive_widgets' => array(), 'sidebar-1' => array( 'text-2', 'text-4' ), 'sidebar-2' => array( 'text-3' ), 'array_version' => 3 );
			unset( $GLOBALS['wp_registered_widgets']['acme-2'] );
			update_option( 'sidebars_widgets', $lists );
			self::assertSame( array( 'acme-2' ), get_option( \AB_MCP_Sync_Widget_Struck::OPTION ) );
			$GLOBALS['wp_registered_widgets']['acme-2'] = array( 'id' => 'acme-2' );
			$GLOBALS['pagenow']                         = 'widgets.php';
			add_filter( 'use_widgets_block_editor', $classic );
			do_action( 'sidebar_admin_setup' );
			self::assertSame( $lists, get_option( 'sidebars_widgets' ) );
		} finally {
			remove_filter( 'use_widgets_block_editor', $classic );
			$GLOBALS['pagenow'] = $page;
			unset( $GLOBALS['wp_registered_widgets']['acme-2'] );
			self::without_that_widget();
		}
	}

	/**
	 * Prüft: another widget of the same area says something else on the copy:
	 * the area stays whole and counts, and the list says what it waits for;
	 * without a click that takes areas, that the change is made here. Once the
	 * widget is back in its area, the next click takes the area.
	 * Sonst: the other change waits for good, and nobody reads why.
	 */
	public function testTheOtherChangesOfAnAreaWaitForTheWidgetWordPressTookOut(): void {
		self::with_the_widget_of_a_plugin();
		try {
			self::b( array( array( 'op' => 'update_option', 'name' => 'widget_text', 'value' => array( 4 => array( 'title' => 'Hallo', 'text' => 'Neu.' ) ) + get_option( 'widget_text' ) ) ) );
			self::assertSame( 'nowhere', self::widgets_b( 'ab_it_widget_page', 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => false, 'stay' => 1, 'said' => array( self::TAKEN_OUT . self::WAITS_FOR_IT ) ), self::asked_of_widgets() );
			\AB_MCP_Put_Live::admit( null );
			$stayed = self::copy_of( 'stayed' );
			self::assertSame( array( array(), array( 'widgets in “Fussbereich”' ) ), array( $stayed[ self::TAKEN_OUT ] ?? null, $stayed['Please make this change directly on the live site.'] ?? null ), 'Without a click that takes areas.' );
			self::assertTrue( \AB_MCP_Put_Live::admit( SyncRemoveTestClick::class ) );
			self::assertSame( 'wp_inactive_widgets', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_page', 'acme-2' ) );
			self::assertSame( 'sidebar-1', self::widgets_b( 'ab_it_widget_plugin_on', 'ab_it_widget_saved', 'sidebar-1', array( 'text-2', 'acme-2', 'text-4' ), 'acme-2' ) );
			self::assertSame( array( 'names' => array(), 'goes' => true, 'stay' => 0, 'said' => array() ), self::asked_of_widgets() );
		} finally {
			self::without_that_widget();
		}
	}

	/* ------------------------------------------- the notes of the copy */

	/** Calls in a process of the copy as its administrator, or as nobody. */
	private static function calls_b( array $calls, bool $person = true ): void {
		$who = array( 'call' => 'wp_set_current_user', 'args' => array( $person ? (int) \AB_MCP_IT_Sites::site( 'b' )['admin']['user_id'] : 0 ), 'as' => 'who' );
		\AB_MCP_IT_Process::calls( 'b', array( 'calls' => array_merge( array( $who ), $calls ), 'require' => array( __DIR__ . '/support/menu-ways.php' ) ) );
	}

	/** The notes of the copy, without their times. */
	private static function notes(): array {
		return array_map(
			static function ( array $note ): array {
				self::assertGreaterThan( time() - 600, $note[2] );
				unset( $note[2] );
				return array_values( $note );
			},
			(array) self::live( 'noted' )
		);
	}

	/**
	 * Prüft: a menu item removed on the menu screen, in the Customizer, over
	 * the REST API and by the tool, a category deleted in wp-admin, and an
	 * item WordPress deletes with that category: each is noted once with its
	 * menu, or its term_taxonomy_id, and each is offered on the live site.
	 * What a request without a person deletes is not noted and stays; the item
	 * left in the menu goes with its new place.
	 * Sonst: a way of wp-admin takes an item away on the copy only.
	 */
	public function testEveryWayAPersonDeletesAMenuItemOrACategoryIsNoted(): void {
		$menu = wp_create_nav_menu( 'Haupt' );
		$ids  = array();
		foreach ( array( 'Eins', 'Zwei', 'Drei', 'Vier', 'Fünf', 'Bleibt' ) as $i => $title ) {
			$ids[] = wp_update_nav_menu_item( $menu, 0, self::link( $title, $i + 1 ) );
		}
		$made = wp_insert_term( 'Aktionen', 'category', array( 'slug' => 'aktionen' ) );
		$term = (int) $made['term_id'];
		$with = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-object-id' => $term, 'menu-item-object' => 'category', 'menu-item-type' => 'taxonomy', 'menu-item-status' => 'publish', 'menu-item-position' => 7 ) );
		self::live( 'a_copy' );
		self::calls_b( array( array( 'call' => 'wp_delete_post', 'args' => array( $ids[4], true ), 'as' => 'gone' ) ), false );
		self::assertSame( array(), self::notes() );
		self::calls_b( array( array( 'call' => 'ab_it_menu_saved_without', 'args' => array( $menu, $ids[0] ), 'as' => 'one' ) ) );
		self::calls_b( array( array( 'call' => 'ab_it_menu_customized_without', 'args' => array( $ids[1] ), 'as' => 'two' ) ) );
		self::b( array( array( 'op' => 'rest', 'method' => 'DELETE', 'route' => '/wp/v2/menu-items/' . $ids[2], 'body' => array( 'force' => true ) ) ) );
		self::calls_b( array( array( 'call' => 'AB_MCP_Tools_Menus_Users::delete_menu_item', 'args' => array( array( 'item_id' => $ids[3] ) ), 'as' => 'four' ) ) );
		self::deleted_on_copy( $term );
		$note = array( 'nav_menu_item', '', array( $menu ) );
		self::assertSame( array( $ids[0] => $note, $ids[1] => $note, $ids[2] => $note, $ids[3] => $note, $with => $note, "t$term" => array( 'category', '', (int) $made['term_taxonomy_id'] ) ), self::notes() );

		$report = self::report( self::staged() );
		$says   = static fn( string $kind, int $id ): string => self::entry_for( $report, $kind, $id )['action'];
		self::assertSame( array( 'remove', 'remove', 'remove', 'remove', 'locked', 'take_over' ), array_map( static fn( int $id ): string => $says( 'menu_item', $id ), $ids ) );
		self::assertSame( array( 'remove', 'remove' ), array( $says( 'menu_item', $with ), $says( 'term', $term ) ) );
		self::assertStringContainsString( 'it is taken out of this site only where select names its entry by its number', self::entry_for( $report, 'term', $term )['words'] );
	}
}
