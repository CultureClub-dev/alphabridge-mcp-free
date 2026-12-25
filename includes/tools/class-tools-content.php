<?php
/**
 * Content tools: posts, pages, custom post types and revisions.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tools-base.php';
require_once dirname( __DIR__ ) . '/builders/class-builders.php';
require_once __DIR__ . '/class-duplicate-meta.php';

/**
 * Class AB_MCP_Tools_Content
 */
class AB_MCP_Tools_Content extends AB_MCP_Tools_Base {

	/**
	 * The least lead a post is scheduled with, in seconds. WordPress publishes
	 * a "future" post at once whenever it is saved less than a minute before
	 * its date. A schedule closer than a few minutes could be lost that way to
	 * a save still running a minute later, or to a second save another plugin
	 * makes of the same post while this one is written. Five minutes leave room
	 * for either.
	 */
	const SCHEDULE_LEAD = 300;

	/**
	 * The date field of wp_update_post, shared with an edition that registers
	 * the tool again, so both describe the same rules.
	 */
	const UPDATE_DATE_DESCRIPTION = 'New publish date. Site time as "Y-m-d H:i:s" (or "Y-m-d H:i", "Y-m-d"), or RFC 3339 with an offset, the form of the dates this plugin returns, e.g. "2026-10-02T09:00:00+02:00". Times that do not exist in the site\'s timezone (clocks skip them) are refused, as is a time where the clocks go back that WordPress would read as the other of the two. A date alone never changes the status: a save that would publish the post or take it off the site is refused unless that status is passed as well, and a post is scheduled only for a date at least five minutes ahead.';

	/**
	 * The meta field of wp_create_post and wp_update_post, shared with an
	 * edition that registers the tools again, so both describe the same rule.
	 */
	const META_DESCRIPTION = 'Key/value custom fields to set. Keys are stored as sanitize_key() writes them (lower case; letters, digits, _ and -). Keys starting with "_", protected or credential-like keys and keys the account may not edit are skipped without an error. Page-builder data (keys such as panels_data, dslc_code or pagelayer-data; filter ab_mcp_builder_markup_meta_keys) takes the unfiltered_html capability, which on a multisite network only a super admin has; without it the call is refused before anything is written.';

