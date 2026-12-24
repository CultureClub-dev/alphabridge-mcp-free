<?php
/**
 * The check for credentials before anything is compared or packed (Z8,
 * decision 9 of the plan of 01.11.2026): over the unpacked value of the
 * smallest unit of its own (an option, a meta row, a widget instance, a
 * column of a row), recursively — serialized values, nested arrays, JSON in
 * a text (a JSON string literal too), lists of name and value, and in a
 * text that is none of these the attributes of its blocks and shortcodes
 * (AB_MCP_Sync_Refs::embedded(): WP_Block_Parser, shortcode_parse_atts(),
 * named and by position) — by the names AB_MCP_Redactor::redacts_key()
 * redacts (normalised: accessToken, client-secret and API_KEY alike).
 *
 * Besides the structure, flat() reads every text of a unit as it is
 * stored and as the decodings the core knows give it (stripcslashes() of
 * shortcode_parse_atts(), HTML character references as WP_HTML_Decoder
 * decodes them, percent escapes, \uXXXX of JSON): every key in the
 * spelling of an attribute or a field (name=, "name":, 'name':) that
 * redacts_key() names makes the unit mixed, in a shortcode no registry
 * runs, an escaped [[…]], a tag, a comment alike. The tags are read by the
 * HTML API of the core (WP_HTML_Tag_Processor), nothing rebuilt.
 * JavaScript locks the unit (*:script: no parser of the core reads it, it
 * is taken over by hand): every script but one of JSON on a short list, an
 * event attribute, a javascript: address. Every other tag and attribute
 * must be on the list of the core ($allowedposttags of kses.php, and iframe
 * for embeds) or on one of the lists beside it here (RESPONSIVE, SVG, FORMS:
 * the icons and forms the block plugins store), else the unit locks
 * (*:html_outside_kses: srcdoc, embed, base, a link, an image or
 * foreignObject in svg …). A script of JSON is read as JSON, its fields as any
 * structure. In style, a style attribute and in a value of an
 * attribute of a block or a shortcode with "{" or "=>" name: counts as
 * well (CSS as AB_MCP_Sync_Css reads it: without its comments, decoded;
 * data: as an address of it is not read); the name or id of a field of a
 * form (input, textarea, select, option, button, meta), with a value or
 * without. Where
 * a text holds a tag the HTML API cannot read (the unit suite, an
 * unfinished tag) the unit is unreadable. More locks than needed are
 * allowed; a credential overlooked because the structure was read
 * otherwise than the core reads it is not. What no reader of the core
 * reads (a data: address, base64, an SVG image with a script) is left to
 * the net over the raw value (AB_MCP_Sync_Net), which locks the unit for a
 * name with a value beside it that this check did not name.
 *
 * The answer per unit:
 * - b9: the name of the unit is one; the unit is group B9, not compared,
 *   not packed, counted;
 * - mixed: a field inside it is one; the unit locks its object
 *   (*:credential_field), with the paths of those fields (names, never a
 *   value);
 * - unreadable: the value does not unpack (an object, a reference, broken,
 *   nested deeper than MAX_DEPTH or MAX_LAYERS), so nothing says what it
 *   holds; it locks its object (*:php_object, *:unreadable_value): what is
 *   not read to its end is never clean; or it holds a script of JavaScript
 *   (*:script);
 * - clean.
 * Values are never looked at, only names: nothing here reads or returns
 * what a credential holds.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-redactor.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-css.php';

/**
 * Class AB_MCP_Sync_Credentials
 */
final class AB_MCP_Sync_Credentials {

	/** At most this many field paths per unit. */
	const MAX_PATHS = 50;

	/** The keys of an item of a list of name and value that hold the name. */
	const NAME_KEYS = array( 'name', 'key' );

	/**
	 * The spellings of a key in a text, independent of its structure: the
	 * name of an attribute, a shortcode attribute, a query (name=), of a
	 * field of JSON or of a script ("name":, 'name':).
	 */
	const FLAT_KEYS = array(
		'/([A-Za-z0-9_\x80-\xFF][A-Za-z0-9_\-.:\x80-\xFF]*)\s*=/',
		'/"([^"\\\\]{1,256})"\s*:/',
		"/'([^'\\\\]{1,256})'\s*:/",
	);

	/**
	 * A name without quotes before ":" (a property of CSS, an object in the
	 * value of an attribute of a block or a shortcode that looks like code):
	 * in prose "Passwort: …" is none.
	 */
	const CODE_KEY = '/([A-Za-z_$][A-Za-z0-9_$\-]*)\s*:/';


	/**
	 * What makes the value of an attribute of a block or a shortcode code: a
	 * brace or "=>". Parentheses and colons alone are prose.
	 */
	const LOOKS_LIKE_CODE = '/[{]|=>/';

	/**
	 * The attributes of iframe beside the list of kses (which has no iframe):
	 * the ones of an ordinary embed (a video of a platform), without srcdoc.
	 */
	const IFRAME = array( 'src', 'width', 'height', 'title', 'allow', 'allowfullscreen', 'frameborder', 'loading', 'referrerpolicy', 'name', 'class', 'id', 'style' );

	/**
	 * The tags read here beside the list of kses, with their attributes: a
	 * script of JSON (AB_MCP_Sync_Html::is_data_script(), read as JSON) and
	 * style (its CSS read as code, its addresses as prose).
	 */
	const READ_TAGS = array(
		'script' => array( 'type', 'id', 'class' ),
		'style'  => array( 'media', 'id', 'class' ),
	);

	/**
	 * What a directive of the core (data-wp-bind--…) sets in the browser with
	 * a value no reader here sees, beside every on…: an address
	 * (AB_MCP_Sync_Urls::URL_ATTRIBUTES), and these two.
	 */
	const BOUND = array( 'srcdoc', 'xlink:href' );

