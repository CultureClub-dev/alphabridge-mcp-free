<?php
/**
 * The options the takeover may take over: the options of the core with a
 * schema (Z8, decision 27 of the plan of 01.11.2026). The names are those
 * populate_options() of WordPress 7.1.3 and 7.2 creates (wp-admin/includes/
 * schema.php:362, defaults from :411), each with its type and rule; not in
 * the list are the names AB_MCP_Sync_Exclusions leaves out (group B), those
 * another kind owns (AB_MCP_Sync_Kinds::OWNERSHIP: widgets, registration,
 * plugins, theme) and those the option guard refuses (AB_MCP_Option_Guard:
 * addresses, mail). The integration suite holds CORE against populate_options()
 * of the core: every name it creates is in CORE or left out for one of
 * these reasons, and CORE names nothing else.
 *
 * TYPES (the rule follows sanitize_option(), wp-includes/formatting.php:4923):
 * - int: a whole number of digits (absint);
 * - flag: '', '0' or '1';
 * - choice: one of the values listed, exactly the values the core writes
 *   (populate_options(), the settings screens and their sanitize_option(),
 *   the upgrade; the integration suite holds each against its place in the
 *   core);
 * - text: any text; addresses neutral;
 * - number: a number as text (gmt_offset);
 * - rewrite: a text of the permalink settings; writing it needs the rewrite
 *   rules built anew (A19, decision 33);
 * - ref: the id of one object (space post or term), 0 for none;
 * - refs: a serialized list of post ids.
 *
 * classify() answers for one stored option row, in this order: group B,
 * another owner, the option guard on the settled name (settled as
 * resolve_option() does, without reading a value: AB_MCP_Sync_Option_Name),
 * the schema, and the
 * rest «Option eines Plugins, nicht eingeordnet (Z8d)» (LOCKS
 * option:unclassified).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-option-guard.php';
require_once __DIR__ . '/class-sync-kinds.php';
require_once __DIR__ . '/class-sync-canon.php';

/**
 * Class AB_MCP_Sync_Option_Schema
 */
final class AB_MCP_Sync_Option_Schema {

	/**
	 * The reason of a row the takeover never reads, by its status, as a code
	 * of this closed list (the line of a package carries the code, never a
	 * text; the takeover words it): guarded, the option guard refuses the
	 * name (option_guard); unreachable, WordPress reads another row under
	 * this name (read_as_other_row, with that row as target); unreadable,
	 * the row could not be looked up (lookup_failed) or its name not settled
	 * (not_settled).
	 */
	const REASON_CODES = array(
		'guarded'     => array( 'option_guard' ),
		'unreachable' => array( 'read_as_other_row' ),
		'unreadable'  => array( 'lookup_failed', 'not_settled' ),
	);

	/**
	 * The words of each code of REASON_CODES, as classify() and
	 * AB_MCP_Sync_Option_Name::settle() write them on the site that read the
	 * row (a test holds them to those texts; read_as_other_row adds the way);
	 * %s is the target of read_as_other_row.
	 * The report and the proposal of the pairs (branch 6) say them for a line
	 * of the staging site, which carries the code only.
	 */
	const REASON_TEXTS = array(
		'option_guard'      => 'The option guard of AlphaBridge MCP refuses this option name, so it is not taken over. An administrator changes it in wp-admin.',
		'read_as_other_row' => 'WordPress reads the row %s under this name, so this row is never read and is not taken over. An administrator changes it in wp-admin.',
		'lookup_failed'     => 'The option could not be looked up, so it is not classified. Try again; if it keeps failing, the database error log names the cause.',
		'not_settled'       => 'The option name could not be settled, so it is not classified. Try again; if it keeps failing, the database error log names the cause.',
	);

	/**
	 * The words of a reason code (REASON_TEXTS), with its target; null for a
	 * code outside the list.
	 *
	 * @param mixed $code   Code.
	 * @param mixed $target The row WordPress reads instead (read_as_other_row).
	 * @return string|null
	 */
	public static function reason_text( $code, $target = null ) {
		if ( ! is_string( $code ) || ! isset( self::REASON_TEXTS[ $code ] ) ) {
			return null;
		}
		return 'read_as_other_row' === $code ? sprintf( self::REASON_TEXTS[ $code ], is_string( $target ) ? $target : 'of another name' ) : self::REASON_TEXTS[ $code ];
	}

