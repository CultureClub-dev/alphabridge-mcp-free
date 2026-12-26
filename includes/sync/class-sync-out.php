<?php
/**
 * What lies in the trash of the staging copy goes into the trash of this
 * site (L1-1), and a menu item, a category or a tag deleted there is taken
 * out of this one (L1-3): the entrance of the class that does it, and what
 * the core asks around it.
 *
 * THE ENTRANCE (admit()): a class with takes( $kind, $subtype ), whether it
 * takes an object of this kind, and take_out( $live_id ), both public and
 * static. take_out() puts the post into the trash of this site and does
 * nothing else, through AB_MCP_Post_Status::trash_post(), which clears the
 * notes of an earlier stay there first: with old ones WordPress would delete
 * the post for good at its next clean-up. Its answer does not count, the
 * core reads the post back. This plugin admits none: without one nothing is
 * offered and nothing is taken out. There is no take_in(): the way back
 * needs no entrance.
 *
 * A MENU ITEM OR A TERM (structure()) has no trash: where the entrance takes
 * its kind, its writer takes it out with its rows in the backup of the step
 * (take_out() of the writer) and lays the same rows in again (take_in()).
 * What holds one here, holds() says, for the question, the plan and the step.
 *
 * WHAT GOES (AB_MCP_Sync_Decision::table_result()): only a post or a page
 * (TYPES), or one of those, whose line of the copy is there and says trash, unchanged here
 * since the base of its pair, and that base set by a takeover or by the
 * copy (ORIGINS), never by a confirmed proposal. That an object is missing
 * on the copy never counts.
 *
 * WHAT STAYS (stays()): what the trash would change besides the post. Asked
 * for the plan, and again under the lock of the step.
 *
 * FOR A PERSON (each()): of all a click could take out, what goes and why the
 * rest stays, before the click asks.
 *
 * THE WAY BACK (back(), returned()): only for a post that still lies in the
 * trash as the step laid it there, and only where WordPress would put it
 * back as it was. No way back of any step, with the entrance or without,
 * puts a post under a page that lies in the trash here, writes one a
 * later run laid there or took out (later()), or brings something back
 * without what it needs (waits()); and none sets the front page or the page
 * of posts of this site to one its visitors do not see (unpublished()), or
 * takes the one that is so now out of the public (home()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Out
 */
final class AB_MCP_Sync_Out {

	/** What the entrance has. */
	const SEAM = array( 'takes', 'take_out' );

	/** The post types it is asked for. */
	const TYPES = array( 'post', 'page' );

	/**
	 * What this core asks the entrance for beside posts and pages, by pair
	 * kind: a menu item, a term of the TAXONOMIES, and a widget out of its area
	 * (its writer does that as it writes the area). An entrance says yes to one
	 * only where it is named here, so with an older core all is as before.
	 */
	const KINDS = array( 'menu_item', 'term', 'widget_area' );

	/** The taxonomies whose terms are taken out here once they are deleted on the copy (structure()). */
	const TAXONOMIES = array( 'category', 'post_tag', 'wp_pattern_category' );

	/** Where the base of a pair comes from for an object to go: a run that wrote it, or the state the copy began from. */
	const ORIGINS = array( 'push', 'clone' );

	/** The keys of stays() the page has a sentence of its own for (each()); every other is rest there. */
	const SAID = array( 'comments', 'front', 'posts_page', 'trash' );

	/** The keys of holds() the page has a sentence of its own for, each as each() gives it; every other is other there. */
	const HOLDS = array(
		'default' => 'default',
		'under'   => 'above',
		'used'    => 'used',
		'menu'    => 'linked',
	);

	/** The settings that name the front page and the page of posts (Settings → Reading), by the key of stays(). */
	const PLACES = array(
		'front'      => 'page_on_front',
		'posts_page' => 'page_for_posts',
	);

