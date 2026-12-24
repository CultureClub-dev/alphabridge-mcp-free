<?php
/**
 * The references the save of a core block writes into its HTML (Z8,
 * decision 12; AB_MCP_Sync_Refs::HTML), read with the HTML API of the core:
 * the class token wp-image-<id> exactly as a token of the class attribute,
 * and the attribute data-id exactly by its name — not data-class, not a
 * file name that holds the same letters, with character references
 * decoded as a browser decodes them.
 *
 * WP_HTML_Tag_Processor finds the tags and their attributes; its bookmark
 * gives the span of a tag in the text, so the canonical form can cut it out.
 * A tag with references is written in the canonical form as the core writes
 * it once its attributes are set again with PLACEHOLDER for each id; the
 * rewriter sets the same attributes to the ids of the other side. Both write
 * through set_attribute(), so a rewritten tag reads alike again.
 *
 * A class id counts as rewritable only in the spelling of canonical():
 * otherwise AB_MCP_Sync_Refs locks the object (*:reference_spelling).
 *
 * Loaded by AB_MCP_Sync_Refs only where a text can hold such a reference.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Html
 */
final class AB_MCP_Sync_Html extends WP_HTML_Tag_Processor {

	/** A class token that holds an id; the core reads it so (wp-includes/media.php:2009). */
	const CLASS_TOKEN = '/^wp-image-(\d+)\z/i';

	/** The attribute that holds an id. */
	const DATA_ID = 'data-id';

	/** What stands for an id in the canonical form of a tag. */
	const PLACEHOLDER = '~';

	/** The name of the bookmark that gives a tag's span. */
	const MARK = 'ab_mcp_sync_tag';

	/** The elements whose content the HTML API reads as text (raw text and RCDATA). */
	const TEXT_ELEMENTS = array( 'IFRAME', 'NOEMBED', 'NOFRAMES', 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'XMP' );

	/**
	 * The types of a script that is nothing but data, read as JSON: the only
	 * scripts read (AB_MCP_Sync_Credentials::html()); any other locks. An
	 * importmap and speculationrules are JSON too, but tell the browser what
	 * to load.
	 */
	const DATA_SCRIPTS = array( 'application/ld+json', 'application/json' );

	/** The marks at which WordPress cuts a text or takes a part of it out: the delimiters of blocks, the marks for a page and for more. */
	const CUTS = '~<!--(?:\s+/?wp:|nextpage-->|more)~';

