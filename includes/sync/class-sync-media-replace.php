<?php
/**
 * The replacer of media files (Z8b branch 9, P1; plan E15, Z33, F15; in
 * AlphaBridge MCP since the rebuild U1 of branch 9, moved without a change
 * to its ways): the one place that writes a file of an attachment over.
 * The writer of attachments (AB_MCP_Sync_Attachment_Writer, which loads this
 * file) calls it directly, with no licence asked, and decides which file is
 * replaced (a plain file at a path the list of the attachment here names
 * already and the plan names in replaces) and fixes what it is before (was:
 * SHA-256 and size, from the reading of the attachment with the hash of the
 * plan); it writes its journal ahead and calls enter() at four places:
 *
 * - plan: the file lists of the other attachments of this site read fresh
 *   over the old and the new list (AB_MCP_Sync_Media::named_by(), fail
 *   closed: attachment:shared_path), and the protected store usable (else
 *   media:no_backup);
 * - backup: every old file copied into the group of the step in the area
 *   backups (AB_MCP_Protected_Store::put_tree()), read back and equal to was
 *   (media:no_backup where it does not read back, media:changed where it
 *   differs); the place and the references go into the journal;
 * - put: one file: the new bytes into a temporary file in the folder of the
 *   target, checked by their SHA-256, with the mode of the target (else the
 *   mode Free lays a file with, umask), the rights asked again, then, right
 *   before rename(), the target still a plain file with was (else
 *   media:changed, the file keeps its bytes) and no other attachment naming
 *   its path (named_now(): attachment:shared_path); rename(), read back,
 *   then the note of the replacement (AB_MCP_Update_Log::mark_replaced(),
 *   upload:<key>, read back; only after the move).
 *   An answer with data written false says nothing changed at the target;
 * - retire (Z8b limit 9): the old sizes of the step that nothing names,
 *   each backed up with the set (backup), moved out of the uploads only
 *   where right before no row of this site names its file name
 *   (named_in_rows(), read fresh), it is still a plain file with was, no
 *   other attachment names its path (named_now()) and the rights hold;
 *   else it stays where it is (written false), and the others go on;
 * - back (P2, plan §3.1): the set put back from the backup, Free having
 *   asked the rights of the group. Before the first file the whole set, by
 *   its journal (never files_seen): a file replaced is the written version
 *   now, one replacing the written version or was, any other was; no other
 *   attachment names a path of it (named_by(), read fresh); the copy of each
 *   file to go back reads back as was (an old size retired: its place
 *   empty, else media:changed); each lies beside its target as a
 *   temporary file, checked, with the mode of the target. Else no, nothing
 *   written over (Free names the place of the backup). Then file by file:
 *   the journal of the step of the way back (backing), the target still the
 *   written version and no other attachment naming it right before
 *   rename() (named_now()), rename(), read back as was, the journal back,
 *   the note of the replacement. Where one fails
 *   nothing further moves: no, each file back or written in the journal (a
 *   file moved that does not read back stays backing). The meta goes back
 *   by the engine after the yes.
 *
 * The calls to the outside go through one object (the seam of this
 * class; only the tests put another one there).
 *
 * Grenzen (known limits, not handled):
 * - Two files of one attachment with the same name in different folders
 *   cannot both go into the group of the step (a tree of one file is named
 *   as its file): the second is refused (media:no_backup), nothing replaced.
 * - Between the check of the target (its bytes, the lists of the other
 *   attachments) and rename() another hand can still write the file or name
 *   it in another attachment (a race of a few calls), forward and on the way
 *   back; its bytes are then replaced and are not in the backup.
 * - Rights that change in the middle of a way back are not asked again for
 *   each file put back (Free asks them for the group before the entrance):
 *   GD-8-16.
 * - A file the way back put back counts as back; a later way back of the
 *   same step finds it as was where the journal says replaced and refuses
 *   (media:changed): the rest goes back by hand from the backup.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once AB_MCP_DIR . 'includes/class-protected-store.php';
require_once AB_MCP_DIR . 'includes/lifecycle/class-update-log.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-canon.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-rows.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-media.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-run.php';

/**
 * Class AB_MCP_Sync_Media_Replace
 */
final class AB_MCP_Sync_Media_Replace {

	/** Attachments the fresh check of the lists reads at most beside the one written (named_by()); more is fail closed. */
	const ATTACHED_MAX = 20000;

	/** The label of the group of a step in the area backups: media-<run>-<seq>. */
	const LABEL = 'media-';

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_sync_media_replace = null;

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_Media_Replace_Calls
	 */
	private static function calls() {
		return self::$naht_sync_media_replace ?? new AB_MCP_Sync_Media_Replace_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_media_replace = null;
	}

