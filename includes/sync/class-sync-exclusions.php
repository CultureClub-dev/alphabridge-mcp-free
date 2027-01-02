<?php
/**
 * What the takeover never compares and never writes (Z8, decisions 11 and
 * 21 of the plan of 01.11.2026; concept «Echtes Staging», section 3): the
 * objects of group B, and the parts of an object that WordPress or this
 * plugin write on each site by themselves.
 *
 * Every entry stands here because WordPress (7.1.3) or this plugin writes
 * it on its own; the test of each entry names where
 * (tests/fixtures/sync-reasons.php, checked against the core in the
 * integration suite). An object type that is neither excluded here nor
 * given to a kind in AB_MCP_Sync_Kinds::OWNERSHIP is locked there.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-elementor.php';

/**
 * Class AB_MCP_Sync_Exclusions
 */
final class AB_MCP_Sync_Exclusions {

	/**
	 * Post types of group B: revisions (B7, made on every update), oEmbed
	 * caches (B5), the requests for personal data (legal records).
	 */
	const POST_TYPES = array( 'revision', 'oembed_cache', 'user_request' );

	/**
	 * Options of group B: the identity of the site (B6: its addresses, its
	 * visibility, its administrator's address, where it keeps its uploads),
	 * the instances of WP-Cron (B5), what WordPress works out or notes for
	 * itself (the rewrite rules, recently activated plugins and edited
	 * files, the uninstall hooks of plugins, the database version, whether
	 * the site is fresh, the end of the term splitting, the next check of
	 * the administrator's address, the mails about failed updates, the
	 * plugins the core deactivated, the cache of the hierarchy of the
	 * categories, which _get_term_hierarchy() writes and clean_term_cache()
	 * deletes as a term changes; branch 9).
	 */
	const OPTIONS = array( 'siteurl', 'home', 'blog_public', 'admin_email', 'cron', 'rewrite_rules', 'recently_activated', 'recently_edited', 'uninstall_plugins', 'db_version', 'initial_db_version', 'fresh_site', 'upload_path', 'upload_url_path', 'finished_splitting_shared_terms', 'admin_email_lifespan', 'auto_plugin_theme_update_emails', 'wp_force_deactivated_plugins', 'category_children' );

	/**
	 * Option names that begin so: transients (B5) and the options of this
	 * plugin (B6: connections, tokens, the undo index, the pair, these
	 * tables' version).
	 */
	const OPTION_PREFIXES = array( '_transient_', '_site_transient_', 'ab_mcp_' );

	/**
	 * Option names that end so: the locks of WP_Upgrader::create_lock() (B5).
	 */
	const OPTION_SUFFIXES = array( '.lock' );

	/**
	 * Post meta that records an object's life on one site rather than its
	 * content: who edits it now and who did last, its former slugs and
	 * dates, the slug it had before the trash, the enclosure, pingback and
	 * trackback jobs not yet run; and what a plugin notes there for this site
	 * alone and makes anew by itself: the numbers of the images in the
	 * content (Rank Math, Yoast SEO), the row of the object in the table of
	 * its statistics and that its links are counted in another (Rank Math,
	 * the latter at every save), the CSS and the list of the assets of its
	 * blocks, the names of the files made of them, the headings of its table
	 * of contents, and how often each block stands in the post, for the
	 * statistics of the site (Spectra; the last at every save of any post,
	 * with a name in it that reads as a credential), and that the editor
	 * changed a field, until the post is saved the next time (Advanced
	 * Custom Fields, which deletes the note as the post is published); and
	 * the counters of page views, which the plugin writes at every view, so
	 * the live site keeps its own: _eael_post_view_count (Essential Addons for
	 * Elementor 6.8.14, includes/Traits/Helper.php, eael_post_view_count()),
	 * _ultp_post_views_count (PostX 5.2.8, classes/Initialization.php,
	 * increase_post_view_count()), tpg-post-view-count (The Post Grid 7.9.12,
	 * app/Helpers/Fns.php, update_post_views_count()), _vp_views_count (Visual Portfolio 4.1.0, classes/class-custom-post-meta.php, at any post), which at every save counts the words as well (_vp_words_count).
	 */
	const POST_META_KEYS = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_desired_post_slug', '_encloseme', '_pingme', '_trackbackme', 'rank_math_og_content_image', 'yoast-structured-data-blocks-images-cache', 'rank_math_analytic_object_id', 'rank_math_internal_links_processed', '_uag_page_assets', '_uag_css_file_name', '_uag_js_file_name', '_uagb_toc_options', '_uagb_previous_block_counts', '_acf_changed', '_eael_post_view_count', '_ultp_post_views_count', 'tpg-post-view-count', '_vp_views_count', '_vp_words_count' );