	/** The elements of HTML that hold nothing and have no end tag. */
	const VOID_ELEMENTS = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );

	/** The elements of MathML whose content the browser reads as HTML: there a tag that closes itself in MathML closes nothing. */
	const MATH_TEXTS = array( 'ANNOTATION-XML', 'MI', 'MN', 'MO', 'MS', 'MTEXT' );

	/** What value_span() puts in place of a value to see the HTML API read it there. */
	const PROBE = 'ab-mcp-sync-probe';

	/**
	 * The tags of a text that hold references: each with its span, its ids in
	 * the order of the tag (class tokens, then data-id) and the tag as the
	 * canonical form has it.
	 *
	 * @param string   $text  Text.
	 * @param string[] $rules class, data_id.
	 * @return array<int,array{at:int,len:int,ids:array,canonical:bool|null,tag:string}>
	 *               canonical: canonical().
	 */
	public static function tags( $text, array $rules ) {
		$text = (string) $text;
		$out  = array();
		$p    = new self( $text );
		while ( $p->next_tag() ) {
			$ids = $p->ids( $rules );
			if ( array() === $ids || ! $p->set_bookmark( self::MARK ) ) {
				continue;
			}
			$span = $p->bookmarks[ self::MARK ];
			$p->release_bookmark( self::MARK );
			$raw   = substr( $text, $span->start, $span->length );
			$out[] = array(
				'at'        => (int) $span->start,
				'len'       => (int) $span->length,
				'ids'       => $ids,
				'canonical' => $p->canonical( $raw, $ids ),
				'tag'       => self::set_ids(
					$raw,
					$rules,
					static function () {
						return self::PLACEHOLDER;
					}
				),
			);
		}
		return $out;
	}

	/**
	 * The tags of a text as the HTML API reads them: each opener with its
	 * span, its name, its attributes (decoded as the browser decodes them:
	 * get_attribute()) and, for TEXT_ELEMENTS, its text. Null
	 * where the text ends in a token the HTML API cannot finish: what follows
	 * is not read.
	 *
	 * @param string $text Text.
	 * @return array<int,array{at:int,len:int,tag:string,attrs:array<string,string|true>,text:string|null}>|null
	 */
	public static function tag_list( $text ) {
		$text = (string) $text;
		$out  = array();
		$p    = new self( $text );
		while ( $p->next_token() ) {
			if ( '#tag' !== $p->get_token_type() || $p->is_tag_closer() || ! $p->set_bookmark( self::MARK ) ) {
				continue;
			}
			$span = $p->bookmarks[ self::MARK ];
			$p->release_bookmark( self::MARK );
			$attrs = array();
			foreach ( $p->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
				$value = $p->get_attribute( $name );
				if ( is_string( $value ) || true === $value ) {
					$attrs[ $name ] = $value;
				}
			}
			$tag   = (string) $p->get_tag();
			$out[] = array(
				'at'    => (int) $span->start,
				'len'   => (int) $span->length,
				'tag'   => $tag,
				'attrs' => $attrs,
				'text'  => in_array( $tag, self::TEXT_ELEMENTS, true ) ? (string) $p->get_modifiable_text() : null,
			);
		}
		return $p->paused_at_incomplete_token() ? null : $out;
	}

	/**
	 * Whether a text holds together however WordPress prints it. The core
	 * reads a tag to its first ">", cuts contents at the marks of CUTS and
	 * takes shortcodes and blocks out of them. Where every such place stands
	 * between the tags, only tags read here are left on the page. So: a tag
	 * holds no "<" and no ">" of its own (editors store &lt; and &gt;); a
	 * delimiter of a block is one comment to the browser as well; no mark
	 * stands in another comment, in an element whose content is read by rules
	 * of its own (TEXT_ELEMENTS, svg, math, select), and no shortcode begins
	 * or ends across such an element; and nothing the core may take out, a
	 * tag neither, stands right behind a "<". A form ends in its own text:
	 * the browser drops the next one of the page otherwise; so it ends
	 * on its page, and where its begin does, in the same block and shortcode.
	 *
	 * @param string $text Text, read to its end by tag_list().
	 * @return bool
	 */
	public static function holds_together( $text ) {
		$text = (string) $text;
		if ( 0 !== preg_match( '~<(?=[\[<])~', $text ) || false === preg_match_all( AB_MCP_Sync_Refs::BLOCK_DELIMITER, $text, $marks ) || false === preg_match_all( '~\[/([^<>&/\[\]\x00-\x20=]++)\]~', $text, $ends ) ) {
			return false;
		}
		foreach ( $marks[0] as $mark ) {
			if ( 0 !== preg_match( '/--!?>(?!\z)/', $mark ) ) {
				return false;
			}
		}
		$names = array_unique( $ends[1] );
		$form  = null; // Where the form that is open began.
		$own   = null; // The svg, math or select that is open: its name, where it began, how many of it.
		$p     = new self( $text );
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( '#text' === $type ) {
				continue;
			}
			if ( ! $p->set_bookmark( self::MARK ) ) {
				return false;
			}
			$at  = (int) $p->bookmarks[ self::MARK ]->start;
			$one = substr( $text, $at, (int) $p->bookmarks[ self::MARK ]->length );
			$end = (int) strpos( $one, '>' );
			$p->release_bookmark( self::MARK );
			// the_content() writes "]]>" as "]]&gt;", also where the ">" ends a tag.
			if ( ']]' === substr( $one, max( 0, $end - 2 ), 2 ) ) {
				return false;
			}
			if ( '#tag' !== $type ) {
				// To the core a sign alone («5 < 6») begins a tag that goes on to the next ">": not into a comment.
				$sign = $at > 0 && $end < strlen( $one ) - 1 ? strrpos( $text, '<', $at - 1 - strlen( $text ) ) : false;
				if ( false !== $sign && (int) strrpos( $text, '>', $at - 1 - strlen( $text ) ) <= $sign ) {
					return false;
				}
				// What is a comment only to the browser («<!x>», «</ x>») is a tag to the core.
				if ( ( self::COMMENT_AS_HTML_COMMENT !== $p->get_comment_type() && false !== strpos( $one, '<', 1 ) ) || 0 !== preg_match( self::CUTS, $one, $m, 0, 1 ) || ( null !== $own && 0 !== preg_match( self::CUTS, $one ) ) ) {
					return false;
				}
				continue;
			}
			$tag    = (string) $p->get_tag();
			$closer = $p->is_tag_closer();
			$inner  = (string) substr( $one, $end + 1 );
			if ( false !== strpos( substr( $one, 0, $end ), '<', 1 ) ) {
				return false;
			}
			if ( '' !== $inner ) {
				// Its text goes with it, or it goes on past its first ">".
				$alone = new self( substr( $one, 0, $end + 1 ) . '</' . $tag . '>' );
				if ( $closer || ! in_array( $tag, self::TEXT_ELEMENTS, true ) || ! $alone->next_tag() || self::cut_in( $inner, $text, $at, strlen( $one ) - strlen( strrchr( $one, '<' ) ), $names ) ) {
					return false;
				}
			}
			if ( 'FORM' === $tag ) {
				if ( $closer && null !== $form && ( self::form_cut( substr( $text, $form, $at - $form ), $names ) || self::runs_out( $text, $form, $at ) ) ) {
					return false;
				}
				$form = $closer ? null : ( $form ?? $at );
			}
			if ( null === $own ) {
				$own = ! $closer && ! $p->has_self_closing_flag() && in_array( $tag, array( 'SVG', 'MATH', 'SELECT' ), true ) ? array( $tag, $at, 1 ) : null;
			} elseif ( $tag === $own[0] && ( $closer || ! $p->has_self_closing_flag() ) ) {
				$own[2] += $closer ? -1 : 1;
				if ( 0 === $own[2] ) {
					if ( self::cut_in( substr( $text, $own[1], $at - $own[1] ), $text, $own[1], $at - $own[1], $names ) ) {
						return false;
					}
					$own = null;
				}
			}
		}
		return null === $form && null === $own;
	}

	/**
	 * Whether a shortcode that has an end begins in a part of a text and does
	 * not end there, or the other way round.
	 *
	 * @param string   $inner The part.
	 * @param string[] $names The shortcodes that have an end somewhere in the text.
	 * @return bool
	 */
	private static function uneven( $inner, array $names ) {
		foreach ( $names as $name ) {
			$name = preg_quote( $name, '~' );
			// One that closes itself has no end.
			if ( preg_match_all( '~\[' . $name . '(?![\w-])(?![^\]]*/\])~', $inner ) !== preg_match_all( '~\[/' . $name . '\]~', $inner ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a shortcode begins in a part of a text and its "]" stands behind
	 * it: the end tag of the part is in the shortcode, and may leave with it.
	 *
	 * @param string $text The text.
	 * @param int    $from Where the part begins.
	 * @param int    $to   Where its end tag begins.
	 * @return bool
	 */
	private static function runs_out( $text, $from, $to ) {
		$part = substr( $text, $from, $to - $from );
		$last = strrpos( $part, ']' );
		return 0 !== preg_match( '~\[/?[^<>&/\[\]\x00-\x20=]~', false === $last ? $part : substr( $part, $last + 1 ) ) && false !== strpos( $text, ']', $to );
	}

	/**
	 * Whether the page may show the begin of a form without its end: a page
	 * ends in it, or a block or a shortcode, which may have no output, does
	 * not stand in it whole. The blocks of a form plugin do.
	 *
	 * @param string   $inner The form up to its end tag.
	 * @param string[] $names As in uneven().
	 * @return bool
	 */
	private static function form_cut( $inner, array $names ) {
		if ( false !== strpos( $inner, '<!--nextpage-->' ) || self::uneven( $inner, $names ) || false === preg_match_all( AB_MCP_Sync_Refs::BLOCK_DELIMITER, $inner, $marks, PREG_SET_ORDER ) ) {
			return true;
		}
		$depth = 0;
		foreach ( $marks as $mark ) {
			$depth += '' !== ( $mark['closer'] ?? '' ) ? -1 : ( '' !== ( $mark['void'] ?? '' ) ? 0 : 1 );
			if ( $depth < 0 ) {
				return true;
			}
		}
		return 0 !== $depth;
	}

	/**
	 * Whether a text shows no other tag where the core balances its tags:
	 * the part before the mark for more, and every text it saves where the
	 * site is set so. To force_balance_tags() the content of TEXT_ELEMENTS
	 * and of a comment is no text, so an end tag in it may end either before
	 * its time.
	 *
	 * @param string $text Text.
	 * @param array  $tags tag_list() of it.
	 * @return bool
	 */
	public static function balances( $text, array $tags ) {
		if ( ! function_exists( 'force_balance_tags' ) || ( array() === array_intersect( array_column( $tags, 'tag' ), self::TEXT_ELEMENTS ) && 0 === preg_match( '~<!--(?!\s+/?wp:[^<]*?-->)~', (string) $text ) ) ) {
			return true;
		}
		$after = self::tag_list( force_balance_tags( (string) $text ) );
		$said  = static function ( array $tag ) {
			// A tag that closes itself gets its "/", also behind a value without quotes.
			return $tag['tag'] . serialize( array_map( static fn( $value ) => is_string( $value ) ? rtrim( $value, '/ ' ) : $value, $tag['attrs'] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- to compare, never stored.
		};
		return null !== $after && array() === array_diff( array_map( $said, $after ), array_map( $said, $tags ) );
	}

	/**
	 * Whether WordPress may cut in an element, or take out a part that begins
	 * or ends in it: it holds a mark of CUTS, a shortcode that has an end
	 * begins in it and does not end there (or the other way round), or it
	 * holds the "]" of one that began before it.
	 *
	 * @param string   $inner The element, or its content.
	 * @param string   $text  The text it stands in.
	 * @param int      $at    Where it begins there.
	 * @param int      $length How long it is there, up to its end tag or with it.
	 * @param string[] $names The shortcodes that have an end somewhere in the text.
	 * @return bool
	 */
	private static function cut_in( $inner, $text, $at, $length, array $names ) {
		if ( 0 !== preg_match( self::CUTS, $inner ) ) {
			return true;
		}
		if ( self::uneven( $inner, $names ) || self::runs_out( $text, $at, $at + $length ) ) {
			return true;
		}
		if ( false === strpos( $inner, ']' ) ) {
			return false;
		}
		$from = $at - strlen( $text );
		$open = $at > 0 ? strrpos( $text, '[', $from ) : false;
		return false !== $open && $open < $at && (int) strrpos( $text, ']', $from ) <= $open && 0 !== preg_match( '~\G\[\[?/?[^<>&/\[\]\x00-\x20=]~', $text, $m, 0, $open );
	}

	/**
	 * Whether the browser reads every svg, math and select of a text as the
	 * HTML API does. That reads a text as HTML throughout; inside these
	 * the browser goes by rules of their own: in svg and math the content of
	 * title, textarea, style or iframe (TEXT_ELEMENTS) is markup, <![CDATA[
	 * goes on past ">", and desc holds HTML again; in select a tag it does
	 * not know is dropped, and what the HTML API takes for its text is read
	 * on. So a tag could run that no reader here has seen. Both read alike
	 * where svg holds only the tags given, each closed by its own end tag or
	 * by itself, title and desc only text, no comment but <!-- -->, and
	 * select only option and optgroup; outside of svg none of these tags
	 * stands (title but for the list of the core); and where math holds none
	 * of TEXT_ELEMENTS and no such comment. Where math ends is the browser's
	 * to say (</math> ends nothing inside a paragraph in mtext), so after
	 * it, to the end of the text, no "<" stands in one of TEXT_ELEMENTS
	 * either; and so that it ends in this text, not in the next one of the
	 * page, each element in it is closed by its own end tag, in their order
	 * (one that holds nothing, and one of MathML that closes itself, by
	 * itself). Everything else: false.
	 *
	 * @param string   $text Text, read to its end by tag_list().
	 * @param string[] $svg  The tags that may stand in svg, in lower case.
	 * @return bool
	 */
	public static function reads_alike( $text, array $svg ) {
		$p    = new self( (string) $text );
		$open = array();
		$math = null; // How many math are open; null before the first.
		$held = array(); // The elements open in math, itself the first.
		while ( $p->next_token() ) {
			$type = $p->get_token_type();
			if ( ( null !== $math || array() !== $open ) && '#comment' === $type && self::COMMENT_AS_HTML_COMMENT !== $p->get_comment_type() ) {
				return false;
			}
			if ( '#tag' !== $type ) {
				continue;
			}
			$tag    = (string) $p->get_tag();
			$closer = $p->is_tag_closer();
			$listed = in_array( strtolower( $tag ), $svg, true );
			if ( 'MATH' === $tag ) {
				$math = max( 0, (int) $math ) + ( $closer ? -1 : 1 );
			} elseif ( null !== $math && in_array( $tag, self::TEXT_ELEMENTS, true ) && ( $math > 0 || false !== strpos( $p->get_modifiable_text(), '<' ) ) ) {
				return false;
			}
			if ( array() !== $held && $closer ) {
				if ( array_pop( $held ) !== $tag ) {
					return false;
				}
			} elseif ( ( array() !== $held || 'MATH' === $tag ) && ! $closer && ! in_array( $tag, self::VOID_ELEMENTS, true ) && ( ! $p->has_self_closing_flag() || array() !== array_intersect( self::MATH_TEXTS, $held ) ) ) {
				$held[] = $tag;
			}
			if ( array() === $open ) {
				if ( ! $closer && $listed && 'SVG' !== $tag && 'TITLE' !== $tag ) {
					return false;
				}
				if ( $closer || ( 'SVG' !== $tag && 'SELECT' !== $tag ) ) {
					continue;
				}
			} elseif ( 'SELECT' === $open[0] ) {
				if ( $closer && 'SELECT' === $tag ) {
					$open = array();
				} elseif ( 'OPTION' !== $tag && 'OPTGROUP' !== $tag ) {
					return false;
				}
				continue;
			} elseif ( $closer ) {
				if ( array_pop( $open ) !== $tag ) {
					return false;
				}
				continue;
			} elseif ( ! $listed || 'DESC' === end( $open ) ) {
				return false;
			} elseif ( 'TITLE' === $tag ) {
				// Its text and its end tag are read with it.
				if ( false !== strpos( $p->get_modifiable_text(), '<' ) ) {
					return false;
				}
				continue;
			}
			if ( 'SELECT' !== $tag && $p->has_self_closing_flag() ) {
				// An svg or a desc that closes itself holds nothing; older
				// versions of the HTML API also take <svg a=b/> for one.
				if ( 'SVG' === $tag || 'DESC' === $tag ) {
					return false;
				}
				continue;
			}
			$open[] = $tag;
		}
		return array() === $open && array() === $held;
	}

	/**
	 * The text nodes of a text as the HTML API reads them (Codex, round 22,
	 * B-1): each with its span in the stored text and its text decoded
	 * (get_modifiable_text()); the content of a raw text element (script,
	 * style, textarea …) is no text node here (its element reads it). Empty
	 * where the text cannot be read to its end.
	 *
	 * @param string $text Text.
	 * @return array<int,array{at:int,len:int,text:string}>
	 */
	public static function text_nodes( $text ) {
		$text = (string) $text;
		$out  = array();
		$p    = new self( $text );
		while ( $p->next_token() ) {
			if ( '#text' !== $p->get_token_type() || ! $p->set_bookmark( self::MARK ) ) {
				continue;
			}
			$span = $p->bookmarks[ self::MARK ];
			$p->release_bookmark( self::MARK );
			$out[] = array(
				'at'   => (int) $span->start,
				'len'  => (int) $span->length,
				'text' => (string) $p->get_modifiable_text(),
			);
		}
		return $p->paused_at_incomplete_token() ? array() : $out;
	}

	/**
	 * Whether a script is data in JSON: a type, in ASCII lower case without
	 * the white space around it, exactly one of DATA_SCRIPTS. Every other
	 * script (no type, an empty one, a language, any other type, one with
	 * parameters) is taken as one that runs.
	 *
	 * @param array $attrs Of tag_list().
	 * @return bool
	 */
	public static function is_data_script( array $attrs ) {
		return isset( $attrs['type'] ) && is_string( $attrs['type'] ) && in_array( strtolower( trim( $attrs['type'], " \t\n\f\r" ) ), self::DATA_SCRIPTS, true );
	}

	/**
	 * The JSON of an attribute where the core reads it as JSON: data-wp-*,
	 * the directives of the Interactivity API (extract_directive_value(),
	 * class-wp-interactivity-api.php:899: the namespace before "::" off,
	 * then json_decode()), whose value then begins with [ or {. Null for
	 * every other attribute (data-tippy-content, title, alt: text; the JSON
	 * of a plugin in another data-*: data_json()).
	 *
	 * @param string $name  Attribute (lower case).
	 * @param string $value Its value, decoded.
	 * @return string|null
	 */
	public static function json_value( $name, $value ) {
		$value = (string) $value;
		if ( 1 === preg_match( '/^([\w\-_\/]+)::./', $value ) ) {
			$value = explode( '::', $value, 2 )[1];
		}
		return 0 === strpos( (string) $name, 'data-wp-' ) && 1 === preg_match( '/^\s*[\[{]/', $value ) ? $value : null;
	}

	/**
	 * The value of a data-* attribute of a plugin that may be JSON (Codex,
	 * round 21, B-1: Fancybox data-options). Whether it is JSON of an object
	 * or a list a producer of the core writes decides its round trip
	 * (AB_MCP_Sync_Urls::ids(), which asks json_value() first: data-wp-*
	 * never comes here); else it is a text. Null for every other attribute.
	 *
	 * @param string $name  Attribute (lower case).
	 * @param string $value Its value, decoded.
	 * @return string|null
	 */
	public static function data_json( $name, $value ) {
		return 0 === strpos( (string) $name, 'data-' ) ? (string) $value : null;
	}

	/**
	 * Where the value of an attribute stands in the stored text of its tag,
	 * only where it is stored in double or single quotes in a spelling the
	 * core writes (the value itself where nothing needs escaping, as
	 * esc_attr() and as esc_url() escape it, in UTF-8), and only where the
	 * HTML API reads that span as the value:
	 * with the span replaced, get_attribute() gives the replacement (not a
	 * spelling inside another attribute). Null for every other spelling.
	 *
	 * @param string $raw   The stored text of the tag.
	 * @param string $name  Attribute (lower case).
	 * @param string $value Its value, decoded.
	 * @return array{0:int,1:int}|null Offset and length of the value in $raw.
	 */
	public static function value_span( $raw, $name, $value ) {
		$raw     = (string) $raw;
		$escaped = htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8', false );
		// As stored, as esc_attr() writes it (&amp;), as esc_url() writes it
		// (&#038;); made without a function that reads an option.
		foreach ( array_unique( array( (string) $value, $escaped, str_replace( '&amp;', '&#038;', $escaped ) ) ) as $spelling ) {
			foreach ( array( '"', "'" ) as $quote ) {
				$at = strpos( $raw, ' ' . $name . '=' . $quote . $spelling . $quote );
				if ( false === $at ) {
					continue;
				}
				$at += strlen( $name ) + 3;
				$p   = new self( substr_replace( $raw, self::PROBE, $at, strlen( $spelling ) ) );
				if ( $p->next_tag() && self::PROBE === $p->get_attribute( $name ) ) {
					return array( $at, strlen( $spelling ) );
				}
			}
		}
		return null;
	}

	/**
	 * The spans of the tags the HTML API reads in a text.
	 *
	 * @param string $text Text.
	 * @return array<int,array{0:int,1:int}> Start and end of each.
	 */
	public static function tag_spans( $text ) {
		$out = array();
		$p   = new self( (string) $text );
		while ( $p->next_tag() ) {
			if ( ! $p->set_bookmark( self::MARK ) ) {
				continue;
			}
			$span = $p->bookmarks[ self::MARK ];
			$p->release_bookmark( self::MARK );
			$out[] = array( (int) $span->start, (int) $span->start + (int) $span->length );
		}
		return $out;
	}

	/**
	 * A text with the ids of its tags replaced.
	 *
	 * @param string   $text    Text.
	 * @param string[] $rules   class, data_id.
	 * @param callable $map     function( int $id ): int|null, the id of the
	 *                          other side; null leaves it.
	 * @param bool     $changed Set when anything changed.
	 * @return string
	 */
	public static function rewrite( $text, array $rules, callable $map, &$changed ) {
		$text = (string) $text;
		$p    = new self( $text );
		$mine = false;
		while ( $p->next_tag() ) {
			if ( array() !== $p->ids( $rules ) && $p->put_ids( $rules, $map ) ) {
				$mine = true;
			}
		}
		if ( ! $mine ) {
			return $text;
		}
		$changed = true;
		return $p->get_updated_html();
	}

	/**
	 * One tag with its ids set to what $id_for gives.
	 *
	 * @param string   $tag    The text of one tag.
	 * @param string[] $rules  class, data_id.
	 * @param callable $id_for function( int $id ): string|int|null.
	 * @return string
	 */
	private static function set_ids( $tag, array $rules, callable $id_for ) {
		$p = new self( $tag );
		if ( ! $p->next_tag() ) {
			return $tag;
		}
		$p->put_ids( $rules, $id_for, true );
		return $p->get_updated_html();
	}

	/**
	 * Whether the ids of the tag the processor stands on are in the spelling
	 * that is rewritten; null where they are and the tag has no class id
	 * (there is nothing to rewrite in its class). Each id in the spelling of
	 * AB_MCP_Sync_Canon::id_spelling(), a data-id without a character
	 * reference as stored. The class id: an img whose stored text holds
	 * wp-image- only in the class attribute the HTML API reads (the first
	 * of that name: a later one is a duplicate it passes over, the pattern
	 * of wp_filter_content_tags() does not), followed by the digits of the
	 * id as stored, and whose attribute values decoded hold it once. Then
	 * the stored text holds it exactly once. The core reads the first
	 * wp-image-<digits> of the stored tag: in this spelling the id of the
	 * class, or none.
	 *
	 * @param string $raw The stored text of the tag.
	 * @param array  $ids ids().
	 * @return bool|null
	 */
	private function canonical( $raw, array $ids ) {
		$raw = (string) $raw;
		foreach ( $ids as $id ) {
			if ( null === $id['id'] || ( 'data_id' === $id['rule'] && self::stored_reference( $raw, self::DATA_ID ) ) ) {
				return false;
			}
		}
		$class = array_values( array_filter( $ids, static fn( $id ) => 'class' === $id['rule'] ) );
		if ( array() === $class ) {
			return null;
		}
		// The core reads the digits after the first wp-image- as stored: the
		// class id, digit for digit (no character reference among them).
		if ( 'IMG' !== $this->get_tag() || 1 !== preg_match( '/wp-image-([0-9]*)/i', $raw, $core ) || (string) $class[0]['id'] !== $core[1] ) {
			return false;
		}
		// Without the class the HTML API reads, no wp-image- is left: not in
		// a name, not in a duplicate attribute (were the class not set, the
		// text would keep its wp-image-). So the stored tag holds wp-image-
		// in that class only, and there once: twice would be counted below.
		$p = new self( $raw );
		$p->next_tag();
		$p->set_attribute( 'class', '' );
		if ( false !== stripos( $p->get_updated_html(), 'wp-image-' ) ) {
			return false;
		}
		$seen = 0;
		foreach ( $this->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
			$seen += preg_match_all( '/wp-image-/i', (string) $this->get_attribute( $name ) );
		}
		return 1 === $seen;
	}

	/**
	 * Whether an attribute of a tag holds a character reference as stored:
	 * set_attribute() replaces it (and only it) with a text without one.
	 *
	 * @param string $raw  The stored text of the tag.
	 * @param string $name Attribute.
	 * @return bool
	 */
	private static function stored_reference( $raw, $name ) {
		$p = new self( $raw );
		$p->next_tag();
		$p->set_attribute( $name, '' );
		return substr_count( $raw, '&' ) !== substr_count( $p->get_updated_html(), '&' );
	}

	/**
	 * The ids of the tag the processor stands on.
	 *
	 * @param string[] $rules class, data_id.
	 * @return array<int,array{rule:string,id:int|null}> id null: in another
	 *               spelling (AB_MCP_Sync_Canon::id_spelling()); a token
	 *               that holds no id is none.
	 */
	private function ids( array $rules ) {
		$out = array();
		if ( in_array( 'class', $rules, true ) ) {
			foreach ( $this->class_list() ?? array() as $token ) {
				if ( preg_match( self::CLASS_TOKEN, (string) $token, $m ) && self::holds_id( $m[1] ) ) {
					$out[] = array(
						'rule' => 'class',
						'id'   => AB_MCP_Sync_Canon::id_spelling( $m[1] ),
					);
				}
			}
		}
		if ( in_array( 'data_id', $rules, true ) ) {
			$value = $this->get_attribute( self::DATA_ID );
			if ( self::holds_id( $value ) ) {
				$out[] = array(
					'rule' => 'data_id',
					'id'   => AB_MCP_Sync_Canon::id_spelling( $value ),
				);
			}
		}
		return $out;
	}

	/**
	 * Whether the digits of a class token or the text of a data-id hold an
	 * id, in its spelling or in another (AB_MCP_Sync_Canon::id_spelling()
	 * is not 0): ids() names them, put_ids() sets them.
	 *
	 * @param mixed $value Digits or the value of data-id.
	 * @return bool
	 */
	private static function holds_id( $value ) {
		return is_string( $value ) && 0 !== AB_MCP_Sync_Canon::id_spelling( $value );
	}

	/**
	 * Set the ids of the tag the processor stands on.
	 *
	 * @param string[] $rules  class, data_id.
	 * @param callable $id_for The new id; null keeps it.
	 * @param bool     $always Write the attributes even where nothing changes.
	 * @return bool Whether an attribute was set.
	 */
	private function put_ids( array $rules, callable $id_for, $always = false ) {
		$set = false;
		if ( in_array( 'class', $rules, true ) ) {
			$class = $this->get_attribute( 'class' );
			if ( is_string( $class ) ) {
				$tokens = preg_split( '/[ \t\n\f\r]+/', $class, -1, PREG_SPLIT_NO_EMPTY );
				$new    = false;
				foreach ( $tokens as $i => $token ) {
					if ( preg_match( self::CLASS_TOKEN, $token, $m ) && self::holds_id( $m[1] ) ) {
						$id = call_user_func( $id_for, (int) $m[1] );
						if ( null !== $id && 'wp-image-' . $id !== $token ) {
							$tokens[ $i ] = 'wp-image-' . $id;
							$new          = true;
						}
					}
				}
				if ( $new || $always ) {
					$this->set_attribute( 'class', implode( ' ', $tokens ) );
					$set = true;
				}
			}
		}
		if ( in_array( 'data_id', $rules, true ) ) {
			$value = $this->get_attribute( self::DATA_ID );
			if ( self::holds_id( $value ) ) {
				$id = call_user_func( $id_for, (int) $value );
				if ( null !== $id && ( (string) $id !== $value || $always ) ) {
					$this->set_attribute( self::DATA_ID, (string) $id );
					$set = true;
				}
			}
		}
		return $set;
	}
}