	/** The tags of a form whose name or id names its field. */
	const FORM_TAGS = array( 'INPUT', 'TEXTAREA', 'SELECT', 'OPTION', 'BUTTON', 'META' );

	/** The attributes that show an image or a poster: a raster image in data: is inside there (raster_data()). */
	const RASTER_ATTRIBUTES = array( 'src', 'srcset', 'data-src', 'data-srcset', 'poster' );

	/**
	 * Responsive images beside the list of kses (Codex, round 23, B-2): the
	 * core (7.1.3) lists neither srcset nor sizes on img, nor picture and
	 * source at all; stored responsive HTML (an import, an HTML block, a
	 * builder) is ordinary, and the browser reads these attributes. srcset
	 * is read as addresses (AB_MCP_Sync_Urls::srcset_candidates()), sizes
	 * is a text. picture and source with class and data-* as well (Codex,
	 * round 24, B-2: the markup of a lazy loader, data-src and data-srcset
	 * read as src and srcset).
	 */
	const RESPONSIVE = array(
		'img'     => array( 'srcset', 'sizes' ),
		'picture' => array( 'class', 'id', 'style', 'data-*' ),
		'source'  => array( 'src', 'srcset', 'sizes', 'type', 'media', 'width', 'height', 'class', 'id', 'data-*' ),
	);

	/**
	 * Icons beside the list of kses, which has no svg: svg and the tags that
	 * may stand in it, each with its own attributes; SVG_ALL goes with every
	 * one of them. Names in lower case, as AB_MCP_Sync_Html::tag_list() gives
	 * them. Measured on 24.12.2026 in what the editor stores for the blocks
	 * of Spectra 2.20.10, Stackable 3.20.5 and GenerateBlocks 2.5.2 ("focussable"
	 * is a spelling of Spectra), with the other plain shapes, their size and
	 * position. Not here, so they lock: script, style, a, image,
	 * foreignObject, animate, set, text, filter, pattern, marker, every on…
	 * These tags stand only inside svg, and nothing else stands in there
	 * (AB_MCP_Sync_Html::reads_alike()); an address in them is one of the same
	 * text, "#…" (own_place()). Read from ICONS_SINCE on.
	 */
	const SVG = array(
		'svg'            => array( 'xmlns', 'xmlns:xlink', 'xml:space', 'version', 'viewbox', 'preserveaspectratio', 'x', 'y', 'width', 'height', 'focusable', 'focussable' ),
		'g'              => array(),
		'defs'           => array(),
		'symbol'         => array( 'viewbox', 'preserveaspectratio', 'x', 'y', 'width', 'height' ),
		'title'          => array(),
		'desc'           => array(),
		'path'           => array( 'd', 'pathlength' ),
		'polygon'        => array( 'points' ),
		'polyline'       => array( 'points' ),
		'line'           => array( 'x1', 'y1', 'x2', 'y2' ),
		'rect'           => array( 'x', 'y', 'width', 'height', 'rx', 'ry' ),
		'circle'         => array( 'cx', 'cy', 'r' ),
		'ellipse'        => array( 'cx', 'cy', 'rx', 'ry' ),
		'lineargradient' => array( 'x1', 'y1', 'x2', 'y2', 'gradientunits', 'gradienttransform', 'spreadmethod', 'href', 'xlink:href' ),
		'radialgradient' => array( 'cx', 'cy', 'r', 'fx', 'fy', 'fr', 'gradientunits', 'gradienttransform', 'spreadmethod', 'href', 'xlink:href' ),
		'stop'           => array( 'offset', 'stop-color', 'stop-opacity' ),
		'clippath'       => array( 'clippathunits' ),
		'mask'           => array( 'x', 'y', 'width', 'height', 'maskunits', 'maskcontentunits' ),
		'use'            => array( 'x', 'y', 'width', 'height', 'href', 'xlink:href' ),
	);

	/** The attributes of every tag of SVG: its name and label, its colour, its line, its place. */
	const SVG_ALL = array(
		'class', 'id', 'style', 'role', 'aria-hidden', 'aria-label', 'aria-labelledby', 'aria-describedby', 'data-*',
		'fill', 'fill-opacity', 'fill-rule', 'color', 'opacity',
		'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset',
		'transform', 'clip-path', 'clip-rule', 'mask',
	);

	/**
	 * The functions of CSS that may stand in svg (own_place()), in lower
	 * case: an address ("#…" only), colours, sums, a property, shifts. Any
	 * other locks: image-set(), image() and src() make an address of a
	 * string, also of one a property holds (image-set(var(--x))).
	 */
	const SVG_FUNCTIONS = array(
		'url', 'var', 'calc', 'min', 'max', 'clamp',
		'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color', 'color-mix',
		'matrix', 'translate', 'translatex', 'translatey', 'scale', 'scalex', 'scaley', 'rotate', 'skew', 'skewx', 'skewy',
	);

	/**
	 * The oldest WordPress on which svg, select, math and forms are read: how
	 * its HTML API reads them and what its list of kses holds was checked
	 * with 7.0.2, 7.1.3 and 7.2 (SyncCoreReadsTest). On an older one they lock,
	 * unchecked; this goes down once the cases pass there.
	 */
	const ICONS_SINCE = '7.0';