	/** The core options with a schema: name => type (and space, values). */
	const CORE = array(
		'blogname'                     => array( 'type' => 'text' ),
		'blogdescription'              => array( 'type' => 'text' ),
		'start_of_week'                => array( 'type' => 'int' ),
		'use_balanceTags'              => array( 'type' => 'flag' ),
		'use_smilies'                  => array( 'type' => 'flag' ),
		'require_name_email'           => array( 'type' => 'flag' ),
		'comments_notify'              => array( 'type' => 'flag' ),
		// sanitize_option() keeps -1, all posts (wp-includes/formatting.php:4969-4977).
		'posts_per_rss'                => array(
			'type' => 'int',
			'also' => array( '-1' ),
		),
		'rss_use_excerpt'              => array( 'type' => 'flag' ),
		'default_category'             => array(
			'type'  => 'ref',
			'space' => 'term',
		),
		'default_comment_status'       => array(
			'type'   => 'choice',
			'values' => array( 'open', 'closed' ),
		),
		'default_ping_status'          => array(
			'type'   => 'choice',
			'values' => array( 'open', 'closed' ),
		),
		'default_pingback_flag'        => array( 'type' => 'flag' ),
		'posts_per_page'               => array(
			'type' => 'int',
			'also' => array( '-1' ),
		),
		'date_format'                  => array( 'type' => 'text' ),
		'time_format'                  => array( 'type' => 'text' ),
		'links_updated_date_format'    => array( 'type' => 'text' ),
		'comment_moderation'           => array( 'type' => 'flag' ),
		'moderation_notify'            => array( 'type' => 'flag' ),
		'permalink_structure'          => array( 'type' => 'rewrite' ),
		'hack_file'                    => array( 'type' => 'flag' ),
		'blog_charset'                 => array( 'type' => 'text' ),
		'moderation_keys'              => array( 'type' => 'text' ),
		'category_base'                => array( 'type' => 'rewrite' ),
		'ping_sites'                   => array( 'type' => 'text' ),
		'comment_max_links'            => array( 'type' => 'int' ),
		'gmt_offset'                   => array( 'type' => 'number' ),
		'default_email_category'       => array(
			'type'  => 'ref',
			'space' => 'term',
		),
		'comment_registration'         => array( 'type' => 'flag' ),
		'html_type'                    => array( 'type' => 'text' ),
		'use_trackback'                => array( 'type' => 'flag' ),
		'uploads_use_yearmonth_folders' => array( 'type' => 'flag' ),
		'default_link_category'        => array(
			'type'  => 'ref',
			'space' => 'term',
		),
		'show_on_front'                => array(
			'type'   => 'choice',
			'values' => array( 'posts', 'page' ),
		),
		'tag_base'                     => array( 'type' => 'rewrite' ),
		'show_avatars'                 => array( 'type' => 'flag' ),
		'avatar_rating'                => array(
			'type'   => 'choice',
			'values' => array( 'G', 'PG', 'R', 'X' ),
		),
		'thumbnail_size_w'             => array( 'type' => 'int' ),
		'thumbnail_size_h'             => array( 'type' => 'int' ),
		'thumbnail_crop'               => array( 'type' => 'flag' ),
		'medium_size_w'                => array( 'type' => 'int' ),
		'medium_size_h'                => array( 'type' => 'int' ),
		'avatar_default'               => array( 'type' => 'text' ),
		'large_size_w'                 => array( 'type' => 'int' ),
		'large_size_h'                 => array( 'type' => 'int' ),
		'image_default_link_type'      => array( 'type' => 'text' ),
		'image_default_size'           => array( 'type' => 'text' ),
		'image_default_align'          => array( 'type' => 'text' ),
		'close_comments_for_old_posts' => array( 'type' => 'flag' ),
		'close_comments_days_old'      => array( 'type' => 'int' ),
		'thread_comments'              => array( 'type' => 'flag' ),
		'thread_comments_depth'        => array( 'type' => 'int' ),
		'page_comments'                => array( 'type' => 'flag' ),
		'comments_per_page'            => array( 'type' => 'int' ),
		'default_comments_page'        => array(
			'type'   => 'choice',
			'values' => array( 'newest', 'oldest' ),
		),
		'comment_order'                => array(
			'type'   => 'choice',
			'values' => array( 'asc', 'desc' ),
		),
		'sticky_posts'                 => array(
			'type'  => 'refs',
			'space' => 'post',
		),
		'timezone_string'              => array( 'type' => 'text' ),
		'page_for_posts'               => array(
			'type'  => 'ref',
			'space' => 'post',
		),
		'page_on_front'                => array(
			'type'  => 'ref',
			'space' => 'post',
		),
		'default_post_format'          => array( 'type' => 'text' ),
		'link_manager_enabled'         => array( 'type' => 'flag' ),
		'site_icon'                    => array(
			'type'  => 'ref',
			'space' => 'post',
		),
		'medium_large_size_w'          => array( 'type' => 'int' ),
		'medium_large_size_h'          => array( 'type' => 'int' ),
		'wp_page_for_privacy_policy'   => array(
			'type'  => 'ref',
			'space' => 'post',
		),
		'show_comments_cookies_opt_in' => array( 'type' => 'flag' ),
		'disallowed_keys'              => array( 'type' => 'text' ),
		'comment_previously_approved'  => array( 'type' => 'flag' ),
		'auto_update_core_dev'         => array(
			'type'   => 'choice',
			'values' => array( 'enabled' ),
		),
		'auto_update_core_minor'       => array(
			'type'   => 'choice',
			'values' => array( 'enabled' ),
		),
		'auto_update_core_major'       => array(
			'type'   => 'choice',
			'values' => array( 'enabled', 'disabled', 'unset' ),
		),
		'wp_attachment_pages_enabled'  => array( 'type' => 'flag' ),
		'wp_notes_notify'              => array( 'type' => 'flag' ),
		// Since WordPress 7.2, on the permalink settings beside category_base.
		'wp_random_base'               => array( 'type' => 'rewrite' ),
	);