	/** The notes WordPress keeps on a post in the trash: the status it had, since when, and its address. */
	const NOTES = array( '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );

	/** @var string|null The class of the entrance (admit()), null for none. */
	private static $entrance = null;

	/**
	 * Admit the entrance: a loaded class with every method of SEAM, public
	 * and static, one per request (a second one is refused); null forgets it.
	 *
	 * @param string|null $class The class.
	 * @return bool Whether it is the entrance now (true for null).
	 */
	public static function admit( $class ) {
		if ( null === $class ) {
			self::$entrance = null;
			return true;
		}
		if ( ! is_string( $class ) || ! class_exists( $class ) || ( null !== self::$entrance && $class !== self::$entrance ) ) {
			return false;
		}
		foreach ( self::SEAM as $method ) {
			if ( ! is_callable( array( $class, $method ) ) ) {
				return false;
			}
		}
		self::$entrance = $class;
		return true;
	}

	/**
	 * Whether an object is of the kind this way is for, with an entrance or
	 * without.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type.
	 * @return bool
	 */
	public static function covers( $kind, $subtype ) {
		return 'post' === $kind && in_array( $subtype, self::TYPES, true );
	}

	/**
	 * Whether an object is a menu item, or a term of the TAXONOMIES: without a
	 * trash, taken out by its writer, with an entrance or without.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Taxonomy of a term.
	 * @return bool
	 */
	public static function structure( $kind, $subtype ) {
		return 'menu_item' === $kind || ( 'term' === $kind && in_array( $subtype, self::TAXONOMIES, true ) );
	}

	/**
	 * Whether an item of a plan takes such an object out.
	 *
	 * @param array $item The item (op, kind, subtype).
	 * @return bool
	 */
	public static function removes( array $item ) {
		return 'remove' === ( $item['op'] ?? null ) && self::structure( $item['kind'] ?? null, $item['subtype'] ?? null );
	}

	/**
	 * Whether an item of a plan is a step of this way: it writes nothing of
	 * the staging site, it lays a post or a page into the trash of this one.
	 *
	 * @param array $item The item (op, kind, subtype).
	 * @return bool
	 */
	public static function step( array $item ) {
		return 'remove' === ( $item['op'] ?? null ) && self::covers( $item['kind'] ?? null, $item['subtype'] ?? null );
	}

	/**
	 * Whether the entrance takes an object of this kind, of a widget area a
	 * widget out of it; false without one.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type, or taxonomy.
	 * @return bool
	 */
	public static function takes( $kind, $subtype ) {
		$class = self::$entrance;
		return null !== $class && ( self::covers( $kind, $subtype ) || ( in_array( $kind, self::KINDS, true ) && ( 'term' !== $kind || self::structure( $kind, $subtype ) ) ) ) && true === $class::takes( $kind, $subtype );
	}

	/**
	 * The entrance asked to put a post into the trash of this site. What it
	 * answers does not count: the step reads the post back.
	 *
	 * @param int $live_id The post here.
	 */
	public static function take_out( $live_id ) {
		$class = self::$entrance;
		if ( null !== $class ) {
			$class::take_out( (int) $live_id );
		}
	}

	/**
	 * Whether a post is sticky here, read from the row of the option
	 * sticky_posts as is_sticky() reads it (a list, else none is).
	 *
	 * @param int $live_id The post here.
	 * @return bool|null Null where it does not read.
	 */
	public static function sticky( $live_id ) {
		$row  = AB_MCP_Sync_Rows::option( 'sticky_posts' );
		$read = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] ) : array(
			'ok'    => false === $row,
			'value' => array(),
		);
		if ( ! $read['ok'] ) {
			return null;
		}
		return array() !== array_filter( is_array( $read['value'] ) ? $read['value'] : array(), static fn( $one ) => is_numeric( $one ) && (int) $one === (int) $live_id );
	}

	/**
	 * Why a post or page stays outside the trash of this site, or null: what
	 * its backup does not hold or the trash would change besides it. Menus
	 * and navigations that name it are no reason (WordPress leaves out an
	 * entry whose page is in the trash, and shows it again after), nor that
	 * it is sticky (the way back sets it again).
	 *
	 * @param int  $live_id The post here.
	 * @param bool $under   Whether the posts under it are asked; false for the plan, which asks them of all its objects at once.
	 * @return array{key:string,text:string}|null key: unread, right, trash, comments, front, posts_page or under.
	 */
	public static function stays( $live_id, $under = true ) {
		$id     = (int) $live_id;
		$row    = AB_MCP_Sync_Rows::post( $id );
		$answer = static fn( $key, $text ) => array(
			'key'  => $key,
			'text' => $text,
		);
		if ( ! is_array( $row ) || ! self::covers( 'post', $row['post_type'] ) || 'trash' === $row['post_status'] ) {
			return $answer( 'unread', __( 'It does not read whole as a post or a page outside the trash, so it is not laid into the trash.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return $answer( 'right', __( 'This account may not delete it (delete_post), so it is not laid into the trash. Ask an account that may delete it to lay it into the trash in wp-admin.', 'alphabridge-mcp' ) );
		}
		if ( ! AB_MCP_Sync_Post_Writer::trashes( array( 'kind' => 'post', 'identity' => array( 'post_type' => $row['post_type'] ) ) ) ) {
			return $answer( 'trash', __( 'This site keeps no trash (EMPTY_TRASH_DAYS is 0), where WordPress would delete it for good, so it is not laid into the trash.', 'alphabridge-mcp' ) );
		}
		$comments = AB_MCP_Sync_Rows::comments( $id );
		$children = $under ? AB_MCP_Sync_Rows::children( array( $id ) ) : array();
		$places   = self::places();
		if ( null === $comments || null === $children || null === $places ) {
			return self::unread();
		}
		if ( array() !== $comments ) {
			/* translators: %s: the numbers of the comments, separated by commas. */
			return $answer( 'comments', sprintf( __( 'It has comments (%s), which the backup of its step does not hold, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $comments ) ) );
		}
		if ( isset( $places[ $id ] ) ) {
			return $answer( $places[ $id ], self::in_place() );
		}
		return empty( $children[ $id ] ) ? null : self::under( $children[ $id ] );
	}

	/**
	 * Why a menu item or a term (structure()) stays on this site, or null: the
	 * one place that says it, asked for the question and for the plan with
	 * what goes along, and by the step with nothing, once all of that went.
	 * WordPress would give the posts of a category the default one, put the
	 * terms under it a level up and delete the menu items that name it, and
	 * nothing would bring that back: so it goes only once nothing hangs on it
	 * any more. What lies in the trash holds nothing (the backup has it).
	 *
	 * @param string                  $kind    Pair kind.
	 * @param string|null             $subtype Taxonomy of a term.
	 * @param int                     $live_id The object here.
	 * @param array<string,array<int,mixed>> $goes By kind and number here, what is written or goes with it.
	 * @return array{key:string,text:string}|null key: unread, right, default, language, under, menu or used.
	 */
	public static function holds( $kind, $subtype, $live_id, array $goes = array() ) {
		$id     = (int) $live_id;
		$answer = static fn( $key, $text ) => array( 'key' => $key, 'text' => $text );
		$unread = $answer( 'unread', __( 'It, or what hangs on it here (posts, menu items, terms under it), could not be read whole, so it is not taken out.', 'alphabridge-mcp' ) );
		$cap    = 'term' === $kind ? 'delete_term' : 'delete_post';
		$row    = 'term' === $kind ? AB_MCP_Sync_Rows::term( $id, $subtype ) : AB_MCP_Sync_Rows::post( $id );
		if ( ! is_array( $row ) || ( 'term' !== $kind && 'nav_menu_item' !== $row['post_type'] ) ) {
			return $unread;
		}
		if ( 'term' === $kind ) {
			$language = AB_MCP_Sync_Rows::language_now( $id, (int) $row['term_taxonomy_id'] );
			$default  = self::is_default( $id, $subtype );
			if ( null === $language || null === $default ) {
				return $unread;
			}
			if ( $default ) {
				return $answer( 'default', __( 'It is the default one of this site (Settings → Writing), which WordPress gives to every post without another, so it is not taken out.', 'alphabridge-mcp' ) );
			}
			if ( '' !== $language ) {
				return $answer( 'language', __( 'It has a language (Polylang or WPML), and its backup does not hold the link to its translations, so it is not taken out.', 'alphabridge-mcp' ) );
			}
		}
		// After the default one, which WordPress lets nobody delete.
		if ( ! current_user_can( $cap, $id ) ) {
			/* translators: %s: a capability, as WordPress names it (delete_post, delete_term). */
			return $answer( 'right', sprintf( __( 'This account may not delete it (%s), so it is not taken out. Plan it again with an account that may delete it.', 'alphabridge-mcp' ), $cap ) );
		}
		$hanging = self::hanging( $kind, $id, $subtype );
		if ( null === $hanging ) {
			return $unread;
		}
		foreach ( $hanging as $key => list( $of, $ids ) ) {
			$stay = array_diff( $ids, array_keys( $goes[ $of ] ?? array() ) );
			if ( array() !== $stay ) {
				/* translators: %s: what stays and needs it, as the tools name it, separated by commas (post 12, menu_item 5, term 3); at most ten. */
				return $answer( $key, sprintf( __( 'Something that stays on this site still needs it (%s), so it is not taken out.', 'alphabridge-mcp' ), implode( ', ', preg_filter( '/^/', $of . ' ', array_map( 'strval', array_slice( $stay, 0, 10 ) ) ) ) ) );
			}
		}
		return null;
	}

	/**
	 * What hangs on a menu item or a term here, outside the trash: what is
	 * under it, the menu items that name a term, the posts that carry it.
	 *
	 * @param string      $kind    Pair kind.
	 * @param int         $id      The object.
	 * @param string|null $subtype Taxonomy of a term.
	 * @return array<string,array{0:string,1:int[]}>|null By the key of holds(), the kind and the numbers; null where it does not read.
	 */
	public static function hanging( $kind, $id, $subtype ) {
		if ( 'term' !== $kind ) {
			$under = AB_MCP_Sync_Rows::items_with( '_menu_item_menu_item_parent', $id );
			return null === $under ? null : array( 'under' => array( 'menu_item', $under ) );
		}
		$under = AB_MCP_Sync_Rows::terms_under( $id, $subtype );
		$items = AB_MCP_Sync_Rows::items_with( '_menu_item_object_id', $id, 'taxonomy' );
		$with  = AB_MCP_Sync_Rows::term_objects( $id, $subtype );
		$posts = null === $with ? null : AB_MCP_Sync_Rows::there( 'post', $with );
		if ( null === $under || null === $items || null === $posts ) {
			return null;
		}
		$used = array_filter( $with, static fn( int $post ): bool => ! isset( $posts[ $post ] ) || ( 'trash' !== $posts[ $post ]['post_status'] && 'revision' !== $posts[ $post ]['post_type'] ) );
		return array( 'under' => array( 'term', $under ), 'menu' => array( 'menu_item', $items ), 'used' => array( 'post', array_values( $used ) ) );
	}

	/**
	 * Whether WordPress gives a term to every post without another
	 * (wp_delete_term() deletes none of these). Not the category for posts by
	 * mail (default_email_category): WordPress deletes that one, and sets it to
	 * the default one at the start, so it would hold a former default for good.
	 *
	 * @param int    $id       The term.
	 * @param string $taxonomy Its taxonomy.
	 * @return bool|null Null where a setting does not read.
	 */
	private static function is_default( $id, $taxonomy ) {
		foreach ( array( "default_$taxonomy", "default_term_$taxonomy" ) as $name ) {
			$row = AB_MCP_Sync_Rows::option( $name );
			if ( null === $row || ( is_array( $row ) && trim( (string) $row['value'] ) === (string) $id ) ) {
				return null === $row ? null : true;
			}
		}
		return false;
	}

	/**
	 * The front page and the page of posts of this site now, the one place that
	 * says it: as the rows of their settings say, and as WordPress reads them in
	 * this request, where a plugin may name a translation.
	 *
	 * @param bool $seen Whether only where visitors get them there: none while the front page shows the latest posts (show_on_front), though a setting still names a page.
	 * @return array<int,string>|null By the number of the page front or posts_page; null where a setting does not read.
	 */
	public static function places( $seen = false ) {
		$out  = array();
		$read = array();
		foreach ( self::PLACES + array( 'shows' => 'show_on_front' ) as $key => $name ) {
			$row = AB_MCP_Sync_Rows::option( $name );
			if ( null === $row ) {
				return null;
			}
			$read[ $key ] = array( trim( (string) ( $row['value'] ?? '' ) ), get_option( $name ) );
		}
		foreach ( $seen && ! in_array( 'page', $read['shows'], true ) ? array() : self::PLACES as $key => $name ) {
			$out += array_fill_keys( array_filter( array_map( 'intval', $read[ $key ] ) ), $key );
		}
		return $out;
	}

	/**
	 * Why the front page and the page of posts stay outside the trash
	 * (stays(); of a new page AB_MCP_Sync_Post_Writer::held()).
	 *
	 * @return string
	 */
	public static function in_place() {
		return __( 'It is the front page or the page of posts of this site (Settings → Reading), which WordPress resets when it lays it into the trash, so it is not laid into the trash.', 'alphabridge-mcp' );
	}

	/**
	 * What a click does with each page and post removed on the copy, and with
	 * each menu item and term (out_of()), the one
	 * place that says it, for the question, the list «Stayed on the copy» and
	 * the list a click writes from: '' where it lays it into the trash of this
	 * site, else the first reason that holds it here: comments, front,
	 * posts_page or trash (stays()), under (a page under it stays, also one
	 * of these), changed or saved (of_report()), or rest. One that is no longer here, or in the trash here already, is left out: nothing
	 * stays of it. The plan and the step ask stays() again. Reads only.
	 *
	 * @param array<string,array>           $entries The entries of the report, by key (AB_MCP_Transfer::unpaired()).
	 * @param array<string,array<int,true>> $with    What else the click writes here, by kind and number (AB_MCP_Put_Live::along()).
	 * @return array<string,string> By the same key.
	 */
	public static function each( array $entries, array $with = array() ) {
		$things = array_filter( $entries, static fn( array $entry ): bool => self::structure( $entry['kind'], $entry['subtype'] ?? null ) );
		$out    = self::into_trash( array_diff_key( $entries, $things ) );
		foreach ( array_keys( $out, '', true ) as $key ) {
			$with['post'][ (int) $entries[ $key ]['live']['ref'] ] = true;
		}
		return $out + self::out_of( $things, $with );
	}

	/**
	 * Whether an object is still on this site, outside its trash; one that does
	 * not read is.
	 *
	 * @param string $kind    Pair kind: post, menu_item or term.
	 * @param int    $live_id The object here.
	 * @return bool
	 */
	public static function here( $kind, $live_id ) {
		$there = AB_MCP_Sync_Rows::there( 'term' === $kind ? 'term' : 'post', array( (int) $live_id ) );
		return null === $there || ( array() !== $there && 'trash' !== ( reset( $there )['post_status'] ?? '' ) );
	}

	/**
	 * What a click does with each menu item and term removed on the copy
	 * (each()): '' where it takes it out of this site, else edited, this site
	 * changed it since the copy was made; back, «Undo» brought it back here;
	 * removed (a menu item) or other (a term), the report does not say remove,
	 * as the copy has no note of it; or what holds it here (HOLDS), asked as the
	 * plan does, with what goes along and what the click writes.
	 *
	 * @param array<string,array>           $entries The entries, by key.
	 * @param array<string,array<int,true>> $with    What the click writes or takes out beside them, by kind and number.
	 * @return array<string,string> By the same key; none for one that is no longer here.
	 */
	private static function out_of( array $entries, array $with ) {
		$out  = array();
		$goes = array();
		foreach ( $entries as $key => $entry ) {
			$id = (int) ( $entry['live']['ref'] ?? 0 );
			if ( ! self::here( $entry['kind'], $id ) ) {
				continue;
			}
			$out[ $key ] = '';
			if ( 'deleted_against_changed_live' === ( $entry['result'] ?? null ) ) {
				$out[ $key ] = 'edited';
			} elseif ( 'revert' === ( $entry['pair']['origin'] ?? null ) ) {
				$out[ $key ] = 'back';
			} elseif ( 'remove' !== ( $entry['action'] ?? null ) ) {
				$out[ $key ] = 'menu_item' === $entry['kind'] ? 'removed' : 'other';
			} else {
				$goes[ $key ]                  = $id;
				$with[ $entry['kind'] ][ $id ] = true;
			}
		}
		do {
			$was = count( $goes );
			foreach ( $goes as $key => $id ) {
				$kind = $entries[ $key ]['kind'];
				$held = self::holds( $kind, $entries[ $key ]['subtype'] ?? null, $id, $with );
				if ( null !== $held ) {
					$out[ $key ] = self::HOLDS[ $held['key'] ] ?? 'other';
					unset( $goes[ $key ], $with[ $kind ][ $id ] );
				}
			}
		} while ( count( $goes ) < $was );
		return $out;
	}

	/**
	 * Of the pages removed on the copy the home page and the posts page of this
	 * site that would go into its trash (each()) but for that place: nothing
	 * else holds them, and they are published here. A click whose settings give
	 * the place away may give them another address (AB_MCP_Put_Live_Address::
	 * steps()); the next one lays them there. Reads only.
	 *
	 * @param array<string,array> $entries As each() takes them.
	 * @return array<string,array{n:int,live:int,slug:string,goes:bool,home:string}> By the same key, in the shape of a piece (AB_MCP_Transfer::put_part()): its entry, its number here, no address wished for, and home, its place, a key of PLACES.
	 */
	public static function placed( array $entries ) {
		$places = (array) self::places();
		$pages  = array_filter( $entries, static fn( array $entry ): bool => self::covers( $entry['kind'], $entry['subtype'] ?? null ) );
		$in     = array_filter( $pages, static fn( array $entry ): bool => isset( $places[ (int) ( $entry['live']['ref'] ?? 0 ) ] ) );
		$out    = array();
		foreach ( array() === $in ? array() : array_keys( array_intersect_key( self::into_trash( $pages, true ), $in ), '', true ) as $key ) {
			$id = (int) $in[ $key ]['live']['ref'];
			if ( 'publish' === ( AB_MCP_Sync_Rows::post( $id )['post_status'] ?? null ) ) {
				$out[ $key ] = array(
					'n'    => (int) $in[ $key ]['n'],
					'live' => $id,
					'slug' => '',
					'goes' => true,
					'home' => $places[ $id ],
				);
			}
		}
		return $out;
	}

	/**
	 * Of each() the pages and posts.
	 *
	 * @param array<string,array> $entries The entries, by key.
	 * @param bool                $placed  Whether their place as the home page or the posts page holds none (placed()).
	 * @return array<string,string> By the same key.
	 */
	private static function into_trash( array $entries, $placed = false ) {
		$out  = array();
		$free = array();
		foreach ( $entries as $key => $entry ) {
			$id  = (int) ( $entry['live']['ref'] ?? 0 );
			$row = AB_MCP_Sync_Rows::post( $id );
			if ( false === $row || ( is_array( $row ) && 'trash' === $row['post_status'] ) ) {
				continue;
			}
			$held = self::stays( $id, false );
			if ( null !== $held && ! ( $placed && isset( self::PLACES[ $held['key'] ] ) ) ) {
				$out[ $key ] = in_array( $held['key'], self::SAID, true ) ? $held['key'] : 'rest';
				continue;
			}
			$free[ $key ] = $id;
			$out[ $key ]  = self::of_report( $entry, $row );
		}
		$below = AB_MCP_Sync_Rows::children( array_values( $free ) );
		if ( null === $below ) {
			return array_replace( $out, array_fill_keys( array_keys( $free ), 'rest' ) );
		}
		$goes = array_filter( $free, static fn( $key ): bool => '' === $out[ $key ], ARRAY_FILTER_USE_KEY );
		do {
			$was  = $goes;
			$goes = array_filter( $was, static fn( int $id ): bool => array() === array_diff( $below[ $id ] ?? array(), $was ) );
		} while ( count( $goes ) < count( $was ) );
		foreach ( $free as $key => $id ) {
			$out[ $key ] = array() === array_diff( $below[ $id ] ?? array(), $goes ) ? $out[ $key ] : 'under';
		}
		return $out;
	}

	/**
	 * What the report and the two times say of a page or post removed on the
	 * copy that nothing holds here (each()): changed, this site changed it
	 * since the copy was made; saved, it was saved here after the copy laid it
	 * into its trash, so that one a person took back with «Undo» (or out of
	 * the trash) stays, though it reads as before; rest, the report does not
	 * say remove, or one of the times is missing; '' where it goes. Both times
	 * are those WordPress gives with each save, in UTC.
	 *
	 * @param array      $entry The entry of the report.
	 * @param array|null $row   Its row here.
	 * @return string
	 */
	private static function of_report( array $entry, $row ) {
		if ( 'deleted_against_changed_live' === ( $entry['result'] ?? null ) ) {
			return 'changed';
		}
		$here  = AB_MCP_Sync_Rows::modified_at( $row['post_modified_gmt'] ?? null );
		$there = (int) ( $entry['trashed'] ?? 0 );
		if ( 'remove' !== ( $entry['action'] ?? null ) || $here < 1 || $there < 1 ) {
			return 'rest';
		}
		return $here > $there ? 'saved' : '';
	}

	/**
	 * That a page stays for the posts under it (stays(), and the plan).
	 *
	 * @param int[] $ids The posts under it that stay, at most ten are named.
	 * @return array{key:string,text:string}
	 */
	public static function under( array $ids ) {
		return array(
			'key'  => 'under',
			/* translators: %s: the numbers of the posts, separated by commas. */
			'text' => sprintf( __( 'The posts %s hang under it, and their addresses would change with it in the trash, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', array_slice( $ids, 0, 10 ) ) ),
		);
	}

	/**
	 * That a post stays for what hangs on it does not read (stays(), and the
	 * plan).
	 *
	 * @return array{key:string,text:string}
	 */
	public static function unread() {
		return array(
			'key'  => 'unread',
			'text' => __( 'What hangs on it (comments, menu items, posts under it, the front page) could not be read whole, so it is not laid into the trash.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * The print of a post as it lies in the trash: every column, field and
	 * term the comparison reads, byte for byte. The hash of the comparison
	 * takes the addresses of the two sites as one, this one does not.
	 *
	 * @param array $now AB_MCP_Sync_Post_Writer::current().
	 * @return string
	 */
	public static function laid( array $now ) {
		$parts = AB_MCP_Sync_Post_Writer::hashes( $now, array(), array() );
		ksort( $parts );
		return AB_MCP_Sync_Canon::hash( $parts );
	}

	/**
	 * Whether a post in the trash carries no time of an earlier stay there:
	 * one from before the step is deleted, and the notes are read again.
	 * With it the daily clean-up of WordPress (wp_scheduled_delete()) would
	 * delete the post for good long before its thirty days.
	 *
	 * @param int $live_id The post here.
	 * @param int $since   When the step began to lay it there (Unix time).
	 * @return bool False also where the notes do not read.
	 */
	public static function dated( $live_id, $since ) {
		foreach ( array( true, false ) as $first ) {
			$notes = AB_MCP_Sync_Rows::meta( 'post', (int) $live_id );
			if ( null === $notes ) {
				return false;
			}
			$old = array_filter( $notes, static fn( $note ) => '_wp_trash_meta_time' === $note['key'] && (int) $note['value'] < $since );
			if ( array() === $old ) {
				return true;
			}
			foreach ( $first ? $old : array() as $note ) {
				delete_post_meta( (int) $live_id, $note['key'], $note['value'] );
			}
		}
		return false;
	}

	/**
	 * What a step of a way back says of an object it leaves whole: a post lies in
	 * the trash here, or any other is gone, and its pair names a later run than the one that wrote
	 * the step, as AB_MCP_Transfer_All::later_of() asks for a click. Its way
	 * back is that of the later run, which finds it only as that run left it.
	 * The step does not count as taken back (AB_MCP_Sync_Revert::takes_back())
	 * and may go once the later run did. Only where a step of that run laid it
	 * there does it say so; else a person did. Something gone that no step of
	 * that run took out (by_run()) goes the way it goes without one. The same
	 * for a page the step gave another address, whose row the later run wrote
	 * again and still holds (its pair is active): without the way back of that
	 * run first, the page would keep the other address for good.
	 *
	 * @param array    $journal The journal of the step that wrote.
	 * @param int|null $pair_id Its pair.
	 * @param int      $run_id  The run that wrote.
	 * @return array|WP_Error|null The result of the step: message, stays, parts; null for any other object.
	 */
	public static function later( array $journal, $pair_id, $run_id ) {
		$object = $journal['object'];
		$kind   = (string) ( $object['kind'] ?? 'post' );
		$ref    = (string) ( $object['live_ref'] ?? '' );
		if ( null === $pair_id || '' === $ref ) {
			return null;
		}
		$row   = 'post' === $kind ? AB_MCP_Sync_Rows::post( (int) $ref ) : null;
		$trash = is_array( $row ) && 'trash' === $row['post_status'];
		$w     = AB_MCP_Sync_Engine::writer_of( $journal );
		$gone  = 'post' === $kind ? false === $row : null !== $w && null === $w::current( AB_MCP_Sync_Engine::live_of( $w, $ref ) );
		$moved = is_array( $row ) && ! $trash && isset( $object[ AB_MCP_Sync_Post_Writer::ADDRESS ] );
		$pair  = $trash || $gone || $moved ? AB_MCP_Sync_Pairs::get( (int) $pair_id ) : null;
		if ( ! is_array( $pair ) || (int) $pair['last_run'] <= (int) $run_id ) {
			return is_wp_error( $pair ) ? $pair : null;
		}
		if ( $moved ) {
			$now  = AB_MCP_Sync_Post_Writer::current( (int) $ref );
			$part = array_column( $journal['parts'], null, 'part' )['row'] ?? null;
			$why  = is_array( $now ) && null !== $part && 'active' === $pair['state'] ? AB_MCP_Sync_Engine::decide( $part, AB_MCP_Sync_Post_Writer::part_hash( $now, 'row' ), '' ) : array();
			$said = 'changed' === ( $why['stays'] ?? null ) ? $why['why'] . ' ' . self::stays_used() : null;
		} elseif ( self::by_run( $pair, $kind, $ref ) ) {
			$said = $gone
				? __( 'A later run took it out of this site, so this way back leaves it as it is. Take the later run back first, then this one again.', 'alphabridge-mcp' )
				: __( 'A later run laid it into the trash of this site, so this way back leaves it as it is. Take the later run back first, then this one again.', 'alphabridge-mcp' );
		} else {
			/* translators: %s: why the way back stopped, one or more whole sentences. */
			$said = $gone ? null : sprintf( __( 'The way back stopped for this object. %s', 'alphabridge-mcp' ), __( 'It is in the trash of this site, not deleted for good.', 'alphabridge-mcp' ) );
		}
		return null === $said ? null : array(
			'message' => $said,
			'stays'   => 'changed',
			'parts'   => array_map(
				static fn( $part ) => array(
					'part'  => $part['part'],
					'state' => 'left',
				),
				$journal['parts'] ?? array()
			),
		);
	}

	/**
	 * Whether the last run of a pair took its object out of this site, or laid
	 * it into the trash.
	 *
	 * @param array      $pair The pair.
	 * @param string     $kind Its kind.
	 * @param int|string $ref  The object here.
	 * @return bool
	 */
	private static function by_run( array $pair, $kind, $ref ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $pair['last_run'] );
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$of = 'write' === $step['op'] ? (array) ( $step['parts']['object'] ?? array() ) : array();
			if ( ( ! empty( $of['trash'] ) || 'remove' === ( $of['op'] ?? null ) ) && (string) ( $of['kind'] ?? 'post' ) === (string) $kind && (string) $ref === (string) ( $of['live_ref'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why an object does not come back yet, or null: its backup names a menu
	 * item or a term that a run took out of this site and that is not back.
	 * Laid in without it, a page would lose its category for good and an item
	 * its place. The step stays open and goes once that one is back.
	 *
	 * @param string        $kind   Pair kind.
	 * @param array         $backup The backup of the step (current() of its writer).
	 * @param string[]|null $parts  The parts the step wrote: of a post, only the terms among them count; null for every one.
	 * @return string|null
	 */
	public static function waits( $kind, array $backup, $parts = null ) {
		$needs = array();
		foreach ( 'post' === $kind ? (array) ( $backup['terms'] ?? array() ) : array() as $term ) {
			if ( self::structure( 'term', $term['taxonomy'] ) && ( null === $parts || in_array( 'terms:' . $term['taxonomy'], $parts, true ) ) ) {
				$needs[] = array( 'term', (int) $term['term_id'] );
			}
		}
		if ( 'menu_item' === $kind ) {
			$is      = array_column( (array) ( $backup['meta'] ?? array() ), 'value', 'key' );
			$needs[] = array( 'menu_item', (int) ( $is['_menu_item_menu_item_parent'] ?? 0 ) );
			$needs[] = array( 'term', 'taxonomy' === ( $is['_menu_item_type'] ?? '' ) ? (int) ( $is['_menu_item_object_id'] ?? 0 ) : 0 );
		} elseif ( 'term' === $kind ) {
			$needs[] = array( 'term', (int) ( $backup['row']['parent'] ?? 0 ) );
		}
		foreach ( $needs as list( $of, $id ) ) {
			$there = $id > 0 ? AB_MCP_Sync_Rows::there( 'term' === $of ? 'term' : 'post', array( $id ) ) : null;
			$pair  = array() === $there ? AB_MCP_Sync_Pairs::find_live( (string) ( AB_MCP_Sync_Anchor::active()['source_id'] ?? '' ), $of, (string) $id ) : null;
			if ( is_array( $pair ) && self::by_run( $pair, $of, $id ) ) {
				/* translators: 1: kind of the object, as the tools name it (term, menu_item), 2: its number on this site. */
				return sprintf( __( 'It needs the %1$s %2$d, which a run took out of this site and which is not back yet, so it stays as it is. Once that one is back, plan the way back again.', 'alphabridge-mcp' ), $of, $id );
			}
		}
		return null;
	}

	/**
	 * What the way back asks before it writes an object: of the settings of
	 * PLACES, whether the page they named is published (unpublished()); of
	 * every step that changed the row of a post, whether the page above it
	 * lies in the trash (above()), whether it is the front page now
	 * (home()) and whether the address it had is free (taken()); of every step whether what the object needs is here (waits());
	 * then, of a step that laid it into the trash, whether it may
	 * come out again.
	 *
	 * That only where it lies there and the step read it back (laid); null
	 * for any other: the way back of a change decides then, which leaves what
	 * is not as the step left it. Changed in the trash since: it stays, as
	 * any object changed since a run wrote it. As the step laid it, but the
	 * page above it in the trash, a right of this account missing, its day
	 * over, a menu that would add it by itself, its address taken, or a field
	 * WordPress would change as this account saves it: it stays too, and may
	 * go back later, as where it does not read.
	 *
	 * @param array      $journal The journal of the step that wrote.
	 * @param int|string $live_id The object here.
	 * @param array      $backup  The backup of that step.
	 * @return string|array|null Why it stays and the way back stays open; what the step of the way back says of its parts, as AB_MCP_Sync_Engine::put_back(), where it changed since; null to go on.
	 */
	public static function back( array $journal, $live_id, array $backup ) {
		$id = (int) $live_id;
		if ( 'option' === ( $journal['object']['kind'] ?? 'post' ) ) {
			return self::unpublished( $journal, (string) $live_id, $backup );
		}
		if ( empty( $journal['object']['trash'] ) ) {
			$kind  = (string) ( $journal['object']['kind'] ?? 'post' );
			$waits = self::waits( $kind, $backup, array_column( $journal['parts'], 'part' ) );
			return 'post' === $kind ? self::above( $backup, $id, $journal['parts'] ) ?? $waits ?? self::home( $journal, $id, $backup ) ?? self::taken( $journal, $id, $backup ) : $waits;
		}
		$laid = $journal['object']['laid'] ?? null;
		$now  = AB_MCP_Sync_Post_Writer::current( $id );
		if ( is_wp_error( $now ) ) {
			return $now->get_error_message();
		}
		if ( ! is_string( $laid ) || ! is_array( $now ) || 'trash' !== $now['row']['post_status'] ) {
			return null;
		}
		if ( ! hash_equals( $laid, self::laid( $now ) ) ) {
			$waits = self::waits( 'post', $backup );
			if ( null !== $waits ) {
				return $waits;
			}
			return array(
				'all_back' => false,
				'parts'    => array(
					array(
						'state'        => 'left',
						/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
						'note'         => sprintf( __( 'The part %s was changed since the step wrote it, so it is left as it is.', 'alphabridge-mcp' ), self::changed( $journal, $now, $backup ) ),
						'value_before' => AB_MCP_Sync_Post_Writer::before_value( 'row', $backup, $now, $id ),
						'value_rules'  => AB_MCP_Sync_Post_Writer::VALUE_RULES,
					),
				),
				'stays'    => 'changed',
			);
		}
		$above = self::above( $backup, $id, $journal['parts'] );
		if ( null !== $above ) {
			return $above;
		}
		$may = AB_MCP_Sync_Post_Writer::restore_right( 'row', $id, $backup, $now );
		if ( true !== $may ) {
			return (string) $may;
		}
		$at   = AB_MCP_Sync_Run::now();
		$held = null === $at ? AB_MCP_Sync_Run::clock_unknown() : AB_MCP_Sync_Post_Writer::row_held( $id, $backup['row'], $now, $at );
		if ( null === $held ) {
			$held = AB_MCP_Sync_Post_Writer::slug_refusal(
				array(
					'postarr' => $backup['row'],
					'status'  => $backup['row']['post_status'],
					'type'    => $backup['row']['post_type'],
				),
				$id,
				$now['row']['post_name']
			);
		}
		$field = null === $held ? AB_MCP_Sync_Post_Writer::row_changes( $backup['row'], $backup['row']['post_type'] ) : null;
		if ( null !== $field ) {
			/* translators: %s: a column of the table posts. */
			$held = AB_MCP_Sync_Post_Writer::locked( 'post:sanitizer', sprintf( __( 'Field %s.', 'alphabridge-mcp' ), $field ) );
		}
		return null === $held ? null : ( is_wp_error( $held ) ? $held->get_error_message() : (string) $held['note'] );
	}

	/**
	 * Why the setting of the front page or of the page of posts does not go
	 * back: the page it named before the step is not published here now, so
	 * visitors would find nothing there, or does not read. Only where it would
	 * go back (goes()); 0 names none and goes back.
	 *
	 * @param array  $journal The journal of the step.
	 * @param string $name    The setting.
	 * @param array  $backup  The backup of the step.
	 * @return string|null
	 */
	private static function unpublished( array $journal, $name, array $backup ) {
		$page = in_array( $name, self::PLACES, true ) ? (int) ( $backup['row']['value'] ?? 0 ) : 0;
		$row  = $page > 0 ? AB_MCP_Sync_Rows::post( $page ) : false;
		if ( $page < 1 || 'publish' === ( $row['post_status'] ?? null ) || ! self::goes( $journal, $name, $backup ) ) {
			return null;
		}
		return null === $row
			? self::row_unread( $page )
			/* translators: 1: the name of the setting (page_on_front or page_for_posts), 2: number of the page. */
			: sprintf( __( 'The setting %1$s named page %2$d before the run. That page is not published on this site now (it may be in the trash or deleted), so the setting stays as it is. Publish the page and plan the way back again, or choose a page under Settings → Reading.', 'alphabridge-mcp' ), $name, $page );
	}

	/**
	 * Why the row of a post does not go back to a status its visitors do not
	 * see: it is the front page or the page of posts here now, or that does
	 * not read. Only where it would go back (goes()).
	 *
	 * @param array $journal The journal of the step.
	 * @param int   $live_id The post here.
	 * @param array $backup  The backup of the step.
	 * @return string|null
	 */
	private static function home( array $journal, $live_id, array $backup ) {
		$places = 'publish' === ( $backup['row']['post_status'] ?? 'publish' ) ? array() : self::places();
		if ( ( null !== $places && ! isset( $places[ (int) $live_id ] ) ) || ! self::goes( $journal, $live_id, $backup ) ) {
			return null;
		}
		return null === $places ? self::row_unread( $live_id ) : self::stays_home();
	}

	/**
	 * Why a page a step gave another address, so that a page of the copy could
	 * have the one it had (AB_MCP_Sync_Post_Writer::ADDRESS), keeps that one: the
	 * address of before is not free here, as the other page stayed with it.
	 * WordPress would store it with a number after it. Only where it would go
	 * back (goes()).
	 *
	 * @param array $journal The journal of the step.
	 * @param int   $live_id The page here.
	 * @param array $backup  The backup of the step.
	 * @return string|null
	 */
	private static function taken( array $journal, $live_id, array $backup ) {
		if ( ! isset( $journal['object'][ AB_MCP_Sync_Post_Writer::ADDRESS ] ) || ! self::goes( $journal, $live_id, $backup ) ) {
			return null;
		}
		$row  = $backup['row'];
		$free = AB_MCP_Sync_Post_Writer::slug_free(
			array(
				'slug'   => $row['post_name'],
				'id'     => (int) $live_id,
				'status' => $row['post_status'],
				'type'   => $row['post_type'],
				'parent' => (int) $row['post_parent'],
			)
		);
		if ( true === $free ) {
			return null;
		}
		return null === $free
			? self::row_unread( $live_id )
			/* translators: %s: an address (slug). */
			: sprintf( __( 'The address this page had before the run, %s, is not free on this site now, so the page keeps the one it has. Give the page that has that address another one, then plan the way back again.', 'alphabridge-mcp' ), $row['post_name'] );
	}

	/**
	 * Why the page that is the front page or the page of posts here now stays
	 * published on a way back, whose step stays open (home(); of a new page
	 * AB_MCP_Sync_Engine::revert_new()).
	 *
	 * @return string
	 */
	public static function stays_home() {
		return __( 'It is the home page or the posts page of this site (Settings → Reading) and was not published before the run, so this page stays as it is. Choose another page there first, then plan the way back again.', 'alphabridge-mcp' );
	}

	/**
	 * When something new that is still used here goes, after why it stays
	 * (AB_MCP_Sync_Engine::revert_new(), whose step stays open).
	 *
	 * @return string
	 */
	public static function stays_used() {
		return __( 'Once that is no longer so, plan the way back again.', 'alphabridge-mcp' );
	}

	/**
	 * Whether a setting of PLACES these runs wrote can go back now: it is as
	 * its step left it, and the page it named is published. After an Undo has
	 * asked each run that means the page came back only behind it, by an older
	 * run, so that what stayed goes with one more turn
	 * (AB_MCP_Transfer_All::undo_plan()).
	 *
	 * @param int[] $runs The runs.
	 * @return bool
	 */
	public static function place_free( array $runs ) {
		foreach ( $runs as $run ) {
			$steps = AB_MCP_Sync_Run::steps( (int) $run );
			foreach ( is_array( $steps ) ? array_column( $steps, 'parts' ) : array() as $of ) {
				$name   = 'option' === ( $of['object']['kind'] ?? null ) ? (string) ( $of['object']['live_ref'] ?? '' ) : '';
				$backup = in_array( $name, self::PLACES, true ) && is_array( $of['backup'] ?? null ) ? AB_MCP_Sync_Backup::get( (int) $run, $of['backup'] ) : null;
				if ( is_array( $backup ) && null !== AB_MCP_Sync_Engine::writer_of( $of ) && self::goes( $of, $name, $backup ) && null === self::unpublished( $of, $name, $backup ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * That what a way back asks first does not read, so nothing is written.
	 *
	 * @param int $id The post.
	 * @return string
	 */
	private static function row_unread( $id ) {
		/* translators: %d: post ID. */
		return sprintf( __( 'A row of the post %d could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $id );
	}

	/**
	 * Whether the row of an object would go back (AB_MCP_Sync_Engine::decide()):
	 * one changed since, or that does not read, stays either way.
	 *
	 * @param array      $journal The journal of the step.
	 * @param int|string $live_id The object here.
	 * @param array      $backup  The backup of the step.
	 * @return bool
	 */
	private static function goes( array $journal, $live_id, array $backup ) {
		$part = array_column( $journal['parts'], null, 'part' )['row'] ?? null;
		$w    = AB_MCP_Sync_Engine::writer_of( $journal );
		$now  = null === $part ? null : $w::current( $live_id );
		return is_array( $now ) && 'put_back' === AB_MCP_Sync_Engine::decide( $part, $w::part_hash( $now, 'row' ), $w::part_hash( $backup, 'row' ) )['state'];
	}

	/**
	 * Why the row of a post does not go back for the page above it in its
	 * backup: that one lies in the trash here, where nobody can open it, or
	 * does not read. Only where the row would go back
	 * (AB_MCP_Sync_Engine::decide()): one changed since stays either way.
	 *
	 * @param array   $backup  The backup of the step.
	 * @param int     $live_id The post here.
	 * @param array[] $parts   The parts of the journal of the step.
	 * @return string|null
	 */
	private static function above( array $backup, $live_id, array $parts ) {
		$parent = (int) ( $backup['row']['post_parent'] ?? 0 );
		$part   = array_column( $parts, null, 'part' )['row'] ?? null;
		$over   = $parent > 0 && null !== $part ? AB_MCP_Sync_Rows::post( $parent ) : false;
		if ( false === $over || ( is_array( $over ) && 'trash' !== $over['post_status'] ) ) {
			return null;
		}
		$row = AB_MCP_Sync_Rows::post( $live_id );
		if ( false === $row || ( is_array( $row ) && 'put_back' !== AB_MCP_Sync_Engine::decide( $part, AB_MCP_Sync_Post_Writer::row_hash( $row ), AB_MCP_Sync_Post_Writer::row_hash( $backup['row'] ) )['state'] ) ) {
			return null;
		}
		return null === $over
			? self::row_unread( $parent )
			/* translators: %d: number of the page above it. */
			: sprintf( __( 'Its parent page %d is in the trash of this site, so this page stays as it is. Take the parent page out of the trash first, then plan the way back again.', 'alphabridge-mcp' ), $parent );
	}

	/**
	 * The name of a part of a post that no longer reads as the step laid it
	 * into the trash: its row, else the first field or taxonomy that is not
	 * as before the step.
	 *
	 * @param array $journal The journal of the step.
	 * @param array $now     The post now.
	 * @param array $backup  The backup of the step.
	 * @return string
	 */
	private static function changed( array $journal, array $now, array $backup ) {
		$is = AB_MCP_Sync_Post_Writer::hashes( $now, array(), array() );
		if ( $is['row'] === ( $journal['parts'][0]['own_after'] ?? null ) ) {
			foreach ( array_keys( $is + AB_MCP_Sync_Post_Writer::hashes( $backup, array(), array() ) ) as $part ) {
				if ( 'row' !== $part && AB_MCP_Sync_Post_Writer::part_hash( $now, $part ) !== AB_MCP_Sync_Post_Writer::part_hash( $backup, $part ) ) {
					return (string) $part;
				}
			}
		}
		return 'row';
	}

	/**
	 * Whether a post lies in the trash as its step laid it there, but for a
	 * category or tag a run took out after it (AB_MCP_Sync_Engine::written()):
	 * WordPress takes that one from a post in the trash too, and the way back
	 * gives it back first.
	 *
	 * @param array      $journal The journal of the step.
	 * @param int|string $live_id The post here.
	 * @param int        $run_id  The run of the step.
	 * @return bool
	 */
	public static function without( array $journal, $live_id, $run_id ) {
		if ( empty( $journal['object']['trash'] ) || ! is_array( $journal['backup'] ?? null ) ) {
			return false;
		}
		$now    = AB_MCP_Sync_Post_Writer::current( (int) $live_id );
		$backup = AB_MCP_Sync_Backup::get( (int) $run_id, $journal['backup'] );
		if ( ! is_array( $now ) || ! is_array( $backup ) || AB_MCP_Sync_Post_Writer::row_hash( $now['row'] ) !== ( $journal['parts'][0]['own_after'] ?? null ) ) {
			return false;
		}
		foreach ( array_keys( AB_MCP_Sync_Post_Writer::hashes( $now, array(), array() ) + AB_MCP_Sync_Post_Writer::hashes( $backup, array(), array() ) ) as $part ) {
			if ( 'row' !== $part && 0 !== strpos( (string) $part, 'terms:' ) && AB_MCP_Sync_Post_Writer::part_hash( $now, $part ) !== AB_MCP_Sync_Post_Writer::part_hash( $backup, $part ) ) {
				return false;
			}
		}
		return null !== self::waits( 'post', $backup );
	}

	/**
	 * What belongs to a post beside its rows once the way back took it out
	 * of the trash: sticky again where it was, and the notes of the trash
	 * gone: with them a later stay there would end too early, or give the
	 * post back an address it no longer has (that one WordPress deletes
	 * itself as the row goes back; the comparison sees none of them).
	 *
	 * @param array $object  The object of the journal of the step.
	 * @param int   $live_id The post here.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return bool Whether it is as before the step.
	 */
	public static function returned( array $object, $live_id, array $source ) {
		$id     = (int) $live_id;
		$sticky = ! empty( $object['sticky'] );
		if ( $sticky && true !== self::sticky( $id ) ) {
			stick_post( $id );
		}
		foreach ( self::NOTES as $key ) {
			delete_post_meta( $id, $key );
		}
		$hash = AB_MCP_Sync_Post_Writer::live_hash( $id, $source );
		return self::sticky( $id ) === $sticky && is_string( $hash ) && hash_equals( (string) $object['before'], $hash );
	}
}
