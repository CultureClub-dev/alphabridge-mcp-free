<?php
/**
 * The file list of an attachment (Z8, decision 26 of the plan of
 * 01.11.2026, the list only): exactly the files wp_delete_attachment_files()
 * knows (wp-includes/post.php:6926-7045 of WordPress 7.1.3) — the file of
 * _wp_attached_file, the thumb, every size of sizes, original_image,
 * source_image, animated_video, animated_video_poster and every edit of
 * _wp_attachment_backup_sizes — each with its path relative to the uploads,
 * its size and its SHA-256. The integration suite holds the list against the
 * core function.
 *
 * The paths are worked out as the core does (the same str_replace() of the
 * file name, the backups beside the dirname of the metadata's file), from
 * the stored meta rows and not through get_attached_file() or
 * wp_get_attachment_metadata(), whose filters replace values. The uploads
 * folder is the basedir the core deletes in, worked out by uploads() from
 * the stored row of upload_path and the constants as _wp_upload_dir() does
 * (wp-includes/functions.php:2467-2497, 2544): no function of WordPress reads a
 * value for it. Where code decides it (a filter on upload_dir that gives
 * another folder or address, one on the option upload_path, a network of
 * sites), the attachments lock (attachment:uploads_by_code).
 *
 * PATH RULES: relative, no "..", no absolute start, no scheme of a stream
 * wrapper, no NUL, backslash or control character, each stored name asked
 * before any function of a path or of the file system sees it (path_join()
 * is not called: its path_is_absolute() asks a stream wrapper with
 * is_dir()); an existing file is resolved with realpath() under the
 * resolved basedir, with no symbolic link on the way, and must be a regular
 * file. A path that breaks a rule locks the attachment
 * (attachment:unsafe_path), a listed file that is not there as well
 * (attachment:missing_file). reverse() maps each path to the attachments
 * whose lists name it: a path two attachments share locks both
 * (attachment:shared_path; the core itself keeps a thumb another attachment
 * names, :6932-6936).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-canon.php';

/**
 * Class AB_MCP_Sync_Media
 */
final class AB_MCP_Sync_Media {

	/** The keys of the metadata whose text names one file beside the main one. */
	const COMPANIONS = array( 'original_image', 'source_image', 'animated_video', 'animated_video_poster' );

	/** The scheme of a stream wrapper (s3:, phar:, data:): no path of the uploads. */
	const SCHEME = '/^[a-z][a-z0-9+.-]*:/i';

	/** The meta keys the list is read from. */
	const META_KEYS = array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes' );

	/** Candidates named_by() reads a page at a time. */
	const NAMED_PAGE = 200;

	/** The seconds the search of the names of old sizes in the rows of this site takes at most (named_in_rows(), Z8b limit 9). */
	const ROWS_SECONDS = 5;

	/** The names one search in the rows takes at most; with more, every name counts as named (named_in_rows()). */
	const ROWS_NAMES = 2000;

	/**
	 * The names one query of named_in_rows() asks at most: the time is read
	 * before each, so that the search ends near its limit also where the
	 * database does not end a query at the hint of its time (MariaDB;
	 * Prüfstelle 2 at the end of the Free bundle, 1).
	 */
	const ROWS_PART = 20;

	/** The clock of named_in_rows(); a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/**
	 * The hooks through which code changes the basedir of wp_upload_dir():
	 * its filter, and the filters get_option() and wp_load_alloptions() run
	 * on the option upload_path (wp-includes/option.php). Anything on one of
	 * these counts as a change of it; on upload_dir what comes out counts
	 * (as_worked_out()), as many plugins hang there for uploads of their own.
	 */
	const UPLOAD_HOOKS = array( 'upload_dir', 'pre_option_upload_path', 'pre_option', 'default_option_upload_path', 'option_upload_path', 'pre_wp_load_alloptions', 'pre_cache_alloptions', 'alloptions' );

	/**
	 * The field guards of a package of the inventory (guards_field(); Z8b,
	 * the media path after limit 12, Steuerung 14.12. 11:15 (c2)): files of
	 * the server at most, bytes of the path of a folder at most, folders
	 * walked at most and seconds of the walk at most. Past one, the field is
	 * left out, and the production site locks as without it.
	 */
	const MAX_GUARDS = 500;

	/** Bytes of the path of a folder in the field guards at most. */
	const MAX_GUARD_PATH = 255;

	/** Folders of the uploads guards_field() walks at most. */
	const GUARD_WALK = 20000;

	/** Seconds guards_field() walks at most. */
	const GUARD_SECONDS = 5;

	/**
	 * The uploads folder of this site as wp_upload_dir() gives its basedir,
	 * from the rows and constants (from_rows()). Where code hangs on the
	 * filter upload_dir, WordPress is asked as well, and the folder holds
	 * only where both say the same (as_worked_out()).
	 *
	 * @return array{dir:string,problem:string,cause:string} problem: '' (dir
	 *         is the folder), by_code (cause names the hook, or multisite),
	 *         php_object, unreadable or unsafe (cause upload_path).
	 */
	public static function uploads() {
		if ( is_multisite() ) {
			return self::uploads_problem( 'by_code', 'multisite' );
		}
		foreach ( array_diff( self::UPLOAD_HOOKS, array( 'upload_dir' ) ) as $hook ) {
			if ( has_filter( $hook ) ) {
				return self::uploads_problem( 'by_code', 'filter:' . $hook );
			}
		}
		$own = self::from_rows();
		if ( has_filter( 'upload_dir' ) && ( '' !== $own['problem'] || ! self::as_worked_out( $own['dir'] ) ) ) {
			return self::uploads_problem( 'by_code', 'filter:upload_dir' );
		}
		return $own;
	}

	/**
	 * The uploads folder worked out from the stored row of upload_path and
	 * the constants as _wp_upload_dir() of WordPress 7.1.3 does on a single
	 * site: an empty upload_path or wp-content/uploads is
	 * WP_CONTENT_DIR/uploads, a path that does not start with ABSPATH is
	 * joined to it, UPLOADS replaces all of it. The value of the row is read
	 * raw and unpacked without classes; get_option() would trim it after
	 * maybe_unserialize().
	 *
	 * @return array{dir:string,problem:string,cause:string} As uploads(), without by_code.
	 */
	private static function from_rows() {
		$row = AB_MCP_Sync_Rows::option( 'upload_path' );
		if ( null === $row ) {
			return self::uploads_problem( 'unreadable', 'upload_path' );
		}
		$path = '';
		if ( is_array( $row ) ) {
			$read = AB_MCP_Sync_Canon::unserialized( $row['value'] );
			if ( ! $read['ok'] && 'php_object' === $read['why'] ) {
				return self::uploads_problem( 'php_object', 'upload_path' );
			}
			// A text that does not unpack is false for maybe_unserialize(),
			// '' for trim(); an array is no path (trim() refuses it).
			$value = $read['ok'] ? $read['value'] : false;
			if ( ! is_scalar( $value ) && null !== $value ) {
				return self::uploads_problem( 'unreadable', 'upload_path' );
			}
			$path = trim( (string) $value );
		}
		// Before any function of a path sees it: no NUL, control character
		// or backslash, no scheme of a stream wrapper (path_is_absolute()
		// in path_join() would ask the wrapper with is_dir()).
		if ( self::bad_bytes( $path ) || 1 === preg_match( self::SCHEME, $path ) ) {
			return self::uploads_problem( 'unsafe', 'upload_path' );
		}
		if ( '' === $path || 'wp-content/uploads' === $path ) {
			$dir = WP_CONTENT_DIR . '/uploads';
		} elseif ( ! str_starts_with( $path, ABSPATH ) ) {
			$dir = self::join( ABSPATH, $path );
		} else {
			$dir = $path;
		}
		if ( defined( 'UPLOADS' ) ) {
			$dir = ABSPATH . UPLOADS;
		}
		if ( 1 === preg_match( self::SCHEME, (string) $dir ) ) {
			return self::uploads_problem( 'unsafe', 'uploads' );
		}
		return array(
			'dir'     => (string) $dir,
			'problem' => '',
			'cause'   => '',
		);
	}

