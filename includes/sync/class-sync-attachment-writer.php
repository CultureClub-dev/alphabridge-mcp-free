<?php
/**
 * The write side of the kind attachment (contract A of the plan of
 * 01.11.2026; Z8 branch 10, decisions 16, 17, 23, 26 and 28): what a step of
 * a run writes for one attachment and its files, how it is backed up, read
 * back and put back. The engine picks it by the kind
 * (AB_MCP_Sync_Engine::WRITERS), with the same methods as the writers of the
 * kinds post and term.
 *
 * AN ATTACHMENT IS A POST WITH FILES. Its row, its meta and its terms go
 * the ways of the kind post (AB_MCP_Sync_Post_Writer: the row through
 * wp_insert_attachment() and wp_update_post() with both date columns and
 * edit_date, meta through the metadata API, terms through
 * wp_set_object_terms(); the journal, the backup, the read back and the
 * way back by part, byte for byte conditional, as there). What is its own:
 *
 *  - THE FILES (decision 26). The target names its file list (the files of
 *    the staging attachment, each by its path relative to the uploads, its
 *    size and its SHA-256, AB_MCP_Sync_Media). For each: where this site has
 *    the same file at the path byte for byte, nothing is written (present);
 *    where it has nothing, the step lays it exclusively (fopen 'xb'), as
 *    the run's own; where it has another file, a link or anything else, the
 *    attachment is locked (attachment:replace_file, attachment:unsafe_path,
 *    Z8b): nothing is ever written over, and nothing deleted, not even a
 *    file of the run's own. A path another attachment of this site names is
 *    locked (attachment:shared_path): a deletion of the one would take the
 *    other's file. The files come from the packages of media of the run
 *    (AB_MCP_Sync_Media_Package); every file is first provided whole in a
 *    temporary file of this request, checked against its size and SHA-256
 *    and by its content (wp_check_filetype_and_ext() with the types this
 *    account may upload, as the core checks an upload;
 *    attachment:file_type), then laid one after the other, the journal saved
 *    before each. Where one fails, the files laid before it stay as the
 *    run's own (named with their paths), and the row is not written: the
 *    attachment is not made. The sizes are not made anew: the files are
 *    those the staging site made.
 *  - THE OWN META (decision 28: «die Schlüssel der Medien-Art in ihrer
 *    Art»): _wp_attached_file, _wp_attachment_metadata,
 *    _wp_attachment_backup_sizes and _wp_attachment_image_alt are protected
 *    keys map_meta_cap refuses to anyone; WordPress writes them with the
 *    right to the attachment (edit_post; the alternative text so in the
 *    media library and the REST API), and the three that name files as an
 *    upload does (upload_files). So does this writer, forward and on the way
 *    back (restore_right()), through the metadata API: an optimizer that
 *    hooks wp_update_attachment_metadata does not run on a takeover, and
 *    where a hook of this site changes a file or a value all the same, the
 *    object deviates (its hash holds every file of its list). The file of a
 *    new attachment goes with its row (wp_insert_attachment() with the file,
 *    as an upload makes it). Any other key follows the rule of the kind
 *    post (map_meta_cap at the attachment; a new attachment only with keys
 *    whose right follows the attachment).
 *  - THE PARENT (decision 16: a weak reference). The post an attachment
 *    hangs under is written by a step of its own after that post where the
 *    same run creates it (the parent step of the plan): the attachment is
 *    made unattached first, its pair takes the staging base of that state
 *    (so a report sees it as changed on staging until the parent step went
 *    through), and the parent step writes the whole target. A parent
 *    without a pair that the run does not create locks the attachment
 *    (post:reference_unmapped).
 *  - THE STATUSES: inherit (the status of an upload) and private.
 *
 * Messages and notes are in gettext, in the language of the site as they
 * arise (a note is stored in the journal as it was written); error codes,
 * states, kinds and the names of parts stay as the tools name them. Each
 * names the way.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-post-writer.php';
require_once __DIR__ . '/class-sync-media.php';
require_once __DIR__ . '/class-sync-media-package.php';
require_once __DIR__ . '/class-sync-media-replace.php';
require_once __DIR__ . '/class-sync-run.php';
require_once __DIR__ . '/class-sync-env.php';

/**
 * Class AB_MCP_Sync_Attachment_Writer
 */
final class AB_MCP_Sync_Attachment_Writer {

	/** The post type. */
	const TYPE = 'attachment';

	/** The statuses a target may have: an upload's, and private. */
	const STATUSES = array( 'inherit', 'private' );

	/**
	 * The meta keys of the kind attachment with a rule of their own (see the
	 * class): written through the metadata API with the right to the
	 * attachment, never through map_meta_cap.
	 */
	const OWN_META = array( '_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes', '_wp_attachment_image_alt' );

	/** Of OWN_META, the keys that name the files of the list: a change of them needs upload_files as well. */
	const FILE_META = AB_MCP_Sync_Media::META_KEYS;

	/** The taxonomies of terms on an attachment this version writes (a site that registers them for attachments). */
	const TAXONOMIES = array( 'category', 'post_tag' );

	/** The rules a value before is composed by, as the kind post. */
	const VALUE_RULES = AB_MCP_Sync_Post_Writer::VALUE_RULES;

	/** Bytes of the files one step lays at most: those of one package of media. */
	const MAX_BYTES = AB_MCP_Sync_Media_Package::MAX_BYTES;

	/** Attachments a check of shared paths reads at most beside the one written (named_by()); more is fail closed. */
	const SHARED_MAX = 20000;

	/** Called right before a file is opened to be laid (open) and right after its bytes are written (written): callable( string $full, string $when ): void. Set by tests only (another hand between the check and the open, or as the file is written). */
	public static $probe = null;

	/** Seconds what the copy said of its files stands within one «Undo» (asked_once()); then it is asked again. */
	const SAID_FOR = 300;

	/** What asks the copy for its files (copy_has()); null for AB_MCP_Sync_Fetcher. Set by tests only. */
	public static $fetcher = null;

	/** @var array|null While asked_once() runs: what the copy said (said; null before it was asked), the images nothing here used (unused), and what names those to ask for together (made: made_in()). */
	private static $once = null;

	/** @var array What take_out() said last of a file it left, what that waits for (stays_for()), and what uses it (stays_at()). */
	private static $stays = array( '', '' );

	/* ------------------------------------------------------------ prepare */

