<?php
/**
 * Plugin Name:       AlphaBridge MCP
 * Plugin URI:        https://www.alphabridge-mcp.com
 * Description:       Connect Claude and other MCP clients directly and securely to WordPress. Native Streamable-HTTP MCP server with tool-group switches.
 * Version:           4.22.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            AlphaBridge
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       alphabridge-mcp
 * Domain Path:       /languages
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

// Idempotent load guard. The Pro add-on can bundle a verbatim copy of this core
// and load it when this free plugin is not active. If the admin then activates
// this plugin, WordPress includes this file while those classes already exist —
// which would redeclare AB_MCP_Plugin and fatal. If the core is already loaded
// (by us on an earlier request, or by the Pro bundle), this file is a no-op and
// the already-loaded copy keeps serving; a later request with this plugin
// loading first uses this copy normally.
if ( defined( 'AB_MCP_VERSION' ) || class_exists( 'AB_MCP_Plugin', false ) ) {
	return;
}

define( 'AB_MCP_VERSION', '4.22.0' );
define( 'AB_MCP_FILE', __FILE__ );
define( 'AB_MCP_DIR', plugin_dir_path( __FILE__ ) );
define( 'AB_MCP_URL', plugin_dir_url( __FILE__ ) );
define( 'AB_MCP_BASENAME', plugin_basename( __FILE__ ) );

// REST endpoint: https://your-site.tld/wp-json/alphabridge/v1/mcp
define( 'AB_MCP_REST_NAMESPACE', 'alphabridge/v1' );
define( 'AB_MCP_REST_ROUTE', '/mcp' );

// Newest MCP revision with an initialize handshake. initialize() echoes the
// client's requested version when it is one we support, so older clients keep
// working, and answers anything else with this one. Revision 2026-07-28 has no
// handshake and is served per request (see AB_MCP_REST_Controller).
define( 'AB_MCP_PROTOCOL_VERSION', '2025-06-18' );

// A staging copy this site made of itself lies in a folder below it, and some
// web servers hand what is for the copy to this site. Here, before anything
// else of this plugin and before plugins_loaded and init: in the copy, what
// keeps its visitor there; on the site, what hands such a request on, loaded
// only while a copy needs it. The row is one of the options WordPress has
// loaded already, so without it no question goes to the database.
if ( defined( 'AB_MCP_OWN_COPY' ) ) {
	require_once AB_MCP_DIR . 'includes/copy/class-own-copy-inside.php';
	AB_MCP_Own_Copy_Inside::begin();
} elseif ( isset( wp_load_alloptions()['ab_mcp_own_copy_path'] ) ) {
	require_once AB_MCP_DIR . 'includes/copy/class-own-copy-forward.php';
	AB_MCP_Own_Copy_Forward::answer();
}

// Maximum number of JSON-RPC messages accepted in a single batch request.
if ( ! defined( 'AB_MCP_MAX_BATCH' ) ) {
	define( 'AB_MCP_MAX_BATCH', 25 );
}

// array_is_list() (PHP 8.1+) is polyfilled by WordPress core since 6.5 —
// covered by "Requires at least: 6.5".

require_once AB_MCP_DIR . 'includes/class-tool-registry.php';
require_once AB_MCP_DIR . 'includes/class-settings.php';
require_once AB_MCP_DIR . 'includes/class-site-mode.php';
require_once AB_MCP_DIR . 'includes/class-guidance.php';
require_once AB_MCP_DIR . 'includes/class-security.php';
require_once AB_MCP_DIR . 'includes/class-confirm-token.php';
require_once AB_MCP_DIR . 'includes/class-lifecycle-confirm.php';
require_once AB_MCP_DIR . 'includes/class-audit-log.php';
// Undo (free since 4.9.0, before in Pro only): the store, its restore, and
// the post rules and page caches both of them use.
require_once AB_MCP_DIR . 'includes/class-page-cache.php';
// The guard on option names, which the restore of option rows asks again (4.10.0).
require_once AB_MCP_DIR . 'includes/class-option-guard.php';
require_once AB_MCP_DIR . 'includes/class-post-status.php';
require_once AB_MCP_DIR . 'includes/class-code-posts.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-restore.php';
// The undo part of a tool's answer and its read-back, and the undo of meta (4.13.0).
require_once AB_MCP_DIR . 'includes/undo/class-undo-answer.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-meta.php';
// The undo of terms, menus, menu items and widgets (4.13.0).
require_once AB_MCP_DIR . 'includes/undo/class-undo-objects.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-terms.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-menu-items.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-widgets.php';
// The undo of the comment tools (4.14.0).
require_once AB_MCP_DIR . 'includes/undo/class-undo-comments.php';
// The undo of a product and of a new coupon of WooCommerce (4.14.0).
require_once AB_MCP_DIR . 'includes/undo/class-undo-products.php';
require_once AB_MCP_DIR . 'includes/undo/class-undo-coupons.php';
require_once AB_MCP_DIR . 'includes/class-review-notice.php';
require_once AB_MCP_DIR . 'includes/class-connect-notice.php';
require_once AB_MCP_DIR . 'includes/class-auth.php';
require_once AB_MCP_DIR . 'includes/class-oauth.php';
require_once AB_MCP_DIR . 'includes/class-redactor.php';
require_once AB_MCP_DIR . 'includes/class-rest-controller.php';
// The connection check: the settings card and the tool wp_connection_doctor.
require_once AB_MCP_DIR . 'includes/class-connection-doctor.php';
// The record of an address change that is not finished (since 4.17.0):
// written by Pro's wp_change_site_address, shown by wp_site_info and the
// card «Connection check», closed there.
require_once AB_MCP_DIR . 'includes/class-site-address-journal.php';
// Page builders: recognition and reading; defines AB_MCP_BUILDER_API, which Pro checks.
require_once AB_MCP_DIR . 'includes/builders/class-builders.php';
require_once AB_MCP_DIR . 'includes/class-tool-labels.php';

// The update and activation tools (free since 4.11.0, before in Pro only):
// what runs on every request, not only with the tools, hooked as Pro hooks
// it. The option, cron and probe names are Pro's, so Free and Pro share them.
//
// The log of the update tools and the versions they took back: the hold has
// to answer WordPress's background updates too. Late, so that a filter
// switching every automatic update on does not install a version this site
// already took back.
require_once AB_MCP_DIR . 'includes/lifecycle/class-update-log.php';
add_filter( 'auto_update_plugin', array( 'AB_MCP_Update_Log', 'auto_update_plugin' ), 100, 2 );
add_filter( 'auto_update_theme', array( 'AB_MCP_Update_Log', 'auto_update_theme' ), 100, 2 );
// On a network whose main site runs without this plugin, a hold took the
// package off WordPress's list of automatic updates; a WP-Cron event of this
// site, planned while such a hold is open, puts it back once a newer version
// is installed.
add_action( AB_MCP_Update_Log::RESUME, array( 'AB_MCP_Update_Log', 'resume_auto_updates' ), 10, 0 );
add_action( 'init', array( 'AB_MCP_Update_Log', 'keep_resume_scheduled' ), 20, 0 );
// A test request of the activation check that asks what it loaded (the
// plugins and the theme after every filter) gets it printed at shutdown. It
// does nothing in a request without the test key and the question.
require_once AB_MCP_DIR . 'includes/lifecycle/class-probe-state.php';
AB_MCP_Probe_State::boot();
// A theme switch the test requests took back: a request that loaded its
// options while it was pending must not map menus and widgets from that
// out-of-date copy once it reaches init.
require_once AB_MCP_DIR . 'includes/lifecycle/class-theme-switch-state.php';
AB_MCP_Theme_Switch_State::hook();
// The abilities of other plugins (free since 4.12.0, before in Pro only):
// the broker behind wp_list_abilities and wp_run_ability, which the
// page-builder writers ask too, and its approvals in the fine-tuning.
require_once AB_MCP_DIR . 'includes/abilities/class-ability-broker.php';
require_once AB_MCP_DIR . 'includes/abilities/class-ability-switches.php';
AB_MCP_Ability_Switches::hook();
// AlphaBridge's own tools as WordPress abilities, for the MCP adapter of
// WordPress (since 4.12.0): off until an administrator switches it on under
// Single tools. Hooked here, before init, because the Abilities API fires its
// actions the first time anything asks for an ability.
require_once AB_MCP_DIR . 'includes/abilities/class-own-abilities.php';
AB_MCP_Own_Abilities::hook();
// The preview protection of a staging site (free since 4.15.0): the
// password page for visitors and the 401 of the public REST API while it
// is on. Hooked by the plugin on init (AB_MCP_Plugin), after the OAuth
// handlers it leaves out.
require_once AB_MCP_DIR . 'includes/class-preview-protection.php';
// What the live site of a staging copy sees of its sharing, and the two
// steps it may have done there (AB_MCP_Sync_Order::board()).
require_once AB_MCP_DIR . 'includes/class-copy-board.php';
// The staging record of the site (free since 4.15.0): its confirmed role,
// the pair with the other site and the host, for wp_staging_status, the
// settings page, the hub's REST route and the site contract.
require_once AB_MCP_DIR . 'includes/class-staging.php';
// A staging copy cloned again from its live site after a push gives its
// record a new value at the end of its first request (Codex A).
add_action( 'shutdown', array( 'AB_MCP_Staging', 'at_shutdown' ) );
// The trust between a staging site and its production site (Z8, decision 4):
// the key of a staging source with its route alphabridge/v1/staging-key, and
// the anchor a person confirms on the production site. The record above
// hands its changes on to both; the signed manifest of a package
// (AB_MCP_Sync_Manifest) is loaded where a package is made or read.
require_once AB_MCP_DIR . 'includes/sync/class-sync-key.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-anchor.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-grant.php';
// The orders of the production site (T5, the pickup): a confirmed staging
// site makes a package for an order its production site confirms, under the
// account that confirmed the pair; every other request is answered as for
// a route WordPress does not know (AB_MCP_Sync_Order::serve()).
require_once AB_MCP_DIR . 'includes/sync/class-sync-order.php';
add_filter( 'rest_pre_dispatch', array( 'AB_MCP_Sync_Order', 'serve' ), 10, 3 );
// The staging copy (part K1a of «Einrichtung»): «Make a staging copy» on the
// live site stores a secret, and the copy reports with it once from its new
// address; every other request is answered as for a route WordPress does not
// know (AB_MCP_Sync_Copy::serve()).
require_once AB_MCP_DIR . 'includes/sync/class-sync-copy.php';
add_filter( 'rest_pre_dispatch', array( 'AB_MCP_Sync_Copy', 'serve' ), 10, 3 );
// The copy reports at the end of a request while its mark holds (part K2a,
// H7; no scheduled event), and when the page AlphaBridge → Staging opens.
add_action( 'shutdown', array( 'AB_MCP_Sync_Copy', 'at_shutdown' ) );
// WP Staging asks for a login on every REST route of a copy it made: three
// routes of ours, which check who asks themselves, pass (behind_login()).
add_filter( 'wpstg.frontend.allowRestRequestWithoutLogin', array( 'AB_MCP_Sync_Copy', 'behind_login' ), 10, 2 );
// And it shows its login on every page there, from init on. On a copy that
// was shared it gives way to our own page for a visitor, only where our lock
// holds in the same request (replaces_login(), which says why it is asked in
// time). Added as this file loads: WP Staging itself starts later, on
// plugins_loaded.
add_filter( 'wpstg.frontend.showLoginForm', array( 'AB_MCP_Preview_Protection', 'replaces_login' ) );
// When a person last saved the widgets of an area: WordPress keeps no such
// time, and with it the live site can say that an area no click may read was
// changed on the copy (AB_MCP_Sync_Start::locked()).
require_once AB_MCP_DIR . 'includes/sync/class-sync-widget-times.php';
add_action( 'updated_option', array( 'AB_MCP_Sync_Widget_Times', 'stored' ), 10, 3 );
// A widget WordPress takes out of its area by itself, as its plugin or theme
// is not active: noted, so that the live site can tell it from one a person
// removed, and laid with the inactive ones on the classic screen of a copy.
require_once AB_MCP_DIR . 'includes/sync/class-sync-widget-struck.php';
add_action( 'update_option_sidebars_widgets', array( 'AB_MCP_Sync_Widget_Struck', 'stored' ), 10, 2 );
add_action( 'sidebar_admin_setup', array( 'AB_MCP_Sync_Widget_Struck', 'classic_screen' ) );
// A page or a post deleted for good out of the trash of a staging copy, and a
// menu item, category or tag a person deletes there, is
// noted there (AB_MCP_Sync_Gone): asked before every other callback, while its
// terms still name its language, and noted once its row is gone.
require_once AB_MCP_DIR . 'includes/sync/class-sync-gone.php';
add_action( 'before_delete_post', array( 'AB_MCP_Sync_Gone', 'before' ), PHP_INT_MIN, 2 );
add_action( 'deleted_post', array( 'AB_MCP_Sync_Gone', 'deleted' ), 10, 2 );
add_action( 'pre_delete_term', array( 'AB_MCP_Sync_Gone', 'before_term' ), PHP_INT_MIN, 2 );
add_action( 'delete_term', array( 'AB_MCP_Sync_Gone', 'deleted_term' ), 10, 1 );
add_filter( 'rest_request_before_callbacks', array( 'AB_MCP_Sync_Gone', 'rest_begins' ), PHP_INT_MAX, 3 );
add_filter( 'rest_request_after_callbacks', array( 'AB_MCP_Sync_Gone', 'rest_ends' ), PHP_INT_MIN, 3 );
add_action( 'deleted_plugin', array( 'AB_MCP_Sync_Gone', 'deleted_unit' ), 10, 2 );
add_action( 'deleted_theme', array( 'AB_MCP_Sync_Gone', 'deleted_unit' ), 10, 2 );
// The pickup of the production site (T5): a person fetches the state of the
// staging site with one click; the order sheet goes out once, to the
// staging site that asks back (AB_MCP_Sync_Pickup::serve()).
require_once AB_MCP_DIR . 'includes/sync/class-sync-pickup.php';
add_filter( 'rest_pre_dispatch', array( 'AB_MCP_Sync_Pickup', 'serve' ), 10, 3 );
// A staging copy this site makes of itself: the check before it asks whether
// this site answers three requests at a time (AB_MCP_Own_Copy_Asks::serve()).
require_once AB_MCP_DIR . 'includes/copy/class-own-copy-asks.php';
add_filter( 'rest_pre_dispatch', array( 'AB_MCP_Own_Copy_Asks', 'serve' ), 10, 3 );
// «Staging first» (free since 4.15.0): the pre-check of a write on a site
// that counts as the production site, in run_tool(), and its setting.
require_once AB_MCP_DIR . 'includes/class-staging-gate.php';
// The takeover from a staging site (Z8): the tables of the object pairs,
// runs and steps, the pairs, the kinds with their owners and locks, and
// what is never taken over. The tables are made on activation and, when
// the stored version is another, on plugins_loaded: also where Pro loads
// this core itself (on plugins_loaded at priority 0, before this one).
require_once AB_MCP_DIR . 'includes/sync/class-sync-schema.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-pairs.php';
require_once AB_MCP_DIR . 'includes/sync/class-sync-kinds.php';
add_action( 'plugins_loaded', array( 'AB_MCP_Sync_Schema', 'maybe_upgrade' ), 10, 0 );
// Which plugin registers a content type, and how often: noted as it happens,
// since WordPress keeps neither (AB_MCP_Sync_Types).
require_once AB_MCP_DIR . 'includes/sync/class-sync-types.php';
add_action( 'registered_post_type', array( 'AB_MCP_Sync_Types', 'type_registered' ), 10, 2 );
add_action( 'registered_taxonomy', array( 'AB_MCP_Sync_Types', 'taxonomy_registered' ), 10, 3 );
// The takeover lock of a write boundary of a run (Z8, branch 8): while a
// step writes an object, every other request refuses the writes of other
// users and processes to it through the WordPress API (decision 19).
require_once AB_MCP_DIR . 'includes/sync/class-sync-guard.php';
add_action( 'plugins_loaded', array( 'AB_MCP_Sync_Guard', 'arm' ), 11, 0 );
// The entry for a link of the other site of the pair to a page of the plugin
// here (?ab_mcp_open=): before init, where the login of WP Staging and the
// gate of a private copy begin.
add_action( 'plugins_loaded', array( 'AB_MCP_Guidance', 'open_page' ), 10, 0 );
// The protected store of the takeover (Z8): packages, reports and the
// backups of a run, in a folder of this installation outside the web root
// or, after a self-check, in the uploads; its budgets; its daily clean-up.
require_once AB_MCP_DIR . 'includes/class-protected-store.php';
add_action( AB_MCP_Protected_Store::CRON, array( 'AB_MCP_Protected_Store', 'cleanup' ), 10, 0 );
// Beside it, on the live site: the sealed password of its copy goes once the
// sharing is over, also where nobody opens the page.
add_action( AB_MCP_Protected_Store::CRON, array( 'AB_MCP_Sync_Pickup', 'settle_board' ), 10, 0 );
// Restore points of a staging copy (S1): the image of an object before its
// first change after a point, at the core's announcements; the two tables
// are made on activation, on admin_init and before the live site of the copy
// is answered about them, never in a hook that records.
require_once AB_MCP_DIR . 'includes/class-restore-points.php';
AB_MCP_Restore_Points::hook();
require_once AB_MCP_DIR . 'includes/class-admin.php';
require_once AB_MCP_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'AB_MCP_Plugin', 'on_activate' ) );
register_deactivation_hook( __FILE__, array( 'AB_MCP_Plugin', 'on_deactivate' ) );

/**
 * Boot the plugin on init so translated tool-group labels are loaded no earlier
 * than WordPress is ready for them (avoids the _load_textdomain_just_in_time
 * notice on WP 6.7+). The REST route (rest_api_init) and the admin screen
 * (admin_menu) both hook actions that fire after init, so init is early enough.
 */
add_action(
	'init',
	static function () {
		AB_MCP_Plugin::instance();
	}
);