	/**
	 * Whether WordPress itself, with what hangs on its filter upload_dir,
	 * gives the uploads the folder of from_rows() and the address of
	 * the rows (AB_MCP_Sync_Rows::uploads_url()): the address too, as a
	 * plugin that keeps the images in another place may leave the folder as
	 * it is. Asked past its cache, making no folder; only once every row it
	 * reads is known to hold a text. False where one of the two is not known,
	 * WordPress names an error or the code on the filter breaks off.
	 *
	 * @param string $dir The folder as worked out.
	 * @return bool
	 */
	private static function as_worked_out( $dir ) {
		$url = AB_MCP_Sync_Rows::uploads_url();
		if ( null === $url ) {
			return false;
		}
		try {
			$said = wp_upload_dir( null, false, true );
		} catch ( Throwable $e ) {
			return false;
		}
		return is_array( $said ) && empty( $said['error'] ) && ( $said['basedir'] ?? null ) === $dir && is_string( $said['baseurl'] ?? null ) && rtrim( $said['baseurl'], '/' ) === $url;
	}

	/**
	 * The paths of an attachment's files as wp_delete_attachment_files() works
	 * them out, relative to the uploads, each with its role.
	 *
	 * @param string $attached _wp_attached_file as stored.
	 * @param mixed  $meta     _wp_attachment_metadata unpacked.
	 * @param mixed  $backup   _wp_attachment_backup_sizes unpacked.
	 * @param string $basedir  The uploads folder (wp_get_upload_dir()).
	 * @param bool   $as_core  Read an absolute path under the uploads as the
	 *                         core does (get_attached_file(), path_join() of the
	 *                         folder of metadata.file for the backups): the
	 *                         file at its path relative to them. Only for the
	 *                         reverse map of this site's own attachments
	 *                         (named_by(), unsure()); the canonical form keeps
	 *                         such a path a problem, since it names a place of
	 *                         the site that stored it, never one of another site.
	 * @return array{files:array<int,array{path:string,roles:string[]}>,problems:array}
	 */
	public static function paths( $attached, $meta, $backup, $basedir, $as_core = false ) {
		$basedir  = rtrim( (string) $basedir, '/' );
		$attached = (string) $attached;
		if ( $as_core ) {
			// Codex rounds 1 and 2 of branch 10 (A6, B): an import of old keeps
			// _wp_attached_file and metadata.file absolute under the uploads.
			$attached = self::under( $attached, $basedir );
			if ( is_array( $meta ) && isset( $meta['file'] ) && is_string( $meta['file'] ) ) {
				$meta['file'] = self::under( $meta['file'], $basedir );
			}
		}
		$files    = array();
		$problems = array();
		// An empty or absolute _wp_attached_file names no file of the
		// uploads, or a place of this site only; a scheme, "..", a NUL, a
		// control character or a backslash none either (plain_name()).
		if ( ! self::plain_name( $attached ) ) {
			return array(
				'files'    => array(),
				'problems' => array(
					array(
						'path'    => self::bad_bytes( $attached ) ? '' : $attached,
						'role'    => 'file',
						'problem' => 'unsafe',
					),
				),
			);
		}
		// get_attached_file(): a relative path is joined to basedir.
		$file = $basedir . '/' . $attached;
		$base = wp_basename( $file );
		$meta = is_array( $meta ) ? $meta : array();

		// Each name as the core puts it beside the file (str_replace() of its
		// name); a name that is not plain (plain_name()) is a problem before
		// any function of a path or of the file system sees it. The paths
		// are joined as path_join() joins them (join()), without asking the
		// file system.
		$beside = array();
		if ( ! empty( $meta['thumb'] ) && is_string( $meta['thumb'] ) ) {
			$beside['thumb'] = $meta['thumb'];
		}
		if ( isset( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $info ) {
				if ( is_array( $info ) && isset( $info['file'] ) && is_string( $info['file'] ) && '' !== $info['file'] ) {
					$beside[ 'size:' . $size ] = $info['file'];
				}
			}
		}
		foreach ( self::COMPANIONS as $key ) {
			if ( ! empty( $meta[ $key ] ) && is_string( $meta[ $key ] ) ) {
				$beside[ $key ] = $meta[ $key ];
			}
		}
		foreach ( $beside as $role => $name ) {
			if ( ! self::plain_name( $name ) ) {
				$problems[] = array(
					'path'    => '',
					'role'    => (string) $role,
					'problem' => 'unsafe',
				);
				continue;
			}
			self::add( $files, $problems, self::join( $basedir, str_replace( $base, $name, $file ) ), (string) $role, $basedir );
		}
		if ( is_array( $backup ) ) {
			$dir = isset( $meta['file'] ) && is_string( $meta['file'] ) ? $meta['file'] : '';
			$dir = self::plain_name( $dir ) ? dirname( $dir ) : null;
			foreach ( $backup as $name => $size ) {
				if ( ! is_array( $size ) || ! isset( $size['file'] ) || ! is_string( $size['file'] ) || '' === $size['file'] ) {
					continue;
				}
				if ( null === $dir || ! self::plain_name( $size['file'] ) ) {
					$problems[] = array(
						'path'    => '',
						'role'    => 'backup:' . $name,
						'problem' => 'unsafe',
					);
					continue;
				}
				self::add( $files, $problems, self::join( $basedir, self::join( $dir, $size['file'] ) ), 'backup:' . $name, $basedir );
			}
		}
		self::add( $files, $problems, $file, 'file', $basedir );
		return array(
			'files'    => array_values( $files ),
			'problems' => $problems,
		);
	}

	/**
	 * The file list of one attachment of this site, from its rows: each file
	 * with path, roles, size and SHA-256; the problems of the path rules and
	 * missing files.
	 *
	 * @param int $id Attachment id.
	 * @return array{files:array,problems:array}|null Null when a row could not be read.
	 */
	public static function files( $id ) {
		$raw = array();
		foreach ( self::META_KEYS as $key ) {
			$values = AB_MCP_Sync_Rows::meta_values( 'post', (int) $id, $key );
			if ( null === $values ) {
				return null;
			}
			$raw[ $key ] = array() === $values ? '' : $values[0];
		}
		return self::list_of( $raw );
	}

	/**
	 * The file list of an attachment from its meta rows as one reading gave
	 * them (AB_MCP_Sync_Rows::meta(), by meta_id): of each key of the list
	 * its first row, as get_post_meta() gives a single value (branch 10:
	 * the canonical form, its content and its list from the same reading).
	 *
	 * @param array[] $rows Meta rows: key, value (meta_id order).
	 * @return array{files:array,problems:array}
	 */
	public static function of_rows( array $rows ) {
		$raw = array_fill_keys( self::META_KEYS, '' );
		$got = array();
		foreach ( $rows as $row ) {
			$key = isset( $row['key'] ) ? (string) $row['key'] : '';
			if ( in_array( $key, self::META_KEYS, true ) && ! isset( $got[ $key ] ) ) {
				$raw[ $key ] = isset( $row['value'] ) ? (string) $row['value'] : '';
				$got[ $key ] = true;
			}
		}
		return self::list_of( $raw );
	}