	/**
	 * The counter of page views of WP-PostViews, whose name others give a
	 * field with contents, and the reference beside a field of Advanced Custom
	 * Fields of that name: left out only on a site with an option of the plugin
	 * (VIEWS_OPTIONS), then whatever is in it. Where only one of the two sites
	 * has it, no field of that name is lost on this one: one the staging site
	 * does not bring stays (AB_MCP_Sync_Post_Writer::keeping(), meta_right()),
	 * and one this site leaves out is no part of what the staging site brings
	 * (AB_MCP_Sync_Engine::line_of()).
	 */
	const VIEWS = array( 'views', '_views' );

	/** The options of WP-PostViews 2.0.1 (includes/class-wp-postviews-options.php): its own, and the one before 2.0.0. It deletes both, and every field views, as it is uninstalled. */
	const VIEWS_OPTIONS = array( 'wp_postviews_options', 'views_options' );

	/** @var bool|null Whether this site has one of VIEWS_OPTIONS, once asked (views()). */
	private static $views = null;

	/**
	 * What a plugin of forms notes beside a form by itself, by the type of its
	 * forms: Contact Form 7 what its check of the mails found, and where
	 * Flamingo files its messages; WPForms Lite 2.0.6 where its forms stand, how
	 * many messages came in, what its updates did and what its own hints show.
	 */
	const FORM_META_KEYS = array(
		'wpcf7_contact_form' => array( '_config_validation', '_flamingo' ),
		'wpforms'            => array( 'wpforms_form_locations', 'wpforms_entries_count', 'wpforms_entries_count_previous_week', 'wpforms_entries_count_previous_week_skip_trends', 'wpforms_lite_connect_form_entries_count', 'wpforms_iif_checkboxes', 'wpforms_product_events_integrations', 'wpforms_product_events_entries', 'wpforms_product_events_entry_day', 'wpforms_product_events_published', '_wpforms_antispam_upgraded', '_wpforms_ai_revisions' ),
	);

	/**
	 * What a plugin counts at its own posts by itself, by their type, and left
	 * out only there: Popup Maker 1.25.1 how often visitors opened a popup,
	 * clicked in it or sent its form, when they did last, and when the counts
	 * were set back (classes/Model/Popup.php, classes/Services). Each site
	 * keeps its own.
	 */
	const COUNTS = array(
		'popup' => array( 'popup_open_count', 'popup_open_count_total', 'popup_last_opened', 'popup_conversion_count', 'popup_conversion_count_total', 'popup_last_conversion', 'popup_conversion_rate', 'popup_count_reset', '_pum_form_conversion_count', '_pum_link_click_count' ),
	);

	/**
	 * Of POST_META_KEYS those a version before compared: a live site of such a
	 * version is sent them (self::$forms), and the state it noted of a copy
	 * holds them (AB_MCP_Sync_Kind_Post::with_before()).
	 */
	const COMPARED_BEFORE = array( '_vp_views_count', '_vp_words_count' );

	/** @var bool Whether the forms of other plugins, and the numbers by which contents name them, are read as such; false only while this site answers a live site of an older version (AB_MCP_Sync_Forms::for_order()). */
	public static $forms = true;

	/** @var string[]|null What the live site this site answers announced that it reads besides (AB_MCP_Sync_Order::READS); null while this site reads for itself. */
	public static $reads = null;

	/**
	 * Post meta keys that begin so: the state the trash keeps, oEmbed caches
	 * kept on the post (B5), this plugin's own records (B6).
	 */
	const POST_META_PREFIXES = array( '_wp_trash_meta_', '_oembed_', '_ab_mcp_' );

	/**
	 * Columns WordPress writes by itself, never compared: the id (each side
	 * has its own ID space), the guid (the address at the time of the
	 * insert), the time of the last change, the counters of comments and
	 * terms, the pingback queue.
	 */
	const COLUMNS = array(
		'posts'         => array( 'ID', 'guid', 'post_modified', 'post_modified_gmt', 'comment_count', 'to_ping', 'pinged' ),
		'term_taxonomy' => array( 'count' ),
	);

	/**
	 * @param string $post_type Post type.
	 * @return bool Whether it is of group B.
	 */
	public static function post_type( $post_type ) {
		return in_array( (string) $post_type, self::POST_TYPES, true );
	}

	/**
	 * @param string $name Option name, exactly as stored.
	 * @return bool Whether it is of group B.
	 */
	public static function option( $name ) {
		$name = (string) $name;
		if ( defined( 'AB_MCP_OWN_COPY' ) && self::store( $name ) ) {
			return true;
		}
		return in_array( $name, self::OPTIONS, true ) || self::starts( $name, self::OPTION_PREFIXES ) || self::ends( $name, self::OPTION_SUFFIXES );
	}

