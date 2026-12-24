<?php
/**
 * Which pages of the free Elementor the takeover brings («klick-elementor»):
 * the one place that decides it, for the click and the AI alike, asked by
 * AB_MCP_Sync_Builder_Lock. It reads the stored rows alone, never Elementor,
 * so the copy, the live site and a later «Undo» read a page alike, also where
 * Elementor is switched off by then.
 *
 * Closed lists throughout: what stands on none (an element of an add-on, a
 * field nobody knows here, a value Elementor Pro stores) keeps the page on
 * the copy, since a page that looks wrong on the live site is worse than one
 * that stays. The names are those of Elementor 4.4.4; what each list leaves
 * out and why is in GRENZEN-ELEMENTOR.md.
 *
 * What a page that goes names, and how it is written there, is here as well:
 * its numbers by the shape of the data (targets()), one function for reading
 * (form()) and writing (written()). So is what a visitor sees of it
 * (shown()). Only what is made of the page on the live site asks Elementor
 * itself: whether it knows the elements (missing_here()) and the text of the
 * page (text_here()). And how it runs on a site, for the comparison of both
 * before the click (here(), apart()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/builders/class-builders.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-json.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-net.php';

/**
 * Class AB_MCP_Sync_Elementor
 */
final class AB_MCP_Sync_Elementor {

	/** The field that says a page is built with Elementor (Document::BUILT_WITH_ELEMENTOR_META_KEY). */
	const MODE = '_elementor_edit_mode';

	/** The field with the tree of the page, a list in JSON. */
	const DATA = '_elementor_data';

	/** The field with the settings of the page itself, serialized. */
	const SETTINGS = '_elementor_page_settings';

	/** The field with the kind of document. */
	const KIND = '_elementor_template_type';

	/** The fields that decide together what a visitor sees, the mode first. */
	const SHOWS = array( self::MODE, self::DATA, self::SETTINGS, self::KIND );

	/** The fields Elementor Pro and Elementor note their version in. */
	const PRO     = '_elementor_pro_version';
	const VERSION = '_elementor_version';

	/** How the name of every field of Elementor begins. */
	const PREFIX = '_elementor_';

