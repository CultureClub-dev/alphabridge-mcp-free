<?php
/**
 * The write side of the kind post (contract A of the plan of 01.11.2026;
 * Z8 branches 8 and 9, decisions 17, 19, 21, 23, 28, 30 and 31): what a step
 * of a run writes for one post or page, how it is backed up, read back and
 * put back. The kind term has its own (in Pro) with the
 * same methods; the engine picks by the kind (AB_MCP_Sync_Engine::WRITERS).
 *
 * WHAT IS WRITTEN (TYPES, TAXONOMIES, CORE_META): a post or page (its row:
 * status and dates, title, content, excerpt, slug, parent, menu order,
 * author, comment and ping status, mime type), its terms of category,
 * post_tag and post_format; since branch 9b the other core types of the
 * kind post (decision 25): a template, a template part and the global
 * styles of the active theme (THEMED: their theme, the term of wp_theme,
 * is the active stylesheet of this site, else post:theme_mismatch; the
 * area of a template part, the term of wp_template_part_area, is a field
 * written by its slug, not part of the identity), a navigation (the one
 * WordPress shows where a navigation block has no menu of its own stays
 * the one it was, else post:navigation_fallback) and a reusable block
 * (synced or not, its pattern categories by their pairs); a template part
 * a content names by theme and slug (core/template-part) has to be one
 * this site shows (a row, a file of its theme, or one the run creates
 * first), else post:reference_unmapped; the custom CSS of the global
 * styles keeps the rule of the site editor (post:css_markup); and its meta by the field rule of decision 28
 * (branch 9): of a post here, each key whose values differ between the
 * target and this site, with the right of its operation through
 * map_meta_cap at the post (edit_, add_ or delete_post_meta; a protected
 * key nobody made a rule for goes with the right at the post, ops_right();
 * a key the map refuses otherwise locks the post, meta_lock()),
 * a key equal on both sides untouched; the core keys with an API of their
 * own with edit_post (the template through page_template of the row, the
 * featured image through set_post_thumbnail() by the pair of its
 * attachment); a key of a page builder only for an account with
 * unfiltered_html; a key whose name is the name of a credential never (B9).
 * A new post or page is asked key by key at its draft; a new object of
 * another kind takes the keys whose right follows the right at the post
 * itself (new_meta_allowed(); asked at the post right before each call); any
 * other locks it before it is made (post:create_with_object_meta, Z8d). Refused with their lock before
 * anything is written (AB_MCP_Sync_Kinds::LOCKS): another core type, a
 * status that is no target, a type the table locks (a changeset, decision
 * 30), what the canonical form of either side locks (a page builder that is
 * not released, decision 31), a term of another taxonomy, a slug WordPress
 * would store otherwise (wp_unique_post_slug(), a post in the trash holding
 * it), a field or value WordPress's own sanitizing would change (kses
 * without unfiltered_html, sanitize_title(), sanitize_meta()), an author
 * without an account here, a reference without a counterpart, a status
 * WordPress would store otherwise (a scheduled date that passed); a page of
 * the top level that would be published or scheduled while a menu of this
 * site adds pages by itself is refused unless the person confirmed the
 * choice «as draft» (decision 21). Nothing is deleted.
 *
 * THE WAY FORWARD (decision 17): the row through wp_insert_post() and
 * wp_update_post() with both date columns and edit_date (the way of the
 * free writer, AB_MCP_Tools_Content), the status the plan confirmed; meta
 * through update_metadata(), add_metadata() and delete_metadata() with
 * wp_slash(); terms through wp_set_object_terms(). The content, title,
 * excerpt and meta values carry the references and addresses of the
 * staging site rewritten into this site's (AB_MCP_Sync_Refs::plan(),
 * rewrite_content(), rewrite_text(), rewrite_value()), by the map of the
 * pairs; a reference the map does not hold refuses the step.
 *
 * THE TARGET (decision 17, Sollwert): the staging form mapped into the ID
 * space of this site (AB_MCP_Sync_Canon::mapped()) with the confirmed
 * choice applied (post_status draft); the step is done only where the
 * canonical form of the written post, read from the rows, hashes to it.
 *
 * THE WAY BACK (decision 23): a part goes back only where its hash now is
 * the hash the step read back (its own state); the row through
 * wp_update_post() with the backed-up columns and edit_date, after the
 * check of the status WordPress would store now (a backed-up future whose
 * date passed is left as «check needed»); meta rows raw, byte for byte
 * conditional (CAST AS BINARY and OCTET_LENGTH in the WHERE); terms through
 * wp_set_object_terms() to the backed-up set. A post the step made is never
 * removed.
 *
 * Reads for comparison come from the rows (AB_MCP_Sync_Rows); the writes and
 * the rights go through WordPress, named one by one in SyncSafeCallsTest.
 *
 * Messages are in gettext, in the language of the site as they arise (a
 * refusal, a note of the journal); each names the way. Codes, states,
 * kinds and the other values the tools name stay as they are, and no
 * translated text is compared, hashed or part of a print.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-rows.php';
require_once __DIR__ . '/class-sync-canon.php';
require_once __DIR__ . '/class-sync-refs.php';
require_once __DIR__ . '/class-sync-field-refs.php';
require_once __DIR__ . '/class-sync-acf-right.php';
require_once __DIR__ . '/class-sync-kinds.php';
require_once __DIR__ . '/class-sync-exclusions.php';
require_once __DIR__ . '/class-sync-db-kinds.php';
require_once __DIR__ . '/class-sync-identity.php';
require_once __DIR__ . '/class-sync-credentials.php';
require_once __DIR__ . '/class-sync-write.php';
require_once __DIR__ . '/class-sync-single.php';
require_once dirname( __DIR__ ) . '/tools/class-tools-content.php';
require_once dirname( __DIR__ ) . '/builders/class-builders.php';
require_once dirname( __DIR__ ) . '/class-redactor.php';
require_once dirname( __DIR__ ) . '/class-meta-right.php';

/**
 * The calls to WordPress of the way into the trash (T2-P4, decision 3C of
 * Thomas, 13.12.2026; AB_MCP_Sync_Post_Writer::trashes() and trash_out()):
 * whether this site keeps a trash, and wp_trash_post(). Only the tests put
 * another object in their place (the seam): a site without a trash is a
 * constant fixed for the whole process.
 */
final class AB_MCP_Sync_Post_Trash_Calls {

	/**
	 * Whether this site keeps a trash: EMPTY_TRASH_DAYS defined and true, as
	 * wp_trash_post() asks it; without it wp_trash_post() deletes a post for
	 * good (wp_delete_post( $post_id, true )).
	 *
	 * @return bool
	 */
	public function has_trash() {
		return defined( 'EMPTY_TRASH_DAYS' ) && (bool) EMPTY_TRASH_DAYS;
	}

	/**
	 * wp_trash_post(): the post into the trash of this site, with the hooks
	 * of WordPress (pre_trash_post may refuse it). Its answer does not
	 * count; the caller reads the status back.
	 *
	 * @param int $post_id Post.
	 * @return mixed
	 */
	public function trash( $post_id ) {
		return wp_trash_post( (int) $post_id );
	}
}

/**
 * Class AB_MCP_Sync_Post_Writer: open for a subclass that writes the
 * other core types of the kind post (Zweig 7 of the move; the hooks below).
 */
class AB_MCP_Sync_Post_Writer {

	/**
	 * The post types this class writes: posts and pages (branches 8 and 9).
	 * The other core types of the kind post (branch 9b) are written by a
	 * subclass with types of its own (Zweig 7 of the move): the checks read
	 * the types of the class the core asks (static::TYPES).
	 */
	const TYPES = array( 'post', 'page' );

	/**
	 * The post types this class writes, as the checks ask it: TYPES. A subclass
	 * whose types only the site says (AB_MCP_Sync_Types) gives those.
	 *
	 * @return string[]
	 */
	protected static function types() {
		return static::TYPES;
	}

	/**
	 * The taxonomies this class writes the terms of, as the checks ask it:
	 * TAXONOMIES, and with types() those of these types.
	 *
	 * @return string[]
	 */
	public static function taxonomies() {
		return static::TAXONOMIES;
	}

	/**
	 * Whether a post of this type is taken like a page: a post, a page, or an
	 * entry of a type of its own that goes (AB_MCP_Sync_Types::goes()).
	 *
	 * @param mixed $type Post type.
	 * @return bool
	 */
	public static function like_a_page( $type ) {
		return in_array( $type, self::TYPES, true ) || AB_MCP_Sync_Types::goes( $type );
	}

	/** @var string The type of an entry the way back takes out of the trash in this request though nothing writes it any more (lets_back()); '' for none. */
	private static $back = '';

	/**
	 * Let the way back take an entry of a type of its own out of the trash where
	 * nothing writes its type any more, as its plugin or AlphaBridge Pro is off
	 * (AB_MCP_Sync_Engine::writer_of()): a step laid it there by its row alone, and
	 * by its row it comes back. Where its plugin is off, the type is known for the
	 * rest of this request alone, to no visitor, with the rights of a post.
	 *
	 * @param string $type Its type.
	 */
	public static function lets_back( $type ) {
		if ( '' === $type || null !== AB_MCP_Sync_Engine::writer( 'post', $type ) ) {
			return;
		}
		if ( ! post_type_exists( $type ) ) {
			register_post_type( $type, array( 'public' => false ) );
		}
		self::$back = $type;
	}

	/** The calls of the way into the trash (the seam of T2-P4); only the tests put another object here. */
	private static $naht_sync_post_trash = null;

	/**
	 * The taxonomies this class writes the terms of: those of posts
	 * (category, post_tag, post_format). A subclass adds those of its types
	 * (static::TAXONOMIES; Zweig 7).
	 */
	const TAXONOMIES = array( 'category', 'post_tag', 'post_format' );

	/**
	 * The taxonomies of IDENTITY_TAXONOMIES that WordPress reads by the
	 * name of their term, not its slug: none of posts and pages. A
	 * subclass names those of its types (static::NAMED_TAXONOMIES; Zweig 7),
	 * written by the slug; a term whose name is not its slug, on either
	 * side, waits for its field rule (post:taxonomy_rule).
	 */
	const NAMED_TAXONOMIES = array();

	/**
	 * The core meta keys with an API of their own (decision 28): the
	 * template through page_template of the row, the featured image through
	 * set_post_thumbnail() and delete_post_thumbnail(); both with the right
	 * edit_post, as the core asks it for them.
	 */
	const CORE_META = array( '_wp_page_template', '_thumbnail_id' );

	/**
	 * Meta keys whose right is the right at the post itself, as a subclass
	 * names them in its code for its types (static::POST_RIGHT_META; Z8b
	 * branch 8: the file a face of the font library names, a protected key
	 * the core registers no right for): asked with edit_post, written by the
	 * meta writer like any other key. Never taken from an input, and none in
	 * this class, so a protected key stays locked here
	 * (post:create_with_object_meta, *:meta_refused, *:meta_without_rule).
	 */
	const POST_RIGHT_META = array();

	/**
	 * The taxonomies whose terms are part of the post that carries them, not
	 * term objects (AB_MCP_Sync_Kinds::OWNERSHIP, kind post; the canonical
	 * form names them by slug, AB_MCP_Sync_Db_Kind::terms_form()): compared
	 * and written by their slug, not by a term id (the term may not exist
	 * here yet; wp_set_object_terms() makes it; Codex round 1 of branch 8,
	 * B6). The format of a post; a subclass adds those of its types
	 * (static::IDENTITY_TAXONOMIES; Zweig 7).
	 */
	const IDENTITY_TAXONOMIES = array( 'post_format' );

