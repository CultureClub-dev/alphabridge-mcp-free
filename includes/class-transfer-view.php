<?php
/**
 * The section «Takeover» of the page «Staging» (Z8, decision 35 of the plan
 * of 01.11.2026, branch 12), drawn from what AB_MCP_Transfer::view() read:
 * nothing is read here. Top to bottom, on the production site of a pair:
 * one sentence with the one way to put changes live; the outcome of the last
 * form; an interrupted run with its journal, its parts, its rest and «Close
 * as checked»; what stayed on the copy and why; what needs a decision; what
 * was changed on the copy, with its buttons; the notice of a moment (one
 * at most, AB_MCP_Transfer_Moments); the run whose details were asked for,
 * with a form per change to undo it; what went live so far, the runs with
 * their state, steps, the time their backups are kept and «Abort»; the
 * technical details, folded (technical_html()): the proof of the protected
 * store, the last report, the pairs of the source with «Discard»; the
 * switch «Hide edition notes», where an edition note can show at all. On
 * the staging site, the way and the technical details with the store; on
 * any other site one line.
 *
 * Every form posts to admin-post.php with an action of its own and a nonce
 * bound to its object (the run, the step, the pair), which AB_MCP_Admin
 * checks with manage_options before anything is done.
 *
 * The texts are in gettext calls with the text domain alphabridge-mcp and
 * translated in the nine bundled languages (branch 13, text/z8), each a
 * whole sentence with its placeholders. What the journal and the tables
 * show of the tools themselves (the operation, the kind, the state of a
 * step, a part or a pair) stays as the tools name it; an object stands by
 * its name (object_word()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-transfer-held.php';

/**
 * Class AB_MCP_Transfer_View
 */
final class AB_MCP_Transfer_View {

	/** Codes of the fetching whose way begins it anew: no «Continue fetching» then. */
	const PICKUP_ANEW = array( 'ab_mcp_sync_pickup_unknown', 'ab_mcp_sync_pickup_nothing', 'ab_mcp_sync_pickup_gone', 'ab_mcp_sync_pickup_wordpress', 'ab_mcp_sync_pickup_too_much' );

	/** Seconds after its last sign of life a run still counts as moved, for the page to go on by itself. */
	const AUTO_FRESH = 600;

	/**
	 * Who takes care of a code of the fetching (H1 of «Holen», the order
	 * after R4): self (the page waits and tries again over «Continue
	 * fetching»: at most so many times, the first pause in minutes, then
	 * 5 and 15, or always that long), reload (another tab finished it: the
	 * page shows the state it reads), run (the open takeover first: the
	 * page waits while it goes on by itself, else its row), look (the
	 * fetching of another person goes on: the page looks again, B1 of the
	 * Behebung), person (its sentence with the one button of its way).
	 * Keyed by each case of AB_MCP_Sync_Pickup::said() and the codes of the
	 * fetcher; any other code is no case of the fetching and stays as the
	 * page showed it.
	 * Read only: the fetching and its handler stay as they are.
	 */
	const PICKUP_CARE = array(
		'busy'            => array( 'self', 5, 1 ),
		'running'         => array( 'self', 5, 1 ),
		'no_connection'   => array( 'self', 5, 1 ),
		'not_confirmed'   => array( 'self', 5, 1 ),
		'not_taken'       => array( 'self', 5, 1 ),
		// The import orders a part anew inside already.
		'import'          => array( 'self', 2, 1 ),
		'chunks'          => array( 'self', 2, 1 ),
		// The limits clear after hours: once after a long pause.
		'quota'           => array( 'self', 1, 15 ),
		'quota_site'      => array( 'self', 1, 15 ),
		// A folder the person makes on the staging site first: no try before it helps.
		'store_none'      => array( 'person', 0, 0 ),
		'store_full'      => array( 'self', 2, 1 ),
		'store_here'      => array( 'self', 2, 1 ),
		// The copy holds too much for one fetching: a new try brings no other end.
		'too_much'        => array( 'person', 0, 0 ),
		'failed'          => array( 'self', 2, 1 ),
		'report'          => array( 'self', 2, 1 ),
		// The stage pairs (P1 of «Paaren»): the part goes back whole; the second failure leaves the stage with a note.
		'pairs'           => array( 'self', 2, 1 ),
		'nothing'         => array( 'reload', 0, 0 ),
		'run'             => array( 'run', 0, 0 ),
		'another'         => array( 'look', 0, 0 ),
		// WordPress here older than on the staging site: an update first, then a new beginning (B3).
		'wordpress'       => array( 'person', 0, 0 ),
		'no_permit'       => array( 'person', 0, 0 ),
		'permit_account'  => array( 'person', 0, 0 ),
		'mode'            => array( 'person', 0, 0 ),
		'key'             => array( 'person', 0, 0 ),
		'anchor'          => array( 'person', 0, 0 ),
		'unknown'         => array( 'person', 0, 0 ),
		'gone'            => array( 'person', 0, 0 ),
		// The rows of the files say why; one that holds the fetching up is the person's.
		'media_too_large' => array( 'person', 0, 0 ),
		'media_unread'    => array( 'person', 0, 0 ),
		'media_withheld'  => array( 'person', 0, 0 ),
		'pairs_skipped'   => array( 'person', 0, 0 ),
		'not_https'       => array( 'person', 0, 0 ),
		'not_partner'     => array( 'person', 0, 0 ),
		'dot_segment'     => array( 'person', 0, 0 ),
	);

	/**
	 * The word of the state of a run; an unknown state as it is.
	 *
	 * @param string $state The state (AB_MCP_Sync_Run).
	 * @return string
	 */
	public static function run_state( $state ) {
		switch ( (string) $state ) {
			case 'open':
				return _x( 'not finished', 'state of a run', 'alphabridge-mcp' );
			case 'interrupted':
				return _x( 'interrupted', 'state of a run', 'alphabridge-mcp' );
			case 'reverting':
				return _x( 'being undone', 'state of a run', 'alphabridge-mcp' );
			case 'closed_done':
				return _x( 'done', 'state of a run', 'alphabridge-mcp' );
			case 'closed_findings':
				return _x( 'finished, please check', 'state of a run', 'alphabridge-mcp' );
			case 'closed_aborted':
				return _x( 'aborted', 'state of a run', 'alphabridge-mcp' );
			case 'closed_checked':
				return _x( 'closed as checked', 'state of a run', 'alphabridge-mcp' );
			case 'closed_reverted':
				return _x( 'undone', 'state of a run', 'alphabridge-mcp' );
		}
		return (string) $state;
	}

	/**
	 * The word of the state of a step (AB_MCP_Sync_Run::STEP_STATES); an
	 * unknown state as it is. The stored code stays as it is: only the page
	 * shows the word (Codex round 1 of branch 13, B).
	 *
	 * @param string $state The state of the step.
	 * @return string
	 */
	public static function step_state( $state ) {
		$words = array(
			'planned' => _x( 'planned', 'state of a step', 'alphabridge-mcp' ),
			'begun'   => _x( 'begun', 'state of a step', 'alphabridge-mcp' ),
			'done'    => _x( 'done', 'state of a step', 'alphabridge-mcp' ),
			'skipped' => _x( 'skipped', 'state of a step', 'alphabridge-mcp' ),
			'failed'  => _x( 'failed', 'state of a step', 'alphabridge-mcp' ),
			'unclear' => _x( 'unclear', 'state of a step', 'alphabridge-mcp' ),
		);
		return $words[ (string) $state ] ?? (string) $state;
	}

	/**
	 * The word of the operation of a step (AB_MCP_Sync_Run::OPS); an unknown
	 * one as it is.
	 *
	 * @param string $op The operation.
	 * @return string
	 */
	public static function op( $op ) {
		$words = array(
			'check'  => _x( 'check', 'operation of a step', 'alphabridge-mcp' ),
			'write'  => _x( 'write', 'operation of a step', 'alphabridge-mcp' ),
			'post'   => _x( 'post-processing', 'operation of a step', 'alphabridge-mcp' ),
			'verify' => _x( 'verification', 'operation of a step', 'alphabridge-mcp' ),
			'revert' => _x( 'way back', 'operation of a step', 'alphabridge-mcp' ),
		);
		return $words[ (string) $op ] ?? (string) $op;
	}

	/**
	 * The word of the kind of an object the takeover writes
	 * (AB_MCP_Sync_Engine::writer()); an unknown kind as it is.
	 *
	 * @param string $kind The kind.
	 * @return string
	 */
	public static function kind( $kind ) {
		$words = array(
			'post'        => _x( 'post', 'kind of an object', 'alphabridge-mcp' ),
			'term'        => _x( 'term', 'kind of an object', 'alphabridge-mcp' ),
			'attachment'  => _x( 'attachment', 'kind of an object', 'alphabridge-mcp' ),
			'menu'        => _x( 'menu', 'kind of an object', 'alphabridge-mcp' ),
			'menu_item'   => _x( 'menu item', 'kind of an object', 'alphabridge-mcp' ),
			'widget_area' => _x( 'widget area', 'kind of an object', 'alphabridge-mcp' ),
			'custom_css'  => _x( 'additional CSS', 'kind of an object', 'alphabridge-mcp' ),
			'option'      => _x( 'option', 'kind of an object', 'alphabridge-mcp' ),
		);
		return $words[ (string) $kind ] ?? (string) $kind;
	}

	/**
	 * The names WordPress gives the settings of EVERYDAY and FIELDS
	 * (AB_MCP_Sync_Option_Schema) on its own pages, in its own words
	 * (translated by WordPress, option_word()); one without a word here stands
	 * by its option.
	 */
	const OPTION_WORDS = array(
		'site_icon'                    => 'Site Icon',
		'date_format'                  => 'Date Format',
		'time_format'                  => 'Time Format',
		'start_of_week'                => 'Week Starts On',
		'timezone_string'              => 'Timezone',
		'gmt_offset'                   => 'Timezone',
		'show_on_front'                => 'Your homepage displays',
		'page_on_front'                => 'Your homepage displays',
		'page_for_posts'               => 'Your homepage displays',
		'sticky_posts'                 => 'Sticky',
		'posts_per_page'               => 'Number of recent posts shown on archive pages',
		'posts_per_rss'                => 'Number of recent items shown in syndication feeds',
		'rss_use_excerpt'              => 'For each post in a feed, include',
		'blog_charset'                 => 'Encoding for pages and feeds',
		'permalink_structure'          => 'Permalink structure',
		'category_base'                => 'Category base',
		'tag_base'                     => 'Tag base',
		'wp_random_base'               => 'Random base',
		'wp_page_for_privacy_policy'   => 'Privacy Policy',
		'uploads_use_yearmonth_folders' => 'Organize my uploads into month- and year-based folders',
		'use_smilies'                  => 'Formatting',
		'use_balanceTags'              => 'Formatting',
		'default_email_category'       => 'Default Mail Category',
		'ping_sites'                   => 'Update Services',
		'default_category'             => 'Default Post Category',
		'default_post_format'          => 'Default Post Format',
		'thumbnail_size_w'             => 'Thumbnail size',
		'thumbnail_size_h'             => 'Thumbnail size',
		'thumbnail_crop'               => 'Thumbnail size',
		'medium_size_w'                => 'Medium size',
		'medium_size_h'                => 'Medium size',
		'large_size_w'                 => 'Large size',
		'large_size_h'                 => 'Large size',
		'default_comment_status'       => 'Default post settings',
		'default_ping_status'          => 'Default post settings',
		'default_pingback_flag'        => 'Default post settings',
		'require_name_email'           => 'Other comment settings',
		'comment_registration'         => 'Other comment settings',
		'close_comments_for_old_posts' => 'Other comment settings',
		'close_comments_days_old'      => 'Other comment settings',
		'show_comments_cookies_opt_in' => 'Other comment settings',
		'thread_comments'              => 'Other comment settings',
		'thread_comments_depth'        => 'Other comment settings',
		'page_comments'                => 'Comment Pagination',
		'comments_per_page'            => 'Comment Pagination',
		'default_comments_page'        => 'Comment Pagination',
		'comment_order'                => 'Comment Pagination',
		'comments_notify'              => 'Email me whenever',
		'moderation_notify'            => 'Email me whenever',
		'wp_notes_notify'              => 'Email me whenever',
		'comment_moderation'           => 'Before a comment appears',
		'comment_previously_approved'  => 'Before a comment appears',
		'comment_max_links'            => 'Comment Moderation',
		'moderation_keys'              => 'Comment Moderation',
		'disallowed_keys'              => 'Disallowed Comment Keys',
		'show_avatars'                 => 'Avatar Display',
		'avatar_rating'                => 'Maximum Rating',
		'avatar_default'               => 'Default Avatar',
	);

	/** How many changes a sentence names before it counts the rest (changes_text()). */
	const NAMED = 5;

	/** How many of the changes of a run its row under «What went live so far» names before it counts the rest (went_text()). */
	const WENT = 3;

	/** How many changes the list «Stayed on the copy» names under each reason before the line that opens the others. */
	const STAYED = 10;

	/** How many of each reason it names behind that line; it counts what is past them. */
	const STAYED_MORE = 500;

	/** How many things removed from a menu its sentence names before it counts the rest. */
	const REMOVED = 3;

	/** The reasons of the list «Stayed on the copy» (AB_MCP_Transfer::why_stays(), AB_MCP_Sync_Start::locked()) in the order they stand in. */
	const REASONS = array( 'draft', 'gone', 'removed', 'out', 'part', 'locked', 'password', 'setting', 'switch', 'both', 'differs', 'must_use', 'pro', 'unclear', 'row', '', 'language', 'file', 'theme' );

	/** The reasons a page or post deleted on the copy stays on the live site (AB_MCP_Sync_Out::each()), in the order the question names them; then those of a menu item, category or tag, which has no trash. */
	const OUT = array( 'comments', 'front', 'posts_page', 'under', 'trash', 'changed', 'saved', 'rest', 'used', 'linked', 'default', 'above', 'edited', 'back', 'held_menu', 'held_link', 'removed', 'other' );

	/** The page of wp-admin with the field of a setting each website has for itself, as WordPress names it in its menu. */
	const SETTING_PAGES = array(
		'locale'                        => 'General',
		'permalink_structure'           => 'Permalinks',
		'category_base'                 => 'Permalinks',
		'tag_base'                      => 'Permalinks',
		'wp_random_base'                => 'Permalinks',
		'uploads_use_yearmonth_folders' => 'Media',
		'default_email_category'        => 'Writing',
		'ping_sites'                    => 'Writing',
		'use_smilies'                   => 'Writing',
		'use_balanceTags'               => 'Writing',
		'blog_charset'                  => 'Reading',
	);

