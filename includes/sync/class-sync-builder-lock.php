<?php
/**
 * The lock of page builders by their identity (Z8, decision 31 of the plan
 * of 01.11.2026): a post is locked when it carries the markers of a builder
 * that is not released, whatever its storage class; released in Z8 are
 * only the six block libraries of RELEASED (includes/builders/signatures.php),
 * Z8c widens the list.
 *
 * One builder is judged page by page: a page of the free Elementor made only
 * of what the takeover brings does not lock (AB_MCP_Sync_Elementor).
 *
 * The markers are the signatures of AB_MCP_Builders (signatures.php and the
 * filter ab_mcp_builder_signatures), matched here on the stored rows as
 * AB_MCP_Builders::markers_found() matches them on what WordPress reads:
 * a meta marker on the row with the lowest meta_id (get_post_meta( …, true )),
 * unpacked without classes; a content marker on post_content as stored. No
 * function of WordPress reads a value for it (AB_MCP_Builders::detect_all()
 * reads its markers through get_post_meta(), whose maybe_unserialize()
 * makes an object of any class it finds). The integration suite holds the
 * answer against detect_all() for every signature.
 *
 * A reader a plugin registers (ab_mcp_builder_adapters) for a builder with
 * no signature recognises its pages only with its own code: while one is
 * registered, every post locks (post:builder_unknown).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/builders/class-builders.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-elementor.php';

/**
 * Class AB_MCP_Sync_Builder_Lock
 */
final class AB_MCP_Sync_Builder_Lock {

	/** The builders Z8 takes over: the block libraries in post_content. */
	const RELEASED = array( 'kadence', 'spectra', 'generateblocks', 'stackable', 'otter', 'coblocks' );

	/**
	 * The builders of a post that are not released; Elementor only where the
	 * takeover does not bring this page of it, with what it is (at).
	 *
	 * @param array $row  The post's row (AB_MCP_Sync_Rows::post()).
	 * @param array $meta Its meta rows (AB_MCP_Sync_Rows::meta()), by meta_id.
	 * @return array<int,array{id:string,name:string,detected_by:string[],at?:string}>
	 */
	public static function locked( array $row, array $meta ) {
		$out = array();
		foreach ( self::detected( $row, $meta ) as $id => $found ) {
			if ( 'elementor' === $id ) {
				$found['at'] = AB_MCP_Sync_Elementor::judge( $row, $meta );
			}
			if ( ! in_array( $id, self::RELEASED, true ) && '' !== ( $found['at'] ?? null ) ) {
				$out[] = $found;
			}
		}
		return $out;
	}

	/**
	 * The builder a lock names (note(), its at).
	 *
	 * @param array $lock Lock.
	 * @return string Its id; '' for any other lock.
	 */
	public static function named( array $lock ) {
		return 'post:builder' === ( $lock['key'] ?? null ) && 1 === preg_match( '/^builder:([^:]+)/', (string) ( $lock['at'] ?? '' ), $found ) ? $found[1] : '';
	}

	/**
	 * Every builder whose markers the stored rows of a post carry, in the
	 * order of the signatures.
	 *
	 * @param array $row  Row of the post.
	 * @param array $meta Its meta rows.
	 * @return array<string,array{id:string,name:string,detected_by:string[]}>
	 */
	public static function detected( array $row, array $meta ) {
		$first = array();
		foreach ( $meta as $item ) {
			if ( ! isset( $first[ $item['key'] ] ) ) {
				$first[ $item['key'] ] = $item['value'];
			}
		}
		$content = isset( $row['post_content'] ) ? (string) $row['post_content'] : '';
		$out     = array();
		foreach ( AB_MCP_Builders::signatures() as $id => $sig ) {
			$found = self::markers( $sig['markers'], $first, $content );
			if ( array() === $found || ( array() !== $sig['unless'] && array() !== self::markers( $sig['unless'], $first, $content ) ) ) {
				continue;
			}
			$out[ (string) $id ] = array(
				'id'          => (string) $id,
				'name'        => (string) $sig['name'],
				'detected_by' => $found,
			);
		}
		return $out;
	}

	/**
	 * The readers a plugin registers for a builder with no signature here.
	 *
	 * @return string[] Their ids.
	 */
	public static function unknown() {
		$out = array();
		foreach ( AB_MCP_Builders::adapters() as $id => $adapter ) {
			if ( 'blocks' !== (string) $id && null === AB_MCP_Builders::signature( (string) $id ) ) {
				$out[] = (string) $id;
			}
		}
		return $out;
	}