	/**
	 * Of CORE, what a person sets in everyday work, on the settings screens
	 * or at a post: only these get a pair by the fetching
	 * (AB_MCP_Sync_Pickup::takes()), so only these go live with a click. A
	 * list of what may, never of what may not: a tool that copies a site
	 * sets others by itself (WP Staging empties permalink_structure on the
	 * copy; live, every page would then show the front page).
	 */
	const EVERYDAY = array(
		// General.
		'blogname',
		'blogdescription',
		'site_icon',
		'date_format',
		'time_format',
		'start_of_week',
		'timezone_string',
		'gmt_offset',
		// Reading.
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'sticky_posts',
		'posts_per_page',
		'posts_per_rss',
		'rss_use_excerpt',
		// Writing.
		'default_category',
		'default_post_format',
		// Media.
		'thumbnail_size_w',
		'thumbnail_size_h',
		'thumbnail_crop',
		'medium_size_w',
		'medium_size_h',
		'large_size_w',
		'large_size_h',
		// Privacy.
		'wp_page_for_privacy_policy',
		// Discussion.
		'default_comment_status',
		'default_ping_status',
		'default_pingback_flag',
		'require_name_email',
		'comment_registration',
		'comments_notify',
		'moderation_notify',
		'wp_notes_notify',
		'comment_moderation',
		'comment_previously_approved',
		'comment_max_links',
		'moderation_keys',
		'disallowed_keys',
		'close_comments_for_old_posts',
		'close_comments_days_old',
		'thread_comments',
		'thread_comments_depth',
		'page_comments',
		'comments_per_page',
		'default_comments_page',
		'comment_order',
		'show_comments_cookies_opt_in',
		'show_avatars',
		'avatar_rating',
		'avatar_default',
	);

	/**
	 * Of CORE beside EVERYDAY, what has a field on a settings screen of
	 * WordPress too (some on certain sites only): it never goes live by
	 * itself, and changed on the copy it counts among what stays there
	 * (AB_MCP_Transfer::unpaired()). The others, and every option of a
	 * plugin, change without a person, so no sentence counts them; nor
	 * default_link_category, whose field shows only with the old link
	 * manager and whose number 2 can be another term on each site.
	 */
	const FIELDS = array(
		'permalink_structure',
		'category_base',
		'tag_base',
		'wp_random_base',
		'uploads_use_yearmonth_folders',
		'default_email_category',
		'ping_sites',
		'use_smilies',
		'use_balanceTags',
		'blog_charset',
	);

