<?php
/**
 * What a person deleted for good out of the trash of the staging copy: its
 * packages go on naming the page or the post as they did while it lay there,
 * so the live site, which needs nothing new, offers to lay it into its own
 * trash (AB_MCP_Sync_Out).
 *
 * THE NOTE. That a post is missing says nothing (AB_MCP_Sync_Decision::
 * goes_out()): the tool that made the copy may have left it out. So the copy
 * notes it, once WordPress deleted the row (deleted()), and only where it lay
 * in the trash: a person emptied it, or WordPress did after thirty days. What
 * a plugin or an import deletes past the trash is not noted; what the tool
 * wp_delete_post deletes with force is (ordered()).
 *
 * WHAT IS NOTED, by number: the type, the language and the time of the last
 * save in the trash, not of the emptying: a page the person brought back on
 * the live site since stays there when the trash is emptied later. No title,
 * address or content. At most MAX, the oldest goes.
 *
 * FOR WHOM. Only a single site confirmed as the staging copy of a pair, by
 * the value its packages are bound to (AB_MCP_Staging::bind()) and that of a
 * copy cloned anew after a push (AB_MCP_Settings::COPY); a list of another is
 * none.
 *
 * NOTHING HERE STOPS a deletion or a package: where it fails, the page stays
 * live.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Gone
 */
final class AB_MCP_Sync_Gone {

	/** The row, not autoloaded, JSON: for (copy()) and gone, by number the type, the language and the time (UTC, 0 for none). */
	const OPTION = 'ab_mcp_sync_gone';

	/** Notes kept at most. */
	const MAX = 500;

	/** @var array<int,array{trash:bool,note:array}> By number what a post is, between the two calls of its deletion: WordPress deletes the revisions of a page within them. */
	private static $held = array();

	/** @var array<int,array> By its number the note of the post deleted last, where it did not lie in the trash: ordered(). */
	private static $past = array();

	/**
	 * A post is about to be deleted for good (before_delete_post, before any
	 * other callback: its language goes with its terms).
	 *
	 * @param int          $post_id The post.
	 * @param WP_Post|null $post    Its row, as wp_delete_post() just read it.
	 */
	public static function before( $post_id, $post = null ) {
		$id = (int) $post_id;
		unset( self::$held[ $id ] );
		self::quietly(
			static function () use ( $id, $post ) {
				if ( null === self::copy() ) {
					return;
				}
				require_once __DIR__ . '/class-sync-out.php';
				require_once __DIR__ . '/class-sync-rows.php';
				if ( ! isset( $post->post_type, $post->post_status ) || 'auto-draft' === $post->post_status || ! AB_MCP_Sync_Out::covers( 'post', $post->post_type ) ) {
					return;
				}
				$language = AB_MCP_Sync_Rows::post_language( $id );
				if ( null !== $language ) {
					self::$held[ $id ] = array(
						'trash' => 'trash' === $post->post_status,
						'note'  => array( $post->post_type, $language, AB_MCP_Sync_Rows::modified_at( $post->post_modified_gmt ?? null ) ),
					);
				}
			}
		);
	}

	/**
	 * Its row is gone (deleted_post, which WordPress calls only then): noted
	 * where it lay in the trash. Any other deletion takes an earlier note of
	 * its number away: the page came back since, and this deletion is none
	 * that counts.
	 *
	 * @param int          $post_id The post.
	 * @param WP_Post|null $post    Its row, as it was.
	 */
	public static function deleted( $post_id, $post = null ) {
		$id  = (int) $post_id;
		$one = self::$held[ $id ] ?? null;
		unset( self::$held[ $id ] );
		if ( 'revision' === ( $post->post_type ?? '' ) ) {
			return;
		}
		$trash      = null !== $one && $one['trash'];
		self::$past = null === $one || $trash ? array() : array( $id => $one['note'] );
		self::note( $id, $trash ? $one['note'] : null );
	}

	/**
	 * The tool wp_delete_post deleted this post past the trash, with force on
	 * the word of a person: noted as well, with the time of now. Called only
	 * once it did (AB_MCP_Tools_Content::delete_post()).
	 *
	 * @param int $id The post.
	 */
	public static function ordered( $id ) {
		$note       = self::$past[ (int) $id ] ?? null;
		self::$past = array();
		if ( null !== $note ) {
			self::note( (int) $id, array( $note[0], $note[1], time() ) );
		}
	}