	/**
	 * The entrance (called by AB_MCP_Sync_Attachment_Writer::enter()).
	 *
	 * @param string $at plan, backup, put or back.
	 * @param array  $in What Free gives (AB_MCP_Sync_Attachment_Writer::kept(), put(), files_back()).
	 * @return true|array|WP_Error
	 */
	public static function enter( $at, array $in ) {
		$set = array( 'run_id', 'seq', 'live_id', 'root', 'old', 'new', 'files' );
		if ( ( 'plan' === $at || 'backup' === $at ) && self::has( $in, $set ) && array() !== $in['files'] ) {
			return 'plan' === $at ? self::plan( $in ) : self::backup( $in );
		}
		if ( 'put' === $at && self::has( $in, array( 'run_id', 'seq', 'live_id', 'root', 'from', 'file', 'may' ) ) && is_array( $in['file'] ) && is_callable( $in['may'] ) && self::is_file_entry( $in['file'] ) ) {
			return self::put( $in );
		}
		if ( 'back' === $at && self::has( $in, array( 'run_id', 'seq', 'live_id', 'root', 'files', 'kept' ) ) && array() !== $in['files'] && is_string( $in['kept'] ) ) {
			return self::back( $in );
		}
		if ( 'retire' === $at && self::has( $in, array( 'run_id', 'seq', 'live_id', 'root', 'files', 'may' ) ) && array() !== $in['files'] && is_callable( $in['may'] ) ) {
			return self::retire( $in );
		}
		return new WP_Error( 'ab_mcp_sync_media_input', __( 'The replacer of media files was called with something it does not read, so nothing was written. Check that AlphaBridge MCP is up to date in wp-admin (Plugins), update it where it is not, then plan again.', 'alphabridge-mcp' ), array( 'written' => false ) );
	}

