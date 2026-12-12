<?php
/**
 * The manifest of a unit of code or files (Z8b, decision E1 of the plan of
 * 11.11.2026; branch 2): which files a unit holds, each by its relative
 * path, its size and its SHA-256, and the hash of the unit over all of them.
 *
 * UNITS (E1): a folder of a plugin, a plugin of one file, a folder of a theme
 * (the standard root only), a file or a folder at the top of the must-use
 * folder, a language file, a file of the fonts, a file of the uploads
 * outside the file lists of the attachments. AB_MCP_Sync_Env finds them and
 * reads them one by one, each whole within one call, over the parts of the
 * series of the environment; this class reads one, told its kind.
 *
 * FORMAT ab-files/1: each file of the unit with its path relative to the
 * folder of the unit (a unit of one file: its own name), its size and its
 * SHA-256, sorted by strcmp() of the path, encoded with
 * AB_MCP_Sync_Canon::encode() together with the form of the unit (file or
 * folder: a file and a folder holding a file of the same name and bytes
 * are never the same unit) and the name of the format; the hash of the
 * unit is the SHA-256 of that text. The time a file was changed (mtime)
 * stands beside it and never counts for equality (Z1).
 *
 * THE ONE PLACE (plan 3.1, Z1 and Z2): unit() is the only function that
 * gives the hash of a unit. It gives one only where it listed and hashed
 * every file of the unit in this very call and found nothing a manifest
 * cannot hold: a folder .git, .svn or .hg anywhere in it (the folder of the
 * unit itself included), a symbolic link (the unit itself included) or
 * anything that is no regular file locks the unit (code:live_extra on the
 * production site, code:link on the staging site), and it has no hash. A
 * theme outside the folder of the themes (a further root of themes,
 * register_theme_directory()) is locked as such (code:theme_root, E2) and
 * not read: unit() is told the kind and the folder the unit lies in, and
 * takes a theme only from the standard root (theme_root()). There is no list of names left out within a
 * unit: what a plugin writes into its own folder is part of it. A folder
 * or file that cannot be read, a file that changes while it is read (its
 * size, time or identity differ before and after, or fewer bytes came than
 * it has), a folder or file of the unit that is added, removed or replaced
 * before the reading of the unit ends (every folder listed again, every
 * file asked again at its path, still()), a unit with more files and
 * folders than MAX_FILES or one that does not fit into the time of a whole
 * call (asked before each folder and file and within each file) leave it
 * without a hash, with why: not compared (fail closed). Nothing is kept between two readings: every
 * reading hashes every byte anew.
 *
 * THE CALLS TO THE OUTSIDE (plan 8.3, branch 2: reading and hashing files
 * and folders) go through AB_MCP_Sync_File_Manifest_Calls, held by the seam
 * of this class; only the tests put another object there (Z8b branch 1,
 * the seam helper of the integration suite). No filter and no option
 * reaches this class.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-deadline.php';

/**
 * The calls of the manifest to the file system: the real ones.
 */
final class AB_MCP_Sync_File_Manifest_Calls {

