<?php
/**
 * References with a known schema, and the whole numbers without one (Z8,
 * decision 12 of the plan of 01.11.2026).
 *
 * A REFERENCE is rewritten only where its schema is known from its name,
 * its path and the type it points to:
 * - attributes of core blocks (BLOCKS), the class wp-image-<id> of an
 *   image in the HTML of every block and of classic content, where the
 *   core reads it, and the data-id of the gallery (HTML);
 * - the attributes of core shortcodes (SHORTCODES): ids, include, exclude
 *   and id of gallery and playlist, caption id="attachment_<id>", decoded
 *   as shortcode_parse_atts() decodes them;
 * - only in the plain spelling: a reference whose stored text is not the
 *   value WordPress reads (escapes, character references, other quotes,
 *   the attribute twice, an image whose first wp-image-<id> is not its
 *   class token, a shortcode or a tag across block delimiters) or whose
 *   id is not in the one spelling of AB_MCP_Sync_Canon::id_spelling()
 *   (every place the core reads an id) locks its object
 *   (*:reference_spelling) and is not rewritten;
 * - the fields of the kinds' own rows (menu item meta by _menu_item_type,
 *   core options, menu positions, the core widgets with ids: the kinds and
 *   WIDGETS here);
 * - the addresses of the sites, in every form of the replace engine, with
 *   their scheme or without it, and the ids they name as the core reads
 *   them (short links through parse_str(), paths through the rewrite rules
 *   of the site),
 *   where the stored form is exactly the one the core reads
 *   (AB_MCP_Sync_Urls); every other form of such an id locks;
 * Blocks are read with the core's WP_Block_Parser (what parse_blocks()
 * runs, without the filter block_parser_class that would let a plugin
 * replace it) and written back with serialize_blocks().
 *
 * A POSSIBLE REFERENCE is a whole number (an int, or a text of digits or of
 * digits and commas) where no schema says what it is: an attribute of a
 * block that is not of the core, an attribute of the core that no schema
 * names, an attribute of another shortcode, a field of a value that no
 * schema covers. Numbers the core's schema declares as plain numbers
 * (PLAIN_NUMBERS, the block supports style and layout, the paging of a
 * query) are none. One in the meta of a post or an attachment locks the step
 * that would write it where it is, on the staging site, the id of an object
 * that is another one here, in both ID spaces (posts and terms, survey 4):
 * *:possible_reference (AB_MCP_Sync_Field_Refs::stays()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';

/**
 * Class AB_MCP_Sync_Refs
 */
final class AB_MCP_Sync_Refs {

	/**
	 * Core blocks with references in their attributes: path => what it is.
	 * post / term / user: one id; post_list: a list of post ids; by_kind:
	 * the id of a navigation link, a post with kind post-type, a term with
	 * kind taxonomy; user_any: an author list as core/query reads it (list,
	 * text of ids or one id, wp-includes/blocks.php:3033-3040); tax_query:
	 * the terms of a query in both of its formats (:2902-2940), or a list of
	 * their ids; term_objects:
	 * a list of objects with an id (core/latest-posts categories).
	 */
	const BLOCKS = array(
		'core/image'              => array( 'id' => 'post' ),
		'core/gallery'            => array( 'ids' => 'post_list' ),
		'core/cover'              => array( 'id' => 'post' ),
		'core/media-text'         => array( 'mediaId' => 'post' ),
		'core/file'               => array( 'id' => 'post' ),
		'core/video'              => array( 'id' => 'post' ),
		'core/audio'              => array( 'id' => 'post' ),
		'core/block'              => array( 'ref' => 'post' ),
		'core/navigation'         => array( 'ref' => 'post' ),
		'core/navigation-link'    => array( 'id' => 'by_kind' ),
		'core/navigation-submenu' => array( 'id' => 'by_kind' ),
		'core/page-list'          => array( 'parentPageID' => 'post' ),
		'core/query'              => array(
			'query.author'   => 'user_any',
			'query.taxQuery' => 'tax_query',
			'query.exclude'  => 'post_list',
			'query.parents'  => 'post_list',
		),
		'core/latest-posts'       => array(
			'selectedAuthor' => 'user',
			'categories'     => 'term_objects',
		),
		// The terms a person chose, a list of ids (render_block_core_term_template()).
		'core/terms-query'        => array( 'termQuery.include' => 'tax_query' ),
		// render_block_core_avatar() hands it to get_avatar() and
		// get_the_author_meta() (wp-includes/blocks/avatar.php:36-37); the
		// only other user ids of the core blocks are selectedAuthor and the
		// author of core/query (their block.json in 7.1.3).
		'core/avatar'             => array( 'userId' => 'user' ),
		// The form beside its hash, and that of WPForms (AB_MCP_Sync_Forms; not for a live site of an older version, of()).
		self::FORM                => array( 'id' => 'post' ),
		'wpforms/form-selector'   => array( 'formId' => 'post' ),
	);

	/** The block of Contact Form 7 that shows a form. */
	const FORM = 'contact-form-7/contact-form-selector';

	/** What of BLOCKS, SHORTCODES and WIDGETS shows a form of another plugin (of()). */
	const FORMS = array( self::FORM, 'wpforms/form-selector', 'wpforms', 'wpforms-widget' );

	/**
	 * The ids the block supports of the core write into the attributes of any
	 * block that has them: the background image, its attachment id beside its
	 * url (the background support of the editor, wp-includes/js/dist/
	 * block-editor.js:79893, backgroundImage: { url, id: media.id, source });
	 * the server reads only its url (wp-includes/block-supports/
	 * background.php:78). A local attachment, read and rewritten as BLOCKS
	 * through the map of the attachments whatever host its url names (a
	 * CDN, from the root); the url by the rules of the addresses. Without a
	 * url beside it (the editor writes both) it locks. The same at any depth
	 * of JSON (json_tree(): global styles).
	 */
	const SUPPORT_IDS = array( 'style.background.backgroundImage.id' => 'background' );

	/**
	 * The HTML with an id besides the class of an image: the data-id of the
	 * deprecated gallery (wp-includes/js/dist/block-library.js:28656). The
	 * class wp-image-<id> is read in the HTML of every block and of content
	 * outside blocks (html_rules()): the save of image, cover, media-text
	 * and the deprecated gallery writes it (block-library.js:38075, :23940,
	 * :43448, :28659), get_image_tag() in classic content
	 * (wp-includes/media.php:408), and the core reads it wherever an image
	 * stands in the content (wp_filter_content_tags(), media.php:2009).
	 */
	const HTML = array(
		'core/gallery' => array( 'data_id' ),
	);

	/**
	 * Core shortcodes with references: attribute => what it is.
	 * gallery_shortcode() and wp_playlist_shortcode() read ids, include and
	 * exclude as lists of attachments (ids becomes include, get_posts()
	 * passes include and exclude to wp_parse_id_list(): wp-includes/
	 * media.php:2839, :2887, :2905, :3206, :3261, :3270, post.php:2650,
	 * :2654) and id as the post whose attachments they show ((int),
	 * media.php:2882, :3246); caption id="attachment_<id>"
	 * (wp-admin/includes/media.php:220).
	 */
	const SHORTCODES = array(
		'gallery'  => array(
			'ids'     => 'post_list',
			'include' => 'post_list',
			'exclude' => 'post_list',
			'id'      => 'post',
		),
		'playlist' => array(
			'ids'     => 'post_list',
			'include' => 'post_list',
			'exclude' => 'post_list',
			'id'      => 'post',
		),
		'caption'  => array( 'id' => 'attachment_id' ),
		'wpforms'  => array( 'id' => 'post' ),
	);

	/**
	 * Numbers of core shortcodes that are plain by their attributes in the
	 * core (img_caption_shortcode() width, gallery_shortcode() columns,
	 * wp-includes/media.php:2628, :2828; wp_video_shortcode() width and
	 * height, :3797-3798; the embed shortcode's width and height,
	 * wp-includes/class-wp-embed.php:211).
	 */
	const SHORTCODE_PLAIN = array(
		'caption' => array( 'width' ),
		'gallery' => array( 'columns' ),
		'video'   => array( 'width', 'height' ),
		'embed'   => array( 'width', 'height' ),
	);

	/**
	 * Core widgets with references in their settings: field => what it is
	 * (wp-includes/widgets/: nav_menu of WP_Nav_Menu_Widget, attachment_id
	 * of the media widgets, ids of the gallery widget, exclude of the pages
	 * widget as a text of ids, the content of the block widget as blocks and
	 * the text of the text and HTML widgets as content).
	 */
	const WIDGETS = array(
		'nav_menu'      => array( 'nav_menu' => 'term' ),
		'media_image'   => array( 'attachment_id' => 'post' ),
		'media_audio'   => array( 'attachment_id' => 'post' ),
		'media_video'   => array( 'attachment_id' => 'post' ),
		'media_gallery' => array( 'ids' => 'post_list' ),
		'pages'         => array( 'exclude' => 'post_text' ),
		'block'         => array( 'content' => 'content' ),
		'text'          => array( 'text' => 'content' ),
		'custom_html'   => array( 'content' => 'content' ),
		'wpforms-widget' => array( 'form_id' => 'post' ),
	);

	/**
	 * The core widgets whose other numbers are plain (counts, sizes, the
	 * number of items): their settings are the schema of WordPress.
	 */
	const CORE_WIDGETS = array( 'archives', 'block', 'calendar', 'categories', 'custom_html', 'media_audio', 'media_gallery', 'media_image', 'media_video', 'meta', 'nav_menu', 'pages', 'recent-comments', 'recent-posts', 'rss', 'search', 'tag_cloud', 'text' );

	/**
	 * The settings of a theme whose number is an image, by the row that holds
	 * them, each by the path of its field ("*." for a field of that name in any
	 * setting of the row): the one list by which a number of a theme may be
	 * read, and later written, as the image it names. By the name of the
	 * setting, never by the theme, or every child theme were missing. Read in
	 * WordPress 7.1.3 (custom_logo, header_video, header_image_data), and in
	 * the registration and the configuration of Kadence 1.6.0.2 (its five
	 * logos) and Astra 4.14.5 (the images of its backgrounds).
	 */
	const THEME_IMAGES = array(
		'theme_mods_*'   => array( 'custom_logo', 'header_video', 'header_image_data.attachment_id', 'header_sticky_logo', 'header_sticky_mobile_logo', 'transparent_header_logo', 'transparent_header_mobile_logo', 'mobile_logo' ),
		'astra-settings' => array( '*.background-media' ),
	);

	/**
	 * The settings of a theme whose number is a template, a page or a menu, by
	 * the row that holds them, as THEME_IMAGES: each with the kinds of post it
	 * may name, or with the taxonomy. Read in OceanWP 4.3.0: the templates of
	 * oceanwp_wpml_template_mods() (inc/helpers.php), the menu left of a
	 * centred logo (inc/customizer/options/header.php) and the page of the
	 * portfolio (inc/breadcrumbs.php).
	 */
	const THEME_POSTS = array(
		'theme_mods_*' => array(
			'ocean_top_bar_template'                => array( 'oceanwp_library', 'page' ),
			'ocean_top_bar_social_alt'              => array( 'oceanwp_library', 'page' ),
			'ocean_top_bar_social_alt_template'     => array( 'oceanwp_library', 'page' ),
			'ocean_header_template'                 => array( 'oceanwp_library', 'page' ),
			'ocean_custom_nav_template'             => array( 'oceanwp_library', 'page' ),
			'ocean_vertical_header_template'        => array( 'oceanwp_library', 'page' ),
			'ocean_vertical_header_bottom_template' => array( 'oceanwp_library', 'page' ),
			'ocean_menu_social_template'            => array( 'oceanwp_library', 'page' ),
			'ocean_footer_widgets_template'         => array( 'oceanwp_library', 'page' ),
			'ocean_error_page_template'             => array( 'oceanwp_library', 'page' ),
			'ocean_center_header_left_menu'         => 'nav_menu',
			'op_portfolio_page'                     => array( 'page' ),
		),
	);

	/** The words in the name of a setting of a theme, or of a field in it, by which its number is a measure (theme_number()). */
	const THEME_MEASURES = array( 'radius', 'size', 'width', 'height', 'spacing', 'padding', 'margin', 'weight', 'opacity', 'duration' );

	/** The words by which it is none, whatever else the name says: such a field may name an object. */
	const THEME_NAMES = array( 'template', 'page', 'post', 'menu', 'image', 'logo', 'id' );

	/**
	 * The numeric attributes of core blocks that are plain numbers, from
	 * the block.json of each block in WordPress 7.1.3 (type number or
	 * integer), without the references of BLOCKS and without UNMAPPED.
	 * The integration suite holds this against the core.
	 */
	const PLAIN_NUMBERS = array(
		'core/accordion-heading'        => array( 'level' ),
		'core/accordion'                => array( 'headingLevel' ),
		'core/avatar'                   => array( 'size' ),
		'core/calendar'                 => array( 'month', 'year' ),
		'core/comments-title'           => array( 'level' ),
		'core/cover'                    => array( 'dimRatio', 'minHeight' ),
		'core/file'                     => array( 'previewHeight' ),
		'core/gallery'                  => array( 'columns' ),
		'core/heading'                  => array( 'level' ),
		'core/icon'                     => array( 'rotation' ),
		'core/latest-comments'          => array( 'commentsToShow' ),
		'core/latest-posts'             => array( 'postsToShow', 'excerptLength', 'featuredImageSizeWidth', 'featuredImageSizeHeight' ),
		'core/list'                     => array( 'start' ),
		'core/media-text'               => array( 'mediaWidth' ),
		'core/navigation'               => array( 'maxNestingLevel' ),
		'core/post-author'              => array( 'avatarSize' ),
		'core/post-excerpt'             => array( 'excerptLength' ),
		'core/post-featured-image'      => array( 'dimRatio' ),
		'core/post-time-to-read'        => array( 'averageReadingSpeed' ),
		'core/post-title'               => array( 'level' ),
		'core/query-pagination-numbers' => array( 'midSize' ),
		'core/query-title'              => array( 'level' ),
		'core/query'                    => array( 'queryId' ),
		'core/rss'                      => array( 'columns', 'itemsToShow', 'excerptLength' ),
		'core/search'                   => array( 'width' ),
		'core/site-logo'                => array( 'width' ),
		'core/site-tagline'             => array( 'level' ),
		'core/site-title'               => array( 'level' ),
		'core/tabs'                     => array( 'activeTabIndex', 'editorActiveTabIndex' ),
		'core/tag-cloud'                => array( 'numberOfTags' ),
		'core/term-name'                => array( 'level' ),
		'core/text-columns'             => array( 'columns' ),
		'core/video'                    => array( 'width', 'height' ),
	);

	/**
	 * Numeric attributes of core blocks that hold an id this version does
	 * not rewrite: a whole number there is a possible reference, as for any
	 * attribute PLAIN_NUMBERS does not name. The list says so for the
	 * integration suite, which holds that every numeric attribute of the
	 * core is in exactly one of PLAIN_NUMBERS, BLOCKS and UNMAPPED.
	 */
	const UNMAPPED = array(
		'core/page-list-item' => array( 'id' ),
		'core/playlist-track' => array( 'id' ),
	);

	/** Attributes of every block that the block supports of the core fill with plain values (their ids: SUPPORT_IDS). */
	const SUPPORTS = array( 'style', 'layout' );

	/** The paging of core/query (block.json default of query), plain numbers. */
	const QUERY_PLAIN = array( 'perPage', 'pages', 'offset' );

	/** How deep blocks may nest. */
	const MAX_NESTING = 64;

	/** How deep shortcodes inside one another are read. */
	const MAX_SHORTCODE_NESTING = 8;

	/** The names of shortcodes as do_shortcode() finds them (wp-includes/shortcodes.php:255). */
	const SHORTCODE_NAMES = '@\[([^<>&/\[\]\x00-\x20=]++)@';

	/** A block delimiter as WP_Block_Parser reads it (wp-includes/class-wp-block-parser.php:248). */
	const BLOCK_DELIMITER = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	/**
	 * A shortcode tag in the text do_blocks() joins: a "[" with a name as
	 * do_shortcode() finds it (SHORTCODE_NAMES), or "[/" and one, to the
	 * next "]".
	 */
	const JOINED_SHORTCODE = '/\[\/?[^<>&\/\[\]\x00-\x20=][^\]]*\]/';

	/**
	 * A tag in the text do_blocks() joins, as the syntax of HTML begins one
	 * (a "<" and a letter, "/", "!" or "?") and the pattern of
	 * wp_filter_content_tags() ends it: to the next ">".
	 */
	const JOINED_TAG = '/<[A-Za-z\/!?][^>]*>/';

	/* ============================================================ canon */