	/** What Elementor makes by itself from the tree, on each site its own; and which import a post came with, for the way back of that import on its own site. */
	const GENERATED = array( '_elementor_oembed_cache', '_elementor_import_session_id', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_elementor_markdown_cache', '_elementor_controls_usage', '_elementor_data_last_editor', '_elementor_used_global_class', '_elementor_used_global_class_preview', '_elementor_global_class_usage_indexed', '_elementor_global_class_usage_indexed_preview', '_elementor_agents_inline_cache' );

	/** The same, by how the name begins (Migrations_Cache). */
	const GENERATED_PREFIX = '_elementor_migrations_state';

	/** The kinds of document: a page and a post; empty is the kind of the post itself (Documents_Manager::get()). */
	const KINDS = array( '', 'wp-page', 'wp-post' );

	/** The elements that hold others (elType). */
	const STRUCTURES = array( 'section', 'column', 'container' );

	/**
	 * The widgets (widgetType). Each went live on a page of its own in the
	 * measurement with Elementor 4.4.4 of 24.12.2026 and looked the same there
	 * (GRENZEN-ELEMENTOR.md); a new one needs that first.
	 */
	const WIDGETS = array(
		'heading', 'text-editor', 'image', 'button', 'image-box', 'image-gallery', 'image-carousel',
		'divider', 'spacer', 'icon', 'icon-box', 'icon-list', 'star-rating', 'rating', 'counter', 'progress', 'testimonial', 'tabs', 'accordion', 'toggle', 'social-icons', 'alert', 'video', 'audio', 'google_maps', 'menu-anchor', 'text-path', 'html',
	);

	/** The keys of an element (Element_Base::get_raw_data(), Widget_Base::get_raw_data()). */
	const KEYS = array( 'id', 'elType', 'widgetType', 'isInner', 'isLocked', 'settings', 'elements' );

	/** The same of Elementor 4, whose values carry a type each: the four that went live in the measurement of 24.12.2026. */
	const ATOMIC_STRUCTURES = array( 'e-flexbox' );
	const ATOMIC_WIDGETS    = array( 'e-heading', 'e-image', 'e-button' );

	/** The keys such an element has besides (Has_Atomic_Base::get_data_for_save()). */
	const ATOMIC_KEYS = array( 'styles', 'interactions', 'editor_settings', 'version' );

	/** The keys of an element that hold a list, each read by elements(); under any other a plain value stands. */
	const LISTS = array( 'settings', 'elements', 'styles', 'interactions', 'editor_settings' );

	/**
	 * The types of their values: every get_key() under
	 * modules/atomic-widgets/prop-types, without unknown and the queries
	 * (query-array, query-filter, query-filter-array), which name objects no
	 * reader here knows. What holds for the whole site is elsewhere in
	 * Elementor and not here: dynamic values, components, variables.
	 */
	const TYPES = array(
		'attributes', 'backdrop-filter', 'background', 'background-color-overlay', 'background-gradient-overlay', 'background-image-overlay', 'background-image-position-offset', 'background-image-size-scale', 'background-overlay', 'blur', 'boolean', 'border-radius-v2', 'border-width-v2', 'box-shadow',
		'classes', 'color', 'color-stop', 'color-tone', 'css-filter-func', 'date-range', 'date-string', 'date-time', 'dimensions', 'drop-shadow', 'email', 'emails', 'escaped-html', 'filter', 'flex', 'font-family', 'gradient-color-stop', 'grid-track-size',
		'html', 'html-v2', 'html-v3', 'hue-rotate', 'icon', 'image', 'image-attachment-id', 'image-src', 'intensity', 'key-value', 'layout-direction', 'link', 'number', 'number-range', 'object-position', 'options', 'perspective-origin', 'query', 'responsive',
		'selection-size', 'shadow', 'size', 'span', 'string', 'string-array', 'stroke', 'svg-src', 'time-range', 'time-string', 'transform', 'transform-functions', 'transform-move', 'transform-origin', 'transform-rotate', 'transform-scale', 'transform-skew', 'transition', 'union', 'url', 'video-attachment-id', 'video-src',
	);

	/** The settings whose text becomes attributes of a tag, their names too («name|value,…»: the control for a link, Utils::parse_custom_attributes(); Elementor Pro at every element). */
	const ATTRIBUTES = array( 'custom_attributes', '_attributes' );

	/** The settings whose text becomes the name of a tag, and what Elementor offers there (Utils::ALLOWED_HTML_WRAPPER_TAGS, without form); a plugin on one site may allow more. */
	const TAG_SETTINGS = array( 'html_tag', 'header_size', 'title_size', 'title_tag', 'title_html_tag', 'tag' );
	const TAGS         = array( '', 'a', 'article', 'aside', 'button', 'div', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'main', 'nav', 'p', 'section', 'span' );

	/** The locks of the general check of a value it could not take: the page stays for the builder, with one of them as its reason (unread()). */
	const UNREAD = array( 'unreadable_value', 'php_object', 'script', 'html_outside_kses' );

	/** The types of post the number of an image, a video or an icon of its own may name. */
	const FILE = array( 'attachment' );

	/** Those the link of an element of Elementor 4 may name (Link_Transformer asks get_post()), of the kinds the click brings; any other only where it is proven the same (AB_MCP_Sync_Field_Refs::proven()). */
	const LINKED = array( 'post', 'page', 'attachment' );

	/** How large a tree may be (large()): what one click reads in about five seconds, its nine readings together, where the live site had a small page before. */
	const MAX_BYTES = 300000;

	/**
	 * The values that measure something, by their keys, the first of which has
	 * to stand there: get_default_value() of the controls slider, dimensions,
	 * gaps (with the size a container had before), image-dimensions,
	 * box-shadow and text-shadow.
	 */
	const MEASURES = array(
		array( 'unit', 'size', 'sizes' ),
		array( 'unit', 'top', 'right', 'bottom', 'left', 'isLinked' ),
		array( 'unit', 'column', 'row', 'isLinked', 'size' ),
		array( 'width', 'height' ),
		array( 'horizontal', 'vertical', 'blur', 'spread', 'color' ),
	);

	/**
	 * The settings of Elementor that hold a plain number of their own: its
	 * controls of the type number and those with a choice of numbers, in
	 * includes/elements, includes/widgets and the groups flex-item, background
	 * and typography under includes/controls, each also for a device
	 * (Breakpoints_Manager).
	 */
	const COUNTS = '/^(?:_?(?:z_index|animation_delay|grid_row|grid_column)|_inline_size|_column_size|space_between_widgets|structure|_?flex_(?:grow|shrink|order_custom)|(?:\w+_)?(?:font_weight|slideshow_slide_duration|slideshow_transition_duration|video_start|video_end)|starting_number|ending_number|duration|autoplay_speed|speed|slides_to_show|slides_to_scroll|gallery_columns|columns|text_columns|rating|rating_value|rating_scale|aspect_ratio|start|end)(?:_(?:widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile))?\z/';

	/** The settings of the site kit that are the site's own, no design of a page (Settings_Site_Identity, each export false). */
	const IDENTITY = array( 'site_name', 'site_description', 'site_logo', 'site_favicon' );

	/** Those Elementor makes from others each time the site settings are saved (Settings_Layout::before_save()): the breakpoints they come from count. */
	const DERIVED = array( 'viewport_md', 'viewport_lg' );

	/** Its lists of colours and fonts, each entry with an id and a title. */
	const PALETTES = array( 'system_colors', 'custom_colors', 'system_typography', 'custom_typography' );

	/** What a variable of Elementor 4 says of its list and its times, no value of it (Variables_Collection, Variable). */
	const NOTED = array( 'order', 'created_at', 'updated_at', 'deleted_at' );

	/** A version as Elementor names its own. */
	const RELEASE = '/^[0-9A-Za-z.+-]{1,40}\z/';

	/** How the id of a class of the whole site begins (Global Classes); one of the element itself begins with e-. */
	const SITE_CLASS = 'g-';

	/**
	 * Why a page built with Elementor stays on the copy, as the at of its lock
	 * names it (type:sidebar, field:…); '' where it goes. With an empty tree
	 * Elementor shows post_content: an ordinary page, where its contents stand
	 * there.
	 *
	 * @param array $row  The post's row (AB_MCP_Sync_Rows::post()).
	 * @param array $meta Its meta rows (AB_MCP_Sync_Rows::meta()), by meta_id.
	 * @return string
	 */
	public static function judge( array $row, array $meta ) {
		$fields = self::fields( $meta );
		foreach ( $fields as $key => $values ) {
			$key = (string) $key;
			if ( ! in_array( $key, array_merge( self::SHOWS, array( self::PRO, self::VERSION ) ), true ) && ! self::generated( $key ) ) {
				return 'field:' . self::name( $key );
			}
			// Elementor reads the first row alone, the takeover brings them all.
			if ( in_array( $key, self::SHOWS, true ) && 1 < count( $values ) ) {
				return 'rows:' . $key;
			}
		}
		if ( is_serialized( $fields[ self::MODE ][0] ?? '' ) ) {
			return 'mode';
		}
		if ( ! in_array( $fields[ self::KIND ][0] ?? '', self::KINDS, true ) ) {
			return 'kind:' . self::name( $fields[ self::KIND ][0] );
		}
		if ( array() !== array_diff( $fields[ self::PRO ] ?? array(), array( '' ) ) ) {
			return 'pro';
		}
		$raw      = $fields[ self::SETTINGS ][0] ?? '';
		$read     = AB_MCP_Sync_Canon::unserialized( $raw );
		$settings = '' === $raw ? array() : ( $read['ok'] ? $read['value'] : null );
		if ( ! is_array( $settings ) ) {
			return 'settings';
		}
		$why = self::values( $settings );
		if ( '' !== $why ) {
			return $why;
		}
		$raw = $fields[ self::DATA ][0] ?? '';
		if ( self::large( $raw ) ) {
			return 'size';
		}
		// json_decode() counts the innermost value as a level of its own.
		$tree = '' === $raw ? array() : ( '[' === $raw[0] ? json_decode( $raw, true, AB_MCP_Sync_Canon::MAX_DEPTH + 1 ) : null );
		if ( array() === $tree ) {
			return '' === trim( (string) ( $row['post_content'] ?? '' ) ) ? 'empty' : '';
		}
		$why = is_array( $tree ) && null !== self::read( self::DATA, $raw ) ? self::elements( $tree ) : 'data';
		return '' === $why && self::loses( $raw ) ? 'json' : $why;
	}

	/**
	 * Whether a tree in another spelling than Elementor's would lose a part
	 * once it is written anew for the numbers of the other site: a number
	 * that reads back as another type (1.0), a key stored twice. Asked before
	 * anything is written, since those numbers may be known only then
	 * (written() asks the first once more).
	 *
	 * @param string $raw As stored, a tree that reads.
	 * @return bool
	 */
	private static function loses( $raw ) {
		$tree = self::read( self::DATA, $raw );
		$json = AB_MCP_Sync_Json::encode( $tree, 'wp_json_encode' );
		if ( $json === $raw ) {
			return false;
		}
		return serialize( self::read( self::DATA, $json ) ) !== serialize( $tree ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- two trees compared, nothing stored.
			|| count( AB_MCP_Sync_Json::string_spans( $json ) ) !== count( AB_MCP_Sync_Json::string_spans( $raw ) );
	}

	/**
	 * Whether a tree is larger than one click reads in its time (MAX_BYTES):
	 * every address counted alike and no number, since those are others on the
	 * other site. A page near the limit would else go on the copy and lock on
	 * the live site as soon as it is written.
	 *
	 * @param string $raw As stored.
	 * @return bool Also where PCRE gives up.
	 */
	private static function large( $raw ) {
		if ( strlen( $raw ) <= self::MAX_BYTES / 2 ) {
			return false;
		}
		$alike = preg_replace( array( '~https?:(?:\\\\?/){2}(?:[^"\\\\]|\\\\/)*+~', '~\d++~' ), array( str_repeat( 'u', 40 ), '' ), $raw );
		return ! is_string( $alike ) || strlen( $alike ) > self::MAX_BYTES;
	}

	/**
	 * Whether Elementor makes this field by itself (GENERATED): never compared,
	 * packed or written (AB_MCP_Sync_Exclusions::post_meta()).
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function generated( $key ) {
		return in_array( (string) $key, self::GENERATED, true ) || 0 === strpos( (string) $key, self::GENERATED_PREFIX );
	}

	/* ------------------------------------------- what a visitor sees */

	/**
	 * The tree a visitor sees of a post, as stored: where the mode is on and
	 * the tree reads and is not empty, as Elementor asks both. Its post_content
	 * is then a text Elementor made from it: never compared, packed or taken
	 * over. Null for every other post, which shows its post_content, also one
	 * whose old tree is still stored under a mode that is off.
	 *
	 * @param array $meta Meta rows.
	 * @return string|null
	 */
	public static function shown( array $meta ) {
		$fields = self::fields( $meta );
		$raw    = $fields[ self::DATA ][0] ?? '';
		return in_array( $fields[ self::MODE ][0] ?? '', array( '', '0' ), true ) || in_array( self::read( self::DATA, $raw ), array( null, array() ), true ) ? null : $raw;
	}

	/**
	 * Meta rows of the fields a step writes (AB_MCP_Sync_Post_Writer::target_of()).
	 *
	 * @param array<string,array> $values Key => its values.
	 * @return array
	 */
	public static function rows_of( array $values ) {
		$rows = array();
		foreach ( $values as $key => $list ) {
			foreach ( $list as $value ) {
				$rows[] = array(
					'key'   => (string) $key,
					'value' => is_array( $value ) ? serialize( $value ) : (string) $value, // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as maybe_serialize() stores an array.
				);
			}
		}
		return $rows;
	}

	/**
	 * Whether one of two states of a post is one of Elementor, or its tree is
	 * another one in them, also an old one nobody sees (somebody may open the
	 * page with Elementor again): the caches Elementor made of it are emptied
	 * then, and all of it goes back together.
	 *
	 * @param array $to   Meta rows after.
	 * @param array $from Those before.
	 * @return bool
	 */
	public static function built( array $to, array $from ) {
		$to   = self::fields( $to );
		$from = self::fields( $from );
		return ( $to[ self::DATA ] ?? array() ) !== ( $from[ self::DATA ] ?? array() ) || array() !== array_diff( array( $to[ self::MODE ][0] ?? '', $from[ self::MODE ][0] ?? '' ), array( '', '0' ) );
	}

	/**
	 * The parts of a post that say together what a visitor sees of it: back
	 * they go together or not at all.
	 *
	 * @return string[]
	 */
	public static function together() {
		return array_merge( array( 'row', 'meta:_wp_page_template' ), array_map( static fn( $key ) => 'meta:' . $key, self::SHOWS ) );
	}

	/**
	 * The parts of a post in the order they are written, so that no visitor
	 * sees a half page where one of them is refused: a page that comes to show
	 * its tree gets the tree and what belongs to it while its contents still
	 * show, then the mode, and the text made from it last; one that comes to
	 * show its contents gets these first, then loses the mode. Any other as
	 * they are.
	 *
	 * @param array[] $parts Each with part, its name.
	 * @param array   $from  The meta rows before.
	 * @param array   $to    Those after.
	 * @return array[]
	 */
	public static function in_order( array $parts, array $from, array $to ) {
		$shows = null !== self::shown( $to );
		if ( $shows === ( null !== self::shown( $from ) ) ) {
			return $parts;
		}
		$first = array();
		foreach ( $shows ? array( 'meta:' . self::SETTINGS, 'meta:' . self::KIND, 'meta:' . self::DATA, 'meta:' . self::MODE ) : array( 'row', 'meta:' . self::MODE ) as $name ) {
			foreach ( $parts as $k => $part ) {
				if ( $name === $part['part'] ) {
					$first[] = $part;
					unset( $parts[ $k ] );
				}
			}
		}
		return array_merge( $first, array_values( $parts ) );
	}

	/* ------------------------------------ how it runs on the two sites */

	/**
	 * The elements a visitor sees a page through, each name once; none for a
	 * post that shows its contents (shown()).
	 *
	 * @param array $meta Meta rows.
	 * @return string[]
	 */
	public static function used( array $meta ) {
		$out  = array();
		$walk = static function ( $elements ) use ( &$walk, &$out ) {
			foreach ( is_array( $elements ) ? $elements : array() as $one ) {
				if ( is_array( $one ) ) {
					$name         = self::name( $one['widgetType'] ?? $one['elType'] ?? null );
					$out[ $name ] = $name;
					$walk( $one['elements'] ?? null );
				}
			}
		};
		$walk( json_decode( (string) self::shown( $meta ), true, AB_MCP_Sync_Canon::MAX_DEPTH + 1 ) );
		sort( $out );
		return $out;
	}

	/**
	 * How Elementor runs on this site, for the other one to compare
	 * (apart()): its version, null where it does not run; the elements of the
	 * lists above it does not have here (switched off, or not in this
	 * version); and the SHA-256 of what of its settings says how a page looks.
	 *
	 * @return array{design:string,off:string[],version:string|null}
	 */
	public static function here() {
		$off     = self::lacking( array_merge( self::STRUCTURES, self::WIDGETS, self::ATOMIC_STRUCTURES, self::ATOMIC_WIDGETS ) );
		$version = null === $off || ! defined( 'ELEMENTOR_VERSION' ) ? '' : (string) ELEMENTOR_VERSION;
		return array(
			'design'  => self::design(),
			'off'     => (array) $off,
			'version' => 1 === preg_match( self::RELEASE, $version ) ? $version : null,
		);
	}

	/**
	 * Whether a value is one here() gives.
	 *
	 * @param mixed $value Of a manifest.
	 * @return bool
	 */
	public static function shaped( $value ) {
		return is_array( $value ) && array( 'design', 'off', 'version' ) === array_keys( $value )
			&& is_string( $value['design'] ) && 1 === preg_match( '/^[0-9a-f]{64}\z/', $value['design'] )
			&& is_array( $value['off'] ) && array_is_list( $value['off'] ) && count( $value['off'] ) <= 200 && ! in_array( '?', array_map( array( __CLASS__, 'name' ), $value['off'] ), true )
			&& ( null === $value['version'] || ( is_string( $value['version'] ) && 1 === preg_match( self::RELEASE, $value['version'] ) ) );
	}

	/**
	 * Why a page would look otherwise on this site than on the copy, as the
	 * operation of its lock (AB_MCP_Sync_Kinds::LOCKS); '' where it would not.
	 * One answer, the first that holds, each with a sentence of its own: what
	 * a person cannot lift first, then what helps most.
	 *
	 * @param string[]   $names used() of the page on the copy.
	 * @param array|null $there here() of the copy; null where it does not say it.
	 * @param array      $here  here() of this site.
	 * @return string
	 */
	public static function apart( array $names, $there, array $here ) {
		if ( null !== AB_MCP_Builders::markup_meta_refusal( self::DATA ) ) {
			return 'builder_right';
		}
		if ( null === $here['version'] ) {
			return 'builder_inactive';
		}
		$off = array_values( array_intersect( $names, $here['off'] ) );
		if ( ! is_array( $there ) ) {
			return 'builder_design';
		}
		if ( $there['version'] !== $here['version'] ) {
			// An older version here is what lacks it: the sentence that says so.
			return array() !== $off && ! self::switched_off( $off[0] ) && version_compare( $here['version'], (string) $there['version'], '<' ) ? 'builder_missing' : 'builder_site';
		}
		if ( array() !== array_intersect( $names, $there['off'] ) || $there['design'] !== $here['design'] ) {
			return 'builder_design';
		}
		return array() === $off ? '' : ( self::switched_off( $off[0] ) ? 'builder_off' : 'builder_design' );
	}

	/**
	 * Why this site cannot show a page, asked once more right before it is
	 * written: the operation of its lock and its at, as judge(): Elementor
	 * does not run here (site), or does not have an element of it
	 * (site:button).
	 *
	 * @param string[] $names used().
	 * @return array{0:string,1:string}|null Null where it can.
	 */
	public static function missing_here( array $names ) {
		$off = self::lacking( $names );
		if ( null === $off ) {
			return array( 'builder_inactive', 'site' );
		}
		return array() === $off ? null : array( self::switched_off( $off[0] ) ? 'builder_off' : 'builder_missing', 'site:' . $off[0] );
	}

	/**
	 * The elements of these Elementor does not have on this site.
	 *
	 * @param string[] $names Names.
	 * @return string[]|null Null where Elementor does not run here or breaks.
	 */
	private static function lacking( array $names ) {
		$plugin = self::plugin();
		try {
			return null === $plugin ? null : array_values(
				array_filter(
					$names,
					static function ( $name ) use ( $plugin ): bool {
						$holds = in_array( $name, array_merge( self::STRUCTURES, self::ATOMIC_STRUCTURES ), true );
						return ! is_object( $plugin->elements_manager->get_element( $holds ? $name : 'widget', $holds ? null : $name ) );
					}
				)
			);
		} catch ( \Throwable $e ) {
			unset( $e );
			return null;
		}
	}

	/**
	 * Whether an element Elementor does not have here is switched off by a
	 * person: in its Element Manager, or, for the container and the elements
	 * of Elementor 4, as a feature in its settings.
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	private static function switched_off( $name ) {
		if ( in_array( $name, (array) self::stored( 'elementor_disabled_elements' ), true ) ) {
			return true;
		}
		$feature  = in_array( $name, array_merge( self::ATOMIC_STRUCTURES, self::ATOMIC_WIDGETS ), true ) ? 'e_atomic_elements' : 'container';
		$features = 'container' === $feature && 'container' !== $name ? null : self::plugin()->experiments ?? null;
		return is_object( $features ) && null !== $features->get_features( $feature ) && ! $features->is_feature_active( $feature );
	}

	/**
	 * What of the settings of Elementor says how a page looks: those of the
	 * active site kit, its fonts and colours, whether Google fonts load, the
	 * default styles of Elementor 4 and its variables. The addresses of both
	 * sites are neutral, and a file of the kit counts by its address alone: its
	 * number is each site's own. A colour or a font of the kit counts by its
	 * id, as the pages name it, not by its title or its place in the list.
	 *
	 * @return string SHA-256.
	 */
	private static function design() {
		$kit   = (int) self::stored( 'elementor_active_kit' );
		$field = static function ( $id, $key ): array {
			$value = AB_MCP_Sync_Canon::unserialized( AB_MCP_Sync_Rows::meta_values( 'post', (int) $id, $key )[0] ?? '' )['value'];
			return is_array( $value ) ? $value : array();
		};
		$plain = static function ( $value ) use ( &$plain ) {
			return is_array( $value ) ? array_map( $plain, array_diff_key( $value, array_key_exists( 'url', $value ) ? array( 'id' => 1 ) : array() ) ) : $value;
		};
		$acc   = AB_MCP_Sync_Canon::acc();
		$ctx   = AB_MCP_Sync_Canon::context( array( home_url(), (string) ( AB_MCP_Staging::record()['pair']['partner_url'] ?? '' ) ) );
		$by_id = static function ( $value, $key ) {
			if ( is_array( $value ) && in_array( $key, self::PALETTES, true ) ) {
				$value = array_map( static fn( $one ) => is_array( $one ) ? array_diff_key( $one, array( 'title' => 1 ) ) : $one, array_column( $value, null, '_id' ) );
				ksort( $value, SORT_STRING );
			}
			return $value;
		};
		$look  = array();
		foreach ( array_diff_key( $field( $kit, self::SETTINGS ), array_flip( array_merge( self::IDENTITY, self::DERIVED ) ) ) as $key => $value ) {
			// One saved as its default is none: the editor sends some along whoever saves what.
			$value  = $by_id( $value, $key );
			$preset = self::preset( $kit, (string) $key );
			if ( null === $preset || $value !== $by_id( $preset[0], $key ) ) {
				$look[ $key ] = $value;
			}
		}
		$own   = json_decode( AB_MCP_Sync_Rows::meta_values( 'post', $kit, '_elementor_global_variables' )[0] ?? '', true );
		$own   = is_array( $own['data'] ?? null ) ? $own['data'] : array();
		$looks = array(
			'kit'    => $plain( $look ),
			'vars'   => array_map( static fn( $one ) => is_array( $one ) ? array( 'gone' => isset( $one['deleted_at'] ) ) + array_diff_key( $one, array_flip( self::NOTED ) ) : $one, $own ),
			'styles' => array_map( static fn( $id ) => $field( $id, '_elementor_default_style_data' ), $field( $kit, '_elementor_default_styles_post_ids' ) ),
			'fonts'  => '1' === (string) ( self::stored( 'elementor_google_font' ) ?? '1' ),
			'own'    => array( ! empty( self::stored( 'elementor_disable_color_schemes' ) ), ! empty( self::stored( 'elementor_disable_typography_schemes' ) ) ),
		);
		return hash( 'sha256', AB_MCP_Sync_Canon::encode( AB_MCP_Sync_Canon::value( serialize( $looks ), $ctx, $acc, 'post', self::SETTINGS ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as the walk of a stored value takes it, nothing stored.
	}

	/**
	 * What Elementor takes for a setting of the site kit nobody saved, asked
	 * of Elementor itself (the default of its control).
	 *
	 * @param int    $kit The kit.
	 * @param string $key Its setting.
	 * @return array|null In a list of its own, [] where the control has none; null where Elementor does not know the control here: what is saved counts then.
	 */
	private static function preset( $kit, $key ) {
		$documents = self::plugin()->documents ?? null;
		try {
			$document = is_object( $documents ) ? $documents->get( $kit ) : null;
			$control  = is_object( $document ) ? $document->get_controls( $key ) : null;
			return is_array( $control ) ? array( $control['default'] ?? array() ) : null;
		} catch ( \Throwable $e ) {
			unset( $e );
			return null;
		}
	}

	/**
	 * An option of Elementor as stored, unpacked; null where there is none.
	 *
	 * @param string $name Name.
	 * @return mixed
	 */
	private static function stored( $name ) {
		$row = AB_MCP_Sync_Rows::option( $name );
		return is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] )['value'] : null;
	}

	/**
	 * The text of a page Elementor keeps in post_content, made here from the
	 * tree with the numbers and addresses of this site: that of the copy may
	 * hold its own where nothing here reads them (Base64 in the link of a
	 * gallery). It draws every element, so it is asked only right before the
	 * page is written.
	 *
	 * @param string $raw shown(), as it will be stored here.
	 * @return string|null Null where Elementor does not run here or breaks.
	 */
	public static function text_here( $raw ) {
		$plugin = self::plugin();
		$level  = ob_get_level();
		try {
			$text = null === $plugin ? null : $plugin->db->get_plain_text_from_data( json_decode( $raw, true, AB_MCP_Sync_Canon::MAX_DEPTH + 1 ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			$text = null;
		}
		while ( ob_get_level() > $level && ob_end_clean() ) {
			continue;
		}
		return is_string( $text ) ? $text : null;
	}

	/**
	 * Elementor as it runs on this site; null where it does not.
	 *
	 * @return object|null
	 */
	private static function plugin() {
		$plugin = class_exists( '\Elementor\Plugin', false ) ? \Elementor\Plugin::$instance : null;
		return is_object( $plugin ) && is_object( $plugin->elements_manager ?? null ) && is_object( $plugin->db ?? null ) && is_callable( array( $plugin->elements_manager, 'get_element' ) ) && is_callable( array( $plugin->db, 'get_plain_text_from_data' ) ) ? $plugin : null;
	}

	/* ------------------------------------- the general check of the tree */

	/**
	 * The tree unpacked, for the check of its credentials, scripts and tags
	 * (AB_MCP_Sync_Credentials::unit()), which would read the stored JSON as
	 * HTML: there every quote stands behind a backslash, so an attribute with
	 * a space in it (style="text-align: center;") falls apart into names no
	 * list has. Only where the stored text is byte for byte what Elementor
	 * writes for this tree, objects and lists apart: a key stored twice, whose
	 * first value unpacking drops, is still in the bytes that go live. A name
	 * is no text that check reads: one that is more than a name keeps the page
	 * (values()).
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return array|null Null for any other field, and for a tree in another spelling: read as it is stored.
	 */
	public static function unpacked( $key, $raw ) {
		$tree = self::DATA === $key ? self::read( $key, $raw ) : null;
		if ( null === $tree || AB_MCP_Sync_Json::encode( $tree, 'wp_json_encode' ) !== (string) $raw ) {
			return null;
		}
		return json_decode( $raw, true, AB_MCP_Sync_Canon::MAX_DEPTH + 1 );
	}

	/**
	 * The net (AB_MCP_Sync_Net::check()) over a tree unpacked(): over the
	 * stored text as over any other, and over each of its texts() to its end.
	 *
	 * The net follows MAX_DEPTH decodings of a text and locks what lies deeper.
	 * In the stored JSON a slash, an umlaut and a quote are one each, so an
	 * ordinary text with an &amp; in it never comes to its end there. That
	 * alone says nothing once every text was read to its own end, and is left
	 * out; all the net finds in the stored text counts.
	 *
	 * One click reads a page several times in a request.
	 *
	 * @param array  $acc        Accumulator.
	 * @param array  $mark       AB_MCP_Sync_Net::mark() before the unit was read.
	 * @param string $kind       Kind.
	 * @param string $at         The unit.
	 * @param string $raw        As stored.
	 * @param array  $tree       unpacked().
	 * @param array  $ctx        Context.
	 * @param bool   $references As AB_MCP_Sync_Net::check(), for the stored text.
	 */
	public static function net( array &$acc, array $mark, $kind, $at, $raw, array $tree, array $ctx, $references ) {
		if ( self::large( $raw ) ) {
			// The page stays for its size (judge()): not read, so never clean.
			AB_MCP_Sync_Canon::too_deep( $acc, $at . ':net', $kind );
			return;
		}
		// The very same bytes under the same names of this site, once a reading
		// of them left every list of the accumulator as it was: their
		// credentials are not read again.
		static $clean = array();
		$start        = $acc;
		$same         = hash( 'sha256', implode( ' ', AB_MCP_Redactor::extra_keys() ) . "\n" . $raw );
		if ( isset( $clean[ $same ] ) && ! $references ) {
			return;
		}
		// check() reads no further in a unit with a lock since its mark: each
		// text has a mark of its own, so what one holds ends its own check
		// alone, never that of another.
		foreach ( isset( $clean[ $same ] ) ? array() : self::texts( $tree ) as $text ) {
			AB_MCP_Sync_Net::check( $acc, array( 'locks' => count( $acc['locks'] ) ) + $mark, $kind, $at, $text, $ctx, false, true );
		}
		$before = array_intersect_key( $acc, array_flip( array( 'locks', 'deep', 'unread' ) ) );
		AB_MCP_Sync_Net::check( $acc, array( 'locks' => count( $acc['locks'] ) ) + $mark, $kind, $at, $raw, $ctx, $references, true );
		// Left out is only that the stored text did not come to its end, where
		// this last check noted it, and nothing noted before it.
		$end   = $at . ':net';
		$other = static fn( $one ): bool => 'depth:' . $end !== $one && $end !== $one && ! ( is_array( $one ) && $end === $one['at'] && '*:unreadable_value' === $one['key'] );
		foreach ( array( 'locks', 'deep', 'unread' ) as $list ) {
			$known        = $before[ $list ] ?? array();
			$acc[ $list ] = array_merge( $known, array_values( array_filter( array_slice( $acc[ $list ] ?? array(), count( $known ) ), $other ) ) );
		}
		if ( $acc === $start && count( $acc['locks'] ) === $mark['locks'] ) {
			$clean[ $same ] = true;
		}
	}

	/**
	 * Every text of a tree the net reads on its own: each name, each value,
	 * and each value beside its name with the path above it, and beside every
	 * name an entry above it gives it (name or key: for all under its value),
	 * as they stand in plain text.
	 *
	 * @param array    $value Unpacked.
	 * @param string   $path  Its path.
	 * @param string[] $given The names the entries above give it.
	 * @return string[] Each once.
	 */
	private static function texts( array $value, $path = '', array $given = array() ) {
		$out  = array();
		$here = array_filter( array_intersect_key( $value, array_flip( AB_MCP_Sync_Credentials::NAME_KEYS ) ), static fn( $name ): bool => is_string( $name ) && '' !== $name );
		foreach ( $value as $key => $item ) {
			// The place in a list is no name: what a hundred widgets have alike is read once.
			$at    = is_int( $key ) ? $path : ( '' === $path ? $key : $path . '.' . $key );
			$names = 'value' === $key ? array_merge( $given, array_values( $here ) ) : $given;
			if ( is_string( $key ) ) {
				$out[ $key ] = $key;
			}
			if ( is_array( $item ) ) {
				$out += self::texts( $item, $at, $names );
			} elseif ( is_scalar( $item ) && '' !== (string) $item ) {
				$out[ (string) $item ] = (string) $item;
				foreach ( array_filter( array_merge( array( $at ), $names ), 'strlen' ) as $name ) {
					// A name of the net has 256 characters at most: the end of a longer path.
					$text         = '"' . substr( $name, -200 ) . '": "' . $item . '"';
					$out[ $text ] = $text;
				}
			}
		}
		return array_map( 'strval', $out );
	}

	/**
	 * Why a page stays for what the general check could not take in its tree
	 * or its settings, as judge(); '' where it took all of it.
	 *
	 * @param array $acc Accumulator, after the page was read (locks, deep).
	 * @return string
	 */
	public static function unread( array $acc ) {
		$ours = static fn( $at ): bool => 1 === preg_match( '/^meta:(?:' . self::DATA . '|' . self::SETTINGS . ')(?![A-Za-z0-9_-])/', (string) $at );
		foreach ( $acc['locks'] as $lock ) {
			$op = (string) substr( (string) strrchr( $lock['key'], ':' ), 1 );
			if ( in_array( $op, self::UNREAD, true ) && $ours( $lock['at'] ) ) {
				return 'unread:' . $op;
			}
		}
		return array() === array_filter( $acc['deep'] ?? array(), $ours ) ? '' : 'unread:unreadable_value';
	}

	/* -------------------------------------------- what a page names */

	/**
	 * The numbers of a tree or of settings that name a post, by the shape of
	 * the data: id beside url is a file of the media library, wherever it
	 * stands (an image, an entry of a gallery, a background, an icon of its
	 * own); with a type of Elementor 4 as typed() says. An empty id names none.
	 *
	 * @param mixed  $value Decoded.
	 * @param string $path  Its path.
	 * @return array<string,array{0:mixed,1:string[]}> Path => the number as stored, and the types of post it may name.
	 */
	public static function targets( $value, $path = '' ) {
		$out   = array();
		$value = is_object( $value ) ? get_object_vars( $value ) : $value;
		if ( ! is_array( $value ) ) {
			return $out;
		}
		$at = '' === $path ? '' : $path . '.';
		list( $name, $id, $types ) = array_key_exists( 'url', $value ) ? array( 'id', $value['id'] ?? null, self::FILE ) : self::typed( $value );
		if ( is_scalar( $id ) && 0 !== AB_MCP_Sync_Canon::id_spelling( $id ) ) {
			$out[ $at . $name ] = array( $id, $types );
		}
		foreach ( $value as $key => $item ) {
			$out += self::targets( $item, $at . $key );
		}
		return $out;
	}

	/**
	 * The number in a value of Elementor 4 that names a post, by its type: an
	 * image or a video of the library, or the id of the post a link leads to
	 * (query), which has a type of its own again.
	 *
	 * @param array $value Decoded.
	 * @return array{0:string,1:mixed,2:string[]} Its path in the value, the number as stored (null for any other type), and the types of post it may name.
	 */
	private static function typed( array $value ) {
		$type = $value['$$type'] ?? null;
		$one  = $value['value'] ?? null;
		if ( 'query' === $type ) {
			$id = ( (array) $one )['id'] ?? null;
			return is_scalar( $id ) ? array( 'value.id', $id, self::LINKED ) : array( 'value.id.value', ( (array) $id )['value'] ?? null, self::LINKED );
		}
		return array( 'value', in_array( $type, array( 'image-attachment-id', 'video-attachment-id' ), true ) ? $one : null, self::FILE );
	}

	/**
	 * targets() of a stored field; null for any but the tree and the settings
	 * of the page, and where it does not read.
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return array|null
	 */
	public static function named( $key, $raw ) {
		$value = self::read( $key, $raw );
		return null === $value ? null : self::targets( $value );
	}

	/**
	 * The posts the links of a stored field name (LINKED), of whatever kind they
	 * are; none as named().
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return int[]
	 */
	public static function linked( $key, $raw ) {
		$links = array_filter( (array) self::named( $key, $raw ), static fn( array $one ): bool => self::LINKED === $one[1] );
		return array_values( array_unique( array_map( static fn( array $one ): int => (int) AB_MCP_Sync_Canon::id_spelling( $one[0] ), $links ) ) );
	}

	/**
	 * The numbers in a stored field that nobody knows here
	 * (AB_MCP_Sync_Field_Refs::stays()): every one but those of targets() and
	 * those that measure something (MEASURES, COUNTS), and those in a shortcode
	 * of a text, as in the content of a post; null as named().
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return int[]|null
	 */
	public static function numbers( $key, $raw ) {
		$value = self::read( $key, $raw );
		if ( null === $value ) {
			return null;
		}
		$known = self::targets( $value );
		$acc   = AB_MCP_Sync_Canon::acc();
		$walk  = static function ( $item, $path ) use ( &$walk, &$acc, $known ) {
			if ( is_array( $item ) || is_object( $item ) ) {
				$item = is_object( $item ) ? get_object_vars( $item ) : $item;
				foreach ( self::measures( $item ) ? array() : $item as $name => $one ) {
					if ( is_array( $one ) || is_object( $one ) || 1 !== preg_match( self::COUNTS, (string) $name ) ) {
						$walk( $one, '' === $path ? (string) $name : $path . '.' . $name );
					}
				}
			} elseif ( ! isset( $known[ $path ] ) ) {
				AB_MCP_Sync_Refs::note_possible( $acc, $item, '' );
				if ( is_string( $item ) && false !== strpos( $item, '[' ) ) {
					$acc['possible'] = array_merge( $acc['possible'], AB_MCP_Sync_Refs::text_refs( $item, '' )['possible'] );
				}
			}
		};
		$walk( $value, '' );
		return array_values( array_unique( array_column( $acc['possible'], 'value' ) ) );
	}

	/**
	 * Whether a value measures something, by its keys alone (MEASURES).
	 *
	 * @param array $value Decoded.
	 * @return bool
	 */
	private static function measures( array $value ) {
		foreach ( self::MEASURES as $keys ) {
			if ( isset( $value[ $keys[0] ] ) && array() === array_diff( array_map( 'strval', array_keys( $value ) ), $keys ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The canonical form of the tree and of the settings of the page, their
	 * numbers as references; null as named(). No other number is noted as a
	 * possible reference: which of them could name an object only the step that
	 * writes them asks (numbers()), and a page holds hundreds of distances.
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @param array  $ctx Context.
	 * @param array  $acc Accumulator.
	 * @return array|null
	 */
	public static function form( $key, $raw, array $ctx, array &$acc ) {
		$value = self::read( $key, $raw );
		if ( null === $value ) {
			return null;
		}
		$at      = 'meta:' . $key;
		$targets = array_filter(
			self::targets( $value ),
			static function ( array $one ): bool {
				// A link to a post of a kind the click does not bring is no reference: the step that writes it proves it (AB_MCP_Sync_Field_Refs::proven()).
				$type = self::LINKED === $one[1] ? AB_MCP_Sync_Rows::post_type_of( (int) AB_MCP_Sync_Canon::id_spelling( $one[0] ) ) : null;
				return ! is_string( $type ) || in_array( $type, self::LINKED, true );
			}
		);
		if ( self::SETTINGS === $key ) {
			return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'post', $at, AB_MCP_Sync_Refs::tree_leaf( $targets, $ctx, $acc, $at ) );
		}
		return array(
			'~s' => array(
				array(
					'~json' => 'wp_json_encode',
					'v'     => AB_MCP_Sync_Refs::tree( $value, $targets, $ctx, $acc, $at ),
				),
			),
		);
	}

	/**
	 * The tree as it is stored on the site it goes to: byte for byte where
	 * nothing in it changes, else as Elementor writes it (wp_json_encode()).
	 *
	 * @param string $raw     As stored.
	 * @param array  $plan    AB_MCP_Sync_Refs::plan(), collecting missing.
	 * @param bool   $changed Set when anything changed.
	 * @return string|null Null where that text would not read back as the very same tree, objects and lists apart: never written.
	 */
	public static function written( $raw, array &$plan, &$changed ) {
		$tree = self::read( self::DATA, $raw );
		$mine = false;
		$new  = null === $tree ? null : AB_MCP_Sync_Refs::rewrite_tree( $tree, self::targets( $tree ), $plan, $mine );
		if ( ! $mine ) {
			return null === $tree ? null : (string) $raw;
		}
		$changed = true;
		$json    = AB_MCP_Sync_Json::encode( $new, 'wp_json_encode' );
		return serialize( self::read( self::DATA, $json ) ) === serialize( $new ) ? $json : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- two trees compared, nothing stored.
	}

	/**
	 * The tree, with its objects, or the settings of the page, as stored; null
	 * for any other field and where it does not read as Elementor writes it.
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @return array|null
	 */
	private static function read( $key, $raw ) {
		$raw = (string) $raw;
		if ( self::DATA === $key ) {
			$value = '[' === ( $raw[0] ?? '' ) ? json_decode( $raw, false, AB_MCP_Sync_Canon::MAX_DEPTH + 1 ) : null;
		} elseif ( self::SETTINGS === $key ) {
			$value = AB_MCP_Sync_Canon::unserialized( $raw )['value'];
		}
		return isset( $value ) && is_array( $value ) ? $value : null;
	}

	/**
	 * Why a page may not be written because of what only this site has and
	 * keeps beside it (AB_MCP_Sync_Post_Writer::keeping()), as judge(); ''
	 * where nothing speaks against it. A page the copy took back to the block
	 * editor would go on showing its old tree here while the mode stays, and a
	 * tree or settings that stay are not those of the copy; an empty one shows
	 * nothing. Any other field of Elementor that stays is judged beside what is
	 * written, as the page will stand here.
	 *
	 * @param array<string,array> $copy    The fields to write, key => values.
	 * @param array               $live    The meta rows of the post here.
	 * @param string[]            $keep    The keys that stay here.
	 * @param string              $content The contents to write.
	 * @return string
	 */
	public static function kept( array $copy, array $live, array $keep, $content ) {
		$there = array_intersect_key( self::fields( $live ), array_flip( $keep ) );
		if ( array() === $there ) {
			return '';
		}
		$after = $there + $copy;
		if ( in_array( $after[ self::MODE ][0] ?? '', array( '', '0' ), true ) ) {
			return '';
		}
		foreach ( array( self::MODE, self::DATA, self::SETTINGS ) as $key ) {
			if ( ! in_array( $there[ $key ][0] ?? '', array( '', '[]', 'a:0:{}' ), true ) ) {
				return 'kept:' . $key;
			}
		}
		return self::judge( array( 'post_content' => $content ), self::rows_of( $after ) );
	}

	/**
	 * The meta rows of a page as they were with the mode on, for judge() of an
	 * old tree: each row of the mode, or one more.
	 *
	 * @param array $meta Meta rows.
	 * @return array
	 */
	public static function with_mode( array $meta ) {
		$on = array_map( static fn( array $one ): array => self::MODE === $one['key'] ? array( 'value' => 'builder' ) + $one : $one, $meta );
		return in_array( self::MODE, array_column( $on, 'key' ), true ) ? $on : array_merge( $on, self::rows_of( array( self::MODE => array( 'builder' ) ) ) );
	}

	/**
	 * The fields of Elementor of a page: key => its values, the lowest meta_id
	 * first.
	 *
	 * @param array $meta Meta rows.
	 * @return array<string,string[]>
	 */
	private static function fields( array $meta ) {
		$out = array();
		foreach ( $meta as $one ) {
			if ( 0 === strpos( (string) $one['key'], self::PREFIX ) ) {
				$out[ (string) $one['key'] ][] = (string) $one['value'];
			}
		}
		return $out;
	}

	/**
	 * Why a list of elements keeps its page on the copy; '' where it does not.
	 *
	 * @param array $elements Elements, decoded.
	 * @return string
	 */
	private static function elements( array $elements ) {
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				return 'data';
			}
			$widget = 'widget' === ( $element['elType'] ?? null );
			$type   = $element[ $widget ? 'widgetType' : 'elType' ] ?? null;
			$atomic = in_array( $type, $widget ? self::ATOMIC_WIDGETS : self::ATOMIC_STRUCTURES, true );
			if ( ! $atomic && ! in_array( $type, $widget ? self::WIDGETS : self::STRUCTURES, true ) ) {
				return 'type:' . self::name( $type );
			}
			foreach ( $element as $key => $value ) {
				if ( ! in_array( $key, $atomic ? array_merge( self::KEYS, self::ATOMIC_KEYS ) : self::KEYS, true ) ) {
					return 'part:' . self::name( $key );
				}
				if ( is_array( $value ) && ! in_array( $key, self::LISTS, true ) ) {
					return 'data';
				}
			}
			$settings = $element['settings'] ?? array();
			$inside   = $element['elements'] ?? array();
			$styles   = $element['styles'] ?? array();
			$editor   = $element['editor_settings'] ?? array();
			if ( ! is_array( $settings ) || ! is_array( $inside ) || ! is_array( $styles ) || ! is_array( $editor ) ) {
				return 'data';
			}
			if ( ! empty( $element['interactions'] ) ) {
				return 'interactions';
			}
			if ( 'html' === $type && ! self::plain( $settings['html'] ?? '' ) ) {
				return 'html';
			}
			$why = self::values( $settings, $atomic );
			$why = '' === $why ? self::values( $styles, $atomic ) : $why;
			$why = '' === $why ? self::values( $editor, $atomic ) : $why;
			$why = '' === $why ? self::elements( $inside ) : $why;
			if ( '' !== $why ) {
				return $why;
			}
		}
		return '';
	}

	/**
	 * Why settings keep their page on the copy, wherever in them it stands
	 * (an entry of a list too); '' where they do not. A colour or a font of
	 * the kit (__globals__) goes: the takeover asks for the same kit on both
	 * sites.
	 *
	 * @param array $settings Settings of an element or of the page, or the styles of an element.
	 * @param bool  $atomic   Whether they are of an element of Elementor 4, so that a value may carry a type.
	 * @return string
	 */
	private static function values( array $settings, $atomic = false ) {
		$type = $settings['$$type'] ?? null;
		if ( array_key_exists( '$$type', $settings ) && ( ! $atomic || ! in_array( $type, self::TYPES, true ) ) ) {
			return 'value:' . self::name( $type );
		}
		if ( 'attributes' === $type && ! empty( $settings['value'] ) ) {
			return 'attributes';
		}
		if ( 'classes' === $type && array() !== preg_grep( '/^' . self::SITE_CLASS . '/', array_filter( (array) ( $settings['value'] ?? array() ), 'is_string' ) ) ) {
			return 'classes';
		}
		foreach ( $settings as $key => $value ) {
			// Every control has a plain name. Any other is a text of its own,
			// which the general check does not read as one, and is not said: it
			// may hold a credential.
			if ( is_string( $key ) && 1 !== preg_match( '/^[A-Za-z0-9_$-]+\z/', $key ) ) {
				return 'name';
			}
			if ( in_array( $key, array( '__dynamic__', 'custom_css' ), true ) && ! in_array( $value, array( null, '', array() ), true ) ) {
				return 'custom_css' === $key ? 'custom_css' : 'dynamic';
			}
			if ( in_array( $key, self::ATTRIBUTES, true ) && ! in_array( $value, array( null, '', array() ), true ) ) {
				return 'attributes';
			}
			$tag = in_array( $key, self::TAG_SETTINGS, true ) ? ( is_array( $value ) ? $value['value'] ?? '' : $value ) : '';
			if ( is_string( $tag ) && ! in_array( strtolower( $tag ), self::TAGS, true ) ) {
				return 'tag';
			}
			$why = is_array( $value ) ? self::values( $value, $atomic ) : '';
			if ( '' !== $why ) {
				return $why;
			}
			if ( is_string( $value ) && 1 === preg_match( '/<iframe/i', $value ) ) {
				return 'frame';
			}
			if ( is_string( $value ) && ( 1 === preg_match( '/(?:^|[_-])(?:url|href|link|src)\z/i', (string) $key ) || ( 'url' === $type && 'value' === $key ) ) && self::runs( $value ) ) {
				return 'address';
			}
		}
		return '';
	}

	/**
	 * Whether an address runs a script or holds a document in itself
	 * (javascript:, vbscript:, data:), read as the browser reads it: in any
	 * case, without tabs and line breaks anywhere and without controls and
	 * spaces before it, its character references read too. A value alone holds
	 * no tag, so the general check says nothing of it. An image as data: is
	 * none it reads in JSON either (AB_MCP_Sync_Net), so it stays as well.
	 *
	 * @param string $value Address as stored.
	 * @return bool
	 */
	private static function runs( $value ) {
		foreach ( array( $value, html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) as $one ) {
			if ( 1 === preg_match( '/^(?:javascript|vbscript|data):/i', ltrim( str_replace( array( "\t", "\n", "\r" ), '', $one ), "\x00..\x20" ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the HTML of the widget for it holds only tags of the list of
	 * the core, so no script, frame, form or style: stricter than
	 * AB_MCP_Sync_Credentials::note(), which goes over it as over every value.
	 * The global $allowedposttags as it stands: no filter is asked, which
	 * could answer otherwise on the other site.
	 *
	 * @param mixed $html Value of the setting.
	 * @return bool
	 */
	private static function plain( $html ) {
		if ( ! is_string( $html ) ) {
			return false;
		}
		if ( ! preg_match( '/<[A-Za-z]/', $html ) ) {
			return true;
		}
		$tags = null;
		if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
			require_once __DIR__ . '/class-sync-html.php';
			$tags = AB_MCP_Sync_Html::tag_list( $html );
		}
		$list = $GLOBALS['allowedposttags'] ?? null;
		return is_array( $tags ) && is_array( $list ) && array() === array_diff( array_map( 'strtolower', array_column( $tags, 'tag' ) ), array_map( 'strval', array_keys( $list ) ) );
	}

	/**
	 * A name for the at of a lock: only what a name of Elementor is made of,
	 * '?' for anything else.
	 *
	 * @param mixed $name Name as stored.
	 * @return string
	 */
	private static function name( $name ) {
		return is_string( $name ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}\z/', $name ) ? $name : '?';
	}
}