	/**
	 * What the takeover does with one stored option row.
	 *
	 * @param string      $name The name exactly as the row has it.
	 * @param string|null $raw  The value as the row holds it (not needed to
	 *                          classify it; kept for the callers).
	 * @return array status: core (with schema), excluded (group B), owner
	 *               (another kind, or locked there), guarded (the option
	 *               guard refuses it; reason: its way), unreachable (WordPress
	 *               reads another row under this name), unclassified (locked,
	 *               Z8d), unreadable (the guard could not look it up); key,
	 *               stage, reason; for guarded, unreachable and unreadable
	 *               code (REASON_CODES), for unreachable target (the name of
	 *               the row WordPress reads).
	 */
	public static function classify( $name, $raw = null ) {
		$name  = (string) $name;
		$owner = AB_MCP_Sync_Kinds::option( $name );
		if ( 'excluded' === $owner['status'] ) {
			return self::answer( 'excluded', $owner['key'], null, $owner['reason'] );
		}
		if ( 'option' !== $owner['kind'] || 'z8' !== $owner['status'] ) {
			return self::answer( 'owner', $owner['key'], $owner['stage'], $owner['reason'] ) + array( 'owner' => $owner );
		}
		// The name is settled as resolve_option() settles it, without reading
		// a value: resolve_option() reads the value of the row it lands on
		// with get_option(), whose maybe_unserialize() makes an object of any
		// class — of another row than this one, where the name is an alias.
		$resolved = AB_MCP_Sync_Option_Name::settle( $name );
		if ( is_wp_error( $resolved ) ) {
			if ( 'ab_mcp_option_unreadable' === $resolved->get_error_code() ) {
				return self::answer( 'unreadable', 'option:' . $name, null, $resolved->get_error_message() ) + array( 'code' => $resolved->get_error_data()['code'] );
			}
			return self::answer( 'guarded', 'option:' . $name, null, $resolved->get_error_message() ) + array( 'code' => 'option_guard' );
		}
		if ( $resolved['name'] !== $name ) {
			return self::answer( 'unreachable', 'option:' . $name, null, sprintf( 'WordPress reads the row %s under this name, so this row is never read and is not taken over.', $resolved['name'] ) ) + array(
				'code'   => 'read_as_other_row',
				'target' => $resolved['name'],
			);
		}
		if ( isset( self::CORE[ $name ] ) ) {
			return self::answer( 'core', 'option:' . $name, null, null ) + array( 'schema' => self::CORE[ $name ] );
		}
		$lock = AB_MCP_Sync_Kinds::lock( 'option', 'unclassified' );
		return self::answer( 'unclassified', $lock['key'], $lock['stage'], $lock['reason'] );
	}

	/**
	 * Whether a stored value keeps the rule of its type.
	 *
	 * @param array  $schema Entry of CORE.
	 * @param string $raw    As stored.
	 * @return bool
	 */
	public static function fits( array $schema, $raw ) {
		$raw = (string) $raw;
		switch ( $schema['type'] ) {
			case 'int':
			case 'ref':
				return 1 === preg_match( '/^\d+\z/', $raw ) || ( isset( $schema['also'] ) && in_array( $raw, $schema['also'], true ) );
			case 'flag':
				return in_array( $raw, array( '', '0', '1' ), true );
			case 'choice':
				return in_array( $raw, $schema['values'], true );
			case 'number':
				return is_numeric( $raw );
			case 'refs':
				$read = AB_MCP_Sync_Canon::unserialized( $raw );
				if ( ! $read['ok'] || ! is_array( $read['value'] ) || ! array_is_list( $read['value'] ) ) {
					return false;
				}
				foreach ( $read['value'] as $id ) {
					if ( ! ( is_int( $id ) || ( is_string( $id ) && preg_match( '/^\d+\z/', $id ) ) ) ) {
						return false;
					}
				}
				return true;
		}
		return true;
	}

	/**
	 * An id of a core option as a marker, only in the spelling of
	 * AB_MCP_Sync_Canon::id_spelling(); another form locks the option
	 * (*:reference_spelling); 0 as it is.
	 *
	 * @param string     $space post or term.
	 * @param int|string $id    As stored.
	 * @param string     $at    Where.
	 * @param array      $acc   Accumulator.
	 * @param bool       $text  Whether a text of digits keeps that it was
	 *                          text (an item of a list; an option of one id
	 *                          is always text).
	 * @return mixed
	 */
	private static function ref( $space, $id, $at, array &$acc, $text ) {
		$n = AB_MCP_Sync_Canon::id_spelling( $id );
		if ( null === $n ) {
			AB_MCP_Sync_Canon::spelling( $acc, $at );
		}
		if ( ! $n ) {
			return $id;
		}
		$acc['refs'][] = array(
			'space'    => $space,
			'id'       => $n,
			'at'       => $at,
			'strength' => 'strong',
		);
		return AB_MCP_Sync_Canon::ref( $space, $n ) + ( $text && is_string( $id ) ? array( 'text' => true ) : array() );
	}