	/**
	 * Whether the main file of an attachment lies where the takeover leaves
	 * the files to their site: in a folder of AB_MCP_Sync_Env::UPLOAD_CACHES
	 * or as one of UPLOAD_FILES, at its place and in any spelling
	 * (AB_MCP_Sync_Env::cache_way()). An absolute path under the uploads
	 * counts as the one relative to them, and a leading ./ names no other
	 * place, as paths() takes both.
	 *
	 * @param array[] $rows Its meta rows: key, value (meta_id order).
	 * @return bool
	 */
	public static function left_to_its_site( array $rows ) {
		foreach ( $rows as $row ) {
			if ( '_wp_attached_file' === ( $row['key'] ?? null ) ) {
				$path = (string) ( $row['value'] ?? '' );
				require_once __DIR__ . '/class-sync-env.php';
				$path = '/' === substr( $path, 0, 1 ) ? self::under( $path, self::uploads()['dir'] ) : $path;
				return AB_MCP_Sync_Env::cache_way( (string) preg_replace( '#^(?:\./)+#', '', $path ), false );
			}
		}
		return false;
	}

	/**
	 * The bytes of the files of a list together.
	 *
	 * @param array $list Answer of files() or of_rows().
	 * @return int
	 */
	public static function total( array $list ) {
		$sum = 0;
		foreach ( isset( $list['files'] ) && is_array( $list['files'] ) ? $list['files'] : array() as $file ) {
			$sum += isset( $file['size'] ) ? (int) $file['size'] : 0;
		}
		return $sum;
	}

	/**
	 * The file list from the stored values of the three keys.
	 *
	 * @param array<string,string> $raw Key of META_KEYS => its value as stored ('' for none).
	 * @return array{files:array,problems:array}
	 */
	private static function list_of( array $raw ) {
		$uploads = self::uploads();
		if ( '' !== $uploads['problem'] ) {
			// No folder to list in.
			return array(
				'files'    => array(),
				'problems' => array(
					array(
						'path'    => '',
						'role'    => 'uploads',
						'problem' => $uploads['problem'],
						'cause'   => $uploads['cause'],
					),
				),
			);
		}
		$basedir = $uploads['dir'];
		if ( AB_MCP_Sync_Canon::holds_record( $raw['_wp_attached_file'] ) ) {
			return array(
				'files'    => array(),
				'problems' => array(
					array(
						'path'    => '',
						'role'    => 'file',
						'problem' => 'php_object',
					),
				),
			);
		}
		$meta   = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_metadata'] );
		$backup = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_backup_sizes'] );
		$list   = self::paths( $raw['_wp_attached_file'], $meta['ok'] ? $meta['value'] : null, $backup['ok'] ? $backup['value'] : null, $basedir );
		foreach ( array( '_wp_attachment_metadata' => $meta, '_wp_attachment_backup_sizes' => $backup ) as $key => $read ) {
			if ( ! $read['ok'] ) {
				$list['problems'][] = array(
					'path'    => '',
					'role'    => $key,
					'problem' => 'php_object' === $read['why'] ? 'php_object' : 'unreadable',
				);
			}
		}
		return self::facts( $list, $basedir );
	}

