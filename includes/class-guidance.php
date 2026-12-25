<?php
/**
 * The way to what an assistant was refused.
 *
 * An assistant that is told «no» passes that on to the person it works for,
 * and that person wants to get done what they asked for. So every refusal of
 * the site's own rules says, in this order: why, in one sentence; what the
 * person can do about it, step by step; a direct link to the place where it
 * is done; and that the assistant should pass this on kindly and try again
 * afterwards (compose()). The rules themselves stay as they are: the person
 * is led to the switch, nothing is switched for them.
 *
 * A tool that is not on this site because it belongs to AlphaBridge MCP Pro
 * or its Agency plan is answered differently: a call of one of those names
 * is answered with the edition it belongs to (unavailable_tool()) instead
 * of «Unknown tool», and the server instructions of a site without Pro say
 * the same (instructions_paragraph()), with the way that goes without the
 * tool first. Facts only, no price, no link and no request to buy or to pass
 * anything on: assistant platforms review these texts, and
 * ChatGPT's directory allows saying that a feature needs another edition,
 * but not promoting an upgrade; its review remarked on the link to the page
 * about the editions these texts carried until October 2026.
 * The names are a fixed list (PRO_TOOLS, AGENCY_TOOLS); no code of Pro is in
 * this plugin and nothing here is locked. A test in the Pro add-on compares
 * the list with what Pro registers.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Guidance
 */
class AB_MCP_Guidance {

	/**
	 * Where the editions of AlphaBridge MCP are described, with the tools of
	 * each: the tool reference of the website, which has no buttons to the
	 * checkout. No text for an assistant links it any more (October 2026);
	 * the constant stays for add-ons that read it.
	 */
	const PRICING_URL = 'https://alphabridge-mcp.com/docs';

	/**
	 * The tools AlphaBridge MCP Pro adds, without those of its Agency plan,
	 * as Pro 4.6.0 registers them. Names Pro registers again over a tool of this
	 * plugin (wp_get_post, wp_update_post and others) are not here: they run
	 * on every site. Since 4.7.0 that includes the menus, the reading of users,
	 * plugins, themes, cron and the error log, and WooCommerce read only;
	 * since 4.9.0 undo, user accounts, widgets, the site settings, the status
	 * of many posts, revisions, post, user and term meta, changing WooCommerce,
	 * the caches, the rewrite rules and the database and transient clean-up;
	 * since 4.10.0 the page-builder writes and search and replace; since
	 * 4.11.0 installing, updating and deleting plugins and themes, updating
	 * WordPress core, and switching plugins and themes on and off; since
	 * 4.12.0 the abilities of other plugins (wp_list_abilities,
	 * wp_run_ability). wp_change_site_address is Pro's since Pro 4.17.0.
	 * wp_site_sync, the takeover of a run in bundled steps on the production
	 * site, is named since Z8 (branch 12; plan of the incentives of
	 * 03.11.2026, section 7, step 2): this plugin carries a run over with
	 * wp_site_push one step per call, and a call of wp_site_sync gets the
	 * answer of an edition instead of «Unknown tool», without a price or a
	 * request. The same holds for wp_share_staging_copy: this plugin shares a
	 * copy on the page AlphaBridge → Staging, a tool of Pro does it for the
	 * assistant.
	 */
	const PRO_TOOLS = array(
		'wp_blueprint_diff',
		'wp_blueprint_export',
		'wp_change_site_address',
		'wp_create_application_password',
		'wp_db_execute',
		'wp_db_query',
		'wp_db_schema',
		'wp_db_tables',
		'wp_delete_option',
		'wp_delete_php_snippet',
		'wp_delete_plugin_file',
		'wp_delete_theme_file',
		'wp_delete_transient',
		'wp_delete_upload_file',
		'wp_export_content',
		'wp_get_php_snippet',
		'wp_list_php_snippets',
		'wp_list_plugin_files',
		'wp_list_theme_files',
		'wp_list_uploads',
		'wp_network_activate_plugin',
		'wp_network_create_site',
		'wp_network_list_sites',
		'wp_read_plugin_file',
		'wp_read_theme_file',
		'wp_read_upload_file',
		'wp_revoke_application_password',
		'wp_save_php_snippet',
		'wp_schedule_cron',
		'wp_set_transient',
		'wp_share_staging_copy',
		'wp_site_sync',
		'wp_toggle_php_snippet',
		'wp_unschedule_cron',
		'wp_update_option',
		'wp_upload_abort',
		'wp_upload_append',
		'wp_upload_begin',
		'wp_upload_commit',
		'wp_write_plugin_file',
		'wp_write_theme_file',
		'wp_write_upload_file',
	);

