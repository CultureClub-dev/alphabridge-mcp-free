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
		return ! empty( $read['complete'] ) ? (string) $read['hash'] : null;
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
		return array( 'state' => static::current( $live_id )['row'] === $backup['row'] ? 'restored' : 'unclear' );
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

	/** As Pro: only without an item, its positions back first. */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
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
			)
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
		self::assertTrue( AB_MCP_Sync_Out::admit( SyncRemoveTestEntrance::class ) );
		SyncRemoveTestClick::reset();
		require_once AB_MCP_DIR . 'includes/sync/class-sync-engine.php';
		self::$writers = ( new \ReflectionProperty( \AB_MCP_Sync_Writers::class, 'writers' ) )->getValue();
		foreach ( array( 'menu' => SyncStructureOutTestMenuWriter::class, 'menu_item' => SyncStructureOutTestItemWriter::class ) as $kind => $class ) {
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
}