	/**
	 * Lock the object of an accumulator for each builder of locked(), at what
	 * it says (builder:elementor:type:sidebar), and for each reader of
	 * unknown().
	 *
	 * @param array $acc  Accumulator.
	 * @param array $row  Row of the post.
	 * @param array $meta Its meta rows.
	 * @return array The builders.
	 */
	public static function note( array &$acc, array $row, array $meta ) {
		foreach ( self::unknown() as $id ) {
			AB_MCP_Sync_Canon::lock( $acc, 'post', 'builder_unknown', 'builder:' . $id );
		}
		$builders = self::locked( $row, $meta );
		foreach ( $builders as $builder ) {
			AB_MCP_Sync_Canon::lock( $acc, 'post', 'builder', 'builder:' . $builder['id'] . ( isset( $builder['at'] ) ? ':' . $builder['at'] : '' ) );
		}
		return $builders;
	}

	/**
	 * The tree of a page of Elementor unpacked for the general check
	 * (AB_MCP_Sync_Elementor::unpacked()); null for any other field and for a
	 * post that has no tree of Elementor to be read so (of_elementor()). Asked
	 * where the canonical form is read, before a package is made, and by the
	 * live site as it takes one in, each from the rows it has.
	 *
	 * @param array  $row  Row of the post.
	 * @param array  $meta Its meta rows: each key and value, by name or in this order.
	 * @param string $key  Meta key.
	 * @param string $raw  As stored.
	 * @return array|null
	 */
	public static function unpacked( array $row, array $meta, $key, $raw ) {
		return AB_MCP_Sync_Elementor::DATA === $key && null !== self::of_elementor( $row, self::rows( $meta ) ) ? AB_MCP_Sync_Elementor::unpacked( $key, $raw ) : null;
	}

	/**
	 * The meta rows of a post by which its tree is read as one of Elementor:
	 * its own where Elementor shows it; those with the mode on where only the
	 * old tree is left (a page taken back to the block editor) and the very
	 * same judge() lets the page go with them. Else null: read as stored.
	 *
	 * @param array $row  Row of the post.
	 * @param array $rows rows().
	 * @return array|null
	 */
	private static function of_elementor( array $row, array $rows ) {
		if ( isset( self::detected( $row, $rows )['elementor'] ) ) {
			return $rows;
		}
		$rows = AB_MCP_Sync_Elementor::with_mode( $rows );
		return isset( self::detected( $row, $rows )['elementor'] ) && '' === AB_MCP_Sync_Elementor::judge( $row, $rows ) ? $rows : null;
	}

	/**
	 * The locks of a page of Elementor of a package by the rules of this site,
	 * as it takes the package in: what the site that made it decided
	 * (AB_MCP_Sync_Elementor::judge(), the net over the tree) is decided here
	 * once more, from the rows alone. The general check
	 * (AB_MCP_Sync_Credentials::unit()) is not asked here: the import asks it
	 * for every row. No other builder is judged.
	 *
	 * @param array $row  Row of the post.
	 * @param array $meta Its meta rows, as unpacked().
	 * @return array[] Locks; empty where the page goes, and for a post with no tree to be read so (of_elementor()).
	 */
	public static function taken( array $row, array $meta ) {
		$rows = self::of_elementor( $row, self::rows( $meta ) );
		$acc  = AB_MCP_Sync_Canon::acc();
		if ( null === $rows ) {
			return array();
		}
		$why = AB_MCP_Sync_Elementor::judge( $row, $rows );
		if ( '' !== $why ) {
			AB_MCP_Sync_Canon::lock( $acc, 'post', 'builder', 'builder:elementor:' . $why );
			return $acc['locks'];
		}
		foreach ( $rows as $one ) {
			if ( AB_MCP_Sync_Elementor::DATA === $one['key'] ) {
				$mark = AB_MCP_Sync_Net::mark( $acc );
				$tree = AB_MCP_Sync_Elementor::unpacked( $one['key'], $one['value'] );
				if ( null === $tree ) {
					AB_MCP_Sync_Net::check( $acc, $mark, 'post', 'meta:' . $one['key'], $one['value'], array(), false, true );
				} else {
					AB_MCP_Sync_Elementor::net( $acc, $mark, 'post', 'meta:' . $one['key'], $one['value'], $tree, array(), false );
				}
			}
		}
		return $acc['locks'];
	}