	/**
	 * Whether the input holds these keys, the lists as lists and every file
	 * entry with its path and was.
	 *
	 * @param array    $in   Input.
	 * @param string[] $keys Keys.
	 * @return bool
	 */
	private static function has( array $in, array $keys ) {
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $in ) ) {
				return false;
			}
		}
		foreach ( array( 'old', 'new', 'files' ) as $list ) {
			if ( array_key_exists( $list, $in ) && ! is_array( $in[ $list ] ) ) {
				return false;
			}
		}
		foreach ( $in['files'] ?? array() as $file ) {
			if ( ! is_array( $file ) || ! self::is_file_entry( $file ) ) {
				return false;
			}
		}
		return ! array_key_exists( 'root', $in ) || ( is_string( $in['root'] ) && '' !== $in['root'] );
	}

	/**
	 * Whether a file entry of the journal holds its path and was.
	 *
	 * @param array $file Entry.
	 * @return bool
	 */
	private static function is_file_entry( array $file ) {
		return isset( $file['path'], $file['was']['sha256'], $file['was']['size'] ) && is_string( $file['path'] ) && '' !== $file['path'];
	}

	/**
	 * Plan: no other attachment of this site names a path of the old or the
	 * new list (read fresh, fail closed), and the protected store is usable.
	 *
	 * @param array $in Input.
	 * @return true|WP_Error
	 */
	private static function plan( array $in ) {
		$paths = array_values( array_unique( array_map( 'strval', array_merge( $in['old'], $in['new'] ) ) ) );
		$named = self::calls()->named_by( $paths, (int) $in['live_id'] );
		if ( null === $named ) {
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', __( 'The file lists of the other attachments of this site could not be read whole, so no file of the attachment was replaced.', 'alphabridge-mcp' ) );
		}
		foreach ( $named as $path => $ids ) {
			/* translators: 1: the path of a file under the uploads, 2: attachment id on this site. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', sprintf( __( 'The attachment %2$d of this site names the file %1$s, which the attachment names before or after the step, so no file of it was replaced.', 'alphabridge-mcp' ), (string) $path, (int) $ids[0] ) );
		}
		$store = self::calls()->store();
		if ( is_wp_error( $store ) ) {
			return self::no_backup( (string) $in['files'][0]['path'], $store->get_error_message() );
		}
		return true;
	}

	/**
	 * Backup: every old file into the group of the step, read back against
	 * was.
	 *
	 * @param array $in Input.
	 * @return array{where:string,files:array}|WP_Error
	 */
	private static function backup( array $in ) {
		$calls = self::calls();
		$gid   = $calls->group( (int) $in['run_id'], (int) $in['seq'] );
		if ( is_wp_error( $gid ) ) {
			return self::no_backup( (string) $in['files'][0]['path'], $gid->get_error_message() );
		}
		$where = '';
		$files = array();
		foreach ( $in['files'] as $file ) {
			$path = (string) $file['path'];
			$tree = $calls->backup( (string) $gid, basename( $path ), (string) $in['root'] . '/' . $path );
			if ( is_wp_error( $tree ) ) {
				return self::no_backup( $path, $tree->get_error_message() );
			}
			$read = $calls->hash_file( (string) $tree['path'] );
			$size = $calls->size( (string) $tree['path'] );
			if ( ! is_string( $read ) || ! is_int( $size ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return new WP_Error( 'ab_mcp_sync_media_no_backup', sprintf( __( 'Not written (media:no_backup): the copy of the file %s in the protected store did not read back, so no file of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.', 'alphabridge-mcp' ), $path ) );
			}
			if ( ! hash_equals( (string) $file['was']['sha256'], $read ) || (int) $file['was']['size'] !== $size ) {
				return self::changed( $path );
			}
			$where          = self::shown( dirname( (string) $tree['path'] ) );
			$files[ $path ] = array(
				'group'  => (string) $gid,
				'name'   => basename( $path ),
				'sha256' => $read,
				'size'   => $size,
			);
		}
		return array(
			'where' => $where,
			'files' => $files,
		);
	}

	/**
	 * Put: one file replaced over a temporary file in the folder of its
	 * target, only where the target is still a plain file with was and no
	 * other attachment names it right before rename().
	 *
	 * @param array $in Input.
	 * @return true|WP_Error
	 */
	private static function put( array $in ) {
		$calls = self::calls();
		$file  = $in['file'];
		$path  = (string) $file['path'];
		$full  = (string) $in['root'] . '/' . $path;
		$from  = $calls->hash_file( (string) $in['from'] );
		if ( ! is_string( $from ) || ! hash_equals( (string) $file['sha256'], $from ) ) {
			return self::not_laid( $path );
		}
		$temp = dirname( $full ) . '/.ab-mcp-replace-' . bin2hex( random_bytes( 8 ) );
		$laid = true === $calls->lay( $temp, (string) $in['from'] ) ? $calls->hash_file( $temp ) : false;
		$mode = $calls->perms( $full );
		$mode = false === $mode ? 0666 & ~umask() : $mode;
		if ( ! is_string( $laid ) || ! hash_equals( (string) $file['sha256'], $laid ) || true !== $calls->chmod( $temp, $mode & 0777 ) ) {
			$calls->unlink( $temp );
			return self::not_laid( $path );
		}
		$may = ( $in['may'] )();
		if ( true !== $may ) {
			$calls->unlink( $temp );
			return new WP_Error( 'ab_mcp_sync_rights', (string) $may, array( 'written' => false ) );
		}
		$now = true === $calls->plain( $full ) ? $calls->hash_file( $full ) : false;
		if ( ! is_string( $now ) || ! hash_equals( (string) $file['was']['sha256'], $now ) || (int) $file['was']['size'] !== $calls->size( $full ) ) {
			$calls->unlink( $temp );
			return self::changed( $path );
		}
		$named = self::named_now( $path, (int) $in['live_id'] );
		if ( true !== $named ) {
			$calls->unlink( $temp );
			return $named;
		}
		if ( true !== $calls->rename( $temp, $full ) ) {
			$calls->unlink( $temp );
			return self::not_laid( $path );
		}
		$back = $calls->hash_file( $full );
		if ( ! is_string( $back ) || ! hash_equals( (string) $file['sha256'], $back ) ) {
			/* translators: %s: the path of a file under the uploads. */
			return new WP_Error( 'ab_mcp_sync_media_unclear', sprintf( __( 'The file %s was moved into its place but does not read back as the staging site has it, so which version lies there is not proved. Check it in the media library of this site.', 'alphabridge-mcp' ), $path ) );
		}
		return self::noted( $path );
	}

	/**
	 * Retire: each old size of the set out of the uploads, its copy in the
	 * backup already (backup), only where right before nothing names it: no
	 * row of this site its file name (named_in_rows(), read fresh, one
	 * search for the set, fail closed), the rights, then no other attachment
	 * its path (named_now()) and, right before unlink(), the file still a
	 * plain file with was (Codex on F5, 3: a filter of the rights that
	 * changes the file is seen); then unlink() and the file no longer there.
	 * Where one does not hold, the file stays where it is (stays()), and the
	 * others go on.
	 *
	 * @param array $in Input.
	 * @return array<string,true|WP_Error> By path.
	 */
	private static function retire( array $in ) {
		$calls = self::calls();
		$named = $calls->named_in_rows( array_column( $in['files'], 'path' ), (int) $in['live_id'] );
		$out   = array();
		foreach ( $in['files'] as $file ) {
			$path = (string) $file['path'];
			$full = (string) $in['root'] . '/' . $path;
			$why  = null === $named || in_array( $path, $named, true ) ? 'media:named' : null;
			$why  = $why ?? ( true === ( $in['may'] )() ? null : 'edit_post, upload_files' );
			$why  = $why ?? ( true === self::named_now( $path, (int) $in['live_id'] ) ? null : 'attachment:shared_path' );
			$why  = $why ?? ( self::same( self::state_at( $full ), $file['was'] ) ? null : 'media:changed' );
			if ( null === $why ) {
				$calls->unlink( $full );
				$why = $calls->there( $full ) ? 'media:not_removed' : null;
			}
			$out[ $path ] = null === $why ? true : self::stays( $path, $why );
		}
		return $out;
	}

	/**
	 * An old size that stays where it is (retire()): nothing written.
	 *
	 * @param string $path The path below the uploads.
	 * @param string $why  Why, as the code names it.
	 * @return WP_Error
	 */
	private static function stays( $path, $why ) {
		/* translators: 1: the path of a file under the uploads, 2: why, as the code names it (media:named, media:changed, attachment:shared_path, the capabilities it lacks, media:not_removed). */
		return new WP_Error( 'ab_mcp_sync_media_stays', sprintf( __( 'The old size %1$s stays where it is and is not moved into the backup (%2$s: a post, a meta value, an option or another attachment of this site names it, or that was not ruled out in time; it changed since the plan; this account may no longer change the attachment; or it could not be removed). Check where it is still used before you remove it by hand.', 'alphabridge-mcp' ), $path, $why ), array( 'written' => false ) );
	}

	/**
	 * Right before a rename(), forward and on the way back: no other
	 * attachment of this site names the path (named_by(), read fresh, fail
	 * closed), so a file another attachment shows since the check of the set
	 * is never written over (Codex round over P1 and P2 of branch 9). An
	 * answer with data written false: nothing changed at the target.
	 *
	 * @param string $path    The path below the uploads.
	 * @param int    $live_id The attachment written.
	 * @return true|WP_Error
	 */
	private static function named_now( $path, $live_id ) {
		$named = self::calls()->named_by( array( (string) $path ), (int) $live_id );
		if ( null === $named ) {
			/* translators: %s: the path of a file under the uploads. */
			$why = AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', sprintf( __( 'The file lists of the other attachments of this site could not be read whole right before the file %s was to move, so it keeps its bytes and no further file of the attachment moves.', 'alphabridge-mcp' ), (string) $path ) );
		}
		foreach ( is_array( $named ) ? $named : array() as $ids ) {
			/* translators: 1: the path of a file under the uploads, 2: attachment id on this site. */
			$why = AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', sprintf( __( 'The attachment %2$d of this site names the file %1$s since the check of the set, so it keeps its bytes and no further file of the attachment moves.', 'alphabridge-mcp' ), (string) $path, (int) $ids[0] ) );
			break;
		}
		return isset( $why ) ? new WP_Error( $why->get_error_code(), $why->get_error_message(), array( 'written' => false ) + (array) $why->get_error_data() ) : true;
	}

	/**
	 * The note of the replacement (as the swap of code of AlphaBridge Pro notes it):
	 * written only after a rename() that moved the file (Codex round over P1
	 * and P2 of branch 9: a file that keeps its bytes keeps its undo points),
	 * under upload:<the key of the path> (AB_MCP_Sync_Media::fold(), the key
	 * under which an undo point of the file looks for it), read back past every
	 * cache, so an undo point of the file from before it is refused (by the
	 * undo of AlphaBridge Pro). Where it does not read back, the file has
	 * moved all the same: the answer says so, nothing further moves.
	 *
	 * @param string $path The path below the uploads.
	 * @return true|WP_Error
	 */
	private static function noted( $path ) {
		$key   = AB_MCP_Sync_Media::fold( $path );
		$since = AB_MCP_Sync_Run::now();
		self::calls()->replaced( $key, $since );
		$row  = self::calls()->option( AB_MCP_Update_Log::REPLACED );
		$read = is_array( $row ) && array_key_exists( 'value', $row ) && is_string( $row['value'] ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] ) : null;
		if ( is_array( $read ) && true === $read['ok'] && is_array( $read['value'] ) && ( $read['value'][ 'upload:' . $key ] ?? null ) === $since ) {
			return true;
		}
		/* translators: %s: the path of a file under the uploads. */
		return new WP_Error( 'ab_mcp_sync_media_note', sprintf( __( 'The file %s moved into its place, but the note that it is replaced (it tells an undo point of before from one of after) did not read back as written, so an undo point of the file from before may still be taken, and no further file of the attachment moves.', 'alphabridge-mcp' ), $path ) );
	}

	/**
	 * Back: the files the step replaced or was replacing put back from the
	 * backup, after the whole set is ready (back_ready()), one by one
	 * (back_one()); the first that fails stops the rest.
	 *
	 * @param array $in Input.
	 * @return true|WP_Error
	 */
	private static function back( array $in ) {
		$ready = self::back_ready( $in );
		if ( is_wp_error( $ready ) || array() === $ready ) {
			return array() === $ready ? true : $ready;
		}
		$step = self::calls()->step( (int) $in['run_id'], (int) $in['seq'] );
		$log  = array(
			'run_id' => (int) $in['run_id'],
			'seq'    => (int) $in['seq'],
			'parts'  => is_array( $step ) && is_array( $step['parts'] ?? null ) ? $step['parts'] : array(),
			'files'  => array_fill_keys( array_column( array_column( $ready, 'file' ), 'path' ), 'written' ),
			'kept'   => (string) $in['kept'],
		);
		$done = is_array( $step ) && 'begun' === ( $step['state'] ?? null ) ? self::logged( $log, (string) $ready[0]['file']['path'], 'written' ) : self::log_failed( (string) $ready[0]['file']['path'], $log['kept'] );
		foreach ( $ready as $k => $one ) {
			$done = true === $done ? self::back_one( $one, $log, (int) $in['live_id'] ) : $done;
			if ( true !== $done ) {
				self::unlaid( array_slice( $ready, $k ) );
				return $done;
			}
		}
		return true;
	}

	/**
	 * The whole set before the first file goes back: the files to put back
	 * (each with its target, the copy in the backup and a temporary file
	 * beside the target, checked, with the mode of the target), or why not;
	 * nothing is written over either way.
	 *
	 * @param array $in Input.
	 * @return array[]|WP_Error
	 */
	private static function back_ready( array $in ) {
		$calls = self::calls();
		$move  = array();
		foreach ( $in['files'] as $file ) {
			$full  = (string) $in['root'] . '/' . (string) $file['path'];
			$now   = self::state_at( $full );
			$state = (string) ( $file['state'] ?? '' );
			if ( in_array( $state, array( 'replaced', 'replacing', 'retired', 'retiring' ), true ) && self::left( $file, $full, $now ) ) {
				$move[] = array(
					'file' => $file,
					'full' => $full,
				);
			} elseif ( in_array( $state, array( 'replaced', 'retired' ), true ) || ! self::same( $now, $file['was'] ) ) {
				return self::back_changed( (string) $file['path'] );
			}
		}
		$named = $calls->named_by( array_values( array_unique( array_map( static fn( $file ) => (string) $file['path'], $in['files'] ) ) ), (int) $in['live_id'] );
		if ( null === $named ) {
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', __( 'The file lists of the other attachments of this site could not be read whole, so no file of the attachment is put back.', 'alphabridge-mcp' ) );
		}
		foreach ( $named as $path => $ids ) {
			/* translators: 1: the path of a file under the uploads, 2: attachment id on this site. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', sprintf( __( 'The attachment %2$d of this site names the file %1$s, which the step replaced, so no file of the attachment is put back.', 'alphabridge-mcp' ), (string) $path, (int) $ids[0] ) );
		}
		$dir = '/' === substr( $in['kept'], 0, 1 ) ? $in['kept'] : (string) ABSPATH . $in['kept'];
		foreach ( $move as $k => $one ) {
			$path = (string) $one['file']['path'];
			$copy = rtrim( $dir, '/' ) . '/' . basename( is_string( $one['file']['kept']['name'] ?? null ) ? $one['file']['kept']['name'] : $path );
			if ( ! self::same( self::state_at( $copy ), $one['file']['was'] ) ) {
				self::unlaid( $move );
				/* translators: %s: the path of a file under the uploads. */
				return new WP_Error( 'ab_mcp_sync_media_no_backup', sprintf( __( 'Not put back (media:no_backup): the copy of the file %s in the backup of the run does not read back as the file was before the run, so no file of the attachment is put back.', 'alphabridge-mcp' ), $path ) );
			}
			$temp = dirname( $one['full'] ) . '/.ab-mcp-replace-' . bin2hex( random_bytes( 8 ) );
			$laid = true === $calls->lay( $temp, $copy ) ? $calls->hash_file( $temp ) : false;
			$mode = $calls->perms( $one['full'] );
			$mode = false === $mode ? 0666 & ~umask() : $mode;
			$move[ $k ]['temp'] = $temp;
			if ( ! is_string( $laid ) || ! hash_equals( (string) $one['file']['was']['sha256'], $laid ) || true !== $calls->chmod( $temp, $mode & 0777 ) ) {
				self::unlaid( $move );
				/* translators: 1: the path of a file under the uploads, 2: the place of the backup of the run. */
				return new WP_Error( 'ab_mcp_sync_media_not_laid', sprintf( __( 'Not put back: the old version of the file %1$s could not be laid beside it and checked, so no file of the attachment is put back. This way back counts as taken: check that the folder of the file in the uploads is writable (SFTP), then put the old versions back by hand from the backup of the run (%2$s).', 'alphabridge-mcp' ), $path, (string) $in['kept'] ) );
			}
		}
		return $move;
	}

	/**
	 * One file back: the journal of the way back (backing), the target still
	 * the written version and no other attachment naming it right before
	 * rename() (named_now(): else as a no), rename(), read back as was, the
	 * journal back, the note of the replacement. Where the move does not
	 * happen, the file is written in the journal; where it does not read back
	 * after it, backing.
	 *
	 * @param array $one     The file, its target, its temporary file (back_ready()).
	 * @param array $log     The journal of the step of the way back.
	 * @param int   $live_id The attachment.
	 * @return true|WP_Error
	 */
	private static function back_one( array $one, array &$log, $live_id ) {
		$calls = self::calls();
		$path  = (string) $one['file']['path'];
		$done  = self::logged( $log, $path, 'backing' );
		$done  = true !== $done || self::left( $one['file'], $one['full'], self::state_at( $one['full'] ) ) ? $done : self::back_changed( $path );
		$done  = true === $done ? self::named_now( $path, $live_id ) : $done;
		if ( true === $done && true !== self::moved( $calls, $one ) ) {
			/* translators: %s: the path of a file under the uploads. */
			$done = ! empty( $one['file']['retire'] ) && $calls->there( $one['full'] ) ? self::back_changed( $path ) : new WP_Error( 'ab_mcp_sync_media_not_laid', sprintf( __( 'The old version of the file %s could not be moved into its place (rename() failed), so it stays as the run wrote it.', 'alphabridge-mcp' ), $path ) );
		}
		if ( true !== $done ) {
			$calls->unlink( $one['temp'] );
			self::logged( $log, $path, 'written' );
			return self::half_back( $log, $done );
		}
		if ( ! self::same( self::state_at( $one['full'] ), $one['file']['was'] ) ) {
			/* translators: %s: the path of a file under the uploads. */
			return self::half_back( $log, new WP_Error( 'ab_mcp_sync_media_unclear', sprintf( __( 'The old version of the file %s was moved into its place but does not read back as it was before the run, so which version lies there is not proved.', 'alphabridge-mcp' ), $path ) ) );
		}
		$saved = self::logged( $log, $path, 'back' );
		$done  = self::noted( $path );
		$done  = true === $saved ? $done : self::back_unlogged( $path, (string) $log['kept'], $done );
		return true === $done ? true : self::half_back( $log, $done );
	}

	/**
	 * The one move of a file back into its place (back_one()): an old size
	 * (retire) only into its place still empty (put_new(); Codex on F5, 4: a
	 * file that came there since the check is never written over), any other
	 * file over the version the step wrote (rename()).
	 *
	 * @param AB_MCP_Sync_Media_Replace_Calls $calls The calls.
	 * @param array                           $one   The file, its target, its temporary file.
	 * @return bool
	 */
	private static function moved( $calls, array $one ) {
		return empty( $one['file']['retire'] ) ? $calls->rename( $one['temp'], $one['full'] ) : $calls->put_new( $one['temp'], $one['full'] );
	}

	/**
	 * A file that went back and read back as before the run, whose state
	 * back the journal of the way back did not save (it names the file as
	 * backing; Codex round over branch 9): the file is named as back, the
	 * journal as not kept up, with a note of the replacement that did not
	 * read back after it.
	 *
	 * @param string        $path The file.
	 * @param string        $kept The place of the backup of the run.
	 * @param true|WP_Error $note noted() of the file.
	 * @return WP_Error
	 */
	private static function back_unlogged( $path, $kept, $note ) {
		/* translators: 1: the path of a file under the uploads, 2: the place of the backup of the run, 3: a further sentence on the note of the replacement, or nothing. */
		return new WP_Error( 'ab_mcp_sync_media_journal', trim( sprintf( __( 'The old version of the file %1$s is back in its place and reads as before the run, but the journal of the step of the way back could not be saved with that (it still names the file as backing), so no further file of the attachment is put back. This way back counts as taken: check that the database of this site accepts writes, then put the old versions of the other files back by hand from the backup of the run (%2$s). %3$s', 'alphabridge-mcp' ), $path, $kept, is_wp_error( $note ) ? $note->get_error_message() : '' ) ) );
	}

	/**
	 * Why the way back of the files stopped, with the files already back
	 * (none: only why).
	 *
	 * @param array    $log The journal of the step of the way back.
	 * @param WP_Error $why Why it stopped.
	 * @return WP_Error
	 */
	private static function half_back( array $log, WP_Error $why ) {
		$back = array_keys( $log['files'], 'back', true );
		if ( array() === $back ) {
			return $why;
		}
		/* translators: 1: why it stopped, one or more whole sentences, 2: paths of files under the uploads, separated by commas. */
		return new WP_Error( $why->get_error_code(), sprintf( __( '%1$s The way back of the files stopped there: the files %2$s lie as before the run, the others as the run wrote them (the journal of the step of the way back names each, back or written), and the attachment is put back only in part.', 'alphabridge-mcp' ), $why->get_error_message(), implode( ', ', $back ) ) );
	}

	/**
	 * The journal of the step of the way back with one file in a new state,
	 * saved (its other parts kept).
	 *
	 * @param array  $log   The journal: run_id, seq, parts, files (path => state).
	 * @param string $path  The file.
	 * @param string $state written, backing or back.
	 * @return true|WP_Error
	 */
	private static function logged( array &$log, $path, $state ) {
		$log['files'][ $path ] = $state;
		$parts                 = $log['parts'];
		$parts['files']        = array();
		foreach ( $log['files'] as $one => $now ) {
			$parts['files'][] = array(
				'path'  => (string) $one,
				'state' => $now,
			);
		}
		return true === self::calls()->journal( $log['run_id'], $log['seq'], $parts ) ? true : self::log_failed( $path, (string) $log['kept'] );
	}

	/**
	 * A journal of the way back that was not saved before the file went back.
	 *
	 * @param string $path The file it was saved for.
	 * @param string $kept The place of the backup of the run.
	 * @return WP_Error
	 */
	private static function log_failed( $path, $kept ) {
		/* translators: 1: the path of a file under the uploads, 2: the place of the backup of the run. */
		return new WP_Error( 'ab_mcp_sync_media_journal', sprintf( __( 'The journal of the step of the way back could not be saved at the file %1$s, so it and the files after it are not put back. This way back counts as taken: check that the database of this site accepts writes, then put the old versions of those files back by hand from the backup of the run (%2$s).', 'alphabridge-mcp' ), $path, $kept ) );
	}

	/**
	 * Remove the temporary files of files that did not go back.
	 *
	 * @param array[] $move The files (back_ready()).
	 */
	private static function unlaid( array $move ) {
		foreach ( $move as $one ) {
			if ( isset( $one['temp'] ) ) {
				self::calls()->unlink( (string) $one['temp'] );
			}
		}
	}

	/**
	 * What lies at a path: the SHA-256 and the size of a plain file, else
	 * null (absent, another kind, not read).
	 *
	 * @param string $full The path.
	 * @return array{sha256:string,size:int}|null
	 */
	private static function state_at( $full ) {
		$calls = self::calls();
		$sha   = true === $calls->plain( $full ) ? $calls->hash_file( $full ) : false;
		$size  = is_string( $sha ) ? $calls->size( $full ) : false;
		return is_string( $sha ) && is_int( $size ) ? array(
			'sha256' => $sha,
			'size'   => $size,
		) : null;
	}

	/**
	 * Whether what lies at a path is a version (SHA-256 and size).
	 *
	 * @param array|null $now What lies there (state_at()).
	 * @param mixed      $as  The version.
	 * @return bool
	 */
	private static function same( $now, $as ) {
		return is_array( $now ) && is_array( $as ) && isset( $as['sha256'], $as['size'] ) && hash_equals( (string) $as['sha256'], $now['sha256'] ) && (int) $as['size'] === $now['size'];
	}

	/**
	 * Whether what lies at the target of a file of the journal is the
	 * version the step wrote there (sha256 and size of the entry).
	 *
	 * @param array      $file The entry.
	 * @param array|null $now  What lies there (state_at()).
	 * @return bool
	 */
	private static function is_written( array $file, $now ) {
		return self::same(
			$now,
			array(
				'sha256' => $file['sha256'] ?? null,
				'size'   => $file['size'] ?? null,
			)
		);
	}

	/**
	 * Whether what lies at the target of a file of the journal is what the
	 * step left there: the version it wrote (is_written()), or for an old
	 * size it moved into the backup (retire, Z8b limit 9) nothing at all,
	 * its place empty.
	 *
	 * @param array      $file The entry.
	 * @param string     $full The target.
	 * @param array|null $now  What lies there (state_at()).
	 * @return bool
	 */
	private static function left( array $file, $full, $now ) {
		return empty( $file['retire'] ) ? self::is_written( $file, $now ) : ! self::calls()->there( $full );
	}

	/**
	 * A file of the set that is not what the journal says the step left
	 * there (another hand changed it since).
	 *
	 * @param string $path The path below the uploads.
	 * @return WP_Error
	 */
	private static function back_changed( $path ) {
		/* translators: %s: the path of a file under the uploads. */
		return new WP_Error( 'ab_mcp_sync_media_changed', sprintf( __( 'Not put back (media:changed): the file %s of this site is not the version the step left there (another hand changed it since), so it keeps its bytes and no further file of the attachment is put back.', 'alphabridge-mcp' ), $path ) );
	}

	/**
	 * A file that changed since the step read it.
	 *
	 * @param string $path The path below the uploads.
	 * @return WP_Error
	 */
	private static function changed( $path ) {
		/* translators: %s: the path of a file under the uploads. */
		return new WP_Error( 'ab_mcp_sync_media_changed', sprintf( __( 'Not written (media:changed): the file %s of this site changed since the step read it, so it keeps its bytes and no further file of the attachment is replaced. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $path ), array( 'written' => false ) );
	}

	/**
	 * A file whose new version could not be laid beside it and moved.
	 *
	 * @param string $path The path below the uploads.
	 * @return WP_Error
	 */
	private static function not_laid( $path ) {
		/* translators: %s: the path of a file under the uploads. */
		return new WP_Error( 'ab_mcp_sync_media_not_laid', sprintf( __( 'Not written: the new version of the file %s could not be laid beside it, checked and moved into its place, so it keeps its bytes and no further file of the attachment is replaced. Check that the folder of the file in the uploads is writable (SFTP), then plan again.', 'alphabridge-mcp' ), $path ), array( 'written' => false ) );
	}

	/**
	 * An old file that did not go into the protected store.
	 *
	 * @param string $path The path below the uploads.
	 * @param string $why  Why, one or more whole sentences.
	 * @return WP_Error
	 */
	private static function no_backup( $path, $why ) {
		/* translators: 1: the path of a file under the uploads, 2: why, one or more whole sentences. */
		return new WP_Error( 'ab_mcp_sync_media_no_backup', sprintf( __( 'Not written (media:no_backup): the old version of the file %1$s could not be put into the protected store (%2$s), so no file of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.', 'alphabridge-mcp' ), $path, $why ), array( 'written' => false ) );
	}

	/**
	 * A folder as a person finds it: relative to the folder of WordPress
	 * where it lies there, else absolute.
	 *
	 * @param string $dir Folder.
	 * @return string
	 */
	private static function shown( $dir ) {
		return 0 === strpos( $dir, (string) ABSPATH ) ? substr( $dir, strlen( (string) ABSPATH ) ) : $dir;
	}
}

/**
 * The calls of the replacer to the outside (the seam): the protected store,
 * the lists of the attachments, the files below the uploads and the note of
 * the replacement.
 */
final class AB_MCP_Sync_Media_Replace_Calls {

	/**
	 * The attachments other than one whose lists name any of these paths.
	 *
	 * @param string[] $paths  Paths below the uploads.
	 * @param int      $except The attachment written.
	 * @return array<string,int[]>|null
	 */
	public function named_by( array $paths, $except ) {
		return AB_MCP_Sync_Media::named_by( $paths, (int) $except, AB_MCP_Sync_Media_Replace::ATTACHED_MAX );
	}

	/**
	 * The paths whose file name a row of this site holds (Z8b limit 9).
	 *
	 * @param string[] $paths  Paths below the uploads.
	 * @param int      $except The attachment written.
	 * @return string[]|null
	 */
	public function named_in_rows( array $paths, $except ) {
		return AB_MCP_Sync_Media::named_in_rows( $paths, array( (int) $except ), AB_MCP_Sync_Media::ROWS_SECONDS );
	}

	/**
	 * Whether anything lies at a path (a file, a folder, a link).
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function there( $path ) {
		clearstatcache( true, $path );
		return file_exists( $path ) || is_link( $path );
	}

	/**
	 * Whether the area backups of the protected store reads (its groups).
	 *
	 * @return array|WP_Error
	 */
	public function store() {
		return AB_MCP_Protected_Store::groups( 'backups' );
	}

	/**
	 * The group of a step in the area backups.
	 *
	 * @param int $run_id Run.
	 * @param int $seq    Step.
	 * @return string|WP_Error
	 */
	public function group( $run_id, $seq ) {
		return AB_MCP_Protected_Store::open(
			'backups',
			array(
				'run_id' => (int) $run_id,
				'label'  => AB_MCP_Sync_Media_Replace::LABEL . (int) $run_id . '-' . (int) $seq,
			)
		);
	}

	/**
	 * A copy of a file into the group (put_tree(), the file its own source).
	 *
	 * @param string $gid  Group.
	 * @param string $name The name of the file.
	 * @param string $full The file.
	 * @return array|WP_Error
	 */
	public function backup( $gid, $name, $full ) {
		return AB_MCP_Protected_Store::put_tree( 'backups', $gid, $name, $full, $full );
	}

	/**
	 * The SHA-256 of a file.
	 *
	 * @param string $path File.
	 * @return string|false
	 */
	public function hash_file( $path ) {
		return @hash_file( 'sha256', $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
	}

	/**
	 * The size of a file, read fresh.
	 *
	 * @param string $path File.
	 * @return int|false
	 */
	public function size( $path ) {
		clearstatcache( true, $path );
		$size = @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
		return false === $size ? false : (int) $size;
	}

	/**
	 * Whether a path is a plain file (not a link, not a folder), read fresh.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function plain( $path ) {
		clearstatcache( true, $path );
		$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
		return is_array( $stat ) && 0100000 === ( (int) $stat['mode'] & 0170000 );
	}

	/**
	 * The rights bits of a file.
	 *
	 * @param string $path File.
	 * @return int|false
	 */
	public function perms( $path ) {
		clearstatcache( true, $path );
		$perms = @fileperms( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
		return false === $perms ? false : ( (int) $perms & 07777 );
	}

	/**
	 * A new file made exclusively with the bytes of another.
	 *
	 * @param string $path The new file.
	 * @param string $from The file to copy.
	 * @return bool
	 */
	public function lay( $path, $from ) {
		$in = @fopen( $from, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a failed open is answered.
		if ( false === $in ) {
			return false;
		}
		$out = @fopen( $path, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- exclusive, a taken path is answered.
		if ( false === $out ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false;
		}
		$copied = stream_copy_to_stream( $in, $out );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return fclose( $out ) && false !== $copied; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Set the rights of a file.
	 *
	 * @param string $path File.
	 * @param int    $mode Rights.
	 * @return bool
	 */
	public function chmod( $path, $mode ) {
		return @chmod( $path, $mode ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- rights not set are answered.
	}

	/**
	 * Move a file over another (the one rename() of the replacement).
	 *
	 * @param string $from The temporary file.
	 * @param string $to   The target.
	 * @return bool
	 */
	public function rename( $from, $to ) {
		return @rename( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- a failed move is answered.
	}

	/**
	 * Move a file into a place that must be empty (an old size on the way
	 * back; Codex on F5, 4): link() makes the target only where nothing lies
	 * there, then the temporary file goes; where link() is not there or not
	 * possible, the bytes go into a file made exclusively (lay()). Never over
	 * a file.
	 *
	 * @param string $from The temporary file.
	 * @param string $to   The target.
	 * @return bool
	 */
	public function put_new( $from, $to ) {
		$laid = function_exists( 'link' ) && @link( $from, $to ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a taken place is answered.
		$laid = $laid || ( ! $this->there( $to ) && $this->lay( $to, $from ) );
		if ( $laid ) {
			$this->unlink( $from );
		}
		return $laid;
	}

	/**
	 * Remove the temporary file of a replacement that did not happen.
	 *
	 * @param string $path The temporary file.
	 * @return bool
	 */
	public function unlink( $path ) {
		return file_exists( $path ) && @unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- a file not removed is answered.
	}

	/**
	 * The note of the replacement of a file of the uploads.
	 *
	 * @param string $key   The key of its path (AB_MCP_Sync_Media::fold()).
	 * @param int    $since When.
	 */
	public function replaced( $key, $since ) {
		AB_MCP_Update_Log::mark_replaced( 'upload', $key, $since );
	}

	/**
	 * A step of a run as it is stored now.
	 *
	 * @param int $run_id Run.
	 * @param int $seq    Step.
	 * @return array|null|WP_Error
	 */
	public function step( $run_id, $seq ) {
		return AB_MCP_Sync_Run::step( (int) $run_id, (int) $seq );
	}

	/**
	 * The journal of a step of the way back, written while it is begun.
	 *
	 * @param int   $run_id Run.
	 * @param int   $seq    Step.
	 * @param array $parts  The journal.
	 * @return true|WP_Error
	 */
	public function journal( $run_id, $seq, array $parts ) {
		return AB_MCP_Sync_Run::update_step( (int) $run_id, (int) $seq, array( 'parts' => $parts ), 'begun' );
	}

	/**
	 * A stored option row as it is now, past every cache and filter.
	 *
	 * @param string $name Option.
	 * @return array|false|null
	 */
	public function option( $name ) {
		return AB_MCP_Sync_Rows::option( (string) $name );
	}
}
