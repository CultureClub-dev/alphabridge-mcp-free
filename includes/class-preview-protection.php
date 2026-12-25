<?php
/**
 * The preview protection of a staging site (free since 4.15.0).
 *
 * A staging site is shown to a client before it goes live, and nobody else
 * should read it: not a visitor who guesses the address, not a search
 * engine. With the protection on, a visitor without a WordPress login sees a
 * page of this class instead of the site, for every page, post, archive,
 * feed, search and the sitemaps of SEO plugins, and the public REST API
 * answers such a visitor 401 as well, for every namespace (wp/v2 gives the
 * content away, oembed/1.0 titles and excerpts, the Store API of a shop its
 * products).
 *
 * On is one of two (state(), the one place that decides):
 *
 * - Private (make_private()): only an account opens the site. In place of a
 *   hash stands LOCKED, which no password and no cookie passes. A visitor
 *   reads that the site is private, or, once it was shared, that the preview
 *   has ended.
 * - Shared (share()): whoever has the password opens it, until the end of
 *   the sharing: 3 days in the free edition, to the second and without a
 *   scheduled event, as state() gives no hash of a password from then on; a
 *   filter gives another number of days or none (share_days()), and a
 *   sharing that runs follows it (settle()). Every sharing has a new
 *   password. A visitor who enters it is remembered in a browser cookie for
 *   14 days, never longer than the sharing.
 *
 * Off is open to everyone. Only a staging copy, its role confirmed at this
 * address, is shared or made private (refusal()); a live site is never
 * closed by itself, and what is on there can only go off. A sharing belongs
 * to the copy it was made on (of_this_copy()): a copy of the copy begins
 * private, the same database and salts or not. In doubt between closed and
 * open a copy is closed.
 *
 * Two named limits: a copy that has not reported to its live site (no way
 * there, or none yet) stays open until its role is confirmed, for nothing
 * but that tells it from a live site that moved. And where a host pushes a
 * shared copy to the live site and clones it back to the same address, and
 * no connection was made there nor write access switched on in between
 * (AB_MCP_Settings::cloned_after_push()), nothing tells the clone from the
 * copy: a sharing that runs is good there until its end.
 *
 * Where the front-end gate hangs, and why there:
 *
 * - First line: parse_request at priority 1 (gate_parse_request()), the
 *   action WP::parse_request() fires once it has turned the request into
 *   $wp->query_vars, before WP::main() goes on to the headers, the query and
 *   the template. SEO plugins answer their sitemaps on the way between: Yoast
 *   SEO on pre_get_posts at priority 1 (WPSEO_Sitemaps::redirect() prints
 *   the sitemap and ends the request), others on parse_request at the
 *   default priority 10; a gate on template_redirect alone never saw them.
 *   Measured on 31.10.2026 on a live site (WordPress 7.1.4, Yoast SEO 28.8):
 *   every page, post, archive, feed, search and REST route answered 401,
 *   /sitemap_index.xml, /post-sitemap.xml, /page-sitemap.xml,
 *   /category-sitemap.xml and /?sitemap=1 answered 200 with every address.
 *   Priority 1, not 0: a handler at 0 (WooCommerce's wc-api on
 *   parse_request) answers before the gate today and keeps doing so.
 * - Not covered, by the same token: what answers before WordPress has parsed
 *   the request, on parse_request at 0, on init or on wp_loaded (a plugin's
 *   own download or form handler). Their behaviour is unchanged, and the
 *   tool's description says so.
 * - Second line: template_redirect at priority 1 (gate_frontend()) and the
 *   action wp for the entry points without themes (gate_without_themes(),
 *   below), as before. A plugin can filter do_parse_request to false; then
 *   parse_request never fires, template_redirect does. The decision is one
 *   function (frontend_decision()), so a request the first line passed is
 *   decided the same way again; DONOTCACHEPAGE is defined once (guarded)
 *   and nocache_headers() replaces headers of the same name, so the second
 *   run changes nothing.
 * - wp_loaded for wp-links-opml.php, which runs no wp() (gate_script()).
 * - The REST API decides on rest_authentication_errors (gate_rest()).
 *
 * The rule of the first line: for a visitor without login and without a
 * valid cookie, the gate on parse_request passes nothing. Every exemption
 * answers the request itself and ends it (the decision serve, serve()).
 * Only signed-in users and cookie holders pass, and the kinds of request
 * that never reach wp() in the first place (wp-admin, cron, xmlrpc.php,
 * WP-CLI). The reason: a pass on a parameter or a parsed variable opens
 * everything that runs later on the same request — Yoast SEO's sitemap on
 * pre_get_posts, WooCommerce's dispatcher on template_redirect at 0 reading
 * $_GET['wc-ajax'] — and such a parameter combines with any other:
 * /?robots=1&wc-ajax=get_refreshed_fragments was the cart fragments,
 * /?ab_mcp_oauth=authorize&sitemap=1 the sitemap, /?robots=1&sitemap=1 the
 * sitemap (Codex, 31.10.2026, rounds 1 and 2). So robots.txt is answered as
 * the template loader answers it, a REST request by the core's own
 * rest_api_loaded(), the OAuth documents and the consent page by their
 * handlers, and a visitor's request never goes on to another plugin. The
 * constants DOING_AJAX and REST_REQUEST decide nothing on the front end: a
 * plugin may define them there (WooCommerce does for ?wc-ajax=), and the
 * requests they really mark never reach these gates.
 *
 * What the protection must never lock, because AlphaBridge itself and the
 * hub come in through it (the list of the survey of 31.10.2026, each with a
 * test of its own; the clauses of frontend_decision() answer them for a
 * visitor, after signed-in users and cookie holders have passed):
 *
 * - The MCP endpoint and every other route under this plugin's REST
 *   namespace: the token is checked in the route's own permission callback,
 *   so on rest_authentication_errors nobody is signed in yet; the OAuth
 *   routes (register, token, revoke) are public by their RFCs. Every site
 *   also publishes its own OAuth metadata there while the sign-in is on, for
 *   sites in a subfolder and for web servers that answer /.well-known/
 *   themselves; public as the documents there: /oauth/authorization-server
 *   and /oauth/protected-resource under /alphabridge/v1.
 * - Every REST request, on the first line: rest_api_loaded() (the core,
 *   wp-includes/rest-api.php) serves on parse_request at priority 10 every
 *   request whose $wp->query_vars['rest_route'] is not empty, set by the
 *   rewrite rule of pretty permalinks or by ?rest_route=. The clause
 *   rest_route is exactly that condition, read from the variable WordPress
 *   parsed and never from the path (a prefix like /wp-json/ decides
 *   nothing), and the gate calls rest_api_loaded() itself (serve()): it has
 *   at priority 1 what it has at 10 (the object the action passes, with the
 *   final query_vars; nothing else of the core hangs on parse_request), it
 *   dies after serving, and gate_rest() decides inside it on
 *   rest_authentication_errors as for every REST request.
 * - The OAuth metadata documents below /.well-known/ and the consent
 *   page /?ab_mcp_oauth=authorize, which AB_MCP_OAuth serves on
 *   template_redirect at priority 0 (serve_well_known() while the sign-in
 *   is on, handle_authorize()). The gate does not pass them and wait for
 *   that: between parse_request and template_redirect the plugins above
 *   answer, and /.well-known/oauth-authorization-server?sitemap=1 or
 *   /?ab_mcp_oauth=authorize&sitemap=1 would be their sitemap, not the
 *   document. It answers them itself (decision serve, serve()), and every
 *   such answer ends the request: handle_authorize() ends with the consent
 *   screen, the redirect to the login, the redirect back to the client or
 *   an error page (each branch exits or wp_die()s). Should a handler
 *   return, the password page follows. Each clause asks the handler's own
 *   decision, so what the gate hands over is exactly what the handler
 *   serves: AB_MCP_OAuth::well_known_answer_of_request() and
 *   AB_MCP_OAuth::is_authorize_request() (?ab_mcp_oauth=0 on any page is
 *   nothing the handler serves, and is the password page; Codex,
 *   31.10.2026). The well-known answer (hotfix 4.10.1) is this site's own
 *   document, the document of another WordPress in a subfolder of the
 *   domain, fetched from it and relayed, a refusal, or none of the
 *   plugin's, decided once per request (a request that passes the gate
 *   gets the same answer from the handler): the gate carries out the very
 *   answer of its context through AB_MCP_OAuth::respond_well_known(), the
 *   executor of the handler too.
 *   Both documents are public (RFC 8414, RFC 9728) and end the request; a
 *   refusal ends a visitor's request with a 404 without content (no
 *   theme, no later handler); «none» (a double slash before the name, the
 *   sign-in off) is the password page. The consent clause holds with themes only, where the
 *   handler would run on template_redirect; on wp-signup.php the password
 *   page as before. On template_redirect the handlers at 0 have answered
 *   already, so the clauses there are for the case that order changes.
 *   Not the rest of /.well-known/: WordPress would answer those with the
 *   theme's 404 page, menus and sidebars included. The hub asks for
 *   /.well-known/alphabridge.json first when it looks for the endpoint of
 *   a site, and reads any status but 200 as «not there» (alphabridge-connect
 *   src/detect.ts, readWellKnown()), so the password page there sends it on
 *   to the probe of the MCP endpoint as a 404 would.
 * - The REST root /wp-json/ (the namespace index): the hub reads it to find
 *   the endpoint; a locked root makes a protected staging site impossible
 *   to link. For a visitor without login and cookie the index is reduced to
 *   the namespaces, which is all the hub reads (alphabridge-connect
 *   src/detect.ts, hasWordPressRest(): ?_fields=namespaces, wp/v2 among
 *   them): the full index names the site, its description, address and
 *   timezone, every route, and links the site logo and icon, which ?_embed
 *   turns into the two media records through an internal dispatch that no
 *   rest_authentication_errors filter sees (index()).
 * - While on, every REST answer carries WordPress's no-cache headers
 *   (rest_send_nocache_headers), not only those of signed-in users: an
 *   answer to a visitor with the cookie must not be stored for the next
 *   visitor without one, and the 401 of everyone else is nothing to keep.
 * - REST requests of signed-in users (Gutenberg and the site editor with
 *   the cookie and the nonce, application passwords): this filter runs
 *   after WordPress's own checks (priority 100), where is_user_logged_in()
 *   is settled, and passes an error of theirs through.
 * - The CORS preflight of a browser (OPTIONS without a method override):
 *   it carries no credentials, and a 401 to it would keep a web app of
 *   another origin from ever sending its authenticated request. The REST
 *   server answers it with headers and the description of the route, never
 *   with content (is_cors_preflight()).
 * - wp-admin, wp-login.php, admin-ajax.php, admin-post.php, wp-cron.php and
 *   xmlrpc.php run no wp(), so neither parse_request nor template_redirect
 *   fires there; the checks on the request constants are kept all the
 *   same, each with its test, so a later change of the hooks cannot lock
 *   them by accident — all but DOING_AJAX, which a plugin may define on a
 *   front-end request (see below). admin-ajax.php and admin-post.php have
 *   a gate of their own on admin_init (below).
 *
 * Where WordPress gives content out without template_redirect (measured on
 * the core, 31.10.2026), the gate hangs a second time:
 *
 * - wp-signup.php, wp-activate.php and wp-trackback.php run wp() without
 *   WP_USE_THEMES; the template loader then skips template_redirect but
 *   still answers is_feed() with do_feed(), so /wp-signup.php?feed=rss2 is
 *   the whole feed. The first line decides there as everywhere, with
 *   $with_themes = wp_using_themes(); the gate also hangs on the action wp,
 *   where it runs only when wp_using_themes() is false
 *   (gate_without_themes()); with themes template_redirect follows and runs
 *   it once. Signed-in users and cookie holders pass there as everywhere, so
 *   the sign-up of a network keeps working for them; a single site's
 *   wp-signup.php redirects to the registration anyway.
 * - wp-links-opml.php loads WordPress without wp() and prints the bookmarks;
 *   the gate runs for it on wp_loaded (gate_script()).
 * - wp-activate.php defines WP_INSTALLING before it loads WordPress, and
 *   wp_get_active_and_valid_plugins() returns nothing while wp_installing()
 *   (wp-includes/load.php): no plugin loads, this one included, and
 *   wp-blog-header.php then serves ?rest_route= and ?feed= before the
 *   script's own redirect. Must-use plugins load all the same
 *   (wp-settings.php loads wp_get_mu_plugins() without that check), so
 *   while the protection is on the plugin keeps a small loader at
 *   WPMU_PLUGIN_DIR/alphabridge-preview-protection.php (loader_source()),
 *   which does something only under wp_installing(), with this plugin
 *   active, its files in place and the protection on: it loads this class
 *   and hooks the gates. It does so on plugins_loaded (priority 0), which
 *   fires under WP_INSTALLING as well, after the must-use and the network
 *   plugins (wp-settings.php): a network-activated plugin that bundles this
 *   core (the Pro add-on) has loaded the classes by then and hooks the
 *   gates itself on init, so the loader only calls hook() and requires
 *   nothing whose class exists (a second copy of the core from another
 *   folder would be a fatal error). Written on switching on and on activation, kept
 *   current on every load (hook()), removed on switching off, on
 *   deactivation and by uninstall.php; on a network it stays while another
 *   site's protection is on, since the folder is shared. Where the folder
 *   cannot be written, the protection goes on all the same and the tool
 *   and the settings page say so, with the file to create by hand.
 * - robots.txt is answered only on the way with themes: without themes the
 *   template loader prints robots.txt and returns to the script, and
 *   wp-signup.php then renders its page with the theme's header and footer;
 *   so gate_without_themes() and the loader's gates do not exempt it. With
 *   themes the gate answers it itself (serve(): do_action( 'do_robots' )
 *   and exit, as the template loader does), so the filter robots_txt and
 *   the plugins on it work as always, and whatever else the address carries
 *   (/?robots=1&sitemap=1, /?robots=1&wc-ajax=…) reaches no later handler.
 *   On template_redirect is_robots() decides; on parse_request WP_Query has
 *   not run yet, so the gate reads the query var robots WordPress parsed,
 *   as WP_Query will ('' !== $qv['robots']).
 * - Embeds (/embed/, ?embed=true), previews (?p=…&preview=true) and the
 *   feeds of index.php load the template loader with themes and so pass
 *   template_redirect. wp-comments-post.php prints no content of the site.
 *   xmlrpc.php stays open: its reads need a login, and pingback.ping, which
 *   needs none, answers no visitor's browser; a signed-in XML-RPC client
 *   carries no cookie, so a lock there would hit the clients and spare
 *   nobody. Files under /wp-content/ never reach PHP.
 *
 * admin-ajax.php and admin-post.php run no wp() either, and their nopriv
 * actions (wp_ajax_nopriv_*, admin_post_nopriv_*) are where plugins and
 * themes print content for visitors: «load more» and endless scrolling, an
 * AJAX search with titles and excerpts, the cart fragments of a shop. The
 * core's own nopriv actions print none (measured on the core, 31.10.2026),
 * and an earlier version of this header said so of all of them, measured
 * on the core alone. So a gate of its own hangs on admin_init at priority 1
 * (gate_admin(), ADMIN_PRIORITY), the action both scripts fire before they
 * dispatch the action: after a handler a plugin put at 0 on purpose, before
 * the plugins at the default priority 10, where handlers on admin_init print
 * downloads and exports. It decides only while AJAX runs (wp_doing_ajax())
 * or the script is admin-post.php ($pagenow): the pages of wp-admin send a
 * visitor to the login themselves (admin_decision()). A signed-in user and
 * a cookie holder pass, so the AJAX a page makes from the browser after the
 * password was entered works; so do the two nopriv actions of the core by
 * name, heartbeat and generate-password (the password suggestion of the
 * reset form on wp-login.php), which print no content of the site
 * (CORE_NOPRIV). Everyone else: for AJAX «0» with 401, as admin-ajax.php
 * answers an action nobody handles; for admin-post.php the password page,
 * whose form posts to the home page, since this gate takes no password.
 * AlphaBridge has no nopriv action of its own (tests/StagingCardTest.php
 * holds that) and the connection check asks neither script. The front-end
 * gates have no clause for DOING_AJAX: admin-ajax.php never reaches them,
 * and a plugin may define the constant on a front-end request, as
 * WooCommerce does on init for its ?wc-ajax= (served on template_redirect
 * at 0), where it would have opened /?sitemap=1&wc-ajax=… to the sitemap
 * (Codex, 31.10.2026); so ?wc-ajax= goes through wp(), meets the first
 * line on parse_request and is locked for a visitor without login and
 * cookie like every front-end request, which is what the lock of the
 * nopriv actions means for a shop's cart fragments as well. The cookie is
 * set for COOKIEPATH and, where it differs, SITECOOKIEPATH (cookie_paths()),
 * so a visitor who entered the password reaches the two admin scripts under
 * the WordPress folder too.
 * - robots.txt: a crawler that finds it behind a password takes the whole
 *   site as it likes; WordPress answers it as on every site, also with
 *   blog_public 0 (do_robots(): wp-admin disallowed, nothing else). What
 *   keeps the pages out of an index is their 401 and noindex.
 * - A visitor with a valid cookie, also for the REST calls a page makes
 *   from the browser (a shop's Store API, forms).
 *
 * The password page answers 401, not 200, and every front-end answer while
 * the protection is on carries DONOTCACHEPAGE and nocache_headers(): a page
 * cache stores 200 answers and would hand the page a visitor with the cookie
 * saw to everyone after. The page cache of the supported caching plugins is
 * emptied when the protection goes on and when it goes off
 * (AB_MCP_Page_Cache::purge_site()). Caches outside PHP (a host cache,
 * Cloudflare APO, a CDN) are not reached, and files under
 * /wp-content/uploads/ are delivered by the web server without PHP: the
 * tool and the settings page say both (limits()).
 *
 * The password page carries X-AB-MCP: preview-protection, the header the
 * authorization endpoint marks its answer with (there "authorize"), and no
 * other answer of the protection does (send_mark()): a check of the site
 * from outside tells this page from a 401 of an HTTP login or another
 * plugin by it.
 *
 * Switching on remembers the site's blog_public and sets it to 0, so
 * WordPress itself adds noindex and disables its sitemaps, the line in
 * robots.txt that names them with it (the rest of that file stays as it is);
 * switching off writes the remembered value back, never a plain 1. Neither
 * where the options table may be the live site's (own_table(),
 * search_engines()). X-Robots-Tag: noindex, nofollow goes on every
 * front-end answer while on: through wp_headers where WP::send_headers()
 * runs, and from the gates themselves where an answer ends before it or
 * without it (parse_request, wp-links-opml.php, the two admin scripts;
 * send_robots_header()). Deactivating the plugin takes the
 * gates with it, so it writes the remembered value back as well, notes that
 * it did (restored) and keeps the state; activating it again sets 0 once
 * more, taking the value found as the new remembered one where the note is
 * there (a 0 set by hand while deactivated is a choice), and keeping the
 * old one where it is not (the 0 is this plugin's own, left by a
 * deactivation whose hook never ran); on a network both run on every site,
 * leaving out a site where the plugin stays active the other way (a local
 * activation under a network-wide deactivation, a network activation under
 * a local one: WordPress keeps the other activation, and the protection
 * runs on; the hooks fire before WordPress writes the activation options,
 * so both still show) (on_deactivate(), on_activate()). uninstall.php writes the value back
 * before it removes the option. A deactivated plugin that left «discouraged»
 * behind would be a change nobody can see the reason for.
 *
 * The password is generated here. Its hash is what a visitor is checked
 * against; beside it the password is stored sealed (seal()), so that whoever
 * manages the site can see it again while the copy is shared
 * (share_password()), and the seal goes with the sharing. The cookie is an HMAC
 * over the hash with the site's salt, so a new password makes every cookie
 * invalid at once; on a network it carries the id of the site in its name,
 * since every site of a sub-directory network shares the network's cookie
 * path (cookie_name()). A shared password identifies nobody.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Preview_Protection
 */