	/**
	 * Meta rows by the names judge() and detected() read, those of a package
	 * too, which have none.
	 *
	 * @param array $meta Each key and value, by name or in this order.
	 * @return array
	 */
	private static function rows( array $meta ) {
		return array_map(
			static fn( array $one ): array => array(
				'key'   => $one['key'] ?? $one[0],
				'value' => $one['value'] ?? $one[1],
			),
			$meta
		);
	}

	/**
	 * Lock a page of Elementor for the builder, before every other lock, where
	 * the general check did not take its tree or its settings
	 * (AB_MCP_Sync_Elementor::unread()): the click leaves a page of a builder
	 * and goes on, at what does not read it stops.
	 *
	 * @param array $acc  Accumulator, after the page was read.
	 * @param array $row  Row of the post.
	 * @param array $meta Its meta rows.
	 */
	public static function unread( array &$acc, array $row, array $meta ) {
		$why = AB_MCP_Sync_Elementor::unread( $acc );
		if ( '' === $why || ! isset( self::detected( $row, $meta )['elementor'] ) ) {
			return;
		}
		$first = array( 'locks' => array() );
		AB_MCP_Sync_Canon::lock( $first, 'post', 'builder', 'builder:elementor:' . $why );
		$acc['locks'] = array_merge( array_filter( $acc['locks'], static fn( $lock ) => 'post:builder' === $lock['key'] ), $first['locks'], array_filter( $acc['locks'], static fn( $lock ) => 'post:builder' !== $lock['key'] ) );
	}

	/**
	 * The markers of a list a post carries, as the evidence strings of
	 * AB_MCP_Builders::markers_found().
	 *
	 * @param array  $markers Normalised markers.
	 * @param array  $first   Meta key => value of its first row, as stored.
	 * @param string $content post_content as stored.
	 * @return string[]
	 */
	private static function markers( array $markers, array $first, $content ) {
		$found = array();
		foreach ( $markers as $m ) {
			if ( isset( $m['meta'] ) ) {
				$value = self::meta_value( $first, $m['meta'] );
				if ( isset( $m['equals'] ) ) {
					$hit = is_scalar( $value ) && (string) $value === $m['equals'];
				} else {
					$hit = ! self::is_empty_value( $value )
						&& ! ( isset( $m['not_in'] ) && is_scalar( $value ) && in_array( (string) $value, $m['not_in'], true ) );
				}
				if ( $hit ) {
					$found[] = 'meta:' . $m['meta'];
				}
			} elseif ( isset( $m['content'] ) ) {
				if ( false !== strpos( $content, $m['content'] ) ) {
					$found[] = 'content:' . $m['content'];
				}
			} elseif ( isset( $m['content_prefix'] ) ) {
				if ( 0 === strpos( $content, $m['content_prefix'] ) ) {
					$found[] = 'content:' . $m['content_prefix'];
				}
			} elseif ( isset( $m['content_regex'] ) ) {
				if ( 1 === preg_match( $m['content_regex'], $content ) ) {
					$found[] = 'content:' . ( '' !== $m['like'] ? $m['like'] : $m['content_regex'] );
				}
			}
		}
		return $found;
	}

	/**
	 * A meta value as get_post_meta( …, true ) reads it: '' without a row;
	 * a stored object, reference or record stands as an object (set, no
	 * scalar), a value that does not unpack as false, as maybe_unserialize()
	 * answers for it.
	 *
	 * @param array  $first Meta key => first stored value.
	 * @param string $key   Meta key.
	 * @return mixed
	 */
	private static function meta_value( array $first, $key ) {
		if ( ! isset( $first[ $key ] ) ) {
			return '';
		}
		$read = AB_MCP_Sync_Canon::unserialized( $first[ $key ] );
		if ( $read['ok'] ) {
			return $read['value'];
		}
		return 'php_object' === $read['why'] ? new stdClass() : false;
	}

	/**
	 * AB_MCP_Builders::is_empty_value(): missing, '', '0', 0, false or an
	 * empty array.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_empty_value( $value ) {
		return null === $value || false === $value || '' === $value || '0' === $value || 0 === $value || array() === $value;
	}
}
