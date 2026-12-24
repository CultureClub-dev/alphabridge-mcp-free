<?php
/**
 * The numbers in the meta of a post or an attachment: the one place that
 * says which field of a plugin names one object by its id, which holds a
 * plain number, and what a number in any other field could name. The
 * canonical form (AB_MCP_Sync_Db_Kind), the plan (AB_MCP_Sync_Push) and the
 * writers of posts and attachments ask it, so all read a field alike.
 *
 * A FIELD THAT NAMES ONE OBJECT (IMAGES, TERMS) is a reference like the
 * featured image: its number is put into the ID space of the other site, and
 * its target goes before it. Only where the target is on its site and fits
 * the field (an image an attachment, a term one of the taxonomy the key
 * names); a number whose target is gone, or of another type, names nothing.
 *
 * ANY OTHER FIELD is not known. Whether its number is an id nobody can say,
 * so no number of it is ever put into another ID space: a value goes over as
 * it is only where no number in it is, on the copy, the id of an object that
 * is another one here (hits(), stays()). The numbers are looked for among
 * all objects of the inventory of the copy, also those without a pair, new,
 * locked or not chosen.
 *
 * The keys were read in Rank Math 1.0.285 and Yoast SEO 29.1.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-elementor.php';

/**
 * Class AB_MCP_Sync_Field_Refs
 */
final class AB_MCP_Sync_Field_Refs {

	/** Meta keys that hold the id of one image. */
	const IMAGES = array( 'rank_math_facebook_image_id', 'rank_math_twitter_image_id', '_yoast_wpseo_opengraph-image-id', '_yoast_wpseo_twitter-image-id' );

	/** Beginnings of meta keys that hold the id of one term, with its taxonomy after it. */
	const TERMS = array( 'rank_math_primary_', '_yoast_wpseo_primary_' );

	/**
	 * Meta keys whose numbers are never an id, each by its name: scores,
	 * reading time, switches (0, 1, 2), and what WordPress keeps of the files
	 * of an image, which has rules of its own.
	 */
	const PLAIN = array(
		'rank_math_seo_score',
		'rank_math_contentai_score',
		'rank_math_internal_links_processed',
		'_yoast_wpseo_linkdex',
		'_yoast_wpseo_content_score',
		'_yoast_wpseo_inclusive_language_score',
		'_yoast_wpseo_seo_title_score',
		'_yoast_wpseo_meta_description_score',
		'_yoast_wpseo_estimated-reading-time-minutes',
		'_yoast_wpseo_is_cornerstone',
		'_yoast_wpseo_meta-robots-noindex',
		'_yoast_wpseo_meta-robots-nofollow',
		'_yoast_wpseo_is_content_planner_banner_rendered',
		'_yoast_wpseo_is_content_planner_banner_dismissed',
		'_wp_attachment_metadata',
		'_wp_attachment_backup_sizes',
	);

	/** The kinds of the inventory a number may name, by ID space; no item of a menu, which no field names. */
	const KINDS = array(
		'post' => array( 'post', 'attachment' ),
		'term' => array( 'term', 'menu' ),
	);

	/* ------------------------------------------- fields that name an object */

	/**
	 * What a meta key names by its id, or null for any other key.
	 *
	 * @param string $key Meta key.
	 * @return array{space:string,type:string}|null space (post, term) and type (attachment, or the taxonomy).
	 */
	public static function target( $key ) {
		$key = (string) $key;
		if ( in_array( $key, self::IMAGES, true ) ) {
			return array(
				'space' => 'post',
				'type'  => 'attachment',
			);
		}
		foreach ( self::TERMS as $start ) {
			if ( 0 === strpos( $key, $start ) && strlen( $key ) > strlen( $start ) ) {
				return array(
					'space' => 'term',
					'type'  => substr( $key, strlen( $start ) ),
				);
			}
		}
		return null;
	}

	/**
	 * The id such a field holds: 0 for none (empty, 0, or -1 as Yoast SEO
	 * takes it), null in any other spelling than one plain number.
	 *
	 * @param string $raw As stored.
	 * @return int|null
	 */
	public static function id( $raw ) {
		return 1 === preg_match( '/^-[0-9]+\z/', (string) $raw ) ? 0 : AB_MCP_Sync_Canon::id_spelling( $raw );
	}

