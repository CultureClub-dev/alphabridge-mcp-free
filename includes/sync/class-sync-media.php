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
 * value for it. Where code decides it (a filter on upload_dir or on the
 * option upload_path, a network of sites), the attachments lock
 * (attachment:uploads_by_code).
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

	/**
	 * The letters beyond ASCII whose other case is an ASCII letter (İ ı ſ K
	 * for i, i, s, k), and ß ẞ for ss: as fold() writes them.
	 */
	const FOLD = array(
		"\u{0130}" => 'i',
		"\u{0131}" => 'i',
		"\u{017F}" => 's',
		"\u{212A}" => 'k',
		"\u{00DF}" => 'ss',
		"\u{1E9E}" => 'ss',
	);

	/**
	 * The hooks through which code changes the basedir of wp_upload_dir():
	 * its filter, and the filters get_option() and wp_load_alloptions() run
	 * on the option upload_path (wp-includes/option.php).
	 */
	const UPLOAD_HOOKS = array( 'upload_dir', 'pre_option_upload_path', 'pre_option', 'default_option_upload_path', 'option_upload_path', 'pre_wp_load_alloptions', 'pre_cache_alloptions', 'alloptions' );

	/**
	 * The uploads folder of this site as wp_upload_dir() gives its basedir,
	 * worked out from the stored row of upload_path and the constants as
	 * _wp_upload_dir() of WordPress 7.1.3 does on a single site: an empty
	 * upload_path or wp-content/uploads is WP_CONTENT_DIR/uploads, a path
	 * that does not start with ABSPATH is joined to it, UPLOADS replaces
	 * all of it. The value of the row is read raw and unpacked without
	 * classes; get_option() would trim it after maybe_unserialize().
	 *
	 * @return array{dir:string,problem:string,cause:string} problem: '' (dir
	 *         is the folder), by_code (cause names the hook, or multisite),
	 *         php_object, unreadable or unsafe (cause upload_path).
	 */
	public static function uploads() {
		if ( is_multisite() ) {
			return self::uploads_problem( 'by_code', 'multisite' );
		}
		foreach ( self::UPLOAD_HOOKS as $hook ) {
			if ( has_filter( $hook ) ) {
				return self::uploads_problem( 'by_code', 'filter:' . $hook );
			}
		}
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
	 * three keys, so an attachment whose rows do not hold it in any case
	 * names no such path), then the list of each candidate worked out as the
	 * core does (paths()) from its rows and compared as a file system that
	 * does not tell upper from lower case may take a path (fold(), GD-7-13:
	 * on such a host Bild.JPG and bild.jpg are one file), a page of
	 * candidates at a time. A candidate whose list cannot be read whole, more
	 * candidates than $max, or rows that cannot be read: null (fail closed).
	 *
	 * @param string[] $paths  Paths relative to the uploads.
	 * @param int      $except The attachment written (0 for a new one).
	 * @param int      $max    Candidates read at most.
	 * @return array<string,int[]>|null Path as asked => the attachments
	 *         naming it in any case, each once.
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
			$want[ self::fold( $path ) ][] = $path;
			// The pieces of the folded name in their order, between what
			// LOWER() may not give back as fold() writes it, with any
			// collation, a binary one too (GD-7-13): an i, k or s may be
			// stored as İ ı ſ K ß ẞ, a character beyond ASCII in another
			// case and other bytes; % stands for them.
			$pieces  = (array) preg_split( '/[iks\x80]+/', self::fold( false === $at ? $path : (string) substr( $path, $at + 1 ) ) );
			$likes[] = 'LOWER( pm.meta_value ) LIKE %s';
			$args[]  = '%' . implode( '%', array_map( array( $wpdb, 'esc_like' ), $pieces ) ) . '%';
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
		return array_column( self::paths( $raw['_wp_attached_file'], $meta['value'], $backup['value'], $uploads['dir'] )['files'], 'path' );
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
	 * A path as a file system that does not tell upper from lower case may
	 * take it (GD-7-13), coarser than any: ASCII letters in lower case, the
	 * letters of FOLD as it writes them, and every other character beyond
	 * ASCII (a byte that starts none as well) as one and the same mark. So
	 * two paths that differ in case alone fold alike (Ä ä, Σ σ ς, I ı, SS ß),
	 * in any version of Unicode and without mbstring; a few that differ in
	 * more do as well (Müller, Möller): named_by() rather names an attachment
	 * too many than misses one. Not folded: a letter a full case folding
	 * writes as two others (ﬁ as fi), and the normal forms of Unicode (ä as
	 * a and a combining mark).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function fold( $path ) {
		$path = strtr( strtr( (string) $path, self::FOLD ), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
		return (string) preg_replace( '/[\xC0-\xFF][\x80-\xBF]*|[\x80-\xBF]/', "\x80", $path );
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
}