	/**
	 * A change of the copy as the card names it: its kind in a word and its
	 * name as a person knows it (its title on this site, where this account
	 * may read it, else what the report calls it). '' for what has no word here (a table, the server): the
	 * sentence counts it only.
	 *
	 * @param array $one kind, subtype, live, ref and name (put names of AB_MCP_Transfer::unpaired()); of a widget its area as subtype.
	 * @return string Plain text.
	 */
	public static function change_word( array $one ) {
		if ( isset( $one['files'] ) ) {
			// The files of the translations are one change (AB_MCP_Put_Live::folded()).
			/* translators: %d: how many; one change in a list of changes, e.g. plugin “Akismet”, 248 translation files. */
			return sprintf( _n( '%d translation file', '%d translation files', (int) $one['files'], 'alphabridge-mcp' ), (int) $one['files'] );
		}
		$kind    = (string) $one['kind'];
		$subtype = (string) $one['subtype'];
		$live    = (int) $one['live'];
		$name    = 'attachment' === $kind ? wp_basename( (string) $one['name'] ) : (string) $one['name'];
		if ( in_array( $kind, array( 'post', 'attachment' ), true ) ) {
			$name = self::title_here( $live, $name );
		} elseif ( in_array( $kind, array( 'term', 'menu' ), true ) ) {
			$term = $live > 0 ? get_term( $live ) : null;
			$name = $term instanceof WP_Term ? (string) $term->name : $name;
		} elseif ( 'menu_item' === $kind ) {
			$post = $live > 0 ? get_post( $live ) : null;
			$item = $post instanceof WP_Post ? wp_setup_nav_menu_item( clone $post ) : null;
			$name = is_object( $item ) ? (string) $item->title : $name;
		} elseif ( 'widget_area' === $kind ) {
			$name = (string) ( $GLOBALS['wp_registered_sidebars'][ (string) $one['ref'] ]['name'] ?? '' );
		} elseif ( 'widget' === $kind ) {
			$name = self::widget_name( (string) $one['ref'] );
		} elseif ( 'core' === $kind && 'locale' === $one['ref'] ) {
			$kind = 'option';
			// phpcs:ignore WordPress.WP.I18n -- a text of WordPress itself, in its own text domain.
			$name = translate( 'Site Language', 'default' );
		} elseif ( 'option' === $kind ) {
			$name = self::option_word( (string) $one['ref'] );
		} elseif ( 'plugin' === $kind ) {
			$found = self::plugin_name( (string) $one['ref'] );
			$name  = '' !== $name && $found === (string) $one['ref'] ? $name : $found;
		} elseif ( in_array( $kind, array( 'mu_plugin', 'language', 'upload' ), true ) ) {
			if ( 0 === strpos( (string) $one['ref'], 'sha256:' ) ) {
				// A name a credential holds is no word for a person.
				return '';
			}
			$name = 'mu_plugin' === $kind ? self::plugin_name( (string) $one['ref'], true ) : ( 'language' === $kind ? wp_basename( (string) $one['ref'] ) : (string) $one['ref'] );
		} elseif ( in_array( $kind, array( 'theme', 'theme_choice' ), true ) ) {
			$name  = 'theme' === $kind ? (string) $one['ref'] : $name;
			$theme = '' === $name ? null : wp_get_theme( $name );
			$name  = null !== $theme && $theme->exists() ? (string) $theme->get( 'Name' ) : $name;
		}
		$name = trim( (string) preg_replace( '/\s+/u', ' ', wp_html_excerpt( $name, 60, '…' ) ) );
		if ( 'custom_css' === $kind || ( 'menu_item' === $kind && '' === $name ) ) {
			return self::kind( $kind );
		}
		if ( 'option' === $kind && 'blogname' === $one['ref'] ) {
			return _x( 'site title', 'a change on the copy', 'alphabridge-mcp' );
		}
		if ( 'option' === $kind && 'blogdescription' === $one['ref'] ) {
			return _x( 'tagline', 'a change on the copy', 'alphabridge-mcp' );
		}
		$name = '' === $name ? ( ctype_digit( (string) $one['ref'] ) ? '#' : '' ) . (string) $one['ref'] : $name;
		if ( '' === $name ) {
			return '';
		}
		$words = array(
			/* translators: %s: the title of a page. */
			'post:page'             => _x( 'page “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the title of a post. */
			'post:post'             => _x( 'post “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the title of an image. */
			'attachment'            => _x( 'image “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a menu. */
			'menu'                  => _x( 'menu “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the label of a menu item. */
			'menu_item'             => _x( 'menu item “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a widget area. */
			'widget_area'           => _x( 'widgets in “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: 1: the title of a widget, or how its text begins, or its kind, 2: the name of its widget area. */
			'widget'                => _x( 'widget “%1$s” in “%2$s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a category. */
			'term:category'         => _x( 'category “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a template of a block theme. */
			'post:wp_template'      => _x( 'template “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a template part of a block theme. */
			'post:wp_template_part' => _x( 'template part “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a pattern. */
			'post:wp_block'         => _x( 'pattern “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a navigation menu of a block theme. */
			'post:wp_navigation'    => _x( 'navigation “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a plugin. */
			'plugin'                => _x( 'plugin “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a theme. */
			'theme'                 => _x( 'theme “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a must-use plugin. */
			'mu_plugin'             => _x( 'must-use plugin “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a language file. */
			'language'              => _x( 'language file “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the path of a file below the folder uploads. */
			'upload'                => _x( 'file “%s” in the uploads folder', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a theme. */
			'theme_choice'          => _x( 'theme “%s”', 'a change on the copy', 'alphabridge-mcp' ),
			/* translators: %s: the name of a setting, as WordPress shows it. */
			'option'                => _x( 'setting “%s”', 'a change on the copy', 'alphabridge-mcp' ),
		);
		$word  = $words[ in_array( $kind, array( 'post', 'term' ), true ) ? $kind . ':' . $subtype : $kind ] ?? null;
		if ( null !== $word ) {
			return sprintf( $word, $name, $GLOBALS['wp_registered_sidebars'][ $subtype ]['name'] ?? $subtype );
		}
		// Any other post type or taxonomy, by the word its site registers.
		$type  = 'post' === $kind ? get_post_type_object( $subtype ) : ( 'term' === $kind ? get_taxonomy( $subtype ) : null );
		$label = is_object( $type ) ? (string) ( $type->labels->singular_name ?? '' ) : '';
		if ( '' === $label || 'wp_global_styles' === $subtype ) {
			return $label;
		}
		/* translators: 1: what it is, as WordPress or a plugin names it (Tag, Product, …), 2: its name. */
		return sprintf( _x( '%1$s “%2$s”', 'a change on the copy', 'alphabridge-mcp' ), $label, $name );
	}

	/**
	 * What a person knows a widget of this site by: its title, else its text,
	 * else its kind, of a block that of its first block.
	 *
	 * @param string $id Its id, such as text-3.
	 * @return string
	 */
	private static function widget_name( $id ) {
		$base = (string) preg_replace( '/-\d+\z/', '', $id );
		$is   = ( (array) get_option( 'widget_' . $base ) )[ (int) substr( $id, strlen( $base ) + 1 ) ] ?? null;
		foreach ( array( 'title', 'text', 'content' ) as $field ) {
			$said = is_array( $is ) && is_string( $is[ $field ] ?? null ) ? trim( wp_strip_all_tags( $is[ $field ] ) ) : '';
			if ( '' !== $said ) {
				return $said;
			}
		}
		$block = 'block' === $base && is_string( $is['content'] ?? null ) ? WP_Block_Type_Registry::get_instance()->get_registered( (string) ( parse_blocks( $is['content'] )[0]['blockName'] ?? '' ) ) : null;
		$type  = $GLOBALS['wp_widget_factory']->get_widget_object( $base );
		return (string) ( null !== $block && '' !== (string) $block->title ? $block->title : ( $type->name ?? $base ) );
	}

	/**
	 * What a step wrote or takes back, by kind and name (change_word()): its
	 * title on this site, else the name its journal keeps, else its number.
	 * Text of the sites, escaped where it is shown.
	 *
	 * @param array $object kind, live_ref, staging_ref and identity, each where it is known.
	 * @return string Plain text.
	 */
	private static function object_word( array $object ) {
		$kind     = (string) ( $object['kind'] ?? '' );
		$live     = (string) ( $object['live_ref'] ?? '' );
		$ref      = '' !== $live ? $live : (string) ( $object['staging_ref'] ?? '' );
		$identity = is_array( $object['identity'] ?? null ) ? $object['identity'] : array();
		$subtype  = $identity['post_type'] ?? $identity['taxonomy'] ?? '';
		if ( '' === $subtype && (int) $live > 0 ) {
			// The journal of a step that did not get that far, or of the way back, names the kind only.
			$here    = 'post' === $kind ? get_post( (int) $live ) : ( 'term' === $kind ? get_term( (int) $live ) : null );
			$subtype = $here instanceof WP_Post ? $here->post_type : ( $here instanceof WP_Term ? $here->taxonomy : '' );
		}
		$name = '';
		foreach ( array( 'post_name', 'slug', 'file' ) as $field ) {
			$name = '' === $name && is_string( $identity[ $field ] ?? null ) ? $identity[ $field ] : $name;
		}
		$word = self::change_word(
			array(
				'kind'    => $kind,
				'subtype' => is_string( $subtype ) ? $subtype : '',
				'live'    => $live,
				'ref'     => $ref,
				'name'    => $name,
			)
		);
		return '' !== $word ? $word : trim( self::kind( $kind ) . ' ' . $ref );
	}

	/**
	 * The name of a setting as WordPress shows it on its page, in the
	 * language WordPress has it in; the name of the option where it has none.
	 *
	 * @param string $option The option.
	 * @return string
	 */
	private static function option_word( $option ) {
		// phpcs:ignore WordPress.WP.I18n -- a text of WordPress itself, in its own text domain.
		return isset( self::OPTION_WORDS[ $option ] ) ? translate( self::OPTION_WORDS[ $option ], 'default' ) : $option;
	}

	/**
	 * The name of a plugin by its ref (its folder or file), from its head on
	 * this site; the ref where it is not here.
	 *
	 * @param string $ref The ref.
	 * @return string
	 */
	private static function plugin_name( $ref, $must_use = false ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( $must_use ? get_mu_plugins() : get_plugins() as $file => $head ) {
			if ( in_array( $ref, array( (string) $file, dirname( (string) $file ) ), true ) && '' !== (string) ( $head['Name'] ?? '' ) ) {
				return (string) $head['Name'];
			}
		}
		return $ref;
	}

	/**
	 * How many changes are still only on the copy, the first of them by kind
	 * and name (at most NAMED, each word once), and the way to why; where
	 * none has a word here, the sentence of the line of a click that counts
	 * them only.
	 *
	 * @param int     $n     How many.
	 * @param array[] $names What they are (put names of AB_MCP_Transfer::unpaired()).
	 * @return string Plain text.
	 */
	public static function changes_text( $n, array $names ) {
		$words = self::words_of( $names, min( self::NAMED, (int) $n ) );
		if ( array() === $words ) {
			return self::left_text( $n );
		}
		$list = self::words_list( $words, (int) $n );
		/* translators: 1: changes that did not go live, 2: the first of them by kind and name, e.g. menu “Main menu”, widgets in “Footer”, tagline. */
		return sprintf( _n( '%1$d change is still only on the copy: %2$s.', '%1$d changes are still only on the copy: %2$s.', (int) $n, 'alphabridge-mcp' ), (int) $n, $list ) . ' ' . AB_MCP_Put_Live::elsewhere();
	}

	/**
	 * The first changes by kind and name, each word once; those without a
	 * word are left out.
	 *
	 * @param array[] $names What they are (change_word()).
	 * @param int     $most  How many at most.
	 * @return string[]
	 */
	private static function words_of( array $names, $most ) {
		$words = array();
		foreach ( $names as $one ) {
			$word = count( $words ) < $most ? self::change_word( $one ) : '';
			if ( '' !== $word ) {
				$words[ $word ] = $word;
			}
		}
		return array_values( $words );
	}

	/**
	 * The words a line of the question of «Put this state live» names, NAMED
	 * at most (AB_MCP_Put_Live::question(), which keeps them).
	 *
	 * @param array[] $names What they are (change_word()).
	 * @return string[]
	 */
	public static function first_words( array $names ) {
		return self::words_of( $names, self::NAMED );
	}

	/**
	 * Words in one line, with how many more there are.
	 *
	 * @param string[] $words words_of().
	 * @param int      $n     How many changes there are.
	 * @return string Plain text.
	 */
	private static function words_list( array $words, $n ) {
		return implode( ', ', $words ) . ( $n > count( $words ) ? ' ' . self::more_text( $n - count( $words ) ) : '' );
	}

	/**
	 * How many more changes there are than those named before it.
	 *
	 * @param int $n How many.
	 * @return string Plain text.
	 */
	private static function more_text( $n ) {
		/* translators: %d: how many more changes there are than those named before it. */
		return sprintf( _x( 'and %d more', 'changes on the copy', 'alphabridge-mcp' ), (int) $n );
	}

	/**
	 * Sentence 17: how many changes did not go live, and the way to why.
	 *
	 * @param int $n How many.
	 * @return string Plain text.
	 */
	private static function left_text( $n ) {
		/* translators: %d: changes that did not go live. */
		return sprintf( _n( '%d change did not go live. Why, and what to do, is under More settings → Takeover.', '%d changes did not go live. Why, and what to do, is under More settings → Takeover.', (int) $n, 'alphabridge-mcp' ), (int) $n );
	}

	/**
	 * What a click says that changed nothing a visitor sees, with the changes
	 * of the copy that stay there.
	 *
	 * @param int     $n     How many stay; for 0 the sentence alone.
	 * @param array[] $names As changes_text().
	 * @return string Plain text.
	 */
	public static function nothing_text( $n, array $names ) {
		return __( 'Nothing changed for your visitors.', 'alphabridge-mcp' ) . ( $n > 0 ? ' ' . self::changes_text( $n, $names ) : '' );
	}

	/**
	 * How many changes went or go live without being published (sentence 27).
	 *
	 * @param int $n How many.
	 * @return string Plain text.
	 */
	public static function hidden_text( $n ) {
		/* translators: %d: changes not published on the copy. */
		return sprintf( _n( '%d change goes to the live site but stays unpublished, as on the copy. Your visitors do not see it.', '%d changes go to the live site but stay unpublished, as on the copy. Your visitors do not see them.', (int) $n, 'alphabridge-mcp' ), (int) $n );
	}

	/**
	 * The word of the state of a part of an object (its journal, its way
	 * back, a file of an attachment); an unknown state as it is.
	 *
	 * @param string $state The state of the part.
	 * @return string
	 */
	public static function part_state( $state ) {
		$words = array(
			'planned'      => _x( 'planned', 'state of a part', 'alphabridge-mcp' ),
			'begun'        => _x( 'begun', 'state of a part', 'alphabridge-mcp' ),
			'read'         => _x( 'written and read back', 'state of a part', 'alphabridge-mcp' ),
			'written'      => _x( 'written, read back other than its target', 'state of a part', 'alphabridge-mcp' ),
			'failed'       => _x( 'failed', 'state of a part', 'alphabridge-mcp' ),
			'left'         => _x( 'left as it is', 'state of a part', 'alphabridge-mcp' ),
			'not_reached'  => _x( 'not reached', 'state of a part', 'alphabridge-mcp' ),
			'unclear'      => _x( 'unclear', 'state of a part', 'alphabridge-mcp' ),
			'unchanged'    => _x( 'unchanged (as the backup)', 'state of a part', 'alphabridge-mcp' ),
			'restored'     => _x( 'put back', 'state of a part', 'alphabridge-mcp' ),
			'check_needed' => _x( 'not put back, check needed', 'state of a part', 'alphabridge-mcp' ),
			'creating'     => _x( 'being made', 'state of a part', 'alphabridge-mcp' ),
			'laid'         => _x( 'laid', 'state of a part', 'alphabridge-mcp' ),
			'partial'      => _x( 'laid in part', 'state of a part', 'alphabridge-mcp' ),
			'present'      => _x( 'present already', 'state of a part', 'alphabridge-mcp' ),
		);
		return $words[ (string) $state ] ?? (string) $state;
	}

	/**
	 * The word of the state of an object pair (AB_MCP_Sync_Pairs::STATES);
	 * an unknown state as it is.
	 *
	 * @param string $state The state of the pair.
	 * @return string
	 */
	public static function pair_state( $state ) {
		$words = array(
			'active'   => _x( 'active', 'state of an object pair', 'alphabridge-mcp' ),
			'deleted'  => _x( 'ended', 'state of an object pair', 'alphabridge-mcp' ),
			'unclear'  => _x( 'unclear', 'state of an object pair', 'alphabridge-mcp' ),
			'residual' => _x( 'rest', 'state of an object pair', 'alphabridge-mcp' ),
		);
		return $words[ (string) $state ] ?? (string) $state;
	}

	/**
	 * The section.
	 *
	 * @param array $view AB_MCP_Transfer::view().
	 * @return string HTML, escaped.
	 */
	public static function html( array $view ) {
		$html  = '<section class="ab-card ab-staging-transfer" id="' . esc_attr( AB_MCP_Transfer::ANCHOR ) . '" aria-labelledby="ab-staging-transfer-title">';
		$html .= '<p class="ab-eyebrow">' . esc_html__( 'Takeover', 'alphabridge-mcp' ) . '</p>';
		$html .= '<h2 class="ab-card__title" id="ab-staging-transfer-title">' . esc_html__( 'What stayed on the copy, and what went live', 'alphabridge-mcp' ) . '</h2>';
		if ( 'staging' === $view['side'] ) {
			$keyed = null !== ( $view['status']['key'] ?? null );
			// Without a store nothing is taken over from here: its sentence says so, not the opposite above it.
			$html .= $keyed && empty( $view['store']['available'] ) ? '' : '<p class="ab-direct__status">' . esc_html( $keyed ? __( 'Your live site gets its changes from here. To put them live, open AlphaBridge → Staging on your live site and click Put this state live there.', 'alphabridge-mcp' ) : $view['status']['next'] ) . '</p>';
			return $html . self::outcome_html( $view ) . self::technical_html( $view, self::store_html( $view['store'] ) ) . '</section>';
		}
		$active = 'production' === $view['side'] ? $view['status']['anchor']['active'] : null;
		$runs   = array() !== $view['runs'] || array() !== ( $view['pinned'] ?? array() ) || null !== $view['interrupted'] || null !== $view['run'];
		$in     = is_array( $view['entrance'] ?? null ) ? $view['entrance'] : null;
		if ( null !== $in ) {
			$in['run'] = self::run_auto( $in['run'] ?? null, $view['outcome'] );
		}
		$chain = null === $in ? array( null, false ) : self::chain_of( $view, $in );
		if ( null !== $active ) {
			// Only with a current state: without one the card above has no button «Put this state live».
			// Nor while its question stands or another person puts live (put_button()), or while the copy is not connected any more.
			$html .= self::has_state( $in ) ? '<p class="ab-direct__status">' . ( self::put_button( $view ) && ! ( class_exists( 'AB_MCP_Sync_Pickup' ) && '' !== AB_MCP_Sync_Pickup::lost() ) ? esc_html__( 'To put changes live, use Put this state live above.', 'alphabridge-mcp' ) . ' ' : '' ) . esc_html__( 'Here you see what stayed on the copy and why, and what already went live.', 'alphabridge-mcp' ) . '</p>' : '';
		} elseif ( 'production' === $view['side'] ) {
			$html .= '<p class="ab-direct__status">' . esc_html( $view['status']['next'] ) . '</p>';
		} elseif ( ! $runs ) {
			$html .= '<p class="ab-note">' . esc_html__( 'Nothing to show yet: this site is not connected to a staging copy.', 'alphabridge-mcp' ) . '</p>';
		}
		if ( null === $active && $runs ) {
			// The runs stay without the key (Codex round 1 of branch 12, B);
			// only what needs it is left out, and why.
			$html .= '<p class="ab-note ab-staging-transfer__no-key">' . esc_html__( 'The connection to the copy is not confirmed at the moment, so you see only what went live before. To undo something, confirm the connection first.', 'alphabridge-mcp' ) . '</p>';
		}
		$html .= null === $in ? self::outcome_html( $view ) : self::said_html( $view, $in );
		if ( null !== $view['interrupted'] ) {
			$html .= self::interrupted_html( $view['interrupted'], (int) ( $view['run']['run']['run_id'] ?? 0 ) );
		}
		$html .= null === $in ? '' : self::pieces_html( $view, $in, $chain[0], $chain[1] );
		$store = null !== $active || 'production' === $view['side'] ? self::store_html( $view['store'] ) : '';
		if ( null !== $active && ! $view['status']['tables'] ) {
			return $html . '<p class="ab-direct__status">' . esc_html( $view['status']['next'] ) . '</p>' . self::technical_html( $view, $store ) . '</section>';
		}
		if ( null === $active && ! $runs ) {
			return $html . self::technical_html( $view, $store ) . '</section>';
		}
		$html .= self::notice_html( $view['notice'], $view['notes'] );
		if ( null !== $view['run'] && ( null === $view['interrupted'] || (int) $view['run']['run']['run_id'] !== (int) $view['interrupted']['run']['run_id'] ) ) {
			$html .= self::run_html( $view['run'] );
		}
		$html  .= self::runs_html( $view['runs'], $view['pinned'] ?? array(), $view['runs_next'] ?? null, (int) ( $view['pinned_more'] ?? 0 ) );
		$report = null !== $active && null === ( $view['entrance']['report'] ?? null ) ? self::report_html( $view['report'] ) : '';
		$html  .= self::technical_html( $view, $store . $report . self::pairs_html( $view['pairs'] ) );
		// The switch stands in the notice where one shows, else here.
		$html .= null === $view['notice'] ? self::notes_html( $view['notes'] ) : '';
		return $html . '</section>';
	}

	/**
	 * The technical details at the end of the section, folded: where the
	 * backups are, the last report, what belongs together on both sites.
	 * Open on a later page of the pairs and after an answer, which can be
	 * that of «Discard», and where this site has no protected store: what
	 * the person can do about it stands there. A link to a part of it opens
	 * it in the browser (admin.js, unfold()). '' without a part.
	 *
	 * @param array  $view  AB_MCP_Transfer::view().
	 * @param string $parts HTML, escaped.
	 * @return string HTML, escaped.
	 */
	private static function technical_html( array $view, $parts ) {
		if ( '' === $parts ) {
			return '';
		}
		$open = null !== $view['outcome'] || (int) ( $view['pairs']['after'] ?? 0 ) > 0 || ( is_array( $view['store'] ) && empty( $view['store']['available'] ) );
		return '<details class="ab-staging-transfer__technical"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( 'Technical details', 'alphabridge-mcp' ) . '</summary>' . $parts . '</details>';
	}

	/**
	 * Whether the page has a current state of the staging site for the person:
	 * her report is done and no fetching goes on. Only then the list stands,
	 * and the card above it has the button «Put this state live».
	 *
	 * @param array|null $in The entrance.
	 * @return bool
	 */
	private static function has_state( $in ) {
		$pickup = $in['pickup'] ?? null;
		return is_array( $in['report'] ?? null ) && ! empty( $in['report']['done'] ) && ! ( is_array( $pickup ) && 'done' !== $pickup['stage'] );
	}

	/**
	 * The outcome of the last form, under the first sentence of the section;
	 * where the person has the list of the pieces, said_html() says it.
	 *
	 * @param array $view AB_MCP_Transfer::view().
	 * @return string HTML, escaped.
	 */
	public static function outcome_html( array $view ) {
		if ( null === $view['outcome'] ) {
			return '';
		}
		return '<div class="notice inline notice-' . ( $view['outcome']['ok'] ? 'success' : 'error' ) . ' ab-staging-transfer__outcome"><p>' . esc_html( $view['outcome']['text'] ) . '</p></div>';
	}

	/**
	 * The form of the fetching on the production site (T5, P2 of the screen,
	 * H1 of «Holen»): «Fetch the state from staging»; while a fetching of
	 * this person goes on «Continue fetching» first with the packages so
	 * far, and the mark the page goes on by itself with (auto_attrs()), only
	 * with no run open and not after a refusal of another form. With a code
	 * (kept by the step, or that of the refusal of the last click on this
	 * form before a step was kept: a lock, nothing to continue, an open run)
	 * its care (pickup_care()): self, the mark with its tries, its pause and
	 * the line that the page tries again by itself, its sentence and
	 * «Continue fetching» for the script to hide while it waits and to show
	 * once the tries are used; reload, a fetching another tab finished
	 * stands without the refusal; run, while the open takeover of this
	 * person goes on by itself a line that fetching waits for it and no
	 * button, else the sentence that names its row and «Continue fetching»;
	 * person, its sentence and the one button of its way («Continue
	 * fetching», or from the start where the way begins anew, Behebung L12).
	 * The answer of the last click that the form says leaves $view, so it
	 * stands once.
	 *
	 * @param array|null $pickup AB_MCP_Sync_Pickup::state(), with way where the entrance gave it.
	 * @param array      $view   AB_MCP_Transfer::view(); its outcome may be taken.
	 * @param string     $print  AB_MCP_Sync_Pickup::footprint().
	 * @param string     $key    auto_key() of the person and the pair.
	 * @return string HTML, escaped.
	 */
	public static function pickup_html( $pickup, array &$view, $print, $key ) {
		$goes  = is_array( $pickup ) && 'done' !== $pickup['stage'];
		$is    = self::pickup_is( $pickup, $view );
		$stand = $goes ? $pickup['stage'] . ':' . (int) $pickup['packages'] . ':' . count( (array) $pickup['notes'] ) . ':' . $print : '';
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-staging-pickup" data-ab-auto-key="' . esc_attr( $key ) . '"';
		if ( $is['retry'] ) {
			$html .= self::auto_attrs( $is['short'] . '|' . $stand, 0, false ) . ' data-ab-auto-free data-ab-auto-retry="' . (int) $is['care']['tries'] . '" data-ab-auto-wait="' . (int) $is['care']['wait'] . '" data-ab-auto-code="' . esc_attr( $is['short'] ) . '"';
		} elseif ( $is['auto'] ) {
			$html .= self::auto_attrs( $stand, 0, 'report' === $pickup['stage'] ) . ' data-ab-auto-free';
		} elseif ( '' !== $is['open'] ) {
			// Opening the page without a valid report presses «Fetch the state from staging» (H2).
			$html .= self::auto_attrs( 'open:' . $is['open'] . ':' . $print, 0, true, 'begin' ) . ' data-ab-auto-free data-ab-auto-open';
		} elseif ( $is['look'] ) {
			// The seconds until the fetching of the other person counts as left off: the page looks again then at the latest.
			$html .= ' data-ab-auto-look="' . (int) $is['left'] . '"';
		}
		$html .= null === $is['report'] ? '' : ' data-ab-auto-report="' . (int) $is['report'] . '"';
		$html .= '>' . wp_nonce_field( 'ab_mcp_transfer_pickup', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_transfer_pickup">';
		if ( ! $goes ) {
			return $html . self::pickup_start( $is ) . '</form>';
		}
		// While the page waits to try again the script hides the sentence (not one that stands, B2) and the button.
		$hide  = $is['retry'] ? ' data-ab-auto-hide' : '';
		$html .= ( '' === $is['said'] ? '' : '<p class="ab-direct__status"' . ( $is['stands'] ? '' : $hide ) . '>' . esc_html( $is['said'] ) . '</p>' ) . self::pickup_buttons( $is['buttons'], $hide );
		return $html . ( $is['retry'] || $is['auto'] ? self::auto_line( __( 'Paused: fetching rests until you click Continue fetching.', 'alphabridge-mcp' ), $is['retry'] ) : '' ) . '</form>';
	}

	/**
	 * The form with which «Make a staging copy» goes on while it notes the
	 * state of this site («klick-anfangsstand»): «Go on», and where no step
	 * was refused the mark the page goes on by itself with; the stand is the
	 * parts kept and the objects noted so far (the index of a very large site
	 * takes parts of its own first, so the objects alone would stand still).
	 *
	 * @param array $lage AB_MCP_Sync_Copy::state(): taking or stopped, with objects and parts.
	 * @return string HTML, escaped.
	 */
	public static function start_html( array $lage ) {
		$auto = 'taking' === $lage['state'];
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-place__form" data-ab-auto-key="' . esc_attr( self::auto_key( 'start' ) ) . '"' . ( $auto ? self::auto_attrs( 'start:' . (int) $lage['parts'] . ':' . (int) $lage['objects'], 0, false ) . ' data-ab-auto-free' : '' ) . '>';
		$html .= wp_nonce_field( 'ab_mcp_staging_copy', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_staging_copy">';
		$html .= '<p><button class="ab-btn" name="step" value="go_on">' . esc_html__( 'Go on', 'alphabridge-mcp' ) . '</button></p>';
		return $html . ( $auto ? self::auto_line( __( 'Do not make the copy yet: AlphaBridge has not finished noting what this site looks like now. Click Go on, and it continues where it stopped.', 'alphabridge-mcp' ) ) : '' ) . '</form>';
	}

	/**
	 * What the form of the fetching shows (pickup_html()): the care of its
	 * code, its case, whether it tries a refused step again (retry) or goes
	 * on (auto), its sentence, whether that stands while the page waits,
	 * and its buttons (both, go_on, begin, '' for none); the answer of the
	 * last click the form says leaves $view. An open takeover the page does
	 * not see that refused the last click (closed since, or the runs cannot
	 * be read) is tried again as a step the page solves itself: five tries
	 * at most, the pauses, its sentence standing (B2 of the Behebung).
	 *
	 * @param array|null $pickup AB_MCP_Sync_Pickup::state(), with way.
	 * @param array      $view   AB_MCP_Transfer::view(); its outcome may be taken.
	 * @return array{care:array|null,short:string,retry:bool,auto:bool,said:string,stands:bool,buttons:string,open:string,look:bool,left:int,report:int|null}
	 */
	private static function pickup_is( $pickup, array &$view ) {
		$goes    = is_array( $pickup ) && 'done' !== $pickup['stage'];
		$code    = $goes ? (string) $pickup['code'] : '';
		$outcome = $view['outcome'];
		// The answer of the last click on this form carries the code of its refusal (the order after R4, (3)).
		$mine  = null !== $outcome && ! $outcome['ok'] && null !== self::pickup_care( (string) ( $outcome['code'] ?? '' ) );
		$which = '' !== $code ? $code : ( $mine ? (string) $outcome['code'] : '' );
		$care  = self::pickup_care( $which );
		$who   = null === $care ? '' : $care['who'];
		// An open chain of «Put all live» or of «Undo all» holds the page like an open takeover (step 7), and so does a click of «Put this state live» that goes on (P, E), and the end of its «Undo» on the one page that says it, and a pairing code refused on top of the page.
		$free  = ( null === $outcome || $outcome['ok'] || $mine ) && null === $view['open'] && empty( $view['chain']['open'] ) && empty( $view['chain']['back']['open'] ) && empty( $view['put']['marks'] ) && empty( $view['put']['ended'] ) && empty( $view['coded'] );
		$blind = $goes && $mine && 'run' === $who && null === $view['open'];
		if ( $blind ) {
			$care = array(
				'who'   => 'self',
				'tries' => 5,
				'wait'  => 1,
			);
			$who  = 'self';
		}
		$is = array(
			'care'    => $care,
			'short'   => self::pickup_short( $which ),
			'retry'   => $goes && $free && 'self' === $who,
			'auto'    => $goes && '' === $code && $free && ( ! $mine || 'run' === $who ),
			'said'    => '',
			'stands'  => $blind,
			'buttons' => '' === $code ? 'both' : 'go_on',
			'open'    => '',
			'look'    => false,
			'left'    => 0,
			'report'  => null,
		);
		if ( ! $goes ) {
			// Another tab finished the fetching: the page shows its state (H1).
			$view['outcome'] = 'reload' === $who && is_array( $pickup ) ? null : $view['outcome'];
			return self::pickup_opens( $is, $who, $mine, $free, $view );
		}
		/* translators: %d: the packages of the staging site taken over so far. */
		$is['said'] = '' === $code ? sprintf( _n( 'Fetching the state of the staging site: %d package is here so far.', 'Fetching the state of the staging site: %d packages are here so far.', (int) $pickup['packages'], 'alphabridge-mcp' ), (int) $pickup['packages'] ) : (string) ( $pickup['way'] ?? '' );
		if ( $mine && '' === $code ) {
			$is = self::pickup_before( $is, $who, (string) $outcome['text'], $view );
		}
		if ( $mine || ( null !== $outcome && ( $is['said'] === $outcome['text'] || ( '' === $code && AB_MCP_Sync_Pickup::goes_on( (int) $pickup['packages'] ) === $outcome['text'] ) ) ) ) {
			$view['outcome'] = null;
		}
		$is['buttons'] = in_array( $code, self::PICKUP_ANEW, true ) ? 'begin' : $is['buttons'];
		return $is;
	}

	/**
	 * Whether opening the page fetches by itself (H2 of «Holen», the order
	 * after R4), where no fetching of this person goes on: only with the
	 * confirmed key, where the person has no valid report (none, expired,
	 * stale, of another connection; never for packages), no takeover is
	 * open on the site, and the answer of the last click is none, no
	 * refusal, or one the page solves itself (its sentence then stands in
	 * the form); while the fetching of another person goes on, not that
	 * (a begin replaces it) but the sentence that says so, and the page
	 * looks again. open: the case of the report ('' for no mark). The time
	 * of a done report, for the other tabs.
	 *
	 * @param array  $is   pickup_is() so far.
	 * @param string $who  The care of the code of the answer of the last click, '' for none.
	 * @param bool   $mine Whether that answer is a refusal of the fetching.
	 * @param bool   $free Whether no other answer and no open takeover hold the page.
	 * @param array  $view AB_MCP_Transfer::view(); the answer it says may be taken.
	 * @return array
	 */
	private static function pickup_opens( array $is, $who, $mine, $free, array &$view ) {
		$in           = $view['entrance'] ?? null;
		$report       = is_array( $in ) ? ( $in['report'] ?? null ) : null;
		$is['report'] = is_array( $report ) && ! empty( $report['done'] ) ? (int) $report['created'] : null;
		$code         = is_array( $in ) && null === $report ? (string) ( $in['said']['code'] ?? '' ) : '';
		if ( $mine && 'look' === $who ) {
			// The begin of the last click met the fetching of another person (B1): what holds now, the look while it goes on.
			$view['outcome'] = null;
			if ( $free && ! empty( $in['another'] ) ) {
				return self::pickup_look( $is, $in );
			}
			$mine = false;
			$who  = '';
		}
		if ( null === ( $view['status']['anchor']['active'] ?? null ) || ! in_array( $code, AB_MCP_Sync_Pickup::NO_REPORT, true ) || ! $free || ( $mine && 'self' !== $who ) ) {
			return $is;
		}
		$said            = $mine ? (string) $view['outcome']['text'] : '';
		$view['outcome'] = $mine ? null : $view['outcome'];
		if ( ! empty( $in['another'] ) ) {
			return self::pickup_look( $is, $in );
		}
		return array_replace( $is, array( 'open' => substr( $code, strlen( 'ab_mcp_sync_report_' ) ), 'said' => $said ) );
	}

	/**
	 * The form while the fetching of another person goes on (H2, B1 of the
	 * Behebung): its sentence, and the page looks again, at the latest when
	 * that fetching counts as left off (the seconds of the entrance).
	 *
	 * @param array      $is pickup_is() so far.
	 * @param array|null $in The entrance.
	 * @return array
	 */
	private static function pickup_look( array $is, $in ) {
		return array_replace(
			$is,
			array(
				'look' => true,
				'left' => (int) ( is_array( $in ) ? ( $in['another_left'] ?? 0 ) : 0 ),
				'said' => AB_MCP_Sync_Pickup::said( 'another' )->get_error_message(),
			)
		);
	}

	/**
	 * The form of the fetching where none of this person goes on
	 * (pickup_html()): «Fetch the state from staging»; with the mark of
	 * opening the page the line of the script, and after a refusal the page
	 * solves itself its sentence, hidden with the button while the script
	 * waits; while the fetching of another person goes on the sentence that
	 * says so, the button hidden while the script looks again (H2).
	 *
	 * @param array $is pickup_is().
	 * @return string HTML, escaped.
	 */
	private static function pickup_start( array $is ) {
		$hide  = '' === $is['said'] ? '' : ' data-ab-auto-hide';
		$html  = '' === $is['said'] ? '' : '<p class="ab-direct__status"' . ( $is['look'] ? '' : $hide ) . '>' . esc_html( $is['said'] ) . '</p>';
		$html .= '<p' . $hide . '><button class="ab-btn" name="pickup" value="begin">' . esc_html__( 'Fetch the state from staging', 'alphabridge-mcp' ) . '</button></p>';
		return $html . ( '' === $is['open'] ? '' : self::auto_line( __( 'Paused: use Fetch the state from staging when you are ready.', 'alphabridge-mcp' ), '' !== $is['said'] ) );
	}

	/**
	 * The sentence and buttons of a refusal of the last click before a step
	 * was kept (pickup_is()): an open takeover first, while that of this
	 * person goes on by itself a line that fetching waits for it and no
	 * button, else the sentence that names its row; one closed meanwhile:
	 * fetching goes on; any other its own sentence and «Continue fetching».
	 *
	 * @param array  $is   pickup_is() so far.
	 * @param string $who  Its care.
	 * @param string $text The sentence of the refusal.
	 * @param array  $view AB_MCP_Transfer::view().
	 * @return array
	 */
	private static function pickup_before( array $is, $who, $text, array $view ) {
		if ( 'run' !== $who ) {
			return array_replace( $is, array( 'said' => $text, 'buttons' => 'go_on' ) );
		}
		if ( null === $view['open'] ) {
			return $is;
		}
		// The takeover that stands open goes on by itself: the one of this person, open, no step that failed.
		$own = $view['entrance']['run'] ?? null;
		if ( is_array( $own ) && 'open' === $own['state'] && empty( $own['halt'] ) && empty( $own['unknown'] ) && (int) $own['run_id'] === (int) $view['open']['run_id'] ) {
			return array_replace( $is, array( 'said' => __( 'A takeover is open on this site: fetching goes on by itself once it is done.', 'alphabridge-mcp' ), 'buttons' => '' ) );
		}
		return array_replace( $is, array( 'said' => __( 'A takeover is still open on this site, so fetching waits: go on with it or abort it in its row or in the list below, then use Continue fetching.', 'alphabridge-mcp' ), 'buttons' => 'go_on' ) );
	}

	/**
	 * The buttons of the form of the fetching: «Continue fetching» with
	 * «Fetch the state from staging» beside it (both), one of them (go_on,
	 * begin), or none ('').
	 *
	 * @param string $buttons Which.
	 * @param string $hide    The attribute that lets the script hide them, or ''.
	 * @return string HTML, escaped.
	 */
	private static function pickup_buttons( $buttons, $hide ) {
		if ( '' === $buttons ) {
			return '';
		}
		$go_on = '<button class="ab-btn" name="pickup" value="go_on">' . esc_html__( 'Continue fetching', 'alphabridge-mcp' ) . '</button>';
		$begin = '<button class="ab-btn' . ( 'both' === $buttons ? ' ab-btn--ghost' : '' ) . '" name="pickup" value="begin">' . esc_html__( 'Fetch the state from staging', 'alphabridge-mcp' ) . '</button>';
		return '<p' . $hide . '>' . ( 'begin' === $buttons ? $begin : ( 'both' === $buttons ? $go_on . ' ' . $begin : $go_on ) ) . '</p>';
	}

	/**
	 * Who takes care of a code of the fetching (PICKUP_CARE): who, the
	 * tries at most and the first pause in minutes; null for a code that is
	 * no case of the fetching (the refusal of another form, also one about
	 * the lock of the fetching, or '').
	 *
	 * @param string $code The code as kept or answered (ab_mcp_sync_pickup_…, or one of the fetcher).
	 * @return array{who:string,tries:int,wait:int}|null
	 */
	public static function pickup_care( $code ) {
		$care = self::PICKUP_CARE[ self::pickup_short( (string) $code ) ] ?? null;
		if ( null === $care ) {
			return null;
		}
		return array(
			'who'   => $care[0],
			'tries' => $care[1],
			'wait'  => $care[2],
		);
	}

	/**
	 * The case of a code of the fetching: after ab_mcp_sync_pickup_, or the
	 * code of the fetcher after ab_mcp_sync_; '' for any other.
	 *
	 * @param string $code The code.
	 * @return string
	 */
	private static function pickup_short( $code ) {
		if ( 0 === strpos( $code, 'ab_mcp_sync_pickup_' ) ) {
			return substr( $code, strlen( 'ab_mcp_sync_pickup_' ) );
		}
		return in_array( $code, AB_MCP_Sync_Pickup::FETCHER_SAID, true ) ? substr( $code, strlen( 'ab_mcp_sync_' ) ) : '';
	}

	/**
	 * The mark of a form the page goes on with by itself (assets/admin.js,
	 * P2 of the screen): the stand (the whole readable state; the same five
	 * times and the script stops), the button it presses, the seconds of
	 * the ten minutes since it moved that are left (0: it did not move in
	 * them; the script checks them again right before it sends), and
	 * whether only the time counts (no five). Whether a stand was sent
	 * already the script knows by the tab that sent it, not by an answer
	 * on the page (Behebung S2).
	 *
	 * @param string $stand The stand.
	 * @param int    $left  Seconds of the ten minutes since it moved that are left.
	 * @param bool   $time  Only the time counts.
	 * @param string $press The button it presses (go_on, begin on opening the page, H2).
	 * @return string Attributes, escaped.
	 */
	private static function auto_attrs( $stand, $left, $time, $press = 'go_on' ) {
		return ' data-ab-auto="' . esc_attr( $stand ) . '" data-ab-auto-press="' . esc_attr( $press ) . '" data-ab-auto-fresh="' . max( 0, (int) $left ) . '"' . ( $time ? ' data-ab-auto-limit="time"' : '' );
	}

	/**
	 * The line the script shows in a form with the mark, each sentence
	 * hidden until it holds: it goes on by itself (with «Pause here»), it
	 * works, it takes longer than usual, it rests ($rest), and where it
	 * tries a refused step again ($wait) that it waits for that, without a
	 * button. Hidden as a whole where no script runs, so the page promises
	 * nothing it does not do.
	 *
	 * @param string $rest The sentence while it rests, with the button that goes on.
	 * @param bool   $wait Whether the page waits to try again (H1).
	 * @return string HTML, escaped.
	 */
	private static function auto_line( $rest, $wait = false ) {
		$waits = $wait ? '<span data-ab-auto-say="wait" hidden>' . esc_html__( 'Fetching did not go through this time: this page tries again by itself in a few minutes.', 'alphabridge-mcp' ) . '</span>' : '';
		return '<p class="ab-note ab-staging-auto" data-ab-auto-line hidden><span data-ab-auto-say="goes" hidden>' . esc_html__( 'This page goes on by itself.', 'alphabridge-mcp' ) . '</span><span data-ab-auto-say="working" hidden>' . esc_html__( 'Working…', 'alphabridge-mcp' ) . '</span><span data-ab-auto-say="long" hidden>' . esc_html__( 'This takes longer than usual. Go on when you are ready.', 'alphabridge-mcp' ) . '</span><span data-ab-auto-say="rest" hidden>' . esc_html( $rest ) . '</span>' . $waits . ' <button type="button" class="ab-btn ab-btn--ghost ab-btn--sm" data-ab-auto-pause hidden>' . esc_html__( 'Pause here', 'alphabridge-mcp' ) . '</button></p>';
	}

	/**
	 * The key under which the browser keeps the pause, the counter and the
	 * last click of a form with the mark: the site, the person and what it
	 * names (the pair of the fetching, the run), as a hash.
	 *
	 * @param string $what What it names.
	 * @return string
	 */
	public static function auto_key( $what ) {
		return substr( hash( 'sha256', get_current_blog_id() . '|' . get_current_user_id() . '|' . $what ), 0, 20 );
	}

	/**
	 * The open run of a piece of the person with whether «Go on» carries the
	 * mark: open, no step that failed, is unclear or begun, and no refusal of
	 * the last click on this page; not where the journal of the run could
	 * not be read (unknown, Behebung S3).
	 *
	 * @param array|null $run     AB_MCP_Transfer::progress().
	 * @param array|null $outcome The outcome of the last form.
	 * @return array|null
	 */
	private static function run_auto( $run, $outcome ) {
		if ( is_array( $run ) ) {
			$run['auto'] = 'open' === $run['state'] && empty( $run['halt'] ) && empty( $run['unknown'] ) && ( null === $outcome || $outcome['ok'] );
		}
		return $run;
	}

	/**
	 * «Put this state live» in the card «Your staging copy is ready» (P, E;
	 * AB_MCP_Put_Live::shown()): the answer of the last step of the card
	 * ($said; where it names a button of «More settings», the way to «More
	 * settings» → «Takeover» as a link in its place, H3, P2-B1); while
	 * the question stands sentences 5 to 7 with «Yes, put live» and
	 * «Cancel»; while a click of another person goes on sentence 19 and no
	 * button; else the button (sentence 1), while the click of the person
	 * goes on with sentence 4 or 9 and the mark (only after a step that went
	 * through), else with sentence 2 or 3 of the last report; then the line
	 * of the newest click of the site (sentence 10, sentence 16 where it
	 * stopped, sentence 21 for what waits), and once that is taken back whole
	 * the lines of the one taken back last and of the one before it, with its
	 * «Undo» (past, back). All text escaped.
	 *
	 * @param array  $view AB_MCP_Transfer::view(), with put.
	 * @param string $said The answer of the last step of the card, '' for none.
	 * @param bool   $ok   Whether that step went through.
	 * @return string HTML, escaped; '' without put.
	 */
	public static function put_html( array $view, $said = '', $ok = true ) {
		$put = is_array( $view['put'] ?? null ) ? $view['put'] : null;
		if ( null === $put ) {
			return '';
		}
		$click = is_array( $put['click'] ) ? $put['click'] : null;
		$said  = AB_MCP_Put_Live::plain( (string) $said );
		$html  = self::put_answer( $said );
		if ( self::put_asks( $click ) ) {
			return $html . self::put_question( $click );
		}
		// What is still only on the copy is said once: by the answer above, else under the button.
		$told = (int) strpos( $said, AB_MCP_Put_Live::elsewhere() ) > 0;
		$goes = self::put_goes( $click );
		if ( ! self::put_button( $view ) ) {
			$html .= '<p class="ab-direct__status">' . esc_html__( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', 'alphabridge-mcp' ) . '</p>';
		} else {
			if ( $goes ) {
				/* translators: 1: changes put live so far, 2: changes of the question. */
				$html .= '<p class="ab-direct__status" data-ab-auto-far>' . esc_html( 'check' === $click['phase'] ? __( 'Checking the copy…', 'alphabridge-mcp' ) : sprintf( __( 'Putting live… %1$d of %2$d', 'alphabridge-mcp' ), $click['taken'], (int) $click['n'] + (int) ( $click['p'] ?? 0 ) ) ) . '</p>';
			}
			$html .= self::put_form( $goes ? $click : null, $goes && $put['marks'] && $ok );
			if ( ! $goes && ! $told && null !== $put['n'] ) {
				$html .= self::put_state( $put );
			}
		}
		if ( null !== $click && 'take' === $click['phase'] && ! $goes ) {
			$undo  = self::undo_form( $click, false );
			$html .= self::put_stopped( $click, '' !== $undo ) . $undo . self::put_licence( $click );
		}
		return $html . self::put_line( $put['line'], $click, $ok ) . self::put_line( $put['past'] ?? null, $click, $ok ) . self::put_line( $put['back'] ?? null, $click, $ok );
	}

	/**
	 * The answer of the last step of the card, a paragraph for each line.
	 *
	 * @param string $said Plain text (AB_MCP_Put_Live::plain()), '' for none.
	 * @return string HTML, escaped.
	 */
	private static function put_answer( $said ) {
		return '' === $said ? '' : '<p class="ab-direct__status ab-ready__said">' . implode( '</p><p class="ab-direct__status ab-ready__said">', array_map( array( self::class, 'put_said' ), explode( "\n", $said ) ) ) . '</p>';
	}

	/**
	 * What is still only on the copy, under the button, the one place of the
	 * card beside the answer of a step (sentences 2 and 3): its number (n), or
	 * with its names and the way to why (rest), so that «No new pages, posts
	 * or media» never stands beside a menu or a setting changed there; nor
	 * where an entrance lists something of this report (listed).
	 *
	 * @param array $put AB_MCP_Put_Live::shown().
	 * @return string HTML, escaped; '' for nothing to say.
	 */
	private static function put_state( array $put ) {
		$line = is_array( $put['line'] ) && 'done' === $put['line']['phase'] ? $put['line'] : array();
		$rest = is_array( $put['rest'] ?? null ) ? $put['rest'] : array( 'n' => 0 );
		if ( $put['n'] > 0 ) {
			/* translators: %d: changes on the copy not on the live site yet. */
			$text = sprintf( _n( '%d change on the copy, not live yet.', '%d changes on the copy, not live yet.', (int) $put['n'], 'alphabridge-mcp' ), (int) $put['n'] );
		} elseif ( $rest['n'] > 0 ) {
			// After a click that went live, only what is still on the copy.
			$text = (int) ( $line['done'] ?? 0 ) > 0 ? self::changes_text( $rest['n'], $rest['names'] ) : self::nothing_text( $rest['n'], $rest['names'] );
		} elseif ( ! empty( $put['listed'] ) ) {
			return '';
		} else {
			$text = __( 'No new pages, posts or media on the copy yet.', 'alphabridge-mcp' );
		}
		return '<p class="ab-ready__small">' . self::put_said( $text ) . '</p>';
	}

	/**
	 * The card where nothing says that the copy is ready (no report holds, its
	 * fetching is not done, or the copy is not connected any more): the answer
	 * of the last step, and of put_html() only the lines whose «Undo» the
	 * person can click or that goes on, and right after its last step the one
	 * it ended. Without what names the button «Put this state live», which
	 * stands only on the whole card. All text escaped.
	 *
	 * @param array  $view    AB_MCP_Transfer::view(), with put.
	 * @param bool   $ok      Whether the last step of the card went through.
	 * @param bool   $stepped Whether a step of the card opened the page.
	 * @param string $said    The answer of that step, '' for none.
	 * @return string HTML, escaped; '' for none.
	 */
	public static function put_undo_html( array $view, $ok = true, $stepped = false, $said = '' ) {
		$put  = is_array( $view['put'] ?? null ) ? $view['put'] : array();
		$html = '' === (string) $said ? '' : self::put_answer( AB_MCP_Put_Live::plain( (string) $said ) );
		foreach ( array( $put['line'] ?? null, $put['past'] ?? null, $put['back'] ?? null ) as $line ) {
			$undo = is_array( $line ) && ! empty( $line['mine'] ) ? $line['undo'] ?? null : null;
			if ( is_array( $undo ) && ( $undo['can'] || $undo['open'] || ( $stepped && (int) $undo['undone'] > 0 ) ) ) {
				$html .= self::put_line( array( 'stop' => false, 'named' => array(), 'stayed' => array() ) + $line, $put['click'] ?? null, $ok );
			}
		}
		return $html;
	}

	/**
	 * Whether the line of a click of the person says that its «Undo» ended
	 * (put_undo_html(), on the page its last step opens).
	 *
	 * @param array $view AB_MCP_Transfer::view(), with put.
	 * @return bool
	 */
	public static function put_ended( array $view ) {
		foreach ( array( $view['put']['line'] ?? null, $view['put']['past'] ?? null, $view['put']['back'] ?? null ) as $line ) {
			if ( is_array( $line ) && ! empty( $line['mine'] ) && (int) ( $line['undo']['undone'] ?? 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether put_html() shows the button «Put this state live»: not without
	 * put, not while the question stands, not while a click of another
	 * person goes on. The sentence on what the button puts live and the
	 * small card about Pro stand only with it (AB_MCP_Admin::copy_ready_html(),
	 * Codex B at the end of P, 20.12.).
	 *
	 * @param array $view AB_MCP_Transfer::view(), with put.
	 * @return bool
	 */
	public static function put_button( array $view ) {
		$put = is_array( $view['put'] ?? null ) ? $view['put'] : null;
		if ( null === $put ) {
			return false;
		}
		$click = is_array( $put['click'] ) ? $put['click'] : null;
		return ! self::put_asks( $click ) && ! ( $put['other'] && ! self::put_goes( $click ) );
	}

	/**
	 * Whether the question of the click stands (sentences 5 to 7).
	 *
	 * @param array|null $click AB_MCP_Put_Live::shown() click.
	 * @return bool
	 */
	private static function put_asks( $click ) {
		return null !== $click && 'confirm' === $click['phase'] && ! $click['rests'];
	}

	/**
	 * Whether the click of the person goes on (checks or puts live).
	 *
	 * @param array|null $click AB_MCP_Put_Live::shown() click.
	 * @return bool
	 */
	private static function put_goes( $click ) {
		return null !== $click && in_array( $click['phase'], array( 'check', 'take' ), true ) && ! $click['stop'] && ! $click['rests'];
	}

	/**
	 * The question in the card (sentences 5 to 7) with «Yes, put live» and
	 * «Cancel», one form with the nonce bound to its print. Sentence 6
	 * counts only what becomes visible; what is not published on the copy
	 * has sentence 27 (B8 after Codex at the end of P). Then by name what is
	 * new on the live site, and what was changed there too and is replaced,
	 * as the question keeps it (lines); sentence 7 counts the latter where
	 * nothing names it. After them (F2 of
	 * «Pro-Klick», put_more()): with an entrance what else goes live, by
	 * group and by name, and what Undo puts back; without one, where Pro is
	 * offered, how many more changes would go with Pro, with «Get Pro»; in
	 * both cases how many changes stay as they are on the live site, with
	 * the way to «More settings» → «Takeover».
	 *
	 * @param array $click AB_MCP_Put_Live::shown() click.
	 * @return string HTML, escaped.
	 */
	private static function put_question( array $click ) {
		$print  = (string) $click['print'];
		$goes   = (int) ( $click['asks'] ?? $click['n'] );
		$hidden = min( $goes, (int) ( $click['h'] ?? 0 ) );
		$seen   = $goes - $hidden;
		$said   = array();
		$both   = '';
		// Without a piece, a question of the entrance alone says nothing of pieces (F2).
		if ( $seen > 0 || ( 0 === $hidden && ! is_array( $click['pro'] ?? null ) ) ) {
			/* translators: %d: changes from the copy. */
			$said[] = sprintf( _n( '%d change from the copy becomes visible to your visitors.', '%d changes from the copy become visible to your visitors.', $seen, 'alphabridge-mcp' ), $seen );
		}
		if ( $hidden > 0 ) {
			$said[] = self::hidden_text( $hidden );
		}
		$lines = array();
		$line  = static fn( string $of, int $n ): string => array() === (array) ( $click['lines'][ $of ]['words'] ?? array() ) ? '' : self::words_list( $click['lines'][ $of ]['words'], $n );
		$new   = $line( 'new', (int) ( $click['lines']['new']['n'] ?? 0 ) );
		if ( '' !== $new ) {
			/* translators: %s: what the click makes on the live site, by kind and name, e.g. page “Prices”, image “team.jpg” and 2 more. */
			$lines[] = sprintf( __( 'New on your live site: %s.', 'alphabridge-mcp' ), $new );
		}
		$named = $line( 'both', (int) $click['m'] );
		if ( '' !== $named ) {
			/* translators: %s: what the click replaces on the live site, by kind and name, e.g. page “Prices” and 2 more. */
			$lines[] = sprintf( __( 'Also changed on the live site: %s. The version from the copy replaces them there.', 'alphabridge-mcp' ), $named );
		} elseif ( (int) $click['m'] > 0 ) {
			// Where nothing says which, the number alone.
			/* translators: %d: changes also changed on the live site. */
			$both = sprintf( _n( '%d of them was also changed on the live site. The version from the copy replaces it there.', '%d of them were also changed on the live site. The versions from the copy replace them there.', (int) $click['m'], 'alphabridge-mcp' ), (int) $click['m'] );
		}
		if ( '' !== $both && ! is_array( $click['pro'] ?? null ) ) {
			$said[] = $both;
		}
		$html  = '<div class="ab-ready__ask"><p class="ab-ready__title">' . esc_html__( 'Put this state live?', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p>' . esc_html( implode( ' ', $said ) ) . '</p>';
		foreach ( $lines as $one ) {
			$html .= '<p>' . esc_html( $one ) . '</p>';
		}
		$html .= self::put_more( $click, $both ) . '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_put_live_' . $print, '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_put_live"><input type="hidden" name="state" value="' . esc_attr( $print ) . '">';
		$html .= '<p><button class="ab-btn" name="do" value="go">' . esc_html__( 'Yes, put live', 'alphabridge-mcp' ) . '</button> <button class="ab-btn ab-btn--ghost" name="do" value="cancel">' . esc_html__( 'Cancel', 'alphabridge-mcp' ) . '</button></p></form>';
		return $html . '</div>';
	}

	/**
	 * What the question says beside the pieces (F2 of «Pro-Klick»; drafts of
	 * the plan r2 «Oberfläche» and r3, Thomas reads them before the merge):
	 * with an entrance (pro) the groups that go live as well, the plugins
	 * and themes that go live in a new version and those removed into a
	 * backup, the plugins turned on and off and the new theme, by name;
	 * then what it says of the pages and posts deleted on the copy
	 * (put_trash()), and how many changes stay as they are on the live site
	 * (stay), as a link to «More settings» → «Takeover»; right after it,
	 * without an entrance and where Pro is offered, how many of them go with
	 * Pro (Pz, more) with «Get Pro»; with an entrance,
	 * last, what Undo puts back and what can stay.
	 *
	 * @param array  $click AB_MCP_Put_Live::shown() click.
	 * @param string $both  Sentence 7, which with an entrance stands after its groups; '' for none.
	 * @return string HTML, escaped.
	 */
	private static function put_more( array $click, $both = '' ) {
		$pro  = is_array( $click['pro'] ?? null ) ? $click['pro'] : null;
		$stay = (int) ( $click['stay'] ?? 0 );
		$more = (int) ( $click['more'] ?? 0 );
		$html = '';
		if ( null !== $pro ) {
			$said   = array();
			$counts = array_map( 'intval', (array) ( $pro['groups'] ?? array() ) );
			$groups = array_filter(
				array(
					/* translators: %d: design changes that go live as well. */
					( $counts['design'] ?? 0 ) > 0 ? sprintf( _n( '%d design change', '%d design changes', $counts['design'], 'alphabridge-mcp' ), $counts['design'] ) : '',
					/* translators: %d: plugins that go live as well. */
					( $counts['plugins'] ?? 0 ) > 0 ? sprintf( _n( '%d plugin', '%d plugins', $counts['plugins'], 'alphabridge-mcp' ), $counts['plugins'] ) : '',
					/* translators: %d: settings that go live as well. */
					( $counts['settings'] ?? 0 ) > 0 ? sprintf( _n( '%d setting', '%d settings', $counts['settings'], 'alphabridge-mcp' ), $counts['settings'] ) : '',
				)
			);
			if ( array() !== $groups ) {
				/* translators: %s: what else goes live, e.g. «3 design changes, 2 plugins». */
				$said[] = sprintf( __( 'Also going live: %s.', 'alphabridge-mcp' ), implode( ', ', $groups ) );
			}
			if ( '' !== $both ) {
				// Of all that goes live, so after the groups (sentence 7).
				$said[] = $both;
			}
			$new = array_map( 'strval', (array) ( $pro['new'] ?? array() ) );
			if ( array() !== $new ) {
				/* translators: %s: names of plugins and themes, comma-separated. */
				$said[] = sprintf( __( 'New versions go live for: %s.', 'alphabridge-mcp' ), implode( ', ', $new ) );
			}
			$gone = array_map( 'strval', (array) ( $pro['gone'] ?? array() ) );
			if ( array() !== $gone ) {
				/* translators: %s: names of plugins and themes, comma-separated. */
				$said[] = sprintf( __( 'Removed from the live site (kept in a backup): %s.', 'alphabridge-mcp' ), implode( ', ', $gone ) );
			}
			// Beside new and gone, the plugins turned on and off and the new
			// theme (Thomas 20.12.2026 16:06:35, «bau-undo-ende»).
			$on = array_map( 'strval', (array) ( $pro['on'] ?? array() ) );
			if ( array() !== $on ) {
				/* translators: %s: names of plugins, comma-separated. */
				$said[] = sprintf( __( 'Turned on: %s.', 'alphabridge-mcp' ), implode( ', ', $on ) );
			}
			$off = array_map( 'strval', (array) ( $pro['off'] ?? array() ) );
			if ( array() !== $off ) {
				/* translators: %s: names of plugins, comma-separated. */
				$said[] = sprintf( __( 'Turned off: %s.', 'alphabridge-mcp' ), implode( ', ', $off ) );
			}
			$theme = array_map( 'strval', (array) ( $pro['theme'] ?? array() ) );
			if ( array() !== $theme ) {
				/* translators: %s: the name of the theme the live site switches to. */
				$said[] = sprintf( __( 'New theme: %s.', 'alphabridge-mcp' ), implode( ', ', $theme ) );
			}
			$html .= array() === $said ? '' : '<p>' . esc_html( implode( ' ', $said ) ) . '</p>';
		}
		$html .= self::put_trash( (array) ( $click['trash'] ?? array() ) );
		if ( $stay > 0 ) {
			// Sentence 4 in the wording of Thomas (20.12.2026 13:34:08), its link kept.
			/* translators: %d: changes of the copy that do not go live with this click and stay as they are on the live site. */
			$html .= '<p class="ab-note"><a href="#' . esc_attr( AB_MCP_Transfer::ANCHOR ) . '">' . esc_html( sprintf( _n( '%d change will not go live. See why under More settings → Takeover.', '%d changes will not go live. See why under More settings → Takeover.', $stay, 'alphabridge-mcp' ), $stay ) ) . '</a></p>';
			if ( null === $pro && $more > 0 && class_exists( 'AB_MCP_Admin' ) ) {
				// Pz as the small card about Pro: the bold line and «Get Pro»,
				// nothing where Pro runs. Its «of them» are those of the sentence
				// before it (more is a part of stay).
				/* translators: %d: how many of the changes named right before go live with Pro. */
				$html .= AB_MCP_Admin::pro_hint_html( sprintf( _n( 'With Pro, %d of them goes live with this button.', 'With Pro, %d of them go live with this button.', $more, 'alphabridge-mcp' ), $more ) );
			}
		}
		if ( null !== $pro ) {
			$undo  = in_array( AB_MCP_Put_Live::TRASH, array_column( (array) ( $click['trash'] ?? array() ), 'line' ), true )
				? __( 'Undo puts files, plugins and the theme back and brings deleted pages and posts back from the trash. Some new things can stay, such as a new menu link or settings a plugin made when it was turned on.', 'alphabridge-mcp' )
				: __( 'Undo puts files, plugins and the theme back. Some new things can stay, such as a new menu link or settings a plugin made when it was turned on.', 'alphabridge-mcp' );
			$undo  = AB_MCP_Put_Live::takes_all_out() ? __( 'Undo puts files, plugins and the theme back, brings back what was deleted and removes what was new. New images, and settings a plugin made when it was turned on, can stay.', 'alphabridge-mcp' ) : $undo;
			$html .= '<p class="ab-ready__small">' . esc_html( $undo ) . '</p>';
		}
		return $html;
	}

	/**
	 * What the question says of the pages and posts, menu items, categories,
	 * tags and widgets deleted on the copy
	 * (AB_MCP_Put_Live::trash_said()): how many go out of the live
	 * site, each by its name, then how many stay, under each reason those it
	 * holds for. Every one is named, the first ones openly, the others behind
	 * the line that counts them (stays_rows()).
	 *
	 * @param array[] $all trash of AB_MCP_Put_Live::shown() click.
	 * @return string HTML, escaped; '' for none.
	 */
	private static function put_trash( array $all ) {
		$rows = self::trash_rows( $all );
		$list = static fn( array $of ): string => '<ul class="ab-staging-transfer__list-of-stays">' . self::stays_rows( array_values( array_intersect_key( $rows, $of ) ), array(), count( $of ) ) . '</ul>';
		$goes = array_filter( $all, static fn( array $one ): bool => AB_MCP_Put_Live::TRASH === $one['line'] );
		$left = array_diff_key( $all, $goes );
		$html = '';
		if ( array() !== $goes ) {
			/* translators: %d: what was deleted on the copy: pages, posts, menu items, categories, tags, widgets. */
			$html .= '<p>' . esc_html( sprintf( _n( '%d thing you deleted on the copy will also be deleted on the live site. Pages and posts go to the trash there.', '%d things you deleted on the copy will also be deleted on the live site. Pages and posts go to the trash there.', count( $goes ), 'alphabridge-mcp' ), count( $goes ) ) ) . '</p>' . $list( $goes );
		}
		if ( array() !== $left ) {
			/* translators: %d: what was deleted on the copy: pages, posts, menu items, categories, tags. */
			$html .= '<p>' . esc_html( sprintf( _n( '%d thing you deleted on the copy stays on the live site. The list below says why.', '%d things you deleted on the copy stay on the live site. The list below says why.', count( $left ), 'alphabridge-mcp' ), count( $left ) ) ) . '</p>';
		}
		foreach ( self::OUT as $why ) {
			$of    = array_filter( $left, static fn( array $one ): bool => $why === $one['why'] );
			$html .= array() === $of ? '' : '<p class="ab-direct__status">' . esc_html( self::out_text( $why ) ) . '</p>' . $list( $of );
		}
		return $html;
	}

	/**
	 * What was deleted on the copy, each by its title on the live site,
	 * by its number there where it has none or where this account may not read
	 * it, and as the way to it in wp-admin. Where two would read the same, also
	 * once they are cut, each has its number behind it.
	 *
	 * @param array[] $all By key: kind, subtype and live, the number here.
	 * @return array<string,string> By the same key: HTML, escaped.
	 */
	private static function trash_rows( array $all ) {
		$words = array();
		$urls  = array();
		foreach ( $all as $key => $one ) {
			$kind          = (string) ( $one['kind'] ?? 'post' );
			$id            = 'widget' === $kind ? (string) $one['live'] : (int) $one['live'];
			$fresh         = 'post' === $kind && false === wp_cache_get( $id, 'posts' );
			$words[ $key ] = self::out_word( $kind, (string) $one['subtype'], $id );
			$urls[ $key ]  = self::out_url( $kind, (string) $one['subtype'], $id );
			if ( $fresh ) {
				// As stays_items(): only its title was needed.
				wp_cache_delete( $id, 'posts' );
			}
		}
		$times = array_count_values( $words );
		foreach ( $words as $key => $word ) {
			$word          = esc_html( $times[ $word ] > 1 ? $word . ' (#' . $all[ $key ]['live'] . ')' : $word );
			$words[ $key ] = '' === $urls[ $key ] ? $word : '<a href="' . esc_url( $urls[ $key ] ) . '">' . $word . '</a>';
		}
		return $words;
	}

	/**
	 * The name of a thing deleted on the copy, as it is here (change_word()).
	 *
	 * @param string     $kind    Its kind.
	 * @param string     $subtype Its type or taxonomy.
	 * @param int|string $live    Its number here.
	 * @return string Plain text.
	 */
	public static function out_word( $kind, $subtype, $live ) {
		return self::change_word( array( 'kind' => $kind, 'subtype' => $subtype, 'live' => (string) $live, 'ref' => (string) $live, 'name' => '' ) );
	}

	/**
	 * Where in wp-admin a thing deleted on the copy is to be found here: its own
	 * page, of a menu item that of its menu, of a widget that of all widgets.
	 *
	 * @param string     $kind    Its kind.
	 * @param string     $subtype Its type or taxonomy.
	 * @param int|string $live    Its number here.
	 * @return string The address, '' where this account has none.
	 */
	private static function out_url( $kind, $subtype, $live ) {
		if ( 'menu_item' === $kind ) {
			$menus = current_user_can( 'edit_theme_options' ) && current_theme_supports( 'menus' ) ? wp_get_object_terms( $live, 'nav_menu', array( 'fields' => 'ids' ) ) : array();
			return is_array( $menus ) && array() !== $menus ? admin_url( 'nav-menus.php?action=edit&menu=' . (int) $menus[0] ) : '';
		}
		if ( 'widget' === $kind ) {
			return current_user_can( 'edit_theme_options' ) && current_theme_supports( 'widgets' ) ? admin_url( 'widgets.php' ) : '';
		}
		return (string) ( 'term' === $kind ? get_edit_term_link( $live, $subtype ) : get_edit_post_link( $live, 'raw' ) );
	}

	/**
	 * Why a thing deleted on the copy stays on the live site, and what
	 * the person can do (AB_MCP_Sync_Out::each()). The one place of these
	 * sentences, for the question and the list «Stayed on the copy»; there
	 * also of one the next click takes (AB_MCP_Put_Live::remains()).
	 *
	 * @param string $why One of OUT, next or next_out.
	 * @return string Plain text.
	 */
	private static function out_text( $why ) {
		switch ( $why ) {
			case 'comments':
				return __( 'Stays on the live site, because it has comments there. To remove it, put it in the trash on the live site.', 'alphabridge-mcp' );
			// The click may change these three itself; what it says holds either way.
			case 'front':
				return __( 'Stays on the live site with this click, because it is the home page there. Once another page is the home page there (Settings → Reading), click Put this state live again.', 'alphabridge-mcp' );
			case 'posts_page':
				return __( 'Stays on the live site with this click, because it is the posts page there. Once another page is the posts page there (Settings → Reading), click Put this state live again.', 'alphabridge-mcp' );
			case 'under':
				return __( 'Stays on the live site with this click, because it has pages under it there. Once those pages have another parent page there or are gone, click Put this state live again.', 'alphabridge-mcp' );
			case 'trash':
				return __( 'Stays on the live site, because the live site has no trash and WordPress would delete it for good. To remove it, delete it on the live site yourself.', 'alphabridge-mcp' );
			case 'changed':
				return __( 'Stays on the live site, because it was changed there after you made the copy. To remove it, put it in the trash on the live site.', 'alphabridge-mcp' );
			case 'saved':
				return __( 'Stays on the live site, because it was saved there after you deleted it on the copy. To remove it, put it in the trash on the live site.', 'alphabridge-mcp' );
			case 'next':
				return __( 'This goes to the trash on the live site with the next click on Put this state live.', 'alphabridge-mcp' );
			// Without a trash: a menu item, a category, a tag.
			case 'used':
				return __( 'Stays on the live site, because posts there still use it. To remove it, delete it on the live site yourself.', 'alphabridge-mcp' );
			case 'linked':
				return __( 'Stays on the live site, because a menu there still links to it. Remove that menu item there, then click Put this state live again.', 'alphabridge-mcp' );
			// WordPress lets nobody delete it, so no word of that.
			case 'default':
				return __( 'Stays on the live site, because it is the default category there. On the live site, choose another one under Settings → Writing, then click Put this state live again.', 'alphabridge-mcp' );
			case 'above':
				return __( 'Stays on the live site, because something there is still under it. To remove it, delete it there yourself.', 'alphabridge-mcp' );
			case 'edited':
				return __( 'Stays on the live site, because it was changed there after you made the copy. To remove it, delete it there yourself.', 'alphabridge-mcp' );
			case 'back':
				return __( 'Stays on the live site, because Undo brought it back there. To remove it, delete it there yourself.', 'alphabridge-mcp' );
			case 'held_menu':
				return __( 'Stays on the live site with this click, because its menu stays there as it is until the new menu or theme of the copy goes live.', 'alphabridge-mcp' );
			case 'held_link':
				return __( 'Stays on the live site with this click, because a menu there links to it, and that menu stays as it is until the new menu or theme of the copy goes live.', 'alphabridge-mcp' );
			case 'removed':
				return self::removed_text();
			case 'other':
				return __( 'Stays on the live site. To remove it, delete it there yourself.', 'alphabridge-mcp' );
			case 'next_out':
				return __( 'This is removed from the live site with the next click on Put this state live.', 'alphabridge-mcp' );
		}
		return __( 'Stays on the live site. To remove it, put it in the trash there yourself.', 'alphabridge-mcp' );
	}

	/**
	 * Of what was removed on the copy and no click takes out of the live site.
	 *
	 * @return string Plain text.
	 */
	private static function removed_text() {
		return __( 'This was removed on the copy. The click leaves it on the live site. If you no longer need it, remove it there yourself.', 'alphabridge-mcp' );
	}

	/**
	 * The form of «Put this state live»: the click, and while the click of
	 * the person goes on the next step, with the mark where $marks (its
	 * stand moves with each step; only the time counts, as the fetching of
	 * a report may take many steps alike).
	 *
	 * @param array|null $click The click that goes on, or null.
	 * @param bool       $marks Whether the form carries the mark.
	 * @return string HTML, escaped.
	 */
	private static function put_form( $click, $marks ) {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-ready__put" data-ab-auto-key="' . esc_attr( 'put' . self::auto_key( 'put' ) ) . '"';
		if ( $marks && is_array( $click ) ) {
			$html .= self::auto_attrs( (string) $click['stand'], self::AUTO_FRESH - ( time() - (int) $click['moved'] ), true );
		}
		$html .= '>' . wp_nonce_field( 'ab_mcp_put_live', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_put_live">';
		$html .= '<p><button class="ab-btn ab-btn--big" name="put" value="go_on">' . esc_html__( 'Put this state live', 'alphabridge-mcp' ) . '</button></p>';
		if ( $marks && is_array( $click ) ) {
			$html .= self::auto_line( 'check' === $click['phase'] ? __( 'Paused. To go on, click Put this state live.', 'alphabridge-mcp' ) : self::put_stop_text( $click, false ) );
		}
		return $html . '</form>';
	}

	/**
	 * Sentence 16 of a click that stopped or rests: how far it went, the
	 * sentence of the cause, or where it names a button of «More settings»
	 * the way to «More settings» → «Takeover» (AB_MCP_Put_Live::plain(),
	 * P2-B1), and the way. It advises «Undo» only where that of this very
	 * click stands beside it: any other on the card is that of an earlier one.
	 *
	 * @param array $click AB_MCP_Put_Live::shown() click or line.
	 * @param bool  $undo  Whether its «Undo» is offered beside the sentence.
	 * @return string Plain text.
	 */
	private static function put_stop_text( array $click, $undo ) {
		$cause = AB_MCP_Put_Live::plain( (string) $click['held'] );
		$said  = $undo
			/* translators: 1: changes put live, 2: changes of the question, 3: the sentence of the cause, or nothing. */
			? __( 'Stopped after %1$d of %2$d changes. %3$s To go on, click Put this state live. To take back what went live, click Undo.', 'alphabridge-mcp' )
			/* translators: 1: changes put live, 2: changes of the question, 3: the sentence of the cause, or nothing. */
			: __( 'Stopped after %1$d of %2$d changes. %3$s To go on, click Put this state live.', 'alphabridge-mcp' );
		return trim( (string) preg_replace( '/\s+/', ' ', sprintf( $said, (int) $click['taken'], (int) $click['n'] + (int) ( $click['p'] ?? 0 ), $cause ) ) );
	}

	/**
	 * Sentence 16 as a line of the card.
	 *
	 * @param array $click AB_MCP_Put_Live::shown() click or line.
	 * @param bool  $undo  As put_stop_text().
	 * @return string HTML, escaped.
	 */
	private static function put_stopped( array $click, $undo ) {
		return '<p class="ab-direct__status">' . self::put_said( self::put_stop_text( $click, $undo ) ) . '</p>';
	}

	/**
	 * A sentence of the card, escaped; where it holds
	 * AB_MCP_Put_Live::elsewhere() (a cause that names a button of «More
	 * settings»), that part as a link to «More settings» → «Takeover», like
	 * sentence 17 (P2-B1 of Prüfstelle 2).
	 *
	 * @param string $text Plain text.
	 * @return string HTML, escaped.
	 */
	private static function put_said( $text ) {
		$text = (string) $text;
		$way  = AB_MCP_Put_Live::elsewhere();
		$at   = '' === $way ? false : strpos( $text, $way );
		if ( false === $at ) {
			return esc_html( $text );
		}
		return esc_html( substr( $text, 0, $at ) ) . '<a href="#' . esc_attr( AB_MCP_Transfer::ANCHOR ) . '">' . esc_html( $way ) . '</a>' . esc_html( substr( $text, $at + strlen( $way ) ) );
	}

	/**
	 * Beside a click that ended or stopped: that the licence of Pro ended, so
	 * what Pro listed did not go live with it (AB_MCP_Put_Live::licence_ended()).
	 *
	 * @param array $click AB_MCP_Put_Live::shown() click or line.
	 * @return string HTML, escaped; '' where Pro says no such thing now.
	 */
	private static function put_licence( array $click ) {
		return '' === (string) ( $click['lapsed'] ?? '' ) ? '' : '<p class="ab-note">' . esc_html( (string) $click['lapsed'] ) . '</p>';
	}

	/**
	 * The line of the newest click of the site that ended: sentence 10 with
	 * its time and what went live, then for the person whose newest click
	 * it is «Undo» (sentence 11; D), while it goes on with the mark, and
	 * once it took every run back sentence 12 with its time; sentence 16
	 * where the guard stopped it, until its Undo is at its end (it names
	 * «Undo»), that of the licence of Pro (put_licence()), sentence 21 with
	 * the titles, that of the pages and posts deleted on the copy that were
	 * changed here since (stayed), that of the menu items, categories and tags
	 * (still), and one for each
	 * widget area and menu a theme switch left behind (behind); after an Undo
	 * its end (undo_said()) instead of them.
	 *
	 * @param array|null $line  AB_MCP_Put_Live::shown() line, past or back (the click whose Undo a newer one leaves that wrote nothing or is taken back).
	 * @param array|null $click AB_MCP_Put_Live::shown() click: the newest of the person.
	 * @param bool       $ok    Whether the last step of the card went through (the mark only then).
	 * @return string HTML, escaped.
	 */
	private static function put_line( $line, $click = null, $ok = true ) {
		if ( ! is_array( $line ) || ! in_array( $line['phase'], array( 'done', 'undone' ), true ) ) {
			return '';
		}
		$undo = is_array( $line['undo'] ?? null ) ? $line['undo'] : null;
		$mine = ! empty( $line['mine'] ) && is_array( $click ) && ( ! empty( $line['back'] ) || (string) $click['id'] === (string) $line['id'] );
		$form = $mine && null !== $undo && 0 === (int) $undo['undone'] ? self::undo_form( $line, $undo['open'] && $ok ) : '';
		/* translators: 1: date and time, 2: changes that went live. */
		$html = '<div class="ab-ready__small ab-ready__line">' . esc_html( sprintf( _n( 'Put live %1$s (%2$d change)', 'Put live %1$s (%2$d changes)', (int) $line['done'], 'alphabridge-mcp' ), self::when( (int) $line['ended'] ), (int) $line['done'] ) );
		if ( null !== $undo && (int) $undo['undone'] > 0 ) {
			/* translators: %s: date and time the Undo ended. */
			$html .= ' · ' . esc_html( sprintf( __( 'undone at %s', 'alphabridge-mcp' ), self::when( (int) $undo['undone'] ) ) );
		} elseif ( '' !== $form ) {
			$html .= ' · ' . $form;
		}
		$html .= '</div>';
		if ( $line['stop'] && ( null === $undo || 0 === (int) $undo['undone'] ) ) {
			$html .= self::put_stopped( $line, '' !== $form );
		}
		if ( 'undone' === $line['phase'] ) {
			return $html . ( null === $undo || $undo['open'] ? '' : self::undo_end( $undo ) );
		}
		$html .= empty( $line['back'] ) ? self::put_licence( $line ) : '';
		$named = array_values( array_filter( array_map( 'strval', (array) $line['named'] ) ) );
		if ( array() !== $named ) {
			/* translators: %s: the titles, joined. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( _n( 'Not replaced: %s. It was changed on the live site after you confirmed. To replace it too, click Put this state live again.', 'Not replaced: %s. They were changed on the live site after you confirmed. To replace them too, click Put this state live again.', count( $named ), 'alphabridge-mcp' ), wp_sprintf( '%l', $named ) ) ) . '</p>';
		}
		$stayed = array_values( (array) ( $line['stayed'] ?? array() ) );
		if ( array() !== $stayed ) {
			/* translators: %s: the titles, joined, of pages and posts deleted on the copy. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( _n( 'Stays on the live site: %s. It was changed there after you confirmed. To remove it, put it in the trash on the live site.', 'Stay on the live site: %s. They were changed there after you confirmed. To remove them, put them in the trash on the live site.', count( $stayed ), 'alphabridge-mcp' ), wp_sprintf( '%l', $stayed ) ) ) . '</p>';
		}
		$still = array_values( (array) ( $line['still'] ?? array() ) );
		if ( array() !== $still ) {
			/* translators: %s: what it is, joined, e.g. menu item “Contact” and category “News”. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( _n( 'Stays on the live site: %s. It was changed there after you confirmed. To remove it, delete it there yourself.', 'Stay on the live site: %s. They were changed there after you confirmed. To remove them, delete them there yourself.', count( $still ), 'alphabridge-mcp' ), wp_sprintf( '%l', $still ) ) ) . '</p>';
		}
		foreach ( (array) ( $line['behind'] ?? array() ) as $one ) {
			$said = 'menu' === ( $one[0] ?? '' )
				/* translators: %s: the name of the menu, as wp-admin shows it. */
				? __( 'The menu “%s” did not go live with the click, because it or its position was changed on the live site in the meantime. Please set up this menu directly on the live site, under Appearance → Menus.', 'alphabridge-mcp' )
				/* translators: %s: the name of the widget area, as wp-admin shows it (Footer, …). */
				: __( 'The widgets in “%s” did not go live with the click, because it was not clear which widgets belong there. The other changes are not affected. Please set up this widget area directly on the live site, under Appearance → Widgets.', 'alphabridge-mcp' );
			$html .= '<p class="ab-note">' . esc_html( sprintf( $said, (string) ( $one[1] ?? '' ) ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * «Undo» of a click (sentence 11; D): one form, its nonce bound to the
	 * print of the click, no question first; with the mark while the Undo
	 * goes on (its stand moves with each run taken back).
	 *
	 * @param array $click AB_MCP_Put_Live::shown() click or line.
	 * @param bool  $marks Whether the form carries the mark.
	 * @return string HTML, escaped; '' where the click offers no Undo.
	 */
	private static function undo_form( array $click, $marks ) {
		$undo = is_array( $click['undo'] ?? null ) ? $click['undo'] : null;
		if ( null === $undo || ! ( $undo['can'] || $marks ) ) {
			return '';
		}
		$print = (string) $click['print'];
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-ready__undo" data-ab-auto-key="' . esc_attr( 'undo' . self::auto_key( 'undo|' . $print ) ) . '"';
		if ( $marks ) {
			$html .= self::auto_attrs( 'undo' . substr( (string) $click['id'], 0, 8 ) . ':' . (int) $undo['done'] . ':' . (int) $undo['moved'], self::AUTO_FRESH - ( time() - (int) $undo['moved'] ), true );
		}
		$html .= '>' . wp_nonce_field( 'ab_mcp_put_live_undo_' . $print, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_put_live_undo"><input type="hidden" name="state" value="' . esc_attr( $print ) . '">';
		$html .= '<button class="ab-btn ab-btn--ghost ab-btn--sm" name="undo" value="go_on">' . esc_html( _x( 'Undo', 'button that takes a put-live back', 'alphabridge-mcp' ) ) . '</button>';
		if ( $marks ) {
			$html .= self::auto_line( '' );
		}
		return $html . '</form>';
	}

	/**
	 * The end of an Undo (D), from its numbers (undo_said()): sentence 14
	 * only where changed, later, gone, rest, unread and findings are 0, it was
	 * not held and it came to its end (undone: one whose first request ended
	 * before it kept its plan has every number 0 as well, and nothing went
	 * back; «Undo» goes on); else a sentence for each: 15 (changed and later), 23
	 * (gone), 25 (rest), 26 (unread, findings, and the runs a held Undo did
	 * not take back), and sentence 22 where another run of the site held it,
	 * or that AlphaBridge was still busy on the site: then nothing failed, and
	 * the runs left are not said as such.
	 *
	 * @param array $undo AB_MCP_Put_Live::shown() undo.
	 * @return string HTML, escaped.
	 */
	private static function undo_end( array $undo ) {
		$open    = 'ab_mcp_sync_run_open' === (string) $undo['code'];
		$busy    = in_array( (string) $undo['code'], AB_MCP_Transfer_All::LOCKED, true );
		$held    = ! empty( $undo['held'] );
		if ( ! $held && (int) $undo['pending'] > 0 ) {
			// It rested before its end: «Undo» goes on, nothing is said yet.
			return '';
		}
		$changed = (int) $undo['changed'] + (int) $undo['later'];
		$partly  = (int) $undo['unread'] + (int) $undo['findings'] + ( $held && ! $open && ! $busy ? (int) $undo['pending'] : 0 );
		$said    = array();
		if ( $held && $open ) {
			$said[] = __( 'Undo is on hold: another takeover is still open on this site. Go on with it or abort it under More settings → Takeover. Then click Undo again.', 'alphabridge-mcp' );
		}
		if ( $held && $busy ) {
			$said[] = __( 'Undo is on hold: AlphaBridge is still busy with something else on this site. Click Undo again in a moment.', 'alphabridge-mcp' );
		}
		if ( $changed > 0 ) {
			/* translators: %d: changes changed on the live site since the click. */
			$said[] = sprintf( _n( 'Undone, except for %d change: it was edited on the live site since then and stays as it is.', 'Undone, except for %d changes: they were edited on the live site since then and stay as they are.', $changed, 'alphabridge-mcp' ), $changed );
		}
		if ( (int) $undo['gone'] > 0 ) {
			/* translators: %d: changes whose backup is no longer kept. */
			$said[] = sprintf( _n( '%d change can no longer be undone, because its backup is gone. More settings → Takeover shows which one. Change it back by hand if needed.', '%d changes can no longer be undone, because their backups are gone. More settings → Takeover shows which ones. Change them back by hand if needed.', (int) $undo['gone'], 'alphabridge-mcp' ), (int) $undo['gone'] );
		}
		if ( (int) $undo['rest'] > 0 ) {
			$said[] = sprintf(
				(int) ( $undo['files'] ?? 0 ) > 0
					/* translators: %d: new files (images, PDFs and others) that stay. */
					? _n( '%d new file stays on the live site. Before you delete it under Media, check whether you still need it.', '%d new files stay on the live site. Before you delete them under Media, check whether you still need them.', (int) $undo['rest'], 'alphabridge-mcp' )
					/* translators: %d: new images that stay. */
					: _n( '%d new image stays on the live site. Before you delete it under Media, check whether you still need it.', '%d new images stay on the live site. Before you delete them under Media, check whether you still need them.', (int) $undo['rest'], 'alphabridge-mcp' ),
				(int) $undo['rest']
			);
		}
		if ( $partly > 0 ) {
			/* translators: %d: changes not undone in full. */
			$said[] = sprintf( _n( '%d change could not be fully undone. More settings → Takeover shows which one and what to do.', '%d changes could not be fully undone. More settings → Takeover shows which ones and what to do.', $partly, 'alphabridge-mcp' ), $partly );
		}
		if ( array() === $said && ! $held && 0 === (int) $undo['pending'] && (int) $undo['undone'] > 0 ) {
			$said[] = __( 'Undone. Your live site is as it was before.', 'alphabridge-mcp' );
		}
		$html = '';
		foreach ( $said as $one ) {
			// A sentence that names «More settings» → «Takeover» leads there.
			$html .= '<p class="ab-note">' . ( false !== strpos( $one, '→' ) ? '<a href="#' . esc_attr( AB_MCP_Transfer::ANCHOR ) . '">' . esc_html( $one ) . '</a>' : esc_html( $one ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * The chain of «Put all live» the page shows (step 7) and whether its
	 * form carries the mark: only that of an open chain of the person after
	 * a click that went through, or of its open way back of all (step 8,
	 * the same rule). While either is open, the open run of the person
	 * carries no mark: one form with the mark on a page. While a click of
	 * «Put this state live» of the person goes on, only its form in the
	 * card carries it (P, E); the open run of a click never carries it, as
	 * nothing goes on by itself under a card that says «Stopped».
	 *
	 * @param array $view AB_MCP_Transfer::view().
	 * @param array $in   The entrance, its run as run_auto() gives it.
	 * @return array{0:array|null,1:bool} The chain (shown()) and the mark.
	 */
	private static function chain_of( array $view, array &$in ) {
		$chain = is_array( $view['chain'] ?? null ) ? $view['chain'] : null;
		$marks = ! empty( $view['put']['marks'] );
		if ( is_array( $in['run'] ?? null ) && ( $marks || in_array( (int) $in['run']['run_id'], (array) ( $view['put']['click']['runs'] ?? array() ), true ) ) ) {
			$in['run']['auto'] = false;
		}
		if ( $marks ) {
			return array( $chain, false );
		}
		if ( null === $chain || ( ! $chain['open'] && empty( $chain['back']['open'] ) ) ) {
			return array( $chain, false );
		}
		if ( is_array( $in['run'] ) ) {
			$in['run']['auto'] = false;
		}
		return array( $chain, $chain['mine'] && ( null === $view['outcome'] || $view['outcome']['ok'] ) );
	}

	/**
	 * What the person reads of her copy (the entrance, AB_MCP_Transfer::
	 * entrance()), in this order: «Stayed on the copy» (stays_html()), what
	 * needs her decision (unpaired_html()), then the list of the pieces:
	 * while fetching goes on, a sentence that points to it and
	 * no row; without a current state the way to one; above either, the
	 * block of an ended chain with its «Undo all» (waiting_chain_html());
	 * else the state with
	 * its time, the block «Put all live» (all_html()), a row for each changed
	 * page, post and image (piece_row()), «Next 50», after the first page the
	 * way back to it, and the notes of the fetching.
	 *
	 * @param array      $view  AB_MCP_Transfer::view().
	 * @param array      $in    The entrance, its run with run_auto().
	 * @param array|null $chain AB_MCP_Transfer_All::shown(), as chain_of() gives it.
	 * @param bool       $marks Whether the form of the chain carries the mark.
	 * @return string HTML, escaped.
	 */
	private static function pieces_html( array $view, array $in, $chain, $marks ) {
		$html   = '<div class="ab-staging ab-staging-transfer__pieces"><h3 class="ab-setting__title">' . esc_html__( 'Changed on the copy', 'alphabridge-mcp' ) . '</h3>';
		$pickup = $in['pickup'] ?? null;
		if ( is_array( $pickup ) && 'done' !== $pickup['stage'] ) {
			// Its sentence and its way stand at the form of the fetching
			// (pickup_html()); the open takeover of the person keeps its row (H1).
			return $html . self::waiting_chain_html( $chain, $in ) . self::run_line( $in['run'] ) . '<p class="ab-direct__status">' . esc_html__( 'The list appears here once AlphaBridge has looked at the whole copy. That goes on above.', 'alphabridge-mcp' ) . '</p></div>';
		}
		$report = $in['report'];
		if ( null === $report || ! $report['done'] ) {
			$html .= self::waiting_chain_html( $chain, $in ) . self::run_line( $in['run'] );
			return $html . '<p class="ab-direct__status">' . esc_html__( 'AlphaBridge has to look at the copy again to see what changed there. Click Fetch the state from staging above.', 'alphabridge-mcp' ) . '</p></div>';
		}
		/* translators: %s: date and time the state was fetched. */
		$html .= '<p class="ab-note">' . esc_html( sprintf( __( 'State of the copy on %s.', 'alphabridge-mcp' ), self::when( $report['created'] ) ) ) . '</p>';
		$html .= self::all_html( $in, is_array( $view['open'] ?? null ) || is_array( $in['run'] ?? null ), $chain, $marks );
		$later = (int) ( $in['after'] ?? 0 ) > 0;
		$run   = is_array( $in['run'] ) && (string) $in['run']['report_id'] === (string) $report['report_id'] ? $in['run'] : null;
		$rows  = '';
		$shown = false;
		foreach ( $in['pieces'] as $piece ) {
			$rows .= self::piece_row( $piece + array( 'report_id' => (string) $report['report_id'], 'later' => $later ), $in['run'], is_array( $pickup ) ? $pickup['notes'] : array() );
			$shown = $shown || ( is_array( $run ) && (int) $run['entry'] === (int) $piece['n'] );
		}
		$html .= $shown ? '' : self::run_line( $in['run'] );
		$live  = (int) ( $in['unpaired']['live'] ?? 0 );
		if ( $live > 0 ) {
			/* translators: %d: how many. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( _n( '%d change made only on the live site stays as it is.', '%d changes made only on the live site stay as they are.', $live, 'alphabridge-mcp' ), $live ) ) . '</p>';
		}
		$both  = self::unpaired_html( $in['unpaired'] ?? null, (string) $report['report_id'], $in['run'] );
		$html .= '' === $rows ? ( '' === $both ? '<p class="ab-direct__status">' . esc_html__( 'No page, post or image is waiting to go live.', 'alphabridge-mcp' ) . '</p>' : '' ) : '<ul class="ab-staging-transfer__list-of-pieces">' . $rows . '</ul>';
		$next  = null === $in['next'] ? '' : ' <a href="' . esc_url( self::url( array( 'pieces_after' => (int) $in['next'] ), AB_MCP_Transfer::ANCHOR ) ) . '">' . esc_html__( 'Next 50', 'alphabridge-mcp' ) . '</a>';
		if ( $later || '' !== $next ) {
			$html .= '<p>' . esc_html__( 'The list shows 50 at a time. Put this state live above looks at the whole list, not only at this page.', 'alphabridge-mcp' ) . ( $later ? ' <a href="' . esc_url( self::url( array(), AB_MCP_Transfer::ANCHOR ) ) . '">' . esc_html__( 'First page', 'alphabridge-mcp' ) . '</a>' : '' ) . $next . '</p>';
		}
		foreach ( is_array( $pickup ) ? $pickup['notes'] : array() as $note ) {
			$html .= '<p class="ab-note">' . esc_html( $note ) . '</p>';
		}
		return self::stays_html( (array) ( $view['put']['stays'] ?? array() ), $in, self::put_button( $view ) ) . $both . $html . '</div>';
	}

	/**
	 * What no click takes along and no number counts, on the card beside the
	 * button, also where nothing else stays.
	 *
	 * @return string Plain text.
	 */
	public static function own_text() {
		return __( 'Users, comments and the settings of plugins stay as they are on the live site. If you changed one of them on the copy, change it there as well.', 'alphabridge-mcp' );
	}

	/**
	 * «Stayed on the copy»: what a click leaves there, the same changes the
	 * card and its question count (AB_MCP_Put_Live::remains()), under each
	 * reason its sentence once and what it holds for by kind and name
	 * (stays_rows()); the settings of a theme have their sentence only;
	 * what the next click can take is not listed, only counted, but for a page
	 * or post it lays into the trash, which has no row elsewhere; nor is what
	 * has its button or its reason in its row under «Different on the copy
	 * and on the live site».
	 * At the end what is in no number: the settings and the data of plugins,
	 * where the card does not say so already. '' where nothing stays.
	 *
	 * @param array[] $stays By key: named_by() of AB_MCP_Transfer with why and parts.
	 * @param array   $in    The entrance, for what a row above says of its piece.
	 * @param bool    $card  Whether the card stands with its button, and with own_text().
	 * @return string HTML, escaped.
	 */
	public static function stays_html( array $stays, array $in, $card = false ) {
		if ( array() === $stays ) {
			return '';
		}
		$groups = array_fill_keys( self::REASONS, array() );
		$out    = self::trash_rows( array_filter( $stays, static fn( array $one ): bool => 'out' === ( $one['why'] ?? null ) ) );
		foreach ( $stays as $key => $one ) {
			$why  = (string) ( $one['why'] ?? '' );
			$text = self::stays_text( (string) $key, $one, $in );
			if ( '' === $why && ( AB_MCP_Transfer_Held::UNPUBLISHED === ( $one['held']['lock'] ?? null ) || isset( $one['held']['name'] ) ) ) {
				// The settings of the home page have one name: one line for them.
				$groups[ $why ][ $text ] = array( $one );
				continue;
			}
			// Two menus can have one sentence, but each what was removed from it.
			$groups[ $why ][ 'part' === $why ? $text . "\0" . $key : $text ][] = 'out' === $why ? $out[ $key ] : $one;
		}
		// What the next click takes has its row above, or on a later page of it; what is different on both sites its row there.
		unset( $groups['row'][''], $groups['unclear'][''] );
		if ( array() === array_filter( $groups ) ) {
			return '';
		}
		$html = '<div class="ab-staging ab-staging-transfer__stays"><h3 class="ab-setting__title">' . esc_html__( 'Stayed on the copy', 'alphabridge-mcp' ) . '</h3><ul class="ab-staging-transfer__list-of-stays">';
		foreach ( $groups as $why => $texts ) {
			// A sentence can name its page, so one reason can have as many of them as pages.
			$room = self::STAYED + self::STAYED_MORE;
			$rows = array();
			$ns   = array();
			foreach ( $texts as $text => $all ) {
				if ( count( $rows ) >= $room ) {
					break;
				}
				$n     = count( $all );
				$words = array();
				$text  = '<p class="ab-direct__status">' . esc_html( explode( "\0", (string) $text, 2 )[0] ) . '</p>';
				if ( 'part' === $why ) {
					// Its sentence says «it»: first what it is.
					$text = '<p><strong>' . esc_html( self::words_list( self::words_of( $all, $n ), $n ) ) . '</strong></p>' . $text . self::stays_parts( (array) ( $all[0]['parts'] ?? array() ) );
				} elseif ( 'theme' !== $why ) {
					// What the person opens or removes themselves: each with the way to this very one.
					$words = 'out' === $why ? array_slice( $all, 0, $room - count( $rows ) ) : self::stays_items( $all, $room - count( $rows ), in_array( $why, array( 'draft', 'removed', 'locked', 'password' ), true ) );
					/* translators: %d: how many. */
					$text .= '<ul>' . ( array() === $words ? '<li>' . esc_html( sprintf( _n( '%d other item', '%d other items', $n, 'alphabridge-mcp' ), $n ) ) . '</li>' : self::stays_rows( $words, array(), $n ) ) . '</ul>';
				}
				$room  -= max( 0, count( $words ) - 1 );
				$rows[] = $text;
				$ns[]   = $n;
			}
			$html .= array() === $rows ? '' : self::stays_rows( $rows, $ns, array_sum( array_map( 'count', $texts ) ), 'ab-staging-transfer__piece' );
		}
		return $html . '</ul>' . ( $card ? '' : '<p class="ab-note">' . esc_html__( 'The click does not take over settings of plugins or the data plugins keep for themselves, entries of a form for example. That keeps the data of your live site untouched. What you set in a plugin on the copy, set it in the same plugin on the live site.', 'alphabridge-mcp' ) . '</p>' ) . '</div>';
	}

	/**
	 * Rows of «Stayed on the copy»: the first STAYED, and the others behind the
	 * line that counts them, closed until the person opens it; at its end how
	 * many are past those.
	 *
	 * @param string[] $rows HTML, escaped.
	 * @param int[]    $ns   How many changes each stands for; none for one each.
	 * @param int      $n    How many changes there are.
	 * @param string   $as   Class of a row.
	 * @return string HTML, escaped.
	 */
	private static function stays_rows( array $rows, array $ns, $n, $as = '' ) {
		$count = static fn( array $of ): int => (int) array_sum( array_map( static fn( $i ): int => (int) ( $ns[ $i ] ?? 1 ), array_keys( $of ) ) );
		$list  = static fn( array $of ): string => implode( '', array_map( static fn( string $row ): string => '<li' . ( '' === $as ? '' : ' class="' . $as . '"' ) . '>' . $row . '</li>', $of ) );
		$first = array_slice( $rows, 0, self::STAYED, true );
		$rest  = array_diff_key( $rows, $first );
		$more  = $n - $count( $first );
		$past  = $more - $count( $rest );
		$past  = $past > 0 ? '<li>' . esc_html( self::more_text( $past ) ) . '</li>' : '';
		return $list( $first ) . ( array() === $rest ? $past : self::stays_fold( $more, $list( $rest ) . $past ) );
	}

	/**
	 * The line that counts what stands behind it, as a row: opened with the
	 * keyboard as well, and read out as open or closed (details of HTML).
	 *
	 * @param int    $n    How many.
	 * @param string $rows The rows behind it: HTML, escaped.
	 * @return string HTML, escaped.
	 */
	private static function stays_fold( $n, $rows ) {
		return '<li class="ab-staging-transfer__rest"><details><summary>' . esc_html( self::more_text( $n ) ) . '</summary><ul>' . $rows . '</ul></details></li>';
	}

	/**
	 * What stays, each by kind and name; those without a word are left out.
	 *
	 * @param array[] $all   What they are (change_word()).
	 * @param int     $most  How many at most.
	 * @param bool    $links Whether each is the way to it (stays_link()).
	 * @return string[] HTML, escaped.
	 */
	private static function stays_items( array $all, $most, $links = false ) {
		$out = array();
		foreach ( $all as $one ) {
			if ( count( $out ) >= $most ) {
				break;
			}
			$id    = in_array( $one['kind'], array( 'post', 'attachment' ), true ) ? (int) $one['live'] : 0;
			$fresh = $id > 0 && false === wp_cache_get( $id, 'posts' );
			$word  = $links ? self::stays_link( $one ) : esc_html( self::change_word( $one ) );
			if ( $fresh ) {
				// Only its title was needed: 500 pages of a page builder would hold 30 MB until the end of the request.
				wp_cache_delete( $id, 'posts' );
			}
			if ( '' !== $word ) {
				$out[] = $word;
			}
		}
		return $out;
	}

	/**
	 * What was removed from a menu past those its sentence names (REMOVED),
	 * behind the line that counts them, by the words of the sentence.
	 *
	 * @param array[] $parts parts of a change.
	 * @return string HTML, escaped; '' where the sentence names them all.
	 */
	private static function stays_parts( array $parts ) {
		$named = array_map( 'esc_html', self::words_of( $parts, self::REMOVED ) );
		$rest  = self::stays_items( $parts, self::REMOVED + self::STAYED_MORE );
		$n     = count( $parts ) - count( $named );
		foreach ( $named as $word ) {
			unset( $rest[ array_search( $word, $rest, true ) ] );
		}
		$past = $n - count( $rest );
		return array() === $rest ? '' : '<ul>' . self::stays_fold( $n, '<li>' . implode( '</li><li>', $rest ) . '</li>' . ( $past > 0 ? '<li>' . esc_html( self::more_text( $past ) ) . '</li>' : '' ) ) . '</ul>';
	}

	/**
	 * What stays, by kind and name, as the way to this very one on this site:
	 * two images or pages can have the same name. A menu item, which has no
	 * page of its own, after the name of its menu.
	 *
	 * @param array $one What it is (named_by() of AB_MCP_Transfer).
	 * @return string HTML, escaped; '' for what has no word.
	 */
	private static function stays_link( array $one ) {
		$word = self::change_word( $one );
		if ( 'menu_item' === $one['kind'] ) {
			$menus = array_map( static fn( $menu ): array => array( 'kind' => 'menu', 'subtype' => '', 'live' => (string) $menu, 'ref' => (string) $menu, 'name' => '' ), (array) ( $one['menus'] ?? array() ) );
			$word  = implode( ', ', array_merge( self::words_of( $menus, self::REMOVED ), array( $word ) ) );
		}
		$url = '' !== $word && (int) $one['live'] > 0 && in_array( $one['kind'], array( 'post', 'attachment' ), true ) ? (string) get_edit_post_link( (int) $one['live'], 'raw' ) : '';
		return '' === $url ? esc_html( $word ) : '<a href="' . esc_url( $url ) . '">' . esc_html( $word ) . '</a>';
	}

	/**
	 * Why a change stays on the copy and what the person can do, by its
	 * reason (AB_MCP_Transfer::why_stays(), AB_MCP_Sync_Start::locked()).
	 *
	 * @param string $key Its key.
	 * @param array  $one What it is, with why and parts.
	 * @param array  $in  The entrance.
	 * @return string Plain text; '' for what the next click can take or its row under «Different on the copy and on the live site» says.
	 */
	private static function stays_text( $key, array $one, array $in ) {
		$put = (array) ( $in['unpaired']['put'] ?? array() );
		switch ( (string) ( $one['why'] ?? '' ) ) {
			case 'draft':
				return AB_MCP_Transfer_Held::text( array( 'lock' => AB_MCP_Transfer_Held::DRAFT, 'facts' => array( 'live_ref' => (int) $one['live'] ) ) );
			case 'gone':
				if ( in_array( $one['kind'], AB_MCP_Sync_Decision::SWAPPED, true ) ) {
					return __( 'This was deleted on the live site, so the click does not bring it back. If you want it there again, install it there yourself.', 'alphabridge-mcp' );
				}
				return __( 'This was deleted on the live site, so the click does not bring it back. If you want it there again, restore it from the trash on the live site or create it there anew.', 'alphabridge-mcp' );
			case 'removed':
				return self::removed_text();
			case 'out':
				return self::out_text( (string) $one['out'] );
			case 'part':
				$parts = (array) ( $one['parts'] ?? array() );
				// Only with an entrance the next click brings the rest of it.
				$said = null === AB_MCP_Put_Live::admitted()
					/* translators: %s: what was removed, by kind and name, e.g. menu item “Contact”, menu item “Prices” and 2 more. */
					? __( 'Removed from it on the copy: %s. The click does not remove this on the live site, so all of it stays there as it is. Please make your changes to it directly on the live site.', 'alphabridge-mcp' )
					/* translators: %s: what was removed, by kind and name, e.g. menu item “Contact”, menu item “Prices” and 2 more. */
					: __( 'Removed from it on the copy: %s. The click does not remove this on the live site, so all of it stays there as it is. Remove the same on the live site, then click Put this state live again.', 'alphabridge-mcp' );
				return sprintf( $said, self::words_list( self::words_of( $parts, self::REMOVED ), count( $parts ) ) );
			case 'locked':
				return __( 'This contains something the click cannot check, a script for example, so it stays on the copy. Please make this change directly on the live site.', 'alphabridge-mcp' );
			case 'password':
				return __( 'This is protected by a password. The click never takes passwords along, so it stays on the copy. Please make this change directly on the live site.', 'alphabridge-mcp' );
			case 'setting':
				/* translators: %s: where in wp-admin, e.g. Settings → Permalinks. */
				return sprintf( __( 'This setting is made for each website separately, so it never goes live by itself. If you want it on the live site too, set it there under %s.', 'alphabridge-mcp' ), self::setting_page( (string) $one['ref'] ) );
			case 'switch':
				return __( 'This plugin is active on one site and not on the other. The click leaves that as it is, because a tool that copies a site turns some plugins off by itself. If you changed it yourself, do the same on the live site.', 'alphabridge-mcp' );
			case 'both':
				return __( 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.', 'alphabridge-mcp' );
			case 'differs':
				return __( 'This differs on the two sites, and nothing shows which site changed it, so the click leaves it as it is. If you changed it on the copy, do the same on the live site.', 'alphabridge-mcp' );
			case 'must_use':
				return __( 'This must-use plugin stays on the copy, because WordPress runs such a plugin at once, without turning it on first. A tool that copies a site may have put it there. If you added or changed it yourself, do the same on the live site.', 'alphabridge-mcp' );
			case 'pro':
				return __( 'AlphaBridge Pro takes these live with the same click. Without Pro, make these changes directly on the live site.', 'alphabridge-mcp' );
			case 'unclear':
				return self::decided_in_row( $key, $in ) ? '' : __( 'This is different on the copy and on the live site, and nothing shows where it was changed. If the version on the copy is the right one, make the change directly on the live site.', 'alphabridge-mcp' );
			case 'language':
				return __( 'These translations are not the same on both sites, and the click keeps those of the live site. WordPress updates translations by itself. If you translated something yourself on the copy, do the same on the live site.', 'alphabridge-mcp' );
			case 'theme':
				return __( 'The click does not take over the settings of your theme. If you changed one on the copy, set it on the live site yourself, under Appearance → Customize.', 'alphabridge-mcp' );
			case 'row':
				foreach ( (array) ( $in['pieces'] ?? array() ) as $piece ) {
					if ( $key === $piece['kind'] . '|' . $piece['ref'] ) {
						return null === $piece['form'] ? self::refused_text( $piece ) : '';
					}
				}
				if ( self::decided_in_row( $key, $in ) ) {
					return '';
				}
				if ( is_array( $one['held'] ?? null ) ) {
					// Past the rows the page shows: locked in the report for its page builder.
					return AB_MCP_Transfer_Held::text( $one['held'], self::title_here( (int) $one['live'], (string) $one['name'] ), (int) $one['live'] < 1 );
				}
				// Past the rows the page shows: what the click found of it (left_rows() of AB_MCP_Transfer).
				if ( array_key_exists( $key, (array) ( $put['left'] ?? array() ) ) ) {
					$row = array(
						'refused'  => $put['left'][ $key ],
						'held'     => array(),
						'action'   => (int) $one['live'] > 0 ? '' : 'create',
						'title'    => $one['name'],
						'identity' => array(),
					) + $one;
					return null === $row['refused'] ? '' : self::refused_text( $row );
				}
				$goal = $put['goal'][ $key ] ?? array_column( (array) ( $put['set'] ?? array() ), null, 'key' )[ $key ] ?? array();
				if ( ! empty( $one['next'] ) && ! empty( $goal['goes'] ) && ! isset( $put['stays'][ $key ] ) ) {
					return '';
				}
		}
		if ( isset( $one['held']['name'] ) || in_array( $one['held']['lock'] ?? null, array( AB_MCP_Transfer_Held::NAVIGATION, AB_MCP_Transfer_Held::UNPUBLISHED ), true ) ) {
			return AB_MCP_Transfer_Held::text( $one['held'], $one['held']['name'] ?? '' );
		}
		if ( isset( AB_MCP_Sync_Pairs::COPY_PARTS[ $one['kind'] ] ) || 'file' === ( $one['why'] ?? null ) ) {
			// The copy may differ by the tool that made it, or by its theme: no advice without «If».
			return __( 'The click does not take this along, so the live site stays as it is. If you changed it on the copy, do the same on the live site.', 'alphabridge-mcp' );
		}
		return __( 'Please make this change directly on the live site.', 'alphabridge-mcp' );
	}

	/**
	 * Whether a change has its row under «Different on the copy and on the
	 * live site», right below the list of what stayed on the copy, with its
	 * button or why it has none: one page, one reason, one place.
	 *
	 * @param string $key Its key.
	 * @param array  $in  The entrance.
	 * @return bool
	 */
	private static function decided_in_row( $key, array $in ) {
		foreach ( (array) ( $in['unpaired']['rows'] ?? array() ) as $row ) {
			if ( $key === ( $in['unpaired']['put']['rows'][ (int) $row['n'] ]['key'] ?? null ) && is_array( $row['decide'] ?? null ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where in wp-admin a setting each website has for itself stands, as
	 * WordPress names it there.
	 *
	 * @param string $ref The option, or locale.
	 * @return string Plain text.
	 */
	private static function setting_page( $ref ) {
		/* translators: a page of wp-admin. 1: the menu, e.g. Settings, 2: the page in it, e.g. Permalinks. */
		$way = _x( '%1$s → %2$s', 'a page of wp-admin', 'alphabridge-mcp' );
		$page = self::SETTING_PAGES[ $ref ] ?? 'General';
		// phpcs:ignore WordPress.WP.I18n -- texts of WordPress itself, in its own text domain.
		return sprintf( $way, translate( 'Settings', 'default' ), 'General' === $page ? translate_with_gettext_context( $page, 'settings screen', 'default' ) : translate( $page, 'default' ) );
	}

	/**
	 * The block «Put all live» above the list («alles übernehmen», step 5;
	 * AB_MCP_Transfer_All::choose()): a sentence for each number above 0,
	 * what goes (what visitors see at once, versions it replaces with the
	 * days of their backup and «Undo all» as their way), then the rows with
	 * a button of their own, those that come after these and those that
	 * cannot go yet, and the button
	 * «Put all live (%d)» as a form of the person. The sentences stand
	 * without the button where nothing goes (N5 (4)); no button while a
	 * run is open (its rows wait as well), on a later page (no choice
	 * there) or while fetching (the list waits then). All text escaped.
	 *
	 * Above it where the chain stands (chain_html()); while a chain is open
	 * only that, no other button «Put all live» (step 7). The form carries
	 * the key of the mark of its chain, never the mark itself, so the click
	 * of the person is what lets the page go on (N6).
	 *
	 * @param array      $in    The entrance.
	 * @param bool       $open  Whether a run of the site or of the person is open.
	 * @param array|null $chain AB_MCP_Transfer_All::shown().
	 * @param bool       $marks Whether the form of the chain carries the mark.
	 * @return string HTML, escaped; '' where nothing goes and nothing waits.
	 */
	private static function all_html( array $in, $open, $chain = null, $marks = false ) {
		$head = is_array( $chain ) ? self::chains_html( $chain, $in, $marks ) : '';
		$all  = is_array( $in['all'] ?? null ) ? $in['all'] : null;
		if ( null === $all || ( is_array( $chain ) && ( $chain['open'] || ! empty( $chain['back']['open'] ) ) ) ) {
			return '' === $head ? '' : '<div class="ab-staging-transfer__all">' . $head . '</div>';
		}
		$count = (array) $all['counts'] + array( 'both' => 0 );
		$waits = (array) $all['waits'];
		$goes  = array();
		if ( $count['goes'] > 0 ) {
			/* translators: %d: how many. */
			$goes[] = sprintf( _n( '%d change from the copy can go live.', '%d changes from the copy can go live.', $count['goes'], 'alphabridge-mcp' ), $count['goes'] );
		}
		if ( $count['public'] > 0 ) {
			$goes[] = sprintf(
				// Those changed on both sites count below, not here: with them it can be more.
				$count['both'] > 0
					/* translators: %d: how many. */
					? _n( 'Your visitors see at least %d of them at once.', 'Your visitors see at least %d of them at once.', $count['public'], 'alphabridge-mcp' )
					/* translators: %d: how many. */
					: _n( 'Your visitors see %d of them at once.', 'Your visitors see %d of them at once.', $count['public'], 'alphabridge-mcp' ),
				$count['public']
			);
		}
		if ( $count['replaces'] > 0 ) {
			/* translators: %d: how many. */
			$goes[] = sprintf( _n( '%d of them replaces the version on the live site.', '%d of them replace the version on the live site.', $count['replaces'], 'alphabridge-mcp' ), $count['replaces'] );
		}
		if ( $count['both'] > 0 ) {
			// The copy wins («13b»): a row changed on both sites goes as well.
			/* translators: %d: changes also changed on the live site. */
			$goes[] = sprintf( _n( '%d of them was also changed on the live site. The version from the copy replaces it there.', '%d of them were also changed on the live site. The versions from the copy replace them there.', $count['both'], 'alphabridge-mcp' ), $count['both'] );
		}
		if ( $count['replaces'] + $count['both'] > 0 ) {
			require_once __DIR__ . '/class-protected-store.php';
			$days = AB_MCP_Sync_Schema::kept_days( AB_MCP_Protected_Store::backup_days() );
			/* translators: %d: days the backup of each takeover is kept at least. */
			$goes[] = sprintf( _n( 'The old versions are kept for at least %d day. Until then Undo all brings them back.', 'The old versions are kept for at least %d days. Until then Undo all brings them back.', $days, 'alphabridge-mcp' ), $days );
		}
		$wait = array();
		if ( $waits['single'] > 0 ) {
			/* translators: %d: how many. */
			$wait[] = sprintf( _n( '%d needs your decision: its row has a button.', '%d need your decision: their rows have a button.', $waits['single'], 'alphabridge-mcp' ), $waits['single'] );
		}
		// Whatever comes after these, and why: past the first decisions, past the first 50, or it brings what one before it brings as well.
		$later = $waits['chosen_later'] + $waits['next'] + $waits['later'];
		if ( $later > 0 ) {
			/* translators: %d: how many. */
			$wait[] = sprintf( _n( '%d more comes after these. Put this state live above looks at it as well.', '%d more come after these. Put this state live above looks at them as well.', $later, 'alphabridge-mcp' ), $later );
		}
		if ( $waits['locked'] > 0 ) {
			/* translators: %d: how many. */
			$wait[] = sprintf( _n( '%d cannot go live yet. Its row says why and what to do.', '%d cannot go live yet. Their rows say why and what to do.', $waits['locked'], 'alphabridge-mcp' ), $waits['locked'] );
		}
		if ( array() === $goes && array() === $wait ) {
			return '' === $head ? '' : '<div class="ab-staging-transfer__all">' . $head . '</div>';
		}
		$html = '<div class="ab-staging-transfer__all">' . $head . ( array() === $goes ? '' : '<p>' . esc_html( implode( ' ', $goes ) ) . '</p>' );
		foreach ( $wait as $line ) {
			$html .= '<p class="ab-note">' . esc_html( $line ) . '</p>';
		}
		if ( $count['goes'] > 0 && $open ) {
			$html .= '<p class="ab-note">' . esc_html__( 'This waits until what was started before is finished.', 'alphabridge-mcp' ) . '</p>';
		} elseif ( $count['goes'] > 0 ) {
			$report = (string) $all['report_id'];
			$print  = (string) $all['print'];
			$html  .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ab-auto-key="' . esc_attr( 'all' . self::auto_key( 'all|' . $print ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_all_' . $report . '_' . $print, '_wpnonce', true, false );
			$html  .= '<input type="hidden" name="action" value="ab_mcp_transfer_all"><input type="hidden" name="report_id" value="' . esc_attr( $report ) . '"><input type="hidden" name="state" value="' . esc_attr( $print ) . '"><input type="hidden" name="do" value="go">';
			/* translators: %d: how many pages, posts and images the click puts live. The number stands last, in brackets: AB_MCP_Put_Live::plain() finds the name of the button without it. */
			$html .= '<p><button class="ab-btn">' . esc_html( sprintf( __( 'Put all live (%d)', 'alphabridge-mcp' ), $count['goes'] ) ) . '</button></p></form>';
		}
		return $html . '</div>';
	}

	/**
	 * Where the chain of «Put all live» stands (step 7, M2, N4, N6): the
	 * open chain of another person, a sentence, no form; the own open chain,
	 * how far it is, the pieces that wait with their sentences, and «Go on»
	 * with the same nonce, with the mark ($marks) whose stand moves
	 * with each piece and each step of its open run (N4 of the Fable check);
	 * an ended chain of the person, what it took, why it ended with the way,
	 * and that what was taken stays. All text escaped.
	 *
	 * @param array $chain AB_MCP_Transfer_All::shown().
	 * @param array $in    The entrance, its run with run_auto().
	 * @param bool  $marks Whether the form carries the mark.
	 * @return string HTML, escaped.
	 */
	private static function chain_html( array $chain, array $in, $marks ) {
		$done = (int) $chain['done'];
		$of   = (int) $chain['of'];
		if ( ! $chain['mine'] && ! empty( $chain['back']['open'] ) ) {
			return '<p class="ab-direct__status">' . esc_html__( 'Another person is undoing changes on this site at the moment. Wait until that is done, then reload this page.', 'alphabridge-mcp' ) . '</p>';
		}
		if ( $chain['open'] && ! $chain['mine'] ) {
			return '<p class="ab-direct__status">' . esc_html__( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', 'alphabridge-mcp' ) . '</p>';
		}
		/* translators: 1: changes put live so far, 2: changes of the question. */
		$html  = '<p class="ab-direct__status">' . esc_html( sprintf( $chain['open'] ? __( 'Putting live… %1$d of %2$d', 'alphabridge-mcp' ) : __( '%1$d of %2$d changes went live.', 'alphabridge-mcp' ), $done, $of ) ) . '</p>';
		$notes = array();
		$ended = ! $chain['open'];
		if ( $ended && '' !== $chain['held'] ) {
			/* translators: %s: the refusal that ended it, with its way. */
			$notes[] = sprintf( __( 'It stopped there: %s', 'alphabridge-mcp' ), $chain['held'] );
		} elseif ( $ended && $chain['closed'] > 0 ) {
			/* translators: %d: run number. */
			$notes[] = sprintf( __( 'It stopped at no. %d. The list “What went live so far” below shows what happened.', 'alphabridge-mcp' ), (int) $chain['closed'] );
		} elseif ( $ended && $chain['left'] > 0 ) {
			$notes[] = self::rested_text( $in );
		}
		if ( $chain['waits'] > 0 ) {
			/* translators: %d: how many. */
			$notes[] = sprintf( _n( '%d did not go live:', '%d did not go live:', (int) $chain['waits'], 'alphabridge-mcp' ), (int) $chain['waits'] ) . ' ' . implode( ' ', (array) $chain['said'] );
		}
		if ( $ended && $done > 0 && $done < $of ) {
			$said = $chain['back']['said'] ?? null;
			// Not that it stays once a run of it went back; «Undo all» only where its button stands below.
			$stays   = is_array( $said ) && $said['of'] > $said['not'] ? '' : __( 'What went live stays live.', 'alphabridge-mcp' );
			$notes[] = trim( $stays . ( self::undo_offered( $chain ) ? ' ' . __( 'Undo all takes it back.', 'alphabridge-mcp' ) : '' ) );
		}
		foreach ( array_filter( $notes, 'strlen' ) as $note ) {
			$html .= '<p class="ab-note">' . esc_html( $note ) . '</p>';
		}
		if ( $ended ) {
			return $html;
		}
		$print  = (string) $chain['print'];
		$report = (string) $chain['report_id'];
		$run    = is_array( $in['run'] ?? null ) && (int) $in['run']['run_id'] === (int) $chain['run'] ? $in['run'] : null;
		$stand  = 'all' . substr( $print, 0, 16 ) . ':' . $done . ':' . ( $of - (int) $chain['left'] ) . ( null === $run ? '' : ':' . (int) $run['run_id'] . ':' . (int) $run['done'] . ':' . (int) $run['steps'] );
		/* translators: 1: how far it is, 2: how much there is. */
		$rest   = sprintf( __( 'Stopped at %1$d of %2$d. Click Go on to continue.', 'alphabridge-mcp' ), $done, $of );
		$html  .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ab-auto-key="' . esc_attr( 'all' . self::auto_key( 'all|' . $print ) ) . '"' . ( $marks ? self::auto_attrs( $stand, self::AUTO_FRESH - ( time() - (int) $chain['moved'] ), false ) : '' ) . '>' . wp_nonce_field( 'ab_mcp_transfer_all_' . $report . '_' . $print, '_wpnonce', true, false );
		$html  .= '<input type="hidden" name="action" value="ab_mcp_transfer_all"><input type="hidden" name="report_id" value="' . esc_attr( $report ) . '"><input type="hidden" name="state" value="' . esc_attr( $print ) . '"><input type="hidden" name="do" value="go">';
		return $html . '<p><button class="ab-btn" value="go_on">' . esc_html__( 'Go on', 'alphabridge-mcp' ) . '</button></p>' . ( $marks ? self::auto_line( $rest ) : '' ) . '</form>';
	}

	/**
	 * Whether back_html() has the button «Undo all» for a chain: its own, no
	 * way back of it open, and something of it to take back, no run of the
	 * site open; or older(), which the click asks for first.
	 *
	 * @param array $chain AB_MCP_Transfer_All::shown().
	 * @return bool
	 */
	private static function undo_offered( array $chain ) {
		$back = is_array( $chain['back'] ?? null ) ? $chain['back'] : null;
		if ( null === $back || ! $chain['mine'] || $back['open'] ) {
			return false;
		}
		return is_array( $back['preview'] ) ? 0 === (int) $back['preview']['open'] && array() !== $back['preview']['runs'] : ! empty( $back['ask'] );
	}

	/**
	 * That a chain ended after ten minutes without a step, with the button
	 * for the rest as the page has it now: «Put this state live» only with a
	 * current state (has_state()); without one «Fetch the state from
	 * staging», which pickup_start() always shows; while a fetching goes on
	 * neither is sure (pickup_buttons()), so none is named.
	 *
	 * @param array $in The entrance.
	 * @return string Plain text.
	 */
	private static function rested_text( array $in ) {
		if ( self::has_state( $in ) ) {
			return __( 'Nothing happened for ten minutes, so it ended there. For the rest, click Put this state live above.', 'alphabridge-mcp' );
		}
		return is_array( $in['pickup'] ?? null ) && 'done' !== $in['pickup']['stage']
			? __( 'Nothing happened for ten minutes, so it ended there.', 'alphabridge-mcp' )
			: __( 'Nothing happened for ten minutes, so it ended there. For the rest, click Fetch the state from staging above.', 'alphabridge-mcp' );
	}

	/**
	 * The chain where it stands (chain_html()) with its «Undo all»
	 * (back_html()), then «Undo all» of each older chain of the person
	 * (AB_MCP_Transfer_All::shown() older), each under the time it began, so
	 * that a newer chain does not hide it while its backups are kept (Beh-A
	 * A4). All text escaped.
	 *
	 * @param array $chain AB_MCP_Transfer_All::shown().
	 * @param array $in    The entrance, its run with run_auto().
	 * @param bool  $marks Whether the form of the chain carries the mark.
	 * @return string HTML, escaped.
	 */
	private static function chains_html( array $chain, array $in, $marks ) {
		$html = self::chain_html( $chain, $in, $marks ) . self::back_html( $chain, $marks );
		foreach ( (array) ( $chain['older'] ?? array() ) as $old ) {
			/* translators: %s: date and time it began. */
			$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( 'Put live on %s:', 'alphabridge-mcp' ), self::when( (int) $old['begun'] ) ) ) . '</p>' . self::back_html( $old, false );
		}
		return $html;
	}

	/**
	 * The block of the chains (chains_html()) above the sentence that the
	 * list waits (pieces_html(): while the fetching goes on, or without a
	 * current state), without the mark: «Undo all» needs no state of
	 * the staging site, so it stays reachable then (Beh-A A4). '' without a
	 * chain or while it is open: going on with it needs the state.
	 *
	 * @param array|null $chain AB_MCP_Transfer_All::shown().
	 * @param array      $in    The entrance, its run with run_auto().
	 * @return string HTML, escaped.
	 */
	private static function waiting_chain_html( $chain, array $in ) {
		return is_array( $chain ) && ! $chain['open'] ? '<div class="ab-staging-transfer__all">' . self::chains_html( $chain, $in, false ) . '</div>' : '';
	}

	/**
	 * «Undo all» under an ended chain of the person (step 8, M3, N5,
	 * N6; AB_MCP_Transfer_All::back_status()): while its way back of all is
	 * open, how far it is and «Go on» with the mark
	 * ($marks) whose stand moves with each step (moved: a run may take more
	 * than one); once it ended, what the
	 * results say (taken back whole, in part, new images that stay, new
	 * pages and posts that stay, runs not taken back with their way) and
	 * why it stopped; then what a click
	 * takes back now, each number above 0 in a sentence (whole, of them
	 * into the trash, changed since, new images that stay, those a later
	 * takeover wrote, takeovers not in it and why), until when the backups
	 * are kept, and the button, or
	 * the sentence of N6 while a run of the site is open; for an older chain
	 * without them (ask), the button alone, with an empty print of its way
	 * back (AB_MCP_Transfer_All::ask()). All text escaped.
	 *
	 * @param array $chain AB_MCP_Transfer_All::shown().
	 * @param bool  $marks Whether the form of an open way back carries the mark.
	 * @return string HTML, escaped; '' without a way back.
	 */
	private static function back_html( array $chain, $marks ) {
		$back = is_array( $chain['back'] ?? null ) ? $chain['back'] : null;
		if ( null === $back || ! $chain['mine'] ) {
			return '';
		}
		$said  = $back['said'];
		$print = (string) $chain['print'];
		if ( $back['open'] ) {
			/* translators: 1: runs taken back, 2: runs of the click. */
			$html  = '<p class="ab-direct__status">' . esc_html( sprintf( __( 'Undoing… %1$d of %2$d', 'alphabridge-mcp' ), $said['done'], $said['of'] ) ) . '</p>';
			$stand = 'back' . substr( (string) $back['print'], 0, 16 ) . ':' . (int) $said['done'] . ':' . (int) $back['moved'];
			/* translators: 1: how far it is, 2: how much there is. */
			$rest = sprintf( __( 'Stopped at %1$d of %2$d. Click Go on to continue.', 'alphabridge-mcp' ), $said['done'], $said['of'] );
			return $html . self::back_form( $print, (string) $back['print'], __( 'Go on', 'alphabridge-mcp' ), $marks ? self::auto_attrs( $stand, self::AUTO_FRESH - ( time() - (int) $back['moved'] ), false ) : '', $marks ? self::auto_line( $rest ) : '' );
		}
		$lines = array();
		if ( is_array( $said ) ) {
			/* translators: 1: how many are undone completely, 2: how many the click put live. */
			$lines[] = sprintf( __( 'Undone completely: %1$d of %2$d.', 'alphabridge-mcp' ), $said['whole'], $said['of'] );
			if ( '' !== $back['held'] ) {
				/* translators: %s: the refusal or the sentence that ended it, with its way. */
				$lines[] = sprintf( __( 'It stopped there: %s', 'alphabridge-mcp' ), $back['held'] );
			}
			if ( $said['part'] > 0 ) {
				/* translators: %d: how many. */
				$lines[] = sprintf( _n( '%d could only be undone in part: what was changed on the live site since then stays as it is now.', '%d could only be undone in part: what was changed on the live site since then stays as it is now.', $said['part'], 'alphabridge-mcp' ), $said['part'] );
			}
			if ( $said['not'] > 0 ) {
				/* translators: %d: how many. */
				$lines[] = sprintf( _n( '%d was not undone. To undo it, open Details in its row under “What went live so far”.', '%d were not undone. To undo them, open Details in their rows under “What went live so far”.', $said['not'], 'alphabridge-mcp' ), $said['not'] );
			}
			if ( $said['rest'] > 0 ) {
				$lines[] = self::rest_text( $said['rest'] );
			}
			if ( $said['stays'] > 0 ) {
				/* translators: %d: how many. */
				$lines[] = sprintf( _n( '%d new page or post stays on the live site. Before you delete it, check whether you still need it.', '%d new pages and posts stay on the live site. Before you delete them, check whether you still need them.', $said['stays'], 'alphabridge-mcp' ), $said['stays'] );
			}
		}
		$preview = is_array( $back['preview'] ) ? $back['preview'] : null;
		$form    = '';
		if ( null !== $preview ) {
			$counts = array(
				/* translators: %d: how many. */
				'whole'   => _n( 'Undo all puts %d change back as it was before.', 'Undo all puts %d changes back as they were before.', $preview['whole'], 'alphabridge-mcp' ),
				/* translators: %d: how many. */
				'trash'   => _n( '%d of them is new. It goes to the trash, and you can restore it from there.', '%d of them are new. They go to the trash, and you can restore them from there.', $preview['trash'], 'alphabridge-mcp' ),
				/* translators: %d: how many. */
				'changed' => _n( '%d was changed on the live site since then. What was changed there stays.', '%d were changed on the live site since then. What was changed there stays.', $preview['changed'], 'alphabridge-mcp' ),
				'rest'    => self::rest_text( $preview['rest'] ),
				/* translators: %d: how many. */
				'later'   => _n( '%d went live again later and stays as it is. To undo it, open Details in its later row under “What went live so far”.', '%d went live again later and stay as they are. To undo them, open Details in their later rows under “What went live so far”.', $preview['later'], 'alphabridge-mcp' ),
				/* translators: %d: how many. */
				'gone'    => _n( '%d can no longer be undone, because its backup is gone.', '%d can no longer be undone, because their backups are gone.', $preview['gone'], 'alphabridge-mcp' ),
				/* translators: %d: how many. */
				'already' => null === $said ? _n( '%d was undone before.', '%d were undone before.', $preview['already'], 'alphabridge-mcp' ) : '',
				/* translators: %d: how many. */
				'unread'  => _n( '%d cannot be undone here at the moment. Try it with Details in its row under “What went live so far”.', '%d cannot be undone here at the moment. Try it with Details in their rows under “What went live so far”.', $preview['unread'], 'alphabridge-mcp' ),
			);
			foreach ( $counts as $key => $text ) {
				if ( $preview[ $key ] > 0 && '' !== $text ) {
					$lines[] = sprintf( $text, $preview[ $key ] );
				}
			}
			if ( $preview['open'] > 0 ) {
				/* translators: %d: run number. */
				$lines[] = sprintf( __( 'No. %d is not finished yet. Click Go on or Abort in its row below, then click Undo all again.', 'alphabridge-mcp' ), $preview['open'] );
			} elseif ( array() !== $preview['runs'] ) {
				if ( $preview['until'] > 0 ) {
					/* translators: %s: date and time. */
					$lines[] = sprintf( __( 'The backups are kept at least until %s. After that it may no longer be possible to undo this.', 'alphabridge-mcp' ), self::when( $preview['until'] ) );
				}
				$form = self::back_form( $print, (string) $preview['print'], __( 'Undo all', 'alphabridge-mcp' ), '', '' );
			}
		} elseif ( ! empty( $back['ask'] ) ) {
			$form = self::back_form( $print, '', __( 'Undo all', 'alphabridge-mcp' ), '', '' );
		}
		$html = '';
		foreach ( $lines as $line ) {
			$html .= '<p class="ab-note">' . esc_html( $line ) . '</p>';
		}
		return $html . $form;
	}

	/**
	 * The form of «Undo all» and of going on with it: the nonce bound
	 * to the print of the chain and of its way back, the key of its mark.
	 *
	 * @param string $print  The print of the chain.
	 * @param string $back   The print of its way back.
	 * @param string $label  The text of the button.
	 * @param string $mark   The attributes of the mark, escaped, or ''.
	 * @param string $line   The line of the script (auto_line()), or ''.
	 * @return string HTML, escaped.
	 */
	private static function back_form( $print, $back, $label, $mark, $line ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ab-auto-key="' . esc_attr( 'back' . self::auto_key( 'back|' . $print ) ) . '"' . $mark . '>' . wp_nonce_field( 'ab_mcp_transfer_all_back_' . $print . '_' . $back, '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_all_back"><input type="hidden" name="state" value="' . esc_attr( $print ) . '"><input type="hidden" name="back" value="' . esc_attr( $back ) . '">';
		return $html . '<p><button class="ab-btn ab-btn--ghost" value="go_on">' . esc_html( $label ) . '</button></p>' . $line . '</form>';
	}

	/**
	 * The sentence for new images that stay on the live site (N5).
	 *
	 * @param int $n How many.
	 * @return string
	 */
	private static function rest_text( $n ) {
		/* translators: %d: new images that stay. */
		return sprintf( _n( '%d new image stays on the live site. Before you delete it under Media, check whether you still need it.', '%d new images stay on the live site. Before you delete them under Media, check whether you still need them.', (int) $n, 'alphabridge-mcp' ), (int) $n );
	}

	/**
	 * «Different on the copy and on the live site»: what is on both sites and
	 * no piece of the list (AB_MCP_Transfer::unpaired(); x of the order of the
	 * screen), a block with its number: those changed on both, which the click
	 * above takes as well, and those that need a decision first, a row each
	 * with its reason and the way. '' where there is none.
	 *
	 * A row with decide (P2b of «Paaren») says instead what its click does
	 * (decide_html()).
	 *
	 * @param array|null $both   The reading.
	 * @param string     $report The report of the page.
	 * @param array|null $run    The open run of a piece of the person, with run_auto().
	 * @return string HTML, escaped.
	 */
	private static function unpaired_html( $both, $report = '', $run = null ) {
		if ( ! is_array( $both ) || 0 === $both['count'] ) {
			return '';
		}
		// The one sentence of a row without a decision of its own: whatever the reason, the way is the same.
		$why = __( 'This is on the copy and on the live site, and AlphaBridge cannot tell whether the two belong together. So the live site stays as it is. Make your change directly there, or let your AI assistant link the two and then click Put this state live again.', 'alphabridge-mcp' );
		/* translators: %d: how many. */
		$html = '<div class="ab-staging ab-staging-transfer__decisions"><h3 class="ab-setting__title">' . esc_html( sprintf( __( 'Different on the copy and on the live site (%d)', 'alphabridge-mcp' ), $both['count'] ) ) . '</h3><ul class="ab-staging-transfer__list-of-pairs">';
		foreach ( $both['rows'] as $row ) {
			list( $type, $name ) = self::piece_name( $row );
			$decide              = is_array( $row['decide'] ?? null ) ? $row['decide'] : null;
			foreach ( null === $decide ? array() : (array) ( $decide['effect']['objects'] ?? array() ) as $one ) {
				$name = (int) $one['n'] === (int) $row['n'] && '' !== (string) $one['name'] ? (string) $one['name'] : $name;
			}
			$html .= '<li class="ab-staging-transfer__piece" data-entry="' . esc_attr( (string) (int) $row['n'] ) . '"><p><strong>' . esc_html( $name ) . '</strong> <span class="ab-note">' . esc_html( $type ) . '</span></p>'
				. ( null === $decide ? '<p class="ab-direct__status">' . esc_html( $why ) . '</p>' : self::decide_html( array( 'title' => $name ) + $row, $decide, $report, $run ) ) . '</li>';
		}
		$html .= '</ul>';
		/* translators: %d: how many are shown. */
		return $html . ( $both['count'] > count( $both['rows'] ) ? '<p class="ab-note">' . esc_html( sprintf( __( 'The first %d are shown; your AI assistant can name the others.', 'alphabridge-mcp' ), count( $both['rows'] ) ) ) . '</p>' : '' ) . '</div>';
	}

	/**
	 * Why a row of a piece changed on both sites has no button, with the way
	 * (decide_html()); the list of what stayed on the copy leaves it to the row.
	 *
	 * @param array $row    The row.
	 * @param array $decide Its decide, with the way again or refused.
	 * @return string Plain text.
	 */
	private static function decide_refused( array $row, array $decide ) {
		if ( 'refused' === $decide['way'] && ! empty( $decide['gone'] ) ) {
			return __( 'This is in the trash or deleted on one of the two sites, so it cannot go live. If you still need it, restore it there. Then click Put this state live again.', 'alphabridge-mcp' );
		}
		if ( 'refused' === $decide['way'] && is_array( $decide['refused'] ?? null ) ) {
			return self::refused_text(
				array(
					'refused' => $decide['refused'],
					'held'    => array(),
					'later'   => ! empty( $decide['later'] ),
					'decide'  => true,
				) + $row
			);
		}
		if ( 'refused' === $decide['way'] && array() !== (array) ( $decide['held'] ?? array() ) ) {
			return self::refused_text(
				array(
					'refused' => null,
					'held'    => (array) $decide['held'],
				)
			);
		}
		return self::look_again();
	}

	/**
	 * What the row of a piece changed on both sites offers (P2b of «Paaren»,
	 * H3; AB_MCP_Transfer::decision_of()): the open run of the piece; what
	 * its takeover wrote (the rows of the screen); why it has no button,
	 * with the way; or what the click changes on the live site (effect_html()),
	 * when the page there last changed and below it when on staging, where a
	 * checked date is there (never which is newer), sentence R (replaces_html()) and the
	 * button «Put the version from the copy live», never the main button, a click
	 * of the person (no run by itself). All text escaped.
	 *
	 * @param array      $row    The row.
	 * @param array      $decide Its decide.
	 * @param string     $report The report of the page.
	 * @param array|null $run    The open run of a piece of the person.
	 * @return string HTML, escaped.
	 */
	private static function decide_html( array $row, array $decide, $report, $run ) {
		if ( 'run' === $decide['way'] ) {
			return is_array( $run ) ? self::run_line( $run ) : '';
		}
		if ( 'result' === $decide['way'] ) {
			return self::result_html( (array) $decide['result'] );
		}
		if ( in_array( $decide['way'], array( 'again', 'refused' ), true ) ) {
			return '<p class="ab-direct__status">' . esc_html( self::decide_refused( $row, $decide ) ) . '</p>';
		}
		// Empty where the pair is unclear and the two sites hold the same by now: then no colon without a list.
		$items = self::effect_html( (array) $decide['effect'], (int) $row['n'] );
		$html  = '<p>' . esc_html( self::decide_lead( $row, '' !== $items ) ) . '</p>' . $items;
		if ( (int) ( $decide['live'] ?? 0 ) > 0 ) {
			/* translators: %s: date and time. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( __( 'Last changed on the live site: %s.', 'alphabridge-mcp' ), self::when( (int) $decide['live'] ) ) ) . '</p>';
		}
		// Below it the date of staging where staging gave a checked one («Datum»); neither says which version is newer.
		if ( (int) ( $decide['staging'] ?? 0 ) > 0 ) {
			/* translators: %s: date and time. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( __( 'Last changed on the copy: %s.', 'alphabridge-mcp' ), self::when( (int) $decide['staging'] ) ) ) . '</p>';
		}
		if ( is_array( $run ) ) {
			return $html . '<p class="ab-note">' . esc_html__( 'This waits until what was started before is finished.', 'alphabridge-mcp' ) . '</p>';
		}
		$n     = (int) $row['n'];
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_decide_' . $report . '_' . $n . '_staging', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_decide"><input type="hidden" name="report_id" value="' . esc_attr( $report ) . '"><input type="hidden" name="entry" value="' . esc_attr( (string) $n ) . '"><input type="hidden" name="choice" value="staging"><input type="hidden" name="state" value="' . esc_attr( (string) $decide['form'] ) . '">';
		// Never the main button (M2 of the Fable check 1 of «Paaren 2»): the row gives the dates, never which version is newer («Datum»).
		return $html . self::replaces_html( self::replaced_title( (array) $decide['effect'], $n ) ) . '<p><button class="ab-btn ab-btn--ghost">' . esc_html__( 'Put the version from the copy live', 'alphabridge-mcp' ) . '</button></p></form>';
	}

	/**
	 * What the row of a piece on both sites says first: whether «Put this
	 * state live» takes it as well (AB_MCP_Transfer_All::goes_along(), the
	 * one place that decides it; a page the click leaves has no form here,
	 * left_rows() of AB_MCP_Transfer), or only its button does, and that the
	 * list of what changes follows. Changed on both sites only where both
	 * sides are (B4 of the Behebung at the end of «Paaren»): an unclear pair
	 * says which differs, not where it was changed; one whose both sides
	 * changed all the same says so, and nothing of the click above.
	 *
	 * @param array $row    The row, its way form.
	 * @param bool  $listed Whether what changes on the live site follows.
	 * @return string Plain text.
	 */
	private static function decide_lead( array $row, $listed ) {
		$sides = (array) ( $row['sides'] ?? array() );
		$both  = 'changed' === ( $sides['staging'] ?? null ) && 'changed' === ( $sides['live'] ?? null );
		if ( AB_MCP_Transfer_All::goes_along( $row ) ) {
			return __( 'This was changed on the copy and on the live site.', 'alphabridge-mcp' ) . ' ' . __( 'Put this state live takes the version from the copy.', 'alphabridge-mcp' ) . ( $listed ? ' ' . __( 'This changes on the live site:', 'alphabridge-mcp' ) : '' );
		}
		if ( $both ) {
			return __( 'This was changed on the copy and on the live site.', 'alphabridge-mcp' ) . ' ' . __( 'It goes live only with the button here.', 'alphabridge-mcp' ) . ( $listed ? ' ' . __( 'This changes on the live site:', 'alphabridge-mcp' ) : '' );
		}
		return $listed
			? __( 'This is different on the copy and on the live site, and AlphaBridge cannot tell where it was changed. It goes live only with the button here.', 'alphabridge-mcp' ) . ' ' . __( 'This changes on the live site:', 'alphabridge-mcp' )
			: __( 'AlphaBridge cannot tell for sure whether this is the same on the copy and on the live site. If the copy has the right version, put it live.', 'alphabridge-mcp' );
	}

	/**
	 * Sentence R of «Paaren 2», before every button «Put the version from
	 * the copy live»: the click replaces the version on the live site, by the title
	 * of the page there where it differs from the one the row names (B1 of
	 * the Behebung at the end of «Paaren 2»), and how long the backup of the
	 * takeover keeps it, as the clean-up keeps it (decision 20): at least
	 * AB_MCP_Sync_Schema::kept_days() of AB_MCP_Protected_Store::backup_days(),
	 * the one source of the period AB_MCP_Sync_Schema::keep_until() stores at
	 * every close, qualified or not (Thomas 17.12.2026, W-R (b): 7 in Free,
	 * 30 in Pro, never a fixed number in the text). Where the days are not
	 * known (null), the close stores no period and the clean-up keeps the
	 * backup as long as the run is there, so the 7 days of kept_days( 0 )
	 * hold as well (B3, T2). No period the rules do not give.
	 *
	 * @param string $live The title of the page on the live site where it differs (replaced_title()), else ''.
	 * @return string HTML, escaped.
	 */
	private static function replaces_html( $live = '' ) {
		require_once __DIR__ . '/class-protected-store.php';
		$days = AB_MCP_Sync_Schema::kept_days( AB_MCP_Protected_Store::backup_days() );
		/* translators: %d: days the backup of the takeover is kept at least. */
		$kept = sprintf( _n( 'The old version is kept for at least %d day. Until then you can bring it back with Undo.', 'The old version is kept for at least %d days. Until then you can bring it back with Undo.', $days, 'alphabridge-mcp' ), $days );
		$replaces = '' === $live
			? __( 'The click replaces the version on the live site.', 'alphabridge-mcp' )
			/* translators: %s: the title of the page on the live site that the click replaces. */
			: sprintf( __( 'The click replaces the version on the live site, the page “%s”.', 'alphabridge-mcp' ), $live );
		return '<p class="ab-note">' . esc_html( $replaces . ' ' . $kept ) . '</p>';
	}

	/**
	 * The title of the page on the live site the click writes over, where it
	 * differs from the title of the staging version the row names (B1 of the
	 * Behebung at the end of «Paaren 2»: live «Impressum», staging «Kontakt»
	 * named only «Kontakt»); '' where both are the same, or the effect gives
	 * no title here (AB_MCP_Sync_Push::effect(), live_title).
	 *
	 * @param array $effect effect().
	 * @param int   $n      The entry of the piece.
	 * @return string
	 */
	private static function replaced_title( array $effect, $n ) {
		foreach ( (array) ( $effect['objects'] ?? array() ) as $one ) {
			$live = $one['live_title'] ?? null;
			if ( (int) $one['n'] === (int) $n && is_string( $live ) && '' !== trim( $live ) && $live !== (string) $one['name'] ) {
				return $live;
			}
		}
		return '';
	}

	/**
	 * What a takeover of the plan of the choice changes on the live site
	 * (AB_MCP_Sync_Push::effect()), in words: per object, the piece first,
	 * the others by name: the status, then what is removed (the featured
	 * image, the categories and tags it leaves), then the featured image it
	 * gets, where it is added, and how many further fields change or are
	 * removed; then each object it creates there by name (B1), the images
	 * whose files are replaced and what stays as it is on the live site.
	 * Names are text of the sites, escaped (N3).
	 *
	 * @param array $effect effect().
	 * @param int   $n      The entry of the piece.
	 * @return string HTML, escaped.
	 */
	private static function effect_html( array $effect, $n ) {
		$objects = (array) ( $effect['objects'] ?? array() );
		usort( $objects, static fn( $a, $b ) => ( (int) $b['n'] === (int) $n ) <=> ( (int) $a['n'] === (int) $n ) );
		$label = static function ( $status ) {
			$object = function_exists( 'get_post_status_object' ) ? get_post_status_object( (string) $status ) : null;
			return is_object( $object ) && isset( $object->label ) ? (string) $object->label : (string) $status;
		};
		$items = '';
		foreach ( $objects as $one ) {
			$lines   = array();
			$columns = (array) ( $one['columns'] ?? array() );
			if ( is_array( $columns['post_status'] ?? null ) ) {
				/* translators: 1: the status on the live site now, 2: the status it gets (Published, Draft, …). */
				$lines[] = sprintf( __( 'Status: %1$s becomes %2$s.', 'alphabridge-mcp' ), $label( $columns['post_status']['live'] ), $label( $columns['post_status']['staging'] ) );
			}
			$featured = is_array( $one['featured'] ?? null ) ? $one['featured'] : null;
			if ( null !== $featured && 'removed' === $featured['change'] ) {
				$lines[] = __( 'The featured image is removed.', 'alphabridge-mcp' );
			}
			if ( array() !== (array) ( $one['terms']['removed'] ?? array() ) ) {
				/* translators: %s: categories or tags, by name, separated by commas. */
				$lines[] = sprintf( __( 'Removed from: %s.', 'alphabridge-mcp' ), implode( ', ', array_unique( array_map( 'strval', (array) $one['terms']['removed'] ) ) ) );
			}
			if ( null !== $featured && 'removed' !== $featured['change'] ) {
				/* translators: %s: the name of the image file. */
				$lines[] = sprintf( __( 'The featured image becomes %s.', 'alphabridge-mcp' ), '' !== (string) $featured['file'] ? wp_basename( (string) $featured['file'] ) : (string) $featured['target'] );
			}
			if ( array() !== (array) ( $one['terms']['added'] ?? array() ) ) {
				/* translators: %s: categories or tags, by name, separated by commas. */
				$lines[] = sprintf( __( 'Added to: %s.', 'alphabridge-mcp' ), implode( ', ', array_unique( array_map( 'strval', (array) $one['terms']['added'] ) ) ) );
			}
			$change = (int) ( $one['fields']['change'] ?? 0 ) + count( array_diff_key( $columns, array( 'post_status' => true ) ) );
			if ( $change > 0 ) {
				/* translators: %d: how many. */
				$lines[] = sprintf( _n( '%d more detail changes.', '%d more details change.', $change, 'alphabridge-mcp' ), $change );
			}
			$gone = (int) ( $one['fields']['gone'] ?? 0 );
			if ( $gone > 0 ) {
				/* translators: %d: how many. */
				$lines[] = sprintf( _n( '%d detail is removed.', '%d details are removed.', $gone, 'alphabridge-mcp' ), $gone );
			}
			if ( array() !== $lines ) {
				$items .= '<p class="ab-note">' . ( (int) $one['n'] === (int) $n ? '' : '<strong>' . esc_html( (string) $one['name'] ) . '</strong> ' ) . esc_html( implode( ' ', $lines ) ) . '</p>';
			}
		}
		// Each object the click creates on the live site, by name (B1 of the Behebung at the end of «Paaren»).
		$images = array();
		$others = array();
		foreach ( (array) ( $effect['adds'] ?? array() ) as $one ) {
			if ( 'attachment' === (string) ( $one['kind'] ?? '' ) ) {
				$images[] = (string) $one['name'];
			} else {
				$others[] = '"' . (string) $one['name'] . '"';
			}
		}
		if ( array() !== $images ) {
			/* translators: %s: the image, or the images separated by commas, by name. */
			$items .= '<p class="ab-note">' . esc_html( sprintf( _n( 'Also adds the image "%s" to the live site.', 'Also adds the images %s to the live site.', count( $images ), 'alphabridge-mcp' ), implode( ', ', $images ) ) ) . '</p>';
		}
		if ( array() !== $others ) {
			/* translators: %s: the categories, tags or patterns, each by name in quotation marks, separated by commas. */
			$items .= '<p class="ab-note">' . esc_html( sprintf( __( 'Also adds %s to the live site.', 'alphabridge-mcp' ), implode( ', ', $others ) ) ) . '</p>';
		}
		// Not where only sizes of it are (way retires), as choose() of AB_MCP_Transfer_All counts them.
		if ( in_array( 'replaces', array_column( (array) ( $effect['images'] ?? array() ), 'way' ), true ) ) {
			$items .= '<p class="ab-note">' . esc_html__( 'The image file on the live site is replaced. The old one is kept in the backup.', 'alphabridge-mcp' ) . '</p>';
		}
		$stays = array_unique( array_map( static fn( $one ) => (string) $one['name'], (array) ( $effect['out'] ?? array() ) ) );
		if ( array() !== $stays ) {
			/* translators: %s: the places of the page that stay as they are on the live site (category, featured image), separated by commas. */
			$items .= '<p class="ab-note">' . esc_html( sprintf( __( 'Stays as it is on the live site: %s.', 'alphabridge-mcp' ), implode( ', ', $stays ) ) ) . '</p>';
		}
		return $items;
	}

	/**
	 * One piece in its row: its name (its title on the staging site, else
	 * its name in the report), its kind in words, changed or new; then one
	 * of: the open run of this piece with its progress, «Go on» and «Abort»;
	 * the form «Put live» with what the click does (goes_html()), resting
	 * while another piece is taken over; the reason it does not go with the
	 * way (refused_html()).
	 *
	 * @param array      $piece AB_MCP_Transfer::piece_shown(), with its way.
	 * @param array|null $run   The open run of a piece of the person.
	 * @param string[]   $notes The notes of the fetching.
	 * @return string HTML, escaped.
	 */
	private static function piece_row( array $piece, $run, array $notes ) {
		list( $type, $name ) = self::piece_name( $piece );
		$html  = '<li class="ab-staging-transfer__piece" data-entry="' . esc_attr( (string) (int) $piece['n'] ) . '"><p><strong>' . esc_html( $name ) . '</strong> <span class="ab-note">' . esc_html( $type . ' · ' . ( 'create' === $piece['action'] ? _x( 'new', 'a piece on staging', 'alphabridge-mcp' ) : _x( 'changed', 'a piece on staging', 'alphabridge-mcp' ) ) ) . '</span></p>';
		if ( is_array( $run ) && (int) $run['entry'] === (int) $piece['n'] && (string) $run['report_id'] === (string) $piece['report_id'] ) {
			return $html . self::run_line( $run ) . '</li>';
		}
		if ( is_array( $piece['result'] ?? null ) && ! is_array( $piece['refused']['why'] ?? null ) ) {
			return $html . self::result_html( $piece['result'] ) . '</li>';
		}
		if ( null === $piece['form'] ) {
			return $html . '<p class="ab-direct__status">' . esc_html( self::refused_text( $piece ) ) . '</p></li>';
		}
		$html .= self::goes_html( $piece, $notes );
		if ( is_array( $run ) ) {
			return $html . '<p class="ab-note">' . esc_html__( 'This waits until what was started before is finished.', 'alphabridge-mcp' ) . '</p></li>';
		}
		$report = (string) ( $piece['report_id'] ?? '' );
		$html  .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_take_' . $report . '_' . (int) $piece['n'], '_wpnonce', true, false );
		$html  .= '<input type="hidden" name="action" value="ab_mcp_transfer_take"><input type="hidden" name="report_id" value="' . esc_attr( $report ) . '"><input type="hidden" name="entry" value="' . esc_attr( (string) (int) $piece['n'] ) . '"><input type="hidden" name="state" value="' . esc_attr( (string) $piece['form'] ) . '">';
		return $html . '<p><button class="ab-btn">' . esc_html__( 'Put live', 'alphabridge-mcp' ) . '</button></p></form></li>';
	}

	/**
	 * The title of a post of this site, for whoever may read it.
	 *
	 * @param int    $live Its number here, 0 for none.
	 * @param string $else What it is called where there is no title to show.
	 * @return string
	 */
	private static function title_here( $live, $else ) {
		$post = $live > 0 ? get_post( $live ) : null;
		// Some plugins register a type whose right to read nobody has.
		$may = $post instanceof WP_Post && ( current_user_can( 'read_post', $live ) || current_user_can( 'edit_post', $live ) );
		return $may && '' !== (string) $post->post_title ? (string) $post->post_title : (string) $else;
	}

	/**
	 * A piece by its kind in words (Page, Post, Image) and its name: its
	 * title on the staging site, else its name in the report.
	 *
	 * @param array $piece The piece.
	 * @return string[] Kind, name.
	 */
	private static function piece_name( array $piece ) {
		$type = 'attachment' === $piece['kind'] ? _x( 'Image', 'kind of a piece', 'alphabridge-mcp' ) : ( 'page' === $piece['subtype'] ? _x( 'Page', 'kind of a piece', 'alphabridge-mcp' ) : _x( 'Post', 'kind of a piece', 'alphabridge-mcp' ) );
		return array( $type, '' !== (string) ( $piece['title'] ?? '' ) ? (string) $piece['title'] : (string) AB_MCP_Sync_Single::label( '' !== $piece['subtype'] ? $piece['subtype'] : $piece['kind'], (array) $piece['identity'] ) );
	}

	/**
	 * The short message above the list after a form of a piece (xiv of the
	 * order of the screen): the run the page names after the click (its
	 * address, run) is the takeover of a piece of the list: taken over with
	 * the way to it on the live site, taken back wholly or partly, else
	 * stopped or going on, each with the way in its row, as its result
	 * says (Behebung L7); where a rule of the piece itself holds it, that
	 * reason (AB_MCP_Transfer_Held::text()). A refusal and any other outcome as it is
	 * (outcome_html(); Behebung L5).
	 *
	 * @param array $view AB_MCP_Transfer::view().
	 * @param array $in   The entrance.
	 * @return string HTML, escaped.
	 */
	private static function said_html( array $view, array $in ) {
		if ( null !== $view['outcome'] && ! $view['outcome']['ok'] ) {
			// A refusal stands as it is, with its reason and way (Behebung L5).
			return self::outcome_html( $view );
		}
		$run   = is_array( $view['run'] ?? null ) ? $view['run']['run'] : null;
		$piece = null;
		foreach ( null !== $view['outcome'] && is_array( $run ) && is_array( $in['report'] ) && (string) ( $run['plan']['report_id'] ?? '' ) === (string) $in['report']['report_id'] ? $in['pieces'] : array() as $one ) {
			$piece = (int) $one['n'] === (int) ( $run['plan']['selection']['single_item'] ?? 0 ) ? $one : $piece;
		}
		if ( null === $piece ) {
			// The answer «goes on» of the run that goes on by itself: its line says how far.
			return is_array( $run ) && ! empty( $in['run']['auto'] ) && (int) $in['run']['run_id'] === (int) $run['run_id'] ? '' : self::outcome_html( $view );
		}
		list( $type, $name ) = self::piece_name( $piece );
		$result              = is_array( $piece['result'] ) ? $piece['result'] : null;
		if ( null !== $result && is_array( $piece['refused']['why'] ?? null ) ) {
			// A rule of the piece itself holds it: the reason, not that the takeover stopped; its name where the sentence has none.
			$why  = self::refused_text( $piece );
			$text = ( false === strpos( $why, (string) $name ) ? '<strong>' . esc_html( $name ) . '</strong> ' : '' ) . esc_html( $why );
		} elseif ( null !== $result && 'done' === $result['state'] ) {
			/* translators: 1: the kind of the piece (Page, Post, Image), 2: its name. */
			$text = esc_html( sprintf( __( '%1$s %2$s is on the live site now.', 'alphabridge-mcp' ), $type, $name ) ) . ( null !== $result['link'] ? ' <a href="' . esc_url( $result['link'] ) . '">' . esc_html__( 'See it on the live site', 'alphabridge-mcp' ) . '</a>' : '' );
		} elseif ( null !== $result && in_array( $result['state'], array( 'back', 'partly' ), true ) ) {
			// It follows the result (Behebung L7).
			/* translators: 1: the kind of the piece (Page, Post, Image), 2: its name. */
			$text = esc_html( sprintf( __( '%1$s %2$s: its row below says what was undone and what stayed.', 'alphabridge-mcp' ), $type, $name ) );
		} elseif ( null !== $result && 'unread' === $result['state'] ) {
			$text = '<strong>' . esc_html( $name ) . '</strong> ' . esc_html( self::unread_text() );
		} elseif ( null !== $result ) {
			/* translators: 1: the kind of the piece (Page, Post, Image), 2: its name. */
			$text = esc_html( sprintf( __( '%1$s %2$s could not be put live completely. Its row below says what to do.', 'alphabridge-mcp' ), $type, $name ) );
		} else {
			$text = esc_html(
				empty( $in['run']['auto'] )
					/* translators: 1: the kind of the piece (Page, Post, Image), 2: its name. */
					? sprintf( __( '%1$s %2$s is not finished yet. Click Go on in its row below.', 'alphabridge-mcp' ), $type, $name )
					/* translators: 1: the kind of the piece (Page, Post, Image), 2: its name. */
					: sprintf( __( '%1$s %2$s is going live. Its row below shows how far it is.', 'alphabridge-mcp' ), $type, $name )
			);
		}
		return '<div class="notice inline notice-' . ( null !== $result && 'done' === $result['state'] ? 'success' : 'warning' ) . ' ab-staging-transfer__outcome"><p>' . $text . '</p></div>';
	}

	/**
	 * That a piece went live and its result cannot be read now, above the
	 * list (said_html()) and in its row (result_html()).
	 *
	 * @return string Plain text.
	 */
	private static function unread_text() {
		return __( 'This was put live before, but the details cannot be read at the moment. Look at it on the live site.', 'alphabridge-mcp' );
	}

	/**
	 * What a closed takeover of a piece left on the live site (the result,
	 * AB_MCP_Transfer::result_of()), in its row: taken over with the way to
	 * it, what came along and what stays as it is, by name; stopped with
	 * what it wrote (also where its pair could not be noted, Behebung L3)
	 * and the way; taken back, wholly or partly (also only in part, L4),
	 * with what stays as a rest and the way to put it live again; «Undo»
	 * with what it takes back (L11) while the backups of its run are
	 * kept. No second form.
	 *
	 * @param array $result The result.
	 * @return string HTML, escaped.
	 */
	private static function result_html( array $result ) {
		if ( 'unread' === $result['state'] ) {
			return '<p class="ab-direct__status">' . esc_html( self::unread_text() ) . '</p>';
		}
		$lines = array();
		if ( 'done' === $result['state'] ) {
			/* translators: %s: the page or post it went with, by name. */
			$lines[] = null === ( $result['along'] ?? null ) ? __( 'Put live.', 'alphabridge-mcp' ) : sprintf( __( 'Put live together with %s.', 'alphabridge-mcp' ), $result['along'] );
		} elseif ( 'closed' === $result['state'] ) {
			if ( array() !== $result['written'] ) {
				/* translators: %s: what it wrote, by name, separated by commas. */
				$lines[] = sprintf( __( 'This stopped before the end. What is already on the live site stays there: %s.', 'alphabridge-mcp' ), implode( ', ', $result['written'] ) );
			} else {
				// Never «wrote nothing» where a rest of it is on the live site (Behebung L3), or where nobody knows whether a step wrote.
				$lines[] = array() === $result['rest'] && empty( $result['unsure'] ) ? __( 'This stopped before the end. Nothing changed on the live site.', 'alphabridge-mcp' ) : __( 'This stopped before the end.', 'alphabridge-mcp' );
			}
		} elseif ( 'back' === $result['state'] && empty( $result['own_rest'] ) ) {
			$lines[] = __( 'Undone.', 'alphabridge-mcp' );
		} elseif ( array() !== $result['back'] && array() !== $result['written'] ) {
			/* translators: 1: what is taken back, 2: what stays as taken over, each by name, separated by commas. */
			$lines[] = sprintf( __( 'Undone in part: %1$s is as before, %2$s stays live.', 'alphabridge-mcp' ), implode( ', ', $result['back'] ), implode( ', ', $result['written'] ) );
		} elseif ( array() !== $result['written'] ) {
			/* translators: %s: what stays as taken over, by name, separated by commas. */
			$lines[] = sprintf( __( '%s stays live.', 'alphabridge-mcp' ), implode( ', ', $result['written'] ) );
		}
		if ( array() !== ( $result['part'] ?? array() ) ) {
			// Never «Put live.» where a part went back (Behebung L4).
			/* translators: %s: what went back only in part, by name, separated by commas. */
			$lines[] = sprintf( __( '%s could only be undone in part: what was changed on the live site since then stays. Look at it there.', 'alphabridge-mcp' ), implode( ', ', $result['part'] ) );
		}
		if ( array() !== ( $result['unclear'] ?? array() ) ) {
			/* translators: %s: what is on the live site without its pair, by name, separated by commas. */
			$lines[] = sprintf( __( '%s is on the live site, but AlphaBridge could not link it to the copy. Later changes to it may stay on the copy. Your AI assistant can link the two.', 'alphabridge-mcp' ), implode( ', ', $result['unclear'] ) );
		}
		if ( array() !== ( $result['differs'] ?? array() ) ) {
			// Written over a pair, then read back otherwise (a filter): not a pair that failed (Behebung K4).
			/* translators: %s: what is on the live site other than planned, by name, separated by commas. */
			$lines[] = sprintf( __( '%s is on the live site, but not exactly as on the copy. Open it there and check it.', 'alphabridge-mcp' ), implode( ', ', $result['differs'] ) );
		}
		if ( 'done' === $result['state'] && array() !== $result['with'] ) {
			/* translators: %s: what came along with the piece, by name, separated by commas. */
			$lines[] = sprintf( __( 'New on the live site with it: %s.', 'alphabridge-mcp' ), implode( ', ', $result['with'] ) );
		}
		if ( array() !== $result['stays'] && in_array( $result['state'], array( 'done', 'closed' ), true ) ) {
			/* translators: %s: the places of the page that stay as they are on the live site (category, featured image), separated by commas. */
			$lines[] = sprintf( __( 'Stays as it is on the live site: %s.', 'alphabridge-mcp' ), implode( ', ', array_unique( array_map( array( __CLASS__, 'place' ), $result['stays'] ) ) ) );
		}
		if ( 'attachment' === ( $result['own_rest'] ?? '' ) && count( $result['rest'] ) === (int) ( $result['images'] ?? 0 ) ) {
			// The object of the row itself stays (a new image), as every rest
			// of its run: never «Fetch» as its way (N5); a page or post that
			// stays is said by its name, never as an image (Beh-A A3).
			$lines[] = self::rest_text( count( $result['rest'] ) );
		} elseif ( array() !== $result['rest'] ) {
			/* translators: %s: the objects that stay on the live site as a rest, by name, separated by commas. */
			$lines[] = sprintf( __( 'New on the live site and still there: %s. Before you delete it, check whether you still need it.', 'alphabridge-mcp' ), implode( ', ', $result['rest'] ) );
		}
		if ( 'done' !== $result['state'] && empty( $result['own_rest'] ) ) {
			$lines[] = __( 'To put it live again, click Put this state live above.', 'alphabridge-mcp' );
		}
		$links = null !== $result['link'] && 'back' !== $result['state'] ? array( '<a href="' . esc_url( $result['link'] ) . '">' . esc_html__( 'See it on the live site', 'alphabridge-mcp' ) . '</a>' ) : array();
		if ( $result['way_back'] ) {
			// What its button takes back, one pair, and what stays: the
			// images it made new (Behebung L11, K4).
			/* translators: %s: what the takeover wrote, by name, separated by commas. */
			$each = sprintf( __( 'With Undo you take back each of these on its own: %s. New images stay on the live site.', 'alphabridge-mcp' ), implode( ', ', $result['written'] ) );
			// Not where a step ended halfway: what it wrote is in no name here, its button is in the details.
			$lines   = empty( $result['unsure'] ) ? array_merge( $lines, array( $each ) ) : $lines;
			$links[] = '<a href="' . esc_url( self::url( array( 'run' => (int) $result['run_id'] ), AB_MCP_Transfer::ANCHOR_RUN ) ) . '">' . esc_html( _x( 'Undo', 'button that takes a put-live back', 'alphabridge-mcp' ) ) . '</a>';
		}
		return '<p class="ab-direct__status">' . esc_html( implode( ' ', $lines ) ) . '</p>' . ( array() === $links ? '' : '<p>' . implode( ' · ', $links ) . '</p>' );
	}

	/**
	 * What the click on «Put live» does, from the plan the click checks
	 * (AB_MCP_Transfer::plan_shown(); the report where there is none): the
	 * status the page takes on the live site, what goes with it counted by
	 * kind, what stays as it is on the live site by name, an image whose
	 * file did not come along with the notes of the fetching, and a file of
	 * this site that is written over.
	 *
	 * @param array    $piece The piece.
	 * @param string[] $notes The notes of the fetching.
	 * @return string HTML, escaped.
	 */
	private static function goes_html( array $piece, array $notes ) {
		$plan   = is_array( $piece['plan'] ?? null ) ? $piece['plan'] : array(
			'with'     => (array) $piece['with'],
			'out'      => (array) $piece['out'],
			'replaces' => false,
			'retires'  => false,
		);
		$lines  = array();
		$status = (string) ( $piece['status'] ?? '' );
		if ( 'publish' === $status ) {
			$lines[] = __( 'Your visitors see it at once.', 'alphabridge-mcp' );
		} elseif ( '' !== $status && 'attachment' !== $piece['kind'] ) {
			$object = function_exists( 'get_post_status_object' ) ? get_post_status_object( $status ) : null;
			/* translators: %s: the status of the page on the staging site, as WordPress names it (Draft, Pending, Private, Scheduled). */
			$lines[] = sprintf( __( 'It goes to the live site as it is on the copy: %s.', 'alphabridge-mcp' ), is_object( $object ) && isset( $object->label ) ? (string) $object->label : $status );
		}
		$counts = array();
		foreach ( $plan['with'] as $one ) {
			$group            = 'attachment' === $one['kind'] ? 'image' : ( 'term' === $one['kind'] && in_array( $one['subtype'] ?? '', array( 'category', 'post_tag' ), true ) ? $one['subtype'] : 'other' );
			$counts[ $group ] = ( $counts[ $group ] ?? 0 ) + 1;
		}
		$with = array();
		foreach ( $counts as $group => $count ) {
			/* translators: %d: how many. */
			$with[] = sprintf( 'image' === $group ? _n( '%d image', '%d images', $count, 'alphabridge-mcp' ) : ( 'category' === $group ? _n( '%d category', '%d categories', $count, 'alphabridge-mcp' ) : ( 'post_tag' === $group ? _n( '%d tag', '%d tags', $count, 'alphabridge-mcp' ) : _n( '%d other item', '%d other items', $count, 'alphabridge-mcp' ) ) ), $count );
		}
		if ( array() !== $with ) {
			/* translators: %s: what goes with the page, counted by kind (2 images, 1 category), separated by commas. */
			$lines[] = sprintf( __( 'With %s.', 'alphabridge-mcp' ), implode( ', ', $with ) );
		}
		$stays = array();
		$files = array();
		foreach ( $plan['out'] as $site ) {
			if ( 'file' === ( $site['case'] ?? null ) ) {
				// Its name is «kind path» (AB_MCP_Sync_Push::piece_media()): the person knows the file by its name.
				$files[] = wp_basename( (string) preg_replace( '/^\S+ /', '', (string) ( $site['name'] ?? $site['id'] ) ) );
			} else {
				$stays[] = self::place( (array) $site );
			}
		}
		if ( array() !== $stays ) {
			/* translators: %s: the places of the page that stay as they are on the live site (category, featured image), separated by commas. */
			$lines[] = sprintf( __( 'Stays as it is on the live site: %s.', 'alphabridge-mcp' ), implode( ', ', array_unique( $stays ) ) );
		}
		if ( array() !== $files ) {
			/* translators: %s: the image files, each by its name, separated by commas. */
			$lines[] = trim( sprintf( __( 'The image file %s did not come along; it stays as it is on the live site.', 'alphabridge-mcp' ), implode( ', ', $files ) ) . ' ' . implode( ' ', $notes ) );
		}
		if ( $plan['replaces'] ) {
			$lines[] = __( 'The image file on the live site is replaced. The old one is kept in the backup.', 'alphabridge-mcp' );
		}
		return array() === $lines ? '' : '<p class="ab-note">' . esc_html( implode( ' ', $lines ) ) . '</p>';
	}

	/**
	 * A place of a piece in words: its name where the report names it, the
	 * featured image, the taxonomy of a term by its name here, also for the
	 * field of a plugin that names one of its terms, else the place
	 * as the report names it.
	 *
	 * @param array $site The place (at, name).
	 * @return string
	 */
	private static function place( array $site ) {
		if ( isset( $site['name'] ) && is_string( $site['name'] ) && '' !== $site['name'] ) {
			return $site['name'];
		}
		$at = (string) ( $site['at'] ?? '' );
		if ( 'meta:_thumbnail_id' === $at ) {
			return __( 'featured image', 'alphabridge-mcp' );
		}
		if ( 'post_parent' === $at ) {
			return __( 'the page it belongs to', 'alphabridge-mcp' );
		}
		$of = 0 === strpos( $at, 'meta:' ) ? AB_MCP_Sync_Field_Refs::target( substr( $at, 5 ) ) : null;
		$at = 'term' === ( $of['space'] ?? null ) ? 'term:' . $of['type'] : $at;
		$taxonomy = 0 === strpos( $at, 'term:' ) && function_exists( 'get_taxonomy' ) ? get_taxonomy( substr( $at, 5 ) ) : false;
		return is_object( $taxonomy ) && isset( $taxonomy->labels->singular_name ) ? (string) $taxonomy->labels->singular_name : ( 0 === strpos( $at, 'term:' ) ? substr( $at, 5 ) : $at );
	}

	/**
	 * Why a piece has no form, in a sentence for a person with the way: a
	 * rule of its own, or an image it names that stays (refused.why,
	 * AB_MCP_Transfer_Held::text()); its
	 * contents not fetched or changed since (look_again(); a row on both
	 * sites past the first ones, decide: it waits
	 * until the rows above are decided, B2 of the Behebung at the end of
	 * «Paaren 2»); an image offered on its own without
	 * its file, by name (L6); an image of it without its file; what it
	 * needs first, by name (an image deleted on this site: replace it or take
	 * it out on the copy; new on both sites: pair it first, L9; a page,
	 * post or image of this list: that goes live first, or, where that waits
	 * for this one in turn, the way out at one of the two; an image whose pair is unclear:
	 * decide it first, in its row under «Different on the copy and on the live
	 * site», then fetch again, M4 of «Paaren»; anything else: by hand); a lock; any other refusal of its
	 * plan.
	 *
	 * @param array $piece The piece.
	 * @return string
	 */
	private static function refused_text( array $piece ) {
		$refused = $piece['refused'];
		if ( is_array( $refused['why'] ?? null ) ) {
			// The contents of one the report locks are not here: its title on this site, else its address, as the list beside it calls it.
			$name = isset( $refused['live'] ) && is_string( $piece['identity']['post_name'] ?? null ) ? self::title_here( $refused['live'], $piece['identity']['post_name'] ) : self::piece_name( $piece )[1];
			return AB_MCP_Transfer_Held::text( $refused['why'], $name, 'create' === ( $piece['action'] ?? null ) );
		}
		if ( is_array( $refused ) && null !== ( $refused['way'] ?? null ) ) {
			// A row on both sites after the first CHOSEN (B2 of the Behebung at the end of «Paaren 2»): it waits for a decision above and a new fetch (T1), never a hint to write over the live versions there.
			return ! empty( $piece['later'] ) && ! empty( $piece['decide'] )
				? __( 'This gets its button once you have decided the ones above and clicked Put this state live again.', 'alphabridge-mcp' )
				: self::look_again();
		}
		if ( is_array( $refused ) && is_string( $refused['file'] ?? null ) ) {
			/* translators: %s: the name of the image file. */
			return sprintf( __( 'The file %s of this image did not come along, so the image cannot go live yet. If all its sizes together have more than 48 MB, put a smaller version on the copy; otherwise check there that the image opens. Then click Put this state live again.', 'alphabridge-mcp' ), $refused['file'] );
		}
		if ( is_array( $refused ) && ! empty( $refused['image'] ) ) {
			return __( 'An image of this page did not come along, so the page cannot go live yet. If all sizes of the image together have more than 48 MB, put a smaller version on the copy; otherwise check there that it opens. Then click Put this state live again.', 'alphabridge-mcp' );
		}
		if ( is_array( $refused ) ) {
			return self::look_again();
		}
		$names   = array();
		$pair    = array();
		$unclear = array();
		$gone    = array();
		$pieces  = true;
		$listed  = true;
		foreach ( (array) $piece['held'] as $site ) {
			$names[] = self::held_word( (array) $site );
			$pieces  = $pieces && in_array( $site['kind'] ?? '', array( 'post', 'attachment' ), true );
			$listed  = $listed && ! empty( $site['listed'] );
			if ( 4 === ( $site['case'] ?? null ) && 'attachment' === ( $site['kind'] ?? null ) ) {
				$gone[] = self::held_word( (array) $site );
			}
			// New on both sites without a pair (case 7): no button takes it over (Behebung L9).
			$pair = 7 === ( $site['case'] ?? null ) ? array_merge( $pair, array( self::held_word( (array) $site ) ) ) : $pair;
			// An image whose pair is unclear (case 1) has its row with the button (M4 of «Paaren»).
			$unclear = 1 === ( $site['case'] ?? null ) && 'attachment' === ( $site['kind'] ?? null ) ? array_merge( $unclear, array( self::held_name( (array) $site ) ) ) : $unclear;
		}
		if ( array() !== $gone ) {
			// Deleted on this site: no row takes it over, and nothing else helps before it (case 4).
			$gone = array_values( array_unique( $gone ) );
			/* translators: %s: the image, or the images separated by commas, by kind and name, e.g. image “team.jpg”. */
			return sprintf( _n( 'Deleted on the live site but still used on the copy: %s. On the copy, replace it or take it out, then click Put this state live again.', 'Deleted on the live site but still used on the copy: %s. On the copy, replace them or take them out, then click Put this state live again.', count( $gone ), 'alphabridge-mcp' ), implode( ', ', $gone ) );
		}
		if ( array() !== $pair ) {
			// By name in the row itself: one with the proposal equal is only
			// counted under «Different on the copy and on the live site», never listed (Behebung K3).
			/* translators: %s: what it needs first, by kind and name, separated by commas, e.g. image “team.jpg”. */
			return sprintf( __( 'This needs %s, which is on the copy and on the live site, and AlphaBridge cannot tell whether the two belong together. Make your change directly on the live site, or let your AI assistant link the two and then click Put this state live again.', 'alphabridge-mcp' ), implode( ', ', array_unique( $pair ) ) );
		}
		if ( array() !== $unclear ) {
			// A decision leaves the stored report as it is: the page waits until
			// fetching again, so the row names both steps (M4 of «Paaren»).
			$unclear = array_values( array_unique( $unclear ) );
			/* translators: %s: the image, or the images separated by commas, by name as this list shows it. */
			return sprintf( _n( 'First decide about the image “%s”: its row under “Different on the copy and on the live site” has a button. Then click Put this state live again.', 'First decide about the images %s: their rows under “Different on the copy and on the live site” have a button. Then click Put this state live again.', count( $unclear ), 'alphabridge-mcp' ), implode( ', ', $unclear ) );
		}
		if ( array() === $names || ( $pieces && ! $listed ) ) {
			// What it needs first is in no row (AB_MCP_Transfer::listed()): none to send the person to.
			return AB_MCP_Transfer_Held::text();
		}
		if ( isset( $piece['mutual'] ) ) {
			// Each needs the other first (AB_MCP_Transfer::mutual()): the way stands at one of the two.
			return sprintf(
				$piece['mutual']['way']
					/* translators: %1$s: the name of the other page. */
					? __( 'This page and “%1$s” are both new and point to each other, so neither can go live first. On the copy, take every link to “%1$s” out of this page, then click Put this state live. After that, put the links back in and click once more.', 'alphabridge-mcp' )
					/* translators: %1$s: the name of the other page. */
					: __( 'This page waits for “%1$s”. What to do is written there.', 'alphabridge-mcp' ),
				$piece['mutual']['name']
			);
		}
		$names = array_values( array_unique( $names ) );
		return $pieces
			/* translators: %s: the pages, posts or images it needs first, by kind and name, separated by commas, e.g. page “Team”. */
			? sprintf( _n( 'This waits for %s, which has to go live first. Once that is done, click Put this state live again.', 'This waits for %s, which have to go live first. Once that is done, click Put this state live again.', count( $names ), 'alphabridge-mcp' ), implode( ', ', $names ) )
			/* translators: %s: what it needs first, by kind and name, separated by commas, e.g. category “News”. */
			: sprintf( __( 'This needs %s, which the click does not put live. If it is not on the live site yet, create it there yourself. Then click Put this state live again.', 'alphabridge-mcp' ), implode( ', ', $names ) );
	}

	/**
	 * What holds a piece back as a change by its name (change_word()): as the
	 * list names it (AB_MCP_Transfer::listed(), named), else by the name the
	 * report gives it, which is «type name» (AB_MCP_Sync_Single::label());
	 * the place in words (place()) where it is no object of its own.
	 *
	 * @param array $site The place that holds it back.
	 * @return array As change_word() takes it.
	 */
	private static function held_as( array $site ) {
		return is_array( $site['named'] ?? null ) ? $site['named'] : array(
			'kind'    => (string) ( $site['kind'] ?? '' ),
			'subtype' => (string) ( $site['subtype'] ?? '' ),
			'live'    => '0',
			'ref'     => (string) ( $site['id'] ?? '' ),
			'name'    => (string) preg_replace( '/^\S+ /', '', (string) ( $site['name'] ?? '' ) ),
		);
	}

	/**
	 * What holds a piece back, by kind and name (held_as()).
	 *
	 * @param array $site The place that holds it back.
	 * @return string Plain text.
	 */
	private static function held_word( array $site ) {
		$word = isset( $site['kind'] ) ? self::change_word( self::held_as( $site ) ) : '';
		return '' !== $word ? $word : self::place( $site );
	}

	/**
	 * An image that holds a piece back by its name alone, for a sentence that
	 * says «image» itself: its title here, else its file (change_word()).
	 *
	 * @param array $site The place that holds it back.
	 * @return string Plain text.
	 */
	private static function held_name( array $site ) {
		$one  = self::held_as( $site );
		$name = self::title_here( (int) $one['live'], wp_basename( (string) $one['name'] ) );
		return '' !== $name ? $name : '#' . (string) $one['ref'];
	}

	/**
	 * What the click brings anew: the contents of a piece are not on this
	 * site, or no longer as the page compared them. «Put this state live»
	 * fetches the state of the copy first.
	 *
	 * @return string Plain text.
	 */
	public static function look_again() {
		return __( 'AlphaBridge has to look at the copy again before this can go live. Click Put this state live above.', 'alphabridge-mcp' );
	}

	/**
	 * The open run of a piece of the person: its progress with «Go on»
	 * and «Abort» (the forms of the list of the runs, the
	 * same nonces), «Go on» with the mark where it goes on by itself
	 * (run_auto()); after a step that failed or is begun where it stopped,
	 * with the finding of the journal; or, interrupted, the way to «Close
	 * as checked»; '' for none.
	 *
	 * @param array|null $run AB_MCP_Transfer::progress(), with run_auto().
	 * @return string HTML, escaped.
	 */
	private static function run_line( $run ) {
		if ( ! is_array( $run ) ) {
			return '';
		}
		if ( 'open' !== $run['state'] ) {
			return '<p class="ab-direct__status">' . esc_html__( 'This was interrupted. What to do is written at the top of this section.', 'alphabridge-mcp' ) . '</p>';
		}
		$id    = (int) $run['run_id'];
		$auto  = ! empty( $run['auto'] );
		/* translators: 1: how far it is, 2: how much there is. */
		$rest  = sprintf( __( 'Stopped at %1$d of %2$d. Click Go on to continue.', 'alphabridge-mcp' ), (int) $run['done'], (int) $run['steps'] );
		/* translators: 1: changes put live so far, 2: changes of the question. */
		$said  = empty( $run['halt'] ) ? sprintf( __( 'Putting live… %1$d of %2$d', 'alphabridge-mcp' ), (int) $run['done'], (int) $run['steps'] ) : $rest;
		// The journal could not be read: where it stands is not known (Behebung S3).
		$said  = empty( $run['unknown'] ) ? $said : __( 'How far this is cannot be read at the moment. Reload this page in a minute, or click Go on.', 'alphabridge-mcp' );
		$html  = '<p class="ab-direct__status">' . esc_html( $said ) . '</p>';
		// A step that failed: its finding from the journal of the run.
		$html .= ! empty( $run['halt'] ) && null !== ( $run['error'] ?? null ) ? '<p class="ab-note">' . esc_html( (string) $run['error'] ) . '</p>' : '';
		$html .= '<div class="ab-staging-transfer__run-forms"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-ab-auto-key="' . esc_attr( 'run' . self::auto_key( 'run|' . $id ) ) . '"' . ( $auto ? self::auto_attrs( 'run' . $id . ':' . (int) $run['done'] . ':' . (int) $run['steps'] . ':' . $run['state'], self::AUTO_FRESH - ( time() - (int) ( $run['moved'] ?? 0 ) ), false ) : '' ) . '>' . wp_nonce_field( 'ab_mcp_transfer_go_on_' . $id, '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_go_on"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '"><button class="ab-btn" value="go_on">' . esc_html__( 'Go on', 'alphabridge-mcp' ) . '</button>' . ( $auto ? self::auto_line( $rest ) : '' ) . '</form> ';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_abort_' . $id, '_wpnonce', true, false );
		return $html . '<input type="hidden" name="action" value="ab_mcp_transfer_abort"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '"><button class="ab-btn ab-btn--ghost">' . esc_html__( 'Abort', 'alphabridge-mcp' ) . '</button></form></div>';
	}

	/**
	 * The line above the card while a run is interrupted (decision 18: the
	 * page shows it first), with the way to its journal; '' otherwise.
	 *
	 * @param array|null $open The run that is not closed, settled.
	 * @return string HTML, escaped.
	 */
	public static function interrupted_line( $open ) {
		if ( ! is_array( $open ) || 'interrupted' !== $open['state'] ) {
			return '';
		}
		/* translators: %d: run number. */
		$line = sprintf( __( 'Something was interrupted on this site (no. %d). Nothing more goes live until you have checked it.', 'alphabridge-mcp' ), (int) $open['run_id'] );
		return '<div class="notice notice-warning inline ab-staging-transfer__alert"><p>' . esc_html( $line ) . ' <a href="' . esc_url( self::url( array(), AB_MCP_Transfer::ANCHOR ) ) . '">' . esc_html__( 'Check it now', 'alphabridge-mcp' ) . '</a></p></div>';
	}

	/**
	 * The open swaps of plugins and themes Free reads itself
	 * (AB_MCP_Transfer::swaps_shown(), Z8b branch 10, P4), below the section
	 * «Takeover»: '' for null; else each open swap with its unit, run and
	 * step, where its versions are (the case of the head of its instruction),
	 * its target, the place of its backup, its instruction (where it reads)
	 * and the way, and
	 * the sentence where the marks are not read or some do not read. Reads
	 * only: no form, no button; no id, as most parts of the section «Takeover»
	 * (AB_MCP_Guidance::STAGING_ANCHORS).
	 *
	 * @param array|null $swaps AB_MCP_Transfer::swaps_shown().
	 * @return string
	 */
	public static function swaps_html( $swaps ) {
		if ( ! is_array( $swaps ) ) {
			return '';
		}
		$html  = '<div class="ab-staging ab-staging-transfer__swaps"><h3 class="ab-setting__title">' . esc_html__( 'Open swaps of plugins and themes', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<p class="ab-note">' . esc_html__( 'A run of the takeover began to swap each unit below and did not finish. This page only reads where its versions are now; it moves nothing.', 'alphabridge-mcp' ) . '</p>';
		foreach ( $swaps['open'] ?? array() as $swap ) {
			$lines = array(
				/* translators: 1: kind of the unit (plugin, theme …), 2: its name. */
				sprintf( __( 'Unit: %1$s %2$s', 'alphabridge-mcp' ), $swap['kind'], $swap['ref'] ),
				/* translators: 1: run, 2: step, 3: the time it began (UTC). */
				sprintf( __( 'Run %1$d, step %2$d, begun %3$s UTC.', 'alphabridge-mcp' ), $swap['run_id'], $swap['seq'], gmdate( 'Y-m-d H:i:s', $swap['begun'] ) ),
				$swap['says'],
				/* translators: %s: absolute path. */
				sprintf( __( 'Target (the folder of the unit in the site): %s', 'alphabridge-mcp' ), $swap['target'] ),
			);
			if ( isset( $swap['old'] ) || isset( $swap['old_planned'] ) ) {
				/* translators: %s: absolute path. */
				$lines[] = sprintf( __( 'Place of the backup: %s', 'alphabridge-mcp' ), $swap['old'] ?? $swap['old_planned'] );
			}
			if ( isset( $swap['guide'] ) ) {
				/* translators: %s: absolute path. */
				$lines[] = sprintf( __( 'Instruction: %s', 'alphabridge-mcp' ), $swap['guide'] );
			}
			$lines[] = $swap['way'];
			$html   .= '<ul class="ab-staging-transfer__swap"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		}
		if ( isset( $swaps['message'] ) ) {
			$html .= '<p class="ab-direct__status">' . esc_html( $swaps['message'] ) . '</p>';
		}
		return $html . '</div>';
	}

	/* ---------------------------------------------------------- the parts */

	/**
	 * The proof of the protected store.
	 *
	 * @param array|null $store AB_MCP_Transfer::store().
	 * @return string
	 */
	private static function store_html( $store ) {
		if ( ! is_array( $store ) ) {
			return '';
		}
		$html = '<div class="ab-staging ab-staging-transfer__store"><h3 class="ab-setting__title">' . esc_html__( 'Where the backups are', 'alphabridge-mcp' ) . '</h3>';
		if ( ! $store['available'] ) {
			return $html . '<p class="ab-direct__status">' . esc_html( (string) $store['message'] ) . '</p></div>';
		}
		$where = $store['checked'] > 0
			/* translators: %s: date and time of the self-check. */
			? sprintf( __( 'AlphaBridge keeps its backups in a protected folder (ab-mcp-store) that visitors cannot open. Checked on %s.', 'alphabridge-mcp' ), self::when( $store['checked'] ) )
			: __( 'AlphaBridge keeps its backups in a protected folder (ab-mcp-store) that visitors cannot open.', 'alphabridge-mcp' );
		$html .= '<p class="ab-direct__status">' . esc_html( $where ) . '</p>';
		if ( null !== $store['rule'] ) {
			$html .= '<p class="ab-note ab-staging-transfer__rule">' . esc_html( $store['rule'] ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * The notice of a moment: its operating part and its edition part, the
	 * features as lines with a link (no switch), and «Hide edition notes».
	 *
	 * @param array|null $notice AB_MCP_Transfer::view()['notice'].
	 * @param array      $notes  possible, hidden.
	 * @return string
	 */
	private static function notice_html( $notice, array $notes ) {
		if ( ! is_array( $notice ) ) {
			return '';
		}
		$html = '<div class="notice notice-info inline ab-staging-transfer__moment" data-moment="' . esc_attr( $notice['moment'] ) . '"><p>' . esc_html( (string) $notice['text'] ) . '</p>';
		$html .= '<p>' . esc_html( $notice['edition']['text'] ) . '</p><p>';
		$links = array();
		foreach ( $notice['edition']['links'] as $link ) {
			$links[] = '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $link['label'] ) . '</a>';
		}
		$html .= implode( ' · ', $links ) . '</p>';
		return $html . self::notes_html( $notes ) . '</div>';
	}

	/**
	 * An interrupted run (decision 18): its journal, parts with their state,
	 * its rest, and «Close as checked».
	 *
	 * @param array $run   AB_MCP_Transfer::run_view().
	 * @param int   $shown The run whose details the page shows, 0 for none: where it is this one, «Details» leads here.
	 * @return string
	 */
	private static function interrupted_html( array $run, $shown = 0 ) {
		$id   = (int) $run['run']['run_id'];
		/* translators: %d: run number. */
		$html = '<div class="ab-staging ab-staging-transfer__interrupted"' . ( $id === (int) $shown ? ' id="' . esc_attr( AB_MCP_Transfer::ANCHOR_RUN ) . '"' : '' ) . '><h3 class="ab-setting__title">' . esc_html( sprintf( __( 'No. %d was interrupted', 'alphabridge-mcp' ), $id ) ) . '</h3>';
		// Why its way back does not go (plan ohne-lizenz-wege, part 8.1a), only where Pro is the reason: what no_way_b() says in Free otherwise is for the assistant.
		$none  = AB_MCP_Sync_Run::no_way_b( $run['run'] );
		$none  = null === $none || AB_MCP_Sync_AI_Run::after_close( $run['run'] ) === $none ? '' : ' ' . $none;
		$html .= '<p class="ab-direct__status">' . esc_html( __( 'This stopped in the middle, so something may be only half done. 1. Open the pages and images named in the table on the live site and look at them. If one is not right, correct it there. 2. Click Close as checked. That changes nothing on your site. After it you can put changes live again.', 'alphabridge-mcp' ) . $none ) . '</p>';
		$html .= self::journal_html( $run );
		// The period the close stores (plan ohne-lizenz-wege, part 8.1b).
		$html .= '<p class="ab-note ab-staging-transfer__period">' . esc_html( AB_MCP_Transfer::ahead( $run['run'] ) ) . '</p>';
		return $html . self::checked_form( $id, (string) $run['print'] ) . '</div>';
	}

	/**
	 * The form «Close as checked» of a run, bound to the print of what the
	 * page showed: for an interrupted run (interrupted_html()) and for a way
	 * back of the code that stands still in the list (runs_table()).
	 *
	 * @param int    $id    Run.
	 * @param string $print AB_MCP_Sync_Run::interruption_print().
	 * @return string
	 */
	private static function checked_form( $id, $print ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_checked_' . $id, '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_checked"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="state" value="' . esc_attr( (string) $print ) . '">';
		return $html . '<p><button class="ab-btn">' . esc_html__( 'Close as checked', 'alphabridge-mcp' ) . '</button></p></form>';
	}

	/**
	 * The details of one run, where «Details» leads (ANCHOR_RUN): for a
	 * closed run of the type push first a form per change to undo it, with
	 * what that would do; then its steps, folded, and open where the run is
	 * not done or its steps do not read, for then they say what to look at.
	 *
	 * @param array $run AB_MCP_Transfer::run_view().
	 * @return string
	 */
	private static function run_html( array $run ) {
		$id   = (int) $run['run']['run_id'];
		/* translators: 1: run number, 2: its state (not finished, done, …). */
		$html = '<div class="ab-staging ab-staging-transfer__run" id="' . esc_attr( AB_MCP_Transfer::ANCHOR_RUN ) . '"><h3 class="ab-setting__title">' . esc_html( sprintf( __( 'No. %1$d (%2$s)', 'alphabridge-mcp' ), $id, self::run_state( $run['run']['state'] ) ) ) . '</h3>';
		if ( array() !== $run['pairs'] ) {
			$html .= '<h4>' . esc_html__( 'Undo single changes', 'alphabridge-mcp' ) . '</h4>';
			// How to undo one only where a row below has its button.
			$html .= array() === array_filter( array_column( $run['pairs'], 'plan_state' ) ) ? '' : '<p class="ab-note">' . esc_html__( 'You can undo each change on its own. The table says what happens to it. What was changed on the live site since then stays as it is.', 'alphabridge-mcp' ) . ' ' . esc_html__( 'New pages and posts go to the trash if nothing depends on them; you can restore them from there. New images stay on the live site.', 'alphabridge-mcp' ) . '</p>';
			$html .= '<div class="ab-table-wrap"><table class="ab-table ab-staging-transfer__back"><thead><tr><th scope="col">' . esc_html__( 'Step', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Change', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'What Undo does', 'alphabridge-mcp' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'alphabridge-mcp' ) . '</span></th></tr></thead><tbody>';
			$will  = array(
				'back'                => __( 'goes back to the version before', 'alphabridge-mcp' ),
				'back where own'      => __( 'goes back, except for what was changed since then', 'alphabridge-mcp' ),
				'stays'               => __( 'stays as it is, because it is not as planned: check it on the live site', 'alphabridge-mcp' ),
				'rest'                => __( 'is new and stays on the live site', 'alphabridge-mcp' ),
				// The two of Z8b limits 15 and 10 (Codex on F6/F7, 10).
				'out where unchanged' => __( 'is new and is removed, unless it was changed or used since then', 'alphabridge-mcp' ),
				// A new post or page (T2-P4, decision 3C).
				'trash where unchanged' => __( 'is new and goes to the trash, unless it was changed since then or something depends on it (comments, menu items, pages under it, the front page)', 'alphabridge-mcp' ),
				'back in where gone'  => __( 'was removed and comes back, if its place is still free', 'alphabridge-mcp' ),
				'left out'            => __( 'can only be undone with AlphaBridge Pro: renew the licence or activate Pro, then undo it here', 'alphabridge-mcp' ),
			);
			foreach ( $run['pairs'] as $pair ) {
				$html .= '<tr><td>' . esc_html( (string) $pair['seq'] ) . '</td><td>' . esc_html( self::object_word( $pair ) ) . '</td><td>' . esc_html( $will[ $pair['will'] ] ?? $pair['will'] ) . '</td><td>';
				if ( null !== $pair['plan_state'] ) {
					$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_back_' . $id . '_' . (int) $pair['seq'], '_wpnonce', true, false );
					$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_back"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '"><input type="hidden" name="seq" value="' . esc_attr( (string) (int) $pair['seq'] ) . '"><input type="hidden" name="state" value="' . esc_attr( $pair['plan_state'] ) . '">';
					$html .= '<button class="ab-btn ab-btn--ghost">' . esc_html__( 'Undo this change', 'alphabridge-mcp' ) . '</button></form>';
				}
				$html .= '</td></tr>';
			}
			$html .= '</tbody></table></div>';
		} elseif ( null !== $run['no_back'] ) {
			$html .= '<p class="ab-note">' . esc_html( $run['no_back'] ) . '</p>';
		}
		$open = 'closed_done' !== $run['run']['state'] || null === $run['shown'];
		return $html . '<details class="ab-staging-transfer__steps"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( 'What happened, step by step', 'alphabridge-mcp' ) . '</summary>' . self::journal_html( $run ) . '</details></div>';
	}

	/**
	 * The journal of a run: each step with its object, its state and its
	 * parts with theirs; the rest (the steps not run) and the objects left
	 * as a rest.
	 *
	 * @param array $run AB_MCP_Transfer::run_view().
	 * @return string
	 */
	private static function journal_html( array $run ) {
		if ( null === $run['shown'] ) {
			return '<p class="ab-direct__status">' . esc_html( (string) $run['error'] ) . '</p>';
		}
		$html = '<div class="ab-table-wrap"><table class="ab-table ab-staging-transfer__journal"><thead><tr><th scope="col">' . esc_html__( 'Step', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'What', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'State', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Parts', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Finding', 'alphabridge-mcp' ) . '</th></tr></thead><tbody>';
		foreach ( $run['shown']['steps'] as $step ) {
			$object = is_array( $step['parts'] ) && is_array( $step['parts']['object'] ?? null ) ? $step['parts']['object'] : null;
			// A label, no sentence: the word of the operation and what it is of.
			$what   = self::op( $step['op'] ) . ( null !== $object ? ': ' . self::object_word( $object ) : '' );
			$back   = $run['back_of'][ (int) $step['seq'] ] ?? null;
			if ( null !== $back ) {
				// A step of the way back: the step it takes back and its object.
				$what = (int) $back['run'] !== (int) $run['run']['run_id']
					/* translators: 1: the step it undoes, 2: the number of its run, 3: what it is, by kind and name, e.g. page “Prices”. */
					? sprintf( __( 'undo step %1$d of no. %2$d: %3$s', 'alphabridge-mcp' ), $back['seq'], $back['run'], self::object_word( $back ) )
					/* translators: 1: the step it undoes, 2: what it is, by kind and name, e.g. page “Prices”. */
					: sprintf( __( 'undo step %1$d: %2$s', 'alphabridge-mcp' ), $back['seq'], self::object_word( $back ) );
			}
			$parts = array();
			foreach ( is_array( $step['parts'] ) && isset( $step['parts']['parts'] ) && is_array( $step['parts']['parts'] ) ? $step['parts']['parts'] : array() as $part ) {
				$parts[] = self::part_text( $part );
			}
			// The outcome of a step as the tool reports it (Codex round 1 of
			// branch 12, B): each part with its state, why it was left and
			// the value it held before (checked as it leaves the run,
			// AB_MCP_Sync_Run::cap_values(): never a credential).
			$result = isset( $step['result'] ) && is_array( $step['result'] ) ? $step['result'] : array();
			foreach ( isset( $result['parts'] ) && is_array( $result['parts'] ) ? $result['parts'] : array() as $part ) {
				if ( ! is_array( $part ) ) {
					continue;
				}
				$parts[] = self::part_text( $part );
			}
			$finding = isset( $result['message'] ) && is_string( $result['message'] ) ? $result['message'] : '';
			$html   .= '<tr><td>' . esc_html( (string) $step['seq'] ) . '</td><td>' . esc_html( trim( $what ) ) . '</td><td>' . esc_html( self::step_state( $step['state'] ) ) . '</td><td>' . esc_html( implode( '; ', $parts ) ) . '</td><td>' . esc_html( $finding ) . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		if ( array() !== $run['rest'] ) {
			$left = array();
			foreach ( $run['rest'] as $entry ) {
				if ( isset( $entry['takes_back'] ) ) {
					/* translators: 1: step, 2: its operation, 3: the step it takes back. */
					$left[] = sprintf( __( 'step %1$d (%2$s, takes step %3$d back)', 'alphabridge-mcp' ), $entry['seq'], self::op( $entry['op'] ), $entry['takes_back'] );
				} else {
					/* translators: 1: step, 2: its operation, where it has one with what it is of, e.g. write: page “Prices”. */
					$left[] = sprintf( __( 'step %1$d (%2$s)', 'alphabridge-mcp' ), $entry['seq'], self::op( $entry['op'] ) . ( isset( $entry['object'] ) ? ': ' . self::object_word( $entry['object'] ) : '' ) );
				}
			}
			/* translators: %s: the steps not run, separated by semicolons. */
			$html .= '<p class="ab-note ab-staging-transfer__rest">' . esc_html( sprintf( __( 'Not run: %s.', 'alphabridge-mcp' ), implode( '; ', $left ) ) ) . '</p>';
		}
		if ( array() !== $run['shown']['rests'] ) {
			$rests = array();
			foreach ( $run['shown']['rests'] as $rest ) {
				$rests[] = is_array( $rest ) ? self::object_word( $rest ) : (string) $rest;
			}
			/* translators: %s: the objects that stay on the live site as a rest, by name, separated by commas. */
			$html .= '<p class="ab-note ab-staging-transfer__rests">' . esc_html( sprintf( __( 'New on the live site and still there: %s. Before you delete it, check whether you still need it.', 'alphabridge-mcp' ), implode( ', ', $rests ) ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * The last report; '' for none: what to do then stands at the list of the
	 * changes (pieces_html()).
	 *
	 * @param array|null $report AB_MCP_Transfer::report_view(), or error.
	 * @return string
	 */
	private static function report_html( $report ) {
		if ( null === $report ) {
			return '';
		}
		$html = '<div class="ab-staging ab-staging-transfer__report"><h3 class="ab-setting__title">' . esc_html__( 'Last report', 'alphabridge-mcp' ) . '</h3>';
		if ( isset( $report['error'] ) ) {
			return $html . '<p class="ab-direct__status">' . esc_html( $report['error'] ) . '</p></div>';
		}
		if ( ! $report['done'] ) {
			/* translators: %s: date and time the report was begun. */
			return $html . '<p class="ab-direct__status">' . esc_html( sprintf( __( 'A report begun on %s is not done yet: the assistant goes on with it (wp_site_diff with its report_id).', 'alphabridge-mcp' ), self::when( $report['created'] ) ) ) . '</p></div>';
		}
		$a     = $report['actions'];
		/* translators: 1: date and time made, 2: date and time it holds until, 3: entries, 4: entries that can be taken over, 5: of them changed on the staging site, 6: of them only there, 7: entries waiting for a choice, 8: entries waiting for another object, 9: locked entries. */
		$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( 'Made on %1$s, holds until %2$s: %3$d entries; %4$d can be taken over (%5$d changed on the staging site, %6$d only there), %7$d wait for a choice, %8$d wait for another object, %9$d are locked.', 'alphabridge-mcp' ), self::when( $report['created'] ), self::when( $report['expires'] ), $report['total'], $report['takeable'], (int) ( $a['take_over'] ?? 0 ), (int) ( $a['create'] ?? 0 ), (int) ( $a['choose'] ?? 0 ), (int) ( $a['waits'] ?? 0 ), (int) ( $a['locked'] ?? 0 ) ) ) . '</p>';
		return $html . '</div>';
	}

	/**
	 * What went live so far, the runs: those to act on whatever page of the
	 * list it is on (the run that is not closed, a run that wrote with a way
	 * back still open and its backups kept; AB_MCP_Transfer::pinned()), then a
	 * page of the list, the newest first, with the way to the next page. Each
	 * with what went live or back in it, its state, steps, backups, the link
	 * «Details» and «Abort», «Go on» or «Close as checked». What «Abort» does
	 * stands below only where a row has it.
	 *
	 * @param array[]  $runs   AB_MCP_Transfer::run_row() each, a page of the list.
	 * @param array[]  $pinned The runs to act on that are not on the page.
	 * @param int|null $next   The run_id the next page goes on after; null for none.
	 * @param int      $more   Kept runs beyond the PINNED looked at.
	 * @return string
	 */
	private static function runs_html( array $runs, array $pinned = array(), $next = null, $more = 0 ) {
		$html = '<div class="ab-staging ab-staging-transfer__runs"><h3 class="ab-setting__title">' . esc_html__( 'What went live so far', 'alphabridge-mcp' ) . '</h3>';
		if ( array() === $runs && array() === $pinned ) {
			return $html . '<p class="ab-note">' . esc_html__( 'Nothing went live from the copy yet.', 'alphabridge-mcp' ) . '</p></div>';
		}
		self::prime( array_merge( $pinned, $runs ) );
		if ( array() !== $pinned ) {
			$html .= '<p class="ab-note">' . esc_html__( 'Not finished yet, or can still be undone:', 'alphabridge-mcp' ) . '</p>';
			$html .= self::runs_table( $pinned, 'ab-staging-transfer__pinned' );
			if ( $more > 0 ) {
				/* translators: 1: runs listed at most, 2: further runs not looked at. */
				$html .= '<p class="ab-note ab-staging-transfer__more">' . esc_html( sprintf( __( 'Only %1$d are shown here. Up to %2$d more may be in the list below, under Older.', 'alphabridge-mcp' ), AB_MCP_Transfer::PINNED, (int) $more ) ) . '</p>';
			}
		}
		if ( array() !== $runs ) {
			$html .= self::runs_table( $runs, 'ab-staging-transfer__list' );
		}
		if ( null !== $next ) {
			$html .= '<p><a href="' . esc_url( self::url( array( 'runs_after' => (int) $next ), AB_MCP_Transfer::ANCHOR ) ) . '">' . esc_html__( 'Older', 'alphabridge-mcp' ) . '</a></p>';
		}
		$abort = array() === array_filter( array_column( array_merge( $pinned, $runs ), 'abort' ) ) ? '' : __( 'Abort ends what is not finished. What is already live stays live.', 'alphabridge-mcp' ) . ' ';
		return $html . '<p class="ab-note">' . esc_html( $abort . __( 'Under Details you see what you can undo, as long as its backup is kept.', 'alphabridge-mcp' ) ) . '</p></div>';
	}

	/**
	 * What went live in a run of the list, or back with it, each object once:
	 * pages and posts first, then what went with them, as its journal has them.
	 *
	 * @param array $run AB_MCP_Transfer::run_row(), its went.
	 * @return array[] As object_word() takes each.
	 */
	private static function went_of( array $run ) {
		$once = array();
		foreach ( (array) ( $run['went'] ?? array() ) as $one ) {
			$once[ $one['kind'] . '|' . ( '' !== $one['live_ref'] ? $one['live_ref'] : $one['staging_ref'] ) ] = $one;
		}
		return array_values( array_filter( $once, static fn( array $one ): bool => 'post' === $one['kind'] ) + $once );
	}

	/**
	 * The first WENT of them by kind and name, with how many more there are.
	 *
	 * @param array $run AB_MCP_Transfer::run_row().
	 * @return string Plain text; '' where nothing went or it is not known.
	 */
	private static function went_text( array $run ) {
		$all   = self::went_of( $run );
		$words = array_filter( array_unique( array_map( array( __CLASS__, 'object_word' ), array_slice( $all, 0, self::WENT ) ) ), 'strlen' );
		return array() === $words ? '' : self::words_list( array_values( $words ), count( $all ) );
	}

	/**
	 * Read what the rows of the list name in one reading for all of them, not
	 * one for each: their titles are read again from the memory of the request.
	 *
	 * @param array[] $runs AB_MCP_Transfer::run_row() each.
	 */
	private static function prime( array $runs ) {
		$posts = array();
		$terms = array();
		foreach ( $runs as $run ) {
			foreach ( array_slice( self::went_of( $run ), 0, self::WENT ) as $one ) {
				if ( in_array( $one['kind'], array( 'post', 'attachment', 'menu_item' ), true ) ) {
					$posts[] = (int) $one['live_ref'];
				} elseif ( in_array( $one['kind'], array( 'term', 'menu' ), true ) ) {
					$terms[] = (int) $one['live_ref'];
				}
			}
		}
		$posts = array_filter( array_unique( $posts ) );
		$terms = array_filter( array_unique( $terms ) );
		if ( array() !== $posts ) {
			_prime_post_caches( $posts, false, false );
		}
		if ( array() !== $terms ) {
			_prime_term_caches( $terms, false );
		}
	}

	/**
	 * A table of runs.
	 *
	 * @param array[] $runs  AB_MCP_Transfer::run_row() each.
	 * @param string  $class The class of the table.
	 * @return string
	 */
	private static function runs_table( array $runs, $class ) {
		$html = '<div class="ab-table-wrap"><table class="ab-table ' . esc_attr( $class ) . '"><thead><tr><th scope="col">' . esc_html__( 'What', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'State', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Steps', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Backups', 'alphabridge-mcp' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'alphabridge-mcp' ) . '</span></th></tr></thead><tbody>';
		foreach ( $runs as $run ) {
			$id    = (int) $run['run_id'];
			$what  = 'revert' === $run['type']
				/* translators: 1: run number, 2: date and time it was made. */
				? sprintf( __( 'No. %1$d, Undo, %2$s', 'alphabridge-mcp' ), $id, self::when( $run['created'] ) )
				/* translators: 1: run number, 2: date and time it was made. */
				: sprintf( __( 'No. %1$d, from the copy, %2$s', 'alphabridge-mcp' ), $id, self::when( $run['created'] ) );
			/* translators: 1: steps done, 2: steps of the run. */
			$steps = sprintf( __( '%1$d of %2$d done', 'alphabridge-mcp' ), (int) $run['counts']['done'], (int) $run['steps'] );
			$went  = self::went_text( $run );
			$html .= '<tr><td>' . esc_html( $what ) . ( '' === $went ? '' : '<p class="ab-note ab-staging-transfer__went">' . esc_html( $went ) . '</p>' ) . '</td><td>' . esc_html( self::run_state( $run['state'] ) ) . '</td><td>' . esc_html( $steps ) . '</td><td>' . esc_html( self::backups_text( $run['backups'] ) ) . '</td><td>';
			$html .= '<a href="' . esc_url( self::url( array( 'run' => $id ), AB_MCP_Transfer::ANCHOR_RUN ) ) . '">' . esc_html__( 'Details', 'alphabridge-mcp' ) . '</a>';
			if ( $run['abort'] ) {
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_abort_' . $id, '_wpnonce', true, false );
				$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_abort"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '">';
				$html .= '<button class="ab-btn ab-btn--ghost">' . esc_html__( 'Abort', 'alphabridge-mcp' ) . '</button></form>';
			}
			if ( $run['go_on'] ) {
				// A takeover under the key of its «Go on» in its row: the click starts pause and counter anew (Behebung S4).
				$key   = 'revert' === $run['type'] ? '' : ' data-ab-auto-key="' . esc_attr( 'run' . self::auto_key( 'run|' . $id ) ) . '"';
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $key . '>' . wp_nonce_field( 'ab_mcp_transfer_go_on_' . $id, '_wpnonce', true, false );
				$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_go_on"><input type="hidden" name="run_id" value="' . esc_attr( (string) $id ) . '">';
				$html .= '<button class="ab-btn ab-btn--ghost">' . esc_html__( 'Go on', 'alphabridge-mcp' ) . '</button></form>';
			}
			if ( null !== ( $run['checked'] ?? null ) ) {
				$html .= self::checked_form( $id, (string) $run['checked'] );
			}
			if ( null !== ( $run['period'] ?? null ) ) {
				$html .= '<p class="ab-note ab-staging-transfer__period">' . esc_html( $run['period'] ) . '</p>';
			}
			$html .= '</td></tr>';
		}
		return $html . '</tbody></table></div>';
	}

	/**
	 * How long the backups of a run are kept, in words.
	 *
	 * @param array $backups AB_MCP_Transfer::backups().
	 * @return string
	 */
	public static function backups_text( array $backups ) {
		switch ( $backups['state'] ) {
			case 'open':
			case 'way_back':
				return __( 'kept until this is finished', 'alphabridge-mcp' );
			case 'until':
				/* translators: %s: date and time. */
				return sprintf( __( 'kept until %s', 'alphabridge-mcp' ), self::when( $backups['until'] ) );
			case 'gone':
				return __( 'gone, this can no longer be undone', 'alphabridge-mcp' );
		}
		// One of the last three (last_three), closed without a period (kept), or the runs could not be read.
		return __( 'kept for now', 'alphabridge-mcp' );
	}

	/**
	 * The pairs of the source, a page at a time, with «Discard».
	 *
	 * @param array|null $pairs AB_MCP_Transfer::view()['pairs'].
	 * @return string
	 */
	private static function pairs_html( $pairs ) {
		if ( ! is_array( $pairs ) ) {
			return '';
		}
		$html = '<div class="ab-staging ab-staging-transfer__pairs"><h3 class="ab-setting__title">' . esc_html__( 'What belongs together on both sites', 'alphabridge-mcp' ) . '</h3>';
		if ( array() === $pairs['pairs'] ) {
			return $html . '<p class="ab-note">' . ( $pairs['after'] > 0 ? esc_html__( 'No pair of the staging site whose key is confirmed here after these.', 'alphabridge-mcp' ) : esc_html__( 'Nothing is linked yet. AlphaBridge links the pages of both sites by itself when it looks at the copy.', 'alphabridge-mcp' ) ) . '</p></div>';
		}
		$html .= '<p class="ab-note">' . esc_html__( 'AlphaBridge remembers here what belongs together on the copy and on the live site. Discard ends that. Nothing changes on either site, but later changes to it then stay on the copy.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<div class="ab-table-wrap"><table class="ab-table ab-staging-transfer__pair-list"><thead><tr><th scope="col">' . esc_html__( 'Pair', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Kind', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Here', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'On the staging site', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'State', 'alphabridge-mcp' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'alphabridge-mcp' ) . '</span></th></tr></thead><tbody>';
		foreach ( $pairs['pairs'] as $pair ) {
			/* translators: 1: state of the pair (active, ended, …), 2: the run that last touched it. */
			$html .= '<tr><td>' . esc_html( (string) $pair['id'] ) . '</td><td>' . esc_html( self::kind( $pair['kind'] ) ) . '</td><td>' . esc_html( $pair['live_ref'] ) . '</td><td>' . esc_html( $pair['staging_ref'] ) . '</td><td>' . esc_html( null !== $pair['last_run'] ? sprintf( __( '%1$s, run %2$d', 'alphabridge-mcp' ), self::pair_state( $pair['state'] ), $pair['last_run'] ) : self::pair_state( $pair['state'] ) ) . '</td><td>';
			if ( null !== $pair['discard'] ) {
				$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_transfer_discard_' . (int) $pair['id'], '_wpnonce', true, false );
				$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_discard"><input type="hidden" name="pair_id" value="' . esc_attr( (string) (int) $pair['id'] ) . '"><input type="hidden" name="state" value="' . esc_attr( $pair['discard'] ) . '">';
				$html .= '<button class="ab-btn ab-btn--ghost">' . esc_html__( 'Discard', 'alphabridge-mcp' ) . '</button></form>';
			}
			$html .= '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		if ( null !== $pairs['next'] ) {
			$html .= '<p><a href="' . esc_url( self::url( array( 'pairs_after' => (int) $pairs['next'] ), AB_MCP_Transfer::ANCHOR ) ) . '">' . esc_html__( 'Next pairs', 'alphabridge-mcp' ) . '</a></p>';
		}
		return $html . '</div>';
	}

	/**
	 * The switch «Hide edition notes» (one for all, per site), where an
	 * edition note can show at all.
	 *
	 * @param array $notes possible, hidden.
	 * @return string
	 */
	private static function notes_html( array $notes ) {
		if ( ! $notes['possible'] ) {
			return '';
		}
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-staging-transfer__notes">' . wp_nonce_field( 'ab_mcp_transfer_notes', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_transfer_notes"><input type="hidden" name="hidden" value="' . ( $notes['hidden'] ? '0' : '1' ) . '">';
		return $html . '<button class="ab-btn ab-btn--ghost">' . ( $notes['hidden'] ? esc_html__( 'Show edition notes', 'alphabridge-mcp' ) : esc_html__( 'Hide edition notes', 'alphabridge-mcp' ) ) . '</button></form>';
	}

	/* ---------------------------------------------------------- helpers */

	/**
	 * One part of an object in the journal: its name (as the tools name it),
	 * the word of its state, the note stored with it (a whole sentence,
	 * written in the language of the site when the step ran) and the value
	 * it held before, where the step left it.
	 *
	 * @param array $part A part of the journal or of the outcome of a step.
	 * @return string
	 */
	private static function part_text( array $part ) {
		$name  = (string) ( $part['part'] ?? '' );
		$state = self::part_state( (string) ( $part['state'] ?? '' ) );
		$note  = isset( $part['note'] ) && is_string( $part['note'] ) && '' !== $part['note'] ? $part['note'] : null;
		// A label: the name, the word of the state and the note as a whole
		// sentence beside it.
		$text  = $name . ': ' . $state . ( null === $note ? '' : ' – ' . $note );
		if ( isset( $part['value_before'] ) && is_string( $part['value_before'] ) ) {
			/* translators: %s: the value a part held before. */
			$text .= ' ' . sprintf( __( '(before: %s)', 'alphabridge-mcp' ), $part['value_before'] );
		}
		return $text;
	}

	/**
	 * The page «Staging» with arguments, at an anchor.
	 *
	 * @param array  $args   Arguments of the address.
	 * @param string $anchor Anchor.
	 * @return string
	 */
	private static function url( array $args, $anchor ) {
		$base = AB_MCP_Guidance::settings_url( '', 'staging' );
		foreach ( $args as $key => $value ) {
			$base .= '&' . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $value );
		}
		return $base . '#' . $anchor;
	}

	/**
	 * @param int $at Seconds.
	 * @return string The date and time of the site.
	 */
	private static function when( $at ) {
		return wp_date( 'Y-m-d H:i', (int) $at );
	}
}
