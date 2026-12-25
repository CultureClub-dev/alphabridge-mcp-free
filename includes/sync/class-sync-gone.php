<?php
/**
 * What the staging copy says of a page or a post a person deleted there for
 * good out of its trash: the same line her packages held while it lay in the
 * trash, so the live site offers to lay it into its own trash, never to
 * delete it for good (AB_MCP_Sync_Out). The live site needs nothing new.
 *
 * THE NOTE. WordPress keeps nothing of a post it deletes, and that a post is
 * missing says nothing (AB_MCP_Sync_Decision::goes_out()): the tool that made
 * the copy may have left it out. So the copy notes it itself, once WordPress
 * deleted the row (deleted()), and only where the post lay in the trash,
 * where a person empties it, deletes one post for good, or WordPress does so
 * after thirty days. A plugin or an import that deletes past the trash is no
 * person who deletes a page.
 *
 * WHAT IS NOTED, by number: the type, the language and the time of the last
 * save of the row as it lay in the trash; no title, no address, no content.
 * The time stays that one, not the time of emptying: a person who brought the
 * page back on the live site since keeps it when the trash of the copy is
 * emptied later. At most MAX, the oldest goes.
 *
 * FOR WHOM. Only a single site confirmed as the staging copy of a pair, with
 * the value its packages are bound to (AB_MCP_Staging::bind()) and, of a copy
 * cloned again after a push, its own (AB_MCP_Settings::COPY). A list made for
 * another is none, and the next note takes its place.
 *
 * NOTHING HERE STOPS ANYTHING: what fails while a post is deleted is left,
 * and the page then stays live, as before.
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
		self::quietly(
			static function () use ( $id, $one ) {
				self::change(
					static function ( array $gone ) use ( $id, $one ) {
						unset( $gone[ $id ] );
						return null !== $one && $one['trash'] ? array_slice( $gone + array( $id => $one['note'] ), - self::MAX, null, true ) : $gone;
					}
				);
			}
		);
	}

	/**
	 * The lines of a package of the inventory for what is noted, each as it
	 * was while the post lay in the trash. Posts are read by rising number, so
	 * a note goes into the one package that read the place of its number: no
	 * number comes twice, and none lies outside a package that holds its kind
	 * whole. A post that is there has no note any more; where that does not
	 * read, there is no line.
	 *
	 * @param array[]    $packed   The objects of the package.
	 * @param array|null $from     Where it began (AB_MCP_Sync_Inventory::run()).
	 * @param array|null $to       Where it ended.
	 * @param bool       $modified As AB_MCP_Sync_Export::line().
	 * @return array[]
	 */
	public static function lines( array $packed, $from, $to, $modified ) {
		$lines = self::quietly(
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
					$identity = array(
						'language'  => $language,
						'post_name' => $id . ' __trashed', // With a space: no post has such an address.
						'post_type' => $type,
						'theme'     => '',
					);
					$object   = AB_MCP_Sync_Canon::finish( 'post', (string) $id, $identity, array( 'row' => array( 'post_status' => 'trash' ) ), AB_MCP_Sync_Canon::acc() );
					$lines[]  = AB_MCP_Sync_Export::line( $object + array( 'status' => 'z8', 'post_status' => 'trash', 'modified' => $at ), $modified );
				}
				return $lines;
			}
		);
		return null === $lines ? array() : $lines;
	}

	/* --------------------------------------------------------------- the row */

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
	 * The first note makes the row, only where there is none
	 * (AB_MCP_Sync_Order::swap() changes one that is there).
	 *
	 * @param string $text The row.
	 * @return bool Whether this call made it.
	 */
	private static function first( $text ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			// Without a database (the unit tests).
			return null === get_option( self::OPTION, null ) && update_option( self::OPTION, $text, false );
		}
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