	/**
	 * The tools of the Agency plan of AlphaBridge MCP Pro: applying a
	 * blueprint, and Site Deploy.
	 */
	const AGENCY_TOOLS = array(
		'wp_blueprint_apply',
		'wp_deploy_delete',
		'wp_deploy_diff',
		'wp_deploy_list',
		'wp_deploy_push_file',
		'wp_deploy_push_zip',
		'wp_deploy_read',
		'wp_deploy_test',
	);

	/**
	 * The menu «AlphaBridge» of the plugin (since 4.16.0; before, its one page
	 * sat under Settings as «AlphaBridge MCP»). AB_MCP_Admin registers it.
	 */
	const MENU = 'alphabridge';

	/**
	 * The two pages of the menu, by the names settings_url() takes:
	 * «AI Connection» carries what the settings page carried, «Staging» the
	 * card «Staging». The menu itself links to «AI Connection».
	 */
	const PAGES = array(
		'connection' => 'alphabridge-connection',
		'staging'    => 'alphabridge-staging',
	);

	/**
	 * The ids on the page «Staging»: the card «Staging»
	 * (AB_MCP_Admin::STAGING_CARD) and the parts inside it, among them
	 * AB_MCP_Staging::ANCHOR, AB_MCP_Preview_Protection::ANCHOR and
	 * AB_MCP_Staging_Gate::ANCHOR. Every other id of the plugin is on «AI
	 * Connection». Written out rather than read from those classes, as this
	 * class also loads where they do not (the standalone runs); a test holds
	 * the list to the ids the page shows. admin.js gets the same list
	 * (AB_MCP_Admin::enqueue_assets()) for the anchors of older addresses.
	 */
	const STAGING_ANCHORS = array(
		'ab-staging-card',
		'ab-staging-card-title',
		'ab-staging-checklist',
		'ab-staging',
		'ab-staging-partner',
		// The key of the staging site and its anchor (Z8, AB_MCP_Admin::STAGING_TRUST).
		'ab-staging-trust',
		'ab-staging-host',
		'ab-staging-copy',
		'ab-preview',
		'ab-staging-first',
		// The section «Takeover» below the card (Z8, decision 35,
		// AB_MCP_Transfer::ANCHOR); of its parts only the details of a run
		// carry an id of their own (below), so every id up to here stays on
		// the page whatever the state of the site.
		'ab-staging-transfer',
		'ab-staging-transfer-title',
		// The card of the state with «Make a staging copy» and the card
		// «Your staging copy is ready» (O1); unlike the ids above, each
		// stands only in its state.
		'ab-staging-place',
		'ab-ready-title',
		// The details of a run (AB_MCP_Transfer::ANCHOR_RUN), where the page
		// shows one.
		'ab-staging-run',
		// The card «Restore points» on a staging copy (S1).
		'ab-restore-points',
		// The card «Show the copy to someone» on a live site with its copy
		// (R2, AB_MCP_Admin::COPY_SHARE).
		'ab-copy-share',
	);

