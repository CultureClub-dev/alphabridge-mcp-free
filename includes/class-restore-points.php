<?php
/**
 * Restore points of a staging copy (S1, «Speicherpunkte auf der Kopie», way 2
 * of the sheet of 18.12.2026): before the first change of an object after a
 * point, the whole object as it stood (its image) is kept in two tables of
 * this site, whoever changes it: the assistant, a person in the editor, a
 * plugin through WordPress. «Back to» writes every object with a mark back
 * to its image, in one transaction.
 *
 * THE TABLES (TABLES, with the prefix of the site). Made with dbDelta() in
 * maybe_upgrade() only, on activation and on admin_init: never in a hook, a
 * handler or while a transaction of a caller is open (build rule 7). Not on
 * a network. Uninstall drops them.
 *  - marks:  one row per object and point (kind, object_id, point), with the
 *            sha256 of the image that says how the object stood at the
 *            point, or '' for an open mark: the image could not be kept, and
 *            the point is incomplete for good. No row: the object has not
 *            changed since the point, or it was made after it.
 *  - images: an image, deflated and in base64, in pieces of at most CHUNK
 *            bytes, so that no command meets the packet limit of the
 *            database; one image once, however many marks name it. Each
 *            REPLACE of a piece renews its time, so a clean-up that takes
 *            images older than an hour never takes one whose mark is being
 *            made.
 *
 * THE IMAGE of a post (form()): every column of its row but those of list
 * (a), every meta row but those of lists (a) and (b), each with its meta_id
 * and NULL as NULL, and its rows in term_relationships, written with
 * AB_MCP_Sync_Canon::encode(). The row comes from AB_MCP_Sync_Rows::post();
 * the meta rows and the relations are read here, because
 * AB_MCP_Sync_Rows::meta() gives NULL as ''.
 *
 * RECORDING (before_change(), called right before a change): nothing while
 * MARK is not '1'; else the points that live, are complete, have no mark of
 * the object yet, and before which the object was made. For those, under a
 * lock of the database for this object (GET_LOCK, at most OBJECT_WAIT
 * seconds): the marks read again, the object read, its image written, then
 * the marks (INSERT IGNORE: the first one written counts), then the lock
 * given back. So no mark is seen before its image stands, and a second
 * request on the same object waits for the first instead of skipping it
 * (build rule n1). Without the lock in time, or where the image cannot be
 * made, the marks go in open and the change goes on: the point is then
 * incomplete, never silently short of the object.
 *
 * THE HOOKS (hook()): the core's announcements before a post, its meta or
 * its relations to terms are written (wp-includes/post.php, meta.php and
 * taxonomy.php of 7.1.3, read for part 1a), and transition_post_status for
 * wp_publish_post(), which writes the status by SQL before it: the image is
 * then the row with the old status. Also WooCommerce's own announcements
 * before it saves a product and before it writes the stock by SQL (an
 * order books it): it writes both past the core's. Free calls
 * before_change() itself where it writes past them (the undo of builder
 * data and of meta).
 *
 * THE POINTS are read from OPTION (no autoload) past every cache, at most
 * every OPTION_SECONDS in a request: array( 'points' => array( array(
 * 'number', 'time', 'expires' (0: none), 'max_id', 'auto_drafts' => int[],
 * 'incomplete' => 0 or a time ) ) ). A post with an id above max_id, or one
 * of auto_drafts, was made after the point and needs no image. Setting,
 * removing and the end of points come with part 1b of S1.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Restore_Points
 */
final class AB_MCP_Restore_Points {

	/** The points: an option without autoload, read past every cache. */
	const OPTION = 'ab_mcp_restore_points';

	/** '1' while points stand, '2' while marks and images are to be removed after their end, else '0' (autoloaded). */
	const MARK = 'ab_mcp_restore_mark';

	/** The installed version of the two tables. */
	const DB_OPTION = 'ab_mcp_restore_db_version';

	/** The version of the tables this code makes. */
	const VERSION = 1;

	/** Seconds before a failed attempt to make the tables is made again. */
	const RETRY = 3600;

	/** Seconds a request reads the points of OPTION again after at most. */
	const OPTION_SECONDS = 5;

	/** Seconds before_change() waits for the lock of an object at most. */
	const OBJECT_WAIT = 5;

	/** Bytes of a piece of an image at most (base64 of the deflated image). */
	const CHUNK = 524288;

	/** The tables, without the prefix of the site. */
	const TABLES = array(
		'marks'  => 'ab_mcp_rp_marks',
		'images' => 'ab_mcp_rp_images',
	);

	/**
	 * The columns as dbDelta() takes them (see AB_MCP_Sync_Schema::COLUMNS):
	 * object_id holds 191 characters at most, the length of an option name,
	 * for the kinds that come with part 2c.
	 */
	const COLUMNS = array(
		'marks'  => array(
			'kind'      => "varchar(20) NOT NULL default ''",
			'object_id' => "varchar(191) NOT NULL default ''",
			'point'     => "bigint(20) unsigned NOT NULL default '0'",
			'sha'       => "char(64) NOT NULL default ''",
		),
		'images' => array(
			'sha'    => "char(64) NOT NULL default ''",
			'seq'    => "int(10) unsigned NOT NULL default '0'",
			'parts'  => "int(10) unsigned NOT NULL default '0'",
			'form'   => "varchar(10) NOT NULL default ''",
			'length' => "bigint(20) unsigned NOT NULL default '0'",
			'time'   => "bigint(20) unsigned NOT NULL default '0'",
			'data'   => 'longtext NULL',
		),
	);

	/** The keys of each table, as dbDelta() takes them. */
	const KEYS = array(
		'marks'  => array(
			'PRIMARY KEY  (kind,object_id,point)',
			'KEY point (point)',
		),
		'images' => array(
			'PRIMARY KEY  (sha,seq)',
			'KEY time (time)',
		),
	);

	/** The unique keys check() asks for. */
	const UNIQUE = array(
		'marks'  => array( 'PRIMARY' ),
		'images' => array( 'PRIMARY' ),
	);