	/**
	 * Whether a row holds the access to a store of pictures outside the server.
	 * A staging copy a site makes of itself has the row without it, or not at
	 * all (AB_MCP_Own_Copy_Left), so it says nothing of it: on the live site
	 * the access would go with it.
	 *
	 * @param string $name Option name; upper and lower case are the same.
	 * @return bool
	 */
	private static function store( $name ) {
		require_once dirname( __DIR__ ) . '/copy/class-own-copy-left.php';
		$name = strtolower( $name );
		return isset( AB_MCP_Own_Copy_Left::STORES[ $name ] ) || in_array( $name, AB_MCP_Own_Copy_Left::STORE_ROWS, true );
	}

	/**
	 * Whether a table is left out of the list of tables: in a staging copy a
	 * site makes of itself the one that joins each image to its place in such
	 * a store. The plugin takes lines away there as an image is deleted,
	 * though the store keeps it.
	 *
	 * @param string $table Its name without the prefix.
	 * @return bool
	 */
	public static function table( $table ) {
		return defined( 'AB_MCP_OWN_COPY' ) && 'as3cf_items' === strtolower( (string) $table );
	}

	/**
	 * @param string $key Meta key of a post, exactly as stored.
	 * @return bool Whether it is never compared or written.
	 */
	public static function post_meta( $key ) {
		$key = (string) $key;
		return ( in_array( $key, self::POST_META_KEYS, true ) && ( self::$forms || ! in_array( $key, self::COMPARED_BEFORE, true ) ) ) || self::form_meta( $key ) || self::starts( $key, self::POST_META_PREFIXES ) || AB_MCP_Sync_Elementor::generated( $key ) || ( in_array( $key, self::VIEWS, true ) && self::views() );
	}

	/**
	 * The fields of a post without what its plugin counts there (COUNTS); all
	 * of them for a live site of an older version, which compares them all.
	 *
	 * @param string       $type Type of post.
	 * @param array[]|null $meta Its meta rows, null where they could not be read.
	 * @return array[]|null
	 */
	public static function without_counts( $type, $meta ) {
		$keys = self::$forms ? self::COUNTS[ $type ] ?? array() : array();
		return array() === $keys || ! is_array( $meta ) ? $meta : array_values( array_filter( $meta, static fn( $one ): bool => ! in_array( $one['key'], $keys, true ) ) );
	}

	/**
	 * Whether a plugin of forms notes a key beside its forms (FORM_META_KEYS),
	 * where they are read as such.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function form_meta( $key ) {
		foreach ( self::FORM_META_KEYS as $type => $keys ) {
			if ( in_array( $key, $keys, true ) && self::owns_forms( $type ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a post of this type of forms (FORM_META_KEYS) is read as an object
	 * of its own: one of WPForms only where its version Lite runs. The numbers
	 * that name one are read alike on both sites, whatever runs there.
	 *
	 * @param string $type Type of post.
	 * @return bool
	 */
	public static function owns_forms( $type ) {
		return self::$forms && ( 'wpforms' !== $type || self::wpforms_lite() );
	}

	/**
	 * Whether WPForms runs on this site as Lite. Its paid version keeps what
	 * visitors sent and has rights of its own: its forms are not taken over.
	 *
	 * @return bool
	 */
	private static function wpforms_lite() {
		$plugin = function_exists( 'wpforms' ) ? wpforms() : null;
		return is_object( $plugin ) && method_exists( $plugin, 'is_pro' ) && ! $plugin->is_pro();
	}

	/**
	 * Whether WP-PostViews counts on this site: one of its options is in the
	 * table, read once in a request. An option that could not be read counts
	 * as there, so that nothing is written over a field of that name.
	 *
	 * @return bool
	 */
	private static function views() {
		if ( null === self::$views ) {
			self::$views = array() !== array_filter( self::VIEWS_OPTIONS, static fn( $name ) => false !== AB_MCP_Sync_Rows::option( $name ) );
		}
		return self::$views;
	}

	/**
	 * Forget what views() read (a test that changes it).
	 */
	public static function forget() {
		self::$views = null;
	}

	/**
	 * @param string $table  Table without the prefix (posts, term_taxonomy).
	 * @param string $column Column.
	 * @return bool Whether WordPress writes it by itself.
	 */
	public static function column( $table, $column ) {
		return isset( self::COLUMNS[ $table ] ) && in_array( (string) $column, self::COLUMNS[ $table ], true );
	}

	/**
	 * @param string   $name     Name.
	 * @param string[] $prefixes Prefixes.
	 * @return bool
	 */
	private static function starts( $name, array $prefixes ) {
		foreach ( $prefixes as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string   $name     Name.
	 * @param string[] $suffixes Suffixes.
	 * @return bool
	 */
	private static function ends( $name, array $suffixes ) {
		foreach ( $suffixes as $suffix ) {
			if ( strlen( $name ) > strlen( $suffix ) && substr( $name, -strlen( $suffix ) ) === $suffix ) {
				return true;
			}
		}
		return false;
	}
}