	/**
	 * Forms beside the list of kses, which has no form, input, select, option
	 * and optgroup and names few attributes of textarea (label, button,
	 * fieldset and legend are on it); measured as SVG, in the forms of
	 * Spectra, Kadence Blocks 3.9.5, Essential Blocks 6.6.1 and Otter 3.2.16.
	 * And single attributes: icon on i (Essential Blocks), three of iframe
	 * (the embeds of Google Calendar and Google Forms), beside IFRAME. The
	 * name and id of a field are read (FORM_TAGS), an address in action as
	 * every address; formaction, src and list are not here, so they lock.
	 */
	const FORMS = array(
		'form'     => array( 'action', 'accept-charset', 'autocomplete', 'enctype', 'method', 'name', 'novalidate', 'target', 'class', 'id', 'style', 'role', 'aria-label', 'aria-labelledby', 'aria-describedby', 'data-*' ),
		'input'    => array( 'autocomplete', 'checked', 'disabled', 'inputmode', 'max', 'maxlength', 'min', 'minlength', 'multiple', 'name', 'pattern', 'placeholder', 'readonly', 'required', 'size', 'step', 'tabindex', 'title', 'type', 'value', 'class', 'id', 'style', 'aria-hidden', 'aria-invalid', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-required', 'data-*' ),
		'textarea' => array( 'autocomplete', 'maxlength', 'minlength', 'placeholder', 'required', 'type', 'aria-invalid', 'aria-required' ),
		'select'   => array( 'autocomplete', 'disabled', 'multiple', 'name', 'required', 'size', 'tabindex', 'title', 'class', 'id', 'style', 'aria-hidden', 'aria-invalid', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-required', 'data-*' ),
		'option'   => array( 'disabled', 'label', 'selected', 'value', 'class', 'id', 'data-*' ),
		'optgroup' => array( 'disabled', 'label', 'class', 'id', 'data-*' ),
		'i'        => array( 'icon' ),
		'iframe'   => array( 'scrolling', 'marginheight', 'marginwidth' ),
	);

	/** The raster images of a data: address: type => its magic bytes and where they stand (WebP: RIFF…WEBP). */
	const RASTER = array(
		'image/png'  => array( "\x89PNG", 0 ),
		'image/gif'  => array( 'GIF8', 0 ),
		'image/jpeg' => array( "\xFF\xD8\xFF", 0 ),
		'image/webp' => array( 'WEBP', 8 ),
		'image/avif' => array( 'ftypavif', 4 ),
	);

	/**
	 * Check one unit.
	 *
	 * @param string        $name  Name of the unit (option name, meta key,
	 *                             widget base).
	 * @param mixed         $value Its value as stored (a text, maybe
	 *                             serialized) or already unpacked.
	 * @param string[]|null $extra The names a site redacts on top
	 *                             (AB_MCP_Redactor::extra_keys() when null).
	 * @param bool          $css   Whether the value is CSS (custom_css).
	 * @return array{state:string,fields:string[],why?:string} why, for an
	 *               unreadable unit: php_object or unreadable_value.
	 */
	public static function unit( $name, $value, $extra = null, $css = false ) {
		$extra = is_array( $extra ) ? $extra : AB_MCP_Redactor::extra_keys();
		if ( self::names_credential( (string) $name, $extra ) ) {
			return array(
				'state'  => 'b9',
				'fields' => array(),
			);
		}
		// A sign alone, as a value with a name of its own (a comparison): nothing stands right behind it.
		if ( '' !== (string) $name && is_string( $value ) && '<' === $value ) {
			return array(
				'state'  => 'clean',
				'fields' => array(),
			);
		}
		$fields   = array();
		$why      = 'unreadable_value';
		$readable = self::walk( $value, '', $extra, $fields, 0, 0, $why, false, $css );
		if ( ! $readable ) {
			return array(
				'state'  => 'unreadable',
				'fields' => array(),
				'why'    => $why,
			);
		}
		$fields = self::merged( $fields );
		return array(
			'state'  => array() === $fields ? 'clean' : 'mixed',
			'fields' => array_slice( array_values( array_unique( $fields ) ), 0, self::MAX_PATHS ),
		);
	}

	/**
	 * The keys flat() finds in a text: the names redacts_key() names, in the
	 * text as stored and as do_blocks() joins it (without its block
	 * delimiters), each with the decodings of decodings(): in the spellings
	 * of FLAT_KEYS; in code (the text itself where it is the value of an
	 * attribute of a block or a shortcode and looks like code,
	 * LOOKS_LIKE_CODE; else what html() reads as code) a name without
	 * quotes before ":" as well (CODE_KEY); the name or id of a field of a
	 * form (html()), with a value or without.
	 *
	 * @param string   $text  Text as stored.
	 * @param string[] $extra Extra names.
	 * @param bool     $code  Whether the text is code (an attribute value).
	 * @param string   $why   Set to script where the text holds a script of
	 *                        JavaScript, else to unreadable_value or
	 *                        php_object where it returns null.
	 * @param bool     $css   Whether the text is CSS (read as style).
	 * @return string[]|null Null where the text could not be joined, its
	 *                       tags could not be read (html()), or it holds a
	 *                       script of JavaScript.
	 */
	public static function flat( $text, array $extra, $code = false, &$why = null, $css = false ) {
		$why  = 'unreadable_value';
		$text = (string) $text;
		// Without these no decoding gives a key its = or :, and no tag (a
		// script) stands in it.
		if ( ! $css && false === strpbrk( $text, '=:%&\\<' ) ) {
			return array();
		}
		// CSS with the end tag of the element it is printed in is no CSS there.
		if ( $css && false !== stripos( $text, '</style' ) ) {
			return null;
		}
		$texts = array( $text );
		if ( false !== strpos( $text, '<!--' ) ) {
			$joined = AB_MCP_Sync_Refs::joined( $text );
			if ( null === $joined ) {
				return null;
			}
			$printed = self::printed( $text );
			if ( null === $printed ) {
				return null;
			}
			$texts = array_unique( array_merge( $texts, array( $joined['text'] ), $printed ) );
		}
		$found = array();
		$code  = $code && preg_match( self::LOOKS_LIKE_CODE, $text );
		foreach ( $texts as $one ) {
			$variants = self::decodings( $one );
			if ( null === $variants ) {
				return null;
			}
			foreach ( $variants as $variant ) {
				foreach ( self::FLAT_KEYS as $pattern ) {
					if ( preg_match_all( $pattern, $variant, $m ) ) {
						$found = array_merge( $found, $m[1] );
					}
				}
			}
			// The tags as the browser parses the stored text, once; CSS holds
			// none (custom_css goes out through wp_custom_css_cb() into the
			// modifiable text of a style element: its text as text).
			$html = self::html( $css ? '' : $one );
			if ( null === $html ) {
				return null;
			}
			// JavaScript no parser reads: a script of it locks the unit.
			if ( $html['script'] ) {
				$why = 'script';
				return null;
			}
			// A tag or an attribute outside the list of the core locks it.
			if ( $html['outside'] ) {
				$why = 'html_outside_kses';
				return null;
			}
			// A script of JSON is read as JSON, as any structure (walk(): keys,
			// lists of name and value, nested, within MAX_DEPTH); so is the
			// value of an attribute the core or the browser reads as JSON
			// (AB_MCP_Sync_Html::json_value()). What json_decode() does not
			// read there (deeper than it reads, no JSON) is not read: never
			// clean. Any other value with [ or { is text, read as a text is
			// (AB_MCP_Sync_Canon::json_text(): JSON as JSON, deeper than it
			// reads unreadable, else text).
			foreach ( $html['texts'] as $text_value ) {
				$value = AB_MCP_Sync_Canon::json_text( $text_value );
				if ( false === $value ) {
					return null;
				}
				if ( is_array( $value ) ) {
					$html['values'][] = $text_value;
				}
			}
			foreach ( array_merge( $html['json'], $html['values'] ) as $json ) {
				$value = json_decode( $json, true );
				if ( JSON_ERROR_NONE !== json_last_error() ) {
					return null;
				}
				$fields = array();
				if ( ! self::walk( $value, '', $extra, $fields, 0, 1, $why ) ) {
					return null;
				}
				foreach ( $fields as $field ) {
					$found[] = ltrim( (string) $field, '~' );
				}
			}
			// Code: the text where it is the value of an attribute that looks
			// like code. CSS (the text where it is CSS, style, every style
			// attribute) as stored, with its comments (taken over as it is),
			// and as AB_MCP_Sync_Css reads it: without them, and decoded (what
			// a data: address holds is read by the net over the raw value,
			// AB_MCP_Sync_Net); a name its escapes give that the text without
			// them does not hold counts as a key.
			$segments = $code ? array( $one ) : array();
			foreach ( array_merge( $css ? array( $one ) : array(), $html['code'] ) as $style ) {
				$read       = AB_MCP_Sync_Css::read( $style );
				$segments[] = $style;
				$segments[] = $read['plain'];
				if ( $read['decoded'] !== $read['plain'] ) {
					$found = array_merge( $found, array_diff( self::words( $read['decoded'] ), self::words( $read['plain'] ) ) );
				}
			}
			foreach ( $segments as $segment ) {
				$variants = self::decodings( $segment );
				if ( null === $variants ) {
					return null;
				}
				// CSS reads its escapes (\2d, \-): the name as CSS reads it.
				$variants[] = AB_MCP_Sync_Css::unescaped( $segment );
				foreach ( $variants as $variant ) {
					if ( preg_match_all( self::CODE_KEY, $variant, $m ) ) {
						$found = array_merge( $found, $m[1] );
					}
				}
			}
			$found = array_merge( $found, $html['fields'] );
		}
		$out = array();
		foreach ( $found as $key ) {
			if ( self::names_credential( (string) $key, $extra ) ) {
				$out[ strtolower( (string) $key ) ] = (string) $key;
			}
		}
		return array_values( $out );
	}

	/**
	 * A text as WordPress prints it: whole, and cut at the marks for a page
	 * and for more as WP_Query::generate_postdata() and get_the_content() cut
	 * it, with the delimiters they take out; each as it is cut, and as
	 * do_blocks() puts it together. That is not always the text without its
	 * delimiters (AB_MCP_Sync_Refs::joined()): where a block ends that never
	 * began, the parser of the core leaves all that follows as it stands.
	 *
	 * @param string $text Text as stored.
	 * @return string[]|null Null where it cannot be told.
	 */
	private static function printed( $text ) {
		if ( ! class_exists( 'WP_Block_Parser' ) ) {
			return null;
		}
		$pages = array( $text );
		if ( false !== strpos( $text, '<!--nextpage-->' ) ) {
			$page  = str_replace( array( "\n<!--nextpage-->\n", "\n<!--nextpage-->", "<!--nextpage-->\n" ), '<!--nextpage-->', $text );
			$page  = str_replace( array( '<!-- wp:nextpage -->', '<!-- /wp:nextpage -->' ), '', $page );
			$pages = array_merge( $pages, explode( '<!--nextpage-->', $page ) );
		}
		$cut = array();
		foreach ( $pages as $page ) {
			$cut[] = $page;
			$more  = preg_match( '/<!--more(.*?)?-->/', $page, $mark );
			$whole = $more ? preg_replace( '/<!-- \/?wp:more(.*?) -->/', '', $page ) : $page;
			if ( false === $more || null === $whole ) {
				return null;
			}
			// The core takes the delimiters out only where it finds a block for more: read both.
			foreach ( $more ? array_unique( array( $page, $whole ) ) : array() as $one ) {
				// The span the core puts between them stands after a part complete in itself: it changes nothing.
				$parts = explode( $mark[0], $one, 2 );
				$cut   = array_merge( $cut, $parts, array( implode( '', $parts ) ) );
			}
		}
		$out = array();
		foreach ( array_unique( $cut ) as $one ) {
			$parser = new WP_Block_Parser();
			$blocks = self::block_text( $parser->parse( $one ), 0 );
			if ( null === $blocks ) {
				return null;
			}
			$out[] = $one;
			$out[] = $blocks;
		}
		return $out;
	}

	/**
	 * The text of parsed blocks, as render_block() puts it together.
	 *
	 * @param array[] $blocks Blocks of WP_Block_Parser.
	 * @param int     $depth  How deep they stand.
	 * @return string|null Null where they stand deeper than is read.
	 */
	private static function block_text( array $blocks, $depth ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH ) {
			return null;
		}
		$out = '';
		foreach ( $blocks as $block ) {
			$block = (array) $block;
			$inner = 0;
			foreach ( (array) $block['innerContent'] as $piece ) {
				$piece = is_string( $piece ) ? $piece : self::block_text( array( $block['innerBlocks'][ $inner++ ] ), $depth + 1 );
				if ( null === $piece ) {
					return null;
				}
				$out .= $piece;
			}
		}
		return $out;
	}

	/**
	 * What the HTML API of the core reads in a text: whether it holds
	 * JavaScript, which no parser of the core reads (a script not on the
	 * list of AB_MCP_Sync_Html::is_data_script(), an event attribute on…, a
	 * javascript: address): the unit locks, *:script; the content of a
	 * script of JSON (read as JSON); the content of style and the value of
	 * every style attribute (code); whether a tag or an attribute stands
	 * outside the list of the core (the global $allowedposttags of kses.php,
	 * iframe with IFRAME) and the lists beside it (RESPONSIVE, SVG, FORMS),
	 * or a password is stored in its field: the unit locks,
	 * *:html_outside_kses; the names of
	 * its fields of a form (name and id of FORM_TAGS, with a value or
	 * without). Null where the
	 * text holds a tag and the HTML API is not there or cannot read it to
	 * its end: what is not read is never clean. Every text has to be complete
	 * in itself, also one with no tag but the begin of a comment: the page is
	 * read in one piece, and what one text leaves open the next one closes.
	 *
	 * @param string $text Text.
	 * @return array{code:string[],json:string[],values:string[],texts:string[],fields:string[],script:bool,outside:bool}|null
	 */
	private static function html( $text ) {
		global $allowedposttags;
		$out = array(
			'code'    => array(),
			'json'    => array(),
			'values'  => array(),
			'texts'   => array(),
			'fields'  => array(),
			'script'  => false,
			'outside' => false,
		);
		// No "<" that begins a tag, an end tag, a comment or a declaration
		// («a < b», «<3»): text. At the end of the text it may begin one with
		// the text that follows it on the page.
		if ( ! preg_match( '~<(?:[A-Za-z!/?\[]|\z)~', $text ) ) {
			return $out;
		}
		if ( '<' === substr( $text, -1 ) ) {
			return null;
		}
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			// Comments that end and hold nothing like a tag (the delimiters of blocks) are none; anything else is not read.
			return preg_match( '~<<!--~', $text ) || preg_match( '~<[A-Za-z!/?\[]~', (string) preg_replace( '/<!--(?!-?>)(?:(?!--|<\/?[A-Za-z])[\s\S])*+-->/', '', $text ) ) ? null : $out;
		}
		require_once __DIR__ . '/class-sync-html.php';
		$tags = AB_MCP_Sync_Html::tag_list( $text );
		if ( null === $tags ) {
			return null;
		}
		if ( ! AB_MCP_Sync_Html::holds_together( $text ) || ! AB_MCP_Sync_Html::balances( $text, $tags ) ) {
			$out['outside'] = true;
		}
		// svg, math and select, which the browser reads by rules of their own.
		$icons = self::reads_icons( $GLOBALS['wp_version'] ?? '' );
		$names = array_map( 'strtolower', array_column( $tags, 'tag' ) );
		if ( $icons ? array() !== array_intersect( $names, array_merge( array( 'select', 'math' ), array_keys( self::SVG ) ) ) && ! AB_MCP_Sync_Html::reads_alike( $text, array_keys( self::SVG ) ) : in_array( 'math', $names, true ) ) {
			$out['outside'] = true;
		}
		foreach ( $tags as $tag ) {
			// Data in JSON on the list, every other script runs.
			if ( 'SCRIPT' === $tag['tag'] ) {
				// One with an id of the core is read by a script of the core as its own.
				if ( AB_MCP_Sync_Html::is_data_script( $tag['attrs'] ) && 0 !== stripos( trim( (string) ( $tag['attrs']['id'] ?? '' ) ), 'wp-' ) ) {
					$out['json'][] = (string) $tag['text'];
				} else {
					$out['script'] = true;
				}
			}
			if ( 'STYLE' === $tag['tag'] ) {
				$out['code'][] = (string) $tag['text'];
			}
			// The tags and attributes of the list of the core, the global
			// $allowedposttags of kses.php as it stands (no filter is asked:
			// a filter may read options), iframe with IFRAME, READ_TAGS.
			$tag_name = strtolower( $tag['tag'] );
			$allowed  = is_array( $allowedposttags ) && isset( $allowedposttags[ $tag_name ] ) && is_array( $allowedposttags[ $tag_name ] ) ? $allowedposttags[ $tag_name ] : null;
			if ( 'iframe' === $tag_name ) {
				$allowed = array_fill_keys( self::IFRAME, true );
			} elseif ( isset( self::READ_TAGS[ $tag_name ] ) ) {
				$allowed = array_fill_keys( self::READ_TAGS[ $tag_name ], true );
			}
			if ( isset( self::RESPONSIVE[ $tag_name ] ) ) {
				$allowed = array_fill_keys( self::RESPONSIVE[ $tag_name ], true ) + ( null === $allowed ? array() : $allowed );
			}
			$svg = $icons && isset( self::SVG[ $tag_name ] );
			if ( $svg ) {
				$allowed = array_fill_keys( array_merge( self::SVG[ $tag_name ], self::SVG_ALL ), true ) + ( null === $allowed ? array() : $allowed );
			} elseif ( $icons && isset( self::FORMS[ $tag_name ] ) ) {
				$allowed = array_fill_keys( self::FORMS[ $tag_name ], true ) + ( null === $allowed ? array() : $allowed );
			}
			if ( null === $allowed ) {
				$out['outside'] = true;
			}
			// A field for a password that holds one: a credential, whatever its name.
			if ( 'input' === $tag_name && isset( $tag['attrs']['type'], $tag['attrs']['value'] ) && 'password' === strtolower( trim( (string) $tag['attrs']['type'] ) ) && ! in_array( $tag['attrs']['value'], array( '', true ), true ) ) {
				$out['outside'] = true;
			}
			foreach ( $tag['attrs'] as $name => $value ) {
				// An address or an event the script of the core sets in the browser: no reader here sees its value.
				$bound = 0 === strpos( (string) $name, 'data-wp-bind--' ) ? explode( '--', (string) $name )[1] : '';
				if ( ( null !== $allowed && ! self::kses_attribute( $allowed, (string) $name ) ) || 0 === strpos( $bound, 'on' ) || in_array( $bound, self::BOUND, true ) || in_array( $bound, AB_MCP_Sync_Urls::URL_ATTRIBUTES, true ) ) {
					$out['outside'] = true;
				}
				if ( ! is_string( $value ) ) {
					continue;
				}
				// A title stands outside of svg as well, and shows nothing in it.
				if ( $svg && 'title' !== $tag_name && ! self::own_place( (string) $name, $value ) ) {
					$out['outside'] = true;
				}
				// The CSS of a style attribute as that of style.
				if ( 'style' === $name ) {
					$out['code'][] = $value;
				}
				// JSON as the core or the browser reads it (data-config='[…]',
				// data-wp-context='ns::{…}'); another value with [ or { is a text.
				$json = AB_MCP_Sync_Html::json_value( (string) $name, $value );
				if ( null !== $json ) {
					$out['values'][] = $json;
				} elseif ( preg_match( '/^\s*[\[{]/', $value ) ) {
					$out['texts'][] = $value;
				}
				// An embedded document (data:), and object with data but a PDF
				// of the uploads as the core takes it (pdf_object()): outside.
				// A raster image in data: whose bytes begin as its type does
				// (raster_data(); Codex, round 22, B-3), where an image is
				// shown (RASTER_ATTRIBUTES: src, srcset, poster), is an image:
				// inside (the net reads its bytes).
				$url = trim( str_replace( array( "\t", "\n", "\r" ), '', $value ), "\x00..\x20" );
				// Each candidate of srcset as src (Codex, round 23, B-2).
				$urls = in_array( $name, AB_MCP_Sync_Urls::SRCSET_ATTRIBUTES, true ) ? array_column( AB_MCP_Sync_Urls::srcset_candidates( $url ), 0 ) : array( $url );
				foreach ( $urls as $one ) {
					if ( ( in_array( $name, AB_MCP_Sync_Urls::URL_ATTRIBUTES, true ) && 0 === stripos( $one, 'data:' ) && ! ( in_array( $name, self::RASTER_ATTRIBUTES, true ) && self::raster_data( $one ) ) ) || ( 'object' === $tag_name && 'data' === $name && ! self::pdf_object( $tag['attrs'], $one ) ) ) {
						$out['outside'] = true;
					}
				}
				// An event attribute and a javascript: address (as the URL
				// parser reads it: without tabs and line breaks, C0 and spaces
				// trimmed) are JavaScript as well.
				if ( 0 === strpos( $name, 'on' ) || 0 === stripos( $url, 'javascript:' ) ) {
					$out['script'] = true;
				}
				if ( ( 'name' === $name || 'id' === $name ) && in_array( $tag['tag'], self::FORM_TAGS, true ) ) {
					$out['fields'][] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a name names a credential (redacts_key()): the whole name or
	 * any of its parts at "[" and "]", as PHP reads a[token] (password[],
	 * a[token][b]), each whole and in its parts at "." (api_key.v1, v1.token;
	 * a path of fields too).
	 *
	 * @param string   $name  Name.
	 * @param string[] $extra Extra names.
	 * @return bool
	 */
	public static function names_credential( $name, array $extra ) {
		$name  = (string) $name;
		$names = false === strpbrk( $name, '[]' ) ? array( $name ) : array_merge( array( $name ), (array) preg_split( '/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY ) );
		foreach ( $names as $one ) {
			foreach ( array_unique( array_merge( array( $one ), explode( '.', $one ) ) ) as $part ) {
				if ( AB_MCP_Redactor::redacts_key( ltrim( $part, '~' ), $extra ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether an object is a PDF of the uploads as kses takes it ($allowedposttags
	 * of object: type required, one of application/pdf; data required, by
	 * _wp_kses_allow_pdf_objects(): no query or fragment, ending in .pdf,
	 * under the uploads of the site, http or https): here the address of
	 * the uploads from the rows (AB_MCP_Sync_Rows::uploads_url()), and the
	 * address under its path, not only its host. Not known: not one.
	 *
	 * @param array  $attrs The attributes of the object.
	 * @param string $url   The value of data, as the URL parser reads it.
	 * @return bool
	 */
	private static function pdf_object( array $attrs, $url ) {
		if ( ! isset( $attrs['type'] ) || ! is_string( $attrs['type'] ) || 'application/pdf' !== strtolower( $attrs['type'] ) ) {
			return false;
		}
		if ( false !== strpbrk( $url, '?#' ) || '.pdf' !== substr( $url, -4 ) ) {
			return false;
		}
		$uploads = AB_MCP_Sync_Rows::uploads_url();
		if ( null === $uploads || ! preg_match( '#^https?:(//.+)\z#i', $uploads, $base ) || ! preg_match( '#^https?:(//.+)\z#i', $url, $own ) ) {
			return false;
		}
		return 0 === strpos( $own[1], $base[1] . '/' );
	}

	/**
	 * Whether a data: address is a raster image (a placeholder of a lazy
	 * loader, an inline icon): of a type of RASTER whose decoded bytes begin
	 * as that type begins (its magic bytes). An SVG, a type that is none, or
	 * bytes that are no such image are not one.
	 *
	 * @param string $url The address, as the URL parser reads it.
	 * @return bool
	 */
	private static function raster_data( $url ) {
		$data = AB_MCP_Sync_Css::data( $url );
		if ( null === $data || ! isset( self::RASTER[ $data['type'] ] ) ) {
			return false;
		}
		list( $magic, $at ) = self::RASTER[ $data['type'] ];
		if ( 'image/webp' === $data['type'] ) {
			return 0 === strncmp( $data['content'], 'RIFF', 4 ) && 'WEBP' === substr( $data['content'], 8, 4 );
		}
		return substr( $data['content'], $at, strlen( $magic ) ) === $magic;
	}

	/**
	 * Whether kses lets an attribute of a tag through, by its name as
	 * wp_kses_attr_check() reads it: listed (not ''), or data-… where the tag
	 * takes data-* (wp-includes/kses.php:1628-1629, its pattern
	 * /^data-[a-z0-9_-]+$/ on the name in lower case).
	 *
	 * @param array  $allowed The attributes of the tag.
	 * @param string $name    The attribute, in lower case.
	 * @return bool
	 */
	private static function kses_attribute( array $allowed, $name ) {
		if ( isset( $allowed[ $name ] ) && '' !== $allowed[ $name ] && false !== $allowed[ $name ] ) {
			return true;
		}
		return 0 === strpos( $name, 'data-' ) && ! empty( $allowed['data-*'] ) && 1 === preg_match( '/^data-[a-z0-9_-]+$/', $name );
	}

	/**
	 * Whether the lists SVG and FORMS hold on a version of WordPress.
	 *
	 * @param mixed $version The version, as the core names it.
	 * @return bool
	 */
	public static function reads_icons( $version ) {
		return is_string( $version ) && version_compare( $version, self::ICONS_SINCE, '>=' );
	}

	/**
	 * Whether an attribute of a tag of SVG names no address but a place in
	 * the same text: href and xlink:href only as "#…", and every address of
	 * CSS in any other value (url(…) in a colour, a mask, style, as
	 * AB_MCP_Sync_Css reads it) the same way. What that reader does not read
	 * to its end (an escaped name of a function) is none, nor is a value of
	 * CSS with a function that is not on SVG_FUNCTIONS; class, id, role,
	 * aria-* and data-* are text.
	 *
	 * @param string $name  The attribute, in lower case.
	 * @param string $value Its value, decoded.
	 * @return bool
	 */
	private static function own_place( $name, $value ) {
		if ( 'href' === $name || 'xlink:href' === $name ) {
			return 0 === strpos( $value, '#' );
		}
		if ( false === strpos( $value, '(' ) ) {
			return true;
		}
		$read = AB_MCP_Sync_Css::read( $value );
		foreach ( $read['urls'] as $url ) {
			if ( 0 !== strpos( $url['url'], '#' ) ) {
				return false;
			}
		}
		if ( $read['lock'] ) {
			return false;
		}
		if ( in_array( $name, array( 'class', 'id', 'role' ), true ) || 0 === strpos( $name, 'aria-' ) || 0 === strpos( $name, 'data-' ) ) {
			return true;
		}
		// What stands before each "(": the name of a function, or nothing (and "-") in a sum.
		preg_match_all( '#([^\s(),;:+*/"\'{}]*)\s*\(#', $read['plain'], $names );
		return array() === array_diff( array_map( 'strtolower', $names[1] ), array( '', '-' ), self::SVG_FUNCTIONS );
	}

	/**
	 * A text as stored and as each decoding the core knows gives it; null
	 * where it holds a character reference and WP_HTML_Decoder of the core
	 * is not there to decode it.
	 *
	 * @param string $text Text.
	 * @return string[]|null
	 */
	private static function decodings( $text ) {
		if ( false !== strpos( $text, '&' ) && ! class_exists( 'WP_HTML_Decoder' ) ) {
			return null;
		}
		$out = array(
			$text,
			stripcslashes( $text ),
			// As the HTML parser of the core decodes (references without ";" too).
			false === strpos( $text, '&' ) ? $text : WP_HTML_Decoder::decode_attribute( $text ),
			rawurldecode( $text ),
			(string) preg_replace_callback(
				'/\\\\u([0-9a-fA-F]{4})/',
				static function ( $m ) {
					$code = hexdec( $m[1] );
					return $code < 0x80 ? chr( $code ) : $m[0];
				},
				$text
			),
		);
		return array_values( array_unique( $out ) );
	}

	/**
	 * The words of a text (letters, digits, _ and -), each once.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function words( $text ) {
		return preg_match_all( '/[A-Za-z0-9_\-\x80-\xFF]+/', (string) $text, $m ) ? array_values( array_unique( $m[0] ) ) : array();
	}

	/**
	 * The fields of the structure and the keys flat() found beside them:
	 * a flat key the structure named already is not named twice.
	 *
	 * @param string[] $fields Paths; flat keys as …~key.
	 * @return string[]
	 */
	private static function merged( array $fields ) {
		$named = array();
		foreach ( $fields as $field ) {
			if ( false === strpos( $field, '~' ) ) {
				$parts                               = preg_split( '/[.\]]/', $field );
				$named[ strtolower( (string) end( $parts ) ) ] = true;
			}
		}
		$out = array();
		foreach ( $fields as $field ) {
			$at = strrpos( $field, '~' );
			if ( false !== $at && isset( $named[ strtolower( substr( $field, $at + 1 ) ) ] ) ) {
				continue;
			}
			$out[] = $field;
		}
		return $out;
	}

	/**
	 * The check of a column of a row: a column named like a credential
	 * (names_credential(), as a field) that holds a value locks its object
	 * (post_password: a post protected by a password, *:password_protected;
	 * else *:credential_field), its value not read further; every other
	 * column is a unit (unit(), its CSS as CSS where $css).
	 *
	 * @param array  $acc    Accumulator.
	 * @param string $kind   Kind.
	 * @param string $column Column.
	 * @param mixed  $value  As stored.
	 * @param bool   $css    Whether the column holds CSS.
	 * @return void
	 */
	public static function column( array &$acc, $kind, $column, $value, $css = false ) {
		if ( '' !== (string) $value && self::names_credential( (string) $column, AB_MCP_Redactor::extra_keys() ) ) {
			$acc['credentials']['mixed'][] = array(
				'unit'   => (string) $column,
				'fields' => array( (string) $column ),
			);
			AB_MCP_Sync_Canon::lock( $acc, $kind, 'post_password' === $column ? 'password_protected' : 'credential_field', $column );
			return;
		}
		self::note( $acc, $kind, $column, self::unit( '', (string) $value, null, $css ) );
	}

	/**
	 * Note the answer of unit() in an accumulator of AB_MCP_Sync_Canon, and
	 * lock the object for a mixed unit and for one that could not be read to
	 * its end (fail closed: what is not read is never clean).
	 *
	 * @param array  $acc   Accumulator.
	 * @param string $kind  Kind.
	 * @param string $at    The unit (such as meta:_my_key).
	 * @param array  $check Answer of unit().
	 * @return bool Whether the unit stays in the canonical form (not b9).
	 */
	public static function note( array &$acc, $kind, $at, array $check ) {
		if ( 'b9' === $check['state'] ) {
			$acc['credentials']['b9'][] = (string) $at;
			return false;
		}
		if ( 'mixed' === $check['state'] ) {
			$acc['credentials']['mixed'][] = array(
				'unit'   => (string) $at,
				'fields' => $check['fields'],
			);
			AB_MCP_Sync_Canon::lock( $acc, $kind, 'credential_field', $at );
		}
		if ( 'unreadable' === $check['state'] ) {
			AB_MCP_Sync_Canon::lock( $acc, $kind, isset( $check['why'] ) ? $check['why'] : 'unreadable_value', $at );
		}
		return true;
	}

	/**
	 * @param mixed    $value  Value.
	 * @param string   $path   Path.
	 * @param string[] $extra  Extra names.
	 * @param string[] $fields Paths of credential fields found.
	 * @param int      $depth  Depth.
	 * @param int      $layers Texts unpacked above.
	 * @param string   $why    Set to php_object or unreadable_value when
	 *                         it could not be read.
	 * @param bool     $code   Inside the attributes of a block or a
	 *                         shortcode: its texts are code (flat()).
	 * @param bool     $css    The text is CSS (custom_css, every value under
	 *                         a key css, as global styles store it).
	 * @return bool Whether all of it could be read.
	 */
	private static function walk( $value, $path, array $extra, array &$fields, $depth, $layers, &$why, $code = false, $css = false ) {
		if ( $depth > AB_MCP_Sync_Canon::MAX_DEPTH || $layers > AB_MCP_Sync_Canon::MAX_LAYERS ) {
			$why = 'unreadable_value';
			return false;
		}
		// A sign alone as a value inside of a structure, as in unit().
		if ( '' !== $path && is_string( $value ) && '<' === $value ) {
			return true;
		}
		if ( is_string( $value ) ) {
			$flat = self::flat( $value, $extra, $code, $why, $css );
			if ( null === $flat ) {
				return false;
			}
			foreach ( $flat as $key ) {
				$fields[] = ( '' === $path ? '' : $path . '.' ) . '~' . $key;
			}
			if ( is_serialized( $value ) ) {
				$read = AB_MCP_Sync_Canon::unserialized( $value );
				if ( ! $read['ok'] ) {
					$why = $read['why'];
					return false;
				}
				return self::walk( $read['value'], $path, $extra, $fields, $depth, $layers + 1, $why, $code );
			}
			$json = self::json( $value );
			if ( false === $json ) {
				$why = 'unreadable_value';
				return false;
			}
			if ( null !== $json ) {
				return self::walk( $json, $path, $extra, $fields, $depth, $layers + 1, $why, $code );
			}
			// The fields code reads from the text: blocks and shortcodes.
			$inner = AB_MCP_Sync_Refs::embedded( $value );
			if ( $inner['deep'] ) {
				$why = 'unreadable_value';
				return false;
			}
			foreach ( $inner['items'] as $item ) {
				if ( ! self::walk( $item['value'], ( '' === $path ? '' : $path . '.' ) . '[' . $item['at'] . ']', $extra, $fields, $depth + 1, $layers + 1, $why, true ) ) {
					return false;
				}
			}
			return true;
		}
		if ( is_object( $value ) ) {
			$why = 'php_object';
			return false;
		}
		if ( ! is_array( $value ) ) {
			return true;
		}
		// A list of name and value: the name is the field.
		foreach ( self::NAME_KEYS as $key ) {
			if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && array_key_exists( 'value', $value ) && self::names_credential( $value[ $key ], $extra ) ) {
				$fields[] = ( '' === $path ? '' : $path . '.' ) . $value[ $key ];
			}
		}
		foreach ( $value as $key => $item ) {
			$sub = '' === $path ? (string) $key : $path . '.' . $key;
			if ( is_string( $key ) && self::names_credential( $key, $extra ) ) {
				$fields[] = $sub;
				continue;
			}
			if ( ! self::walk( $item, $sub, $extra, $fields, $depth + 1, $layers, $why, $code, $css || 'css' === $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A text that is JSON, decoded (AB_MCP_Sync_Canon::json_text()); the walk
	 * goes on in what it returns, within MAX_DEPTH and MAX_LAYERS.
	 *
	 * @param string $text Text.
	 * @return array|string|null|false
	 */
	public static function json( $text ) {
		return AB_MCP_Sync_Canon::json_text( $text );
	}
}