	/**
	 * The names in a folder.
	 *
	 * @param string $dir Folder.
	 * @return string[]|false
	 */
	public function names( $dir ) {
		$names = @scandir( (string) $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that cannot be read leaves its unit without a hash.
		return is_array( $names ) ? $names : false;
	}

	/**
	 * What lstat() says of a path (a link is not followed).
	 *
	 * @param string $path Path.
	 * @return array|false
	 */
	public function lstat( $path ) {
		clearstatcache( true, (string) $path );
		$stat = @lstat( (string) $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- gone or not readable: no hash.
		return is_array( $stat ) ? $stat : false;
	}

	/**
	 * Open a file to read it.
	 *
	 * @param string $path File.
	 * @return resource|false
	 */
	public function open( $path ) {
		return @fopen( (string) $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read in parts to hash it.
	}

	/**
	 * What fstat() says of an open file.
	 *
	 * @param resource $handle File.
	 * @return array|false
	 */
	public function fstat( $handle ) {
		$stat = @fstat( $handle ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_array( $stat ) ? $stat : false;
	}

	/**
	 * The next bytes of an open file.
	 *
	 * @param resource $handle File.
	 * @param int      $length Bytes at most.
	 * @return string|false '' at its end.
	 */
	public function read( $handle, $length ) {
		if ( feof( $handle ) ) {
			return '';
		}
		return @fread( $handle, (int) $length ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fread -- read in parts to hash it.
	}

	/**
	 * The folder of the themes (the standard root of themes, never a further
	 * one), as WordPress names it without a filter; null without one.
	 *
	 * @return string|null
	 */
	public function theme_root() {
		return defined( 'WP_CONTENT_DIR' ) ? rtrim( (string) WP_CONTENT_DIR, '/' ) . '/themes' : null;
	}

	/**
	 * Files of one unit at most (the memory of one call holds them).
	 *
	 * @return int
	 */
	public function limit() {
		return AB_MCP_Sync_File_Manifest::MAX_FILES;
	}

	/**
	 * Close a file.
	 *
	 * @param resource $handle File.
	 */
	public function close( $handle ) {
		@fclose( $handle ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}
}

/**
 * Class AB_MCP_Sync_File_Manifest
 */
final class AB_MCP_Sync_File_Manifest {

	/** The format of a manifest. */
	const FORMAT = 'ab-files/1';

	/** Folders of version control: anywhere in a unit, they lock it. */
	const VCS = array( '.git', '.svn', '.hg' );

	/** What says a file is the same before, while and after it is read (lstat() of the path, fstat() of the handle). */
	const IDENTITY = array( 'dev', 'ino', 'size', 'mtime', 'ctime' );

	/** Bytes read at a time while a file is hashed. */
	const CHUNK = 1048576;

	/** Files and folders of one unit at most (each entry walked); a unit with more has no hash (too_many). */
	const MAX_FILES = 100000;

	/** Why a unit has no hash. */
	const WHY = array( 'unreadable', 'changed', 'too_large', 'too_many', 'link', 'vcs', 'nonfile', 'theme_root' );

	/** The lock of a theme outside the folder of the themes (E2): never read, never taken over. */
	const THEME_ROOT_LOCK = 'code:theme_root';

	/** What locks a unit, by the side that read it (E1). */
	const LOCK_BY_SIDE = array(
		'live'    => 'code:live_extra',
		'staging' => 'code:link',
	);

	/** The calls to the outside (the seam); only the tests put another object here. */
	private static $naht_sync_file_manifest = null;

	/**
	 * The calls object: the stand-in of a test, else the real calls.
	 *
	 * @return AB_MCP_Sync_File_Manifest_Calls
	 */
	private static function calls() {
		return self::$naht_sync_file_manifest ?? new AB_MCP_Sync_File_Manifest_Calls();
	}

	/**
	 * Back to the real calls.
	 */
	public static function forget() {
		self::$naht_sync_file_manifest = null;
	}

	/**
	 * The folder of the themes: the one root a theme is read from (E2); null
	 * where WordPress names none.
	 *
	 * @return string|null
	 */
	public static function theme_root() {
		$root = self::calls()->theme_root();
		return is_string( $root ) && '' !== $root ? $root : null;
	}

	/**
	 * Read one unit whole: list and hash every file of it, as ab-files/1.
	 * The one place that gives the hash of a unit (Z1, Z2). The promise «no
	 * hash past the time of the call» is enforced where the hash is given:
	 * whole() asks due() once more after the sorting and the hashing, right
	 * before it sets complete and the hash; the other calls of due() only
	 * end a reading early.
	 *
	 * With the deadline of the reading of its caller ($budget, an
	 * AB_MCP_Sync_Deadline; R12 of Z8b branch 5, the tree of a stage read
	 * by the swap) the unit is read until the earlier of it and $deadline:
	 * that deadline is asked before each step of the reading (left(): the
	 * unit and each folder asked or listed, each file opened, asked and read
	 * part by part up to its end, each folder and path of still(), each
	 * entry of the text of the manifest and each element of its canonical
	 * form, AB_MCP_Sync_Canon::encode()) and, first, wherever the time of
	 * the call is asked (due()), also right before the hash is given. Once
	 * it is over, no further step begins: the unit is stopped (no hash, no
	 * entries), whatever $first says, and the caller answers with the stop
	 * of its deadline (AB_MCP_Sync_Deadline::stop()), never as a unit too
	 * large, changed or unreadable. Without it (null) the reading is as it
	 * was. A sort, a hash, one call to the file system and one encoding of
	 * JSON are single calls (named limits of the deadline).
	 *
	 * @param string     $base     The folder the unit lies in (a root).
	 * @param string     $name     The unit, relative to $base.
	 * @param string     $side     live (this is the production site) or staging.
	 * @param float      $deadline Until when (seconds, the clock of AB_MCP_Sync_Env).
	 * @param bool       $first    The unit had a whole call to itself: where it
	 *                             does not end in time it is too_large, else it
	 *                             stops and a later call reads it anew.
	 * @param string     $kind     Its kind (AB_MCP_Sync_Env::UNITS): a theme is
	 *                             read only from the folder of the themes.
	 * @param mixed|null $budget   Null, or the deadline of the reading of the
	 *                             caller (AB_MCP_Sync_Deadline::at()).
	 * @return array{form:string,complete:bool,stopped:bool,cause:string|null,lock:string|null,hash:string|null,files:int,bytes:int,entries:array[]}
	 *               entries: [path, size, sha256, mtime] by strcmp() of the path.
	 */
	public static function unit( $base, $name, $side, $deadline, $first, $kind, $budget = null ) {
		$read = self::whole( $base, $name, $side, $deadline, $first, $kind, $budget );
		unset( $read['walked'], $read['dirs'], $read['stats'], $read['budget'] );
		return $read;
	}

	/**
	 * unit(), with what it keeps while it reads: the entries walked, the
	 * names of each folder as listed, the identity of each file as hashed,
	 * and the deadline of the caller (budget, left()).
	 *
	 * @param string     $base     See unit().
	 * @param string     $name     See unit().
	 * @param string     $side     See unit().
	 * @param float      $deadline See unit().
	 * @param bool       $first    See unit().
	 * @param string     $kind     See unit().
	 * @param mixed|null $budget   See unit().
	 * @return array
	 */
	private static function whole( $base, $name, $side, $deadline, $first, $kind, $budget ) {
		$acc = array(
			'form'     => 'other',
			'complete' => false,
			'stopped'  => false,
			'cause'    => null,
			'lock'     => null,
			'hash'     => null,
			'files'    => 0,
			'bytes'    => 0,
			'entries'  => array(),
			'walked'   => 0,
			'dirs'     => array(),
			'stats'    => array(),
			'budget'   => $budget,
		);
		$path = rtrim( (string) $base, '/' ) . '/' . (string) $name;
		try {
			// A theme outside the folder of the themes: locked, not read (E2).
			if ( 'theme' === $kind && ( null === self::theme_root() || rtrim( (string) $base, '/' ) !== rtrim( (string) self::theme_root(), '/' ) ) ) {
				$acc['lock']     = self::THEME_ROOT_LOCK;
				$acc['cause']    = 'theme_root';
				$acc['complete'] = true;
				return $acc;
			}
			// A name with folders above it (a language file, a file of the
			// uploads, Z8b branch 7): each of them a folder and none a link,
			// as lstat() of the whole path follows a link above it; a link
			// on the way locks the unit, nothing behind it is read (Codex
			// HOCH 2 of branch 7, Fable M4).
			$way = rtrim( (string) $base, '/' );
			foreach ( array_slice( explode( '/', (string) $name ), 0, -1 ) as $part ) {
				if ( ! self::left( $acc ) ) {
					return $acc;
				}
				$way .= '/' . $part;
				$up   = self::calls()->lstat( $way );
				if ( false === $up ) {
					return self::ended( $acc, 'unreadable' );
				}
				if ( 0120000 === ( (int) $up['mode'] & 0170000 ) ) {
					self::locked( $acc, $side, 'link' );
					return $acc;
				}
				if ( 0040000 !== ( (int) $up['mode'] & 0170000 ) ) {
					return self::ended( $acc, 'unreadable' );
				}
			}
			if ( ! self::left( $acc ) ) {
				return $acc;
			}
			$stat = self::calls()->lstat( $path );
			if ( false === $stat ) {
				return self::ended( $acc, 'unreadable' );
			}
			$type = (int) $stat['mode'] & 0170000;
			if ( 0040000 === $type ) {
				$acc['form'] = 'folder';
				// The folder of the unit itself one of version control (a
				// folder .git at the top of the must-use folder): locked.
				$went = in_array( basename( (string) $name ), self::VCS, true ) ? self::locked( $acc, $side, 'vcs' ) : self::folder( $path, '', $side, (float) $deadline, (bool) $first, $acc );
			} elseif ( 0100000 === $type ) {
				$acc['form'] = 'file';
				$went        = self::file( $path, basename( (string) $name ), $stat, (float) $deadline, (bool) $first, $acc );
			} else {
				$went = self::locked( $acc, $side, 0120000 === $type ? 'link' : 'nonfile' );
			}
		} catch ( Throwable $e ) {
			// A call to the file system that throws: nothing of the unit is
			// known for sure (fail closed).
			return self::ended( $acc, 'unreadable' );
		}
		if ( 'done' !== $went ) {
			return $acc;
		}
		// Nothing added, removed or replaced while the unit was read, within
		// the time of the call; a call that throws here is no answer either
		// (fail closed).
		try {
			$went = self::still( $acc, (float) $deadline, (bool) $first );
		} catch ( Throwable $e ) {
			return self::ended( $acc, 'unreadable' );
		}
		if ( 'done' !== $went ) {
			return $acc;
		}
		usort(
			$acc['entries'],
			static function ( $a, $b ) {
				return strcmp( $a[0], $b[0] );
			}
		);
		$text = self::text( $acc['entries'], $acc['form'], $acc['budget'] );
		if ( null !== AB_MCP_Sync_Deadline::stop( $acc['budget'] ) ) {
			// The text stopped at the deadline of the caller: no text was
			// made, so no hash; never unreadable.
			self::late( $acc, false );
			return $acc;
		}
		if ( '' === $text ) {
			return self::ended( $acc, 'unreadable' );
		}
		$hash = hash( 'sha256', $text );
		// No hash past the time of the call, asked here last, at the one
		// place that gives the hash: after the sorting and the hashing, so
		// that neither of them opens the gap again (Behebung 6).
		if ( self::due( $acc, $deadline, $first ) ) {
			return $acc;
		}
		$acc['complete'] = true;
		$acc['hash']     = $hash;
		return $acc;
	}

	/**
	 * The text of a manifest: the format, the form of the unit (file or
	 * folder) and each file with its path, size and SHA-256 (no mtime), by
	 * strcmp() of the path, in the one spelling of AB_MCP_Sync_Canon::encode().
	 *
	 * With the deadline of a reading (R12 of Z8b branch 5; unit()) each
	 * entry is taken over, and each element of the form encoded, only while
	 * it is not over; once it is, the text is '' and the caller passes the
	 * stop on (AB_MCP_Sync_Deadline::stop()).
	 *
	 * @param array[]    $entries [path, size, sha256, mtime], sorted.
	 * @param string     $form    file or folder: the form of the unit (GitHub-
	 *                            Codex on 7d0aeea: a file loader.php and a folder
	 *                            loader.php/ holding the same loader.php are two).
	 * @param mixed|null $budget  Null, or the deadline of the reading (AB_MCP_Sync_Deadline::at()).
	 * @return string '' where it cannot be written.
	 */
	public static function text( array $entries, $form, $budget = null ) {
		$files = array();
		foreach ( $entries as $entry ) {
			if ( true !== AB_MCP_Sync_Deadline::left( $budget ) ) {
				return '';
			}
			$files[] = array( (string) $entry[0], (int) $entry[1], (string) $entry[2] );
		}
		return AB_MCP_Sync_Canon::encode(
			array(
				'files'  => $files,
				'form'   => (string) $form,
				'format' => self::FORMAT,
			),
			$budget
		);
	}

	/**
	 * The paths in which two manifests differ: only on one side, or on both
	 * with another size or SHA-256 (never by mtime). Each list by strcmp().
	 *
	 * @param array[] $staging Entries of the staging side.
	 * @param array[] $live    Entries of this side.
	 * @return array{only_staging:string[],only_live:string[],differs:string[]}
	 */
	public static function paths( array $staging, array $live ) {
		$s = array();
		foreach ( $staging as $entry ) {
			$s[ (string) $entry[0] ] = array( (int) $entry[1], (string) $entry[2] );
		}
		$l = array();
		foreach ( $live as $entry ) {
			$l[ (string) $entry[0] ] = array( (int) $entry[1], (string) $entry[2] );
		}
		$out = array(
			'only_staging' => array(),
			'only_live'    => array(),
			'differs'      => array(),
		);
		foreach ( $s as $path => $one ) {
			if ( ! isset( $l[ $path ] ) ) {
				$out['only_staging'][] = (string) $path;
			} elseif ( $l[ $path ] !== $one ) {
				$out['differs'][] = (string) $path;
			}
		}
		foreach ( array_keys( $l ) as $path ) {
			if ( ! isset( $s[ $path ] ) ) {
				$out['only_live'][] = (string) $path;
			}
		}
		foreach ( $out as $key => $list ) {
			usort( $list, 'strcmp' );
			$out[ $key ] = $list;
		}
		return $out;
	}

	/* ------------------------------------------------------------ private */

	/**
	 * One folder of a unit, depth first; its files into $acc. The deadline
	 * of the caller (left()) also before the folder is listed.
	 *
	 * @param string $dir      The folder.
	 * @param string $rel      Its path in the unit ('' the unit).
	 * @param string $side     live or staging.
	 * @param float  $deadline Until when.
	 * @param bool   $first    See unit().
	 * @param array  $acc      The reading so far.
	 * @return string done, or ended ($acc says why; also where the deadline
	 *                of the caller is over, left() or due(): $acc stopped, and
	 *                the caller asks AB_MCP_Sync_Deadline::stop()).
	 */
	private static function folder( $dir, $rel, $side, $deadline, $first, array &$acc ) {
		if ( ! self::left( $acc ) ) {
			return 'ended';
		}
		$names = self::calls()->names( $dir );
		if ( false === $names ) {
			return self::end( $acc, 'unreadable' );
		}
		$names = array_values( array_diff( array_map( 'strval', $names ), array( '.', '..' ) ) );
		usort( $names, 'strcmp' );
		$acc['dirs'][ $dir ] = $names;
		foreach ( $names as $name ) {
			// The time of the call, before each entry (also an empty folder).
			if ( self::due( $acc, $deadline, $first ) ) {
				return 'ended';
			}
			$path = $dir . '/' . $name;
			$in   = '' === $rel ? $name : $rel . '/' . $name;
			$stat = self::calls()->lstat( $path );
			if ( false === $stat ) {
				// Gone since the folder was listed, or not readable.
				return self::end( $acc, 'unreadable' );
			}
			$type = (int) $stat['mode'] & 0170000;
			if ( 0120000 === $type ) {
				return self::locked( $acc, $side, 'link' );
			}
			if ( 0040000 === $type ) {
				if ( in_array( $name, self::VCS, true ) ) {
					return self::locked( $acc, $side, 'vcs' );
				}
				if ( ++$acc['walked'] > (int) self::calls()->limit() ) {
					return self::end( $acc, 'too_many' );
				}
				$went = self::folder( $path, $in, $side, $deadline, $first, $acc );
				if ( 'done' !== $went ) {
					return $went;
				}
				continue;
			}
			if ( 0100000 !== $type ) {
				return self::locked( $acc, $side, 'nonfile' );
			}
			$went = self::file( $path, $in, $stat, $deadline, $first, $acc );
			if ( 'done' !== $went ) {
				return $went;
			}
		}
		return 'done';
	}

	/**
	 * One regular file of a unit: hashed in parts from one open handle. The
	 * bytes hashed are those of the file the path names from before it is
	 * opened until the unit is read whole: lstat() of the path before,
	 * fstat() of the handle before and after the reading, and lstat() of the
	 * path again once every entry of the unit is read (still()), all the same
	 * in device, inode, size, mtime and ctime (IDENTITY), and as many bytes
	 * read as the size says; else it changed (Z1). So a file replaced at its
	 * path before it is opened or after (also by a rename over it, also
	 * where the file system gives the new file the inode of the old one), or
	 * written while it is read, gives no hash, on every file system the
	 * same. The time of the call is asked before the file is opened (also
	 * one of 0 bytes) and after each part read that is not its last; each
	 * file counts towards MAX_FILES. The deadline of the caller (left(),
	 * R12) also before the file is asked (fstat()) before and after its
	 * reading and before each read, the first one and the one that finds
	 * its end included (after a part with more to come it is asked twice
	 * in a row, by due() and before the read: the check of the time of the
	 * call stays as it is).
	 *
	 * @param string $path     The file.
	 * @param string $rel      Its path in the unit.
	 * @param array  $stat     What lstat() said of it.
	 * @param float  $deadline Until when.
	 * @param bool   $first    See unit().
	 * @param array  $acc      The reading so far.
	 * @return string done, or ended (also where the deadline of the caller is
	 *                over, left() or due(): $acc stopped, its handle closed,
	 *                and the caller asks AB_MCP_Sync_Deadline::stop()).
	 */
	private static function file( $path, $rel, array $stat, $deadline, $first, array &$acc ) {
		$calls = self::calls();
		if ( self::due( $acc, $deadline, $first ) ) {
			return 'ended';
		}
		if ( ++$acc['walked'] > (int) $calls->limit() ) {
			return self::end( $acc, 'too_many' );
		}
		$handle = $calls->open( $path );
		if ( false === $handle || null === $handle ) {
			return self::end( $acc, 'unreadable' );
		}
		if ( ! self::left( $acc ) ) {
			$calls->close( $handle );
			return 'ended';
		}
		$before = $calls->fstat( $handle );
		if ( false === $before || ! self::same( $stat, $before ) ) {
			$calls->close( $handle );
			return self::end( $acc, false === $before ? 'unreadable' : 'changed' );
		}
		$ctx  = hash_init( 'sha256' );
		$read = 0;
		while ( true ) {
			if ( ! self::left( $acc ) ) {
				$calls->close( $handle );
				return 'ended';
			}
			$bytes = $calls->read( $handle, self::CHUNK );
			if ( false === $bytes ) {
				$calls->close( $handle );
				return self::end( $acc, 'unreadable' );
			}
			if ( '' === $bytes ) {
				break;
			}
			hash_update( $ctx, $bytes );
			$read += strlen( $bytes );
			// More bytes than the file had when it was opened: it grows while
			// it is read, changed at once (its size must stay the same); no
			// reading on to its end (GitHub-Codex on e9db02d).
			if ( $read > (int) $before['size'] ) {
				$calls->close( $handle );
				return self::end( $acc, 'changed' );
			}
			// After each part with more to come; after the last one the final
			// check asks (still()), so the clock is not asked twice for it.
			if ( $read < (int) $before['size'] && self::due( $acc, $deadline, $first ) ) {
				$calls->close( $handle );
				return 'ended';
			}
		}
		if ( ! self::left( $acc ) ) {
			$calls->close( $handle );
			return 'ended';
		}
		$after = $calls->fstat( $handle );
		$calls->close( $handle );
		if ( false === $after ) {
			return self::end( $acc, 'unreadable' );
		}
		// The same bytes from its start to its end, while nothing wrote it;
		// whether the path still names it is asked once the unit is read
		// (still()).
		if ( $read !== (int) $before['size'] || ! self::same( $before, $after ) ) {
			return self::end( $acc, 'changed' );
		}
		$acc['stats'][ $path ] = $before;
		$acc['entries'][]      = array( (string) $rel, $read, hash_final( $ctx ), (int) $before['mtime'] );
		++$acc['files'];
		$acc['bytes'] += $read;
		return 'done';
	}

	/**
	 * Whether the unit is still as it was read, once every entry of it is
	 * read: each folder lists the same names again (none added or removed
	 * since), and each file at its path is the one hashed (IDENTITY; none
	 * replaced, written or removed since); else changed, or unreadable where
	 * a folder cannot be listed again. The time of the call is asked before
	 * each folder is listed again and before each path is asked again
	 * (due(), as while the unit is walked).
	 *
	 * @param array $acc      The reading.
	 * @param float $deadline Until when.
	 * @param bool  $first    See unit().
	 * @return string done, or ended ($acc says why; also where the deadline
	 *                of the caller is over, due(): $acc stopped, and the
	 *                caller asks AB_MCP_Sync_Deadline::stop()).
	 */
	private static function still( array &$acc, $deadline, $first ) {
		$calls = self::calls();
		foreach ( $acc['dirs'] as $dir => $names ) {
			if ( self::due( $acc, $deadline, $first ) ) {
				return 'ended';
			}
			$now = $calls->names( $dir );
			if ( false === $now ) {
				return self::end( $acc, 'unreadable' );
			}
			$now = array_values( array_diff( array_map( 'strval', $now ), array( '.', '..' ) ) );
			usort( $now, 'strcmp' );
			if ( $now !== $names ) {
				return self::end( $acc, 'changed' );
			}
		}
		foreach ( $acc['stats'] as $file => $stat ) {
			if ( self::due( $acc, $deadline, $first ) ) {
				return 'ended';
			}
			if ( ! self::same( $stat, $calls->lstat( $file ) ) ) {
				return self::end( $acc, 'changed' );
			}
		}
		return 'done';
	}

	/**
	 * Whether two of lstat() and fstat() say the same of a file: its device,
	 * inode, size, mtime and ctime (IDENTITY). Not the same where one of them
	 * is no answer (false): no type of the parameters, so that this says
	 * «not the same» rather than throw (a Throwable would be caught by
	 * unit() as unreadable and so stand in for the clauses of file() that
	 * name a call that failed; Behebung 3). Under the deadline of a caller
	 * (R12) it asks it not itself: its loop has the fixed length of IDENTITY
	 * and reads nothing, and each of its calls follows a step that asked it
	 * (fstat() in file(), lstat() in still(), after left() or due()).
	 *
	 * @param array|false $a One.
	 * @param array|false $b The other.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		foreach ( self::IDENTITY as $field ) {
			if ( ! isset( $a[ $field ], $b[ $field ] ) || (int) $a[ $field ] !== (int) $b[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A unit that holds what no manifest holds: locked, no hash.
	 *
	 * @param array  $acc  The reading so far.
	 * @param string $side live or staging.
	 * @param string $why  link, vcs or nonfile.
	 * @return string ended.
	 */
	private static function locked( array &$acc, $side, $why ) {
		$acc['lock'] = self::LOCK_BY_SIDE[ 'live' === $side ? 'live' : 'staging' ];
		$acc['cause'] = (string) $why;
		$acc['complete'] = true;
		$acc['hash']     = null;
		$acc['entries']  = array();
		return 'ended';
	}

	/**
	 * Whether the time of the call is over; where it is, $acc says so
	 * (late()). The one place the clock is asked while a unit is read. Where
	 * the promise «no hash past the time of the call» is enforced: its call
	 * in whole() between the hash and the moment it is given (complete,
	 * hash). Its calls before each entry of a folder, before a file is
	 * opened, after each part of a file read that is not its last, and in
	 * still() before each folder is listed again and each path asked again
	 * only end a reading early (SyncManifestGuardTest). The deadline of the
	 * caller (R12, left()) is asked first at each of them: once it is over,
	 * the reading stops there without asking the time of the call.
	 *
	 * @param array $acc      The reading so far.
	 * @param float $deadline Until when.
	 * @param bool  $first    See unit().
	 * @return bool
	 */
	private static function due( array &$acc, $deadline, $first ) {
		if ( ! self::left( $acc ) ) {
			return true;
		}
		// Only a finite number is a time; the deadline a number, INF for no
		// deadline (no cast; Z8b branch 4, Codex confirmation 1, B-3): an
		// unknown one ends the reading as the end of its time does, never a
		// reading without end.
		$now = self::now();
		if ( null !== $now && ( is_int( $deadline ) || ( is_float( $deadline ) && ( is_finite( $deadline ) || INF === $deadline ) ) ) && $now < $deadline ) {
			return false;
		}
		self::late( $acc, $first );
		return true;
	}

	/**
	 * Whether the reading may take its next step under the deadline of its
	 * caller (R12 of Z8b branch 5; unit(), $acc['budget']): always without
	 * one (null), whose clock is then not asked. Where it is over, or is no
	 * deadline, the reading stops (no hash, no entries, whatever $first
	 * says: the unit was not too large, the call had no time left for it)
	 * and the caller answers with its stop (AB_MCP_Sync_Deadline::stop()).
	 *
	 * @param array $acc The reading so far.
	 * @return bool
	 */
	private static function left( array &$acc ) {
		if ( true === AB_MCP_Sync_Deadline::left( $acc['budget'] ) ) {
			return true;
		}
		self::late( $acc, false );
		return false;
	}

	/**
	 * The time of the call is over within the unit: too large where it had a
	 * whole call, else it stops for a later call.
	 *
	 * @param array $acc   The reading so far.
	 * @param bool  $first See unit().
	 * @return string ended.
	 */
	private static function late( array &$acc, $first ) {
		if ( $first ) {
			return self::end( $acc, 'too_large' );
		}
		$acc['stopped'] = true;
		$acc['entries'] = array();
		return 'ended';
	}

	/**
	 * A unit without a hash, with why.
	 *
	 * @param array  $acc The reading so far.
	 * @param string $why A code of WHY.
	 * @return string ended.
	 */
	private static function end( array &$acc, $why ) {
		$acc = self::ended( $acc, $why );
		return 'ended';
	}

	/**
	 * @param array  $acc The reading so far.
	 * @param string $why A code of WHY.
	 * @return array It without a hash and entries, not complete.
	 */
	private static function ended( array $acc, $why ) {
		$acc['complete'] = false;
		$acc['cause']    = (string) $why;
		$acc['hash']     = null;
		$acc['entries']  = array();
		$acc['dirs']     = array();
		$acc['stats']    = array();
		return $acc;
	}

	/**
	 * The time within one call, for the budget of a reading only (a named
	 * clock of a budget of the time() guard): microtime( true ), or the clock
	 * of AB_MCP_Sync_Env, which tests set; a value that is no finite number
	 * is unknown (null).
	 *
	 * @return int|float|null Seconds.
	 */
	private static function now() {
		$now = class_exists( 'AB_MCP_Sync_Env', false ) && null !== AB_MCP_Sync_Env::$clock ? call_user_func( AB_MCP_Sync_Env::$clock ) : microtime( true );
		return is_int( $now ) || ( is_float( $now ) && is_finite( $now ) ) ? $now : null;
	}
}