	/**
	 * List (a): not in the image and not touched by «Back to»: meta keys
	 * that record the life of a post on this site rather than its content.
	 * Each is in AB_MCP_Sync_Exclusions as well, but total_sales:
	 * WooCommerce's count of the orders of a product, which stay on the
	 * copy (list c), as comment_count counts comments; it writes it by SQL
	 * before any announcement (wc_update_total_sales_counts()).
	 */
	const KEEP_META_KEYS = array( '_edit_lock', '_edit_last', '_encloseme', '_pingme', '_trackbackme', 'total_sales' );

	/** List (a): meta keys that begin so. */
	const KEEP_META_PREFIXES = array( '_oembed_', '_ab_mcp_' );

	/** List (a): columns of the row WordPress counts or queues by itself. */
	const KEEP_COLUMNS = array( 'comment_count', 'to_ping', 'pinged' );

	/**
	 * List (c): post types never recorded besides AB_MCP_Sync_Exclusions::
	 * POST_TYPES: changesets of the customizer and the orders of the shop.
	 */
	const SKIP_TYPES = array( 'customize_changeset', 'shop_order', 'shop_order_refund', 'shop_order_placehold' );

	/**
	 * WooCommerce's announcements before it writes a product past the
	 * core's (on_shop_item()). Its variations announce their save with the
	 * first one (object_type 'product', 11.4.1); the second is hooked for
	 * code that fires it.
	 */
	const SHOP_ANNOUNCEMENTS = array(
		'woocommerce_before_product_object_save',
		'woocommerce_before_product_variation_object_save',
		'woocommerce_product_before_set_stock',
		'woocommerce_variation_before_set_stock',
	);

	/** @var string|null The name of the database, read once per request. */
	private static $database = null;

	/** @var array|null The points read from OPTION in this request. */
	private static $points = null;

	/** @var int When they were read. */
	private static $points_at = 0;

	/** @var array<string,string> Objects this request recorded, by kind:id, for which points. */
	private static $seen = array();

	/** @var array|null What status() found in this request. */
	private static $status = null;

	/** The calls to the database a test can stand in for; only the tests put another object here. */
	private static $naht_restore_points = null;

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Restore_Points_Calls
	 */
	private static function calls() {
		return self::$naht_restore_points ?? new AB_MCP_Restore_Points_Calls();
	}

	/**
	 * Forget what this request read and recorded, and go back to the real
	 * calls (after a change of the points or the tables in a test).
	 */
	public static function forget() {
		self::$naht_restore_points = null;
		self::$points              = null;
		self::$points_at           = 0;
		self::$seen                = array();
		self::$status              = null;
	}

	/* ------------------------------------------------------------- hooks */