	/**
	 * The lock of the plan for an entry of an attachment, or null (rule of
	 * the seam, D4, asked by AB_MCP_Sync_Push::verdict()).
	 *
	 * @param array    $entry    The entry of the report.
	 * @param bool     $as_draft Whether it is taken over as draft.
	 * @param callable $lock     The lock of verdict(): reason, stage.
	 * @return array|null
	 */
	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		unset( $entry );
		// An attachment with its files (branch 10): no choice «as draft».
		if ( $as_draft ) {
			return $lock( __( 'An attachment has no status draft: leave it out of as_draft.', 'alphabridge-mcp' ) );
		}
		return null;
	}

	/**
	 * What the plan holds of an attachment beside what every kind has (rule
	 * of the seam, D4, asked by AB_MCP_Sync_Push::plan()): its file list,
	 * the bytes of the files it may lay in its size, and its parent, a weak
	 * reference.
	 *
	 * @param array $item The item of the plan (op, live_ref, size).
	 * @param array $line Its line of the package of objects (form, refs).
	 * @return array The item.
	 */
	public static function plan_item( array $item, array $line ) {
		// The bytes of the files it may lay besides its rows (decision 8:
		// the new media files are booked, with their temporary copies):
		// of an attachment here only those its list here does not name
		// (a file at a path it names is never written over); and its file
		// list for the paths two objects of the run would share (branch 10).
		$listed = 'update' === $item['op'] ? AB_MCP_Sync_Media::paths_of( (int) $item['live_ref'] ) : array();
		$item['files'] = array();
		foreach ( isset( $line['form']['files'] ) && is_array( $line['form']['files'] ) ? $line['form']['files'] : array() as $file ) {
			if ( is_array( $file ) && isset( $file['path'], $file['size'] ) && is_string( $file['path'] ) ) {
				$item['files'][] = $file['path'];
				if ( null === $listed || ! in_array( $file['path'], $listed, true ) ) {
					$item['size'] += (int) $file['size'];
				} else {
					// A file the list here names that the replacer may replace
					// (Z8b branch 9): where its size or SHA-256 here is not the
					// target's, read as files_plan() reads it (one that does not
					// read counts), the larger of the new and the old size; the
					// plan books twice the size, the temporary file and the copy
					// in the backup.
					// Named in replaces, which the preview shows (AB_MCP_Sync_Push::shown()).
					$here = self::bytes_here( $file['path'] );
					if ( null === $here || ! isset( $file['sha256'] ) || ! hash_equals( (string) $file['sha256'], $here['sha256'] ) || (int) $file['size'] !== $here['size'] ) {
						$item['size']      += max( (int) $file['size'], null === $here ? 0 : $here['size'] );
						$item['replaces'][] = $file['path'];
					}
				}
			}
		}
		foreach ( isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array() as $ref ) {
			if ( is_array( $ref ) && 'weak' === ( $ref['strength'] ?? null ) && 'post' === ( $ref['space'] ?? null ) && 'post_parent' === ( $ref['at'] ?? null ) && isset( $ref['id'] ) ) {
				// The parent of an attachment, a weak reference (decision 16).
				$item['weak_parent'] = (string) (int) $ref['id'];
			}
		}
		// The old sizes the new list no longer names (Z8b limit 9), searched
		// for the whole plan by retires_checked().
		$old = 'update' === $item['op'] && null !== $listed ? AB_MCP_Sync_Media::old_sizes( (int) $item['live_ref'], $item['files'] ) : array();
		if ( array() !== $old ) {
			$item['old_sizes'] = $old;
		}
		return $item;
	}

	/**
	 * The old sizes of the attachments of a plan that go into the backup of
	 * their step (Z8b limit 9; rule of the seam, D4, asked by
	 * AB_MCP_Sync_Push::media_locks() for the whole plan): of the old sizes
	 * plan_item() found, those whose file name no row of this site holds
	 * (AB_MCP_Sync_Media::named_in_rows(), one search for all of them, fail
	 * closed) and no line of an object the plan writes either (incoming(),
	 * AB_MCP_Sync_Media::named_in_texts(); Codex on F5, 1: a post the run
	 * writes after the attachment), and that lie here as a plain file go
	 * into retires, the bytes
	 * of each booked once (its copy in the backup); a named one stays where
	 * it is, named in stays. The preview shows both, the token binds
	 * retires (AB_MCP_Sync_Push::fingerprint()).
	 *
	 * @param array[] $items The items of the plan by entry number.
	 * @param array   $lines The objects of the staging site (AB_MCP_Sync_Push::lines_of()).
	 * @return array[] The items.
	 */
	public static function retires_checked( array $items, array $lines = array() ) {
		$paths = array();
		$ids   = array();
		foreach ( $items as $item ) {
			if ( isset( $item['old_sizes'] ) ) {
				$paths = array_merge( $paths, $item['old_sizes'] );
				$ids[] = (int) $item['live_ref'];
			}
		}
		$named = array() === $paths ? array() : AB_MCP_Sync_Media::named_in_rows( $paths, $ids, AB_MCP_Sync_Media::ROWS_SECONDS );
		$texts = null === $named || array() === $paths ? array() : self::incoming( $items, $lines );
		$also  = null === $texts ? null : AB_MCP_Sync_Media::named_in_texts( $paths, $texts, AB_MCP_Sync_Media::ROWS_SECONDS );
		$named = null === $named || null === $also ? null : array_merge( $named, $also );
		foreach ( $items as $n => $item ) {
			foreach ( $item['old_sizes'] ?? array() as $path ) {
				// A file not there (or no plain file) neither goes nor is named.
				$here = null === $named || in_array( $path, $named, true ) ? 'named' : self::bytes_here( $path );
				if ( 'named' === $here ) {
					$items[ $n ]['stays'][] = $path;
				} elseif ( null !== $here ) {
					$items[ $n ]['retires'][] = $path;
					$items[ $n ]['size']     += $here['size'];
				}
			}
			unset( $items[ $n ]['old_sizes'] );
		}
		return $items;
	}

	/**
	 * The lines of the objects a plan writes, each as one text (retires_checked();
	 * Codex on F5, 1): what the staging site sent of each, its content, its
	 * meta, its option; null where one is not there (fail closed).
	 *
	 * @param array[] $items The items of the plan.
	 * @param array   $lines The objects of the staging site.
	 * @return string[]|null
	 */
	private static function incoming( array $items, array $lines ) {
		$texts = array();
		foreach ( $items as $item ) {
			// A step remove writes nothing of the staging site and has no line
			// (a font removed on staging; Codex at the end of the Free bundle).
			if ( 'remove' === ( $item['op'] ?? '' ) ) {
				continue;
			}
			$line = AB_MCP_Sync_Engine::line_of( $item, $lines );
			if ( is_wp_error( $line ) ) {
				return null;
			}
			$texts[] = serialize( $line ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- a text to search, never stored.
		}
		return $texts;
	}

	/**
	 * The first file of the list of the attachment that the run would lay or
	 * write over (one this site does not hold the same at its path, by size
	 * and SHA-256, read as plan_item() reads it) in a folder of the uploads
	 * a file of the server guards on the staging site and not here
	 * (AB_MCP_Sync_Env::guards_path(), the folders of the report), or null:
	 * its file, its sizes, its backups and its companions, wherever they lie
	 * (Z8b, the media path after limit 12, Steuerung 14.12. 11:15 (a)); a
	 * change of its rows only, every file there already, never (c1). Rule of
	 * the seam (D4), asked by AB_MCP_Sync_Push::media_locks(), which locks it.
	 * A path in the byte form of the canon (~b) is read as files_of() lays it
	 * (AB_MCP_Sync_Post_Writer::bytes(); Nachtrag am Bündelende (2)).
	 *
	 * @param array         $line    Its line of the package of objects (form).
	 * @param string[]|null $guarded The folders of the report (null: not known).
	 * @return string|null The path.
	 */
	public static function guarded_write( array $line, $guarded ) {
		foreach ( isset( $line['form']['files'] ) && is_array( $line['form']['files'] ) ? $line['form']['files'] : array() as $file ) {
			$path = is_array( $file ) && isset( $file['path'] ) ? AB_MCP_Sync_Post_Writer::bytes( $file['path'] ) : '';
			if ( '' === $path || ! AB_MCP_Sync_Env::guards_path( $path, $guarded ) ) {
				continue;
			}
			$here = self::bytes_here( $path );
			if ( null === $here || ! isset( $file['sha256'], $file['size'] ) || ! hash_equals( (string) $file['sha256'], $here['sha256'] ) || (int) $file['size'] !== $here['size'] ) {
				return $path;
			}
		}
		return null;
	}

	/**
	 * The first file of the list of the attachment that the run would lay
	 * (this site does not hold the same at its path, by size and SHA-256,
	 * read as files_plan() reads it) and that no package of media of the run
	 * carries as the report compared it, or null: what files_plan() refuses
	 * at the check (ab_mcp_sync_media_missing), known to the plan of one
	 * piece before its steps (T2-P2c). Rule of the seam (D4), asked by
	 * AB_MCP_Sync_Push::piece_media().
	 *
	 * @param array $line  Its line of the package of objects (form).
	 * @param array $item  Its item of the plan (staging_ref).
	 * @param array $media The index of the packages of media (AB_MCP_Sync_Engine::lines()).
	 * @return string|null The path.
	 */
	public static function media_missing( array $line, array $item, array $media ) {
		foreach ( isset( $line['form']['files'] ) && is_array( $line['form']['files'] ) ? $line['form']['files'] : array() as $file ) {
			$path = is_array( $file ) && isset( $file['path'] ) ? AB_MCP_Sync_Post_Writer::bytes( $file['path'] ) : '';
			if ( '' === $path || ! isset( $file['sha256'], $file['size'] ) ) {
				continue;
			}
			$here = self::bytes_here( $path );
			$in   = $media[ (string) $item['staging_ref'] . "\0" . $path ] ?? null;
			if ( ( null === $here || ! hash_equals( (string) $file['sha256'], $here['sha256'] ) || (int) $file['size'] !== $here['size'] ) && ( null === $in || ! hash_equals( (string) $file['sha256'], (string) $in['sha256'] ) || (int) $file['size'] !== (int) $in['size'] ) ) {
				return $path;
			}
		}
		return null;
	}

	/**
	 * The paths two attachments of the run name, each with the entry
	 * numbers of the attachments that name it (rule of the seam, D4, asked
	 * by AB_MCP_Sync_Push::plan(), which locks them).
	 *
	 * @param array $items The items of the plan by entry number.
	 * @return array<string,int[]> Path => entry numbers.
	 */
	public static function shared_paths( array $items ) {
		// The attachments of the run (branch 10): a path two of them name is
		// shared (attachment:shared_path), both are locked; an attachment
		// here whose new parent the run creates comes after that post (an
		// order, a cycle locked); a new one hangs under it by a parent step
		// after both (decision 16: the weak reference).
		$by_path = array();
		foreach ( $items as $n => $item ) {
			foreach ( 'attachment' === $item['kind'] && isset( $item['files'] ) ? array_unique( $item['files'] ) : array() as $path ) {
				$by_path[ $path ][] = $n;
			}
		}
		$shared = array();
		foreach ( $by_path as $path => $ns ) {
			if ( count( $ns ) < 2 ) {
				continue;
			}
			$shared[ $path ] = $ns;
		}
		return $shared;
	}

	/**
	 * Whether an attachment is an object of the space of posts, a parent
	 * another attachment may hang under (rule of the seam, N-c no. 2, asked
	 * by AB_MCP_Sync_Push::plan()): it is; the poster image of a new video
	 * hangs under the video (GitHub Codex on free#140, P2).
	 *
	 * @param array $item The item of the plan.
	 * @return bool
	 */
	public static function made_in_posts( array $item ) {
		unset( $item );
		return true;
	}

	/**
	 * What the plan sets for an attachment whose parent, a weak reference,
	 * the run creates (rule of the seam, N-c no. 3, asked by
	 * AB_MCP_Sync_Push::plan()): one here comes after that post (a
	 * reference, an order); a new one is made unattached and hangs under it
	 * by a parent step after both (decision 16). The item, and its parent
	 * step: its entry number => the entry of the parent, or none.
	 *
	 * @param array $item       The item of the plan.
	 * @param int   $n          Its entry number.
	 * @param array $made_posts The objects of the space of posts the run creates: staging ref => entry number.
	 * @return array{0:array,1:array<int,int>} The item and its parent step.
	 */
	public static function weak_parent( array $item, $n, array $made_posts ) {
		$later = array();
		if ( ! isset( $item['weak_parent'], $made_posts[ $item['weak_parent'] ] ) || $made_posts[ $item['weak_parent'] ] === $n ) {
			return array( $item, $later );
		}
		if ( 'update' === $item['op'] ) {
			$item['refs'][] = array( 'post', $item['weak_parent'] );
		} else {
			$item['parent_later'] = true;
			$later[ $n ]          = $made_posts[ $item['weak_parent'] ];
		}
		return array( $item, $later );
	}

	/**
	 * What a step writes for one attachment, from its line of the package of
	 * objects and the item of the plan (see AB_MCP_Sync_Post_Writer::
	 * target_of() for the fields): the row, the meta by key, the terms, the
	 * file list (files: path, sha256, size) and the media of the run that
	 * carry it (media), the target and its hash. In a run of one piece
	 * (T2-P2b) a parent, an image or a term its step leaves out asks no
	 * pair, and where the step writes over, the attachment keeps the value
	 * of this site there, in the target form as well (as the writer of
	 * posts: single_of(), left_out(), piece_form()); the places in left_out.
	 *
	 * @param array $line The line of the package (content, form, identity, refs).
	 * @param array $item The item of the plan (op, live_ref, parent_later; single).
	 * @param array $ctx  As for the kind post; media: the files of the packages of media of the run (AB_MCP_Sync_Engine::lines()).
	 * @return array|WP_Error
	 */
	public static function target_of( array $line, array $item, array $ctx ) {
		$type = isset( $line['identity']['post_type'] ) ? (string) $line['identity']['post_type'] : '';
		if ( self::TYPE !== $type ) {
			/* translators: %s: a post type, as WordPress names it. */
			return AB_MCP_Sync_Post_Writer::locked( 'post:other_kind', sprintf( __( 'The object is of the post type %s, in a step of the kind attachment.', 'alphabridge-mcp' ), $type ) );
		}
		$held = AB_MCP_Sync_Post_Writer::line_lock( $line );
		if ( null !== $held ) {
			return $held;
		}
		if ( ! isset( $line['content']['row'], $line['content']['meta'], $line['content']['terms'], $line['form'], $line['form']['files'] ) || ! is_array( $line['form'] ) || ! is_array( $line['form']['files'] ) ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:content_missing', __( 'The package carries no content or no file list of the attachment (a row of it could not be read on the staging site).', 'alphabridge-mcp' ) );
		}
		$row = array();
		foreach ( $line['content']['row'] as $column => $value ) {
			$row[ (string) $column ] = AB_MCP_Sync_Post_Writer::bytes( $value );
		}
		foreach ( AB_MCP_Sync_Post_Writer::WRITTEN_COLUMNS as $column ) {
			if ( ! array_key_exists( $column, $row ) ) {
				/* translators: %s: a column of the posts table (post_title, …). */
				return AB_MCP_Sync_Post_Writer::locked( 'post:content_missing', sprintf( __( 'The package names no column %s of the attachment.', 'alphabridge-mcp' ), $column ) );
			}
		}
		if ( '' !== $row['post_password'] ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:password_protected', __( 'The attachment of the staging site has a password (post_password).', 'alphabridge-mcp' ) );
		}
		$status = $row['post_status'];
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			$key = 'trash' === $status ? 'post:in_trash' : ( 'auto-draft' === $status ? 'post:auto_draft' : 'post:status_rule' );
			return AB_MCP_Sync_Post_Writer::locked(
				$key,
				'' === $status
					? __( 'The attachment of the staging site has no status.', 'alphabridge-mcp' )
					/* translators: %s: a post status, as WordPress names it. */
					: sprintf( __( 'The attachment of the staging site has the status %s.', 'alphabridge-mcp' ), $status )
			);
		}
		$create  = 'create' === ( $item['op'] ?? '' );
		$plan    = AB_MCP_Sync_Refs::plan( $ctx['map'], $ctx['addresses'], isset( $ctx['routes'] ) ? $ctx['routes'] : null );
		$changed = false;
		$pending = isset( $ctx['pending'] ) && is_array( $ctx['pending'] ) ? $ctx['pending'] : array();
		// What a run of one piece leaves out, with the values of this site.
		$single = AB_MCP_Sync_Post_Writer::single_of( $item, $ctx, self::TYPE );
		if ( is_wp_error( $single ) ) {
			return $single;
		}
		$parent = self::parent_of( (int) $row['post_parent'], $item, $plan, $pending, $single );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		list( $parent, $later ) = $parent;
		$author                 = 0;
		if ( (int) $row['post_author'] > 0 ) {
			$login  = AB_MCP_Sync_Post_Writer::login_of( $line, 'post_author' );
			$unread = false;
			$user   = null === $login ? null : AB_MCP_Sync_Post_Writer::user_by_login( $login, $ctx, $unread );
			if ( $unread ) {
				return AB_MCP_Sync_Post_Writer::unread( sprintf( 'The account %s of this site could not be read.', $login ) );
			}
			if ( null === $user ) {
				return AB_MCP_Sync_Post_Writer::locked(
					'post:author_unknown',
					null === $login
						? __( 'The package names no login of the author of the attachment (post_author).', 'alphabridge-mcp' )
						/* translators: %s: a user login. */
						: sprintf( __( 'No account of this site has the login %s of the author of the attachment.', 'alphabridge-mcp' ), $login )
				);
			}
			$author = (int) $user;
		}
		$content = AB_MCP_Sync_Refs::rewrite_content( $row['post_content'], $plan );
		$missing = AB_MCP_Sync_Post_Writer::unresolved( $content['missing'], $pending );
		if ( array() !== $missing ) {
			/* translators: %s: the references, as the tools name them (post 12, term 4, …). */
			return AB_MCP_Sync_Post_Writer::locked( 'post:reference_unmapped', sprintf( __( 'The attachment holds references without a counterpart on this site: %s.', 'alphabridge-mcp' ), self::missing_refs( $missing ) ) );
		}
		$texts = array();
		foreach ( array( 'post_title', 'post_excerpt', 'post_content_filtered' ) as $column ) {
			$texts[ $column ] = AB_MCP_Sync_Refs::rewrite_text( $row[ $column ], $plan, array(), $changed );
			$missing          = AB_MCP_Sync_Post_Writer::unresolved( $plan['missing'], $pending );
			if ( array() !== $missing ) {
				/* translators: %s: the references, as the tools name them (post 12, term 4, …). */
				return AB_MCP_Sync_Post_Writer::locked( 'post:reference_unmapped', sprintf( __( 'The attachment holds references without a counterpart on this site: %s.', 'alphabridge-mcp' ), self::missing_refs( $missing ) ) );
			}
		}
		// The meta: the own keys with their rule, the poster of an audio or a
		// video by its pair, any other by the rule of the kind post.
		$meta    = array();
		$extra   = AB_MCP_Redactor::extra_keys();
		$numbers = array();
		$acf     = $create ? AB_MCP_Sync_Post_Writer::acf_keys( $line['content']['meta'] ) : array();
		foreach ( $line['content']['meta'] as $pair ) {
			$key   = AB_MCP_Sync_Post_Writer::bytes( $pair[0] );
			$value = AB_MCP_Sync_Post_Writer::bytes( $pair[1] );
			if ( '' === $key || AB_MCP_Sync_Exclusions::post_meta( $key ) || AB_MCP_Sync_Credentials::names_credential( $key, $extra ) ) {
				continue;
			}
			if ( $create && ! in_array( $key, self::OWN_META, true ) && ( isset( $acf[ $key ] ) || ! AB_MCP_Sync_Post_Writer::new_meta_allowed( $key, self::TYPE ) ) ) {
				/* translators: %s: a meta key. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:create_with_object_meta', sprintf( __( 'The new attachment carries the meta key %s, which is protected, or whose right a plugin answers at the object only.', 'alphabridge-mcp' ), $key ) );
			}
			if ( in_array( $key, self::OWN_META, true ) && isset( $meta[ $key ] ) ) {
				// WordPress reads one value of each (get_post_meta() single).
				/* translators: %s: a meta key. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:meta_rule', sprintf( __( 'The meta key %s of the attachment has more than one row.', 'alphabridge-mcp' ), $key ) );
			}
			if ( '_thumbnail_id' === $key ) {
				// One a run of one piece leaves out asks no pair: the value of this site stays.
				if ( AB_MCP_Sync_Post_Writer::left_out( $single, 'meta:' . $key, 'post', $value, $meta, $key ) ) {
					continue;
				}
				$mapped          = 1 === preg_match( '/^[1-9][0-9]*\z/', $value ) ? AB_MCP_Sync_Refs::mapped_id( $plan, 'post', (int) $value ) : null;
				$plan['missing'] = array();
				if ( null === $mapped && isset( $pending['post'][ (int) $value ] ) ) {
					$mapped = 0;
				}
				if ( null === $mapped || isset( $meta[ $key ] ) ) {
					/* translators: %s: the id of the image on the staging site. */
					return AB_MCP_Sync_Post_Writer::locked( 'post:field_unmapped', sprintf( __( 'The image %s of the staging site the attachment shows (_thumbnail_id) has no counterpart on this site.', 'alphabridge-mcp' ), $value ), AB_MCP_Sync_Post_Writer::field_facts( $key, null === $mapped && (int) $value > 0 ? array( array( 'space' => 'post' ) ) : array() ) );
				}
				$meta[ $key ][] = (string) (int) $mapped;
				continue;
			}
			// A field that names a term a run of one piece leaves out stays out with it.
			if ( AB_MCP_Sync_Post_Writer::left_out( $single, 'meta:' . $key, 'term', $value, $meta, $key ) ) {
				continue;
			}
			$number = AB_MCP_Sync_Post_Writer::number_of( $key, $value, $line, $item, $ctx, $numbers );
			if ( is_wp_error( $number ) ) {
				return $number;
			}
			if ( null !== $number ) {
				$meta[ $key ][] = $number;
				continue;
			}
			$written = AB_MCP_Sync_Post_Writer::meta_value( $value, $plan, $changed );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			$missing = AB_MCP_Sync_Post_Writer::unresolved( $plan['missing'], $pending );
			if ( array() !== $missing ) {
				/* translators: %s: the references, as the tools name them (post 12, term 4, …). */
				return AB_MCP_Sync_Post_Writer::locked( 'post:field_unmapped', sprintf( __( 'The attachment holds references without a counterpart on this site: %s.', 'alphabridge-mcp' ), self::missing_refs( $missing ) ), AB_MCP_Sync_Post_Writer::field_facts( $key, $missing ) );
			}
			$meta[ $key ][] = $written;
		}
		$terms = self::terms_of( $line, $plan, $pending, $single );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}
		// The file list of the target: as the line names it, and as the core
		// works it out of the target's meta here (paths()): both the same, or
		// the package holds another list than its meta names.
		$files = self::files_of( $line['form']['files'] );
		if ( null === $files ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:content_missing', __( 'The file list of the package is not one the staging site writes.', 'alphabridge-mcp' ) );
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		if ( '' !== $uploads['problem'] ) {
			return self::uploads_refusal( $uploads );
		}
		$attached = isset( $meta['_wp_attached_file'][0] ) && is_string( $meta['_wp_attached_file'][0] ) ? $meta['_wp_attached_file'][0] : '';
		$listed   = AB_MCP_Sync_Media::paths(
			$attached,
			isset( $meta['_wp_attachment_metadata'][0] ) && is_array( $meta['_wp_attachment_metadata'][0] ) ? $meta['_wp_attachment_metadata'][0] : null,
			isset( $meta['_wp_attachment_backup_sizes'][0] ) && is_array( $meta['_wp_attachment_backup_sizes'][0] ) ? $meta['_wp_attachment_backup_sizes'][0] : null,
			$uploads['dir']
		);
		if ( array() !== $listed['problems'] ) {
			/* translators: %s: the problem, as the code names it. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:unsafe_path', sprintf( __( 'The file list the meta of the attachment names on this site is not one of plain paths under the uploads (%s).', 'alphabridge-mcp' ), (string) $listed['problems'][0]['problem'] ) );
		}
		$named = array_column( $listed['files'], 'path' );
		sort( $named, SORT_STRING );
		if ( array_column( $files, 'path' ) !== $named ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:content_missing', __( 'The file list of the package is not the one the meta of the attachment names.', 'alphabridge-mcp' ) );
		}
		// What the takeover leaves to its site is never written here, whatever
		// version of AlphaBridge the staging site sends it with, and also where
		// only a size or a backup of the attachment lies there: every step that
		// writes an attachment, a new one or one that is here, comes this way.
		foreach ( $named as $path ) {
			if ( AB_MCP_Sync_Env::kept_entry( $path ) ) {
				// Never its name: it may be that of a person.
				return self::uploads_refusal(
					array(
						'problem' => 'by_code',
						'cause'   => 'uploads',
					)
				);
			}
		}
		$postarr = array(
			'post_author'           => $author,
			'post_date'             => $row['post_date'],
			'post_date_gmt'         => $row['post_date_gmt'],
			'post_content'          => $content['content'],
			'post_title'            => $texts['post_title'],
			'post_excerpt'          => $texts['post_excerpt'],
			'post_status'           => $status,
			'comment_status'        => $row['comment_status'],
			'ping_status'           => $row['ping_status'],
			'post_password'         => '',
			'post_name'             => $row['post_name'],
			'post_content_filtered' => $texts['post_content_filtered'],
			'post_parent'           => $parent,
			'menu_order'            => (int) $row['menu_order'],
			'post_type'             => self::TYPE,
			'post_mime_type'        => $row['post_mime_type'],
			'edit_date'             => true,
		);
		if ( $create && '' !== $attached ) {
			// As an upload makes it: the file with the row, the guid the
			// address of the file (media_handle_upload()).
			$postarr['file'] = $attached;
			$url             = AB_MCP_Sync_Rows::uploads_url();
			if ( null !== $url ) {
				$postarr['guid'] = rtrim( (string) $url, '/' ) . '/' . $attached;
			}
		}
		if ( AB_MCP_Sync_Refs::leads_to_own_copy( array( $postarr, $meta ), $plan ) ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:reference_unmapped', AB_MCP_Sync_Post_Writer::missing_text( array( array( 'space' => 'address', 'id' => 0 ) ) ) );
		}
		$columns = array_intersect_key( $postarr, array_flip( AB_MCP_Sync_Post_Writer::WRITTEN_COLUMNS ) );
		if ( '' === $columns['post_date_gmt'] || '0000-00-00 00:00:00' === $columns['post_date_gmt'] ) {
			$columns['post_date_gmt'] = get_gmt_from_date( $columns['post_date'] );
		}
		$columns['post_author'] = (string) $columns['post_author'];
		$columns['post_parent'] = (string) $columns['post_parent'];
		$columns['menu_order']  = (string) $columns['menu_order'];
		// At a place a run of one piece leaves out, the form of this site there.
		list( $target, $left )  = AB_MCP_Sync_Post_Writer::piece_form( $line['form'], $ctx['map'], $single, $terms, self::TYPE );
		$target                 = AB_MCP_Sync_Post_Writer::numbers_here( $target, $numbers );
		$staging                = null;
		if ( $later && isset( $target['row'] ) && is_array( $target['row'] ) ) {
			// Unattached until the parent step: the target of this step, and
			// the staging base of its pair, with no parent.
			$target['row']['post_parent'] = '0';
			$form                         = $line['form'];
			if ( isset( $form['row'] ) && is_array( $form['row'] ) ) {
				$form['row']['post_parent'] = '0';
			}
			$staging = AB_MCP_Sync_Canon::hash( $form );
		}
		$prepared = array(
			'type'             => self::TYPE,
			'op'               => $create ? 'create' : 'update',
			'status'           => $status,
			'postarr'          => $postarr,
			'columns'          => $columns,
			'meta'             => $meta,
			'terms'            => $terms,
			'files'            => $files,
			'media'            => isset( $ctx['media'] ) && is_array( $ctx['media'] ) ? $ctx['media'] : null,
			'staging_ref'      => isset( $item['staging_ref'] ) ? (string) $item['staging_ref'] : '',
			'target_form'      => $target,
			'target_hash'      => AB_MCP_Sync_Canon::hash( $target ),
			'identity'         => $line['identity'],
			'as_draft'         => false,
			'pending'          => $later,
			'parent_later'     => $later,
			'base_staging'     => $staging,
			'template_pending' => false,
			'planned'          => array(),
			'left_out'         => $left,
			'numbers'          => $numbers,
		) + self::live_of_plan( $create, $item, $ctx );
		return AB_MCP_Sync_Post_Writer::keeping( $prepared, $line, $item, $ctx, self::TYPE, array_merge( self::OWN_META, array( '_thumbnail_id' ) ) );
	}

	/**
	 * The parent of an attachment for its step (target_of()), a weak
	 * reference (decision 16): by its pair; one the run creates is set by
	 * the parent step after it (parent_later: the attachment is made
	 * unattached first). One a run of one piece leaves out (A) asks no
	 * pair: where the step writes over, the parent of this site stays, a
	 * new attachment hangs under none (left_out()).
	 *
	 * @param int   $parent  post_parent of the staging site.
	 * @param array $item    The item of the plan.
	 * @param array $plan    AB_MCP_Sync_Refs::plan().
	 * @param array $pending space => staging id => true.
	 * @param array $single  single_of() (changed: what is left out).
	 * @return array|WP_Error The parent here and whether its step sets it later.
	 */
	private static function parent_of( $parent, array $item, array $plan, array $pending, array &$single ) {
		$create = 'create' === ( $item['op'] ?? '' );
		$later  = false;
		$kept   = array();
		if ( $parent > 0 && AB_MCP_Sync_Post_Writer::left_out( $single, 'post_parent', 'post', $parent, $kept, 'post_parent' ) ) {
			return array( (int) ( $kept['post_parent'][0] ?? 0 ), false );
		}
		if ( $parent > 0 ) {
			$mapped = AB_MCP_Sync_Refs::mapped_id( $plan, 'post', $parent );
			$plan['missing'] = array();
			if ( $create && ! empty( $item['parent_later'] ) ) {
				$later  = true;
				$mapped = 0;
			} elseif ( null === $mapped && isset( $pending['post'][ $parent ] ) ) {
				// The check before the first write: the run creates it.
				$later  = true;
				$mapped = 0;
			}
			if ( null === $mapped ) {
				/* translators: %d: post id on the staging site. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:reference_unmapped', sprintf( __( 'The attachment hangs under the post %d of the staging site (post_parent), which has no counterpart on this site: pair it, or take it over in the same run.', 'alphabridge-mcp' ), $parent ) );
			}
			$parent = (int) $mapped;
		}
		return array( $parent, $later );
	}

	/**
	 * The terms of an attachment for its step (target_of()), by pair,
	 * sorted. One a run of one piece leaves out (Z) asks no pair; where the
	 * step writes over, its taxonomy gets the terms the attachment has here
	 * beside those taken over (left_out(), as the writer of posts).
	 *
	 * @param array $line    The line of the package.
	 * @param array $plan    AB_MCP_Sync_Refs::plan().
	 * @param array $pending space => staging id => true.
	 * @param array $single  single_of() (changed: what is left out).
	 * @return array|WP_Error taxonomy => ids.
	 */
	private static function terms_of( array $line, array $plan, array $pending, array &$single ) {
		$terms = array();
		foreach ( $line['content']['terms'] as $term ) {
			$taxonomy = AB_MCP_Sync_Post_Writer::bytes( $term['taxonomy'] );
			if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) ) {
				/* translators: %s: a taxonomy, as WordPress names it. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:taxonomy_rule', sprintf( __( 'The attachment of the staging site carries a term of the taxonomy %s.', 'alphabridge-mcp' ), $taxonomy ) );
			}
			if ( isset( $term['term_order'] ) && 0 !== (int) $term['term_order'] ) {
				/* translators: 1: the slug of a term, 2: its taxonomy, 3: the value of term_order. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:term_order', sprintf( __( 'The term %1$s of %2$s on the attachment of the staging site carries the term_order %3$d.', 'alphabridge-mcp' ), AB_MCP_Sync_Post_Writer::bytes( $term['slug'] ), $taxonomy, (int) $term['term_order'] ) );
			}
			if ( AB_MCP_Sync_Post_Writer::left_out( $single, 'term:' . $taxonomy, 'term', $term['term_id'], $terms, $taxonomy ) ) {
				continue;
			}
			$mapped = AB_MCP_Sync_Refs::mapped_id( $plan, 'term', (int) $term['term_id'] );
			if ( null === $mapped && isset( $pending['term'][ (int) $term['term_id'] ] ) ) {
				$plan['missing']    = array();
				$terms[ $taxonomy ] = isset( $terms[ $taxonomy ] ) ? $terms[ $taxonomy ] : array();
				continue;
			}
			if ( null === $mapped ) {
				/* translators: 1: term id on the staging site, 2: its taxonomy, as WordPress names it. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:reference_unmapped', sprintf( __( 'The term %1$d of the taxonomy %2$s of the staging site has no counterpart on this site.', 'alphabridge-mcp' ), (int) $term['term_id'], $taxonomy ) );
			}
			$terms[ $taxonomy ][] = (int) $mapped;
		}
		foreach ( $terms as $taxonomy => $list ) {
			$terms[ $taxonomy ] = array_values( array_unique( $list ) );
			sort( $terms[ $taxonomy ] );
		}
		return $terms;
	}

	/**
	 * The hash of the attachment here the plan holds, and the source of the
	 * canonical form (target_of(); Z8b branch 9): lay_files() reads the
	 * files to replace as live_hash() reads them, against this hash. And the
	 * paths the confirmed plan names in replaces (plan_item()), the only
	 * files state_here() lets be replaced, and in retires
	 * (retires_checked()), the only old sizes the step moves into its
	 * backup (Z8b limit 9).
	 *
	 * @param bool  $create Whether the step makes the attachment.
	 * @param array $item   The item of the plan.
	 * @param array $ctx    The context of the plan.
	 * @return array{live_hash:string|null,source:array,replaces:string[],retires:string[]}
	 */
	private static function live_of_plan( $create, array $item, array $ctx ) {
		return array(
			'live_hash' => ! $create && isset( $item['live_hash'] ) ? (string) $item['live_hash'] : null,
			'source'    => isset( $ctx['source'] ) && is_array( $ctx['source'] ) ? $ctx['source'] : array(),
			'replaces'  => ! $create && isset( $item['replaces'] ) && is_array( $item['replaces'] ) ? array_map( 'strval', $item['replaces'] ) : array(),
			'retires'   => ! $create && isset( $item['retires'] ) && is_array( $item['retires'] ) ? array_map( 'strval', $item['retires'] ) : array(),
		);
	}

	/**
	 * The checks before the first part (decision 17, step 4): the rights of
	 * the account (upload_files for a new attachment and for new files or a
	 * change of the keys that name them, edit_post for one here), its meta by
	 * the rules of the class, the sanitizers ahead, the slug, the terms, and
	 * the files (files_refusal()).
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here, null for a new one.
	 * @param int      $now      Time.
	 * @return true|WP_Error
	 */
	public static function precheck( array $prepared, $live_id, $now ) {
		unset( $now );
		$pto = get_post_type_object( self::TYPE );
		if ( ! is_object( $pto ) || ! isset( $pto->cap ) ) {
			return AB_MCP_Sync_Post_Writer::locked( 'post:type_unregistered', __( 'The post type attachment is not registered on this site.', 'alphabridge-mcp' ) );
		}
		$live    = null;
		$current = null;
		if ( null !== $live_id ) {
			$live = AB_MCP_Sync_Rows::post( (int) $live_id );
			if ( ! is_array( $live ) || self::TYPE !== (string) $live['post_type'] ) {
				/* translators: %d: attachment id on this site. */
				return new WP_Error( 'ab_mcp_sync_target_gone', sprintf( __( 'The attachment %d of this site is no longer there, so nothing is written for it. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) $live_id ) );
			}
			if ( ! current_user_can( 'edit_post', (int) $live_id ) ) {
				/* translators: %d: attachment id on this site. */
				return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not edit the attachment %d (edit_post).', 'alphabridge-mcp' ), (int) $live_id ) );
			}
			$current = AB_MCP_Sync_Post_Writer::current( (int) $live_id );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
		} elseif ( ! current_user_can( (string) $pto->cap->create_posts ) ) {
			/* translators: %s: the capability it lacks, as WordPress names it. */
			return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not upload a file (%s).', 'alphabridge-mcp' ), (string) $pto->cap->create_posts ) );
		}
		if ( 'private' === $prepared['status'] && ( null === $live || 'private' !== (string) $live['post_status'] ) && ! current_user_can( (string) $pto->cap->publish_posts ) ) {
			/* translators: %s: the capability it lacks, as WordPress names it. */
			return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not make an attachment private (%s).', 'alphabridge-mcp' ), (string) $pto->cap->publish_posts ) );
		}
		if ( (int) $prepared['postarr']['post_author'] !== (int) get_current_user_id() && ! current_user_can( (string) $pto->cap->edit_others_posts ) ) {
			/* translators: %s: the capability it lacks, as WordPress names it. */
			return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not write an attachment of another author (%s).', 'alphabridge-mcp' ), (string) $pto->cap->edit_others_posts ) );
		}
		// The meta (decision 28): of an attachment here, each key whose values
		// differ; of a new one, every key of the target.
		$keys = is_array( $current ) ? AB_MCP_Sync_Post_Writer::differing( $prepared, $current ) : array_keys( $prepared['meta'] );
		$held = AB_MCP_Sync_Post_Writer::numbers_refusal( $prepared, $keys );
		if ( null !== $held ) {
			return $held;
		}
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( in_array( $key, self::FILE_META, true ) && null !== $live_id && ! current_user_can( 'upload_files' ) ) {
				/* translators: 1: attachment id on this site, 2: a meta key that names files. */
				return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not change the files of the attachment %1$d (upload_files, for %2$s).', 'alphabridge-mcp' ), (int) $live_id, $key ) );
			}
			if ( in_array( $key, self::OWN_META, true ) || '_thumbnail_id' === $key ) {
				continue;
			}
			if ( is_array( $current ) ) {
				$may = AB_MCP_Sync_Post_Writer::meta_right( (int) $live_id, $key, AB_MCP_Sync_Post_Writer::targets( $prepared, $key ), AB_MCP_Sync_Post_Writer::meta_values( $current, $key ), ! empty( $prepared['proven'] ) );
				if ( true !== $may ) {
					/* translators: 1: a meta key, 2: the capability WordPress refused, as the code names it (add_post_meta, …). */
					return AB_MCP_Sync_Post_Writer::locked( AB_MCP_Sync_Post_Writer::meta_lock( (int) $live_id, $key, $may ), sprintf( __( 'Meta key %1$s of the attachment on this site: %2$s refused.', 'alphabridge-mcp' ), $key, $may ), AB_MCP_Sync_Post_Writer::field_facts( $key, array() ) );
				}
			}
			if ( null !== AB_MCP_Builders::markup_meta_refusal( $key ) ) {
				/* translators: %s: a meta key. */
				return AB_MCP_Sync_Post_Writer::rights( sprintf( __( 'This account may not write the page-builder meta key %s (unfiltered_html).', 'alphabridge-mcp' ), $key ) );
			}
		}
		// The poster of an audio or a video: set_post_thumbnail() keeps an
		// image WordPress shows only (as for the featured image of a post).
		if ( in_array( '_thumbnail_id', $keys, true ) && isset( $prepared['meta']['_thumbnail_id'][0] ) && '0' !== (string) $prepared['meta']['_thumbnail_id'][0] ) {
			$image = (int) $prepared['meta']['_thumbnail_id'][0];
			$shows = AB_MCP_Sync_Post_Writer::shows_image( $image );
			if ( null === $shows ) {
				return AB_MCP_Sync_Post_Writer::unread( sprintf( 'The attachment %d of this site could not be read.', $image ) );
			}
			if ( ! $shows ) {
				/* translators: %d: attachment id on this site. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:thumbnail', sprintf( __( 'The attachment %d of this site that the attachment shows is no image WordPress shows.', 'alphabridge-mcp' ), $image ) );
			}
		}
		// Every written value through sanitize_meta(), by the bytes it stores.
		foreach ( $keys as $key ) {
			foreach ( isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array() as $value ) {
				if ( AB_MCP_Sync_Post_Writer::db_form( sanitize_meta( (string) $key, $value, 'post', self::TYPE ) ) !== AB_MCP_Sync_Post_Writer::stored_form( $value ) ) {
					/* translators: %s: a meta key. */
					return AB_MCP_Sync_Post_Writer::locked( 'post:sanitizer', sprintf( __( 'sanitize_meta() changes the value of the meta key %s of the attachment.', 'alphabridge-mcp' ), $key ) );
				}
			}
		}
		// The terms: registered for attachments here, the right to assign them.
		$taxonomies = array_keys( $prepared['terms'] );
		foreach ( is_array( $current ) ? $current['terms'] : array() as $term ) {
			$taxonomies[] = (string) $term['taxonomy'];
			if ( 0 !== (int) $term['term_order'] ) {
				/* translators: 1: the slug of a term, 2: its taxonomy, 3: the value of term_order. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:term_order', sprintf( __( 'The term %1$s of %2$s on the attachment of this site carries the term_order %3$d.', 'alphabridge-mcp' ), (string) $term['slug'], (string) $term['taxonomy'], (int) $term['term_order'] ) );
			}
		}
		foreach ( array_unique( $taxonomies ) as $taxonomy ) {
			if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) || ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( self::TYPE, $taxonomy ) ) {
				/* translators: %s: a taxonomy, as WordPress names it. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:taxonomy_rule', sprintf( __( 'The taxonomy %s is not one this version writes for attachments on this site.', 'alphabridge-mcp' ), $taxonomy ) );
			}
			$may = AB_MCP_Sync_Post_Writer::term_right( $taxonomy, isset( $prepared['terms'][ $taxonomy ] ) ? $prepared['terms'][ $taxonomy ] : array() );
			if ( true !== $may ) {
				return AB_MCP_Sync_Post_Writer::rights( $may );
			}
		}
		if ( null !== $live_id ) {
			$refusal = AB_MCP_Sync_Post_Writer::spelling_refusal( (int) $live_id, $keys );
			if ( null !== $refusal ) {
				return $refusal;
			}
		}
		// The slug: unique across every type for an attachment
		// (wp_unique_post_slug()), as wp_insert_post() makes it.
		$refusal = AB_MCP_Sync_Post_Writer::slug_refusal( $prepared, $live_id, is_array( $live ) ? (string) $live['post_name'] : null );
		if ( null !== $refusal ) {
			return $refusal;
		}
		// The sanitizers ahead (decision 17), as for a post.
		$fields    = array( 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered', 'comment_status', 'ping_status', 'post_mime_type' );
		$slashed   = wp_slash( array_intersect_key( $prepared['postarr'], array_flip( array_merge( $fields, array( 'post_name' ) ) ) ) );
		$sanitized = (array) sanitize_post( $slashed + array( 'post_type' => self::TYPE ), 'db' );
		foreach ( $fields as $field ) {
			if ( ! isset( $sanitized[ $field ] ) || (string) $sanitized[ $field ] !== (string) $slashed[ $field ] ) {
				/* translators: %s: a column of the attachment (post_title, …). */
				return AB_MCP_Sync_Post_Writer::locked( 'post:sanitizer', sprintf( __( 'Field %s.', 'alphabridge-mcp' ), $field ) );
			}
		}
		$plan = self::files_plan( $prepared, $live_id );
		return is_wp_error( $plan ) ? $plan : true;
	}

	/* -------------------------------------------------------------- files */

	/**
	 * The state of one file of the target list on this site (files_plan()):
	 * present (the same bytes), absent, unsafe (a link or no folder on the
	 * way), or replace: another plain file at a path the list of this
	 * attachment here names already, which the replacer of media files
	 * replaces (Z8b branch 9), only where the confirmed plan names it in
	 * replaces (else refused, nothing written over: a run confirmed by a
	 * version that did not replace, without its booking). Any other file
	 * there (another plain file outside the list, a link, a folder) locks
	 * (attachment:replace_file); only of a plain file its path is a fact of the
	 * lock, for the sentence that says so (AB_MCP_Transfer_Held::text()).
	 *
	 * @param string   $root     The resolved uploads.
	 * @param array    $file     The file of the target list: path, sha256, size.
	 * @param array    $own      The paths the list of this attachment here names, as keys.
	 * @param string[] $replaces The paths the confirmed plan names in replaces (live_of_plan()).
	 * @return string|WP_Error
	 */
	private static function state_here( $root, array $file, array $own, array $replaces ) {
		$state = AB_MCP_Sync_Media::target_state( $root, $file['path'] );
		$plain = 'file' === $state;
		if ( $plain ) {
			$sha = @hash_file( 'sha256', $root . '/' . $file['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
			if ( ! is_string( $sha ) ) {
				// Not read: whether it is another file is not known.
				return AB_MCP_Sync_Post_Writer::unread( sprintf( 'The file %s of this site could not be read.', $file['path'] ), 'ab_mcp_sync_files_unread' );
			}
			$state = hash_equals( (string) $file['sha256'], $sha ) && (int) @filesize( $root . '/' . $file['path'] ) === (int) $file['size'] ? 'present' : 'other'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$state = 'other' === $state && isset( $own[ $file['path'] ] ) ? 'replace' : $state;
		}
		if ( 'replace' === $state && ! in_array( $file['path'], $replaces, true ) ) {
			// A file the preview of the confirmed plan did not name in replaces
			// (and whose space it did not book): never replaced (R4 on U1 of
			// Z8b branch 9, T9-U1-4); one that changed since the plan, the
			// check of live_hash() refuses as well.
			/* translators: %s: the path of a file under the uploads. */
			return new WP_Error( 'ab_mcp_sync_media_unplanned', sprintf( __( 'Not written (media:not_planned): the file %s of this site would be replaced, but the confirmed plan of this run does not name it in replaces (the file changed since the plan, or the plan was made by a version of AlphaBridge that did not replace media files), so nothing of the attachment was written over. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $file['path'] ) );
		}
		if ( 'other' === $state && ! is_link( $root . '/' . $file['path'] ) && false === @filetype( $root . '/' . $file['path'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- what does not say what it is was not read.
			return AB_MCP_Sync_Post_Writer::unread( sprintf( 'What lies at %s on this site could not be read.', $file['path'] ), 'ab_mcp_sync_files_unread' );
		}
		if ( 'other' === $state ) {
			/* translators: %s: the path of a file under the uploads. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:replace_file', sprintf( __( 'This site has another file at %s (or a link, or a folder), which is never written over.', 'alphabridge-mcp' ), $file['path'] ), $plain ? array( 'file' => (string) $file['path'] ) : array() );
		}
		return $state;
	}

	/**
	 * Why the uploads of this site take no file of a run: another code leads
	 * them elsewhere, or a file lies in a folder whose files stay on their
	 * site (AB_MCP_Sync_Env::kept_entry(); a lock, the cause its fact), or their
	 * setting names no plain folder (a lock); or that setting did not read
	 * (no lock, AB_MCP_Sync_Post_Writer::unread()).
	 *
	 * @param array $uploads AB_MCP_Sync_Media::uploads(), with a problem; or by_code with uploads as its cause for such a file.
	 * @return WP_Error
	 */
	private static function uploads_refusal( array $uploads ) {
		/* translators: %s: the cause, as the code names it (multisite, filter:…, upload_path, uploads). */
		$said = sprintf( __( 'The uploads of this site cannot be used for the files of the attachment (%s).', 'alphabridge-mcp' ), $uploads['cause'] );
		if ( 'unreadable' === $uploads['problem'] ) {
			return AB_MCP_Sync_Post_Writer::unread( $said, 'ab_mcp_sync_files_unread' );
		}
		if ( 'by_code' === $uploads['problem'] ) {
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:uploads_by_code', $said, array( 'cause' => $uploads['cause'] ) );
		}
		return AB_MCP_Sync_Post_Writer::locked( 'attachment:unsafe_path', $said );
	}

	/**
	 * What the files of the target are on this site (decision 26), each by
	 * its path: present (the same file byte for byte), absent (to lay), or a
	 * refusal: another file, a link or anything else at the path or on the
	 * way to it (attachment:replace_file, attachment:unsafe_path), a path
	 * another attachment of this site names (attachment:shared_path), more
	 * bytes to lay than one package of media carries
	 * (attachment:file_too_large), a file of a type this account may not
	 * upload by its name, or a main file of another type than the attachment
	 * says (attachment:file_type; by its content as it is laid, lay_files()),
	 * a file to lay that no package of media of the run carries. Another
	 * plain file at a path the list of this attachment here names already,
	 * which the confirmed plan names in replaces, is replace (the replacer of
	 * media files; Z8b branch 9): as a
	 * file to lay (its type, the bytes of a package, provide()), only its
	 * state; what it is before (was) only lay_files() fixes. Never for a new
	 * attachment, a link, a folder or a path outside its own list.
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here, null for a new one.
	 * @return array{root:string,files:array[]}|WP_Error files: path, sha256, size, state (present, absent or replace), media (the entry of the index, absent and replace ones).
	 */
	public static function files_plan( array $prepared, $live_id ) {
		$uploads = AB_MCP_Sync_Media::uploads();
		if ( '' !== $uploads['problem'] ) {
			return self::uploads_refusal( $uploads );
		}
		$dir  = rtrim( (string) $uploads['dir'], '/' );
		$root = realpath( $dir );
		if ( false === $root ) {
			// A site without an upload yet: the folder WordPress makes with the
			// first upload (wp_upload_dir()), made as the first file is laid,
			// under a folder that is there and no link.
			$parent = realpath( dirname( $dir ) );
			if ( false === $parent || ! is_dir( $parent ) || is_link( $dir ) || file_exists( $dir ) ) {
				// Not there, or only not reached now: which, nothing here says.
				return AB_MCP_Sync_Post_Writer::unread( __( 'The uploads folder of this site is not there, and neither is the folder it would be made in.', 'alphabridge-mcp' ), 'ab_mcp_sync_files_unread' );
			}
			$root = $parent . '/' . basename( $dir );
		} elseif ( ! is_dir( $root ) ) {
			return AB_MCP_Sync_Post_Writer::unread( __( 'The uploads folder of this site is no folder.', 'alphabridge-mcp' ), 'ab_mcp_sync_files_unread' );
		}
		$out   = array();
		$lay   = 0;
		$mimes = get_allowed_mime_types( wp_get_current_user() );
		$free  = current_user_can( 'unfiltered_upload' );
		$own   = null === $live_id ? array() : AB_MCP_Sync_Rows::heard( static fn() => AB_MCP_Sync_Media::paths_of( (int) $live_id ), $unread );
		if ( null === $own && $unread ) {
			// Whether a file that differs is its own is not known: never said as another one.
			return AB_MCP_Sync_Post_Writer::unread( __( 'The file list of the attachment on this site does not read whole, so its files cannot be compared as the step writes.', 'alphabridge-mcp' ) );
		}
		$own   = is_array( $own ) ? array_flip( array_map( 'strval', $own ) ) : array();
		foreach ( $prepared['files'] as $file ) {
			$state = self::state_here( $root, $file, $own, $prepared['replaces'] );
			if ( 'unsafe' === $state ) {
				/* translators: %s: the path of a file under the uploads. */
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:unsafe_path', sprintf( __( 'A link or no folder lies on the way to the file %s on this site.', 'alphabridge-mcp' ), $file['path'] ) );
			}
			if ( is_wp_error( $state ) ) {
				return $state;
			}
			$entry = array(
				'path'   => $file['path'],
				'sha256' => $file['sha256'],
				'size'   => $file['size'],
				'state'  => $state,
			);
			if ( 'absent' === $state || 'replace' === $state ) {
				$lay += (int) $file['size'];
				$type = wp_check_filetype( self::base( $file['path'] ), $mimes );
				if ( ( empty( $type['type'] ) || empty( $type['ext'] ) ) && ! $free ) {
					/* translators: %s: the path of a file under the uploads. */
					return AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', sprintf( __( 'The file %s is of a type this account may not upload.', 'alphabridge-mcp' ), $file['path'] ) );
				}
				$key = (string) $prepared['staging_ref'] . "\0" . $file['path'];
				if ( ! is_array( $prepared['media'] ) || ! isset( $prepared['media'][ $key ] ) || ! hash_equals( (string) $file['sha256'], (string) $prepared['media'][ $key ]['sha256'] ) || (int) $file['size'] !== (int) $prepared['media'][ $key ]['size'] ) {
					/* translators: 1: the path of a file under the uploads, 2: attachment id on the staging site. */
					return new WP_Error( 'ab_mcp_sync_media_missing', sprintf( __( 'The packages of media of this run hold no file %1$s of the attachment %2$s of the staging site as the report compared it, and this site does not have it. Export the files there (wp_site_export with purpose=media, the report_hash and this attachment), take the package over here (wp_site_import_chunk with purpose=media) and plan again with it in packages.', 'alphabridge-mcp' ), $file['path'], (string) $prepared['staging_ref'] ) );
				}
				$entry['media'] = $prepared['media'][ $key ];
			}
			$out[] = $entry;
		}
		if ( $lay > self::MAX_BYTES ) {
			/* translators: 1: bytes to lay, 2: the most bytes a step lays. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:file_too_large', sprintf( __( 'The files of the attachment have %1$d bytes to lay, %2$d at most.', 'alphabridge-mcp' ), $lay, self::MAX_BYTES ) );
		}
		// The types this account may upload hold for every file the step lays
		// (above, and provide()) and for every file that lies here but is not
		// in the list of this attachment here (a new attachment that would take
		// over a file no attachment names, or a file its new list names): as a
		// file to lay. Only a file the list of this attachment here names
		// already, which the step does not write, is asked against every type
		// WordPress knows, whether its content is what its name says (Codex
		// round 2 of branch 10, B: a size of WebP the media library made locked
		// a change of a title; and the precision of the lead after it: an
		// account without unfiltered_upload makes no file of a type it may not
		// upload its own medium, SVG or HTML left over under the uploads). The
		// list of this attachment here ($own) is read above.
		$known = array_merge( wp_get_mime_types(), $mimes );
		// The main file of the type the attachment says (post_mime_type), by its
		// name.
		$attached = isset( $prepared['meta']['_wp_attached_file'][0] ) ? (string) $prepared['meta']['_wp_attached_file'][0] : '';
		if ( '' !== $attached ) {
			$main_own = false;
			foreach ( $out as $entry ) {
				$main_own = $main_own || ( $entry['path'] === $attached && 'present' === $entry['state'] && isset( $own[ $entry['path'] ] ) );
			}
			$type = wp_check_filetype( self::base( $attached ), $main_own ? $known : $mimes );
			if ( ! $free && (string) $type['type'] !== (string) $prepared['postarr']['post_mime_type'] ) {
				if ( '' !== (string) $type['type'] ) {
					/* translators: 1: the path of a file under the uploads, 2: its type by its name (image/jpeg, …), 3: the type the attachment says. */
					$why = sprintf( __( 'The file %1$s is %2$s by its name, the attachment says %3$s.', 'alphabridge-mcp' ), $attached, (string) $type['type'], (string) $prepared['postarr']['post_mime_type'] );
				} elseif ( $main_own ) {
					/* translators: 1: the path of a file under the uploads, 2: the type the attachment says (image/jpeg, …). */
					$why = sprintf( __( 'By its name, the file %1$s is of no type WordPress knows; the attachment says %2$s.', 'alphabridge-mcp' ), $attached, (string) $prepared['postarr']['post_mime_type'] );
				} else {
					/* translators: 1: the path of a file under the uploads, 2: the type the attachment says (image/jpeg, …). */
					$why = sprintf( __( 'By its name, the file %1$s is of no type this account may upload; the attachment says %2$s.', 'alphabridge-mcp' ), $attached, (string) $prepared['postarr']['post_mime_type'] );
				}
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', $why );
			}
		}
		// Every file of the list this site has already (present), which the
		// step does not write, by its content (a content of another type than
		// its name, a script under the name of an image: Codex round 1 of
		// branch 10, C); the main file of the type the attachment says. One the
		// list of this attachment here names: against the types WordPress
		// knows, a name of a type none of them knows says nothing to check its
		// content against. Any other: as a file to lay, the types this account
		// may upload.
		foreach ( $out as $entry ) {
			if ( 'present' !== $entry['state'] ) {
				continue;
			}
			$main = '' !== $attached && $entry['path'] === $attached;
			if ( isset( $own[ $entry['path'] ] ) ) {
				$by_name = wp_check_filetype( self::base( $entry['path'] ), $known );
				if ( empty( $by_name['type'] ) ) {
					continue;
				}
				$check = self::content_check( $root . '/' . $entry['path'], self::base( $entry['path'] ) );
				/* translators: %s: the path of a file under the uploads. */
				$whose = __( 'By its content, the file %s of this site the attachment would name is of another type than its name, or than the attachment says.', 'alphabridge-mcp' );
			} else {
				$check = wp_check_filetype_and_ext( $root . '/' . $entry['path'], self::base( $entry['path'] ), $mimes );
				/* translators: %s: the path of a file under the uploads. */
				$whose = __( 'By its content, the file %s of this site the attachment would name is of another type than its name and the attachment say, or of a type this account may not upload (it lies here, but no list of this attachment names it: it counts as a file the step lays).', 'alphabridge-mcp' );
			}
			if ( ! empty( $check['proper_filename'] ) || ( ( empty( $check['type'] ) || empty( $check['ext'] ) || ( $main && (string) $check['type'] !== (string) $prepared['postarr']['post_mime_type'] ) ) && ! $free ) ) {
				if ( ! is_string( @hash_file( 'sha256', $root . '/' . $entry['path'] ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a file that reads no more has no type.
					return AB_MCP_Sync_Post_Writer::unread( sprintf( 'The file %s of this site could not be read.', $entry['path'] ), 'ab_mcp_sync_files_unread' );
				}
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', sprintf( $whose, $entry['path'] ) );
			}
		}
		// Another attachment of this site that names a path of the list.
		$named = AB_MCP_Sync_Media::named_by( array_column( $prepared['files'], 'path' ), null === $live_id ? 0 : (int) $live_id, self::SHARED_MAX );
		if ( null === $named ) {
			return AB_MCP_Sync_Post_Writer::unread( __( 'The file lists of the other attachments of this site could not be read whole.', 'alphabridge-mcp' ), 'ab_mcp_sync_files_unread' );
		}
		foreach ( $named as $path => $ids ) {
			/* translators: 1: the path of a file under the uploads, 2: attachment id on this site. */
			return AB_MCP_Sync_Post_Writer::locked( 'attachment:shared_path', sprintf( __( 'The attachment %2$d of this site names the file %1$s as well.', 'alphabridge-mcp' ), (string) $path, (int) $ids[0] ) );
		}
		return array(
			'root'  => $root,
			'files' => $out,
		);
	}

	/**
	 * Lay the files of a step (decision 26), before its row: the list
	 * checked again (files_plan()), into the journal ahead (files: each with
	 * path, sha256, size, state, own); every file to lay first provided whole
	 * in a temporary file of this request from the packages of media of the
	 * run and checked by its content (provide()); then each laid exclusively
	 * under its name, the journal saved before each (creating) and after it
	 * (laid, own). Where anything fails, nothing more is laid, the files laid
	 * before stay as the run's own, and the step writes no row.
	 *
	 * A file to replace (replace, only through the entrance; Z8b branch 9,
	 * plan E15, Z33): what it is before (was: SHA-256 and size) is what the
	 * reading of the attachment as live_hash() reads it names for its path,
	 * and that reading counts only whole and with the hash of the plan
	 * (media:changed otherwise, nothing backed up or written); was goes into
	 * the journal ahead. Every file provided and checked, the entrance asked
	 * (plan: the paths no other attachment names, the store usable), every
	 * old file backed up through it (backup) and the references saved, then
	 * each file: the rights (may_lay()), the journal replacing, the entrance
	 * (put: over a temporary file and rename(), only where the target is
	 * still a plain file with was), the journal replaced; never own. A
	 * failure before the first file replaced changes nothing of it (failed);
	 * after it the step is unclear and nothing more is written.
	 *
	 * @param int   $run_id   Run.
	 * @param int   $seq      Step.
	 * @param array $journal  Journal (its parts written ahead).
	 * @param array $prepared target_of().
	 * @param array $lines    AB_MCP_Sync_Engine::lines() of the run (its media).
	 * @param int|null $live_id The attachment here, null for a new one.
	 * @return array{ok:bool,journal:array,message:string}
	 */
	public static function lay_files( $run_id, $seq, array $journal, array $prepared, array $lines, $live_id ) {
		$save = static function ( array $journal ) use ( $run_id, $seq ) {
			return AB_MCP_Sync_Run::update_step( (int) $run_id, (int) $seq, array( 'parts' => $journal ), 'begun' );
		};
		$plan = self::with_was( self::files_plan( $prepared, $live_id ), $prepared, $live_id );
		if ( is_wp_error( $plan ) ) {
			return self::not_laid( $journal, $plan->get_error_message() );
		}
		$journal['files'] = array();
		$watch            = array();
		foreach ( $plan['files'] as $file ) {
			$journal['files'][] = array(
				'path'   => $file['path'],
				'sha256' => $file['sha256'],
				'size'   => $file['size'],
				'state'  => 'present' === $file['state'] ? 'present' : 'planned',
				'own'    => false,
			) + array_intersect_key( $file, array( 'was' => true ) );
			$watch[ (string) $file['path'] ] = true;
		}
		// The files the object names before and after the step, read with
		// every reading of its state (files_state(); Codex round 1, A3): the
		// list of the target and that of the attachment here.
		if ( null !== $live_id ) {
			$here = AB_MCP_Sync_Media::paths_of( (int) $live_id );
			if ( null === $here ) {
				return self::not_laid( $journal, __( 'The file list of the attachment on this site does not read whole, so its files cannot be compared as the step writes.', 'alphabridge-mcp' ) );
			}
			foreach ( $here as $path ) {
				$watch[ (string) $path ] = true;
			}
			$journal['files'] = array_merge( $journal['files'], self::old_only( $plan, $here ) );
		}
		$watch = array_map( 'strval', array_keys( $watch ) );
		sort( $watch, SORT_STRING );
		$journal['watch'] = $watch;
		if ( true !== $save( $journal ) ) {
			return self::not_laid( $journal, __( 'The journal of the step could not be written ahead of its files, so none was laid.', 'alphabridge-mcp' ) );
		}
		$temp = array();
		try {
			// Provided whole first: every file to lay or to replace in a temporary
			// file, checked against its size, its SHA-256 and its content.
			$taken = array();
			foreach ( $plan['files'] as $i => $file ) {
				if ( ! in_array( $file['state'], array( 'absent', 'replace' ), true ) ) {
					continue;
				}
				$package = (string) $file['media']['package'];
				if ( ! isset( $taken[ $package ] ) ) {
					$taken[ $package ] = AB_MCP_Sync_Import::taken( $package, 'media' );
				}
				if ( is_wp_error( $taken[ $package ] ) ) {
					return self::not_laid( $journal, $taken[ $package ]->get_error_message() );
				}
				$made = self::provide( $taken[ $package ], $file, $prepared );
				if ( is_wp_error( $made ) ) {
					$journal['files'][ $i ]['state'] = 'failed';
					$journal['files'][ $i ]['note']  = $made->get_error_message();
					$save( $journal );
					return self::not_laid( $journal, $made->get_error_message() );
				}
				$temp[ $i ] = $made;
			}
			// The files to replace asked for and backed up before the first file
			// (kept_saved()), then each file laid exclusively (lay_one()).
			$kept    = self::kept_saved( $run_id, $seq, $journal, $plan, $prepared, $live_id, $save );
			$journal = $kept['journal'];
			if ( true !== $kept['ok'] ) {
				return self::not_laid( $journal, $kept['why'] );
			}
			foreach ( array_keys( $plan['files'] ) as $i ) {
				$one     = self::lay_one( $run_id, $seq, $journal, $plan, $i, $temp, $live_id, $save );
				$journal = $one['journal'];
				if ( true !== $one['ok'] ) {
					return self::not_laid( $journal, $one['why'] );
				}
			}
			// The old sizes go into the backup only once every part of the
			// attachment is written (retire_after(); Z8b limit 9, Codex on F5, 2).
			// The files as they lie now, the first reading the calls of the
			// step are compared against (files_state()).
			$journal['files_seen'] = self::files_state( $journal );
			if ( true !== $save( $journal ) ) {
				return self::not_laid( $journal, __( 'The journal of the step could not be saved after its files, so its row was not written.', 'alphabridge-mcp' ) );
			}
		} finally {
			foreach ( $temp as $file ) {
				// The temporary copies of this request, outside the uploads.
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		return array(
			'ok'      => true,
			'journal' => $journal,
			'message' => '',
		);
	}

	/**
	 * One file of the step laid (lay_files()), each exclusively: a file to
	 * replace through the entrance (put(); Z8b branch 9), a file absent here
	 * laid by the step itself; any other file stays as it is.
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $journal Journal.
	 * @param array    $plan    files_plan(), with was (with_was()).
	 * @param int      $i       The file, by its place in the plan and the journal.
	 * @param string[] $temp    The temporary copies (provide()), by that place.
	 * @param int|null $live_id The attachment here.
	 * @param callable $save    The save of the journal.
	 * @return array{ok:bool,journal:array,why:string}
	 */
	private static function lay_one( $run_id, $seq, array $journal, array $plan, $i, array $temp, $live_id, callable $save ) {
		$file = $plan['files'][ $i ];
		if ( 'replace' === $file['state'] ) {
			return self::put( $run_id, $seq, $journal, $i, $plan['root'], $temp[ $i ], $live_id, $save );
		}
		if ( 'absent' !== $file['state'] ) {
			return self::one_failed( $journal, '', true );
		}
		// Ahead of the folder and the file: whatever this request makes
		// from here on stands in the journal (creating: unclear until the
		// file is shown laid, never the run's own by that state alone), with
		// since when: the last the run writes until the file is whole (scraps()).
		// The rights as the check before asked them, again right before
		// the file (Codex round 1, A5: a filter that ran as the files were
		// provided may have changed them): nothing is laid without them.
		$may = self::may_lay( $live_id, $file );
		if ( true !== $may ) {
			return self::one_failed( $journal, $may );
		}
		$ahead                = $journal;
		$ahead['files'][ $i ] = array_merge(
			$journal['files'][ $i ],
			array(
				'state' => 'creating',
				'since' => time(),
			)
		);
		if ( true !== $save( $ahead ) ) {
			/* translators: %s: the path of a file under the uploads. */
			return self::one_failed( $journal, sprintf( __( 'The journal of the step could not be saved before the file %s, so it was not laid.', 'alphabridge-mcp' ), $file['path'] ) );
		}
		// The folder, then the file, with no save of the journal in
		// between (Codex round 1, A1).
		$dir = self::folder( $plan['root'], $file['path'] );
		if ( is_wp_error( $dir ) ) {
			$journal['files'][ $i ]['state'] = 'failed';
			$journal['files'][ $i ]['note']  = $dir->get_error_message();
			$save( $journal );
			return self::one_failed( $journal, $dir->get_error_message() );
		}
		$laid = self::lay( $plan['root'], $plan['root'] . '/' . $file['path'], $temp[ $i ], $file );
		$journal['files'][ $i ]['state'] = $laid['state'];
		$journal['files'][ $i ]['own']   = $laid['own'];
		if ( '' !== $laid['note'] ) {
			$journal['files'][ $i ]['note'] = $laid['note'];
		}
		$saved = $save( $journal );
		if ( 'laid' !== $laid['state'] ) {
			return self::one_failed( $journal, $laid['note'] );
		}
		if ( true !== $saved ) {
			/* translators: %s: the path of a file under the uploads. */
			return self::one_failed( $journal, sprintf( __( 'The journal of the step could not be saved after the file %s, so no further file was laid.', 'alphabridge-mcp' ), $file['path'] ) );
		}
		AB_MCP_Change_Lock::touch();
		return self::one_failed( $journal, '', true );
	}

	/**
	 * The answer of lay_one() and kept_saved() for one file or the backup.
	 *
	 * @param array  $journal Journal.
	 * @param string $why     Why not, as whole sentences; '' where done.
	 * @param bool   $ok      Whether it is done (or nothing was to do).
	 * @return array{ok:bool,journal:array,why:string}
	 */
	private static function one_failed( array $journal, $why, $ok = false ) {
		return array(
			'ok'      => $ok,
			'journal' => $journal,
			'why'     => $why,
		);
	}

	/**
	 * The files of a journal the run laid itself (own): path and SHA-256, for
	 * the result of a step and of its way back (decision 26: they stay, named
	 * with their paths). Own is only what stands with own after the file was
	 * made exclusively and shown at its path (lay()); a file the journal
	 * shows as creating (the request ended as it was made) or unclear is
	 * never own (Codex round 1, A2: unclear_files()).
	 *
	 * @param array $journal Journal.
	 * @return array[]
	 */
	public static function own_files( array $journal ) {
		$out = array();
		foreach ( isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array() as $file ) {
			if ( ! empty( $file['own'] ) && in_array( (string) ( $file['state'] ?? '' ), array( 'laid', 'partial' ), true ) ) {
				$out[] = array(
					'path'   => (string) $file['path'],
					'sha256' => (string) $file['sha256'],
					'state'  => (string) $file['state'],
				);
			}
		}
		return $out;
	}

	/**
	 * What lies at each path a step watches (watch in its journal: the file
	 * list of its target and that of the attachment here before), read as
	 * one state of the object beside its rows (Codex round 1 of branch 10,
	 * A3): absent, the SHA-256 and the size of a plain file, or what else
	 * lies there (other, unsafe), unreadable where it does not read. The
	 * engine compares it after every call of the step's own and every part
	 * the way back puts back (a file a hook changed deviates the object).
	 *
	 * @param array $journal Journal.
	 * @return array<string,string>|null Path => state; null without watch.
	 */
	public static function files_state( array $journal ) {
		if ( ! isset( $journal['watch'] ) || ! is_array( $journal['watch'] ) ) {
			return null;
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( $uploads['dir'] ) : false;
		$out     = array();
		foreach ( $journal['watch'] as $path ) {
			$path = (string) $path;
			if ( false === $root ) {
				$out[ $path ] = 'unreadable';
				continue;
			}
			$state = AB_MCP_Sync_Media::target_state( $root, $path );
			if ( 'file' === $state ) {
				$full = $root . '/' . $path;
				clearstatcache( true, $full );
				$sha   = @hash_file( 'sha256', $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
				$size  = @filesize( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				$state = is_string( $sha ) && false !== $size ? $sha . ':' . (int) $size : 'unreadable';
			}
			$out[ $path ] = $state;
		}
		return $out;
	}

	/**
	 * WordPress's check of a file by its content (wp_check_filetype_and_ext()),
	 * for a file this site has already and the step does not write: whether
	 * its content is what its name says, against every type WordPress knows
	 * (wp_get_mime_types()) together with every type upload_mimes gives this
	 * account besides (a plugin that registers SVG there), never narrower
	 * than either; not as a limit of the account. The core function ends with
	 * a test against get_allowed_mime_types() of the account, so for this one
	 * call the union is allowed (a filter of upload_mimes, last, that adds
	 * to the list and replaces nothing, removed right after it; Codex rounds
	 * 2 and 3 of branch 10, B).
	 *
	 * @param string $full The file.
	 * @param string $name Its name.
	 * @return array ext, type, proper_filename.
	 */
	private static function content_check( $full, $name ) {
		$known = array_merge( wp_get_mime_types(), get_allowed_mime_types( wp_get_current_user() ) );
		$every = static function ( $mimes ) use ( $known ) {
			return array_merge( is_array( $mimes ) ? $mimes : array(), $known );
		};
		add_filter( 'upload_mimes', $every, PHP_INT_MAX );
		try {
			return wp_check_filetype_and_ext( (string) $full, (string) $name, $known );
		} finally {
			remove_filter( 'upload_mimes', $every, PHP_INT_MAX );
		}
	}

	/**
	 * Whether this account may lay a file of the step now, as the check
	 * before the first write asked it (precheck(), files_plan()): a new
	 * attachment with the right to make one (upload_files, the create_posts
	 * of the type), one here with edit_post and upload_files; the file of a
	 * type this account may upload by its name (unfiltered_upload any).
	 *
	 * @param int|null $live_id The attachment here, null for a new one.
	 * @param array    $file    An entry of files_plan().
	 * @return true|string Why not, as a whole sentence.
	 */
	private static function may_lay( $live_id, array $file ) {
		$pto = get_post_type_object( self::TYPE );
		if ( ! is_object( $pto ) || ! isset( $pto->cap ) ) {
			return __( 'The post type attachment is not registered on this site.', 'alphabridge-mcp' );
		}
		if ( null === $live_id ? ! current_user_can( (string) $pto->cap->create_posts ) : ( ! current_user_can( 'edit_post', (int) $live_id ) || ! current_user_can( 'upload_files' ) ) ) {
			/* translators: 1: the capabilities it lacks, as WordPress names them, 2: the path of a file under the uploads. */
			return sprintf( __( 'This account may not upload files here any more (%1$s), so the file %2$s was not laid.', 'alphabridge-mcp' ), null === $live_id ? (string) $pto->cap->create_posts : 'edit_post, upload_files', (string) $file['path'] );
		}
		if ( ! current_user_can( 'unfiltered_upload' ) ) {
			$type = wp_check_filetype( self::base( $file['path'] ), get_allowed_mime_types( wp_get_current_user() ) );
			if ( empty( $type['type'] ) || empty( $type['ext'] ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return sprintf( __( 'The file %s is of a type this account may not upload any more.', 'alphabridge-mcp' ), (string) $file['path'] );
			}
		}
		return true;
	}

	/**
	 * The files of a journal whose state is unclear, with their paths: one
	 * the journal shows as creating (the request ended between the journal
	 * and the file: whether a file lies there, and whose, only the disk
	 * says) and one made but not provably at its path (lay()). Never the
	 * run's own; named in the result of the step and of its way back, so a
	 * person checks them (nothing is deleted).
	 *
	 * @param array $journal Journal.
	 * @return array[] path, state, note.
	 */
	public static function unclear_files( array $journal ) {
		$out = array();
		foreach ( isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array() as $file ) {
			$state = (string) ( $file['state'] ?? '' );
			if ( 'replacing' === $state ) {
				// A file the step was replacing as it stopped (Z8b branch 9).
				$out[] = array(
					'path'  => (string) $file['path'],
					'state' => 'unclear',
					/* translators: 1: the path of a file under the uploads, 2: the place of the backup (a folder of the protected store). */
					'note'  => trim( (string) ( $file['note'] ?? '' ) . ' ' . sprintf( __( 'The file %1$s was being replaced as the step stopped: whether its old or its new version lies there, only the uploads of this site say; the old version is in the backup of the run (%2$s). Check it by hand.', 'alphabridge-mcp' ), (string) $file['path'], self::kept_where( $journal ) ) ),
				);
				continue;
			}
			if ( 'creating' === $state || 'unclear' === $state ) {
				$out[] = array(
					'path'  => (string) $file['path'],
					'state' => 'unclear',
					/* translators: %s: the path of a file under the uploads. */
					'note'  => 'creating' === $state ? sprintf( __( 'The request ended as the file %s was being made: whether a file lies there, and whose, only the uploads of this site say. It is not the run\'s own; check it by hand.', 'alphabridge-mcp' ), (string) $file['path'] ) : (string) ( $file['note'] ?? '' ),
				);
			}
		}
		return $out;
	}

	/**
	 * One file provided whole: from its package into a temporary file of
	 * this request, checked against its size and SHA-256
	 * (AB_MCP_Sync_Media_Package::extract()) and by its content, with the
	 * types this account may upload (wp_check_filetype_and_ext(), as the
	 * core checks an upload): a type it may not, or a content of another
	 * type than its name (a name the core would change), refuses it; the
	 * main file has the type the attachment says.
	 *
	 * @param array $taken    AB_MCP_Sync_Media_Package::taken().
	 * @param array $file     An entry of files_plan() (absent, with media).
	 * @param array $prepared target_of().
	 * @return string|WP_Error The temporary file.
	 */
	private static function provide( array $taken, array $file, array $prepared ) {
		$tmp = @tempnam( get_temp_dir(), 'abmcp' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is answered.
		if ( ! is_string( $tmp ) || '' === $tmp ) {
			return new WP_Error( 'ab_mcp_sync_media_temp', AB_MCP_Guidance::with_cause( __( 'No temporary file could be made for a file of the attachment, so nothing of it was laid. An administrator can set WP_TEMP_DIR in wp-config.php (first make a copy of that file) to a folder PHP may write to; then call again.', 'alphabridge-mcp' ), 'temp' ) );
		}
		$index = null;
		foreach ( $taken['files'] as $entry ) {
			if ( $entry['ref'] === (string) $prepared['staging_ref'] && $entry['path'] === $file['path'] ) {
				$index = $entry;
			}
		}
		/* translators: %s: the path of a file under the uploads. */
		$done = null === $index ? new WP_Error( 'ab_mcp_sync_media_missing', sprintf( __( 'The package of media holds no file %s of the attachment any more. Export the files again (wp_site_export with purpose=media) and plan again.', 'alphabridge-mcp' ), $file['path'] ) ) : AB_MCP_Sync_Media_Package::extract( $taken, $index, $tmp );
		if ( true === $done && ( ! hash_equals( (string) $file['sha256'], (string) $index['sha256'] ) || (int) $file['size'] !== (int) $index['size'] ) ) {
			/* translators: %s: the path of a file under the uploads. */
			$done = new WP_Error( 'ab_mcp_sync_media_missing', sprintf( __( 'The package of media holds the file %s of the attachment other than the report compared it. Export the files again (wp_site_export with purpose=media) and plan again.', 'alphabridge-mcp' ), $file['path'] ) );
		}
		if ( true === $done ) {
			$check = wp_check_filetype_and_ext( $tmp, self::base( $file['path'] ), get_allowed_mime_types( wp_get_current_user() ) );
			$main  = isset( $prepared['meta']['_wp_attached_file'][0] ) && (string) $prepared['meta']['_wp_attached_file'][0] === (string) $file['path'];
			if ( ! empty( $check['proper_filename'] ) ) {
				/* translators: 1: the path of a file under the uploads, 2: the file name WordPress would give it. */
				$done = AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', sprintf( __( 'By its content, the file %1$s is of another type than its name says (WordPress would store it as %2$s).', 'alphabridge-mcp' ), $file['path'], (string) $check['proper_filename'] ) );
			} elseif ( ( empty( $check['type'] ) || empty( $check['ext'] ) ) && ! current_user_can( 'unfiltered_upload' ) ) {
				/* translators: %s: the path of a file under the uploads. */
				$done = AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', sprintf( __( 'By its content, the file %s is of a type this account may not upload.', 'alphabridge-mcp' ), $file['path'] ) );
			} elseif ( $main && ! current_user_can( 'unfiltered_upload' ) && (string) $check['type'] !== (string) $prepared['postarr']['post_mime_type'] ) {
				/* translators: 1: the path of a file under the uploads, 2: its type by its content (image/jpeg, …), 3: the type the attachment says. */
				$done = AB_MCP_Sync_Post_Writer::locked( 'attachment:file_type', sprintf( __( 'By its content, the file %1$s is %2$s; the attachment says %3$s.', 'alphabridge-mcp' ), $file['path'], (string) $check['type'], (string) $prepared['postarr']['post_mime_type'] ) );
			}
		}
		if ( true !== $done ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- the temporary copy of this request.
			return $done;
		}
		return $tmp;
	}

	/**
	 * The folder of a file to lay, under the resolved uploads (decision 26;
	 * branch 10, Codex round 1, A1 and B8): the uploads folder itself first
	 * (a site without an upload yet: made in the folder files_plan()
	 * resolved), then each folder on the way, one level at a time: a link
	 * locks, a file where a folder goes locks, a missing one is made with
	 * wp_mkdir_p() for that one level under its checked parent (decision 26)
	 * and every level checked again by its resolved
	 * path, so a folder only counts where it resolves to itself under the
	 * uploads. A folder another hand made somewhere else in between stays as
	 * it is (nothing is deleted) and the file is not laid.
	 *
	 * @param string $root The resolved uploads.
	 * @param string $path The file, relative (AB_MCP_Sync_Media::safe_path()).
	 * @return true|WP_Error
	 */
	private static function folder( $root, $path ) {
		$parts = explode( '/', (string) $path );
		array_pop( $parts );
		$at = rtrim( (string) $root, '/' );
		foreach ( array_merge( array( '' ), $parts ) as $part ) {
			$above = '' === $part ? dirname( $at ) : $at;
			$at    = '' === $part ? $at : $at . '/' . $part;
			clearstatcache( true );
			if ( is_link( $at ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:unsafe_path', sprintf( __( 'A link lies on the way to the file %s.', 'alphabridge-mcp' ), $path ) );
			}
			if ( ! file_exists( $at ) ) {
				// One level under a folder checked just before (its parent):
				// wp_mkdir_p() makes only it, with the permissions of the folder
				// above, as for an upload (decision 26).
				if ( ! is_dir( $above ) || ! wp_mkdir_p( $at ) ) {
					/* translators: %s: the path of a file under the uploads. */
					return new WP_Error( 'ab_mcp_sync_media_folder', sprintf( __( 'The folder of the file %s could not be made in the uploads of this site, so it was not laid. Give the uploads folder write permission in the file manager of your hosting, then call again.', 'alphabridge-mcp' ), $path ) );
				}
				clearstatcache( true );
			}
			if ( ! is_link( $at ) && file_exists( $at ) && ! is_dir( $at ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:replace_file', sprintf( __( 'A file lies where the folder of the file %s would be.', 'alphabridge-mcp' ), $path ) );
			}
			$real = realpath( $at );
			if ( is_link( $at ) || false === $real || $real !== $at || ! is_dir( $real ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return AB_MCP_Sync_Post_Writer::locked( 'attachment:unsafe_path', sprintf( __( 'The folder of the file %s does not resolve to itself under the uploads.', 'alphabridge-mcp' ), $path ) );
			}
		}
		return true;
	}

	/**
	 * Lay one file exclusively (fopen 'xb': never over anything) from its
	 * temporary copy, and read it back (branch 10, Codex round 1, A1): right
	 * before the open its folder is asked again (it resolves to itself under
	 * the uploads, no link), with no save of the journal in between; right
	 * after it the file opened is shown to be the one at its path under the
	 * uploads (device and inode of the handle, fstat(), as those of the path,
	 * lstat(); the path and its folder resolve to themselves). Where it is
	 * not, nothing is written into it: it is closed and stays as it is, empty
	 * and named (unclear, never the run's own, nothing deleted).
	 *
	 * @param string $root The resolved uploads.
	 * @param string $full The path of the file.
	 * @param string $from The temporary copy.
	 * @param array  $file path, sha256, size.
	 * @return array{state:string,own:bool,note:string} state laid, failed (nothing laid: the path was taken, or its folder is no longer the checked one), unclear (a file was made, not provably at its path under the uploads) or partial (laid by the run, not as planned).
	 */
	private static function lay( $root, $full, $from, array $file ) {
		$root = rtrim( (string) $root, '/' );
		$dir  = dirname( (string) $full );
		clearstatcache( true ); // The realpath cache as well (Codex round 3 of branch 10, A1): realpath() asked fresh.
		$real_dir = realpath( $dir );
		if ( is_link( $dir ) || false === $real_dir || $real_dir !== $dir || ! is_dir( $real_dir ) || ( $dir !== $root && 0 !== strpos( $dir, $root . '/' ) ) ) {
			return array(
				'state' => 'failed',
				'own'   => false,
				/* translators: %s: the path of a file under the uploads. */
				'note'  => sprintf( __( 'The file %s was not laid: its folder does not resolve to itself under the uploads any more (another hand changed it since the check); nothing was written.', 'alphabridge-mcp' ), $file['path'] ),
			);
		}
		if ( is_callable( self::$probe ) ) {
			call_user_func( self::$probe, (string) $full, 'open' );
		}
		$out = @fopen( (string) $full, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- exclusive: a file there is never written over.
		if ( false === $out ) {
			return array(
				'state' => 'failed',
				'own'   => false,
				/* translators: %s: the path of a file under the uploads. */
				'note'  => sprintf( __( 'The file %s was not laid: the path is taken on this site since the check (another file, a link), or the folder is not writable; nothing there was written over.', 'alphabridge-mcp' ), $file['path'] ),
			);
		}
		$opened = fstat( $out );
		clearstatcache( true ); // The realpath cache as well (Codex round 3 of branch 10, A1): realpath() asked fresh.
		$there  = @lstat( (string) $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is answered.
		$placed = is_array( $opened ) && is_array( $there ) && (int) $opened['dev'] === (int) $there['dev'] && (int) $opened['ino'] === (int) $there['ino'] && realpath( (string) $full ) === (string) $full && realpath( $dir ) === $dir;
		if ( ! $placed ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return array(
				'state' => 'unclear',
				'own'   => false,
				/* translators: %s: the path of a file under the uploads. */
				'note'  => sprintf( __( 'A file was made for %s, but it is not provably the one at that path under the uploads (another hand changed a folder on the way as it was opened): nothing was written into it, it stays as it is, empty; check the uploads and the folders around them on this site by hand.', 'alphabridge-mcp' ), $file['path'] ),
			);
		}
		$in   = @fopen( (string) $from, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$done = false === $in ? false : stream_copy_to_stream( $in, $out );
		if ( false !== $in ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$flushed = fflush( $out );
		if ( is_callable( self::$probe ) ) {
			call_user_func( self::$probe, (string) $full, 'written' );
		}
		// The place shown again once the bytes are written, before the file
		// counts as laid (Codex round 2 of branch 10, A1): another hand that
		// moved a folder on its way while the handle was open has the bytes
		// written where the folder went, also where it set a link to the new
		// place at the old one (lstat() reaches the same inode through it;
		// realpath(), asked fresh, does not resolve to the path). PHP cannot
		// hold a folder in place for an open handle: this finds such a move
		// where it can be seen, never prevents it, and a swap after this last
		// check stays unseen (boundary C).
		$written = fstat( $out );
		clearstatcache( true ); // The realpath cache as well (Codex round 3 of branch 10, A1): realpath() asked fresh.
		$there   = @lstat( (string) $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failure is answered.
		$still   = is_array( $written ) && is_array( $there ) && (int) $written['dev'] === (int) $there['dev'] && (int) $written['ino'] === (int) $there['ino'] && realpath( (string) $full ) === (string) $full && realpath( $dir ) === $dir;
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( ! $still ) {
			return array(
				'state' => 'unclear',
				'own'   => false,
				/* translators: %s: the path of a file under the uploads. */
				'note'  => sprintf( __( 'The bytes of the file %s were written, but the file is not provably at its path under the uploads any more (another hand moved a folder on its way as it was written): the bytes of the attachment may lie outside the uploads now. Nothing more is laid; check the uploads and the folders around them on this site by hand.', 'alphabridge-mcp' ), $file['path'] ),
			);
		}
		clearstatcache( true, (string) $full );
		$sha = @hash_file( 'sha256', (string) $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
		if ( false === $done || ! $flushed || ! is_string( $sha ) || ! hash_equals( (string) $file['sha256'], $sha ) || (int) @filesize( (string) $full ) !== (int) $file['size'] ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return array(
				'state' => 'partial',
				'own'   => true,
				/* translators: %s: the path of a file under the uploads. */
				'note'  => sprintf( __( 'The file %s was made by the run but does not read back whole (the disk, or a hook of this site); it stays as the run\'s own.', 'alphabridge-mcp' ), $file['path'] ),
			);
		}
		return array(
			'state' => 'laid',
			'own'   => true,
			'note'  => '',
		);
	}

	/**
	 * The answer of lay_files() where a file was not laid.
	 *
	 * @param array  $journal Journal.
	 * @param string $why     Why, as a whole sentence (a message of an error, a note).
	 * @return array{ok:bool,journal:array,message:string}
	 */
	private static function not_laid( array $journal, $why ) {
		$own      = self::own_files( $journal );
		$unclear  = self::unclear_files( $journal );
		$replaced = self::replaced( $journal );
		// Whole sentences one after the other: the files not laid whole, why,
		// the files the run laid before, the files unclear, the files replaced
		// (Z8b branch 9) or that none was.
		$message = trim( __( 'The files of the attachment were not laid whole, and its row was not written.', 'alphabridge-mcp' ) . ' ' . (string) $why );
		if ( array() !== $own ) {
			/* translators: %d: number of files the run laid before. */
			$message .= ' ' . sprintf( _n( 'The %d file the run laid before stays as its own (files, with its path): nothing is deleted. Where AlphaBridge Pro is active with its licence, a new report names it as a file of the uploads only on this site (wp_site_diff), and a run moves it into its backup with its number in select and in accept (wp_site_push); else delete it by hand over SFTP.', 'The %d files the run laid before stay as their own (files, with their paths): nothing is deleted. Where AlphaBridge Pro is active with its licence, a new report names each as a file of the uploads only on this site (wp_site_diff), and a run moves it into its backup with its number in select and in accept (wp_site_push); else delete them by hand over SFTP.', count( $own ), 'alphabridge-mcp' ), count( $own ) );
		}
		if ( array() !== $unclear ) {
			/* translators: %d: number of files whose state is unclear. */
			$message .= ' ' . sprintf( _n( '%d file is unclear (files_unclear, with its path): check it by hand.', '%d files are unclear (files_unclear, with their paths): check them by hand.', count( $unclear ), 'alphabridge-mcp' ), count( $unclear ) );
		}
		if ( array() !== $replaced ) {
			$message .= ' ' . self::replaced_note( $journal );
		} elseif ( in_array( true, array_map( static fn( $file ) => is_array( $file ) && isset( $file['was'] ), isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array() ), true ) ) {
			$message .= ' ' . __( 'Nothing was written over: every file of this site the attachment names keeps its bytes.', 'alphabridge-mcp' );
		}
		return array(
			'ok'      => false,
			'state'   => array() === $unclear && array() === $replaced ? 'failed' : 'unclear',
			'journal' => $journal,
			'message' => $message,
		);
	}

	/* ------------------------------------- the files replaced (Z8b branch 9) */

	/**
	 * What each file to replace is before (lay_files(); Z8b branch 9, plan
	 * E15, Z33): from the reading of the attachment as live_hash() reads it,
	 * whole and with the hash of the plan, never a measure of its own (a
	 * change by another hand between the check of the engine and this reading
	 * would else be was). Each file replace of the plan gets was (SHA-256 and
	 * size); a file the reading does not name, or names with the new bytes,
	 * refuses the step (media:changed), nothing backed up or written.
	 *
	 * @param array|WP_Error $plan     files_plan().
	 * @param array          $prepared target_of().
	 * @param int|null       $live_id  The attachment here.
	 * @return array|WP_Error The plan, its files to replace with was.
	 */
	private static function with_was( $plan, array $prepared, $live_id ) {
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$listed = null;
		foreach ( $plan['files'] as $i => $file ) {
			if ( 'replace' !== $file['state'] ) {
				continue;
			}
			$listed = $listed ?? self::listed_now( $prepared, $live_id );
			if ( ! isset( $listed[ $file['path'] ] ) || hash_equals( (string) $file['sha256'], $listed[ $file['path'] ]['sha256'] ) ) {
				return new WP_Error( 'ab_mcp_sync_media_changed', self::changed_since( $live_id, $file['path'] ) );
			}
			$plan['files'][ $i ]['was'] = $listed[ $file['path'] ];
		}
		// The old sizes the confirmed plan names in retires (Z8b limit 9),
		// each with was from the same reading; one it does not hold stays.
		$plan['retire'] = array();
		foreach ( isset( $prepared['retires'] ) && is_array( $prepared['retires'] ) ? $prepared['retires'] : array() as $path ) {
			$listed = $listed ?? self::listed_now( $prepared, $live_id );
			if ( isset( $listed[ $path ] ) ) {
				$plan['retire'][ (string) $path ] = $listed[ $path ];
			}
		}
		return $plan;
	}

	/**
	 * The files of the attachment here by path, each with its SHA-256 and
	 * size, from a reading as live_hash() reads it, whole and with the hash
	 * of the plan (with_was()); none where it is not.
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here.
	 * @return array<string,array{sha256:string,size:int}>
	 */
	private static function listed_now( array $prepared, $live_id ) {
		$read   = null === $live_id ? null : self::live_read( (int) $live_id, is_array( $prepared['source'] ?? null ) ? $prepared['source'] : array() );
		$listed = array();
		if ( is_array( $read ) && ! empty( $read['complete'] ) && isset( $read['hash'], $prepared['live_hash'] ) && hash_equals( (string) $prepared['live_hash'], (string) $read['hash'] ) ) {
			foreach ( isset( $read['form']['files'] ) && is_array( $read['form']['files'] ) ? $read['form']['files'] : array() as $one ) {
				$listed[ (string) $one['path'] ] = array(
					'sha256' => (string) $one['sha256'],
					'size'   => (int) $one['size'],
				);
			}
		}
		return $listed;
	}

	/**
	 * The files to replace before the first file of the step (lay_files();
	 * Z8b branch 9): the entrance asked for the set (plan), then every old
	 * file backed up through it (backup, kept()), its references saved in
	 * the journal. A step that replaces no file and moves no old size into
	 * its backup (retire, Z8b limit 9) asks nothing.
	 *
	 * @param int      $run_id   Run.
	 * @param int      $seq      Step.
	 * @param array    $journal  Journal, its files with was.
	 * @param array    $plan     files_plan().
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here.
	 * @param callable $save     The save of the journal.
	 * @return array{ok:bool,journal:array,why:string}
	 */
	private static function kept_saved( $run_id, $seq, array $journal, array $plan, array $prepared, $live_id, callable $save ) {
		if ( ! in_array( 'replace', array_column( $plan['files'], 'state' ), true ) && array() === $plan['retire'] ) {
			return self::one_failed( $journal, '', true );
		}
		$kept = self::kept( $run_id, $seq, $journal, $plan, $prepared, $live_id );
		if ( ! is_array( $kept ) ) {
			return self::one_failed( $journal, $kept );
		}
		if ( true !== $save( $kept ) ) {
			return self::one_failed( $kept, __( 'The journal of the step could not be saved after the backup of the files to replace, so none of them was replaced.', 'alphabridge-mcp' ) );
		}
		return self::one_failed( $kept, '', true );
	}

	/**
	 * The entrance asked for the files a step replaces (lay_files()): plan,
	 * then backup, and the references of the backup in the journal (kept of
	 * each file, kept of the journal: the place a person finds them at).
	 *
	 * @param int      $run_id   Run.
	 * @param int      $seq      Step.
	 * @param array    $journal  Journal, its files with was.
	 * @param array    $plan     files_plan().
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here.
	 * @return array|string The journal, or why not, as whole sentences.
	 */
	private static function kept( $run_id, $seq, array $journal, array $plan, array $prepared, $live_id ) {
		$old = null === $live_id ? null : AB_MCP_Sync_Media::paths_of( (int) $live_id );
		if ( ! is_array( $old ) ) {
			return __( 'The file list of the attachment on this site does not read whole, so none of its files was replaced.', 'alphabridge-mcp' );
		}
		$in = array(
			'run_id'  => (int) $run_id,
			'seq'     => (int) $seq,
			'live_id' => (int) $live_id,
			'root'    => (string) $plan['root'],
			'old'     => array_values( array_map( 'strval', $old ) ),
			'new'     => array_values( array_map( 'strval', array_column( $prepared['files'], 'path' ) ) ),
			'files'   => array_values( array_filter( $journal['files'], static fn( $file ) => isset( $file['was'] ) ) ),
		);
		$named = self::enter( 'plan', $in );
		if ( true !== $named ) {
			return $named->get_error_message();
		}
		$made = self::enter( 'backup', $in );
		if ( is_wp_error( $made ) ) {
			return $made->get_error_message();
		}
		foreach ( $journal['files'] as $k => $file ) {
			if ( ! isset( $file['was'] ) ) {
				continue;
			}
			if ( ! isset( $made['files'][ $file['path'] ] ) || ! is_array( $made['files'][ $file['path'] ] ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return sprintf( __( 'Not written (media:no_backup): the backup of the file %s was not confirmed, so none of the files of the attachment was replaced. Check the protected store on the page AlphaBridge → Staging, then plan again.', 'alphabridge-mcp' ), (string) $file['path'] );
			}
			$journal['files'][ $k ]['kept'] = $made['files'][ $file['path'] ];
		}
		$journal['kept'] = (string) $made['where'];
		return $journal;
	}

	/**
	 * One file replaced through the entrance (lay_files()): the rights right
	 * before it (may_lay(), as for a file laid, and handed on, so the
	 * replacer asks them again right before its rename()), the journal
	 * replacing, the entrance (put), the journal replaced; a file the
	 * replacer says it wrote nothing at is failed, any other end stays
	 * replacing (unclear).
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $journal Journal.
	 * @param int      $i       The file, by its place in the journal.
	 * @param string   $root    The resolved uploads.
	 * @param string   $from    Its temporary copy (provide()).
	 * @param int|null $live_id The attachment here.
	 * @param callable $save    The save of the journal.
	 * @return array{ok:bool,journal:array,why:string}
	 */
	private static function put( $run_id, $seq, array $journal, $i, $root, $from, $live_id, callable $save ) {
		$file = $journal['files'][ $i ];
		$may  = self::may_lay( $live_id, $file );
		if ( true !== $may ) {
			return array(
				'ok'      => false,
				'journal' => $journal,
				'why'     => $may,
			);
		}
		$journal['files'][ $i ]['state'] = 'replacing';
		if ( true !== $save( $journal ) ) {
			$journal['files'][ $i ]['state'] = 'planned';
			return array(
				'ok'      => false,
				'journal' => $journal,
				/* translators: %s: the path of a file under the uploads. */
				'why'     => sprintf( __( 'The journal of the step could not be saved before the file %s, so it was not replaced.', 'alphabridge-mcp' ), (string) $file['path'] ),
			);
		}
		$put = self::enter(
			'put',
			array(
				'run_id'  => (int) $run_id,
				'seq'     => (int) $seq,
				'live_id' => (int) $live_id,
				'root'    => (string) $root,
				'from'    => (string) $from,
				'file'    => $file,
				'may'     => static fn() => self::may_lay( $live_id, $file ),
			)
		);
		if ( true === $put ) {
			$journal['files'][ $i ]['state'] = 'replaced';
		} else {
			$data = $put->get_error_data();
			if ( is_array( $data ) && array_key_exists( 'written', $data ) && false === $data['written'] ) {
				$journal['files'][ $i ]['state'] = 'failed';
			}
			$journal['files'][ $i ]['note'] = $put->get_error_message();
		}
		$saved = $save( $journal );
		if ( 'replaced' !== $journal['files'][ $i ]['state'] ) {
			return array(
				'ok'      => false,
				'journal' => $journal,
				'why'     => $put->get_error_message(),
			);
		}
		if ( true !== $saved ) {
			return array(
				'ok'      => false,
				'journal' => $journal,
				/* translators: %s: the path of a file under the uploads. */
				'why'     => sprintf( __( 'The journal of the step could not be saved after the file %s, so no further file was laid or replaced.', 'alphabridge-mcp' ), (string) $file['path'] ),
			);
		}
		AB_MCP_Change_Lock::touch();
		return array(
			'ok'      => true,
			'journal' => $journal,
			'why'     => '',
		);
	}

	/**
	 * The replacer of media files called (AB_MCP_Sync_Media_Replace::enter(),
	 * the entrance of the files a step replaces): its answer where it is one
	 * this version reads (true or a WP_Error; for backup the place and the
	 * references), else a refusal (fail closed).
	 *
	 * @param string $at plan, backup, put or back.
	 * @param array  $in What it is given.
	 * @return true|array|WP_Error
	 */
	private static function enter( $at, array $in ) {
		$answer = AB_MCP_Sync_Media_Replace::enter( (string) $at, $in );
		if ( true === $answer || is_wp_error( $answer ) || ( 'backup' === $at && is_array( $answer ) && isset( $answer['where'], $answer['files'] ) && is_string( $answer['where'] ) && is_array( $answer['files'] ) ) ) {
			return $answer;
		}
		if ( 'retire' === $at && is_array( $answer ) && array() === array_filter( $answer, static fn( $one ) => true !== $one && ! is_wp_error( $one ) ) ) {
			// The old sizes (Z8b limit 9): by path, true or why it stays.
			return $answer;
		}
		return new WP_Error( 'ab_mcp_sync_media_entrance', __( 'Not written (media:no_entrance): the replacer of media files gave an answer this version of AlphaBridge does not read, so nothing of the attachment was replaced or put back. Check that AlphaBridge MCP is up to date in wp-admin (Plugins), update it where it is not, then plan again.', 'alphabridge-mcp' ) );
	}

	/**
	 * The refusal where the attachment here does not read as the plan read it
	 * as its files are to be replaced (lay_files()).
	 *
	 * @param int|null $live_id The attachment here.
	 * @param string   $path    The file to replace.
	 * @return string
	 */
	private static function changed_since( $live_id, $path ) {
		/* translators: 1: attachment id on this site, 2: the path of a file under the uploads. */
		return sprintf( __( 'Not written (media:changed): the attachment %1$d of this site changed since the plan, or does not read whole, as its file %2$s was to be replaced; nothing of it was backed up or written. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) $live_id, (string) $path );
	}

	/**
	 * The SHA-256 and the size of the plain file this site has at a path of
	 * the uploads, read as files_plan() reads it; null where it has none or
	 * it does not read (plan_item(), old_only()).
	 *
	 * @param string $path The path under the uploads.
	 * @return array{sha256:string,size:int}|null
	 */
	private static function bytes_here( $path ) {
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( (string) $uploads['dir'] ) : false;
		if ( false === $root || 'file' !== AB_MCP_Sync_Media::target_state( $root, (string) $path ) ) {
			return null;
		}
		$sha  = @hash_file( 'sha256', $root . '/' . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed read is answered.
		$size = @filesize( $root . '/' . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_string( $sha ) && false !== $size ? array(
			'sha256' => $sha,
			'size'   => (int) $size,
		) : null;
	}

	/**
	 * The files of a step that replaces files which only the list of the
	 * attachment here names (an old size the target no longer names), each
	 * as present with its SHA-256 and size as it lies now, never own, so
	 * the entrance gets it on the way back with its bytes as was
	 * (back_files()) and holds the set where another hand changed it since,
	 * also after an abort before files_seen (Codex round over branch 9).
	 * An old size the confirmed plan names in retires (with_was(); Z8b
	 * limit 9) is planned instead, with was and retire, for retire_saved().
	 * None for a step that replaces no file and retires none, or a path
	 * that does not read.
	 *
	 * @param array    $plan files_plan() with was and retire (with_was()).
	 * @param string[] $here The file list of the attachment here.
	 * @return array[] Entries of the journal.
	 */
	private static function old_only( array $plan, array $here ) {
		$out    = array();
		$retire = $plan['retire'];
		if ( ! in_array( 'replace', array_column( $plan['files'], 'state' ), true ) && array() === $retire ) {
			return $out;
		}
		foreach ( array_diff( array_map( 'strval', $here ), array_map( 'strval', array_column( $plan['files'], 'path' ) ) ) as $path ) {
			$bytes = $retire[ $path ] ?? self::bytes_here( $path );
			if ( null !== $bytes ) {
				$out[] = array(
					'path'   => $path,
					'sha256' => $bytes['sha256'],
					'size'   => $bytes['size'],
					'state'  => isset( $retire[ $path ] ) ? 'planned' : 'present',
					'own'    => false,
				) + ( isset( $retire[ $path ] ) ? array(
					'was'    => $bytes,
					'retire' => true,
				) : array() );
			}
		}
		return $out;
	}

	/**
	 * The old sizes of a step into its backup once every part of the
	 * attachment is written as its target (AB_MCP_Sync_Engine::boundary(),
	 * before the step is done; Z8b limit 9, Codex on F5, 2: where its row or
	 * its meta is not written, the attachment still names them, so each
	 * stays where it is, planned): retire_saved(), then the files as they
	 * lie now, the reading the way back compares against (files_seen),
	 * saved. Nothing for a step that retires none, or where the uploads do
	 * not resolve.
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $journal Journal.
	 * @param int|null $live_id The attachment here.
	 * @return array{journal:array,why:string} The journal; why not every old size went as asked, '' for none.
	 */
	public static function retire_after( $run_id, $seq, array $journal, $live_id ) {
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( (string) $uploads['dir'] ) : false;
		if ( false === $root || array() === array_filter( isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array(), static fn( $file ) => ! empty( $file['retire'] ) ) ) {
			return array(
				'journal' => $journal,
				'why'     => '',
			);
		}
		$save                  = static fn( array $journal ) => AB_MCP_Sync_Run::update_step( (int) $run_id, (int) $seq, array( 'parts' => $journal ), 'begun' );
		$retired               = self::retire_saved( $run_id, $seq, $journal, $root, $live_id, $save );
		$journal               = $retired['journal'];
		$journal['files_seen'] = self::files_state( $journal );
		$save( $journal );
		return array(
			'journal' => $journal,
			'why'     => (string) $retired['why'],
		);
	}

	/**
	 * The old sizes of a step moved into its backup (retire_after(), every
	 * part written, each only with its copy in the backup confirmed by
	 * kept_saved(), else it stays planned; Z8b limit
	 * 9): the journal saved with each retiring, the entrance (retire), then
	 * each retired, or where the entrance leaves it (named since the plan,
	 * changed, the rights) stays with why; an answer it does not read
	 * leaves them retiring (unclear).
	 *
	 * @param int      $run_id  Run.
	 * @param int      $seq     Step.
	 * @param array    $journal Journal.
	 * @param string   $root    The resolved uploads.
	 * @param int|null $live_id The attachment here.
	 * @param callable $save    The save of the journal.
	 * @return array{ok:bool,journal:array,why:string}
	 */
	private static function retire_saved( $run_id, $seq, array $journal, $root, $live_id, callable $save ) {
		// Only an old size whose copy the backup confirmed (kept, kept()).
		$at = array_keys( array_filter( $journal['files'], static fn( $file ) => ! empty( $file['retire'] ) && 'planned' === $file['state'] && isset( $file['kept'] ) ) );
		if ( array() === $at ) {
			return self::one_failed( $journal, '', true );
		}
		$planned = $journal;
		foreach ( $at as $k ) {
			$journal['files'][ $k ]['state'] = 'retiring';
		}
		if ( true !== $save( $journal ) ) {
			return self::one_failed( $planned, __( 'The journal of the step could not be saved before its old sizes, so none of them was removed: each stays where it is, and its copy in the backup of the run is only a copy. Check that the database of this site accepts writes; where nothing on this site shows an old size any more, remove it by hand (SFTP).', 'alphabridge-mcp' ) );
		}
		$out = self::enter(
			'retire',
			array(
				'run_id'  => (int) $run_id,
				'seq'     => (int) $seq,
				'live_id' => (int) $live_id,
				'root'    => (string) $root,
				'files'   => array_values( array_intersect_key( $journal['files'], array_flip( $at ) ) ),
				'may'     => static fn() => current_user_can( 'edit_post', (int) $live_id ) && current_user_can( 'upload_files' ),
			)
		);
		$why = is_wp_error( $out ) ? $out->get_error_message() : '';
		foreach ( is_array( $out ) ? $at : array() as $k ) {
			$one  = $out[ (string) $journal['files'][ $k ]['path'] ] ?? null;
			$data = is_wp_error( $one ) ? $one->get_error_data() : null;
			if ( true === $one ) {
				$journal['files'][ $k ]['state'] = 'retired';
			} elseif ( is_array( $data ) && false === ( $data['written'] ?? null ) ) {
				$journal['files'][ $k ]['state'] = 'stays';
				$journal['files'][ $k ]['note']  = $one->get_error_message();
			} else {
				$why = '' === $why && is_wp_error( $one ) ? $one->get_error_message() : $why;
			}
		}
		if ( true !== $save( $journal ) && '' === $why ) {
			/* translators: %s: the path of a file under the uploads. */
			$why = sprintf( __( 'The journal of the step could not be saved after the file %s, so no further file was laid or replaced.', 'alphabridge-mcp' ), (string) $journal['files'][ $at[0] ]['path'] );
		}
		return self::one_failed( $journal, $why, '' === $why );
	}

	/**
	 * The files of a journal the step replaced or was replacing (replaced,
	 * replacing), or moved into its backup or was moving (retired,
	 * retiring; Z8b limit 9): the trigger of the way back through the
	 * entrance (files_back()) and of the word of the engine on a step
	 * that deviated (replaced_note()); never a part, never files_seen.
	 *
	 * @param array    $journal Journal.
	 * @param string[] $states  The states asked.
	 * @return array[]
	 */
	public static function replaced( array $journal, array $states = array( 'replacing', 'replaced', 'retiring', 'retired' ) ) {
		$out = array();
		foreach ( isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array() as $file ) {
			if ( is_array( $file ) && in_array( (string) ( $file['state'] ?? '' ), $states, true ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/**
	 * The place of the backup of the files a step replaced, as a person
	 * finds it (the answer of the entrance), or the words for it.
	 *
	 * @param array $journal Journal.
	 * @return string
	 */
	private static function kept_where( array $journal ) {
		return isset( $journal['kept'] ) && is_string( $journal['kept'] ) && '' !== $journal['kept'] ? $journal['kept'] : __( 'the backups of the run in the protected store', 'alphabridge-mcp' );
	}

	/**
	 * What the answer of a step says of the files it replaced: their number
	 * and the place of their old versions; null where it replaced none (the
	 * engine adds it where the object deviated, AB_MCP_Sync_Engine::
	 * deviated(), and not_laid() where a file was not laid).
	 *
	 * @param array $journal Journal.
	 * @return string|null
	 */
	public static function replaced_note( array $journal ) {
		$n   = count( self::replaced( $journal, array( 'replacing', 'replaced' ) ) );
		$m   = count( self::replaced( $journal, array( 'retiring', 'retired' ) ) );
		/* translators: 1: number of files, 2: the place of the backup (a folder of the protected store). */
		$old = 0 === $m ? '' : ' ' . sprintf( _n( 'The step moved %1$d old size of the attachment, which nothing on this site named, out of its place, or was moving it (retired or retiring in its journal); its copy is in the backup of the run (%2$s). The way back of the run (wp_site_revert) puts it back where its place is empty; where it does not, put the copy back by hand from the backup where it is wanted.', 'The step moved %1$d old sizes of the attachment, which nothing on this site named, out of their places, or was moving them (retired or retiring in its journal); their copies are in the backup of the run (%2$s). The way back of the run (wp_site_revert) puts each back where its place is empty; where it does not, put the copies back by hand from the backup where they are wanted.', $m, 'alphabridge-mcp' ), $m, self::kept_where( $journal ) );
		if ( 0 === $n ) {
			return '' === $old ? null : trim( $old );
		}
		/* translators: 1: number of files, 2: the place of the backup (a folder of the protected store). */
		return sprintf( _n( 'The step replaced %1$d file of the attachment, or was replacing it (replaced or replacing in its journal; never the run\'s own): its old version is in the backup of the run (%2$s). Check the attachment in the media library; put the old version back by hand from the backup where it is wanted, or through the way back of the run (wp_site_revert) where it takes it.', 'The step replaced %1$d files of the attachment, or was replacing them (replaced or replacing in its journal; never the run\'s own): their old versions are in the backup of the run (%2$s). Check the attachment in the media library; put the old versions back by hand from the backup where they are wanted, or through the way back of the run (wp_site_revert) where it takes them.', $n, 'alphabridge-mcp' ), $n, self::kept_where( $journal ) ) . $old;
	}

	/**
	 * The rule of the seam for the way back of a step whose files were
	 * replaced (AB_MCP_Sync_Engine::put_back(), after its checks and before
	 * the first part; Z8b branch 9, plan E15, Z33): first the rights,
	 * restore_right() for every member of together() (edit_post,
	 * upload_files, restore_files()), whether the journal holds it as a part
	 * or not; then the entrance (back), which puts the set back or nothing.
	 * A refusal of the group (group_refusal(), asked before), of the rights
	 * or of the entrance holds the object whole.
	 *
	 * The entrance gets: run_id and seq of the way back, wrote (the run
	 * that wrote), live_id, root (the resolved uploads), files (the files
	 * of the journal with was: path, sha256 and size as written, state, was,
	 * kept) and kept (the place of the backup); it answers true where every
	 * file is back as was, or a WP_Error with the place of the backup where
	 * nothing is back.
	 *
	 * @param array       $journal Journal of the step that wrote.
	 * @param int         $live_id The attachment here.
	 * @param array       $backup  current() of the backup.
	 * @param array|null  $seen    current() as read now.
	 * @param array       $way     run_id and seq of the way back, wrote.
	 * @param string|null $held    Why the group that goes back only together does not, or null.
	 * @return true|string Why not, as whole sentences.
	 */
	public static function files_back( array $journal, $live_id, array $backup, $seen, array $way, $held = null ) {
		$where = self::kept_where( $journal );
		/* translators: 1: why not, one or more whole sentences, 2: the place of the backup (a folder of the protected store). */
		$text = __( 'Not every file the step replaced goes back, and so the attachment does not go back (its meta stays as it is): %1$s The old versions of the files not put back stay in the backup of the run (%2$s). This way back counts as taken and is not planned again: check the attachment in the media library, and put those old versions back by hand from the backup (SFTP).', 'alphabridge-mcp' );
		if ( null !== $held ) {
			return sprintf( $text, (string) $held, $where );
		}
		foreach ( self::together() as $members ) {
			foreach ( $members as $member ) {
				$may = self::restore_right( (string) $member, $live_id, $backup, is_array( $seen ) ? $seen : array(), $journal );
				if ( true !== $may ) {
					return sprintf( $text, (string) $may, $where );
				}
			}
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		$back    = self::enter(
			'back',
			array(
				'run_id'  => (int) ( $way['run_id'] ?? 0 ),
				'seq'     => (int) ( $way['seq'] ?? 0 ),
				'wrote'   => (int) ( $way['wrote'] ?? 0 ),
				'live_id' => (int) $live_id,
				'root'    => '' === $uploads['problem'] ? (string) realpath( (string) $uploads['dir'] ) : '',
				'files'   => self::back_files( $journal ),
				'kept'    => $where,
			)
		);
		return true === $back ? true : sprintf( $text, $back->get_error_message(), $where );
	}

	/**
	 * The files of a journal the entrance gets on the way back (files_back()):
	 * each with was, and each the step found as the target (present) with
	 * its bytes as was, so the replacer holds the set where another hand
	 * changed such a file since, also after an abort before files_seen
	 * (Codex round over P1 and P2 of branch 9).
	 *
	 * @param array $journal Journal.
	 * @return array[]
	 */
	private static function back_files( array $journal ) {
		$out = array();
		foreach ( isset( $journal['files'] ) && is_array( $journal['files'] ) ? $journal['files'] : array() as $file ) {
			if ( is_array( $file ) && ! isset( $file['was'] ) && 'present' === ( $file['state'] ?? null ) && isset( $file['sha256'], $file['size'] ) ) {
				$file['was'] = array(
					'sha256' => (string) $file['sha256'],
					'size'   => (int) $file['size'],
				);
			}
			if ( is_array( $file ) && isset( $file['was'] ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/**
	 * The references of a field without a counterpart on this site, as the
	 * tools name them (post 12, term 4; the first five), for a sentence of
	 * the caller.
	 *
	 * @param array[] $missing The missing references (space, id).
	 * @return string
	 */
	private static function missing_refs( array $missing ) {
		$out = array();
		foreach ( array_slice( $missing, 0, 5 ) as $m ) {
			$out[] = (string) ( $m['space'] ?? '?' ) . ' ' . (int) ( $m['id'] ?? 0 );
		}
		return implode( ', ', $out );
	}

	/**
	 * The file list of a line checked: each a plain path under the uploads,
	 * a SHA-256 in hex and a size; sorted by path, each once.
	 *
	 * @param mixed $files The form's files.
	 * @return array[]|null
	 */
	private static function files_of( $files ) {
		if ( ! is_array( $files ) || ! array_is_list( $files ) ) {
			return null;
		}
		$out = array();
		foreach ( $files as $file ) {
			$path = is_array( $file ) && isset( $file['path'] ) ? AB_MCP_Sync_Post_Writer::bytes( $file['path'] ) : '';
			if ( ! is_array( $file ) || array( 'path', 'sha256', 'size' ) !== self::sorted_keys( $file ) || ! AB_MCP_Sync_Media::safe_path( $path ) || ! is_string( $file['sha256'] ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $file['sha256'] ) || ! is_int( $file['size'] ) || $file['size'] < 0 || isset( $out[ $path ] ) ) {
				return null;
			}
			$out[ $path ] = array(
				'path'   => $path,
				'sha256' => $file['sha256'],
				'size'   => $file['size'],
			);
		}
		ksort( $out, SORT_STRING );
		return array_values( $out );
	}

	/**
	 * @param string $path A path.
	 * @return string Its last segment.
	 */
	private static function base( $path ) {
		$path = (string) $path;
		$at   = strrpos( $path, '/' );
		return false === $at ? $path : (string) substr( $path, $at + 1 );
	}

	/**
	 * @param array $array Array.
	 * @return string[] Its keys, sorted.
	 */
	private static function sorted_keys( array $array ) {
		$keys = array_map( 'strval', array_keys( $array ) );
		sort( $keys );
		return $keys;
	}

	/* ----------------------------------------------- the parts of a step */

	/**
	 * The parts that go back only together, all or none (Codex round 2 of
	 * branch 10, A4): the three keys that name the files of the attachment,
	 * so the list they name after the way back is the one restore_files()
	 * checked (a key that stays, another that goes back, named a list no one
	 * checked: the sizes of the metadata beside a main file that stayed).
	 *
	 * @return string[][]
	 */
	public static function together() {
		return array( array_map( static fn( $key ) => 'meta:' . $key, self::FILE_META ) );
	}

	/**
	 * Whether this account may put a part back as the way back writes it:
	 * the rights the forward write asks (decision 28; jede Prüfung, die
	 * vorwärts gilt, gilt auch auf dem Rückweg): the row and any other key as
	 * for a post (AB_MCP_Sync_Post_Writer::restore_right()); an own key with
	 * edit_post, one that names files with upload_files as well, and the file
	 * the backed-up _wp_attached_file names of a type this account may upload
	 * by its content, there on this site (nothing is laid on the way back
	 * but the old sizes the step moved into its backup, which the entrance
	 * puts back before the parts: with the journal of the step, asked before
	 * the files go back, such a path may be empty; Z8b limit 9).
	 *
	 * @param string $part    Part.
	 * @param int    $live_id Attachment.
	 * @param array  $backup  current() of the backup.
	 * @param array  $now     current() as read right before the part's turn.
	 * @param array  $journal The journal of the step, before the files go back; none after.
	 * @return true|string
	 */
	public static function restore_right( $part, $live_id, array $backup, array $now, array $journal = array() ) {
		$part = (string) $part;
		$key  = 0 === strpos( $part, 'meta:' ) ? substr( $part, 5 ) : null;
		if ( null === $key || ! in_array( $key, self::OWN_META, true ) ) {
			return AB_MCP_Sync_Post_Writer::restore_right( $part, $live_id, $backup, $now );
		}
		$id = (int) $live_id;
		if ( ! current_user_can( 'edit_post', $id ) ) {
			/* translators: 1: attachment id on this site, 2: the name of a part, as the tools name it (meta:…). */
			return sprintf( __( 'This account may not edit the attachment %1$d (edit_post, for the part %2$s).', 'alphabridge-mcp' ), $id, $part );
		}
		if ( in_array( $key, self::FILE_META, true ) && ! current_user_can( 'upload_files' ) ) {
			/* translators: 1: attachment id on this site, 2: the name of a part, as the tools name it (meta:…). */
			return sprintf( __( 'This account may not change the files of the attachment %1$d (upload_files, for the part %2$s).', 'alphabridge-mcp' ), $id, $part );
		}
		if ( in_array( $key, self::FILE_META, true ) ) {
			$why = self::restore_files( $id, $backup, array_column( self::replaced( $journal, array( 'retiring', 'retired' ) ), 'path' ) );
			if ( null !== $why ) {
				return $why;
			}
		}
		return true;
	}

	/**
	 * Why the keys that name files may not go back (Codex rounds 1 and 2 of
	 * branch 10, A4): they go back only together (together()), so the list
	 * they name after the way back is the list the backed-up values name;
	 * every file of it, worked out as the core does (AB_MCP_Sync_Media::
	 * paths()), is asked as the forward way asks a file this site has that it
	 * does not write: a plain path under the uploads, a plain file there with
	 * no link on the way (target_state()), no other attachment of this site
	 * naming it (named_by()), its content what its name says (content_check(),
	 * every type WordPress knows, never the types this account may upload:
	 * nothing is laid on the way back), the main file of the type the
	 * attachment says.
	 *
	 * @param int      $live_id Attachment.
	 * @param array    $backup  current() of the backup.
	 * @param string[] $back    The old sizes the step moved into its backup, which the entrance puts back first: empty at their paths, asked for no content (Z8b limit 9).
	 * @return string|null Why not, as a whole sentence; null where they may.
	 */
	private static function restore_files( $live_id, array $backup, array $back = array() ) {
		$raw = array();
		foreach ( self::FILE_META as $one ) {
			$values      = AB_MCP_Sync_Post_Writer::meta_values( $backup, $one );
			$raw[ $one ] = array() === $values ? '' : (string) $values[0];
		}
		// None of the three keys before: the way back removes them, and the
		// list after names no file.
		if ( array( '' ) === array_values( array_unique( $raw ) ) ) {
			return null;
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( $uploads['dir'] ) : false;
		$meta    = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_metadata'] );
		$sizes   = AB_MCP_Sync_Canon::unserialized( $raw['_wp_attachment_backup_sizes'] );
		if ( false === $root || ! $meta['ok'] || ! $sizes['ok'] || AB_MCP_Sync_Canon::holds_record( $raw['_wp_attached_file'] ) ) {
			return __( 'The files of the attachment cannot be named again: the uploads of this site, or the values before, do not read whole.', 'alphabridge-mcp' );
		}
		$list = AB_MCP_Sync_Media::paths( $raw['_wp_attached_file'], $meta['value'], $sizes['value'], $uploads['dir'] );
		if ( array() !== $list['problems'] ) {
			return __( 'The files of the attachment cannot be named again: a name in the values before is no plain path under the uploads.', 'alphabridge-mcp' );
		}
		// The way back lays no file; it names again files that stood at the
		// attachment before the run. As for a file this site has that the
		// forward way does not write (files_plan()): whether its content is
		// what its name says, against every type WordPress knows, never the
		// types this account may upload (decision of the lead on Codex round 2
		// of branch 10: the list of the account rules what is uploaded or
		// laid, decision 26). The main file of the type the attachment says.
		$known = array_merge( wp_get_mime_types(), get_allowed_mime_types( wp_get_current_user() ) );
		$free  = current_user_can( 'unfiltered_upload' );
		$mime  = isset( $backup['row']['post_mime_type'] ) ? (string) $backup['row']['post_mime_type'] : '';
		$paths = array();
		foreach ( $list['files'] as $entry ) {
			$file = (string) $entry['path'];
			if ( in_array( $file, $back, true ) && 'absent' === AB_MCP_Sync_Media::target_state( $root, $file ) ) {
				$paths[] = $file;
				continue;
			}
			if ( 'file' !== AB_MCP_Sync_Media::target_state( $root, $file ) ) {
				/* translators: %s: the path of a file under the uploads. */
				return sprintf( __( 'The file %s cannot be named again: it is not a plain file under the uploads of this site any more.', 'alphabridge-mcp' ), $file );
			}
			$main    = in_array( 'file', $entry['roles'], true );
			$by_name = wp_check_filetype( self::base( $file ), $known );
			if ( $main && ! $free && (string) $by_name['type'] !== $mime ) {
				return '' === (string) $by_name['type']
					/* translators: 1: the path of a file under the uploads, 2: the type the attachment says (image/jpeg, …). */
					? sprintf( __( 'The file %1$s cannot be named again: by its name it is of no type WordPress knows; the attachment says %2$s.', 'alphabridge-mcp' ), $file, $mime )
					/* translators: 1: the path of a file under the uploads, 2: its type by its name (image/jpeg, …), 3: the type the attachment says. */
					: sprintf( __( 'The file %1$s cannot be named again: by its name it is %2$s; the attachment says %3$s.', 'alphabridge-mcp' ), $file, (string) $by_name['type'], $mime );
			}
			if ( ! empty( $by_name['type'] ) ) {
				$check = self::content_check( $root . '/' . $file, self::base( $file ) );
				if ( ! empty( $check['proper_filename'] ) || ( ( empty( $check['type'] ) || empty( $check['ext'] ) || ( $main && (string) $check['type'] !== $mime ) ) && ! $free ) ) {
					/* translators: %s: the path of a file under the uploads. */
					return sprintf( __( 'The file %s cannot be named again: its content is not what its name says, or not what the attachment says.', 'alphabridge-mcp' ), $file );
				}
			}
			$paths[] = $file;
		}
		$named = array() === $paths ? array() : AB_MCP_Sync_Media::named_by( $paths, (int) $live_id, self::SHARED_MAX );
		if ( null === $named ) {
			return __( 'The files of the attachment cannot be named again: the file lists of the other attachments of this site could not be read whole.', 'alphabridge-mcp' );
		}
		foreach ( $named as $path => $ids ) {
			/* translators: 1: the path of a file under the uploads, 2: attachment id on this site. */
			return sprintf( __( 'The file %1$s cannot be named again: the attachment %2$d of this site names it as well.', 'alphabridge-mcp' ), (string) $path, (int) $ids[0] );
		}
		return null;
	}

	/**
	 * Whether the attachment here is one this version writes as it is: its
	 * canonical form carries no lock, and no term of a taxonomy outside the
	 * rule.
	 *
	 * @param int   $live_id Attachment.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return true|WP_Error
	 */
	public static function live_rule( $live_id, array $source ) {
		$current = AB_MCP_Sync_Post_Writer::current( $live_id );
		if ( is_wp_error( $current ) || null === $current ) {
			return is_wp_error( $current ) ? $current : true;
		}
		// The object for the detail of read_lock(), a whole sentence.
		$held = AB_MCP_Sync_Post_Writer::read_lock( self::live_read( (int) $live_id, $source ), __( 'The object is the attachment of this site.', 'alphabridge-mcp' ) );
		if ( null !== $held ) {
			return $held;
		}
		foreach ( $current['terms'] as $term ) {
			if ( ! in_array( $term['taxonomy'], self::TAXONOMIES, true ) ) {
				/* translators: %s: a taxonomy, as WordPress names it. */
				return AB_MCP_Sync_Post_Writer::locked( 'post:taxonomy_rule', sprintf( __( 'The attachment on this site carries a term of the taxonomy %s.', 'alphabridge-mcp' ), $term['taxonomy'] ) );
			}
		}
		return true;
	}

	/**
	 * @param array      $prepared target_of().
	 * @param array|null $current  current() of the attachment here; null for a new one.
	 * @return array[] As AB_MCP_Sync_Post_Writer::journal_parts().
	 */
	public static function journal_parts( array $prepared, $current ) {
		return AB_MCP_Sync_Post_Writer::journal_parts( $prepared, $current );
	}

	/**
	 * Whether a part is written by the row call: the file of a new
	 * attachment (wp_insert_attachment() with the file, update_attached_file()).
	 *
	 * @param array  $prepared target_of().
	 * @param string $name     The name of the part.
	 * @return bool
	 */
	public static function through_row( array $prepared, $name ) {
		return 'meta:_wp_attached_file' === (string) $name && 'create' === $prepared['op'] && isset( $prepared['postarr']['file'] );
	}

	/**
	 * The parts the row call writes besides the row: the file of a new
	 * attachment, the hash of its path.
	 *
	 * @param array      $prepared target_of(); or type and an empty postarr for the row put back.
	 * @param int|null   $live_id  The attachment here, null for a new one.
	 * @param array|null $current  current() right before the row call.
	 * @return array<string,string>
	 */
	public static function with_row( array $prepared, $live_id, $current = null ) {
		unset( $current );
		if ( null === $live_id && isset( $prepared['postarr']['file'] ) && '' !== (string) $prepared['postarr']['file'] ) {
			return array( 'meta:_wp_attached_file' => AB_MCP_Sync_Post_Writer::meta_hash( array( (string) $prepared['postarr']['file'] ) ) );
		}
		return array();
	}

	/**
	 * Write the row: wp_insert_attachment() with its file for a new one (as
	 * an upload makes it), wp_update_post() for one here, slashed, with both
	 * date columns and edit_date.
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The attachment here, null for a new one.
	 * @return int|WP_Error
	 */
	public static function write_row( array $prepared, $live_id ) {
		$postarr = $prepared['postarr'];
		if ( null !== $live_id ) {
			unset( $postarr['file'], $postarr['guid'] );
			$postarr['ID'] = (int) $live_id;
			$id            = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$id = wp_insert_attachment( wp_slash( $postarr ), false, 0, true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! is_int( $id ) || $id < 1 ) {
			return new WP_Error( 'ab_mcp_sync_write_failed', __( 'WordPress wrote no attachment (it gave no id). Nothing more of the step is written; ask the site administrator which plugin holds it, then plan again.', 'alphabridge-mcp' ) );
		}
		return $id;
	}

	/**
	 * Write one part: an own key through the metadata API with the right to
	 * the attachment (edit_post; upload_files for the keys that name files),
	 * asked right before the call; any other part as for a post.
	 *
	 * @param int        $live_id  Attachment.
	 * @param string     $name     The name of the part.
	 * @param array      $prepared target_of().
	 * @param array|null $pre      current() right before the call.
	 * @return true|WP_Error
	 */
	public static function write_part( $live_id, $name, array $prepared, $pre ) {
		$name = (string) $name;
		$key  = 0 === strpos( $name, 'meta:' ) ? substr( $name, 5 ) : null;
		if ( null === $key || ! in_array( $key, self::OWN_META, true ) ) {
			return AB_MCP_Sync_Post_Writer::write_part( $live_id, $name, $prepared, $pre );
		}
		$values = isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array();
		$from   = is_array( $pre ) ? AB_MCP_Sync_Post_Writer::meta_values( $pre, $key ) : array();
		// The right, the last read against the state the engine read, the
		// call (AB_MCP_Sync_Write; Codex round 3 of branch 11, A6).
		return AB_MCP_Sync_Write::forward(
			self::class,
			$live_id,
			$pre,
			static function () use ( $live_id, $key ) {
				if ( ! current_user_can( 'edit_post', (int) $live_id ) || ( in_array( $key, self::FILE_META, true ) && ! current_user_can( 'upload_files' ) ) ) {
					return new WP_Error(
						'ab_mcp_sync_rights',
						in_array( $key, self::FILE_META, true )
							/* translators: %s: a meta key that names files. */
							? sprintf( __( 'The meta %s of the attachment was not written: this account may not edit the attachment and upload files here (edit_post, upload_files). Connect with an account that may, or leave the object out of the plan.', 'alphabridge-mcp' ), $key )
							/* translators: %s: a meta key. */
							: sprintf( __( 'The meta %s of the attachment was not written: this account may not edit the attachment here (edit_post). Connect with an account that may, or leave the object out of the plan.', 'alphabridge-mcp' ), $key )
					);
				}
				return true;
			},
			static fn() => AB_MCP_Sync_Post_Writer::write_meta( $live_id, $key, $values, $from )
		);
	}

	/* ------------------------------------------------------ out of here again */

	/**
	 * A new file of the library a run made, taken out of this site again with
	 * its files (the contract of AB_MCP_Sync_Engine::take_out()). WordPress
	 * deletes it, never into its trash, also where this site keeps one for
	 * media: its rows first, then its files, so a request that ends between
	 * the two leaves a file nobody names, never an entry without its file.
	 * No backup holds the files: they lie on the staging copy, and the next
	 * click brings them again. So it goes only where that copy says that it
	 * still has them, each the same (copy_has()), as its step wrote it
	 * (as_written()), without comments, and where nothing here uses it
	 * (use_of()), as nothing brings it back here.
	 *
	 * What it says where the copy does not have it leads to deleting it by
	 * hand, so it says that only of one nothing here uses or may use (needed()).
	 *
	 * A page in the trash is no use of it. The files that lay here before the
	 * run, and those another attachment names, stay where they are.
	 *
	 * @param int|string $live_id The attachment here.
	 * @param array      $journal The journal of the step that made it.
	 * @param array      $backup  Its backup.
	 * @param callable   $keep    Writes what it is given into the backup of the step of the way back.
	 * @return true|string|WP_Error True where it is gone; why it stays; a WP_Error where it did not end.
	 */
	public static function take_out( $live_id, array $journal, array $backup, callable $keep ) {
		unset( $backup );
		$id = (int) $live_id;
		if ( ! self::copy_has( $journal ) ) {
			$why = self::needed( $id, false );
			if ( '' === $why ) {
				$why         = AB_MCP_Sync_Out::stays_alone();
				self::$stays = array( $why, 'copy' );
			}
			return $why;
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			/* translators: %s: a capability, as WordPress names it (delete_post, delete_term). */
			return sprintf( __( 'This account may not delete it (%s), so it is not taken out. Plan it again with an account that may delete it.', 'alphabridge-mcp' ), 'delete_post' );
		}
		/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site. */
		$changed = sprintf( __( 'The %1$s %2$s of this site changed since the plan (or cannot be read whole), so it is not taken out.', 'alphabridge-mcp' ), self::TYPE, $id );
		$now     = self::current( $id );
		$stay    = self::files_that_stay( $id, $journal );
		if ( ! is_array( $now ) || self::TYPE !== $now['row']['post_type'] || ! self::as_written( $now, $journal ) ) {
			return $changed;
		}
		if ( null === $stay ) {
			return self::unread_here();
		}
		$kept = $keep( $now );
		if ( is_wp_error( $kept ) ) {
			return $kept->get_error_message();
		}
		$why = self::needed( $id, true );
		if ( '' !== $why ) {
			return $why;
		}
		if ( self::current( $id ) !== $now ) {
			return $changed; // While it was looked for.
		}
		$spare = static fn( $file ) => is_string( $file ) && isset( $stay[ self::place( $file ) ] ) ? '' : $file;
		add_filter( 'wp_delete_file', $spare, PHP_INT_MAX );
		try {
			wp_delete_attachment( $id, true );
		} finally {
			remove_filter( 'wp_delete_file', $spare, PHP_INT_MAX );
		}
		$left = self::current( $id );
		if ( null === $left ) {
			return true;
		}
		if ( $left !== $now ) {
			return new WP_Error( 'ab_mcp_sync_out_unclear', $changed );
		}
		self::$stays = array( __( 'Another plugin of this site kept WordPress from deleting it, so it stays in your media library. If you do not want it there, delete it yourself under Media.', 'alphabridge-mcp' ), 'plugin' );
		return self::$stays[0];
	}

	/**
	 * The files a step laid for a new image whose entry it never made, as the
	 * server ended its request, taken out again (AB_MCP_Sync_Out::scraps()).
	 * Only a file the step laid or was making (by_step()) and no entry of the
	 * library names: it is of no use to anyone, and the next click lays it
	 * anew. Every other one stays: changed since, or named since.
	 *
	 * @param array $journal The journal of the step.
	 * @return bool|null True where none is left, false where one stays or it does not read, null where the step had laid none.
	 */
	public static function scraps( array $journal ) {
		$files = self::begun_files( $journal );
		if ( array() === self::lying( $files ) ) {
			return null;
		}
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( $uploads['dir'] ) : false;
		foreach ( false === $root ? array() : self::unnamed( $journal ) as $path => $state ) {
			if ( self::by_step( $files[ $path ], $state, $root . '/' . $path ) ) {
				wp_delete_file( $root . '/' . $path );
			}
		}
		return array() === self::lying( $files );
	}

	/**
	 * The files a step laid or was making that lie on this site and no entry of
	 * the library names (scraps()); none where that does not read. Reads only.
	 *
	 * @param array $journal The journal of the step.
	 * @return array<string,string> By path what lies there (files_state()).
	 */
	public static function unnamed( array $journal ) {
		$there = self::lying( self::begun_files( $journal ) );
		$named = array() === $there ? array() : AB_MCP_Sync_Media::named_by( array_keys( $there ), 0, self::SHARED_MAX );
		return null === $named ? array() : array_diff_key( $there, $named );
	}

	/**
	 * The files of a journal the step made or may have made, by path.
	 *
	 * @param array $journal The journal.
	 * @return array<string,array>
	 */
	private static function begun_files( array $journal ) {
		return array_column( array_filter( (array) ( $journal['files'] ?? array() ), static fn( array $file ): bool => ! in_array( $file['state'], array( 'present', 'planned', 'failed' ), true ) ), null, 'path' );
	}

	/**
	 * What lies at the paths of these files (files_state()), but for those
	 * where nothing does.
	 *
	 * @param array<string,array> $files Files by path.
	 * @return array<string,string>
	 */
	private static function lying( array $files ) {
		return array_diff( (array) self::files_state( array( 'watch' => array_keys( $files ) ) ), array( 'absent' ) );
	}

	/**
	 * Whether a file scraps() found is proven to be of the step: one its journal
	 * names as laid and its own, still with the bytes it laid; or the one the
	 * request ended in as it was made (creating; the step makes a file only
	 * where nothing lies), a plain file no larger than it was to be, and last
	 * written no earlier than the step began it and at most GRACE after that,
	 * the last sign of life of the run: a later one may be that of a person.
	 *
	 * @param array  $file  The file in the journal.
	 * @param string $state What lies there now (files_state()).
	 * @param string $full  Its path.
	 * @return bool
	 */
	private static function by_step( array $file, $state, $full ) {
		if ( 'creating' !== $file['state'] ) {
			return ! empty( $file['own'] ) && 'laid' === $file['state'] && $file['sha256'] . ':' . (int) $file['size'] === $state;
		}
		$since = (int) ( $file['since'] ?? 0 );
		$at    = (int) @filemtime( $full ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a time that does not read is 0, and the file stays.
		return 1 === preg_match( '/\A[0-9a-f]{64}:([0-9]+)\z/', $state, $is ) && (int) $is[1] <= (int) $file['size'] && $since > 0 && $at >= $since && $at <= $since + AB_MCP_Sync_Out::GRACE;
	}

	/**
	 * Why a file has to stay for what is on this site: what uses it or may use
	 * it (use_of()), its comments, or that this could not be read; '' where
	 * nothing does.
	 *
	 * @param int  $id   The attachment here.
	 * @param bool $copy Whether its staging copy says that it has it: where it
	 *                   does not, a use that is only possible is not said as one
	 *                   to look for, as the way with that is to delete the file.
	 * @return string
	 */
	private static function needed( $id, $copy ) {
		require_once __DIR__ . '/class-sync-media-use.php';
		$use      = self::use_of( $id );
		$comments = AB_MCP_Sync_Rows::comments( $id );
		if ( null === $comments || ( 'none' !== $use['state'] && array() === $use['places'] ) ) {
			return self::unread_here();
		}
		$needs = array_merge( array_unique( array_map( static fn( array $at ): string => trim( $at['in'] . ' ' . $at['id'] ), $use['places'] ) ), (array) preg_filter( '/^/', 'comment ', array_map( 'strval', $comments ) ) );
		if ( array() === $needs ) {
			return '';
		}
		/* translators: %s: what stays and needs it, as the tools name it, separated by commas (post 12, menu_item 5, term 3); at most ten. */
		$why         = sprintf( __( 'Something that stays on this site still needs it (%s), so it is not taken out.', 'alphabridge-mcp' ), implode( ', ', array_slice( $needs, 0, 10 ) ) );
		self::$stays = array( $why, array() === $comments && ( $copy || 'used' === $use['state'] ) ? 'used' : '', $use );
		return $why;
	}

	/**
	 * That a file, or what is on this site for it, was not read whole.
	 *
	 * @return string
	 */
	private static function unread_here() {
		return __( 'It, or what hangs on it here (posts, menu items, terms under it), could not be read whole, so it is not taken out.', 'alphabridge-mcp' );
	}

	/**
	 * What a file take_out() left waits for, by what it said: copy, its staging
	 * copy did not say that it has it; used, only what this site does with it
	 * holds it; plugin, another plugin does not let it go; '' for anything
	 * else, also where something other than take_out() said it.
	 *
	 * @param string $said Why it stays.
	 * @return string
	 */
	public static function stays_for( $said ) {
		return $said === self::$stays[0] ? self::$stays[1] : '';
	}

	/**
	 * What uses a file take_out() left, by what it said: state, used where it
	 * is sure and unsure where it only may, and its places, both as
	 * AB_MCP_Sync_Media_Use::uses() gives them; none where nothing does.
	 *
	 * @param string $said Why it stays.
	 * @return array
	 */
	public static function stays_at( $said ) {
		return $said === self::$stays[0] && 'used' === self::$stays[1] ? self::$stays[2] : array();
	}

	/**
	 * While $fn runs, one question is for every image an «Undo» may take out:
	 * that to the copy for its files (copy_has()), as a copy that does not
	 * answer costs seconds each time, and that whether anything here uses
	 * them (use_of()), as each reads the whole site. What the copy said stands
	 * for SAID_FOR seconds, also over the requests of that «Undo»; what this
	 * site uses never longer than $fn. Within another call that one stands.
	 *
	 * @param array|null $said What the copy said in an earlier request of the same «Undo», null for nothing.
	 * @param int[]      $runs The runs it takes back.
	 * @param callable   $fn   What takes them out.
	 * @return array{0:mixed,1:array|null} What $fn gave, and what the copy said: at, and by the ref of an attachment there the print of its files ('' for one it did not say it has); null where nothing asked.
	 */
	public static function asked_once( $said, array $runs, callable $fn ) {
		$within     = self::$once;
		self::$once = $within ?? array(
			'said'   => $said,
			'unused' => array(),
			'made'   => static fn(): array => self::made_in( $runs ),
		);
		try {
			$gave = $fn();
			return array( $gave, self::$once['said'] );
		} finally {
			self::$once = null === $within ? null : self::$once;
		}
	}

	/**
	 * The attachments these runs made new here: ref on the copy => id here.
	 *
	 * @param int[] $runs Runs.
	 * @return array<int|string,int>
	 */
	private static function made_in( array $runs ) {
		$made = array();
		foreach ( $runs as $run ) {
			$steps = AB_MCP_Sync_Run::steps( (int) $run );
			foreach ( is_array( $steps ) ? $steps : array() as $step ) {
				$object = $step['parts']['object'] ?? array();
				if ( 'attachment' === ( $object['kind'] ?? null ) && 'create' === ( $object['op'] ?? null ) && (int) ( $object['live_ref'] ?? 0 ) > 0 ) {
					$made[ (string) $object['staging_ref'] ] = (int) $object['live_ref'];
				}
			}
		}
		return $made;
	}

	/**
	 * Whether anything here uses an image (AB_MCP_Sync_Media_Use::uses()).
	 * One search is for every image of the «Undo» (asked_once()), and only
	 * that nothing uses one stands, for this call: what used it then may have
	 * left with this «Undo» since, as a page or an audio file with this
	 * cover, so that is asked again right before.
	 *
	 * @param int $id The attachment here.
	 * @return array{state:string,places:array[]}
	 */
	private static function use_of( $id ) {
		if ( in_array( $id, self::$once['unused'] ?? array(), true ) ) {
			return array(
				'state'  => 'none',
				'places' => array(),
			);
		}
		$uses = AB_MCP_Sync_Media_Use::uses( array_merge( array( $id ), null === self::$once ? array() : array_values( ( self::$once['made'] )() ) ) );
		if ( null !== self::$once ) {
			self::$once['unused'] = array_keys( array_filter( $uses, static fn( array $one ): bool => 'none' === $one['state'] ) );
		}
		return $uses[ $id ];
	}

	/**
	 * Whether the staging copy of this site says that it still has the very
	 * files a step laid here, each by its path, size and SHA-256
	 * (AB_MCP_Sync_Pickup::files_there()): with them the next click brings
	 * the image again. No answer, one of another key, an address without
	 * https, an attachment deleted there or one with another file: it does
	 * not say so. Without a connection nobody is asked, and what the copy said
	 * before counts no more.
	 *
	 * @param array $journal The journal of the step that made the image here.
	 * @return bool
	 */
	private static function copy_has( array $journal ) {
		if ( null === AB_MCP_Sync_Anchor::pair_print() ) {
			return false;
		}
		$ref  = (string) ( $journal['object']['staging_ref'] ?? '' );
		$said = self::$once['said'] ?? null;
		$said = (int) ( $said['at'] ?? 0 ) > time() - self::SAID_FOR ? $said : array(
			'at'    => time(),
			'files' => array(),
		);
		if ( ! isset( $said['files'][ $ref ] ) ) {
			require_once __DIR__ . '/class-sync-pickup.php';
			$more  = null === self::$once ? array() : array_diff( array_map( 'strval', array_keys( ( self::$once['made'] )() ) ), array( $ref ), array_map( 'strval', array_keys( $said['files'] ) ) );
			$refs  = array_slice( array_merge( array( $ref ), $more ), 0, AB_MCP_Sync_Order::MAX_REFS );
			$there = AB_MCP_Sync_Pickup::files_there( $refs, self::$fetcher );
			foreach ( $refs as $one ) {
				$said['files'][ $one ] = isset( $there[ $one ] ) ? self::files_print( $there[ $one ] ) : '';
			}
			if ( null !== self::$once ) {
				self::$once['said'] = $said;
			}
		}
		$laid = self::files_print( (array) ( $journal['files'] ?? array() ) );
		return '' !== $laid && hash_equals( $laid, $said['files'][ $ref ] );
	}

	/**
	 * A list of files as one value: the path, size and SHA-256 of each, in
	 * any order. '' for none, and for a list that is not one.
	 *
	 * @param array $files Files: path, sha256, size.
	 * @return string
	 */
	private static function files_print( array $files ) {
		$out = array();
		foreach ( $files as $file ) {
			if ( ! is_string( $file['path'] ?? null ) || ! is_string( $file['sha256'] ?? null ) || ! is_int( $file['size'] ?? null ) ) {
				return '';
			}
			$out[] = $file['sha256'] . ':' . $file['size'] . ':' . $file['path'];
		}
		sort( $out, SORT_STRING );
		return array() === $out ? '' : substr( hash( 'sha256', implode( "\n", $out ) ), 0, 32 );
	}

	/**
	 * Whether an attachment is still as its step wrote it: each part of the
	 * journal, and each file by its size and SHA-256.
	 *
	 * @param array $now     current().
	 * @param array $journal The journal of the step that made it.
	 * @return bool
	 */
	private static function as_written( array $now, array $journal ) {
		$parts = (array) ( $journal['parts'] ?? array() );
		$files = (array) ( $journal['files'] ?? array() );
		$state = self::files_state( $journal );
		foreach ( $parts as $part ) {
			if ( ! is_string( $part['post'] ?? null ) || ! hash_equals( $part['post'], (string) self::part_hash( $now, (string) $part['part'] ) ) ) {
				return false;
			}
		}
		foreach ( $files as $file ) {
			if ( ( $state[ (string) $file['path'] ] ?? '' ) !== $file['sha256'] . ':' . (int) $file['size'] ) {
				return false;
			}
		}
		return array() !== $parts && array() !== $files;
	}

	/**
	 * The files of an attachment that stay here as it goes: those the run did
	 * not lay itself (own_files()), and those another attachment names.
	 *
	 * @param int   $id      The attachment.
	 * @param array $journal The journal of the step that made it.
	 * @return array<string,true>|null By their place (place()); null where that does not read.
	 */
	private static function files_that_stay( $id, array $journal ) {
		$uploads = AB_MCP_Sync_Media::uploads();
		$root    = '' === $uploads['problem'] ? realpath( $uploads['dir'] ) : false;
		$paths   = array_map( 'strval', array_column( (array) ( $journal['files'] ?? array() ), 'path' ) );
		$shared  = AB_MCP_Sync_Media::named_by( $paths, $id, self::SHARED_MAX );
		if ( false === $root || null === $shared ) {
			return null;
		}
		$out = array();
		foreach ( array_merge( array_diff( $paths, array_column( self::own_files( $journal ), 'path' ) ), array_map( 'strval', array_keys( $shared ) ) ) as $path ) {
			$out[ self::place( $root . '/' . $path ) ] = true;
		}
		return $out;
	}

	/**
	 * Where a file lies, links and dots in the way resolved, the letters A to
	 * Z in either case the same (AB_MCP_Sync_Media::fold()).
	 *
	 * @param string $file Its path.
	 * @return string
	 */
	private static function place( $file ) {
		$real = realpath( $file );
		return AB_MCP_Sync_Media::fold( false === $real ? $file : $real );
	}

	/* ------------------------------------------------------- as the post */

	/**
	 * @param string $name    Part.
	 * @param int    $live_id Attachment.
	 * @param array  $backup  current() of the backup.
	 * @param string $hash    The hash the part has to hold.
	 * @param int    $now     Time.
	 * @return array|WP_Error
	 */
	public static function restore_part( $name, $live_id, array $backup, $hash, $now ) {
		return AB_MCP_Sync_Post_Writer::restore_part( $name, $live_id, $backup, $hash, $now );
	}

	/**
	 * @param int|null $live_id Attachment, null for a new one.
	 * @param string   $subtype Post type.
	 * @return array
	 */
	public static function guard_of( $live_id, $subtype ) {
		unset( $subtype );
		return AB_MCP_Sync_Post_Writer::guard_of( $live_id, self::TYPE );
	}

	/**
	 * @param array $object The object of a journal.
	 * @return string
	 */
	public static function subtype_of( array $object ) {
		unset( $object );
		return self::TYPE;
	}

	/**
	 * @param array $prepared target_of().
	 * @return string
	 */
	public static function title_of( array $prepared ) {
		return AB_MCP_Sync_Post_Writer::title_of( $prepared );
	}

	/**
	 * @param int $live_id Attachment.
	 * @return array|null|WP_Error
	 */
	public static function current( $live_id ) {
		return AB_MCP_Sync_Post_Writer::current( $live_id );
	}

	/**
	 * @param array|null $current current().
	 * @param string     $part    Part.
	 * @return string|null
	 */
	public static function part_hash( $current, $part ) {
		return AB_MCP_Sync_Post_Writer::part_hash( $current, $part );
	}

	/**
	 * @param array $columns The written columns of a row.
	 * @return string
	 */
	public static function row_hash( array $columns ) {
		return AB_MCP_Sync_Post_Writer::row_hash( $columns );
	}

	/**
	 * The canonical hash of an attachment here, read as the inventory reads
	 * it: its row, meta, terms and every file of its list with its SHA-256.
	 *
	 * @param int   $live_id Attachment.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return string|null
	 */
	public static function live_hash( $live_id, array $source ) {
		$read = self::live_read( (int) $live_id, $source );
		return is_array( $read ) && isset( $read['hash'] ) && ! empty( $read['complete'] ) ? (string) $read['hash'] : null;
	}

	/**
	 * @param int $live_id Attachment.
	 * @return string[] What was emptied.
	 */
	public static function post_write( $live_id ) {
		return AB_MCP_Sync_Post_Writer::post_write( $live_id );
	}

	/**
	 * @param string     $part    Part.
	 * @param array|null $backup  current() of the backup.
	 * @param array|null $now     current() now.
	 * @param int|null   $live_id Attachment.
	 * @return string
	 */
	public static function before_value( $part, $backup, $now, $live_id ) {
		return AB_MCP_Sync_Post_Writer::before_value( $part, $backup, $now, $live_id );
	}

	/**
	 * The canonical form of an attachment here, read as the inventory reads it.
	 *
	 * @param int   $live_id Attachment.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return array|null
	 */
	private static function live_read( $live_id, array $source ) {
		$kind = AB_MCP_Sync_Db_Kinds::for_pair( self::TYPE );
		$read = null === $kind ? null : $kind->canonical(
			array(
				'kind'   => self::TYPE,
				'ref'    => (string) (int) $live_id,
				'source' => $source,
			)
		);
		return is_array( $read ) ? $read : null;
	}
}