class AB_MCP_Preview_Protection {

	/**
	 * Key of the state in AB_MCP_Settings::OPT_OPTIONS (the option
	 * ab_mcp_options, which uninstall.php removes).
	 */
	const KEY = 'preview_protection';

	/**
	 * Name of the cookie a visitor gets after entering the password; on a
	 * network with the id of the site appended (cookie_name()).
	 */
	const COOKIE = 'ab_mcp_preview';

	/**
	 * How long the cookie lasts, at most: never longer than the sharing it
	 * was given in (cookie_end()).
	 */
	const COOKIE_DAYS = 14;

	/**
	 * How many days a sharing lasts in the free edition (share_days()).
	 */
	const SHARE_DAYS = 3;

	/**
	 * What stands in place of the hash while the copy is private: no hash of
	 * any password. verify_password() and cookie_valid() refuse it by name;
	 * the record still counts as switched on for whatever reads it alone
	 * (AB_MCP_Settings::preview_stored_on(), the loader, uninstall.php).
	 */
	const LOCKED = '!';

	/**
	 * The seal of a shared password (seal()): the version it begins with,
	 * and the purpose its key is derived for.
	 */
	const SEAL     = 'v1:';
	const SEAL_KEY = 'ab-mcp-preview-share-v1';

	/**
	 * Name of the password field of the password page.
	 */
	const FIELD = 'ab_mcp_preview_password';

	/**
	 * Length of a generated password, and the characters it is made of:
	 * letters and digits without the ones people confuse when they read a
	 * password aloud (0 and O, 1, l and I).
	 */
	const PASSWORD_LENGTH   = 16;
	const PASSWORD_ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

	/**
	 * Priority on parse_request: after handlers at 0 (WooCommerce's wc-api),
	 * before rest_api_loaded() and the plugins at the default priority 10,
	 * and before everything WP::main() does after parse_request (the query
	 * with pre_get_posts, where Yoast SEO answers its sitemaps).
	 */
	const PARSE_PRIORITY = 1;

	/**
	 * Priority on template_redirect: after AB_MCP_OAuth's handlers at 0
	 * (the well-known documents and the consent page), before
	 * redirect_canonical at 10.
	 */
	const TEMPLATE_PRIORITY = 1;

	/**
	 * Priority on admin_init, which admin-ajax.php and admin-post.php fire
	 * before they dispatch the action: after a handler at 0, before the
	 * plugins at the default priority 10, where handlers on admin_init print
	 * downloads and exports.
	 */
	const ADMIN_PRIORITY = 1;

	/**
	 * The nopriv actions of the core (admin-ajax.php) a visitor keeps:
	 * heartbeat and generate-password (the password suggestion of the reset
	 * form on wp-login.php); neither prints content of the site.
	 */
	const CORE_NOPRIV = array( 'heartbeat', 'generate-password' );

	/**
	 * Priority on rest_authentication_errors: after WordPress's
	 * rest_application_password_check_errors (90) and
	 * rest_cookie_check_errors (100), so is_user_logged_in() is settled.
	 */
	const REST_PRIORITY = 110;

	/**
	 * The value of X-Robots-Tag while the protection is on.
	 */
	const ROBOTS = 'noindex, nofollow';

	/**
	 * The mark of the password page (send_mark()): the header the
	 * authorization endpoint marks its answer with (AB_MCP_OAuth::MARK_HEADER,
	 * there with "authorize"), here with MARK. A constant of its own, not a
	 * reference: the must-use loader loads this class without AB_MCP_OAuth
	 * (loader_source()), and wp-activate.php shows the password page there.
	 */
	const MARK_HEADER = 'X-AB-MCP';
	const MARK        = 'preview-protection';

	/**
	 * Id of the section on the settings page.
	 */
	const ANCHOR = 'ab-preview';

	/**
	 * File name of the must-use loader under WPMU_PLUGIN_DIR, and the
	 * version of its source: raised whenever loader_source() changes, so a
	 * loader an earlier version wrote is replaced (hook()).
	 */
	const LOADER_FILE    = 'alphabridge-preview-protection.php';
	const LOADER_VERSION = 3;

	/**
	 * Where a change came from; the copy itself as it connected (arrive()).
	 */
	const SOURCE_TOOL = 'tool';
	const SOURCE_FORM = 'form';
	const SOURCE_COPY = 'copy';

	/** @var bool Whether WP Staging asked in this request and got the answer that our page stands in place of its login (replaces_login()). */
	private static $login_replaced = false;