	/**
	 * The canonical value of a core option by its type: references as
	 * markers, texts with the addresses neutral. A value that breaks its
	 * rule locks the option (option:off_schema) and is kept as stored.
	 *
	 * @param array  $schema Entry of CORE.
	 * @param string $raw    As stored.
	 * @param array  $ctx    Context.
	 * @param array  $acc    Accumulator.
	 * @return mixed
	 */
	public static function canonical( array $schema, $raw, array $ctx, array &$acc ) {
		$raw = (string) $raw;
		if ( ! self::fits( $schema, $raw ) ) {
			AB_MCP_Sync_Canon::lock( $acc, 'option', 'off_schema', 'option_value' );
			return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'option', 'option_value' );
		}
		if ( 'ref' === $schema['type'] ) {
			return self::ref( $schema['space'], $raw, 'option_value', $acc, false );
		}
		if ( 'refs' === $schema['type'] ) {
			$read = AB_MCP_Sync_Canon::unserialized( $raw );
			$out  = array();
			foreach ( $read['value'] as $i => $id ) {
				$out[] = self::ref( $schema['space'], $id, 'option_value.' . $i, $acc, true );
			}
			return array( '~php' => $out );
		}
		return AB_MCP_Sync_Canon::value( $raw, $ctx, $acc, 'option', 'option_value' );
	}

	/**
	 * @param string      $status Status.
	 * @param string      $key    Key of the table that answered.
	 * @param string|null $stage  Stage.
	 * @param string|null $reason Reason.
	 * @return array
	 */
	private static function answer( $status, $key, $stage, $reason ) {
		return array(
			'status' => $status,
			'key'    => $key,
			'stage'  => $stage,
			'reason' => $reason,
		);
	}
}

/**
 * Class AB_MCP_Sync_Option_Name: the row a name addresses, settled as
 * AB_MCP_Option_Guard::resolve_option() settles it, without reading a value.
 * The same parts: real_option_name() (trimmed, the two legacy names the
 * core redirects), AB_MCP_Undo::option_row() (the name and the autoload
 * flag of the row the database matches, never its value), the questions of
 * option_write_refused() on the settled name (refused()); only the snapshot
 * with get_option() at the end of resolve_option() is left out, and the
 * translated message of the refusal: __() can load a translation, and with
 * it the locale of the user from the stored rows.
 */
final class AB_MCP_Sync_Option_Name extends AB_MCP_Option_Guard {

	/**
	 * @param string $name Name.
	 * @return string The name WordPress acts on.
	 */
	public static function real( $name ) {
		return self::real_option_name( $name );
	}

	/**
	 * The name of the row a name addresses.
	 *
	 * @param string $given Name.
	 * @return array|WP_Error array( 'name' => settled name ), or the refusal
	 *                        of the guard, or ab_mcp_option_unreadable (its
	 *                        data: code, lookup_failed or not_settled).
	 */
	public static function settle( $given ) {
		$name = self::real_option_name( $given );
		for ( $round = 0; $round < 4; $round++ ) {
			if ( self::refused( $name ) ) {
				return new WP_Error( 'ab_mcp_blocked', 'The option guard of AlphaBridge MCP refuses this option name, so it is not taken over. An administrator changes it in wp-admin.' );
			}
			$row = AB_MCP_Undo::option_row( $name );
			if ( null === $row ) {
				return new WP_Error( 'ab_mcp_option_unreadable', 'The option could not be looked up, so it is not classified. Try again; if it keeps failing, the database error log names the cause.', array( 'code' => 'lookup_failed' ) );
			}
			$settled = is_array( $row ) ? self::real_option_name( $row['name'] ) : $name;
			if ( $settled === $name ) {
				return array( 'name' => $name );
			}
			$name = $settled;
		}
		return new WP_Error( 'ab_mcp_option_unreadable', 'The option name could not be settled, so it is not classified. Try again; if it keeps failing, the database error log names the cause.', array( 'code' => 'not_settled' ) );
	}

	/**
	 * Whether option_write_refused() refuses a name, by the same questions
	 * (refusal() for a write: too long for the column, an invisible
	 * character, on the list or folding onto it; a write lifts no name).
	 *
	 * @param string $name Settled name.
	 * @return bool
	 */
	public static function refused( $name ) {
		return self::too_long_for_column( $name ) || self::has_invisible_chars( $name ) || self::is_blocked( $name ) || self::folds_onto_blocked( $name );
	}
}