	/**
	 * Hook the recording and the tables (on load of the plugin).
	 */
	public static function hook() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ), 10, 0 );
		// Earliest, so the image is taken before another callback of the
		// same announcement writes.
		add_action( 'pre_post_update', array( __CLASS__, 'on_post' ), PHP_INT_MIN, 1 );
		add_action( 'delete_attachment', array( __CLASS__, 'on_post' ), PHP_INT_MIN, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ), PHP_INT_MIN, 2 );
		add_action( 'add_post_meta', array( __CLASS__, 'on_add_meta' ), PHP_INT_MIN, 2 );
		add_action( 'update_post_meta', array( __CLASS__, 'on_update_meta' ), PHP_INT_MIN, 3 );
		add_action( 'delete_post_meta', array( __CLASS__, 'on_delete_meta' ), PHP_INT_MIN, 3 );
		add_action( 'add_term_relationship', array( __CLASS__, 'on_terms' ), PHP_INT_MIN, 3 );
		add_action( 'delete_term_relationships', array( __CLASS__, 'on_terms' ), PHP_INT_MIN, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), PHP_INT_MIN, 3 );
		// WooCommerce writes the stock by SQL and post_modified with
		// $wpdb->update, past the core's announcements; these are its own
		// before them (option O2 of the probe, 19.12.2026).
		foreach ( self::SHOP_ANNOUNCEMENTS as $announcement ) {
			add_action( $announcement, array( __CLASS__, 'on_shop_item' ), PHP_INT_MIN, 1 );
		}
	}

	/**
	 * pre_post_update (before the row of an existing post is written:
	 * editing, the trash, the first save of an auto-draft) and
	 * delete_attachment (before an attachment's relations, meta and row go).
	 *
	 * @param int $post_id Post.
	 */
	public static function on_post( $post_id ) {
		self::before_change( 'post', $post_id );
	}

	/**
	 * before_delete_post: the post, and its direct children whose
	 * post_parent the core then moves by SQL (of its own type where that is
	 * hierarchical, and attachments).
	 *
	 * @param int     $post_id Post.
	 * @param WP_Post $post    Post.
	 */
	public static function on_delete_post( $post_id, $post = null ) {
		if ( ! self::active() ) {
			return;
		}
		global $wpdb;
		$post_id = (int) $post_id;
		self::before_change( 'post', $post_id );
		$type  = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : '';
		$types = array( 'attachment' );
		if ( '' !== $type && function_exists( 'is_post_type_hierarchical' ) && is_post_type_hierarchical( $type ) ) {
			$types[] = $type;
		}
		$in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type IN ( $in ) ORDER BY ID ASC", array_merge( array( $post_id ), $types ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $rows ) {
			self::log( 'the children of post ' . $post_id . ' could not be read before its deletion' );
			return;
		}
		foreach ( $rows as $row ) {
			self::before_change( 'post', (int) $row['ID'] );
		}
	}

	/**
	 * add_post_meta (before the row is inserted).
	 *
	 * @param int    $object_id Post.
	 * @param string $meta_key  Key.
	 */
	public static function on_add_meta( $object_id, $meta_key ) {
		if ( ! self::active() || ! self::counts( $meta_key ) ) {
			return;
		}
		self::before_change( 'post', $object_id );
	}

	/**
	 * update_post_meta (before a row is updated; also by its meta_id).
	 *
	 * @param int    $meta_id   Row.
	 * @param int    $object_id Post.
	 * @param string $meta_key  Key.
	 */
	public static function on_update_meta( $meta_id, $object_id, $meta_key ) {
		if ( ! self::active() || ! self::counts( $meta_key ) ) {
			return;
		}
		self::before_change( 'post', $object_id );
	}

	/**
	 * delete_post_meta (before rows are deleted; also by meta_id and for
	 * every post at once with delete_all, where the object id says nothing):
	 * every post the rows belong to, by their meta_ids.
	 *
	 * @param int[] $meta_ids  Rows.
	 * @param int   $object_id Post, or anything with delete_all.
	 * @param string $meta_key Key.
	 */
	public static function on_delete_meta( $meta_ids, $object_id, $meta_key ) {
		if ( ! self::active() || ! self::counts( $meta_key ) ) {
			return;
		}
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $meta_ids ) ) );
		if ( array() === $ids ) {
			return;
		}
		$rows = AB_MCP_Restore_Points_Calls::select( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_id IN ( " . implode( ', ', $ids ) . ' ) ORDER BY post_id ASC' );
		if ( null === $rows ) {
			self::log( 'the posts of meta rows ' . implode( ',', $ids ) . ' could not be read before their deletion' );
			if ( is_numeric( $object_id ) && (int) $object_id > 0 ) {
				self::before_change( 'post', (int) $object_id );
			}
			return;
		}
		foreach ( $rows as $row ) {
			self::before_change( 'post', (int) $row['post_id'] );
		}
	}

	/**
	 * add_term_relationship and delete_term_relationships (before the row
	 * is inserted or the rows deleted). A link shares object_id with posts.
	 *
	 * @param int    $object_id Object.
	 * @param mixed  $tt_ids    Term taxonomy id(s).
	 * @param string $taxonomy  Taxonomy.
	 */
	public static function on_terms( $object_id, $tt_ids, $taxonomy ) {
		if ( 'link_category' === (string) $taxonomy ) {
			return;
		}
		self::before_change( 'post', $object_id );
	}

	/**
	 * WooCommerce's announcements before it saves a product or a variation
	 * (WC_Product::save(), before WC_Product_Data_Store_CPT::update()
	 * writes post_modified with $wpdb->update even when no field changed)
	 * and before it writes the stock by SQL (wc_update_product_stock(),
	 * also for an order; the item is the one that holds the stock, the
	 * parent where it holds that of a variation). A new item has no id yet.
	 *
	 * @param object $item WC_Product.
	 */
	public static function on_shop_item( $item ) {
		if ( is_object( $item ) && is_callable( array( $item, 'get_id' ) ) ) {
			self::before_change( 'post', (int) $item->get_id() );
		}
	}

	/**
	 * transition_post_status: wp_publish_post() writes the status by SQL
	 * without an announcement before and fires this after it; between the
	 * two only post_status changes (default terms go before, through
	 * add_term_relationship). The image is the row with the old status. On
	 * every other way the image was taken before (pre_post_update) and the
	 * marks stand, so nothing is read; a post made now is above max_id.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 */
	public static function on_status( $new_status, $old_status, $post ) {
		if ( (string) $new_status === (string) $old_status || 'new' === (string) $old_status || ! is_object( $post ) || empty( $post->ID ) ) {
			return;
		}
		if ( ! self::active() ) {
			return;
		}
		self::record_post( (int) $post->ID, self::live_points(), array( 'post_status' => (string) $old_status ) );
	}

	/* --------------------------------------------------------- recording */

	/**
	 * Keep the object as it stands, right before a change, for every point
	 * that lives, is complete and has no mark of it yet. Never changes or
	 * stops the change; holds it up by OBJECT_WAIT seconds at most.
	 *
	 * @param string     $kind 'post' (the kinds of part 2c come later).
	 * @param int|string $id   Id of the object.
	 */
	public static function before_change( $kind, $id ) {
		if ( 'post' !== $kind || (int) $id <= 0 || ! self::active() ) {
			return;
		}
		self::record_post( (int) $id, self::live_points(), array() );
	}

	/**
	 * Whether a change is to be recorded at all: MARK is '1' and a point
	 * lives. Costs nothing but an autoloaded option where no point stands.
	 *
	 * @return bool
	 */
	private static function active() {
		if ( '1' !== (string) get_option( self::MARK, '0' ) ) {
			return false;
		}
		return array() !== self::live_points();
	}

	/**
	 * Record a post for the points that need its image.
	 *
	 * @param int                  $id       Post.
	 * @param array                $points   Live points by number.
	 * @param array<string,string> $override Columns of the image that differ from the row now (the old status).
	 */
	private static function record_post( $id, array $points, array $override ) {
		$todo = array();
		foreach ( $points as $number => $point ) {
			if ( 0 !== $point['incomplete'] || $id > $point['max_id'] || in_array( $id, $point['auto_drafts'], true ) ) {
				continue;
			}
			$todo[] = (int) $number;
		}
		if ( array() === $todo ) {
			return;
		}
		$key  = 'post:' . $id;
		$sign = implode( ',', $todo );
		if ( isset( self::$seen[ $key ] ) && self::$seen[ $key ] === $sign ) {
			return;
		}
		self::$seen[ $key ] = $sign;
		self::load();
		if ( ! self::available() ) {
			self::log( 'post ' . $id . ' changes while the tables of the restore points are not there' );
			return;
		}
		$name = self::lock_name( 'post', (string) $id );
		if ( ! self::take_lock( $name, self::OBJECT_WAIT ) ) {
			// Waiting longer would hold up the change, skipping would leave a
			// silent gap: the marks go in open (Prüfstelle 1, PB2).
			self::open_marks( $id, $todo );
			return;
		}
		try {
			$have = self::marks_of( 'post', (string) $id, $todo );
			if ( null === $have ) {
				self::open_marks( $id, $todo );
				return;
			}
			$missing = array_values( array_diff( $todo, $have ) );
			if ( array() === $missing ) {
				return;
			}
			$state = self::calls()->read_post( $id );
			if ( false === $state ) {
				return;
			}
			$form = is_array( $state ) ? self::form( $id, $state, $override ) : null;
			if ( is_array( $form ) && self::skipped( $form['row'] ) ) {
				return;
			}
			$sha = is_array( $form ) ? self::store( $form ) : null;
			if ( null === $sha ) {
				self::open_marks( $id, $missing );
				return;
			}
			if ( ! self::calls()->insert_marks( 'post', (string) $id, $missing, $sha ) ) {
				self::log( 'the marks of post ' . $id . ' for the points ' . implode( ',', $missing ) . ' could not be written' );
			}
		} finally {
			self::give_lock( $name );
		}
	}

	/**
	 * Open marks for a post: its points are incomplete.
	 *
	 * @param int   $id     Post.
	 * @param int[] $points Numbers.
	 */
	private static function open_marks( $id, array $points ) {
		if ( ! self::calls()->insert_marks( 'post', (string) $id, $points, '' ) ) {
			self::log( 'neither the image nor an open mark of post ' . $id . ' could be written for the points ' . implode( ',', $points ) );
		}
	}

	/**
	 * The numbers among $points that have a mark of the object.
	 *
	 * @param string $kind   Kind.
	 * @param string $id     Id.
	 * @param int[]  $points Numbers.
	 * @return int[]|null Null when the marks could not be read.
	 */
	private static function marks_of( $kind, $id, array $points ) {
		global $wpdb;
		$table = self::table( 'marks' );
		$rows  = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT point FROM `$table` WHERE kind = %s AND object_id = %s AND point IN ( " . implode( ', ', array_map( 'intval', $points ) ) . ' )', $kind, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table, numbers cast.
		if ( null === $rows ) {
			return null;
		}
		return array_map(
			static function ( $row ) {
				return (int) $row['point'];
			},
			$rows
		);
	}

	/**
	 * The image of a post as a form for AB_MCP_Sync_Canon::encode().
	 *
	 * @param int   $id       Post.
	 * @param array $state    What read_post() read.
	 * @param array $override Columns that differ from the row now.
	 * @return array|null Null where the state is not one read_post() gives.
	 */
	public static function form( $id, array $state, array $override = array() ) {
		if ( ! isset( $state['row'], $state['meta'], $state['terms'] ) || ! is_array( $state['row'] ) ) {
			return null;
		}
		$row = $state['row'];
		foreach ( self::KEEP_COLUMNS as $column ) {
			unset( $row[ $column ] );
		}
		foreach ( $override as $column => $value ) {
			if ( array_key_exists( $column, $row ) ) {
				$row[ $column ] = (string) $value;
			}
		}
		$meta = array();
		foreach ( (array) $state['meta'] as $one ) {
			$key = (string) $one['meta_key'];
			if ( self::kept( $key ) || self::cache_key( $key ) ) {
				continue;
			}
			$meta[] = array( (int) $one['meta_id'], $key, null === $one['meta_value'] ? null : (string) $one['meta_value'] );
		}
		$terms = array();
		foreach ( (array) $state['terms'] as $one ) {
			$terms[] = array( (int) $one['term_taxonomy_id'], (int) $one['term_order'] );
		}
		return array(
			'v'     => 1,
			'kind'  => 'post',
			'id'    => (int) $id,
			'row'   => $row,
			'meta'  => $meta,
			'terms' => $terms,
		);
	}

	/**
	 * Write an image: encoded, deflated, in base64 pieces.
	 *
	 * @param array $form Form.
	 * @return string|null Its sha256, or null when it could not be written.
	 */
	private static function store( array $form ) {
		$text = AB_MCP_Sync_Canon::encode( $form );
		if ( '' === $text ) {
			return null;
		}
		$sha    = hash( 'sha256', $text );
		$packed = function_exists( 'gzdeflate' ) ? gzdeflate( $text, 6 ) : false;
		$kind   = 'deflate';
		if ( ! is_string( $packed ) ) {
			$packed = $text;
			$kind   = 'raw';
		}
		$pieces = str_split( base64_encode( $packed ), self::CHUNK ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the bytes as text in a text column.
		return self::calls()->write_pieces( $sha, $pieces, $kind, time() ) ? $sha : null;
	}

	/**
	 * An image as written, checked against its sha256.
	 *
	 * @param string $sha sha256.
	 * @return string|null The text of encode(), or null where it is missing,
	 *                     cut, or not that of its sha256.
	 */
	public static function image( $sha ) {
		global $wpdb;
		$table = self::table( 'images' );
		$rows  = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT seq, parts, form, data FROM `$table` WHERE sha = %s ORDER BY seq ASC", (string) $sha ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		if ( null === $rows || array() === $rows ) {
			return null;
		}
		$parts = (int) $rows[0]['parts'];
		$form  = (string) $rows[0]['form'];
		$data  = '';
		foreach ( $rows as $i => $row ) {
			if ( (int) $row['seq'] !== $i || (int) $row['parts'] !== $parts || (string) $row['form'] !== $form ) {
				return null;
			}
			$data .= (string) $row['data'];
		}
		if ( count( $rows ) !== $parts ) {
			return null;
		}
		$bytes = base64_decode( $data, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see store().
		if ( ! is_string( $bytes ) ) {
			return null;
		}
		if ( 'deflate' === $form ) {
			$bytes = function_exists( 'gzinflate' ) ? @gzinflate( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad bytes: false.
		} elseif ( 'raw' !== $form ) {
			return null;
		}
		return is_string( $bytes ) && hash_equals( (string) $sha, hash( 'sha256', $bytes ) ) ? $bytes : null;
	}

	/**
	 * Whether a meta key is of list (a) (never in an image, never written).
	 *
	 * @param string $key Meta key as stored.
	 * @return bool
	 */
	public static function kept( $key ) {
		$key = (string) $key;
		if ( in_array( $key, self::KEEP_META_KEYS, true ) ) {
			return true;
		}
		foreach ( self::KEEP_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a meta key is of list (b): a cache a builder makes from the
	 * page's data, not in the image, deleted by «Back to».
	 *
	 * @param string $key Meta key as stored.
	 * @return bool
	 */
	public static function cache_key( $key ) {
		self::load();
		return in_array( (string) $key, array_merge( AB_MCP_Builder_Caches::META, AB_MCP_Builder_Caches::elementor_keys() ), true );
	}

	/**
	 * Whether a change of this key counts: not one of lists (a) and (b).
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function counts( $key ) {
		return ! self::kept( $key ) && ! self::cache_key( $key );
	}

	/**
	 * Whether a row is of list (c): never recorded.
	 *
	 * @param array $row Row of the post.
	 * @return bool
	 */
	private static function skipped( array $row ) {
		$type = isset( $row['post_type'] ) ? (string) $row['post_type'] : '';
		return in_array( $type, AB_MCP_Sync_Exclusions::POST_TYPES, true ) || in_array( $type, self::SKIP_TYPES, true ) || ( isset( $row['post_status'] ) && 'auto-draft' === (string) $row['post_status'] );
	}

	/* ------------------------------------------------------------ points */

	/**
	 * The points that live now, by number, from OPTION read past every
	 * cache, at most every OPTION_SECONDS. Where it cannot be read, the
	 * points read before in this request.
	 *
	 * @return array<int,array{number:int,max_id:int,auto_drafts:int[],incomplete:int}>
	 */
	public static function live_points() {
		$now = time();
		if ( null === self::$points || $now - self::$points_at >= self::OPTION_SECONDS ) {
			$read = self::read_points();
			if ( null !== $read ) {
				self::$points    = $read;
				self::$points_at = $now;
			} elseif ( null === self::$points ) {
				self::log( 'the restore points could not be read' );
				return array();
			}
		}
		$out = array();
		foreach ( self::$points as $number => $point ) {
			if ( 0 === $point['expires'] || $point['expires'] > $now ) {
				$out[ $number ] = $point;
			}
		}
		return $out;
	}

	/**
	 * The points of OPTION, from its row.
	 *
	 * @return array|null Null when the row could not be read.
	 */
	private static function read_points() {
		global $wpdb;
		$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
		if ( null === $rows ) {
			return null;
		}
		$value = array();
		if ( isset( $rows[0]['option_value'] ) && is_serialized( (string) $rows[0]['option_value'] ) ) {
			$value = @unserialize( (string) $rows[0]['option_value'], array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- our own option; no class is made.
		}
		$out = array();
		foreach ( is_array( $value ) && isset( $value['points'] ) && is_array( $value['points'] ) ? $value['points'] : array() as $point ) {
			$number = is_array( $point ) && isset( $point['number'] ) ? (int) $point['number'] : 0;
			if ( $number <= 0 ) {
				continue;
			}
			$out[ $number ] = array(
				'number'      => $number,
				'expires'     => isset( $point['expires'] ) ? (int) $point['expires'] : 0,
				'max_id'      => isset( $point['max_id'] ) ? (int) $point['max_id'] : 0,
				'auto_drafts' => array_values( array_map( 'intval', isset( $point['auto_drafts'] ) ? (array) $point['auto_drafts'] : array() ) ),
				'incomplete'  => isset( $point['incomplete'] ) ? (int) $point['incomplete'] : 0,
			);
		}
		ksort( $out );
		return $out;
	}

	/* ------------------------------------------------------------- locks */

	/**
	 * The name of the lock of an object: the database, the prefix, the kind
	 * and the id, so that two sites on one server never meet (Regel 8).
	 *
	 * @param string $kind Kind.
	 * @param string $id   Id.
	 * @return string 50 characters.
	 */
	public static function lock_name( $kind, $id ) {
		global $wpdb;
		return 'ab_mcp_ro_' . sha1( self::database() . '|' . $wpdb->prefix . '|' . $kind . '|' . $id );
	}

	/**
	 * The name of the database, read once per request.
	 *
	 * @return string
	 */
	private static function database() {
		if ( null === self::$database ) {
			global $wpdb;
			$name           = $wpdb->get_var( 'SELECT DATABASE()' );
			self::$database = is_string( $name ) ? $name : (string) $wpdb->dbname;
		}
		return self::$database;
	}

	/**
	 * Take a named lock of the database.
	 *
	 * @param string $name    Name.
	 * @param int    $seconds Seconds to wait at most.
	 * @return bool Whether this connection holds it now.
	 */
	private static function take_lock( $name, $seconds ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, (int) $seconds ) );
	}

	/**
	 * Give a named lock back.
	 *
	 * @param string $name Name.
	 */
	private static function give_lock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
	}

	/* ---------------------------------------------------------- write back */

	/**
	 * Write every object with a closed mark of a point back to its image,
	 * raw, in one transaction: the row (all columns but list (a)), the meta
	 * rows (those of list (a) stay, the others are replaced by the image's,
	 * each with its meta_id and NULL as NULL), the relations to terms that
	 * still exist. A post that is gone comes back under its id. All or
	 * nothing: an open mark, an image that is missing or not that of its
	 * sha256, another post under the id (another guid), a meta_id of the
	 * image taken by a row of another object, or an error of the database
	 * rolls everything back. The caches and what is derived are not touched
	 * here (the run after it, G 5 of S1-2).
	 *
	 * @param int $point Number of the point.
	 * @return array{ok:bool,why:string,written:int,ids:int[]}
	 */
	public static function write_back( $point ) {
		global $wpdb;
		self::load();
		$out = array(
			'ok'      => false,
			'why'     => '',
			'written' => 0,
			'ids'     => array(),
		);
		if ( ! self::available() ) {
			$out['why'] = 'tables';
			return $out;
		}
		$engines = self::engines( array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, self::table( 'marks' ), self::table( 'images' ) ) );
		if ( true !== $engines ) {
			$out['why'] = 'engine';
			return $out;
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			$out['why'] = 'database';
			return $out;
		}
		try {
			$done = self::write_back_in( (int) $point );
		} catch ( Throwable $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
		if ( '' !== $done['why'] ) {
			$wpdb->query( 'ROLLBACK' );
			$out['why'] = $done['why'];
			return $out;
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$out['why'] = 'commit';
			return $out;
		}
		$out['ok']      = true;
		$out['written'] = count( $done['ids'] );
		$out['ids']     = $done['ids'];
		return $out;
	}

	/**
	 * The writes of write_back(), within its transaction.
	 *
	 * @param int $point Number.
	 * @return array{why:string,ids:int[]} why '' when every object is written.
	 */
	private static function write_back_in( $point ) {
		global $wpdb;
		$fail = static function ( $why ) {
			return array(
				'why' => $why,
				'ids' => array(),
			);
		};
		// A read of each table holds its metadata lock to the end of the
		// transaction: no ALTER comes in between (G 2).
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $wpdb->term_taxonomy, self::table( 'marks' ), self::table( 'images' ) ) as $table ) {
			if ( null === AB_MCP_Restore_Points_Calls::select( "SELECT 1 FROM `$table` LIMIT 1" ) ) {
				return $fail( 'database' );
			}
		}
		$marks_table = self::table( 'marks' );
		$marks       = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT object_id, sha FROM `$marks_table` WHERE point = %d AND kind = 'post'", $point ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
		if ( null === $marks ) {
			return $fail( 'database' );
		}
		usort(
			$marks,
			static function ( $a, $b ) {
				return (int) $a['object_id'] <=> (int) $b['object_id'];
			}
		);
		$ids = array();
		foreach ( $marks as $mark ) {
			if ( '' === (string) $mark['sha'] ) {
				return $fail( 'open' );
			}
			$text = self::image( (string) $mark['sha'] );
			$form = null === $text ? null : AB_MCP_Sync_Canon::decode( $text );
			if ( ! self::valid( $form, (int) $mark['object_id'] ) ) {
				return $fail( 'image' );
			}
			$why = self::write_post( $form );
			if ( '' !== $why ) {
				return $fail( $why );
			}
			$ids[] = (int) $form['id'];
		}
		return array(
			'why' => '',
			'ids' => $ids,
		);
	}

	/**
	 * Whether a decoded image is the form of a post this code writes.
	 *
	 * @param mixed $form Form.
	 * @param int   $id   Id the mark names.
	 * @return bool
	 */
	private static function valid( $form, $id ) {
		if ( ! is_array( $form ) || 1 !== ( $form['v'] ?? null ) || 'post' !== ( $form['kind'] ?? null ) || $id !== ( $form['id'] ?? null ) || ! isset( $form['row']['ID'], $form['row']['guid'] ) || ! is_array( $form['meta'] ?? null ) || ! is_array( $form['terms'] ?? null ) ) {
			return false;
		}
		if ( (string) $id !== (string) $form['row']['ID'] || array() !== array_diff( array_keys( $form['row'] ), AB_MCP_Sync_Rows::POST_COLUMNS ) ) {
			return false;
		}
		foreach ( $form['meta'] as $one ) {
			if ( ! is_array( $one ) || 3 !== count( $one ) || ! is_int( $one[0] ) || ! is_string( $one[1] ) || ! ( is_string( $one[2] ) || null === $one[2] ) ) {
				return false;
			}
		}
		foreach ( $form['terms'] as $one ) {
			if ( ! is_array( $one ) || 2 !== count( $one ) || ! is_int( $one[0] ) || ! is_int( $one[1] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Write one post back to its image, raw.
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else why not.
	 */
	private static function write_post( array $form ) {
		global $wpdb;
		$id  = (int) $form['id'];
		$row = $form['row'];
		$now = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT ID, guid FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) );
		if ( null === $now ) {
			return 'database';
		}
		if ( array() !== $now ) {
			if ( (string) $now[0]['guid'] !== (string) $row['guid'] ) {
				return 'guid';
			}
			$sets = array();
			foreach ( $row as $column => $value ) {
				if ( 'ID' !== $column ) {
					$sets[] = '`' . $column . '` = ' . $wpdb->prepare( '%s', (string) $value );
				}
			}
			$done = $wpdb->query( "UPDATE {$wpdb->posts} SET " . implode( ', ', $sets ) . $wpdb->prepare( ' WHERE ID = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- columns checked against POST_COLUMNS, values prepared.
		} else {
			$columns = array();
			$values  = array();
			foreach ( $row as $column => $value ) {
				$columns[] = '`' . $column . '`';
				$values[]  = $wpdb->prepare( '%s', (string) $value );
			}
			// The columns of list (a) as a new row has them.
			$columns[] = '`comment_count`';
			$values[]  = '0';
			$columns[] = '`to_ping`';
			$values[]  = "''";
			$columns[] = '`pinged`';
			$values[]  = "''";
			$done      = $wpdb->query( "INSERT INTO {$wpdb->posts} ( " . implode( ', ', $columns ) . ' ) VALUES ( ' . implode( ', ', $values ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- see above.
		}
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			return 'database';
		}
		$why = self::write_meta( $id, $form['meta'] );
		return '' !== $why ? $why : self::write_terms( $id, $form['terms'] );
	}

	/**
	 * Replace the meta rows of a post but those of list (a) by the image's.
	 *
	 * @param int   $id   Post.
	 * @param array $meta Rows of the image: [ meta_id, key, value|null ].
	 * @return string '' or why not.
	 */
	private static function write_meta( $id, array $meta ) {
		global $wpdb;
		$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT meta_id, meta_key FROM {$wpdb->postmeta} WHERE post_id = %d FOR UPDATE", $id ) );
		if ( null === $rows ) {
			return 'database';
		}
		$gone = array();
		foreach ( $rows as $row ) {
			if ( ! self::kept( (string) $row['meta_key'] ) ) {
				$gone[] = (int) $row['meta_id'];
			}
		}
		foreach ( array_chunk( $gone, 500 ) as $chunk ) {
			if ( false === $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ( " . implode( ', ', $chunk ) . ' )' ) || '' !== (string) $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids cast.
				return 'database';
			}
		}
		if ( array() === $meta ) {
			return '';
		}
		$want = array_map(
			static function ( $one ) {
				return (int) $one[0];
			},
			$meta
		);
		foreach ( array_chunk( $want, 500 ) as $chunk ) {
			$taken = AB_MCP_Restore_Points_Calls::select( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_id IN ( " . implode( ', ', $chunk ) . ' )' );
			if ( null === $taken ) {
				return 'database';
			}
			if ( array() !== $taken ) {
				return 'meta_id';
			}
		}
		// In commands of about CHUNK bytes; a single row goes as one, as
		// update_metadata() would send it.
		$batch = array();
		$size  = 0;
		foreach ( $meta as $one ) {
			$tuple = $wpdb->prepare( '( %d, %d, %s, ', $one[0], $id, $one[1] ) . ( null === $one[2] ? 'NULL' : $wpdb->prepare( '%s', $one[2] ) ) . ' )';
			if ( array() !== $batch && $size + strlen( $tuple ) > self::CHUNK ) {
				if ( ! self::insert_meta( $batch ) ) {
					return 'database';
				}
				$batch = array();
				$size  = 0;
			}
			$batch[] = $tuple;
			$size   += strlen( $tuple );
		}
		return array() === $batch || self::insert_meta( $batch ) ? '' : 'database';
	}

	/**
	 * Insert meta rows.
	 *
	 * @param string[] $values Prepared tuples.
	 * @return bool
	 */
	private static function insert_meta( array $values ) {
		global $wpdb;
		$done = $wpdb->query( "INSERT INTO {$wpdb->postmeta} ( meta_id, post_id, meta_key, meta_value ) VALUES " . implode( ', ', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared.
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * Replace the relations of a post to terms by the image's, as far as the
	 * term is still there; those of link categories stay.
	 *
	 * @param int   $id    Post.
	 * @param array $terms Rows of the image: [ term_taxonomy_id, term_order ].
	 * @return string '' or why not.
	 */
	private static function write_terms( $id, array $terms ) {
		global $wpdb;
		$done = $wpdb->query( $wpdb->prepare( "DELETE tr FROM {$wpdb->term_relationships} AS tr LEFT JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND ( tt.taxonomy IS NULL OR tt.taxonomy <> 'link_category' )", $id ) );
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			return 'database';
		}
		if ( array() === $terms ) {
			return '';
		}
		$order = array();
		foreach ( $terms as $one ) {
			$order[ (int) $one[0] ] = (int) $one[1];
		}
		$there = AB_MCP_Restore_Points_Calls::select( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ( " . implode( ', ', array_keys( $order ) ) . ' )' );
		if ( null === $there ) {
			return 'database';
		}
		$values = array();
		foreach ( $there as $row ) {
			$tt       = (int) $row['term_taxonomy_id'];
			$values[] = $wpdb->prepare( '( %d, %d, %d )', $id, $tt, $order[ $tt ] );
		}
		if ( array() === $values ) {
			return '';
		}
		$done = $wpdb->query( "INSERT INTO {$wpdb->term_relationships} ( object_id, term_taxonomy_id, term_order ) VALUES " . implode( ', ', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared.
		return false !== $done && '' === (string) $wpdb->last_error ? '' : 'database';
	}

	/**
	 * Whether every table is InnoDB.
	 *
	 * @param string[] $tables Full names.
	 * @return true|string[] The tables that are not.
	 */
	public static function engines( array $tables ) {
		global $wpdb;
		$in   = implode( ', ', array_fill( 0, count( $tables ), '%s' ) );
		$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ( $in )", $tables ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $rows ) {
			return $tables;
		}
		$by = array();
		foreach ( $rows as $row ) {
			$by[ (string) $row['name'] ] = (string) $row['engine'];
		}
		$not = array();
		foreach ( $tables as $table ) {
			if ( ! isset( $by[ $table ] ) || 0 !== strcasecmp( $by[ $table ], 'InnoDB' ) ) {
				$not[] = $table;
			}
		}
		return array() === $not ? true : $not;
	}

	/* ------------------------------------------------------------ tables */

	/**
	 * The full name of a table on this site.
	 *
	 * @param string $table 'marks' or 'images'.
	 * @return string
	 */
	public static function table( $table ) {
		global $wpdb;
		return $wpdb->prefix . self::TABLES[ $table ];
	}

	/**
	 * On activation and admin_init: make or bring up the tables when the
	 * stored version is not this one, not while a failed attempt is younger
	 * than RETRY. Nothing on a network.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( self::DB_OPTION, '' );
		if ( (string) self::VERSION === $stored || is_multisite() ) {
			return;
		}
		if ( preg_match( '/^failed:(\d+):(\d+)\z/', $stored, $m ) && (string) self::VERSION === $m[1] && time() - (int) $m[2] < self::RETRY ) {
			return;
		}
		self::install();
	}

	/**
	 * Make or bring up the tables with dbDelta() and check them.
	 *
	 * @return string[] What is missing afterwards; empty when all is there.
	 */
	public static function install() {
		global $wpdb;
		self::$status = null;
		if ( is_multisite() ) {
			return array( 'multisite' );
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$collate = $wpdb->get_charset_collate();
		$sql     = array();
		foreach ( array_keys( self::TABLES ) as $table ) {
			$lines = array();
			foreach ( self::COLUMNS[ $table ] as $column => $definition ) {
				$lines[] = $column . ' ' . $definition;
			}
			$lines = array_merge( $lines, self::KEYS[ $table ] );
			$sql[] = 'CREATE TABLE ' . self::table( $table ) . " (\n" . implode( ",\n", $lines ) . "\n) " . $collate . ';';
		}
		dbDelta( $sql );
		$problems = self::check();
		update_option( self::DB_OPTION, array() === $problems ? (string) self::VERSION : 'failed:' . self::VERSION . ':' . time(), true );
		self::$status = null;
		return $problems;
	}

	/**
	 * Whether the two tables can be used: not on a network, this version
	 * stored, every table, column and unique key there. Read once per
	 * request.
	 *
	 * @return bool
	 */
	public static function available() {
		if ( null === self::$status ) {
			self::$status = ! is_multisite() && (string) self::VERSION === (string) get_option( self::DB_OPTION, '' ) && array() === self::check();
		}
		return self::$status;
	}

	/**
	 * What is missing: a table, a column, a unique key.
	 *
	 * @return string[] Empty when all is there.
	 */
	public static function check() {
		global $wpdb;
		$problems = array();
		foreach ( array_keys( self::TABLES ) as $table ) {
			$name  = self::table( $table );
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );
			if ( $name !== $found ) {
				$problems[] = 'table ' . $name . ' missing';
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$columns = (array) $wpdb->get_col( "SHOW COLUMNS FROM `$name`", 0 );
			foreach ( array_diff( array_keys( self::COLUMNS[ $table ] ), $columns ) as $column ) {
				$problems[] = 'column ' . $name . '.' . $column . ' missing';
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
			$unique = (array) $wpdb->get_col( "SHOW INDEX FROM `$name` WHERE Non_unique = 0", 2 );
			foreach ( array_diff( self::UNIQUE[ $table ], $unique ) as $key ) {
				$problems[] = 'unique key ' . $name . '.' . $key . ' missing';
			}
		}
		return $problems;
	}

	/**
	 * Drop the tables of the current site and remove their version
	 * (uninstall.php).
	 */
	public static function uninstall() {
		global $wpdb;
		foreach ( array_keys( self::TABLES ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- our own tables, by their fixed names.
			$wpdb->query( 'DROP TABLE IF EXISTS `' . self::table( $table ) . '`' );
		}
		delete_option( self::DB_OPTION );
		self::$status = null;
	}

	/* ------------------------------------------------------------ helpers */

	/**
	 * Load what recording and writing back read: the raw readers, the
	 * encoding, the lists. Only where a point stands.
	 */
	private static function load() {
		require_once __DIR__ . '/sync/class-sync-canon.php';
		require_once __DIR__ . '/sync/class-sync-exclusions.php';
		require_once __DIR__ . '/builders/write/class-builder-caches.php';
	}

	/**
	 * Note what could not be recorded in PHP's error log.
	 *
	 * @param string $what What.
	 */
	private static function log( $what ) {
		error_log( 'AlphaBridge restore points: ' . $what . '.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the only trace where nothing else can be written.
	}
}

/**
 * The calls of the restore points to the database that a test can stand in
 * for: reading a post, writing the pieces of an image, writing marks.
 */
final class AB_MCP_Restore_Points_Calls {

	/**
	 * A post as stored: its row, its meta rows with NULL as NULL, its
	 * relations to terms (not those of link categories: a link and a post
	 * share the column object_id).
	 *
	 * @param int $id Post id.
	 * @return array{row:array,meta:array,terms:array}|false|null False when
	 *         there is no such post, null when it could not be read.
	 */
	public function read_post( $id ) {
		global $wpdb;
		$id  = (int) $id;
		$row = AB_MCP_Sync_Rows::post( $id );
		if ( ! is_array( $row ) ) {
			return $row;
		}
		$meta  = self::select( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC", $id ) );
		$terms = self::select( $wpdb->prepare( "SELECT tr.term_taxonomy_id, tr.term_order FROM {$wpdb->term_relationships} AS tr LEFT JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND ( tt.taxonomy IS NULL OR tt.taxonomy <> 'link_category' ) ORDER BY tr.term_taxonomy_id ASC", $id ) );
		if ( null === $meta || null === $terms ) {
			return null;
		}
		return array(
			'row'   => $row,
			'meta'  => $meta,
			'terms' => $terms,
		);
	}

	/**
	 * Write the pieces of an image, each with REPLACE (a piece that is there
	 * gets its time renewed).
	 *
	 * @param string   $sha    sha256 of the image.
	 * @param string[] $pieces Pieces, in order.
	 * @param string   $form   'deflate' or 'raw'.
	 * @param int      $now    Time.
	 * @return bool Whether every piece was written.
	 */
	public function write_pieces( $sha, array $pieces, $form, $now ) {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'images' );
		$parts = count( $pieces );
		foreach ( array_values( $pieces ) as $seq => $piece ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own table by its fixed name.
			$done = $wpdb->query( $wpdb->prepare( "REPLACE INTO `$table` ( sha, seq, parts, form, length, time, data ) VALUES ( %s, %d, %d, %s, %d, %d, %s )", $sha, $seq, $parts, $form, strlen( $piece ), (int) $now, $piece ) );
			if ( false === $done || '' !== (string) $wpdb->last_error ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Insert the marks of an object for some points; a mark that is there
	 * stays (INSERT IGNORE: the first one written counts).
	 *
	 * @param string $kind   Kind of the object.
	 * @param string $id     Its id.
	 * @param int[]  $points Numbers of the points.
	 * @param string $sha    sha256 of its image, '' for open marks.
	 * @return bool Whether the command ran.
	 */
	public function insert_marks( $kind, $id, array $points, $sha ) {
		global $wpdb;
		if ( array() === $points ) {
			return true;
		}
		$table  = AB_MCP_Restore_Points::table( 'marks' );
		$values = array();
		foreach ( $points as $point ) {
			$values[] = $wpdb->prepare( '( %s, %s, %d, %s )', (string) $kind, (string) $id, (int) $point, (string) $sha );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- our own table, values prepared above.
		$done = $wpdb->query( "INSERT IGNORE INTO `$table` ( kind, object_id, point, sha ) VALUES " . implode( ', ', $values ) );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * The rows of a SELECT: a list, empty when there are none, null when it
	 * did not run (the three answers of AB_MCP_Sync_Rows).
	 *
	 * @param string $sql Prepared statement.
	 * @return array[]|null
	 */
	public static function select( $sql ) {
		global $wpdb;
		$ran = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared by the caller; the stored bytes are the point.
		if ( false === $ran || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		$out = array();
		foreach ( is_array( $wpdb->last_result ) ? $wpdb->last_result : array() as $row ) {
			$out[] = (array) $row;
		}
		return $out;
	}
}