	/**
	 * Size and SHA-256 of each listed file, after the rules for an existing
	 * source: resolved under the resolved basedir, no link on the way, a
	 * regular file.
	 *
	 * @param array  $list    Answer of paths().
	 * @param string $basedir Uploads folder.
	 * @return array{files:array,problems:array}
	 */
	public static function facts( array $list, $basedir ) {
		$root  = realpath( (string) $basedir );
		$files = array();
		foreach ( $list['files'] as $entry ) {
			$why = false === $root ? 'missing' : self::source_problem( $root, $entry['path'] );
			if ( '' !== $why ) {
				$list['problems'][] = array(
					'path'    => $entry['path'],
					'role'    => implode( ',', $entry['roles'] ),
					'problem' => $why,
				);
				continue;
			}
			$full = $root . '/' . $entry['path'];
			$size = @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed measurement is answered below.
			$hash = @hash_file( 'sha256', $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as above.
			// A file that cannot be measured is not known: it locks.
			if ( false === $size || false === $hash ) {
				$list['problems'][] = array(
					'path'    => $entry['path'],
					'role'    => implode( ',', $entry['roles'] ),
					'problem' => 'unreadable',
				);
				continue;
			}
			$files[] = $entry + array(
				'size'   => (int) $size,
				'sha256' => $hash,
			);
		}
		$list['files'] = $files;
		return $list;
	}

	/**
	 * Lock the attachment of an accumulator for the problems of its list.
	 *
	 * @param array $acc  Accumulator.
	 * @param array $list Answer of files().
	 */
	public static function note( array &$acc, array $list ) {
		foreach ( $list['problems'] as $problem ) {
			$ops = array(
				'missing'    => 'missing_file',
				'unreadable' => 'unreadable_value',
				'php_object' => 'php_object',
			);
			$op  = isset( $ops[ $problem['problem'] ] ) ? $ops[ $problem['problem'] ] : 'unsafe_path';
			$at  = 'file:' . $problem['path'];
			if ( 'uploads' === $problem['role'] ) {
				$op = 'by_code' === $problem['problem'] ? 'uploads_by_code' : $op;
				$at = 'uploads:' . ( isset( $problem['cause'] ) ? $problem['cause'] : '' );
			}
			AB_MCP_Sync_Canon::lock( $acc, 'attachment', $op, $at );
		}
	}

	/**
	 * Whether a relative path keeps the rules of a path in a list: not
	 * empty, relative, no "..", no NUL, backslash or control character.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function safe_path( $path ) {
		$path = (string) $path;
		if ( '' === $path || '/' === $path[0] || preg_match( '/[\x00-\x1F\x7F\\\\]/', $path ) || preg_match( '|^[A-Za-z]:|', $path ) ) {
			return false;
		}
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The attachments whose lists name each path, for a page of the
	 * attachments of this site.
	 *
	 * @param int $after Attachment id the page before ended with.
	 * @param int $limit Attachments at most (AB_MCP_Sync_Rows::page_size()).
	 * @return array{paths:array<string,int[]>,cursor:int|null,complete:bool,unreadable:int[],unsure:string[]}|null
	 *         complete is false when a list could not be read in full (an
	 *         object, a value that does not unpack, the uploads folder not
	 *         known, a path that maps under the uploads not even as the core
	 *         reads it: unsure()): those attachments are in unreadable and
	 *         name no path. unsure: the paths of files of a list that do not
	 *         map safely to a path under the uploads (unsure()), so the file
	 *         lists of their folders are not complete.
	 */
	public static function reverse( $after, $limit ) {
		$limit = AB_MCP_Sync_Rows::page_size( $limit );
		$ids   = AB_MCP_Sync_Rows::post_ids( array( 'attachment' ), (int) $after, $limit );
		if ( null === $ids ) {
			return null;
		}
		$uploads    = self::uploads();
		$basedir    = $uploads['dir'];
		$paths      = array();
		$unreadable = array();
		$unsure     = array();
		$last       = null;
		foreach ( $ids as $row ) {
			$last = $row['ID'];
			if ( '' !== $uploads['problem'] ) {
				$unreadable[] = $row['ID'];
				continue;
			}
			$raw = array();
			foreach ( self::META_KEYS as $key ) {
				$values = AB_MCP_Sync_Rows::meta_values( 'post', $row['ID'], $key );
				if ( null === $values ) {
					return null;
				}
				$raw[ $key ] = array() === $values ? '' : $values[0];
			}
			$meta   = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_metadata'] );
			$backup = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_backup_sizes'] );
			// A list that cannot be read in full names no paths: the map is
			// incomplete, and the attachment is named so that it locks.
			if ( ! $meta['ok'] || ! $backup['ok'] || AB_MCP_Sync_Canon::holds_record( $raw['_wp_attached_file'] ) ) {
				$unreadable[] = $row['ID'];
				continue;
			}
			// Never complete with a path left out (Codex, astra round of Z8b
			// branch 7, point 1): a path that does not map safely makes the
			// list of its folder not complete, one without a folder the map.
			$open = self::unsure( $raw['_wp_attached_file'], $meta['value'], $backup['value'], $basedir );
			if ( null === $open ) {
				$unreadable[] = $row['ID'];
				continue;
			}
			foreach ( $open as $path ) {
				$unsure[] = $path;
			}
			$list = self::paths( $raw['_wp_attached_file'], $meta['value'], $backup['value'], $basedir );
			foreach ( $list['files'] as $entry ) {
				$paths[ $entry['path'] ][] = $row['ID'];
			}
		}
		return array(
			'paths'      => $paths,
			'cursor'     => count( $ids ) < $limit ? null : $last,
			'complete'   => array() === $unreadable,
			'unreadable' => $unreadable,
			'unsure'     => array_values( array_unique( $unsure ) ),
		);
	}

	/**
	 * The paths of the files of an attachment that its list names but that
	 * do not map safely to a path under the uploads: a path stored absolute
	 * under them (an import of old keeps _wp_attached_file or metadata.file
	 * so). paths() lists none of those files; the core finds them where
	 * paths() reads such a path as the core does ($as_core), so a folder of
	 * them holds a file of an attachment the reverse map does not name, and
	 * its file list is not complete (AB_MCP_Sync_Env::attached_line()). An
	 * attachment without a file (_wp_attached_file empty, no backups) names
	 * none, as the core deletes none.
	 *
	 * @param string $attached _wp_attached_file as stored.
	 * @param mixed  $meta     _wp_attachment_metadata unpacked.
	 * @param mixed  $backup   _wp_attachment_backup_sizes unpacked.
	 * @param string $basedir  The uploads folder (wp_get_upload_dir()).
	 * @return string[]|null Paths relative to the uploads; null where a path
	 *                       maps under the uploads not even as the core reads
	 *                       it (outside them, a scheme, "..", a name that is
	 *                       not plain): no folder is known, so no list is
	 *                       complete.
	 */
	public static function unsure( $attached, $meta, $backup, $basedir ) {
		$plain = self::paths( $attached, $meta, $backup, $basedir );
		if ( array() === $plain['problems'] || ( '' === (string) $attached && ( ! is_array( $backup ) || array() === $backup ) ) ) {
			return array();
		}
		$core = self::paths( $attached, $meta, $backup, $basedir, true );
		if ( array() !== $core['problems'] ) {
			return null;
		}
		return array_values( array_diff( array_column( $core['files'], 'path' ), array_column( $plain['files'], 'path' ) ) );
	}

	/**
	 * The paths of a reverse map that more than one attachment names.
	 *
	 * @param array<string,int[]> $paths Path => attachments.
	 * @return array<string,int[]>
	 */
	public static function shared( array $paths ) {
		$out = array();
		foreach ( $paths as $path => $ids ) {
			$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
			if ( count( $ids ) > 1 ) {
				sort( $ids );
				$out[ (string) $path ] = $ids;
			}
		}
		return $out;
	}

	/**
	 * Lock an attachment for each of its paths another attachment names.
	 *
	 * @param array               $acc   Accumulator.
	 * @param int                 $id    The attachment.
	 * @param array               $list  Its list (files()).
	 * @param array<string,int[]> $paths      Reverse map of the site.
	 * @param int[]               $unreadable The attachments the map could not read.
	 */
	public static function note_shared( array &$acc, $id, array $list, array $paths, array $unreadable = array() ) {
		// An attachment whose list the reverse map could not read: whether it
		// shares a path is not known, it locks.
		if ( in_array( (int) $id, array_map( 'intval', $unreadable ), true ) ) {
			AB_MCP_Sync_Canon::lock( $acc, 'attachment', 'unreadable_value', 'files' );
		}
		foreach ( $list['files'] as $entry ) {
			$ids = isset( $paths[ $entry['path'] ] ) ? array_values( array_diff( array_map( 'intval', $paths[ $entry['path'] ] ), array( (int) $id ) ) ) : array();
			if ( array() !== $ids ) {
				AB_MCP_Sync_Canon::lock( $acc, 'attachment', 'shared_path', 'file:' . $entry['path'] );
			}
		}
	}

	/**
	 * What lies at a path under the resolved uploads, for a file a step would
	 * lay (decision 26): absent (nothing at the path, every folder on the way
	 * a folder or not there yet), file (a regular file, its bytes to compare),
	 * other (anything else at the path: a link, a folder, a device) or unsafe
	 * (a link, or a file, on the way to it).
	 *
	 * @param string $root The resolved uploads folder (realpath()).
	 * @param string $rel  A path safe_path() lets through.
	 * @return string absent, file, other or unsafe.
	 */
	public static function target_state( $root, $rel ) {
		if ( ! self::safe_path( $rel ) ) {
			return 'unsafe';
		}
		$parts = explode( '/', (string) $rel );
		$last  = array_pop( $parts );
		$at    = rtrim( (string) $root, '/' );
		clearstatcache( true );
		foreach ( $parts as $part ) {
			$at .= '/' . $part;
			if ( is_link( $at ) ) {
				return 'unsafe';
			}
			if ( ! file_exists( $at ) ) {
				return 'absent';
			}
			if ( ! is_dir( $at ) ) {
				return 'unsafe';
			}
		}
		$at .= '/' . $last;
		if ( is_link( $at ) ) {
			return 'other';
		}
		if ( ! file_exists( $at ) ) {
			return 'absent';
		}
		return 'file' === @filetype( $at ) ? 'file' : 'other'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a race is answered as other.
	}

	/**
	 * The attachments of this site other than one whose file lists name any
	 * of these paths (decision 26, the reverse map for the paths of one
	 * step; Befund R3-4): a prefilter in SQL by the last segment of each path
	 * (the name of every file of a list is stored as it is in one of the
	 * three keys, so an attachment whose rows do not hold it, its letters A
	 * to Z in any case, names no such path), then the list of each candidate
	 * worked out as the core does (paths()) from its rows and compared with
	 * the letters A to Z in any case and every other byte as it is (fold(),
	 * GD-7-13: on a host whose file system does not tell upper from lower
	 * case Bild.JPG and bild.jpg are one file), a page of candidates at a
	 * time. A candidate whose list cannot be read whole, more candidates
	 * than $max, or rows that cannot be read: null (fail closed).
	 *
	 * @param string[] $paths  Paths relative to the uploads.
	 * @param int      $except The attachment written (0 for a new one).
	 * @param int      $max    Candidates read at most.
	 * @return array<string,int[]>|null Path as asked => the attachments
	 *         naming it, A to Z in any case, each once.
	 */
	public static function named_by( array $paths, $except, $max ) {
		global $wpdb;
		$paths = array_values( array_unique( array_map( 'strval', $paths ) ) );
		if ( array() === $paths ) {
			return array();
		}
		$uploads = self::uploads();
		if ( '' !== $uploads['problem'] || ! is_object( $wpdb ) ) {
			return null;
		}
		$likes = array();
		$args  = array();
		$want  = array();
		foreach ( $paths as $path ) {
			$at                            = strrpos( $path, '/' );
			$name                          = false === $at ? $path : (string) substr( $path, $at + 1 );
			$want[ self::fold( $path ) ][] = $path;
			// The name as asked, byte for byte as before, or the rows and
			// the name both in lower case (GD-7-13), so with any collation,
			// a binary one too: REPLACE() writes an I as i first, as LOWER()
			// writes it ı in a Turkish one, and LOWER() of the name lowers
			// what LOWER() of the rows lowers beyond ASCII (Übersicht). The
			// name whole, no placeholder: ski.jpg takes no other JPEG.
			$likes[] = "( pm.meta_value LIKE %s OR LOWER( REPLACE( pm.meta_value, 'I', 'i' ) ) LIKE LOWER( %s ) )";
			$args[]  = '%' . $wpdb->esc_like( $name ) . '%';
			$args[]  = '%' . $wpdb->esc_like( self::fold( $name ) ) . '%';
		}
		$keys  = "'" . implode( "', '", self::META_KEYS ) . "'";
		$out   = array();
		$after = 0;
		$seen  = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the rows, as the list reads them; tables from $wpdb, keys constant, placeholders built above.
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} AS pm INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND pm.meta_key IN ( {$keys} ) AND ( " . implode( ' OR ', $likes ) . ' ) AND pm.post_id != %d AND pm.post_id > %d ORDER BY pm.post_id ASC LIMIT %d', array_merge( $args, array( (int) $except, (int) $after, self::NAMED_PAGE ) ) ) );
			if ( '' !== (string) $wpdb->last_error || ! is_array( $ids ) ) {
				return null;
			}
			$ids   = array_map( 'intval', $ids );
			$seen += count( $ids );
			if ( $seen > (int) $max ) {
				return null;
			}
			if ( array() === $ids ) {
				break;
			}
			// The three keys of the page, each by its exact bytes and its
			// first row (as get_post_meta() gives a single value).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above; the ids are integers.
			$rows = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( " . implode( ', ', $ids ) . " ) AND meta_key IN ( {$keys} ) ORDER BY meta_id ASC", ARRAY_A );
			if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
				return null;
			}
			$raw = array();
			foreach ( $ids as $id ) {
				$raw[ $id ] = array_fill_keys( self::META_KEYS, '' );
			}
			$got = array();
			foreach ( $rows as $row ) {
				$id  = (int) $row['post_id'];
				$key = (string) $row['meta_key'];
				if ( isset( $raw[ $id ] ) && in_array( $key, self::META_KEYS, true ) && ! isset( $got[ $id ][ $key ] ) ) {
					$raw[ $id ][ $key ]   = null === $row['meta_value'] ? '' : (string) $row['meta_value'];
					$got[ $id ][ $key ] = true;
				}
			}
			foreach ( $raw as $id => $values ) {
				$meta   = AB_MCP_Sync_Canon::unserialized( $values['_wp_attachment_metadata'] );
				$backup = AB_MCP_Sync_Canon::unserialized( $values['_wp_attachment_backup_sizes'] );
				if ( ! $meta['ok'] || ! $backup['ok'] || AB_MCP_Sync_Canon::holds_record( $values['_wp_attached_file'] ) ) {
					return null;
				}
				// As the core reads the files of a candidate (get_attached_file(),
				// wp_delete_attachment_files(): an absolute path stays as it is;
				// one under the uploads names the file at its path relative to
				// them, as _wp_relative_upload_path() stores it), for
				// _wp_attached_file and for metadata.file, the folder of the
				// backups (paths() with $as_core; Codex rounds 1 and 2 of branch
				// 10, A6 and B: an import of old keeps both absolute). Only a
				// list that does not read whole even so (a name that is no plain
				// path under the uploads) is not known to name none of the paths:
				// fail closed.
				$list = self::paths( $values['_wp_attached_file'], $meta['value'], $backup['value'], $uploads['dir'], true );
				if ( array() !== $list['problems'] ) {
					return null;
				}
				foreach ( $list['files'] as $entry ) {
					foreach ( $want[ self::fold( $entry['path'] ) ] ?? array() as $path ) {
						if ( ! in_array( (int) $id, $out[ $path ] ?? array(), true ) ) {
							$out[ $path ][] = (int) $id;
						}
					}
				}
			}
			$after = (int) end( $ids );
		} while ( count( $ids ) === self::NAMED_PAGE );
		return $out;
	}

	/**
	 * The paths of the file list of an attachment of this site from its
	 * rows, without reading a file (paths(); for what a plan books).
	 *
	 * @param int $id Attachment.
	 * @return string[]|null Null where a row cannot be read or the list not whole.
	 */
	public static function paths_of( $id ) {
		$list = self::list_here( $id );
		return null === $list ? null : array_column( $list['files'], 'path' );
	}

	/**
	 * The old sizes of an attachment of this site that a new list of its
	 * files no longer names (Z8b limit 9): the files of its list here whose
	 * every role is a size of its meta (size:*), never its file, its thumb,
	 * a companion (original_image) or a backup (backup:*), and whose path
	 * the new list does not name, the letters A to Z in any case (fold()).
	 * None where the list here does not read whole.
	 *
	 * @param int      $id  Attachment.
	 * @param string[] $new The paths of the new list.
	 * @return string[] Paths relative to the uploads.
	 */
	public static function old_sizes( $id, array $new ) {
		$list = self::list_here( $id );
		$new  = array_flip( array_map( array( self::class, 'fold' ), array_map( 'strval', $new ) ) );
		$out  = array();
		foreach ( null === $list ? array() : $list['files'] as $entry ) {
			$sizes = preg_grep( '/^size:/', $entry['roles'] );
			if ( array() !== $sizes && count( $sizes ) === count( $entry['roles'] ) && ! isset( $new[ self::fold( $entry['path'] ) ] ) ) {
				$out[] = (string) $entry['path'];
			}
		}
		return $out;
	}

	/**
	 * The paths whose file name a row of this site holds (Z8b limit 9): the
	 * posts (content, excerpt, filtered content, title and guid; Codex on
	 * F5, 6), the meta of posts (except
	 * the keys of the file list of the attachments $except, which name
	 * their own sizes), and every other column of text of every table of
	 * this site (text_columns(); the Steuerung on free#179), one query per table for every name
	 * at once, the name being the last segment of its path, as the
	 * prefilter of named_by() takes it (so also in a path written with \/,
	 * in a URL or in JSON), in the collation of the table. A name of other
	 * bytes than A to Z, 0 to 9, dot, dash and underscore (it may be stored
	 * escaped) counts as named; every path does where more names are asked
	 * than ROWS_NAMES or a query fails (fail closed: null). The names go in
	 * parts of ROWS_PART, the time read before and after each query: where
	 * the search takes longer than $seconds, the names of the part it is in
	 * and of every part after it count as named, so they stay (Prüfstelle 2
	 * at the end of the Free bundle, 1: MariaDB reads the hint of the time
	 * as a comment).
	 *
	 * @param string[] $paths   Paths relative to the uploads.
	 * @param int[]    $except  The attachments whose file list is not searched.
	 * @param int      $seconds The time the search takes at most.
	 * @return string[]|null The paths named, each once; null for every one.
	 */
	public static function named_in_rows( array $paths, array $except, $seconds ) {
		global $wpdb;
		list( $names, $found ) = self::names_of( $paths );
		if ( count( $names ) > self::ROWS_NAMES || ! is_object( $wpdb ) ) {
			return null;
		}
		$until = self::now() + (float) $seconds;
		$keys  = "'" . implode( "', '", self::META_KEYS ) . "'";
		$own   = implode( ', ', array_map( 'intval', array_merge( array( 0 ), $except ) ) );
		// Every table of this site, every column of text: a list of the tables
		// that name images is never whole (sliders, forms and builders keep
		// their own; the Steuerung on free#179). Only the file lists of the
		// attachments ($except) and the tables of the takeover itself, whose
		// journal names the paths, are left out.
		$where = array();
		foreach ( self::text_columns() ?? array() as $table => $columns ) {
			$where[ $table ] = array( $columns, $wpdb->postmeta === $table ? "NOT ( post_id IN ( {$own} ) AND meta_key IN ( {$keys} ) )" : '1 = 1' );
		}
		if ( ! isset( $where[ $wpdb->posts ], $where[ $wpdb->postmeta ], $where[ $wpdb->options ] ) ) {
			return null;
		}
		$parts = array_chunk( $names, self::ROWS_PART, true );
		foreach ( $parts as $at => $part ) {
			$hit = self::named_in_part( $part, $where, $until );
			if ( null === $hit ) {
				return null;
			}
			if ( false === $hit ) {
				// Out of time: this part and the parts after it stay.
				foreach ( array_slice( $parts, $at ) as $left ) {
					foreach ( $left as $named ) {
						$found = array_merge( $found, $named );
					}
				}
				break;
			}
			$found = array_merge( $found, $hit );
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * One part of the names of named_in_rows(), one query per table: the
	 * paths named; false where the time is over before or after a query;
	 * null where a query fails.
	 *
	 * @param array<string,string[]> $names The paths by name (names_of()).
	 * @param array                  $where The tables with their columns and condition.
	 * @param float                  $until Until when.
	 * @return string[]|false|null
	 */
	private static function named_in_part( array $names, array $where, $until ) {
		global $wpdb;
		$found = array();
		foreach ( $where as $table => $of ) {
			$left = (int) floor( ( $until - self::now() ) * 1000 );
			if ( $left <= 0 ) {
				return false;
			}
			// Tables and columns as identifiers of prepare() (%i, WordPress 6.2)
			// where this WordPress knows them, so a name with a % in it is no
			// placeholder (Codex on the tables of free#179); else in backticks.
			$by_id = method_exists( $wpdb, 'quote_identifier' );
			$ident = static fn( $name ) => $by_id ? '%i' : '`' . str_replace( '`', '``', $name ) . '`';
			$hits  = array();
			$args  = array();
			foreach ( array_keys( $names ) as $i => $name ) {
				$hits[] = 'MAX( ' . implode( ' OR ', array_map( static fn( $column ) => $ident( $column ) . ' LIKE %s', $of[0] ) ) . " ) AS h{$i}";
				foreach ( $of[0] as $column ) {
					$args = array_merge( $args, $by_id ? array( $column ) : array(), array( '%' . $wpdb->esc_like( (string) $name ) . '%' ) );
				}
			}
			$args = $by_id ? array_merge( $args, array( $table ) ) : $args;
			// One query for the names of the part (MAX_EXECUTION_TIME: MySQL ends
			// it at the time left, MariaDB reads it as a comment).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tables and columns as %i or in backticks, keys constant, placeholders built above.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT /*+ MAX_EXECUTION_TIME({$left}) */ " . implode( ', ', $hits ) . ' FROM ' . $ident( $table ) . " WHERE {$of[1]}", $args ), ARRAY_N );
			if ( '' !== (string) $wpdb->last_error || ! is_array( $row ) ) {
				return null;
			}
			if ( self::now() > $until ) {
				return false;
			}
			foreach ( array_values( $names ) as $i => $named ) {
				$found = '1' === (string) ( $row[ $i ] ?? '' ) ? array_merge( $found, $named ) : $found;
			}
		}
		return $found;
	}

	/**
	 * The columns of text of every table of this site (named_in_rows()):
	 * the tables whose name begins with the prefix of the site, without the
	 * tables of the takeover (AB_MCP_Sync_Schema::TABLES), each with its
	 * columns of type char, varchar, text of any size and json (MySQL; in
	 * MariaDB json is longtext), as the schema of the database names them.
	 *
	 * @return array<string,string[]>|null By table; null where the schema does not read.
	 */
	private static function text_columns() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the schema of this database, read each search.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s AND DATA_TYPE IN ( 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json' ) ORDER BY TABLE_NAME, ORDINAL_POSITION", $wpdb->esc_like( (string) $wpdb->prefix ) . '%' ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return null;
		}
		$own = array_map( static fn( $name ) => $wpdb->prefix . $name, array_values( AB_MCP_Sync_Schema::TABLES ) );
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( (string) $row['t'], $own, true ) ) {
				$out[ (string) $row['t'] ][] = (string) $row['c'];
			}
		}
		return $out;
	}

	/**
	 * @return float Seconds (named_in_rows()).
	 */
	private static function now() {
		return null !== self::$clock ? (float) call_user_func( self::$clock ) : microtime( true );
	}

	/**
	 * The paths whose file name a text of $texts holds (Z8b limit 9; Codex
	 * on F5, 1: the lines of the objects a plan writes, which no row here
	 * holds yet), the name taken as named_in_rows() takes it, the letters A
	 * to Z in any case; a name of other bytes counts as named, every path
	 * does where the search takes longer than $seconds (fail closed: null).
	 *
	 * @param string[] $paths   Paths relative to the uploads.
	 * @param string[] $texts   The texts.
	 * @param int      $seconds The time the search takes at most.
	 * @return string[]|null The paths named, each once; null for every one.
	 */
	public static function named_in_texts( array $paths, array $texts, $seconds ) {
		$until                 = microtime( true ) + (float) $seconds;
		list( $names, $found ) = self::names_of( $paths );
		foreach ( $texts as $text ) {
			$text = strtolower( (string) $text );
			foreach ( $names as $name => $named ) {
				if ( false !== strpos( $text, strtolower( (string) $name ) ) ) {
					$found = array_merge( $found, $named );
					unset( $names[ $name ] );
				}
			}
			if ( microtime( true ) > $until ) {
				return null;
			}
		}
		return array_values( array_unique( $found ) );
	}

	/**
	 * The file names of paths as the searches take them (named_in_rows(),
	 * named_in_texts()): the last segment of a path, as the prefilter of
	 * named_by() takes it; a name of other bytes than A to Z, 0 to 9, dot,
	 * dash and underscore goes with its path into the paths named at once.
	 *
	 * @param string[] $paths Paths relative to the uploads.
	 * @return array{0:array<string,string[]>,1:string[]} The paths by name, the paths named.
	 */
	private static function names_of( array $paths ) {
		$names = array();
		$found = array();
		foreach ( array_unique( array_map( 'strval', $paths ) ) as $path ) {
			$name = (string) substr( $path, (int) strrpos( '/' . $path, '/' ) );
			if ( 1 === preg_match( '/^[A-Za-z0-9._-]+\z/', $name ) ) {
				$names[ $name ][] = $path;
			} else {
				$found[] = $path;
			}
		}
		return array( $names, $found );
	}

	/**
	 * The file list of an attachment of this site from its rows, as paths()
	 * works it out, without reading a file (paths_of(), old_sizes()).
	 *
	 * @param int $id Attachment.
	 * @return array{files:array,problems:array}|null Null where a row cannot be read or the list not whole.
	 */
	private static function list_here( $id ) {
		$raw = array();
		foreach ( self::META_KEYS as $key ) {
			$values = AB_MCP_Sync_Rows::meta_values( 'post', (int) $id, $key );
			if ( null === $values ) {
				return null;
			}
			$raw[ $key ] = array() === $values ? '' : $values[0];
		}
		$uploads = self::uploads();
		$meta    = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_metadata'] );
		$backup  = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_backup_sizes'] );
		if ( '' !== $uploads['problem'] || ! $meta['ok'] || ! $backup['ok'] || AB_MCP_Sync_Canon::holds_record( $raw['_wp_attached_file'] ) ) {
			return null;
		}
		return self::paths( $raw['_wp_attached_file'], $meta['value'], $backup['value'], $uploads['dir'] );
	}

	/* ---------------------------------------------------------- private */

	/**
	 * An absolute path under the uploads as its path relative to them, as
	 * _wp_relative_upload_path() stores it; any other path as it is.
	 *
	 * @param string $path    Path as stored.
	 * @param string $basedir The uploads folder, without a trailing slash.
	 * @return string
	 */
	private static function under( $path, $basedir ) {
		$path  = (string) $path;
		$under = rtrim( (string) $basedir, '/' ) . '/';
		if ( '' !== $path && '/' === $path[0] && '/' !== $under && 0 === strpos( $path, $under ) && strlen( $path ) > strlen( $under ) ) {
			return (string) substr( $path, strlen( $under ) );
		}
		return $path;
	}

	/**
	 * A path as named_by() compares it (GD-7-13): the letters A to Z in lower
	 * case, every other byte as it is. On a host whose file system does not
	 * tell upper from lower case Bild.JPG and bild.jpg are one file;
	 * Müller.jpg and Möller.jpg stay two. Not folded, a limit
	 * GRENZEN-MEDIEN.md names: a letter beyond ASCII in another case (Ü ü),
	 * and the normal forms of Unicode (ä as one character or as a and a
	 * combining mark).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function fold( $path ) {
		return strtr( (string) $path, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
	}

	/**
	 * @param string $problem Problem.
	 * @param string $cause   Cause.
	 * @return array{dir:string,problem:string,cause:string}
	 */
	private static function uploads_problem( $problem, $cause ) {
		return array(
			'dir'     => '',
			'problem' => (string) $problem,
			'cause'   => (string) $cause,
		);
	}

	/**
	 * @param string $text Part of a path.
	 * @return bool Whether it holds a NUL, a control character or a backslash.
	 */
	private static function bad_bytes( $text ) {
		return 1 === preg_match( '/[\x00-\x1F\x7F\\\\]/', (string) $text );
	}

	/**
	 * Whether a stored name may go into a path at all: not empty, no scheme
	 * of a stream wrapper, no NUL, control character or backslash, not
	 * absolute, no "..". Asked before any function of a path or of the file
	 * system sees the name.
	 *
	 * @param string $name Name as stored.
	 * @return bool
	 */
	private static function plain_name( $name ) {
		$name = (string) $name;
		if ( '' === $name || self::bad_bytes( $name ) || '/' === $name[0] || 1 === preg_match( self::SCHEME, $name ) ) {
			return false;
		}
		return ! in_array( '..', explode( '/', $name ), true );
	}

	/**
	 * path_join() for paths plain_name() let through, or that start with
	 * the uploads folder: an absolute path stays, any other is put below
	 * the base. Without path_is_absolute(), which asks the file system
	 * (realpath(), is_dir() of a stream).
	 *
	 * @param string $base Base.
	 * @param string $path Path.
	 * @return string
	 */
	private static function join( $base, $path ) {
		$path = (string) $path;
		return '' !== $path && '/' === $path[0] ? $path : rtrim( (string) $base, '/' ) . '/' . $path;
	}

	/**
	 * One file of the list, relative to basedir, once per path with all its
	 * roles.
	 *
	 * @param array  $files    Files by path.
	 * @param array  $problems Problems.
	 * @param string $full     Path as the core works it out.
	 * @param string $role     Role.
	 * @param string $basedir  Uploads folder.
	 */
	private static function add( array &$files, array &$problems, $full, $role, $basedir ) {
		$full = (string) $full;
		$rel  = '';
		if ( '' !== $basedir && 0 === strpos( $full, $basedir . '/' ) ) {
			$rel = substr( $full, strlen( $basedir ) + 1 );
			// path_join( '.', … ) of a backup in the uploads folder itself.
			while ( 0 === strpos( $rel, './' ) ) {
				$rel = substr( $rel, 2 );
			}
		}
		if ( ! self::safe_path( $rel ) ) {
			$problems[] = array(
				'path'    => '' === $rel ? $full : $rel,
				'role'    => $role,
				'problem' => 'unsafe',
			);
			return;
		}
		if ( ! isset( $files[ $rel ] ) ) {
			$files[ $rel ] = array(
				'path'  => $rel,
				'roles' => array(),
			);
		}
		$files[ $rel ]['roles'][] = $role;
	}

	/**
	 * Why an existing source breaks the rules: '' when it does not, else
	 * missing, link or not_file.
	 *
	 * @param string $root Resolved basedir.
	 * @param string $rel  Relative path (safe_path()).
	 * @return string
	 */
	private static function source_problem( $root, $rel ) {
		$at = $root;
		foreach ( explode( '/', $rel ) as $segment ) {
			$at .= '/' . $segment;
			if ( is_link( $at ) ) {
				return 'link';
			}
			if ( ! file_exists( $at ) ) {
				return 'missing';
			}
		}
		$real = realpath( $at );
		if ( false === $real || $real !== $root . '/' . $rel ) {
			return 'link';
		}
		return 'file' === filetype( $real ) ? '' : 'not_file';
	}

	/**
	 * The folders of the uploads the media path lays no file of an
	 * attachment in (AB_MCP_Sync_Decision::guard_locks(),
	 * AB_MCP_Sync_Push::media_locks()): those of the environment
	 * (AB_MCP_Sync_Env::compare()) and those of the field guards of the
	 * inventory (guards_here()), each where given; null where neither is
	 * (the guards of the staging site not known,
	 * AB_MCP_Sync_Env::guards_path()). Z8b, the media path after limit 12,
	 * Steuerung 14.12. 11:15 (c2). An environment of a staging site that
	 * named no guard outside the year folders (a version before
	 * AB_MCP_Sync_Env::GUARDS_FORM, $known false) and no field guards: every
	 * folder other than a year folder as well (''), never one taken as
	 * unguarded that may hold the downloads of a shop (Codex at the end of
	 * the Free bundle).
	 *
	 * @param string[]|null $env   The folders of compare(), null without an environment.
	 * @param array[]|null  $field The field guards of the inventory, null without it.
	 * @param bool          $known guards_known of compare(): the staging site named its guards in every folder.
	 * @return string[]|null
	 */
	public static function guarded_of( $env, $field, $known = true ) {
		if ( null === $env && null === $field ) {
			return null;
		}
		$unknown = null === $field && ! $known ? array( '' ) : array();
		return array_values( array_unique( array_merge( (array) $env, null === $field ? $unknown : self::guards_here( $field ) ) ) );
	}

	/**
	 * The field guards of a package of the inventory of this staging site
	 * (AB_MCP_Sync_Export::make(), the first package of a series; Z8b, the
	 * media path after limit 12, Steuerung 14.12. 11:15 (c2)): each file of
	 * the server in a folder of the uploads (AB_MCP_Sync_Env::GUARDS, a name
	 * in any case, as AB_MCP_Sync_Env::upload_pick() takes it) as its folder
	 * ('' the top, else with a slash at its end), its name and the SHA-256
	 * of its bytes, ascending by folder and name; a link is not gone into,
	 * nor what guard_skip() leaves out. No environment is read for it. Null,
	 * the field left out, where the uploads cannot be used, are not walked
	 * whole within GUARD_WALK folders and GUARD_SECONDS, a file of the
	 * server does not read (guard_files()), the files are more than
	 * MAX_GUARDS, a folder of one is not plain (guard_folder()) or a
	 * credential holds its name (guards_named()): the production site then
	 * locks as without it.
	 *
	 * @return array<int,array{0:string,1:string,2:string}>|null
	 */
	public static function guards_field() {
		$uploads = self::uploads();
		$root    = rtrim( (string) $uploads['dir'], '/' );
		if ( '' !== $uploads['problem'] || ! is_dir( $root ) ) {
			// No uploads yet: no folder guarded.
			return '' === $uploads['problem'] && ! file_exists( $root ) ? array() : null;
		}
		$until = microtime( true ) + self::GUARD_SECONDS;
		$todo  = array( '' );
		$out   = array();
		for ( $seen = 1; array() !== $todo; $seen++ ) {
			$rel   = (string) array_pop( $todo );
			$dir   = $root . '/' . $rel;
			$names = $seen <= self::GUARD_WALK && microtime( true ) < $until ? @scandir( $dir ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder that does not read ends the walk.
			$files = false === $names ? false : self::guard_files( $dir, $names );
			if ( false === $files || ( array() !== $files && ( count( $out ) + count( $files ) > self::MAX_GUARDS || ! self::guard_folder( $rel ) ) ) ) {
				return null;
			}
			foreach ( $files as $file ) {
				$out[] = array( $rel, $file[0], $file[1] );
			}
			foreach ( $names as $name ) {
				if ( '.' !== $name && '..' !== $name && ! self::guard_skip( $rel, (string) $name ) && is_dir( $dir . $name ) && ! is_link( $dir . $name ) ) {
					$todo[] = $rel . $name . '/';
				}
			}
		}
		return self::guards_named( $out );
	}

	/**
	 * The entries of the field guards in their order (guard_order()), or
	 * null, the field left out, where a credential holds the name of one of
	 * their folders (AB_MCP_Sync_Env::held(), as for a name of the
	 * inventory, AB_MCP_Sync_Env::path_name()): no name of such a folder
	 * leaves the staging site, the production site then locks as without
	 * the field (Nachtrag am Bündelende (1), Steuerung 14.12. 12:43).
	 *
	 * @param array[] $out The entries (guards_field()).
	 * @return array[]|null
	 */
	private static function guards_named( array $out ) {
		$extra = AB_MCP_Redactor::extra_keys();
		foreach ( array_unique( array_column( $out, 0 ) ) as $folder ) {
			if ( null !== AB_MCP_Sync_Env::held( (string) $folder, $extra ) ) {
				return null;
			}
		}
		usort( $out, array( __CLASS__, 'guard_order' ) );
		return $out;
	}

	/**
	 * Whether guards_field() leaves a folder out, as the reading of the
	 * environment does (AB_MCP_Sync_Env::upload_pick()): at the top the fonts
	 * and the folders of AlphaBridge (its protected store among them, whose
	 * name is never given out), and a cache of a builder
	 * (AB_MCP_Sync_Env::UPLOAD_CACHES, in any spelling).
	 *
	 * @param string $rel  The folder it lies in ('' the top, else with a slash at its end).
	 * @param string $name Its name.
	 * @return bool
	 */
	private static function guard_skip( $rel, $name ) {
		return isset( AB_MCP_Sync_Env::UPLOAD_CACHES[ strtolower( $rel . $name ) ] ) || ( '' === $rel && ( 'fonts' === $name || in_array( $name, AB_MCP_Sync_Env::OWN_UPLOADS, true ) || 0 === strpos( $name, AB_MCP_Sync_Env::OWN_UPLOADS_PREFIX ) ) );
	}

	/**
	 * The folders of the field guards of the staging site (guards_field(),
	 * AB_MCP_Sync_Proposal::compose()) where this site does not hold a file
	 * of the server of the field the same at the same place (missing, other
	 * bytes, a link, or not read): AB_MCP_Sync_Env::guarded() from the
	 * inventory, a file of the server more here guards no less (Z8b, the
	 * media path after limit 12, Steuerung 14.12. 11:15 (c2)); every folder
	 * of the field where the uploads of this site cannot be used.
	 *
	 * @param array[] $field The field (guards_shaped()).
	 * @return string[]
	 */
	public static function guards_here( array $field ) {
		$uploads = self::uploads();
		$out     = array();
		foreach ( $field as $entry ) {
			$full = rtrim( (string) $uploads['dir'], '/' ) . '/' . $entry[0] . $entry[1];
			$here = '' === $uploads['problem'] && is_file( $full ) && ! is_link( $full ) ? @hash_file( 'sha256', $full ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that does not read is not the same.
			if ( ! is_string( $here ) || ! hash_equals( $entry[2], $here ) ) {
				$out[] = $entry[0];
			}
		}
		return $out;
	}

	/**
	 * The files of the server (AB_MCP_Sync_Env::GUARDS, a name in any case)
	 * in a folder, each as its name and the SHA-256 of its bytes; false
	 * where one does not read (a link, or no plain file that reads: never
	 * taken as no guard). A folder of such a name is no file of the server
	 * (AB_MCP_Sync_Env::upload_pick()).
	 *
	 * @param string   $dir   The folder, with a slash at its end.
	 * @param string[] $names Its entries (scandir()).
	 * @return array<int,array{0:string,1:string}>|false
	 */
	private static function guard_files( $dir, array $names ) {
		$files = array();
		foreach ( $names as $name ) {
			$full = $dir . $name;
			if ( ! in_array( strtolower( (string) $name ), AB_MCP_Sync_Env::GUARDS, true ) || ( is_dir( $full ) && ! is_link( $full ) ) ) {
				continue;
			}
			$sha = is_link( $full ) || ! is_file( $full ) ? false : @hash_file( 'sha256', $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that does not read is answered.
			if ( ! is_string( $sha ) ) {
				return false;
			}
			$files[] = array( (string) $name, $sha );
		}
		return $files;
	}

	/**
	 * The order of the field guards: by folder, then by name.
	 *
	 * @param array $a An entry.
	 * @param array $b Another.
	 * @return int
	 */
	private static function guard_order( $a, $b ) {
		$by = strcmp( $a[0], $b[0] );
		return 0 !== $by ? $by : strcmp( $a[1], $b[1] );
	}

	/**
	 * Whether a value is a field guards as guards_field() writes it: a list
	 * of at most MAX_GUARDS entries of a plain folder (guard_folder()), a
	 * name of AB_MCP_Sync_Env::GUARDS in any case and a SHA-256, strictly
	 * ascending by folder and name (AB_MCP_Sync_Manifest::shape(): signed
	 * with the package of the inventory).
	 *
	 * @param mixed $value The field.
	 * @return bool
	 */
	public static function guards_shaped( $value ) {
		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > self::MAX_GUARDS ) {
			return false;
		}
		$last = null;
		foreach ( $value as $entry ) {
			if ( ! is_array( $entry ) || array( 0, 1, 2 ) !== array_keys( $entry ) || ! is_string( $entry[0] ) || ! is_string( $entry[1] ) || ! is_string( $entry[2] ) || ! self::guard_folder( $entry[0] ) || ! in_array( strtolower( $entry[1] ), AB_MCP_Sync_Env::GUARDS, true ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $entry[2] ) || ( null !== $last && self::guard_order( $last, $entry ) >= 0 ) ) {
				return false;
			}
			$last = $entry;
		}
		return true;
	}

	/**
	 * Whether a folder of the uploads is plain for the field guards: '' the
	 * top, or names in UTF-8, each with a slash at its end, none of them .
	 * or .., without a backslash or a control character, at most
	 * MAX_GUARD_PATH bytes.
	 *
	 * @param string $folder The folder.
	 * @return bool
	 */
	private static function guard_folder( $folder ) {
		return '' === $folder || ( strlen( $folder ) <= self::MAX_GUARD_PATH && 1 === preg_match( '//u', $folder ) && 1 === preg_match( '#^(?:(?!\.\.?/)[^/\\\\\x00-\x1F\x7F]+/)+\z#', $folder ) );
	}
}