	/**
	 * Whether an id is, on this site, an object that fits the field.
	 *
	 * @param array $target target(), or AB_MCP_Sync_Acf::target(), which names the types a post outside the trash may be of (types).
	 * @param int   $id     Id.
	 * @return bool|null Null where its row could not be read.
	 */
	public static function here( array $target, $id ) {
		if ( isset( $target['types'] ) ) {
			$rows = AB_MCP_Sync_Rows::there( 'post', array( (int) $id ) );
			return null === $rows ? null : isset( $rows[ $id ] ) && in_array( $rows[ $id ]['post_type'], $target['types'], true ) && ! in_array( $rows[ $id ]['post_status'], array( 'trash', 'auto-draft' ), true );
		}
		if ( 'post' === $target['space'] ) {
			$type = AB_MCP_Sync_Rows::post_type_of( (int) $id );
			return null === $type ? null : $target['type'] === $type;
		}
		$term = AB_MCP_Sync_Rows::term( (int) $id, $target['type'] );
		return null === $term ? null : is_array( $term );
	}

	/**
	 * The ID space of the reference a meta value is in the canonical form, or
	 * null where it is none: another key, no id, or an id that names nothing
	 * here. A value in another spelling is one, so that it locks
	 * (AB_MCP_Sync_Db_Kind::id_ref()).
	 *
	 * @param string $key Meta key.
	 * @param string $raw As stored.
	 * @param array  $acc Accumulator (unread).
	 * @param array|null $target What it names, where its reader knows it (AB_MCP_Sync_Acf::target()); else target() of the key.
	 * @return string|null post or term.
	 */
	public static function space( $key, $raw, array &$acc, $target = null ) {
		$target = $target ?? self::target( $key );
		$id     = null === $target ? 0 : self::id( $raw );
		if ( 0 === $id ) {
			return null;
		}
		$here = null === $id ? true : self::here( $target, $id );
		if ( null === $here ) {
			$acc['unread'][] = 'post' === $target['space'] ? 'posts' : 'terms';
		}
		return true === $here ? $target['space'] : null;
	}