	/** The statuses a target may have (the trash is a deletion, decision 22; auto-draft no content). */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** The columns of a post row the writer hands to wp_insert_post(). */
	const WRITTEN_COLUMNS = array( 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_password', 'post_name', 'post_content_filtered', 'post_parent', 'menu_order', 'post_type', 'post_mime_type' );

	/** The parts of a step, by their way: refusable (the lock of decision 19 holds) or not. */
	const WAY_ROW   = 'refusable';
	const WAY_META  = 'refusable';
	const WAY_TERMS = 'not_refusable';

	/**
	 * The two parts of the row of a new post or page that is published as
	 * the last step (draft_first()): the row without its status, the first,
	 * and its status, the last. So each keeps the hash it was written with,
	 * and «Undo» finds both as the step left them.
	 */
	const ROW_DRAFT = 'row:draft';
	const STATUS    = 'status';

	/** In an item of a plan and in the object of a journal: the slug a step gives a page of this site, which else stays as it is (address_of()). */
	const ADDRESS = 'address';

	/** The rules a value before is composed by (value_rules); a value of other rules is not shown. */
	const VALUE_RULES = 2;

	/**
	 * The refusals of this request (refusal()): the sentence the answer
	 * shows => the sentence a step stores, with the stage of its lock, as
	 * results stored it before (stored(); Codex on Z8b F3).
	 *
	 * @var array<string,string>
	 */
	private static $stored = array();

	/** Characters one value is shown with at most in value_before (before_value()). */
	const VALUE_CHARS = 80;

	/** Characters the value before of one part is shown with at most. */
	const PART_CHARS = 320;

	/** Columns of the row shown by their length (and the revision that holds them), never whole. */
	const LONG_COLUMNS = array( 'post_content', 'post_content_filtered', 'post_excerpt' );

	/** The columns of the row named where the row is no longer there to compare. */
	const NAMED_COLUMNS = array( 'post_title', 'post_status', 'post_name', 'post_content' );

	/* -------------------------------------------------------------- hooks */

	// Four hooks of a subclass (Zweig 7 of the move): the core asks the
	// class it registered for a type, and the checks and the caches of the
	// types of a subclass go there. Empty in this class: no refusal, no
	// effect. Each is asked at one place through static:: and its first
	// refusal is the answer there; an answer outside the contract of its
	// hook refuses there as well (hook_breach(), fail closed).

	/**
	 * The lock of the plan for an entry of a type of a subclass, as $lock
	 * makes it, or null (asked by plan_lock() after the check of the types).
	 *
	 * @param array    $entry The entry of the report.
	 * @param callable $lock  The lock of verdict(): reason, stage.
	 * @return array|null
	 */
	protected static function type_plan_lock( array $entry, callable $lock ) {
		unset( $entry, $lock );
		return null;
	}

	/**
	 * The refusal of a type of a subclass before the first part, or null
	 * (asked by precheck() after the rights and the reading of the post).
	 *
	 * @param array      $prepared target_of().
	 * @param int|null   $live_id  The post here, null for a new one.
	 * @param array|null $live     Its row, null for a new one.
	 * @param array|null $current  current(), null for a new one.
	 * @return WP_Error|null
	 */
	protected static function type_precheck( array $prepared, $live_id, $live, $current ) {
		unset( $prepared, $live_id, $live, $current );
		return null;
	}

	/**
	 * What the way back of the row leaves it in for a type of a subclass
	 * (left or check_needed, with its note), or null (asked by restore_row()
	 * before the row is put back).
	 *
	 * @param int   $live_id Post.
	 * @param array $backup  The backed-up columns.
	 * @param array $current current() of the post.
	 * @return array{state:string,note:string}|null
	 */
	protected static function type_restore( $live_id, array $backup, array $current ) {
		unset( $live_id, $backup, $current );
		return null;
	}

	/**
	 * What post_write() empties for a type of a subclass beyond the caches
	 * of the post, and whether the page cache of the whole site goes.
	 *
	 * @param string|false $type The post type of the written post.
	 * @return array{done:string[],whole:bool}
	 */
	protected static function type_post_write( $type ) {
		unset( $type );
		return array(
			'done'  => array(),
			'whole' => false,
		);
	}

	/**
	 * The one check of the answers of the four hooks of a subclass (fail
	 * closed; Zweig 7 of the move, Codex round 7.1): null where the answer
	 * keeps the contract of its hook, else the breach, as the data of the
	 * refusal name it: the hook, the type of its answer and, for a state the
	 * way back of the row does not leave it in, that state. Taken is the
	 * contract alone: type_plan_lock() null or a lock as verdict() makes it
	 * ($lock: its fields, their types, its entry); type_precheck() null or a
	 * WP_Error; type_restore() null or a state that leaves the row (left,
	 * check_needed) with its note, a text; type_post_write() what it emptied,
	 * a list of strings, and whether the page cache of the whole site goes, a
	 * bool. Any other answer refuses: plan_lock() locks, precheck() and
	 * restore_row() refuse with post:lock_unread (hook_refusal()), and
	 * post_write() empties the page cache of the whole site.
	 *
	 * @param string        $hook   The name of the hook.
	 * @param mixed         $answer Its answer.
	 * @param callable|null $lock   The lock of verdict(), for type_plan_lock().
	 * @return array{name:string,answer:string,state?:string}|null
	 */
	private static function hook_breach( $hook, $answer, $lock = null ) {
		$leaves = array( 'left', 'check_needed' );
		if ( 'type_plan_lock' === $hook ) {
			$locked = is_array( $answer ) && isset( $answer['locked'] ) && is_array( $answer['locked'] ) ? $answer['locked'] : array();
			$kept   = null === $answer || ( null !== $lock && isset( $locked['reason'] ) && is_string( $locked['reason'] ) && array_key_exists( 'stage', $locked ) && ( null === $locked['stage'] || is_string( $locked['stage'] ) ) && $lock( $locked['reason'], $locked['stage'] ) === $answer );
		} elseif ( 'type_precheck' === $hook ) {
			$kept = null === $answer || is_wp_error( $answer );
		} elseif ( 'type_restore' === $hook ) {
			$kept = null === $answer || ( is_array( $answer ) && 2 === count( $answer ) && isset( $answer['state'], $answer['note'] ) && in_array( $answer['state'], $leaves, true ) && is_string( $answer['note'] ) && '' !== $answer['note'] );
		} else {
			$kept = 'type_post_write' === $hook && is_array( $answer ) && 2 === count( $answer ) && isset( $answer['done'], $answer['whole'] ) && is_array( $answer['done'] ) && array_values( $answer['done'] ) === $answer['done'] && array_filter( $answer['done'], 'is_string' ) === $answer['done'] && is_bool( $answer['whole'] );
		}
		if ( $kept ) {
			return null;
		}
		$breach = array(
			'name'   => (string) $hook,
			'answer' => gettype( $answer ),
		);
		if ( 'type_restore' === $hook && is_array( $answer ) && isset( $answer['state'] ) && is_string( $answer['state'] ) && ! in_array( $answer['state'], $leaves, true ) ) {
			$breach['state'] = $answer['state'];
		}
		return $breach;
	}

	/**
	 * The answer of a hook of a subclass outside its contract, as a refusal
	 * (fail closed; Zweig 7 of the move): the lock and the sentence of a lock
	 * this version does not read (line_lock(), post:lock_unread). Its data,
	 * not translated, name the breach (hook_breach()).
	 *
	 * @param array $breach hook_breach().
	 * @return WP_Error
	 */
	private static function hook_refusal( array $breach ) {
		$refusal      = self::line_lock( array( 'locks' => array( null ) ) );
		$data         = (array) $refusal->get_error_data();
		$data['hook'] = $breach;
		return new WP_Error( $refusal->get_error_code(), $refusal->get_error_message(), $data );
	}

	/**
	 * The one check of the types where this class writes, puts back or
	 * empties outside the rules of the plan (Zweig 7 of the move, Z2; Codex
	 * R3, R3-1): restore_row(), restore_part(), restore_right() and
	 * post_write() ask it before the row, a part or the page cache
	 * (restore_row() after current(), post_write() after the caches of the
	 * post and its hook type_post_write()), as plan_lock() and target_of()
	 * ask static::TYPES forward. Null where the post type of the backup and
	 * that of the row here are each one of the class the core asks
	 * (static::TYPES), else the sentence of the types plan_lock() locks
	 * with (taken from plan_lock() itself, whose lock here gives the reason
	 * back: one sentence, one place). Fail closed (R3-1): a type of the
	 * backup that is no text of static::TYPES refuses, also one missing,
	 * empty, a number or an array; of the row here only null is not asked
	 * (the row is not there), any other value that is no text of
	 * static::TYPES refuses (a type not read, too; restore_part() answers a
	 * type not read with the error of the read of the post before). The
	 * type attachment passes: the writer of the attachment of this plugin
	 * calls restore_part(), restore_right() and post_write() of this class
	 * directly (AB_MCP_Sync_Attachment_Writer) and checks its kind itself
	 * forward only (target_of(), the write); Z2 concerns the types of Pro.
	 *
	 * @param array $backup The post types of the backup.
	 * @param array $here   The post types of the row here, null where it is not there.
	 * @return string|null
	 */
	private static function type_refusal( array $backup, array $here ) {
		foreach ( array_merge( $backup, array_filter( $here, static fn( $type ) => null !== $type ) ) as $type ) {
			if ( 'attachment' !== $type && ! in_array( $type, static::types(), true ) && ( '' === self::$back || $type !== self::$back ) ) {
				return (string) self::plan_lock( array( 'subtype' => is_scalar( $type ) ? (string) $type : '' ), false, static fn( $reason, $stage ) => $reason );
			}
		}
		return null;
	}

	/* ------------------------------------------------------------ prepare */

	/**
	 * The lock of the plan for an entry of a post, or null (rule of the
	 * seam, D4, asked by AB_MCP_Sync_Push::verdict()).
	 *
	 * @param array    $entry    The entry of the report.
	 * @param bool     $as_draft Whether it is taken over as draft.
	 * @param callable $lock     The lock of verdict(): reason, stage.
	 * @return array|null
	 */
	public static function plan_lock( array $entry, $as_draft, callable $lock ) {
		unset( $as_draft );
		if ( ! in_array( (string) ( $entry['subtype'] ?? '' ), static::types(), true ) ) {
			/* translators: 1: the post types the engine writes, separated by commas, 2: the post type of the entry. */
			return $lock( sprintf( __( 'The engine of the kind post writes the types %1$s; the type %2$s waits for its field schema.', 'alphabridge-mcp' ), implode( ', ', static::types() ), (string) ( $entry['subtype'] ?? '' ) ), 'Z8d' );
		}
		// The lock of a type of a subclass (type_plan_lock()): null, or a lock
		// as verdict() makes it, which is the answer; any other answer locks
		// as well (fail closed, hook_breach()), named by its hook.
		$held = static::type_plan_lock( $entry, $lock );
		$flaw = self::hook_breach( 'type_plan_lock', $held, $lock );
		if ( null === $flaw ) {
			return $held;
		}
		$refusal = self::hook_refusal( $flaw );
		$data    = $refusal->get_error_data();
		$held    = $lock( $refusal->get_error_message(), (string) $data['lock']['stage'] );
		if ( is_array( $held ) && isset( $held['locked'] ) && is_array( $held['locked'] ) ) {
			$held['locked']['hook'] = $flaw;
		}
		return $held;
	}

	/**
	 * What the plan holds of a post beside what every kind has (rule of the
	 * seam, D4, asked by AB_MCP_Sync_Push::plan()): the references and the
	 * name of its order.
	 *
	 * @param array $item The item of the plan.
	 * @param array $line Its line of the package of objects.
	 * @return array The item.
	 */
	public static function plan_item( array $item, array $line ) {
		// The references the boundary asks by an id or a name, for the
		// order (branch 9b, Codex round 1, B): reusable blocks and
		// navigations by their ref, template parts by theme and slug,
		// the template a page names; and the name of the object itself
		// where another names it so.
		$item['order_refs'] = self::order_refs( $line );
		$item['order_name'] = static::order_name( $line );
		return $item;
	}

	/**
	 * What a step writes for one object, from its line of the package of
	 * objects and the item of the plan: the post row for wp_insert_post(),
	 * the columns as they should be stored, the meta by key, the terms by
	 * taxonomy, the target form and its hash. A refusal names its lock. In
	 * a run of one piece (T2-P2a) a reference its step leaves out is never
	 * mapped, and where the step writes over, the place keeps the values of
	 * this site, in the target form as well (left_out(), piece_form()); the
	 * places left out in left_out.
	 *
	 * @param array $line The line of the package (content, form, identity, refs).
	 * @param array $item The item of the plan (op, live_ref, as_draft; single, the lists of a run of one piece).
	 * @param array $ctx  map (space => staging id => live id), addresses
	 *                    (staging home => live home), routes (this site's),
	 *                    now (time), users (login => id, cached); pending
	 *                    (space => staging id => true): objects the same run
	 *                    creates before this one, which the check before the
	 *                    first write takes as mapped (their live id exists
	 *                    only once their step ran; the boundary maps them by
	 *                    the pairs then; B1).
	 * @return array|WP_Error
	 */
	public static function target_of( array $line, array $item, array $ctx ) {
		if ( isset( $item[ self::ADDRESS ] ) ) {
			return self::address_of( $item, $ctx );
		}
		$type   = isset( $line['identity']['post_type'] ) ? (string) $line['identity']['post_type'] : '';
		$answer = AB_MCP_Sync_Kinds::post_type( $type );
		if ( 'locked' === $answer['status'] ) {
			// A type the table locks (a changeset, decision 30; a font; a type
			// of a plugin): its own lock and stage (branch 9).
			return self::refusal(
				array(
					'key'    => (string) $answer['key'],
					'stage'  => (string) $answer['stage'],
					'reason' => (string) $answer['reason'],
				),
				/* translators: %s: a post type. */
				sprintf( __( 'Post type %s.', 'alphabridge-mcp' ), $type )
			);
		}
		if ( ! in_array( $type, static::types(), true ) ) {
			// A type of another kind (an attachment, a menu item, the
			// additional CSS) is never written by the engine of the kind post
			// (post:other_kind); since branch 9b every core type of the kind
			// post is one of TYPES.
			/* translators: %s: a post type. */
			return self::locked( 'post:other_kind', sprintf( __( 'Post type %s.', 'alphabridge-mcp' ), $type ) );
		}
		// The same type of another plugin is another one (AB_MCP_Sync_Types).
		$line = AB_MCP_Sync_Types::received( $line );
		// What the canonical form of the staging object found (a page builder
		// that is not released, decision 31; a value it cannot read; a
		// credential in a field): refused with that lock (branch 9).
		$held = self::line_lock( $line );
		if ( null !== $held ) {
			return $held;
		}
		if ( ! isset( $line['content']['row'], $line['content']['meta'], $line['content']['terms'], $line['form'] ) || ! is_array( $line['form'] ) ) {
			return self::locked( 'post:content_missing', __( 'The package carries no content of the object (a row of it could not be read on the staging site).', 'alphabridge-mcp' ) );
		}
		$row = array();
		foreach ( $line['content']['row'] as $column => $value ) {
			$row[ (string) $column ] = self::bytes( $value );
		}
		foreach ( self::WRITTEN_COLUMNS as $column ) {
			if ( ! array_key_exists( $column, $row ) ) {
				/* translators: %s: a column of the table posts. */
				return self::locked( 'post:content_missing', sprintf( __( 'The package names no column %s.', 'alphabridge-mcp' ), $column ) );
			}
		}
		if ( '' !== $row['post_password'] ) {
			return self::locked( 'post:password_protected', __( 'The object of the staging site has a password (post_password).', 'alphabridge-mcp' ) );
		}
		$status = 'create' === $item['op'] || 'update' === $item['op'] ? $row['post_status'] : '';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			// The trash is a deletion (post:in_trash, with the deletions); an
			// auto-draft is no content, never taken over (post:auto_draft);
			// any other status waits for its field rule (post:status_rule).
			$key = 'trash' === $status ? 'post:in_trash' : ( 'auto-draft' === $status ? 'post:auto_draft' : 'post:status_rule' );
			return self::locked(
				$key,
				'' === $status
					? __( 'Post status (none).', 'alphabridge-mcp' )
					/* translators: %s: a post status (trash, auto-draft, …). */
					: sprintf( __( 'Post status %s.', 'alphabridge-mcp' ), $status )
			);
		}
		if ( ! empty( $item['as_draft'] ) ) {
			$status = 'draft';
		}
		$plan    = AB_MCP_Sync_Refs::plan( $ctx['map'], $ctx['addresses'], isset( $ctx['routes'] ) ? $ctx['routes'] : null );
		$changed = false;
		$pending = isset( $ctx['pending'] ) && is_array( $ctx['pending'] ) ? $ctx['pending'] : array();
		// What a run of one piece leaves out, with the values of this site.
		$single = self::single_of( $item, $ctx );
		if ( is_wp_error( $single ) ) {
			return $single;
		}

		// The parent by its pair; one the run creates before this object is
		// pending: mapped once its step ran (the check only).
		$parent         = (int) $row['post_parent'];
		$parent_pending = false;
		if ( $parent > 0 ) {
			$mapped = AB_MCP_Sync_Refs::mapped_id( $plan, 'post', $parent );
			if ( null === $mapped && isset( $pending['post'][ $parent ] ) ) {
				$plan['missing']  = array();
				$parent_pending   = true;
				$mapped           = 0;
			}
			if ( null === $mapped ) {
				/* translators: %d: post ID on the staging site. */
				return self::locked( 'post:reference_unmapped', sprintf( __( 'The post_parent %d of the staging site has no counterpart on this site.', 'alphabridge-mcp' ), $parent ) );
			}
			$parent = $mapped;
		}
		// The author by login.
		$author = 0;
		if ( (int) $row['post_author'] > 0 ) {
			$login  = self::login_of( $line, 'post_author' );
			$unread = false;
			$user   = null === $login ? null : self::user_by_login( $login, $ctx, $unread );
			if ( $unread ) {
				return self::unread( sprintf( 'The account %s of this site could not be read.', $login ) );
			}
			if ( null === $user ) {
				return self::locked(
					'post:author_unknown',
					null === $login
						? __( 'The author of the object of the staging site has no login in the package (post_author).', 'alphabridge-mcp' )
						/* translators: %s: a login name. */
						: sprintf( __( 'This site has no account with the login %s.', 'alphabridge-mcp' ), $login )
				);
			}
			$author = (int) $user;
		}
		// The content and the texts, with the references and addresses of
		// this site.
		$content = AB_MCP_Sync_Forms::rewritten( $type, $row['post_content'], $plan ) ?? AB_MCP_Sync_Refs::rewrite_content( $row['post_content'], $plan );
		$missing = self::unresolved( $content['missing'], $pending );
		if ( array() !== $missing ) {
			return self::locked( 'post:reference_unmapped', self::missing_text( $missing ) );
		}
		// The number a form of WPForms has here: a new one gets it as it is published (STATUS).
		$content['content'] = AB_MCP_Sync_Forms::numbered_as( $type, $content['content'], (int) ( $item['live_ref'] ?? 0 ) ) ?? $content['content'];
		// The template parts the content names by theme and slug
		// (core/template-part; branch 9b): no id to map, so each has to be one
		// this site shows, or one the same run creates first.
		$held = self::parts_refusal( self::part_refs( $content['content'] ), isset( $ctx['pending_named'] ) && is_array( $ctx['pending_named'] ) ? $ctx['pending_named'] : array() );
		if ( null !== $held ) {
			return $held;
		}
		// The pages its forms name by their number: only where it is the same
		// here. Not read, it counts as the page itself without a counterpart.
		$own   = (int) ( $line['ref'] ?? 0 );
		$named = self::form_numbers( $row['post_content'], $own );
		foreach ( $named ?? array( $own ) as $id ) {
			if ( null === $named || $id !== (int) ( $ctx['map']['post'][ $id ] ?? 0 ) ) {
				return self::locked( '*:possible_reference', self::missing_text( array( array( 'space' => 'post', 'id' => $id ) ) ) );
			}
		}
		$texts = array();
		foreach ( array( 'post_title', 'post_excerpt', 'post_content_filtered' ) as $column ) {
			$texts[ $column ] = AB_MCP_Sync_Refs::rewrite_text( $row[ $column ], $plan, array(), $changed );
			$missing          = self::unresolved( $plan['missing'], $pending );
			if ( array() !== $missing ) {
				return self::locked( 'post:reference_unmapped', self::missing_text( $missing ) );
			}
		}
		// The fields of ACF as this site reads them, which has to be as the
		// staging site does: also of a field no step writes, since the whole of
		// the post is compared with its target.
		$fields = AB_MCP_Sync_Acf::fields( array_map( static fn( $pair ) => array( 'key' => self::bytes( $pair[0] ), 'value' => self::bytes( $pair[1] ) ), $line['content']['meta'] ), $type );
		$apart  = AB_MCP_Sync_Acf::apart( $line['form'], $fields );
		if ( null !== $apart ) {
			// The way is the export, which keeps the key of a field (a group made anew by hand has others), from the site with the current group: the import writes over that of the other.
			/* translators: %s: the name of a field. ACF → Tools: the menu of Advanced Custom Fields, as the plugin names it in this language. */
			return self::locked( $apart[1] ? '*:possible_reference' : '*:meta_without_rule', sprintf( __( 'The staging site and this site read the field %s of Advanced Custom Fields differently (another version of AlphaBridge on one of them, Advanced Custom Fields switched off on one of them, or another field group). 1. Bring AlphaBridge to the same version on both sites and take the page over again. 2. Only if the field still differs: activate Advanced Custom Fields on both sites, export the field group under ACF → Tools on the site that has the current one (usually the staging site) and import it on the other one. The import replaces the group there, so export that one first. 3. Take the page over again.', 'alphabridge-mcp' ), $apart[0] ), self::field_facts( $apart[0], $apart[1] ? array( array( 'space' => 'post' ) ) : array() ) + array( 'apart' => '1' ) );
		}
		// The meta by its field rule (decision 28): every key of the staging
		// post; which of them a step writes, and with which right, decides the
		// check at the post here (precheck(): only keys whose values differ);
		// the featured image by the pair of its attachment; a key whose name is
		// the name of a credential is never packed (B9).
		$meta              = array();
		$extra             = AB_MCP_Redactor::extra_keys();
		$thumbnail_pending = false;
		$numbers           = array();
		$acf               = 'create' === $item['op'] ? self::acf_keys( $line['content']['meta'] ) : array();
		foreach ( $line['content']['meta'] as $pair ) {
			$key   = self::bytes( $pair[0] );
			$value = self::bytes( $pair[1] );
			if ( '' === $key || AB_MCP_Sync_Exclusions::post_meta( $key ) || AB_MCP_Sync_Credentials::names_credential( $key, $extra ) ) {
				continue;
			}
			$mine = isset( $acf[ $key ] ) && AB_MCP_Sync_Acf::goes( $fields[ $key ] ?? null, array( $value ) ) && AB_MCP_Sync_Acf_Right::person();
			if ( 'create' === $item['op'] && ( ( isset( $acf[ $key ] ) && ! $mine ) || ! self::new_meta_allowed( $key, $type ) ) ) {
				/* translators: %s: meta key. */
				return self::locked( 'post:create_with_object_meta', sprintf( __( 'Meta key %s (protected, or a plugin answers its right at the object only).', 'alphabridge-mcp' ), $key ) );
			}
			if ( '_thumbnail_id' === $key ) {
				// The featured image: the attachment by its pair (decision 25);
				// one the same run creates before this post is pending (branch
				// 10): the check before the first write takes it as mapped, the
				// boundary maps it by the pair its step made. One a run of one
				// piece leaves out asks no pair: the value of this site stays.
				if ( self::left_out( $single, 'meta:' . $key, 'post', $value, $meta, $key ) ) {
					continue;
				}
				$mapped = 1 === preg_match( '/^[1-9][0-9]*\z/', $value ) ? AB_MCP_Sync_Refs::mapped_id( $plan, 'post', (int) $value ) : null;
				$plan['missing'] = array();
				if ( null === $mapped && 1 === preg_match( '/^[1-9][0-9]*\z/', $value ) && isset( $pending['post'][ (int) $value ] ) ) {
					$thumbnail_pending = true;
					$mapped            = 0;
				}
				if ( null === $mapped || isset( $meta[ $key ] ) ) {
					/* translators: %s: post ID of the image on the staging site. */
					return self::locked( 'post:field_unmapped', sprintf( __( 'The featured image %s of the staging site.', 'alphabridge-mcp' ), $value ), self::field_facts( $key, null === $mapped && (int) $value > 0 ? array( array( 'space' => 'post' ) ) : array() ) );
				}
				$meta[ $key ][] = (string) (int) $mapped;
				continue;
			}
			// A field that names a term a run of one piece leaves out stays out with it.
			if ( self::left_out( $single, 'meta:' . $key, 'term', $value, $meta, $key ) ) {
				continue;
			}
			$number = AB_MCP_Sync_Popups::reads( $type, $key ) ? null : self::number_of( $key, $value, $line, $item, $ctx, $numbers, $fields[ $key ][1] ?? '' );
			if ( is_wp_error( $number ) ) {
				return $number;
			}
			if ( null !== $number ) {
				$meta[ $key ][] = $number;
				continue;
			}
			if ( AB_MCP_Sync_Acf::is_content( $fields, $key, $value ) ) {
				$text            = AB_MCP_Sync_Refs::rewrite_content( $value, $plan );
				$written         = $text['content'];
				$plan['missing'] = $text['missing'];
			} else {
				$written = self::tree_value( $key, $value, $item, $ctx, $plan, $changed, $numbers, $type ) ?? self::meta_value( $value, $plan, $changed );
			}
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			$missing = self::unresolved( $plan['missing'], $pending );
			if ( array() !== $missing ) {
				return self::locked( 'post:field_unmapped', self::missing_text( $missing ), self::field_facts( $key, $missing ) );
			}
			$meta[ $key ][] = $written;
		}
		// The terms (terms_of()).
		$terms = self::terms_of( $line, $plan, $pending, $single );
		if ( is_wp_error( $terms ) ) {
			return $terms;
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
			'post_type'             => $type,
			'post_mime_type'        => $row['post_mime_type'],
			'edit_date'             => true,
		);
		// The template through the core way (decisions 17 and 28): page_template
		// in the data of wp_insert_post(), which checks it against the theme
		// and stores _wp_page_template itself (B7).
		if ( isset( $meta['_wp_page_template'][0] ) && is_string( $meta['_wp_page_template'][0] ) && '' !== $meta['_wp_page_template'][0] ) {
			$postarr['page_template'] = $meta['_wp_page_template'][0];
		}
		// A template of a block theme the same run creates before this object
		// (a custom template of the active theme, branch 9b): pending for the
		// check before the first write, which cannot find it offered yet; the
		// boundary asks the theme with the template made.
		$template_pending = isset( $postarr['page_template'], $ctx['pending_named'] ) && is_array( $ctx['pending_named'] ) && isset( $ctx['pending_named'][ 'template:' . (string) $postarr['page_template'] ] );
		// The columns as WordPress stores them: the UTC date derived where
		// it is missing on a post that is not floating (wp_insert_post()).
		$columns = array_intersect_key( $postarr, array_flip( self::WRITTEN_COLUMNS ) );
		if ( ( '' === $columns['post_date_gmt'] || '0000-00-00 00:00:00' === $columns['post_date_gmt'] ) && ! in_array( $status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
			$columns['post_date_gmt'] = get_gmt_from_date( $columns['post_date'] );
		}
		$columns['post_author'] = (string) $columns['post_author'];
		$columns['post_parent'] = (string) $columns['post_parent'];
		$columns['menu_order']  = (string) $columns['menu_order'];
		// The target: the staging form in this site's ID space, with the choice;
		// at a place a run of one piece leaves out, the form of this site there.
		list( $target, $left ) = self::piece_form( $line['form'], $ctx['map'], $single, $terms, $type );
		$target = self::numbers_here( $target, $numbers );
		if ( ! empty( $item['as_draft'] ) && isset( $target['row'] ) && is_array( $target['row'] ) ) {
			$target['row']['post_status'] = 'draft';
		}
		$prepared = array(
			'type'             => $type,
			'status'           => $status,
			'postarr'          => $postarr,
			'columns'          => $columns,
			'meta'             => $meta,
			'terms'            => $terms,
			'target_form'      => $target,
			'target_hash'      => AB_MCP_Sync_Canon::hash( $target ),
			'identity'         => $line['identity'],
			'as_draft'         => ! empty( $item['as_draft'] ),
			'pending'          => $parent_pending,
			'template_pending' => $template_pending,
			// A featured image the same run creates first (branch 10): the
			// check before the first write cannot ask WordPress whether it
			// shows it yet; the boundary asks it with the image made.
			'thumbnail_pending' => $thumbnail_pending,
			// The objects of the run, for a navigation: where the run leaves a
			// navigation block without a menu of its own (fallback_shown()).
			'planned'          => 'wp_navigation' === $type && isset( $ctx['planned'] ) && is_array( $ctx['planned'] ) ? $ctx['planned'] : array(),
			'left_out'         => $left,
			'numbers'          => $numbers,
			'acf'              => $fields,
		);
		if ( AB_MCP_Sync_Refs::leads_to_own_copy( array( $postarr, $meta ), $plan ) ) {
			return self::locked( 'post:reference_unmapped', self::missing_text( array( array( 'space' => 'address', 'id' => 0 ) ) ) );
		}
		return self::like_a_page( $type ) ? self::keeping( $prepared, $line, $item, $ctx ) : $prepared;
	}

	/**
	 * The target of a step that gives a page of this site another address and
	 * nothing else (AB_MCP_Sync_Push::address_item()): the page as it is here,
	 * with that slug, in the shape of target_of(). Its row is the only part
	 * (journal_parts()); times, the two times of its last save, stay as they
	 * are (at_times()).
	 *
	 * @param array $item The item of the plan: live_ref, address.
	 * @param array $ctx  source.
	 * @return array|WP_Error
	 */
	private static function address_of( array $item, array $ctx ) {
		$id   = (int) $item['live_ref'];
		$now  = self::current( $id );
		$read = is_array( $now ) ? self::live_read( $id, $ctx['source'] ) : null;
		if ( ! is_array( $read ) || empty( $read['complete'] ) || ! isset( $read['form']['row']['post_name'] ) ) {
			return is_wp_error( $now ) ? $now : self::unread( sprintf( 'The post %d of this site could not be read whole.', $id ) );
		}
		$row                              = array( 'post_name' => (string) $item[ self::ADDRESS ] ) + $now['row'];
		$read['form']['row']['post_name'] = $row['post_name'];
		return array(
			'type'            => $row['post_type'],
			'status'          => $row['post_status'],
			'postarr'         => array_replace(
				$row,
				array(
					'post_author' => (int) $row['post_author'],
					'post_parent' => (int) $row['post_parent'],
					'menu_order'  => (int) $row['menu_order'],
					'edit_date'   => true,
				)
			),
			'columns'         => array_replace( $now['row'], $row ),
			'meta'            => array(),
			'terms'           => array(),
			'target_form'     => $read['form'],
			'target_hash'     => AB_MCP_Sync_Canon::hash( $read['form'] ),
			'identity'        => array( 'post_type' => $row['post_type'] ),
			'as_draft'        => false,
			'site'            => array_values( array_unique( array_column( $now['meta'], 'key' ) ) ),
			self::ADDRESS     => $row['post_name'],
			'times'           => self::times( $id ),
		);
	}

	/**
	 * The two times of the last save of a post here, as its row holds them.
	 *
	 * @param int $live_id The post here.
	 * @return array{post_modified:string,post_modified_gmt:string}
	 */
	private static function times( $live_id ) {
		$row = AB_MCP_Sync_Rows::post( (int) $live_id );
		return array(
			'post_modified'     => (string) ( $row['post_modified'] ?? '' ),
			'post_modified_gmt' => (string) ( $row['post_modified_gmt'] ?? '' ),
		);
	}

	/**
	 * A call that saves a post here and leaves the two times of its last save
	 * as given: the step that only changes an address is no save of a person,
	 * and what asks when a person saved it (AB_MCP_Sync_Out::each()) reads
	 * them. Set in the last filter of the row, so that no other time stands
	 * there in between.
	 *
	 * @param int      $live_id The post.
	 * @param array    $times   times().
	 * @param callable $call    The call that saves it.
	 * @return mixed What the call answers.
	 */
	protected static function at_times( $live_id, array $times, callable $call ) {
		$hold = static fn( $data, $sent = null ) => is_array( $data ) && (int) ( $sent['ID'] ?? 0 ) === (int) $live_id ? $times + $data : $data;
		add_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX, 2 );
		try {
			return $call();
		} finally {
			remove_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX );
		}
	}

	/**
	 * A call that saves a post here as it comes out of the trash or goes into it,
	 * with this address: WordPress gives it the one it had when it went there, or
	 * the one it has now with an ending, whatever the call says.
	 *
	 * @param int      $live_id The post.
	 * @param string   $slug    The address.
	 * @param callable $call    The call that saves it.
	 * @return mixed What the call answers.
	 */
	private static function with_slug( $live_id, $slug, callable $call ) {
		return self::at_times( $live_id, array( 'post_name' => wp_slash( (string) $slug ) ), $call );
	}

	/**
	 * The way back of such a step (address_of()), with the times of before it
	 * where the rest of the page is as before it too; where it is not, a person
	 * saved it since, and the time of the way back stands.
	 *
	 * @param int      $live_id The post here.
	 * @param array    $backup  The backup of the step.
	 * @param array    $times   times() before the step.
	 * @param callable $call    What puts the row back.
	 * @return mixed What the call answers.
	 */
	public static function address_back( $live_id, array $backup, array $times, callable $call ) {
		$now  = self::current( (int) $live_id );
		$rest = static fn( array $of ): array => array_diff_key( self::hashes( $of, array(), array() ), array( 'row' => true ) );
		$same = is_array( $now ) && count( $rest( $now ) ) === count( $rest( $backup ) ) && array() === array_diff_assoc( $rest( $now ), $rest( $backup ) );
		return $same ? self::at_times( $live_id, $times, $call ) : $call();
	}

	/**
	 * The address a page of this site can have, free as slug_free() asks: the
	 * one wished for; else the first free one of those WordPress counts on
	 * itself where an address is taken (-2, -3, …; the text before shortened
	 * as wp_unique_post_slug() shortens it).
	 *
	 * @param int    $live_id The page here, published.
	 * @param string $wish    The slug wished for.
	 * @return string '' where none is found or the rows do not read.
	 */
	public static function free_address( $live_id, $wish ) {
		$row = AB_MCP_Sync_Rows::post( (int) $live_id );
		if ( ! is_array( $row ) ) {
			return '';
		}
		$at = array(
			'id'     => (int) $live_id,
			'status' => (string) $row['post_status'],
			'type'   => (string) $row['post_type'],
			'parent' => (int) $row['post_parent'],
		);
		for ( $n = 1; $n <= 100; $n++ ) {
			$slug = 1 === $n ? (string) $wish : _truncate_post_slug( (string) $row['post_name'], 200 - ( strlen( (string) $n ) + 1 ) ) . '-' . $n;
			$free = '' === $slug || $slug === $row['post_name'] ? false : self::slug_free( $at + array( 'slug' => $slug ) );
			if ( false !== $free ) {
				return true === $free ? $slug : '';
			}
		}
		return '';
	}

	/**
	 * The target of a step that writes over a post, page or attachment, with
	 * the fields only this site has and that stay: the one place that decides
	 * whether a field goes here because the staging site does not have it
	 * («klick-felder-ohne-regel»; for the click and the AI alike, whether
	 * WordPress protects the field or not).
	 *
	 * It goes only where it is proven that it was taken away there: the pair
	 * is active, its bases come from a state both sites had in common (a
	 * takeover, or a copy found the same; never a confirmation, which also
	 * pairs what differs, chosen_pair() of the push among them), and this
	 * site is as at that base (base_live). Any other field only this site
	 * has may be one a plugin wrote here since (a counter of visitors): it
	 * stays, and the rest of the post is written. So does one the pair names
	 * (base_extra live_only): one that stayed here before, as this site wrote
	 * it with the new post (with_site()) or for want of that proof. The base
	 * holds it since, so nothing else would tell it from one taken away. The
	 * name holds until the staging site has the field itself. A takeover
	 * whose pair has no such list, not even an empty one, was one of an
	 * earlier version, which did not name them: no proof. And one the
	 * staging site has but leaves out by its name, as a credential (b9 of
	 * its line), was not taken away there; nor is one it may leave out as a
	 * counter of page views (AB_MCP_Sync_Exclusions::VIEWS), which its line
	 * does not say. A post whose old page of Elementor would show on because
	 * of a field that stays is not written (AB_MCP_Sync_Elementor::kept()).
	 *
	 * @param array    $prepared target_of().
	 * @param array    $line     The line of the staging site (b9).
	 * @param array    $item     The item of the plan (op, pair_id, live_ref, live_hash).
	 * @param array    $ctx      The context of the run (source).
	 * @param string   $of       The kind whose form is read (post, attachment).
	 * @param string[] $own      The keys the kind writes in a way of its own, never kept.
	 * @return array|WP_Error With site (the keys that stay, or none: the pair gets the list either way), and proven where there were any to ask about.
	 */
	public static function keeping( array $prepared, array $line, array $item, array $ctx, $of = 'post', array $own = self::CORE_META ) {
		$prepared['site'] = array();
		if ( 'update' !== $item['op'] || ! isset( $item['pair_id'] ) ) {
			return $prepared;
		}
		$live_id = (int) $item['live_ref'];
		$current = self::current( $live_id );
		if ( ! is_array( $current ) ) {
			// Not read: its error; gone: the check of the post refuses (precheck()).
			return null === $current ? $prepared : $current;
		}
		$only = array();
		foreach ( self::differing( $prepared, $current ) as $key ) {
			if ( array() === self::targets( $prepared, $key ) && ! in_array( $key, $own, true ) ) {
				$only[] = $key;
			}
		}
		if ( array() === $only ) {
			return $prepared;
		}
		$pair = AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] );
		if ( is_wp_error( $pair ) ) {
			return $pair;
		}
		$named  = $pair['base_extra']['live_only'] ?? null;
		$proven = is_array( $pair ) && 'active' === $pair['state'] && ( 'clone' === $pair['base_origin'] || ( 'push' === $pair['base_origin'] && is_array( $named ) ) )
			&& ( hash_equals( (string) $pair['base_live'], (string) ( $item['live_hash'] ?? '' ) ) || AB_MCP_Sync_Proposal::was_at( $pair['base_live'], 'post', $live_id ) );
		$keep   = $proven ? array_values( array_filter( $only, static fn( $key ) => in_array( $key, AB_MCP_Sync_Exclusions::VIEWS, true ) || in_array( $key, (array) $named, true ) || in_array( 'meta:' . $key, (array) ( $line['b9'] ?? array() ), true ) ) ) : $only;

		// The fields of Elementor say together what a page shows: one that stays
		// here would show the old page over what the staging site wrote.
		$why = AB_MCP_Sync_Elementor::kept( $prepared['meta'], $current['meta'], $keep, (string) ( $prepared['postarr']['post_content'] ?? '' ) );
		if ( '' !== $why ) {
			return self::elementor_lock( 'builder', $why );
		}

		$prepared['proven'] = $proven;
		// A field of ACF taken away with both its rows: its reference goes first,
		// so it is read here, for the right to the value (meta_right()). A
		// reference that stays never gives a right to a value of the copy.
		$goes            = array_diff( $only, $keep );
		$prepared['acf'] = ( $prepared['acf'] ?? array() ) + array_filter( AB_MCP_Sync_Acf::fields( $current['meta'], $prepared['type'] ?? $of ), static fn( $name ) => array() === array_diff( array( $name, '_' . $name ), $goes ), ARRAY_FILTER_USE_KEY );
		return array() === $keep ? $prepared : self::with_site( $prepared, $keep, $live_id, isset( $ctx['source'] ) && is_array( $ctx['source'] ) ? $ctx['source'] : array(), $of );
	}

	/**
	 * The refusal of a page of Elementor for what this site is or has.
	 *
	 * @param string $op  The operation of its lock.
	 * @param string $why As AB_MCP_Sync_Elementor::judge().
	 * @return WP_Error
	 */
	private static function elementor_lock( $op, $why ) {
		return self::read_lock( array( 'locks' => array( (array) AB_MCP_Sync_Kinds::lock( 'post', $op ) + array( 'at' => 'builder:elementor:' . $why ) ) ), __( 'The object is the post of this site.', 'alphabridge-mcp' ) );
	}

	/**
	 * The target with the text of a page a visitor sees through its tree
	 * (AB_MCP_Sync_Elementor::shown()), which the package leaves empty: that
	 * of this site where the tree is the one it has, else made here, as
	 * WordPress stores it. Asked once every check passed and before the parts
	 * are laid down, so that a draft and what is published hold the same text.
	 *
	 * @param array      $prepared target_of().
	 * @param array|null $current  current() of the post here; null for a new one.
	 * @return array|WP_Error
	 */
	public static function with_text( array $prepared, $current ) {
		$tree = AB_MCP_Sync_Elementor::shown( AB_MCP_Sync_Elementor::rows_of( $prepared['meta'] ) );
		if ( null === $tree ) {
			return $prepared;
		}
		if ( is_array( $current ) && AB_MCP_Sync_Elementor::shown( $current['meta'] ) === $tree ) {
			$text = $current['row']['post_content'];
		} else {
			$text = AB_MCP_Sync_Elementor::text_here( $tree );
			$text = null === $text ? null : wp_unslash( ( (array) sanitize_post( wp_slash( array( 'post_content' => $text ) ) + array( 'post_type' => $prepared['type'] ), 'db' ) )['post_content'] );
		}
		if ( null === $text || null !== self::sanitizer_changes( array( 'post_content' => $text ), array( 'post_content' ), $prepared['type'] ) ) {
			return self::elementor_lock( 'builder_text', 'text' );
		}
		$prepared['postarr']['post_content'] = $text;
		$prepared['columns']['post_content'] = $text;
		return $prepared;
	}

	/**
	 * Whether this account may do something with a post of a type: asked here
	 * alone, where one is written, put back or taken out. WordPress says it by the
	 * rights of the type; of a form of WPForms, which gives nobody those, its plugin
	 * does (AB_MCP_Sync_Forms::may()): to make one, to delete one, and for anything
	 * else to edit it, or to make it where it is new.
	 *
	 * @param string   $type Its type, registered here unless for the first two.
	 * @param string   $cap  edit_post, delete_post, create_posts, publish_posts or edit_others_posts.
	 * @param int|null $id   The post here, null for a new one.
	 * @return bool
	 */
	public static function may( $type, $cap, $id = null ) {
		$edit = null === $id ? 'create_forms' : 'edit_form_single';
		$form = AB_MCP_Sync_Forms::may( $type, array( 'delete_post' => 'delete_form_single' )[ $cap ] ?? $edit, (int) $id );
		if ( null !== $form ) {
			return $form;
		}
		return in_array( $cap, array( 'edit_post', 'delete_post' ), true ) ? current_user_can( $cap, (int) $id ) : current_user_can( (string) get_post_type_object( $type )->cap->$cap );
	}

	/**
	 * The checks before the first part (decision 17, step 4): the rights of
	 * the account, the status WordPress would store, the menu automatic,
	 * the slug of a new post, the sanitizers ahead.
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The post here, null for a new one.
	 * @param int      $now      Time.
	 * @return true|WP_Error
	 */
	public static function precheck( array $prepared, $live_id, $now ) {
		$type = $prepared['type'];
		$pto  = get_post_type_object( $type );
		if ( ! is_object( $pto ) || ! isset( $pto->cap ) ) {
			/* translators: %s: a post type. */
			return self::locked( 'post:type_unregistered', sprintf( __( 'The post type %s is not registered on this site.', 'alphabridge-mcp' ), $type ) );
		}
		$live = null;
		if ( null !== $live_id ) {
			$live = AB_MCP_Sync_Rows::post( (int) $live_id );
			if ( ! is_array( $live ) ) {
				/* translators: %d: post ID. */
				return new WP_Error( 'ab_mcp_sync_target_gone', sprintf( __( 'The post %d of this site is no longer there, so nothing is written for it. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), (int) $live_id ) );
			}
			if ( 'trash' === $live['post_status'] && empty( $prepared['back'] ) ) {
				// In the trash it was deleted here: written over only where the report brings it back (back of its item).
				return self::locked( 'post:in_trash', sprintf( /* translators: %s: a post status (trash, auto-draft, …). */ __( 'Post status %s.', 'alphabridge-mcp' ), 'trash' ) );
			}
			if ( ! self::may( $type, 'edit_post', $live_id ) ) {
				/* translators: 1: post type, 2: post ID. */
				return self::rights( sprintf( __( 'This account may not edit the %1$s %2$d on this site (edit_post).', 'alphabridge-mcp' ), $type, (int) $live_id ) );
			}
		} elseif ( ! self::may( $type, 'create_posts' ) ) {
			/* translators: 1: post type, 2: a capability of WordPress. */
			return self::rights( sprintf( __( 'This account may not create a %1$s on this site (%2$s).', 'alphabridge-mcp' ), $type, (string) $pto->cap->create_posts ) );
		}
		$status = $prepared['status'];
		if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ( null === $live || $live['post_status'] !== $status ) && ! self::may( $type, 'publish_posts', $live_id ) ) {
			/* translators: 1: post type, 2: a capability of WordPress. */
			return self::rights( sprintf( __( 'This account may not publish a %1$s on this site (%2$s).', 'alphabridge-mcp' ), $type, (string) $pto->cap->publish_posts ) );
		}
		if ( (int) $prepared['postarr']['post_author'] !== (int) get_current_user_id() && ! self::may( $type, 'edit_others_posts', $live_id ) ) {
			/* translators: 1: post type, 2: a capability of WordPress. */
			return self::rights( sprintf( __( 'This account may not write a %1$s of another author on this site (%2$s).', 'alphabridge-mcp' ), $type, (string) $pto->cap->edit_others_posts ) );
		}
		$current = null;
		if ( null !== $live_id ) {
			$current = self::current( (int) $live_id );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
		}
		// The checks of a type of a subclass (type_precheck(); none of this
		// class): the first refusal (a WP_Error) is the answer; any other
		// answer than null refuses as well (fail closed, hook_breach()).
		$refusal = static::type_precheck( $prepared, $live_id, $live, $current );
		$flaw    = self::hook_breach( 'type_precheck', $refusal );
		if ( null !== $flaw ) {
			return self::hook_refusal( $flaw );
		}
		if ( null !== $refusal ) {
			return $refusal;
		}
		// The meta by its field rule (decision 28; branch 9): of a post here,
		// each key whose values differ between the target and this site (a
		// key equal on both sides is no part and stays untouched), with the
		// right of its operation through map_meta_cap at the post (edit_,
		// add_ or delete_post_meta: the authorization filters of registered
		// meta apply there; ops_right()); a key the map refuses locks the
		// post. The core keys
		// with an API of their own go with edit_post (asked above). A key of a
		// page builder needs unfiltered_html besides, as the free meta writer
		// asks it (AB_MCP_Builders::markup_meta_refusal()). Of a new post, every
		// key of the target (new_meta_allowed() in target_of(): the right
		// follows the right at the post the step makes, asked at it again
		// right before each call, write_part()).
		$keys = is_array( $current ) ? self::differing( $prepared, $current ) : array_keys( $prepared['meta'] );
		// A tree that comes to be seen is judged as well, also the one this site has already.
		$tree = ( in_array( AB_MCP_Sync_Elementor::MODE, $keys, true ) || ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ( $live['post_status'] ?? '' ) !== $status ) ) && null !== AB_MCP_Sync_Elementor::shown( AB_MCP_Sync_Elementor::rows_of( $prepared['meta'] ) ) ? array( AB_MCP_Sync_Elementor::DATA, AB_MCP_Sync_Elementor::SETTINGS ) : array();
		$held = self::acf_refusal( $prepared, $keys, $live_id, $live, $current ) ?? self::numbers_refusal( $prepared, array_merge( $keys, $tree ) );
		if ( null !== $held ) {
			return $held;
		}
		foreach ( $keys as $key ) {
			$key = (string) $key;
			if ( self::post_right( $key ) ) {
				continue;
			}
			if ( is_array( $current ) ) {
				$may = self::meta_right( (int) $live_id, $key, self::targets( $prepared, $key ), self::meta_values( $current, $key ), ! empty( $prepared['proven'] ), $prepared['acf'][ $key ] ?? null );
				if ( true !== $may ) {
					/* translators: 1: meta key, 2: the capability of WordPress refused (edit_post_meta, …). */
					return self::locked( self::meta_lock( (int) $live_id, $key, $may ), sprintf( __( 'Meta key %1$s of the post on this site: %2$s refused.', 'alphabridge-mcp' ), $key, $may ), self::field_facts( $key, array() ) );
				}
			}
			if ( null !== AB_MCP_Builders::markup_meta_refusal( $key ) ) {
				/* translators: %s: meta key. */
				$what = sprintf( __( 'This account may not write the page-builder meta key %s on this site (unfiltered_html).', 'alphabridge-mcp' ), $key );
				// A page of Elementor stays, also where a field is only taken away; the click goes on.
				return 0 === strpos( $key, AB_MCP_Sync_Elementor::PREFIX ) ? self::locked( 'post:builder_right', $what ) : self::rights( $what );
			}
		}
		// A page a visitor sees through its tree: Elementor runs here and has
		// every element of it.
		$used = AB_MCP_Sync_Elementor::used( AB_MCP_Sync_Elementor::rows_of( $prepared['meta'] ) );
		$why  = array() === $used ? null : AB_MCP_Sync_Elementor::missing_here( $used );
		if ( null !== $why ) {
			return self::elementor_lock( ...$why );
		}
		// The featured image (decision 28): set_post_thumbnail() keeps the id
		// only where it is an attachment WordPress shows as an image, and
		// removes the featured image otherwise; so the attachment the pair
		// names has to be one.
		if ( in_array( '_thumbnail_id', $keys, true ) && isset( $prepared['meta']['_thumbnail_id'][0] ) && empty( $prepared['thumbnail_pending'] ) ) {
			$image = (int) $prepared['meta']['_thumbnail_id'][0];
			$shows = self::shows_image( $image );
			if ( null === $shows ) {
				return self::unread( sprintf( 'The attachment %d of this site could not be read.', $image ) );
			}
			if ( ! $shows ) {
				/* translators: %d: attachment ID. */
				return self::locked( 'post:thumbnail', sprintf( __( 'The attachment %d of this site the featured image names is no image WordPress shows.', 'alphabridge-mcp' ), $image ) );
			}
		}
		// Every written value through sanitize_meta() as update_metadata()
		// runs it (decision 17, the sanitizers ahead), compared by the bytes
		// WordPress would store (db_form()): a sanitizer that gives the same
		// bytes as another type (absint(): 5 for '5') changes nothing
		// (branch 9, Codex round 1, B3).
		foreach ( $keys as $key ) {
			foreach ( isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array() as $value ) {
				if ( self::db_form( sanitize_meta( (string) $key, $value, 'post', $type ) ) !== self::stored_form( $value ) ) {
					/* translators: %s: meta key. */
					return self::locked( 'post:sanitizer', sprintf( __( 'Meta key %s (sanitize_meta() changes its value).', 'alphabridge-mcp' ), $key ) );
				}
			}
		}
		// The template the theme of this site offers for the type (B7): as
		// wp_insert_post() checks page_template (WP_Theme::get_page_templates());
		// one it does not offer would be stored as default. A custom template
		// of a block theme the same run creates first is pending (branch 9b;
		// the boundary asks it with the template made).
		if ( isset( $prepared['postarr']['page_template'] ) && 'default' !== $prepared['postarr']['page_template'] && empty( $prepared['template_pending'] ) ) {
			$offered = AB_MCP_Sync_Rows::heard( static fn() => self::template_offered( (string) $prepared['postarr']['page_template'], $type ), $unread );
			if ( ! $offered && $unread ) {
				return self::unread( 'The templates of the theme of this site could not be read.' );
			}
			if ( ! $offered ) {
				/* translators: 1: page template, 2: post type. */
				return self::locked( 'post:page_template', sprintf( __( 'The template %1$s for a %2$s.', 'alphabridge-mcp' ), $prepared['postarr']['page_template'], $type ) );
			}
		}
		// The right to set the terms of every taxonomy the step touches
		// (decision 28; GitHub Codex round 2 of branch 8, P2): the taxonomies
		// of the target and those only the post of this site carries, which
		// the step clears (write_terms() with no term); for each the right
		// of the taxonomy to assign its terms, assign_term for every term by
		// its id or by the id its slug names here (post_format), and the
		// right to make a term for a slug this site has no term of (term_right()).
		$taxonomies = array_keys( $prepared['terms'] );
		foreach ( is_array( $current ) ? $current['terms'] : array() as $term ) {
			$taxonomies[] = (string) $term['taxonomy'];
		}
		foreach ( array_unique( $taxonomies ) as $taxonomy ) {
			// Of an entry of a type of its own also one that is none of its type here: nobody would see it there.
			if ( ! taxonomy_exists( $taxonomy ) || ( AB_MCP_Sync_Types::goes( $type ) && ! empty( $prepared['terms'][ $taxonomy ] ) && AB_MCP_Sync_Types::terms( $taxonomy ) && ! is_object_in_taxonomy( $type, $taxonomy ) ) ) {
				/* translators: %s: a taxonomy. */
				return self::locked( 'post:taxonomy_rule', sprintf( __( 'The taxonomy %s is not registered on this site.', 'alphabridge-mcp' ), $taxonomy ) );
			}
			$may = self::term_right( $taxonomy, isset( $prepared['terms'][ $taxonomy ] ) ? $prepared['terms'][ $taxonomy ] : array() );
			if ( true !== $may ) {
				return self::rights( $may );
			}
		}
		// A meta key the step writes or removes whose rows the database holds
		// under another spelling as well (Foo and foo: the collation of
		// postmeta compares keys without regard to letter case, and
		// update_metadata() and delete_metadata() write with WHERE meta_key =
		// …, so a write of one would change the other; the same holds for
		// _wp_page_template, which the row writes through update_post_meta()):
		// locked before anything is written. The rows every spelling comes
		// back with are those AB_MCP_Undo_Meta::rows() reads, as the undo asks
		// them for the other meta writers (spelling_refusal(), which refuses
		// by the rights of the other key; here any other spelling locks, since
		// the journal and the way back tell keys byte for byte; GitHub Codex
		// round 6 on free#137, P2).
		if ( null !== $live_id ) {
			$spelled = $keys;
			if ( isset( $prepared['postarr']['page_template'] ) ) {
				$spelled[] = '_wp_page_template';
			}
			$refusal = self::spelling_refusal( (int) $live_id, $spelled );
			if ( null !== $refusal ) {
				return $refusal;
			}
		}
		// A relationship of the post here with a term_order other than 0 (a
		// plugin that sorts the terms): wp_set_object_terms() makes every
		// relationship anew with the order 0, forward and on the way back, so
		// the way back could not give the order back. Locked before anything
		// is written (GitHub Codex round 5 on free#137, P2); with every order
		// 0, as the core writes it, nothing changes.
		foreach ( is_array( $current ) ? $current['terms'] : array() as $term ) {
			if ( 0 !== (int) $term['term_order'] ) {
				/* translators: 1: term slug, 2: taxonomy, 3: the number term_order holds. */
				return self::locked( 'post:term_order', sprintf( __( 'The term %1$s of %2$s on the post of this site carries the term_order %3$d.', 'alphabridge-mcp' ), (string) $term['slug'], (string) $term['taxonomy'], (int) $term['term_order'] ) );
			}
		}
		// The status WordPress would store, from the very data handed over
		// (decision 17; AB_MCP_Tools_Content::saved_status()).
		$gmt   = $prepared['columns']['post_date_gmt'];
		$saved = AB_MCP_Tools_Content::saved_status( $type, $status, $gmt, (int) $now );
		if ( $saved !== $status ) {
			/* translators: 1: the post status WordPress would store, 2: the post status of the staging site, 3: a date (UTC). */
			return self::locked( 'post:status_date', sprintf( __( 'WordPress would store %1$s for the status %2$s dated %3$s UTC.', 'alphabridge-mcp' ), $saved, $status, $gmt ) );
		}
		$refusal = AB_MCP_Tools_Content::status_date_refusal( $type, null === $live ? null : $live['post_status'], $status, $gmt, true, (int) $now );
		if ( '' !== $refusal ) {
			/* translators: 1: a post status, 2: a date (UTC), 3: why WordPress refuses it, as the code names it (would_publish, too_close, …). */
			return self::locked( 'post:status_date', sprintf( __( 'The status %1$s dated %2$s UTC is refused: %3$s.', 'alphabridge-mcp' ), $status, $gmt, $refusal ) );
		}
		// The home page and the posts page of this site stay published as long
		// as they are that: visitors would find nothing there. Asked in the
		// check, under the lock of the step and right before the row is written.
		if ( null !== $live && 'publish' === $live['post_status'] && 'publish' !== $status ) {
			$places = AB_MCP_Sync_Out::places( true );
			if ( null === $places ) {
				return self::unread( 'Whether it is the home page or the posts page of this site (page_on_front, page_for_posts) could not be read.' );
			}
			if ( isset( $places[ (int) $live_id ] ) ) {
				/* translators: 1: page ID, 2: a post status (draft, private, …). */
				$what = sprintf( __( 'The page %1$d would be stored as %2$s.', 'alphabridge-mcp' ), (int) $live_id, $status );
				return self::locked( 'post:home', $what, array( 'home' => $places[ (int) $live_id ], 'id' => (string) $live_id ) );
			}
		}
		// A page of the top level that would be published or scheduled while
		// a menu adds pages by itself (decision 21): the choice «as draft».
		// A page whose parent the run creates before it is not of the top
		// level (pending; the boundary checks it with the parent mapped). Nor
		// one published here that stays published: the automatic returns where
		// the status before was publish (_wp_auto_add_pages_to_menu(),
		// wp-includes/nav-menu.php), so no menu changes.
		$top   = 0 === (int) $prepared['postarr']['post_parent'] && empty( $prepared['pending'] );
		$stays = 'publish' === $status && null !== $live && 'publish' === $live['post_status'];
		if ( 'page' === $type && $top && ! $stays && in_array( $status, array( 'publish', 'future' ), true ) ) {
			$adds = self::menu_adds();
			if ( null === $adds ) {
				return self::unread( 'Whether a menu of this site adds new pages by itself (the option nav_menu_options) could not be read.' );
			}
			if ( $adds ) {
				/* translators: %s: a post status. */
				return self::locked( 'post:menu_automatic', sprintf( __( 'The page would be %s at the top level.', 'alphabridge-mcp' ), $status ) );
			}
		}
		// The slug (branch 9): what WordPress would store for it, as
		// wp_insert_post() makes it (slug_refusal()); with a pending parent
		// nothing is under it yet, the boundary checks it with the parent
		// mapped.
		if ( empty( $prepared['pending'] ) ) {
			$refusal = self::slug_refusal( $prepared, $live_id, is_array( $live ) ? (string) $live['post_name'] : null );
			if ( null !== $refusal ) {
				return $refusal;
			}
		}
		// The sanitizers ahead (decision 17): the fields through
		// sanitize_post() as wp_insert_post() runs it, in the rights of this
		// account (kses without unfiltered_html), compared slashed.
		$field = self::row_changes( $prepared['postarr'], $type );
		// Without unfiltered_html also each text a field of ACF would get, of
		// whatever type, as the content of the post: ACF puts it through kses
		// as its own forms save, and the exception to its no is none to that.
		foreach ( null !== $field || current_user_can( 'unfiltered_html' ) ? array() : $keys as $key ) {
			$texts = isset( $prepared['acf'][ $key ] ) ? array( $prepared['meta'][ $key ] ?? array() ) : array();
			array_walk_recursive(
				$texts,
				static function ( $text ) use ( &$field, $key, $type ) {
					$field = $field ?? ( is_string( $text ) && null !== self::sanitizer_changes( array( 'post_content' => $text ), array( 'post_content' ), $type ) ? 'meta:' . $key : null );
				}
			);
		}
		if ( null !== $field ) {
			/* translators: %s: a column of the table posts. */
			return self::locked( 'post:sanitizer', sprintf( __( 'Field %s.', 'alphabridge-mcp' ), $field ) );
		}
		return true;
	}

	/**
	 * The first field of the row of a post WordPress would change as it saves
	 * it with the rights of this account: asked of what a step writes
	 * (precheck()) and of what the way back takes out of the trash
	 * (AB_MCP_Sync_Out::back()).
	 *
	 * @param array  $row  The columns of the post, not slashed.
	 * @param string $type Post type.
	 * @return string|null
	 */
	public static function row_changes( array $row, $type ) {
		$fields = array( 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered', 'comment_status', 'ping_status', 'post_mime_type' );
		return self::sanitizer_changes( array_intersect_key( $row, array_flip( array_merge( $fields, array( 'post_name' ) ) ) ), $fields, $type );
	}

	/**
	 * The first of these fields of a post whose value WordPress would change
	 * as it saves it with the rights of this account (precheck()).
	 *
	 * @param array    $data   The fields of a post, not slashed.
	 * @param string[] $fields Those asked for.
	 * @param string   $type   Post type.
	 * @return string|null
	 */
	private static function sanitizer_changes( array $data, array $fields, $type ) {
		$slashed   = wp_slash( $data );
		$sanitized = (array) sanitize_post( $slashed + array( 'post_type' => $type ), 'db' );
		foreach ( $fields as $field ) {
			if ( ! isset( $sanitized[ $field ] ) || (string) $sanitized[ $field ] !== (string) $slashed[ $field ] ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * A meta key the step writes or removes whose rows the database holds
	 * under another spelling as well (Foo and foo, precheck()), as a
	 * refusal, or null; for the kind attachment as well (branch 10).
	 *
	 * @param int      $live_id The post here.
	 * @param string[] $keys    The keys the step writes or removes.
	 * @return WP_Error|null
	 */
	public static function spelling_refusal( $live_id, array $keys ) {
		foreach ( array_unique( array_map( 'strval', $keys ) ) as $key ) {
			$rows = AB_MCP_Undo_Meta::rows( 'post', (int) $live_id, (string) $key );
			if ( null === $rows ) {
				/* translators: %s: meta key. */
				return new WP_Error( 'ab_mcp_sync_rows_unread', sprintf( __( 'The meta rows of the key %s of the post could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $key ) );
			}
			foreach ( $rows as $row ) {
				if ( $row['key'] !== (string) $key ) {
					/* translators: 1: meta key, 2: another meta key. */
					return self::locked( 'post:meta_spelling', sprintf( __( 'The keys %1$s and %2$s of the post on this site are one key to the database (its collation compares them alike), and a write of one would change the other.', 'alphabridge-mcp' ), (string) $key, (string) $row['key'] ) );
				}
			}
		}
		return null;
	}

	/**
	 * Whether this account may set the terms of a taxonomy on a post to
	 * exactly these keys (decision 28; GitHub Codex round 2 of branch 8,
	 * P2): the right of the taxonomy to assign its terms (its cap
	 * assign_terms) for the set, also where the set is emptied; for every
	 * term assign_term through map_meta_cap, by its id, or by the id of the
	 * term its slug names on this site (post_format, IDENTITY_TAXONOMIES);
	 * for a slug this site has no term of, the right of the taxonomy to make
	 * one (its cap edit_terms), as wp_set_object_terms() makes it (B6). True,
	 * or what the account may not do, for the refusal. The forward check
	 * (precheck()) and the way back (restore_right()) ask the same.
	 *
	 * @param string $taxonomy Taxonomy, registered on this site.
	 * @param array  $keys     Term ids, or the slugs of an identity taxonomy (target_of(), term_keys()).
	 * @return true|string
	 */
	public static function term_right( $taxonomy, array $keys ) {
		$taxonomy = (string) $taxonomy;
		$object   = get_taxonomy( $taxonomy );
		if ( ! is_object( $object ) || ! isset( $object->cap->assign_terms, $object->cap->edit_terms ) ) {
			/* translators: %s: a taxonomy. */
			return sprintf( __( 'This account may not assign the terms of %s on this site (the taxonomy is not registered on this site, or names no right to assign its terms).', 'alphabridge-mcp' ), $taxonomy );
		}
		if ( ! current_user_can( (string) $object->cap->assign_terms ) ) {
			/* translators: 1: a taxonomy, 2: a capability of WordPress. */
			return sprintf( __( 'This account may not assign the terms of %1$s on this site (%2$s).', 'alphabridge-mcp' ), $taxonomy, (string) $object->cap->assign_terms );
		}
		foreach ( self::target_term_keys( $taxonomy, $keys ) as $key ) {
			if ( is_int( $key ) ) {
				$id = $key;
			} else {
				$found = get_term_by( 'slug', (string) $key, $taxonomy );
				if ( ! is_object( $found ) || ! isset( $found->term_id ) ) {
					if ( ! current_user_can( (string) $object->cap->edit_terms ) ) {
						/* translators: 1: term slug, 2: taxonomy, 3: a capability of WordPress. */
						return sprintf( __( 'This account may not make the term %1$s of %2$s on this site, which has no term of it yet (%3$s).', 'alphabridge-mcp' ), (string) $key, $taxonomy, (string) $object->cap->edit_terms );
					}
					continue;
				}
				$id = (int) $found->term_id;
			}
			if ( ! current_user_can( 'assign_term', $id ) ) {
				/* translators: 1: term ID, 2: taxonomy. */
				return sprintf( __( 'This account may not assign the term %1$d of %2$s on this site (assign_term).', 'alphabridge-mcp' ), $id, $taxonomy );
			}
		}
		return true;
	}

	/**
	 * Whether this account may put a part back as the way back writes it:
	 * the rights the forward write asks (precheck(); decision 28), asked
	 * again at the object right before the part goes back (GitHub Codex
	 * round 2 of branch 8, P2: the way back checked the owner of the run,
	 * never the rights at the object, and wp_update_post(), the raw SQL of
	 * restore_meta() and wp_set_object_terms() ask none). Every part is the
	 * post's: edit_post first, whatever the part (assign_term and the meta
	 * rights ask nothing of the post itself; Codex round 18 of branch 8: an
	 * account without edit_post put the terms back). Then the row:
	 * publish_posts where the backed-up status is publish, future or private
	 * and the row holds another now; edit_others_posts where the backed-up
	 * author is another account. A meta key: nothing more for the core key
	 * the row writes (_wp_page_template; CORE_META); a key of a page builder
	 * unfiltered_html (AB_MCP_Builders::markup_meta_refusal(), as forward);
	 * none for a key named like a credential by the rules of now (B9);
	 * else edit_post_meta where rows are written over (both sides hold
	 * rows), add_post_meta where the backup holds more rows than the post
	 * now, delete_post_meta where it holds fewer, each through map_meta_cap.
	 * The terms of a taxonomy:
	 * term_right() for the backed-up keys. True, or what the account may
	 * not do, as a whole sentence («This account may not …»). Before any
	 * right, the types (type_refusal(); Z2): a post type of the backup or of
	 * the post as read right before the part's turn that the class the core
	 * asks does not write puts no part back, nor a backup without its type
	 * or a row read without one (no row read: not asked); the answer is the
	 * sentence of the types.
	 *
	 * @param string $part    Part (row, meta:<key>, terms:<taxonomy>).
	 * @param int    $live_id Post.
	 * @param array  $backup  current() of the backup.
	 * @param array  $now     current() as read right before the part's turn; acf and acf_was, where the journal of the step holds them (AB_MCP_Sync_Engine::aimed()).
	 * @return true|string
	 */
	public static function restore_right( $part, $live_id, array $backup, array $now ) {
		$part    = (string) $part;
		$id      = (int) $live_id;
		$foreign = self::type_refusal( array( $backup['row']['post_type'] ?? null ), array( isset( $now['row'] ) ? ( $now['row']['post_type'] ?? false ) : null ) );
		if ( null !== $foreign ) {
			return $foreign;
		}
		if ( in_array( $part, array( self::ROW_DRAFT, self::STATUS ), true ) ) {
			// Parts of a new post, which never goes back part by part.
			return __( 'A part of a name this version does not know: left as it is, check the object by hand.', 'alphabridge-mcp' );
		}
		if ( ! self::may( (string) ( $backup['row']['post_type'] ?? '' ), 'edit_post', $id ) ) {
			return 'row' === $part
				/* translators: %d: post ID. */
				? sprintf( __( 'This account may not edit the post %d on this site (edit_post).', 'alphabridge-mcp' ), $id )
				/* translators: 1: post ID, 2: the part, as the journal names it (meta:…, terms:…). */
				: sprintf( __( 'This account may not edit the post %1$d on this site (edit_post, for the part %2$s).', 'alphabridge-mcp' ), $id, $part );
		}
		if ( 'row' === $part ) {
			$type = isset( $backup['row']['post_type'] ) ? (string) $backup['row']['post_type'] : '';
			$pto  = get_post_type_object( $type );
			if ( ! is_object( $pto ) || ! isset( $pto->cap ) ) {
				/* translators: %s: a post type. */
				return sprintf( __( 'This account may not write a %s on this site (the post type is not registered on this site).', 'alphabridge-mcp' ), $type );
			}
			$status = isset( $backup['row']['post_status'] ) ? (string) $backup['row']['post_status'] : '';
			if ( 'trash' === $status && ! self::may( $type, 'delete_post', $id ) ) {
				return __( 'This account may not delete it (delete_post), so it is not laid into the trash. Ask an account that may delete it to lay it into the trash in wp-admin.', 'alphabridge-mcp' );
			}
			if ( in_array( $status, array( 'publish', 'future', 'private' ), true ) && ( ! isset( $now['row']['post_status'] ) || (string) $now['row']['post_status'] !== $status ) && ! self::may( $type, 'publish_posts', $id ) ) {
				/* translators: 1: post type, 2: a capability of WordPress. */
				return sprintf( __( 'This account may not publish a %1$s on this site (%2$s).', 'alphabridge-mcp' ), $type, (string) $pto->cap->publish_posts );
			}
			if ( isset( $backup['row']['post_author'] ) && (int) $backup['row']['post_author'] !== (int) get_current_user_id() && ! self::may( $type, 'edit_others_posts', $id ) ) {
				/* translators: 1: post type, 2: a capability of WordPress. */
				return sprintf( __( 'This account may not write a %1$s of another author on this site (%2$s).', 'alphabridge-mcp' ), $type, (string) $pto->cap->edit_others_posts );
			}
			return true;
		}
		if ( 0 === strpos( $part, 'meta:' ) ) {
			$key = substr( $part, 5 );
			if ( self::post_right( $key ) ) {
				// The core key the row writes, and a key of a subclass whose
				// right is the post's, go with edit_post, asked above.
				return true;
			}
			// Its name counts as the name of a credential by the rules of now
			// (B9), though not as the run wrote it: never written, on this way
			// either.
			if ( AB_MCP_Sync_Credentials::names_credential( $key, AB_MCP_Redactor::extra_keys() ) ) {
				/* translators: %s: the part, as the journal names it. */
				return sprintf( __( 'The part %s is of a name this version does not write. Check the object in wp-admin.', 'alphabridge-mcp' ), $part );
			}
			// A key of a page builder needs unfiltered_html besides, as the
			// forward write asks it (precheck()) and the free undo of meta
			// (AB_MCP_Undo_Meta): the account may have lost it since the run
			// wrote (DISALLOW_UNFILTERED_HTML; GitHub Codex round 1 on
			// free#138, P2), and restore_meta() writes raw.
			if ( null !== AB_MCP_Builders::markup_meta_refusal( $key ) ) {
				/* translators: %s: meta key. */
				return sprintf( __( 'This account may not write the page-builder meta key %s of the post on this site (unfiltered_html).', 'alphabridge-mcp' ), $key );
			}
			$was = count( self::meta_values( $backup, $key ) );
			$has = count( self::meta_values( $now, $key ) );
			// What went live as a field of ACF goes back as one, also where its field group is gone by now.
			$acf = AB_MCP_Sync_Acf::back( $now, $key, self::meta_values( $backup, '_' . $key )[0] ?? null );
			if ( $was > 0 && $has > 0 && true !== self::ops_right( 'post', $id, $key, array( 'edit' ), $acf ) ) {
				/* translators: %s: meta key. */
				return sprintf( __( 'This account may not edit the meta key %s of the post on this site (edit_post_meta).', 'alphabridge-mcp' ), $key );
			}
			if ( $was > $has && true !== self::ops_right( 'post', $id, $key, array( 'add' ), $acf ) ) {
				/* translators: %s: meta key. */
				return sprintf( __( 'This account may not add the meta key %s to the post on this site (add_post_meta).', 'alphabridge-mcp' ), $key );
			}
			if ( $has > $was && true !== self::ops_right( 'post', $id, $key, array( 'delete' ), $acf ) ) {
				/* translators: %s: meta key. */
				return sprintf( __( 'This account may not remove the meta key %s of the post on this site (delete_post_meta).', 'alphabridge-mcp' ), $key );
			}
			return true;
		}
		$taxonomy = substr( $part, 6 );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			/* translators: %s: a taxonomy. */
			return sprintf( __( 'This account may not assign the terms of %s on this site (the taxonomy is not registered on this site).', 'alphabridge-mcp' ), $taxonomy );
		}
		return self::term_right( $taxonomy, self::term_keys( $backup, $taxonomy ) );
	}

	/**
	 * Whether the post here is one this version writes as it is: its
	 * canonical form carries no lock, and no term of a taxonomy outside the
	 * rule, which would stay and make the written object differ from the
	 * target (fail closed). Its meta is the field rule's (precheck()).
	 *
	 * @param int   $live_id Post.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return true|WP_Error
	 */
	public static function live_rule( $live_id, array $source ) {
		$current = self::current( $live_id );
		if ( is_wp_error( $current ) || null === $current ) {
			return is_wp_error( $current ) ? $current : true;
		}
		// What the canonical form of the post here found (a page builder, a
		// value it cannot read, a credential in a field; branch 9): the report
		// holds the entry back on this side, the boundary checks it again.
		$held = self::read_lock( self::live_read( (int) $live_id, $source ), __( 'The object is the post of this site.', 'alphabridge-mcp' ) );
		if ( null !== $held ) {
			return $held;
		}
		foreach ( $current['terms'] as $term ) {
			if ( ! in_array( $term['taxonomy'], static::taxonomies(), true ) ) {
				/* translators: %s: a taxonomy. */
				return self::locked( 'post:taxonomy_rule', sprintf( __( 'Taxonomy %s of the post on this site.', 'alphabridge-mcp' ), $term['taxonomy'] ) );
			}
		}
		return true;
	}

	/**
	 * The parts of the journal of a step (decision 17, step 6, written
	 * ahead): the row, each meta key whose values differ between the target
	 * and this site (every key of the target for a new post), each taxonomy
	 * of the target and of this site, each with its way, its hash before (the
	 * backup) and its target. A new post or page that is published last
	 * (draft_first()) has its status as a part of its own, the last. The row
	 * is the first, but where a post here comes to show the tree of Elementor
	 * (AB_MCP_Sync_Elementor::in_order()).
	 *
	 * @param array      $prepared target_of().
	 * @param array|null $current  current() of the post here; null for a new one.
	 * @return array[] part, way, before, target.
	 */
	public static function journal_parts( array $prepared, $current ) {
		// The meta keys whose values differ (decision 28: a key equal on both
		// sides is no part and stays untouched; branch 9); every taxonomy of
		// the target and of this site, which the step sets or clears.
		$keys  = is_array( $current ) ? self::differing( $prepared, $current ) : array_keys( $prepared['meta'] );
		$taxes = array_keys( $prepared['terms'] );
		if ( is_array( $current ) ) {
			foreach ( $current['terms'] as $term ) {
				$taxes[] = $term['taxonomy'];
			}
		}
		$keys   = array_values( array_unique( $keys ) );
		$taxes  = array_values( array_unique( $taxes ) );
		$hashes = self::hashes( $current, $keys, $taxes );
		$last   = self::draft_first( $prepared, $current );
		$taxes  = isset( $prepared[ self::ADDRESS ] ) ? array() : $taxes;
		$out    = array(
			array(
				'part'   => $last ? self::ROW_DRAFT : 'row',
				'way'    => self::WAY_ROW,
				'before' => $hashes['row'],
				'target' => $last ? self::draft_hash( $prepared['columns'] ) : self::row_hash( $prepared['columns'] ),
			),
		);
		foreach ( $keys as $key ) {
			$stored = array();
			foreach ( isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array() as $value ) {
				$stored[] = self::stored_form( $value );
			}
			$out[] = array(
				'part'   => 'meta:' . $key,
				'way'    => self::WAY_META,
				'before' => $hashes[ 'meta:' . $key ],
				'target' => self::meta_hash( $stored ),
			);
		}
		foreach ( $taxes as $taxonomy ) {
			$out[] = array(
				'part'   => 'terms:' . $taxonomy,
				'way'    => self::WAY_TERMS,
				'before' => $hashes[ 'terms:' . $taxonomy ],
				'target' => self::terms_hash( isset( $prepared['terms'][ $taxonomy ] ) ? self::target_term_keys( $taxonomy, $prepared['terms'][ $taxonomy ] ) : array() ),
			);
		}
		if ( $last ) {
			$out[] = array(
				'part'   => self::STATUS,
				'way'    => self::WAY_ROW,
				'before' => null,
				'target' => self::status_hash( $prepared['columns'], AB_MCP_Sync_Forms::WPFORMS === $prepared['type'] ),
			);
		}
		return is_array( $current ) ? AB_MCP_Sync_Elementor::in_order( $out, $current['meta'], AB_MCP_Sync_Elementor::rows_of( $prepared['meta'] ) ) : $out;
	}

	/**
	 * Whether the step makes a draft and publishes (or schedules) it only as
	 * its last part, once every other part reads as its target: a new post or
	 * page, or an entry taken like one (like_a_page(), never another type of a
	 * subclass), whose target is publish or future. Until then no visitor sees it. So is a new form of
	 * WPForms, whatever its target, since its content names its own number, which
	 * it only has once its row is there: the one call that publishes it writes
	 * that number with it (STATUS), so no visitor ever sees it with another.
	 *
	 * @param array      $prepared target_of().
	 * @param array|null $current  current() of the post here; null for a new one.
	 * @return bool
	 */
	public static function draft_first( array $prepared, $current ) {
		$type = $prepared['type'] ?? '';
		return ! is_array( $current ) && ( AB_MCP_Sync_Forms::WPFORMS === $type || ( in_array( $prepared['status'] ?? '', array( 'publish', 'future' ), true ) && self::like_a_page( $type ) ) );
	}

	/**
	 * The target of such a post while it is a draft (draft_first()): all of
	 * it but its status. Its UTC date is the one the target has, which
	 * WordPress would else leave out of a draft.
	 *
	 * @param array $prepared target_of().
	 * @return array
	 */
	public static function draft_of( array $prepared ) {
		$prepared['status']                            = 'draft';
		$prepared['postarr']['post_status']            = 'draft';
		$prepared['postarr']['post_date_gmt']          = $prepared['columns']['post_date_gmt'];
		$prepared['columns']['post_status']            = 'draft';
		$prepared['target_form']['row']['post_status'] = 'draft';
		$prepared['target_hash']                       = AB_MCP_Sync_Canon::hash( $prepared['target_form'] );
		return $prepared;
	}

	/**
	 * Make the draft of such a post (draft_of()): write_row(), its status
	 * held at draft to the last filter of the row (wp_insert_post_data), so
	 * that none of this site publishes it before the rest of it is there.
	 * Only for the row of this one call, known by the data it was given;
	 * a post a plugin makes meanwhile is its own.
	 *
	 * @param array $draft draft_of().
	 * @return int|WP_Error The id of the post written.
	 */
	public static function write_draft( array $draft ) {
		$given = wp_slash( $draft['postarr'] );
		$hold  = static function ( $data, $sent = null, $raw = null ) use ( $given ) {
			return is_array( $data ) && $raw === $given ? array( 'post_status' => 'draft' ) + $data : $data;
		};
		add_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX, 3 );
		try {
			return static::write_row( $draft, null );
		} finally {
			remove_filter( 'wp_insert_post_data', $hold, PHP_INT_MAX );
		}
	}

	/**
	 * Whether a part is written by the row call, with no call of its own: the
	 * template through page_template (decision 17, B7), where the target has
	 * one; its removal goes through the meta API.
	 *
	 * @param array  $prepared target_of().
	 * @param string $name     The name of the part.
	 * @return bool
	 */
	public static function through_row( array $prepared, $name ) {
		return 'meta:_wp_page_template' === (string) $name && isset( $prepared['meta']['_wp_page_template'] ) && array() !== $prepared['meta']['_wp_page_template'];
	}

	/**
	 * The keys whose values differ between the target and the post here,
	 * sorted: those a step writes (decision 28). Never a key the comparison
	 * leaves out (AB_MCP_Sync_Exclusions, group B) or whose name is the name
	 * of a credential (B9: never packed, never compared, never written).
	 *
	 * @param array $prepared target_of().
	 * @param array $current  current().
	 * @return string[]
	 */
	public static function differing( array $prepared, array $current ) {
		$keys = array_map( 'strval', array_keys( $prepared['meta'] ) );
		foreach ( $current['meta'] as $row ) {
			$keys[] = (string) $row['key'];
		}
		$out   = array();
		$extra = AB_MCP_Redactor::extra_keys();
		foreach ( array_unique( $keys ) as $key ) {
			if ( AB_MCP_Sync_Exclusions::post_meta( $key ) || AB_MCP_Sync_Credentials::names_credential( $key, $extra ) || in_array( $key, $prepared['site'] ?? array(), true ) ) {
				continue;
			}
			if ( self::targets( $prepared, $key ) !== self::meta_values( $current, $key ) ) {
				$out[] = $key;
			}
		}
		sort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The values of a key of the target as the metadata API stores them.
	 *
	 * @param array  $prepared target_of().
	 * @param string $key      Key.
	 * @return string[]
	 */
	public static function targets( array $prepared, $key ) {
		$out = array();
		foreach ( isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array() as $value ) {
			$out[] = self::stored_form( $value );
		}
		return $out;
	}

	/**
	 * The right to bring the rows of a key from these values to those, at
	 * the post, through map_meta_cap (decision 28): the right of every
	 * operation write_meta() makes for it (meta_ops()), no other. To remove a
	 * key only this site has, without the proof that it was taken away on the
	 * staging site (keeping()), WordPress itself has to say yes: the right at
	 * the post is not enough then (ops_right()). A field the staging site may
	 * leave out as a counter of page views (AB_MCP_Sync_Exclusions::VIEWS) is
	 * never removed, by no writer: one that does not keep it is refused.
	 *
	 * @param int      $live_id Post.
	 * @param string   $key     Key.
	 * @param string[] $to      The values to store.
	 * @param string[] $from    The values stored now.
	 * @param bool     $proven  Whether it is proven that the staging site gave the key up (keeping()).
	 * @param array|null $field The field of ACF the key is the value of (AB_MCP_Sync_Acf::fields()), or null.
	 * @return true|string The first capability refused (ops_right()).
	 */
	public static function meta_right( $live_id, $key, array $to, array $from, $proven = false, $field = null ) {
		if ( array() === $to && array() !== $from && ( in_array( (string) $key, AB_MCP_Sync_Exclusions::VIEWS, true ) || ( ! $proven && AB_MCP_Meta_Right::YES !== AB_MCP_Meta_Right::ask( (int) $live_id, (string) $key, 'delete' ) ) ) ) {
			return 'delete_post_meta';
		}
		return self::ops_right( 'post', $live_id, $key, self::meta_ops( $to, $from ), AB_MCP_Sync_Acf::goes( $field, $to ) ? $field[0] : '' );
	}

	/**
	 * The lock of a key whose right the site refuses (meta_right()):
	 * *:meta_refused where a rule, a filter or an explicit no refuses it
	 * (AB_MCP_Meta_Right::NO; the right to the post itself was asked before),
	 * so that the person is told so (AB_MCP_Transfer_Held::text());
	 * *:meta_without_rule for anything else, as the right of Rank Math the
	 * account does not have.
	 *
	 * @param int    $live_id Post.
	 * @param string $key     Key.
	 * @param string $cap     The capability refused, as meta_right() names it.
	 * @return string The key of the lock.
	 */
	public static function meta_lock( $live_id, $key, $cap ) {
		return 1 === preg_match( '/^(add|delete|edit)_post_meta\z/', (string) $cap, $op ) && AB_MCP_Meta_Right::NO === AB_MCP_Meta_Right::ask( (int) $live_id, (string) $key, $op[1] )
			? '*:meta_refused' : '*:meta_without_rule';
	}

	/**
	 * The operations write_meta() makes to bring the rows of a key from
	 * these values to those, the one place that says them, for the write
	 * and for its rights (branch 9, Codex round 1, A2: the rights were asked
	 * by the net count of the rows, while a key of several rows is removed
	 * whole and added anew; a rule that gave edit but refused add and
	 * delete let two other values of two rows through): edit where one row
	 * stays one row (update_metadata()); else delete where rows are there
	 * (delete_metadata(), every row of the key) and add where values are to
	 * be stored (add_metadata(), each).
	 *
	 * @param array    $to   The values to store.
	 * @param string[] $from The values stored now.
	 * @return string[] Of edit, delete, add.
	 */
	public static function meta_ops( array $to, array $from ) {
		if ( 1 === count( $to ) && 1 === count( $from ) ) {
			return array( 'edit' );
		}
		$ops = array();
		if ( array() !== $from ) {
			$ops[] = 'delete';
		}
		if ( array() !== $to ) {
			$ops[] = 'add';
		}
		return $ops;
	}

	/**
	 * The operations restore_meta() makes to put the rows of a key back,
	 * row by row: edit where both sides hold rows (a row written back in
	 * place), add where the backup holds more rows than the object now (a
	 * row the step removed, inserted), delete where it holds fewer (a row
	 * the step added, removed).
	 *
	 * @param string[] $backup The values of the backup.
	 * @param string[] $now    The values stored now.
	 * @return string[] Of edit, add, delete.
	 */
	public static function restore_ops( array $backup, array $now ) {
		$ops = array();
		if ( array() !== $backup && array() !== $now ) {
			$ops[] = 'edit';
		}
		if ( count( $backup ) > count( $now ) ) {
			$ops[] = 'add';
		}
		if ( count( $backup ) < count( $now ) ) {
			$ops[] = 'delete';
		}
		return $ops;
	}

	/**
	 * Whether the account may make each of these operations on a key at the
	 * object, through map_meta_cap ({op}_{type}_meta, with the key). A key
	 * of a post WordPress refuses only by its default for protected keys,
	 * with no rule of anyone (AB_MCP_Meta_Right::UNRULED), goes with the
	 * right at the post, by the click and by the AI alike; any rule and any
	 * explicit no wins (NO). For its own keys Rank Math has a right, which is
	 * asked besides (rank_math_right()). A key of a term as WordPress says.
	 * The no of Advanced Custom Fields alone to the value of one of its
	 * fields does not hold a person at the click (AB_MCP_Sync_Acf_Right).
	 *
	 * @param string   $type    The meta type: post, or term.
	 * @param int      $live_id The object.
	 * @param string   $key     Key.
	 * @param string[] $ops     Of edit, add, delete.
	 * @param string   $acf     The key of the field of ACF (field_…) whose value the key is, read by the caller; '' for none.
	 * @return true|string The first capability refused (its name, a machine
	 *                     value: the callers write «<cap> refused» into their
	 *                     own whole sentence).
	 */
	public static function ops_right( $type, $live_id, $key, array $ops, $acf = '' ) {
		foreach ( $ops as $op ) {
			if ( 'term' === $type ) {
				if ( ! current_user_can( $op . '_term_meta', (int) $live_id, $key ) ) {
					return $op . '_term_meta';
				}
				continue;
			}
			$right = AB_MCP_Meta_Right::ask( (int) $live_id, (string) $key, (string) $op );
			if ( AB_MCP_Meta_Right::NO === $right && ! AB_MCP_Sync_Acf_Right::may( (int) $live_id, (string) $key, (string) $op, $acf ) ) {
				return $op . '_post_meta';
			}
			if ( AB_MCP_Meta_Right::UNRULED === $right && true !== self::rank_math_right( $key ) ) {
				return self::rank_math_right( $key );
			}
		}
		return true;
	}

	/**
	 * Rank Math's own right for its keys, which it calls protected once it is
	 * set up, without a rule for them (as wp_seo_set asks it,
	 * AB_MCP_Tools_Seo::field_refusal()).
	 *
	 * @param string $key Key.
	 * @return true|string The right refused.
	 */
	private static function rank_math_right( $key ) {
		return 0 !== strpos( (string) $key, 'rank_math_' ) || ! is_protected_meta( $key, 'post' ) || current_user_can( 'rank_math_onpage_general' ) ? true : 'rank_math_onpage_general';
	}

	/**
	 * The fields of Advanced Custom Fields among these keys, where the ACF of
	 * this site lets no other tool write them (since 6.8.11), so that no post
	 * is made for them: a name ACF itself knows here, asked as it asks it at
	 * map_meta_cap; and the key beside one of the same name with an
	 * underscore that names a field (field_…), which ACF finds only at a post
	 * that has both.
	 *
	 * @param array[] $rows The meta of the line: key and value.
	 * @return array<string,true>
	 */
	public static function acf_keys( array $rows ) {
		$out = array();
		foreach ( function_exists( 'acf_map_post_meta_caps' ) && false !== has_filter( 'map_meta_cap', 'acf_map_post_meta_caps' ) ? $rows : array() as $row ) {
			$key = self::bytes( $row[0] );
			if ( in_array( 'do_not_allow', (array) acf_map_post_meta_caps( array(), 'add_post_meta', get_current_user_id(), array( 0, $key ) ), true ) ) {
				$out[ $key ] = true;
			}
			if ( '_' === substr( $key, 0, 1 ) && 0 === strpos( self::bytes( $row[1] ), 'field_' ) ) {
				$out[ substr( $key, 1 ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * Whether a meta key of a new object may go with it, as far as that shows
	 * before the object exists. A post or page of this class (TYPES) is
	 * asked key by key as soon as it is there: one that goes live is a draft
	 * until then, and every key is asked at it before the first is written
	 * (AB_MCP_Sync_Engine::write_parts()). So only a key of Rank Math without
	 * its right is refused here, one whose rule says no to everyone
	 * (__return_false; no draft is to be left for it), and the fields of ACF
	 * (acf_keys()). Any other object is asked only as each key is written, so
	 * a rule of the key, which answers at the object only, is refused here
	 * (decision 28): register_meta() with an auth_callback, or a filter
	 * auth_post_meta_<key>.
	 * A key registered without an auth_callback counts as one without
	 * (branch 9b): register_meta() then hooks __return_true for a key that is
	 * not protected (wp-includes/meta.php:1511-1531), so map_meta_cap gives
	 * the right of the post itself (wp-includes/capabilities.php:425-440), as
	 * for the pattern sync status of a reusable block
	 * (wp_create_initial_post_meta()); auth_follows_post(). A protected key
	 * without any rule goes with an attachment, by the right at it
	 * (ops_right()); of any other type it is refused.
	 *
	 * @param string $key  Key.
	 * @param string $type Post type.
	 * @return bool
	 */
	public static function new_meta_allowed( $key, $type ) {
		$key = (string) $key;
		if ( self::post_right( $key ) ) {
			return true;
		}
		if ( true !== self::rank_math_right( $key ) ) {
			return false;
		}
		if ( self::like_a_page( $type ) ) {
			return ! AB_MCP_Meta_Right::has_rule( $key, $type, '__return_false' );
		}
		if ( is_protected_meta( $key, 'post' ) ) {
			return 'attachment' === $type && ! AB_MCP_Meta_Right::has_rule( $key, 'attachment' );
		}
		return self::auth_follows_post( "auth_post_meta_{$key}_for_{$type}" ) && self::auth_follows_post( "auth_post_meta_{$key}" );
	}

	/**
	 * Whether a meta key goes with the right at the post itself (edit_post):
	 * a core key with an API of its own (CORE_META), or a key a subclass
	 * names in its code (static::POST_RIGHT_META; none in this class).
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	protected static function post_right( $key ) {
		return in_array( (string) $key, self::CORE_META, true ) || in_array( (string) $key, static::POST_RIGHT_META, true );
	}

	/**
	 * Whether an authorization filter of a meta key leaves the right to the
	 * right at the post: none is hooked, or every callback hooked is
	 * __return_true, the one register_meta() hooks for a key registered
	 * without an auth_callback. Any other callback answers at the object
	 * only (fail closed), as does a hook this request does not show as
	 * WordPress keeps it.
	 *
	 * @param string $hook Filter.
	 * @return bool
	 */
	private static function auth_follows_post( $hook ) {
		if ( ! has_filter( (string) $hook ) ) {
			return true;
		}
		$hooks = isset( $GLOBALS['wp_filter'] ) && is_array( $GLOBALS['wp_filter'] ) ? $GLOBALS['wp_filter'] : array();
		if ( ! isset( $hooks[ $hook ] ) || ! is_object( $hooks[ $hook ] ) || ! isset( $hooks[ $hook ]->callbacks ) || ! is_array( $hooks[ $hook ]->callbacks ) ) {
			return false;
		}
		foreach ( $hooks[ $hook ]->callbacks as $by_priority ) {
			foreach ( is_array( $by_priority ) ? $by_priority : array() as $one ) {
				if ( ! is_array( $one ) || ! isset( $one['function'] ) || '__return_true' !== $one['function'] ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * The featured image through the core's own API (decision 28):
	 * set_post_thumbnail() to the one value, delete_post_thumbnail() for
	 * none.
	 *
	 * @param int      $live_id Post.
	 * @param string[] $values  The value of the target (the attachment's id here), or none.
	 * @return true|WP_Error
	 */
	private static function write_thumbnail( $live_id, array $values ) {
		if ( array() === $values ) {
			$done = delete_post_thumbnail( (int) $live_id );
			return false === $done && array() !== self::meta_values_now( (int) $live_id, '_thumbnail_id' ) ? self::meta_refused( '_thumbnail_id' ) : true;
		}
		$done = set_post_thumbnail( (int) $live_id, (int) $values[0] );
		return false === $done && self::meta_values_now( (int) $live_id, '_thumbnail_id' ) !== array( (string) (int) $values[0] ) ? self::meta_refused( '_thumbnail_id' ) : true;
	}

	/**
	 * Why WordPress would store another slug than the target's, as a
	 * refusal, or null (branch 9; the steps of wp_insert_post(),
	 * wp-includes/post.php: a pending post written by an account that may
	 * not publish it loses its slug; an empty slug of a post that is not a
	 * draft is made from the title; the slug through sanitize_title(), on an
	 * update in the old sanitizing where the post has it so; a post in the
	 * trash holding the slug would be renamed with __trashed, a row of
	 * another post (wp_add_trashed_suffix_to_post_name_for_trashed_posts());
	 * the slug made unique among the posts of its type and parent, and by
	 * the filters of the core and the plugins, wp_unique_post_slug()).
	 *
	 * @param array       $prepared target_of(); over, the page of this site that gives this slug up in a step of the same run before it (the check before the first write): the uniqueness is asked without that one.
	 * @param int|null    $live_id  The post here, null for a new one.
	 * @param string|null $stored   The slug the post here has now.
	 * @return WP_Error|null
	 */
	public static function slug_refusal( array $prepared, $live_id, $stored ) {
		$slug   = (string) $prepared['postarr']['post_name'];
		$status = (string) $prepared['status'];
		$type   = (string) $prepared['type'];
		$parent = (int) $prepared['postarr']['post_parent'];
		$id     = null === $live_id ? 0 : (int) $live_id;
		$drafts = array( 'draft', 'pending', 'auto-draft' );
		$at     = compact( 'slug', 'id', 'status', 'type', 'parent' );
		if ( 'pending' === $status && '' !== $slug ) {
			$pto = get_post_type_object( $type );
			$may = null === $live_id ? ( is_object( $pto ) && current_user_can( $pto->cap->publish_posts ) ) : current_user_can( 'publish_post', $id );
			if ( ! $may ) {
				/* translators: %s: a slug. */
				return self::rights( sprintf( __( 'WordPress drops the slug %s of a pending post this account may not publish.', 'alphabridge-mcp' ), $slug ) );
			}
		}
		if ( '' === $slug ) {
			/* translators: %s: a post status (pending, publish, …). */
			return in_array( $status, $drafts, true ) ? null : self::locked( 'post:slug_collision', sprintf( __( 'The %s has no slug, and WordPress would make one from its title.', 'alphabridge-mcp' ), $status ) );
		}
		$check = sanitize_title( $slug, '', 'old-save' );
		$made  = null !== $live_id && strtolower( urlencode( $slug ) ) === $check && $stored === $check ? $check : sanitize_title( $slug );
		if ( $made !== $slug ) {
			/* translators: %s: a slug. */
			return self::locked( 'post:sanitizer', sprintf( __( 'Field post_name (WordPress would store %s).', 'alphabridge-mcp' ), $made ) );
		}
		// A post in the trash with the slug: wp_insert_post() renames it
		// (__trashed) before wp_unique_post_slug(), for every post with a
		// slug that does not go to the trash, a draft as well (Codex round 1
		// on branch 9, C: the check was skipped for drafts).
		$trashed = self::trashed_holder( $slug, $id );
		if ( null === $trashed ) {
			return self::unread( __( 'The posts of this site could not be read for the slug.', 'alphabridge-mcp' ) );
		}
		if ( 0 !== $trashed ) {
			/* translators: 1: post ID, 2: a slug. */
			return self::locked( 'post:slug_collision', sprintf( __( 'The post %1$d of this site lies in the trash with the slug %2$s, and WordPress would rename it (__trashed).', 'alphabridge-mcp' ), $trashed, $slug ), $at );
		}
		if ( in_array( $status, $drafts, true ) ) {
			// WordPress keeps the slug of a draft as it is (wp_unique_post_slug()).
			return null;
		}
		$unique = wp_unique_post_slug( $slug, (int) ( $prepared['over'] ?? $id ), $status, $type, $parent );
		if ( (string) $unique !== $slug ) {
			/* translators: 1: the slug WordPress would store, 2: the slug of the staging site. */
			return self::locked( 'post:slug_collision', sprintf( __( 'WordPress would store the slug %1$s for %2$s.', 'alphabridge-mcp' ), (string) $unique, $slug ), $at );
		}
		return null;
	}

	/**
	 * Whether the slug slug_refusal() found taken is free by now, asked as
	 * there. Reads only.
	 *
	 * @param array $at The facts of that lock (slug, id, status, type, parent).
	 * @return bool|null Null where the rows could not be read.
	 */
	public static function slug_free( array $at ) {
		$at     += array_fill_keys( array( 'id', 'status', 'type', 'parent' ), '' );
		$trashed = self::trashed_holder( $at['slug'], (int) $at['id'] );
		$unique  = AB_MCP_Sync_Rows::heard( static fn() => wp_unique_post_slug( (string) $at['slug'], (int) $at['id'], (string) $at['status'], (string) $at['type'], (int) $at['parent'] ), $unread );
		return null === $trashed || $unread ? null : 0 === $trashed && (string) $unique === (string) $at['slug'];
	}

	/**
	 * A post in the trash with this slug, other than the one given: its id, 0
	 * for none, null where the rows could not be read. Of every type, as
	 * wp_add_trashed_suffix_to_post_name_for_trashed_posts() asks.
	 *
	 * @param string $slug Slug.
	 * @param int    $id   The post written, 0 for a new one.
	 * @return int|null
	 */
	private static function trashed_holder( $slug, $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the rows, as the comparison reads them.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'trash' AND ID != %d ORDER BY ID ASC LIMIT 1", (string) $slug, (int) $id ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return null === $found ? 0 : (int) $found;
	}

	/* --------------------------------------- the core types of branch 9b */

	/**
	 * The template parts a content names (core/template-part, at any depth):
	 * their slug and their theme (null where the block names none, then the
	 * active theme, render_block_core_template_part(),
	 * wp-includes/blocks/template-part.php:25). A block without a slug names
	 * no part (it shows none on either site).
	 *
	 * @param string $content Content.
	 * @return array[] slug, theme.
	 */
	public static function part_refs( $content ) {
		$content = (string) $content;
		if ( false === strpos( $content, 'wp:template-part' ) ) {
			return array();
		}
		$parser = new WP_Block_Parser();
		$out    = array();
		$walk   = static function ( array $blocks, $depth ) use ( &$walk, &$out ) {
			foreach ( $blocks as $block ) {
				if ( ! is_array( $block ) ) {
					continue;
				}
				if ( 'core/template-part' === ( $block['blockName'] ?? null ) && isset( $block['attrs']['slug'] ) && is_string( $block['attrs']['slug'] ) ) {
					$out[] = array(
						'slug'  => $block['attrs']['slug'],
						'theme' => isset( $block['attrs']['theme'] ) && is_string( $block['attrs']['theme'] ) ? $block['attrs']['theme'] : null,
					);
				}
				if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && $depth < AB_MCP_Sync_Canon::MAX_DEPTH ) {
					$walk( $block['innerBlocks'], $depth + 1 );
				}
			}
		};
		$walk( $parser->parse( $content ), 0 );
		return $out;
	}

	/**
	 * The numbers of pages the forms of Kadence Blocks in a content name
	 * («klick-svg»), which it sends along with what a visitor writes and
	 * nothing here rewrites: postID of the block kadence/form and the hidden
	 * field _kb_form_post_id name a page; uniqueID and the hidden field
	 * _kb_form_id are a name that begins with the number of the page it was
	 * made on (40_315f45-b4), which counts where that is this page. The
	 * uniqueID of any other block is not asked: no form sends it.
	 *
	 * @param string $content Content, as stored on the staging site.
	 * @param int    $own     The number of its page there.
	 * @return int[]|null Null where the HTML with such a field is not read.
	 */
	public static function form_numbers( $content, $own ) {
		$content = (string) $content;
		$pages   = array();
		$made    = array();
		if ( false !== strpos( $content, 'wp:kadence/form' ) ) {
			$parser = new WP_Block_Parser();
			$walk   = static function ( array $blocks, $depth ) use ( &$walk, &$pages, &$made ) {
				foreach ( $blocks as $block ) {
					if ( ! is_array( $block ) ) {
						continue;
					}
					if ( 'kadence/form' === ( $block['blockName'] ?? null ) ) {
						$pages[] = $block['attrs']['postID'] ?? null;
						$made[]  = $block['attrs']['uniqueID'] ?? null;
					}
					if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && $depth < AB_MCP_Sync_Canon::MAX_DEPTH ) {
						$walk( $block['innerBlocks'], $depth + 1 );
					}
				}
			};
			$walk( $parser->parse( $content ), 0 );
		}
		if ( false !== strpos( $content, '_kb_form_' ) ) {
			if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
				return null;
			}
			require_once __DIR__ . '/class-sync-html.php';
			$tags = AB_MCP_Sync_Html::tag_list( $content );
			if ( null === $tags ) {
				return null;
			}
			foreach ( $tags as $tag ) {
				$name = $tag['attrs']['name'] ?? null;
				if ( '_kb_form_post_id' === $name ) {
					$pages[] = $tag['attrs']['value'] ?? null;
				} elseif ( '_kb_form_id' === $name ) {
					$made[] = $tag['attrs']['value'] ?? null;
				}
			}
		}
		$out = array();
		foreach ( $pages as $page ) {
			$out = array_merge( $out, AB_MCP_Sync_Refs::numbers( $page ) );
		}
		foreach ( $made as $name ) {
			if ( is_string( $name ) && 1 === preg_match( '/^([0-9]+)_/', $name, $m ) && (int) $m[1] === (int) $own ) {
				$out[] = (int) $own;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The references of a line the boundary asks by an id or a name, for the
	 * order of the plan (AB_MCP_Sync_Push::order(); branch 9b, Codex round 1,
	 * B): posts, the staging ids a core/block or core/navigation names by
	 * its ref; parts, the template parts it names by theme and slug
	 * (part_refs(); without a theme the active one here), as part:theme//slug;
	 * templates, the template of a page (_wp_page_template), as
	 * template:slug. Read from the content of the line as it is packed.
	 * here: the names of parts and templates this site resolves without the
	 * run (resolves_here(); Codex round 2 of branch 9b, 2): for them an edge
	 * is an order, never a dependency.
	 *
	 * @param array $line The line of the package.
	 * @return array{posts:int[],parts:string[],templates:string[],here:array<string,true>}
	 */
	public static function order_refs( array $line ) {
		$out     = array(
			'posts'     => array(),
			'parts'     => array(),
			'templates' => array(),
			'here'      => array(),
		);
		$content = isset( $line['content']['row']['post_content'] ) ? self::bytes( $line['content']['row']['post_content'] ) : '';
		$refs    = self::part_refs( $content );
		if ( array() !== $refs ) {
			$active = (string) get_stylesheet();
			foreach ( $refs as $ref ) {
				$out['parts'][] = 'part:' . ( null === $ref['theme'] ? $active : (string) $ref['theme'] ) . '//' . (string) $ref['slug'];
			}
		}
		if ( false !== strpos( $content, 'wp:block' ) || false !== strpos( $content, 'wp:navigation' ) ) {
			$parser = new WP_Block_Parser();
			$walk   = static function ( array $blocks, $depth ) use ( &$walk, &$out ) {
				foreach ( $blocks as $block ) {
					if ( ! is_array( $block ) ) {
						continue;
					}
					if ( in_array( $block['blockName'] ?? null, array( 'core/block', 'core/navigation' ), true ) && isset( $block['attrs']['ref'] ) && is_int( $block['attrs']['ref'] ) && $block['attrs']['ref'] > 0 ) {
						$out['posts'][] = $block['attrs']['ref'];
					}
					if ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && $depth < AB_MCP_Sync_Canon::MAX_DEPTH ) {
						$walk( $block['innerBlocks'], $depth + 1 );
					}
				}
			};
			$walk( $parser->parse( $content ), 0 );
		}
		foreach ( isset( $line['content']['meta'] ) && is_array( $line['content']['meta'] ) ? $line['content']['meta'] : array() as $pair ) {
			if ( is_array( $pair ) && isset( $pair[0], $pair[1] ) && '_wp_page_template' === self::bytes( $pair[0] ) && ! in_array( self::bytes( $pair[1] ), array( '', 'default' ), true ) ) {
				$out['templates'][] = 'template:' . self::bytes( $pair[1] );
			}
		}
		foreach ( array( 'posts', 'parts', 'templates' ) as $list ) {
			$out[ $list ] = array_values( array_unique( $out[ $list ] ) );
		}
		$type = isset( $line['identity']['post_type'] ) ? (string) $line['identity']['post_type'] : '';
		foreach ( array_merge( $out['parts'], $out['templates'] ) as $name ) {
			if ( self::resolves_here( $name, $type ) ) {
				$out['here'][ $name ] = true;
			}
		}
		return $out;
	}

	/**
	 * Whether this site resolves a part or a template an object names
	 * without the run (Codex round 2 of branch 9b, 2): a template part
	 * (part:theme//slug) of the active theme as a published row or a file
	 * of the theme, as parts_refusal() accepts it; a template
	 * (template:slug) the theme of this site offers for the type of the
	 * object, as precheck() asks it (WP_Theme::get_page_templates(): its
	 * files and custom templates, rows of the site among them).
	 *
	 * @param string $name part:theme//slug or template:slug.
	 * @param string $type The post type of the object that names it.
	 * @return bool
	 */
	public static function resolves_here( $name, $type ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'template:' ) ) {
			return self::template_offered( substr( $name, 9 ), (string) $type );
		}
		if ( 0 !== strpos( $name, 'part:' ) || false === strpos( $name, '//' ) ) {
			return false;
		}
		list( $theme, $slug ) = explode( '//', substr( $name, 5 ), 2 );
		return $theme === (string) get_stylesheet() && true === self::part_here( $theme, $slug );
	}

	/**
	 * Whether the theme of this site offers a template for a post type, as
	 * wp_insert_post() checks page_template (WP_Theme::get_page_templates(),
	 * the files and the custom templates of a block theme,
	 * wp-includes/class-wp-theme.php:1327-1398). The one place precheck() and
	 * resolves_here() ask it.
	 *
	 * @param string $template The template (its file, or the slug of a custom template).
	 * @param string $type     Post type.
	 * @return bool
	 */
	private static function template_offered( $template, $type ) {
		$templates = wp_get_theme()->get_page_templates( null, (string) $type );
		return is_array( $templates ) && isset( $templates[ (string) $template ] );
	}

	/**
	 * Whether this site shows a template part of the active theme without a
	 * run: a published row of that theme and slug (part_row(), the query of
	 * render_block_core_template_part(), wp-includes/blocks/template-part.php:29-44)
	 * or a file of the theme (get_block_file_template(), :70-71); null where
	 * the rows could not be read. The one place parts_refusal() and
	 * resolves_here() ask it.
	 *
	 * @param string $theme Theme (the active one).
	 * @param string $slug  Slug.
	 * @return bool|null
	 */
	private static function part_here( $theme, $slug ) {
		$row = self::part_row( (string) $theme, (string) $slug );
		if ( null === $row ) {
			return null;
		}
		if ( $row > 0 ) {
			return true;
		}
		$file = 0 === validate_file( (string) $slug ) ? get_block_file_template( (string) $theme . '//' . (string) $slug, 'wp_template_part' ) : null;
		return is_object( $file ) && isset( $file->content ) && '' !== (string) $file->content;
	}

	/**
	 * The name another object names this one by, for the order of the plan
	 * (order_refs()), or null: none of a post or a page. A subclass whose
	 * types other objects name so (a template part as part:theme//slug, a
	 * template as template:slug) gives it (Zweig 7; asked through static::).
	 *
	 * @param array $line The line of the package.
	 * @return string|null
	 */
	public static function order_name( array $line ) {
		unset( $line );
		return null;
	}

	/**
	 * Why a template part a content names would show nothing here, as a
	 * refusal, or null (branch 9b; decision 12: a reference without a
	 * counterpart locks). It names its part by theme and slug, no id, so no
	 * pair maps it; it shows here where its theme is the active one (else
	 * the core shows nothing, render_block_core_template_part(),
	 * wp-includes/blocks/template-part.php:27) and this site has the part:
	 * a published template part of that theme and slug (the query of the
	 * core, :29-44), a part the same run creates before this object
	 * (pending, for the check before the first write), or a file of the
	 * active theme (get_block_file_template(), :70-71). Never rewritten.
	 *
	 * @param array[] $refs    part_refs().
	 * @param array   $pending The objects the run creates by name: part:theme//slug => true.
	 * @return WP_Error|null
	 */
	private static function parts_refusal( array $refs, array $pending ) {
		if ( array() === $refs ) {
			return null;
		}
		$active = (string) get_stylesheet();
		foreach ( $refs as $ref ) {
			$theme = null === $ref['theme'] ? $active : (string) $ref['theme'];
			$name  = $theme . '//' . (string) $ref['slug'];
			if ( $theme !== $active ) {
				/* translators: 1: template part (theme//slug), 2: the active theme. */
				return self::locked( 'post:reference_unmapped', sprintf( __( 'The template part %1$s, of a theme that is not the active one here (%2$s), which shows nothing.', 'alphabridge-mcp' ), $name, $active ) );
			}
			if ( isset( $pending[ 'part:' . $name ] ) ) {
				continue;
			}
			$here = self::part_here( $theme, (string) $ref['slug'] );
			if ( null === $here ) {
				/* translators: %s: template part (theme//slug). */
				return self::unread( sprintf( __( 'The template part %s, whose rows could not be read.', 'alphabridge-mcp' ), $name ) );
			}
			if ( true === $here ) {
				continue;
			}
			/* translators: %s: template part (theme//slug). */
			return self::locked( 'post:reference_unmapped', sprintf( __( 'The template part %s, which this site has neither as a template part nor as a file of its theme.', 'alphabridge-mcp' ), $name ) );
		}
		return null;
	}

	/**
	 * A published template part of a theme and slug here, as the core asks
	 * for it (render_block_core_template_part(): post_name, post_status
	 * publish, the term of wp_theme by its name): its id, 0 for none, null
	 * where the rows could not be read.
	 *
	 * @param string $theme Theme.
	 * @param string $slug  Slug.
	 * @return int|null
	 */
	private static function part_row( $theme, $slug ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the rows, as the query of the core reads them.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id INNER JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE p.post_type = 'wp_template_part' AND p.post_status = 'publish' AND p.post_name = %s AND x.taxonomy = 'wp_theme' AND t.name = %s ORDER BY p.ID ASC LIMIT 1", (string) $slug, (string) $theme ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return null === $found ? 0 : (int) $found;
	}

	/**
	 * Write one part with a call of its own: a meta key (write_meta(), to
	 * exactly the values of the target), the terms of a taxonomy
	 * (write_terms()).
	 *
	 * @param int        $live_id  Post.
	 * @param string     $name     The name of the part (meta:<key>, terms:<taxonomy>).
	 * @param array      $prepared target_of().
	 * @param array|null $pre      current() right before the call.
	 * @return true|WP_Error
	 */
	public static function write_part( $live_id, $name, array $prepared, $pre ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'meta:' ) ) {
			$key    = substr( $name, 5 );
			$values = isset( $prepared['meta'][ $key ] ) ? $prepared['meta'][ $key ] : array();
			$from   = is_array( $pre ) ? self::meta_values( $pre, $key ) : array();
			if ( '_thumbnail_id' === $key ) {
				// No right of its own at the call (the right of the post, asked
				// ahead): the last read against the state the engine read, then
				// the call; the engine saves the journal between its read and
				// the call (Codex round 4 of branch 11, item 4).
				return AB_MCP_Sync_Write::forward( self::class, $live_id, $pre, static fn() => true, static fn() => self::write_thumbnail( (int) $live_id, $values ) );
			}
			// The right at the object right before the call (decision 28): of
			// a new post the first time it can be asked; a refusal is a call
			// the step does not make, and the object deviates (it stays as a
			// rest). Then the last read against the state the engine read,
			// then the call (AB_MCP_Sync_Write; Codex round 3 of branch 11, A6).
			return AB_MCP_Sync_Write::forward(
				self::class,
				$live_id,
				$pre,
				static function () use ( $live_id, $key, $prepared, $from ) {
					if ( self::post_right( $key ) ) {
						return true;
					}
					$may = self::meta_right( (int) $live_id, $key, self::targets( $prepared, $key ), $from, ! empty( $prepared['proven'] ), $prepared['acf'][ $key ] ?? null );
					return true === $may ? true : new WP_Error(
						'ab_mcp_sync_rights',
						/* translators: 1: meta key, 2: the capability of WordPress refused at the post (edit_post_meta, …). */
						sprintf( __( 'The meta %1$s of the post was not written; at the post: %2$s refused. Connect with an account that may, or leave the object out of the plan.', 'alphabridge-mcp' ), $key, $may )
					);
				},
				static fn() => self::write_meta( $live_id, $key, $values, $from )
			);
		}
		if ( 0 === strpos( $name, 'terms:' ) ) {
			$taxonomy = substr( $name, 6 );
			$terms    = isset( $prepared['terms'][ $taxonomy ] ) ? $prepared['terms'][ $taxonomy ] : array();
			// The rights of the terms asked ahead (term_right()); the last read
			// against the state the engine read, then the call: the engine
			// saves the journal between its read and the call, through $wpdb
			// and its filter query (Codex round 4 of branch 11, item 4).
			return AB_MCP_Sync_Write::forward( self::class, $live_id, $pre, static fn() => true, static fn() => self::write_terms( $live_id, $taxonomy, $terms ) );
		}
		if ( self::STATUS === $name ) {
			// The draft published (draft_first()): right before it every check
			// of before the first part again, at the draft (its address, its
			// date, the menus, the right to publish), as time went by since.
			// wp_publish_post() would publish a scheduled post at once and
			// take an address another post has. Without its tags, which
			// wp_update_post() would else set anew by their names: a name can
			// find the tag of another slug.
			$prepared['postarr']['tags_input'] = null;
			return AB_MCP_Sync_Write::forward( self::class, $live_id, $pre, static fn() => self::precheck_now( $prepared, $live_id ), static fn() => self::write_row( $prepared, $live_id ) );
		}
		/* translators: %s: the part, as the journal names it. */
		return new WP_Error( 'ab_mcp_sync_write_failed', sprintf( __( 'The part %s is of a name this version does not write. Check the object in wp-admin.', 'alphabridge-mcp' ), $name ) );
	}

	/**
	 * precheck() by the clock of the runs as it is now; one that gives no
	 * time refuses.
	 *
	 * @param array $prepared target_of().
	 * @param int   $live_id  The post here.
	 * @return true|WP_Error
	 */
	public static function precheck_now( array $prepared, $live_id ) {
		$now = AB_MCP_Sync_Run::now();
		return null === $now ? AB_MCP_Sync_Run::clock_unknown() : self::precheck( $prepared, $live_id, (int) $now );
	}

	/**
	 * Put one part back from the backup of the step (decision 23): the row
	 * through wp_update_post() (restore_row()), meta raw (restore_meta()),
	 * the terms through wp_set_object_terms() (restore_terms()); each only
	 * where what it holds is the hash decide() named. First the types
	 * (type_refusal(); Z2): a post type of the backup or of the post here
	 * that the class the core asks does not write leaves the part, with the
	 * sentence of the types, nothing put back; so does a backup without its
	 * type; a post not here (false) is not asked. A type of the post here
	 * that cannot be read (post_type_of() null) ends as the read of the post
	 * ends (current()): with its error (the engine: unclear, «could not be
	 * read … Try again»), nothing put back; where the post reads at once
	 * again, the part is left with the sentence of the types (fail closed).
	 *
	 * @param string $name    The name of the part.
	 * @param int    $live_id Post.
	 * @param array  $backup  current() of the backup.
	 * @param string $hash    The hash the part has to hold as it is put back.
	 * @param int    $now     Time.
	 * @return array{state:string,note?:string}|WP_Error
	 */
	public static function restore_part( $name, $live_id, array $backup, $hash, $now ) {
		$name    = (string) $name;
		$here    = AB_MCP_Sync_Rows::post_type_of( (int) $live_id );
		$foreign = self::type_refusal( array( $backup['row']['post_type'] ?? null ), array( false === $here ? null : ( $here ?? false ) ) );
		$read    = null === $here ? self::current( (int) $live_id ) : null;
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( null !== $foreign ) {
			return array(
				'state' => 'left',
				'note'  => $foreign,
			);
		}
		if ( in_array( $name, array( self::ROW_DRAFT, self::STATUS ), true ) ) {
			// Parts of a new post, which never goes back part by part.
			return array(
				'state' => 'left',
				'note'  => __( 'A part of a name this version does not know: left as it is, check the object by hand.', 'alphabridge-mcp' ),
			);
		}
		if ( 'row' === $name ) {
			return self::restore_row( $live_id, $backup['row'], self::row_hash( $backup['row'] ), (string) $hash, $now );
		}
		if ( 0 === strpos( $name, 'meta:' ) ) {
			$key = substr( $name, 5 );
			return self::restore_meta( $live_id, $key, self::meta_values( $backup, $key ), (string) $hash );
		}
		return self::restore_terms( $live_id, substr( $name, 6 ), $backup, (string) $hash );
	}

	/**
	 * What the takeover lock of a step covers (AB_MCP_Sync_Guard::begin()):
	 * the post here with its type; nothing for a new one (no id yet).
	 *
	 * @param int|null $live_id Post, null for a new one.
	 * @param string   $subtype Post type.
	 * @return array{posts:array,taxonomies:string[],terms:array}
	 */
	public static function guard_of( $live_id, $subtype ) {
		return array(
			'posts'      => null === $live_id ? array() : array( (int) $live_id => (string) $subtype ),
			'taxonomies' => array(),
			'terms'      => array(),
		);
	}

	/**
	 * The subtype of the object of a journal: its post type.
	 *
	 * @param array $object The object of a journal.
	 * @return string
	 */
	public static function subtype_of( array $object ) {
		return isset( $object['identity']['post_type'] ) ? (string) $object['identity']['post_type'] : 'post';
	}

	/**
	 * @param array $prepared target_of().
	 * @return string The title of the written object (the sample of the check of the run).
	 */
	public static function title_of( array $prepared ) {
		return (string) $prepared['postarr']['post_title'];
	}

	/* ------------------------------------------- the trash (T2-P4, 3C) */

	/**
	 * The calls object of the way into the trash: the stand-in of a test,
	 * else the real calls.
	 *
	 * @return AB_MCP_Sync_Post_Trash_Calls
	 */
	private static function trash_calls() {
		return self::$naht_sync_post_trash ?? new AB_MCP_Sync_Post_Trash_Calls();
	}

	/**
	 * Whether the way back lays a new object of a run into the trash of this
	 * site instead of leaving it as a rest (decision 3C of Thomas, 13.12.2026,
	 * for the way back of every run: his word «a», 15.12.2026;
	 * AB_MCP_Sync_Revert::new_will()): only a post or a page, or an entry taken
	 * like one (like_a_page(), never another type of a subclass), and only on a
	 * site that keeps a trash.
	 * Anything that does not read so answers false: a rest.
	 *
	 * @param array $object The object of the journal of the step.
	 * @return bool
	 */
	public static function trashes( array $object ) {
		$type = isset( $object['identity']['post_type'] ) ? (string) $object['identity']['post_type'] : '';
		return 'post' === ( $object['kind'] ?? '' ) && self::like_a_page( $type ) && self::trash_calls()->has_trash();
	}

	/**
	 * A new post or page of a run, or an entry taken like one, into the trash of this site
	 * (T2-P4; AB_MCP_Sync_Engine::take_out() asks it under the lock of the
	 * step, the post checked against the target of its step right before,
	 * by the contract of take_out() there): nothing where the account of the
	 * call may not delete it (delete_post, as AB_MCP_Tools_Content::delete_post()
	 * asks it; wp_trash_post() asks no right; GitHub Codex on free#184, P2),
	 * nor where a part of it no
	 * longer reads as its step wrote it (moved(): the canonical hash of the
	 * engine does not tell the addresses of the two sites apart), nor where
	 * something hangs on it that its backup does not hold (held(): the
	 * contract of linked data there); else what it holds (current(): its
	 * row, its meta, its terms) kept first ($keep, read back), then, right
	 * after this site is asked again whether it keeps a trash (without one
	 * wp_trash_post() deletes for good: nothing is laid then),
	 * wp_trash_post(); true only where the post then reads with the status
	 * trash. Never wp_delete_post(). Not take_out(): a subclass (another
	 * type of the kind post, in Pro) inherits nothing that takes out, and a
	 * step remove of a post stays refused. Where a request ended in
	 * wp_trash_post() on it (address in the journal: the one it had before,
	 * AB_MCP_Sync_Out::address_noted()), it is read by that address, and of
	 * each note of WordPress one stays.
	 *
	 * @param int|string $live_id The post here.
	 * @param array      $journal The journal of the step that made it.
	 * @param array      $backup  Its backup.
	 * @param callable   $keep    Writes what it is given into the backup of the step of the way back.
	 * @return true|string|WP_Error True where it is in the trash; why nothing was laid there; a WP_Error where it did not end.
	 */
	public static function trash_out( $live_id, array $journal, array $backup, callable $keep ) {
		unset( $backup );
		$now = self::current( $live_id );
		if ( ! is_array( $now ) || ! self::like_a_page( $now['row']['post_type'] ) || 'trash' === $now['row']['post_status'] ) {
			return __( 'It does not read whole as a post or a page outside the trash, so it is not laid into the trash.', 'alphabridge-mcp' );
		}
		if ( ! current_user_can( 'delete_post', (int) $live_id ) ) {
			return __( 'This account may not delete it (delete_post), so it is not laid into the trash. Ask an account that may delete it to lay it into the trash in wp-admin.', 'alphabridge-mcp' );
		}
		$is = $now;
		if ( isset( $journal['address'] ) ) {
			$now['row']['post_name'] = (string) $journal['address'];
		}
		$held = self::moved( $now, $journal ) ?? self::held( (int) $live_id );
		if ( null !== $held ) {
			return $held;
		}
		$kept = $keep( $now );
		if ( is_wp_error( $kept ) ) {
			return $kept->get_error_message();
		}
		$calls = self::trash_calls();
		if ( ! $calls->has_trash() ) {
			return __( 'This site keeps no trash (EMPTY_TRASH_DAYS is 0), where WordPress would delete it for good, so it is not laid into the trash.', 'alphabridge-mcp' );
		}
		$calls->trash( (int) $live_id );
		// WordPress stores default for a template the active theme does not have: the one of before again, as AB_MCP_Sync_Engine::trashed().
		self::restore_meta( $live_id, '_wp_page_template', self::meta_values( $now, '_wp_page_template' ), self::meta_hash( (array) self::meta_values_now( (int) $live_id, '_wp_page_template' ) ) );
		$read = self::current( $live_id );
		if ( is_array( $read ) && 'trash' === $read['row']['post_status'] ) {
			if ( isset( $journal['address'] ) ) {
				AB_MCP_Sync_Out::noted_once( $live_id );
			}
			return true;
		}
		return $read === $is
			? __( 'WordPress did not lay it into the trash (another plugin may refuse it), and it is as it was.', 'alphabridge-mcp' )
			: new WP_Error( 'ab_mcp_sync_trash_unclear', __( 'WordPress did not lay it into the trash as asked, and it no longer reads as it was. Check it in wp-admin.', 'alphabridge-mcp' ) );
	}

	/**
	 * Why a new post or page does not read as its step wrote it (trash_out();
	 * Codex on T2-P4, 3): each part of the journal of its step (row,
	 * meta:<key>, terms:<taxonomy>) hashed as it is now against the hash
	 * read back after the step wrote it. The canonical hash take_out()
	 * compares reads the addresses of this site and of the other one as
	 * one (AB_MCP_Sync_Canon::address_cuts()): a link changed from the one
	 * to the other with the same path stays the same there, here not.
	 * Null where every part reads so; a part missing from the journal, or
	 * without its hash, holds it as well.
	 *
	 * @param array $now     current() of the post.
	 * @param array $journal The journal of the step that made it.
	 * @return string|null
	 */
	private static function moved( array $now, array $journal ) {
		$parts = isset( $journal['parts'] ) && is_array( $journal['parts'] ) ? $journal['parts'] : array();
		if ( array() === $parts ) {
			return __( 'The journal of its step names none of its parts with the hash it was written with, so it is not laid into the trash.', 'alphabridge-mcp' );
		}
		foreach ( $parts as $part ) {
			$name = is_array( $part ) && isset( $part['part'] ) ? (string) $part['part'] : '';
			$was  = is_array( $part ) && isset( $part['post'] ) ? $part['post'] : null;
			if ( '' === $name || ! is_string( $was ) || ! hash_equals( $was, (string) self::part_hash( $now, $name ) ) ) {
				/* translators: %s: name of the part, as the tools name it (row, meta:…, terms:…). */
				return sprintf( __( 'Its part %s no longer reads as its step wrote it (a link that names the other site now, for one), so it is not laid into the trash.', 'alphabridge-mcp' ), '' === $name ? '?' : $name );
			}
		}
		return null;
	}

	/**
	 * What holds a new post or page out of the trash (trash_out(); T2-P4,
	 * the contract of linked data at AB_MCP_Sync_Engine::take_out(); the
	 * steering 15.12.2026): data that hangs on it and that its backup does
	 * not hold, or that the trash would change with it. Comments on it
	 * (wp_trash_post() lays them into the trash with it), menu items that
	 * name it (they would point into the trash), posts under it other than
	 * attachments and revisions and outside the trash (the trash changes its
	 * slug, and with it their addresses), navigation menus of the block
	 * editor that name it (Codex on T2-P4, 1), the front page or the page of
	 * posts of this site (AB_MCP_Sync_Out::places();
	 * _reset_front_page_settings_for_post() resets them
	 * at wp_trash_post), and a sticky post (the same function unsticks it, and
	 * wp_untrash_post() does not stick it again; Codex on T2-P4, 2). Why, as
	 * one sentence; null where nothing holds it. What does not read holds it
	 * as well.
	 *
	 * @param int $live_id The post here.
	 * @return string|null
	 */
	private static function held( $live_id ) {
		$on     = AB_MCP_Sync_Rows::hanging( $live_id );
		$places = AB_MCP_Sync_Out::places();
		if ( null === $on || null === $places ) {
			return __( 'What hangs on it (comments, menu items, posts under it, the front page) could not be read whole, so it is not laid into the trash.', 'alphabridge-mcp' );
		}
		if ( array() !== $on['comments'] ) {
			/* translators: %s: the numbers of the comments, separated by commas. */
			return sprintf( __( 'It has comments (%s), which the backup of its step does not hold, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $on['comments'] ) );
		}
		if ( array() !== $on['items'] ) {
			/* translators: %s: the numbers of the menu items, separated by commas. */
			return sprintf( __( 'Menu items name it (%s), which the backup of its step does not hold, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $on['items'] ) );
		}
		if ( array() !== $on['navigations'] ) {
			/* translators: %s: the numbers of the navigation menus, separated by commas. */
			return sprintf( __( 'Navigation menus of the block editor link to it (%s), which the backup of its step does not hold, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $on['navigations'] ) );
		}
		if ( array() !== $on['under'] ) {
			/* translators: %s: the numbers of the posts, separated by commas. */
			return sprintf( __( 'The posts %s hang under it, and their addresses would change with it in the trash, so it is not laid into the trash.', 'alphabridge-mcp' ), implode( ', ', $on['under'] ) );
		}
		return isset( $places[ (int) $live_id ] ) ? AB_MCP_Sync_Out::in_place() : self::stuck( (int) $live_id );
	}

	/**
	 * Whether a new post or page stays out of the trash (held()) only for what
	 * uses it here: menu items, navigations or posts under it, which can go or
	 * let go of it. Not where it has a comment: that belongs to it.
	 *
	 * @param int $live_id The post here.
	 * @return bool
	 */
	public static function used( $live_id ) {
		$on = AB_MCP_Sync_Rows::hanging( (int) $live_id );
		return is_array( $on ) && array() === $on['comments'] && array() !== array_merge( $on['items'], $on['navigations'], $on['under'] );
	}

	/**
	 * Why a sticky post stays out of the trash (held()): the option
	 * sticky_posts as its row holds it, read as is_sticky() reads it (a
	 * list, else no post is sticky). Null where it is not sticky.
	 *
	 * @param int $live_id The post here.
	 * @return string|null
	 */
	private static function stuck( $live_id ) {
		$row  = AB_MCP_Sync_Rows::option( 'sticky_posts' );
		$read = is_array( $row ) ? AB_MCP_Sync_Canon::unserialized( $row['value'] ) : array(
			'ok'    => false === $row,
			'value' => array(),
		);
		if ( ! $read['ok'] ) {
			return __( 'Whether it is a sticky post of this site (the option sticky_posts) could not be read, so it is not laid into the trash.', 'alphabridge-mcp' );
		}
		foreach ( is_array( $read['value'] ) ? $read['value'] : array() as $one ) {
			if ( is_numeric( $one ) && (int) $one === (int) $live_id ) {
				return __( 'It is a sticky post of this site, which WordPress unsticks when it lays it into the trash and does not stick again when it comes back, so it is not laid into the trash.', 'alphabridge-mcp' );
			}
		}
		return null;
	}

	/* ---------------------------------------------------------- reading */

	/**
	 * The current state of a post here, from its rows: its columns (the
	 * written ones), its meta rows and its terms; null where it is not
	 * there; a WP_Error where a row could not be read.
	 *
	 * @param int $live_id Post.
	 * @return array{row:array,meta:array,terms:array,own?:true}|null|WP_Error own: a form of WPForms whose content names its own number.
	 */
	public static function current( $live_id ) {
		$row = AB_MCP_Sync_Rows::post( (int) $live_id );
		if ( false === $row ) {
			return null;
		}
		$meta  = AB_MCP_Sync_Rows::meta( 'post', (int) $live_id );
		$terms = AB_MCP_Sync_Rows::object_terms( (int) $live_id );
		if ( null === $row || null === $meta || null === $terms ) {
			/* translators: %d: post ID. */
			return new WP_Error( 'ab_mcp_sync_rows_unread', sprintf( __( 'A row of the post %d could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), (int) $live_id ) );
		}
		if ( isset( AB_MCP_Sync_Popups::TYPES[ (string) $row['post_type'] ] ) ) {
			// Also while its plugin is off: nobody writes, notes or takes back what is this site's own.
			list( 'meta' => $meta, 'tax' => $terms ) = AB_MCP_Sync_Popups::rows( $row['post_type'], $meta, $terms );
		}
		$columns = array();
		foreach ( self::WRITTEN_COLUMNS as $column ) {
			$columns[ $column ] = (string) $row[ $column ];
		}
		$rows = array();
		foreach ( $meta as $one ) {
			if ( AB_MCP_Sync_Exclusions::post_meta( $one['key'] ) ) {
				continue;
			}
			$rows[] = array(
				'meta_id' => (int) $one['meta_id'],
				'key'     => (string) $one['key'],
				'value'   => (string) $one['value'],
			);
		}
		$set = array();
		foreach ( $terms as $one ) {
			$set[] = array(
				'taxonomy'   => (string) $one['taxonomy'],
				'term_id'    => (int) $one['term_id'],
				'slug'       => (string) $one['slug'],
				'term_order' => (int) $one['term_order'],
			);
		}
		return array(
			'row'   => $columns,
			'meta'  => $rows,
			'terms' => $set,
		) + ( AB_MCP_Sync_Forms::names_itself( $columns['post_type'], $columns['post_content'], (int) $live_id ) ? array( 'own' => true ) : array() );
	}

	/**
	 * The hash of each part of a post as it is now: row, meta:<key> for
	 * every key asked and every key present, terms:<taxonomy> likewise.
	 *
	 * @param array|null $current    current(), null for no post.
	 * @param string[]   $meta_keys  Keys the step writes.
	 * @param string[]   $taxonomies Taxonomies the step writes.
	 * @return array<string,string|null> part => hash (null where the post is not there).
	 */
	public static function hashes( $current, array $meta_keys, array $taxonomies ) {
		$out = array( 'row' => null );
		foreach ( $meta_keys as $key ) {
			$out[ 'meta:' . $key ] = null;
		}
		foreach ( $taxonomies as $taxonomy ) {
			$out[ 'terms:' . $taxonomy ] = null;
		}
		if ( ! is_array( $current ) ) {
			return $out;
		}
		$out['row'] = self::row_hash( $current['row'] );
		$keys       = $meta_keys;
		foreach ( $current['meta'] as $row ) {
			$keys[] = $row['key'];
		}
		foreach ( array_unique( $keys ) as $key ) {
			$out[ 'meta:' . $key ] = self::meta_hash( self::meta_values( $current, $key ) );
		}
		$taxes = $taxonomies;
		foreach ( $current['terms'] as $term ) {
			$taxes[] = $term['taxonomy'];
		}
		foreach ( array_unique( $taxes ) as $taxonomy ) {
			$out[ 'terms:' . $taxonomy ] = self::terms_hash( self::term_entries( $current, $taxonomy ) );
		}
		return $out;
	}

	/**
	 * The hash of one named part of a post as it is now: row, meta:<key> or
	 * terms:<taxonomy>, as hashes() names them, ROW_DRAFT or STATUS; for no post, the hash of
	 * nothing there (an empty row set) where $current is null, so that what
	 * a write made of a part that was not there compares (the engine asks it
	 * after the row was written, Codex round 2 of branch 8, N2).
	 *
	 * @param array|null $current current(), null for no post.
	 * @param string     $part    The name of the part.
	 * @return string|null Null for the row of no post.
	 */
	public static function part_hash( $current, $part ) {
		$part    = (string) $part;
		$current = is_array( $current ) ? $current : array(
			'row'   => array(),
			'meta'  => array(),
			'terms' => array(),
		);
		if ( 'row' === $part ) {
			return array() === $current['row'] ? null : self::row_hash( $current['row'] );
		}
		if ( self::ROW_DRAFT === $part ) {
			return array() === $current['row'] ? null : self::draft_hash( $current['row'] );
		}
		if ( self::STATUS === $part ) {
			return array() === $current['row'] ? null : self::status_hash( $current['row'], ! empty( $current['own'] ) );
		}
		if ( 0 === strpos( $part, 'meta:' ) ) {
			return self::meta_hash( self::meta_values( $current, substr( $part, 5 ) ) );
		}
		return self::terms_hash( self::term_entries( $current, substr( $part, 6 ) ) );
	}

	/**
	 * @param array $columns The written columns of a row.
	 * @return string
	 */
	public static function row_hash( array $columns ) {
		$row = array();
		foreach ( self::WRITTEN_COLUMNS as $column ) {
			$row[ $column ] = isset( $columns[ $column ] ) ? (string) $columns[ $column ] : '';
		}
		return AB_MCP_Sync_Canon::hash( $row );
	}

	/**
	 * The hash of a row without what its last part gives it (ROW_DRAFT): its
	 * status, and to a form of WPForms its own number.
	 *
	 * @param array $columns The written columns of a row.
	 * @return string
	 */
	private static function draft_hash( array $columns ) {
		$content = AB_MCP_Sync_Forms::numbered_as( $columns['post_type'] ?? '', $columns['post_content'] ?? '', 0 );
		return self::row_hash( array( 'post_status' => '' ) + ( null === $content ? array() : array( 'post_content' => $content ) ) + $columns );
	}

	/**
	 * The hash of the status of a row (STATUS), and of whether the content of a
	 * form of WPForms names its own number.
	 *
	 * @param array $columns The written columns of a row.
	 * @param bool  $own     Whether it does; false for a post of another type.
	 * @return string
	 */
	private static function status_hash( array $columns, $own = false ) {
		return AB_MCP_Sync_Canon::hash( array( 'post_status' => (string) ( $columns['post_status'] ?? '' ) ) + ( $own ? array( 'own' => '1' ) : array() ) );
	}

	/**
	 * @param string[] $values The values of a key, in the order of their rows.
	 * @return string
	 */
	public static function meta_hash( array $values ) {
		return AB_MCP_Sync_Canon::hash( array_values( array_map( 'strval', $values ) ) );
	}

	/**
	 * The hash of the terms of one taxonomy as a set of their keys (term
	 * ids, or slugs for IDENTITY_TAXONOMIES; term_keys()).
	 *
	 * @param array $keys Term keys of a taxonomy.
	 * @return string
	 */
	public static function terms_hash( array $keys ) {
		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );
		sort( $keys, SORT_STRING );
		return AB_MCP_Sync_Canon::hash( $keys );
	}

	/**
	 * @param array  $current current().
	 * @param string $key     Key.
	 * @return string[]
	 */
	public static function meta_values( array $current, $key ) {
		$out = array();
		foreach ( $current['meta'] as $row ) {
			if ( $row['key'] === (string) $key ) {
				$out[] = $row['value'];
			}
		}
		return $out;
	}

	/**
	 * The keys of the terms of one taxonomy a post carries: their ids, or
	 * their slugs for a taxonomy of IDENTITY_TAXONOMIES (B6: a format term
	 * this site has not made yet has no id, and the one wp_set_object_terms()
	 * makes is never the one a target could name).
	 *
	 * @param array  $current  current().
	 * @param string $taxonomy Taxonomy.
	 * @return array int[] or string[].
	 */
	public static function term_keys( array $current, $taxonomy ) {
		$slugs = in_array( (string) $taxonomy, static::IDENTITY_TAXONOMIES, true );
		$out   = array();
		foreach ( $current['terms'] as $term ) {
			if ( $term['taxonomy'] === (string) $taxonomy ) {
				$out[] = $slugs ? (string) $term['slug'] : (int) $term['term_id'];
			}
		}
		return $out;
	}

	/**
	 * The entries of the terms of one taxonomy a post carries, for its hash:
	 * the key of each term (term_keys()) and, where the relationship carries
	 * a term_order other than 0, the order behind «#» (3#2). The canonical
	 * form carries the order (AB_MCP_Sync_Db_Kinds); a relationship with an
	 * order is locked before any mutation (precheck(), post:term_order), and
	 * where one meets the way back all the same (a journal of an earlier
	 * build), the hash of the backup differs from the one wp_set_object_terms()
	 * makes (order 0), so the part is never restored by its keys alone
	 * (GitHub Codex round 5 on free#137, P2). With every order 0 the entries
	 * are the keys, as before.
	 *
	 * @param array  $current  current().
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	public static function term_entries( array $current, $taxonomy ) {
		$slugs = in_array( (string) $taxonomy, static::IDENTITY_TAXONOMIES, true );
		$out   = array();
		foreach ( $current['terms'] as $term ) {
			if ( $term['taxonomy'] !== (string) $taxonomy ) {
				continue;
			}
			$key   = $slugs ? (string) $term['slug'] : (string) (int) $term['term_id'];
			$order = isset( $term['term_order'] ) ? (int) $term['term_order'] : 0;
			$out[] = 0 !== $order ? $key . '#' . $order : $key;
		}
		return $out;
	}

	/**
	 * The keys of the terms a taxonomy of the target names: the ids as the
	 * pairs mapped them, the slugs of an identity taxonomy as they are.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $list     Ids or slugs (target_of()).
	 * @return array int[] or string[].
	 */
	public static function target_term_keys( $taxonomy, array $list ) {
		$slugs = in_array( (string) $taxonomy, static::IDENTITY_TAXONOMIES, true );
		$out   = array();
		foreach ( $list as $term ) {
			$out[] = $slugs ? (string) $term : (int) $term;
		}
		return $out;
	}

	/**
	 * The canonical hash of a post here, in this site's ID space, read from
	 * its rows as the inventory reads it.
	 *
	 * @param int   $live_id Post.
	 * @param array $source  AB_MCP_Sync_Inventory::source().
	 * @return string|null Null where it is not there or could not be read whole.
	 */
	public static function live_hash( $live_id, array $source ) {
		$read = self::live_read( (int) $live_id, $source );
		return is_array( $read ) && isset( $read['hash'] ) && ! empty( $read['complete'] ) ? (string) $read['hash'] : null;
	}

	/**
	 * The canonical form of a post here, read as the inventory reads it.
	 *
	 * @param int    $live_id Post.
	 * @param array  $source  AB_MCP_Sync_Inventory::source().
	 * @param string $of      The kind (post; attachment for single_of()).
	 * @return array|null
	 */
	private static function live_read( $live_id, array $source, $of = 'post' ) {
		$kind = AB_MCP_Sync_Db_Kinds::for_pair( $of );
		$read = null === $kind ? null : $kind->canonical(
			array(
				'kind'   => $of,
				'ref'    => (string) (int) $live_id,
				'source' => $source,
			)
		);
		return is_array( $read ) ? $read : null;
	}

	/* ----------------------------------------------------------- writing */

	/**
	 * Whether a part of the journal of a new post that changed with its row,
	 * other than the row call was to write it, is a field the step may write
	 * itself, so that what a plugin of this site wrote there may stay or be
	 * written over (AB_MCP_Sync_Engine::write_parts()): asked from the value
	 * it holds now, as the write asks it (write_part()).
	 *
	 * @param string $part     The part.
	 * @param int    $live_id  The post here.
	 * @param array  $prepared target_of().
	 * @param array  $now      current() read after the row.
	 * @return bool
	 */
	public static function site_field( $part, $live_id, array $prepared, array $now ) {
		$key = 0 === strpos( (string) $part, 'meta:' ) ? substr( (string) $part, 5 ) : '';
		return '' !== $key && ( self::post_right( $key ) || true === self::meta_right( (int) $live_id, $key, self::targets( $prepared, $key ), self::meta_values( $now, $key ), false, $prepared['acf'][ $key ] ?? null ) );
	}

	/**
	 * The target of a post with fields only this site has and that stay: those
	 * it wrote into a new post itself as its row was made
	 * (AB_MCP_Sync_Engine::write_parts()), and those of a post here a step
	 * does not take away (keeping()). No step writes them, the whole of the
	 * post is compared with them, and its pair names them (live_only).
	 *
	 * @param array    $prepared target_of().
	 * @param string[] $keys     Their meta keys.
	 * @param int      $live_id  The post here.
	 * @param array    $source   AB_MCP_Sync_Inventory::source().
	 * @param string   $of       The kind whose form is read (post, attachment).
	 * @return array|WP_Error An error where the post here does not read whole, or is one no step may write now (a lock).
	 */
	public static function with_site( array $prepared, array $keys, $live_id, array $source, $of = 'post' ) {
		$read = self::live_read( (int) $live_id, $source, $of );
		$held = is_array( $read ) && ! empty( $read['complete'] ) ? self::read_lock( $read, __( 'The object is the post of this site.', 'alphabridge-mcp' ) ) : self::unread( sprintf( 'The post %d of this site could not be read whole.', (int) $live_id ) );
		if ( null !== $held ) {
			return $held;
		}
		foreach ( $keys as $key ) {
			$prepared['target_form'] = self::form_place( $prepared['target_form'], 'meta:' . $key, null, null, $read['form'] );
		}
		$prepared['site']        = $keys;
		$prepared['target_hash'] = AB_MCP_Sync_Canon::hash( $prepared['target_form'] );
		return $prepared;
	}

	/**
	 * The parts the row call writes besides the row, from the fields of its
	 * postarr: part => the hash the core was to write. This is the one place
	 * that says what a step writes without a call of its own (the ownership
	 * rule of the engine: a part is the step's own only where the step wrote
	 * it, through its own call or through the row, and reads back what that
	 * call was to write; Codex round 3 of branch 8). meta:_wp_page_template
	 * where postarr carries page_template: wp_insert_post() stores the
	 * template itself (B7), the hash of the template, which is the target
	 * of the part. terms:category for a post of the type post that has no
	 * category yet (a new one, or one here without any): wp_insert_post()
	 * gives it the default category of this site, the hash of its id (not
	 * the target, which the step's own terms call writes right after; a new
	 * post is never put back). Nothing else the core writes with the row is
	 * a part of a step: revisions, _wp_old_slug and _wp_old_date are no
	 * parts (AB_MCP_Sync_Exclusions), and an update passes the categories a
	 * post has back to wp_set_post_categories() unchanged.
	 *
	 * The row put back (restore_row(), wp_update_post() with the backed-up
	 * columns, no page_template) asks the same: type the backed-up type,
	 * postarr empty, $current the state read right before the put back; a
	 * post without a category at that moment gets the default one with the
	 * row, which the engine then owns for the put back (N3).
	 *
	 * @param array      $prepared target_of(): type and postarr; or type and an empty postarr for the row put back.
	 * @param int|null   $live_id  The post here, null for a new one.
	 * @param array|null $current  current() of the post here right before the row call; null for a new one.
	 * @return array<string,string> part => hash.
	 */
	public static function with_row( array $prepared, $live_id, $current = null ) {
		$out = array();
		if ( isset( $prepared['postarr']['page_template'] ) ) {
			$out['meta:_wp_page_template'] = self::meta_hash( array( (string) $prepared['postarr']['page_template'] ) );
		}
		if ( 'post' === (string) $prepared['type'] && ( null === $live_id || ! is_array( $current ) || array() === self::term_keys( $current, 'category' ) ) ) {
			$out['terms:category'] = self::terms_hash( array( (int) get_option( 'default_category' ) ) );
		}
		if ( null === $live_id && self::draft_first( $prepared, $current ) ) {
			// The row call makes the draft (draft_of()); STATUS publishes it.
			$out[ self::STATUS ] = self::status_hash( array( 'post_status' => 'draft' ) );
		}
		return $out;
	}

	/**
	 * Write the row: wp_insert_post() for a new post, wp_update_post() for
	 * one here, slashed, with both date columns and edit_date.
	 *
	 * @param array    $prepared target_of().
	 * @param int|null $live_id  The post here, null for a new one.
	 * @return int|WP_Error The id of the post written.
	 */
	/**
	 * A call that saves a post here, with no revision of it deleted (Codex
	 * round 1 of branch 11, A3; nothing is deleted in Z8). Where this site
	 * keeps a number of revisions (WP_POST_REVISIONS, the filter
	 * wp_revisions_to_keep), wp_save_post_revision() deletes the oldest
	 * beyond it as the post is saved; for this call and this post the number
	 * is none (-1, keep them all). A site that keeps no revisions (0) makes
	 * none, as before; a post of a type without revisions makes none. The
	 * core asks the filter of the type of the post after it
	 * (wp_{$post_type}_revisions_to_keep, wp-includes/revision.php; for the
	 * CSS wp_custom_css_revisions_to_keep): the same answer there, as the
	 * first filter meets the post (Codex round 2 of branch 11, A7). Both
	 * run last (PHP_INT_MAX) and go again in any case (finally). Every
	 * writer of the engine saves an existing post through it, forward and
	 * back.
	 *
	 * @param int      $post_id The post.
	 * @param callable $call    The call that saves it.
	 * @return mixed What the call answers.
	 */
	public static function keeping_revisions( $post_id, callable $call ) {
		$keep  = static function ( $num, $post ) use ( $post_id ) {
			return is_object( $post ) && (int) $post->ID === (int) $post_id && (int) $num > 0 ? -1 : $num;
		};
		$types = array();
		$first = static function ( $num, $post ) use ( $post_id, $keep, &$types ) {
			if ( is_object( $post ) && (int) $post->ID === (int) $post_id && isset( $post->post_type ) ) {
				$hook = 'wp_' . (string) $post->post_type . '_revisions_to_keep';
				if ( ! isset( $types[ $hook ] ) ) {
					$types[ $hook ] = true;
					add_filter( $hook, $keep, PHP_INT_MAX, 2 );
				}
			}
			return $keep( $num, $post );
		};
		add_filter( 'wp_revisions_to_keep', $first, PHP_INT_MAX, 2 );
		try {
			return $call();
		} finally {
			remove_filter( 'wp_revisions_to_keep', $first, PHP_INT_MAX );
			foreach ( array_keys( $types ) as $hook ) {
				remove_filter( $hook, $keep, PHP_INT_MAX );
			}
		}
	}

	public static function write_row( array $prepared, $live_id ) {
		$postarr = $prepared['postarr'];
		if ( null !== $live_id ) {
			$postarr['ID'] = (int) $live_id;
			// The number a form of WPForms has here, in its content with this very call.
			$own = AB_MCP_Sync_Forms::numbered_as( $prepared['type'] ?? '', $postarr['post_content'] ?? '', $live_id );
			if ( null !== $own ) {
				$postarr['post_content'] = $own;
			}
			// No revision of the post deleted by the save (nothing is deleted
			// in Z8): keeping_revisions().
			// Of a step that only gives another address the template is no
			// column and stays, as in restore_row().
			$address  = isset( $prepared[ self::ADDRESS ] );
			$postarr += $address ? array( 'page_template' => '' ) : array();
			$save     = static fn() => self::keeping_revisions( (int) $live_id, static fn() => wp_update_post( wp_slash( $postarr ), true ) );
			$id       = $address ? self::at_times( $live_id, $prepared['times'], $save ) : ( empty( $prepared['back'] ) ? $save() : self::with_slug( $live_id, $postarr['post_name'], $save ) );
		} else {
			$id = wp_insert_post( wp_slash( $postarr ), true );
		}
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! is_int( $id ) || $id < 1 ) {
			return new WP_Error( 'ab_mcp_sync_write_failed', __( 'WordPress wrote no post (wp_insert_post() gave no id). Nothing more of the step is written.', 'alphabridge-mcp' ) );
		}
		return $id;
	}

	/**
	 * Write the rows of one meta key: exactly the values given, in their
	 * order, through the metadata API with wp_slash(): one value both sides
	 * through update_metadata(), else the rows of the key removed and added
	 * anew; no value, the rows removed.
	 *
	 * The key is slashed as the values are: update_metadata(),
	 * add_metadata() and delete_metadata() unslash the key as well as the
	 * value (wp-includes/meta.php), so a key with a backslash handed raw
	 * would be stored, or removed, under another name (GitHub Codex round 1
	 * of branch 8). Every other place takes the key as it is: the reads from
	 * the rows (AB_MCP_Sync_Rows), the rights (map_meta_cap), the protected
	 * keys (is_protected_meta()) and the way back, which writes raw.
	 *
	 * @param int      $live_id Post.
	 * @param string   $key     Key.
	 * @param array    $values  The values to store (a text, or an array for a serialized one).
	 * @param string[] $current The values stored now.
	 * @param string   $type    The meta type: post, or term (the term writer in Pro).
	 * @return true|WP_Error
	 */
	public static function write_meta( $live_id, $key, array $values, array $current, $type = 'post' ) {
		$id   = (int) $live_id;
		$type = (string) $type;
		// The operations of meta_ops(), whose rights the step asked: no other.
		$ops = self::meta_ops( $values, $current );
		if ( array( 'edit' ) === $ops ) {
			$done = update_metadata( $type, $id, wp_slash( (string) $key ), wp_slash( $values[0] ) );
			// false also where the value is the same already.
			return false === $done && self::meta_values_now( $id, $key, $type ) !== array( self::stored_form( $values[0] ) ) ? self::meta_refused( $key ) : true;
		}
		if ( in_array( 'delete', $ops, true ) && false === delete_metadata( $type, $id, wp_slash( (string) $key ) ) ) {
			return self::meta_refused( $key );
		}
		if ( in_array( 'add', $ops, true ) ) {
			foreach ( $values as $value ) {
				if ( false === add_metadata( $type, $id, wp_slash( (string) $key ), wp_slash( $value ) ) ) {
					return self::meta_refused( $key );
				}
			}
		}
		return true;
	}

	/**
	 * Write the terms of one taxonomy: wp_set_object_terms() to exactly the
	 * ids (or slugs of post_format) given.
	 *
	 * @param int    $live_id  Post.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $terms    Ids or slugs.
	 * @return true|WP_Error
	 */
	public static function write_terms( $live_id, $taxonomy, array $terms ) {
		$done = wp_set_object_terms( (int) $live_id, $terms, (string) $taxonomy, false );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		/* translators: %s: a taxonomy. */
		return is_array( $done ) ? true : new WP_Error( 'ab_mcp_sync_write_failed', sprintf( __( 'The terms of %s could not be set (wp_set_object_terms() gave no list).', 'alphabridge-mcp' ), $taxonomy ) );
	}

	/**
	 * After the writes of a step (decision 33, phase 7 of the object): the
	 * caches of the post and its terms (the taxonomies of the class the core
	 * asks), then what the hook type_post_write() of that class empties for
	 * its type (none in this class; a subclass whose types any page may show
	 * empties the caches of theme.json and asks for the page cache of the
	 * whole site, Zweig 7), then the page cache: of the whole site where the
	 * hook asks for it, answers outside its contract (nothing of its answer
	 * taken, hook_breach()), the type is not one of the class the core asks
	 * (type_refusal(), Z2; as after such an answer) or the type cannot be
	 * read, else of the post.
	 * WordPress 7.1.3 keeps no
	 * transient of the global styles (none named _wp_theme_json or alike);
	 * the queries of templates and navigations follow the last change of the
	 * posts, which clean_post_cache() sets.
	 *
	 * @param int $live_id Post.
	 * @return string[] What was emptied.
	 */
	public static function post_write( $live_id ) {
		$type = AB_MCP_Sync_Rows::post_type_of( (int) $live_id );
		clean_post_cache( (int) $live_id );
		wp_cache_delete( (int) $live_id, 'post_meta' );
		foreach ( static::taxonomies() as $taxonomy ) {
			wp_cache_delete( (int) $live_id, $taxonomy . '_relationships' );
		}
		$done = array( 'post', 'post_meta', 'term_relationships' );
		if ( class_exists( 'AB_MCP_Builder_Caches' ) ) {
			$done = array_merge( $done, (array) AB_MCP_Builder_Caches::clear( (int) $live_id ) );
		}
		$extra = static::type_post_write( $type );
		if ( null !== self::type_refusal( array(), array( false === $type ? null : ( $type ?? false ) ) ) || null !== self::hook_breach( 'type_post_write', $extra ) ) {
			// A post type outside static::TYPES (type_refusal(); Z2) counts
			// as an answer outside the contract.
			// An answer outside the contract: every page, as a precaution.
			$extra = array(
				'done'  => array(),
				'whole' => true,
			);
		}
		$done = array_merge( $done, $extra['done'] );
		if ( class_exists( 'AB_MCP_Page_Cache' ) ) {
			// A type of the whole site, an answer of the hook outside its
			// contract, a type outside static::TYPES (type_refusal(); Z2), or
			// a type that cannot be read: every page.
			$whole  = ! is_string( $type ) || true === $extra['whole'];
			$purged = $whole ? AB_MCP_Page_Cache::purge_site() : AB_MCP_Page_Cache::purge_posts( array( (int) $live_id ) );
			if ( is_array( $purged ) ) {
				$done[] = $whole ? 'page_cache_site' : 'page_cache';
			}
		}
		return $done;
	}

	/* ---------------------------------------------------------- way back */

	/**
	 * Put the row back from its backup (decision 23): only where the row
	 * now hashes to what the step read back ($written); through
	 * wp_update_post() with the backed-up columns and edit_date, after the
	 * check of the status WordPress would store now (a backed-up future
	 * whose date passed, or nearer than the lead, is left: «check needed»).
	 * A post type of the backup or of the row here that the class the core
	 * asks does not write, or a backup or row without its type
	 * (type_refusal(); Z2), leaves the row, with the sentence of the types,
	 * before its hash is asked.
	 *
	 * @param int    $live_id Post.
	 * @param array  $backup  The backed-up columns.
	 * @param string $before  The hash of the backup.
	 * @param string $written The hash the step read back.
	 * @param int    $now     Time.
	 * @return array{state:string,note?:string}|WP_Error state restored, unchanged, left or check_needed.
	 */
	public static function restore_row( $live_id, array $backup, $before, $written, $now ) {
		$current = self::current( (int) $live_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( null === $current ) {
			return array(
				'state' => 'left',
				'note'  => __( 'The post is no longer on this site.', 'alphabridge-mcp' ),
			);
		}
		$foreign = self::type_refusal( array( $backup['post_type'] ?? null ), array( $current['row']['post_type'] ?? false ) );
		if ( null !== $foreign ) {
			return array(
				'state' => 'left',
				'note'  => $foreign,
			);
		}
		$hash = self::row_hash( $current['row'] );
		if ( hash_equals( $before, $hash ) ) {
			return array( 'state' => 'unchanged' );
		}
		if ( ! hash_equals( $written, $hash ) ) {
			return array(
				'state' => 'left',
				'note'  => __( 'The row was changed since the step wrote it, so it is left as it is.', 'alphabridge-mcp' ),
			);
		}
		$held = self::row_held( (int) $live_id, $backup, $current, (int) $now );
		if ( null !== $held ) {
			return $held;
		}
		// The theme is not asked on the way back, unlike forward
		// (theme_refusal()): the row goes back to the same post, whose term of
		// wp_theme the step did not change (the pair is of one identity, type,
		// theme and slug, and the part terms:wp_theme goes back by its own
		// rule); what the forward check keeps (that the written object shows
		// under the active theme, and that a new template is made unique among
		// the templates of the active theme) has no counterpart for a post
		// that is there: wp_unique_post_slug() asks a post with an id the term
		// it carries (wp_filter_wp_template_unique_post_slug(),
		// wp-includes/theme-templates.php:64-67). A theme switched since the
		// run gets its rows back as they were.
		$postarr = array_intersect_key( $backup, array_flip( self::WRITTEN_COLUMNS ) );
		$postarr['ID']          = (int) $live_id;
		$postarr['post_author'] = (int) $postarr['post_author'];
		$postarr['post_parent'] = (int) $postarr['post_parent'];
		$postarr['menu_order']  = (int) $postarr['menu_order'];
		$postarr['edit_date']   = true;
		// Its template is no column of the row and stays as it is: read along by
		// wp_update_post(), one the active theme does not have would end the
		// call with an error after the row was written.
		$postarr['page_template'] = '';
		// The last read, after every check above that may run a hook (the
		// menus, the navigation, the styles), against what the step wrote,
		// then the call (AB_MCP_Sync_Write; Codex rounds 2 and 3 of branch
		// 11, A6). The rights were asked right before (restore_right()).
		$id = AB_MCP_Sync_Write::back(
			static fn() => true,
			static fn() => self::current( (int) $live_id ),
			static fn( $again ) => is_array( $again ) && hash_equals( $written, self::row_hash( $again['row'] ) ),
			static function () use ( $live_id, $postarr ) {
				return self::keeping_revisions(
					(int) $live_id,
					static function () use ( $live_id, $postarr ) {
						$save = static fn() => wp_update_post( wp_slash( $postarr ), true );
						// Into the trash again, from where a step brought it back.
						return 'trash' === $postarr['post_status'] ? self::with_slug( $live_id, $postarr['post_name'], $save ) : $save();
					}
				);
			},
			__( 'The row changed as it was put back (a hook of this site), so it is left as it is.', 'alphabridge-mcp' )
		);
		if ( is_wp_error( $id ) || is_array( $id ) ) {
			return $id;
		}
		$after = self::current( (int) $live_id );
		if ( ! is_array( $after ) || ! hash_equals( $before, self::row_hash( $after['row'] ) ) ) {
			return array(
				'state' => 'unclear',
				'note'  => __( 'The row was written back but does not read as the backup.', 'alphabridge-mcp' ),
			);
		}
		return array( 'state' => 'restored' );
	}

	/**
	 * Why the row of a post, still as the step wrote it, does not go back all
	 * the same (restore_row()): its day is over, a menu of this site would add
	 * the page, or a subclass says so. Asked before any part of a group goes
	 * back as well (AB_MCP_Sync_Engine::group_refusal()).
	 *
	 * @param int   $live_id Post.
	 * @param array $backup  The backed-up columns.
	 * @param array $current current() now.
	 * @param int   $now     Time.
	 * @return array{state:string,note:string}|WP_Error|null Null where it may.
	 */
	public static function row_held( $live_id, array $backup, array $current, $now ) {
		$gmt   = $backup['post_date_gmt'];
		$saved = AB_MCP_Tools_Content::saved_status( $backup['post_type'], $backup['post_status'], $gmt, (int) $now );
		if ( $saved !== $backup['post_status'] || '' !== AB_MCP_Tools_Content::status_date_refusal( $backup['post_type'], $current['row']['post_status'], $backup['post_status'], $gmt, true, (int) $now ) ) {
			return array(
				'state' => 'check_needed',
				/* translators: 1: the backed-up post status, 2: its date (UTC), 3: the post status WordPress would store now. */
				'note'  => sprintf( __( 'Check needed: the backed-up status %1$s dated %2$s UTC would be stored as %3$s now (the scheduled date passed). Set the date anew in wp-admin.', 'alphabridge-mcp' ), $backup['post_status'], $gmt, $saved ),
			);
		}
		// Putting a page of the top level back to publish or future while a
		// menu of this site adds pages by itself (decisions 21 and 23): the
		// automatic would add it (now, or by the cron for future), unplanned
		// and unjournaled, so the row is left and named (A3).
		if ( 'page' === $backup['post_type'] && 0 === (int) $backup['post_parent'] && in_array( $backup['post_status'], array( 'publish', 'future' ), true ) && $backup['post_status'] !== $current['row']['post_status'] && self::menu_adds_pages() ) {
			return array(
				'state' => 'check_needed',
				/* translators: %s: the backed-up post status. */
				'note'  => sprintf( __( 'Check needed: putting the page back to %s at the top level would make a menu of this site add it by itself (automatic page addition). Switch the automatic off under Appearance → Menus and plan the way back again, or set the status by hand in wp-admin.', 'alphabridge-mcp' ), $backup['post_status'] ),
			);
		}
		// The checks of the way back of a type of a subclass (type_restore();
		// none of this class): what it leaves the row in (left or
		// check_needed, and its note) is the answer; any other answer than
		// null refuses (fail closed, hook_breach()), a state restored as well:
		// only restore_row() puts the row back.
		$held = static::type_restore( $live_id, $backup, $current );
		$flaw = self::hook_breach( 'type_restore', $held );
		if ( null !== $flaw ) {
			return self::hook_refusal( $flaw );
		}
		return $held;
	}

	/**
	 * Put the rows of a meta key back raw, byte for byte conditional
	 * (decision 23): where the values now hash to what the step read back,
	 * each row the step changed is written back only where its bytes are
	 * still what the step wrote (CAST AS BINARY and OCTET_LENGTH), rows the
	 * step added are removed only with those bytes, rows the step removed
	 * are inserted only where the key has fewer rows than the backup.
	 *
	 * @param int      $live_id Post.
	 * @param string   $key     Key.
	 * @param string[] $backup  The values before the step, in order.
	 * @param string   $written The hash of the values the step read back (the journal).
	 * @param string   $type    The meta type: post, or term (the term writer in Pro).
	 * @return array{state:string,note?:string}|WP_Error state restored, unchanged or left.
	 */
	public static function restore_meta( $live_id, $key, array $backup, $written, $type = 'post' ) {
		$id    = (int) $live_id;
		$type  = 'term' === $type ? 'term' : 'post';
		$now   = self::meta_values_now( $id, $key, $type );
		$table = 'term' === $type ? 'termmeta' : 'postmeta';
		$col   = 'term' === $type ? 'term_id' : 'post_id';
		if ( null === $now ) {
			/* translators: %s: meta key. */
			return new WP_Error( 'ab_mcp_sync_rows_unread', sprintf( __( 'The meta rows of %s could not be read, so nothing of them is put back. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $key ) );
		}
		if ( self::meta_hash( $now ) === self::meta_hash( $backup ) ) {
			return array( 'state' => 'unchanged' );
		}
		if ( ! hash_equals( (string) $written, self::meta_hash( $now ) ) ) {
			return array(
				'state' => 'left',
				/* translators: %s: meta key. */
				'note'  => sprintf( __( 'The meta %s was changed since the step wrote it, so it is left as it is.', 'alphabridge-mcp' ), $key ),
			);
		}
		global $wpdb;
		$rows = AB_MCP_Sync_Rows::meta( $type, $id );
		if ( null === $rows ) {
			/* translators: %s: meta key. */
			return new WP_Error( 'ab_mcp_sync_rows_unread', sprintf( __( 'The meta rows of %s could not be read, so nothing of them is put back. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $key ) );
		}
		$own = array();
		foreach ( $rows as $row ) {
			if ( $row['key'] === (string) $key ) {
				$own[] = $row;
			}
		}
		// Rows that are there and have a counterpart in the backup are written
		// back; the rest are removed; what the backup has more is inserted.
		$count = min( count( $own ), count( $backup ) );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( $own[ $i ]['value'] === $backup[ $i ] ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- byte for byte conditional, the point of the way back.
			$done = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->$table} SET meta_value = %s WHERE meta_id = %d AND {$col} = %d AND CAST( meta_value AS BINARY ) = CAST( %s AS BINARY ) AND OCTET_LENGTH( meta_value ) = %d", $backup[ $i ], (int) $own[ $i ]['meta_id'], $id, $own[ $i ]['value'], strlen( $own[ $i ]['value'] ) ) );
			if ( 1 !== (int) $done ) {
				wp_cache_delete( $id, $type . '_meta' );
				return array(
					'state' => 'left',
					/* translators: %s: meta key. */
					'note'  => sprintf( __( 'A row of the meta %s changed while it was put back, so the rest is left as it is.', 'alphabridge-mcp' ), $key ),
				);
			}
		}
		for ( $i = $count; $i < count( $own ); $i++ ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- only with the bytes the step wrote.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->$table} WHERE meta_id = %d AND {$col} = %d AND CAST( meta_value AS BINARY ) = CAST( %s AS BINARY ) AND OCTET_LENGTH( meta_value ) = %d", (int) $own[ $i ]['meta_id'], $id, $own[ $i ]['value'], strlen( $own[ $i ]['value'] ) ) );
		}
		for ( $i = $count; $i < count( $backup ); $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the raw row the step removed, as it was.
			$wpdb->insert( $wpdb->$table, array( $col => $id, 'meta_key' => (string) $key, 'meta_value' => $backup[ $i ] ), array( '%d', '%s', '%s' ) );
		}
		wp_cache_delete( $id, $type . '_meta' );
		$after = self::meta_values_now( $id, $key, $type );
		return array( 'state' => is_array( $after ) && self::meta_hash( $after ) === self::meta_hash( $backup ) ? 'restored' : 'unclear' );
	}

	/**
	 * Put the terms of a taxonomy back (decision 23): where the set now is
	 * the one the step wrote, wp_set_object_terms() to the backed-up ids.
	 *
	 * The set is read now, as it is at the moment of the call, never from a
	 * state read before another part went back: the row goes back before the
	 * terms, and wp_update_post() has side effects on them (the default
	 * category of a post without one, with_row()); the engine decides the
	 * terms afresh after the row went back (put_back(), N3) and names here
	 * what they have to hold ($written).
	 *
	 * The order of the relationships (term_order) is part of what has to read
	 * back as the backup (term_entries()): wp_set_object_terms() makes every
	 * relationship anew with order 0, so a backed-up order other than 0 never
	 * reads as restored (unclear, with the reason; GitHub Codex round 5 on
	 * free#137, P2). Such an object is locked before the step writes
	 * (precheck(), post:term_order); this is the second check.
	 *
	 * @param int    $live_id  Post.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $backup   current() of the backup.
	 * @param string $written  The hash the term entries have to hold now: what the step, or the row put back, wrote (the journal).
	 * @return array{state:string,note?:string}|WP_Error
	 */
	public static function restore_terms( $live_id, $taxonomy, array $backup, $written ) {
		$current = self::current( (int) $live_id );
		if ( is_wp_error( $current ) || null === $current ) {
			return is_wp_error( $current ) ? $current : array(
				'state' => 'left',
				'note'  => __( 'The post is no longer on this site.', 'alphabridge-mcp' ),
			);
		}
		$before = self::terms_hash( self::term_entries( $backup, $taxonomy ) );
		$now    = self::terms_hash( self::term_entries( $current, $taxonomy ) );
		if ( $now === $before ) {
			return array( 'state' => 'unchanged' );
		}
		if ( ! hash_equals( (string) $written, $now ) ) {
			return array(
				'state' => 'left',
				/* translators: %s: a taxonomy. */
				'note'  => sprintf( __( 'The terms of %s were changed since the step wrote them, so they are left as they are.', 'alphabridge-mcp' ), $taxonomy ),
			);
		}
		$done = wp_set_object_terms( (int) $live_id, self::target_term_keys( $taxonomy, self::term_keys( $backup, $taxonomy ) ), (string) $taxonomy, false );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$after = self::current( (int) $live_id );
		if ( ! is_array( $after ) || self::terms_hash( self::term_entries( $after, $taxonomy ) ) !== $before ) {
			$orders = is_array( $after ) && self::terms_hash( self::term_keys( $after, $taxonomy ) ) === self::terms_hash( self::term_keys( $backup, $taxonomy ) );
			return array(
				'state' => 'unclear',
				'note'  => $orders
					/* translators: %s: a taxonomy. */
					? sprintf( __( 'The terms of %s are back, but not their order (term_order): wp_set_object_terms() makes every relationship anew with the order 0. Set the order by hand (the plugin that sorts the terms).', 'alphabridge-mcp' ), $taxonomy )
					/* translators: %s: a taxonomy. */
					: sprintf( __( 'The terms of %s were written back but do not read as the backup.', 'alphabridge-mcp' ), $taxonomy ),
			);
		}
		return array( 'state' => 'restored' );
	}

	/* ------------------------------------------------- the value before */

	/**
	 * What a part held before the step, from the backup, for a part the
	 * answer names as left (the decision of 07.11.2026, «A mit altem Wert»):
	 * short and readable, never a credential. The row: the columns that
	 * differ from the row as it is now (or NAMED_COLUMNS where the row is
	 * gone), each with its value in quotes, cut at VALUE_CHARS; a long text
	 * (LONG_COLUMNS) by its bytes, with the id of the revision of the post
	 * that holds it byte for byte where one does (a raw row,
	 * AB_MCP_Sync_Rows::revision_with()). Meta: the values of the key in the
	 * order of their rows. Terms: the names of the terms of the taxonomy as
	 * this site has them now (a raw row, AB_MCP_Sync_Rows::term(); their
	 * slug where the term is gone). A value a credential check names (AB_MCP_Sync_Credentials::
	 * unit() on the key and the value, as the package is checked; the column
	 * post_password by its name) is shown as a reference only, never in the
	 * clear; a value that is no UTF-8 by its bytes. The whole is cut at
	 * PART_CHARS with the mark «(cut)»; AB_MCP_Sync_Run::shown() caps what
	 * one answer carries of these values.
	 *
	 * @param string     $part    Part (row, meta:<key>, terms:<taxonomy>).
	 * @param array|null $backup  current() of the backup; null for a new object.
	 * @param array|null $now     current() as read now; null where unknown or gone.
	 * @param int|null   $live_id Post, for its revisions.
	 * @return string
	 */
	public static function before_value( $part, $backup, $now, $live_id ) {
		if ( ! is_array( $backup ) ) {
			return __( 'none: the object was not on this site before the run.', 'alphabridge-mcp' );
		}
		$part = (string) $part;
		if ( 'row' === $part ) {
			$text = self::row_before( $backup['row'], is_array( $now ) ? $now['row'] : null, $live_id );
		} elseif ( 0 === strpos( $part, 'meta:' ) ) {
			$text = self::meta_before( substr( $part, 5 ), self::meta_values( $backup, substr( $part, 5 ) ) );
		} else {
			$text = self::terms_before( substr( $part, 6 ), $backup );
		}
		return self::cut( $text, self::PART_CHARS );
	}

	/**
	 * @param array      $backup  The backed-up columns.
	 * @param array|null $now     The columns now; null where the row is gone.
	 * @param int|null   $live_id Post.
	 * @return string
	 */
	private static function row_before( array $backup, $now, $live_id ) {
		$columns = array();
		foreach ( self::WRITTEN_COLUMNS as $column ) {
			$was = isset( $backup[ $column ] ) ? (string) $backup[ $column ] : '';
			if ( null === $now ? in_array( $column, self::NAMED_COLUMNS, true ) : $was !== ( isset( $now[ $column ] ) ? (string) $now[ $column ] : '' ) ) {
				$columns[ $column ] = $was;
			}
		}
		if ( array() === $columns ) {
			foreach ( self::NAMED_COLUMNS as $column ) {
				$columns[ $column ] = isset( $backup[ $column ] ) ? (string) $backup[ $column ] : '';
			}
		}
		$out = array();
		foreach ( $columns as $column => $was ) {
			if ( 'post_password' === $column || AB_MCP_Sync_Credentials::names_credential( $column, AB_MCP_Redactor::extra_keys() ) ) {
				$out[] = $column . ': ' . ( '' === $was ? '""' : __( '(a credential by its name, not shown)', 'alphabridge-mcp' ) );
			} elseif ( in_array( $column, self::LONG_COLUMNS, true ) ) {
				$out[] = $column . ': ' . self::long_before( $column, $was, $live_id );
			} else {
				$out[] = $column . ': ' . self::shown_value( '', $was );
			}
		}
		return implode( '; ', $out );
	}

	/**
	 * A long text by its bytes, with the revision of the post that holds it
	 * byte for byte where one does (the revisions WordPress keeps of a post:
	 * post_content, post_excerpt), else the backup of the step.
	 *
	 * @param string   $column  Column.
	 * @param string   $was     The text before.
	 * @param int|null $live_id Post.
	 * @return string
	 */
	private static function long_before( $column, $was, $live_id ) {
		$bytes = strlen( $was );
		if ( 0 === $bytes ) {
			return '""';
		}
		$held = null;
		if ( in_array( $column, array( 'post_content', 'post_excerpt' ), true ) && null !== $live_id ) {
			$found = AB_MCP_Sync_Rows::revision_with( (int) $live_id, $column, $was );
			$held  = is_int( $found ) && $found > 0 ? $found : null;
		}
		return null === $held
			/* translators: %d: number of bytes. */
			? sprintf( _n( '%d byte (no revision of the post holds it; the backup of the step does, while the backups of the run are kept)', '%d bytes (no revision of the post holds it; the backup of the step does, while the backups of the run are kept)', $bytes, 'alphabridge-mcp' ), $bytes )
			/* translators: 1: number of bytes, 2: ID of the revision. */
			: sprintf( _n( '%1$d byte (revision %2$d of the post holds it, wp-admin → Revisions)', '%1$d bytes (revision %2$d of the post holds it, wp-admin → Revisions)', $bytes, 'alphabridge-mcp' ), $bytes, $held );
	}

	/**
	 * @param string   $key    Key.
	 * @param string[] $values The values before, in the order of their rows.
	 * @return string
	 */
	public static function meta_before( $key, array $values ) {
		if ( array() === $values ) {
			return __( 'none (no row of the key)', 'alphabridge-mcp' );
		}
		$out = array();
		foreach ( $values as $value ) {
			$out[] = self::shown_value( $key, $value );
		}
		return implode( ', ', $out );
	}

	/**
	 * @param string $taxonomy Taxonomy.
	 * @param array  $backup   current() of the backup.
	 * @return string
	 */
	private static function terms_before( $taxonomy, array $backup ) {
		$out = array();
		foreach ( $backup['terms'] as $term ) {
			if ( $term['taxonomy'] !== (string) $taxonomy ) {
				continue;
			}
			// The slug the backup holds, never the name the term has now: a
			// name changed since is no value before (Codex round 8).
			$out[] = self::shown_value( '', (string) $term['slug'] );
		}
		return array() === $out ? __( 'none (no term of the taxonomy)', 'alphabridge-mcp' ) : implode( ', ', $out );
	}

	/**
	 * A value before as an answer shows it, checked once more as it leaves
	 * (a journal of an earlier build may hold one composed by other rules,
	 * Codex round 9): where the credential check or the net names a
	 * credential in the text, only the reference.
	 *
	 * @param string   $text  value_before as stored.
	 * @param int|null $rules value_rules as stored: VALUE_RULES where this build composed it.
	 * @return string
	 */
	public static function checked_before( $text, $rules = null ) {
		if ( self::VALUE_RULES !== $rules ) {
			// Composed by an earlier build, by rules this one does not vouch
			// for (Codex round 9): never shown, fail closed.
			return __( '(composed by an earlier build, not shown)', 'alphabridge-mcp' );
		}
		$text  = (string) $text;
		$extra = AB_MCP_Redactor::extra_keys();
		$check = AB_MCP_Sync_Credentials::unit( '', $text, $extra );
		if ( 'clean' !== $check['state'] || in_array( AB_MCP_Sync_Net::over_name( $text, $extra ), array( 'credential', 'unreadable' ), true ) ) {
			return __( '(holds a credential, not shown)', 'alphabridge-mcp' );
		}
		return $text;
	}

	/**
	 * One value as the answer shows it: in quotes, cut at VALUE_CHARS; a
	 * reference only where the credential check names the key or a field
	 * inside the value, or cannot read the value to its end (fail closed);
	 * by its bytes where it is no UTF-8.
	 *
	 * @param string $key   The key the value belongs to ('' for none).
	 * @param string $value The value.
	 * @return string
	 */
	public static function shown_value( $key, $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return '""';
		}
		$extra = AB_MCP_Redactor::extra_keys();
		$check = AB_MCP_Sync_Credentials::unit( (string) $key, $value, $extra );
		if ( 'clean' !== $check['state'] ) {
			return 'b9' === $check['state'] ? __( '(a credential by its name, not shown)', 'alphabridge-mcp' ) : ( 'mixed' === $check['state'] ? __( '(holds a credential, not shown)', 'alphabridge-mcp' ) : __( '(not readable to its end, not shown)', 'alphabridge-mcp' ) );
		}
		// The net over the raw value in every layer, as the package checks a
		// name (AB_MCP_Sync_Import::held_code(); Codex round 8).
		$net = AB_MCP_Sync_Net::over_name( $value, $extra );
		if ( 'credential' === $net ) {
			return __( '(holds a credential, not shown)', 'alphabridge-mcp' );
		}
		if ( 'unreadable' === $net ) {
			return __( '(not readable to its end, not shown)', 'alphabridge-mcp' );
		}
		if ( 1 !== preg_match( '//u', $value ) ) {
			/* translators: %d: number of bytes. */
			return sprintf( _n( '(%d byte, not UTF-8)', '(%d bytes, not UTF-8)', strlen( $value ), 'alphabridge-mcp' ), strlen( $value ) );
		}
		return '"' . self::cut( preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', ' ', $value ), self::VALUE_CHARS ) . '"';
	}

	/**
	 * @param string $text UTF-8 text.
	 * @param int    $max  Characters.
	 * @return string The text, cut with the mark where longer.
	 */
	public static function cut( $text, $max ) {
		$text = (string) $text;
		if ( 1 !== preg_match( '//u', $text ) ) {
			/* translators: %d: number of bytes. */
			return sprintf( _n( '(%d byte, not UTF-8)', '(%d bytes, not UTF-8)', strlen( $text ), 'alphabridge-mcp' ), strlen( $text ) );
		}
		if ( mb_strlen( $text, 'UTF-8' ) <= (int) $max ) {
			return $text;
		}
		/* translators: %s: the start of a text, cut. */
		return sprintf( __( '%s…(cut)', 'alphabridge-mcp' ), mb_substr( $text, 0, (int) $max, 'UTF-8' ) );
	}

	/* ----------------------------------------------------------- helpers */

	/**
	 * The value of a meta row as the metadata API stores it back to the
	 * same bytes: a serialized array unpacked (update_metadata() serializes
	 * it again, the same way), a text with its addresses rewritten; a
	 * serialized value that is no array (a scalar, an object) is refused:
	 * maybe_serialize() would serialize it once more.
	 *
	 * @param string $raw     As stored on the staging site.
	 * @param array  $plan    AB_MCP_Sync_Refs::plan(), collecting missing.
	 * @param bool   $changed Set when the addresses changed.
	 * @param string $lock    The lock of a value the API cannot store as it is (post:meta_rule, term:meta_rule).
	 * @param callable|null $leaf Its references (AB_MCP_Sync_Refs::rewrite_value()).
	 * @return string|array|WP_Error
	 */
	public static function meta_value( $raw, array &$plan, &$changed, $lock = 'post:meta_rule', $leaf = null ) {
		if ( is_serialized( $raw ) ) {
			$read = AB_MCP_Sync_Canon::unserialized( $raw );
			if ( ! $read['ok'] || ! is_array( $read['value'] ) ) {
				return self::locked( $lock, __( 'A serialized value that is no array is not written through the metadata API as it is.', 'alphabridge-mcp' ) );
			}
			$text = AB_MCP_Sync_Refs::rewrite_value( $raw, $plan, $changed, $leaf );
			$read = AB_MCP_Sync_Canon::unserialized( $text );
			if ( ! $read['ok'] || ! is_array( $read['value'] ) ) {
				return self::locked( $lock, __( 'A serialized value that does not unpack after its addresses were rewritten.', 'alphabridge-mcp' ) );
			}
			// The metadata API stores serialize() of what it is handed: a
			// value that does not serialize back to its own bytes (a float
			// written by an older PHP, a key or a string written by hand) would
			// read back other than its target. Locked before anything is
			// written (decision 17, the sanitizers ahead; branch 9).
			if ( serialize( $read['value'] ) !== $text ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as maybe_serialize() stores an array.
				return self::locked( $lock, __( 'A serialized value whose bytes the metadata API would not store again as they are (serialize() of it differs).', 'alphabridge-mcp' ) );
			}
			return $read['value'];
		}
		return AB_MCP_Sync_Refs::rewrite_value( $raw, $plan, $changed );
	}

	/**
	 * The value of the tree or the settings of a page of Elementor, or of the
	 * settings of a popup (AB_MCP_Sync_Popups), with the
	 * numbers and addresses of this site; null for any other field. A number
	 * whose counterpart here is of another type or gone only refuses where the
	 * step would write the field, as number_of() has it.
	 *
	 * @param string $key     Meta key.
	 * @param string $value   As stored on the staging site.
	 * @param array  $item    The item of the plan (numbers), as number_of().
	 * @param array  $ctx     target_of() (map).
	 * @param array  $plan    AB_MCP_Sync_Refs::plan(), collecting missing.
	 * @param bool   $changed Set when anything changed.
	 * @param array  $numbers number_of().
	 * @param string $type    The type of the post; only of a popup it says more than the key.
	 * @return string|array|WP_Error|null
	 */
	private static function tree_value( $key, $value, array $item, array $ctx, array &$plan, &$changed, array &$numbers, $type = '' ) {
		$popup   = AB_MCP_Sync_Popups::named( $type, $key, $value );
		$targets = $popup ?? AB_MCP_Sync_Elementor::named( $key, $value );
		if ( null === $targets ) {
			return null;
		}
		$map = isset( $ctx['map'] ) && is_array( $ctx['map'] ) ? $ctx['map'] : array();
		// The product a link names, where it is the same here: its number stays.
		$same                = AB_MCP_Sync_Field_Refs::proven( AB_MCP_Sync_Elementor::linked( $key, $value ), (array) ( $item['numbers'] ?? array() ), $map );
		$plan['map']['post'] = array_combine( $same, $same ) + ( $plan['map']['post'] ?? array() );
		$wrong               = AB_MCP_Sync_Field_Refs::misnamed( array_filter( $targets, static fn( array $one ): bool => ! in_array( (int) AB_MCP_Sync_Canon::id_spelling( $one[0] ), $same, true ) ), $map );
		if ( null === $wrong ) {
			return self::unread( sprintf( 'What the numbers in the meta key %s name on this site could not be read.', $key ) );
		}
		if ( array() !== $wrong ) {
			$numbers[ $key ]['refusal'] = self::locked( 'post:field_unmapped', self::missing_text( $wrong ), self::field_facts( $key, $wrong ) );
		}
		if ( AB_MCP_Sync_Elementor::DATA !== $key ) {
			return self::meta_value( $value, $plan, $changed, 'post:meta_rule', null === $popup ? AB_MCP_Sync_Refs::tree_rewriter( $targets ) : AB_MCP_Sync_Popups::rewriter( $value ) );
		}
		return AB_MCP_Sync_Elementor::written( $value, $plan, $changed ) ?? self::line_lock( array( 'locks' => array( (array) AB_MCP_Sync_Kinds::lock( 'post', 'builder' ) + array( 'at' => 'builder:elementor:json' ) ) ) );
	}

	/**
	 * A meta value of the staging site by the numbers in it, for the writers
	 * of posts and attachments: of a field that names one object by its id
	 * (AB_MCP_Sync_Field_Refs::target()) the value to write, the id of its
	 * counterpart here; of any other field null, its value goes as it is.
	 * What must not be written is noted in $numbers and only refuses where
	 * the step would write the key (numbers_refusal()), so a value both sites
	 * hold alike keeps nothing back: a number whose target is gone on the
	 * staging site, or is of another type; a number of a field nobody knows
	 * that could name another object here (AB_MCP_Sync_Field_Refs::stays()).
	 *
	 * @param string $key     Meta key.
	 * @param string $value   As stored on the staging site.
	 * @param array  $line    The line of the package (refs).
	 * @param array  $item    The item of the plan (numbers, AB_MCP_Sync_Field_Refs::hits()).
	 * @param array  $ctx     target_of() (map, pending).
	 * @param array  $numbers Key => refusal and, for a field that names an object, as => value there => its node of the form here (changed).
	 * @param string $acf     The kind of the field of ACF the key is the value of (AB_MCP_Sync_Acf::KINDS); '' for none.
	 * @return string|array|WP_Error|null
	 */
	public static function number_of( $key, $value, array $line, array $item, array $ctx, array &$numbers, $acf = '' ) {
		if ( 'plain' === $acf ) {
			return null;
		}
		$list = AB_MCP_Sync_Acf::list_here( $acf, $key, $value, $line, $ctx, $numbers );
		if ( null !== $list ) {
			return $list;
		}
		$map    = isset( $ctx['map'] ) && is_array( $ctx['map'] ) ? $ctx['map'] : array();
		$target = AB_MCP_Sync_Acf::target( $acf ) ?? AB_MCP_Sync_Field_Refs::target( $key );
		if ( null === $target ) {
			$stays = AB_MCP_Sync_Field_Refs::unknown( $key ) ? AB_MCP_Sync_Field_Refs::stays( $value, isset( $item['numbers'] ) && is_array( $item['numbers'] ) ? $item['numbers'] : array(), $map, $key ) : array();
			if ( null === $stays ) {
				$numbers[ $key ]['refusal'] = self::unread( sprintf( 'What the numbers in the meta key %s name on this site could not be read.', $key ) );
			} elseif ( array() !== $stays ) {
				$known                      = array_values( array_filter( $stays, static fn( $one ) => '' !== $one['space'] ) );
				$numbers[ $key ]['refusal'] = array() === $known ? self::open_numbers( $key, array_column( $stays, 'id' ) ) : self::locked( '*:possible_reference', self::missing_text( $known ), self::field_facts( $key, $known ) );
			}
			return null;
		}
		$id = AB_MCP_Sync_Field_Refs::id( $value );
		if ( null === $id ) {
			/* translators: %s: where the lock lies in the object, as the canonical form names it (meta:…, post_content). */
			$spelling = self::locked( '*:reference_spelling', sprintf( __( 'The object of the staging site, at %s.', 'alphabridge-mcp' ), 'meta:' . $key ) );
			if ( '' === $acf ) {
				return $spelling;
			}
			// No reference in the form either (AB_MCP_Sync_Db_Kind::field_form()): it holds the post only where a step would write it.
			$numbers[ $key ]['refusal'] = $spelling;
			return null;
		}
		if ( 0 === $id ) {
			return $value;
		}
		$space   = $target['space'];
		$mapped  = isset( $map[ $space ][ $id ] ) ? (int) $map[ $space ][ $id ] : null;
		$missing = array( array( 'space' => $space, 'id' => $id ) );
		$refusal = self::locked( 'post:field_unmapped', self::missing_text( $missing ), self::field_facts( $key, $missing ) );
		$unread  = sprintf( 'What the number in the meta key %s names on this site could not be read.', $key );
		$there   = array() !== array_filter(
			isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array(),
			static fn( $ref ) => 'meta:' . $key === ( $ref['at'] ?? null ) && $space === ( $ref['space'] ?? null ) && $id === (int) ( $ref['id'] ?? 0 )
		);
		if ( ! $there ) {
			// It names nothing on the staging site: never written, and what
			// this site holds there stays as it reads it.
			$same = $mapped ?? $id;
			$here = AB_MCP_Sync_Field_Refs::here( $target, $same );
			if ( null === $here ) {
				return self::unread( $unread );
			}
			$numbers[ $key ]['refusal']      = $refusal;
			$numbers[ $key ]['as'][ $value ] = $here ? AB_MCP_Sync_Canon::ref( $space, $same ) : (string) $same;
			return (string) $same;
		}
		if ( null === $mapped ) {
			// One the same run makes before: the boundary maps it.
			return isset( $ctx['pending'][ $space ][ $id ] ) ? '0' : $refusal;
		}
		$here = AB_MCP_Sync_Field_Refs::here( $target, $mapped );
		if ( null === $here ) {
			return self::unread( $unread );
		}
		return $here ? (string) $mapped : $refusal;
	}

	/**
	 * The refusal of a field whose numbers are open, as the report has not
	 * every package of the inventory: the lock without its reason, which
	 * would claim that a number names an object, and the way to the rest of
	 * the packages, for the assistant.
	 *
	 * @param string $key Meta key.
	 * @param int[]  $ids The numbers.
	 * @return WP_Error
	 */
	private static function open_numbers( $key, array $ids ) {
		$text = sprintf( 'Not written (*:possible_reference): the report does not have every package of the inventory of the staging site, so it is open whether a number in the meta key %1$s names an object there (%2$s). Fetch the series from the first missing package on: on the staging site call wp_site_export with purpose=inventory and the cursor of the package before it (none for the first), then with each new cursor until it gives none, and take each package over here with wp_site_import_chunk. Then call wp_site_diff with all packages of that one series and plan again (wp_site_push action=plan).', $key, implode( ', ', array_slice( $ids, 0, 5 ) ) );
		$lock = array_diff_key( AB_MCP_Sync_Kinds::lock( '*', 'possible_reference' ), array( 'reason' => true ) );
		return new WP_Error(
			'ab_mcp_sync_locked',
			$text,
			array(
				'lock'  => $lock + array( 'at' => $text ),
				'facts' => self::field_facts( $key, array() ),
			)
		);
	}

	/**
	 * The target form with the numbers of number_of() that name nothing on
	 * the staging site as the form of this site has them.
	 *
	 * @param array $target  Target form.
	 * @param array $numbers number_of().
	 * @return array
	 */
	public static function numbers_here( array $target, array $numbers ) {
		$target = AB_MCP_Sync_Acf::list_nodes( $target, $numbers );
		foreach ( isset( $target['meta'] ) && is_array( $target['meta'] ) ? $target['meta'] : array() as $i => $node ) {
			if ( isset( $node[0], $node[1] ) && is_string( $node[0] ) && is_string( $node[1] ) && isset( $numbers[ $node[0] ]['as'][ $node[1] ] ) ) {
				$target['meta'][ $i ][1] = $numbers[ $node[0] ]['as'][ $node[1] ];
			}
		}
		return $target;
	}

	/**
	 * The refusal of the first key a step writes whose number must not go
	 * (number_of()), for the checks before the first part.
	 *
	 * @param array    $prepared target_of().
	 * @param string[] $keys     The keys the step writes.
	 * @return WP_Error|null
	 */
	public static function numbers_refusal( array $prepared, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $prepared['numbers'][ $key ]['refusal'] ) ) {
				return $prepared['numbers'][ $key ]['refusal'];
			}
		}
		return null;
	}

	/**
	 * The refusal of a post for a field of ACF its step would write but not
	 * as it is there, for the checks before the first part. The value and the
	 * reference are one thing: where the step writes one of them, the value is
	 * judged, also one that is the same on both sites (a kind the takeover does
	 * not bring, AB_MCP_Sync_Acf::goes(); a number that must not go,
	 * number_of()); and no value stands beside a reference it was not read by,
	 * one of the copy beside one only this site has or the other way round,
	 * nor stays one of the two where the other goes. Then a block of ACF in a
	 * content the step changes, whose numbers nobody rewrites. A field that is
	 * the same on both sites holds nothing.
	 *
	 * @param array      $prepared target_of().
	 * @param string[]   $keys     The keys the step writes.
	 * @param int|null   $live_id  The post here, null for a new one.
	 * @param array|null $live     Its row.
	 * @param array|null $current  current() of it.
	 * @return WP_Error|null
	 */
	private static function acf_refusal( array $prepared, array $keys, $live_id, $live, $current ) {
		$here = is_array( $current ) ? AB_MCP_Sync_Acf::fields( $current['meta'], $prepared['type'] ) : array();
		foreach ( ( $prepared['acf'] ?? array() ) + $here as $name => $field ) {
			$name = (string) $name;
			$to   = self::targets( $prepared, $name );
			$from = is_array( $current ) ? self::meta_values( $current, $name ) : array();
			$goes = array_intersect( array( $name, '_' . $name ), $keys );
			// Where each row comes from: this site, the copy, or taken away; '' for a row neither site has.
			list( $value, $ref ) = array_map(
				static fn( $row ) => in_array( $row, $prepared['site'] ?? array(), true ) ? 'here' : ( array() !== self::targets( $prepared, $row ) ? 'copy' : ( in_array( $row, $goes, true ) ? 'gone' : '' ) ),
				array( $name, '_' . $name )
			);
			$torn = '' !== $value && '' !== $ref && $value !== $ref && ( 'here' !== $value || array() !== $goes );
			$fits = ! $torn && ( array() === $goes || '' === $value || AB_MCP_Sync_Acf::goes( $field, $to ) );
			if ( $fits && array() !== $goes && isset( $prepared['numbers'][ $name ]['refusal'] ) ) {
				return $prepared['numbers'][ $name ]['refusal'];
			}
			if ( $fits || ( array() === $goes && 'unknown' === $field[1] ) ) {
				continue;
			}
			return self::locked(
				is_array( $current ) ? self::meta_lock( (int) $live_id, $name, self::meta_ops( $to, $from )[0] . '_post_meta' ) : 'post:create_with_object_meta',
				/* translators: %s: the name of a field. */
				sprintf( __( 'The field %s of Advanced Custom Fields is of a type the takeover does not bring, or only one of its two rows would go.', 'alphabridge-mcp' ), $name ),
				self::field_facts( $name, array() )
			);
		}
		$content = $prepared['postarr']['post_content'];
		return ( null === $live || $live['post_content'] !== $content ) && AB_MCP_Sync_Acf::in_blocks( $content )
			? self::locked( '*:meta_without_rule', __( 'The content holds a block of Advanced Custom Fields, whose fields the takeover does not read.', 'alphabridge-mcp' ) )
			: null;
	}

	/**
	 * The bytes the metadata API stores for a value handed to it.
	 *
	 * @param string|array $value Value.
	 * @return string
	 */
	public static function stored_form( $value ) {
		return is_array( $value ) ? serialize( $value ) : (string) $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- as maybe_serialize() stores an array.
	}

	/**
	 * The bytes WordPress stores for what sanitize_meta() gave back
	 * (update_metadata(), add_metadata(): maybe_serialize(), then $wpdb
	 * writes a scalar as its text: a bool as '1' or '', a number as PHP
	 * writes it); null where it stores no such bytes (NULL, or a value no
	 * column holds), which no target equals (fail closed).
	 *
	 * @param mixed $value What sanitize_meta() gave back.
	 * @return string|null
	 */
	public static function db_form( $value ) {
		$value = maybe_serialize( $value );
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		return is_scalar( $value ) ? (string) $value : null;
	}

	/**
	 * @param int    $id   Post (or term).
	 * @param string $key  Key.
	 * @param string $type The meta type: post or term.
	 * @return string[]|null The values now, by row.
	 */
	public static function meta_values_now( $id, $key, $type = 'post' ) {
		$rows = AB_MCP_Sync_Rows::meta( (string) $type, (int) $id );
		if ( null === $rows ) {
			return null;
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( $row['key'] === (string) $key ) {
				$out[] = $row['value'];
			}
		}
		return $out;
	}

	/**
	 * The login of the user a reference of the line names at a place.
	 *
	 * @param array  $line Line.
	 * @param string $at   Where (post_author).
	 * @return string|null
	 */
	public static function login_of( array $line, $at ) {
		foreach ( isset( $line['refs'] ) && is_array( $line['refs'] ) ? $line['refs'] : array() as $ref ) {
			if ( 'user' === ( $ref['space'] ?? null ) && (string) $at === (string) ( $ref['at'] ?? '' ) && isset( $ref['login'] ) && is_string( $ref['login'] ) && '' !== $ref['login'] ) {
				return $ref['login'];
			}
		}
		return null;
	}

	/**
	 * @param string $login  Login.
	 * @param array  $ctx    Context, with users (login => id) as a cache.
	 * @param bool   $unread Set: whether the database refused to say it, so that null says nothing.
	 * @return int|null
	 */
	public static function user_by_login( $login, array $ctx, &$unread = false ) {
		$unread = false;
		if ( isset( $ctx['users'][ $login ] ) ) {
			return (int) $ctx['users'][ $login ];
		}
		$user = AB_MCP_Sync_Rows::heard( static fn() => get_user_by( 'login', $login ), $unread );
		if ( is_object( $user ) && isset( $user->ID ) && (int) $user->ID > 0 ) {
			$unread = false;
			return (int) $user->ID;
		}
		return null;
	}

	/**
	 * Whether WordPress shows an attachment of this site as an image, as
	 * set_post_thumbnail() asks it; null where the database refused to say it.
	 * For the kind attachment as well (the poster of a video).
	 *
	 * @param int $id The attachment here.
	 * @return bool|null
	 */
	public static function shows_image( $id ) {
		$type = AB_MCP_Sync_Rows::post_type_of( (int) $id );
		if ( null === $type || 'attachment' !== $type ) {
			return null === $type ? null : false;
		}
		$image = AB_MCP_Sync_Rows::heard( static fn() => (string) wp_get_attachment_image( (int) $id, 'thumbnail' ), $unread );
		return '' === $image && $unread ? null : '' !== $image;
	}

	/**
	 * Whether a menu of this site adds pages of the top level by itself
	 * (_wp_auto_add_pages_to_menu(): the option nav_menu_options, read from
	 * its row, and only the menus that are here); one that does not read
	 * counts as yes (menu_adds()).
	 *
	 * @return bool
	 */
	public static function menu_adds_pages() {
		return false !== self::menu_adds();
	}

	/**
	 * As menu_adds_pages(), null where its row or its value does not read, so
	 * that the check before the first write says that and no rule.
	 *
	 * @return bool|null
	 */
	private static function menu_adds() {
		$row = AB_MCP_Sync_Rows::option( 'nav_menu_options' );
		if ( ! is_array( $row ) ) {
			// Not there: no automatic.
			return null === $row ? null : false;
		}
		$read = AB_MCP_Sync_Canon::unserialized( $row['value'] );
		if ( ! $read['ok'] ) {
			return null;
		}
		$adds = is_array( $read['value'] ) ? ( $read['value']['auto_add'] ?? null ) : null;
		if ( empty( $adds ) || ! is_array( $adds ) ) {
			// As the core reads it: no list, no automatic.
			return false;
		}
		// Only a menu that is still here adds pages: WordPress leaves the
		// number of a deleted one in the list until it saves another menu.
		$there = AB_MCP_Sync_Rows::there( 'term', array_filter( $adds, 'is_scalar' ) );
		return null === $there ? null : array() !== $there;
	}

	/**
	 * A value of the package as bytes (the byte form of the canon decoded).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function bytes( $value ) {
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_array( $value ) && isset( $value['~b'] ) && is_string( $value['~b'] ) ) {
			$bytes = base64_decode( $value['~b'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the byte form of the canonical form.
			return is_string( $bytes ) ? $bytes : '';
		}
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The references without a counterpart that are not pending (B1).
	 *
	 * @param array[] $missing space, id.
	 * @param array   $pending space => staging id => true.
	 * @return array[]
	 */
	public static function unresolved( array $missing, array $pending ) {
		$out = array();
		foreach ( $missing as $m ) {
			if ( ! isset( $pending[ (string) ( $m['space'] ?? '' ) ][ (int) ( $m['id'] ?? 0 ) ] ) ) {
				$out[] = $m;
			}
		}
		return $out;
	}

	/**
	 * The terms of a post for its step (target_of()): by pair for the
	 * taxonomies of the term kind, by slug for those that are part of the
	 * identity (post_format), sorted. In a run of one piece a term its step
	 * leaves out is never mapped; where the step writes over, its taxonomy
	 * gets the terms the post has here beside those taken over (left_out(),
	 * §3 of plan-t1t2.md: a taxonomy without a term left out is set as on
	 * the staging site).
	 *
	 * @param array $line    The line of the package.
	 * @param array $plan    AB_MCP_Sync_Refs::plan().
	 * @param array $pending space => staging id => true (target_of()).
	 * @param array $single  single_of() (changed: what is left out).
	 * @return array|WP_Error taxonomy => ids or slugs.
	 */
	protected static function terms_of( array $line, array $plan, array $pending, array &$single ) {
		$terms = array();
		foreach ( $line['content']['terms'] as $term ) {
			$taxonomy = self::bytes( $term['taxonomy'] );
			if ( ! in_array( $taxonomy, static::taxonomies(), true ) ) {
				/* translators: %s: a taxonomy. */
				return self::locked( 'post:taxonomy_rule', sprintf( __( 'Taxonomy %s.', 'alphabridge-mcp' ), $taxonomy ) );
			}
			// A relationship of the staging post with a term_order other than
			// 0: the target carries the order (its canonical form, the hash
			// of its terms), wp_set_object_terms() writes every relationship
			// with 0, so the object would deviate after its parts were
			// written. Locked before anything is written, as a relationship
			// of the post here (precheck(); GitHub Codex round 7 on free#137,
			// P2: before, the order was dropped here, the step wrote and the
			// object deviated by its hash).
			if ( isset( $term['term_order'] ) && 0 !== (int) $term['term_order'] ) {
				/* translators: 1: term slug, 2: taxonomy, 3: the number term_order holds. */
				return self::locked( 'post:term_order', sprintf( __( 'The term %1$s of %2$s on the post of the staging site carries the term_order %3$d.', 'alphabridge-mcp' ), self::bytes( $term['slug'] ), $taxonomy, (int) $term['term_order'] ) );
			}
			if ( in_array( $taxonomy, static::IDENTITY_TAXONOMIES, true ) ) {
				// The theme and the area are read by the name of their term
				// (NAMED_TAXONOMIES) and written by its slug: a term whose name
				// is not its slug would read back as another theme or area here.
				if ( in_array( $taxonomy, static::NAMED_TAXONOMIES, true ) && ( ! isset( $term['name'] ) || self::bytes( $term['name'] ) !== self::bytes( $term['slug'] ) ) ) {
					/* translators: 1: term slug, 2: taxonomy, 3: term name. */
					return self::locked( 'post:taxonomy_rule', sprintf( __( 'The term %1$s of %2$s on the post of the staging site is named %3$s, and WordPress reads it by its name.', 'alphabridge-mcp' ), self::bytes( $term['slug'] ), $taxonomy, isset( $term['name'] ) ? self::bytes( $term['name'] ) : '(none)' ) );
				}
				$terms[ $taxonomy ][] = self::bytes( $term['slug'] );
				continue;
			}
			// A term a run of one piece leaves out asks no pair (K2); where the
			// step writes over, the taxonomy keeps the terms of this site (K4).
			if ( self::left_out( $single, 'term:' . $taxonomy, 'term', $term['term_id'], $terms, $taxonomy ) ) {
				continue;
			}
			$mapped = AB_MCP_Sync_Refs::mapped_id( $plan, 'term', (int) $term['term_id'] );
			if ( null === $mapped && isset( $pending['term'][ (int) $term['term_id'] ] ) ) {
				// A term the same run creates before this post (a new post in a
				// new category, branch 9): pending for the check before the
				// first write, which asks the right of its taxonomy; the
				// boundary maps it by the pair its step made.
				$plan['missing']       = array();
				$terms[ $taxonomy ]    = isset( $terms[ $taxonomy ] ) ? $terms[ $taxonomy ] : array();
				continue;
			}
			if ( null === $mapped ) {
				/* translators: 1: term ID on the staging site, 2: taxonomy. */
				return self::locked( 'post:reference_unmapped', sprintf( __( 'Term %1$d of the taxonomy %2$s of the staging site.', 'alphabridge-mcp' ), (int) $term['term_id'], $taxonomy ) );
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
	 * What the run of one piece leaves out at the step of this item (T2,
	 * K2 and K4; the list out of the step, AB_MCP_Sync_Single::verdict()):
	 * where the step writes over, the values the post has here at each such
	 * place (kept: ids of terms, values of a meta key) and its form as
	 * live_hash() reads it. Read once, before any number is asked: at the
	 * check before the first write right after the hash of the plan was
	 * compared, at the boundary under the takeover lock, before the same
	 * hash is compared again (AB_MCP_Sync_Engine). Nothing without the mode
	 * (K3), nothing for a new post (a place left out stays empty). The
	 * writer of attachments asks it as well (T2-P2b; the parent of an
	 * attachment kept as its number here, none for 0).
	 *
	 * @param array  $item The item of the plan.
	 * @param array  $ctx  The context of the run (source).
	 * @param string $kind The kind whose form is read (post, attachment).
	 * @return array|WP_Error out, create, kept (place => values), form (null for a new post), left.
	 */
	public static function single_of( array $item, array $ctx, $kind = 'post' ) {
		$single = array(
			'out'    => isset( $item['single']['out'] ) && is_array( $item['single']['out'] ) ? $item['single']['out'] : array(),
			'create' => 'create' === $item['op'],
			'kept'   => array(),
			'form'   => null,
			'left'   => array(),
		);
		if ( array() === $single['out'] || 'update' !== $item['op'] ) {
			return $single;
		}
		$live_id = (int) $item['live_ref'];
		$current = self::current( $live_id );
		if ( ! is_array( $current ) ) {
			// Not read: nothing is written (its error); gone: the check of the
			// post refuses before anything is written (precheck()).
			return null === $current ? $single : $current;
		}
		$read = self::live_read( $live_id, isset( $ctx['source'] ) && is_array( $ctx['source'] ) ? $ctx['source'] : array(), $kind );
		if ( ! is_array( $read ) || empty( $read['complete'] ) || ! isset( $read['form'] ) || ! is_array( $read['form'] ) ) {
			/* translators: %d: post ID. */
			return new WP_Error( 'ab_mcp_sync_rows_unread', sprintf( __( 'A row of the post %d could not be read, so nothing is written for it. Try again; if it keeps failing, the database error log names the cause.', 'alphabridge-mcp' ), $live_id ) );
		}
		foreach ( $single['out'] as $site ) {
			$at   = (string) $site['at'];
			$kept = 0 === strpos( $at, 'term:' ) ? self::term_keys( $current, substr( $at, 5 ) ) : self::meta_values( $current, substr( $at, 5 ) );
			if ( 'post_parent' === $at ) {
				$kept = array_filter( array( (int) $current['row']['post_parent'] ) );
			}
			sort( $kept );
			$single['kept'][ $at ] = $kept;
		}
		$single['form'] = $read['form'];
		return $single;
	}

	/**
	 * Whether the reference at $at to $space $id is one the run of one piece
	 * leaves out (single_of(); K2), asked before its number: then no number
	 * is asked; where the step writes over, the values of this site at the
	 * place go into what the step writes there ($into[ $key ], K4); and the
	 * place is noted with its target, its case and those values (left), in
	 * one go; with the name of its target and why, where the plan gave them
	 * (an image that falls out of the run, case file, T2-P2c). Never true without the mode (K3), never for a place the table
	 * does not leave out (the contents, the parent, AB_MCP_Sync_Single).
	 *
	 * @param array      $single single_of() (changed: left).
	 * @param string     $at     The place (meta:_thumbnail_id, term:<taxonomy>, post_parent).
	 * @param string     $space  post or term.
	 * @param int|string $id     The id of the staging site there.
	 * @param array      $into   What the step writes, by key (changed).
	 * @param string     $key    The key of the place in $into.
	 * @return bool
	 */
	public static function left_out( array &$single, $at, $space, $id, array &$into, $key ) {
		foreach ( $single['out'] as $site ) {
			if ( (string) $site['at'] !== (string) $at || (string) $site['space'] !== (string) $space || (int) $site['id'] !== (int) $id ) {
				continue;
			}
			$kept = isset( $single['kept'][ $at ] ) ? $single['kept'][ $at ] : array();
			if ( array() !== $kept ) {
				$into[ $key ] = array_values( array_unique( array_merge( isset( $into[ $key ] ) ? $into[ $key ] : array(), $kept ) ) );
			}
			$single['left'][] = array(
				'at'    => (string) $at,
				'space' => (string) $space,
				'id'    => (int) $id,
				'case'  => is_numeric( $site['case'] ) ? (int) $site['case'] : (string) $site['case'],
				'kept'  => $kept,
			) + ( isset( $site['kind'] ) ? array( 'kind' => (string) $site['kind'] ) : array() ) + array_intersect_key( $site, array_flip( array( 'name', 'why' ) ) );
			return true;
		}
		return false;
	}

	/**
	 * The target form of a step (target_of()): the staging form in this
	 * site's ID space; in a run of one piece without the node of each
	 * reference its step left out, and at each such place the nodes of the
	 * form of this site there, as live_hash() reads them (the step writes
	 * the values of this site there, left_out()). A new post keeps such a
	 * place empty; where it is a post left without a category, the core
	 * gives it the default category of this site with its row (with_row()),
	 * which its form then carries and the place names as kept.
	 *
	 * @param array  $form   The form of the line.
	 * @param array  $map    space => staging id => live id.
	 * @param array  $single single_of(), after the places were asked.
	 * @param array  $terms  The terms the step writes (terms_of()).
	 * @param string $type   The post type.
	 * @return array The target form, and the places left out.
	 */
	public static function piece_form( array $form, array $map, array $single, array $terms, $type ) {
		$left = $single['left'];
		$ats  = array_values( array_unique( array_column( $left, 'at' ) ) );
		foreach ( $left as $site ) {
			$form = self::form_place( $form, $site['at'], $site['space'], $site['id'], null );
		}
		$target = AB_MCP_Sync_Canon::mapped( $form, $map );
		foreach ( is_array( $single['form'] ) ? $ats : array() as $at ) {
			$target = self::form_place( $target, $at, null, null, $single['form'] );
		}
		if ( $single['create'] && 'post' === (string) $type && in_array( 'term:category', $ats, true ) && empty( $terms['category'] ) ) {
			$default = (int) get_option( 'default_category' );
			$target  = self::form_place( $target, 'term:category', null, null, array( 'terms' => AB_MCP_Sync_Canon::set( array( array( 't' => 'category', 'r' => AB_MCP_Sync_Canon::ref( 'term', $default ), 'o' => 0 ) ) ) ) );
			foreach ( $left as $k => $site ) {
				$left[ $k ]['kept'] = 'term:category' === $site['at'] ? array( $default ) : $site['kept'];
			}
		}
		return array( $target, $left );
	}

	/**
	 * One place of a form (piece_form()): with $space and $id, the node that
	 * names that reference taken out; with $from, the nodes of that form at
	 * the place put in (meta at the position of its key, terms into the set,
	 * each once; the parent of an attachment, none taken out).
	 *
	 * @param array       $form  A form.
	 * @param string      $at    meta:<key>, term:<taxonomy> or post_parent.
	 * @param string|null $space The space of the reference to take out.
	 * @param int|null    $id    Its id.
	 * @param array|null  $from  The form whose nodes are put in.
	 * @return array
	 */
	private static function form_place( array $form, $at, $space, $id, $from ) {
		if ( 'post_parent' === (string) $at ) {
			$form['row']['post_parent'] = null === $from ? '0' : ( $from['row']['post_parent'] ?? '0' );
			return $form;
		}
		$name  = substr( (string) $at, 5 );
		$terms = 0 === strpos( (string) $at, 'term:' );
		$of    = static function ( $node ) use ( $terms, $name ) {
			return is_array( $node ) && ( $terms ? isset( $node['t'] ) && $node['t'] === $name : isset( $node[0] ) && $node[0] === $name );
		};
		$names = static function ( $node ) use ( $terms, $space, $id ) {
			$ref = $terms ? ( $node['r'] ?? null ) : ( $node[1] ?? null );
			return is_array( $ref ) && ( $ref['~ref'] ?? null ) === $space && (int) ( $ref['id'] ?? 0 ) === (int) $id;
		};
		$list = $terms ? ( $form['terms']['~set'] ?? array() ) : ( $form['meta'] ?? array() );
		$add  = null === $from ? array() : array_values( array_filter( $terms ? ( $from['terms']['~set'] ?? array() ) : ( $from['meta'] ?? array() ), $of ) );
		if ( null === $from ) {
			$list = array_values( array_filter( $list, static fn( $node ) => ! ( $of( $node ) && $names( $node ) ) ) );
		} elseif ( $terms ) {
			// A set: each relationship once (one taken over and kept here alike).
			$once = array();
			foreach ( array_merge( $list, $add ) as $node ) {
				$once[ AB_MCP_Sync_Canon::encode( $node ) ] = $node;
			}
			$list = array_values( $once );
		} else {
			// The meta in the order of their keys, as the form of a post has them.
			$out = array();
			foreach ( $list as $node ) {
				if ( array() !== $add && isset( $node[0] ) && is_string( $node[0] ) && strcmp( $node[0], $name ) > 0 ) {
					$out = array_merge( $out, $add );
					$add = array();
				}
				$out[] = $node;
			}
			$list = array_merge( $out, $add );
		}
		if ( $terms ) {
			$form['terms'] = AB_MCP_Sync_Canon::set( $list );
		} else {
			$form['meta'] = $list;
		}
		return $form;
	}

	/**
	 * @param array[] $missing The references without a counterpart.
	 * @return string
	 */
	public static function missing_text( array $missing ) {
		$out = array();
		foreach ( array_slice( $missing, 0, 5 ) as $m ) {
			$out[] = (string) ( $m['space'] ?? '?' ) . ' ' . (int) ( $m['id'] ?? 0 );
		}
		/* translators: %s: the references (post 12, term 4, …), separated by commas. */
		return sprintf( __( 'References without a counterpart on this site: %s.', 'alphabridge-mcp' ), implode( ', ', $out ) );
	}

	/**
	 * The first lock the line of a package carries, as a refusal, or null
	 * (branch 9): what the canonical form found in the staging object (a
	 * page builder that is not released, decision 31; a type the table
	 * locks, such as a changeset, decision 30; a value it cannot read, a
	 * credential in a field). The report holds such an object back already;
	 * the writer refuses it as well, before anything is written, so no path
	 * past the report writes it.
	 *
	 * @param array $line The line of the package.
	 * @return WP_Error|null
	 */
	public static function line_lock( array $line ) {
		$locks = isset( $line['locks'] ) && is_array( $line['locks'] ) ? $line['locks'] : array();
		foreach ( $locks as $lock ) {
			if ( is_array( $lock ) && isset( $lock['key'], $lock['stage'], $lock['reason'] ) && is_string( $lock['key'] ) ) {
				return self::refusal(
					array(
						'key'    => $lock['key'],
						'stage'  => (string) $lock['stage'],
						'reason' => (string) $lock['reason'],
					),
					isset( $lock['at'] ) && is_string( $lock['at'] )
						/* translators: %s: where the lock lies in the object, as the canonical form names it (meta:…, post_content). */
						? sprintf( __( 'The object of the staging site, at %s.', 'alphabridge-mcp' ), $lock['at'] )
						: __( 'The object of the staging site, at its form.', 'alphabridge-mcp' ),
					array_filter( array( 'builder' => AB_MCP_Sync_Builder_Lock::named( $lock ) ) )
				);
			}
		}
		return array() === $locks ? null : self::locked( 'post:lock_unread', __( 'The object of the staging site carries a lock this version does not read.', 'alphabridge-mcp' ) );
	}

	/**
	 * The locks of the canonical form of an object of this site, as a
	 * refusal, or null (the mirror of line_lock() for the live side): what
	 * the report holds back on this side, checked under the lock of the
	 * boundary as well.
	 *
	 * @param array|null $read The result of AB_MCP_Sync_Kind::canonical().
	 * @param string     $what The object, a whole sentence in the language of
	 *                         the site («The object is the post 5 of this site.»).
	 * @return WP_Error|null
	 */
	public static function read_lock( $read, $what ) {
		if ( ! is_array( $read ) || empty( $read['locks'] ) || ! is_array( $read['locks'] ) ) {
			return null;
		}
		foreach ( $read['locks'] as $lock ) {
			if ( is_array( $lock ) && isset( $lock['key'], $lock['stage'], $lock['reason'] ) && is_string( $lock['key'] ) ) {
				return self::refusal(
					array(
						'key'    => $lock['key'],
						'stage'  => (string) $lock['stage'],
						'reason' => (string) $lock['reason'],
					),
					isset( $lock['at'] ) && is_string( $lock['at'] )
						/* translators: 1: the object, a whole sentence in the language of the site (The object is the menu 4 of this site.), 2: where the lock lies in it, as the canonical form names it (meta:…). */
						? sprintf( __( '%1$s The lock lies at %2$s.', 'alphabridge-mcp' ), (string) $what, $lock['at'] )
						/* translators: %s: the object, a whole sentence in the language of the site (The object is the menu 4 of this site.). */
						: sprintf( __( '%s The lock lies at its form.', 'alphabridge-mcp' ), (string) $what ),
					array_filter( array( 'builder' => AB_MCP_Sync_Builder_Lock::named( $lock ) ) )
				);
			}
		}
		/* translators: %s: the object, a whole sentence in the language of the site (The object is the menu 4 of this site.). */
		return self::locked( 'post:lock_unread', sprintf( __( '%s It carries a lock this version does not read.', 'alphabridge-mcp' ), (string) $what ) );
	}

	/**
	 * A refusal with a lock as the table or the canonical form names it.
	 *
	 * @param array  $lock   key, stage, reason (the reason as the table of
	 *                       the locks names it: English, compared across
	 *                       sites, AB_MCP_Sync_Import).
	 * @param string $detail What was found, a whole sentence (or several) in
	 *                       the language of the site, set in as it is. The
	 *                       callers of locked() hand it over the same way.
	 * @param array  $facts  locked().
	 * @return WP_Error
	 */
	private static function refusal( array $lock, $detail, array $facts = array() ) {
		$reason = AB_MCP_Sync_Said::text( $lock['reason'] );
		// The stage of the lock stays in the data and is no word of the
		// sentence the answer shows (the steering 14.12. 07:56); what a step
		// stores keeps the words results stored before, with the stage
		// (stored(); Codex on Z8b F3).
		/* translators: 1: the key of the lock (post:…), 2: its reason, a whole sentence in the language of the site, 3: what was found, a whole sentence in the language of the site (The option blogname is not on this site.). */
		$shown = sprintf( __( 'Not written (%1$s): %2$s %3$s Use the editor in wp-admin to take this object over by hand, or leave it out of the plan.', 'alphabridge-mcp' ), $lock['key'], $reason, (string) $detail );
		/* translators: 1: the key of the lock (post:…), 2: the stage that brings it (Z8d, …), 3: its reason, a whole sentence in the language of the site, 4: what was found, a whole sentence in the language of the site (The option blogname is not on this site.). */
		self::$stored[ $shown ] = sprintf( __( 'Not written (%1$s, from %2$s): %3$s %4$s Use the editor in wp-admin to take this object over by hand, or leave it out of the plan.', 'alphabridge-mcp' ), $lock['key'], $lock['stage'], $reason, (string) $detail );
		return new WP_Error( 'ab_mcp_sync_locked', $shown, array( 'lock' => $lock + array( 'at' => (string) $detail ) ) + ( array() === $facts ? array() : array( 'facts' => $facts ) ) );
	}

	/**
	 * The words a step stores for a text (the engine: a finding of the
	 * check, the message of a failed step): each refusal of this request in
	 * it as results stored it before, with the stage of its lock (Codex on
	 * Z8b F3); the answer shows the text without (refusal()).
	 *
	 * @param string $text The text as the answer shows it.
	 * @return string
	 */
	public static function stored( $text ) {
		return array() === self::$stored ? (string) $text : strtr( (string) $text, self::$stored );
	}

	/**
	 * A refusal with the lock of its stage (AB_MCP_Sync_Kinds::LOCKS).
	 *
	 * A lock is a rule of the object itself: what could not be read (unread())
	 * and what the account may not do (rights()) is none, since the click of a
	 * person leaves a locked piece and goes on with the others.
	 *
	 * @param string $key    Lock key (post:…).
	 * @param string $detail What was found, a whole sentence in the language of the site.
	 * @param array  $facts  What the sentence for a person names, each a text: slug, the address not free here; field and space (field_facts()); file, the path where another file lies here.
	 * @return WP_Error
	 */
	public static function locked( $key, $detail, array $facts = array() ) {
		$parts = explode( ':', $key, 2 );
		$lock  = AB_MCP_Sync_Kinds::lock( $parts[0], isset( $parts[1] ) ? $parts[1] : '' );
		if ( null === $lock ) {
			$lock = array(
				'key'    => $key,
				'stage'  => 'Z8d',
				'reason' => 'Not carried to its end in this version.',
			);
		}
		return self::refusal( $lock, $detail, $facts );
	}

	/**
	 * The refusal where this site could not read what the check asks: no lock
	 * (locked()), nothing is decided on it. For the journal and the assistant.
	 *
	 * @param string $detail What did not read, a whole sentence.
	 * @param string $code ab_mcp_sync_rows_unread, or ab_mcp_sync_files_unread for the files of an attachment.
	 * @return WP_Error
	 */
	public static function unread( $detail, $code = 'ab_mcp_sync_rows_unread' ) {
		return new WP_Error( (string) $code, (string) $detail . ' So nothing is decided on it and nothing is written. Plan the run again (wp_site_push action=plan); if it stays, check the database error log and the rights of the uploads folder.' );
	}

	/**
	 * The facts of a lock at a meta field (locked()): its key, and what it
	 * names that has no counterpart here: post for a page, a post or an image
	 * alone, else term, or '' for nothing; and what Advanced Custom Fields
	 * calls the field for a person, where it knows it here.
	 *
	 * @param string  $key     Meta key.
	 * @param array[] $missing The references without a counterpart (unresolved()).
	 * @return array{field:string,space:string,label?:string}
	 */
	public static function field_facts( $key, array $missing ) {
		$spaces = array_values( array_unique( array_map( static fn( $one ): string => (string) ( $one['space'] ?? '' ), $missing ) ) );
		return array(
			'field' => (string) $key,
			'space' => array() === $spaces ? '' : ( array( 'post' ) === $spaces ? 'post' : 'term' ),
		) + array_filter( array( 'label' => AB_MCP_Sync_Acf::label( $key ) ), 'strlen' );
	}

	/**
	 * @param string $what What the account may not do, a whole sentence in
	 *                     the language of the site, with the capability in
	 *                     parentheses («This account may not change the
	 *                     menus of this site (edit_theme_options).»).
	 * @return WP_Error
	 */
	public static function rights( $what ) {
		/* translators: %s: what the account may not do, a whole sentence in the language of the site with the capability in parentheses (This account may not change the menus of this site (edit_theme_options).). */
		return new WP_Error( 'ab_mcp_sync_rights', sprintf( __( 'Not written: %s Connect with an account that may, or leave the object out of the plan.', 'alphabridge-mcp' ), $what ), array( 'needs' => $what ) );
	}

	/**
	 * @param string $key Key.
	 * @return WP_Error
	 */
	public static function meta_refused( $key ) {
		/* translators: %s: meta key. */
		return new WP_Error( 'ab_mcp_sync_write_failed', sprintf( __( 'The meta %s was not written: a filter of this site refused it, or the database did. Nothing more of the step is written; ask the site administrator which plugin holds it.', 'alphabridge-mcp' ), $key ) );
	}
}