	/**
	 * The lines of a package of the inventory for what is noted, each as it
	 * was while the post lay in the trash. Posts are read by rising number, so
	 * a note goes into the one package that read the place of its number: no
	 * number comes twice, and none lies outside a package that holds its kind
	 * whole. A post that is there has no note any more; where that does not
	 * read, there is no line. Nor is there one for an account that may not
	 * edit the contents of others of its type (AB_MCP_Sync_Export_Rights says
	 * it of what is there): the note stays, for one that may.
	 *
	 * @param array[]    $packed   The objects of the package.
	 * @param array|null $from     Where it began (AB_MCP_Sync_Inventory::run()).
	 * @param array|null $to       Where it ended.
	 * @param bool       $modified As AB_MCP_Sync_Export::line().
	 * @return array[]
	 */
	public static function lines( array $packed, $from, $to, $modified ) {
		return (array) self::quietly(
			static function () use ( $packed, $from, $to, $modified ) {
				$out   = array();
				$after = 'post' === ( $from['kind'] ?? 'post' ) ? (int) ( $from['inner']['after'] ?? 0 ) : PHP_INT_MAX;
				$end   = 'post' === ( $to['kind'] ?? '' ) ? (int) ( $to['inner']['after'] ?? 0 ) : PHP_INT_MAX;
				self::change(
					static function ( array $gone ) use ( &$out, $after, $end ) {
						$out   = array_filter( $gone, static fn( $id ) => $id > $after && $id <= $end, ARRAY_FILTER_USE_KEY );
						$there = AB_MCP_Sync_Rows::there( 'post', array_keys( $out ) );
						$out   = null === $there ? array() : array_diff_key( $out, $there );
						return array_diff_key( $gone, (array) $there );
					}
				);
				// Read into this package before it was deleted: that line stays the one.
				foreach ( $packed as $object ) {
					if ( 'post' === $object['kind'] ) {
						unset( $out[ $object['ref'] ] );
					}
				}
				$lines = array();
				foreach ( $out as $id => list( $type, $language, $at ) ) {
					$of = get_post_type_object( $type );
					if ( null === $of || ! current_user_can( $of->cap->edit_others_posts ) ) {
						continue;
					}
					// The space in the address: WordPress gives no post such a one.
					$identity = array( 'language' => $language, 'post_name' => $id . ' __trashed', 'post_type' => $type, 'theme' => '' );
					$object   = AB_MCP_Sync_Canon::finish( 'post', (string) $id, $identity, array( 'row' => array( 'post_status' => 'trash' ) ), AB_MCP_Sync_Canon::acc() );
					$lines[]  = AB_MCP_Sync_Export::line( $object + array( 'status' => 'z8', 'post_status' => 'trash', 'modified' => $at ), $modified );
				}
				return $lines;
			}
		);
	}

	/* --------------------------------------------------------------- the row */

	/**
	 * Note a post as the newest, or take its note away.
	 *
	 * @param int        $id   The post.
	 * @param array|null $note Its note; null for none.
	 */
	private static function note( $id, $note ) {
		self::quietly(
			static function () use ( $id, $note ) {
				self::change(
					static function ( array $gone ) use ( $id, $note ) {
						unset( $gone[ $id ] );
						return null === $note ? $gone : array_slice( $gone + array( $id => $note ), - self::MAX, null, true );
					}
				);
			}
		);
	}

	/**
	 * What the notes are bound to, on a staging copy that keeps them (see the
	 * class); null on every other site.
	 *
	 * @return string|null
	 */
	private static function copy() {
		$raw  = is_multisite() ? null : AB_MCP_Settings::get( AB_MCP_Staging::KEY, array() );
		$raw  = is_array( $raw ) ? $raw : array();
		$bind = AB_MCP_Staging::bind( $raw );
		$is   = AB_MCP_Staging::record( $raw );
		if ( null === $bind || null === $is['pair'] || AB_MCP_Staging::ROLE_STAGING !== $is['role']['value'] ) {
			return null;
		}
		$again = $raw[ AB_MCP_Settings::COPY ]['id'] ?? '';
		return $bind . ':' . ( is_string( $again ) ? $again : '' );
	}

	/**
	 * Change the notes: read past every cache, changed only where they are
	 * still what was read, and where another request was first, once more on
	 * what it wrote. After the second try they stay as they are.
	 *
	 * @param callable $change ( array $gone ): array, the notes by number, the oldest first.
	 */
	private static function change( callable $change ) {
		$for = self::copy();
		for ( $try = 0; null !== $for && $try < 2; $try++ ) {
			$row = AB_MCP_Sync_Order::row_read( self::OPTION );
			if ( false === $row ) {
				return;
			}
			$had = self::listed( $row, $for );
			$now = $change( $had );
			if ( $now === $had ) {
				return;
			}
			$text = array() === $now ? null : (string) wp_json_encode( array( 'for' => $for, 'gone' => $now ) );
			if ( null === $row ? self::first( (string) $text ) : AB_MCP_Sync_Order::swap( self::OPTION, $row, $text ) ) {
				return;
			}
		}
	}

	/**
	 * The first note makes the row, only where there is none: swap() changes
	 * one that is there.
	 *
	 * @param string $text The row.
	 * @return bool Whether this call made it.
	 */
	private static function first( $text ) {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION, $text ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
	}

	/**
	 * The notes of a row by number, the oldest first; none where there is no
	 * row, or one of another copy.
	 *
	 * @param string|null $row The row as read.
	 * @param string      $for copy().
	 * @return array<int,array{0:string,1:string,2:int}>
	 */
	private static function listed( $row, $for ) {
		$list = null === $row ? null : json_decode( $row, true );
		return is_array( $list ) && $for === ( $list['for'] ?? null ) && is_array( $list['gone'] ?? null ) ? $list['gone'] : array();
	}

	/**
	 * Run what may never stop who asks: nothing it throws gets out, and the
	 * database prints no word of it.
	 *
	 * @param callable $run What runs.
	 * @return mixed What it gave; null where it threw.
	 */
	private static function quietly( callable $run ) {
		global $wpdb;
		$quiet = is_object( $wpdb ) && method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
		try {
			return $run();
		} catch ( Throwable $e ) {
			return null;
		} finally {
			if ( null !== $quiet ) {
				$wpdb->suppress_errors( $quiet );
			}
		}
	}
}