	/**
	 * Register tools.
	 *
	 * @param AB_MCP_Tool_Registry $r Registry.
	 */
	public static function register( AB_MCP_Tool_Registry $r ) {

		$r->register(
			'wp_list_posts',
			array(
				'description' => 'List posts, pages or entries of any post type, with filters, sorting and pagination. Returns items: [{id, type, status, title, slug, link, date, modified, author, parent, excerpt, menu_order}] and pagination {page, per_page, total, total_pages}; content is not included (wp_get_post returns it). Only entries the account may read are listed; no match gives an empty list. Needs edit_posts. Read-only. wp_search runs one keyword search across all searchable post types, without paging.',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'type'     => array(
							'type'        => 'string',
							'description' => 'Post type (post, page, any, or a custom type as wp_get_post_types lists it). Default "post". Revisions are listed only with parent set to a post the account may edit.',
							'default'     => 'post',
						),
						'status'   => array(
							'type'        => 'string',
							'description' => 'Post status (publish, draft, pending, private, future, trash, or any: every status except trash, auto-draft and others registered as excluded from search). Default "any".',
							'default'     => 'any',
						),
						'search'   => array( 'type' => 'string', 'description' => 'Keyword search in title, excerpt and content.' ),
						'author'   => array( 'type' => 'integer', 'description' => 'Only entries by this author user id.' ),
						'parent'   => array( 'type' => 'integer', 'description' => 'Only children of this post id; 0 for top-level entries only.' ),
						'per_page' => array( 'type' => 'integer', 'description' => 'Items per page, 1–100; other values are clamped. Default 20.', 'default' => 20 ),
						'page'     => array( 'type' => 'integer', 'description' => 'Page number, starting at 1. Default 1.', 'default' => 1 ),
						'orderby'  => array( 'type' => 'string', 'description' => 'Sort field: date, title, modified, menu_order or ID. Default "date".', 'default' => 'date' ),
						'order'    => array( 'type' => 'string', 'description' => 'ASC (in any letter case) or DESC; any other value counts as DESC. Default "DESC".', 'default' => 'DESC' ),
						'built_with' => array( 'type' => 'string', 'description' => 'Only posts built with this page builder: a builder id as wp_get_post names it in built_with (e.g. "elementor", "kadence", "wpbakery"), "any" for every known builder, or "none" for posts without one. Matched by the builder\'s markers (meta keys, content patterns); each listed item then names the builder found on it.' ),
					),
				),
				'callback'    => array( __CLASS__, 'list_posts' ),
			)
		);

		$r->register(
			'wp_get_post',
			array(
				'description' => 'Get one post, page or entry of any post type by id: the fields of wp_list_posts plus the raw content, public custom fields (meta) and the assigned term names per taxonomy. include_protected=true (requires manage_options) adds the allow-listed protected "_" meta keys such as _elementor_data. For a post built with a page builder or block library, built_with names the builder, how the page is stored and the tools that change it (write_via); where post_content is not what the site shows, its note says so, and wp_get_builder_layout returns the page\'s elements. A revision_id from wp_list_revisions returns that revision. Needs edit_posts and the right to read the post; a password-protected post or a revision needs the right to edit it (for a revision: its post). An unknown id returns a not-found error. Read-only. ' . self::READ_REDACTION_NOTE,
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'                => array( 'type' => 'integer', 'description' => 'Post id, as wp_list_posts or wp_search return it.' ),
						'include_meta'      => array( 'type' => 'boolean', 'description' => 'true includes the public custom fields the account may edit (credential-like keys are left out, and so are keys starting with "_" but for the allow-listed ones include_protected adds). Default true.', 'default' => true ),
						'include_protected' => array( 'type' => 'boolean', 'description' => 'true also returns the allow-listed protected ("_"-prefixed) meta keys (filter ab_mcp_pro_protected_meta_allowlist) the account may edit on this post; other protected keys and credential-like keys stay out. Requires manage_options, also with include_meta=false, which returns no meta. Default false.' ),
					),
				),
				'callback'    => array( __CLASS__, 'get_post' ),
			)
		);

		$r->register(
			'wp_create_post',
			array(
				'description' => 'Create a post, page or entry of a custom post type with title, content, status, excerpt, terms and custom fields; each call creates a new entry, so a repeated call makes a second one. Saved as a draft unless status says otherwise; publish, private and future need the right to publish, and a published entry shows on the site at once where its post type is publicly viewable. WordPress refuses an entry with empty title, content and excerpt for types that support all three, such as posts (empty_content). Returns {created: true, post} with the new entry\'s summary (the fields of wp_list_posts). Needs the right to create entries of the type. Existing entries are changed with wp_update_post, files are added with wp_upload_media.',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'type'    => array( 'type' => 'string', 'description' => 'Post type, as wp_get_post_types lists it. Default "post".', 'default' => 'post' ),
						'title'   => array( 'type' => 'string', 'description' => 'Title. Default empty.' ),
						'content' => array( 'type' => 'string', 'description' => 'Content (HTML or block markup).' ),
						'status'  => array( 'type' => 'string', 'description' => 'draft, publish, pending, private, future. Default "draft". "future" needs a date at least five minutes ahead; "publish" with such a date schedules the post, as in WordPress.' ),
						'excerpt' => array( 'type' => 'string', 'description' => 'Excerpt. Default empty.' ),
						'slug'    => array( 'type' => 'string', 'description' => 'URL slug. Default: WordPress derives it from the title, except for drafts and pending entries, which keep none until a save with another status (publish, private or future). Once the entry is no longer a draft or pending, WordPress adds a numeric suffix to a slug already in use.' ),
						'author'  => array( 'type' => 'integer', 'description' => 'Author user id. Applied only for an account that may edit others\' entries of this type; otherwise, and by default, the connected user is the author.' ),
						'parent'  => array( 'type' => 'integer', 'description' => 'Parent post id, for hierarchical types such as pages. Default 0: none.', 'default' => 0 ),
						'date'    => array( 'type' => 'string', 'description' => 'Publish date. Site time as "Y-m-d H:i:s" (or "Y-m-d H:i", "Y-m-d"), or RFC 3339 with an offset, the form of the dates this plugin returns, e.g. "2026-10-02T09:00:00+02:00". Times that do not exist in the site\'s timezone (clocks skip them) are refused, as is a time where the clocks go back that WordPress would read as the other of the two.' ),
						'meta'    => array( 'type' => 'object', 'description' => self::META_DESCRIPTION ),
						'terms'   => array( 'type' => 'object', 'description' => 'Taxonomy => array of term ids or names, e.g. {"category":["News"]}. A name that does not exist yet is created where the account may manage the taxonomy\'s terms, else left out; a taxonomy whose list holds a term the account may not assign (assign_term) is skipped; unknown taxonomies and taxonomies the account may not assign are skipped without an error.' ),
					),
				),
				'callback'    => array( __CLASS__, 'create_post' ),
			)
		);

		$r->register(
			'wp_update_post',
			array(
				'description' => 'Update an existing post, page or entry of any post type; only the fields passed change. Returns {updated: true, post} with the entry\'s summary (the fields of wp_list_posts), plus builder_note where the new content shows but the page builder may replace it later, and undo. Needs the right to edit the entry; moving it to publish, private or future needs the right to publish. Changes to a published entry show on the site at once; a status change can publish an entry or take it off the site, and giving a trashed entry a status takes it out of the trash. For a revision id, WordPress stores custom fields (meta) on the post the revision belongs to. On a page whose page builder shows its own data, post_content is only a copy: a call with content is refused there before anything is written, with the way to make the change; a call without content still changes the other fields. wp_get_builder_layout returns the outline of such pages. An undo point keeps the previous values of the fields the call changes (title, content, excerpt, status, slug, parent, author, date; with the status also the date, since publishing an undated draft dates it), read just before the write; meta and terms are not part of it. The answer adds undo, the token for wp_undo (null when no snapshot could be taken).',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'      => array( 'type' => 'integer', 'description' => 'Post id.' ),
						'title'   => array( 'type' => 'string', 'description' => 'New title. When omitted, it stays as it is.' ),
						'content' => array( 'type' => 'string', 'description' => 'New content (HTML or block markup); it replaces the whole post_content. When omitted, it stays as it is.' ),
						'status'  => array( 'type' => 'string', 'description' => 'draft, publish, pending, private, future. "future" needs a date at least five minutes ahead. When omitted, the status stays; on a trashed entry any of these takes it out of the trash.' ),
						'excerpt' => array( 'type' => 'string', 'description' => 'New excerpt. When omitted, it stays as it is.' ),
						'slug'    => array( 'type' => 'string', 'description' => 'New URL slug; it changes the permalink where the permalink structure uses slugs. When omitted, it stays as it is.' ),
						'author'  => array( 'type' => 'integer', 'description' => 'New author user id. Applied only for an account that may edit others\' entries of this type; otherwise left as it is.' ),
						'parent'  => array( 'type' => 'integer', 'description' => 'New parent post id; 0 for none. When omitted, it stays as it is.' ),
						'date'    => array( 'type' => 'string', 'description' => self::UPDATE_DATE_DESCRIPTION ),
						'meta'    => array( 'type' => 'object', 'description' => self::META_DESCRIPTION ),
						'terms'   => array( 'type' => 'object', 'description' => 'Taxonomy => array of term ids or names, e.g. {"post_tag":["News"]}. Replaces the post\'s terms in each taxonomy given; other taxonomies keep theirs. A name that does not exist yet is created where the account may manage the taxonomy\'s terms, else left out; a taxonomy whose list holds a term the account may not assign (assign_term) keeps its terms; unknown taxonomies and taxonomies the account may not assign are skipped without an error.' ),
					),
				),
				'callback'    => array( __CLASS__, 'update_post' ),
			)
		);

		$r->register(
			'wp_delete_post',
			array(
				'description' => 'Delete a post, page or entry of any post type: into the trash by default, for good with force=true. Trashing also hides its comments; a trashed entry comes back when wp_update_post gives it a status. An entry already in the trash, a media file, and any entry on a site without a trash are refused without force=true, so a repeated call does not delete for good by itself. Deleting for good also removes its revisions, comments, custom fields and term assignments and cannot be undone. Needs the right to delete the entry. Returns {deleted: true, permanent, id}; an unknown id returns a not-found error. Media files are deleted with wp_delete_media.',
				'capability'  => 'delete_posts',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'    => array( 'type' => 'integer', 'description' => 'Id of the post, page or entry to delete.' ),
						'force' => array( 'type' => 'boolean', 'description' => 'true deletes for good instead of trashing. Default false.' ),
					),
				),
				'callback'    => array( __CLASS__, 'delete_post' ),
			)
		);

		$r->register(
			'wp_list_revisions',
			array(
				'description' => 'List the stored revisions of one post or page, newest first. Returns revisions: [{revision_id, date, author}]; date is when the revision was saved (RFC 3339, site time), author a user id. The list is empty when the post has no revisions or revisions are turned off for it. A revision\'s content is returned by wp_get_post with its revision_id. Needs the right to edit the post.',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => 'Id of the post or page whose revisions are listed.' ) ),
				),
				'callback'    => array( __CLASS__, 'list_revisions' ),
			)
		);

		// Free since 4.9.0, before in Pro only; Pro registers its own over it.
		$r->register(
			'wp_restore_revision',
			array(
				'description' => 'Restore a post to one of its revisions: WordPress copies the revision\'s title, content and excerpt, and meta a plugin registered as revisioned, back onto the post; a new revision can result where revisions are on and the content differs. Terms and status stay as they are. Returns restored and post_id. Needs edit_posts and the right to edit that post; an unknown revision id is a not-found error. No AlphaBridge undo point is recorded; the replaced version normally remains in the post\'s revision list (wp_list_revisions).',
				'open_world'  => true, // replaces the title and content of a post that may be published.
				'capability'  => 'edit_posts',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'revision_id' ),
					'properties' => array( 'revision_id' => array( 'type' => 'integer', 'description' => 'Revision id, as wp_list_revisions returns it; the post it belongs to follows from the revision.' ) ),
				),
				'callback'    => array( __CLASS__, 'restore_revision' ),
			)
		);

		$r->register(
			'wp_duplicate_post',
			array(
				'description' => 'Copy an existing post or page into a new draft, as a starting point for a new page; the original stays unchanged and each call creates another copy. The draft gets the title with " (Copy)" appended, the content, excerpt, parent, menu order and the terms of taxonomies the account may assign (of those, the terms it may assign one by one, assign_term), and, for an account that may edit the original, its custom fields, featured image, page template and page builder layout, so a page built with Elementor, Beaver Builder, SiteOrigin or another builder that stores its layout in post meta stays a builder page. Page builder data holds markup and is copied only with the unfiltered_html capability; a builder\'s keys, its page template included, are copied together or not at all; Elementor element ids are renewed. Never copied: credential-like keys, the original\'s editing state (edit lock, last editor, former slugs, trash data), caches the builder rebuilds, protected keys of other plugins, and a revision\'s meta. Media files cannot be duplicated, and a password-protected post only by an account that may edit it. Returns {duplicated: true, new_id}, the copied and skipped keys (with reasons) and the original\'s builder. Needs the right to read the original and to create entries of its type.',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => 'Id of the post or page to copy.' ) ),
				),
				'callback'    => array( __CLASS__, 'duplicate_post' ),
			)
		);

		$r->register(
			'wp_get_post_meta',
			array(
				'description' => 'Read custom fields (post meta) of one post: one key, or all public keys. Credential-like keys are not available. Keys starting with "_" and keys WordPress marks as protected are not available either, except that include_protected=true (requires manage_options) adds the allow-listed protected keys (page-builder and layout data such as _elementor_data; filter ab_mcp_pro_protected_meta_allowlist); one of those keys can also be asked for by name, under the same right. Keys are returned only where the account may edit the post (and the key). Returns {id, key, value} (with several stored values, the first) or {id, meta: {key: value}} (a key with several values gives a list). An unknown post id returns a not-found error. Read-only. ' . self::READ_REDACTION_NOTE . ' wp_get_post returns the same keys along with the post; page builder layouts are read with wp_get_builder_layout, SEO fields with wp_seo_get.',
				'capability'  => 'edit_posts',
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id' ),
					'properties' => array(
						'id'                => array( 'type' => 'integer', 'description' => 'Post id.' ),
						'key'               => array( 'type' => 'string', 'description' => 'One meta key to read. When omitted, all public keys are read. A key the post does not have returns an empty value, or the default a plugin registered for it. A protected ("_") key is answered only when it is allow-listed (filter ab_mcp_pro_protected_meta_allowlist) and the account has manage_options.' ),
						'include_protected' => array( 'type' => 'boolean', 'description' => 'true also lists the allow-listed protected ("_"-prefixed) keys in the full listing, those the account may edit on this post; credential-like keys stay out. Requires manage_options. With key, the key alone decides. Default false.' ),
					),
				),
				'callback'    => array( __CLASS__, 'get_post_meta_tool' ),
			)
		);

		// Free since 4.9.0, before in Pro only; Pro registers its own over it.
		$r->register(
			'wp_update_post_meta',
			array(
				'description' => 'Create or overwrite one meta value of a post: every stored value of the key is replaced, so a repeated call leaves the same state. Takes id, key and value (any JSON value; an array or object is stored as a serialized array); the key is stored lower-cased (sanitize_key). Refused: keys starting with "_", credential-like keys and keys the account may not edit. Page-builder data — keys such as panels_data, dslc_code, pagelayer-data, brizy, mfn-page-items or tve_updated_post (filter ab_mcp_builder_markup_meta_keys) — takes the unfiltered_html capability, which on a multisite network only a super admin has. The value is stored as given, backslashes included (\\u0026 in block JSON stays \\u0026). WordPress keeps the meta of a revision on the post it belongs to, so a revision id writes there, with the rights of that post, and id in the answer names that post. Returns updated, id, key, saved_fields (the value as stored afterwards, read again) and undo: the token for wp_undo, which puts every stored row of the key back, or null with undo_note saying why. Where the site stored something else than sent, saved_differs and warning say so; where it stored nothing, the call fails. An unknown post is a not-found error. Needs edit_posts and the right to edit the post. wp_get_post_meta reads the value; wp_update_post sets several keys through its meta field.',
				'open_world'  => true, // post fields, page-builder data included, are shown on the page.
				'capability'  => 'edit_posts',
				'dangerous'   => true,
				'inputSchema' => array(
					'type'       => 'object',
					'required'   => array( 'id', 'key' ),
					'properties' => array(
						'id'    => array( 'type' => 'integer', 'description' => 'Post id.' ),
						'key'   => array( 'type' => 'string', 'description' => 'Meta key; stored lower-cased (sanitize_key).' ),
						'value' => array( 'description' => 'Any JSON value; an array or object is stored serialized. Omitted: an empty string.' ),
					),
				),
				'callback'    => array( __CLASS__, 'update_post_meta_tool' ),
			)
		);

	}

	/* --------------------------------------------------------------- handlers */

	/**
	 * Duplicate a post as a draft.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function duplicate_post( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$src = get_post( self::i( $a, 'id' ) );
		if ( ! $src ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'read_post', $src->ID ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot read this specific post (a private post or another author\'s draft, for example). Connect with an account that may read it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}
		// A copy of a file would have no file behind it, and "draft" makes it
		// "inherit": its title, caption and description would be as visible as
		// its parent — a private file's included.
		if ( 'attachment' === $src->post_type ) {
			return new WP_Error( 'ab_mcp_invalid_type', __( 'Files cannot be duplicated: the copy would have no file, and its title, caption and description would follow the parent\'s visibility. Upload the file again with wp_upload_media instead.', 'alphabridge-mcp' ) );
		}
		// The copy would carry the text into a draft that anyone with the
		// draft's rights can read — the password would be gone.
		if ( ! self::raw_content_allowed( $src ) ) {
			return self::raw_content_error( $src );
		}
		$pto = get_post_type_object( $src->post_type );
		if ( ! $pto || ! current_user_can( $pto->cap->create_posts ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot create entries of this post type. Connect with an account whose role may create them, or ask an administrator for that right.', 'alphabridge-mcp' ) );
		}
		// post_content_filtered holds what SeedProd's editor opens, as JSON
		// (measured 30.09.2026). WordPress runs it through kses for an account
		// without unfiltered_html, which breaks JSON, so it goes with the page
		// builder data, under the same rights.
		$filtered      = (string) ( $src->post_content_filtered ?? '' );
		$copy_filtered = '' !== $filtered && current_user_can( 'edit_post', $src->ID ) && current_user_can( 'unfiltered_html' );
		// The source values come out of the database unslashed, and
		// wp_insert_post() expects them slashed — without this a copy of a post
		// whose title holds a backslash loses it. With $wp_error, so a failed
		// insert is reported: the flag used to sit inside wp_slash(), and a
		// failure came back as a copy with the id 0.
		$id = wp_insert_post(
			wp_slash( array(
				'post_type'             => $src->post_type,
				'post_title'            => $src->post_title . ' (Copy)',
				'post_content'          => $src->post_content,
				'post_content_filtered' => $copy_filtered ? $filtered : '',
				'post_excerpt'          => $src->post_excerpt,
				'post_status'           => 'draft',
				'post_parent'           => $src->post_parent,
				'menu_order'            => $src->menu_order,
			) ),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		self::copy_terms( (int) $src->ID, (int) $id, get_object_taxonomies( $src->post_type ) );
		// Custom fields, builder layout, page template and featured image. The
		// read right above is enough for the copy of the post itself, as
		// before; the meta needs the right to edit the original
		// (AB_MCP_Duplicate_Meta::copy()).
		$out = array_merge(
			array(
				'duplicated' => true,
				'new_id'     => (int) $id,
			),
			AB_MCP_Duplicate_Meta::copy( $src, (int) $id )
		);
		if ( '' !== $filtered && ! $copy_filtered ) {
			$out['notes'][] = AB_MCP_Duplicate_Meta::unfiltered_html_disallowed()
				? __( 'The original\'s post_content_filtered (where SeedProd, for one, keeps its layout) was not copied: like page builder data, it needs the unfiltered_html capability, which this site gives to no account, administrators included (DISALLOW_UNFILTERED_HTML in wp-config.php). Where the page builder offers its own copy or template function in wp-admin, use that.', 'alphabridge-mcp' )
				: __( 'The original\'s post_content_filtered (where SeedProd, for one, keeps its layout) was not copied: like page builder data, it needs the right to edit the original and the unfiltered_html capability. Run wp_duplicate_post with such an account to copy it.', 'alphabridge-mcp' );
		}
		return $out;
	}

	/**
	 * Get post meta.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function get_post_meta_tool( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$id = self::i( $a, 'id' );
		if ( ! get_post( $id ) ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		// The rules this reader shares with the answer of wp_update_post_meta
		// (AB_MCP_Undo_Meta_Rules): the post and the keys it shows.
		if ( ! class_exists( 'AB_MCP_Undo_Meta_Rules', false ) ) {
			require_once dirname( __DIR__ ) . '/undo/class-undo-meta-rules.php';
		}
		if ( ! AB_MCP_Undo_Meta_Rules::object_readable( 'post', $id ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot read this specific post (a private post or another author\'s draft, for example). Connect with an account that may read it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}
		$key = self::s( $a, 'key', '' );
		if ( '' !== $key ) {
			// A protected key asked for by name: the allow-listed page-builder
			// and layout keys are answered by the listing's rules
			// (protected_meta_answer()). Credential-like names stay refused
			// below, allow-list or not.
			if ( self::is_protected_post_meta( $key ) && ! self::is_sensitive_meta_key( $key ) ) {
				return self::protected_meta_answer( $id, $key );
			}
			// Of the keys the reader refuses, only credential-like ones are
			// left here.
			if ( AB_MCP_Undo_Meta_Rules::read_refused( 'post', $key ) ) {
				return new WP_Error( 'ab_mcp_protected_meta', __( 'This meta key looks like a credential (a password, a token, a secret or an API key, for example): such keys are not read through this tool for any account, and their values stay on the site. They belong to the plugin that owns them.', 'alphabridge-mcp' ) );
			}
			// Deliberately strict read rule: exposing a key over MCP requires the
			// key's edit capability, which honours auth_callback rules that other
			// plugins registered via register_meta(). WordPress first maps it to
			// edit_post on the post itself (wp-includes/capabilities.php, case
			// 'edit_post_meta'), while this tool lets in accounts that may only
			// read the post: that, not a plugin, is the usual reason.
			if ( ! current_user_can( 'edit_post_meta', $id, $key ) ) {
				return AB_MCP_Guidance::role_refusal( __( 'Your account cannot access this meta key: that takes the right to edit the post itself (an author may read a colleague\'s published post, but not edit it), and the plugin that registered the key can restrict it further. Connect with an account that may edit the post and the key, such as an administrator.', 'alphabridge-mcp' ) );
			}
			return array(
				'id'    => $id,
				'key'   => $key,
				'value' => get_post_meta( $id, $key, true ),
			);
		}
		$protected = self::b( $a, 'include_protected', false );
		if ( $protected && ! current_user_can( 'manage_options' ) ) {
			return self::include_protected_refusal();
		}
		$all  = get_post_meta( $id );
		$flat = array();
		foreach ( $all as $k => $v ) {
			if ( AB_MCP_Undo_Meta_Rules::read_refused( 'post', (string) $k ) || ! current_user_can( 'edit_post_meta', $id, $k ) ) {
				continue;
			}
			$flat[ $k ] = count( $v ) === 1 ? maybe_unserialize( $v[0] ) : array_map( 'maybe_unserialize', $v );
		}
		$out = array(
			'id'   => $id,
			'meta' => $flat,
		);
		if ( $protected ) {
			$out['meta']                    = self::with_protected_meta( $id, $flat );
			$out['meta_includes_protected'] = true;
			$out['protected_meta_note']     = self::protected_meta_note();
		}
		return $out;
	}

	/**
	 * Is this post meta key protected: starting with "_", or marked so by
	 * is_protected_meta() (which a plugin can filter)? Such keys are read
	 * only where they are allow-listed, by an account with manage_options
	 * (protected_meta_answer(), with_protected_meta()).
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	private static function is_protected_post_meta( $key ) {
		$key = (string) $key;
		return '_' === substr( $key, 0, 1 ) || is_protected_meta( $key, 'post' );
	}

	/**
	 * One protected key asked for by name, by the listing's rules: the
	 * post's checks as the reader makes them for every key (done by the
	 * caller), then the allow-list, manage_options (what include_protected
	 * takes) and may_expose_protected(). As AlphaBridge MCP Pro answered it
	 * up to 4.13.
	 *
	 * @param int    $id  Post id.
	 * @param string $key Meta key, as given.
	 * @return array|WP_Error
	 */
	private static function protected_meta_answer( $id, $key ) {
		if ( ! in_array( $key, self::protected_meta_allowlist(), true ) ) {
			return new WP_Error( 'ab_mcp_protected_meta', __( 'This meta key is protected. Of the protected keys only the allow-listed page-builder and layout keys can be read (a site owner extends the list with the ab_mcp_pro_protected_meta_allowlist filter); include_protected=true lists the ones this post has.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Reading a protected meta key requires the manage_options capability, as include_protected does: connect with an administrator account.', 'alphabridge-mcp' ) );
		}
		// The right to edit the post, and for a key a plugin registered its
		// rule on top: the same reason as for a public key.
		if ( ! self::may_expose_protected( $key, $id ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot access this meta key: that takes the right to edit the post itself (an author may read a colleague\'s published post, but not edit it), and the plugin that registered the key can restrict it further. Connect with an account that may edit the post and the key, such as an administrator.', 'alphabridge-mcp' ) );
		}
		return array(
			'id'    => $id,
			'key'   => $key,
			'value' => get_post_meta( $id, $key, true ),
		);
	}

	/**
	 * The public meta the reader already filtered, with the protected keys
	 * of the post appended that may be exposed: allow-listed and covered by
	 * may_expose_protected(). The public keys keep the reader's verdict; a
	 * credential-like key stays out even where a filter allow-lists it, as
	 * it does when asked for by name.
	 *
	 * @param int   $post_id     Post id.
	 * @param array $public_meta Meta map the reader built.
	 * @return array
	 */
	private static function with_protected_meta( $post_id, array $public_meta ) {
		$flat = $public_meta;
		foreach ( get_post_meta( $post_id ) as $k => $v ) {
			$k = (string) $k;
			if ( ! self::is_protected_post_meta( $k ) ) {
				continue; // Public key: keep the reader's verdict.
			}
			if ( self::is_sensitive_meta_key( $k ) || ! self::may_expose_protected( $k, $post_id ) ) {
				continue;
			}
			$flat[ $k ] = count( $v ) === 1 ? maybe_unserialize( $v[0] ) : array_map( 'maybe_unserialize', $v );
		}
		return $flat;
	}

	/**
	 * The refusal of include_protected for an account without manage_options.
	 *
	 * @return WP_Error
	 */
	private static function include_protected_refusal() {
		return AB_MCP_Guidance::role_refusal( __( 'include_protected requires the manage_options capability. Leave it out, or connect with an administrator account.', 'alphabridge-mcp' ) );
	}

	/**
	 * The note of an answer with include_protected.
	 *
	 * @return string
	 */
	private static function protected_meta_note() {
		return __( 'Only allow-listed protected keys are returned. Other plugins\' internal keys are never exposed.', 'alphabridge-mcp' );
	}

	/**
	 * List posts.
	 *
	 * @param array $a Args.
	 * @return array
	 */
	public static function list_posts( $a ) {
		// Revisions can be listed for one post at a time, by someone who may
		// edit it: a wider query would still count them in `total` for
		// everyone else, and a count of matching revisions is a leak of the
		// text. The type is normalised the way WP_Query normalises it.
		if ( 'revision' === sanitize_key( self::s( $a, 'type', 'post' ) ) ) {
			$parent = isset( $a['parent'] ) ? self::i( $a, 'parent' ) : 0;
			if ( $parent <= 0 || ! current_user_can( 'edit_post', $parent ) ) {
				return new WP_Error( 'ab_mcp_forbidden', __( 'Revisions are listed per post, and only for an account that may edit that post: pass its id as parent.', 'alphabridge-mcp' ) );
			}
		}
		$per_page = self::clamp( self::i( $a, 'per_page', 20 ), 1, 100 );
		$order    = strtoupper( self::s( $a, 'order', 'DESC' ) ) === 'ASC' ? 'ASC' : 'DESC';
		$args     = array(
			'post_type'      => self::s( $a, 'type', 'post' ) ?: 'post',
			'post_status'    => self::s( $a, 'status', 'any' ) ?: 'any',
			'perm'           => 'readable',
			's'              => self::s( $a, 'search', '' ),
			'author'         => self::i( $a, 'author', 0 ) ?: '',
			'post_parent'    => isset( $a['parent'] ) ? self::i( $a, 'parent' ) : null,
			'posts_per_page' => $per_page,
			'paged'          => max( 1, self::i( $a, 'page', 1 ) ),
			'orderby'        => self::paged_orderby( self::s( $a, 'orderby', 'date' ) ?: 'date', $order ),
			'order'          => $order,
		);

		// built_with narrows the query in SQL, so total and pages count only
		// matching posts. The condition is added to this one query alone: the
		// WHERE filter looks for its own query var and is removed right after.
		$built  = self::s( $a, 'built_with', '' );
		$filter = null;
		if ( '' !== $built ) {
			$known = array_merge( array( 'any', 'none' ), AB_MCP_Builders::builder_ids() );
			if ( ! in_array( $built, $known, true ) ) {
				return new WP_Error(
					'ab_mcp_invalid_builder',
					/* translators: %s: comma-separated list of accepted values */
					sprintf( __( 'Unknown built_with value. Use one of: %s.', 'alphabridge-mcp' ), implode( ', ', $known ) )
				);
			}
			global $wpdb;
			$where = AB_MCP_Builders::list_where( $built, $wpdb );
			if ( null === $where ) {
				return new WP_Error( 'ab_mcp_db_unavailable', __( 'The built_with filter needs the database, which is not available here. List without built_with and read each post\'s built_with with wp_get_post.', 'alphabridge-mcp' ) );
			}
			$args['ab_mcp_built_with'] = $built;
			$filter = static function ( $sql, $query = null ) use ( $built, $where ) {
				if ( is_object( $query ) && method_exists( $query, 'get' ) && $built === $query->get( 'ab_mcp_built_with' ) ) {
					$sql .= ' AND ' . $where;
				}
				return $sql;
			};
			add_filter( 'posts_where', $filter, 10, 2 );
		}
		try {
			$query = new WP_Query( $args );
		} finally {
			if ( null !== $filter ) {
				remove_filter( 'posts_where', $filter, 10 );
			}
		}

		$items = array();
		foreach ( $query->posts as $post ) {
			// With the gate above, a revision the caller may not edit can only
			// get here through a third-party query filter; the entry is withheld
			// regardless. The counts are WordPress' own and are not corrected —
			// a filter that injects other people's revisions into queries has
			// already decided to reveal them.
			if ( 'revision' === $post->post_type && ! self::raw_content_allowed( $post ) ) {
				continue;
			}
			// Objektbezogener Filter: fremde Drafts/private Posts nicht ausliefern.
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$item = self::post_summary( $post );
			if ( '' !== $built ) {
				$primary            = AB_MCP_Builders::primary( $post );
				$item['built_with'] = null !== $primary ? $primary['id'] : null;
			}
			$items[] = $item;
		}

		return array(
			'items'      => $items,
			'pagination' => array(
				'page'        => max( 1, self::i( $a, 'page', 1 ) ),
				'per_page'    => $per_page,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
			),
		);
	}

	/**
	 * Get one post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function get_post( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$post = get_post( self::i( $a, 'id' ) );
		if ( ! $post ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot read this specific post (a private post or another author\'s draft, for example). Connect with an account that may read it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}

		if ( ! self::raw_content_allowed( $post ) ) {
			return self::raw_content_error( $post );
		}
		// include_protected takes manage_options, also where include_meta
		// leaves the meta out.
		$protected = self::b( $a, 'include_protected', false );
		if ( $protected && ! current_user_can( 'manage_options' ) ) {
			return self::include_protected_refusal();
		}

		$data            = self::post_summary( $post );
		$data['content'] = $post->post_content;
		// Which page builder the post is built with, and — where post_content
		// is not what the site shows — a note pointing to the outline.
		$built = AB_MCP_Builders::built_with( $post );
		if ( null !== $built ) {
			$data['built_with'] = $built;
		}

		if ( self::b( $a, 'include_meta', true ) ) {
			$meta = get_post_meta( $post->ID );
			$flat = array();
			foreach ( $meta as $key => $vals ) {
				if ( '_' === substr( $key, 0, 1 ) || is_protected_meta( $key, 'post' ) || self::is_sensitive_meta_key( $key )
					|| ! current_user_can( 'edit_post_meta', $post->ID, $key ) ) {
					continue; // Skip protected meta and keys the user may not access.
				}
				$flat[ $key ] = count( $vals ) === 1 ? maybe_unserialize( $vals[0] ) : array_map( 'maybe_unserialize', $vals );
			}
			$data['meta'] = $flat;
		}

		$taxes = get_object_taxonomies( $post->post_type );
		$terms = array();
		foreach ( $taxes as $tax ) {
			// Skip non-public taxonomies the user may not read.
			if ( ! self::can_read_taxonomy( get_taxonomy( $tax ) ) ) {
				continue;
			}
			$t = wp_get_object_terms( $post->ID, $tax, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $t ) && $t ) {
				$terms[ $tax ] = $t;
			}
		}
		$data['terms'] = $terms;

		// The allow-listed protected keys go onto the public meta, as
		// wp_get_post_meta lists them with include_protected.
		if ( $protected && isset( $data['meta'] ) ) {
			$data['meta']                    = self::with_protected_meta( (int) $post->ID, (array) $data['meta'] );
			$data['meta_includes_protected'] = true;
			$data['protected_meta_note']     = self::protected_meta_note();
		}

		return $data;
	}

	/**
	 * Create post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function create_post( $a ) {
		$type = self::s( $a, 'type', 'post' ) ?: 'post';
		$pto  = get_post_type_object( $type );
		if ( ! $pto ) {
			return new WP_Error( 'ab_mcp_invalid_type', __( 'Unknown post type. wp_get_post_types lists the post types of this site; pass one of their names as type.', 'alphabridge-mcp' ) );
		}
		// A file created here would have no file behind it: an attachment page
		// and a REST entry with whatever text was given — and "draft" stored as
		// "inherit", public without a parent. Files come with the upload tools.
		if ( 'attachment' === $type ) {
			return new WP_Error( 'ab_mcp_invalid_type', __( 'Files are added with wp_upload_media or wp_upload_media_from_url; wp_create_post would make an attachment without a file.', 'alphabridge-mcp' ) );
		}
		// A parent given as a list would reach WordPress as 1, an unrelated post.
		if ( array_key_exists( 'parent', $a ) && null !== $a['parent'] && ! is_scalar( $a['parent'] ) ) {
			return new WP_Error( 'ab_mcp_invalid_parent', __( 'The parent must be a post id: pass an integer, 0 for none.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( $pto->cap->create_posts ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot create entries of this post type. Connect with an account whose role may create them, or ask an administrator for that right.', 'alphabridge-mcp' ) );
		}
		$refused = self::builder_meta_refusal( $a, null );
		if ( null !== $refused ) {
			return $refused;
		}

		$status = self::s( $a, 'status', 'draft' ) ?: 'draft';
		if ( ! self::is_allowed_status( $status ) ) {
			return new WP_Error( 'ab_mcp_invalid_status', __( 'Unsupported post status. This tool sets draft, pending, publish, private and future; a site owner can allow further statuses with the ab_mcp_allowed_post_statuses filter.', 'alphabridge-mcp' ) );
		}
		// publish, private and future all require the post type's publish capability.
		if ( in_array( $status, array( 'publish', 'private', 'future' ), true ) && ! current_user_can( $pto->cap->publish_posts ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'You cannot publish; use status "draft" or "pending", and someone who may publish can then publish it.', 'alphabridge-mcp' ) );
		}

		$postarr = array(
			'post_type'    => $type,
			'post_title'   => self::s( $a, 'title', '' ),
			'post_content' => self::s( $a, 'content', '' ),
			'post_status'  => $status,
			'post_excerpt' => self::s( $a, 'excerpt', '' ),
			'post_name'    => self::s( $a, 'slug', '' ),
			'post_parent'  => self::i( $a, 'parent', 0 ),
		);
		if ( self::i( $a, 'author', 0 ) && current_user_can( $pto->cap->edit_others_posts ) ) {
			$postarr['post_author'] = self::i( $a, 'author' );
		}
		// One reading of the clock for the whole save. Without a date, a post
		// saved as "publish" or "future" is dated here, both columns from that
		// reading, rather than by WordPress, which would read the site's clock
		// again and derive the UTC date from it — an hour off where the clocks
		// go back. What is checked below is then what is stored. A draft stays
		// undated, as in WordPress.
		$now       = (int) current_time( 'timestamp', true );
		$dated     = '' !== self::s( $a, 'date', '' );
		$at        = self::dates_at( $now );
		$saved_gmt = $at['post_date_gmt'];
		if ( ! $dated && in_array( $status, array( 'publish', 'future' ), true ) ) {
			$postarr['post_date']     = $at['post_date'];
			$postarr['post_date_gmt'] = $at['post_date_gmt'];
		}
		if ( $dated ) {
			$when = self::parse_post_date( self::s( $a, 'date' ) );
			if ( is_wp_error( $when ) ) {
				return $when;
			}
			$postarr['post_date'] = $when['post_date'];
			// Only a date that named its offset fixes the UTC column; a site-time
			// date leaves it to WordPress, as the admin screen does.
			if ( '' !== $when['post_date_gmt'] ) {
				$postarr['post_date_gmt'] = $when['post_date_gmt'];
			}
			$saved_gmt = '' !== $when['post_date_gmt'] ? $when['post_date_gmt'] : self::utc_of_site_time( $when['post_date'] );
		}
		$refusal = self::status_date_refusal( $type, null, $status, $saved_gmt, $dated, $now );
		if ( '' !== $refusal ) {
			return self::status_date_error( $refusal, $saved_gmt );
		}

		// Slashed on the way in. WordPress unslashes what it is given here
		// ("Expected_slashed (everything!)" says wp_insert_post itself), so
		// handing it raw data stores a backslash-bearing value mangled:
		// "C:\Docs" becomes "C:Docs".
		$id = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		self::apply_meta_and_terms( $id, $a );

		return array(
			'created' => true,
			'post'    => self::post_summary( get_post( $id ) ),
		);
	}

	/**
	 * wp_update_post with an undo point (free since 4.9.0, before in Pro
	 * only). The snapshot is taken INSIDE the write — on pre_post_update, the
	 * action wp_insert_post() fires right before its UPDATE query — from an
	 * uncached read, and recorded only after the write succeeded. So what the
	 * undo restores is what this call overwrote: a change someone else made a
	 * moment earlier lands in the snapshot instead of being lost. (A true
	 * version condition does not exist in WordPress; the gap that remains is
	 * the one inside wp_insert_post() itself.) The snapshot holds the fields
	 * the call names — with a date or a status both date columns, since an
	 * undated draft is dated when it is published or scheduled — because what
	 * the call did not touch needs no restoring and a small snapshot stays
	 * inline in the index.
	 *
	 * Pro's AB_MCP_Tools_Content_Pro::update_post() takes its own snapshot
	 * and calls this one as parent::update_post(); a second undo point for
	 * the same change would follow. So a call from a subclass writes without
	 * one, and the subclass records it.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_post( $a ) {
		if ( __CLASS__ !== static::class || ! class_exists( 'AB_MCP_Undo' ) ) {
			return self::write_post( $a );
		}
		$id    = self::i( $a, 'id' );
		$map   = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'status'  => 'post_status',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
			'parent'  => 'post_parent',
			'author'  => 'post_author',
		);
		$asked = array();
		foreach ( $map as $in => $col ) {
			if ( array_key_exists( $in, $a ) ) {
				$asked[] = $col;
			}
		}
		// The date is two columns. It changes when the call gives one, and it
		// can change with the status: an undated draft that is published or
		// scheduled is dated. Both columns go into the snapshot then, so an
		// undo also puts back a draft's missing date.
		if ( array_key_exists( 'date', $a ) || array_key_exists( 'status', $a ) ) {
			$asked[] = 'post_date';
			$asked[] = 'post_date_gmt';
		}
		$before    = null;
		$pw_before = '';
		$calls     = 0;
		$busy      = false;
		$hook      = static function ( $post_id ) use ( $id, $asked, &$before, &$pw_before, &$calls, &$busy ) {
			if ( (int) $post_id !== $id || empty( $asked ) ) {
				return;
			}
			// Every UPDATE of this post counts, a re-entrant one included: two
			// of them mean ours cannot be told apart from the other one.
			++$calls;
			if ( $busy || null !== $before ) {
				return;
			}
			$busy = true;
			// Straight from the table — not through the object cache, which
			// may be stale or suspended, and not through any filter: this is
			// the row the UPDATE is about to replace. (No clean_post_cache()
			// here: it fires hooks of its own, and a hook that writes the post
			// would land back in this closure before any UPDATE ran.)
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the row as stored, right before the UPDATE.
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT post_title, post_content, post_excerpt, post_status, post_name, post_parent, post_author, post_date, post_date_gmt, post_password FROM {$wpdb->posts} WHERE ID = %d", $id ),
				ARRAY_A
			);
			if ( is_array( $row ) ) {
				// Read, never kept: only whether the post has one counts.
				$pw_before = isset( $row['post_password'] ) ? (string) $row['post_password'] : '';
				$before    = array();
				foreach ( $asked as $col ) {
					$before[ $col ] = in_array( $col, array( 'post_parent', 'post_author' ), true )
						? (int) $row[ $col ]
						: (string) $row[ $col ];
				}
			}
			$busy = false;
		};
		// Last in the order, so the snapshot sits right before the UPDATE, after
		// every other pre_post_update hook has had its say.
		add_action( 'pre_post_update', $hook, PHP_INT_MAX, 1 );
		try {
			$res = self::write_post( $a );
		} finally {
			remove_action( 'pre_post_update', $hook, PHP_INT_MAX );
		}
		if ( is_wp_error( $res ) || ! is_array( $res ) ) {
			return $res;
		}

		$res['undo'] = null;
		if ( $calls > 1 ) {
			// The post was UPDATEd more than once inside this one call — another
			// plugin wrote it too — and which write was ours cannot be told
			// apart. No token rather than a wrong one, and the answer says why.
			$res['undo_note'] = __( 'No undo point: the post was written more than once during this call (another plugin updated it as well), so the previous values could not be told apart.', 'alphabridge-mcp' );
		} elseif ( ! empty( $before ) && ! self::pro_undo_takes_post_fields() ) {
			// AlphaBridge MCP Pro 4.5.3 to 4.5.5 registers its own wp_undo over
			// this plugin's, and leaves this wp_update_post in place; its undo
			// knows no undo point of wp_update_post, so a token would be one
			// that neither wp_undo nor wp_undo_discard could use there.
			$res['undo_note'] = __( 'No undo point: AlphaBridge Pro on this site is older than 4.5.6, and its wp_undo cannot reverse a change of wp_update_post. With Pro 4.5.6 or newer this change gets an undo point.', 'alphabridge-mcp' );
		} elseif ( ! empty( $before ) ) {
			$data = array(
				'id'     => $id,
				'fields' => $before,
			);
			// The undo point keeps no password, but notes that the post had
			// one: WordPress drops the password of a post it saves as private,
			// in this call or a later one, and the undo then puts back no
			// status that could show the post without its protection.
			if ( isset( $before['post_status'] ) && '' !== $pw_before ) {
				$data['password_protected'] = true;
			}
			$res['undo'] = AB_MCP_Undo::record(
				array(
					'tool'    => 'wp_update_post',
					'cap'     => 'edit_posts',
					'kind'    => 'post_fields',
					'summary' => sprintf( '#%d: %s', $id, implode( ', ', array_keys( $before ) ) ),
					'items'   => 1,
					'data'    => $data,
				)
			);
		}
		return $res;
	}

	/**
	 * Can the wp_undo that runs on this site reverse an undo point of
	 * wp_update_post? Yes, unless AlphaBridge MCP Pro is loaded with a restore
	 * that does not know the tool (Pro before 4.5.6; it then also registers
	 * its own wp_undo over this plugin's).
	 *
	 * @return bool
	 */
	private static function pro_undo_takes_post_fields() {
		if ( ! class_exists( 'AB_MCP_Pro_Undo_Restore' ) || ! method_exists( 'AB_MCP_Pro_Undo_Restore', 'policy' ) ) {
			return true;
		}
		$policy = AB_MCP_Pro_Undo_Restore::policy();
		return is_array( $policy ) && isset( $policy['wp_update_post'] );
	}

	/**
	 * Update post: the write of wp_update_post, without the undo point.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	private static function write_post( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$id = self::i( $a, 'id' );
		if ( ! get_post( $id ) ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot edit this specific post. Connect with an account that may edit it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}

		$post = get_post( $id );

		// Meta of a revision goes to its post (apply_meta_and_terms()):
		// page-builder keys are judged on that post.
		$owner   = (int) wp_is_post_revision( $id );
		$refused = self::builder_meta_refusal( $a, $owner > 0 ? get_post( $owner ) : $post );
		if ( null !== $refused ) {
			return $refused;
		}

		// On a builder page post_content may be only a copy the site does not
		// show (AB_MCP_Builders::content_update_guard()). A change to content
		// there is refused before anything is written, with the way to make
		// it; other fields stay writable. Where it would show but not last,
		// the save goes ahead and the answer says why.
		$builder_note = '';
		if ( array_key_exists( 'content', $a ) ) {
			$guard = AB_MCP_Builders::content_update_guard( $post );
			if ( null !== $guard ) {
				if ( $guard['block'] ) {
					return new WP_Error( 'ab_mcp_builder_content_copy', $guard['message'], array( 'builder' => $guard['builder'] ) );
				}
				$builder_note = $guard['message'];
			}
		}

		$pto  = get_post_type_object( $post->post_type );
		// For a file, "draft" and "pending" are no way around the right to
		// publish: WordPress stores them as "inherit" (see below).
		$cannot_publish = 'attachment' === $post->post_type
			? __( 'You cannot publish: this status needs the right to publish. For a file, "draft" and "pending" do not help: WordPress stores them as "inherit", so the file follows its parent. Ask someone who can publish.', 'alphabridge-mcp' )
			: __( 'You cannot publish; use status "draft" or "pending", and someone who may publish can then publish it.', 'alphabridge-mcp' );

		// A status given as null or a list is refused like an unknown one: it
		// would reach WordPress as "", which it stores as "draft" — a published
		// post taken off the site by a call that named no status.
		$asked = null;
		if ( array_key_exists( 'status', $a ) ) {
			$new_status = is_scalar( $a['status'] ) ? (string) $a['status'] : '';
			$asked      = $new_status;
			if ( ! self::is_allowed_status( $new_status ) ) {
				return new WP_Error( 'ab_mcp_invalid_status', __( 'Unsupported post status. This tool sets draft, pending, publish, private and future; a site owner can allow further statuses with the ab_mcp_allowed_post_statuses filter.', 'alphabridge-mcp' ) );
			}
			// Moving a post to publish, private or future needs the publish capability.
			if ( in_array( $new_status, array( 'publish', 'private', 'future' ), true )
				&& $new_status !== $post->post_status
				&& ( ! $pto || ! current_user_can( $pto->cap->publish_posts ) ) ) {
				return AB_MCP_Guidance::role_refusal( $cannot_publish );
			}
		}
		// Nor is a parent given as null or a list: it would reach WordPress as
		// 0 — a file taken off its post, a page moved to the top level.
		if ( array_key_exists( 'parent', $a ) && ! is_scalar( $a['parent'] ) ) {
			return new WP_Error( 'ab_mcp_invalid_parent', __( 'The parent must be a post id: pass an integer, 0 for none.', 'alphabridge-mcp' ) );
		}
		// A file shows in its parent's gallery and attached media: another post
		// as its parent needs the right to edit that post, as the upload tools
		// ask — and, as in the REST API, is neither a revision nor a file.
		if ( 'attachment' === $post->post_type && array_key_exists( 'parent', $a ) ) {
			$new_parent = (int) $a['parent'];
			if ( $new_parent > 0 && (int) $post->post_parent !== $new_parent ) {
				$target = get_post( $new_parent );
				if ( ! $target ) {
					return new WP_Error( 'ab_mcp_not_found', __( 'The parent post does not exist. Look it up with wp_list_posts, or pass 0 to attach the file to no post.', 'alphabridge-mcp' ) );
				}
				if ( in_array( $target->post_type, array( 'revision', 'attachment' ), true ) ) {
					return new WP_Error( 'ab_mcp_invalid_parent', __( 'A file cannot be attached to a revision or to another file. Attach it to the post itself (for a revision, the post it belongs to).', 'alphabridge-mcp' ) );
				}
				if ( ! current_user_can( 'edit_post', $new_parent ) ) {
					return AB_MCP_Guidance::role_refusal( __( 'You cannot attach media to that post: your account may not edit it. Choose a post your account may edit, or ask someone who may edit that post.', 'alphabridge-mcp' ) );
				}
			}
		}

		$postarr = array( 'ID' => $id );
		$map     = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'status'  => 'post_status',
			'excerpt' => 'post_excerpt',
			'slug'    => 'post_name',
			'parent'  => 'post_parent',
			'author'  => 'post_author',
		);
		foreach ( $map as $in => $out ) {
			if ( array_key_exists( $in, $a ) ) {
				$postarr[ $out ] = is_scalar( $a[ $in ] ) ? $a[ $in ] : '';
			}
		}
		// Only users who can edit others' posts of this type may reassign authorship.
		if ( isset( $postarr['post_author'] ) && ( ! $pto || ! current_user_can( $pto->cap->edit_others_posts ) ) ) {
			unset( $postarr['post_author'] );
		}

		$now    = (int) current_time( 'timestamp', true );
		$dated  = '' !== self::s( $a, 'date', '' );
		$handed = null !== $asked ? $asked : (string) $post->post_status;
		if ( $dated ) {
			$when = self::parse_post_date( self::s( $a, 'date' ) );
			if ( is_wp_error( $when ) ) {
				return $when;
			}
			// Both columns, and edit_date. Without the UTC column
			// wp_update_post() keeps the stored one beside the new local date;
			// without edit_date it gives a draft the time of the save instead.
			$postarr['post_date']     = $when['post_date'];
			$postarr['post_date_gmt'] = '' !== $when['post_date_gmt'] ? $when['post_date_gmt'] : self::utc_of_site_time( $when['post_date'] );
			$postarr['edit_date']     = true;
		} elseif ( self::undated_draft( $post ) && in_array( $handed, array( 'publish', 'future' ), true ) ) {
			// wp_update_post() would date this draft at the save by the site's
			// clock and derive the UTC date from that — an hour off where the
			// clocks go back. It is dated here instead, both columns from the
			// one reading of the clock, so the check below sees what is stored.
			$at                       = self::dates_at( $now );
			$postarr['post_date']     = $at['post_date'];
			$postarr['post_date_gmt'] = $at['post_date_gmt'];
			$postarr['edit_date']     = true;
		}
		$saved_gmt = isset( $postarr['post_date_gmt'] ) ? $postarr['post_date_gmt'] : self::stored_gmt( $post );
		$refusal   = self::status_date_refusal( $post->post_type, (string) $post->post_status, $asked, $saved_gmt, $dated, $now );
		if ( '' !== $refusal ) {
			return self::status_date_error( $refusal, $saved_gmt );
		}
		// The same capability again, for the status WordPress will store: the
		// date can turn "publish" into "future", and so take a published post
		// off the site without "future" ever being asked for.
		$saved = self::saved_status( $post->post_type, $handed, $saved_gmt, $now );
		if ( in_array( $saved, array( 'publish', 'private', 'future' ), true )
			&& $saved !== $post->post_status
			&& ( ! $pto || ! current_user_can( $pto->cap->publish_posts ) ) ) {
			return AB_MCP_Guidance::role_refusal( $cannot_publish );
		}
		// A file with "inherit" is as visible as its parent: public without
		// one, and public the moment the parent is published — whoever
		// publishes a post looks at the post, not at the files under it. And
		// WordPress stores a file with any status but private, trash or
		// auto-draft as "inherit". So a save that leaves a file to a parent it
		// did not follow before needs the right to publish too, whatever the
		// parent's status is now (file_newly_inherits()).
		if ( 'attachment' === $post->post_type ) {
			$refused = self::file_publish_refusal( $id, (string) $post->post_status, (int) $post->post_parent, $handed, array_key_exists( 'post_parent', $postarr ) ? (int) $postarr['post_parent'] : (int) $post->post_parent );
			if ( null !== $refused ) {
				return $refused;
			}
		}

		// A post in the trash that is given a status comes out the way
		// wp_untrash_post() takes one out: a pre_untrash_post filter may keep it
		// in, the hooks other plugins listen to run, the trash notes go and the
		// comments get their states back. But in the one save that writes the
		// status, date and fields asked for: wp_untrash_post() saves a status
		// alone, with the post's old date — a second save would have to follow,
		// and a status such as "future" given to it would be judged by that old
		// date, publishing a post whose date has passed. The notes go after the save,
		// not before it as in wp_untrash_post(): a save that fails leaves the
		// post in the trash with them, and a file under it keeps the visibility
		// that note gives it.
		$untrash  = 'trash' === (string) $post->post_status && null !== $asked;
		$previous = '';
		if ( $untrash ) {
			$previous = (string) get_post_meta( $id, '_wp_trash_meta_status', true );
			if ( null !== apply_filters( 'pre_untrash_post', null, $post, $previous ) ) {
				return new WP_Error( 'ab_mcp_untrash_refused', __( 'A plugin keeps this post in the trash (a pre_untrash_post filter refused); nothing was written. Restoring it in wp-admin meets the same filter: ask the site administrator which plugin holds it.', 'alphabridge-mcp' ) );
			}
			do_action( 'untrash_post', $id, $previous );
		}

		// Same rule as create: wp_update_post() hands this straight to
		// wp_insert_post(), which unslashes it. And without $wp_error:
		// WordPress saves a post's page template along on every save, and
		// where that template is gone — a theme switched since, say — it gives
		// up with $wp_error after the row is written, before the hooks that
		// schedule a post and clear caches. Without it, it falls back to the
		// default template and finishes the save, as the classic editor does;
		// 0 then means nothing was written.
		$res = wp_update_post( wp_slash( $postarr ) );
		// The row decides whether the post left the trash, not the answer.
		$saved_post = $untrash ? get_post( $id ) : null;
		if ( $saved_post && 'trash' !== (string) $saved_post->post_status ) {
			delete_post_meta( $id, '_wp_trash_meta_status' );
			delete_post_meta( $id, '_wp_trash_meta_time' );
			wp_untrash_post_comments( $id );
			do_action( 'untrashed_post', $id, $previous );
		}
		if ( ! $res || is_wp_error( $res ) ) {
			return new WP_Error( 'ab_mcp_update_failed', __( 'WordPress did not save the post, so nothing was written; a plugin may have stopped the save. Check the post with wp_get_post, then try again, or save it in wp-admin, where WordPress shows its own reason.', 'alphabridge-mcp' ) );
		}

		self::apply_meta_and_terms( $id, $a );

		$out = array(
			'updated' => true,
			'post'    => self::post_summary( get_post( $id ) ),
		);
		if ( '' !== $builder_note ) {
			$out['builder_note'] = $builder_note;
		}
		return $out;
	}

	/**
	 * Why a save must not go ahead as asked, or '' when it may.
	 *
	 * WordPress settles "publish" and "future" by the date: wp_insert_post()
	 * stores "future" for a date at least a minute ahead and "publish" for any
	 * other, whichever of the two it was handed. So a save could publish a
	 * post, or take one off the site, without the call asking for it — the
	 * date would decide, not the call. Refused:
	 *
	 * - would_publish: "future" asked for, the date not a minute ahead;
	 * - would_publish_scheduled: no status asked for, a scheduled post whose
	 *   date — a new one, or its own that has passed — is not a minute ahead;
	 * - would_unpublish: no status asked for, a published post dated ahead;
	 * - stays_scheduled: "publish" asked for without a date, the post dated
	 *   ahead, so WordPress would keep it scheduled;
	 * - too_close: a post that would be saved as scheduled, less than
	 *   SCHEDULE_LEAD ahead — see there.
	 *
	 * "publish" with a date ahead schedules the post, as it does in WordPress.
	 * Attachments are exempt, as they are in wp_insert_post().
	 *
	 * @param string      $type  Post type.
	 * @param string|null $old   Status the post has, or null for a new post.
	 * @param string|null $asked Status the call asks for, or null.
	 * @param string      $gmt   UTC date the post will be saved with, "Y-m-d H:i:s".
	 * @param bool        $dated Whether the call sets that date.
	 * @param int         $now   Unix time of the save.
	 * @return string Reason, or ''.
	 */
	public static function status_date_refusal( $type, $old, $asked, $gmt, $dated, $now ) {
		$handed = null !== $asked ? $asked : (string) $old;
		$saved  = self::saved_status( $type, $handed, $gmt, $now );
		if ( $saved !== $handed ) {
			if ( 'future' === $handed ) {
				return null === $asked ? 'would_publish_scheduled' : 'would_publish';
			}
			// Handed "publish", saved "future".
			if ( null === $asked ) {
				return 'would_unpublish';
			}
			if ( ! $dated ) {
				return 'stays_scheduled';
			}
		}
		if ( 'future' === $saved && 'attachment' !== $type && self::lead( $gmt, $now ) < self::SCHEDULE_LEAD ) {
			return 'too_close';
		}
		return '';
	}

	/**
	 * The status wp_insert_post() stores for a post handed to it with this
	 * status and UTC date: "future" for a date at least a minute ahead and
	 * "publish" for any other, when handed either of the two; any other status,
	 * and any attachment, as handed. A date that cannot be read counts as not
	 * ahead, as it does in WordPress' strtotime() comparison.
	 *
	 * @param string $type   Post type.
	 * @param string $status Status handed over.
	 * @param string $gmt    UTC date, "Y-m-d H:i:s".
	 * @param int    $now    Unix time of the save.
	 * @return string
	 */
	public static function saved_status( $type, $status, $gmt, $now ) {
		if ( 'attachment' === $type || ( 'publish' !== $status && 'future' !== $status ) ) {
			return (string) $status;
		}
		return self::lead( $gmt, $now ) >= MINUTE_IN_SECONDS ? 'future' : 'publish';
	}

	/**
	 * Seconds from $now to a UTC date, or PHP_INT_MIN when it cannot be read.
	 *
	 * @param string $gmt UTC date, "Y-m-d H:i:s".
	 * @param int    $now Unix time.
	 * @return int
	 */
	private static function lead( $gmt, $now ) {
		$when = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', (string) $gmt, new DateTimeZone( 'UTC' ) );
		return false === $when ? PHP_INT_MIN : $when->getTimestamp() - (int) $now;
	}

	/**
	 * The refusal for status_date_refusal(), with the date in site time.
	 *
	 * @param string $reason Reason from status_date_refusal().
	 * @param string $gmt    UTC date the post would have been saved with.
	 * @return WP_Error
	 */
	private static function status_date_error( $reason, $gmt ) {
		$date = (string) self::site_time( $gmt );
		switch ( $reason ) {
			case 'would_publish':
				/* translators: %s: the date the post would have, in site time. */
				$message = sprintf( __( 'WordPress schedules a post only for a date ahead of the save. Dated %s, this post would be published now. Pass a "date" at least five minutes ahead to schedule it.', 'alphabridge-mcp' ), $date );
				break;
			case 'would_publish_scheduled':
				/* translators: %s: the date the post would have, in site time. */
				$message = sprintf( __( 'This post is scheduled, but its date %s is not a minute ahead: saving would publish it now. Pass status "publish" to publish it, or a "date" at least five minutes ahead to keep it scheduled.', 'alphabridge-mcp' ), $date );
				break;
			case 'would_unpublish':
				/* translators: %s: the date the post would have, in site time. */
				$message = sprintf( __( 'The date %s is ahead: saving would take this published post off the site until then. To schedule it, pass status "future" with a "date" at least five minutes ahead; to keep it published, pass a "date" that is not ahead.', 'alphabridge-mcp' ), $date );
				break;
			case 'too_close':
				/* translators: %s: the date the post would have, in site time. */
				$message = sprintf( __( 'The post would be scheduled for %s, less than five minutes ahead. So close to its date, WordPress would publish it early if it were saved again within the last minute — by a save still running, or by another plugin saving it too. To schedule it, pass a "date" at least five minutes ahead; to publish it now, pass status "publish" with a "date" that is not ahead, such as the current time.', 'alphabridge-mcp' ), $date );
				break;
			default:
				/* translators: %s: the date the post would have, in site time. */
				$message = sprintf( __( 'This post is dated %s, which is ahead, so WordPress would keep it scheduled instead of publishing it. To publish it now, pass a "date" that is not ahead as well, such as the current time; to schedule it, pass status "future" with a "date" at least five minutes ahead.', 'alphabridge-mcp' ), $date );
		}
		return new WP_Error( 'ab_mcp_status_by_date', $message, array( 'reason' => $reason ) );
	}

	/**
	 * Both date columns for a moment, from one reading of the clock: the site
	 * time and the UTC time of that same instant.
	 *
	 * @param int $now Unix time.
	 * @return array{post_date:string,post_date_gmt:string}
	 */
	private static function dates_at( $now ) {
		$utc = new DateTimeImmutable( '@' . (int) $now );
		return array(
			'post_date'     => $utc->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' ),
			'post_date_gmt' => $utc->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Whether a save leaves a file to a parent it did not follow before: it
	 * gets "inherit" and did not have it, or it is left "inherit" or in the
	 * trash (from where it comes back as "inherit") under another parent. The
	 * parent that counts is the one WordPress stores (stored_parent()). The
	 * parent's status is left out on purpose: a file hidden under a draft goes
	 * public when the draft is published. A file left private follows no
	 * parent until a later save makes it "inherit" — which then asks the same.
	 *
	 * Public, because every tool that saves a file asks it: wp_update_media
	 * saves one too, and any save can take a file off its parent.
	 *
	 * @param int    $id         File id.
	 * @param string $status_now Status it has.
	 * @param int    $parent_now Parent it has.
	 * @param string $status     Status it is saved with.
	 * @param int    $parent     Parent it is saved with.
	 * @return bool
	 */
	public static function file_newly_inherits( $id, $status_now, $parent_now, $status, $parent ) {
		$after = in_array( $status, array( 'private', 'trash', 'auto-draft' ), true ) ? $status : 'inherit';
		if ( 'inherit' === $after && 'inherit' !== $status_now ) {
			return true;
		}
		return in_array( $after, array( 'inherit', 'trash' ), true )
			&& self::stored_parent( (int) $id, (int) $parent ) !== (int) $parent_now;
	}

	/**
	 * The refusal for a save of a file that file_newly_inherits() leaves to a
	 * parent it did not follow before, for an account without the right to
	 * publish files; null where the save may go ahead.
	 *
	 * @param int    $id         File id.
	 * @param string $status_now Status it has.
	 * @param int    $parent_now Parent it has.
	 * @param string $status     Status it is saved with.
	 * @param int    $parent     Parent it is saved with.
	 * @return WP_Error|null
	 */
	public static function file_publish_refusal( $id, $status_now, $parent_now, $status, $parent ) {
		if ( ! self::file_newly_inherits( $id, $status_now, $parent_now, $status, $parent ) ) {
			return null;
		}
		$pto = get_post_type_object( 'attachment' );
		if ( $pto && current_user_can( $pto->cap->publish_posts ) ) {
			return null;
		}
		return AB_MCP_Guidance::role_refusal( __( 'You cannot publish: after this save the file would take its visibility from a parent it did not follow before (WordPress stores it as "inherit", or gives it "inherit" on the way out of the trash; where a loop runs through the file, any save leaves it without a parent) — public wherever that parent is published, and everywhere without one. Ask someone who can publish.', 'alphabridge-mcp' ) );
	}

	/**
	 * The parent WordPress stores for a post given $parent:
	 * wp_check_post_hierarchy_for_loops() stores none where the post would
	 * become its own ancestor — the post itself included, and also when the
	 * save keeps the parent the post has and a loop through the post runs
	 * over it.
	 *
	 * @param int $id     Post id.
	 * @param int $parent Parent it is given.
	 * @return int
	 */
	private static function stored_parent( $id, $parent ) {
		if ( $parent <= 0 ) {
			return 0;
		}
		$seen = array();
		for ( $cur = $parent; $cur > 0 && ! isset( $seen[ $cur ] ); ) {
			if ( $cur === $id ) {
				return 0;
			}
			$seen[ $cur ] = true;
			$p            = get_post( $cur );
			$cur          = $p ? (int) $p->post_parent : 0;
		}
		return $parent;
	}

	/**
	 * Whether wp_update_post() would date this post at the save: a draft,
	 * pending or auto-draft post without a UTC date, saved without edit_date.
	 *
	 * @param object $post The post as it is.
	 * @return bool
	 */
	private static function undated_draft( $post ) {
		return '0000-00-00 00:00:00' === (string) $post->post_date_gmt
			&& in_array( (string) $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true );
	}

	/**
	 * The UTC date a post keeps when a save does not date it: its own, or for
	 * one without, the one WordPress derives from its local date. (An undated
	 * draft is dated by update_post() before it could be saved as "publish" or
	 * "future"; handed on as anything else, its date decides nothing.)
	 *
	 * @param object $post The post as it is.
	 * @return string "Y-m-d H:i:s" in UTC.
	 */
	private static function stored_gmt( $post ) {
		$gmt = (string) $post->post_date_gmt;
		if ( '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ) {
			return $gmt;
		}
		return self::utc_of_site_time( (string) $post->post_date );
	}

	/**
	 * Delete post.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function delete_post( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$id   = self::i( $a, 'id' );
		$post = get_post( $id );
		if ( ! $post ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot delete this specific post. Connect with an account that may delete it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}
		$force = self::b( $a, 'force', false );
		if ( ! $force ) {
			// Without force, into the trash, as the tool promises.
			// wp_delete_post() moves only posts and pages there: any other type
			// — a product, an event — it deletes for good, and a file together
			// with the file on the server, as the media trash is off unless a
			// site turns it on.
			if ( 'attachment' === $post->post_type ) {
				return new WP_Error( 'ab_mcp_file_not_trashed', __( 'Files have no trash here: WordPress deletes a file for good, together with the file on the server. Delete it with wp_delete_media, or here with force=true.', 'alphabridge-mcp' ) );
			}
			if ( 'trash' === $post->post_status ) {
				return new WP_Error( 'ab_mcp_already_trashed', __( 'The post is already in the trash. Pass force=true to delete it for good.', 'alphabridge-mcp' ) );
			}
			if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
				return new WP_Error( 'ab_mcp_no_trash', __( 'This site has no trash (EMPTY_TRASH_DAYS is 0): WordPress would delete the post for good. Pass force=true to delete it.', 'alphabridge-mcp' ) );
			}
			// A post taken out of the trash by a plain status write (the REST
			// API does that) keeps the status and time noted then. WordPress
			// adds its own next to them and reads the first: the old status on
			// the way out, and the old time for its daily clean-up, which would
			// delete the post for good at once. The note on the comments stays:
			// comments left hidden then have their states only there.
			delete_post_meta( $id, '_wp_trash_meta_status' );
			delete_post_meta( $id, '_wp_trash_meta_time' );
			wp_trash_post( $id );
			$after = get_post( $id );
			if ( ! $after || 'trash' !== (string) $after->post_status ) {
				// Nothing promised about the post's state: the old trash notes
				// are gone by now, and WordPress adds its own before the status
				// write that failed.
				return new WP_Error( 'ab_mcp_trash_failed', __( 'The post could not be moved to the trash; a plugin may keep it out (WordPress asks the pre_trash_post filter first). Check it with wp_get_post, then ask the site administrator, or delete it for good with force=true, which cannot be undone.', 'alphabridge-mcp' ) );
			}
			return array(
				'deleted'   => true,
				'permanent' => false,
				'id'        => $id,
			);
		}
		// Nothing promised about what is left: wp_delete_post() removes terms,
		// revisions, comments and custom fields before the post's own row, and
		// says false when only that last step fails.
		$res = wp_delete_post( $id, true );
		if ( ! $res ) {
			return new WP_Error( 'ab_mcp_delete_failed', __( 'WordPress did not delete the post; a plugin may have stopped it. Check it with wp_get_post, and ask the site administrator if it keeps failing.', 'alphabridge-mcp' ) );
		}
		require_once dirname( __DIR__ ) . '/sync/class-sync-gone.php';
		AB_MCP_Sync_Gone::ordered( $id );
		return array(
			'deleted'   => true,
			'permanent' => true,
			'id'        => $id,
		);
	}

	/**
	 * List revisions.
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function list_revisions( $a ) {
		$need = self::need( $a, array( 'id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$post = get_post( self::i( $a, 'id' ) );
		if ( ! $post ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found: no post has this id. Look it up with wp_list_posts or wp_search.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot read this specific post (a private post or another author\'s draft, for example). Connect with an account that may read it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}
		// Revisions belong to whoever may edit the post (the REST API's rule);
		// reading the post is not enough to see its history.
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'Your account cannot edit this post, so its revisions are not available. Connect with an account that may edit it, such as an editor or an administrator.', 'alphabridge-mcp' ) );
		}
		$revs = wp_get_post_revisions( $post->ID );
		$out  = array();
		foreach ( $revs as $rev ) {
			$out[] = array(
				'revision_id' => (int) $rev->ID,
				'date'        => self::site_time( $rev->post_modified_gmt, $rev->post_modified ),
				'author'      => (int) $rev->post_author,
			);
		}
		return array( 'revisions' => $out );
	}

	/**
	 * Restore revision (wp_restore_revision; free since 4.9.0, before in Pro
	 * only).
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function restore_revision( $a ) {
		$need = self::need( $a, array( 'revision_id' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$rev_id   = self::i( $a, 'revision_id' );
		$revision = wp_get_post_revision( $rev_id );
		if ( ! $revision ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Revision not found. wp_list_revisions lists the revisions of a post.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'edit_post', $revision->post_parent ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'You are not allowed to edit the post this revision belongs to. Ask someone who may edit it, or an administrator.', 'alphabridge-mcp' ) );
		}
		$restored = wp_restore_post_revision( $rev_id );
		if ( ! $restored ) {
			return new WP_Error( 'ab_mcp_restore_failed', __( 'Restore failed (invalid revision id?). wp_list_revisions lists the revisions of the post.', 'alphabridge-mcp' ) );
		}
		return array(
			'restored' => true,
			'post_id'  => (int) $restored,
		);
	}

	/**
	 * Update post meta (wp_update_post_meta; free since 4.9.0, before in Pro
	 * only). Page-builder data is judged by its key, as for the "meta" field
	 * of wp_update_post (AB_MCP_Builders::markup_meta_refusal()).
	 *
	 * @param array $a Args.
	 * @return array|WP_Error
	 */
	public static function update_post_meta_tool( $a ) {
		$need = self::need( $a, array( 'id', 'key' ) );
		if ( is_wp_error( $need ) ) {
			return $need;
		}
		$id   = self::i( $a, 'id' );
		$post = get_post( $id );
		if ( ! $post ) {
			return new WP_Error( 'ab_mcp_not_found', __( 'Post not found. wp_list_posts or wp_search finds its id.', 'alphabridge-mcp' ) );
		}
		// WordPress stores the meta of a revision on the post it belongs to
		// (update_post_meta()). So that post is the one asked about from here
		// on — its rights, its key rules, the snapshot, the write and the
		// read-back — and the answer names it; asked of the revision, the
		// rights of a key registered for the post's type would not be asked.
		$parent = (int) wp_is_post_revision( $id );
		if ( $parent > 0 ) {
			$id   = $parent;
			$post = get_post( $id );
			if ( ! $post ) {
				return new WP_Error( 'ab_mcp_not_found', __( 'Post not found. wp_list_posts or wp_search finds its id.', 'alphabridge-mcp' ) );
			}
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'You are not allowed to edit this post. Ask someone who may edit it, or an administrator.', 'alphabridge-mcp' ) );
		}
		$key = sanitize_key( self::s( $a, 'key' ) );
		if ( '_' === substr( $key, 0, 1 ) || self::is_sensitive_meta_key( $key ) ) {
			return new WP_Error( 'ab_mcp_protected_meta', __( 'Protected meta keys are not allowed. Keys starting with "_" belong to WordPress or a plugin and are changed through the plugin that owns them.', 'alphabridge-mcp' ) );
		}
		if ( ! current_user_can( 'edit_post_meta', $id, $key ) ) {
			return AB_MCP_Guidance::role_refusal( __( 'You are not allowed to edit this meta key. A plugin\'s rule for this key decides; ask an administrator.', 'alphabridge-mcp' ), array( 'code' => 'ab_mcp_forbidden_meta' ) );
		}
		// Page-builder data is judged by its key, not its value: safe_value()
		// lets arrays of any depth through, and a JSON object arrives as one,
		// so nested builder data would pass any test on the value's shape.
		$refused = AB_MCP_Builders::markup_meta_refusal( $key, $post );
		if ( null !== $refused ) {
			return $refused;
		}
		$value = isset( $a['value'] ) ? $a['value'] : '';
		if ( ! self::safe_value( $value ) ) {
			return new WP_Error( 'ab_mcp_bad_value', __( 'Meta value must be a scalar or an array of scalars. Pass text, a number, true or false, or a list of them.', 'alphabridge-mcp' ) );
		}
		$target = $id;
		// A value read with [REDACTED] in it gets the stored credential back,
		// or is refused (since 4.13.0).
		$value = AB_MCP_Redactor::value_back( 'post', $id, $key, $value );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		if ( ! class_exists( 'AB_MCP_Undo_Meta' ) ) {
			require_once dirname( __DIR__ ) . '/undo/class-undo-meta.php';
		}
		if ( ! class_exists( 'AB_MCP_Undo_Meta_Rules', false ) ) {
			require_once dirname( __DIR__ ) . '/undo/class-undo-meta-rules.php';
		}
		// The rows of the key before, the write, the read-back and the undo
		// point (since 4.13.0): one way for the four meta tools.
		$res = AB_MCP_Undo_Meta::write(
			array(
				'tool'    => 'wp_update_post_meta',
				'type'    => 'post',
				'id'      => $target,
				'keys'    => array( $key => AB_MCP_Undo_Answer::stored_form( $value ) ),
				// Compared, not shown, where wp_get_post_meta would not show it:
				// not to this account for this post, or not this key.
				'hidden'  => ( ! AB_MCP_Undo_Meta_Rules::reader_answers( 'post', $id ) || AB_MCP_Undo_Meta_Rules::read_refused( 'post', $key ) ) ? array( $key ) : array(),
				'reader'  => 'wp_get_post_meta',
				'summary' => sprintf( '#%d: %s', $target, $key ),
			),
			static function () use ( $id, $key, $value ) {
				// update_metadata() unslashes the value it is given. Without
				// wp_slash() "\u0026" in block or builder JSON is stored as
				// "u0026" and the JSON breaks; wp_slash() walks into arrays,
				// so nested values keep theirs, and slash() into an object
				// value_back() put back too (since 4.13.0).
				update_post_meta( $id, $key, AB_MCP_Redactor::slash( $value ) );
			}
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array_merge(
			array(
				'updated' => true,
				'id'      => $id,
				'key'     => $key,
			),
			$res
		);
	}

	/* --------------------------------------------------------------- internal */

	/**
	 * The refusal for the "meta" argument of wp_create_post and
	 * wp_update_post, asked before anything is written. apply_meta_and_terms()
	 * stores each key under sanitize_key() and passes over the "_" ones
	 * itself; every other key it could store is asked here, so a call that
	 * would store page-builder data for an account without unfiltered_html
	 * stops before it changes anything (AB_MCP_Builders::markup_meta_refusal()).
	 *
	 * @param array        $a    Args.
	 * @param WP_Post|null $post The post written to; null when it is created.
	 * @return WP_Error|null
	 */
	private static function builder_meta_refusal( $a, $post ) {
		foreach ( array_keys( self::arr( $a, 'meta', array() ) ) as $raw ) {
			$key = sanitize_key( (string) $raw );
			if ( '' === $key || '_' === substr( $key, 0, 1 ) ) {
				continue;
			}
			$refused = AB_MCP_Builders::markup_meta_refusal( $key, $post );
			if ( null !== $refused ) {
				return $refused;
			}
		}
		return null;
	}

	/**
	 * Apply meta and terms from args to a post. Protected meta keys are
	 * skipped; term assignment/creation respects the taxonomy's own
	 * capabilities (assign_terms / manage_terms).
	 *
	 * @param int   $id Post id.
	 * @param array $a  Args.
	 */
	private static function apply_meta_and_terms( $id, $a ) {
		$meta = self::arr( $a, 'meta', array() );
		// WordPress stores the meta of a revision on the post it belongs to
		// (update_post_meta()), so the rights of the keys are that post's: a
		// key a plugin guards for the post's type is not to be reached
		// through one of its revisions.
		$owner = (int) wp_is_post_revision( $id );
		$owner = $owner > 0 ? $owner : (int) $id;
		foreach ( $meta as $key => $value ) {
			// Sanitize first, then screen the key that will actually be stored,
			// so key normalisation cannot smuggle a protected/credential name past.
			$clean = sanitize_key( (string) $key );
			if ( '' === $clean || '_' === substr( $clean, 0, 1 ) || is_protected_meta( $clean, 'post' )
				|| self::is_sensitive_meta_key( $clean ) || ! self::safe_value( $value ) ) {
				continue; // Skip empty, protected, credential-like and unsafe (object) values.
			}
			// WordPress meta capability: routes through map_meta_cap and thereby
			// honours any auth_callback another plugin registered for this key.
			if ( ! current_user_can( 'edit_post_meta', $owner, $clean ) ) {
				continue;
			}
			// A row stored under another spelling ("Mixed" for "mixed")
			// changes with this write: it is asked the same rules, and a
			// key it is refused for is passed over like any other.
			if ( ! class_exists( 'AB_MCP_Undo_Meta' ) ) {
				require_once dirname( __DIR__ ) . '/undo/class-undo-meta.php';
			}
			if ( null !== AB_MCP_Undo_Meta::spelling_refusal( 'wp_update_post_meta', 'post', $owner, $clean ) ) {
				continue;
			}
			// update_metadata() unslashes key and value; the key is already
			// sanitize_key()'d above, the value is not.
			update_post_meta( $owner, $clean, wp_slash( $value ) );
		}

		$terms = self::arr( $a, 'terms', array() );
		foreach ( $terms as $tax => $list ) {
			if ( ! taxonomy_exists( $tax ) || ! is_array( $list ) ) {
				continue;
			}
			$tax_obj = get_taxonomy( $tax );
			if ( ! $tax_obj || ! current_user_can( $tax_obj->cap->assign_terms ) ) {
				continue; // User may not assign terms of this taxonomy.
			}
			$ids = array();
			foreach ( $list as $t ) {
				if ( is_numeric( $t ) ) {
					// A number below 1 names no term, but WordPress would look
					// it up as its absolute value (term_exists()), past the
					// check below.
					if ( (int) $t > 0 ) {
						$ids[] = (int) $t;
					}
				} else {
					$term = term_exists( $t, $tax );
					if ( ! $term ) {
						// Creating a NEW term needs manage_terms on top of assign_terms.
						if ( ! current_user_can( $tax_obj->cap->manage_terms ) ) {
							continue;
						}
						// wp_insert_term() unslashes the name.
						$term = wp_insert_term( wp_slash( $t ), $tax );
					}
					if ( ! is_wp_error( $term ) && isset( $term['term_id'] ) ) {
						$ids[] = (int) $term['term_id'];
					}
				}
			}
			// The list replaces the post's terms of this taxonomy, so it is
			// written whole or not at all: without a refused term it would
			// take away a term the post has and the account did not ask to
			// remove. Passed over like a taxonomy the account may not assign.
			if ( self::refused_terms( $ids, $tax ) ) {
				continue;
			}
			if ( ! empty( $tax_obj->sort ) ) {
				// For a taxonomy that sorts its terms the core rewrites
				// term_order of the relations that stay without announcing
				// it: the restore points of a staging copy keep the post
				// first (S1).
				require_once dirname( __DIR__ ) . '/class-restore-points.php';
				AB_MCP_Restore_Points::before_change( 'post', (int) $id );
			}
			wp_set_object_terms( $id, $ids, $tax, false );
		}
	}

	/**
	 * Give a copy the terms of its original, in the taxonomies the account
	 * may assign, and of those only the terms it may assign one by one: the
	 * copy starts without terms, so leaving one out takes nothing away.
	 *
	 * @param int      $src_id     Original post.
	 * @param int      $id         Copy.
	 * @param string[] $taxonomies Taxonomies of the post type.
	 * @return void
	 */
	private static function copy_terms( $src_id, $id, $taxonomies ) {
		foreach ( $taxonomies as $tax ) {
			$tax_obj = get_taxonomy( $tax );
			if ( ! $tax_obj || ! current_user_can( $tax_obj->cap->assign_terms ) ) {
				continue; // Skip taxonomies this user may not assign.
			}
			$terms = wp_get_object_terms( $src_id, $tax, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) ) {
				$terms = array_map( 'intval', (array) $terms );
				wp_set_object_terms( $id, array_values( array_diff( $terms, self::refused_terms( $terms, $tax ) ) ), $tax, false );
			}
		}
	}

	/**
	 * The terms of a list the account may not assign one by one. The block
	 * editor saves through the REST API, which asks assign_term for every
	 * term of the taxonomy it is given (WP_REST_Posts_Controller), not only
	 * assign_terms for the taxonomy; map_meta_cap lets a site withhold single
	 * terms there. An id of no term of this taxonomy is not refused here:
	 * wp_set_object_terms() passes over a number that names none.
	 *
	 * @param array  $ids Term ids.
	 * @param string $tax Taxonomy name.
	 * @return int[]
	 */
	private static function refused_terms( $ids, $tax ) {
		$out = array();
		foreach ( (array) $ids as $tid ) {
			$term = get_term( (int) $tid, $tax );
			if ( $term && ! is_wp_error( $term ) && $tax === $term->taxonomy && ! current_user_can( 'assign_term', (int) $tid ) ) {
				$out[] = (int) $tid;
			}
		}
		return $out;
	}

	/**
	 * Allow only scalars or (nested) arrays of scalars; reject objects/resources.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	protected static function safe_value( $value ) {
		if ( is_scalar( $value ) || null === $value ) {
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $v ) {
				if ( ! self::safe_value( $v ) ) {
					return false;
				}
			}
			return true;
		}
		return false;
	}

	/**
	 * Post statuses a client may set via create/update. Registered custom
	 * statuses are honoured; anything else (including internal statuses like
	 * "trash", "auto-draft" or "inherit") is rejected.
	 *
	 * @param string $status Status slug.
	 * @return bool
	 */
	protected static function is_allowed_status( $status ) {
		/**
		 * Post statuses settable through the MCP tools. Deliberately ONLY the
		 * built-in editorial statuses: custom statuses registered by other
		 * plugins often carry their own workflow/permission semantics that
		 * WordPress exposes no universal capability for, so they are rejected
		 * by default. Site owners who understand a custom status's semantics
		 * can add it here (additively) at their own responsibility.
		 *
		 * @param string[] $allowed Allowed status slugs.
		 */
		$allowed = (array) apply_filters(
			'ab_mcp_allowed_post_statuses',
			array( 'draft', 'pending', 'publish', 'private', 'future' )
		);
		return in_array( (string) $status, $allowed, true );
	}
}
