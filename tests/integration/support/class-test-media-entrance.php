<?php
/**
 * The entrance of the check (Z8b branch 9, P1): a stand-in for the replacer
 * of media files of AlphaBridge Pro at AB_MCP_Sync_Attachment_Writer::admit(),
 * only under tests/. It answers plan with yes; backs every old file up into
 * a folder of the test root (AB_IT_ROOT) and reads the copy back against
 * was; replaces each file over a temporary file in the folder of its target
 * with rename(), only where the right is still there and the target is
 * still a plain file with was (its mode kept); and answers back with no, as
 * AlphaBridge Pro does in P1, unless a case sets $back. Every call is
 * counted by its name (plan, backup, put, back).
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

final class AB_MCP_Test_Media_Entrance {

	/** @var array<string,int> The calls by their name. */
	public static $calls = array();

	/** @var bool Whether back answers yes (P1: no). */
	public static $back = false;

	/** @var string The folder of the backups, under AB_IT_ROOT. */
	public static $root = '';

	/** The entrance taken away and its counts cleared; the backups go into $root. */
	public static function reset( string $root ): void {
		AB_MCP_Sync_Attachment_Writer::admit( null );
		self::$calls = array();
		self::$back  = false;
		self::$root  = $root;
	}

	/** The entrance put (admit()). */
	public static function admit(): void {
		AB_MCP_Sync_Attachment_Writer::admit( array( self::class, 'enter' ) );
	}

	/** How often the entrance was called at $at. */
	public static function count( string $at ): int {
		return self::$calls[ $at ] ?? 0;
	}

	/**
	 * @param string $at plan, backup, put or back.
	 * @param array  $in What Free gives.
	 * @return true|array|WP_Error
	 */
	public static function enter( $at, array $in ) {
		self::$calls[ $at ] = ( self::$calls[ $at ] ?? 0 ) + 1;
		if ( 'plan' === $at ) {
			return true;
		}
		if ( 'backup' === $at ) {
			return self::backup( $in );
		}
		if ( 'put' === $at ) {
			return self::put( $in );
		}
		if ( 'back' === $at ) {
			return self::$back ? true : new WP_Error( 'ab_mcp_test_media_back', 'Not put back (the entrance of the check answers no): put the old versions back by hand from ' . (string) $in['kept'] . '.' );
		}
		return new WP_Error( 'ab_mcp_test_media_at', 'No such call of the entrance: ' . (string) $at . '.' );
	}

	/** Every old file copied into a folder of the step and read back against was. */
	private static function backup( array $in ) {
		$where = self::$root . '/' . (int) $in['run_id'] . '-' . (int) $in['seq'];
		if ( ! is_dir( $where ) && ! mkdir( $where, 0700, true ) ) {
			return new WP_Error( 'ab_mcp_test_media_backup', 'Not written (media:no_backup): the folder of the backup could not be made.' );
		}
		$files = array();
		foreach ( $in['files'] as $n => $file ) {
			$copy = $where . '/' . $n . '-' . basename( (string) $file['path'] );
			if ( ! copy( $in['root'] . '/' . $file['path'], $copy ) || hash_file( 'sha256', $copy ) !== $file['was']['sha256'] || filesize( $copy ) !== (int) $file['was']['size'] ) {
				return new WP_Error( 'ab_mcp_test_media_backup', 'Not written (media:changed): the copy of ' . (string) $file['path'] . ' is not what the step read.' );
			}
			$files[ (string) $file['path'] ] = array( 'copy' => $copy );
		}
		return array(
			'where' => $where,
			'files' => $files,
		);
	}

	/** One file replaced over a temporary file in the folder of its target, only where it is still a plain file with was. */
	private static function put( array $in ) {
		$may = ( $in['may'] )();
		if ( true !== $may ) {
			return new WP_Error( 'ab_mcp_test_media_rights', (string) $may, array( 'written' => false ) );
		}
		$target = $in['root'] . '/' . $in['file']['path'];
		clearstatcache();
		if ( is_link( $target ) || ! is_file( $target ) || hash_file( 'sha256', $target ) !== $in['file']['was']['sha256'] || filesize( $target ) !== (int) $in['file']['was']['size'] ) {
			return new WP_Error( 'ab_mcp_test_media_changed', 'Not written (media:changed): ' . (string) $in['file']['path'] . ' is not what the step read.', array( 'written' => false ) );
		}
		$temp = dirname( $target ) . '/.ab-test-' . bin2hex( random_bytes( 6 ) );
		if ( ! copy( (string) $in['from'], $temp ) ) {
			return new WP_Error( 'ab_mcp_test_media_temp', 'Not written: no temporary file.', array( 'written' => false ) );
		}
		chmod( $temp, fileperms( $target ) & 0777 );
		if ( ! rename( $temp, $target ) ) {
			unlink( $temp );
			return new WP_Error( 'ab_mcp_test_media_rename', 'Not written: rename() failed.', array( 'written' => false ) );
		}
		return true;
	}
}