	/**
	 * Wire the gates and the header. Called once from the plugin bootstrap,
	 * on init.
	 */
	public static function hook() {
		// A sharing that is over goes, one that runs follows the edition. The
		// loader for the requests WordPress serves without plugins, kept
		// current: a loader of an earlier version is replaced, a missing one
		// written. Neither under wp_installing(), where this very loader runs
		// and the plugin that sets the edition is not there.
		if ( ! wp_installing() && self::is_on() ) {
			self::settle();
			self::write_loader();
		}
		// The first line, once WordPress has parsed the request; the two
		// below are the second, for a request that arrives without
		// parse_request (do_parse_request filtered to false).
		add_action( 'parse_request', array( __CLASS__, 'gate_parse_request' ), self::PARSE_PRIORITY );
		add_action( 'template_redirect', array( __CLASS__, 'gate_frontend' ), self::TEMPLATE_PRIORITY );
		add_action( 'wp', array( __CLASS__, 'gate_without_themes' ) );
		add_action( 'wp_loaded', array( __CLASS__, 'gate_script' ) );
		add_action( 'admin_init', array( __CLASS__, 'gate_admin' ), self::ADMIN_PRIORITY );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'gate_rest' ), self::REST_PRIORITY );
		add_filter( 'rest_index', array( __CLASS__, 'index' ), 10, 2 );
		add_filter( 'rest_send_nocache_headers', array( __CLASS__, 'nocache' ) );
		add_filter( 'wp_headers', array( __CLASS__, 'headers' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
	}

	/**
	 * The sign in the admin bar (Thomas 19.12., point d): until when this
	 * site is shared, else that visitors cannot see it, while the protection
	 * applies at this address (not for one that came with a copy), for those
	 * who manage the site, as a link to its place on the page «Staging».
	 * A plain text node: nothing loads, from here or from outside.
	 *
	 * @param object $bar WP_Admin_Bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! is_object( $bar ) || ! method_exists( $bar, 'add_node' ) || ! current_user_can( 'manage_options' ) || ! self::is_on() ) {
			return;
		}
		$state = self::state();
		$bar->add_node(
			array(
				'id'    => 'ab-mcp-password-protection',
				'title' => esc_html( $state['shared'] ? self::shared_text( $state['until'] ) : __( 'Private: visitors cannot see this site', 'alphabridge-mcp' ) ),
				'href'  => AB_MCP_Guidance::settings_url( self::ANCHOR ),
			)
		);
	}

	/**
	 * Activation: a protection left on when the plugin was deactivated
	 * (on_deactivate() wrote the visibility back and kept the state) takes
	 * the visibility again, on every site of a network when activated for
	 * the network. The value found is remembered anew where the deactivation
	 * noted that it wrote the old one back (restored): whatever stands there
	 * now, a 0 included, is a choice made while the plugin was off. Without
	 * the note (a deactivation whose hook never ran) a 0 is this plugin's
	 * own and the remembered value stays; any other value is remembered.
	 *
	 * @param bool $network_wide Activated for the whole network.
	 */
	public static function on_activate( $network_wide = false ) {
		self::each_site(
			(bool) $network_wide,
			static function () use ( $network_wide ) {
				$state = self::state();
				if ( ! $state['on'] ) {
					return;
				}
				// Active here the other way already: the protection runs,
				// nothing to remember or set again.
				if ( $network_wide ? self::active_locally() : self::active_network() ) {
					return;
				}
				$before = get_option( 'blog_public', '1' );
				if ( self::own_table() && is_scalar( $before ) && ( $state['restored'] || '0' !== (string) $before ) ) {
					self::write(
						array(
							'blog_public' => (string) $before,
							'restored'    => false,
						)
					);
				} else {
					self::write( array( 'restored' => false ) );
				}
				self::search_engines( 0 );
				self::write_loader();
				AB_MCP_Page_Cache::purge_site();
			}
		);
	}

	/**
	 * Deactivation: the gates are gone, so the remembered visibility goes
	 * back and the state notes it (restored); the state (hash and all) stays
	 * for the next activation, as the plugin keeps its other settings. On
	 * every site of a network when deactivated for the network. The page
	 * cache is emptied, so no password page is served from it after. The
	 * loader goes too, once no site of the network runs the protection any
	 * more (running_anywhere()).
	 *
	 * @param bool $network_wide Deactivated for the whole network.
	 */
	public static function on_deactivate( $network_wide = false ) {
		self::each_site(
			(bool) $network_wide,
			static function () use ( $network_wide ) {
				$state = self::state();
				if ( ! $state['on'] ) {
					return;
				}
				// Still active here the other way: the protection runs on,
				// the visibility stays.
				if ( $network_wide ? self::active_locally() : self::active_network() ) {
					return;
				}
				if ( null !== $state['blog_public'] ) {
					self::search_engines( $state['blog_public'] );
				}
				self::write( array( 'restored' => self::own_table() ) );
				AB_MCP_Page_Cache::purge_site();
			}
		);
		// The loader stays while a site of the network runs the protection:
		// one left out above (active the other way), or one deactivated
		// another time and still running.
		if ( ! is_multisite() || ! self::running_anywhere() ) {
			self::remove_loader();
		}
	}

	/**
	 * Run a step on this site, or on every site of the network when asked
	 * for the network: the state and blog_public are per site. Every site,
	 * not the hundred get_sites() stops at by default (as uninstall.php).
	 *
	 * @param bool     $network_wide Every site of the network.
	 * @param callable $step         What to do on each site.
	 */
	private static function each_site( $network_wide, $step ) {
		if ( ! $network_wide || ! is_multisite() ) {
			$step();
			return;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( (array) $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			$step();
			restore_current_blog();
		}
	}

	/* ------------------------------------------------------------ state */

	/**
	 * The stored state, in a known shape. Anything other than exactly true
	 * under 'on' with a hash reads as off: a broken record never locks. A
	 * protection switched on that does not apply at this address
	 * (AB_MCP_Settings::preview_applies(): it came with the database of a
	 * staging copy pushed to the live site, or from another address without
	 * a pair) reads as off and inherited; the gates read on alone.
	 *
	 * On is private or shared, and this is the one place that says which:
	 * every gate takes the hash from here, and it is the hash of a password
	 * only while the sharing runs (sharing()), LOCKED otherwise. So a
	 * sharing ends at its second on every way at once, without a scheduled
	 * event, and what is unclear is closed.
	 *
	 * @param int|null $now Unix time; null for now.
	 * @return array{on:bool,inherited:bool,shared:bool,until:int,ended:int,hash:string,blog_public:string|null,since:int,user_id:int,user_login:string,source:string,restored:bool}
	 *               until: the end of the sharing that runs, 0 for none (or
	 *               for no sharing); ended: when this copy was last shared
	 *               until, 0 while it is shared and where it never was.
	 */
	public static function state( $now = null ) {
		$raw = AB_MCP_Settings::get( self::KEY, array() );
		$raw = is_array( $raw ) ? $raw : array();
		$out = array(
			'on'          => false,
			'inherited'   => false,
			'shared'      => false,
			'until'       => 0,
			'ended'       => 0,
			'hash'        => isset( $raw['hash'] ) && is_string( $raw['hash'] ) ? $raw['hash'] : '',
			'blog_public' => array_key_exists( 'blog_public', $raw ) && is_scalar( $raw['blog_public'] ) ? (string) $raw['blog_public'] : null,
			'since'       => isset( $raw['since'] ) ? (int) $raw['since'] : 0,
			'user_id'     => isset( $raw['user_id'] ) ? (int) $raw['user_id'] : 0,
			'user_login'  => isset( $raw['user_login'] ) && is_string( $raw['user_login'] ) ? $raw['user_login'] : '',
			'source'      => isset( $raw['source'] ) && is_string( $raw['source'] ) ? $raw['source'] : '',
			'restored'    => ! empty( $raw['restored'] ),
		);
		$stored           = AB_MCP_Settings::preview_stored_on( $raw );
		$out['on']        = $stored && AB_MCP_Settings::preview_applies( $raw );
		$out['inherited'] = $stored && ! $out['on'];
		if ( $out['on'] ) {
			$out = array_merge( $out, self::sharing( $raw, null === $now ? time() : (int) $now ) );
		}
		if ( ! $out['shared'] && '' !== $out['hash'] ) {
			$out['hash'] = self::LOCKED;
		}
		return $out;
	}

	/**
	 * The sharing a stored record holds, at a time: whether it runs, until
	 * when, or when it ended. It is over from the second it names on
	 * (now >= until). Until 0 is a sharing without an end, which only an
	 * edition without one has (share_days() 0): elsewhere it is closed until
	 * settle() has stored an end. An end that does not read is over, in
	 * every edition.
	 *
	 * @param array $raw The record as stored.
	 * @param int   $now Unix time.
	 * @return array{shared:bool,until:int,ended:int}
	 */
	private static function sharing( array $raw, $now ) {
		$out = array(
			'shared' => false,
			'until'  => 0,
			'ended'  => 0,
		);
		if ( ! self::of_this_copy( $raw ) ) {
			return $out;
		}
		if ( self::LOCKED === $raw['hash'] ) {
			$out['ended'] = isset( $raw['ended'] ) ? (int) $raw['ended'] : 0;
			return $out;
		}
		$until = isset( $raw['until'] ) && is_int( $raw['until'] ) && $raw['until'] >= 0 ? $raw['until'] : null;
		if ( 0 === $until ? 0 === self::share_days() : null !== $until && $now < $until ) {
			$out['shared'] = true;
			$out['until']  = $until;
		} else {
			$out['ended'] = $until ? $until : $now;
		}
		return $out;
	}

	/**
	 * Was the sharing in a record made on this very copy? The record holds
	 * the copy it was made on (this_copy()); a copy at another address, and
	 * one cloned again after its database went to the live site (at the same
	 * address, AB_MCP_Settings::cloned_after_push()), begin without it, also
	 * where they have the same salts and so could check the same password.
	 *
	 * @param array $raw The record as stored.
	 * @return bool
	 */
	private static function of_this_copy( array $raw ) {
		$copy = self::this_copy();
		return '' !== $copy && isset( $raw['share_of'] ) && is_string( $raw['share_of'] ) && hash_equals( $copy, $raw['share_of'] ) && ! AB_MCP_Settings::cloned_after_push();
	}

	/**
	 * What names this copy: the mark of its address, and the value a copy
	 * cloned again was given (AB_MCP_Settings::store_copy()).
	 *
	 * @return string '' where the option home names no site.
	 */
	private static function this_copy() {
		$mark    = AB_MCP_Settings::this_site_mark();
		$staging = AB_MCP_Settings::get( AB_MCP_Settings::KEY_STAGING, array() );
		$again   = is_array( $staging ) && isset( $staging[ AB_MCP_Settings::COPY ]['id'] ) && is_string( $staging[ AB_MCP_Settings::COPY ]['id'] ) ? $staging[ AB_MCP_Settings::COPY ]['id'] : '';
		return '' === $mark || '' === $again ? $mark : $mark . '|' . $again;
	}

	/**
	 * Is the protection on?
	 *
	 * @return bool
	 */
	public static function is_on() {
		return self::state()['on'];
	}

	/**
	 * How many days a sharing lasts: SHARE_DAYS in the free edition; a filter
	 * may give another whole number from 0, 0 for «until the person makes the
	 * copy private again». Read when the copy is shared, and at every load,
	 * where a sharing that runs follows it (settle()).
	 *
	 * @return int
	 */
	public static function share_days() {
		/**
		 * How many days a staging copy stays shared; 0 shares it until a
		 * person makes it private again. To be set before init, where a
		 * sharing that runs is fitted to it.
		 *
		 * @since 4.23.0
		 *
		 * @param int $days 3.
		 */
		$days = apply_filters( 'ab_mcp_preview_share_days', self::SHARE_DAYS );
		return is_numeric( $days ) && (int) $days >= 0 ? (int) $days : self::SHARE_DAYS;
	}

	/**
	 * Share this staging copy: always with a new password, so the one before
	 * and every browser it opened are out at once, for share_days() days from
	 * now. An open copy is closed with it. The password is given only where
	 * the record reads back as stored.
	 *
	 * @param int         $user_id Who shares.
	 * @param string      $source  SOURCE_TOOL or SOURCE_FORM.
	 * @param string|null $shown   fingerprint() of the page the click came
	 *                             from; null where none was shown.
	 * @return array{changed:bool,password:string,until:int,error:string,loader?:array,page_cache:array}
	 *               error: why nothing was shared, '' where it was
	 *               (refusal(); store: it did not read back).
	 */
	public static function share( $user_id, $source, $shown = null ) {
		// Made first, as the hash takes its time: the lock is held for the
		// decision and its record alone.
		$password = self::generate_password();
		$hash     = self::hash_password( $password );
		$seal     = self::seal( $password );
		$done     = self::decided(
			static function () use ( $user_id, $source, $shown, $password, $hash, $seal ) {
				$why = self::refusal( $shown );
				if ( '' !== $why ) {
					return self::outcome( $why );
				}
				$state  = self::state();
				$days   = self::share_days();
				$until  = 0 === $days ? 0 : time() + $days * DAY_IN_SECONDS;
				$stored = self::store(
					array(
						'on'             => true,
						'hash'           => $hash,
						'blog_public'    => self::remembered( $state ),
						'until'          => $until,
						'share_password' => $seal,
						'share_of'       => self::this_copy(),
					),
					(int) $user_id,
					(string) $source
				);
				if ( ! $stored || ! self::state()['shared'] ) {
					return self::outcome( 'store' );
				}
				return array_merge(
					self::closed_now( $state ),
					array(
						'password' => $password,
						'until'    => $until,
					)
				);
			}
		);
		return null === $done ? self::outcome( 'store' ) : $done;
	}

	/**
	 * Make this staging copy private: no password and no browser that was let
	 * in opens it any more, only an account does; the seal goes. Never opens
	 * anything: a copy that was open is closed, one that is private stays so.
	 *
	 * @param int         $user_id Who.
	 * @param string      $source  SOURCE_TOOL or SOURCE_FORM.
	 * @param string|null $shown   As for share().
	 * @return array{changed:bool,password:string,until:int,error:string,loader?:array,page_cache:array}
	 *               As share(), without a password. changed false and error ''
	 *               where the copy is private already.
	 */
	public static function make_private( $user_id, $source, $shown = null ) {
		$done = self::decided(
			static function () use ( $user_id, $source, $shown ) {
				$why = self::refusal( $shown );
				if ( '' !== $why ) {
					return self::outcome( $why );
				}
				$state = self::state();
				if ( $state['on'] && ! $state['shared'] ) {
					self::settle_now();
					return self::outcome( '' );
				}
				return self::close( $state, (int) $user_id, (string) $source );
			}
		);
		return null === $done ? self::outcome( 'store' ) : $done;
	}

	/**
	 * Store this copy as private, for a caller that holds the lock and asked
	 * whether it may be (refusal()).
	 *
	 * @param array  $state   state() before.
	 * @param int    $user_id Who.
	 * @param string $source  Where from.
	 * @return array As make_private().
	 */
	private static function close( array $state, $user_id, $source ) {
		$stored = self::store(
			array_merge(
				array(
					'on'          => true,
					'hash'        => self::LOCKED,
					'blog_public' => self::remembered( $state ),
				),
				$state['shared'] ? self::last_end( time() ) : array()
			),
			$user_id,
			$source
		);
		$after = self::state();
		return $stored && $after['on'] && ! $after['shared'] ? self::closed_now( $state ) : self::outcome( 'store' );
	}

	/**
	 * A staging copy that connected with its live site makes itself private
	 * (AB_MCP_Sync_Copy, which holds the lock, read the settings anew and
	 * empties the page cache once the lock is free). Never outside a staging
	 * copy confirmed at this address (refusal()). A decision since the role
	 * stands here stays: private, shared or open. One from before came along
	 * with the database of the live site and is none for this copy.
	 *
	 * @param int $user_id Who made the copy.
	 * @return bool Whether nothing is left to do; false where this is no
	 *              staging copy, or it did not read back as private.
	 */
	public static function arrive( $user_id ) {
		if ( '' !== self::refusal( null ) ) {
			return false;
		}
		$state = self::state();
		if ( $state['since'] < AB_MCP_Staging::record()['role']['at'] ) {
			return '' === self::close( $state, (int) $user_id, self::SOURCE_COPY )['error'];
		}
		if ( $state['on'] && self::SOURCE_COPY === $state['source'] ) {
			// Its own, of a request that may have ended right after the record.
			self::closed_now( array( 'on' => false ) );
		}
		return true;
	}

	/**
	 * One decision about the protection, looked at past the cache of this
	 * request and written under the lock of the staging copy
	 * (AB_MCP_Staging::locked()): of two at the same moment the second sees
	 * the first, or decides nothing. The page cache is emptied after the
	 * lock, as that takes its time.
	 *
	 * @param callable $body Decides and writes; gives what changed, as share() or disable().
	 * @return array|null What it gave; null where another request holds the lock.
	 */
	private static function decided( callable $body ) {
		if ( class_exists( 'AB_MCP_Staging' ) ) {
			// Takes the same lock, so before it: a copy cloned again gets its
			// own value first, so that a sharing is bound to it.
			AB_MCP_Staging::at_shutdown();
		}
		$done = self::locked( $body );
		if ( ! is_array( $done ) ) {
			return null;
		}
		if ( $done['changed'] ) {
			$done['page_cache'] = AB_MCP_Page_Cache::purge_site();
		}
		return $done;
	}

	/**
	 * Run a write of the record under the lock of the staging copy, on the
	 * settings read past the cache; nothing runs where another holds it.
	 *
	 * @param callable $body The write.
	 * @return mixed What it gives; a WP_Error where the lock is held.
	 */
	private static function locked( callable $body ) {
		$fresh = static function () use ( $body ) {
			AB_MCP_Settings::forget_cached();
			return $body();
		};
		return class_exists( 'AB_MCP_Staging' ) ? AB_MCP_Staging::locked( $fresh ) : $fresh();
	}

	/**
	 * Why this site is not shared or made private now, '' where it may be.
	 * Only a staging copy, its role confirmed at this address: a live site is
	 * never closed here, whoever asks; what is on there can only go off
	 * (disable(), keep()). And only on what the page showed: where someone
	 * decided since, an old page changes nothing. Asked under the lock
	 * (decided()).
	 *
	 * @param string|null $shown As for share().
	 * @return string '', not_staging or stale.
	 */
	private static function refusal( $shown ) {
		if ( ! class_exists( 'AB_MCP_Staging' ) || AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return 'not_staging';
		}
		return self::as_shown( $shown ) ? '' : 'stale';
	}

	/**
	 * Does what a page showed still stand (fingerprint())?
	 *
	 * @param string|null $shown As for share().
	 * @return bool
	 */
	private static function as_shown( $shown ) {
		return null === $shown || hash_equals( self::fingerprint(), (string) $shown );
	}

	/**
	 * What names the last decision about the protection, for a form that
	 * shows its state: another one after every sharing, making private and
	 * switching off (store()), the same after a sharing merely ran out.
	 *
	 * @return string '' where nothing was decided yet.
	 */
	public static function fingerprint() {
		$raw = AB_MCP_Settings::get( self::KEY, array() );
		return is_array( $raw ) && isset( $raw['turn'] ) && is_string( $raw['turn'] ) ? $raw['turn'] : '';
	}

	/**
	 * What share() and make_private() give where nothing changed.
	 *
	 * @param string $error Why, '' where nothing was to do.
	 * @return array{changed:bool,password:string,until:int,error:string,page_cache:array}
	 */
	private static function outcome( $error ) {
		return array(
			'changed'    => false,
			'password'   => '',
			'until'      => 0,
			'error'      => $error,
			'page_cache' => array(
				'purged' => array(),
				'failed' => array(),
			),
		);
	}

	/**
	 * What follows once the record is stored: search engines stay away where
	 * the site was open before, and the loader stands. The page cache is
	 * emptied after (decided()), as a page a visitor gets is another one now.
	 *
	 * @param array $before state() before.
	 * @return array{changed:bool,password:string,until:int,error:string,loader:array,page_cache:array}
	 */
	private static function closed_now( array $before ) {
		if ( ! $before['on'] ) {
			self::search_engines( 0 );
		}
		return array_merge(
			self::outcome( '' ),
			array(
				'changed' => true,
				'loader'  => self::loader_status( self::write_loader() ),
			)
		);
	}

	/**
	 * The search engine visibility to give back when the protection goes off:
	 * the one remembered while it is on, else the one that stands now, as
	 * stored, so that '1', 1 or '' go back as they were. Over an inherited
	 * protection the 0 of blog_public is its own, so the value it remembered
	 * stays remembered. Nothing where search_engines() leaves it alone: what
	 * was not changed is not given back, by uninstall.php neither.
	 *
	 * @param array $state state().
	 * @return string|null
	 */
	private static function remembered( array $state ) {
		if ( $state['on'] ) {
			return $state['blog_public'];
		}
		if ( ! self::own_table() ) {
			return null;
		}
		$before = get_option( 'blog_public', '1' );
		$before = is_scalar( $before ) ? (string) $before : '1';
		return $state['inherited'] && null !== $state['blog_public'] && '0' === $before ? $state['blog_public'] : $before;
	}

	/**
	 * Set the search engine visibility (blog_public): the one place of this
	 * class that writes it. Not where own_table() does not hold.
	 *
	 * @param int|string $value The value.
	 * @return bool Whether it stands so.
	 */
	private static function search_engines( $value ) {
		if ( ! self::own_table() ) {
			return false;
		}
		update_option( 'blog_public', $value );
		$now = get_option( 'blog_public' );
		return is_scalar( $now ) && (string) $now === (string) $value;
	}

	/**
	 * Is the options table this site's own for certain? Not where its row
	 * home does not name the address this site runs at
	 * (AB_MCP_Sync_Copy::own()): then this may be a copy on the very table of
	 * its live site, where blog_public is the live site's. A copy with a
	 * table of its own and another address in wp-config.php looks the same,
	 * so nothing is refused there: its visitors get the 401 and noindex of
	 * the protection as everywhere, only this setting stays as it is.
	 *
	 * @return bool
	 */
	private static function own_table() {
		return ! class_exists( 'AB_MCP_Sync_Copy' ) || ! class_exists( 'AB_MCP_Sync_Order' ) || '' !== AB_MCP_Sync_Copy::own();
	}

	/**
	 * What switching off gives back to the search engines: the value
	 * remembered, null where there is none or this class leaves the setting
	 * alone (search_engines()).
	 *
	 * @return string|null
	 */
	public static function gives_back() {
		$before = self::state()['blog_public'];
		return null !== $before && self::own_table() ? $before : null;
	}

	/**
	 * The fields that keep when a sharing of this copy ended.
	 *
	 * @param int $ended Unix time.
	 * @return array{ended:int,share_of:string}
	 */
	private static function last_end( $ended ) {
		return array(
			'ended'    => (int) $ended,
			'share_of' => self::this_copy(),
		);
	}

	/**
	 * At every load, while a password is stored: a sharing that is over
	 * becomes private in the record too, and hash and seal of its password
	 * go; one that runs follows the edition (share_days()): without an end
	 * where the edition has none, and where an edition without one is gone,
	 * share_days() days from now. The end is looked at first, so one that is
	 * over never runs again. Decided on again under the lock (locked())
	 * before it is written; where another request holds that, the next load
	 * does it. Nothing here opens or closes a site: state() reads the end
	 * itself.
	 */
	private static function settle() {
		if ( null !== self::settled() ) {
			self::locked( static fn() => self::settle_now() );
		}
	}

	/**
	 * The write of settle(), for a caller that holds the lock.
	 */
	private static function settle_now() {
		$record = self::settled();
		if ( null !== $record ) {
			AB_MCP_Settings::set( self::KEY, $record );
		}
	}

	/**
	 * The record as settle() has to store it, null where it stands so.
	 *
	 * @return array|null
	 */
	private static function settled() {
		$raw = AB_MCP_Settings::get( self::KEY, array() );
		if ( ! self::is_on() || self::LOCKED === $raw['hash'] ) {
			return null;
		}
		$days    = self::share_days();
		$sharing = self::sharing( $raw, time() );
		if ( 0 !== $days && isset( $raw['until'] ) && 0 === $raw['until'] && self::of_this_copy( $raw ) ) {
			// Of an edition without an end that is gone.
			$raw['until'] = time() + $days * DAY_IN_SECONDS;
			return $raw;
		}
		if ( $sharing['shared'] ) {
			if ( 0 !== $days || 0 === $sharing['until'] ) {
				return null;
			}
			$raw['until'] = 0;
			return $raw;
		}
		unset( $raw['until'], $raw['share_password'], $raw['share_of'] );
		$raw['hash'] = self::LOCKED;
		return $sharing['ended'] > 0 ? array_merge( $raw, self::last_end( $sharing['ended'] ) ) : $raw;
	}

	/**
	 * Switch the protection off: the remembered blog_public goes back as it
	 * was, the hash goes (so every cookie dies), the page cache is emptied
	 * once more, since caches that do store a 401 would keep the password
	 * page. An inherited protection goes the same way, but gives the
	 * remembered value back only where its 0 still stands: a setting made
	 * since stays.
	 *
	 * @param int         $user_id Who switches.
	 * @param string      $source  SOURCE_TOOL or SOURCE_FORM.
	 * @param string|null $shown   As for share().
	 * @return array{changed:bool,blog_public:string|null,page_cache:array,kept?:true,stale?:true} As switch_off().
	 */
	public static function disable( $user_id, $source, $shown = null ) {
		return self::switch_off( (int) $user_id, (string) $source, true, $shown );
	}

	/**
	 * «Keep them blocked» (F2, kept_away()): an inherited protection
	 * goes as with disable(), the hash, the loader and the page cache, but
	 * blog_public stays as it is, a 0 included. Changes nothing where the
	 * protection applies or none is stored.
	 *
	 * @param int         $user_id Who switches.
	 * @param string      $source  SOURCE_TOOL or SOURCE_FORM.
	 * @param string|null $shown   As for share().
	 * @return array{changed:bool,blog_public:string|null,page_cache:array,kept?:true,stale?:true} As switch_off().
	 */
	public static function keep( $user_id, $source, $shown = null ) {
		return self::switch_off( (int) $user_id, (string) $source, false, $shown );
	}

	/**
	 * The body of disable() and keep().
	 *
	 * @param int         $user_id Who switches.
	 * @param string      $source  SOURCE_TOOL or SOURCE_FORM.
	 * @param bool        $restore Give the remembered blog_public back (disable()).
	 * @param string|null $shown   As for share().
	 * @return array{changed:bool,blog_public:string|null,page_cache:array,kept?:true,stale?:true} kept: nothing was switched off, as
	 *               the record did not read back as off or another request holds the lock (decided()), or, for an inherited
	 *               protection, blog_public did not read back as the remembered value (A3): the record, its remembered value and
	 *               the buttons stay. One that applies goes off all the same there: a 0 WordPress holds never keeps visitors
	 *               out. stale: someone decided since the page was shown.
	 */
	private static function switch_off( $user_id, $source, $restore, $shown ) {
		$same = array(
			'changed'     => false,
			'blog_public' => null,
			'page_cache'  => array(
				'purged' => array(),
				'failed' => array(),
			),
		);
		$kept = $same + array( 'kept' => true );
		$done = self::decided(
			static function () use ( $user_id, $source, $restore, $shown, $same, $kept ) {
				if ( ! self::as_shown( $shown ) ) {
					return $same + array( 'stale' => true );
				}
				$state = self::state();
				if ( ! $state['inherited'] && ! ( $restore && $state['on'] ) ) {
					return $same;
				}
				$back = $restore && null !== self::gives_back() && ( $state['on'] || self::discouraged() );
				if ( $back && ! self::search_engines( $state['blog_public'] ) && $state['inherited'] ) {
					return $kept;
				}
				if ( ! self::store( array( 'on' => false ), $user_id, $source ) ) {
					if ( $back && $state['on'] ) {
						self::search_engines( 0 ); // Still closed, so still not to be listed.
					}
					return $kept;
				}
				if ( ! is_multisite() || ! self::running_anywhere() ) {
					self::remove_loader();
				}
				return array_merge(
					$same,
					array(
						'changed'     => true,
						'blog_public' => $back ? $state['blog_public'] : null,
					)
				);
			}
		);
		return null === $done ? $kept : $done;
	}

	/**
	 * Are search engines discouraged now (blog_public 0)?
	 *
	 * @return bool
	 */
	public static function discouraged() {
		$now = get_option( 'blog_public', '1' );
		return is_scalar( $now ) && '0' === (string) $now;
	}

	/**
	 * F2: after a push the pair proves (AB_MCP_Settings::push_state()), the
	 * inherited protection was switched on by AlphaBridge over another value
	 * of blog_public, and its 0 still stands: search engines are kept away
	 * from the live site as they were from the staging site. Only a click
	 * changes that (sentence 4 with its two buttons, on the page «Staging»
	 * and in the notice: disable() or keep()); nothing does it by itself.
	 *
	 * @return bool
	 */
	public static function kept_away() {
		return self::state()['inherited'] && ! in_array( self::gives_back(), array( null, '0' ), true ) && self::discouraged() && AB_MCP_Settings::push_state();
	}

	/* ----------------------------------------------------------- loader */

	/**
	 * Where the must-use loader lives: WPMU_PLUGIN_DIR as WordPress defines
	 * it; '' where nothing says where must-use plugins are.
	 *
	 * @return string
	 */
	public static function loader_path() {
		if ( defined( 'WPMU_PLUGIN_DIR' ) && '' !== (string) WPMU_PLUGIN_DIR ) {
			return rtrim( (string) WPMU_PLUGIN_DIR, '/\\' ) . '/' . self::LOADER_FILE;
		}
		if ( defined( 'WP_CONTENT_DIR' ) && '' !== (string) WP_CONTENT_DIR ) {
			return rtrim( (string) WP_CONTENT_DIR, '/\\' ) . '/mu-plugins/' . self::LOADER_FILE;
		}
		return '';
	}

	/**
	 * The source of the must-use loader. It names the folder of the plugin
	 * that carries this core (this plugin, or the Pro add-on that bundles
	 * it) and the folder of the core's files, as PHP: below WP_PLUGIN_DIR
	 * where the core lives there, else as an absolute path. Everything it
	 * does is guarded: nothing outside wp_installing(), nothing without the
	 * plugin active on this site or the network, nothing when the files are
	 * gone (a plugin deleted over FTP must not leave a fatal error behind),
	 * nothing while the protection is off. It waits for plugins_loaded, after
	 * the network plugins, and requires no file whose class is there already:
	 * a network-activated Pro add-on carries this core itself.
	 *
	 * @return string
	 */
	public static function loader_source() {
		$basename = defined( 'AB_MCP_BASENAME' ) ? (string) AB_MCP_BASENAME : 'alphabridge-mcp/alphabridge-mcp.php';
		$folder   = (string) strtok( $basename, '/' );
		$dir      = defined( 'AB_MCP_DIR' ) ? rtrim( (string) AB_MCP_DIR, '/\\' ) . '/' : '';
		$plugins  = defined( 'WP_PLUGIN_DIR' ) ? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) : '';
		if ( '' !== $plugins && 0 === strpos( $dir, $plugins . '/' ) ) {
			$dir_code = 'WP_PLUGIN_DIR . ' . var_export( substr( $dir, strlen( $plugins ) ), true );
		} else {
			$dir_code = var_export( $dir, true );
		}
		$version = defined( 'AB_MCP_VERSION' ) ? (string) AB_MCP_VERSION : '';
		$lines   = array(
			'<?php',
			'/**',
			' * Plugin Name: AlphaBridge MCP – Password Protection Loader',
			' * Description: Written by AlphaBridge MCP while its password protection is on and removed when it goes off. It acts only on the requests WordPress serves without loading plugins (wp-activate.php sets WP_INSTALLING) and loads the protection from the plugin\'s folder for them; otherwise it does nothing. Do not edit: the plugin rewrites it.',
			' * Version: ' . $version,
			' */',
			'// ab-mcp-preview-loader ' . self::LOADER_VERSION . ' ' . $version,
			'if ( ! defined( \'ABSPATH\' ) || ! function_exists( \'wp_installing\' ) || ! wp_installing() ) {',
			'	return;',
			'}',
			'// After the must-use and the network plugins: a network-activated plugin',
			'// that carries this core has loaded its classes by then.',
			'add_action(',
			'	\'plugins_loaded\',',
			'	static function () {',
			'		$ab_mcp_loader_folder = ' . var_export( $folder, true ) . ';',
			'		$ab_mcp_loader_dir    = ' . $dir_code . ';',
			'		$ab_mcp_loader_active = false;',
			'		foreach ( (array) get_option( \'active_plugins\', array() ) as $ab_mcp_loader_plugin ) {',
			'			if ( is_string( $ab_mcp_loader_plugin ) && 0 === strpos( $ab_mcp_loader_plugin, $ab_mcp_loader_folder . \'/\' ) ) {',
			'				$ab_mcp_loader_active = true;',
			'			}',
			'		}',
			'		if ( ! $ab_mcp_loader_active && function_exists( \'is_multisite\' ) && is_multisite() ) {',
			'			foreach ( array_keys( (array) get_site_option( \'active_sitewide_plugins\', array() ) ) as $ab_mcp_loader_plugin ) {',
			'				if ( is_string( $ab_mcp_loader_plugin ) && 0 === strpos( $ab_mcp_loader_plugin, $ab_mcp_loader_folder . \'/\' ) ) {',
			'					$ab_mcp_loader_active = true;',
			'				}',
			'			}',
			'		}',
			'		if ( ! $ab_mcp_loader_active ) {',
			'			return;',
			'		}',
			'		$ab_mcp_loader_options = get_option( \'ab_mcp_options\' );',
			'		if ( ! is_array( $ab_mcp_loader_options ) || ! isset( $ab_mcp_loader_options[\'preview_protection\'] ) || ! is_array( $ab_mcp_loader_options[\'preview_protection\'] ) ) {',
			'			return;',
			'		}',
			'		$ab_mcp_loader_state = $ab_mcp_loader_options[\'preview_protection\'];',
			'		if ( ! isset( $ab_mcp_loader_state[\'on\'], $ab_mcp_loader_state[\'hash\'] ) || true !== $ab_mcp_loader_state[\'on\'] || \'\' === (string) $ab_mcp_loader_state[\'hash\'] ) {',
			'			return;',
			'		}',
			'		// Each file only where its class is not there yet: a network plugin',
			'		// with this core has loaded them, from its own folder.',
			'		$ab_mcp_loader_files = array(',
			'			\'AB_MCP_Settings\'           => \'includes/class-settings.php\',',
			'			\'AB_MCP_Page_Cache\'         => \'includes/class-page-cache.php\',',
			'			\'AB_MCP_Preview_Protection\' => \'includes/class-preview-protection.php\',',
			'		);',
			'		foreach ( $ab_mcp_loader_files as $ab_mcp_loader_class => $ab_mcp_loader_file ) {',
			'			if ( ! class_exists( $ab_mcp_loader_class, false ) && ! is_readable( $ab_mcp_loader_dir . $ab_mcp_loader_file ) ) {',
			'				return;',
			'			}',
			'		}',
			'		foreach ( $ab_mcp_loader_files as $ab_mcp_loader_class => $ab_mcp_loader_file ) {',
			'			if ( ! class_exists( $ab_mcp_loader_class, false ) ) {',
			'				require_once $ab_mcp_loader_dir . $ab_mcp_loader_file;',
			'			}',
			'		}',
			'		if ( class_exists( \'AB_MCP_Preview_Protection\', false ) ) {',
			'			// Idempotent: the core hooks the same callbacks on init where it loaded itself.',
			'			AB_MCP_Preview_Protection::hook();',
			'		}',
			'	},',
			'	0',
			');',
		);
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Is the loader in place, with the source of this version?
	 *
	 * @return bool
	 */
	public static function loader_current() {
		$path = self::loader_path();
		return '' !== $path && is_file( $path ) && (string) file_get_contents( $path ) === self::loader_source(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file this plugin wrote, read back.
	}

	/**
	 * Write the loader where it is missing or of another version: into a
	 * temporary file first, then renamed into place (atomic within the
	 * folder), and read back. As the undo store writes its snapshots.
	 *
	 * @return bool Whether the loader is in place with the current source now.
	 */
	public static function write_loader() {
		$path = self::loader_path();
		if ( '' === $path ) {
			return false;
		}
		if ( self::loader_current() ) {
			return true;
		}
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$tmp = $path . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
		if ( false === @file_put_contents( $tmp, self::loader_source() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a folder that cannot be written is reported, not fatal.
			return false;
		}
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return false;
		}
		return self::loader_current();
	}

	/**
	 * Remove the loader.
	 *
	 * @return bool Whether no loader is there now.
	 */
	public static function remove_loader() {
		$path = self::loader_path();
		if ( '' === $path || ! file_exists( $path ) ) {
			return true;
		}
		@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- a file this plugin wrote.
		return ! file_exists( $path );
	}

	/**
	 * On a network: does any site run the protection? Running means: on,
	 * the plugin active there (locally or for the network), and no note of
	 * a deactivation (restored) — a site where the plugin was deactivated
	 * keeps its state for the next activation but protects nothing, and a
	 * site switched off is off. The loader is one file for the whole network
	 * and stays while a site runs the protection.
	 *
	 * @return bool
	 */
	private static function running_anywhere() {
		if ( ! is_multisite() ) {
			return false;
		}
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		$found = false;
		foreach ( (array) $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			$state   = self::state();
			$running = $state['on'] && ! $state['restored'] && ( self::active_locally() || self::active_network() );
			restore_current_blog();
			if ( $running ) {
				$found = true;
				break;
			}
		}
		return $found;
	}

	/**
	 * The folder of the plugin that carries this core: this plugin's, or
	 * the Pro add-on's where it bundles the core. What active_plugins and
	 * active_sitewide_plugins name begins with it.
	 *
	 * @return string
	 */
	private static function carrier_folder() {
		$basename = defined( 'AB_MCP_BASENAME' ) ? (string) AB_MCP_BASENAME : 'alphabridge-mcp/alphabridge-mcp.php';
		return (string) strtok( $basename, '/' );
	}

	/**
	 * Is the plugin that carries this core active on the current site by
	 * its own activation (active_plugins)?
	 *
	 * @return bool
	 */
	private static function active_locally() {
		return self::names_carrier( (array) get_option( 'active_plugins', array() ) );
	}

	/**
	 * Is the plugin that carries this core active for the whole network
	 * (active_sitewide_plugins)?
	 *
	 * @return bool
	 */
	private static function active_network() {
		return is_multisite() && self::names_carrier( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}

	/**
	 * Does a list of plugin files name the carrier of this core?
	 *
	 * @param array $plugins Plugin files, folder/file.php.
	 * @return bool
	 */
	private static function names_carrier( array $plugins ) {
		$folder = self::carrier_folder();
		foreach ( $plugins as $plugin ) {
			if ( is_string( $plugin ) && 0 === strpos( $plugin, $folder . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What the tool and the settings page say about the loader.
	 *
	 * @param bool $written Whether it is in place.
	 * @return array{path:string,written:bool}
	 */
	public static function loader_status( $written ) {
		return array(
			'path'    => self::loader_path(),
			'written' => (bool) $written,
		);
	}

	/**
	 * The sentence for a loader that could not be written, for the tool
	 * (English; the settings page translates its own).
	 *
	 * @return string
	 */
	public static function loader_missing_note() {
		return 'WordPress serves a few requests without loading plugins (wp-activate.php: feeds and the REST API), and the loader that answers them for the protection could not be written to ' . self::loader_path() . '. Create that file with the content in loader_source, or give the folder write permission; until then those requests answer without the password.';
	}

	/**
	 * Change fields of the stored record, leaving the rest as it is.
	 *
	 * @param array $fields Fields to set.
	 */
	private static function write( array $fields ) {
		$raw = AB_MCP_Settings::get( self::KEY, array() );
		AB_MCP_Settings::set( self::KEY, array_merge( is_array( $raw ) ? $raw : array(), $fields ) );
	}

	/**
	 * Write the state with who and when, as a new record, so nothing of the
	 * one before stays (its hash, its seal), and read it back past the cache.
	 *
	 * @param array  $fields  on, hash, blog_public and what a sharing holds.
	 * @param int    $user_id Who.
	 * @param string $source  Where from.
	 * @return bool Whether it stands as written.
	 */
	private static function store( array $fields, $user_id, $source ) {
		$user  = get_user_by( 'id', $user_id );
		$login = ( is_object( $user ) && isset( $user->user_login ) ) ? (string) $user->user_login : '';
		// Switched on here: with the mark of this address, where the option
		// home names a site (AB_MCP_Settings::preview_applies()).
		$mark   = ! empty( $fields['on'] ) ? AB_MCP_Settings::this_site_mark() : '';
		$record = array_merge(
			$fields,
			array(
				'since'      => time(),
				'user_id'    => $user_id,
				'user_login' => $login,
				'source'     => in_array( $source, array( self::SOURCE_TOOL, self::SOURCE_FORM, self::SOURCE_COPY ), true ) ? $source : '',
				'turn'       => bin2hex( random_bytes( 8 ) ),
			),
			'' !== $mark ? array( AB_MCP_Settings::MARK => $mark ) : array()
		);
		AB_MCP_Settings::set( self::KEY, $record );
		AB_MCP_Settings::forget_cached();
		return AB_MCP_Settings::get( self::KEY ) === $record;
	}

	/**
	 * What the tool and the settings page report about the state; inherited
	 * true where a protection is stored that does not apply here (state()).
	 * Never the password.
	 *
	 * @return array{enabled:bool,shared:bool,shared_until:string,last_shared_until:string,loader:array|null,since:string,set_by:array|null,blog_public:string,blog_public_before:string|null,inherited?:true}
	 *               shared_until: '' while the copy is not shared, or without an end.
	 */
	public static function summary() {
		$state = self::state();
		$out   = array(
			'enabled'            => $state['on'],
			'shared'             => $state['shared'],
			'shared_until'       => $state['until'] > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $state['until'] ) : '',
			'last_shared_until'  => $state['ended'] > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $state['ended'] ) : '',
			'loader'             => $state['on'] ? self::loader_status( self::loader_current() ) : null,
			'since'              => $state['on'] && $state['since'] > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $state['since'] ) : '',
			'set_by'             => null,
			'blog_public'        => (string) get_option( 'blog_public', '1' ),
			'blog_public_before' => $state['on'] ? $state['blog_public'] : null,
		);
		if ( $state['on'] ) {
			$out['set_by'] = array(
				'user_id'    => $state['user_id'],
				'user_login' => $state['user_login'],
				'source'     => $state['source'],
			);
		}
		if ( $state['inherited'] ) {
			$out['inherited'] = true;
		}
		return $out;
	}

	/**
	 * A sharing that runs, as a person reads it: until when, in the time zone
	 * of the site, or only that the copy is shared where it has no end.
	 *
	 * @param int $until The end, Unix time; 0 for none (state(), summary()).
	 * @return string
	 */
	public static function shared_text( $until ) {
		if ( (int) $until <= 0 ) {
			return __( 'Shared', 'alphabridge-mcp' );
		}
		/* translators: %s: date and time, such as 21 Dec, 14:12. */
		return sprintf( __( 'Shared until %s', 'alphabridge-mcp' ), self::end_text( $until ) );
	}

	/**
	 * The end of a sharing, one to come or the last one, as a person reads
	 * it: without the year, in the time zone of the site.
	 *
	 * @param int $end Unix time.
	 * @return string
	 */
	public static function end_text( $end ) {
		/* translators: date and time format for PHP date(), without the year, for the end of a sharing a few days from now; see https://www.php.net/manual/datetime.format.php */
		return (string) wp_date( _x( 'j M, H:i', 'end of a sharing', 'alphabridge-mcp' ), (int) $end );
	}

	/* ----------------------------------------------------- WP Staging */

	/**
	 * The filter wpstg.frontend.showLoginForm of WP Staging: true takes away
	 * the login it shows on a copy it made to everyone but an administrator,
	 * before our page for a visitor could come. True only where our own lock
	 * holds in this very request, and there is something for a visitor to
	 * read: the copy is shared (the password), or once was (the preview has
	 * ended). Everywhere else the answer so far stays, and with it the login
	 * of WP Staging: on a copy that was never shared or is open here, and
	 * where one of our gates does not hang, so that never both are gone.
	 *
	 * Our page takes the place of that login for a visitor only, and for a
	 * client with the cookie of the sharing that runs. On pages an account
	 * without that cookie keeps it, and WP Staging lets administrators in as
	 * before: a copy has every account of the live site, in a shop every
	 * customer, and our gates pass whoever is signed in. WordPress knows who
	 * that is before init (wp-settings.php, $wp->init()), so at each of the
	 * three times it is asked. Over REST WP Staging lets every account in,
	 * with AlphaBridge and without (it asks for is_user_logged_in() alone,
	 * measured with 4.25.0), an application password too: this answer changes
	 * nothing there.
	 *
	 * Why the gates hang by the time it is asked (WP Staging 4.25.0,
	 * Frontend/Frontend.php and freeBootstrap.php): it asks on init at 10, on
	 * parse_request and on template_redirect at PHP_INT_MIN. Its callback on
	 * init is added on plugins_loaded at 11; the one that boots this plugin
	 * and calls hook() is added at 10 as well, but as the plugin's file loads
	 * (alphabridge-mcp.php), so it runs first, whatever the order of the
	 * plugins. A version that asks earlier finds no gate, and its login stays.
	 *
	 * Only for index.php, the way of every page and of the REST API, and for
	 * a comment (wp-comments-post.php), which no gate decides: there only for
	 * a client with that cookie, or the comment they wrote is lost. Every
	 * other script (xmlrpc.php) keeps the login of WP Staging. A handler of another plugin on init or wp_loaded answers
	 * before the gates, as on every protected site (the header above).
	 *
	 * The answer is kept for this request: with it the password page offers no
	 * login (page_html()).
	 *
	 * @param mixed $gone The answer so far.
	 * @return mixed
	 */
	public static function replaces_login( $gone ) {
		self::$login_replaced = self::stands_for_login();
		return self::$login_replaced ? true : $gone;
	}

	/**
	 * Whether our page stands in place of the login of WP Staging in this
	 * request (replaces_login()).
	 *
	 * @return bool
	 */
	private static function stands_for_login() {
		$script = $GLOBALS['pagenow'] ?? '';
		if ( wp_installing() || ! in_array( $script, array( 'index.php', 'wp-comments-post.php' ), true ) ) {
			return false;
		}
		$gates = array(
			'parse_request'              => 'gate_parse_request',
			'template_redirect'          => 'gate_frontend',
			'rest_authentication_errors' => 'gate_rest',
			'rest_index'                 => 'index',
		);
		foreach ( $gates as $hook => $gate ) {
			if ( false === has_filter( $hook, array( __CLASS__, $gate ) ) ) {
				return false;
			}
		}
		$state = self::state();
		if ( $state['shared'] && self::holds_cookie( $state['hash'] ) ) {
			return true;
		}
		return 'index.php' === $script && ! is_user_logged_in() && $state['on'] && ( $state['shared'] || $state['ended'] > 0 );
	}

	/* --------------------------------------------------------- password */

	/**
	 * A new shared password: PASSWORD_LENGTH characters of PASSWORD_ALPHABET.
	 *
	 * @return string
	 */
	public static function generate_password() {
		$max = strlen( self::PASSWORD_ALPHABET ) - 1;
		$out = '';
		for ( $i = 0; $i < self::PASSWORD_LENGTH; $i++ ) {
			$out .= self::PASSWORD_ALPHABET[ random_int( 0, $max ) ];
		}
		return $out;
	}

	/**
	 * The hash that is stored. PHP's own hashing, not wp_hash_password():
	 * that one is pluggable and meant for user accounts, and a plugin may
	 * replace it with something that reads user records.
	 *
	 * @param string $password Plain password.
	 * @return string
	 */
	public static function hash_password( $password ) {
		return (string) password_hash( (string) $password, PASSWORD_DEFAULT );
	}

	/**
	 * Does a password match the stored hash?
	 *
	 * @param string $password Plain password.
	 * @param string $hash     Stored hash.
	 * @return bool
	 */
	public static function verify_password( $password, $hash ) {
		return '' !== (string) $hash && self::LOCKED !== (string) $hash && '' !== (string) $password && password_verify( (string) $password, (string) $hash );
	}

	/**
	 * The password of the sharing that runs, to show it again to whoever
	 * manages the site; null for everyone else, while the copy is not shared,
	 * and where the seal does not open (seal()).
	 *
	 * @return string|null
	 */
	public static function share_password() {
		if ( ! current_user_can( 'manage_options' ) || ! self::state()['shared'] ) {
			return null;
		}
		return self::unseal( AB_MCP_Settings::get( self::KEY, array() )['share_password'] ?? null );
	}

	/**
	 * The password under a seal of this site (seal()); null where it does not
	 * open: made with other salts, no seal, or no sodium here.
	 *
	 * @param mixed $sealed The seal as stored.
	 * @return string|null
	 */
	public static function unseal( $sealed ) {
		if ( ! is_string( $sealed ) || 0 !== strpos( $sealed, self::SEAL ) ) {
			return null;
		}
		try {
			$box   = (string) base64_decode( substr( $sealed, strlen( self::SEAL ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- bytes in an option, no code.
			$plain = sodium_crypto_secretbox_open( substr( $box, 24 ), substr( $box, 0, 24 ), self::seal_key() );
			return is_string( $plain ) && '' !== $plain ? $plain : null;
		} catch ( Throwable $e ) {
			return null;
		}
	}

	/**
	 * A shared password as it is stored to be shown again: SEAL, then base64
	 * of 24 random bytes and the password under sodium_crypto_secretbox().
	 * Whoever reads the database alone does not read it; whoever has
	 * wp-config.php as well can. Where the server cannot make it there is no
	 * seal, never the password as it is: the sharing works, the password is
	 * given once. Also for the live site, which keeps the password of its
	 * copy under a seal of its own (AB_MCP_Sync_Pickup::share_password()).
	 *
	 * @param string $password Plain password.
	 * @return string '' where it could not be made.
	 */
	public static function seal( $password ) {
		try {
			$nonce = random_bytes( 24 );
			return self::SEAL . base64_encode( $nonce . sodium_crypto_secretbox( (string) $password, $nonce, self::seal_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- bytes in an option, no code.
		} catch ( Throwable $e ) {
			return '';
		}
	}

	/**
	 * The key of the seal, of the site's own salt, for this purpose alone.
	 * Other salts, another key: the seal does not open.
	 *
	 * @return string 32 bytes.
	 */
	private static function seal_key() {
		return hash_hkdf( 'sha256', wp_salt( 'auth' ), 32, self::SEAL_KEY );
	}

	/* ----------------------------------------------------------- cookie */

	/**
	 * The cookie value for a hash: the expiry and an HMAC over the expiry and
	 * the hash with the site's salt. A new password has a new hash, so every
	 * earlier cookie fails the check.
	 *
	 * @param string $hash    Stored hash.
	 * @param int    $expires Unix time the cookie expires.
	 * @return string
	 */
	public static function cookie_value( $hash, $expires ) {
		$expires = (int) $expires;
		return $expires . '|' . hash_hmac( 'sha256', $expires . '|' . (string) $hash, wp_salt( 'auth' ) . '|ab_mcp_preview' );
	}

	/**
	 * Is a cookie value valid for the stored hash now?
	 *
	 * @param string $value Cookie value.
	 * @param string $hash  Stored hash.
	 * @param int    $now   Unix time.
	 * @return bool
	 */
	public static function cookie_valid( $value, $hash, $now ) {
		if ( '' === (string) $hash || self::LOCKED === (string) $hash || ! is_string( $value ) || ! preg_match( '/\A(\d{1,12})\|[0-9a-f]{64}\z/', $value, $m ) ) {
			return false;
		}
		$expires = (int) $m[1];
		if ( $expires <= (int) $now ) {
			return false;
		}
		return hash_equals( self::cookie_value( $hash, $expires ), $value );
	}

	/**
	 * When a cookie given now ends: after COOKIE_DAYS days, and with the
	 * sharing at the latest.
	 *
	 * @param array $state state().
	 * @param int   $now   Unix time.
	 * @return int
	 */
	private static function cookie_end( array $state, $now ) {
		$end = $now + self::COOKIE_DAYS * DAY_IN_SECONDS;
		return $state['until'] > 0 ? min( $end, $state['until'] ) : $end;
	}

	/* --------------------------------------------------------- frontend */

	/**
	 * What the front-end gate decides on, read from the request.
	 *
	 * @param bool        $with_themes Whether this is the way with themes
	 *                                 (WP_USE_THEMES), where robots.txt may
	 *                                 pass and the consent page is served.
	 * @param object|null $wp          On parse_request the WP object with the
	 *                                 parsed query_vars; null on the hooks
	 *                                 after the query, where is_robots() is
	 *                                 settled and REST has answered already.
	 * @return array
	 */
	public static function frontend_context( $with_themes = true, $wp = null ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- matched and parsed, never echoed raw.
		$path = self::strip_home( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$vars = ( is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) ) ? $wp->query_vars : null;
		// The OAuth handler's own decision, the answer of this request: the
		// clause well_known opens what it answers, serve() carries out this
		// very answer, and the handler, where the request passes, the same.
		$well_known = class_exists( 'AB_MCP_OAuth' ) ? AB_MCP_OAuth::well_known_answer_of_request( $uri ) : array( 'kind' => 'none' );
		return array(
			'path'              => $path,
			'request_uri'       => $uri,
			'method'            => isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET',
			'well_known'        => 'none' !== $well_known['kind'],
			'well_known_answer' => $well_known,
			// With themes only: the handler runs on template_redirect, which
			// the entry points without themes never reach.
			'oauth_authorize'   => (bool) $with_themes && class_exists( 'AB_MCP_OAuth' ) && AB_MCP_OAuth::is_authorize_request(),
			'password'          => isset( $_POST[ self::FIELD ] ) && is_string( $_POST[ self::FIELD ] ) ? (string) wp_unslash( $_POST[ self::FIELD ] ) : null, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the password is the credential checked here.
			'cookie'            => self::cookie_sent(),
			'logged_in'         => is_user_logged_in(),
			'admin'             => is_admin(),
			// No clause for DOING_AJAX: admin-ajax.php runs no wp(), so the
			// front-end gates never see it (it has gate_admin()), and a plugin
			// may define the constant on a front-end request (WooCommerce on
			// init for ?wc-ajax=), which then is a front-end request like any
			// other, sitemap variables included (Codex, 31.10.2026).
			'cron'              => defined( 'DOING_CRON' ) && DOING_CRON,
			'xmlrpc'            => defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST,
			// No clause for REST_REQUEST: rest_api_loaded() defines it and
			// never returns, so on the front end only a plugin could have
			// defined it, and that proves nothing (the rule in the header).
			// The condition of rest_api_loaded() (wp-includes/rest-api.php),
			// which serves the request on parse_request at priority 10: the
			// variable WordPress parsed, never the path.
			'rest_route'        => null !== $vars && ! empty( $vars['rest_route'] ),
			'cli'               => defined( 'WP_CLI' ) && WP_CLI,
			// Only with themes: without them the template loader prints
			// robots.txt and returns to the script, which renders on. After
			// the query is_robots() decides; on parse_request the parsed
			// variable, as WP_Query will read it ('' !== $qv['robots']).
			'robots'            => (bool) $with_themes && ( null === $vars ? function_exists( 'is_robots' ) && is_robots() : isset( $vars['robots'] ) && '' !== $vars['robots'] ),
		);
	}

	/**
	 * The decision for a front-end request: pass (serve the site), serve
	 * (answer the request here and end it: a REST request, robots.txt, a
	 * document of AB_MCP_OAuth), accept (a right password was posted: set the
	 * cookie and reload), reject (a wrong one: the password page again, 401)
	 * or challenge (the password page, 401). Each exemption is one clause,
	 * each has its test. The kinds of request that never reach wp() pass,
	 * then signed-in users and cookie holders, for whom the gate changes
	 * nothing; for a visitor without login and cookie nothing passes: what
	 * is theirs to have is served by its handler and ended, everything else
	 * is the password page (the rule in the header).
	 *
	 * @param array $ctx   frontend_context().
	 * @param array $state state().
	 * @param int   $now   Unix time.
	 * @return array{action:string,reason:string}
	 */
	public static function frontend_decision( array $ctx, array $state, $now ) {
		if ( empty( $state['on'] ) ) {
			return self::decision( 'pass', 'off' );
		}
		foreach ( array( 'admin', 'cron', 'xmlrpc', 'cli' ) as $kind ) {
			if ( ! empty( $ctx[ $kind ] ) ) {
				return self::decision( 'pass', $kind );
			}
		}
		// Signed-in users and cookie holders first: for them the gate changes
		// nothing, their request runs on as without the protection.
		if ( ! empty( $ctx['logged_in'] ) ) {
			return self::decision( 'pass', 'logged_in' );
		}
		$hash = isset( $state['hash'] ) ? (string) $state['hash'] : '';
		if ( self::cookie_valid( isset( $ctx['cookie'] ) ? $ctx['cookie'] : '', $hash, $now ) ) {
			return self::decision( 'pass', 'cookie' );
		}
		// A visitor: what they may have is answered here and ended, never
		// passed on (the rule in the header). A REST request: rest_api_loaded()
		// serves it and dies, gate_rest() decides on rest_authentication_errors.
		if ( ! empty( $ctx['rest_route'] ) ) {
			return self::decision( 'serve', 'rest_route' );
		}
		if ( ! empty( $ctx['well_known'] ) ) {
			return self::decision( 'serve', 'well_known' );
		}
		if ( ! empty( $ctx['oauth_authorize'] ) ) {
			return self::decision( 'serve', 'oauth_authorize' );
		}
		if ( ! empty( $ctx['robots'] ) ) {
			return self::decision( 'serve', 'robots' );
		}
		if ( 'POST' === ( isset( $ctx['method'] ) ? $ctx['method'] : 'GET' ) && isset( $ctx['password'] ) && is_string( $ctx['password'] ) ) {
			return self::verify_password( $ctx['password'], $hash )
				? self::decision( 'accept', 'password' )
				: self::decision( 'reject', 'wrong_password' );
		}
		return self::decision( 'challenge', 'anonymous' );
	}

	/**
	 * One decision.
	 *
	 * @param string $action pass | serve | accept | reject | challenge.
	 * @param string $reason Which clause decided.
	 * @return array{action:string,reason:string}
	 */
	private static function decision( $action, $reason ) {
		return array(
			'action' => $action,
			'reason' => $reason,
		);
	}

	/**
	 * The front-end gate: on template_redirect, and from gate_parse_request()
	 * and the gates of the ways without themes. Does nothing while off. While
	 * on, every answer is marked as not to be cached, whoever gets it: a
	 * cache that stored the page a visitor with the cookie saw would hand it
	 * to everyone after.
	 *
	 * @param mixed       $with_themes true on template_redirect (the action
	 *                                 passes nothing, so the default); false
	 *                                 from the gates of the ways without
	 *                                 themes; wp_using_themes() from
	 *                                 gate_parse_request().
	 * @param object|null $wp          The WP object on parse_request.
	 */
	public static function gate_frontend( $with_themes = true, $wp = null ) {
		$now   = time();
		$state = self::state( $now );
		if ( ! $state['on'] ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		self::send_robots_header();

		$ctx      = self::frontend_context( true === $with_themes, $wp );
		$decision = self::frontend_decision( $ctx, $state, $now );
		if ( 'pass' === $decision['action'] ) {
			return;
		}
		if ( 'serve' === $decision['action'] ) {
			// The handler ends every request it serves; one that returns
			// served nothing, and the password page follows.
			self::serve( $decision['reason'], $ctx );
		}
		if ( 'accept' === $decision['action'] ) {
			$expires = self::cookie_end( $state, $now );
			self::send_cookie( self::cookie_value( $state['hash'], $expires ), $expires );
			// The same address again, as a GET: the password is not in the
			// address, and a reload does not post it a second time.
			wp_safe_redirect( home_url( self::relative( $ctx['request_uri'] ) ), 303 );
			exit;
		}
		self::show_page( $state, self::relative( $ctx['request_uri'] ), 'reject' === $decision['action'] );
	}

	/**
	 * End the request with the page for a visitor (page_html()), its mark
	 * and 401: the password page while the copy is shared, that the preview
	 * has ended once it was, that the site is private where it never was.
	 *
	 * @param array  $state  state().
	 * @param string $action Path and query of the current address.
	 * @param bool   $wrong  Whether a wrong password was just entered.
	 */
	private static function show_page( array $state, $action, $wrong ) {
		$page  = $state['shared'] ? 'password' : ( $state['ended'] > 0 ? 'ended' : 'private' );
		$title = array(
			'password' => __( 'Preview', 'alphabridge-mcp' ),
			'ended'    => __( 'This preview has ended', 'alphabridge-mcp' ),
			'private'  => __( 'This site is private', 'alphabridge-mcp' ),
		);
		self::send_mark();
		wp_die(
			self::page_html( $page, $action, $wrong ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside page_html().
			esc_html( $title[ $page ] ),
			array(
				'response' => 401,
				'exit'     => true,
			)
		);
	}

	/**
	 * Answer a request a visitor may have, here and now, and end it, as the
	 * core or AB_MCP_OAuth would later on the same request:
	 *
	 * - rest_route: rest_api_loaded() (wp-includes/rest-api.php), the core's
	 *   own callback on parse_request at 10. It reads nothing but
	 *   $GLOBALS['wp']->query_vars['rest_route'], the object the action
	 *   passes, final since the filter request ran before the action; the
	 *   rewrite rules were used before that, the REST server is built on the
	 *   call (rest_get_server(), rest_api_init), and the core hooks nothing
	 *   else on parse_request. So at priority 1 it has what it has at 10,
	 *   and it dies after serving; gate_rest() decides inside it on
	 *   rest_authentication_errors as for every REST request.
	 * - robots: do_action( 'do_robots' ) and exit, as the template loader
	 *   does for is_robots() (wp-includes/template-loader.php), so do_robots()
	 *   and every plugin on the filter robots_txt answer as always.
	 * - well_known: the answer of this request
	 *   (AB_MCP_OAuth::well_known_answer_of_request(); the context holds it),
	 *   carried out by
	 *   AB_MCP_OAuth::respond_well_known() as for a visitor: a document is
	 *   sent as JSON and the request ends; a refusal ends with a 404 without
	 *   content, never the theme's 404 page or a later handler.
	 * - oauth_authorize: AB_MCP_OAuth::handle_authorize(), whose every branch
	 *   exits or wp_die()s.
	 *
	 * Nothing else is served here; a reason this does not know, or a handler
	 * that returns, leaves the gate to show the password page.
	 *
	 * @param string $reason The clause that decided.
	 * @param array  $ctx    frontend_context() of the request.
	 */
	private static function serve( $reason, array $ctx ) {
		if ( 'rest_route' === $reason ) {
			if ( function_exists( 'rest_api_loaded' ) ) {
				rest_api_loaded();
			}
			return;
		}
		if ( 'robots' === $reason ) {
			/** This action is documented in wp-includes/template-loader.php */
			do_action( 'do_robots' );
			exit;
		}
		if ( ! class_exists( 'AB_MCP_OAuth' ) ) {
			return;
		}
		if ( 'well_known' === $reason ) {
			AB_MCP_OAuth::respond_well_known( $ctx['well_known_answer'], true );
		} elseif ( 'oauth_authorize' === $reason ) {
			AB_MCP_OAuth::handle_authorize();
		}
	}

	/**
	 * The first line, on parse_request at PARSE_PRIORITY: WordPress has
	 * parsed the request into $wp->query_vars and nothing has answered yet,
	 * neither rest_api_loaded() at 10 nor the SEO plugins on pre_get_posts.
	 * Decides for every entry point that runs wp(), with or without themes.
	 *
	 * @param object $wp The WP object the action passes.
	 */
	public static function gate_parse_request( $wp = null ) {
		self::gate_frontend( wp_using_themes(), $wp );
	}

	/**
	 * The gate for an entry point that runs wp() without themes (the action
	 * wp, which WP::main() fires before the template loader): wp-signup.php,
	 * wp-activate.php and wp-trackback.php, where the template loader skips
	 * template_redirect but still answers a feed. With themes nothing happens
	 * here; template_redirect follows and runs the gate once.
	 */
	public static function gate_without_themes() {
		if ( wp_using_themes() ) {
			return;
		}
		self::gate_frontend( false );
	}

	/**
	 * The gate for a script that prints content without wp(): on wp_loaded,
	 * for wp-links-opml.php (the bookmarks as OPML).
	 */
	public static function gate_script() {
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-links-opml.php' === $GLOBALS['pagenow'] ) {
			self::gate_frontend( false );
		}
	}

	/* ------------------------------------------- admin-ajax.php, admin-post.php */

	/**
	 * What the gate on admin_init decides on, read from the request.
	 *
	 * @return array{ajax:bool,post:bool,action:string,logged_in:bool,cookie:string}
	 */
	public static function admin_context() {
		return array(
			'ajax'      => function_exists( 'wp_doing_ajax' ) && wp_doing_ajax(),
			'post'      => isset( $GLOBALS['pagenow'] ) && 'admin-post.php' === $GLOBALS['pagenow'],
			'action'    => isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, as admin-ajax.php reads it.
			'logged_in' => is_user_logged_in(),
			'cookie'    => self::cookie_sent(),
		);
	}

	/**
	 * The decision for admin-ajax.php and admin-post.php: pass, or challenge
	 * (401). Only there: the pages of wp-admin send a visitor to the login
	 * themselves. A signed-in user, a cookie holder and the two nopriv
	 * actions of the core pass; everyone else is challenged. Each clause has
	 * its test.
	 *
	 * @param array $ctx   admin_context().
	 * @param array $state state().
	 * @param int   $now   Unix time.
	 * @return array{action:string,reason:string}
	 */
	public static function admin_decision( array $ctx, array $state, $now ) {
		if ( empty( $state['on'] ) ) {
			return self::decision( 'pass', 'off' );
		}
		if ( empty( $ctx['ajax'] ) && empty( $ctx['post'] ) ) {
			return self::decision( 'pass', 'admin' );
		}
		if ( ! empty( $ctx['logged_in'] ) ) {
			return self::decision( 'pass', 'logged_in' );
		}
		$hash = isset( $state['hash'] ) ? (string) $state['hash'] : '';
		if ( self::cookie_valid( isset( $ctx['cookie'] ) ? $ctx['cookie'] : '', $hash, $now ) ) {
			return self::decision( 'pass', 'cookie' );
		}
		if ( ! empty( $ctx['ajax'] ) && isset( $ctx['action'] ) && in_array( $ctx['action'], self::CORE_NOPRIV, true ) ) {
			return self::decision( 'pass', 'core' );
		}
		return self::decision( 'challenge', 'anonymous' );
	}

	/**
	 * The gate on admin_init for the nopriv actions of admin-ajax.php and
	 * admin-post.php, where plugins print content for visitors. For AJAX the
	 * answer is «0» with 401, as admin-ajax.php answers an action nobody
	 * handles; for admin-post.php the page for a visitor, the password form
	 * posting to the home page, where the front-end gate takes the password.
	 */
	public static function gate_admin() {
		$now   = time();
		$state = self::state( $now );
		if ( ! $state['on'] ) {
			return;
		}
		self::send_robots_header();
		$ctx      = self::admin_context();
		$decision = self::admin_decision( $ctx, $state, $now );
		if ( 'pass' === $decision['action'] ) {
			return;
		}
		if ( $ctx['ajax'] ) {
			wp_die( '0', '', array( 'response' => 401 ) );
		}
		self::show_page( $state, '/', false );
	}

	/**
	 * The paths the cookie is set for, as WordPress sets its login cookie
	 * (wp_set_auth_cookie()): COOKIEPATH, the path of the home address, and,
	 * where it differs, SITECOOKIEPATH, the path of the WordPress folder
	 * (home https://example.test/staging, WordPress in /wordpress): a cookie
	 * for /staging/ alone never reaches /wordpress/wp-admin/admin-ajax.php
	 * and admin-post.php, and the AJAX of a page a visitor unlocked would
	 * meet gate_admin() without it (Codex, 31.10.2026). Domain as WordPress
	 * sets its own. On a sub-directory network both paths are the network's
	 * path (ms_cookie_constants()), so the browser sends the cookie of one
	 * site to the others as well; what keeps them apart is the name of the
	 * cookie per site (cookie_name()) and the hash it is signed for.
	 *
	 * @return string[] One or two paths, COOKIEPATH first.
	 */
	public static function cookie_paths() {
		$paths = array( defined( 'COOKIEPATH' ) && '' !== (string) COOKIEPATH ? (string) COOKIEPATH : '/' );
		if ( defined( 'SITECOOKIEPATH' ) && '' !== (string) SITECOOKIEPATH && (string) SITECOOKIEPATH !== $paths[0] ) {
			$paths[] = (string) SITECOOKIEPATH;
		}
		return $paths;
	}

	/**
	 * Set the cookie, where headers can still be sent: once per path of
	 * cookie_paths(), with the same value, expiry and flags. Each setcookie()
	 * is followed by the action ab_mcp_preview_cookie_sent with its
	 * arguments, so that a test, or code that watches what the site answers,
	 * sees what was set and for which path (PHP's CLI keeps no list of the
	 * headers it sent; the mark of AB_MCP_OAuth is reported the same way).
	 *
	 * @param string $value   cookie_value().
	 * @param int    $expires Unix time.
	 */
	private static function send_cookie( $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}
		$name = self::cookie_name();
		foreach ( self::cookie_paths() as $path ) {
			$options = array(
				'expires'  => (int) $expires,
				'path'     => $path,
				'domain'   => defined( 'COOKIE_DOMAIN' ) && is_string( COOKIE_DOMAIN ) ? COOKIE_DOMAIN : '',
				'secure'   => function_exists( 'is_ssl' ) && is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			);
			setcookie( $name, $value, $options );
			/**
			 * Fires after the preview cookie was set for one path.
			 *
			 * @param string $name    The cookie's name (cookie_name()), as setcookie() got it.
			 * @param string $value   Its value.
			 * @param array  $options The options setcookie() got (expires, path, domain, secure, httponly, samesite).
			 */
			do_action( 'ab_mcp_preview_cookie_sent', $name, $value, $options );
		}
	}

	/**
	 * The name of the cookie: COOKIE on a single site; on a network COOKIE
	 * and the id of the current site. WordPress sets COOKIEPATH and
	 * SITECOOKIEPATH of every site of a sub-directory network to the
	 * network's path (ms_cookie_constants()), so one name would be one cookie
	 * for all of them, and the password entered on site B would overwrite
	 * the cookie of site A (Codex, 31.10.2026). Reading and setting go
	 * through this one function.
	 *
	 * @return string
	 */
	public static function cookie_name() {
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_current_blog_id' ) ) {
			return self::COOKIE . '_' . (int) get_current_blog_id();
		}
		return self::COOKIE;
	}

	/**
	 * The value of this site's cookie as the request carries it, '' without one.
	 *
	 * @return string
	 */
	private static function cookie_sent() {
		$name = self::cookie_name();
		return isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? (string) $_COOKIE[ $name ] : '';
	}

	/**
	 * X-Robots-Tag on an answer a gate gives itself. The filter wp_headers
	 * (headers()) runs in WP::send_headers(), after parse_request; the
	 * password page, the reload after the password and the documents handed
	 * to AB_MCP_OAuth end on parse_request before that, wp-links-opml.php
	 * and the two admin scripts never run it. So every gate sends the header
	 * as soon as the protection is on, where headers can still be sent;
	 * header() replaces a header of the same name, so the second line and
	 * WP::send_headers() add no second one (Codex, 31.10.2026). Followed by
	 * the action ab_mcp_preview_header_sent with the line, as the cookie.
	 */
	private static function send_robots_header() {
		if ( headers_sent() ) {
			return;
		}
		$line = 'X-Robots-Tag: ' . self::ROBOTS;
		header( $line, true );
		/**
		 * Fires after a gate sent a header of its own.
		 *
		 * @param string $line The header line sent.
		 */
		do_action( 'ab_mcp_preview_header_sent', $line );
	}

	/**
	 * Mark the password page, right before wp_die() sends it with 401:
	 * MARK_HEADER with MARK, where headers can still be sent. A 401 of the
	 * home page can also come from an HTTP login in front of the site or the
	 * error page of another plugin; the check after a change of the site
	 * address (wp_change_site_address of the Pro add-on) takes a 401 of the
	 * home page as this site's own only with this mark, and any other 401
	 * as a failure. Only the password page carries it: not the «0» that
	 * answers AJAX, not the reload after the right password, not what the
	 * gates serve or pass. Followed by the action ab_mcp_preview_header_sent
	 * with the line, as X-Robots-Tag (send_robots_header()).
	 */
	private static function send_mark() {
		if ( headers_sent() ) {
			return;
		}
		$line = self::MARK_HEADER . ': ' . self::MARK;
		header( $line, true );
		/** This action is documented in includes/class-preview-protection.php (send_robots_header()). */
		do_action( 'ab_mcp_preview_header_sent', $line );
	}

	/**
	 * A request URI as a path below the home address with its query, for
	 * home_url() and the form's action: never a scheme or host a visitor
	 * sent, and without the folder of a WordPress in a sub-directory, which
	 * home_url() adds again.
	 *
	 * @param string $uri REQUEST_URI.
	 * @return string
	 */
	private static function relative( $uri ) {
		$path  = self::strip_home( (string) wp_parse_url( (string) $uri, PHP_URL_PATH ) );
		$query = (string) wp_parse_url( (string) $uri, PHP_URL_QUERY );
		return $path . ( '' !== $query ? '?' . $query : '' );
	}

	/**
	 * A request path without the folder of the home address (WordPress in a
	 * sub-directory, home https://example.test/staging), with a leading
	 * slash; '/' for the home page. For the addresses this class builds
	 * (the form's action, the reload) and for the REST prefix; the documents
	 * below /.well-known/ are matched by AB_MCP_OAuth itself.
	 *
	 * @param string $path Path of the request.
	 * @return string
	 */
	public static function strip_home( $path ) {
		$path = (string) $path;
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	/**
	 * The page for a visitor, in three forms of one design, each with the way
	 * in for people with an account and without the name of the site:
	 * password (with the form), ended and private. wp_die() puts it into
	 * WordPress's own page and sends the 401 (show_page()). The password page
	 * has no such way where it stands in place of the login of WP Staging
	 * (replaces_login()): that lets administrators alone in, and whoever else
	 * came back from there signed in would meet it instead of this field.
	 *
	 * @param string $page   password, ended or private.
	 * @param string $action Path and query of the current address, for the form and the way back from the login.
	 * @param bool   $wrong  password: whether a wrong one was just entered.
	 * @return string HTML, escaped.
	 */
	public static function page_html( $page, $action, $wrong = false ) {
		$login = '<a href="' . esc_url( wp_login_url( home_url( $action ) ) ) . '">' . esc_html__( 'Log in', 'alphabridge-mcp' ) . '</a>';
		if ( 'password' !== $page ) {
			$html = 'ended' === $page
				? '<h1>' . esc_html__( 'This preview has ended', 'alphabridge-mcp' ) . '</h1><p>' . esc_html__( 'To see it again, ask the person who sent you the link to share it once more. You will get a new password for it.', 'alphabridge-mcp' ) . '</p>'
				: '<h1>' . esc_html__( 'This site is private', 'alphabridge-mcp' ) . '</h1><p>' . esc_html__( 'If you have an account here, log in to see it.', 'alphabridge-mcp' ) . '</p>';
			return $html . '<p class="ab-preview__members">' . $login . '</p>';
		}
		$html = '<p>' . esc_html__( 'Enter the password you were sent to see this preview.', 'alphabridge-mcp' ) . '</p>';
		if ( $wrong ) {
			$html .= '<p class="ab-preview__wrong"><strong>' . esc_html__( 'This password does not work. If you were sent a newer one, use that one.', 'alphabridge-mcp' ) . '</strong></p>';
		}
		$html .= '<form method="post" action="' . esc_url( home_url( $action ) ) . '" class="ab-preview__form">';
		$html .= '<p><label for="ab-preview-password">' . esc_html__( 'Password', 'alphabridge-mcp' ) . '</label><br>';
		$html .= '<input type="password" id="ab-preview-password" name="' . esc_attr( self::FIELD ) . '" autocomplete="current-password" required autofocus></p>';
		$html .= '<p><button type="submit" class="button button-primary">' . esc_html__( 'Show the preview', 'alphabridge-mcp' ) . '</button></p>';
		$html .= '</form>';
		return self::$login_replaced ? $html : $html . '<p class="ab-preview__members">' . esc_html__( 'Members of this site log in as usual instead.', 'alphabridge-mcp' ) . ' ' . $login . '</p>';
	}

	/**
	 * X-Robots-Tag on every front-end answer while on (the wp_headers
	 * filter, sent by WP::send_headers() before the template loads). The
	 * answers that end before that get it from the gates themselves
	 * (send_robots_header()).
	 *
	 * @param array $headers Headers WordPress is about to send.
	 * @return array
	 */
	public static function headers( $headers ) {
		$headers = is_array( $headers ) ? $headers : array();
		if ( self::is_on() ) {
			$headers['X-Robots-Tag'] = self::ROBOTS;
		}
		return $headers;
	}

	/* ------------------------------------------------------------- REST */

	/**
	 * The REST route of the current request, as WordPress resolved it:
	 * the query var rest_route (set for pretty permalinks by the rewrite
	 * rule and for plain ones by ?rest_route=), else the path after the
	 * REST prefix. Always with a leading slash and no trailing one; the
	 * root is '/'.
	 *
	 * @param array $server     $_SERVER.
	 * @param array $query_vars $wp->query_vars, or $_GET.
	 * @return string
	 */
	public static function rest_route( array $server, array $query_vars ) {
		$route = '';
		if ( isset( $query_vars['rest_route'] ) && is_string( $query_vars['rest_route'] ) ) {
			$route = $query_vars['rest_route'];
		} elseif ( isset( $server['REQUEST_URI'] ) ) {
			$path   = self::strip_home( (string) wp_parse_url( (string) $server['REQUEST_URI'], PHP_URL_PATH ) );
			$prefix = '/' . trim( rest_get_url_prefix(), '/' );
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				$route = substr( $path, strlen( $prefix ) );
			}
		}
		$route = '/' . trim( (string) $route, '/' );
		return $route;
	}

	/**
	 * Is a route open to a visitor without login and cookie while the
	 * protection is on? The REST root and this plugin's namespace are open
	 * at this gate. The MCP endpoint checks its token. OAuth client
	 * registration is public and rate-limited, token exchange checks the
	 * authorization code, and revocation uses the presented token. A site in
	 * a subfolder also publishes its own OAuth metadata here.
	 *
	 * Compared without regard to case, as WordPress's router matches a route
	 * (preg_match with the i flag in WP_REST_Server::match_request_to_handler()):
	 * /wp-json/AlphaBridge/v1/mcp reaches the MCP endpoint and so is open.
	 *
	 * @param string $route rest_route().
	 * @return bool
	 */
	public static function rest_exempt( $route ) {
		$route = '/' . trim( (string) $route, '/' );
		if ( '/' === $route ) {
			return true;
		}
		$ns = '/' . trim( defined( 'AB_MCP_REST_NAMESPACE' ) ? AB_MCP_REST_NAMESPACE : 'alphabridge/v1', '/' );
		return 1 === preg_match( '#^' . preg_quote( $ns, '#' ) . '(/|$)#i', $route );
	}

	/**
	 * The REST gate (rest_authentication_errors, after WordPress's own
	 * checks). An error of theirs passes through as it is; so does every
	 * request while off, of a signed-in user, to an exempt route, a CORS
	 * preflight, or with a valid cookie. Anything else is answered 401, with
	 * the way in there is: the password only while the copy is shared.
	 *
	 * @param WP_Error|true|null $result What the filters before decided.
	 * @return WP_Error|true|null
	 */
	public static function gate_rest( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$state = self::state();
		if ( ! $state['on'] ) {
			return $result;
		}
		if ( is_user_logged_in() ) {
			return $result;
		}
		$wp    = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars ) && is_array( $GLOBALS['wp']->query_vars ) ? $GLOBALS['wp']->query_vars : array();
		$route = self::rest_route( $_SERVER, array_merge( $_GET, $wp ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( self::rest_exempt( $route ) ) {
			return $result;
		}
		if ( self::is_cors_preflight() ) {
			return $result;
		}
		if ( self::holds_cookie( $state['hash'] ) ) {
			return $result;
		}
		$says = $state['shared']
			? __( 'This site is a preview behind a password, so its REST API answers only signed-in users (a cookie with a nonce, or an application password) and visitors who entered the preview password in their browser. Enter it on the password page of the site, sign in, or ask the site administrator; the MCP endpoint and the sign-in of AlphaBridge MCP are open as always.', 'alphabridge-mcp' )
			: __( 'This site is private', 'alphabridge-mcp' ) . '. ' . __( 'If you have an account here, log in to see it.', 'alphabridge-mcp' );
		return new WP_Error( 'ab_mcp_preview_protected', $says, array( 'status' => 401 ) );
	}

	/**
	 * Is this the CORS preflight of a browser, an OPTIONS request? It carries
	 * no credentials by the CORS rules, so a web app of another origin that
	 * reads the REST API with an application password never gets past a 401
	 * here: the browser then sends the real request not at all (Codex,
	 * 31.10.2026). The REST server answers OPTIONS with headers and the
	 * description of the route, never with content: rest_handle_options_request()
	 * on rest_pre_dispatch (wp-includes/rest-api.php, hooked by
	 * rest_api_default_filters()) answers get_data_for_route() in the context
	 * help, the methods, arguments and schema of the route, and
	 * rest_send_allow_header() the Allow header.
	 *
	 * The method as the server will read it: WP_REST_Server::serve_request()
	 * takes $_SERVER['REQUEST_METHOD'] and then lets $_GET['_method'] or the
	 * header X-HTTP-Method-Override replace it, before check_authentication()
	 * runs this filter (which gets nothing but null). So an OPTIONS request
	 * with an override is not a preflight: its effective method is the
	 * override's, and GET would be dispatched; it is decided like any other.
	 *
	 * @return bool
	 */
	public static function is_cors_preflight() {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'OPTIONS' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
			return false;
		}
		if ( isset( $_GET['_method'] ) || isset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, as the REST server reads it.
			return false;
		}
		return true;
	}

	/**
	 * Does the request carry a valid preview cookie for this hash?
	 *
	 * @param string $hash Stored hash.
	 * @return bool
	 */
	private static function holds_cookie( $hash ) {
		return self::cookie_valid( self::cookie_sent(), (string) $hash, time() );
	}

	/**
	 * The REST index (rest_index) for a visitor without login and cookie
	 * while on: the namespaces alone, in a fresh response without links, so
	 * neither _links nor ?_embed give the site logo or icon away. Everyone
	 * else gets the index as WordPress built it.
	 *
	 * @param WP_REST_Response $response The index.
	 * @param WP_REST_Request  $request  The request (unused; the filter passes it).
	 * @return WP_REST_Response
	 */
	public static function index( $response, $request = null ) {
		if ( ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}
		$state = self::state();
		if ( ! $state['on'] ) {
			return $response;
		}
		if ( is_user_logged_in() ) {
			return $response;
		}
		if ( self::holds_cookie( $state['hash'] ) ) {
			return $response;
		}
		$data       = $response->get_data();
		$namespaces = ( is_array( $data ) && isset( $data['namespaces'] ) && is_array( $data['namespaces'] ) ) ? array_values( $data['namespaces'] ) : array();
		return new WP_REST_Response( array( 'namespaces' => $namespaces ), 200 );
	}

	/**
	 * No-cache headers on every REST answer while on
	 * (rest_send_nocache_headers; WordPress sends them for signed-in users
	 * only): the answer a visitor with the cookie gets is theirs alone.
	 *
	 * @param bool $send What WordPress decided.
	 * @return bool
	 */
	public static function nocache( $send ) {
		return self::is_on() ? true : (bool) $send;
	}

	/* ------------------------------------------------------------ texts */

	/**
	 * What the protection does not cover, for the tool's answer and the
	 * settings page. English for the tool (the assistant reads it); the
	 * settings page translates its own sentence.
	 *
	 * @return string[]
	 */
	public static function limits() {
		return array(
			'Files under /wp-content/uploads/ are delivered by the web server without PHP and stay reachable by their address unless a rule of the server closes that folder.',
			'Caches outside PHP (a host cache such as at Kinsta, WP Engine or SiteGround, Cloudflare APO, a CDN) are not emptied by this plugin; purge them in their own settings when a page still shows without the password.',
			'The shared password identifies nobody: it suits a staging site shown to a client, not confidential data.',
		);
	}
}