	/**
	 * A page of the plugin, at an anchor: «ab-mode» is the main switch for
	 * write access, «ab-fine» the fine-tuning, «ab-tool-<name>» one tool in
	 * it (the page opens the groups around it), «ab-connections» the
	 * connections, all on «AI Connection»; the anchors of STAGING_ANCHORS
	 * lead to «Staging». The site's own admin address, so on a network the
	 * site the connection belongs to; built with admin_url(), never from the
	 * registered menu, since the address also goes into answers of the REST
	 * endpoint, where no menu is registered.
	 *
	 * @param string $anchor Id on the page, without «#»; '' for none.
	 * @param string $page   'connection' or 'staging' (PAGES); '' for the page
	 *                       the anchor is on. Any other value: «AI Connection».
	 *                       An add-on names the page of its own anchors (the
	 *                       Pro add-on: 'staging' for its undo and Site Deploy);
	 *                       a core before 4.16.0 takes one argument only.
	 * @return string
	 */
	public static function settings_url( $anchor = '', $page = '' ) {
		$anchor = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $anchor );
		$page   = is_string( $page ) ? $page : '';
		if ( '' === $page ) {
			$page = in_array( $anchor, self::STAGING_ANCHORS, true ) ? 'staging' : 'connection';
		}
		$slug = self::PAGES[ $page ] ?? self::PAGES['connection'];
		$url  = admin_url( 'admin.php?page=' . $slug );
		return '' !== $anchor ? $url . '#' . $anchor : $url;
	}

	/**
	 * A page of the plugin on the other site of the pair, from its stored
	 * address. Where WordPress lies there is not known here: in a folder of
	 * its own, the admin does not stand under that address. The copy is an
	 * image of its live site, so it can lie so only where this live site
	 * does. Then the link goes over the entry of the copy (open_page()),
	 * which knows; else straight to the page, which a copy of an older
	 * version has too. The other way round nothing follows from here, as the
	 * copying may have laid the folder flat: a link to the live site always
	 * goes over its entry.
	 *
	 * @param string $address The stored address of the other site.
	 * @param string $page    A word of PAGES.
	 * @param string $anchor  Id on the page, '' for none; the browser keeps it on the way over the entry.
	 * @param bool   $live    Whether the other site is the live site.
	 * @return string
	 */
	public static function page_of_other_site( $address, $page, $anchor = '', $live = false ) {
		$path  = static fn( $option ) => untrailingslashit( (string) wp_parse_url( (string) get_option( $option ), PHP_URL_PATH ) );
		$entry = $live || $path( 'siteurl' ) !== $path( 'home' );
		return untrailingslashit( $address ) . ( $entry ? '/?ab_mcp_open=' . $page : '/wp-admin/admin.php?page=' . self::PAGES[ $page ] ) . ( '' !== $anchor ? '#' . $anchor : '' );
	}

	/**
	 * The entry at the address of this site for a link of the other site of
	 * the pair (page_of_other_site()): ?ab_mcp_open= with a word of PAGES
	 * leads to that page here, wherever WordPress lies, and whoever is not
	 * signed in comes to the login there first. It does nothing else: of the
	 * request the word alone counts, anything but such a word leaves it as it
	 * is, and nothing of the site is given out, as it answers before the gate
	 * of a private copy (plugins_loaded; AB_MCP_Preview_Protection). Not
	 * admin_url(): where a plugin hides the admin behind another name, a
	 * visitor does not learn it here. At the address of this site alone:
	 * WordPress also answers for a folder that is not there, and the link to
	 * a copy that was deleted there must not open the page of this site.
	 */
	public static function open_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- compared with the words of a fixed list; nothing changes.
		$word = $_GET['ab_mcp_open'] ?? '';
		if ( ! is_string( $word ) || ! isset( self::PAGES[ $word ] ) || is_admin() || 'index.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) {
			return;
		}
		$path = explode( '?', (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 2 )[0]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with the address of this site alone.
		if ( '/' !== AB_MCP_Preview_Protection::strip_home( $path ) ) {
			return;
		}
		nocache_headers();
		wp_redirect( site_url( '', 'admin' ) . '/wp-admin/admin.php?page=' . self::PAGES[ $word ] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the address of this site as stored, whose host may be another than that of home.
		exit;
	}

	/**
	 * The handover() in English, for an answer whose own sentences are
	 * English (compose() with $translate false). The same words as the text
	 * handover() translates; a test holds them together.
	 */
	const HANDOVER = 'Pass this on to the person you are working for in a friendly way, with the steps and the link, and try again once it is done; do not look for a way around it.';

	/**
	 * The sentence that asks the assistant to pass a refusal on and to try
	 * again: the person decides, the assistant does not look for a way
	 * around the rule.
	 *
	 * @return string
	 */
	public static function handover() {
		return __( 'Pass this on to the person you are working for in a friendly way, with the steps and the link, and try again once it is done; do not look for a way around it.', 'alphabridge-mcp' );
	}

	/**
	 * A refusal with its way: the reason in one sentence, the steps for the
	 * person, the direct link and the handover(). A part that is empty is
	 * left out.
	 *
	 * The link word and the handover are in the site's language. An add-on
	 * whose reason and steps stay English (the Pro add-on ships no
	 * translations) passes $translate false, so that one answer reads in one
	 * language instead of English with German pieces in it.
	 *
	 * A refusal after which the same call stays refused once the person
	 * acted (the run of an assistant in Free, AB_MCP_Sync_AI_Run) passes a
	 * closing sentence of its own instead of the handover(), which asks to
	 * try again.
	 *
	 * @param string      $reason    Why, in one sentence.
	 * @param string      $steps     What the person can do.
	 * @param string      $url       Where it is done.
	 * @param bool        $translate Whether the parts added here are translated.
	 * @param string|null $closing   The closing sentence; null for the handover().
	 * @return string
	 */
	public static function compose( $reason, $steps, $url, $translate = true, $closing = null ) {
		$link = $translate
			/* translators: %s: address of the page where the person can do it. */
			? sprintf( __( 'Direct link: %s', 'alphabridge-mcp' ), (string) $url )
			: sprintf( 'Direct link: %s', (string) $url );
		if ( null === $closing ) {
			$closing = $translate ? self::handover() : self::HANDOVER;
		}
		$parts = array( trim( (string) $reason ), trim( (string) $steps ), $link, trim( (string) $closing ) );
		return implode( ' ', array_filter( $parts, 'strlen' ) );
	}

	/**
	 * The refusal for what the WordPress role of the connection's account
	 * does not allow: this post, this user, publishing. The tool's own
	 * sentences say what was refused and which account may do it; this adds
	 * that an administrator can change the account's role under Users, the
	 * direct link there and the handover(), so the assistant leads the person
	 * to it instead of answering with a bare «no». The role itself is never
	 * changed here.
	 *
	 * @param string $message What was refused and who may do it, as the tool says it.
	 * @param array  $args {
	 *     @type string $code      Error code; 'ab_mcp_forbidden' by default.
	 *     @type string $steps     The steps; role_steps() by default.
	 *     @type string $url       The link; Users (admin_url( 'users.php' )) by default.
	 *     @type bool   $translate See compose(); true by default.
	 * }
	 * @return WP_Error
	 */
	public static function role_refusal( $message, array $args = array() ) {
		$translate = ! array_key_exists( 'translate', $args ) || (bool) $args['translate'];
		$steps     = isset( $args['steps'] ) ? (string) $args['steps'] : self::role_steps( $translate );
		$url       = isset( $args['url'] ) ? (string) $args['url'] : admin_url( 'users.php' );
		$code      = isset( $args['code'] ) && '' !== (string) $args['code'] ? (string) $args['code'] : 'ab_mcp_forbidden';
		return new WP_Error( $code, self::compose( (string) $message, $steps, $url, $translate ) );
	}

	/**
	 * The steps of a role_refusal(): an administrator can give the account
	 * of the connection a role that allows it, under Users.
	 *
	 * @param bool $translate See compose().
	 * @return string
	 */
	public static function role_steps( $translate = true ) {
		$user  = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$login = is_object( $user ) && isset( $user->user_login ) && '' !== (string) $user->user_login ? (string) $user->user_login : '#' . (int) get_current_user_id();
		$text  = $translate
			/* translators: %s: user name of the connection's account. */
			? __( 'If the account "%s" should be allowed to do this, an administrator can give it a role that allows it under Users.', 'alphabridge-mcp' )
			: 'If the account "%s" should be allowed to do this, an administrator can give it a role that allows it under Users.';
		return sprintf( $text, $login );
	}

	/**
	 * Which edition a tool name belongs to when this plugin does not have it.
	 *
	 * @param string $name Tool name.
	 * @return string 'agency', 'pro' or '' for a name of neither list.
	 */
	public static function edition_of( $name ) {
		$name = (string) $name;
		if ( in_array( $name, self::AGENCY_TOOLS, true ) ) {
			return 'agency';
		}
		return in_array( $name, self::PRO_TOOLS, true ) ? 'pro' : '';
	}

	/**
	 * The answer to a call of a tool this site does not have because it
	 * belongs to AlphaBridge MCP Pro or its Agency plan, or null for any
	 * other name. The caller asks only for a name that is not registered.
	 * Which edition it belongs to; no link and no steps to install anything
	 * (see the head of this class).
	 *
	 * @param string $name Tool name.
	 * @return WP_Error|null Code ab_mcp_needs_pro.
	 */
	public static function unavailable_tool( $name ) {
		$edition = self::edition_of( $name );
		if ( '' === $edition ) {
			return null;
		}
		$reason = 'agency' === $edition
			/* translators: %s: tool name */
			? __( 'The tool "%s" is not on this site: it belongs to the Agency plan of AlphaBridge Pro, a separate plugin that is not active here.', 'alphabridge-mcp' )
			/* translators: %s: tool name */
			: __( 'The tool "%s" is not on this site: it belongs to AlphaBridge Pro, a separate plugin that is not active here.', 'alphabridge-mcp' );
		$message = sprintf( $reason, (string) $name );
		/**
		 * The answer to a call of a tool of AlphaBridge MCP Pro or its Agency
		 * plan that is not registered on this site. The Pro add-on answers
		 * here when it is installed but its licence is not active, or when its
		 * plan does not include the tool.
		 *
		 * @since 4.5.0
		 *
		 * @param string $message The core's answer.
		 * @param string $name    Tool name.
		 * @param string $edition 'pro' or 'agency'.
		 */
		$filtered = apply_filters( 'ab_mcp_unavailable_tool_message', $message, (string) $name, $edition );
		$message  = is_string( $filtered ) && '' !== trim( $filtered ) ? $filtered : $message;
		return new WP_Error( 'ab_mcp_needs_pro', $message );
	}

	/**
	 * The paragraph of the server instructions on a site without the tools
	 * of AlphaBridge MCP Pro: what is not on this site, so an assistant asked
	 * for one of those things can say what goes here or in wp-admin instead,
	 * and which edition the tool belongs to, rather than trying the
	 * impossible or failing without a word. Facts only, no price, no link and
	 * no request to buy Pro (see the head of this class); written for the
	 * assistant, in the language of the rest of the instructions.
	 *
	 * @return string
	 */
	public static function instructions_paragraph() {
		return 'NOT ON THIS SITE: theme and plugin files, direct access to files in the uploads folder, PHP snippets, database queries, settings of other plugins, adding or removing scheduled tasks, exporting content to a file, multisite, applying blueprints and Site Deploy over FTP/SFTP. These tools belong to AlphaBridge Pro and its Agency plan, which are not active here. When the person asks for one of these, tell them what you can do here towards it, or how they can do it in wp-admin, and that the tool itself is part of AlphaBridge Pro, which this site does not have.';
	}
}