	/**
	 * The canonical form of post content: the block tree as the core's parser
	 * reads it ({"b":name,"a":attrs,"c":[text|block, …]}), references as
	 * markers, addresses neutral.
	 *
	 * @param string $raw  post_content as stored.
	 * @param array  $ctx  Context (AB_MCP_Sync_Canon::context()).
	 * @param array  $acc  Accumulator.
	 * @param string $kind Kind, for the locks.
	 * @param string $at   Where (such as post_content).
	 * @return array
	 */
	public static function content( $raw, array $ctx, array &$acc, $kind, $at ) {
		$raw = (string) $raw;
		// A shortcode or a tag across block delimiters is read in no text of
		// a block: not canonical (principle B).
		$across = self::across_blocks( $raw );
		if ( null !== $across ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at . ':' . $across, $kind );
		}
		$parser = new WP_Block_Parser();
		return array( '~blocks' => self::canon_blocks( $parser->parse( $raw ), $ctx, $acc, $kind, $at, 0 ) );
	}

	/**
	 * Whether a number at a place of the settings of a theme is an image
	 * (THEME_IMAGES).
	 *
	 * @param string $row  The option that holds them.
	 * @param string $path The setting, and after it the path in its value.
	 * @return bool
	 */
	public static function theme_image( $row, $path ) {
		foreach ( self::THEME_IMAGES[ 0 === strpos( $row, 'theme_mods_' ) ? 'theme_mods_*' : $row ] ?? array() as $field ) {
			if ( $path === $field || ( '*' === $field[0] && str_ends_with( $path, substr( $field, 1 ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a setting of a theme names a folder of the server of this site:
	 * that of WordPress, of its contents or of the uploads, in any text of it,
	 * packed or not, however its slashes are written. No other site has that
	 * folder, so such a setting never leaves its site.
	 *
	 * @param mixed         $value   The setting.
	 * @param string[]|null $folders The folders; null for those of this site.
	 * @return bool
	 */
	public static function names_folder( $value, $folders = null ) {
		foreach ( is_object( $value ) ? (array) $value : ( is_array( $value ) ? $value : array() ) as $key => $one ) {
			if ( self::names_folder( (string) $key, $folders ) || self::names_folder( $one, $folders ) ) {
				return true;
			}
		}
		if ( ! is_string( $value ) || false === strpbrk( $value, '/\\%' ) ) {
			return false;
		}
		$plain = static fn( $text ): string => (string) preg_replace( '#[/\\\\]+#', '/', (string) $text );
		$texts = array( $plain( $value ), $plain( rawurldecode( $value ) ) );
		foreach ( $folders ?? self::folders() as $folder ) {
			$folder = rtrim( $plain( $folder ), '/' );
			// Only from where a path begins: the same folders stand in many an address behind its host.
			$at = '#(?<![A-Za-z0-9_.~:/-])' . preg_quote( $folder, '#' ) . '(?![A-Za-z0-9_.-])#';
			foreach ( strlen( $folder ) < 2 ? array() : $texts as $text ) {
				if ( 1 === preg_match( $at, 0 === stripos( $text, 'file:/' ) ? substr( $text, 5 ) : $text ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The folders of this site on its server (names_folder()).
	 *
	 * @return string[]
	 */
	private static function folders() {
		require_once __DIR__ . '/class-sync-media.php';
		return array_filter( array( (string) ABSPATH, defined( 'WP_CONTENT_DIR' ) ? (string) WP_CONTENT_DIR : '', AB_MCP_Sync_Media::uploads()['dir'] ) );
	}

	/**
	 * Note a whole number without a schema (decision 12).
	 *
	 * @param array  $acc    Accumulator.
	 * @param mixed  $value  Value.
	 * @param string $at     Where.
	 * @param int    $layers Texts unpacked above.
	 */
	public static function note_possible( array &$acc, $value, $at, $layers = 0 ) {
		foreach ( self::numbers( $value ) as $n ) {
			$acc['possible'][] = array(
				'value' => $n,
				'at'    => (string) $at,
			);
		}
		// A text that holds a value of its own (serialized, JSON, a JSON
		// string literal): its numbers as well, layer by layer.
		if ( ! is_string( $value ) || $layers >= AB_MCP_Sync_Canon::MAX_LAYERS ) {
			return;
		}
		if ( is_serialized( $value ) ) {
			$read  = AB_MCP_Sync_Canon::unserialized( $value );
			$inner = $read['ok'] ? $read['value'] : null;
		} else {
			$inner = AB_MCP_Sync_Canon::json_text( $value );
		}
		if ( false === $inner ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $at );
			return;
		}
		// Deeper than it is read: the text's own place is incomplete.
		if ( ( is_array( $inner ) || is_string( $inner ) || is_int( $inner ) ) && ! self::note_tree( $acc, $inner, (string) $at, $layers + 1, 0 ) ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $at );
		}
	}

	/**
	 * The numbers of a value unpacked from a text, as possible references.
	 *
	 * @param array  $acc    Accumulator.
	 * @param mixed  $value  Value.
	 * @param string $at     Where.
	 * @param int    $layers Texts unpacked above.
	 * @param int    $depth  Depth.
	 * @return bool Whether it is read to its end (not deeper than MAX_DEPTH).
	 */
	private static function note_tree( array &$acc, $value, $at, $layers, $depth ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			return false;
		}
		if ( ! is_array( $value ) ) {
			self::note_possible( $acc, $value, $at, $layers );
			return true;
		}
		foreach ( $value as $key => $item ) {
			if ( ! self::note_tree( $acc, $item, $at . '.' . $key, $layers, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The whole numbers a value could be ids of: an int above 0, a text of
	 * digits, a text of digits and commas.
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	public static function numbers( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? array( $value ) : array();
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\s*\d+(?:\s*,\s*\d+)*\s*\z/', $value ) ) {
			return array();
		}
		$out = array();
		foreach ( preg_split( '/\s*,\s*/', trim( $value ) ) as $part ) {
			if ( (int) $part > 0 && strlen( ltrim( $part, '0' ) ) <= 18 ) {
				$out[] = (int) $part;
			}
		}
		return $out;
	}

	/**
	 * A leaf schema for AB_MCP_Sync_Canon::value() that notes every whole
	 * number as a possible reference and leaves the value as it is.
	 *
	 * @param array  $acc Accumulator.
	 * @param string $at  Where the value stands.
	 * @return callable
	 */
	public static function possible_leaf( array &$acc, $at ) {
		return static function ( $value, $path ) use ( &$acc, $at ) {
			self::note_possible( $acc, $value, '' === $path ? $at : $at . '.' . $path );
			return null;
		};
	}

	/**
	 * The possible references of an object that may point to an object in
	 * the scope whose live id differs (decision 12): each number is asked in
	 * both ID spaces.
	 *
	 * @param array $possible Possible references (value, at).
	 * @param array $map      space (post, term) => array( staging id =>
	 *                        live id, or null where the object has none yet ):
	 *                        the objects in the scope.
	 * @return array<int,array{value:int,at:string,space:string,live:int|null}>
	 */
	public static function possible_hits( array $possible, array $map ) {
		$hits = array();
		foreach ( $possible as $p ) {
			$n = (int) $p['value'];
			foreach ( array( 'post', 'term' ) as $space ) {
				if ( ! isset( $map[ $space ] ) || ! is_array( $map[ $space ] ) || ! array_key_exists( $n, $map[ $space ] ) ) {
					continue;
				}
				$live = null === $map[ $space ][ $n ] ? null : (int) $map[ $space ][ $n ];
				if ( $live !== $n ) {
					$hits[] = array(
						'value' => $n,
						'at'    => (string) $p['at'],
						'space' => $space,
						'live'  => $live,
					);
				}
			}
		}
		return $hits;
	}

	/**
	 * The result of AB_MCP_Sync_Canon::finish() with the lock of its possible
	 * references, where possible_hits() finds any.
	 *
	 * @param array $result Result of one object (on the staging side).
	 * @param array $map    The map of possible_hits().
	 * @return array The result; 'possible_hits' added.
	 */
	public static function lock_possible( array $result, array $map ) {
		$hits                    = self::possible_hits( $result['possible'], $map );
		$result['possible_hits'] = $hits;
		if ( array() !== $hits ) {
			$acc = array( 'locks' => $result['locks'] );
			AB_MCP_Sync_Canon::lock( $acc, $result['kind'], 'possible_reference', $hits[0]['at'] );
			$result['locks'] = $acc['locks'];
		}
		return $result;
	}

	/* ========================================================== rewrite */

	/**
	 * What a rewrite puts in: the ids of the other side and its addresses.
	 *
	 * @param array $map       space (post, term) => array( id here => id
	 *                         there ); user => array( user id here => user
	 *                         id there ).
	 * @param array       $addresses address here => address there (home =>
	 *                               home, siteurl => siteurl). Here is the
	 *                               staging copy, there the live site, for
	 *                               the mail addresses at the domain of the
	 *                               copy as well (AB_MCP_Sync_Canon::
	 *                               mail_rule(), of the first pair that has
	 *                               one).
	 * @param array|null  $routes    The rewrite rules of the site whose
	 *                               content is rewritten (AB_MCP_Sync_Urls::
	 *                               routes() there); null, the default,
	 *                               where they are not known
	 *                               (AB_MCP_Sync_Canon::context()).
	 * @return array
	 */
	public static function plan( array $map, array $addresses, $routes = null ) {
		$subs  = array();
		$pairs = array();
		$mail  = null;
		foreach ( $addresses as $from => $to ) {
			$mail = $mail ?? AB_MCP_Sync_Canon::mail_rule( $from, $to );
			$from = rtrim( trim( (string) $from ), '/' );
			$to   = rtrim( trim( (string) $to ), '/' );
			if ( '' === $from || '' === $to ) {
				continue;
			}
			$pairs[ $from ] = $to;
			// Without the scheme as well: the host of "//host/…" is replaced.
			if ( preg_match( '#^https?:(//.+)#i', $from, $f ) && preg_match( '#^https?:(//.+)#i', $to, $t ) ) {
				$pairs[ $f[1] ] = $t[1];
			}
		}
		foreach ( $pairs as $from => $to ) {
			foreach ( AB_MCP_Replace_Engine::FORMS as $form ) {
				$needle = AB_MCP_Replace_Engine::encode( $form, $from );
				if ( '' !== $needle && ! isset( $subs[ $needle ] ) ) {
					$subs[ $needle ] = AB_MCP_Replace_Engine::encode( $form, $to );
				}
			}
		}
		$ctx             = AB_MCP_Sync_Canon::context(
			array_keys( $addresses ),
			static function () {
				return false;
			},
			$routes
		);
		// From the root, an address is rewritten only where both sides share it.
		$ctx['one_root'] = count( array_unique( array_column( AB_MCP_Sync_Canon::context( array_merge( array_keys( $addresses ), array_values( $addresses ) ) )['sites'], 'path' ) ) ) <= 1;
		$ctx['subs']    = $subs;
		$ctx['map']     = $map;
		$ctx['missing'] = array();
		$ctx['mail']    = $mail;
		$ctx['there']   = AB_MCP_Sync_Canon::context( array_values( $addresses ) )['sites'];
		return $ctx;
	}

	/**
	 * Post content with its references put into the ID space of the other
	 * side and its addresses replaced. Content without anything to change
	 * comes back byte for byte; otherwise as serialize_blocks() writes the
	 * tree.
	 *
	 * @param string $raw  Content.
	 * @param array  $plan plan().
	 * @return array{content:string,changed:bool,missing:array} missing: the
	 *               references without a counterpart; a caller writes nothing
	 *               while there are any.
	 */
	public static function rewrite_content( $raw, array $plan ) {
		$raw             = (string) $raw;
		$plan['missing'] = array();
		if ( null !== self::across_blocks( $raw ) ) {
			$plan['missing'][] = array(
				'space' => 'spelling',
				'id'    => 0,
			);
		}
		$parser          = new WP_Block_Parser();
		$blocks          = $parser->parse( $raw );
		$changed         = false;
		$blocks          = self::rewrite_blocks( $blocks, $plan, $changed, 0 );
		return array(
			'content' => $changed ? serialize_blocks( $blocks ) : $raw,
			'changed' => $changed,
			'missing' => $plan['missing'],
		);
	}

	/**
	 * A text with its addresses, and the mail addresses at the domain of the
	 * staging copy, replaced and the given cuts rewritten.
	 *
	 * @param string $text    Text.
	 * @param array  $plan    plan(), with 'missing' collected.
	 * @param array  $cuts    Ref cuts: at, len, space, id.
	 * @param bool   $changed Set when anything changed.
	 * @param bool   $whole   The whole text is an address.
	 * @param bool   $css     The text is CSS (the value of a key css).
	 * @return string
	 */
	public static function rewrite_text( $text, array &$plan, array $cuts, &$changed, $whole = false, $css = false ) {
		$text      = (string) $text;
		$all       = array();
		$addresses = AB_MCP_Sync_Canon::address_cuts( $text, $plan );
		foreach ( $addresses as $cut ) {
			$hit = substr( $text, $cut['at'], $cut['len'] );
			if ( isset( $plan['subs'][ $hit ] ) ) {
				$all[] = array( 'at' => $cut['at'], 'len' => $cut['len'], 'with' => $plan['subs'][ $hit ] );
			}
		}
		$all = array_merge( $all, AB_MCP_Sync_Canon::mail_cuts( $text, $plan ) );
		// The ids the sites' addresses name (AB_MCP_Sync_Urls), in their safe
		// forms; every other form writes nothing. Stored JSON is written whole
		// (json_rewrite()), nothing inside it one by one.
		$json = array();
		foreach ( AB_MCP_Sync_Urls::ids( $text, $css ? array( 'css' => true ) + $plan : $plan, $addresses, $whole ) as $query ) {
			if ( isset( $query['json'] ) ) {
				// Written back as it is stored: as it is, or as esc_attr()
				// writes it in an attribute (AB_MCP_Sync_Urls::json_attribute()).
				$with   = self::json_rewrite( $query['json'], $plan );
				$json[] = array( 'at' => $query['at'], 'len' => $query['len'], 'with' => isset( $query['esc'] ) && 'attr' === $query['esc'] ? htmlspecialchars( $with, ENT_QUOTES, 'UTF-8', false ) : $with );
				continue;
			}
			// The value of a query variable that is an address (Codex, round
			// 23, A-1): decoded, rewritten as one address (its host and its
			// ids), written back in the encoding it is stored in.
			if ( isset( $query['enc'] ) ) {
				$with   = self::rewrite_text( $query['enc']['text'], $plan, array(), $changed, $query['enc']['whole'] );
				$json[] = array( 'at' => $query['at'], 'len' => $query['len'], 'with' => 'plain' === $query['enc']['encoder'] ? $with : call_user_func( $query['enc']['encoder'], $with ) );
				continue;
			}
			if ( null === $query['id'] ) {
				$plan['missing'][] = array(
					'space' => 'spelling',
					'id'    => 0,
				);
				continue;
			}
			$id = self::mapped_id( $plan, $query['space'], $query['id'] );
			if ( null !== $id ) {
				$all[] = array( 'at' => $query['at'], 'len' => $query['len'], 'with' => (string) $id );
			}
		}
		foreach ( $cuts as $cut ) {
			$id = self::mapped_id( $plan, $cut['space'], $cut['id'] );
			if ( null !== $id ) {
				$all[] = array( 'at' => $cut['at'], 'len' => $cut['len'], 'with' => (string) $id );
			}
		}
		$all = array_merge( $all, $json );
		if ( array() === $all ) {
			return $text;
		}
		// Of two that overlap the one AB_MCP_Sync_Canon::text() takes: the
		// first, at one place the longer. So a span of $json goes whole, and
		// nothing inside it one by one.
		usort(
			$all,
			static function ( $a, $b ) {
				return array( $a['at'], $b['len'] ) <=> array( $b['at'], $a['len'] );
			}
		);
		$out = '';
		$pos = 0;
		foreach ( $all as $cut ) {
			if ( $cut['at'] < $pos ) {
				continue;
			}
			$changed = $changed || substr( $text, $cut['at'], $cut['len'] ) !== $cut['with'];
			$out    .= substr( $text, $pos, $cut['at'] - $pos ) . $cut['with'];
			$pos     = $cut['at'] + $cut['len'];
		}
		return $out . substr( $text, $pos );
	}

	/**
	 * The id of the other side, or null (noted in $plan['missing']).
	 *
	 * @param array  $plan  plan().
	 * @param string $space post, term or user.
	 * @param int    $id    Id here.
	 * @return int|null
	 */
	public static function mapped_id( array &$plan, $space, $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return $id;
		}
		if ( isset( $plan['map'][ $space ][ $id ] ) && (int) $plan['map'][ $space ][ $id ] > 0 ) {
			return (int) $plan['map'][ $space ][ $id ];
		}
		$plan['missing'][] = array(
			'space' => (string) $space,
			'id'    => $id,
		);
		return null;
	}

	/**
	 * A stored value (meta, option, a widget's settings) with its addresses
	 * replaced and, through $leaf, its references of a schema: unpacked where
	 * it is serialized and serialized again only where something changed. A
	 * value that does not unpack is not rewritten (noted as missing space
	 * value): its bytes cannot be changed without breaking it.
	 *
	 * @param string        $raw     As stored.
	 * @param array         $plan    plan(), collecting missing.
	 * @param bool          $changed Set when anything changed.
	 * @param callable|null $leaf    function( $value, string $path, array &$plan, bool &$changed ): mixed|null,
	 *                               the new leaf for a reference; null for
	 *                               the generic rule (addresses only).
	 * @return string
	 */
	public static function rewrite_value( $raw, array &$plan, &$changed, $leaf = null ) {
		$raw = (string) $raw;
		if ( ! is_serialized( $raw ) ) {
			if ( null !== $leaf ) {
				$hit = call_user_func_array( $leaf, array( $raw, '', &$plan, &$changed ) );
				if ( null !== $hit ) {
					return (string) $hit;
				}
			}
			return self::rewrite_text( $raw, $plan, array(), $changed );
		}
		$read = AB_MCP_Sync_Canon::unserialized( $raw );
		if ( ! $read['ok'] ) {
			$plan['missing'][] = array(
				'space' => 'value',
				'id'    => 0,
			);
			return $raw;
		}
		$mine = false;
		$new  = self::rewrite_structure( $read['value'], '', $plan, $mine, $leaf, 0 );
		if ( ! $mine ) {
			return $raw;
		}
		$changed = true;
		return serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the form maybe_serialize() stores.
	}

	/**
	 * A value already unpacked (the settings of a widget instance), rewritten
	 * as rewrite_value() does inside a serialized one.
	 *
	 * @param mixed         $value   Value.
	 * @param string        $path    Path of $value ('' at the top).
	 * @param array         $plan    plan().
	 * @param bool          $changed Set when anything changed.
	 * @param callable|null $leaf    See rewrite_value().
	 * @param int           $depth   Depth.
	 * @return mixed
	 */
	public static function rewrite_structure( $value, $path, array &$plan, &$changed, $leaf = null, $depth = 0 ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			$plan['missing'][] = array(
				'space' => 'value',
				'id'    => 0,
			);
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::rewrite_structure( $item, '' === $path ? (string) $key : $path . '.' . $key, $plan, $changed, $leaf, $depth + 1 );
			}
			return $value;
		}
		if ( null !== $leaf ) {
			$hit = call_user_func_array( $leaf, array( $value, $path, &$plan, &$changed ) );
			if ( null !== $hit ) {
				return $hit;
			}
		}
		if ( is_string( $value ) ) {
			return is_serialized( $value ) ? self::rewrite_value( $value, $plan, $changed, $leaf ) : self::rewrite_text( $value, $plan, array(), $changed, false, self::is_css( (string) $path ) );
		}
		return $value;
	}

	/**
	 * A core option with its schema (AB_MCP_Sync_Option_Schema::CORE): a
	 * reference or a list of them in the ID space of the other side, the
	 * addresses of a text replaced.
	 *
	 * @param array  $schema  Entry of CORE.
	 * @param string $raw     As stored.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return string
	 */
	public static function rewrite_option( array $schema, $raw, array &$plan, &$changed ) {
		$raw = (string) $raw;
		if ( 'ref' === $schema['type'] ) {
			return (string) self::rewrite_id( $schema['space'], $raw, $plan, $changed );
		}
		if ( 'refs' === $schema['type'] ) {
			$space = $schema['space'];
			return self::rewrite_value(
				$raw,
				$plan,
				$changed,
				static function ( $value, $path, &$plan, &$changed ) use ( $space ) {
					return '' === $path ? null : self::rewrite_id( $space, $value, $plan, $changed );
				}
			);
		}
		if ( in_array( $schema['type'], array( 'text', 'rewrite' ), true ) ) {
			return self::rewrite_value( $raw, $plan, $changed );
		}
		return $raw;
	}

	/**
	 * A meta row of a menu item by _menu_item_type (decision 12): the parent
	 * item, the object (post for post_type, term for taxonomy, the item
	 * itself for custom: its live id, or missing while it has none), the
	 * address of a custom link, the rest as a stored value.
	 *
	 * @param string   $key     Meta key.
	 * @param string   $raw     As stored.
	 * @param string   $type    _menu_item_type of the item.
	 * @param int|null $self    The live id of the item, null when it is new.
	 * @param array    $plan    plan().
	 * @param bool     $changed Set when anything changed.
	 * @return string
	 */
	public static function rewrite_menu_item_meta( $key, $raw, $type, $self, array &$plan, &$changed ) {
		$raw = (string) $raw;
		if ( '_menu_item_url' === $key ) {
			return self::rewrite_text( $raw, $plan, array(), $changed, true );
		}
		if ( '_menu_item_menu_item_parent' === $key ) {
			return (string) self::rewrite_id( 'post', $raw, $plan, $changed );
		}
		if ( '_menu_item_object_id' === $key ) {
			if ( 'post_type' === $type || 'taxonomy' === $type ) {
				return (string) self::rewrite_id( 'post_type' === $type ? 'post' : 'term', $raw, $plan, $changed );
			}
			if ( 'custom' === $type ) {
				if ( null === $self ) {
					$plan['missing'][] = array(
						'space' => 'self',
						'id'    => (int) $raw,
					);
					return $raw;
				}
				if ( (string) (int) $self !== $raw ) {
					$changed = true;
				}
				return (string) (int) $self;
			}
			return $raw;
		}
		return self::rewrite_value( $raw, $plan, $changed );
	}

	/**
	 * Menu positions (nav_menu_locations): each menu in the ID space of the
	 * other side.
	 *
	 * @param array $locations Location => menu term id.
	 * @param array $plan      plan().
	 * @param bool  $changed   Set when anything changed.
	 * @return array
	 */
	public static function rewrite_locations( array $locations, array &$plan, &$changed ) {
		foreach ( $locations as $location => $menu ) {
			$locations[ $location ] = self::rewrite_id( 'term', $menu, $plan, $changed );
		}
		return $locations;
	}

	/**
	 * The settings of a widget instance by WIDGETS: its references, its
	 * content as post content, the addresses of every text. Where the value
	 * still leads to the staging copy this site made of itself after that
	 * (leads_to_own_copy()), missing says so, as rewrite_theme() does.
	 *
	 * @param string $base     Widget base.
	 * @param array  $settings Settings.
	 * @param array  $plan     plan().
	 * @param bool   $changed  Set when anything changed.
	 * @return array
	 */
	public static function rewrite_widget( $base, array $settings, array &$plan, &$changed ) {
		$schema = self::of( self::WIDGETS, $base );
		$new    = self::rewrite_structure(
			$settings,
			'',
			$plan,
			$changed,
			static function ( $value, $path, &$plan, &$changed ) use ( $schema ) {
				$type = isset( $schema[ explode( '.', (string) $path )[0] ] ) ? $schema[ explode( '.', (string) $path )[0] ] : '';
				if ( 'post' === $type || 'term' === $type || 'post_list' === $type ) {
					return self::rewrite_id( 'term' === $type ? 'term' : 'post', $value, $plan, $changed );
				}
				if ( 'post_text' === $type && is_string( $value ) ) {
					// As wp_list_pages() reads it: wp_parse_id_list().
					return self::rewrite_text( $value, $plan, self::id_cuts( $value, '/[\s,]+/', 'post', $plan ), $changed );
				}
				if ( 'content' === $type && is_string( $value ) ) {
					$out             = self::rewrite_content( $value, $plan );
					$plan['missing'] = array_merge( $plan['missing'], $out['missing'] );
					$changed         = $changed || $out['changed'];
					return $out['content'];
				}
				return null;
			}
		);
		if ( self::leads_to_own_copy( $new, $plan ) ) {
			self::miss( $plan, 'address' );
		}
		return $new;
	}

	/* ============================================= settings of a theme */

	/**
	 * A setting of a theme as this site writes it: the addresses of the copy
	 * are those of this site, the numbers of THEME_IMAGES and THEME_POSTS and
	 * the ids an address names go through their pairs, a text with a tag, a block or a
	 * shortcode is the content of a text widget, with the locks of one. The
	 * address of an image goes only where its pair has exactly that file
	 * here, a number by theme_number(). Where anything has no counterpart, or the value still names the
	 * copy after all that (names_copy()), missing says so, and a caller
	 * writes nothing.
	 *
	 * @param string $row   The option that holds the setting.
	 * @param string $key   The setting; of a row that is one as a whole the name of the row.
	 * @param mixed  $value Its value, unpacked (AB_MCP_Sync_Canon::unserialized()).
	 * @param array  $refs  The references of its line in the package (refs).
	 * @param array  $hits  AB_MCP_Sync_Field_Refs::hits(), as the plan kept it (numbers).
	 * @param array  $plan  plan(), with map and addresses of the copy and of this site.
	 * @return array{value:mixed,changed:bool,missing:array,images:array<int,int>}
	 *               missing: space and id, as rewrite_content() names them, and
	 *               number for one nobody knows that names something else here,
	 *               address where it still names the copy, unread where a row
	 *               could not be read; images: id on the copy => id here.
	 */
	public static function rewrite_theme( $row, $key, $value, array $refs, array $hits, array $plan ) {
		require_once __DIR__ . '/class-sync-field-refs.php';
		$plan['missing'] = array();
		$plan['images']  = array();
		$plan['hits']    = $hits;
		$plan['named']   = array();
		foreach ( $refs as $ref ) {
			if ( is_array( $ref ) && 'post' === ( $ref['space'] ?? '' ) && isset( $ref['at'], $ref['id'] ) ) {
				$plan['named'][ (string) $ref['at'] ][] = (int) $ref['id'];
			}
		}
		$changed = false;
		$new     = self::theme_value( (string) $row, (string) $key, $value, $plan, $changed, 0, 0 );
		if ( self::names_copy( $new, $plan ) || self::leads_to_own_copy( $new, $plan ) ) {
			self::miss( $plan, 'address' );
		}
		return array(
			'value'   => $new,
			'changed' => $changed,
			'missing' => array_values( array_unique( $plan['missing'], SORT_REGULAR ) ),
			'images'  => $plan['images'],
		);
	}

	/**
	 * The numbers in the texts of a setting of a theme that are content
	 * (theme_content()) and that no schema knows: what the plan asks the copy
	 * for beside the numbers of the fields (AB_MCP_Sync_Field_Refs::hits()).
	 *
	 * @param mixed $value The setting, unpacked.
	 * @return int[]
	 */
	public static function theme_numbers( $value ) {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			$read  = AB_MCP_Sync_Canon::unserialized( $value );
			$value = $read['ok'] ? $read['value'] : null;
		}
		$json  = is_string( $value ) ? AB_MCP_Sync_Canon::json_text( $value ) : null;
		$value = is_array( $json ) ? $json : $value;
		$out   = array();
		foreach ( is_array( $value ) ? $value : array() as $one ) {
			$out = array_merge( $out, self::theme_numbers( $one ) );
		}
		if ( self::theme_content( $value ) ) {
			$acc = AB_MCP_Sync_Canon::acc();
			self::content( $value, self::plan( array(), array() ), $acc, 'widget_area', '' );
			$out = array_merge( array_column( $acc['possible'], 'value' ), self::form_ids( $acc['refs'] ) );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a reference is the number by which a shortcode or a block of
	 * WPForms names its form.
	 *
	 * @param mixed $at Where it stands.
	 * @return bool
	 */
	public static function names_form( $at ) {
		return is_string( $at ) && 1 === preg_match( '#(?:shortcode:wpforms\.id|wpforms/form-selector\.formId)\z#', $at );
	}

	/**
	 * The forms references name so (names_form()).
	 *
	 * @param array[] $refs References as the readers note them.
	 * @return int[]
	 */
	private static function form_ids( array $refs ) {
		return array_map( 'intval', array_column( array_filter( $refs, static fn( array $ref ): bool => self::names_form( $ref['at'] ?? null ) ), 'id' ) );
	}

	/**
	 * Whether a text of a setting of a theme is read as content: it holds a
	 * tag, a block or a shortcode, and is no JSON.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function theme_content( $value ) {
		return is_string( $value ) && false !== strpbrk( $value, '<[' ) && ! is_serialized( $value ) && ! is_array( AB_MCP_Sync_Canon::json_text( $value ) );
	}

	/**
	 * Note what has no counterpart.
	 *
	 * @param array  $plan  plan().
	 * @param string $space post, term, number, spelling, value, address or unread.
	 * @param int    $id    Id on the copy, 0 for none.
	 */
	private static function miss( array &$plan, $space, $id = 0 ) {
		$plan['missing'][] = array(
			'space' => $space,
			'id'    => (int) $id,
		);
	}

	/**
	 * One value of a setting of a theme (rewrite_theme()), by its place: also
	 * in a value packed in a text, whose places count on
	 * (AB_MCP_Sync_Canon::structure()).
	 *
	 * @param string $row     The option.
	 * @param string $at      The setting and the path in it.
	 * @param mixed  $value   Value.
	 * @param array  $plan    plan() with images, hits and named.
	 * @param bool   $changed Set when anything changed.
	 * @param int    $depth   Depth.
	 * @param int    $layer   Texts unpacked above.
	 * @return mixed
	 */
	private static function theme_value( $row, $at, $value, array &$plan, &$changed, $depth, $layer ) {
		if ( is_object( $value ) || $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			self::miss( $plan, 'value' );
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $one ) {
				$value[ $key ] = self::theme_value( $row, $at . '.' . $key, $one, $plan, $changed, $depth + 1, $layer );
			}
			return $value;
		}
		if ( is_string( $value ) && is_serialized( $value ) ) {
			$read = AB_MCP_Sync_Canon::unserialized( $value );
			if ( ! $read['ok'] || $layer >= AB_MCP_Sync_Canon::MAX_LAYERS ) {
				self::miss( $plan, 'value' );
				return $value;
			}
			$mine    = false;
			$new     = self::theme_value( $row, $at, $read['value'], $plan, $mine, $depth + 1, $layer + 1 );
			$changed = $changed || $mine;
			return $mine ? serialize( $new ) : $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the form it had.
		}
		// A text that begins as a number does is read as one (absint()); an address never does.
		$target = self::theme_target( $row, $at );
		if ( null !== $target && ( ! is_string( $value ) || 1 === preg_match( '/^\s*[+-]?\.?\d/', $value ) ) ) {
			return self::theme_id( $row, $at, $value, $target['space'], $plan, $changed );
		}
		if ( self::theme_content( $value ) ) {
			return self::theme_text( $at, $value, $plan, $changed );
		}
		// A JSON text is written as one text, its addresses alone: what a place in it asks for beyond that stays.
		$json = is_string( $value ) ? AB_MCP_Sync_Canon::json_text( $value ) : null;
		if ( null !== $json && false !== $json && self::theme_json_stays( $row, $at, $json, $plan, $depth + 1, $layer + 1 ) ) {
			self::miss( $plan, 'value' );
			return $value;
		}
		// The numbers nobody knows, also those in a JSON text by their places there: a measure names nothing.
		$acc = AB_MCP_Sync_Canon::acc();
		self::note_possible( $acc, $value, $at );
		if ( array() !== $acc['deep'] ) {
			self::miss( $plan, 'value' );
		}
		self::theme_stays( array_column( array_filter( $acc['possible'], static fn( $one ): bool => ! self::theme_measure( $one['at'] ) ), 'value' ), $plan );
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$mine    = false;
		$new     = self::rewrite_text( $value, $plan, array(), $mine, 1 === preg_match( '#^(?:https?:)?/[^\s<>"\']*\z#i', $value ), self::is_css( $at ) );
		$changed = $changed || $mine;
		self::theme_files( $at, $new, $mine, $plan );
		return $new;
	}

	/**
	 * Whether a JSON text holds something that would be written otherwise by
	 * itself than as a part of that text (theme_value()): content with a
	 * reference, a packed text whose lengths change, a number a table knows.
	 *
	 * @param string $row   The option.
	 * @param string $at    The setting and the path in it.
	 * @param mixed  $value The text decoded, or a value in it.
	 * @param array  $plan  plan() with images, hits and named; nothing is noted in it.
	 * @param int    $depth Depth.
	 * @param int    $layer Texts unpacked above.
	 * @return bool
	 */
	private static function theme_json_stays( $row, $at, $value, array $plan, $depth, $layer ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $one ) {
				if ( self::theme_json_stays( $row, $at . '.' . $key, $one, $plan, $depth + 1, $layer ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! self::theme_content( $value ) && ( ! is_string( $value ) || ! is_serialized( $value ) ) && null === self::theme_target( $row, $at ) ) {
			$json = is_string( $value ) ? AB_MCP_Sync_Canon::json_text( $value ) : null;
			return is_array( $json ) && self::theme_json_stays( $row, $at, $json, $plan, $depth + 1, $layer + 1 );
		}
		$plan['missing'] = array();
		$none            = false;
		$own             = self::theme_value( $row, $at, $value, $plan, $none, $depth, $layer );
		return array() !== $plan['missing'] || $own !== ( is_string( $value ) ? self::rewrite_text( $value, $plan, array(), $none ) : $value );
	}

	/**
	 * What the number of a setting of a theme names by THEME_IMAGES and
	 * THEME_POSTS, as AB_MCP_Sync_Field_Refs::here() asks for it.
	 *
	 * @param string $row The option that holds the setting.
	 * @param string $at  The setting, and after it the path in its value.
	 * @return array{space:string,type?:string,types?:string[]}|null Null where no table knows the place.
	 */
	private static function theme_target( $row, $at ) {
		if ( self::theme_image( $row, $at ) ) {
			return array(
				'space' => 'post',
				'types' => array( 'attachment' ),
			);
		}
		$kinds = self::THEME_POSTS[ 0 === strpos( $row, 'theme_mods_' ) ? 'theme_mods_*' : $row ][ $at ] ?? null;
		if ( null === $kinds ) {
			return null;
		}
		return is_array( $kinds ) ? array(
			'space' => 'post',
			'types' => $kinds,
		) : array(
			'space' => 'term',
			'type'  => $kinds,
		);
	}

	/**
	 * Whether a number is a measure by the name of its setting or of a field
	 * in it: one of THEME_MEASURES as a word and none of THEME_NAMES, in the
	 * singular or the plural. A side (top, right, bottom, left) is one only
	 * below such a name, never by itself.
	 *
	 * @param string $at The setting, and after it the path in its value.
	 * @return bool
	 */
	public static function theme_measure( $at ) {
		$words = preg_split( '/[^a-z]+/', strtolower( (string) preg_replace( '/(?<=[a-z0-9])(?=[A-Z])/', '-', $at ) ) );
		$words = array_merge( $words, array_map( static fn( $word ): string => rtrim( $word, 's' ), $words ) );
		return array() !== array_intersect( self::THEME_MEASURES, $words ) && array() === array_intersect( self::THEME_NAMES, $words );
	}

	/**
	 * What a number in a setting of a theme is. By the tables first, whatever
	 * the name says: a template is no measure.
	 *
	 * @param string $row   The option that holds the setting.
	 * @param string $at    The setting, and after it the path in its value, with dots.
	 * @param mixed  $value The value there.
	 * @param array  $map   space => id on the copy => id here.
	 * @return array{is:string,id:int} is: none (no number, or 0), measure,
	 *               mapped (id: here, an object of the right kind), unmapped
	 *               (id: on the copy, 0 where its spelling is none), unknown
	 *               (AB_MCP_Sync_Field_Refs::stays() says whether it goes), or
	 *               unread where the row here could not be read.
	 */
	public static function theme_number( $row, $at, $value, array $map ) {
		require_once __DIR__ . '/class-sync-field-refs.php';
		$is     = static fn( $what, $id = 0 ): array => array(
			'is' => $what,
			'id' => (int) $id,
		);
		$target = self::theme_target( (string) $row, (string) $at );
		if ( null === $target ) {
			return $is( array() === self::numbers( $value ) ? 'none' : ( self::theme_measure( $at ) ? 'measure' : 'unknown' ) );
		}
		$id = AB_MCP_Sync_Canon::id_spelling( $value );
		if ( 0 === $id ) {
			return $is( 'none' );
		}
		$live = (int) ( $map[ $target['space'] ][ (int) $id ] ?? 0 );
		$here = $live > 0 ? AB_MCP_Sync_Field_Refs::here( $target, $live ) : false;
		if ( null === $here ) {
			return $is( 'unread' );
		}
		return $here ? $is( 'mapped', $live ) : $is( 'unmapped', $id );
	}

	/**
	 * The number of an image, a template, a page or a menu: that of its
	 * counterpart here. One that names nothing on the copy any more goes
	 * nowhere, whatever its pair still says: an image the line of the copy
	 * does not name as a reference, another object its whole list does not
	 * hold.
	 *
	 * @param string $row     The option.
	 * @param string $at      The setting and the path in it.
	 * @param mixed  $value   The number.
	 * @param string $space   post or term.
	 * @param array  $plan    plan() with images, hits and named.
	 * @param bool   $changed Set when anything changed.
	 * @return mixed
	 */
	private static function theme_id( $row, $at, $value, $space, array &$plan, &$changed ) {
		$is    = self::theme_number( $row, $at, $value, $plan['map'] );
		$id    = (int) AB_MCP_Sync_Canon::id_spelling( $value );
		$image = self::theme_image( $row, $at );
		if ( 'none' === $is['is'] ) {
			return $value;
		}
		if ( 'unread' === $is['is'] || 0 === $id ) {
			self::miss( $plan, 0 === $id ? 'spelling' : 'unread' );
			return $value;
		}
		$gone = $image ? ! in_array( $id, $plan['named'][ 'theme_mod:' . $at ] ?? array(), true ) : ! empty( $plan['hits']['whole'] ) && ! isset( $plan['hits']['at'][ $space ][ $id ] );
		if ( $gone || 'mapped' !== $is['is'] ) {
			self::miss( $plan, $space, $id );
			return $value;
		}
		if ( $image ) {
			$plan['images'][ $id ] = $is['id'];
		}
		$new     = is_string( $value ) ? (string) $is['id'] : $is['id'];
		$changed = $changed || $new !== $value;
		return $new;
	}

	/**
	 * A text that is content, as rewrite_widget() writes that of a text
	 * widget. The locks the copy sets on such a widget are asked here, since
	 * the line of a setting has none for its texts: a spelling that is not
	 * rewritten, and a number nobody knows that names an object there
	 * (AB_MCP_Sync_Field_Refs::stays()). An image it names by its address is
	 * asked as one in a rule of CSS is (theme_files()).
	 *
	 * @param string $at      The setting and the path in it.
	 * @param string $text    Text.
	 * @param array  $plan    plan() with images, hits and named.
	 * @param bool   $changed Set when anything changed.
	 * @return string
	 */
	private static function theme_text( $at, $text, array &$plan, &$changed ) {
		$acc = AB_MCP_Sync_Canon::acc();
		self::content( $text, $plan, $acc, 'widget_area', '' );
		if ( array() !== $acc['locks'] || array() !== $acc['spelling'] || array() !== $acc['deep'] ) {
			self::miss( $plan, 'spelling' );
		}
		// A form of WPForms without a pair is named by a number nobody rewrites, as any other.
		$forms = array_diff( self::form_ids( $acc['refs'] ), array_keys( $plan['map']['post'] ?? array() ) );
		self::theme_stays( array_merge( array_column( $acc['possible'], 'value' ), $forms ), $plan );
		$own                = $plan;
		$own['map']['post'] = ( $plan['map']['post'] ?? array() ) + array_combine( $forms, $forms );
		$out                = self::rewrite_content( $text, $own );
		$plan['missing'] = array_merge( $plan['missing'], $out['missing'] );
		$changed         = $changed || $out['changed'];
		self::theme_files( $at, $out['content'], $out['changed'], $plan, true );
		return $out['content'];
	}

	/**
	 * Note the numbers nobody knows that name another object here than on the
	 * copy, or none (AB_MCP_Sync_Field_Refs::stays()), as space number: since
	 * nobody rewrites them, no pair the same click still makes brings them.
	 *
	 * @param int[] $numbers Numbers.
	 * @param array $plan    plan() with hits.
	 */
	private static function theme_stays( array $numbers, array &$plan ) {
		$stays = array() === $numbers ? array() : AB_MCP_Sync_Field_Refs::stays( implode( ',', array_unique( $numbers ) ), $plan['hits'], $plan['map'] );
		if ( null === $stays ) {
			self::miss( $plan, 'unread' );
		}
		foreach ( (array) $stays as $one ) {
			self::miss( $plan, 'number', $one['id'] );
		}
	}

	/**
	 * Whether the images a text names by their addresses are here: the one the
	 * text is the address of by its pair, with exactly that file; one inside a
	 * text (a rule of CSS, a content) by its file, which must be that of a
	 * counterpart, or of a size of it.
	 *
	 * @param string $at      The setting and the path in it.
	 * @param string $text    The text, rewritten.
	 * @param bool   $mine    Whether the rewrite changed it.
	 * @param array  $plan    plan() with images and named.
	 * @param bool   $content Whether it is a content (theme_text()), which is never an address as a whole.
	 */
	private static function theme_files( $at, $text, $mine, array &$plan, $content = false ) {
		$text  = str_replace( '\\/', '/', $text );
		$named = $content ? array() : $plan['named'][ 'theme_mod:' . $at ] ?? array();
		// From the root of a site, nobody rewrites it: it names the file here, which may be another one.
		$root = 1 === preg_match( '#(?<![A-Za-z0-9_.~/%:=-])/(?!/)[^?\#\s"\'()<>]*\.(?!php\b)[a-z0-9]{2,5}\b#i', $text );
		// One of no site of the plan names an image of the copy only where its line says so (uploads both sites share).
		if ( array() === $named && ! $mine && ! $root ) {
			return;
		}
		$uploads = AB_MCP_Sync_Rows::uploads_url();
		$folder  = self::upload_path( $uploads );
		if ( $root && '' !== $folder ) {
			$text = (string) preg_replace_callback( '#(?<![A-Za-z0-9_.~/%:=-])' . preg_quote( $folder, '#' ) . '#', static fn(): string => $uploads . '/', $text );
		}
		// A page is no file: an address with a number names it (rewrite_text()).
		$whole = ! $content && 1 === preg_match( '#^(?:https?://[^/?\#\s]+)?/(?!/)[^?\#\s]*\.(?!php\b)[a-z0-9]{2,5}(?:[?\#]\S*)?\z#i', $text );
		if ( null === $uploads ) {
			// Where they are is not known: a file may be one of them, an address of a page is none.
			if ( $whole || 1 === preg_match( '#\.(?:jpe?g|png|gif|webp|avif|svg|ico)\b#i', $text ) ) {
				self::miss( $plan, 'unread' );
			}
			return;
		}
		$file = $content ? '' : self::upload_file( $text, $uploads );
		if ( '' !== $file || ( $whole && array() !== $named ) ) {
			$id   = $named[0] ?? 0;
			$here = $id > 0 ? self::mapped_id( $plan, 'post', $id ) : null;
			if ( null === $here ) {
				if ( 0 === $id ) {
					self::miss( $plan, 'post' );
				}
				return;
			}
			$found = '' === $file ? array() : AB_MCP_Sync_Rows::attachments_of( $file );
			if ( array( $here ) !== $found ) {
				self::miss( $plan, null === $found ? 'unread' : 'post', null === $found ? 0 : $id );
			}
			$plan['images'][ $id ] = $here;
			return;
		}
		$base = preg_quote( (string) preg_replace( '#^https?:#i', '', $uploads ), '#' );
		preg_match_all( '#' . $base . '/([^?\#\s"\'()<>\\\\;,]+)#i', $text, $m );
		foreach ( array_unique( $m[1] ) as $one ) {
			$found = self::attachments_with( $one );
			$id    = 1 === count( (array) $found ) ? array_search( $found[0], array_map( 'intval', $plan['map']['post'] ?? array() ), true ) : false;
			if ( false === $id ) {
				self::miss( $plan, null === $found ? 'unread' : 'post' );
				continue;
			}
			$plan['images'][ (int) $id ] = $found[0];
		}
	}

	/**
	 * The attachments with a file: as their own, or else as one of the sizes
	 * WordPress made of it (photo-300x200.jpg, also of photo-scaled.jpg), which
	 * a text names as often.
	 *
	 * @param string $file Relative to the uploads.
	 * @return int[]|null As AB_MCP_Sync_Rows::attachments_of().
	 */
	private static function attachments_with( $file ) {
		$found = AB_MCP_Sync_Rows::attachments_of( $file );
		if ( array() !== $found || 1 !== preg_match( '/^(.+)-[0-9]+x[0-9]+(\.[a-z0-9]+)\z/i', $file, $m ) ) {
			return $found;
		}
		require_once __DIR__ . '/class-sync-media.php';
		foreach ( array( '', '-scaled' ) as $end ) {
			$of = AB_MCP_Sync_Rows::attachments_of( $m[1] . $end . $m[2] );
			if ( null === $of ) {
				return null;
			}
			foreach ( $of as $id ) {
				$list = AB_MCP_Sync_Media::list_here( $id );
				if ( null === $list ) {
					return null;
				}
				if ( in_array( $file, array_column( $list['files'], 'path' ), true ) ) {
					$found[] = $id;
				}
			}
		}
		return $found;
	}

	/**
	 * The file a text names where the whole text is its address under the
	 * uploads of a site, http and https alike or from the root of the site,
	 * whatever query or fragment stands behind it; '' for any other value, and
	 * where the uploads are not known.
	 *
	 * @param mixed       $value   A value of a setting.
	 * @param string|null $uploads The address of the uploads (AB_MCP_Sync_Rows::uploads_url()).
	 * @return string Relative to the uploads, byte for byte.
	 */
	public static function upload_file( $value, $uploads ) {
		$base = (string) preg_replace( '#^https?:#i', '', (string) $uploads ) . '/';
		$path = self::upload_path( $uploads );
		if ( '' !== $path && is_string( $value ) && 0 === strpos( $value, $path ) ) {
			return (string) preg_replace( '/[?#].*\z/s', '', substr( $value, strlen( $path ) ) );
		}
		if ( '/' === $base || ! is_string( $value ) || 1 !== preg_match( '#^https?:([^?\#]+)(?:[?\#].*)?\z#is', $value, $m ) || 0 !== strpos( $m[1], $base ) ) {
			return '';
		}
		return substr( $m[1], strlen( $base ) );
	}

	/**
	 * The folder of the uploads from the root of their host, with a slash at
	 * its end; '' where they are not known or have a host of their own.
	 *
	 * @param string|null $uploads The address of the uploads (AB_MCP_Sync_Rows::uploads_url()).
	 * @return string
	 */
	private static function upload_path( $uploads ) {
		$own = 1 === preg_match( '#^(?:https?:)?//([^/]+)#i', (string) home_url(), $home ) && 1 === preg_match( '#^(?:https?:)?//([^/]+)(/.+)\z#is', (string) $uploads, $m ) && 0 === strcasecmp( $home[1], $m[1] );
		return $own ? $m[2] . '/' : '';
	}

	/**
	 * Whether a value still names the staging copy, in a text or a key of it,
	 * however it is written (the slashes of JSON, an escape by its code, an
	 * entity, percent-encoded, once or more): its host with its port; where
	 * the copy lies in a folder, also that folder at the beginning of a path.
	 * Where this site has the same host, only the host with the folder and the
	 * folder count, never the host alone. The last barrier before a setting
	 * of a theme is written: what the rewrite does not know in a value cannot
	 * lead back to the copy.
	 *
	 * @param mixed $value The value, rewritten.
	 * @param array $plan  plan(): the addresses of the copy (sites) and of this site (there).
	 * @return bool
	 */
	public static function names_copy( $value, array $plan ) {
		return self::matches_any( $value, self::copy_patterns( $plan ) );
	}

	/**
	 * Whether a value this site is to write leads to the staging copy it made
	 * of itself (AB_MCP_Own_Copy), however it is written: its address, which is
	 * the host of this site with the folder of the copy, or that folder on the
	 * disk. What rewrote the value knows fewer ways to write an address than
	 * those the copy got its own in (AB_MCP_Own_Copy_Values). Never the folder
	 * alone in a path: a text may speak of /staging. False for every other
	 * staging site, and that is asked only where one lies in a folder of this
	 * host.
	 *
	 * @param mixed $value The value, rewritten.
	 * @param array $plan  plan().
	 * @return bool
	 */
	public static function leads_to_own_copy( $value, array $plan ) {
		$patterns = self::copy_patterns( $plan, false );
		if ( array() === $patterns ) {
			return false;
		}
		require_once dirname( __DIR__ ) . '/copy/class-own-copy.php';
		require_once dirname( __DIR__ ) . '/copy/class-own-copy-arrive.php';
		$order = AB_MCP_Own_Copy::state();
		if ( ! is_array( $order ) || true !== AB_MCP_Own_Copy_Arrive::is_partner( $order ) ) {
			return false;
		}
		foreach ( array_filter( array_unique( array( ABSPATH, (string) realpath( ABSPATH ) ) ) ) as $root ) {
			$patterns[] = self::disk_pattern( $root, $order['name'] );
		}
		return self::matches_any( $value, $patterns );
	}

	/**
	 * What names a folder of this site on the disk in a text: its whole path,
	 * not as the end of a longer one, and not as the beginning of another name.
	 *
	 * @param string $root The folder of this site (ABSPATH).
	 * @param string $name The folder in it.
	 * @return string
	 */
	private static function disk_pattern( $root, $name ) {
		$names = preg_split( '#[/\\\\]+#', $root, -1, PREG_SPLIT_NO_EMPTY );
		$begin = 1 === preg_match( '/^[a-z]:/i', $root ) ? '(?<![A-Za-z0-9])' : '(?<![A-Za-z0-9_~%/\\\\-])[/\\\\]+';
		// Where this site lies at the root of the disk, only what lies in the folder: a text may speak of /staging.
		$end = array() === $names ? '(?=[/\\\\]+wp-)' : '(?![A-Za-z0-9_~%-]|\.[A-Za-z0-9])';
		return '#' . $begin . implode( '[/\\\\]+', array_map( static fn( $one ): string => preg_quote( $one, '#' ), array_merge( $names, array( $name ) ) ) ) . $end . '#i';
	}

	/**
	 * What names the copy in a text (names_copy()).
	 *
	 * @param array $plan   plan().
	 * @param bool  $folder Also its folder alone, at the beginning of a path, and a host of its own; else only the host of this site with that folder, and not as a folder in the path of another address.
	 * @return string[]
	 */
	private static function copy_patterns( array $plan, $folder = true ) {
		$quote = static fn( $text ): string => preg_quote( (string) $text, '#' );
		// What ends a host, and a folder. With a name behind its dot it is another host, compared as a whole.
		$host_end = '(?![A-Za-z0-9-]|:\d|\.[A-Za-z0-9])';
		$path_end = '(?![A-Za-z0-9_~%-]|\.[A-Za-z0-9])';
		$path_of  = static fn( array $site ): string => rtrim( rawurldecode( $site['path'] ), '/' );
		$hosts    = array_unique( array_column( $plan['there'], 'host' ) );
		$paths    = array_filter( array_unique( array_map( $path_of, $plan['there'] ) ) );
		$no_host  = array() === $hosts ? '' : '(?!(?:' . implode( '|', array_map( $quote, $hosts ) ) . ')' . $host_end . ')';
		$out      = array();
		foreach ( $plan['sites'] as $site ) {
			$host    = (string) preg_replace( '/^.*@/', '', $site['host'] );
			$path    = $path_of( $site );
			// A folder of this site speaks against the copy where it is the same or lies in the one of the copy, never where it is above it.
			$own     = array_filter( $paths, static fn( $one ): bool => 0 === stripos( $one . '/', $path . '/' ) );
			$no_path = array() === $own ? '' : '(?!(?:' . implode( '|', array_map( $quote, $own ) ) . ')' . $path_end . ')';
			$port    = 1 === preg_match( '/:\d+\z/', $host ) ? '' : '(?::(?:80|443)(?!\d))?';
			if ( ! in_array( $site['host'], $hosts, true ) ) {
				if ( ! $folder ) {
					continue;
				}
				$out[] = '#(?<![A-Za-z0-9.-])' . $no_host . '(?:www\.)?' . $quote( $host ) . $port . $host_end . '#i';
			} elseif ( '' !== $path ) {
				// A single slash before it, as it is or with the ones JSON writes, is one of a path.
				$alone = $folder ? '' : '(?<![^/\\\\:]/)(?<![^/\\\\:]\\\\/)(?<![^/\\\\:]\\\\\\\\/)';
				$out[] = '#(?<![A-Za-z0-9.-])' . $alone . $quote( $host ) . $port . $no_path . $quote( $path ) . $path_end . '#i';
			}
			if ( '' !== $path && $folder ) {
				$out[] = '#(?<![A-Za-z0-9_.~/\\\\%-])' . $no_path . $quote( $path ) . $path_end . '#i';
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether a text or a key of a value matches one of some patterns, as it
	 * is or once its escapes are read, one after the other.
	 *
	 * @param mixed    $value    Value.
	 * @param string[] $patterns Patterns.
	 * @return bool
	 */
	private static function matches_any( $value, array $patterns ) {
		foreach ( is_array( $value ) || is_object( $value ) ? (array) $value : array() as $key => $one ) {
			if ( self::matches_any( (string) $key, $patterns ) || self::matches_any( $one, $patterns ) ) {
				return true;
			}
		}
		if ( ! is_string( $value ) ) {
			return false;
		}
		for ( $i = 0; $i <= AB_MCP_Sync_Canon::MAX_LAYERS; $i++ ) {
			foreach ( $patterns as $pattern ) {
				if ( 0 !== preg_match( $pattern, $value ) ) {
					return true; // Also where the engine gives up (false).
				}
			}
			$next = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$next = (string) preg_replace_callback( '/\\\\u00([0-7][0-9a-f])/i', static fn( $m ): string => chr( (int) hexdec( $m[1] ) ), $next );
			$next = rawurldecode( str_replace( array( '\\n', '\\r', '\\t', '\\' ), array( ' ', ' ', ' ', '' ), $next ) );
			if ( $next === $value ) {
				return false;
			}
			$value = $next;
		}
		return true;
	}

	/* ======================================================== the text */

	/**
	 * The references with a schema in a text of HTML: the tags with the class
	 * token or data-id of HTML for the block (AB_MCP_Sync_Html, the HTML API
	 * of the core), and the core shortcodes. Shortcodes of other tags, and
	 * attributes of core ones without a schema, give possible references.
	 *
	 * @param string $text  Text.
	 * @param string $block Block name; '' for classic content.
	 * @return array{cuts:array,tags:array,possible:array,shortcodes:array,deep:string[]}
	 *               cuts: the ids of shortcodes; tags: AB_MCP_Sync_Html::tags();
	 *               shortcodes: each shortcode with its attributes as
	 *               shortcode_parse_atts() reads them, named and by position;
	 *               deep: the places nested deeper than they are read;
	 *               spelling: the references stored in a spelling that is
	 *               not rewritten as the core reads it (shortcode_ref(),
	 *               image_spelling()).
	 */
	public static function text_refs( $text, $block ) {
		$text = (string) $text;
		$tags   = array();
		$unread = array();
		$html   = self::html_rules( $block );
		$api    = array() === $html ? false : self::html_api( $text, $html );
		if ( true === $api ) {
			$tags = AB_MCP_Sync_Html::tags( $text, $html );
		} elseif ( null === $api ) {
			// Where the HTML API would read and is not there: locked.
			$unread[] = 'tags';
		}
		$found = self::found();
		self::shortcodes( $text, 0, 0, $found );
		return array(
			'cuts'       => $found['cuts'],
			'tags'       => $tags,
			'possible'   => $found['possible'],
			'shortcodes' => $found['units'],
			'deep'       => $found['deep'],
			'spelling'   => array_merge( $found['spelling'], $unread, '~shortcodes' === $block || null === $api ? array() : self::image_spelling( $text, $tags ) ),
		);
	}

	/**
	 * What a text carries that code reads as fields of its own (decision 9):
	 * the attributes of each block, as the core's WP_Block_Parser reads
	 * them, and of each shortcode, in classic text and in the HTML of the
	 * blocks, as shortcode_parse_atts() reads them (named and by position).
	 * The walk of AB_MCP_Sync_Credentials goes on in them.
	 *
	 * @param string $text Text.
	 * @return array{items:array<int,array{at:string,value:array}>,deep:bool}
	 */
	public static function embedded( $text ) {
		$text = (string) $text;
		$out  = array(
			'items' => array(),
			'deep'  => false,
		);
		// The core's parser on every text, without a test of ours before
		// it: what it reads as a block (its comment delimiters in every
		// spelling it takes) is read here, the rest as freeform text.
		$parser = new WP_Block_Parser();
		self::embedded_blocks( $parser->parse( $text ), $out, 0 );
		return $out;
	}

	/**
	 * A text as do_blocks() joins it before do_shortcode() and the filters
	 * of the content read it: without its block delimiters (BLOCK_DELIMITER),
	 * with its joints (where a delimiter stood: at in the joined text, raw
	 * after the delimiter in the stored one).
	 *
	 * @param string $text Text.
	 * @return array{text:string,joints:array<int,array{at:int,raw:int}>}|null
	 *               Null where the pattern fails (a PCRE error).
	 */
	public static function joined( $text ) {
		$text = (string) $text;
		if ( false === preg_match_all( self::BLOCK_DELIMITER, $text, $d, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$out    = '';
		$joints = array();
		$pos    = 0;
		foreach ( $d[0] as $m ) {
			$out     .= substr( $text, $pos, $m[1] - $pos );
			$pos      = $m[1] + strlen( $m[0] );
			$joints[] = array(
				'at'  => strlen( $out ),
				'raw' => $pos,
			);
		}
		return array(
			'text'   => $out . substr( $text, $pos ),
			'joints' => $joints,
		);
	}

	/**
	 * Where a shortcode tag or a tag of the joined text (joined()) holds a
	 * joint, or null: no text of a block holds it, so it is not canonical
	 * (principle B). A tag as the HTML API reads it as well, past a ">" in
	 * a quoted value; only such a value makes it longer than JOINED_TAG.
	 *
	 * @param string $raw Post content as stored.
	 * @return string|null shortcode@offset or tag@offset (stored), joined@0
	 *                     where the text cannot be joined.
	 */
	private static function across_blocks( $raw ) {
		$joined = self::joined( $raw );
		if ( null === $joined ) {
			return 'joined@0';
		}
		if ( array() === $joined['joints'] ) {
			return null;
		}
		$text  = $joined['text'];
		$units = array();
		foreach ( array( 'shortcode' => self::JOINED_SHORTCODE, 'tag' => self::JOINED_TAG ) as $kind => $pattern ) {
			preg_match_all( $pattern, $text, $m, PREG_OFFSET_CAPTURE );
			foreach ( $m[0] as $unit ) {
				$units[] = array( $kind, (int) $unit[1], (int) $unit[1] + strlen( $unit[0] ) );
			}
		}
		if ( preg_match( '/=\s*(?:"[^"]*|\'[^\']*)>/', $text, $quoted, PREG_OFFSET_CAPTURE ) ) {
			// Where a tag may run past its first ">", only the HTML API tells.
			if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
				return 'tag@' . self::stored_offset( $joined['joints'], (int) $quoted[0][1] );
			}
			require_once __DIR__ . '/class-sync-html.php';
			foreach ( AB_MCP_Sync_Html::tag_spans( $text ) as $span ) {
				$units[] = array( 'tag', $span[0], $span[1] );
			}
		}
		foreach ( $units as $unit ) {
			foreach ( $joined['joints'] as $joint ) {
				if ( $joint['at'] > $unit[1] && $joint['at'] < $unit[2] ) {
					return $unit[0] . '@' . self::stored_offset( $joined['joints'], $unit[1] );
				}
			}
		}
		return null;
	}

	/**
	 * The offset in the stored text of an offset in the joined one.
	 *
	 * @param array $joints joined() joints.
	 * @param int   $at     Offset in the joined text.
	 * @return int
	 */
	private static function stored_offset( array $joints, $at ) {
		$raw = $at;
		foreach ( $joints as $joint ) {
			if ( $joint['at'] <= $at ) {
				$raw = $at - $joint['at'] + $joint['raw'];
			}
		}
		return $raw;
	}

	/**
	 * @param string $block Block name; '' for classic content.
	 * @return string[] The rules of HTML for the block.
	 */
	private static function html_rules( $block ) {
		if ( '~shortcodes' === $block ) {
			return array();
		}
		return array_merge( array( 'class' ), isset( self::HTML[ $block ] ) ? self::HTML[ $block ] : array() );
	}

	/**
	 * Whether the HTML API is to read a text: only where it can find a
	 * reference, and loaded only then; null where it is to read and is not
	 * there (the unit suite).
	 *
	 * @param string   $text  Text.
	 * @param string[] $rules Rules.
	 * @return bool|null
	 */
	private static function html_api( $text, array $rules ) {
		$text = (string) $text;
		if ( false === strpos( $text, '<' ) ) {
			return false;
		}
		// The class token or the attribute name as letters, or a character
		// reference that could spell one: without any of them the HTML API
		// finds no reference, and is not loaded.
		$may = false !== strpos( $text, '&' )
			|| ( in_array( 'class', $rules, true ) && false !== stripos( $text, 'wp-image-' ) )
			|| ( in_array( 'data_id', $rules, true ) && false !== stripos( $text, 'data-id' ) );
		if ( ! $may ) {
			return false;
		}
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return null;
		}
		require_once __DIR__ . '/class-sync-html.php';
		return true;
	}

	/* ========================================================== private */

	/**
	 * @param array  $blocks Parsed blocks.
	 * @param array  $ctx    Context.
	 * @param array  $acc    Accumulator.
	 * @param string $kind   Kind.
	 * @param string $at     Where.
	 * @param int    $depth  Nesting.
	 * @return array
	 */
	private static function canon_blocks( array $blocks, array $ctx, array &$acc, $kind, $at, $depth ) {
		if ( $depth > self::MAX_NESTING ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $at, $kind );
			return array();
		}
		$out = array();
		foreach ( $blocks as $block ) {
			$name  = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : null;
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$where = $at . ':' . ( null === $name ? 'html' : $name );
			$parts = array();
			$i     = 0;
			foreach ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array() as $chunk ) {
				if ( is_string( $chunk ) ) {
					$parts[] = self::canon_html( $chunk, (string) $name, $ctx, $acc, $kind, $where );
				} elseif ( isset( $block['innerBlocks'][ $i ] ) ) {
					$inner   = self::canon_blocks( array( $block['innerBlocks'][ $i ] ), $ctx, $acc, $kind, $at, $depth + 1 );
					$parts[] = isset( $inner[0] ) ? $inner[0] : null;
					++$i;
				}
			}
			$out[] = array(
				'b' => $name,
				'a' => self::canon_attrs( (string) $name, $attrs, $ctx, $acc, $kind, $where ),
				'c' => $parts,
			);
		}
		return $out;
	}

	/**
	 * @param string $text  HTML of a block or classic content.
	 * @param string $block Block name, '' for classic content.
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $kind  Kind.
	 * @param string $at    Where.
	 * @return string|array
	 */
	private static function canon_html( $text, $block, array $ctx, array &$acc, $kind, $at ) {
		$found = self::text_refs( $text, $block );
		$cuts  = array();
		// A tag with references as the core writes it with each id set to
		// a placeholder, its addresses neutral, and the ids as markers.
		foreach ( $found['tags'] as $tag ) {
			$refs = array();
			foreach ( $tag['ids'] as $id ) {
				// An id in another spelling is no marker; canonical() locks it.
				if ( null === $id['id'] ) {
					continue;
				}
				$refs[]        = AB_MCP_Sync_Canon::ref( 'post', $id['id'] );
				$acc['refs'][] = array(
					'space'    => 'post',
					'id'       => $id['id'],
					'at'       => $at . ':html:' . $id['rule'],
					'strength' => 'strong',
				);
			}
			$cuts[] = array(
				'at'     => $tag['at'],
				'len'    => $tag['len'],
				'marker' => array(
					'~tag' => AB_MCP_Sync_Canon::text( $tag['tag'], $ctx, array(), $acc, $at . ':html' ),
					'refs' => $refs,
				),
			);
		}
		foreach ( $found['cuts'] as $cut ) {
			$cuts[]        = array(
				'at'     => $cut['at'],
				'len'    => $cut['len'],
				'marker' => AB_MCP_Sync_Canon::ref( $cut['space'], $cut['id'] ),
			);
			$acc['refs'][] = array(
				'space'    => $cut['space'],
				'id'       => $cut['id'],
				'at'       => $at . ':' . $cut['role'],
				'strength' => 'strong',
			);
		}
		foreach ( $found['possible'] as $p ) {
			$acc['possible'][] = array(
				'value' => $p['value'],
				'at'    => $at . ':' . $p['at'],
			);
		}
		foreach ( $found['deep'] as $deep ) {
			AB_MCP_Sync_Canon::too_deep( $acc, $at . ':' . $deep, $kind );
		}
		foreach ( $found['spelling'] as $place ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at . ':' . $place, $kind );
		}
		return AB_MCP_Sync_Canon::text( $text, $ctx, $cuts, $acc, $at );
	}

	/**
	 * The attributes of a block: references of BLOCKS as markers, texts with
	 * the addresses neutral, whole numbers without a schema noted.
	 *
	 * @param string $block Block name.
	 * @param array  $attrs Attributes.
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $kind  Kind.
	 * @param string $at    Where.
	 * @return array
	 */
	private static function canon_attrs( $block, array $attrs, array $ctx, array &$acc, $kind, $at ) {
		$schema = self::schema( $block );
		$out    = self::canon_leaves( $block, $attrs, '', $schema, $ctx, $acc, $kind, $at, 0 );
		foreach ( $schema as $path => $type ) {
			$keys = explode( '.', $path );
			if ( ! self::has_path( $attrs, $keys ) ) {
				continue;
			}
			$value = self::get_path( $attrs, $keys );
			$where = $at . '.' . $path;
			$out   = self::set_path( $out, $keys, self::canon_ref( $type, $value, $attrs, $ctx, $acc, $where ) );
		}
		return $out;
	}

	/**
	 * A canonical form in which every block, shortcode and widget of FORMS names
	 * its form by a reference, as this version reads one: that of an older
	 * version has its number there.
	 *
	 * @param array $form Canonical form, or a part of it.
	 * @return array
	 */
	public static function with_forms( array $form ) {
		$acc = AB_MCP_Sync_Canon::acc();
		if ( isset( $form['b'], $form['a'] ) && in_array( $form['b'], self::FORMS, true ) ) {
			foreach ( self::of( self::BLOCKS, $form['b'] ) as $key => $space ) {
				if ( is_scalar( $form['a'][ $key ] ?? null ) ) {
					$form['a'][ $key ] = self::canon_id( $space, $form['a'][ $key ], $acc, '' );
				}
			}
		}
		if ( isset( $form['base'], $form['settings'] ) && in_array( $form['base'], self::FORMS, true ) ) {
			foreach ( self::of( self::WIDGETS, $form['base'] ) as $key => $space ) {
				$id = is_scalar( $form['settings'][ $key ] ?? null ) ? AB_MCP_Sync_Canon::id_spelling( $form['settings'][ $key ] ) : 0;
				if ( $id ) {
					$form['settings'][ $key ] = AB_MCP_Sync_Canon::ref( $space, $id );
				}
			}
		}
		if ( isset( $form['c'] ) && is_array( $form['c'] ) ) {
			$form['c'] = array_map( array( self::class, 'with_shortcodes' ), $form['c'] );
		}
		return array_map( static fn( $part ) => is_array( $part ) ? self::with_forms( $part ) : $part, $form );
	}

	/**
	 * A text of a block for with_forms(): the number in a shortcode of FORMS cut
	 * out as a reference.
	 *
	 * @param mixed $chunk Of the list c of a block: a text, its parts (~s), or a block.
	 * @return mixed
	 */
	private static function with_shortcodes( $chunk ) {
		$parts = is_string( $chunk ) ? array( $chunk ) : $chunk['~s'] ?? null;
		if ( ! is_array( $parts ) ) {
			return $chunk;
		}
		$out = array();
		foreach ( $parts as $part ) {
			$at = 0;
			foreach ( is_string( $part ) && false !== strpos( $part, '[wpforms' ) ? self::text_refs( $part, '' )['cuts'] : array() as $cut ) {
				$out[] = substr( $part, $at, $cut['at'] - $at );
				$out[] = AB_MCP_Sync_Canon::ref( $cut['space'], $cut['id'] );
				$at    = $cut['at'] + $cut['len'];
			}
			$out[] = 0 === $at ? $part : substr( $part, $at );
		}
		$out = array_values( array_filter( $out, static fn( $part ): bool => '' !== $part ) );
		return count( $out ) > count( $parts ) ? array( '~s' => $out ) : $chunk;
	}

	/**
	 * The references of a block: BLOCKS, and the ids of the block supports.
	 *
	 * @param string $block Block name.
	 * @return array<string,string>
	 */
	private static function schema( $block ) {
		return self::of( self::BLOCKS, $block ) + self::SUPPORT_IDS;
	}

	/**
	 * The references of an entry of BLOCKS, SHORTCODES or WIDGETS: for a live
	 * site of an older version none of what shows a form (FORMS), as it reads
	 * none there.
	 *
	 * @param array  $table One of them.
	 * @param string $name  Block, shortcode or widget.
	 * @return array<string,string>
	 */
	public static function of( array $table, $name ) {
		return ! AB_MCP_Sync_Exclusions::$forms && in_array( $name, self::FORMS, true ) ? array() : $table[ $name ] ?? array();
	}

	/**
	 * @param string $block  Block name.
	 * @param mixed  $value  Attributes or a part of them.
	 * @param string $path   Path of $value.
	 * @param array  $schema BLOCKS of the block.
	 * @param array  $ctx    Context.
	 * @param array  $acc    Accumulator.
	 * @param string $kind   Kind, for the locks.
	 * @param string $at     Where.
	 * @param int    $depth  Depth.
	 * @return mixed
	 */
	private static function canon_leaves( $block, $value, $path, array $schema, array $ctx, array &$acc, $kind, $at, $depth ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			AB_MCP_Sync_Canon::lock( $acc, $kind, 'unreadable_value', $at );
			return null;
		}
		if ( '' !== $path && isset( $schema[ $path ] ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				$name         = is_string( $key ) && '' !== $key && '~' === $key[0] ? '~' . $key : $key;
				$out[ $name ] = self::canon_leaves( $block, $item, '' === $path ? (string) $key : $path . '.' . $key, $schema, $ctx, $acc, $kind, $at, $depth + 1 );
			}
			return $out;
		}
		if ( ! self::is_plain( $block, $path ) ) {
			self::note_possible( $acc, $value, $at . '.' . $path );
		}
		return is_string( $value ) ? self::leaf_canon( $value, $path, $ctx, $acc, $at ) : $value;
	}

	/**
	 * A text of the attributes of a block or of stored JSON: by
	 * AB_MCP_Sync_Canon::text(), the value of a key css as CSS
	 * (AB_MCP_Sync_Css), never a whole address; else a whole address by its
	 * key or its beginning (is_address()). In a serialized value the mail
	 * addresses stay as they are, here and in leaf_rewrite(): nothing packs it
	 * again, and with another length it would not unpack.
	 *
	 * @param string $value Text.
	 * @param string $path  Its path.
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $at    Where.
	 * @return string|array
	 */
	private static function leaf_canon( $value, $path, array $ctx, array &$acc, $at ) {
		$css = self::is_css( $path );
		if ( is_serialized( $value ) ) {
			unset( $ctx['mail'] );
		}
		return AB_MCP_Sync_Canon::text( $value, $css ? array( 'css' => true ) + $ctx : $ctx, array(), $acc, $at . '.' . $path, ! $css && self::is_address( $path, $value ) );
	}

	/**
	 * A text of leaf_canon() rewritten.
	 *
	 * @param string $value   Text.
	 * @param string $path    Its path.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return string
	 */
	private static function leaf_rewrite( $value, $path, array &$plan, &$changed ) {
		$css  = self::is_css( (string) $path );
		$mail = $plan['mail'] ?? null;
		if ( is_serialized( $value ) ) {
			$plan['mail'] = null;
		}
		$out          = self::rewrite_text( $value, $plan, array(), $changed, ! $css && self::is_address( (string) $path, $value ), $css );
		$plan['mail'] = $mail;
		return $out;
	}

	/**
	 * The marker form of a reference attribute.
	 *
	 * @param string $type  Type of BLOCKS.
	 * @param mixed  $value Value.
	 * @param array  $attrs All attributes of the block (for by_kind).
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $at    Where.
	 * @return mixed
	 */
	private static function canon_ref( $type, $value, array $attrs, array $ctx, array &$acc, $at ) {
		switch ( $type ) {
			case 'background':
				if ( ! self::background_url( $attrs ) ) {
					AB_MCP_Sync_Canon::spelling( $acc, $at );
					return $value;
				}
				return self::canon_id( 'post', $value, $acc, $at );
			case 'post':
			case 'term':
				return self::canon_id( $type, $value, $acc, $at );
			case 'by_kind':
				$kind = isset( $attrs['kind'] ) ? (string) $attrs['kind'] : '';
				if ( 'post-type' === $kind ) {
					return self::canon_id( 'post', $value, $acc, $at );
				}
				if ( 'taxonomy' === $kind ) {
					return self::canon_id( 'term', $value, $acc, $at );
				}
				self::note_possible( $acc, $value, $at );
				return $value;
			case 'post_list':
				if ( ! is_array( $value ) ) {
					return self::canon_id( 'post', $value, $acc, $at );
				}
				$out = array();
				foreach ( $value as $i => $item ) {
					$out[ $i ] = self::canon_id( 'post', $item, $acc, $at . '.' . $i );
				}
				return $out;
			case 'user':
				return self::canon_user( $value, $ctx, $acc, $at );
			case 'user_any':
				if ( is_array( $value ) ) {
					$out = array();
					foreach ( $value as $i => $item ) {
						$out[ $i ] = self::canon_user( $item, $ctx, $acc, $at . '.' . $i );
					}
					return $out;
				}
				if ( is_string( $value ) ) {
					// As the core splits it: explode( ',' ), intval() each.
					$cuts = array();
					foreach ( AB_MCP_Sync_Canon::id_tokens( $value, '/,/' ) as $token ) {
						if ( null === $token['id'] ) {
							AB_MCP_Sync_Canon::spelling( $acc, $at );
							continue;
						}
						$cuts[] = array(
							'at'     => $token['at'],
							'len'    => $token['len'],
							'marker' => AB_MCP_Sync_Canon::user( $token['id'], $ctx, $acc, $at ),
						);
					}
					return AB_MCP_Sync_Canon::text( $value, $ctx, $cuts, $acc, $at );
				}
				return self::canon_user( $value, $ctx, $acc, $at );
			case 'tax_query':
				if ( ! is_array( $value ) ) {
					return $value;
				}
				$out = array();
				foreach ( $value as $key => $item ) {
					if ( ( 'include' === $key || 'exclude' === $key ) && is_array( $item ) ) {
						$sub = array();
						foreach ( $item as $tax => $ids ) {
							$sub[ $tax ] = self::canon_terms( $ids, $acc, $at . '.' . $key . '.' . $tax );
						}
						$out[ $key ] = $sub;
					} else {
						$out[ $key ] = self::canon_terms( $item, $acc, $at . '.' . $key );
					}
				}
				return $out;
			case 'term_objects':
				if ( ! is_array( $value ) ) {
					return $value;
				}
				// Of these objects rewrite_ref() writes the id only, so their
				// mail addresses are read as they are.
				unset( $ctx['mail'] );
				$out = array();
				foreach ( $value as $i => $item ) {
					if ( is_array( $item ) && isset( $item['id'] ) ) {
						$item['id'] = self::canon_id( 'term', $item['id'], $acc, $at . '.' . $i . '.id' );
						foreach ( $item as $field => $v ) {
							if ( 'id' !== $field && is_string( $v ) ) {
								$item[ $field ] = AB_MCP_Sync_Canon::text( $v, $ctx, array(), $acc, $at . '.' . $i . '.' . $field );
							}
						}
					}
					$out[ $i ] = $item;
				}
				return $out;
		}
		return $value;
	}

	/**
	 * @param mixed  $ids Term ids (list or one).
	 * @param array  $acc Accumulator.
	 * @param string $at  Where.
	 * @return mixed
	 */
	private static function canon_terms( $ids, array &$acc, $at ) {
		if ( ! is_array( $ids ) ) {
			return self::canon_id( 'term', $ids, $acc, $at );
		}
		$out = array();
		foreach ( $ids as $i => $id ) {
			$out[ $i ] = self::canon_id( 'term', $id, $acc, $at . '.' . $i );
		}
		return $out;
	}

	/**
	 * An id of a block attribute as a marker, only in the spelling of
	 * AB_MCP_Sync_Canon::id_spelling() (a text of digits keeps that it was
	 * text); another form the core may read as a number locks the object
	 * (*:reference_spelling); what holds no id stays as it is.
	 *
	 * @param string $space post or term.
	 * @param mixed  $value Value.
	 * @param array  $acc   Accumulator.
	 * @param string $at    Where.
	 * @return mixed
	 */
	private static function canon_id( $space, $value, array &$acc, $at ) {
		$id = AB_MCP_Sync_Canon::id_spelling( $value );
		if ( null === $id ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at );
		}
		if ( ! $id ) {
			return $value;
		}
		$acc['refs'][] = array(
			'space'    => $space,
			'id'       => $id,
			'at'       => (string) $at,
			'strength' => 'strong',
		);
		return AB_MCP_Sync_Canon::ref( $space, $id ) + ( is_string( $value ) ? array( 'text' => true ) : array() );
	}

	/**
	 * A user of a block attribute, as canon_id() an id.
	 *
	 * @param mixed  $value User id.
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $at    Where.
	 * @return mixed
	 */
	private static function canon_user( $value, array $ctx, array &$acc, $at ) {
		$id = AB_MCP_Sync_Canon::id_spelling( $value );
		if ( null === $id ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at );
		}
		if ( ! $id ) {
			return $value;
		}
		$marker = AB_MCP_Sync_Canon::user( $id, $ctx, $acc, $at );
		return is_array( $marker ) && is_string( $value ) ? $marker + array( 'text' => true ) : $marker;
	}

	/**
	 * Whether a number at this path of a block's attributes is plain by the
	 * schema of the core.
	 *
	 * @param string $block Block name.
	 * @param string $path  Path in the attributes.
	 * @return bool
	 */
	private static function is_plain( $block, $path ) {
		if ( 0 !== strpos( $block, 'core/' ) ) {
			return false;
		}
		$top = explode( '.', $path )[0];
		if ( in_array( $top, self::SUPPORTS, true ) ) {
			return true;
		}
		if ( 'core/query' === $block && preg_match( '/^query\.([A-Za-z]+)\z/', $path, $m ) && in_array( $m[1], self::QUERY_PLAIN, true ) ) {
			return true;
		}
		return isset( self::PLAIN_NUMBERS[ $block ] ) && $path === $top && in_array( $top, self::PLAIN_NUMBERS[ $block ], true );
	}

	/**
	 * The shortcodes of a text, with their nested ones: references of
	 * SHORTCODES as cuts, every other whole number of an attribute possible.
	 *
	 * Read as the core reads them: the names as do_shortcode() finds them
	 * (SHORTCODE_NAMES, every name, registered or not, a schema of
	 * SHORTCODES only for exactly its name), the attributes with
	 * the core's shortcode_parse_atts() (stripcslashes(), the values by
	 * position as well). A reference of SHORTCODES is the decoded value; it
	 * is cut only where it is stored in the plain spelling (the stored text
	 * is the decoded one, the name once, each id as shortcode_ids() reads
	 * it in the spelling of AB_MCP_Sync_Canon::id_spelling()), else its
	 * place is noted in spelling and the object locks (*:reference_spelling).
	 *
	 * @param string $text  Text.
	 * @param int    $base  Offset of $text in the whole.
	 * @param int    $depth Nesting.
	 * @param array  $found   cuts, possible, units (each shortcode: tag,
	 *                        atts), deep (places nested deeper than
	 *                        MAX_SHORTCODE_NESTING), spelling.
	 * @param bool   $escaped Inside [[…]]: no reference is rewritten.
	 */
	private static function shortcodes( $text, $base, $depth, array &$found, $escaped = false ) {
		if ( false === strpos( $text, '[' ) || ! preg_match_all( self::SHORTCODE_NAMES, $text, $tags ) ) {
			return;
		}
		if ( $depth > self::MAX_SHORTCODE_NESTING ) {
			$found['deep'][] = 'shortcode@' . $base;
			return;
		}
		$names = array_values( array_unique( $tags[1] ) );
		if ( ! preg_match_all( '/' . get_shortcode_regex( $names ) . '/', $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return;
		}
		foreach ( $all as $m ) {
			// [[tag]] is written out as text where the tag is registered; where
			// it is not, the core runs the shortcodes inside it. Which, only
			// the registry tells: what is inside is read, its references not
			// rewritten (shortcode_ref() with $escaped).
			if ( '[' === $m[1][0] && ']' === $m[6][0] ) {
				if ( isset( $m[5] ) && '' !== $m[5][0] && -1 !== $m[5][1] ) {
					self::shortcodes( $m[5][0], $base + (int) $m[5][1], $depth + 1, $found, true );
				}
				continue;
			}
			// The name as stored: the core tells GALLERY from gallery.
			$tag   = (string) $m[2][0];
			$atts  = (string) $m[3][0];
			$start = $base + (int) $m[3][1];
			// shortcode_parse_atts() reads U+00A0 and U+200B as spaces; the
			// same bytes as spaces keep the offsets.
			$atts = (string) preg_replace_callback(
				"/\xC2\xA0|\xE2\x80\x8B/",
				static function ( $c ) {
					return str_repeat( ' ', strlen( $c[0] ) );
				},
				$atts
			);
			// The named pairs as stored, with their offsets.
			$stored = array();
			if ( preg_match_all( get_shortcode_atts_regex(), $atts, $pairs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
				foreach ( $pairs as $pair ) {
					foreach ( array( 1, 3, 5 ) as $g ) {
						if ( isset( $pair[ $g ] ) && '' !== $pair[ $g ][0] && -1 !== $pair[ $g ][1] ) {
							$stored[ strtolower( $pair[ $g ][0] ) ][] = array( $pair[ $g + 1 ][0], $start + (int) $pair[ $g + 1 ][1] );
						}
					}
				}
			}
			// Every attribute as the shortcode reads it.
			$parsed = shortcode_parse_atts( (string) $m[3][0] );
			$parsed = is_array( $parsed ) ? $parsed : array();
			foreach ( $parsed as $name => $value ) {
				$type = is_string( $name ) ? self::of( self::SHORTCODES, $tag )[ $name ] ?? '' : '';
				$read = '' === $type ? 'other' : self::shortcode_ref( $tag, $name, $type, (string) $value, isset( $stored[ $name ] ) && ! $escaped ? $stored[ $name ] : array(), $found );
				if ( 'other' !== $read || ( isset( self::SHORTCODE_PLAIN[ $tag ] ) && in_array( $name, self::SHORTCODE_PLAIN[ $tag ], true ) ) ) {
					continue;
				}
				// A whole number in an attribute without a schema is possible,
				// named or by position.
				$acc = AB_MCP_Sync_Canon::acc();
				self::note_possible( $acc, $value, 'shortcode:' . $tag . '.' . $name );
				foreach ( $acc['possible'] as $p ) {
					$found['possible'][] = $p;
				}
				foreach ( $acc['deep'] as $d ) {
					$found['deep'][] = $d;
				}
			}
			$found['units'][] = array(
				'tag'     => $tag,
				'atts'    => $parsed,
				'stored'  => $stored,
				'escaped' => $escaped,
			);
			if ( isset( $m[5] ) && '' !== $m[5][0] && -1 !== $m[5][1] ) {
				self::shortcodes( $m[5][0], $base + (int) $m[5][1], $depth + 1, $found, $escaped );
			}
		}
	}

	/**
	 * A reference of SHORTCODES, from its decoded value: cut at its stored
	 * place where the spelling is plain, noted in spelling where it is not.
	 *
	 * @param string $tag    Tag.
	 * @param string $name   Attribute.
	 * @param string $type   post_list, post or attachment_id.
	 * @param string $value  Decoded (shortcode_parse_atts()).
	 * @param array  $stored The pairs of this name as stored: [ value, offset ].
	 * @param array  $found  See shortcodes().
	 * @return string cut, spelling, or other (no reference: a value of another
	 *                kind, possible as any other).
	 */
	private static function shortcode_ref( $tag, $name, $type, $value, array $stored, array &$found ) {
		$role = 'shortcode:' . $tag . '.' . $name;
		$ids  = self::shortcode_ids( $type, $value );
		if ( array() === $ids ) {
			return 'other';
		}
		if ( 1 !== count( $stored ) || $stored[0][0] !== $value || in_array( null, array_column( $ids, 'id' ), true ) ) {
			$found['spelling'][] = $role;
			return 'spelling';
		}
		foreach ( $ids as $hit ) {
			$found['cuts'][] = array(
				'at'    => $stored[0][1] + $hit['at'],
				'len'   => $hit['len'],
				'space' => 'post',
				'id'    => $hit['id'],
				'role'  => $role,
			);
		}
		return 'cut';
	}

	/**
	 * The ids of a reference of SHORTCODES as the core reads them, by
	 * AB_MCP_Sync_Canon::id_tokens() and ::id_spelling(): a list as
	 * wp_parse_id_list() splits it, one id as (int) reads all of it, the
	 * caption's id after attachment_.
	 *
	 * @param string $type  post_list, post or attachment_id.
	 * @param string $value Decoded (shortcode_parse_atts()).
	 * @return array<int,array{at:int,len:int,id:int|null}> Offsets in $value.
	 */
	private static function shortcode_ids( $type, $value ) {
		if ( 'post_list' === $type ) {
			return AB_MCP_Sync_Canon::id_tokens( $value, '/[\s,]+/' );
		}
		if ( 'post' === $type ) {
			$id = AB_MCP_Sync_Canon::id_spelling( $value );
			return 0 === $id ? array() : array(
				array(
					'at'  => 0,
					'len' => strlen( $value ),
					'id'  => $id,
				),
			);
		}
		if ( 0 !== strpos( $value, 'attachment_' ) ) {
			return array();
		}
		$id = AB_MCP_Sync_Canon::id_spelling( (string) substr( $value, 11 ) );
		return 0 === $id ? array() : array(
			array(
				'at'  => 11,
				'len' => strlen( $value ) - 11,
				'id'  => $id,
			),
		);
	}

	/**
	 * The tags whose class id is not rewritten as the core reads it, in the
	 * order of the text: a tag with a class id outside the spelling of
	 * AB_MCP_Sync_Html::canonical(), and an img the core reads an id of
	 * (wp_filter_content_tags(): the first wp-image-<digits> of an img its
	 * pattern finds, wp-includes/media.php:1994, :2009) where the rules
	 * read no class id. Where both read one in the canonical spelling it is
	 * the same occurrence, the same id: canonical() leaves no other
	 * wp-image- in the stored tag, and the core's text of it is a beginning
	 * of the stored tag (it ends at the first ">"), so the core reads that
	 * id or none, never another.
	 *
	 * @param string $text Text.
	 * @param array  $tags AB_MCP_Sync_Html::tags() of it.
	 * @return string[] Places (img@offset).
	 */
	private static function image_spelling( $text, array $tags ) {
		// Offset => canonical() of each tag; null (no class id) is no class
		// id for isset() either.
		$class = array_column( $tags, 'canonical', 'at' );
		if ( preg_match_all( '/<(img|iframe)\s[^>]+>/', $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $all as $m ) {
				if ( 'img' === $m[1][0] && 1 === preg_match( '/wp-image-([0-9]+)/i', $m[0][0], $core ) && 0 !== AB_MCP_Sync_Canon::id_spelling( $core[1] ) && ! isset( $class[ $m[0][1] ] ) ) {
					$class[ $m[0][1] ] = false;
				}
			}
		}
		ksort( $class );
		return array_map( static fn( $at ) => 'img@' . $at, array_keys( $class, false, true ) );
	}

	/**
	 * The attributes of blocks for embedded(), and the shortcodes in their
	 * HTML (freeform text included).
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $out    Answer of embedded().
	 * @param int   $depth  Nesting.
	 */
	private static function embedded_blocks( array $blocks, array &$out, $depth ) {
		if ( $depth > self::MAX_NESTING ) {
			$out['deep'] = true;
			return;
		}
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : 'html';
			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) && array() !== $block['attrs'] ) {
				$out['items'][] = array(
					'at'    => 'block:' . $name,
					'value' => $block['attrs'],
				);
			}
			foreach ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array() as $chunk ) {
				if ( is_string( $chunk ) ) {
					self::embedded_shortcodes( $chunk, $out );
				}
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::embedded_blocks( $block['innerBlocks'], $out, $depth + 1 );
			}
		}
	}

	/**
	 * The shortcodes of a text as the core reads them (get_shortcode_regex(),
	 * shortcode_parse_atts()), nested and inside [[…]] as well: each with its
	 * tag, its attributes decoded, the named pairs as stored (name => list
	 * of value as stored and its offset), and whether it stands in [[…]].
	 *
	 * @param string $text Text.
	 * @return array<int,array{tag:string,atts:array,stored:array,escaped:bool}>
	 */
	public static function shortcode_units( $text ) {
		$found = self::found();
		self::shortcodes( (string) $text, 0, 0, $found );
		return $found['units'];
	}

	/**
	 * The shortcodes of a text for embedded().
	 *
	 * @param string $text Text.
	 * @param array  $out  Answer of embedded().
	 */
	private static function embedded_shortcodes( $text, array &$out ) {
		$found = self::found();
		self::shortcodes( (string) $text, 0, 0, $found );
		foreach ( $found['units'] as $unit ) {
			if ( array() !== $unit['atts'] ) {
				$out['items'][] = array(
					'at'    => 'shortcode:' . $unit['tag'],
					'value' => $unit['atts'],
				);
			}
		}
		if ( array() !== $found['deep'] ) {
			$out['deep'] = true;
		}
	}

	/**
	 * @return array What shortcodes() collects.
	 */
	private static function found() {
		return array(
			'cuts'     => array(),
			'possible' => array(),
			'units'    => array(),
			'deep'     => array(),
			'spelling' => array(),
		);
	}

	/**
	 * @param array $blocks  Parsed blocks.
	 * @param array $plan    plan(), collecting missing.
	 * @param bool  $changed Set when anything changed.
	 * @param int   $depth   Nesting.
	 * @return array
	 */
	private static function rewrite_blocks( array $blocks, array &$plan, &$changed, $depth ) {
		if ( $depth > self::MAX_NESTING ) {
			$plan['missing'][] = array(
				'space' => 'depth',
				'id'    => 0,
			);
			return $blocks;
		}
		foreach ( $blocks as $b => $block ) {
			$name = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
			if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$block['attrs'] = self::rewrite_attrs( $name, $block['attrs'], $plan, $changed );
			}
			if ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
				foreach ( $block['innerContent'] as $i => $chunk ) {
					if ( is_string( $chunk ) ) {
						// What is not rewritten as the core reads it writes nothing.
						$read = self::text_refs( $chunk, $name );
						foreach ( array( 'spelling' => $read['spelling'], 'depth' => $read['deep'] ) as $space => $places ) {
							if ( array() !== $places ) {
								$plan['missing'][] = array(
									'space' => $space,
									'id'    => 0,
								);
							}
						}
						$html = self::html_rules( $name );
						if ( array() !== $html && self::html_api( $chunk, $html ) ) {
							$chunk = AB_MCP_Sync_Html::rewrite(
								$chunk,
								$html,
								static function ( $id ) use ( &$plan ) {
									return self::mapped_id( $plan, 'post', $id );
								},
								$changed
							);
						}
						// The shortcodes of the text, its tags done above.
						$found                       = self::text_refs( $chunk, '~shortcodes' );
						$block['innerContent'][ $i ] = self::rewrite_text( $chunk, $plan, $found['cuts'], $changed );
					}
				}
			}
			if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && array() !== $block['innerBlocks'] ) {
				$block['innerBlocks'] = self::rewrite_blocks( $block['innerBlocks'], $plan, $changed, $depth + 1 );
			}
			$blocks[ $b ] = $block;
		}
		return $blocks;
	}

	/**
	 * @param string $block   Block name.
	 * @param array  $attrs   Attributes.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return array
	 */
	private static function rewrite_attrs( $block, array $attrs, array &$plan, &$changed ) {
		$schema = self::schema( $block );
		$out    = self::rewrite_leaves( $attrs, '', $schema, $plan, $changed );
		foreach ( $schema as $path => $type ) {
			$keys = explode( '.', $path );
			if ( self::has_path( $attrs, $keys ) ) {
				$out = self::set_path( $out, $keys, self::rewrite_ref( $type, self::get_path( $attrs, $keys ), $attrs, $plan, $changed ) );
			}
		}
		return $out;
	}

	/**
	 * Addresses in every text of the attributes but the references.
	 *
	 * @param mixed  $value   Value.
	 * @param string $path    Path.
	 * @param array  $schema  BLOCKS of the block.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return mixed
	 */
	private static function rewrite_leaves( $value, $path, array $schema, array &$plan, &$changed ) {
		if ( '' !== $path && isset( $schema[ $path ] ) ) {
			return $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::rewrite_leaves( $item, '' === $path ? (string) $key : $path . '.' . $key, $schema, $plan, $changed );
			}
			return $value;
		}
		return is_string( $value ) ? self::leaf_rewrite( $value, (string) $path, $plan, $changed ) : $value;
	}

	/**
	 * The canonical form of stored JSON (AB_MCP_Sync_Json::read()): where it
	 * is a producer's spelling, the data as json_tree() reads it, with the
	 * producer. Else (written by hand, indented: Codex, round 20, B-1) the
	 * text as it is: an id in it, a key that names a site or anything else
	 * that locks locks it; a host of a site is taken over neutral only where
	 * it stands literally in a string value (json_host_cuts()), else it
	 * locks.
	 *
	 * @param array  $json Of AB_MCP_Sync_Json::read().
	 * @param array  $ctx  Context.
	 * @param array  $acc  Accumulator.
	 * @param string $at   Where.
	 * @return string|array
	 */
	public static function json_canon( array $json, array $ctx, array &$acc, $at ) {
		$sub  = AB_MCP_Sync_Canon::acc();
		$tree = self::json_tree( $json['value'], '', $ctx, $sub, $at . ':json', 0 );
		if ( null === $json['producer'] ) {
			// Not a producer's spelling (Codex, round 20 B-1, round 22 B-2):
			// value by value in the stored text. The hosts stored literally in
			// string values are neutral, the ids of a string value that is an
			// address by itself are references; what the decoded tree names
			// beyond that (an id in a longer value, an escaped address, a key
			// that names a site) locks.
			$cuts = self::json_host_cuts( $json['raw'], $ctx );
			$ids  = self::json_value_ids( $json['raw'], $ctx );
			if ( null === $cuts || null === $ids || array() !== $sub['spelling'] || count( $ids ) !== count( $sub['refs'] ) ) {
				AB_MCP_Sync_Canon::spelling( $acc, $at . ':json' );
				return $json['raw'];
			}
			// The marker of each id (a user by its login, as the tree noted it
			// already: nothing noted again).
			$void = AB_MCP_Sync_Canon::acc();
			foreach ( $ids as $hit ) {
				$cuts[] = array(
					'at'     => $hit['at'],
					'len'    => $hit['len'],
					'marker' => 'user' === $hit['space'] ? AB_MCP_Sync_Canon::user( $hit['id'], $ctx, $void, $at . ':json' . $hit['what'] ) : AB_MCP_Sync_Canon::ref( $hit['space'], $hit['id'] ),
				);
			}
			usort(
				$cuts,
				static function ( $a, $b ) {
					return $a['at'] <=> $b['at'];
				}
			);
			foreach ( $sub as $key => $list ) {
				$acc[ $key ] = 'credentials' === $key ? $acc[ $key ] : array_merge( $acc[ $key ], $list );
			}
			$parts = array();
			$pos   = 0;
			foreach ( $cuts as $cut ) {
				$parts[] = substr( $json['raw'], $pos, $cut['at'] - $pos );
				$parts[] = $cut['marker'];
				$pos     = $cut['at'] + $cut['len'];
			}
			$parts[] = substr( $json['raw'], $pos );
			return array( '~s' => $parts );
		}
		foreach ( $sub as $key => $list ) {
			$acc[ $key ] = 'credentials' === $key ? $acc[ $key ] : array_merge( $acc[ $key ], $list );
		}
		return array(
			'~json' => $json['producer'],
			'v'     => $tree,
		);
	}

	/**
	 * The ids of the string values of a stored text of JSON that no producer
	 * of the core writes so (Codex, round 22, B-2), where they stand: each
	 * string value (not a key: a string before ":") that is an address of
	 * the sites by itself, stored canonically (no escape in it, or every "/"
	 * as "\/"), read as any address (AB_MCP_Sync_Urls::hits_of()). Null where
	 * a value is an address with an escape in it, or a mix of "\/" and "/":
	 * not rewritten, the text locks. A value that is no address by itself
	 * is no part of it; an id not read as stored (relative to the page, a
	 * variable twice) counts as one the tree names no reference for: the
	 * text locks (json_canon(), json_rewrite()).
	 *
	 * @param string $raw JSON as stored.
	 * @param array  $ctx Context (or plan()).
	 * @return array|null Hits as ids() gives them, at in $raw.
	 */
	private static function json_value_ids( $raw, array $ctx ) {
		$out = array();
		foreach ( AB_MCP_Sync_Json::string_spans( $raw ) as $span ) {
			$after = $span[0] + $span[1];
			$after += strspn( $raw, " \t\n\r", $after );
			if ( ':' === substr( $raw, $after, 1 ) ) {
				continue;
			}
			$inner   = (string) substr( $raw, $span[0] + 1, $span[1] - 2 );
			$decoded = json_decode( '"' . $inner . '"' );
			if ( ! is_string( $decoded ) || ! preg_match( '/[1-9]/', $decoded ) || ! AB_MCP_Sync_Urls::names_an_address( '', $decoded ) ) {
				continue;
			}
			$escaped = str_replace( '/', '\/', $decoded );
			if ( $inner !== $decoded && $inner !== $escaped ) {
				return null;
			}
			foreach ( AB_MCP_Sync_Urls::hits_of( $decoded, $ctx ) as $hit ) {
				// A value of its query that is an address in turn (enc): not
				// read value by value (locked).
				if ( isset( $hit['enc'] ) ) {
					return null;
				}
				// With "\/" one byte more for every "/" before the id.
				$hit['at'] += $span[0] + 1 + ( $inner === $decoded ? 0 : substr_count( substr( $decoded, 0, $hit['at'] ), '/' ) );
				$out[]      = $hit;
			}
		}
		return $out;
	}

	/**
	 * Stored JSON with its ids and addresses rewritten: the data changed
	 * (json_rewrite_tree()) and written again as its producer writes it.
	 * Not a producer's spelling: the hosts stored literally in its string
	 * values and the ids of its string values that are addresses by
	 * themselves (json_value_ids()) are replaced where they stand, every
	 * other byte as it was; what the decoded tree names beyond that is noted
	 * missing (spelling) and the text is kept as it is.
	 *
	 * @param array $json Of AB_MCP_Sync_Json::read().
	 * @param array $plan plan(), with 'missing' collected.
	 * @return string
	 */
	public static function json_rewrite( array $json, array &$plan ) {
		if ( null === $json['producer'] ) {
			// Value by value (json_value_ids()), where the decoded tree names
			// no more than that: the hosts by the plan, the ids by the map.
			$acc = AB_MCP_Sync_Canon::acc();
			self::json_tree( $json['value'], '', $plan, $acc, '', 0 );
			$cuts = self::json_host_cuts( $json['raw'], $plan );
			$ids  = self::json_value_ids( $json['raw'], $plan );
			if ( null === $cuts || null === $ids || array() !== $acc['spelling'] || count( $ids ) !== count( $acc['refs'] ) ) {
				$plan['missing'][] = array(
					'space' => 'spelling',
					'id'    => 0,
				);
				return $json['raw'];
			}
			foreach ( $ids as $hit ) {
				$id     = self::mapped_id( $plan, $hit['space'], $hit['id'] );
				$cuts[] = array(
					'at'   => $hit['at'],
					'len'  => $hit['len'],
					'with' => null === $id ? null : (string) $id,
				);
			}
			usort(
				$cuts,
				static function ( $a, $b ) {
					return $b['at'] <=> $a['at'];
				}
			);
			$raw = $json['raw'];
			foreach ( $cuts as $cut ) {
				$hit  = substr( $raw, $cut['at'], $cut['len'] );
				$with = isset( $cut['with'] ) ? $cut['with'] : ( isset( $plan['subs'][ $hit ] ) ? $plan['subs'][ $hit ] : null );
				if ( null !== $with ) {
					$raw = substr_replace( $raw, $with, $cut['at'], $cut['len'] );
				}
			}
			return $raw;
		}
		$changed = false;
		return AB_MCP_Sync_Json::encode( self::json_rewrite_tree( $json['value'], '', $plan, $changed ), $json['producer'] );
	}

	/**
	 * Where the hosts of the sites stand in the strings of a stored text of
	 * JSON (AB_MCP_Sync_Json::string_spans(); a key that names a site locks
	 * in json_tree() already), as AB_MCP_Sync_Canon::address_cuts() finds
	 * them; null where a string holds an address of a site that is not
	 * stored so (a \u escape or another one in the host: what it decodes to
	 * holds more of them).
	 *
	 * @param string $raw JSON as stored.
	 * @param array  $ctx Context (or plan()).
	 * @return array|null address_cuts(), at their place in $raw.
	 */
	private static function json_host_cuts( $raw, array $ctx ) {
		$out = array();
		foreach ( AB_MCP_Sync_Json::string_spans( $raw ) as $span ) {
			$inner = (string) substr( $raw, $span[0] + 1, $span[1] - 2 );
			$cuts  = AB_MCP_Sync_Canon::address_cuts( $inner, $ctx );
			if ( count( $cuts ) !== count( AB_MCP_Sync_Canon::address_cuts( (string) json_decode( '"' . $inner . '"' ), $ctx ) ) ) {
				return null;
			}
			foreach ( $cuts as $cut ) {
				$cut['at'] += $span[0] + 1;
				$out[]      = $cut;
			}
		}
		return $out;
	}

	/**
	 * Decoded JSON in its canonical form, as the attributes of a block are
	 * read: each text by AB_MCP_Sync_Canon::text() (CSS under a key css, a
	 * whole address by its key or its beginning), the attachment id of a
	 * background image (…background.backgroundImage.id, SUPPORT_IDS) a
	 * reference beside its url; an object as {"~o": …}. A key that names a
	 * site locks (keys are not rewritten).
	 *
	 * @param mixed  $value Decoded (objects).
	 * @param string $path  Path of $value.
	 * @param array  $ctx   Context.
	 * @param array  $acc   Accumulator.
	 * @param string $at    Where.
	 * @param int    $depth Depth.
	 * @param callable|null $leaf What reads each value that is no list and no object, in place of the above (tree_leaf()).
	 * @return mixed
	 */
	private static function json_tree( $value, $path, array $ctx, array &$acc, $at, $depth, $leaf = null ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at );
			return null;
		}
		if ( null !== $leaf && ! is_object( $value ) && ! is_array( $value ) ) {
			return call_user_func( $leaf, $value, $path );
		}
		if ( is_string( $value ) ) {
			return self::leaf_canon( $value, $path, $ctx, $acc, $at );
		}
		if ( ! is_object( $value ) && ! is_array( $value ) ) {
			return $value;
		}
		$out = array();
		foreach ( is_object( $value ) ? get_object_vars( $value ) : $value as $key => $item ) {
			$key  = (string) $key;
			$sub  = '' === $path ? $key : $path . '.' . $key;
			$name = '' !== $key && '~' === $key[0] ? '~' . $key : $key;
			if ( array() !== AB_MCP_Sync_Canon::address_cuts( $key, $ctx ) ) {
				AB_MCP_Sync_Canon::spelling( $acc, $at . '.' . $sub );
			}
			if ( 'id' === $key && self::is_background( $path ) ) {
				if ( isset( $value->url ) && is_string( $value->url ) ) {
					$out[ $name ] = self::canon_id( 'post', $item, $acc, $at . '.' . $sub );
					continue;
				}
				AB_MCP_Sync_Canon::spelling( $acc, $at . '.' . $sub );
			}
			$out[ $name ] = self::json_tree( $item, $sub, $ctx, $acc, $at, $depth + 1, $leaf );
		}
		return is_object( $value ) ? array( '~o' => $out ) : $out;
	}

	/**
	 * Decoded JSON with what json_tree() reads rewritten (the texts by
	 * rewrite_text(), the attachment id of a background image beside its
	 * url by the map of the attachments).
	 *
	 * @param mixed  $value   Decoded (objects).
	 * @param string $path    Path of $value.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @param callable|null $leaf What rewrites each value that is no list and no object, in place of the above (tree_rewriter()).
	 * @return mixed
	 */
	private static function json_rewrite_tree( $value, $path, array &$plan, &$changed, $leaf = null ) {
		if ( null !== $leaf && ! is_object( $value ) && ! is_array( $value ) ) {
			return call_user_func_array( $leaf, array( $value, $path, &$plan, &$changed ) );
		}
		if ( is_string( $value ) ) {
			return self::leaf_rewrite( $value, $path, $plan, $changed );
		}
		if ( ! is_object( $value ) && ! is_array( $value ) ) {
			return $value;
		}
		$items = is_object( $value ) ? get_object_vars( $value ) : $value;
		foreach ( $items as $key => $item ) {
			$sub = '' === $path ? (string) $key : $path . '.' . $key;
			if ( array() !== AB_MCP_Sync_Canon::address_cuts( (string) $key, $plan ) ) {
				$plan['missing'][] = array(
					'space' => 'spelling',
					'id'    => 0,
				);
			}
			if ( 'id' === (string) $key && self::is_background( $path ) ) {
				if ( isset( $items['url'] ) && is_string( $items['url'] ) ) {
					$items[ $key ] = self::rewrite_id( 'post', $item, $plan, $changed );
					continue;
				}
				$plan['missing'][] = array(
					'space' => 'spelling',
					'id'    => 0,
				);
			}
			$items[ $key ] = self::json_rewrite_tree( $item, $sub, $plan, $changed, $leaf );
		}
		return is_object( $value ) ? (object) $items : $items;
	}

	/**
	 * The canonical form of a decoded tree whose numbers its caller knows
	 * (AB_MCP_Sync_Elementor::form()), as json_tree() gives it, so that {} and
	 * [] stay apart.
	 *
	 * @param mixed  $value   Decoded (objects).
	 * @param array  $targets The paths of the numbers that name a post.
	 * @param array  $ctx     Context.
	 * @param array  $acc     Accumulator.
	 * @param string $at      Where.
	 * @return mixed
	 */
	public static function tree( $value, array $targets, array $ctx, array &$acc, $at ) {
		return self::json_tree( $value, '', $ctx, $acc, $at, 0, self::tree_leaf( $targets, $ctx, $acc, $at ) );
	}

	/**
	 * A decoded tree of tree() rewritten.
	 *
	 * @param mixed $value   Decoded (objects).
	 * @param array $targets As tree().
	 * @param array $plan    plan(), collecting missing.
	 * @param bool  $changed Set when anything changed.
	 * @return mixed
	 */
	public static function rewrite_tree( $value, array $targets, array &$plan, &$changed ) {
		return self::json_rewrite_tree( $value, '', $plan, $changed, self::tree_rewriter( $targets ) );
	}

	/**
	 * How tree(), and AB_MCP_Sync_Canon::value() with it, reads each value: a
	 * number at one of $targets as a strong reference to a post, a text with a
	 * shortcode, a block or the class of an image as content, any other text
	 * with its addresses, an address by its key or its beginning as a whole.
	 *
	 * @param array  $targets As tree().
	 * @param array  $ctx     Context.
	 * @param array  $acc     Accumulator.
	 * @param string $at      Where the tree stands.
	 * @return callable function( $value, string $path ): mixed
	 */
	public static function tree_leaf( array $targets, array $ctx, array &$acc, $at ) {
		return static function ( $value, $path ) use ( $targets, $ctx, &$acc, $at ) {
			if ( isset( $targets[ $path ] ) ) {
				return self::canon_id( 'post', $value, $acc, $at . '.' . $path );
			}
			if ( ! is_string( $value ) ) {
				return $value;
			}
			if ( is_serialized( $value ) ) {
				return AB_MCP_Sync_Canon::value( $value, $ctx, $acc, 'post', $at . '.' . $path );
			}
			return self::is_shown( $value ) ? self::content( $value, $ctx, $acc, 'post', $at . '.' . $path ) : self::leaf_canon( $value, $path, $ctx, $acc, $at );
		};
	}

	/**
	 * How rewrite_tree(), and rewrite_value() with it, writes each value
	 * tree_leaf() reads.
	 *
	 * @param array $targets As tree().
	 * @return callable function( $value, string $path, array &$plan, bool &$changed ): mixed
	 */
	public static function tree_rewriter( array $targets ) {
		return static function ( $value, $path, &$plan, &$changed ) use ( $targets ) {
			if ( isset( $targets[ $path ] ) ) {
				return self::rewrite_id( 'post', $value, $plan, $changed );
			}
			if ( ! is_string( $value ) ) {
				return $value;
			}
			if ( is_serialized( $value ) ) {
				return self::rewrite_value( $value, $plan, $changed );
			}
			if ( ! self::is_shown( $value ) ) {
				return self::leaf_rewrite( $value, $path, $plan, $changed );
			}
			$out             = self::rewrite_content( $value, $plan );
			$plan['missing'] = array_merge( $plan['missing'], $out['missing'] );
			$changed         = $changed || $out['changed'];
			return $out['content'];
		};
	}

	/**
	 * Whether a text of a tree is read as the content of a post: it may name
	 * an image or a post by a shortcode, a block or the class of an image. A
	 * text without a space and a tag is none (an address with a query in
	 * brackets).
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function is_shown( $text ) {
		return 1 === preg_match( '/\[[A-Za-z]|<!--\s+wp:|(?i:wp-image-)/', $text ) && 1 === preg_match( '/[\s<]/', $text );
	}

	/**
	 * Whether a path of JSON is a background image of the block supports
	 * (…background.backgroundImage), at any depth: global styles, theme.json,
	 * blocks.*, elements.*.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is_background( $path ) {
		return 1 === preg_match( '/(?:^|\.)background\.backgroundImage\z/', (string) $path );
	}

	/**
	 * Whether an attribute of a block holds an address: by its name (url,
	 * href, link, src, or a name ending so) or by its value (beginning with
	 * http, //, /, ? or ./).
	 *
	 * @param string $path  Path in the attributes.
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_address( $path, $value ) {
		return AB_MCP_Sync_Urls::names_an_address( (string) substr( (string) strrchr( '.' . $path, '.' ), 1 ), (string) $value );
	}

	/**
	 * Whether a value holds CSS by its path: under a key css (global styles
	 * and theme.json: styles.css, styles.blocks.*.css; an attribute of a
	 * block).
	 *
	 * @param string $path Path of the value.
	 * @return bool
	 */
	public static function is_css( $path ) {
		return in_array( 'css', explode( '.', (string) $path ), true );
	}

	/**
	 * @param string $type    Type of BLOCKS.
	 * @param mixed  $value   Value.
	 * @param array  $attrs   All attributes.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return mixed
	 */
	private static function rewrite_ref( $type, $value, array $attrs, array &$plan, &$changed ) {
		switch ( $type ) {
			case 'background':
				if ( ! self::background_url( $attrs ) ) {
					$plan['missing'][] = array(
						'space' => 'spelling',
						'id'    => 0,
					);
					return $value;
				}
				return self::rewrite_id( 'post', $value, $plan, $changed );
			case 'post':
			case 'term':
			case 'user':
				return self::rewrite_id( $type, $value, $plan, $changed );
			case 'by_kind':
				$kind = isset( $attrs['kind'] ) ? (string) $attrs['kind'] : '';
				if ( 'post-type' === $kind ) {
					return self::rewrite_id( 'post', $value, $plan, $changed );
				}
				if ( 'taxonomy' === $kind ) {
					return self::rewrite_id( 'term', $value, $plan, $changed );
				}
				return $value;
			case 'post_list':
				if ( ! is_array( $value ) ) {
					return self::rewrite_id( 'post', $value, $plan, $changed );
				}
				foreach ( $value as $i => $item ) {
					$value[ $i ] = self::rewrite_id( 'post', $item, $plan, $changed );
				}
				return $value;
			case 'user_any':
				if ( is_array( $value ) ) {
					foreach ( $value as $i => $item ) {
						$value[ $i ] = self::rewrite_id( 'user', $item, $plan, $changed );
					}
					return $value;
				}
				if ( is_string( $value ) ) {
					$cuts = self::id_cuts( $value, '/,/', 'user', $plan );
					// The ids only: an author list holds no address.
					$sub             = array(
						'subs'    => array(),
						'pattern' => '',
					) + $plan;
					$out             = self::rewrite_text( $value, $sub, $cuts, $changed );
					$plan['missing'] = $sub['missing'];
					return $out;
				}
				return self::rewrite_id( 'user', $value, $plan, $changed );
			case 'tax_query':
				if ( ! is_array( $value ) ) {
					return $value;
				}
				foreach ( $value as $key => $item ) {
					if ( ( 'include' === $key || 'exclude' === $key ) && is_array( $item ) ) {
						foreach ( $item as $tax => $ids ) {
							$value[ $key ][ $tax ] = self::rewrite_terms( $ids, $plan, $changed );
						}
					} else {
						$value[ $key ] = self::rewrite_terms( $item, $plan, $changed );
					}
				}
				return $value;
			case 'term_objects':
				if ( ! is_array( $value ) ) {
					return $value;
				}
				foreach ( $value as $i => $item ) {
					if ( is_array( $item ) && isset( $item['id'] ) ) {
						$value[ $i ]['id'] = self::rewrite_id( 'term', $item['id'], $plan, $changed );
					}
				}
				return $value;
		}
		return $value;
	}

	/**
	 * @param mixed $ids     Term ids.
	 * @param array $plan    plan().
	 * @param bool  $changed Set when anything changed.
	 * @return mixed
	 */
	private static function rewrite_terms( $ids, array &$plan, &$changed ) {
		if ( ! is_array( $ids ) ) {
			return self::rewrite_id( 'term', $ids, $plan, $changed );
		}
		foreach ( $ids as $i => $id ) {
			$ids[ $i ] = self::rewrite_id( 'term', $id, $plan, $changed );
		}
		return $ids;
	}

	/**
	 * An id of the other side in the type it had (an int stays an int, a
	 * text of digits a text: the fields of the kinds' own rows store ids as
	 * text), only in the spelling of AB_MCP_Sync_Canon::id_spelling();
	 * another form writes nothing (missing: spelling), what holds no id
	 * stays.
	 *
	 * @param string $space   post, term or user.
	 * @param mixed  $value   Value.
	 * @param array  $plan    plan().
	 * @param bool   $changed Set when anything changed.
	 * @return mixed
	 */
	private static function rewrite_id( $space, $value, array &$plan, &$changed ) {
		$id = AB_MCP_Sync_Canon::id_spelling( $value );
		if ( null === $id ) {
			$plan['missing'][] = array(
				'space' => 'spelling',
				'id'    => 0,
			);
		}
		if ( ! $id ) {
			return $value;
		}
		$id = self::mapped_id( $plan, $space, $id );
		if ( null === $id ) {
			return $value;
		}
		$new = is_string( $value ) ? (string) $id : $id;
		if ( $new !== $value ) {
			$changed = true;
		}
		return $new;
	}

	/**
	 * The cuts of rewrite_text() for a text list of ids, split as the core
	 * splits it (AB_MCP_Sync_Canon::id_tokens()); an item in another
	 * spelling writes nothing (missing: spelling).
	 *
	 * @param string $text  Text.
	 * @param string $split See AB_MCP_Sync_Canon::id_tokens().
	 * @param string $space post or user.
	 * @param array  $plan  plan().
	 * @return array
	 */
	private static function id_cuts( $text, $split, $space, array &$plan ) {
		$cuts = array();
		foreach ( AB_MCP_Sync_Canon::id_tokens( $text, $split ) as $token ) {
			if ( null === $token['id'] ) {
				$plan['missing'][] = array(
					'space' => 'spelling',
					'id'    => 0,
				);
				continue;
			}
			$cuts[] = array(
				'at'    => $token['at'],
				'len'   => $token['len'],
				'space' => $space,
				'id'    => $token['id'],
			);
		}
		return $cuts;
	}

	/**
	 * Whether the background image of a block has a url beside its
	 * attachment id, as the editor writes them together.
	 *
	 * @param array $attrs Attributes.
	 * @return bool
	 */
	private static function background_url( array $attrs ) {
		$keys = array( 'style', 'background', 'backgroundImage', 'url' );
		return self::has_path( $attrs, $keys ) && is_string( self::get_path( $attrs, $keys ) );
	}

	/**
	 * @param array    $value Array.
	 * @param string[] $keys  Path.
	 * @return bool
	 */
	private static function has_path( array $value, array $keys ) {
		foreach ( $keys as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return false;
			}
			$value = $value[ $key ];
		}
		return true;
	}

	/**
	 * @param array    $value Array.
	 * @param string[] $keys  Path (has_path()).
	 * @return mixed
	 */
	private static function get_path( array $value, array $keys ) {
		foreach ( $keys as $key ) {
			$value = $value[ $key ];
		}
		return $value;
	}

	/**
	 * @param array    $value Array.
	 * @param string[] $keys  Path (of BLOCKS: none begins with "~", so the
	 *                        escaped keys of canon_leaves() are never meant).
	 * @param mixed    $item  New value.
	 * @return array
	 */
	private static function set_path( array $value, array $keys, $item ) {
		$key = array_shift( $keys );
		if ( array() === $keys ) {
			$value[ $key ] = $item;
			return $value;
		}
		$value[ $key ] = self::set_path( isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : array(), $keys, $item );
		return $value;
	}
}
