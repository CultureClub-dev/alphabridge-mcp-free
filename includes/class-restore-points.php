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
 * WHAT ONLY GOES BACK WHERE THE ASSISTANT CHANGED IT (H, part 2c): terms
 * (categories, tags, menus) and option rows (settings, widgets, the
 * theme). run_tool() sets a mark around the call of a writing tool that
 * holds the point lock (ai_changes()); only while it stands are they
 * recorded, at the core's announcements and where Free writes past them.
 * The image of a term: its row, its rows in term_taxonomy without the
 * count, its meta rows with their meta_id and NULL as NULL. The image of
 * an option row, by its exact name: its value and its flag; never one of
 * AB_MCP_Sync_Exclusions (transients, cron, the identity of the site, this
 * plugin's own), the active plugins or the roles. One that is made now has
 * no image and stays; one only a person changed has none and stays too.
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
 * incomplete for good, never silently short of the object. Where not even
 * open marks go in, the point notes in OPTION that it is incomplete since
 * then (C 4, note_incomplete()), and records nothing further.
 *
 * THE HOOKS (hook()): the core's announcements before a post, its meta or
 * its relations to terms are written (wp-includes/post.php, meta.php and
 * taxonomy.php of 7.1.3, read for part 1a), and transition_post_status for
 * wp_publish_post(), which writes the status by SQL before it: the image is
 * then the row with the old status. Also WooCommerce's own announcements
 * before it saves a product and before it writes the stock by SQL (an
 * order books it): it writes both past the core's. Free calls
 * before_change() itself where it writes past them: the undo of builder
 * data and of meta, the writer of SeedProd, and its own tool before the
 * terms of a taxonomy that sorts them (the core rewrites term_order there
 * without an announcement); for terms and option rows (H) the undo of
 * term meta and of widgets, and the switch of a theme.
 *
 * THE POINTS are read from OPTION (no autoload) past every cache, at each
 * change (a point another request saved meanwhile is never missed), and
 * written raw only under its short lock (OPTION_LOCK), with a current read
 * before (FOR UPDATE: not the snapshot of a transaction of the caller),
 * then read back: array( 'points' => array( array(
 * 'number' (rising, never used twice), 'id', 'time', 'origin' (auto or
 * hand), 'user', 'login', 'expires' (0: none), 'max_id', 'auto_drafts' =>
 * int[], 'later' => int[], 'max_term', 'max_option', 'incomplete' => 0 or
 * a time ) ), 'next' (the last number), 'first' (the confirmation of the
 * role whose first point is set), 'ended' and 'expired' (the notes of the
 * card), 'clean' ). A post with an id above max_id, or one of auto_drafts,
 * was made after the point and needs no image; so a term above max_term
 * and an option row above max_option (H). later names the posts whose time
 * of change lay after the point when it was set (a post scheduled for
 * later), for the check of «Back to» (S1-2). MARK says whether any point
 * stands.
 *
 * HOW LONG A POINT LIVES: until it leaves OPTION. Until then every change
 * is recorded for it and «Back to» goes with it, also where its time is
 * over; only drop_expired() lets it fall for that. The ends follow the
 * edition that holds now (follow_edition()): with Pro none, after Pro
 * days() days from the moment this plugin notices. No point falls because
 * there are more than max_points(); only no new one is set. Both under the
 * short lock, in this order, and neither while the copy goes back
 * (settle()).
 *
 * WHERE POINTS HOLD (applies()): outside a network, on a site whose role
 * staging is confirmed here and which has a pair, with the two tables,
 * every table of the content and these two InnoDB, on a database server
 * that holds two named locks side by side (MySQL from 5.7.5, MariaDB from
 * 10.0.2; decision of the lead on PB3). Only there the card offers points
 * and a point is set. A point is set, and the tables cleaned, only under
 * the POINT LOCK (GET_LOCK, bound to the connection), which every writing
 * tool on a confirmed staging site holds from before its first point to
 * after its call (run_tool(), gate()): so every call of the assistant lies
 * wholly before or after a point (build rule 8). The points end only on a
 * stored decision (P1 of the Steuerung): a role other than staging stored
 * here (on_role_stored()), or an activation of the plugin: what was changed
 * while nothing recorded has no image. A request that only reads the role
 * as not staging (AB_MCP_Staging::role(); the live site after a push of the
 * host, with the push branch) records nothing and ends nothing; a point
 * its change leaves without an image is incomplete (rest()).
 *
 * THE ROOM (F, H4): where the images that marks of live points name come to
 * more than bytes() (100 MB, a filter) less 8 MB, the restore points are
 * full: the gate lets no writing tool run (sentence 36), the card says
 * sentence 35, until a point falls. Recording itself never refuses.
 * INCOMPLETE (C 4): a point with an open mark or a note in OPTION; the
 * card says sentence 46 with the time of the change (incomplete()).
 *
 * «BACK TO» (go_back(), S1-2): under the point lock, in one transaction,
 * every object with a mark of the point goes back to its image (terms
 * first, then option rows, then posts), also after a change by hand
 * (A7), the posts made since go to the trash, the younger points fall,
 * and OPTION keeps the result of the run with its numbers; or nothing
 * changes. Where the answer of the COMMIT is lost, the result is read
 * again on a new connection (A6). Writers of OPTION compare and set, so
 * none overwrites what «Back to» wrote with what it read before.
 *
 * THE CHECK AT THE END (on_shutdown(); after GitHub-Codex r2 on #203): a
 * request can miss a point saved after it began, where it read MARK at its
 * beginning (autoload), read the points from the snapshot of a transaction
 * of its caller, or where the core rewrote term_order with no announcement
 * before (set_object_terms). So each request notes the posts it wrote in a
 * way that needs an image (the filters of the recording; the type at the
 * end) and when; at its end, where it wrote, a point saved since it began
 * is noted incomplete where one of those writes came after it with no mark
 * of the post for it. Older points never. Never in an open transaction of
 * the caller (its log line instead); where the check fails, its log line.
 * Where no point can stand (a network, or no role staging stored here),
 * the end reads nothing.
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

	/** Seconds before_change() waits for the lock of an object at most. */
	const OBJECT_WAIT = 5;

	/** Bytes of a piece of an image at most (base64 of the deflated image). */
	const CHUNK = 524288;

	/** Seconds setting a point, «Save this state» and a writing tool wait for the point lock at most. */
	const POINT_WAIT = 10;

	/** The short lock of OPTION: a row of its own in the options table. */
	const OPTION_LOCK = 'ab_mcp_restore_points_lock';

	/** Seconds after which the short lock of OPTION counts as left behind. */
	const OPTION_LOCK_STALE = 10;

	/** Rows of each table a clean-up removes per call at most. */
	const CLEAN_ROWS = 1000;

	/** Posts of an account read per piece before they go to another one (A3 after Codex). */
	const READ_ROWS = 1000;

	/** Seconds an image no mark names stays before a clean-up takes it. */
	const CLEAN_AGE = 3600;

	/** The points of the free edition and their days (Naht 1: two filters). */
	const MAX_POINTS = 3;
	const DAYS       = 7;

	/**
	 * The room of the images (F, H4): 100 MB, a filter may give another;
	 * full is more than that less RESERVE, counted at the gate only.
	 */
	const BYTES   = 104857600;
	const RESERVE = 8388608;

	/** Who set a point: the first one of a confirmation, or a person. */
	const ORIGIN_AUTO = 'auto';
	const ORIGIN_HAND = 'hand';

	/**
	 * The tables of the content that must be InnoDB, as properties of $wpdb;
	 * comments, whose statuses «Back to» puts back with a post out of the
	 * trash (untrash_comments(); GitHub-Codex on #204).
	 */
	const CONTENT_TABLES = array( 'posts', 'postmeta', 'term_relationships', 'terms', 'term_taxonomy', 'termmeta', 'options', 'comments' );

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

	/** @var array|null The points read last from OPTION in this request. */
	private static $points = null;

	/** @var bool Whether this request holds the short lock of OPTION: its reads of OPTION are then current. */
	private static $option_held = false;

	/** @var array<string,string> Objects this request recorded, by kind:id, for which points. */
	private static $seen = array();

	/** @var array|null What status() found in this request. */
	private static $status = null;

	/** @var array|null Whether points hold here, and if not why (why_not()), once per request. */
	private static $applies = null;

	/** @var int How often this request holds the point lock (0: not). */
	private static $point_depth = 0;

	/** @var bool Whether the first reading of OPTION in this request failed (B4 after Codex). */
	private static $unread = false;

	/** @var bool Whether the gate of this call could not set the first point (B5 after Codex). */
	private static $first_failed = false;

	/** @var string|null OPTION as the last read_state() of this request found it, for the compare-and-set of write_state(). */
	private static $row_read = null;

	/** @var int[] term_taxonomy_ids whose relations write_terms() took away or put back, for their counts after «Back to». */
	private static $terms_touched = array();

	/** @var int[] term_taxonomy_ids of the terms write_term() put back, for their caches after «Back to». */
	private static $terms_written = array();

	/** @var array<int,array> term_id => array( slug, taxonomies ) of the terms «Back to» writes back, as their images have them (write_term()). */
	private static $term_ends = array();

	/** @var bool Whether a writing tool of the assistant runs now under the point lock (H; ai_changes()). */
	private static $ai = false;

	/** @var float|null When this request began, for the check at its end (on_shutdown()). */
	private static $begun = null;

	/** @var array<int,int> Posts this request wrote in a way that needs an image, with the time of the last such write; 0 for posts not known by id. */
	private static $wrote = array();

	/** @var array<int,bool> Of those, the posts it deleted (the core moves their children by SQL). */
	private static $gone = array();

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
		self::$seen                = array();
		self::$status              = null;
		self::$applies             = null;
		self::$point_depth         = 0;
		self::$unread              = false;
		self::$first_failed        = false;
		self::$row_read            = null;
		self::$terms_touched       = array();
		self::$terms_written       = array();
		self::$ai                  = false;
		self::$begun               = microtime( true );
		self::$wrote               = array();
		self::$gone                = array();
	}

	/* ------------------------------------------------------------- hooks */

	/**
	 * Hook the recording and the tables (on load of the plugin).
	 */
	public static function hook() {
		self::$begun = self::request_began();
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ), 10, 0 );
		// Every call of wp-admin, admin-ajax and the heartbeat included,
		// removes a piece of what is left after a point fell (n2).
		add_action( 'admin_init', array( __CLASS__, 'clean_on_admin' ), 20, 0 );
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
		// Two ways of the core that write posts by SQL with no announcement
		// before (A2 and A3 after Codex).
		add_action( 'load-upload.php', array( __CLASS__, 'on_media_attach' ), PHP_INT_MIN, 0 );
		add_action( 'delete_user', array( __CLASS__, 'on_delete_user' ), PHP_INT_MIN, 2 );
		// WooCommerce writes the stock by SQL and post_modified with
		// $wpdb->update, past the core's announcements; these are its own
		// before them (option O2 of the probe, 19.12.2026).
		foreach ( self::SHOP_ANNOUNCEMENTS as $announcement ) {
			add_action( $announcement, array( __CLASS__, 'on_shop_item' ), PHP_INT_MIN, 1 );
		}
		// What only goes back where the assistant changed it (H, part 2c):
		// the core's announcements before a term, its meta and an option
		// row are written (wp-includes/taxonomy.php, meta.php, option.php of
		// 7.1.3). Each asks first whether a tool of the assistant runs.
		add_action( 'edit_terms', array( __CLASS__, 'on_term' ), PHP_INT_MIN, 1 );
		add_action( 'pre_delete_term', array( __CLASS__, 'on_term' ), PHP_INT_MIN, 1 );
		add_action( 'edit_term_taxonomies', array( __CLASS__, 'on_term_children' ), PHP_INT_MIN, 1 );
		add_action( 'add_term_meta', array( __CLASS__, 'on_term' ), PHP_INT_MIN, 1 );
		add_action( 'update_term_meta', array( __CLASS__, 'on_update_term_meta' ), PHP_INT_MIN, 2 );
		add_action( 'delete_term_meta', array( __CLASS__, 'on_delete_term_meta' ), PHP_INT_MIN, 1 );
		add_action( 'add_option', array( __CLASS__, 'on_option' ), PHP_INT_MIN, 1 );
		add_action( 'update_option', array( __CLASS__, 'on_option' ), PHP_INT_MIN, 1 );
		add_action( 'delete_option', array( __CLASS__, 'on_option' ), PHP_INT_MIN, 1 );
		// The core rewrites term_order by SQL with no announcement before and
		// says so after; counted for the check at the end (GitHub-Codex r2).
		add_action( 'set_object_terms', array( __CLASS__, 'on_set_terms' ), PHP_INT_MIN, 5 );
		// Last, after whatever else writes at the end of the request.
		add_action( 'shutdown', array( __CLASS__, 'on_shutdown' ), PHP_INT_MAX, 0 );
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
		self::load();
		if ( ! is_object( $post ) || ! self::skipped( get_object_vars( $post ) ) ) {
			self::wrote( $post_id, true );
		}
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
			// The core hangs them elsewhere by SQL: unread, the points are
			// short of them (C 4).
			self::log( 'the children of post ' . $post_id . ' could not be read before its deletion' );
			self::note_incomplete( array_keys( self::live_points() ) );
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
		if ( ! self::counts( $meta_key ) ) {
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
		// The key first: a key that needs no image (_edit_lock) reads no
		// point (n3 after the confirmation by Codex; so the other two).
		// before_change() reads the points.
		if ( ! self::counts( $meta_key ) ) {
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
		if ( ! self::counts( $meta_key ) ) {
			return;
		}
		// With delete_all the core names no post (0): posts not known by id.
		self::wrote( $object_id );
		if ( ! self::active() ) {
			return;
		}
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $meta_ids ) ) );
		if ( array() === $ids ) {
			return;
		}
		$rows = AB_MCP_Restore_Points_Calls::select( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_id IN ( " . implode( ', ', $ids ) . ' ) ORDER BY post_id ASC' );
		if ( null === $rows ) {
			// With delete_all the rows can belong to any post: unread, the
			// points are short of them (C 4).
			self::log( 'the posts of meta rows ' . implode( ',', $ids ) . ' could not be read before their deletion' );
			self::note_incomplete( array_keys( self::live_points() ) );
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
	 * load-upload.php (wp-admin/admin.php :390 of WordPress 7.1.3), before
	 * «Attach» and «Detach» in the media library: wp_media_attach_action()
	 * then writes post_parent by SQL with no announcement before
	 * (wp-admin/includes/media.php :3875 and :3877, from upload.php :283
	 * and :287). The fields as WP_Media_List_Table::current_action() reads
	 * them, the nonce of the list as upload.php checks it, each image the
	 * person may edit (as the core skips the others).
	 */
	public static function on_media_attach() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce of the list is checked below, as upload.php checks it.
		if ( ! isset( $_REQUEST['media'] ) || ( ! isset( $_REQUEST['found_post_id'] ) && ! isset( $_REQUEST['parent_post_id'] ) ) ) {
			return;
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-media' ) ) {
			return;
		}
		$ids = array();
		foreach ( (array) wp_unslash( $_REQUEST['media'] ) as $id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each one cast to an id.
			if ( current_user_can( 'edit_post', (int) $id ) ) {
				$ids[] = (int) $id;
				self::wrote( (int) $id );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! self::active() ) {
			return;
		}
		foreach ( $ids as $id ) {
			self::before_change( 'post', $id );
		}
	}

	/**
	 * delete_user (wp-admin/includes/user.php :386 of WordPress 7.1.3):
	 * where the posts of the account go to another one, the core then
	 * writes their post_author all at once by SQL (:425). Each post a point
	 * knows, read in pieces of READ_ROWS; where a piece cannot be read, the
	 * points are incomplete. Where the posts are deleted instead, each goes
	 * through wp_delete_post() (before_delete_post).
	 *
	 * @param int      $user_id  Account.
	 * @param int|null $reassign Account that gets the posts; null where they are deleted.
	 */
	public static function on_delete_user( $user_id, $reassign = null ) {
		if ( null === $reassign ) {
			return;
		}
		// Its posts are not known by id without reading them.
		self::wrote( 0 );
		if ( ! self::active() ) {
			return;
		}
		global $wpdb;
		$live = self::live_points();
		if ( array() === $live ) {
			// The last point went since active(): nothing to record (GitHub-Codex on #203).
			return;
		}
		$max   = max( array_map( 'intval', array_column( $live, 'max_id' ) ) );
		$after = 0;
		do {
			$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_author = %d AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT %d", (int) $user_id, $after, $max, self::READ_ROWS ) );
			if ( null === $rows ) {
				self::log( 'the posts of account ' . (int) $user_id . ' could not be read before they go to another one' );
				self::note_incomplete( array_keys( self::live_points() ) );
				return;
			}
			foreach ( $rows as $row ) {
				$after = (int) $row['ID'];
				self::before_change( 'post', $after );
			}
		} while ( count( $rows ) === self::READ_ROWS );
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
		self::wrote( (int) $post->ID );
		$points = self::active();
		if ( array() !== $points ) {
			self::record( 'post', (int) $post->ID, $points, array( 'post_status' => (string) $old_status ) );
		}
	}

	/* ------------------------------------------- only the assistant (H) */

	/**
	 * edit_terms (wp_update_term(), wp-includes/taxonomy.php :3398, before
	 * the row of the term and before its row in term_taxonomy :3446, whose
	 * own announcement edit_term_taxonomy :3444 follows with no way out
	 * between and else comes only before a count, :4252 and :4283),
	 * pre_delete_term (:2111, before anything of the term goes) and
	 * add_term_meta (meta.php :128): the term, while a tool of the
	 * assistant runs. A term made since has no mark and stays as it is:
	 * wp_insert_term() announces edit_terms only for a name that gives no
	 * slug (:2635, after the insert; the core calls that unreachable).
	 *
	 * @param int $term_id Term.
	 */
	public static function on_term( $term_id ) {
		if ( self::$ai ) {
			self::before_change( 'term', (int) $term_id );
		}
	}

	/**
	 * edit_term_taxonomies (taxonomy.php :2131, before the children of a
	 * term that goes get its parent): each child.
	 *
	 * @param int[] $tt_ids term_taxonomy_ids of the children.
	 */
	public static function on_term_children( $tt_ids ) {
		if ( self::$ai ) {
			self::terms_of( 'term_taxonomy', 'term_taxonomy_id', $tt_ids );
		}
	}

	/**
	 * update_term_meta (meta.php :306, by its meta_id :970; before the row).
	 *
	 * @param int $meta_id Row.
	 * @param int $term_id Term.
	 */
	public static function on_update_term_meta( $meta_id, $term_id ) {
		if ( self::$ai ) {
			self::before_change( 'term', (int) $term_id );
		}
	}

	/**
	 * delete_term_meta (meta.php :500, also for every term with delete_all,
	 * and by meta_id :1066; before the rows go): each term of the rows.
	 *
	 * @param int[] $meta_ids Rows.
	 */
	public static function on_delete_term_meta( $meta_ids ) {
		if ( self::$ai ) {
			self::terms_of( 'termmeta', 'meta_id', $meta_ids );
		}
	}

	/**
	 * Record the terms rows of a table belong to; where they cannot be
	 * read, the points are short of them (C 4).
	 *
	 * @param string $table  term_taxonomy or termmeta (a property of $wpdb).
	 * @param string $column Its key.
	 * @param mixed  $ids    Values of the key.
	 */
	private static function terms_of( $table, $column, $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( array() === $ids || ! self::active() ) {
			return;
		}
		$rows = AB_MCP_Restore_Points_Calls::select( "SELECT DISTINCT term_id FROM {$wpdb->$table} WHERE $column IN ( " . implode( ', ', $ids ) . ' ) ORDER BY term_id ASC' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column from the two callers, numbers cast.
		if ( null === $rows ) {
			self::log( 'the terms of ' . $table . ' rows ' . implode( ',', $ids ) . ' could not be read before their change' );
			self::note_incomplete( array_keys( self::live_points() ) );
			return;
		}
		foreach ( $rows as $row ) {
			self::before_change( 'term', (int) $row['term_id'] );
		}
	}

	/**
	 * add_option, update_option and delete_option (option.php :1140, :943
	 * and :1227, each before the row is written; add_option() can replace
	 * a row that is there, ON DUPLICATE KEY UPDATE :1142): the row, while a
	 * tool of the assistant runs. wp_set_option_autoload_values() writes
	 * the flag past them (:461); switch_theme() calls it, and the tool that
	 * switches the theme records both rows before.
	 *
	 * @param string $name Option.
	 */
	public static function on_option( $name ) {
		if ( self::$ai ) {
			self::before_change( 'option', (string) $name );
		}
	}

	/**
	 * The mark «the assistant changes» (H): run_tool() sets it around the
	 * call of a writing tool that holds the point lock (gate()); only while
	 * it stands, terms and option rows are recorded.
	 *
	 * @param bool $on Whether a tool of the assistant runs now.
	 * @return bool What it was before (to set it back after the call).
	 */
	public static function ai_changes( $on ) {
		$was      = self::$ai;
		self::$ai = (bool) $on && self::$point_depth > 0;
		return $was;
	}

	/**
	 * Whether an option row can be recorded: none of AB_MCP_Sync_Exclusions
	 * (transients, cron, rewrite_rules, the options of this plugin, the
	 * identity of the site), not the active plugins, not the roles.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function recorded_option( $name ) {
		global $wpdb;
		$name = (string) $name;
		self::load();
		return '' !== $name && ! AB_MCP_Sync_Exclusions::option( $name ) && ! in_array( $name, array( 'active_plugins', $wpdb->prefix . 'user_roles' ), true );
	}

	/* --------------------------------------------------------- recording */

	/**
	 * Keep the object as it stands, right before a change, for every point
	 * that lives, is complete and has no mark of it yet. Never changes or
	 * stops the change; holds it up by OBJECT_WAIT seconds at most.
	 *
	 * A term (by its term_id) or an option row (by its exact name) only
	 * while a tool of the assistant runs (H): one only a person changed has
	 * no image and stays; sentence 48 says so.
	 *
	 * @param string     $kind 'post', 'term' or 'option'.
	 * @param int|string $id   Id of the object (the name of an option).
	 */
	public static function before_change( $kind, $id ) {
		if ( 'post' === $kind ) {
			if ( (int) $id > 0 ) {
				self::wrote( (int) $id );
				$points = self::active();
				if ( array() !== $points ) {
					self::record( 'post', (int) $id, $points, array() );
				}
			}
			return;
		}
		if ( ! self::$ai ) {
			return;
		}
		if ( 'term' === $kind ) {
			$id    = (int) $id;
			$known = $id > 0;
		} else {
			$id    = (string) $id;
			$known = 'option' === $kind && self::recorded_option( $id );
		}
		if ( ! $known ) {
			return;
		}
		$points = self::active();
		if ( array() !== $points ) {
			self::record( $kind, $id, $points, array() );
		}
	}

	/**
	 * The live points with a mark of an object, read before a change that
	 * may turn out to have changed nothing, so that unmark() takes back only
	 * the marks this change set (the widget areas of a theme switch, A after
	 * the confirmation by Codex).
	 *
	 * @param string $kind 'term' or 'option'.
	 * @param string $id   Id (the name of an option).
	 * @return int[]|null Numbers; null where nothing is recorded now (no
	 *                    tool of the assistant, no point) or the marks
	 *                    cannot be read: then nothing is taken back.
	 */
	public static function marked( $kind, $id ) {
		if ( ! self::$ai ) {
			return null;
		}
		$points = self::active();
		if ( array() === $points ) {
			return null;
		}
		self::load();
		return self::available() ? self::marks_of( (string) $kind, (string) $id, array_keys( $points ) ) : null;
	}

	/**
	 * Take back the marks of an object that a change set where it changed
	 * nothing after all: those of the live points but $kept (what marked()
	 * read before). The object then stays as it is, also after a change
	 * by hand; its image goes with a clean-up where no mark names it.
	 * Where the marks cannot be removed they stay, and the log says so.
	 *
	 * @param string $kind 'term' or 'option'.
	 * @param string $id   Id (the name of an option).
	 * @param int[]  $kept Numbers of the points whose marks stay.
	 */
	public static function unmark( $kind, $id, array $kept ) {
		if ( ! self::$ai ) {
			return;
		}
		$points = array_values( array_diff( array_keys( self::live_points() ), array_map( 'intval', $kept ) ) );
		if ( array() === $points ) {
			return;
		}
		if ( ! self::calls()->drop_marks_of( (string) $kind, (string) $id, $points ) ) {
			self::log( 'the marks of ' . $kind . ' ' . $id . ' for the points ' . implode( ',', $points ) . ' could not be taken back' );
		}
	}

	/**
	 * set_object_terms, after the core wrote the terms of an object: where
	 * it rewrote term_order by SQL (a taxonomy that sorts, not appended;
	 * wp-includes/taxonomy.php :2966 of 7.1.3) with no announcement before,
	 * the write counts for the check at the end (on_shutdown()).
	 *
	 * @param int    $object_id Object.
	 * @param mixed  $terms     Terms as given.
	 * @param mixed  $tt_ids    Term taxonomy ids.
	 * @param string $taxonomy  Taxonomy.
	 * @param bool   $append    Whether the terms were appended.
	 */
	public static function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy, $append = false ) {
		if ( $append || 'link_category' === (string) $taxonomy ) {
			return;
		}
		$sorts = get_taxonomy( (string) $taxonomy );
		if ( is_object( $sorts ) && ! empty( $sorts->sort ) ) {
			self::wrote( (int) $object_id );
		}
	}

	/**
	 * Note a write of this request that needs an image, for the check at its
	 * end: past the filters of the recording up to the point (keys of lists
	 * (a) and (b), link categories); the type is checked at the end.
	 *
	 * @param int  $id   Post; 0 where the posts are not known by id.
	 * @param bool $gone Whether the post is deleted.
	 */
	private static function wrote( $id, $gone = false ) {
		$id                 = max( 0, (int) $id );
		self::$wrote[ $id ] = time();
		if ( $gone ) {
			self::$gone[ $id ] = true;
		}
	}

	/**
	 * When this request began: PHP's time of the request (before WordPress
	 * read MARK with its autoload), else now.
	 *
	 * @return float
	 */
	private static function request_began() {
		$now = microtime( true );
		$at  = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) && is_numeric( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : $now; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a number, cast.
		return min( $at, $now );
	}

	/**
	 * shutdown, last: the check at the end of a request that wrote (the
	 * shared catch after GitHub-Codex r2 on #203). Never stops the request;
	 * where it fails, PHP's error log says so.
	 */
	public static function on_shutdown() {
		$wrote       = self::$wrote;
		$gone        = self::$gone;
		self::$wrote = array();
		self::$gone  = array();
		if ( array() === $wrote ) {
			return;
		}
		try {
			self::catch_up( $wrote, $gone );
		} catch ( Throwable $e ) {
			self::log( 'the check at the end of the request failed: ' . $e->getMessage() );
		}
	}

	/**
	 * The points saved since this request began: where one of its writes
	 * came after a point (by the second; the same second counts) with no
	 * mark of the post for it, the point is noted incomplete (sentence 46).
	 * Only where a point can stand here (may_hold_points()); elsewhere
	 * nothing is read. Read first as it stands (no transaction is open at
	 * the end of a request but one the caller left open); then, under the
	 * short lock of OPTION with its current, locking read, checked and
	 * noted. Where the caller left a transaction open, nothing is written
	 * into it (it goes back when the connection ends): its log line.
	 *
	 * @param array<int,int>  $wrote What the request wrote, by post, with the time.
	 * @param array<int,bool> $gone  Of those, the posts it deleted.
	 */
	private static function catch_up( array $wrote, array $gone ) {
		if ( ! self::may_hold_points() ) {
			return;
		}
		$since = (int) floor( null === self::$begun ? self::request_began() : self::$begun );
		$state = self::read_state();
		if ( null === $state ) {
			self::log( 'the restore points could not be read at the end of a request that wrote' );
			return;
		}
		if ( array() === $state['points'] ) {
			return;
		}
		if ( false !== self::calls()->in_transaction() ) {
			self::log( 'a transaction is still open at the end of a request that wrote; points saved since it began are not checked' );
			return;
		}
		if ( array() === self::saved_since( $state['points'], $since ) ) {
			return;
		}
		self::load();
		$now   = time();
		$noted = array();
		$done  = self::under_option_lock(
			static function () use ( $wrote, $gone, $since, $now, &$noted ) {
				$state = self::read_state();
				if ( null === $state ) {
					return false;
				}
				foreach ( self::saved_since( $state['points'], $since ) as $number => $point ) {
					if ( self::short_of( $point, $wrote, $gone ) ) {
						$state['points'][ $number ]['incomplete'] = $now;
						$noted[]                                  = $number;
					}
				}
				return array() === $noted ? true : self::write_state( $state );
			}
		);
		if ( true !== $done ) {
			self::log( 'the points saved since a request began could not be checked at its end' );
		} elseif ( array() !== $noted ) {
			self::log( 'the points ' . implode( ',', $noted ) . ' were saved while a request ran that wrote after them without recording for them' );
		}
	}

	/**
	 * Whether a point can stand here at all, asked at no cost before the
	 * check at the end reads OPTION (E1 of the Steuerung): outside a
	 * network, where the role staging is stored for this site in the
	 * options as this request loaded them, whatever the mark of the record
	 * says (a point is set only on a confirmed copy; the live site after a
	 * push of the host holds the record and the points of the copy). Not
	 * MARK, which this request may have read before a point was saved. A
	 * request that began before the role staging was stored here reads it
	 * as not stored: a point saved meanwhile is not checked by it.
	 *
	 * @return bool
	 */
	private static function may_hold_points() {
		if ( is_multisite() ) {
			return false;
		}
		$record = AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		return is_array( $record ) && isset( $record['role'] ) && is_array( $record['role'] ) && isset( $record['role']['value'] ) && AB_MCP_Staging::ROLE_STAGING === $record['role']['value'];
	}

	/**
	 * The complete points saved in or after a second.
	 *
	 * @param array $points By number, as read_state() gives them.
	 * @param int   $since  Second.
	 * @return array By number.
	 */
	private static function saved_since( array $points, $since ) {
		$out = array();
		foreach ( $points as $number => $point ) {
			if ( 0 === $point['incomplete'] && $point['time'] >= $since ) {
				$out[ $number ] = $point;
			}
		}
		return $out;
	}

	/**
	 * Whether writes of this request leave a point short of an image: one
	 * in or after its second, of a post not made after it (max_id,
	 * auto_drafts), with no mark of the post for it, not of list (c) as it
	 * stands now; a post that is gone counts (its row cannot say). A write
	 * of posts not known by id counts; so does a deleted post made after
	 * the point (the core moved its children). Marks or rows that cannot
	 * be read count.
	 *
	 * @param array           $point As read_state() gives it.
	 * @param array<int,int>  $wrote By post, with the time.
	 * @param array<int,bool> $gone  The posts deleted.
	 * @return bool
	 */
	private static function short_of( array $point, array $wrote, array $gone ) {
		global $wpdb;
		$ids = array();
		foreach ( $wrote as $id => $at ) {
			if ( $at < $point['time'] ) {
				continue;
			}
			if ( 0 === $id ) {
				return true;
			}
			if ( $id > $point['max_id'] || in_array( $id, $point['auto_drafts'], true ) ) {
				if ( isset( $gone[ $id ] ) ) {
					return true;
				}
				continue;
			}
			$ids[] = (int) $id;
		}
		$table = self::table( 'marks' );
		foreach ( array_chunk( $ids, self::READ_ROWS ) as $chunk ) {
			$marked = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT object_id FROM `$table` WHERE kind = 'post' AND point = %d AND object_id IN ( '" . implode( "', '", array_map( 'intval', $chunk ) ) . "' )", (int) $point['number'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table, ids cast.
			if ( null === $marked ) {
				return true;
			}
			$left = array_diff( $chunk, array_map( 'intval', array_column( $marked, 'object_id' ) ) );
			if ( array() === $left ) {
				continue;
			}
			$rows = AB_MCP_Restore_Points_Calls::select( "SELECT ID, post_type, post_status FROM {$wpdb->posts} WHERE ID IN ( " . implode( ', ', array_map( 'intval', $left ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids cast.
			if ( null === $rows || count( $rows ) < count( $left ) ) {
				return true;
			}
			foreach ( $rows as $row ) {
				if ( ! self::skipped( $row ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The points a change is to be considered for: where MARK is '1', those
	 * that live, read now (live_points()); else none. The pair does not
	 * count: where it is missing a while, recording goes on and no point
	 * gets a gap. Whether this request reads the role as staging,
	 * record() asks; the points never end here, only on a stored
	 * decision (on_role_stored(), on_activate(); P1 of the Steuerung).
	 * Where the points cannot be read, every point is incomplete (B4 after
	 * Codex). Costs nothing but an autoloaded option where no point stands.
	 *
	 * @return array Live points by number; empty where nothing is recorded.
	 */
	private static function active() {
		if ( '1' !== (string) get_option( self::MARK, '0' ) ) {
			return array();
		}
		$points = self::live_points();
		if ( array() === $points && self::$unread ) {
			self::note_incomplete( null );
		}
		return $points;
	}

	/**
	 * Whether this request reads the role of this site as staging: what
	 * AB_MCP_Staging::role() says and nothing else, no reading of the
	 * stored record of its own (A1 after Codex; the push branch makes
	 * role() read by the address).
	 *
	 * @return bool
	 */
	private static function read_as_staging() {
		return AB_MCP_Staging::ROLE_STAGING === self::calls()->role();
	}

	/**
	 * Record an object for the points that need its image: a post for the
	 * points before which it was made, a term or an option row for every
	 * point. One that is not there needs none (an option or a term made
	 * now stays, H).
	 *
	 * @param string               $kind     'post', 'term' or 'option'.
	 * @param int|string           $id       Id (the name of an option).
	 * @param array                $points   Live points by number.
	 * @param array<string,string> $override Columns of the image of a post that differ from the row now (the old status).
	 */
	private static function record( $kind, $id, array $points, array $override ) {
		$todo = array();
		foreach ( $points as $number => $point ) {
			if ( 0 !== $point['incomplete'] || self::made_after( $kind, $id, $point ) ) {
				continue;
			}
			$todo[] = (int) $number;
		}
		if ( array() === $todo ) {
			return;
		}
		if ( ! self::read_as_staging() ) {
			// n1 (after the confirmation by Codex): what never needs an image
			// (list (c), an auto-draft, a post that is not there) makes no
			// point incomplete; checked first, as below before an image.
			self::load();
			$row = 'post' === $kind ? AB_MCP_Sync_Rows::post( $id ) : null;
			if ( false === $row || ( is_array( $row ) && self::skipped( array_merge( $row, $override ) ) ) ) {
				return;
			}
			self::rest( $kind, $id, $todo );
			return;
		}
		$key  = $kind . ':' . $id;
		$sign = implode( ',', $todo );
		// A5 after Codex: a rollback of the caller takes image and mark back
		// but not this note; skipped only where the marks stand.
		if ( isset( self::$seen[ $key ] ) && self::$seen[ $key ] === $sign ) {
			$have = self::marks_of( $kind, (string) $id, $todo );
			if ( null !== $have && array() === array_diff( $todo, $have ) ) {
				return;
			}
		}
		self::$seen[ $key ] = $sign;
		self::load();
		if ( ! self::available() ) {
			self::log( $kind . ' ' . $id . ' changes while the tables of the restore points are not there' );
			self::note_incomplete( $todo );
			return;
		}
		$name = self::lock_name( $kind, (string) $id );
		if ( ! self::take_lock( $name, self::OBJECT_WAIT ) ) {
			// Waiting longer would hold up the change, skipping would leave a
			// silent gap: the marks go in open (Prüfstelle 1, PB2).
			self::open_marks( $kind, $id, $todo );
			return;
		}
		try {
			$have = self::marks_of( $kind, (string) $id, $todo );
			if ( null === $have ) {
				self::open_marks( $kind, $id, $todo );
				return;
			}
			$missing = array_values( array_diff( $todo, $have ) );
			if ( array() === $missing ) {
				return;
			}
			$calls = self::calls();
			if ( 'post' === $kind ) {
				$state = $calls->read_post( $id );
			} else {
				$state = 'term' === $kind ? $calls->read_term( $id ) : $calls->read_option( $id );
			}
			if ( false === $state ) {
				return;
			}
			if ( 'option' === $kind && is_array( $state ) ) {
				// A row made after a point (its option_id above the highest
				// then) stays as it is for that point (H).
				$missing = array_values(
					array_filter(
						$missing,
						static function ( $number ) use ( $points, $state ) {
							return (int) $state['option_id'] <= $points[ $number ]['max_option'];
						}
					)
				);
				if ( array() === $missing ) {
					return;
				}
			}
			$form = is_array( $state ) ? self::form_of( $kind, $id, $state, $override ) : null;
			if ( 'post' === $kind && is_array( $form ) && self::skipped( $form['row'] ) ) {
				return;
			}
			$sha = is_array( $form ) ? self::store( $form ) : null;
			if ( null === $sha ) {
				self::open_marks( $kind, $id, $missing );
				return;
			}
			if ( ! $calls->insert_marks( $kind, (string) $id, $missing, $sha ) ) {
				self::log( 'the marks of ' . $kind . ' ' . $id . ' for the points ' . implode( ',', $missing ) . ' could not be written' );
				self::open_marks( $kind, $id, $missing );
			}
		} finally {
			self::give_lock( $name );
		}
	}

	/**
	 * Whether an object was made after a point and needs no image of it: a
	 * post above its highest id or one of its auto-drafts (A, Codex A2), a
	 * term above its highest term_id (H). An option row is known only once
	 * it is read (record()).
	 *
	 * @param string     $kind  Kind.
	 * @param int|string $id    Id.
	 * @param array      $point The point.
	 * @return bool
	 */
	private static function made_after( $kind, $id, array $point ) {
		if ( 'post' === $kind ) {
			return $id > $point['max_id'] || in_array( $id, $point['auto_drafts'], true );
		}
		return 'term' === $kind && $id > $point['max_term'];
	}

	/**
	 * The image of an object as a form for AB_MCP_Sync_Canon::encode().
	 *
	 * @param string     $kind     Kind.
	 * @param int|string $id       Id.
	 * @param array      $state    What the calls read.
	 * @param array      $override See record().
	 * @return array|null
	 */
	private static function form_of( $kind, $id, array $state, array $override ) {
		if ( 'post' === $kind ) {
			return self::form( $id, $state, $override );
		}
		return 'term' === $kind ? self::term_form( $id, $state ) : self::option_form( $id, $state );
	}

	/**
	 * P1 of the Steuerung: this request reads the role as not staging with
	 * no decision stored (with the push branch a request under another
	 * address, or the live site after a push of the host). The recording
	 * rests and nothing ends: no lock, no image, no mark. A point the change
	 * leaves without the object's image is incomplete (sentence 46); marks
	 * that cannot be read count as missing.
	 *
	 * @param string     $kind Kind.
	 * @param int|string $id   Id.
	 * @param int[]      $todo Numbers of the points that would record it.
	 */
	private static function rest( $kind, $id, array $todo ) {
		self::load();
		$have    = self::available() ? self::marks_of( $kind, (string) $id, $todo ) : null;
		$missing = null === $have ? $todo : array_values( array_diff( $todo, $have ) );
		if ( array() !== $missing ) {
			self::log( $kind . ' ' . $id . ' changes in a request that does not read the role as staging' );
			self::note_incomplete( $missing );
		}
	}

	/**
	 * Open marks for an object: its points are incomplete for good (Codex A4),
	 * and no later change closes them (INSERT IGNORE, and marks_of() counts
	 * them). Then the note in OPTION with the time of this change, which
	 * the card says (sentence 46, PB8; a mark has no time) and after which
	 * the point records nothing further (C 2: only complete points record);
	 * where not even the open marks can be written, the note alone (C 4).
	 * A point whose mark of the post was closed already keeps it and stays
	 * complete (B3 after Codex); where that cannot be read, it counts as
	 * open (B4).
	 *
	 * @param string     $kind   Kind.
	 * @param int|string $id     Id.
	 * @param int[]      $points Numbers.
	 */
	private static function open_marks( $kind, $id, array $points ) {
		if ( ! self::calls()->insert_marks( $kind, (string) $id, $points, '' ) ) {
			self::log( 'neither the image nor an open mark of ' . $kind . ' ' . $id . ' could be written for the points ' . implode( ',', $points ) );
			self::note_incomplete( $points );
			return;
		}
		$closed = self::marks_of( $kind, (string) $id, $points, true );
		self::note_incomplete( null === $closed ? $points : array_values( array_diff( $points, $closed ) ) );
	}

	/**
	 * C 4: note at each of these points in OPTION that it is incomplete
	 * since now («unvollständig seit <Zeit>»), where not even an open mark
	 * could be written or what a change reaches could not be read. A point
	 * noted so records nothing further (record()). Where the note
	 * cannot be written either, PHP's error log says so; «Back to» then
	 * still refuses where an open mark is left (sentence 46), and where not
	 * even that could be written, it leaves a post changed so as it is and,
	 * where its row changed, counts it with what stays, like one changed
	 * past WordPress (changed_unmarked(), B4 after Codex; limit (h)).
	 * Under the short lock of OPTION, which comes last (build rule 8); DML
	 * only, so it goes with a transaction of the caller.
	 *
	 * @param int[]|null $numbers Numbers of the points; null for every point (B4).
	 * @param int|null   $at      Since when; null for now (every caller:
	 *                            since B4 after Codex «Back to» notes nothing).
	 */
	private static function note_incomplete( $numbers, $at = null ) {
		if ( null !== $numbers ) {
			$numbers = array_values( array_unique( array_map( 'intval', $numbers ) ) );
			if ( array() === $numbers ) {
				return;
			}
		}
		$now  = null === $at ? time() : (int) $at;
		$done = self::under_option_lock(
			static function () use ( $numbers, $now ) {
				$state = self::read_state();
				if ( null === $state ) {
					return false;
				}
				$changed = false;
				foreach ( null === $numbers ? array_keys( $state['points'] ) : $numbers as $number ) {
					if ( isset( $state['points'][ $number ] ) && 0 === $state['points'][ $number ]['incomplete'] ) {
						$state['points'][ $number ]['incomplete'] = $now;
						$changed                                  = true;
					}
				}
				return $changed ? self::write_state( $state ) : true;
			}
		);
		if ( true !== $done ) {
			self::log( 'the points ' . ( null === $numbers ? 'all' : implode( ',', $numbers ) ) . ' could not be noted as incomplete' );
		}
	}

	/**
	 * The numbers among $points that have a mark of the object.
	 *
	 * @param string $kind   Kind.
	 * @param string $id     Id.
	 * @param int[]  $points Numbers.
	 * @param bool   $closed Only closed marks (with an image).
	 * @return int[]|null Null when the marks could not be read.
	 */
	private static function marks_of( $kind, $id, array $points, $closed = false ) {
		global $wpdb;
		$table = self::table( 'marks' );
		$rows  = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT point FROM `$table` WHERE kind = %s AND object_id = %s AND point IN ( " . implode( ', ', array_map( 'intval', $points ) ) . ' )' . ( $closed ? " AND sha <> ''" : '' ), $kind, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table, numbers cast.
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
	 * The image of a term (H): its row, its rows in term_taxonomy without
	 * the count (derived; «Back to» counts again), its meta rows with their
	 * meta_id and NULL as NULL (a reader of its own, as for posts: PB13).
	 *
	 * @param int   $id    Term.
	 * @param array $state What read_term() read.
	 * @return array|null
	 */
	public static function term_form( $id, array $state ) {
		if ( ! isset( $state['row'], $state['tt'], $state['meta'] ) || ! is_array( $state['row'] ) ) {
			return null;
		}
		$tt = array();
		foreach ( (array) $state['tt'] as $one ) {
			$tt[] = array( (int) $one['term_taxonomy_id'], (string) $one['taxonomy'], (string) $one['description'], (int) $one['parent'] );
		}
		$meta = array();
		foreach ( (array) $state['meta'] as $one ) {
			$meta[] = array( (int) $one['meta_id'], (string) $one['meta_key'], null === $one['meta_value'] ? null : (string) $one['meta_value'] );
		}
		return array(
			'v'    => 1,
			'kind' => 'term',
			'id'   => (int) $id,
			'row'  => array(
				'name'       => (string) $state['row']['name'],
				'slug'       => (string) $state['row']['slug'],
				'term_group' => (int) $state['row']['term_group'],
			),
			'tt'   => $tt,
			'meta' => $meta,
		);
	}

	/**
	 * The image of an option row (H): its value as stored and its flag.
	 *
	 * @param string $name  Option name.
	 * @param array  $state What read_option() read.
	 * @return array|null
	 */
	public static function option_form( $name, array $state ) {
		if ( ! isset( $state['value'], $state['autoload'] ) ) {
			return null;
		}
		return array(
			'v'        => 1,
			'kind'     => 'option',
			'id'       => (string) $name,
			'value'    => (string) $state['value'],
			'autoload' => (string) $state['autoload'],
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
	 * The points that live now, by number: all that stand in OPTION, also
	 * one whose time is over and that has not fallen yet, so that none is
	 * short of an image where Pro takes its end away. Read past every
	 * cache at each call: a point another request saved since is never
	 * missed (GitHub-Codex on #203; before, a request kept them for five
	 * seconds). Where it cannot be read, the points read before in this
	 * request.
	 *
	 * @return array<int,array{number:int,max_id:int,auto_drafts:int[],incomplete:int}>
	 */
	public static function live_points() {
		$read = self::read_points();
		if ( null !== $read ) {
			self::$points = $read;
			self::$unread = false;
		} elseif ( null === self::$points ) {
			self::log( 'the restore points could not be read' );
			self::$unread = true;
			return array();
		}
		return self::$points;
	}

	/**
	 * The points of OPTION, from its row.
	 *
	 * @return array|null Null when the row could not be read.
	 */
	private static function read_points() {
		$state = self::read_state();
		return null === $state ? null : $state['points'];
	}

	/**
	 * OPTION as stored, past every cache, in a known shape (decode_state());
	 * under its short lock as it stands now (points_row()). What it read is
	 * what write_state() compares with before it writes.
	 *
	 * @return array|null Null when the row could not be read.
	 */
	public static function read_state() {
		$raw = self::calls()->points_row( self::$option_held );
		if ( null === $raw ) {
			return null;
		}
		self::$row_read = $raw;
		return self::decode_state( $raw );
	}

	/**
	 * OPTION in a known shape: the points, the last number, the
	 * confirmation whose first point is set, the notes of the card, «to
	 * clean», «going back until <time>, run <id>» with the point and its
	 * time (going, G 1) and the result of the last «Back to» with its run
	 * (result, G 4).
	 *
	 * @param string $raw The row as stored; '' for none.
	 * @return array{points:array<int,array>,next:int,first:string,ended:array|null,expired:array|null,clean:bool,going:array|null,result:array|null}
	 */
	private static function decode_state( $raw ) {
		$value = array();
		if ( '' !== $raw && is_serialized( $raw ) ) {
			$value = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- our own option; no class is made.
		}
		$value  = is_array( $value ) ? $value : array();
		$points = array();
		foreach ( isset( $value['points'] ) && is_array( $value['points'] ) ? $value['points'] : array() as $point ) {
			$number = is_array( $point ) && isset( $point['number'] ) ? (int) $point['number'] : 0;
			if ( $number <= 0 ) {
				continue;
			}
			$points[ $number ] = array(
				'number'      => $number,
				'id'          => isset( $point['id'] ) ? (string) $point['id'] : '',
				'time'        => isset( $point['time'] ) ? (int) $point['time'] : 0,
				'origin'      => isset( $point['origin'] ) && self::ORIGIN_HAND === $point['origin'] ? self::ORIGIN_HAND : self::ORIGIN_AUTO,
				'user'        => isset( $point['user'] ) ? (int) $point['user'] : 0,
				'login'       => isset( $point['login'] ) ? (string) $point['login'] : '',
				'expires'     => isset( $point['expires'] ) ? (int) $point['expires'] : 0,
				'max_id'      => isset( $point['max_id'] ) ? (int) $point['max_id'] : 0,
				'auto_drafts' => array_values( array_map( 'intval', isset( $point['auto_drafts'] ) ? (array) $point['auto_drafts'] : array() ) ),
				'later'       => array_values( array_map( 'intval', isset( $point['later'] ) ? (array) $point['later'] : array() ) ),
				// H: the highest term_id and option_id when it was set; a
				// point without them counts every term and row as there.
				'max_term'    => isset( $point['max_term'] ) ? (int) $point['max_term'] : PHP_INT_MAX,
				'max_option'  => isset( $point['max_option'] ) ? (int) $point['max_option'] : PHP_INT_MAX,
				'incomplete'  => isset( $point['incomplete'] ) ? (int) $point['incomplete'] : 0,
			);
		}
		ksort( $points );
		$note = static function ( $key ) use ( $value ) {
			return isset( $value[ $key ]['count'], $value[ $key ]['at'] ) && (int) $value[ $key ]['count'] > 0
				? array(
					'count' => (int) $value[ $key ]['count'],
					'at'    => (int) $value[ $key ]['at'],
					'days'  => isset( $value[ $key ]['days'] ) ? (int) $value[ $key ]['days'] : 0,
				)
				: null;
		};
		$going  = isset( $value['going']['run'], $value['going']['until'] ) && is_string( $value['going']['run'] ) && '' !== $value['going']['run']
			? array(
				'run'   => $value['going']['run'],
				'until' => (int) $value['going']['until'],
				'point' => isset( $value['going']['point'] ) ? (int) $value['going']['point'] : 0,
				'time'  => isset( $value['going']['time'] ) ? (int) $value['going']['time'] : 0,
			)
			: null;
		$result = null;
		if ( isset( $value['result']['run'] ) && is_array( $value['result'] ) && is_string( $value['result']['run'] ) && '' !== $value['result']['run'] ) {
			$result = array( 'run' => $value['result']['run'] );
			foreach ( array( 'point', 'time', 'user', 'at', 'written', 'trash', 'kept' ) as $key ) {
				$result[ $key ] = isset( $value['result'][ $key ] ) ? (int) $value['result'][ $key ] : 0;
			}
		}
		return array(
			'points'  => $points,
			'next'    => max( isset( $value['next'] ) ? (int) $value['next'] : 0, array() === $points ? 0 : (int) max( array_keys( $points ) ) ),
			'first'   => isset( $value['first'] ) && is_string( $value['first'] ) ? $value['first'] : '',
			'ended'   => $note( 'ended' ),
			'expired' => $note( 'expired' ),
			'clean'   => ! empty( $value['clean'] ),
			'going'   => $going,
			'result'  => $result,
		);
	}

	/**
	 * Write OPTION raw and read it back; only under its short lock, or in
	 * the transaction of «Back to», which holds its row. The write takes
	 * effect only where the row is still what read_state() read (compare
	 * and set): a request that read it before «Back to» changed it and
	 * writes after the commit, waiting for the row, writes nothing and
	 * reads back another value, so no state of «Back to» is lost.
	 *
	 * @param array $state As read_state() gives it.
	 * @return bool Whether the row reads back as written.
	 */
	private static function write_state( array $state ) {
		$state['points'] = array_values( $state['points'] );
		$text            = serialize( $state ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the form WordPress stores an array option in.
		$done            = self::calls()->write_points_row( $text, self::$row_read ) && self::calls()->points_row() === $text;
		if ( $done ) {
			self::$row_read = $text;
		}
		self::$points = null;
		return $done;
	}

	/**
	 * Run a function under the short lock of OPTION (the pattern of
	 * AB_MCP_Undo::with_lock(): a row of its own, taken over after
	 * OPTION_LOCK_STALE seconds). Taken inside the point lock and the lock
	 * of an object, never around them (build rule 8). Under it every read
	 * of OPTION is current (read_state()): in a transaction of the caller a
	 * plain read gives its snapshot, and writing that back would drop a
	 * point saved since or bring back one removed (GitHub-Codex on #203).
	 *
	 * @param callable $run The function.
	 * @return mixed What it returns; null where the lock was not had.
	 */
	private static function under_option_lock( callable $run ) {
		if ( ! self::calls()->option_lock() ) {
			self::log( 'the short lock of the restore points was not had' );
			return null;
		}
		self::$option_held = true;
		try {
			return $run();
		} finally {
			self::$option_held = false;
			self::calls()->option_unlock();
		}
	}

	/**
	 * What the edition and the time do to the points, for tidy() and
	 * set_locked(): first the ends follow the edition, then the points
	 * whose time is over fall. Neither while the copy goes back.
	 *
	 * @param array $state As read_state() gives it; changed.
	 * @return bool Whether anything changed.
	 */
	private static function settle( array &$state ) {
		if ( null !== self::going( $state ) ) {
			return false;
		}
		$changed = self::follow_edition( $state );
		return self::drop_expired( $state ) || $changed;
	}

	/**
	 * Let the ends of the points follow the edition that holds now: where
	 * points stay until a person removes them (days() is 0), a point with
	 * an end loses it, also one whose time is over and that still stands;
	 * else a point without an end gets one, days() days from now and not
	 * from the day it was set: where Pro ends, every point stays that long.
	 *
	 * @param array $state As read_state() gives it; changed.
	 * @return bool Whether an end changed.
	 */
	private static function follow_edition( array &$state ) {
		$days    = self::days();
		$end     = 0 === $days ? 0 : time() + $days * DAY_IN_SECONDS;
		$changed = false;
		foreach ( $state['points'] as $number => $point ) {
			if ( ( 0 === $days ) !== ( 0 === $point['expires'] ) ) {
				$state['points'][ $number ]['expires'] = $end;
				$changed                               = true;
			}
		}
		return $changed;
	}

	/**
	 * Take the points whose time is over out of a state, with the note of
	 * the card (line 16): how many, after how many days, at most days(): a
	 * point set with Pro got its end only when Pro ended. The one place
	 * where a point falls for its time, right after follow_edition().
	 *
	 * @param array $state As read_state() gives it; changed.
	 * @return bool Whether one fell.
	 */
	private static function drop_expired( array &$state ) {
		$now  = time();
		$fell = 0;
		$days = 0;
		foreach ( $state['points'] as $number => $point ) {
			if ( 0 !== $point['expires'] && $point['expires'] <= $now ) {
				++$fell;
				$days = (int) round( ( $point['expires'] - $point['time'] ) / DAY_IN_SECONDS );
				unset( $state['points'][ $number ] );
			}
		}
		if ( 0 === $fell ) {
			return false;
		}
		$state['expired'] = array(
			'count' => $fell + ( null !== $state['expired'] ? $state['expired']['count'] : 0 ),
			'at'    => $now,
			'days'  => min( $days, self::days() ),
		);
		$state['clean']   = true;
		return true;
	}

	/**
	 * Store a state whose points fell or whose ends changed, and MARK after
	 * it: '2' where none is left (marks and images to remove), else as it
	 * was.
	 *
	 * @param array $state As read_state() gives it.
	 * @return bool Whether it was written.
	 */
	private static function store_fallen( array $state ) {
		if ( ! self::write_state( $state ) ) {
			return false;
		}
		if ( array() === $state['points'] ) {
			update_option( self::MARK, '2', true );
		}
		return true;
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
		return self::calls()->lock( $name, $seconds );
	}

	/**
	 * Give a named lock back.
	 *
	 * @param string $name Name.
	 */
	private static function give_lock( $name ) {
		self::calls()->unlock( $name );
	}

	/**
	 * The name of the point lock: the database and the prefix, so that two
	 * sites on one server never meet (build rule 8, PB3).
	 *
	 * @return string 50 characters.
	 */
	public static function point_lock_name() {
		global $wpdb;
		return 'ab_mcp_rp_' . sha1( self::database() . '|' . $wpdb->prefix );
	}

	/**
	 * Take the point lock, waiting $seconds at most; a request that holds
	 * it already holds it once more (the gate around a tool that sets a
	 * point, the handler around setting one).
	 *
	 * @param int $seconds Seconds.
	 * @return bool Whether this request holds it now.
	 */
	public static function take_point_lock( $seconds ) {
		if ( self::$point_depth > 0 ) {
			++self::$point_depth;
			return true;
		}
		if ( ! self::take_lock( self::point_lock_name_once(), (int) $seconds ) ) {
			return false;
		}
		self::$point_depth = 1;
		return true;
	}

	/**
	 * Give the point lock back once; the last time frees it.
	 */
	public static function give_point_lock() {
		if ( self::$point_depth <= 0 ) {
			return;
		}
		--self::$point_depth;
		if ( 0 === self::$point_depth ) {
			self::give_lock( self::point_lock_name_once() );
		}
	}

	/**
	 * The name of the point lock as the calls object gives it (the real one
	 * reads the database once per request; a test's stand-in names it).
	 *
	 * @return string
	 */
	private static function point_lock_name_once() {
		return self::calls()->point_lock_name();
	}

	/**
	 * Whether a database server holds two named locks side by side: MySQL
	 * from 5.7.5, MariaDB from 10.0.2 (decision of the lead on PB3; the
	 * sources are named in the note of the probe). An answer that cannot be
	 * read counts as older.
	 *
	 * @param string|null $version What SELECT VERSION() answered.
	 * @return bool
	 */
	public static function two_locks( $version ) {
		$version = (string) $version;
		if ( preg_match( '/^5\.5\.5-(\d+\.\d+\.\d+)-MariaDB/i', $version, $m ) || preg_match( '/^(\d+\.\d+\.\d+).*MariaDB/i', $version, $m ) ) {
			return version_compare( $m[1], '10.0.2', '>=' );
		}
		if ( preg_match( '/^(\d+\.\d+\.\d+)/', $version, $m ) ) {
			return version_compare( $m[1], '5.7.5', '>=' );
		}
		return false;
	}

	/* ----------------------------------------------------- where they hold */

	/**
	 * Whether points hold here («hier gelten Punkte»), once per request: ''
	 * where they do, else why not: 'network', 'role' (the role staging is
	 * not confirmed here), 'pair', 'tables', 'engine', 'server'. Whether
	 * undo is switched off does not count (F5). Asked by the card, the
	 * handlers, the gate, setting a point and «Back to».
	 *
	 * @return string
	 */
	public static function applies() {
		return self::obstacle()['why'];
	}

	/**
	 * What applies() found: why, and for 'engine' the first table that is
	 * not InnoDB and its engine.
	 *
	 * @return array{why:string,table:string,engine:string}
	 */
	public static function obstacle() {
		if ( null === self::$applies ) {
			self::$applies = self::why_not();
		}
		return self::$applies;
	}

	/**
	 * See obstacle().
	 *
	 * @return array{why:string,table:string,engine:string}
	 */
	private static function why_not() {
		$out = array(
			'why'    => '',
			'table'  => '',
			'engine' => '',
		);
		if ( is_multisite() ) {
			$out['why'] = 'network';
		} elseif ( ! self::read_as_staging() ) {
			$out['why'] = 'role';
		} elseif ( null === AB_MCP_Staging::record()['pair'] ) {
			$out['why'] = 'pair';
		} elseif ( ! self::available() ) {
			$out['why'] = 'tables';
		} else {
			$engines = self::calls()->table_engines();
			foreach ( null === $engines ? array( '?' => '' ) : $engines as $table => $engine ) {
				if ( 0 !== strcasecmp( (string) $engine, 'InnoDB' ) ) {
					$out['why']    = 'engine';
					$out['table']  = (string) $table;
					$out['engine'] = '' === (string) $engine ? '?' : (string) $engine;
					return $out;
				}
			}
			if ( ! self::two_locks( self::calls()->server_version() ) ) {
				$out['why'] = 'server';
			}
		}
		return $out;
	}

	/* -------------------------------------------- setting, ✕, the end */

	/**
	 * How many points may live (Naht 1): 3 in the free edition; a filter
	 * may give another whole number from 1. Read when a point is set and by
	 * the card.
	 *
	 * @return int
	 */
	public static function max_points() {
		/**
		 * How many restore points a staging copy keeps (S1, Naht 1).
		 *
		 * @since 4.23.0
		 *
		 * @param int $max 3.
		 */
		$max = apply_filters( 'ab_mcp_restore_points_max', self::MAX_POINTS );
		return is_numeric( $max ) && (int) $max >= 1 ? (int) $max : self::MAX_POINTS;
	}

	/**
	 * How many days a point lives (Naht 1): 7 in the free edition; a filter
	 * may give another whole number from 0, 0 for «until you remove it».
	 * Read when a point is set and at each tidying, where the ends of the
	 * points that stand follow it (follow_edition()); never when a change
	 * is recorded.
	 *
	 * @return int
	 */
	public static function days() {
		/**
		 * How many days a restore point of a staging copy lives; 0 keeps it
		 * until a person removes it (S1, Naht 1).
		 *
		 * @since 4.23.0
		 *
		 * @param int $days 7.
		 */
		$days = apply_filters( 'ab_mcp_restore_point_days', self::DAYS );
		return is_numeric( $days ) && (int) $days >= 0 ? (int) $days : self::DAYS;
	}

	/**
	 * Set a point by hand or for S1a and E (Naht 4): under the point lock,
	 * POINT_WAIT seconds at most, after a clean-up, where points hold here
	 * and fewer than max_points() live.
	 *
	 * @param string $origin  ORIGIN_HAND or ORIGIN_AUTO.
	 * @param int    $user_id Who.
	 * @return array|string The point; else why not: 'busy' (the point lock
	 *                      was not had), 'full', 'unread' (OPTION or the
	 *                      posts could not be read or written), or what
	 *                      applies() gives.
	 */
	public static function set_point( $origin, $user_id ) {
		if ( ! self::take_point_lock( self::POINT_WAIT ) ) {
			return 'busy';
		}
		try {
			$why = self::applies();
			if ( '' !== $why ) {
				return $why;
			}
			self::clean_locked();
			$point = self::set_locked( $origin, (int) $user_id, null );
			return null === $point ? 'unread' : $point;
		} finally {
			self::give_point_lock();
		}
	}

	/**
	 * The first point of this confirmation of the role (F2 A), where it is
	 * missing: on the first opening of the page «Staging» and in the gate
	 * before the first writing tool. Once per confirmation (bind()).
	 *
	 * @return array|string|null The point; null where it is there already;
	 *                           else why not, as set_point().
	 */
	public static function first_point() {
		$key   = self::first_key();
		$state = self::read_state();
		if ( null !== $state && $key === $state['first'] ) {
			return null;
		}
		if ( ! self::take_point_lock( self::POINT_WAIT ) ) {
			return 'busy';
		}
		try {
			$why = self::applies();
			if ( '' !== $why ) {
				return $why;
			}
			self::clean_locked();
			$point = self::set_locked( self::ORIGIN_AUTO, (int) get_current_user_id(), $key );
			if ( '' === $point ) {
				return null;
			}
			return null === $point ? 'unread' : $point;
		} finally {
			self::give_point_lock();
		}
	}

	/**
	 * The confirmation of the role a first point belongs to: bind(), or,
	 * where none is stored, when the role was confirmed.
	 *
	 * @return string
	 */
	private static function first_key() {
		$bind = AB_MCP_Staging::bind();
		if ( null !== $bind ) {
			return $bind;
		}
		$role = AB_MCP_Staging::record()['role'];
		return 'at:' . ( null === $role ? 0 : (int) $role['at'] );
	}

	/**
	 * Set a point under the short lock of OPTION; the caller holds the
	 * point lock.
	 *
	 * @param string      $origin  ORIGIN_*.
	 * @param int         $user_id Who.
	 * @param string|null $first   The confirmation for a first point; null
	 *                             for any other.
	 * @return array|string|null The point, 'full', '' where the first point
	 *                           stands already, null where nothing could be
	 *                           read or written.
	 */
	private static function set_locked( $origin, $user_id, $first ) {
		$done = self::under_option_lock(
			static function () use ( $origin, $user_id, $first ) {
				$state = self::read_state();
				if ( null === $state ) {
					return null;
				}
				if ( null !== $first && $first === $state['first'] ) {
					return '';
				}
				if ( null !== self::going( $state ) ) {
					// G 6: no point while the copy goes back.
					return 'busy';
				}
				$changed = self::settle( $state );
				if ( count( $state['points'] ) >= self::max_points() ) {
					// Ends that changed and could not be stored are no «full»: the
					// old ones would stand on unnoticed.
					return $changed && ! self::store_fallen( $state ) ? null : 'full';
				}
				$now   = time();
				$facts = self::calls()->post_facts( $now );
				if ( null === $facts ) {
					return null;
				}
				$user  = get_user_by( 'id', $user_id );
				$days  = self::days();
				$point = array(
					'number'      => $state['next'] + 1,
					'id'          => self::new_id(),
					'time'        => $now,
					'origin'      => self::ORIGIN_HAND === $origin ? self::ORIGIN_HAND : self::ORIGIN_AUTO,
					'user'        => $user_id,
					'login'       => $user ? (string) $user->user_login : '',
					'expires'     => 0 === $days ? 0 : $now + $days * DAY_IN_SECONDS,
					'max_id'      => $facts['max_id'],
					'auto_drafts' => $facts['auto_drafts'],
					'later'       => $facts['later'],
					'max_term'    => isset( $facts['max_term'] ) ? (int) $facts['max_term'] : PHP_INT_MAX,
					'max_option'  => isset( $facts['max_option'] ) ? (int) $facts['max_option'] : PHP_INT_MAX,
					'incomplete'  => 0,
				);
				$state['points'][ $point['number'] ] = $point;
				$state['next']                       = $point['number'];
				if ( null !== $first ) {
					$state['first'] = $first;
				}
				if ( self::ORIGIN_HAND === $point['origin'] ) {
					// A point saved by hand closes the notes of what fell before
					// and of the last «Back to» (G 6).
					$state['ended']   = null;
					$state['expired'] = null;
					$state['going']   = null;
					$state['result']  = null;
				}
				// A4 after Codex: MARK first, and read back. A point that stood
				// while MARK is not '1' would record nothing; MARK '1' without
				// a new point costs nothing.
				update_option( self::MARK, '1', true );
				if ( '1' !== (string) get_option( self::MARK, '0' ) ) {
					self::log( 'the mark of the restore points could not be set' );
					return null;
				}
				if ( ! self::write_state( $state ) ) {
					return null;
				}
				return $point;
			}
		);
		return $done;
	}

	/**
	 * A random id of a point.
	 *
	 * @return string 16 hex digits.
	 */
	private static function new_id() {
		try {
			return bin2hex( random_bytes( 8 ) );
		} catch ( Throwable $e ) {
			return substr( md5( uniqid( '', true ) ), 0, 16 );
		}
	}

	/**
	 * ✕: the point falls from OPTION at once; the copy stays as it is. Its
	 * marks, and the images no mark names any more, go with a later
	 * clean-up. Not under the point lock: it writes OPTION only. Not while
	 * the copy goes back (G 6).
	 *
	 * @param int $number Number of the point.
	 * @return bool Whether it was there and is gone.
	 */
	public static function remove_point( $number ) {
		return true === self::under_option_lock(
			static function () use ( $number ) {
				$state = self::read_state();
				if ( null === $state || ! isset( $state['points'][ (int) $number ] ) || null !== self::going( $state ) ) {
					return false;
				}
				unset( $state['points'][ (int) $number ] );
				$state['clean'] = true;
				return self::store_fallen( $state );
			}
		);
	}

	/**
	 * ✕ on the live site of this copy (AB_MCP_Copy_Board): the point with
	 * this id falls as with remove_point(), only while the points that stand
	 * are the ones the person saw, asked under the same short lock.
	 *
	 * @param string   $id   Id of the point.
	 * @param callable $fits Whether these points, by number, are the ones the person saw.
	 * @return string '' where it is gone; else why not: stale (another list,
	 *                or no such point), busy (the lock was not had, or the
	 *                copy goes back), unread (OPTION could not be read or
	 *                written).
	 */
	public static function remove_shown( $id, callable $fits ) {
		$code = self::under_option_lock(
			static function () use ( $id, $fits ) {
				$state = self::read_state();
				if ( null === $state ) {
					return 'unread';
				}
				if ( null !== self::going( $state ) ) {
					return 'busy';
				}
				$number = array_search( $id, array_column( $state['points'], 'id', 'number' ), true );
				if ( false === $number || ! $fits( $state['points'] ) ) {
					return 'stale';
				}
				unset( $state['points'][ $number ] );
				$state['clean'] = true;
				return self::store_fallen( $state ) ? '' : 'unread';
			}
		);
		return null === $code ? 'busy' : $code;
	}

	/**
	 * The points as the card shows them: their ends follow the edition,
	 * those whose time is over fall (with the note of line 16), the others
	 * stay (settle()). Written only where something changed.
	 *
	 * @return array|null As read_state() gives it; null where it could not be read.
	 */
	public static function tidy() {
		$state = self::read_state();
		if ( null === $state ) {
			return null;
		}
		$probe = $state;
		if ( ! self::settle( $probe ) ) {
			return $state;
		}
		$done = self::under_option_lock(
			static function () {
				$state = self::read_state();
				if ( null === $state ) {
					return null;
				}
				if ( self::settle( $state ) && ! self::store_fallen( $state ) ) {
					return null;
				}
				return $state;
			}
		);
		return is_array( $done ) ? $done : null;
	}

	/**
	 * End the points (A): where a role other than staging is stored here,
	 * or on activation, nobody recorded what was changed meanwhile.
	 * DML only, under the short lock of OPTION (build rule 7): the points
	 * leave OPTION with the note «ended» (count and time, line 47), MARK
	 * goes to '2', and the clean-up removes marks and images in pieces.
	 */
	public static function end_points() {
		$done = self::under_option_lock(
			static function () {
				$state = self::read_state();
				if ( null === $state ) {
					return false;
				}
				if ( array() !== $state['points'] ) {
					$state['ended']  = array(
						'count' => count( $state['points'] ),
						'at'    => time(),
						'days'  => 0,
					);
					$state['points'] = array();
					$state['clean']  = true;
				}
				return self::store_fallen( $state );
			}
		);
		if ( true !== $done ) {
			self::log( 'the restore points could not be ended' );
		}
	}

	/**
	 * On activation of the plugin: what was changed while it was off has
	 * no image, so the points end.
	 */
	public static function on_activate() {
		self::end_on_decision();
	}

	/**
	 * A role other than staging was stored here (AB_MCP_Staging::
	 * save_locked()): with the activation the only decision that ends the
	 * points (P1 of the Steuerung). A request that merely reads the role as
	 * not staging ends nothing (rest()).
	 */
	public static function on_role_stored() {
		self::end_on_decision();
	}

	/**
	 * End the points where they stand, outside a network.
	 */
	private static function end_on_decision() {
		if ( is_multisite() || '1' !== (string) get_option( self::MARK, '0' ) ) {
			return;
		}
		self::end_points();
	}

	/* ------------------------------------------------------------ the gate */

	/**
	 * The gate of run_tool() for restore points (F, point 1, A1 rest): a
	 * writing tool on a site whose role staging is confirmed here takes the
	 * point lock, POINT_WAIT seconds at most, even before the two tables
	 * are there, and keeps it until release() after its call. Under it,
	 * where points hold here, the first point of the confirmation is set
	 * where it is missing; then, while the copy goes back («going» in
	 * OPTION, its time not over), the tool does not run (sentence 37);
	 * where the restore points are full (F, H4), the tool does not run,
	 * wp_undo neither (sentence 36), and the lock is given back at once.
	 *
	 * @param string $name Tool.
	 * @param array  $def  Its definition.
	 * On a server that does not hold two named locks there are no points
	 * and no lock is taken (B8 after Codex): a second one would free the
	 * first. Where the version of the server cannot be read, the tool does
	 * not run (n4 after the confirmation by Codex). Where the first point
	 * cannot be set, the tool runs and its answer says so (answer(), B5);
	 * where the room of the images cannot be counted, the tool does not run
	 * (B6). Every way out of the gate but true gives the lock back, an
	 * exception too (B7). Points whose time is over fall here as in
	 * wp-admin, with a piece of the clean-up (clean_due()).
	 *
	 * @return bool|WP_Error True where the lock is held (give it back with
	 *                       release()), false where none is taken, the
	 *                       refusal where it was not had (sentence 37), the
	 *                       version of the server or the room of the points
	 *                       cannot be read or they are full (sentence 36;
	 *                       nothing held).
	 */
	public static function gate( $name, array $def ) {
		self::$first_failed = false;
		if ( AB_MCP_Tool_Registry::is_read_only( $name, $def ) || ! self::read_as_staging() ) {
			return false;
		}
		$version = self::calls()->server_version();
		if ( null === $version ) {
			return new WP_Error( 'ab_mcp_restore_server_unread', __( 'Nothing was changed: the restore points of this staging copy could not be checked just now. Wait a minute, then call this tool again.', 'alphabridge-mcp' ) );
		}
		if ( ! self::two_locks( $version ) ) {
			return false;
		}
		if ( ! self::take_point_lock( self::POINT_WAIT ) ) {
			return new WP_Error( 'ab_mcp_restore_busy', __( 'Nothing was changed: another change is running on this staging copy right now, for example going back to a restore point. Wait a minute, then call this tool again.', 'alphabridge-mcp' ) );
		}
		$held = false;
		try {
			if ( '' === self::applies() ) {
				$first = self::first_point();
				$state = self::read_state();
				if ( null !== $state && null !== self::going( $state ) ) {
					// F (2): the copy goes back; a process that ended within its
					// run left «going» behind until its time is over (G 1).
					return new WP_Error( 'ab_mcp_restore_busy', __( 'Nothing was changed: another change is running on this staging copy right now, for example going back to a restore point. Wait a minute, then call this tool again.', 'alphabridge-mcp' ) );
				}
				if ( is_string( $first ) && 'full' !== $first ) {
					self::log( 'the first restore point of this staging copy was not set (' . $first . ')' );
					self::$first_failed = true;
				}
				// Under the point lock, as in wp-admin: on a copy only the
				// assistant writes to, points whose time is over fall too.
				if ( self::clean_due() ) {
					self::clean_locked();
				}
				$full = self::full();
				if ( true === $full ) {
					return new WP_Error( 'ab_mcp_restore_full', __( 'Nothing was changed: the storage space for restore points on this staging copy is full. Ask the person to remove a restore point under AlphaBridge → Staging on this copy. Then call this tool again.', 'alphabridge-mcp' ) );
				}
				if ( null === $full ) {
					return new WP_Error( 'ab_mcp_restore_unread', __( 'Nothing was changed: the restore points of this staging copy could not be checked just now. Wait a minute, then call this tool again.', 'alphabridge-mcp' ) );
				}
			}
			$held = true;
			return true;
		} finally {
			if ( ! $held ) {
				self::give_point_lock();
			}
		}
	}

	/**
	 * The answer of a writing tool that ran after the gate: where the gate
	 * could not set the first point, with a sentence for the AI to tell the
	 * person (B5 after Codex): in a field of an answer with fields, after
	 * a text; a list stays as it is.
	 *
	 * @param mixed $result What the tool answered.
	 * @return mixed
	 */
	public static function answer( $result ) {
		if ( ! self::$first_failed ) {
			return $result;
		}
		self::$first_failed = false;
		$say                = __( 'The change was made, but no restore point was saved before it on this staging copy. Tell the person. AlphaBridge → Staging on this copy shows what to do.', 'alphabridge-mcp' );
		if ( is_string( $result ) ) {
			return $result . "\n\n" . $say;
		}
		if ( is_array( $result ) && ( array() === $result || array_keys( $result ) !== range( 0, count( $result ) - 1 ) ) ) {
			$result['restore_point'] = $say;
		}
		return $result;
	}

	/* ------------------------------------------------ room, incomplete */

	/**
	 * The room of the images (F): BYTES; a filter may give another whole
	 * number of bytes above RESERVE.
	 *
	 * @return int
	 */
	public static function bytes() {
		/**
		 * How many bytes the images of the restore points of a staging copy
		 * may take before the assistant pauses there (S1, F); full is more
		 * than this less 8 MB.
		 *
		 * @since 4.23.0
		 *
		 * @param int $bytes 104857600 (100 MB).
		 */
		$bytes = apply_filters( 'ab_mcp_restore_points_bytes', self::BYTES );
		return is_numeric( $bytes ) && (int) $bytes > self::RESERVE ? (int) $bytes : self::BYTES;
	}

	/**
	 * Whether the restore points are full (F, H4): the images that marks
	 * of live points name (each once, a point that fell does not count, PB5)
	 * come to more than bytes() less RESERVE. Asked at the gate and by the
	 * card only; recording never asks (a change by hand, or a call that
	 * runs, is always recorded). Where the images cannot be counted: null,
	 * and the error log says so (B6 after Codex: the gate closes).
	 *
	 * @param array|null $points Live points by number; null to read them.
	 * @return bool|null
	 */
	public static function full( $points = null ) {
		$points = null === $points ? self::live_points() : $points;
		if ( array() === $points ) {
			return false;
		}
		$used = self::calls()->image_bytes( array_keys( $points ) );
		if ( null === $used ) {
			self::log( 'the room of the restore points could not be counted' );
			return null;
		}
		return (int) $used > self::bytes() - self::RESERVE;
	}

	/**
	 * Since when each point is incomplete (C 4, F; sentence 46): the time of
	 * its note in OPTION; where only an open mark says it (the note could
	 * not be written), the time of the point, the earliest the change can
	 * have been. 0 for a complete point.
	 *
	 * @param array $points Points by number.
	 * @return array<int,int>
	 */
	public static function incomplete( array $points ) {
		$out = array();
		foreach ( $points as $number => $point ) {
			$out[ (int) $number ] = (int) $point['incomplete'];
		}
		$open = array() === $points ? array() : self::calls()->open_points( array_keys( $points ) );
		if ( null === $open ) {
			// B4 after Codex: what cannot be read counts as incomplete.
			self::log( 'the open marks of the restore points could not be read' );
			$open = array_keys( $points );
		}
		foreach ( $open as $number ) {
			if ( isset( $out[ (int) $number ] ) && 0 === $out[ (int) $number ] ) {
				$out[ (int) $number ] = (int) $points[ $number ]['time'];
			}
		}
		return $out;
	}

	/**
	 * Give the point lock of gate() back.
	 *
	 * @param bool|WP_Error $held What gate() returned.
	 */
	public static function release( $held ) {
		if ( true === $held ) {
			self::give_point_lock();
		}
	}

	/* ----------------------------------------------------------- clean-up */

	/**
	 * admin_init (wp-admin, admin-ajax, the heartbeat): a piece of the
	 * clean-up, under the point lock without waiting; where another holds
	 * it, a later call cleans (PB4). Nothing where no point stood.
	 */
	public static function clean_on_admin() {
		if ( ! self::clean_due() || ! self::take_point_lock( 0 ) ) {
			return;
		}
		try {
			self::clean_locked();
		} finally {
			self::give_point_lock();
		}
	}

	/**
	 * Whether anything is to be removed: MARK '2', or MARK '1' with a point
	 * that fell. A point whose time is over falls here first (tidy(): out
	 * of OPTION with the note of line 16, its marks and images to remove),
	 * so that it goes with a call of wp-admin or of a writing tool, without
	 * the card (GitHub-Codex on #203). Nothing where no point stood.
	 *
	 * @return bool
	 */
	private static function clean_due() {
		$mark = (string) get_option( self::MARK, '0' );
		if ( ( '1' !== $mark && '2' !== $mark ) || is_multisite() ) {
			return false;
		}
		if ( '2' === $mark ) {
			return true;
		}
		$state = self::tidy();
		return null !== $state && $state['clean'];
	}

	/**
	 * Remove, where OPTION notes «to clean» or MARK is '2', a piece of at
	 * most CLEAN_ROWS rows per table: the marks of points that are not
	 * there any more, and the images no mark names that are older than
	 * CLEAN_AGE (each REPLACE renews the time of an image, n2: so no
	 * clean-up takes an image whose mark is being made). Where both are
	 * done, «to clean» goes, and after an end with both tables empty MARK
	 * goes to '0'. Never in a hook of a change, never in a transaction; the
	 * caller holds the point lock.
	 */
	private static function clean_locked() {
		$mark  = (string) get_option( self::MARK, '0' );
		$state = self::read_state();
		if ( null === $state || ( '2' !== $mark && ! $state['clean'] ) ) {
			return;
		}
		if ( ! self::available() ) {
			return;
		}
		$numbers = array_keys( $state['points'] );
		$marks   = self::calls()->clean_marks( $numbers, self::CLEAN_ROWS );
		$images  = self::calls()->clean_images( time() - self::CLEAN_AGE, self::CLEAN_ROWS );
		if ( null === $marks || null === $images || $marks >= self::CLEAN_ROWS || $images >= self::CLEAN_ROWS ) {
			return;
		}
		$left = self::calls()->leftovers();
		if ( null === $left || $left['unmarked'] > 0 ) {
			return;
		}
		if ( '2' === $mark && 0 === $left['marks'] && array() === $state['points'] ) {
			update_option( self::MARK, '0', true );
		}
		if ( $state['clean'] ) {
			self::under_option_lock(
				static function () use ( $numbers ) {
					$now = self::read_state();
					// A point that fell meanwhile leaves marks: keep the note.
					if ( null !== $now && array_keys( $now['points'] ) === $numbers ) {
						$now['clean'] = false;
						self::write_state( $now );
					}
				}
			);
		}
	}

	/**
	 * How many objects changed since each point: those with a mark of it,
	 * and the posts made after it (not auto-drafts, nothing of list c).
	 *
	 * @param array $points By number.
	 * @return array<int,int>|null Null where it could not be read.
	 */
	public static function changes( array $points ) {
		self::load();
		return self::calls()->changes( $points, array_merge( AB_MCP_Sync_Exclusions::POST_TYPES, self::SKIP_TYPES ) );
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
	 * No caller in the plugin since S1-2: «Back to» writes back with
	 * back_to(). It stays for the integration suite, which checks with it
	 * what a point recorded (RestorePointsPointsTest, RestorePointsRecordTest,
	 * bin/probe-restore-points.php).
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
		// The metadata lock of a write on each table, held to the end of the
		// transaction: no ALTER comes in between (G 2; see back_in()).
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $wpdb->term_taxonomy, self::table( 'marks' ), self::table( 'images' ) ) as $table ) {
			if ( null === AB_MCP_Restore_Points_Calls::select( "SELECT 1 FROM `$table` WHERE 0 = 1 FOR UPDATE" ) ) {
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
	 * Whether a decoded image is the form of its kind this code writes, of
	 * the object its mark names.
	 *
	 * @param mixed      $form Form.
	 * @param string     $kind Kind of the mark.
	 * @param int|string $id   Id the mark names (the name of an option).
	 * @return bool
	 */
	private static function valid_form( $form, $kind, $id ) {
		if ( 'post' === $kind ) {
			return self::valid( $form, (int) $id );
		}
		if ( ! is_array( $form ) || 1 !== ( $form['v'] ?? null ) || $kind !== ( $form['kind'] ?? null ) ) {
			return false;
		}
		if ( 'option' === $kind ) {
			return (string) $id === ( $form['id'] ?? null ) && is_string( $form['value'] ?? null ) && is_string( $form['autoload'] ?? null );
		}
		if ( 'term' !== $kind || (int) $id !== ( $form['id'] ?? null ) || ! is_string( $form['row']['name'] ?? null ) || ! is_string( $form['row']['slug'] ?? null ) || ! is_int( $form['row']['term_group'] ?? null ) || ! is_array( $form['tt'] ?? null ) || ! is_array( $form['meta'] ?? null ) ) {
			return false;
		}
		foreach ( $form['tt'] as $one ) {
			if ( ! is_array( $one ) || 4 !== count( $one ) || ! is_int( $one[0] ) || ! is_string( $one[1] ) || ! is_string( $one[2] ) || ! is_int( $one[3] ) ) {
				return false;
			}
		}
		foreach ( $form['meta'] as $one ) {
			if ( ! is_array( $one ) || 3 !== count( $one ) || ! is_int( $one[0] ) || ! is_string( $one[1] ) || ! ( is_string( $one[2] ) || null === $one[2] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Write one object back to its image, raw («Back to», through
	 * AB_MCP_Restore_Points_Calls::put_back()).
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else why not (see write_post()).
	 */
	public static function write_form( array $form ) {
		if ( 'term' === $form['kind'] ) {
			return self::write_term( $form );
		}
		return 'option' === $form['kind'] ? self::write_option( $form ) : self::write_post( $form );
	}

	/**
	 * Write a term back to its image (H), raw: its row (made again under
	 * its id where it is gone), its rows in term_taxonomy but the
	 * count (which the run after counts again), its meta rows as in the
	 * image with their meta_id. Before the relations of posts, which need
	 * the term to stand (write_terms()).
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else why not: 'taken' (a row of
	 *                term_taxonomy of the image belongs to another term, or
	 *                another term of its taxonomy holds its slug once all
	 *                terms are written back: two archives under one address,
	 *                A3 after Codex), 'meta_id', 'database'.
	 */
	private static function write_term( array $form ) {
		global $wpdb;
		$id  = (int) $form['id'];
		$row = $form['row'];
		$now = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT term_id, slug FROM {$wpdb->terms} WHERE term_id = %d FOR UPDATE", $id ) );
		if ( null === $now ) {
			return 'database';
		}
		if ( ( array() === $now || (string) $now[0]['slug'] !== $row['slug'] ) && array() !== $form['tt'] ) {
			$taxonomies = array_values( array_unique( array_column( $form['tt'], 1 ) ) );
			// The state after writing back counts, not the order (A after
			// the confirmation by Codex): a term «Back to» writes back holds
			// the slug of its image then, any other the one it has now. Two
			// terms that passed a slug on go back both; the slugs have no
			// unique key (wp-admin/includes/schema.php), so the moment in
			// between, within the transaction, fails nothing.
			$leave = array( $id );
			foreach ( self::$term_ends as $other => $end ) {
				if ( $other === $id ) {
					continue;
				}
				if ( strtolower( $end[0] ) !== strtolower( $row['slug'] ) ) {
					$leave[] = $other;
				} elseif ( array() !== array_intersect( $end[1], $taxonomies ) ) {
					return 'taken';
				}
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built here.
			$other = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT t.term_id FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.slug = %s AND t.term_id NOT IN ( " . implode( ', ', array_fill( 0, count( $leave ), '%d' ) ) . ' ) AND tt.taxonomy IN ( ' . implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) ) . ' ) LIMIT 1 FOR UPDATE', array_merge( array( $row['slug'] ), $leave, $taxonomies ) ) );
			if ( null === $other ) {
				return 'database';
			}
			if ( array() !== $other ) {
				return 'taken';
			}
		}
		$sql = array() !== $now
			? $wpdb->prepare( "UPDATE {$wpdb->terms} SET name = %s, slug = %s, term_group = %d WHERE term_id = %d", $row['name'], $row['slug'], $row['term_group'], $id )
			: $wpdb->prepare( "INSERT INTO {$wpdb->terms} ( term_id, name, slug, term_group ) VALUES ( %d, %s, %s, %d )", $id, $row['name'], $row['slug'], $row['term_group'] );
		$done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		if ( false === $done || '' !== (string) $wpdb->last_error ) {
			return 'database';
		}
		foreach ( $form['tt'] as $one ) {
			list( $tt, $taxonomy, $description, $parent ) = $one;
			$now = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d FOR UPDATE", $tt ) );
			if ( null === $now ) {
				return 'database';
			}
			if ( array() !== $now && (int) $now[0]['term_id'] !== $id ) {
				return 'taken';
			}
			$sql  = array() !== $now
				? $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET taxonomy = %s, description = %s, parent = %d WHERE term_taxonomy_id = %d", $taxonomy, $description, $parent, $tt )
				: $wpdb->prepare( "INSERT INTO {$wpdb->term_taxonomy} ( term_taxonomy_id, term_id, taxonomy, description, parent, count ) VALUES ( %d, %d, %s, %s, %d, 0 )", $tt, $id, $taxonomy, $description, $parent );
			$done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
			if ( false === $done || '' !== (string) $wpdb->last_error ) {
				return 'database';
			}
			self::$terms_touched[] = $tt;
			self::$terms_written[] = $tt;
		}
		return self::write_meta( $id, $form['meta'], 'term' );
	}

	/**
	 * Write an option row back to its image (H), raw, by its exact name; a
	 * row that is gone comes back. Where a row of another spelling stands
	 * under the name (option_name is compared without case), nothing.
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else 'name' or 'database'.
	 */
	private static function write_option( array $form ) {
		global $wpdb;
		$name = (string) $form['id'];
		$now  = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", $name ) );
		if ( null === $now ) {
			return 'database';
		}
		if ( array() !== $now && (string) $now[0]['option_name'] !== $name ) {
			return 'name';
		}
		$sql  = array() !== $now
			? $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s, autoload = %s WHERE option_name = %s", $form['value'], $form['autoload'], $name )
			: $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, %s )", $name, $form['value'], $form['autoload'] );
		$done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		return false !== $done && '' === (string) $wpdb->last_error ? '' : 'database';
	}

	/**
	 * Write one post back to its image, raw (write_back() and «Back to»,
	 * through AB_MCP_Restore_Points_Calls::put_back()).
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else why not: 'guid' (another post
	 *                stands under the id), 'meta_id' (a meta_id of the image
	 *                is taken), 'database'.
	 */
	public static function write_post( array $form ) {
		global $wpdb;
		$id  = (int) $form['id'];
		$row = $form['row'];
		$now = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT ID, guid, post_status FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $id ) );
		if ( null === $now ) {
			return 'database';
		}
		if ( array() !== $now ) {
			if ( (string) $now[0]['guid'] !== (string) $row['guid'] ) {
				return 'guid';
			}
			// Out of the trash: its comments as wp_untrash_post_comments()
			// puts them back, before write_meta() drops the map with the
			// meta rows the image has not (GitHub-Codex on #204).
			if ( 'trash' === (string) $now[0]['post_status'] && isset( $row['post_status'] ) && 'trash' !== (string) $row['post_status'] && ! self::untrash_comments( $id ) ) {
				return 'database';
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
	 * The comments of a post that goes back out of the trash, raw, as
	 * wp_untrash_post_comments() puts them back: each comment the trash set
	 * to post-trashed gets the status the map _wp_trash_meta_comments_status
	 * kept for it (post-trashed in the map: pending, as the core does).
	 * Only comments of this post that are still post-trashed; one changed
	 * since stays as it is. The map is read before write_meta() replaces
	 * the meta rows by the image's, which drops it as the core's untrash
	 * does. In the transaction of «Back to», whose checks (InnoDB, the
	 * metadata lock) include the comments table (GitHub-Codex on #204).
	 *
	 * @param int $id Post.
	 * @return bool Whether every command ran.
	 */
	private static function untrash_comments( $id ) {
		global $wpdb;
		$rows = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_trash_meta_comments_status' ORDER BY meta_id ASC LIMIT 1", $id ) );
		if ( null === $rows ) {
			return false;
		}
		$map = array() === $rows ? false : @unserialize( trim( (string) $rows[0]['meta_value'] ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- the core's own map; no class is made.
		if ( ! is_array( $map ) ) {
			return true;
		}
		$by = array();
		foreach ( $map as $comment => $status ) {
			if ( (int) $comment > 0 && is_scalar( $status ) ) {
				$by[ 'post-trashed' === (string) $status ? '0' : (string) $status ][] = (int) $comment;
			}
		}
		foreach ( $by as $status => $comments ) {
			foreach ( array_chunk( $comments, 500 ) as $chunk ) {
				$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->comments} SET comment_approved = %s WHERE comment_post_ID = %d AND comment_approved = 'post-trashed' AND comment_ID IN ( " . implode( ', ', $chunk ) . ' )', (string) $status, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids cast above.
				if ( false === $done || '' !== (string) $wpdb->last_error ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Replace the meta rows of a post but those of list (a), or all meta
	 * rows of a term, by the image's.
	 *
	 * @param int    $id   Post or term.
	 * @param array  $meta Rows of the image: [ meta_id, key, value|null ].
	 * @param string $kind 'post' or 'term'.
	 * @return string '' or why not.
	 */
	private static function write_meta( $id, array $meta, $kind = 'post' ) {
		global $wpdb;
		$table  = 'term' === $kind ? $wpdb->termmeta : $wpdb->postmeta;
		$column = 'term' === $kind ? 'term_id' : 'post_id';
		$rows   = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT meta_id, meta_key FROM $table WHERE $column = %d FOR UPDATE", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column from $wpdb and this function.
		if ( null === $rows ) {
			return 'database';
		}
		$gone = array();
		foreach ( $rows as $row ) {
			if ( 'term' === $kind || ! self::kept( (string) $row['meta_key'] ) ) {
				$gone[] = (int) $row['meta_id'];
			}
		}
		foreach ( array_chunk( $gone, 500 ) as $chunk ) {
			if ( false === $wpdb->query( "DELETE FROM $table WHERE meta_id IN ( " . implode( ', ', $chunk ) . ' )' ) || '' !== (string) $wpdb->last_error ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids cast.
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
			$taken = AB_MCP_Restore_Points_Calls::select( "SELECT meta_id FROM $table WHERE meta_id IN ( " . implode( ', ', $chunk ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- ids cast.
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
				if ( ! self::insert_meta( $table, $column, $batch ) ) {
					return 'database';
				}
				$batch = array();
				$size  = 0;
			}
			$batch[] = $tuple;
			$size   += strlen( $tuple );
		}
		return array() === $batch || self::insert_meta( $table, $column, $batch ) ? '' : 'database';
	}

	/**
	 * Insert meta rows.
	 *
	 * @param string   $table  postmeta or termmeta, with the prefix.
	 * @param string   $column post_id or term_id.
	 * @param string[] $values Prepared tuples.
	 * @return bool
	 */
	private static function insert_meta( $table, $column, array $values ) {
		global $wpdb;
		$done = $wpdb->query( "INSERT INTO $table ( meta_id, $column, meta_key, meta_value ) VALUES " . implode( ', ', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tuples prepared, table and column from write_meta().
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
		// What is taken away needs its count again after «Back to» (G 5).
		$had = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT tr.term_taxonomy_id FROM {$wpdb->term_relationships} AS tr LEFT JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = %d AND ( tt.taxonomy IS NULL OR tt.taxonomy <> 'link_category' )", $id ) );
		if ( null === $had ) {
			return 'database';
		}
		foreach ( $had as $row ) {
			self::$terms_touched[] = (int) $row['term_taxonomy_id'];
		}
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
			$tt                    = (int) $row['term_taxonomy_id'];
			$values[]              = $wpdb->prepare( '( %d, %d, %d )', $id, $tt, $order[ $tt ] );
			self::$terms_touched[] = $tt;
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

	/* ------------------------------------------------- «Back to» (S1-2) */

	/** Seconds «Back to» may take at most (G 1), also where PHP has no limit (PB7). */
	const BACK_SECONDS = 300;

	/**
	 * The time «Back to» may take (G 1): PHP's max_execution_time less 5
	 * seconds, at most BACK_SECONDS; where PHP has no limit, BACK_SECONDS
	 * (Prüfstelle 1, PB7); at least 1.
	 *
	 * @return int Seconds.
	 */
	public static function time_limit() {
		$max = (int) ini_get( 'max_execution_time' );
		return $max <= 0 ? self::BACK_SECONDS : max( 1, min( self::BACK_SECONDS, $max - 5 ) );
	}

	/**
	 * «Back to» as the card starts it (G 1, part 2b; the handler of the
	 * card is its one caller: no route, no tool). Under the point lock
	 * (POINT_WAIT seconds at most, else sentence 55: a call of the AI that
	 * runs ends first, and none begins), under the short lock of OPTION:
	 * points hold here (else 41), the point lives (else 40) and is complete
	 * (no note, no open mark; else 46), nothing goes back (else 55); then
	 * «going back until <now + time_limit()>, run <id>» is written with the
	 * point and read back, and the result of the run before falls. Then
	 * go_back() with this run. Where it refuses, it rolled back, and
	 * «going» of this run ends here; where it is not clear (53), «going»
	 * stays, and the card shows the result of this run or, once its time
	 * is over without one, sentence 49.
	 *
	 * @param int $number  Number of the point.
	 * @param int $user_id Who.
	 * @return array|WP_Error As go_back().
	 */
	public static function back_to( $number, $user_id ) {
		$number = (int) $number;
		if ( ! self::take_point_lock( self::POINT_WAIT ) ) {
			return self::refusal( array( 'why' => 'busy' ) );
		}
		try {
			$run = self::start_going( $number, (int) $user_id );
			if ( ! isset( $run['id'] ) ) {
				return self::refusal( $run );
			}
			$done = self::go_back( $number, $run );
			if ( is_wp_error( $done ) && 'ab_mcp_restore_unclear' !== $done->get_error_code() ) {
				self::stop_going( $run['id'] );
			}
			return $done;
		} finally {
			self::give_point_lock();
		}
	}

	/**
	 * «Going back» while its time is not over (G 1, F (2), G 6).
	 *
	 * @param array $state As read_state() gives it.
	 * @return array|null run, until, point, time; null where nothing goes back.
	 */
	public static function going( array $state ) {
		return null !== $state['going'] && $state['going']['until'] > time() ? $state['going'] : null;
	}

	/**
	 * The checks of G 1 and «going» written, under the short lock of OPTION.
	 *
	 * @param int $number  Number of the point.
	 * @param int $user_id Who.
	 * @return array The run (id, until, user); else why (for refusal()).
	 */
	private static function start_going( $number, $user_id ) {
		$out = self::under_option_lock(
			static function () use ( $number, $user_id ) {
				$obstacle = self::obstacle();
				if ( 'role' === $obstacle['why'] || 'network' === $obstacle['why'] ) {
					return array( 'why' => 'role' );
				}
				if ( 'engine' === $obstacle['why'] ) {
					return $obstacle;
				}
				$state = '' === $obstacle['why'] ? self::read_state() : null;
				if ( null === $state ) {
					return array( 'why' => 'unread' );
				}
				$point = isset( $state['points'][ $number ] ) ? $state['points'][ $number ] : null;
				if ( null === $point ) {
					return array( 'why' => 'stale' );
				}
				if ( null !== self::going( $state ) ) {
					return array( 'why' => 'busy' );
				}
				$since = self::incomplete( array( $number => $point ) )[ $number ];
				if ( $since > 0 ) {
					return self::not_whole( $since );
				}
				$run             = array(
					'id'    => self::new_id(),
					'until' => time() + self::time_limit(),
					'user'  => $user_id,
				);
				$state['going']  = array(
					'run'   => $run['id'],
					'until' => $run['until'],
					'point' => $number,
					'time'  => $point['time'],
				);
				$state['result'] = null;
				return self::write_state( $state ) ? $run : array( 'why' => 'unread' );
			}
		);
		return is_array( $out ) ? $out : array( 'why' => 'unread' );
	}

	/**
	 * End «going» of a run that rolled back (G 1): the AI may write again,
	 * and the card offers the points again.
	 *
	 * @param string $run The run.
	 */
	private static function stop_going( $run ) {
		$done = self::under_option_lock(
			static function () use ( $run ) {
				$state = self::read_state();
				if ( null === $state || null === $state['going'] || $run !== $state['going']['run'] ) {
					return true;
				}
				$state['going'] = null;
				return self::write_state( $state );
			}
		);
		if ( true !== $done ) {
			self::log( 'the end of going back (run ' . $run . ') could not be written; it ends with its time' );
		}
	}

	/**
	 * What «Back to» a point would do, for the question before the click
	 * (G, part 2b): the same reckoning as the transaction (gone_image(),
	 * stays_new()), read without a lock. written: objects with a mark that
	 * go back; trash: posts made since that go to the trash; kept: what
	 * stays (an image entry deleted for good, a new image entry, a post made
	 * since on a site without trash, a post changed past WordPress). A post
	 * made since that lies in the trash already counts nowhere (B8 after
	 * Codex).
	 *
	 * @param array $point The point.
	 * @return array{written:int,trash:int,kept:int}|null Null where unread.
	 */
	public static function preview( array $point ) {
		self::load();
		$calls = self::calls();
		$marks    = $calls->marks_of_point( (int) $point['number'] );
		$new      = null === $marks ? null : self::made_since( $point );
		$unmarked = null === $new ? null : self::changed_unmarked( $point, $marks );
		if ( null === $unmarked ) {
			return null;
		}
		$ids = array();
		foreach ( $marks as $mark ) {
			if ( 'post' === (string) $mark['kind'] ) {
				$ids[] = (int) $mark['object_id'];
			}
		}
		$there = array() === $ids ? array() : $calls->present( $ids );
		if ( null === $there ) {
			return null;
		}
		$there = array_flip( array_map( 'intval', $there ) );
		$out   = array(
			'written' => 0,
			'trash'   => 0,
			'kept'    => count( $unmarked ),
		);
		foreach ( $marks as $mark ) {
			$id = (int) $mark['object_id'];
			// A term or an option row goes back, there or not (H).
			if ( 'post' !== (string) $mark['kind'] || isset( $there[ $id ] ) ) {
				++$out['written'];
				continue;
			}
			$text = self::image( (string) $mark['sha'] );
			$form = null === $text ? null : AB_MCP_Sync_Canon::decode( $text );
			++$out[ is_array( $form ) && isset( $form['row'] ) && self::gone_image( $form, false ) ? 'kept' : 'written' ];
		}
		$trash = $calls->has_trash();
		foreach ( $new as $post ) {
			++$out[ self::stays_new( $post, $trash ) ? 'kept' : 'trash' ];
		}
		return $out;
	}

	/**
	 * Whether this copy keeps a trash: the same test «Back to» makes before
	 * it moves the posts made since to the trash (trash_new()). The question
	 * of the card says from it where they go (sentence 23 or 23b).
	 *
	 * @return bool
	 */
	public static function has_trash() {
		return (bool) self::calls()->has_trash();
	}

	/**
	 * Whether an object with a mark stays (G 3): an image entry deleted
	 * for good, whose file is gone.
	 *
	 * @param array $form  Its image.
	 * @param bool  $there Whether its row stands.
	 * @return bool
	 */
	private static function gone_image( array $form, $there ) {
		return ! $there && 'attachment' === (string) $form['row']['post_type'];
	}

	/**
	 * Whether a post made since the point stays (G 3): an image entry,
	 * anything on a site without trash.
	 *
	 * @param array $post  ID, post_type, post_status.
	 * @param bool  $trash Whether the site has a trash.
	 * @return bool
	 */
	private static function stays_new( array $post, $trash ) {
		return ! $trash || 'attachment' === (string) $post['post_type'];
	}

	/**
	 * «Back to» (G 2 to 5, H2): under the point lock (POINT_WAIT seconds at
	 * most; a caller that holds it holds it once more), in one transaction
	 * of the database, every object with a mark of the point goes back to
	 * its image, also where it was changed by hand since (A7); a post made
	 * since goes to the trash; the younger points fall with their marks;
	 * the result of this run goes into OPTION with the end of «going». All
	 * or nothing: any refusal before the COMMIT rolls everything back, and
	 * the copy and the points are as before. Where the answer of the COMMIT
	 * is not clear, the row of OPTION is read again on a new connection: the
	 * result of this run there counts, else it is not clear (A6). Then the
	 * run after it (G 5), which changes no content. No hook, route or tool
	 * calls it; the handler of the card does (G 1, part 2b), after it wrote
	 * «going» with this run.
	 *
	 * In the transaction, first a read of each table it touches holds its
	 * metadata lock to the end (no ALTER comes in between, Z2), then the
	 * engines are read anew (sentence 45), then the row of OPTION with FOR
	 * UPDATE: the point lives and has no note; no open mark of it. A post
	 * changed since the point without a mark of it, past WordPress, stays
	 * as it is and counts with what stays (sentence 48b; B4 after Codex).
	 * Before each object and before the result the time of the run is
	 * checked (sentence 51; B1 after Codex).
	 *
	 * @param int   $number Number of the point.
	 * @param array $run    id: the run (as «going» names it); until: the
	 *                      time it must end by (time() + time_limit() when
	 *                      it began); user: who.
	 * @return array|WP_Error The result as OPTION keeps it (run, point, time
	 *                        of the point, user, at, written, trash, kept);
	 *                        else why nothing changed (sentences 45, 46, 49,
	 *                        50, 51, 55) or that it is not clear (53).
	 */
	public static function go_back( $number, array $run ) {
		$number = (int) $number;
		$run    = array(
			'id'    => isset( $run['id'] ) && '' !== (string) $run['id'] ? (string) $run['id'] : self::new_id(),
			'until' => isset( $run['until'] ) && (int) $run['until'] > 0 ? (int) $run['until'] : time() + self::time_limit(),
			'user'  => isset( $run['user'] ) ? (int) $run['user'] : 0,
		);
		if ( ! self::take_point_lock( self::POINT_WAIT ) ) {
			return self::refusal( array( 'why' => 'busy' ) );
		}
		try {
			self::load();
			$done          = self::back( $number, $run );
			self::$applies = null;
			self::$status  = null;
			self::$seen    = array();
			if ( isset( $done['why'] ) ) {
				if ( 'unclear' === $done['why'] ) {
					wp_cache_flush();
					self::log( 'whether going back to point ' . $number . ' (run ' . $run['id'] . ') finished is not clear' );
				}
				return self::refusal( $done );
			}
			self::after( $done );
			return $done['result'];
		} finally {
			self::give_point_lock();
		}
	}

	/**
	 * The transaction of go_back(), and the reading again after a COMMIT
	 * whose answer is not clear (A6).
	 *
	 * @param int   $number Number of the point.
	 * @param array $run    The run.
	 * @return array What back_in() gave, or why => 'unclear'.
	 */
	private static function back( $number, array $run ) {
		$calls = self::calls();
		if ( ! $calls->begin() ) {
			return array( 'why' => 'database' );
		}
		try {
			$done = self::back_in( $number, $run );
		} catch ( Throwable $e ) {
			$calls->roll_back();
			throw $e;
		}
		if ( isset( $done['why'] ) ) {
			$calls->roll_back();
			return $done;
		}
		if ( 'committed' === $calls->commit() ) {
			return $done;
		}
		$raw   = $calls->reconnect_row();
		$state = null === $raw ? null : self::decode_state( $raw );
		if ( null !== $state && null !== $state['result'] && $run['id'] === $state['result']['run'] ) {
			return $done;
		}
		return array( 'why' => 'unclear' );
	}

	/**
	 * The checks and writes of «Back to» within its transaction (G 2 to 4).
	 *
	 * @param int   $number Number of the point.
	 * @param array $run    The run.
	 * @return array why (and what the sentence names) where it stops; else
	 *               result, point, ids (posts written back), trashed, terms
	 *               (touched), tt (of the terms written back), options (the
	 *               names of the option rows written back).
	 */
	private static function back_in( $number, array $run ) {
		global $wpdb;
		$database = array( 'why' => 'database' );
		// The metadata lock a write takes (FOR UPDATE), on no row (WHERE
		// 0 = 1): taken now, a later write of the same table needs no new
		// one, which a waiting ALTER would hold up (a deadlock).
		foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->term_relationships, $wpdb->terms, $wpdb->term_taxonomy, $wpdb->termmeta, $wpdb->options, $wpdb->comments, self::table( 'marks' ), self::table( 'images' ) ) as $table ) {
			if ( null === AB_MCP_Restore_Points_Calls::select( "SELECT 1 FROM `$table` WHERE 0 = 1 FOR UPDATE" ) ) {
				return $database;
			}
		}
		self::$applies = null;
		self::$status  = null;
		$obstacle      = self::obstacle();
		if ( 'engine' === $obstacle['why'] ) {
			return array(
				'why'    => 'engine',
				'table'  => $obstacle['table'],
				'engine' => $obstacle['engine'],
			);
		}
		if ( '' !== $obstacle['why'] ) {
			return $database;
		}
		$row = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", self::OPTION ) );
		if ( null === $row ) {
			return $database;
		}
		self::$row_read = isset( $row[0]['option_value'] ) ? (string) $row[0]['option_value'] : '';
		$state          = self::decode_state( self::$row_read );
		$point          = isset( $state['points'][ $number ] ) ? $state['points'][ $number ] : null;
		if ( null === $point ) {
			return $database;
		}
		if ( 0 !== $point['incomplete'] ) {
			return self::not_whole( $point['incomplete'] );
		}
		$marks = self::calls()->marks_of_point( $number );
		if ( null === $marks ) {
			return $database;
		}
		foreach ( $marks as $mark ) {
			if ( '' === (string) $mark['sha'] ) {
				return self::not_whole( $point['time'] );
			}
		}
		// Changed past WordPress, without a mark: stays as it is (sentence
		// 48b; B4 after Codex), counted with what stays.
		$unmarked = self::changed_unmarked( $point, $marks );
		if ( null === $unmarked ) {
			return $database;
		}
		$new = self::made_since( $point );
		if ( null === $new ) {
			return $database;
		}
		// Terms first: the relations of posts need them to stand (H).
		$order = array_flip( array( 'term', 'option', 'post' ) );
		usort(
			$marks,
			static function ( $a, $b ) use ( $order ) {
				$kind_a = $order[ (string) $a['kind'] ] ?? 3;
				$kind_b = $order[ (string) $b['kind'] ] ?? 3;
				$id_a   = 'option' === (string) $a['kind'] ? (string) $a['object_id'] : (int) $a['object_id'];
				$id_b   = 'option' === (string) $b['kind'] ? (string) $b['object_id'] : (int) $b['object_id'];
				return array( $kind_a, $id_a ) <=> array( $kind_b, $id_b );
			}
		);
		$total               = count( $marks ) + count( $new ) + count( $unmarked );
		self::$terms_touched = array();
		self::$terms_written = array();
		$back                = self::put_all_back( $marks, $run, $total );
		if ( isset( $back['why'] ) ) {
			return $back;
		}
		$trash = self::trash_new( $new, $run, $total );
		if ( isset( $trash['why'] ) ) {
			return $trash;
		}
		$younger = array();
		foreach ( array_keys( $state['points'] ) as $other ) {
			if ( $other > $number ) {
				$younger[] = (int) $other;
				unset( $state['points'][ $other ] );
			}
		}
		if ( array() !== $younger ) {
			if ( ! self::calls()->drop_marks( $younger ) ) {
				return $database;
			}
			// Their images no mark names any more go with a clean-up.
			$state['clean'] = true;
		}
		// The last object can end after the time of the run: then neither
		// the result nor the COMMIT, so the card says sentence 49 only for a
		// run that changed nothing (B1 after Codex).
		$late = self::late( $run, $total );
		if ( null !== $late ) {
			return $late;
		}
		$result          = array(
			'run'     => $run['id'],
			'point'   => $number,
			'time'    => $point['time'],
			'user'    => $run['user'],
			'at'      => time(),
			'written' => $back['written'],
			'trash'   => count( $trash['trashed'] ),
			'kept'    => $back['kept'] + $trash['kept'] + count( $unmarked ),
		);
		$state['going']  = null;
		$state['result'] = $result;
		if ( ! self::write_state( $state ) ) {
			return $database;
		}
		return array(
			'result'  => $result,
			'point'   => $point,
			'ids'     => $back['ids'],
			'trashed' => $trash['trashed'],
			'terms'   => array_values( array_unique( self::$terms_touched ) ),
			'tt'      => array_values( array_unique( self::$terms_written ) ),
			'options' => $back['options'],
		);
	}

	/**
	 * Every object with a mark back to its image, in the order back_in()
	 * gave them (G 2 to 4); an image entry deleted for good stays (G 3).
	 * Before each object the time of the run is checked (sentence 51).
	 *
	 * @param array[] $marks The marks of the point, sorted.
	 * @param array   $run   The run.
	 * @param int     $total What the run goes through (sentence 51).
	 * @return array why where it stops; else ids (posts written back),
	 *               options (the names of the option rows written back),
	 *               written, kept.
	 */
	private static function put_all_back( array $marks, array $run, $total ) {
		global $wpdb;
		$calls = self::calls();
		$out   = array(
			'ids'     => array(),
			'options' => array(),
			'written' => 0,
			'kept'    => 0,
		);
		// The slug and taxonomies of each term once all are written back,
		// for the check of write_term(); an image that does not read is
		// refused in the loop below.
		self::$term_ends = array();
		foreach ( $marks as $mark ) {
			if ( 'term' !== (string) $mark['kind'] ) {
				continue;
			}
			$id   = (int) $mark['object_id'];
			$text = self::image( (string) $mark['sha'] );
			$form = null === $text ? null : AB_MCP_Sync_Canon::decode( $text );
			if ( self::valid_form( $form, 'term', $id ) ) {
				self::$term_ends[ $id ] = array( (string) $form['row']['slug'], array_values( array_unique( array_column( $form['tt'], 1 ) ) ) );
			}
		}
		foreach ( $marks as $mark ) {
			$late = self::late( $run, $total );
			if ( null !== $late ) {
				return $late;
			}
			$kind = (string) $mark['kind'];
			$id   = 'option' === $kind ? (string) $mark['object_id'] : (int) $mark['object_id'];
			$text = self::image( (string) $mark['sha'] );
			$form = null === $text ? null : AB_MCP_Sync_Canon::decode( $text );
			if ( ! self::valid_form( $form, $kind, $id ) ) {
				return array( 'why' => 'image' );
			}
			if ( 'post' === $kind && 'attachment' === (string) $form['row']['post_type'] ) {
				$there = AB_MCP_Restore_Points_Calls::select( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $id ) );
				if ( null === $there ) {
					return array( 'why' => 'database' );
				}
				if ( self::gone_image( $form, array() !== $there ) ) {
					// An image entry deleted for good: its file is gone (G 3).
					++$out['kept'];
					continue;
				}
			}
			$why = $calls->put_back( $form );
			if ( '' !== $why ) {
				return array( 'why' => 'database' === $why ? 'database' : 'image' );
			}
			if ( 'post' === $kind ) {
				$out['ids'][] = $id;
			} elseif ( 'option' === $kind ) {
				$out['options'][] = $id;
			}
			++$out['written'];
		}
		return $out;
	}

	/**
	 * The posts made since the point into the trash, but those that stay
	 * (G 3, stays_new()); before each the time of the run. The terms of
	 * their relations are counted again after the COMMIT (B2 after Codex).
	 *
	 * @param array[] $new   made_since().
	 * @param array   $run   The run.
	 * @param int     $total What the run goes through (sentence 51).
	 * @return array why where it stops; else trashed (ids), kept.
	 */
	private static function trash_new( array $new, array $run, $total ) {
		global $wpdb;
		$calls = self::calls();
		$trash = $calls->has_trash();
		$out   = array(
			'trashed' => array(),
			'kept'    => 0,
		);
		foreach ( $new as $post ) {
			$late = self::late( $run, $total );
			if ( null !== $late ) {
				return $late;
			}
			if ( self::stays_new( $post, $trash ) ) {
				++$out['kept'];
				continue;
			}
			if ( ! $calls->to_trash( (int) $post['ID'], (string) $post['post_status'], time() ) ) {
				return array( 'why' => 'database' );
			}
			$out['trashed'][] = (int) $post['ID'];
		}
		if ( array() === $out['trashed'] ) {
			return $out;
		}
		$rows = AB_MCP_Restore_Points_Calls::select( "SELECT DISTINCT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id IN ( " . implode( ', ', $out['trashed'] ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers cast above.
		if ( null === $rows ) {
			return array( 'why' => 'database' );
		}
		foreach ( $rows as $row ) {
			self::$terms_touched[] = (int) $row['term_taxonomy_id'];
		}
		return $out;
	}

	/**
	 * Whether the time of the run is over (G 1): then sentence 51 with
	 * what the run goes through; where there is nothing to go through, it
	 * waited for the database (sentence 49).
	 *
	 * @param array $run   The run.
	 * @param int   $total What the run goes through.
	 * @return array|null Why it stops; null while there is time.
	 */
	private static function late( array $run, $total ) {
		if ( time() < $run['until'] ) {
			return null;
		}
		return $total > 0 ? array(
			'why'   => 'time',
			'count' => (int) $total,
		) : array( 'why' => 'database' );
	}

	/**
	 * A point «Back to» does not go to (sentence 46): incomplete since $at.
	 *
	 * @param int $at Time of the change that was not recorded.
	 * @return array
	 */
	private static function not_whole( $at ) {
		return array(
			'why' => 'incomplete',
			'at'  => (int) $at,
		);
	}

	/**
	 * G 2 (Codex A4, B4 after Codex): the posts that changed after the
	 * point without a mark of it, past WordPress (sentence 48b): their id
	 * not above the highest of the point, not of its auto-drafts nor of its
	 * posts whose time of change lay after it already (PA2), nothing of
	 * list (c). They stay as they are and count with what stays.
	 *
	 * @param array   $point The point.
	 * @param array[] $marks Its marks (kind, object_id).
	 * @return int[]|null Their ids; null where they could not be read.
	 */
	private static function changed_unmarked( array $point, array $marks ) {
		$rows = self::calls()->changed_since( $point, array_merge( AB_MCP_Sync_Exclusions::POST_TYPES, self::SKIP_TYPES ) );
		if ( null === $rows ) {
			return null;
		}
		$marked = array();
		foreach ( $marks as $mark ) {
			if ( 'post' === (string) $mark['kind'] ) {
				$marked[ (int) $mark['object_id'] ] = true;
			}
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $marked[ (int) $row['ID'] ] ) ) {
				$out[] = (int) $row['ID'];
			}
		}
		return $out;
	}

	/**
	 * The posts made after the point (G 3, Codex A2), nothing of list (c);
	 * read without a lock (AB_MCP_Restore_Points_Calls::made_since()).
	 *
	 * @param array $point The point.
	 * @return array[]|null ID, post_type, post_status; null where unread.
	 */
	private static function made_since( array $point ) {
		return self::calls()->made_since( $point, array_merge( AB_MCP_Sync_Exclusions::POST_TYPES, self::SKIP_TYPES ) );
	}

	/**
	 * G 5, after the COMMIT; changes no content: the caches of this request,
	 * the date of publishing of each scheduled post written back as
	 * WordPress keeps it after a save (_future_post_hook(); cron is never
	 * written back; B3 after Codex), those of the terms put back (H), the
	 * counts of the terms whose relations changed, that were put back or
	 * whose posts went to the trash (B2 after Codex), the rewrite rules
	 * wherever anything was written back or went to the trash (the option
	 * rewrite_rules goes, and the next request makes it from what was put
	 * back, as WordPress does where the option is empty: the structure and
	 * bases, the theme, whatever registers routes; a theme switched back
	 * leaves WordPress no switch to settle; GitHub-Codex on #204 and on
	 * 215d7f1a; WP_Rewrite::init() is not called), the caches of the
	 * builders of the posts written back, what the shop derives of its
	 * products (the two calls the probe showed: its lookup row and its
	 * caches across requests; PB10), the page cache, the action of Naht 3
	 * and an entry of the log (who, the point, the numbers). A step that
	 * fails leaves the others to run, and the log names it.
	 *
	 * @param array $done What back_in() gave.
	 */
	private static function after( array $done ) {
		$failed = array();
		$steps  = array(
			'cache'      => static function () {
				wp_cache_flush();
			},
			'schedule'   => static function () use ( $done ) {
				foreach ( $done['ids'] as $id ) {
					$post = get_post( $id );
					if ( $post instanceof WP_Post && 'future' === $post->post_status ) {
						wp_clear_scheduled_hook( 'publish_future_post', array( (int) $id ) );
						wp_schedule_single_event( (int) strtotime( $post->post_date_gmt . ' GMT' ), 'publish_future_post', array( (int) $id ) );
					}
				}
			},
			'terms'      => static function () use ( $done ) {
				if ( array() !== $done['tt'] ) {
					// The caches of the terms put back, and the hierarchy of
					// their taxonomies the core keeps in an option.
					clean_term_cache( $done['tt'] );
				}
				self::recount( $done['terms'] );
			},
			'rewrite'    => static function () use ( $done ) {
				if ( 0 < $done['result']['written'] + $done['result']['trash'] ) {
					delete_option( 'rewrite_rules' );
				}
			},
			'builders'   => static function () use ( $done ) {
				foreach ( $done['ids'] as $id ) {
					AB_MCP_Builder_Caches::clear( $id, '' );
				}
			},
			'shop'       => static function () use ( $done ) {
				self::shop( array_merge( $done['ids'], $done['trashed'] ) );
			},
			'page cache' => static function () {
				if ( class_exists( 'AB_MCP_Page_Cache' ) ) {
					AB_MCP_Page_Cache::purge_site();
				}
				wp_cache_flush();
			},
			'action'     => static function () use ( $done ) {
				/**
				 * After «Back to» a restore point of a staging copy (S1,
				 * Naht 3), past its COMMIT.
				 *
				 * @since 4.23.0
				 *
				 * @param array $point    The point gone back to.
				 * @param int[] $post_ids The posts written back.
				 */
				do_action( 'ab_mcp_restore_point_applied', $done['point'], $done['ids'] );
			},
		);
		foreach ( $steps as $name => $step ) {
			try {
				$step();
			} catch ( Throwable $e ) {
				$failed[] = $name;
				self::log( 'the run after going back failed at ' . $name . ': ' . $e->getMessage() );
			}
		}
		if ( class_exists( 'AB_MCP_Audit_Log' ) ) {
			$result = $done['result'];
			AB_MCP_Audit_Log::record(
				'restore_point_back',
				array(
					'point'   => $result['point'],
					'written' => $result['written'],
					'trash'   => $result['trash'],
					'kept'    => $result['kept'],
				),
				'ok',
				sprintf( 'Back to the restore point of %s UTC: put back %d, moved to the trash %d, left as they are %d.', gmdate( 'Y-m-d H:i', $result['time'] ), $result['written'], $result['trash'], $result['kept'] )
					. ( array() === $failed ? '' : ' The run after it failed at ' . implode( ', ', $failed ) . '; a page can show the younger state until its cache expires.' )
			);
		}
	}

	/**
	 * The counts of terms whose relations «Back to» took away or put back.
	 *
	 * @param int[] $tt_ids term_taxonomy_ids.
	 */
	private static function recount( array $tt_ids ) {
		global $wpdb;
		$tt_ids = array_values( array_unique( array_map( 'intval', $tt_ids ) ) );
		if ( array() === $tt_ids ) {
			return;
		}
		$rows = AB_MCP_Restore_Points_Calls::select( "SELECT term_taxonomy_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ( " . implode( ', ', $tt_ids ) . ' )' );
		if ( null === $rows ) {
			throw new RuntimeException( 'the terms could not be read' );
		}
		$by = array();
		foreach ( $rows as $row ) {
			$by[ (string) $row['taxonomy'] ][] = (int) $row['term_taxonomy_id'];
		}
		foreach ( $by as $taxonomy => $ids ) {
			if ( taxonomy_exists( $taxonomy ) ) {
				wp_update_term_count_now( $ids, $taxonomy );
			}
		}
	}

	/**
	 * What the shop derives of the products and variations among these
	 * posts, as it does after it saves one (measured in the probe, option
	 * O2): its lookup row, and its caches across requests (for a variation
	 * those of its parent too). A WooCommerce before 10.8 has no
	 * refresh_product_lookup_table() (has_callable(), as
	 * AB_MCP_Undo_Builder::sync_woocommerce() asks); its caches are still
	 * emptied. What fails for one product leaves the others to run; at the
	 * end the step fails with what did not run, so the log names it
	 * (GitHub-Codex on #204).
	 *
	 * @param int[] $ids Posts.
	 * @throws RuntimeException Where something did not run for a product.
	 */
	private static function shop( array $ids ) {
		if ( ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_delete_product_transients' ) ) {
			return;
		}
		$failed = array();
		foreach ( $ids as $id ) {
			if ( ! in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ) {
				continue;
			}
			try {
				$store = WC_Data_Store::load( 'product' );
				if ( $store->has_callable( 'refresh_product_lookup_table' ) ) {
					$store->refresh_product_lookup_table( (int) $id );
				} else {
					$failed['lookup'] = 'this WooCommerce has no refresh_product_lookup_table(), which WooCommerce 10.8 brought';
				}
			} catch ( Throwable $e ) {
				$failed[] = 'the lookup row of product ' . (int) $id . ': ' . $e->getMessage();
			}
			try {
				wc_delete_product_transients( (int) $id );
			} catch ( Throwable $e ) {
				$failed[] = 'the caches of product ' . (int) $id . ': ' . $e->getMessage();
			}
		}
		if ( array() !== $failed ) {
			throw new RuntimeException( implode( '; ', $failed ) );
		}
	}

	/**
	 * Why «Back to» changed nothing, or that it is not clear whether it did,
	 * as the answer of the click (H6: each with its way).
	 *
	 * @param array $done why, and what the sentence names.
	 * @return WP_Error
	 */
	private static function refusal( array $done ) {
		switch ( $done['why'] ) {
			case 'role':
				return new WP_Error( 'ab_mcp_restore_not_staging', __( 'That did not work: restore points exist only on a staging copy. Nothing was changed. On your live site, AlphaBridge → Staging shows how to make one.', 'alphabridge-mcp' ) );
			case 'stale':
				return new WP_Error( 'ab_mcp_restore_stale', __( 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.', 'alphabridge-mcp' ) );
			case 'unread':
				return new WP_Error( 'ab_mcp_restore_state_unread', __( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' ) );
			case 'busy':
				return new WP_Error( 'ab_mcp_restore_point_busy', __( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', 'alphabridge-mcp' ) );
			case 'engine':
				// The line for the person, then the technical line.
				return new WP_Error(
					'ab_mcp_restore_engine',
					__( 'Restore points do not work on this copy yet: its database lacks something they need. Once it is there, reload this page and try again.', 'alphabridge-mcp' ) . ' '
					/* translators: 1: name of a database table, 2: its engine (MyISAM, for example). */
					. sprintf( __( 'Technical detail: the database table %1$s uses %2$s. Restore points need InnoDB (ALTER TABLE %1$s ENGINE=InnoDB).', 'alphabridge-mcp' ), $done['table'], $done['engine'] )
				);
			case 'incomplete':
				/* translators: %s: date and time of the change that could not be recorded. */
				return new WP_Error( 'ab_mcp_restore_incomplete', sprintf( __( 'Going back did not work: a change on %s was not recorded. Nothing was changed. Remove this restore point with ✕ under AlphaBridge → Staging.', 'alphabridge-mcp' ), self::when( $done['at'] ) ) );
			case 'image':
				return new WP_Error( 'ab_mcp_restore_image', __( 'Going back did not work: part of this restore point cannot be put back. Nothing was changed. Remove the point with ✕ under AlphaBridge → Staging.', 'alphabridge-mcp' ) );
			case 'time':
				/* translators: %d: changes going back covers (those taken back and those that stay, as the question before the click counts them). */
				return new WP_Error( 'ab_mcp_restore_too_big', sprintf( _n( 'Going back did not work: it covers %d change, more than this server can manage in one go. Nothing was changed. Use your host\'s staging function to make a new staging copy of your live site, and work on that one.', 'Going back did not work: it covers %d changes, more than this server can manage in one go. Nothing was changed. Use your host\'s staging function to make a new staging copy of your live site, and work on that one.', $done['count'], 'alphabridge-mcp' ), $done['count'] ) );
			case 'unclear':
				return new WP_Error( 'ab_mcp_restore_unclear', __( 'It is not clear yet whether going back finished. Wait a minute, then reload this page. The card then shows what happened.', 'alphabridge-mcp' ) );
		}
		return new WP_Error( 'ab_mcp_restore_not_finished', __( 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.', 'alphabridge-mcp' ) );
	}

	/**
	 * A date and time as the card writes it.
	 *
	 * @param int $ts Time.
	 * @return string
	 */
	private static function when( $ts ) {
		/* translators: date and time format for PHP date(), for the time of the last firewall check; see https://www.php.net/manual/datetime.format.php */
		$text = wp_date( _x( 'j M Y, H:i', 'date and time of the last check', 'alphabridge-mcp' ), (int) $ts );
		return is_string( $text ) ? $text : '—';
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
	 * On activation and admin_init, and before the live site of this copy
	 * gets its points or sets one (AB_MCP_Sync_Order::board()): make or bring
	 * up the tables when the stored version is not this one, not while a
	 * failed attempt is younger than RETRY. Nothing on a network.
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
			self::$status = ! is_multisite() && (string) self::VERSION === (string) get_option( self::DB_OPTION, '' ) && array() === self::calls()->problems();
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
 * for: reading a post, writing the pieces of an image, writing marks; the
 * named locks; OPTION and its short lock, read and written raw; what
 * applies() asks of the server; the facts of a new point; the counts of the
 * card; the clean-up.
 */
final class AB_MCP_Restore_Points_Calls {

	/** @var string|null The name of the point lock, once per request. */
	private static $point_lock = null;

	/** @var string|null|false What SELECT VERSION() answered, once per request (false: not yet asked). */
	private static $version = false;

	/** @var bool Whether the transaction of «Back to» is open (from begin() to commit() or roll_back()). */
	private static $open = false;

	/** @var object|null The connection the transaction of «Back to» runs on. */
	private static $link = null;

	/** @var int|null How often $wpdb reconnected before begin(); null: not changed. */
	private static $retries = null;

	/** @var bool Whether roll_back_left() is hooked. */
	private static $hooked = false;

	/**
	 * Take a named lock of the database.
	 *
	 * @param string $name    Name.
	 * @param int    $seconds Seconds to wait at most.
	 * @return bool Whether this connection holds it now.
	 */
	public function lock( $name, $seconds ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $name, (int) $seconds ) );
	}

	/**
	 * Give a named lock back.
	 *
	 * @param string $name Name.
	 */
	public function unlock( $name ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $name ) );
	}

	/**
	 * The name of the point lock (AB_MCP_Restore_Points::point_lock_name()),
	 * read once per request.
	 *
	 * @return string
	 */
	public function point_lock_name() {
		if ( null === self::$point_lock ) {
			self::$point_lock = AB_MCP_Restore_Points::point_lock_name();
		}
		return self::$point_lock;
	}

	/**
	 * The role of this site as this request reads it: AB_MCP_Staging::role()
	 * and nothing else (A1 after Codex).
	 *
	 * @return string
	 */
	public function role() {
		return AB_MCP_Staging::role();
	}

	/**
	 * OPTION as stored, past every cache.
	 *
	 * @param bool $current A current, locking read (FOR UPDATE), for the
	 *                      short lock of OPTION: not the snapshot of a
	 *                      transaction of the caller (REPEATABLE READ).
	 * @return string|null The value, '' where there is no row, null where it could not be read.
	 */
	public function points_row( $current = false ) {
		global $wpdb;
		$rows = self::select( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION ) . ( $current ? ' FOR UPDATE' : '' ) );
		if ( null === $rows ) {
			return null;
		}
		return isset( $rows[0]['option_value'] ) ? (string) $rows[0]['option_value'] : '';
	}

	/**
	 * Write OPTION raw, not autoloaded (as add_option() writes a row); where
	 * $was is given, only while the row holds exactly $was ('' for none),
	 * byte for byte (compare and set; whether it took, the caller reads
	 * back).
	 *
	 * @param string      $value Serialized value.
	 * @param string|null $was   The row as read before; null for no condition.
	 * @return bool Whether the command ran.
	 */
	public function write_points_row( $value, $was = null ) {
		global $wpdb;
		$set = null === $was ? 'VALUES( option_value )' : $wpdb->prepare( 'IF( BINARY option_value = BINARY %s, VALUES( option_value ), option_value )', (string) $was );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the points, raw and past every cache; $set is prepared above and joined after, never prepared twice.
		$done = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' ) ON DUPLICATE KEY UPDATE option_value = ", AB_MCP_Restore_Points::OPTION, (string) $value ) . $set );
		wp_cache_delete( AB_MCP_Restore_Points::OPTION, 'options' );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * Take the short lock of OPTION: its row, inserted where it is missing,
	 * taken over where it is older than OPTION_LOCK_STALE seconds; tried
	 * 25 times in half a second.
	 *
	 * @return bool Whether it is held now.
	 */
	public function option_lock() {
		global $wpdb;
		$name = AB_MCP_Restore_Points::OPTION_LOCK;
		for ( $i = 0; $i < 25; $i++ ) {
			$now = time();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the unique key on option_name lets one request in.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $name, (string) $now ) );
			if ( 1 === (int) $wpdb->rows_affected && '' === (string) $wpdb->last_error ) {
				return true;
			}
			$since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( $since > 0 && $now - $since > AB_MCP_Restore_Points::OPTION_LOCK_STALE ) {
				// Left behind by a request that ended: taken over only by the
				// one whose compare-and-swap succeeds.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, (string) $since ) );
				if ( 1 === (int) $wpdb->rows_affected ) {
					return true;
				}
			}
			usleep( 20000 );
		}
		return false;
	}

	/**
	 * Give the short lock of OPTION back.
	 */
	public function option_unlock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see option_lock().
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", AB_MCP_Restore_Points::OPTION_LOCK ) );
	}

	/**
	 * Whether a transaction is open on this connection: MySQL and MariaDB
	 * refuse to set the access mode of the next transaction while one is
	 * (error 1568); where none is, the next one gets READ WRITE, which it
	 * has anyway.
	 *
	 * @return bool|null True where one is open, false where none is, null where it cannot be told.
	 */
	public function in_transaction() {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a question to the server, no data.
		$done  = $wpdb->query( 'SET TRANSACTION READ WRITE' );
		$error = (string) $wpdb->last_error;
		$wpdb->suppress_errors( $quiet );
		if ( false !== $done && '' === $error ) {
			return false;
		}
		return false !== stripos( $error, 'transaction is in progress' ) ? true : null;
	}

	/**
	 * What is missing of the two tables (AB_MCP_Restore_Points::check()).
	 *
	 * @return string[]
	 */
	public function problems() {
		return AB_MCP_Restore_Points::check();
	}

	/**
	 * The engine of each table of the content and of the two tables.
	 *
	 * @return array<string,string>|null Full name => engine ('' where the
	 *                                   table is not listed); null where it
	 *                                   could not be read.
	 */
	public function table_engines() {
		global $wpdb;
		$names = array();
		foreach ( AB_MCP_Restore_Points::CONTENT_TABLES as $table ) {
			$names[] = (string) $wpdb->$table;
		}
		$names[] = AB_MCP_Restore_Points::table( 'marks' );
		$names[] = AB_MCP_Restore_Points::table( 'images' );
		$in      = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		$rows    = self::select( $wpdb->prepare( "SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ( $in )", $names ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
		if ( null === $rows ) {
			return null;
		}
		$out = array_fill_keys( $names, '' );
		foreach ( $rows as $row ) {
			$out[ (string) $row['name'] ] = (string) $row['engine'];
		}
		return $out;
	}

	/**
	 * What SELECT VERSION() answered, once per request.
	 *
	 * @return string|null
	 */
	public function server_version() {
		global $wpdb;
		if ( false === self::$version ) {
			$answer         = $wpdb->get_var( 'SELECT VERSION()' );
			self::$version = is_string( $answer ) ? $answer : null;
		}
		return self::$version;
	}

	/**
	 * What a new point notes of the posts: the highest id, the auto-drafts,
	 * the posts whose time of change lies after $time (PA2); and the highest
	 * term_id and option_id (H).
	 *
	 * @param int $time The time of the point.
	 * @return array{max_id:int,auto_drafts:int[],later:int[],max_term:int,max_option:int}|null
	 */
	public function post_facts( $time ) {
		global $wpdb;
		$max    = self::select( "SELECT MAX(ID) AS id FROM {$wpdb->posts}" );
		$auto   = self::select( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' ORDER BY ID" );
		$later  = self::select( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_modified_gmt > %s ORDER BY ID", gmdate( 'Y-m-d H:i:s', (int) $time ) ) );
		$term   = self::select( "SELECT MAX(term_id) AS id FROM {$wpdb->terms}" );
		$option = self::select( "SELECT MAX(option_id) AS id FROM {$wpdb->options}" );
		if ( null === $max || null === $auto || null === $later || null === $term || null === $option ) {
			return null;
		}
		$ids = static function ( array $rows ) {
			return array_map(
				static function ( $row ) {
					return (int) $row['ID'];
				},
				$rows
			);
		};
		return array(
			'max_id'      => isset( $max[0]['id'] ) ? (int) $max[0]['id'] : 0,
			'auto_drafts' => $ids( $auto ),
			'later'       => $ids( $later ),
			'max_term'    => isset( $term[0]['id'] ) ? (int) $term[0]['id'] : 0,
			'max_option'  => isset( $option[0]['id'] ) ? (int) $option[0]['id'] : 0,
		);
	}

	/**
	 * See AB_MCP_Restore_Points::changes().
	 *
	 * @param array    $points By number.
	 * @param string[] $skip   Post types never recorded (list c).
	 * @return array<int,int>|null
	 */
	public function changes( array $points, array $skip ) {
		global $wpdb;
		$out = array_fill_keys( array_keys( $points ), 0 );
		if ( array() === $points ) {
			return $out;
		}
		$table = AB_MCP_Restore_Points::table( 'marks' );
		$rows  = self::select( "SELECT point, COUNT(*) AS n FROM `$table` WHERE point IN ( " . implode( ', ', array_map( 'intval', array_keys( $points ) ) ) . ' ) GROUP BY point' );
		if ( null === $rows ) {
			return null;
		}
		foreach ( $rows as $row ) {
			$out[ (int) $row['point'] ] = (int) $row['n'];
		}
		$types = implode( ', ', array_fill( 0, count( $skip ), '%s' ) );
		foreach ( $points as $number => $point ) {
			$made = 'ID > ' . (int) $point['max_id'] . ( array() === $point['auto_drafts'] ? '' : ' OR ID IN ( ' . implode( ', ', array_map( 'intval', $point['auto_drafts'] ) ) . ' )' );
			$rows = self::select( $wpdb->prepare( "SELECT COUNT(*) AS n FROM {$wpdb->posts} WHERE ( $made ) AND post_status <> 'auto-draft' AND post_type NOT IN ( $types )", $skip ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers cast, placeholders built above.
			if ( null === $rows ) {
				return null;
			}
			$out[ $number ] += isset( $rows[0]['n'] ) ? (int) $rows[0]['n'] : 0;
		}
		return $out;
	}

	/**
	 * The bytes of the images that marks of these points name, each image
	 * once (see AB_MCP_Restore_Points::full()).
	 *
	 * @param int[] $numbers Points.
	 * @return int|null Null where it could not be counted.
	 */
	public function image_bytes( array $numbers ) {
		$images = AB_MCP_Restore_Points::table( 'images' );
		$marks  = AB_MCP_Restore_Points::table( 'marks' );
		$rows   = self::select( "SELECT COALESCE( SUM( length ), 0 ) AS n FROM `$images` WHERE sha IN ( SELECT sha FROM `$marks` WHERE sha <> '' AND point IN ( " . implode( ', ', array_map( 'intval', $numbers ) ) . ' ) )' );
		return null === $rows || ! isset( $rows[0]['n'] ) ? null : (int) $rows[0]['n'];
	}

	/**
	 * Which of these points have an open mark.
	 *
	 * @param int[] $numbers Points.
	 * @return int[]|null Null where the marks could not be read.
	 */
	public function open_points( array $numbers ) {
		$marks = AB_MCP_Restore_Points::table( 'marks' );
		$rows  = self::select( "SELECT DISTINCT point FROM `$marks` WHERE sha = '' AND point IN ( " . implode( ', ', array_map( 'intval', $numbers ) ) . ' )' );
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'point' ) );
	}

	/**
	 * Remove at most $limit marks of points that are not there any more.
	 *
	 * @param int[] $numbers The points that are.
	 * @param int   $limit   Rows.
	 * @return int|null Rows removed; null where the command did not run.
	 */
	public function clean_marks( array $numbers, $limit ) {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'marks' );
		$where = array() === $numbers ? '' : ' WHERE point NOT IN ( ' . implode( ', ', array_map( 'intval', $numbers ) ) . ' )';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own table, numbers cast.
		$done = $wpdb->query( $wpdb->prepare( "DELETE FROM `$table`$where LIMIT %d", (int) $limit ) );
		return false === $done || '' !== (string) $wpdb->last_error ? null : (int) $done;
	}

	/**
	 * Remove at most $limit rows of images no mark names, older than $before.
	 *
	 * @param int $before Time.
	 * @param int $limit  Rows.
	 * @return int|null Rows removed; null where the command did not run.
	 */
	public function clean_images( $before, $limit ) {
		global $wpdb;
		$images = AB_MCP_Restore_Points::table( 'images' );
		$marks  = AB_MCP_Restore_Points::table( 'marks' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own tables by their fixed names.
		$done = $wpdb->query( $wpdb->prepare( "DELETE FROM `$images` WHERE `time` < %d AND NOT EXISTS ( SELECT 1 FROM `$marks` AS m WHERE m.sha = `$images`.sha ) LIMIT %d", (int) $before, (int) $limit ) );
		return false === $done || '' !== (string) $wpdb->last_error ? null : (int) $done;
	}

	/**
	 * What is left: all marks, and the rows of images no mark names.
	 *
	 * @return array{marks:int,unmarked:int}|null
	 */
	public function leftovers() {
		$images = AB_MCP_Restore_Points::table( 'images' );
		$marks  = AB_MCP_Restore_Points::table( 'marks' );
		$all    = self::select( "SELECT COUNT(*) AS n FROM `$marks`" );
		$loose  = self::select( "SELECT COUNT(*) AS n FROM `$images` WHERE NOT EXISTS ( SELECT 1 FROM `$marks` AS m WHERE m.sha = `$images`.sha )" );
		if ( null === $all || null === $loose ) {
			return null;
		}
		return array(
			'marks'    => (int) $all[0]['n'],
			'unmarked' => (int) $loose[0]['n'],
		);
	}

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
	 * A term as stored (H): its row, its rows in term_taxonomy, its meta
	 * rows with NULL as NULL.
	 *
	 * @param int $id Term id.
	 * @return array{row:array,tt:array,meta:array}|false|null False when
	 *         there is no such term, null when it could not be read.
	 */
	public function read_term( $id ) {
		global $wpdb;
		$id  = (int) $id;
		$row = self::select( $wpdb->prepare( "SELECT name, slug, term_group FROM {$wpdb->terms} WHERE term_id = %d", $id ) );
		if ( null === $row ) {
			return null;
		}
		if ( array() === $row ) {
			return false;
		}
		$tt   = self::select( $wpdb->prepare( "SELECT term_taxonomy_id, taxonomy, description, parent FROM {$wpdb->term_taxonomy} WHERE term_id = %d ORDER BY term_taxonomy_id ASC", $id ) );
		$meta = self::select( $wpdb->prepare( "SELECT meta_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE term_id = %d ORDER BY meta_id ASC", $id ) );
		if ( null === $tt || null === $meta ) {
			return null;
		}
		return array(
			'row'  => $row[0],
			'tt'   => $tt,
			'meta' => $meta,
		);
	}

	/**
	 * An option row as stored (H), by its exact name: its value and flag.
	 *
	 * @param string $name Option name.
	 * @return array{option_id:int,value:string,autoload:string}|false|null
	 *         False when there is none; null when it could not be read, or
	 *         where a row of another spelling answers (option_name is
	 *         compared without case): that is not this one.
	 */
	public function read_option( $name ) {
		global $wpdb;
		$rows = self::select( $wpdb->prepare( "SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", (string) $name ) );
		if ( null === $rows ) {
			return null;
		}
		if ( array() === $rows ) {
			return false;
		}
		if ( (string) $rows[0]['option_name'] !== (string) $name ) {
			return null;
		}
		return array(
			'option_id' => (int) $rows[0]['option_id'],
			'value'     => (string) $rows[0]['option_value'],
			'autoload'  => (string) $rows[0]['autoload'],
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

	/* ------------------------------------- the transaction of «Back to» */

	/**
	 * START TRANSACTION for «Back to». While it is open, $wpdb does not
	 * reconnect: after a lost connection it would send the statement again
	 * on a new one, outside the transaction, and that statement would stand
	 * alone (wpdb::query(), error 2006); it ends the request instead
	 * (dead_db()), and the database takes the transaction back. A request
	 * that ends within it rolls it back first at its shutdown
	 * (roll_back_left()), before any other callback could write into it.
	 *
	 * @return bool Whether it is open.
	 */
	public function begin() {
		global $wpdb;
		if ( ! self::$hooked ) {
			add_action( 'shutdown', array( __CLASS__, 'roll_back_left' ), PHP_INT_MIN, 0 );
			self::$hooked = true;
		}
		self::$link = self::link();
		if ( isset( $wpdb->reconnect_retries ) ) {
			self::$retries           = (int) $wpdb->reconnect_retries;
			$wpdb->reconnect_retries = 0;
		}
		$done       = $wpdb->query( 'START TRANSACTION' );
		self::$open = false !== $done && '' === (string) $wpdb->last_error;
		if ( ! self::$open ) {
			self::reconnecting();
		}
		return self::$open;
	}

	/**
	 * COMMIT, with $wpdb reconnecting again (a COMMIT sent anew on a new
	 * connection commits nothing, and the connection says so).
	 *
	 * @return string 'committed' where the database said so on the
	 *                connection of the transaction; '' where that is not
	 *                clear (an error, or another connection).
	 */
	public function commit() {
		global $wpdb;
		self::reconnecting();
		$done       = $wpdb->query( 'COMMIT' );
		$answered   = false !== $done && '' === (string) $wpdb->last_error && null !== self::$link && self::link() === self::$link;
		self::$open = false;
		return $answered ? 'committed' : '';
	}

	/**
	 * ROLLBACK; where it does not answer so, the connection is closed and
	 * opened again, which takes the transaction back for certain.
	 */
	public function roll_back() {
		global $wpdb;
		self::reconnecting();
		self::$open = false;
		$done       = $wpdb->query( 'ROLLBACK' );
		if ( ( false === $done || '' !== (string) $wpdb->last_error ) && self::link() === self::$link ) {
			$wpdb->close();
			$wpdb->db_connect( false );
		}
	}

	/**
	 * After a COMMIT whose answer is not clear (A6): close the connection
	 * (what was not committed goes back with it), connect anew and read
	 * OPTION.
	 *
	 * @return string|null The row ('' for none); null where it could not be read.
	 */
	public function reconnect_row() {
		global $wpdb;
		self::reconnecting();
		self::$open = false;
		$wpdb->close();
		if ( ! $wpdb->db_connect( false ) ) {
			return null;
		}
		return $this->points_row();
	}

	/**
	 * Write one object back to its image (AB_MCP_Restore_Points::write_form()).
	 *
	 * @param array $form Valid form.
	 * @return string '' when written, else why not.
	 */
	public function put_back( array $form ) {
		return AB_MCP_Restore_Points::write_form( $form );
	}

	/**
	 * Put a post made after the point in the trash, raw, as wp_trash_post()
	 * marks it: its status, and the meta rows of its old status and the time.
	 *
	 * @param int    $id     Post.
	 * @param string $status Its status now.
	 * @param int    $now    Time.
	 * @return bool Whether every command ran.
	 */
	public function to_trash( $id, $status, $now ) {
		global $wpdb;
		$id = (int) $id;
		foreach ( array(
			$wpdb->prepare( "UPDATE {$wpdb->posts} SET post_status = 'trash' WHERE ID = %d", $id ),
			$wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ( '_wp_trash_meta_status', '_wp_trash_meta_time' )", $id ),
			$wpdb->prepare( "INSERT INTO {$wpdb->postmeta} ( post_id, meta_key, meta_value ) VALUES ( %d, '_wp_trash_meta_status', %s ), ( %d, '_wp_trash_meta_time', %s )", $id, (string) $status, $id, (string) (int) $now ),
		) as $sql ) {
			$done = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- prepared above.
			if ( false === $done || '' !== (string) $wpdb->last_error ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The marks of a point.
	 *
	 * @param int $number Point.
	 * @return array[]|null kind, object_id, sha; null where unread.
	 */
	public function marks_of_point( $number ) {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'marks' );
		return self::select( $wpdb->prepare( "SELECT kind, object_id, sha FROM `$table` WHERE point = %d", (int) $number ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- our own table.
	}

	/**
	 * Which of these posts stand.
	 *
	 * @param int[] $ids Post ids.
	 * @return int[]|null Null where unread.
	 */
	public function present( array $ids ) {
		global $wpdb;
		$rows = self::select( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ( " . implode( ', ', array_map( 'intval', $ids ) ) . ' )' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers cast here.
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'ID' ) );
	}

	/**
	 * The posts made after a point (G 3, Codex A2): an id above its
	 * highest or one of its auto-drafts, no longer an auto-draft and not in
	 * the trash (B8 after Codex), none of the types to skip (list c). Read without a lock: a lock on the range
	 * above the highest id would hold up every new post of the site until
	 * the COMMIT; one made meanwhile counts as a change after «Back to»
	 * (sentence 54).
	 *
	 * @param array    $point The point.
	 * @param string[] $skip  Post types to skip.
	 * @return array[]|null ID, post_type, post_status; null where unread.
	 */
	public function made_since( array $point, array $skip ) {
		global $wpdb;
		$made = 'ID > ' . (int) $point['max_id'] . ( array() === $point['auto_drafts'] ? '' : ' OR ID IN ( ' . implode( ', ', array_map( 'intval', $point['auto_drafts'] ) ) . ' )' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- numbers cast, placeholders built here.
		return self::select( $wpdb->prepare( "SELECT ID, post_type, post_status FROM {$wpdb->posts} WHERE ( $made ) AND post_status NOT IN ( 'auto-draft', 'trash' ) AND post_type NOT IN ( " . implode( ', ', array_fill( 0, count( $skip ), '%s' ) ) . ' ) ORDER BY ID ASC', $skip ) );
	}

	/**
	 * The posts there before a point whose time of change lies after it
	 * (G 2, Codex A4): an id not above its highest, not one of its
	 * auto-drafts nor of its posts changed after it already (later), no
	 * auto-draft, none of the types to skip (list c).
	 *
	 * @param array    $point The point.
	 * @param string[] $skip  Post types to skip.
	 * @return array[]|null ID; null where unread.
	 */
	public function changed_since( array $point, array $skip ) {
		global $wpdb;
		$not = array_merge( $point['auto_drafts'], $point['later'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built here.
		$sql  = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID <= %d AND post_modified_gmt > %s AND post_status <> 'auto-draft' AND post_type NOT IN ( " . implode( ', ', array_fill( 0, count( $skip ), '%s' ) ) . ' )', array_merge( array( $point['max_id'], gmdate( 'Y-m-d H:i:s', $point['time'] ) ), $skip ) );
		$sql .= ( array() === $not ? '' : ' AND ID NOT IN ( ' . implode( ', ', array_map( 'intval', $not ) ) . ' )' ) . ' ORDER BY ID ASC';
		return self::select( $sql );
	}

	/**
	 * Whether this site has a trash (EMPTY_TRASH_DAYS not 0).
	 *
	 * @return bool
	 */
	public function has_trash() {
		return ! defined( 'EMPTY_TRASH_DAYS' ) || (bool) EMPTY_TRASH_DAYS;
	}

	/**
	 * Remove the marks of points (those younger than the target of «Back
	 * to», in its transaction).
	 *
	 * @param int[] $numbers Points.
	 * @return bool Whether the command ran.
	 */
	public function drop_marks( array $numbers ) {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'marks' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own table, numbers cast.
		$done = $wpdb->query( "DELETE FROM `$table` WHERE point IN ( " . implode( ', ', array_map( 'intval', $numbers ) ) . ' )' );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * Remove the marks of one object for some points
	 * (AB_MCP_Restore_Points::unmark()).
	 *
	 * @param string $kind    Kind of the object.
	 * @param string $id      Its id.
	 * @param int[]  $numbers Points.
	 * @return bool Whether the command ran.
	 */
	public function drop_marks_of( $kind, $id, array $numbers ) {
		global $wpdb;
		$table = AB_MCP_Restore_Points::table( 'marks' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own table, numbers cast.
		$done = $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE kind = %s AND object_id = %s AND point IN ( " . implode( ', ', array_map( 'intval', $numbers ) ) . ' )', (string) $kind, (string) $id ) );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * At the shutdown of a request that ends within the transaction of
	 * «Back to»: ROLLBACK, first of all.
	 */
	public static function roll_back_left() {
		if ( ! self::$open ) {
			return;
		}
		self::$open = false;
		self::reconnecting();
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * $wpdb reconnects again as it did before begin().
	 */
	private static function reconnecting() {
		if ( null === self::$retries ) {
			return;
		}
		global $wpdb;
		$wpdb->reconnect_retries = self::$retries;
		self::$retries           = null;
	}

	/**
	 * The connection of $wpdb now.
	 *
	 * @return object|null
	 */
	private static function link() {
		global $wpdb;
		return isset( $wpdb->dbh ) && is_object( $wpdb->dbh ) ? $wpdb->dbh : null;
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