	/**
	 * The numbers of a tree whose counterpart here is not what they name: of
	 * another type (an image is an image, a page a page), in the trash, or
	 * gone. One without a counterpart is none of them, the rewrite names it.
	 *
	 * @param array $targets AB_MCP_Sync_Elementor::named().
	 * @param array $map     space => id on the copy => id here.
	 * @return array{space:string,id:int}[]|null Null where a row could not be read.
	 */
	public static function misnamed( array $targets, array $map ) {
		$asked = array();
		foreach ( $targets as list( $id, $types ) ) {
			$id = (int) AB_MCP_Sync_Canon::id_spelling( $id );
			if ( isset( $map['post'][ $id ] ) ) {
				$asked[] = array( $id, (int) $map['post'][ $id ], $types );
			}
		}
		$rows = AB_MCP_Sync_Rows::there( 'post', array_values( array_unique( array_column( $asked, 1 ) ) ) );
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $asked as list( $id, $live, $types ) ) {
			if ( ! isset( $rows[ $live ] ) || ! in_array( $rows[ $live ]['post_type'], $types, true ) || in_array( $rows[ $live ]['post_status'], array( 'trash', 'auto-draft' ), true ) ) {
				$out[ $id ] = array(
					'space' => 'post',
					'id'    => $id,
				);
			}
		}
		return array_values( $out );
	}

	/* --------------------------------------------------- any other field */

	/**
	 * The objects of the copy by ID space and id, from the lines of its
	 * inventory: every one of them, whatever became of it.
	 *
	 * @param array[] $lines The lines of the inventory (AB_MCP_Sync_Proposal::compose()).
	 * @param bool    $whole Whether they are all (AB_MCP_Sync_Proposal::entire()).
	 * @return array lines, whole; at: space => id => the index of its line; held: space => SHA-256 of the ref => true, for lines a credential reduced.
	 */
	public static function objects( array $lines, $whole ) {
		$out = array(
			'lines' => $lines,
			'whole' => true === $whole,
			'at'    => array(),
			'held'  => array(),
		);
		foreach ( $lines as $i => $line ) {
			foreach ( self::KINDS as $space => $kinds ) {
				if ( ! in_array( $line['kind'] ?? null, $kinds, true ) ) {
					continue;
				}
				if ( isset( $line['ref'] ) ) {
					$out['at'][ $space ][ (int) $line['ref'] ] = $i;
				} elseif ( isset( $line['ref_sha256'] ) ) {
					$out['held'][ $space ][ (string) $line['ref_sha256'] ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * The numbers in the fields nobody knows that are ids on the copy, for
	 * the step that writes them (stays()): each with what it names there. The
	 * plan keeps them with its object, since the report is gone by then.
	 *
	 * @param array[] $meta    The meta rows of the package: key, value.
	 * @param array   $objects objects().
	 * @return array{whole:bool,at:array} at: space => id => type and name; name '' where it has none or it is not known.
	 */
	public static function hits( array $meta, array $objects ) {
		$at = array();
		foreach ( $meta as $pair ) {
			$key = AB_MCP_Sync_Post_Writer::bytes( $pair[0] );
			if ( ! self::unknown( $key ) ) {
				continue;
			}
			$raw = AB_MCP_Sync_Post_Writer::bytes( $pair[1] );
			foreach ( array_unique( array_merge( self::numbers( $raw, $key ), AB_MCP_Sync_Elementor::linked( $key, $raw ) ) ) as $n ) {
				foreach ( array_keys( self::KINDS ) as $space ) {
					$i = $objects['at'][ $space ][ $n ] ?? null;
					if ( null !== $i ) {
						$at[ $space ][ $n ] = self::named( $objects['lines'][ $i ] );
					} elseif ( isset( $objects['held'][ $space ][ hash( 'sha256', AB_MCP_Sync_Canon::encode( (string) $n ) ) ] ) ) {
						$at[ $space ][ $n ] = array(
							'type' => '',
							'name' => '',
						);
					}
				}
			}
		}
		return array(
			'whole' => $objects['whole'],
			'at'    => $at,
		);
	}

	/**
	 * Whether a value of a field nobody knows stays behind: a number in it
	 * is, on the copy, the id of an object that has another number here, or
	 * none yet, or none any more. By its active pair where it has one, also
	 * where the inventory does not hold the object, which must still be here
	 * (is_target()); else by a look at the object with that number here: the
	 * same kind and address (an image its file, a term its taxonomy and slug)
	 * is the same old object. Where the list of the plan is not whole, a
	 * number neither says is the same stays, and it is open what it names.
	 *
	 * @param string $raw  As stored on the copy, never unpacked before.
	 * @param array  $hits hits(), as the plan kept it; none for a plan without it.
	 * @param array  $map  space => id on the copy => id here (AB_MCP_Sync_Engine::context()).
	 * @param string $key  Its meta key.
	 * @return array{space:string,id:int}[]|null The numbers that could name another object, space '' where that is open; null where a row could not be read.
	 */
	public static function stays( $raw, array $hits, array $map, $key = '' ) {
		$out     = array();
		$numbers = self::numbers( $raw, $key );
		$here    = array();
		foreach ( array_keys( self::KINDS ) as $space ) {
			// The pair of an object this site deleted since stays active.
			$here[ $space ] = AB_MCP_Sync_Rows::there( $space, array_intersect_key( $map[ $space ] ?? array(), array_flip( $numbers ) ) );
			if ( null === $here[ $space ] ) {
				return null;
			}
		}
		foreach ( $numbers as $n ) {
			$same  = false;
			$other = array();
			foreach ( array_keys( self::KINDS ) as $space ) {
				$hit  = $hits['at'][ $space ][ $n ] ?? null;
				$live = $map[ $space ][ $n ] ?? null;
				$row  = null === $live ? null : ( $here[ $space ][ $live ] ?? null );
				// Nothing there, or an item of a menu, which no field names (KINDS).
				if ( null === $hit && ( null === $live || 'nav_menu_item' === ( $row['post_type'] ?? null ) ) ) {
					continue;
				}
				$is = null !== $live ? $live === $n && null !== $row && self::is_target( $row ) : self::same( $space, $n, $hit );
				if ( null === $is ) {
					return null;
				}
				if ( $is ) {
					$same = true;
				} else {
					$other[] = array(
						'space' => $space,
						'id'    => $n,
					);
				}
			}
			if ( array() === $other && ! $same && empty( $hits['whole'] ) ) {
				$other[] = array(
					'space' => '',
					'id'    => $n,
				);
			}
			$out = array_merge( $out, $other );
		}
		return $out;
	}

	/**
	 * Of the posts links name (AB_MCP_Sync_Elementor::linked()), those of a kind
	 * the click does not bring, a product, that are the very same here by the
	 * proof of stays(): so their numbers go as they are. One the plan does not
	 * know on the copy is proven by nothing.
	 *
	 * @param int[] $ids  Their numbers on the copy.
	 * @param array $hits hits(), as stays().
	 * @param array $map  As stays().
	 * @return int[]
	 */
	public static function proven( array $ids, array $hits, array $map ) {
		$post = array( 'post' => true );
		$only = array( 'at' => array_intersect_key( $hits['at'] ?? array(), $post ) ) + $hits;
		return array_values(
			array_filter(
				$ids,
				static fn( $id ): bool => ! in_array( $only['at']['post'][ $id ]['type'] ?? '', array_merge( array( '' ), AB_MCP_Sync_Elementor::LINKED ), true ) && array() === self::stays( (string) $id, $only, array_intersect_key( $map, $post ) )
			)
		);
	}

	/**
	 * Whether an object here is one a number may name: a term, or a post in a
	 * status its writer writes. In any other (the trash, an auto-draft, one
	 * nobody knows) it is none.
	 *
	 * @param array $row Its row (AB_MCP_Sync_Rows::there()).
	 * @return bool
	 */
	private static function is_target( array $row ) {
		if ( ! isset( $row['post_type'] ) ) {
			return true;
		}
		return in_array( $row['post_status'], AB_MCP_Sync_Attachment_Writer::TYPE === $row['post_type'] ? AB_MCP_Sync_Attachment_Writer::STATUSES : AB_MCP_Sync_Post_Writer::STATUSES, true );
	}

	/**
	 * Whether the numbers of a meta key are looked at: not one that names an
	 * object, holds plain numbers or never goes over.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function unknown( $key ) {
		return '_thumbnail_id' !== (string) $key && ! in_array( (string) $key, self::PLAIN, true ) && null === self::target( $key ) && ! AB_MCP_Sync_Exclusions::post_meta( $key );
	}

	/**
	 * The whole numbers in a stored value, each once: the value itself, a
	 * list, and what is packed in it (AB_MCP_Sync_Refs::note_possible()); of
	 * the tree of a page of Elementor those nobody knows there.
	 *
	 * @param string $raw As stored.
	 * @param string $key Its meta key.
	 * @return int[]
	 */
	private static function numbers( $raw, $key ) {
		$known = AB_MCP_Sync_Elementor::numbers( $key, $raw );
		if ( null !== $known ) {
			return $known;
		}
		$acc = AB_MCP_Sync_Canon::acc();
		AB_MCP_Sync_Refs::note_possible( $acc, (string) $raw, '' );
		return array_values( array_unique( array_column( $acc['possible'], 'value' ) ) );
	}

	/**
	 * What an object of the copy is told by here: type and name.
	 *
	 * @param array $line Its line of the inventory.
	 * @return array{type:string,name:string}
	 */
	private static function named( array $line ) {
		$is   = isset( $line['identity'] ) && is_array( $line['identity'] ) ? $line['identity'] : array();
		$type = $is['post_type'] ?? ( $is['taxonomy'] ?? '' );
		$name = 'attachment' === $line['kind'] ? ( $is['file'] ?? '' ) : ( $is['post_name'] ?? ( $is['slug'] ?? '' ) );
		return array(
			'type' => AB_MCP_Sync_Post_Writer::bytes( $type ),
			'name' => AB_MCP_Sync_Post_Writer::bytes( $name ),
		);
	}

	/**
	 * Whether the object with a number here is the one it names on the copy.
	 *
	 * @param string $space post or term.
	 * @param int    $id    The number.
	 * @param array  $hit   type and name.
	 * @return bool|null Null where a row could not be read.
	 */
	private static function same( $space, $id, array $hit ) {
		if ( '' === $hit['name'] || '' === $hit['type'] ) {
			return false;
		}
		if ( 'term' === $space ) {
			$row = AB_MCP_Sync_Rows::term( $id, $hit['type'] );
			return null === $row ? null : is_array( $row ) && $hit['name'] === $row['slug'];
		}
		$row = AB_MCP_Sync_Rows::post( $id );
		if ( ! is_array( $row ) || $hit['type'] !== $row['post_type'] ) {
			return null === $row ? null : false;
		}
		if ( 'attachment' !== $hit['type'] ) {
			return $hit['name'] === $row['post_name'];
		}
		$files = AB_MCP_Sync_Rows::meta_values( 'post', $id, '_wp_attached_file' );
		return null === $files ? null : $hit['name'] === ( $files[0] ?? null );
	}
}
