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
 * A MENU deleted there as a whole goes whole or not at all, in ONE step: with
 * every item that hangs in it here (with of its entry and of the journal),
 * each deleted on the copy with it and unchanged here
 * (AB_MCP_Sync_Decision::whole_menus()), and only where nothing of this site
 * shows it once the click is through (menu_shown()). Its items are no steps of
 * their own. The way back lays all of it in, its positions last and only where
 * no other menu has them by then.
 *
 * WHAT THE SITE EDITOR KEEPS (SITE), a template, a template part, a pattern, a
 * navigation, lies in the trash of this site as a page does, though the editor
 * deletes it for good there: so it keeps its number and its earlier versions,
 * and visitors get the file of the theme, as WordPress asks for a template by
 * its address, which is another one in the trash. A template or a template
 * part whose theme runs here and has a file for it goes (reset()); any other
 * only where nothing of this site shows it once the click is through (used()).
 *
 * WHAT GOES (AB_MCP_Sync_Decision::table_result()): only a post or a page
 * (TYPES), one of SITE, or one of those, whose line of the copy is there and says trash, unchanged here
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

	/** The post types it is asked for: what a click takes whole or not at all (AB_MCP_Put_Live::trashes()). For a type of its own its writer answers (page()). */
	const TYPES = array( 'post', 'page' );

	/** The post types of the site editor it is asked for beside them, each by itself: an older entrance takes none. */
	const SITE = array( 'wp_template', 'wp_template_part', 'wp_block', 'wp_navigation' );

	/**
	 * What this core asks the entrance for beside posts and pages, by pair
	 * kind: a menu item, a term of the TAXONOMIES, a widget out of its area
	 * (its writer does that as it writes the area), and a whole menu with its
	 * items. An entrance says yes to one
	 * only where it is named here, so with an older core all is as before.
	 */
	const KINDS = array( 'menu_item', 'term', 'widget_area', 'menu' );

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
		'items'   => 'menu_items',
		'shown'   => 'menu_used',
	);

	/** The settings that name the front page and the page of posts (Settings → Reading), by the key of stays(). */
	const PLACES = array(
		'front'      => 'page_on_front',
		'posts_page' => 'page_for_posts',
	);

	/** What a newer entrance has beside SEAM: whether a click may bring back what was deleted on this site (brings()). */
	const BRINGS = 'brings_back';

	/** What the writer of one of SITE, or of the menus, has beside its seam: what of this site shows it (used(), menu_shown()). */
	const USERS = 'users';

	/** @var array<int|string,array[]> By number here what shows one of SITE that stays, as once_gone() found it last in this request, and by menu and number that of a menu, as out_of() did (shown_here()). */
	private static $shown = array();

	/** How an object a click brings back lies on this site (back of its entry): in the trash, or deleted for good. */
	const TRASHED = 'trashed';
	const DELETED = 'deleted';

	/** The notes WordPress keeps on a post in the trash: the status it had, since when, and its address. */
	const NOTES = array( '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug' );

	/** Seconds after the last sign of life of a run the server ended within which its page may have come into the trash by it (left()), or its file been written by it (AB_MCP_Sync_Attachment_Writer::scraps()). */
	const GRACE = 60;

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
		return self::page( $kind, $subtype ) || self::site( $kind, $subtype );
	}

	/**
	 * Whether an object is a post or a page, or an entry of a type of its own,
	 * where its writer says that one deleted on the copy goes into the trash here
	 * (AB_MCP_Sync_Types::can()): with an AlphaBridge Pro of a version before, or
	 * none, such an entry is none of these, and all of it is as before.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type.
	 * @return bool
	 */
	public static function page( $kind, $subtype ) {
		return 'post' === $kind && ( in_array( $subtype, self::TYPES, true ) || AB_MCP_Sync_Types::can( $subtype, 'trash' ) );
	}

	/**
	 * Whether an object is one of the site editor (SITE).
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type.
	 * @return bool
	 */
	public static function site( $kind, $subtype ) {
		return 'post' === $kind && in_array( $subtype, self::SITE, true );
	}

	/**
	 * Whether visitors of this site get the file of the theme where this template
	 * or template part is gone: its theme is the one that runs here, and it has a
	 * file for it.
	 *
	 * @param int $live_id The post here.
	 * @return bool
	 */
	public static function reset( $live_id ) {
		$post = get_post( (int) $live_id );
		return $post instanceof WP_Post && in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) && self::themed( $post )
			&& null !== get_block_file_template( get_stylesheet() . '//' . $post->post_name, $post->post_type );
	}

	/**
	 * Whether a template or template part is one of the theme that runs here; any
	 * other of SITE belongs to none.
	 *
	 * @param WP_Post $post The post here.
	 * @return bool
	 */
	private static function themed( WP_Post $post ) {
		if ( ! in_array( $post->post_type, array( 'wp_template', 'wp_template_part' ), true ) ) {
			return true;
		}
		$themes = get_the_terms( $post, 'wp_theme' );
		return is_array( $themes ) && array( get_stylesheet() ) === array_column( $themes, 'name' );
	}

	/**
	 * What of this site still shows one of SITE without a file of the theme in
	 * its place, once a click is through, or null where nothing does: the one
	 * place that says it, for the question and the plan (once_gone()) with what the
	 * click writes and lays into the trash, and for the step (stays()) with
	 * nothing, once all of that is done. Its writer reads it (USERS); where that
	 * one cannot, or something does not read, it stays.
	 *
	 * @param int    $live_id The post here.
	 * @param string $there   Its number on the copy, by which the versions of the copy name it.
	 * @param array  $after   writes, versions() of what the click writes; goes, by number here the posts it lays into the trash. None for this site as it is.
	 * @return array{key:string,text:string,by:array[]}|null key: unread; used, what by names shows it now and then; fallback, a navigation block without a menu of its own does; site, something will that does not now, or its writer does not say.
	 */
	public static function used( $live_id, $there = '', array $after = array() ) {
		return self::shown_by( self::users( $live_id, $there, $after ) );
	}

	/**
	 * What users() says as used() gives it.
	 *
	 * @param array|null $read users().
	 * @return array{key:string,text:string,by:array[]}|null
	 */
	private static function shown_by( $read ) {
		$by = $read['by'] ?? array();
		if ( array() !== $by ) {
			$names = array_map( static fn( array $one ): string => 0 === (int) $one['live'] && 'widget' !== $one['kind'] ? $one['subtype'] . ' ' . $one['name'] : $one['kind'] . ' ' . $one['live'], array_slice( $by, 0, 10 ) );
			return array(
				'key'  => 'used',
				/* translators: %s: what stays and shows it, as the tools name it, separated by commas (post 12, widget block-3); at most ten. */
				'text' => sprintf( __( 'Something that stays on this site still shows it (%s), so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $names ) ),
				'by'   => $by,
			);
		}
		if ( null === $read ) {
			return self::unread() + array( 'by' => array() );
		}
		if ( ! empty( $read['fallback'] ) ) {
			return array( 'key' => 'fallback', 'text' => self::stays_fallback(), 'by' => array() );
		}
		return array() === $read || ! empty( $read['later'] ) ? array( 'key' => 'site', 'text' => self::stays_site(), 'by' => array() ) : null;
	}

	/**
	 * What the writer of one of SITE says of it (USERS), as used() takes it.
	 *
	 * @param int    $live_id The post here.
	 * @param string $there   Its number on the copy.
	 * @param array  $after   As used() takes it.
	 * @return array{by:array[],later:bool,fallback:bool,first:int[]}|array{}|null by: what shows it now and then, each kind, subtype, live and name; later: something shows it only then; fallback: a navigation block without a menu of its own shows it now and then; first: the posts that go too and name it now. Empty where its writer cannot say, null where something does not read.
	 */
	private static function users( $live_id, $there, array $after ) {
		$post = get_post( (int) $live_id );
		if ( ! $post instanceof WP_Post || ! self::themed( $post ) ) {
			return array();
		}
		$w = AB_MCP_Sync_Engine::writer( 'post', $post->post_type );
		if ( ! AB_MCP_Sync_Engine::seam( $w, self::USERS ) ) {
			return array();
		}
		$read = call_user_func( array( $w, self::USERS ), (int) $live_id, (string) $there, $after + array( 'writes' => array(), 'goes' => array() ) );
		return is_array( $read ) ? $read : null;
	}

	/**
	 * Of those of SITE a click would lay into the trash which go, in the order
	 * they can: one only after everything that names it and goes too, so two that
	 * name each other both stay.
	 *
	 * @param array<int|string,array{live:int,there:string}> $of     Each its number here and on the copy.
	 * @param array<int,true>                                $goes   By number here what goes whatever these do.
	 * @param array[]                                        $writes versions() of what the click writes.
	 * @return array{goes:array<int|string,int[]>,stays:array<int|string,array{key:string,text:string,by:array[]}>} By the same key: of one that goes the numbers here of those that go before it, of one that stays used().
	 */
	public static function once_gone( array $of, array $goes, array $writes ) {
		$out = array( 'goes' => array(), 'stays' => array() );
		do {
			$was          = count( $out['goes'] );
			$out['stays'] = array();
			foreach ( array_diff_key( $of, $out['goes'] ) as $key => $one ) {
				$read = self::users( $one['live'], $one['there'], array( 'writes' => $writes, 'goes' => $goes ) );
				$held = self::shown_by( $read );
				if ( null !== $held ) {
					$out['stays'][ $key ] = $held;
					continue;
				}
				$out['goes'][ $key ]        = $read['first'];
				$goes[ (int) $one['live'] ] = true;
			}
		} while ( array() !== $out['stays'] && count( $out['goes'] ) > $was );
		self::$shown = array_column( array_map( static fn( $key ): array => array( (int) $of[ $key ]['live'], $out['stays'][ $key ]['by'] ), array_keys( $out['stays'] ) ), 1, 0 ) + self::$shown;
		return $out;
	}

	/**
	 * What of this site shows one of SITE, or a menu, that stays, for the sentence
	 * that names it: as the question of this request found it with all the click
	 * writes and takes along (once_gone(), out_of()), so that it names nothing the
	 * click sees to; else what shows it now (used(), menu_shown()).
	 *
	 * @param int  $live_id The post here, or the menu.
	 * @param bool $menu    Whether it is a menu.
	 * @return array[] by of used() or menu_shown().
	 */
	public static function shown_here( $live_id, $menu = false ) {
		$id = (int) $live_id;
		return self::$shown[ $menu ? "menu $id" : $id ] ?? ( $menu ? self::menu_shown( $id ) : self::used( $id ) )['by'] ?? array();
	}

	/**
	 * What a click writes, as used() asks it: of each object its new version, by
	 * what that one names on the copy, a number (post:12, term:4) as well as a name
	 * (part:theme//slug, template:slug; AB_MCP_Sync_Post_Writer::order_refs()).
	 * Only contents and widget areas name one.
	 *
	 * @param array[] $written Each kind, subtype, ref (its number on the copy) and live (here, 0 for a new one).
	 * @param array   $lines   AB_MCP_Sync_Engine::lines().
	 * @return array[] Each kind, type, op, staging_ref, live_ref, theme, slug, status, content and names; names null where its line is not there.
	 */
	public static function versions( array $written, array $lines ) {
		$out = array();
		foreach ( $written as $one ) {
			if ( ! in_array( $one['kind'], array( 'post', 'widget_area' ), true ) ) {
				continue;
			}
			$line  = $lines['lines'][ $one['kind'] . "\0" . $one['ref'] ] ?? null;
			$names = null;
			if ( is_array( $line ) ) {
				$refs  = AB_MCP_Sync_Post_Writer::order_refs( $line );
				$ids   = array_column( array_filter( (array) ( $line['refs'] ?? array() ), static fn( $ref ): bool => 'post' === ( $ref['space'] ?? null ) ), 'id' );
				$terms = array_column( array_filter( (array) ( $line['refs'] ?? array() ), static fn( $ref ): bool => 'term' === ( $ref['space'] ?? null ) ), 'id' );
				$names = array_values( array_unique( array_merge( preg_filter( '/^/', 'post:', array_map( 'strval', array_merge( $ids, $refs['posts'] ) ) ), preg_filter( '/^/', 'term:', array_map( 'strval', $terms ) ), $refs['parts'], $refs['templates'] ) ) );
			}
			$row   = (array) ( $line['content']['row'] ?? array() );
			$out[] = array(
				'kind'        => (string) $one['kind'],
				'type'        => (string) $one['subtype'],
				'op'          => (int) $one['live'] > 0 ? 'update' : 'create',
				'staging_ref' => (string) $one['ref'],
				'live_ref'    => (int) $one['live'] > 0 ? (int) $one['live'] : null,
				'theme'       => (string) ( $line['identity']['theme'] ?? '' ),
				'slug'        => (string) ( $line['identity']['post_name'] ?? '' ),
				'status'      => AB_MCP_Sync_Post_Writer::bytes( $row['post_status'] ?? '' ),
				'content'     => AB_MCP_Sync_Post_Writer::bytes( $row['post_content'] ?? '' ),
				'names'       => $names,
			);
		}
		return $out;
	}

	/**
	 * Whether an object is a menu, a menu item, or a term of the TAXONOMIES: without
	 * a trash, taken out by its writer, with an entrance or without.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Taxonomy of a term.
	 * @return bool
	 */
	public static function structure( $kind, $subtype ) {
		return in_array( $kind, array( 'menu_item', 'menu' ), true ) || ( 'term' === $kind && in_array( $subtype, self::TAXONOMIES, true ) );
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
		if ( null !== $class && ! in_array( $subtype, self::TYPES, true ) && self::page( $kind, $subtype ) ) {
			return true;
		}
		return null !== $class && ( self::covers( $kind, $subtype ) || ( in_array( $kind, self::KINDS, true ) && ( 'term' !== $kind || self::structure( $kind, $subtype ) ) ) ) && true === $class::takes( $kind, $subtype );
	}

	/**
	 * Whether a click may bring an object of this kind back that was deleted on
	 * this site and changed on the copy: only where the entrance says so of its
	 * type; an older one, without the method, brings nothing back.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type.
	 * @return bool
	 */
	public static function brings( $kind, $subtype ) {
		$ask = array( self::$entrance, self::BRINGS );
		return null !== self::$entrance && self::covers( $kind, $subtype ) && is_callable( $ask ) && true === call_user_func( $ask, $kind, $subtype );
	}

	/**
	 * How a post that was deleted on this site lies here, by its own row alone:
	 * that an inventory does not hold it proves nothing.
	 *
	 * @param int $live_id The post here.
	 * @return string|null TRASHED or DELETED; null where it is there, or its row does not read.
	 */
	public static function deleted( $live_id ) {
		$row = AB_MCP_Sync_Rows::post( (int) $live_id );
		return false === $row ? self::DELETED : ( 'trash' === ( $row['post_status'] ?? null ) ? self::TRASHED : null );
	}

	/**
	 * How a post a click could bring back lies here (deleted()), only where no
	 * other one has its address on this site by now, of a template its name:
	 * asked as WordPress asks of a published one.
	 *
	 * @param int    $live_id Its number here.
	 * @param string $type    Its type.
	 * @param string $slug    Its address on the copy.
	 * @param int    $parent  The page above it here, 0 for none.
	 * @return string|null deleted(); null also where another one has its place, or that does not read.
	 */
	public static function comes_back( $live_id, $type, $slug, $parent ) {
		$how = self::deleted( $live_id );
		$at  = array(
			'slug'   => (string) $slug,
			'id'     => self::TRASHED === $how ? (int) $live_id : 0,
			'status' => 'publish',
			'type'   => (string) $type,
			'parent' => (int) $parent,
		);
		return null !== $how && ( '' === $at['slug'] || true === AB_MCP_Sync_Post_Writer::slug_free( $at ) ) ? $how : null;
	}

	/**
	 * The notes of the trash (NOTES) on a post here, each with its values.
	 *
	 * @param int $live_id The post here.
	 * @return array<string,string[]>|null Null where they do not read.
	 */
	public static function notes( $live_id ) {
		$rows = AB_MCP_Sync_Rows::meta( 'post', (int) $live_id );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			if ( in_array( $row['key'], self::NOTES, true ) ) {
				$out[ $row['key'] ][] = (string) $row['value'];
			}
		}
		return null === $rows ? null : $out;
	}

	/**
	 * The address a post outside the trash had before a request ended in
	 * wp_trash_post() on it, as the notes of WordPress say it: it notes the
	 * status first, then the address, gives the post the address of the trash,
	 * and only then the status trash. Each status noted is the one the post has,
	 * and each address noted the one it has now or had before that ending.
	 *
	 * @param int   $live_id The post here.
	 * @param array $row     Its row.
	 * @return string|false|null Null where nothing is noted; false where the notes do not fit it, or do not read.
	 */
	public static function address_noted( $live_id, array $row ) {
		$notes = self::notes( $live_id );
		if ( null === $notes || array() === $notes ) {
			return null === $notes ? false : null;
		}
		$name = (string) $row['post_name'];
		$was  = array_values( array_unique( $notes['_wp_desired_post_slug'] ?? array( $name ) ) );
		$fits = array( (string) $row['post_status'] ) === array_values( array_unique( $notes['_wp_trash_meta_status'] ?? array() ) )
			&& 1 === count( $was ) && in_array( $name, array( $was[0], _truncate_post_slug( $was[0], 191 ) . '__trashed' ), true );
		return $fits ? $was[0] : false;
	}

	/**
	 * Of each note of the trash (NOTES) on a post only the newest: WordPress
	 * notes them again where it lays a post there that a request ended with
	 * before (address_noted()).
	 *
	 * @param int $live_id The post here.
	 */
	public static function noted_once( $live_id ) {
		$last = array();
		foreach ( (array) AB_MCP_Sync_Rows::meta( 'post', (int) $live_id ) as $note ) {
			if ( ! in_array( $note['key'], self::NOTES, true ) ) {
				continue;
			}
			if ( isset( $last[ $note['key'] ] ) ) {
				delete_metadata_by_mid( 'post', $last[ $note['key'] ] );
			}
			$last[ $note['key'] ] = $note['meta_id'];
		}
	}

	/**
	 * What belongs to a post beside its rows once a step brought it out of the
	 * trash: the notes gone, with which WordPress would delete it too early at a
	 * later stay there, and the comments back that went there with it.
	 *
	 * @param int $live_id The post here.
	 * @return bool Whether none of the notes is left.
	 */
	public static function brought( $live_id ) {
		foreach ( self::NOTES as $key ) {
			delete_post_meta( (int) $live_id, $key );
		}
		wp_untrash_post_comments( (int) $live_id );
		return array() === self::notes( $live_id );
	}

	/**
	 * The same once the way back of such a step laid it into the trash again:
	 * its notes of before with the time of now, so that WordPress keeps it there
	 * as long as anything laid there today, and its comments with it.
	 *
	 * @param int                    $live_id The post here.
	 * @param array<string,string[]> $notes   notes() before the step.
	 * @return bool Whether it has these notes.
	 */
	public static function laid_again( $live_id, array $notes ) {
		$id = (int) $live_id;
		if ( isset( $notes['_wp_trash_meta_time'] ) ) {
			$notes['_wp_trash_meta_time'] = array( (string) time() );
		}
		foreach ( self::NOTES as $key ) {
			delete_post_meta( $id, $key );
			foreach ( $notes[ $key ] ?? array() as $value ) {
				add_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
		wp_trash_post_comments( $id );
		return self::notes( $id ) == $notes; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the keys in any order.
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
	 * it is sticky (the way back sets it again). One of SITE has none of these;
	 * where nothing of the theme takes its place (reset()), it stays as long as
	 * something here shows it (used()). An entry of a type of its own that a
	 * visitor sent in, or that another plugin has here by now, stays as well.
	 *
	 * @param int         $live_id The post here.
	 * @param bool        $under   Whether the posts under it, or what shows it, are asked; false for the question and the plan, which ask them of all their objects at once.
	 * @param string|null $plugin  Of an entry of a type of its own the plugin the report named with it; null for the question and the plan.
	 * @return array{key:string,text:string}|null key: unread, right, trash, site, type, used, fallback, comments, front, posts_page or under.
	 */
	public static function stays( $live_id, $under = true, $plugin = null ) {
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
		$site = self::site( 'post', $row['post_type'] );
		// Whether this site keeps a trash is one answer for every type; the writer of pages gives it for its own alone.
		if ( ! AB_MCP_Sync_Post_Writer::trashes( array( 'kind' => 'post', 'identity' => array( 'post_type' => $site ? 'page' : $row['post_type'] ) ) ) ) {
			return $answer( 'trash', __( 'This site keeps no trash (EMPTY_TRASH_DAYS is 0), where WordPress would delete it for good, so it is not laid into the trash.', 'alphabridge-mcp' ) );
		}
		if ( $site ) {
			$post = self::reset( $id ) ? null : get_post( $id );
			if ( null !== $post && ! self::themed( $post ) ) {
				return $answer( 'site', self::stays_site() );
			}
			return null !== $post && $under ? self::used( $id ) : null;
		}
		if ( ! in_array( $row['post_type'], self::TYPES, true ) ) {
			$meta = AB_MCP_Sync_Rows::meta( 'post', $id );
			if ( null === $meta ) {
				return self::unread();
			}
			if ( AB_MCP_Sync_Types::sent_in( $row['post_type'], $meta ) || ( null !== $plugin && AB_MCP_Sync_Types::of( $row['post_type'] ) !== $plugin ) ) {
				return $answer( 'type', AB_MCP_Sync_Said::text( AB_MCP_Sync_Types::lock()['reason'] ) );
			}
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
	 * any more. What lies in the trash holds nothing (the backup has it). A menu
	 * goes with its items, those in $goes, and an item beside them holds it, as
	 * does what still shows it (menu_shown()).
	 *
	 * @param string                  $kind    Pair kind.
	 * @param string|null             $subtype Taxonomy of a term.
	 * @param int                     $live_id The object here.
	 * @param array<string,array<int,mixed>> $goes By kind and number here, what is written or goes with it; of a menu its own items, also for the step.
	 * @param string                  $there   Of a menu its number on the copy, as menu_shown() takes it.
	 * @param array                   $after   Of a menu what the click does beside it, as menu_shown() takes it.
	 * @return array{key:string,text:string,by?:array[]}|null key: unread, right, default, language, under, menu or used; of a menu items or shown, the last with by of menu_shown().
	 */
	public static function holds( $kind, $subtype, $live_id, array $goes = array(), $there = '', array $after = array() ) {
		$id     = (int) $live_id;
		$answer = static fn( $key, $text ) => array( 'key' => $key, 'text' => $text );
		$unread = $answer( 'unread', __( 'It, or what hangs on it here (posts, menu items, terms under it), could not be read whole, so it is not taken out.', 'alphabridge-mcp' ) );
		$menu   = 'menu' === $kind;
		$cap    = 'menu_item' === $kind ? 'delete_post' : 'delete_term';
		$row    = 'menu_item' === $kind ? AB_MCP_Sync_Rows::post( $id ) : AB_MCP_Sync_Rows::term( $id, $menu ? 'nav_menu' : $subtype );
		if ( ! is_array( $row ) || ( 'menu_item' === $kind && 'nav_menu_item' !== $row['post_type'] ) ) {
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
		$hanging = $menu ? self::items_in( $id ) : self::hanging( $kind, $id, $subtype );
		if ( null === $hanging ) {
			return $unread;
		}
		foreach ( $menu ? array( 'items' => array( 'menu_item', $hanging ) ) : $hanging as $key => list( $of, $ids ) ) {
			$stay = array_diff( $ids, array_keys( $goes[ $of ] ?? array() ) );
			if ( array() !== $stay ) {
				/* translators: %s: what stays and needs it, as the tools name it, separated by commas (post 12, menu_item 5, term 3); at most ten. */
				return $answer( $key, sprintf( __( 'Something that stays on this site still needs it (%s), so it is not taken out.', 'alphabridge-mcp' ), implode( ', ', preg_filter( '/^/', $of . ' ', array_map( 'strval', array_slice( $stay, 0, 10 ) ) ) ) ) );
			}
		}
		$shown = $menu ? self::menu_shown( $id, $there, $after ) : array( 'by' => array(), 'later' => false );
		if ( null === $shown ) {
			return $unread;
		}
		if ( array() !== $shown['by'] ) {
			/* translators: %s: what stays and needs it, as the tools name it, separated by commas (post 12, menu_item 5, term 3); at most ten. */
			return $answer( 'shown', sprintf( __( 'Something that stays on this site still needs it (%s), so it is not taken out.', 'alphabridge-mcp' ), implode( ', ', array_map( static fn( array $one ): string => $one['kind'] . ' ' . $one['live'], array_slice( $shown['by'], 0, 10 ) ) ) ) ) + array( 'by' => $shown['by'] );
		}
		return $shown['later'] ? $unread : null;
	}

	/**
	 * The items that hang in a menu here, outside the trash.
	 *
	 * @param int $id The menu.
	 * @return int[]|null Null where they do not read.
	 */
	private static function items_in( $id ) {
		$items = AB_MCP_Sync_Rows::term_objects( (int) $id, 'nav_menu' );
		$there = null === $items ? null : AB_MCP_Sync_Rows::there( 'post', $items );
		return null === $there ? null : array_keys( array_filter( $there, static fn( array $row ): bool => 'trash' !== $row['post_status'] ) );
	}

	/**
	 * What of this site shows a menu by its number once a click is through, a
	 * widget in an area or a block in a content, as its writer reads it (USERS):
	 * for the question and the plan with what the click writes and lays into the
	 * trash, for the step and the list with nothing.
	 *
	 * @param int    $live_id The menu here.
	 * @param string $there   Its number on the copy, by which the versions of the copy name it.
	 * @param array  $after   writes, versions() of what the click writes; goes, by number here the posts it lays into the trash. None for this site as it is.
	 * @return array{by:array[],later:bool}|null by: what shows it now and then, each kind, subtype, live and name; later: something will that does not now. Null where it does not read, or its writer does not say.
	 */
	public static function menu_shown( $live_id, $there = '', array $after = array() ) {
		$w    = AB_MCP_Sync_Engine::writer( 'menu', 'nav_menu' );
		$read = AB_MCP_Sync_Engine::seam( $w, self::USERS ) ? call_user_func( array( $w, self::USERS ), (int) $live_id, (string) $there, $after + array( 'writes' => array(), 'goes' => array() ) ) : null;
		return is_array( $read ) ? $read : null;
	}

	/**
	 * The items a step of the plan, or its journal, takes out with their menu,
	 * as holds() takes them.
	 *
	 * @param array $of The item of the plan, or the object of the journal.
	 * @return array<string,array<int,true>>
	 */
	public static function with_menu( array $of ) {
		return 'menu' === ( $of['kind'] ?? null ) ? array( 'menu_item' => array_fill_keys( array_map( 'intval', array_column( (array) ( $of['with'] ?? array() ), 'live' ) ), true ) ) : array();
	}

	/**
	 * What hangs on a menu item or a term here, outside the trash: what is
	 * under it, the menu items that name a term, the posts that carry it. Of a
	 * menu nothing: its items go in its own step.
	 *
	 * @param string      $kind    Pair kind.
	 * @param int         $id      The object.
	 * @param string|null $subtype Taxonomy of a term.
	 * @return array<string,array{0:string,1:int[]}>|null By the key of holds(), the kind and the numbers; null where it does not read.
	 */
	public static function hanging( $kind, $id, $subtype ) {
		if ( 'menu' === $kind ) {
			return array();
		}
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
	 * each menu, menu item and term (out_of()), the one
	 * place that says it, for the question, the list «Stayed on the copy» and
	 * the list a click writes from: '' where it lays it into the trash of this
	 * site, else the first reason that holds it here: trash, front, posts_page
	 * (stays()), under (a page under it stays, also one of these), comments,
	 * changed or saved (of_report()), or rest; of one of SITE a reason of its
	 * own (of_site()). The places and under stand before comments, unlike in
	 * stays(): the sentence on comments has a button that puts the page in the
	 * trash (AB_MCP_Put_Live_Post::TRASH), which these three do not allow. One
	 * that is no longer here, or in the trash here already, is left out: nothing
	 * stays of it. The plan and the step ask stays() again. Reads only.
	 *
	 * @param array<string,array>           $entries The entries of the report, by key (AB_MCP_Transfer::unpaired()).
	 * @param array<string,array<int,true>> $with    What else the click writes here, by kind and number (AB_MCP_Put_Live::along()).
	 * @param callable|null                 $writes  Gives versions() of that; null for none.
	 * @return array<string,string> By the same key.
	 */
	public static function each( array $entries, array $with = array(), $writes = null ) {
		$things = array_filter( $entries, static fn( array $entry ): bool => self::structure( $entry['kind'], $entry['subtype'] ?? null ) );
		$out    = self::once_out( self::into_trash( array_diff_key( $entries, $things ) ), $entries, $writes );
		$laid   = array();
		foreach ( array_keys( $out, '', true ) as $key ) {
			$laid[ (int) $entries[ $key ]['live']['ref'] ] = true;
		}
		$with['post'] = $laid + ( $with['post'] ?? array() );
		$menus        = in_array( 'menu', array_column( $things, 'kind' ), true );
		return $out + self::out_of( $things, $with, array( 'writes' => $menus && null !== $writes ? $writes() : array(), 'goes' => $laid ) );
	}

	/**
	 * Whether an object is still on this site, outside its trash; one that does
	 * not read is.
	 *
	 * @param string $kind    Pair kind: post, menu_item, menu or term.
	 * @param int    $live_id The object here.
	 * @return bool
	 */
	public static function here( $kind, $live_id ) {
		$there = AB_MCP_Sync_Rows::there( in_array( $kind, array( 'term', 'menu' ), true ) ? 'term' : 'post', array( (int) $live_id ) );
		return null === $there || ( array() !== $there && 'trash' !== ( reset( $there )['post_status'] ?? '' ) );
	}

	/**
	 * What a click does with each menu, menu item and term removed on the copy
	 * (each()): '' where it takes it out of this site, else edited, this site
	 * changed it since the copy was made; back, «Undo» brought it back here;
	 * menu_items, of a menu this site changed or added an item since; removed (a
	 * menu, a menu item) or other (a term), the report does not say remove,
	 * as the copy has no note of it; or what holds it here (HOLDS), asked as the
	 * plan does, with what goes along and what the click writes. The items of a
	 * menu that goes are none of the entries, and go with it.
	 *
	 * @param array<string,array>           $entries The entries, by key.
	 * @param array<string,array<int,true>> $with    What the click writes or takes out beside them, by kind and number.
	 * @param array                         $after   As menu_shown() takes it.
	 * @return array<string,string> By the same key; none for one that is no longer here.
	 */
	private static function out_of( array $entries, array $with, array $after ) {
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
				$out[ $key ] = ! empty( $entry['mixed'] ) ? 'menu_items' : ( 'term' === $entry['kind'] ? 'other' : 'removed' );
			} else {
				$goes[ $key ]                  = $id;
				$with[ $entry['kind'] ][ $id ] = true;
				$with['menu_item']             = ( $with['menu_item'] ?? array() ) + ( self::with_menu( $entry )['menu_item'] ?? array() );
			}
		}
		do {
			$was = count( $goes );
			foreach ( $goes as $key => $id ) {
				$kind = $entries[ $key ]['kind'];
				$own  = self::with_menu( $entries[ $key ] );
				$held = self::holds( $kind, $entries[ $key ]['subtype'] ?? null, $id, array() === $own ? $with : $own, self::there( $entries[ $key ] ), $after );
				if ( null !== $held ) {
					$out[ $key ] = self::HOLDS[ $held['key'] ] ?? 'other';
					if ( isset( $held['by'] ) ) {
						self::$shown[ "menu $id" ] = $held['by'];
					}
					unset( $goes[ $key ], $with[ $kind ][ $id ] );
					$with['menu_item'] = array_diff_key( $with['menu_item'] ?? array(), $own['menu_item'] ?? array() );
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
	 * Of into_trash() those of SITE that nothing of the theme takes the place of:
	 * each goes only where nothing of this site shows it once the click is
	 * through (once_gone()).
	 *
	 * @param array<string,string> $out     into_trash().
	 * @param array<string,array>  $entries The entries, by key.
	 * @param callable|null        $writes  As each() takes it.
	 * @return array<string,string> $out with their reasons.
	 */
	private static function once_out( array $out, array $entries, $writes ) {
		$of   = array();
		$goes = array();
		foreach ( array_keys( $out, '', true ) as $key ) {
			$entry = $entries[ $key ];
			$id    = (int) $entry['live']['ref'];
			if ( ! self::site( $entry['kind'], $entry['subtype'] ?? null ) || self::reset( $id ) ) {
				$goes[ $id ] = true;
				continue;
			}
			$of[ $key ] = array( 'live' => $id, 'there' => self::there( $entry ) );
		}
		$held = array() === $of ? array() : self::once_gone( $of, $goes, null === $writes ? array() : $writes() )['stays'];
		return array_replace( $out, array_map( static fn( array $one ): string => self::of_site( $one['key'] ), $held ) );
	}

	/**
	 * The number an object deleted on the copy had there, of an entry of the
	 * report: that of its pair; before the first fetching it is the one here.
	 *
	 * @param array $entry The entry.
	 * @return string
	 */
	public static function there( array $entry ) {
		return (string) ( $entry['staging']['ref'] ?? $entry['pair']['staging_ref'] ?? $entry['live']['ref'] ?? '' );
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
		$said = array();
		foreach ( $entries as $key => $entry ) {
			$id  = (int) ( $entry['live']['ref'] ?? 0 );
			$row = AB_MCP_Sync_Rows::post( $id );
			if ( false === $row || ( is_array( $row ) && 'trash' === $row['post_status'] ) ) {
				continue;
			}
			$held = self::stays( $id, false );
			if ( self::site( $entry['kind'], $entry['subtype'] ?? null ) ) {
				$out[ $key ] = self::of_site( null === $held ? self::of_report( $entry, $row ) : $held['key'] );
				continue;
			}
			if ( null !== $held && ! ( $placed && isset( self::PLACES[ $held['key'] ] ) ) ) {
				$out[ $key ] = in_array( $held['key'], self::SAID, true ) ? $held['key'] : 'rest';
				if ( 'comments' === $held['key'] && ! $placed ) {
					$out[ $key ]  = self::places()[ $id ] ?? 'comments';
					$said[ $key ] = $id;
				}
				continue;
			}
			$free[ $key ] = $id;
			$out[ $key ]  = self::of_report( $entry, $row );
		}
		$below = AB_MCP_Sync_Rows::children( array_values( $free + $said ) );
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
		foreach ( $said as $key => $id ) {
			$out[ $key ] = 'comments' !== $out[ $key ] || array() === array_diff( $below[ $id ] ?? array(), $goes ) ? $out[ $key ] : 'under';
		}
		return $out;
	}

	/**
	 * The reason of one of SITE for the page (each()), whose sentences lead to the
	 * site editor of this site: site_changed, site_saved, site_fallback, site for any other. Where
	 * no block theme runs here, wp-admin has no such page: site_removed. What
	 * shows it is named in both (site_used).
	 *
	 * @param string $why '', trash, a reason of of_report() or another key of stays().
	 * @return string '' where it goes; trash as it is.
	 */
	private static function of_site( $why ) {
		if ( in_array( $why, array( '', 'trash' ), true ) ) {
			return $why;
		}
		return 'used' === $why ? 'site_used' : ( ! wp_is_block_theme() ? 'site_removed' : ( in_array( $why, array( 'changed', 'saved', 'fallback' ), true ) ? 'site_' . $why : 'site' ) );
	}

	/**
	 * The reason of one of SITE that nothing holds here and that is still there
	 * (of_site()): a click tried it and could not, or what showed it went.
	 *
	 * @return string
	 */
	public static function site_left() {
		return self::of_site( 'site' );
	}

	/**
	 * What the page and the tools say of a navigation that stays, because a
	 * navigation block here without a menu of its own shows it (used()).
	 *
	 * @return string
	 */
	public static function stays_fallback() {
		return __( 'Stays on the live site, because a Navigation block there has no menu of its own and would show a different one. On the copy, under Appearance → Editor, click that block (often in the header), choose its menu and save, then click Put this state live again.', 'alphabridge-mcp' );
	}

	/**
	 * What the page and the tools say of one of SITE that stays for no reason of
	 * its own (stays(), of_site()).
	 *
	 * @return string
	 */
	public static function stays_site() {
		return __( 'Stays on the live site. If you no longer need it, open Appearance → Editor on the live site and reset or delete it there.', 'alphabridge-mcp' );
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
	 * What a step that was taking an object out of this site did of it before
	 * the server ended its request (AB_MCP_Sync_Engine::as_left()), as the
	 * journal of a change its way back takes back; null where that is not
	 * proven, and the object stays as it is.
	 *
	 * Nothing where its writer took nothing out, or it reads as its backup. A page or post (left_page()): in
	 * the trash, or still outside it at the address WordPress gives it there.
	 * A menu item: only where every row of its own is as in the backup and only
	 * that it is in its menu is gone, which WordPress deletes first. Of a menu
	 * null as soon as its writer kept something: that lays in again whatever is
	 * missing of it (AB_MCP_Sync_Engine::revert_out()).
	 *
	 * @param int    $run_id  The run of the step.
	 * @param array  $journal Its journal.
	 * @param string $w       The writer of its kind.
	 * @param array  $now     The object now (current() of the writer).
	 * @return array|null
	 */
	public static function left( $run_id, array $journal, $w, array $now ) {
		$object = $journal['object'];
		$was    = is_array( $journal['backup'] ?? null ) ? AB_MCP_Sync_Backup::get( (int) $run_id, $journal['backup'] ) : null;
		if ( ! is_array( $was ) ) {
			return null;
		}
		if ( ! empty( $object['trash'] ) ) {
			return self::left_page( $journal, $now, $was );
		}
		// The writer notes what it keeps before it removes anything: without a note it took nothing out.
		$item  = 'menu_item' === $object['kind'];
		$whole = empty( $journal['out'] ) || ( $item && self::laid( $now ) === self::laid( $was ) );
		$hung  = $item && array() !== $was['terms'] && self::laid( $now ) === self::laid( array( 'terms' => array() ) + $was );
		if ( ! $whole && ! $hung ) {
			return null;
		}
		$journal['object']['op'] = 'update';
		$journal['parts']        = $whole ? array() : array( self::own_part( 'terms:nav_menu', $w::WAY_TERMS, $w, $was, $now ) );
		return $journal;
	}

	/**
	 * left() of a page or post. It went by this step only where the notes
	 * WordPress keeps of it say so (NOTES): each status and address the one of
	 * the backup, and one time, not before the step began and at most GRACE
	 * after it, for that is the last the run wrote before the call: a later one
	 * is that of a person. All else of it is as in the backup.
	 *
	 * @param array $journal The journal.
	 * @param array $now     The page now.
	 * @param array $was     Its backup.
	 * @return array|null
	 */
	private static function left_page( array $journal, array $now, array $was ) {
		$object                    = $journal['object'];
		$journal['object']['left'] = true;
		if ( self::laid( $now ) === self::laid( $was ) ) {
			return $journal;
		}
		$rows  = AB_MCP_Sync_Rows::meta( 'post', (int) $object['live_ref'] );
		$row   = AB_MCP_Sync_Rows::post( (int) $object['live_ref'] );
		$notes = array_fill_keys( self::NOTES, array() );
		foreach ( is_array( $rows ) ? $rows : array() as $note ) {
			if ( isset( $notes[ $note['key'] ] ) ) {
				$notes[ $note['key'] ][] = $note['value'];
			}
		}
		$since = (int) ( $object['since'] ?? 0 );
		$at    = (int) ( $notes['_wp_trash_meta_time'][0] ?? 0 );
		$name  = _truncate_post_slug( $was['row']['post_name'], 191 ) . '__trashed';
		$in    = 'trash' === $now['row']['post_status'];
		$is    = array( 'post_name' => $was['row']['post_name'] ) + ( $in ? array( 'post_status' => $was['row']['post_status'] ) : array() );
		if (
			! is_array( $row ) || $since < 1 || $at < $since || $at > $since + self::GRACE || 1 !== count( $notes['_wp_trash_meta_time'] )
			|| array( $was['row']['post_status'] ) !== $notes['_wp_trash_meta_status']
			|| array( $was['row']['post_name'] ) !== array_values( array_unique( $notes['_wp_desired_post_slug'] ) )
			|| 1 !== preg_match( '/\A' . preg_quote( $name, '/' ) . ( $in ? '(-[0-9]+)?' : '' ) . '\z/', $now['row']['post_name'] )
			|| self::laid( array( 'row' => $is + $now['row'] ) + $now ) !== self::laid( $was )
		) {
			return null;
		}
		$journal['parts'] = array( self::own_part( 'row', AB_MCP_Sync_Post_Writer::WAY_ROW, AB_MCP_Sync_Post_Writer::class, $was, $now ) );
		if ( $in ) {
			$journal['object']['laid'] = self::laid( $now );
		} else {
			// WordPress had not saved it yet: its last save is that of before.
			$journal['object']['times'] = array_intersect_key( $row, array_flip( array( 'post_modified', 'post_modified_gmt' ) ) );
		}
		return $journal;
	}

	/**
	 * What a step that was making something new left on this site without its
	 * object as the server ended its request, taken out again, once the click of
	 * a person closed its run (click in its result): the row of a category, tag
	 * or menu that is in no taxonomy yet (bare_term()), or the files of an image
	 * that has no entry (AB_MCP_Sync_Attachment_Writer::scraps()). Only what is
	 * proven to be of that step goes, everything else stays as it is.
	 *
	 * @param array $step The step.
	 * @return bool|null True where all of it is out, false where some stays or it does not read, null where there is none.
	 */
	public static function scraps( array $step ) {
		$object = (array) ( $step['parts']['object'] ?? array() );
		$kind   = (string) ( $object['kind'] ?? '' );
		if ( ! self::made_half( $step ) ) {
			return null;
		}
		if ( in_array( $kind, array( 'term', 'menu' ), true ) ) {
			return self::bare_term( (array) ( $object['after'] ?? array() ) );
		}
		// Where an image came since that may be that of the step, its files may be those of that one.
		return 'attachment' === $kind && empty( $step['result']['unsure'] ) ? AB_MCP_Sync_Attachment_Writer::scraps( $step['parts'] ) : null;
	}

	/**
	 * Whether a step was making something new as the server ended its request,
	 * without its object noted, and the click of a person closed its run.
	 *
	 * @param array $step The step.
	 * @return bool
	 */
	private static function made_half( array $step ) {
		$object = (array) ( $step['parts']['object'] ?? array() );
		return 'write' === $step['op'] && 'unclear' === $step['state'] && ! empty( $step['result']['click'] ) && 'create' === ( $object['op'] ?? null ) && ! isset( $object['live_ref'] );
	}

	/**
	 * What scraps() left of such a step, as nothing proved it of the click, for
	 * the page «Takeover» (not_back()): each file no entry of the library names,
	 * by its path, or the row in no taxonomy, that of the step first, by its
	 * name. Visitors see none of them; anything they may see is not among them,
	 * nor what does not read. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,array{at:string,kind:string,live:string,ref:string,identity:array}> By kind and path or number.
	 */
	public static function left_over( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$out   = array();
		foreach ( array_filter( is_array( $steps ) ? $steps : array(), array( self::class, 'made_half' ) ) as $step ) {
			$object = $step['parts']['object'];
			$after  = (array) ( $object['after'] ?? array() );
			$one    = array(
				'at'       => 'left',
				'kind'     => (string) $object['kind'],
				'live'     => '',
				'ref'      => '',
				'identity' => array(),
			);
			foreach ( 'attachment' === $object['kind'] ? array_diff( AB_MCP_Sync_Attachment_Writer::unnamed( $step['parts'] ), array( 'other', 'unsafe' ) ) : array() as $path => $state ) {
				$out[ 'upload:' . $path ] = array(
					'kind' => 'upload',
					'ref'  => (string) $path,
				) + $one;
			}
			$rows = in_array( $object['kind'], array( 'term', 'menu' ), true ) ? (array) self::bare_rows( $after ) : array();
			$own  = array_filter( $rows, static fn( array $row ): bool => (string) $after['name'] === $row['name'] && (string) $after['slug'] === $row['slug'] );
			foreach ( array_slice( array_merge( $own, $rows ), 0, 1 ) as $row ) {
				$out[ 'row:' . $row['term_id'] ] = array(
					'identity' => array(
						'taxonomy' => (string) ( $object['identity']['taxonomy'] ?? '' ),
						'slug'     => (string) $row['name'],
					),
				) + $one;
			}
		}
		return $out;
	}

	/**
	 * scraps() of a category, tag or menu: WordPress makes the row with its name
	 * and address first and puts it into its taxonomy after that; until then no
	 * list shows it, and no way back finds it. It goes where it is the only one
	 * in no taxonomy made since the step began, has the very name and address
	 * the step was to write, and no meta.
	 *
	 * @param array $after The numbers before the step, with that name and address (newest() of the engine).
	 * @return bool|null As scraps().
	 */
	private static function bare_term( array $after ) {
		global $wpdb;
		$rows = self::bare_rows( $after );
		if ( null === $rows ) {
			return false;
		}
		if ( array() === $rows ) {
			return null;
		}
		$id = (int) $rows[0]['term_id'];
		if ( 1 !== count( $rows ) || (string) $after['name'] !== $rows[0]['name'] || (string) $after['slug'] !== $rows[0]['slug'] || array() !== AB_MCP_Sync_Rows::meta( 'term', $id ) ) {
			return false;
		}
		return 1 === $wpdb->query( $wpdb->prepare( 'DELETE ' . self::bare_sql() . ' AND term_id = %d', (int) $after['terms'], $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- as bare_rows(); wp_delete_term() takes only a term of a taxonomy.
	}

	/**
	 * The first two rows in no taxonomy made since a step began.
	 *
	 * @param array $after As bare_term().
	 * @return array[]|null term_id, name and slug of each; none where the step has no such row to look for, null where they do not read.
	 */
	private static function bare_rows( array $after ) {
		global $wpdb;
		if ( ! isset( $after['terms'], $after['name'], $after['slug'] ) ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT term_id, name, slug ' . self::bare_sql() . ' ORDER BY term_id LIMIT 2', (int) $after['terms'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- tables from $wpdb; a row no function of WordPress reads.
		return '' !== (string) $wpdb->last_error || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * The rows in no taxonomy past a number (%d), from FROM on.
	 *
	 * @return string
	 */
	private static function bare_sql() {
		global $wpdb;
		return "FROM {$wpdb->terms} WHERE term_id > %d AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_taxonomy} WHERE {$wpdb->term_taxonomy}.term_id = {$wpdb->terms}.term_id )";
	}

	/**
	 * What a run a click closed after the server ended its request was taking
	 * out of this site, and no way back of it since brought back, with where it
	 * is now, for the page «Takeover»: a page or post in the trash (trash), or
	 * public at the address WordPress gives it there (moved); a menu item in no
	 * menu (loose), with what it showed, as WordPress takes its fields away
	 * before the item itself (shown()). Nothing for one that is elsewhere by now, or
	 * that no way back met. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,array{at:string,kind:string,live:int,is?:array,menu?:int}> By kind and number here.
	 */
	public static function not_back( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$ways  = AB_MCP_Sync_Run::reverts_of( (int) $run_id );
		$met   = array();
		foreach ( is_array( $ways ) ? $ways : array() as $way ) {
			$back = AB_MCP_Sync_Run::steps( (int) $way['run_id'] );
			foreach ( is_array( $back ) ? $back : array() as $step ) {
				if ( 'revert' === $step['op'] && 'planned' !== $step['state'] && (int) ( $step['parts']['forward_run'] ?? $run_id ) === (int) $run_id ) {
					$met[ (int) ( $step['parts']['forward_seq'] ?? 0 ) ] = $step['state'];
				}
			}
		}
		$out = array();
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$object = (array) ( $step['parts']['object'] ?? array() );
			$item   = 'remove' === ( $object['op'] ?? null ) && 'menu_item' === $object['kind'];
			if ( 'write' !== $step['op'] || 'unclear' !== $step['state'] || empty( $step['result']['click'] ) || ( ! $item && empty( $object['trash'] ) ) || 'done' === ( $met[ (int) $step['seq'] ] ?? 'done' ) ) {
				continue;
			}
			$id  = (int) $object['live_ref'];
			$row = AB_MCP_Sync_Rows::post( $id );
			$at  = '';
			if ( is_array( $row ) && $item ) {
				$terms = AB_MCP_Sync_Rows::object_terms( $id );
				$at    = 'nav_menu_item' === $row['post_type'] && is_array( $terms ) && ! in_array( 'nav_menu', array_column( $terms, 'taxonomy' ), true ) ? 'loose' : '';
			} elseif ( is_array( $row ) ) {
				$at = 'trash' === $row['post_status'] ? 'trash' : ( 'publish' === $row['post_status'] && 1 === preg_match( '/__trashed\z/', $row['post_name'] ) ? 'moved' : '' );
			}
			if ( '' !== $at ) {
				$out[ $object['kind'] . ':' . $id ] = array(
					'at'   => $at,
					'kind' => (string) $object['kind'],
					'live' => $id,
				) + ( 'loose' === $at ? self::shown( (int) $run_id, $step['parts'] ) : array() );
			}
		}
		return $out;
	}

	/**
	 * What a menu item a step was taking out showed (is: type, object and
	 * object_id, as WordPress names the fields of an item; as one without a
	 * target where that is gone), and the menu it was in (menu), both out of
	 * the backup of the step and of nothing else (not_back()).
	 *
	 * @param int   $run_id  The run.
	 * @param array $journal The journal of the step.
	 * @return array{is?:array<string,string>,menu?:int} Empty where the backup does not read.
	 */
	private static function shown( $run_id, array $journal ) {
		$was = is_array( $journal['backup'] ?? null ) ? AB_MCP_Sync_Backup::get( (int) $run_id, $journal['backup'] ) : null;
		if ( ! is_array( $was ) ) {
			return array();
		}
		$meta  = array_column( (array) ( $was['meta'] ?? array() ), 'value', 'key' );
		$menus = array_filter( (array) ( $was['terms'] ?? array() ), static fn( array $term ): bool => 'nav_menu' === $term['taxonomy'] );
		$is    = array(
			'type'      => (string) ( $meta['_menu_item_type'] ?? '' ),
			'object'    => (string) ( $meta['_menu_item_object'] ?? '' ),
			'object_id' => (string) ( $meta['_menu_item_object_id'] ?? '' ),
		);
		$there = 'taxonomy' === $is['type'] ? get_term( (int) $is['object_id'], $is['object'] ) : ( 'post_type' === $is['type'] ? get_post( (int) $is['object_id'] ) : true );
		return array(
			'is'   => '' === $is['type'] || ! $there || is_wp_error( $there ) ? array( 'type' => 'custom' ) : $is,
			'menu' => 1 === count( $menus ) ? (int) reset( $menus )['term_id'] : 0,
		);
	}

	/**
	 * A part of a journal the step changed and owns as it is now (left()).
	 *
	 * @param string $name Its name.
	 * @param string $way  Its way.
	 * @param string $w    The writer of the kind.
	 * @param array  $was  The backup.
	 * @param array  $now  The object now.
	 * @return array
	 */
	private static function own_part( $name, $way, $w, array $was, array $now ) {
		$hash = (string) $w::part_hash( $now, $name );
		return array(
			'part'   => $name,
			'way'    => $way,
			'before' => (string) $w::part_hash( $was, $name ),
			'target' => $hash,
			'state'  => 'read',
			'pre'    => (string) $w::part_hash( $was, $name ),
			'own'    => true,
		) + array_fill_keys( array( 'after', 'post', 'own_after', 'own_target' ), $hash );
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
	 * Whether the last run of a pair took its object out of this site, a menu
	 * item also with its menu, or laid it into the trash.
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
			$out = ! empty( $of['trash'] ) || 'remove' === ( $of['op'] ?? null );
			if ( $out && ( ( (string) ( $of['kind'] ?? 'post' ) === (string) $kind && (string) $ref === (string) ( $of['live_ref'] ?? '' ) ) || ( 'menu_item' === $kind && isset( self::with_menu( $of )['menu_item'][ (int) $ref ] ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why an object does not come back yet, or null: its backup names a menu
	 * item or a term that a run took out of this site and that is not back.
	 * Laid in without it, a page would lose its category for good and an item
	 * its place, one that comes with its menu as well. The step stays open and
	 * goes once that one is back.
	 *
	 * @param string        $kind   Pair kind.
	 * @param array         $backup The backup of the step (current() of its writer); of a menu with items, each current() of its own.
	 * @param string[]|null $parts  The parts the step wrote: of a post, only the terms among them count; null for every one.
	 * @param array         $object The object in the journal of the step, whose pair names the source where no key is confirmed.
	 * @return string|null
	 */
	public static function waits( $kind, array $backup, $parts = null, array $object = array() ) {
		$active = AB_MCP_Sync_Anchor::active();
		$own    = is_array( $active ) || empty( $object['pair_id'] ) ? null : AB_MCP_Sync_Pairs::get( (int) $object['pair_id'] );
		$source = (string) ( $active['source_id'] ?? ( is_array( $own ) ? $own['source_id'] : '' ) );
		$needs  = array();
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
		foreach ( 'menu' === $kind ? (array) ( $backup['items'] ?? array() ) : array() as $item ) {
			// The item above it comes with it.
			$is      = array_column( (array) ( $item['meta'] ?? array() ), 'value', 'key' );
			$needs[] = array( 'term', 'taxonomy' === ( $is['_menu_item_type'] ?? '' ) ? (int) ( $is['_menu_item_object_id'] ?? 0 ) : 0 );
		}
		foreach ( $needs as list( $of, $id ) ) {
			$there = $id > 0 ? AB_MCP_Sync_Rows::there( 'term' === $of ? 'term' : 'post', array( $id ) ) : null;
			$pair  = array() === $there ? AB_MCP_Sync_Pairs::find_live( $source, $of, (string) $id ) : null;
			if ( is_array( $pair ) && self::by_run( $pair, $of, $id ) ) {
				return self::needs( $of, $id );
			}
		}
		return null;
	}

	/**
	 * Why a menu item a run made stays for now, or null: an item the same run
	 * took out of its menu is not back. The way back lays those in first; where
	 * one does not come, the new ones stay, as the old ones stay on the way
	 * there (AB_MCP_Sync_Push::structure_first()), so that the menu is never
	 * left without items. One this way back laid in counts as back, whatever a
	 * person did with it since. So stays a new menu as long as a later step of
	 * the run that gave it a position waits for the same (before_place()).
	 *
	 * @param int   $run_id  The run of the way back.
	 * @param array $took    AB_MCP_Sync_Run::wrote() of the step that made it.
	 * @param int   $live_id The object here.
	 * @return string|null
	 */
	public static function before_new( $run_id, array $took, $live_id ) {
		$kind = $took['record']['parts']['object']['kind'] ?? null;
		if ( 'menu' === $kind ) {
			return self::before_menu( $run_id, $took, $live_id );
		}
		if ( 'menu_item' !== $kind ) {
			return null;
		}
		$terms = AB_MCP_Sync_Rows::object_terms( (int) $live_id );
		if ( null === $terms ) {
			return self::row_unread( (int) $live_id );
		}
		return self::items_out( $run_id, $took, $live_id, array_column( array_filter( $terms, static fn( array $term ): bool => 'nav_menu' === $term['taxonomy'] ), 'term_id' ) );
	}

	/**
	 * before_new() of a menu.
	 *
	 * @param int   $run_id  The run of the way back.
	 * @param array $took    AB_MCP_Sync_Run::wrote() of the step that made it.
	 * @param int   $live_id The menu here.
	 * @return string|null
	 */
	private static function before_menu( $run_id, array $took, $live_id ) {
		$wrote = AB_MCP_Sync_Run::steps( (int) $took['run'] );
		if ( ! is_array( $wrote ) ) {
			return self::row_unread( (int) $live_id );
		}
		$menus = array();
		foreach ( $wrote as $step ) {
			$of  = 'write' === $step['op'] && in_array( $step['state'], array( 'done', 'unclear' ), true ) ? (array) ( $step['parts']['object'] ?? array() ) : array();
			$ref = $step['result']['live_ref'] ?? $of['live_ref'] ?? null;
			if ( 'menu' !== ( $of['kind'] ?? null ) || 'create' === $of['op'] || null === $ref || ! isset( $step['parts']['backup'] ) ) {
				continue;
			}
			$backup = AB_MCP_Sync_Backup::get( (int) $took['run'], $step['parts']['backup'] );
			$moved  = is_array( $backup ) ? self::moved( $step['parts'], $ref, $backup ) : null;
			if ( null === $moved ) {
				return self::row_unread( (int) $live_id );
			}
			foreach ( $moved as $place ) {
				if ( (int) $live_id === $place['to'] ) {
					$menus[] = $place['back'];
				}
			}
		}
		return self::items_out( $run_id, $took, $live_id, $menus );
	}

	/**
	 * Why a step that moved a position of a menu does not go back for now, or
	 * null: a menu that would get the position again does not have back yet
	 * what the same run took out of it. The menu that has the position keeps
	 * it until then, so that no visitor finds an empty one there.
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of the step that moved it.
	 * @param int|string $live_id The object here.
	 * @param array      $backup  The backup of that step.
	 * @return string|null
	 */
	public static function before_place( $run_id, array $took, $live_id, array $backup ) {
		$moved = self::moved( $took['record']['parts'], $live_id, $backup );
		return null === $moved ? self::row_unread( (int) $live_id ) : self::items_out( $run_id, $took, $live_id, array_column( $moved, 'back' ) );
	}

	/**
	 * The positions of menus a step moved, as the writer of menus says it: by
	 * part, each with the menu that has it now (to) and the one that gets it
	 * back (back); none of any other kind, nor of a writer without the method.
	 *
	 * @param array      $journal The journal of the step.
	 * @param int|string $live_id The object here.
	 * @param array      $backup  The backup of the step.
	 * @return array<string,array{to:int,back:int}>|null Null where they do not read.
	 */
	private static function moved( array $journal, $live_id, array $backup ) {
		if ( 'menu' !== ( $journal['object']['kind'] ?? null ) ) {
			return array();
		}
		$w = AB_MCP_Sync_Engine::writer_of( $journal );
		return null !== $w && is_callable( array( $w, 'moved' ) ) ? $w::moved( (int) $live_id, $journal, $backup ) : array();
	}

	/**
	 * What before_new() and before_place() say of the first of these menus (0 for
	 * none) a run took out, or item it took out of one, that is not back; null
	 * where each is. A menu this way back began to lay in and did not end is not
	 * back, whatever is there of it.
	 *
	 * @param int        $run_id  The run of the way back.
	 * @param array      $took    AB_MCP_Sync_Run::wrote() of the step that asks.
	 * @param int|string $live_id Its object here.
	 * @param int[]      $menus   The menus here.
	 * @return string|null
	 */
	private static function items_out( $run_id, array $took, $live_id, array $menus ) {
		$menus = array_filter( array_map( 'intval', $menus ) );
		if ( array() === $menus ) {
			return null;
		}
		$wrote = AB_MCP_Sync_Run::steps( (int) $took['run'] );
		$back  = (int) $run_id === (int) $took['run'] ? $wrote : AB_MCP_Sync_Run::steps( (int) $run_id );
		if ( ! is_array( $wrote ) || ! is_array( $back ) ) {
			return self::row_unread( (int) $live_id );
		}
		$laid = array();
		$open = array();
		foreach ( $back as $step ) {
			if ( 'revert' === $step['op'] && 'done' === $step['state'] ) {
				$laid[ (int) ( $step['parts']['forward_seq'] ?? 0 ) ] = true;
			} elseif ( 'revert' === $step['op'] && 'failed' === $step['state'] ) {
				$open[ (int) ( $step['parts']['forward_seq'] ?? 0 ) ] = true;
			}
		}
		$out = array();
		foreach ( $wrote as $step ) {
			$of = 'write' === $step['op'] && in_array( $step['state'], array( 'done', 'unclear' ), true ) ? (array) ( $step['parts']['object'] ?? array() ) : array();
			if ( 'remove' === ( $of['op'] ?? null ) && 'menu' === $of['kind'] && in_array( (int) $of['live_ref'], $menus, true ) && ! isset( $laid[ (int) $step['seq'] ] ) && ( isset( $open[ (int) $step['seq'] ] ) || ! is_array( AB_MCP_Sync_Rows::term( (int) $of['live_ref'], 'nav_menu' ) ) ) ) {
				return self::needs( 'menu', (int) $of['live_ref'] );
			}
			if ( 'remove' === ( $of['op'] ?? null ) && 'menu_item' === $of['kind'] && ! isset( $laid[ (int) $step['seq'] ] ) && array() !== array_intersect( array_map( 'intval', (array) ( $of['identity']['menus'] ?? array() ) ), $menus ) ) {
				$out[] = (int) $of['live_ref'];
			}
		}
		$there = array() === $out ? array() : AB_MCP_Sync_Rows::there( 'post', $out );
		// Another post under its number is not the item, and one in no menu of these, half taken out, shows nowhere.
		$hangs = static fn( int $id ): bool => array() !== array_intersect( array_map( 'intval', array_column( array_filter( (array) AB_MCP_Sync_Rows::object_terms( $id ), static fn( array $term ): bool => 'nav_menu' === $term['taxonomy'] ), 'term_id' ) ), $menus );
		$gone  = null === $there ? $out : array_values( array_diff( $out, array_keys( array_filter( $there, static fn( array $row ): bool => 'nav_menu_item' === $row['post_type'] && $hangs( (int) $row['id'] ) ) ) ) );
		return array() === $gone ? null : self::needs( 'menu_item', $gone[0] );
	}

	/**
	 * What the way back says of an object that waits for one a run took out.
	 *
	 * @param string $of Its kind.
	 * @param int    $id Its number here.
	 * @return string
	 */
	private static function needs( $of, $id ) {
		/* translators: 1: kind of the object, as the tools name it (term, menu_item, menu), 2: its number on this site. */
		return sprintf( __( 'It needs the %1$s %2$d, which a run took out of this site and which is not back yet, so it stays as it is. Once that one is back, plan the way back again.', 'alphabridge-mcp' ), $of, $id );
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
			$waits = self::waits( $kind, $backup, array_column( $journal['parts'], 'part' ), (array) ( $journal['object'] ?? array() ) );
			return 'post' === $kind ? self::above( $backup, $id, $journal['parts'] ) ?? $waits ?? self::home( $journal, $id, $backup ) ?? self::taken( $journal, $id, $backup ) : $waits;
		}
		// The writer of its type: what it asks of a template is another matter than of a page.
		$w    = AB_MCP_Sync_Engine::writer_of( $journal ) ?? AB_MCP_Sync_Post_Writer::class;
		$type = (string) ( $journal['object']['identity']['post_type'] ?? '' );
		if ( ! self::site( 'post', $type ) ) {
			AB_MCP_Sync_Post_Writer::lets_back( $type );
		}
		$laid = $journal['object']['laid'] ?? null;
		$now  = $w::current( $id );
		if ( is_wp_error( $now ) ) {
			return $now->get_error_message();
		}
		if ( ! is_string( $laid ) || ! is_array( $now ) || 'trash' !== $now['row']['post_status'] ) {
			// Outside the trash still at the address of it (left()): only where the one of before is free.
			return empty( $journal['object']['left'] ) ? null : self::taken( $journal, $id, $backup );
		}
		if ( ! hash_equals( $laid, self::laid( $now ) ) ) {
			$waits = self::waits( 'post', $backup, null, $journal['object'] );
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
						'value_before' => $w::before_value( 'row', $backup, $now, $id ),
						'value_rules'  => $w::VALUE_RULES,
					),
				),
				'stays'    => 'changed',
			);
		}
		$above = self::above( $backup, $id, $journal['parts'] );
		if ( null !== $above ) {
			return $above;
		}
		$may = $w::restore_right( 'row', $id, $backup, $now );
		if ( true !== $may ) {
			return (string) $may;
		}
		$at   = AB_MCP_Sync_Run::now();
		$held = null === $at ? AB_MCP_Sync_Run::clock_unknown() : $w::row_held( $id, $backup['row'], $now, $at );
		if ( null === $held ) {
			$held = $w::slug_refusal(
				array(
					'postarr' => $backup['row'],
					'status'  => $backup['row']['post_status'],
					'type'    => $backup['row']['post_type'],
				),
				$id,
				$now['row']['post_name']
			);
		}
		$field = null === $held ? $w::row_changes( $backup['row'], $backup['row']['post_type'] ) : null;
		if ( null !== $field ) {
			/* translators: %s: a column of the table posts. */
			$held = $w::locked( 'post:sanitizer', sprintf( __( 'Field %s.', 'alphabridge-mcp' ), $field ) );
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
		if ( ( ! isset( $journal['object'][ AB_MCP_Sync_Post_Writer::ADDRESS ] ) && empty( $journal['object']['trash'] ) ) || ! self::goes( $journal, $live_id, $backup ) ) {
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
	 * What the sentence of a writer on something new that stays names as what
	 * uses it, in the names of the tools, whatever language it is in:
	 * «(post 12, menu_item 7, term 4, widget nav_menu-2, option x)». As places
	 * (AB_MCP_Sync_Media_Use::uses()); what is none a person can look up (a
	 * comment, an object that is not there) is left out.
	 *
	 * @param string $said The sentence.
	 * @return array<int,array{in:string,id:int|string,at:string}>
	 */
	public static function named_in( $said ) {
		$out = array();
		$one = '[a-z_]+ [^\s,()]+';
		foreach ( 1 === preg_match( "/\\(($one(?:, $one)*)\\)/", (string) $said, $m ) ? explode( ', ', $m[1] ) : array() as $name ) {
			list( $kind, $ref ) = explode( ' ', $name );
			$in                 = array(
				'post'      => 'post',
				'menu_item' => 'post',
				'term'      => 'term',
				'menu'      => 'term',
				'widget'    => 'option',
				'option'    => 'option',
			)[ $kind ] ?? '';
			if ( '' !== $in ) {
				$out[] = array(
					'in' => $in,
					'id' => 'widget' === $kind ? 'widget_' . preg_replace( '/-[0-9]+\z/', '', $ref ) : ( 'option' === $in ? $ref : (int) $ref ),
					'at' => 'widget' === $kind ? $ref : '',
				);
			}
		}
		return $out;
	}

	/**
	 * Why new images stay, for the person as well: the staging copy, which
	 * brings them again, did not say that it still has them. Only where that
	 * holds for every new image that stays, as it leads to deleting them all;
	 * else stays_alone(), by the name of each.
	 *
	 * @return string
	 */
	public static function stays_copy() {
		return __( 'The new images stay on the live site, because its staging copy no longer has them or could not be reached. They may be the only copies left. If you no longer need them, delete them under Media.', 'alphabridge-mcp' );
	}

	/**
	 * Why one new image stays that nothing here uses, as stays_copy() says it
	 * of all (AB_MCP_Sync_Attachment_Writer::take_out()).
	 *
	 * @return string
	 */
	public static function stays_alone() {
		return __( 'The staging copy no longer has it or could not be reached. It may be the only copy left. If you no longer need it, delete it under Media.', 'alphabridge-mcp' );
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
		// Into the trash again it goes wherever the page above it is.
		$parent = 'trash' === ( $backup['row']['post_status'] ?? null ) ? 0 : (int) ( $backup['row']['post_parent'] ?? 0 );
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
		return null !== self::waits( 'post', $backup, null, $journal['object'] );
	}

	/**
	 * What belongs to a post beside its rows once the way back took it out
	 * of the trash: sticky again where it was, and the notes of the trash
	 * gone: with them a later stay there would end too early, or give the
	 * post back an address it no longer has (that one WordPress deletes
	 * itself as the row goes back; the comparison sees none of them). Where the
	 * plugin of a type of its own is off, its fields read as other ones than they
	 * did then, though nothing of them changed: there its rows say it.
	 *
	 * @param array $object  The object of the journal of the step.
	 * @param int   $live_id The post here.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @param array $backup  The backup of the step.
	 * @return bool Whether it is as before the step.
	 */
	public static function returned( array $object, $live_id, array $source, array $backup ) {
		$id     = (int) $live_id;
		$sticky = ! empty( $object['sticky'] );
		if ( $sticky && true !== self::sticky( $id ) ) {
			stick_post( $id );
		}
		foreach ( self::NOTES as $key ) {
			delete_post_meta( $id, $key );
		}
		$hash = AB_MCP_Sync_Post_Writer::live_hash( $id, $source );
		$same = is_string( $hash ) && hash_equals( (string) $object['before'], $hash );
		$now  = $same ? null : AB_MCP_Sync_Post_Writer::current( $id );
		if ( is_array( $now ) && null === AB_MCP_Sync_Engine::writer( 'post', $now['row']['post_type'] ) ) {
			$same = AB_MCP_Sync_Post_Writer::hashes( $now, array(), array() ) === AB_MCP_Sync_Post_Writer::hashes( $backup, array(), array() );
		}
		return self::sticky( $id ) === $sticky && $same;
	}
}
