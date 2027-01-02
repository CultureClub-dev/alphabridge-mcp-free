<?php
/**
 * The admin menu «AlphaBridge» with its pages «AI Connection» and
 * «Staging» (since 4.16.0; before, one settings page under Settings).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

// The section «Takeover» of the page «Staging» (Z8, decision 35).
require_once __DIR__ . '/class-transfer.php';
require_once __DIR__ . '/class-transfer-view.php';

/**
 * Class AB_MCP_Admin
 */
class AB_MCP_Admin {

	/**
	 * The main group of each tool group of the core and of the Pro add-on on
	 * the fine-tuning. Only the display is grouped: the switches, the group a
	 * tool carries in the registry, the access levels and everything a client
	 * sees stay as they are. A tool group missing here goes to «More tools»
	 * unless an add-on names its main group (filter ab_mcp_tool_main_group).
	 */
	const MAIN_OF = array(
		'content'        => 'content',
		'builders'       => 'content',
		'media'          => 'content',
		'taxonomy'       => 'content',
		'widgets'        => 'content',
		'seo'            => 'content',
		'search'         => 'content',
		'options'        => 'site',
		'users'          => 'site',
		'meta-auth'      => 'site',
		'multisite'      => 'site',
		'lifecycle'      => 'code',
		'plugins-themes' => 'code',
		'files'          => 'code',
		'php-snippets'   => 'code',
		'deploy'         => 'code',
		'transfer'       => 'code',
		'blueprint'      => 'code',
		'migration'      => 'code',
		'database'       => 'system',
		'system'         => 'system',
		'ops'            => 'system',
		'woocommerce'    => 'shop',
		'undo'           => 'undo',
		'abilities'      => 'abilities',
		'staging'        => 'site',
	);

	/**
	 * The main group that takes every tool group no other main group claims.
	 */
	const MAIN_MORE = 'more';

	/**
	 * Anchor of the card «Staging» (staging_card_html()).
	 */
	const STAGING_CARD = 'ab-staging-card';

	/**
	 * Anchor of the key of the staging site in the card «Staging»
	 * (staging_trust_html(), Z8).
	 */
	const STAGING_TRUST = 'ab-staging-trust';

	/**
	 * What the page says after the forms of the key and the anchor (Z8,
	 * decision 4): the notice by its code, and for a refusal the code
	 * without ab_mcp_ behind staging_trust_ (trust_notice()), in the
	 * language of the site (branch 13, text/z8).
	 *
	 * @return array<string,array{0:string,1:string}> Code => kind, text.
	 */
	public static function trust_notices() {
		return array(
			'staging_key_made'                         => array( 'success', __( 'The key of this staging site was made. Its fingerprint and pairing code are below: confirm it on the page AlphaBridge → Staging of the production site.', 'alphabridge-mcp' ) ),
			'staging_key_kept'                         => array( 'success', __( 'This staging site has its key already; nothing was changed.', 'alphabridge-mcp' ) ),
			'staging_key_renewed'                      => array( 'success', __( 'The key of this staging site was renewed: packages and fetch addresses of the old key are given out no more. 1. On the production site, open AlphaBridge → Staging. 2. Enter the new pairing code shown below, or fetch the key again. 3. Compare the fingerprint with the one below and confirm it there. Copies of packages delivered before stay readable there for up to 24 hours while the old key is confirmed there; confirming the new key, or removing the pair there, ends that.', 'alphabridge-mcp' ) ),
			'staging_anchor_prepared'                  => array( 'success', __( 'The key of the staging site is prepared, not confirmed. Compare its fingerprint below with the one the staging site shows on its page AlphaBridge → Staging, and confirm it only if the two are the same.', 'alphabridge-mcp' ) ),
			'staging_anchor_confirmed'                 => array( 'success', __( 'The key of the staging site is confirmed: this site reads the packages signed with it.', 'alphabridge-mcp' ) ),
			'staging_pickup_allowed'                   => array( 'success', __( 'Fetching is switched on: the live site fetches its changes from here again. Switch it off here at any time.', 'alphabridge-mcp' ) ),
			'staging_pickup_forbidden'                 => array( 'success', __( 'Fetching is switched off: the live site fetches nothing from here, and the packages it fetched are removed. Switch fetching on here to let it fetch again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_order_role'            => array( 'error', __( 'Nothing was changed: fetching is switched on or off only on a confirmed staging site with its live site paired. Check the role and the pair above, then try again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_order_store'           => array( 'error', AB_MCP_Guidance::with_cause( __( 'Fetching may not be switched off in full: the database refused the write, or a fetched package could not be removed. Once the database of this site accepts changes again and the protected folder (ab-mcp-store) has write permission, switch fetching off again.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_anchor_unknown'                   => array( 'error', __( 'Nothing was changed: the action was not to fetch the key, to enter a pairing code or to confirm the key.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_key_role'              => array( 'error', __( 'Nothing was made: only a confirmed staging site has a key. Confirm the role staging site above first.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_key_failed'            => array( 'error', AB_MCP_Guidance::with_cause( __( 'Nothing was saved: the new key of this staging site could not be made or did not read back from the database, and the old key was removed, so this site signs nothing. Once the database of this site accepts changes again and the PHP extension sodium is there, confirm the role or make the key again.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_sync_anchor_role'           => array( 'error', __( 'Nothing was done: only the confirmed production site anchors the key of a staging site. Confirm the role production site above first.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_pair'           => array( 'error', __( 'Nothing was done: this production site has no staging site paired. Enter the address of the staging site above first.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_not_https'      => array( 'error', __( 'Nothing was fetched: the key is fetched only over https, and the address of the staging site stored here is not an https:// address. Enter the pairing code of the staging site instead.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_unreached'      => array( 'error', __( 'The key could not be fetched: the staging site did not answer this site. Check that it answers (the checklist above), or enter its pairing code instead.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_no_key'         => array( 'error', __( 'The staging site did not give its key (a redirect is not followed). On the staging site, confirm the role staging site and make its key, and update AlphaBridge MCP there; then fetch again, or enter its pairing code instead.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_key_answer'            => array( 'error', __( 'The staging site answered, but not with a key this site can read. Update AlphaBridge MCP on the staging site, or enter its pairing code instead.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_key_code'              => array( 'error', __( 'The pairing code does not read as the code of a staging site. Copy it again in full from the page AlphaBridge → Staging of the staging site and enter it again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_site'           => array( 'error', __( 'Nothing was prepared: the key names another address of the staging site than the one stored here, and the two must be the same exactly. Correct the address on the site that has it wrong, then try again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_nothing'        => array( 'error', __( 'There is no prepared key to confirm. Fetch the key, or enter the pairing code of the staging site, first.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_stale'          => array( 'error', __( 'Not confirmed: the prepared key belongs to another address than the staging site stored now. Fetch the key, or enter the pairing code, again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_fingerprint'    => array( 'error', __( 'Not confirmed: the fingerprint is not the one of the prepared key. Load this page again, compare the fingerprint with the one the staging site shows, and confirm again.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_retired'        => array( 'error', __( 'Nothing was prepared or confirmed: this key of the staging site was confirmed here before and then replaced or revoked (the pair was removed or changed), so it is not confirmed again. 1. On the staging site, open AlphaBridge → Staging and click «Renew the key» under «Key of this staging site». 2. Here, enter its new pairing code or fetch the key again. 3. Compare the fingerprint with the one the staging site shows and confirm it.', 'alphabridge-mcp' ) ),
			'staging_trust_sync_anchor_retired_unclear' => array( 'error', AB_MCP_Sync_Anchor::retired_unclear()->get_error_message() ),
			'staging_trust_sync_anchor_retire_failed'  => array( 'error', AB_MCP_Guidance::with_cause( __( 'The new key was not confirmed: the key it replaces could not be kept as replaced (the database refused the write), and without that the old key could be confirmed again. The old key stays confirmed. Once the database of this site accepts changes again, confirm the new key again here.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_staging_busy'               => array( 'error', __( 'Nothing was changed: the pair or the key of the staging site is being changed on this site at this moment, for example by the report of a staging copy. Wait a minute, then do it again.', 'alphabridge-mcp' ) ),
			// Sentence 15 for the person; the error of the assistant and the
			// hub keeps its technical words (AB_MCP_Staging::store_failed()).
			'staging_trust_staging_store'              => array( 'error', AB_MCP_Guidance::with_cause( __( 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_staging_withdraw'           => array( 'error', AB_MCP_Guidance::with_cause( __( 'Nothing was changed: the staging copy prepared on this site could not be withdrawn (the database refused or changed the write), and a copy made before could still connect. Once the database of this site accepts changes again, save again.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_sync_anchor_revoke_failed'  => array( 'error', AB_MCP_Guidance::with_cause( __( 'Nothing was saved: the pair stays as it was, because the confirmed key of the staging site could not be kept as revoked (the database refused the write), and without that it could be confirmed here again. Once the database of this site accepts changes again, remove or change the pair again.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_sync_anchor_write_failed'   => array( 'error', AB_MCP_Guidance::with_cause( __( 'The key was not confirmed: the anchor did not read back from the database. Once the database of this site accepts changes again, confirm the key again here.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_trust_sync_mac_failed'            => array( 'error', AB_MCP_Guidance::with_cause( __( 'This staging site has its key, but the secret its fetch addresses are signed with could not be stored (the database refused the write). Once the database of this site accepts changes again, make the package again; the key and its confirmation on the production site stay.', 'alphabridge-mcp' ), 'options' ) ),
		);
	}

	/**
	 * The user meta that says this user folded the card «Staging» ('1');
	 * absent: unfolded. Per user, as WordPress keeps the boxes a user
	 * closed; uninstall.php removes it from every user.
	 */
	const STAGING_CARD_FOLDED = 'ab_mcp_staging_card_folded';

	/**
	 * The transient, per user, that keeps what «Back to» refused for the
	 * notice after the redirect (S1-2); it ends after ten minutes, as the
	 * outcome of the takeover does (AB_MCP_Transfer::OUTCOME).
	 */
	const RP_SAID = 'ab_mcp_rp_said_';

	/**
	 * The transient, per user, on the live site: the question before «Back
	 * to» a restore point as the copy gave it for this person's click
	 * (AB_MCP_Copy_Board::asked()), with the pair it was asked for, for the
	 * page after the redirect (asked_back()); it ends after ten minutes.
	 */
	const RP_ASK = 'ab_mcp_rp_ask_';

	/**
	 * The transient, per user, that says for the page after the redirect
	 * that a click made the copy private and its page cache was not emptied,
	 * on the copy (cache_left()) and on its live site (copy_share_html()):
	 * said once (cache_click()), and over after five minutes.
	 */
	const CACHE_LEFT = 'ab_mcp_cache_left_';

	/**
	 * Id of the card «Show the copy to someone» on the live site
	 * (copy_share_html()); its own, as the section «Password protection» may
	 * stand on the same page (AB_MCP_Preview_Protection::ANCHOR).
	 */
	const COPY_SHARE = 'ab-copy-share';

	/** Id of the card «Restore points», of a staging copy and of its live site (copy_points_html()): never both on one page. */
	const POINTS = 'ab-restore-points';

	/**
	 * The page under Settings that carried the whole screen before 4.16.0
	 * (options-general.php?page=alphabridge-mcp). It stays registered, out of the menu,
	 * so its address leads on to «AI Connection» (forward_old_page()).
	 */
	const OLD_PAGE = 'alphabridge-mcp';

	/**
	 * The four stylesheet loaders of a Pro add-on before 4.16.0, which load
	 * only on the hook of the old page (the same names since the public Pro
	 * 4.10.0). enqueue_assets() calls them with that hook on this plugin's
	 * pages, as long as the add-on has no ab_mcp_pro_is_core_screen().
	 */
	const OLD_PRO_ASSETS = array(
		'ab_mcp_pro_undo_assets',
		'ab_mcp_pro_deploy_assets',
		'ab_mcp_pro_abilities_assets',
		'ab_mcp_pro_aff_assets',
	);

	/**
	 * The hook those loaders compare with, written as they write it.
	 */
	const OLD_PRO_HOOK = 'settings_page_alphabridge-mcp';

	/**
	 * The Freemius checkout of the Pro plan, the address the website's
	 * buttons fall back to. A link adds only what opens (the billing cycle)
	 * and never any tracking; «Get Pro» opens the yearly one.
	 */
	const PRO_CHECKOUT = 'https://checkout.freemius.com/plugin/35076/plan/57642/';

	/**
	 * The hook suffixes WordPress gave back when menu() registered the pages:
	 * 'menu', 'connection', 'staging' and 'old'. False for a page a user
	 * without the right does not get (add_submenu_page()); empty before
	 * admin_menu. Kept rather than built from the titles: the part before
	 * «_page_» comes from the menu's title through sanitize_title().
	 *
	 * @var array<string,string|false>
	 */
	private static $hooks = array();

	/**
	 * The name of the constant wp-config.php sets for the address of this
	 * site, read for sentences on «Staging» only (wp_home_text(), and
	 * sentence 11c and the host's password protection in
	 * preview_live_html() and preview_host_html()). A seam:
	 * the tests name a constant of their own, as WP_HOME cannot be defined
	 * in their process and taken back.
	 *
	 * @var string
	 */
	private static $home_constant = 'WP_HOME';

	/**
	 * Seconds a click on the card «Show the copy to someone» on the live site
	 * waits for the lock of the pickup, which the question the page asks in
	 * the background holds while the copy answers (handle_copy_board()).
	 * Another value is set by tests only.
	 *
	 * @var int
	 */
	private static $step_wait = 20;

	/**
	 * The tool registry, handed in by the plugin; looked up when not.
	 *
	 * @var AB_MCP_Tool_Registry|null
	 */
	private $registry;

	/**
	 * Hooks.
	 *
	 * @param AB_MCP_Tool_Registry|null $registry The plugin's registry. The plugin
	 *                                            builds this screen while it is
	 *                                            itself still being built, so it
	 *                                            hands its registry in rather than
	 *                                            have it looked up then.
	 */
	public function __construct( $registry = null ) {
		$this->registry = $registry instanceof AB_MCP_Tool_Registry ? $registry : null;
		add_action( 'admin_menu', array( $this, 'menu' ) );
		// After every other callback, the SDK of a Pro add-on before 4.16.0
		// (999999999) included: it looks for the old page under Settings.
		add_action( 'admin_menu', array( $this, 'hide_old_page' ), PHP_INT_MAX );
		add_filter( 'plugin_action_links_' . AB_MCP_BASENAME, array( $this, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_ab_mcp_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_ab_mcp_site_mode', array( $this, 'handle_site_mode' ) );
		add_action( 'admin_post_ab_mcp_mode_notice', array( $this, 'handle_mode_notice_dismiss' ) );
		add_action( 'admin_post_ab_mcp_terms_notice', array( $this, 'handle_terms_notice_dismiss' ) );
		add_action( 'admin_notices', array( $this, 'mode_notice' ) );
		add_action( 'admin_notices', array( $this, 'connect_notice' ) );
		add_action( 'admin_notices', array( $this, 'review_notice' ) );
		add_action( 'admin_notices', array( $this, 'preview_notice' ) );
		add_action( 'admin_post_ab_mcp_token', array( $this, 'handle_token' ) );
		// «Remove old connections» beside sentence 10 in «Your connections».
		add_action( 'admin_post_ab_mcp_tokens_left_out', array( $this, 'handle_tokens_left_out' ) );
		add_action( 'admin_post_ab_mcp_connection_settings', array( $this, 'handle_connection_settings' ) );
		add_action( 'admin_post_ab_mcp_firewall_check', array( $this, 'handle_firewall_check' ) );
		add_action( 'admin_post_ab_mcp_connection_check', array( $this, 'handle_connection_check' ) );
		// «Check again» in the row of the staging copy of «Is your AI
		// connected?», and the question admin.js asks there in the
		// background: one handler for both (V).
		add_action( 'admin_post_ab_mcp_copy_status', array( $this, 'handle_copy_status' ) );
		// The card «Show the copy to someone» on the live site (R2): its
		// steps go to the copy, never to this site.
		add_action( 'admin_post_ab_mcp_copy_board', array( $this, 'handle_copy_board' ) );
		// «Close the record» of an address change that is not finished
		// (since 4.17.0, AB_MCP_Site_Address_Journal), on the same card.
		add_action( 'admin_post_ab_mcp_address_journal', array( $this, 'handle_address_journal' ) );
		add_action( 'admin_post_ab_mcp_direct_signin', array( $this, 'handle_direct_signin' ) );
		add_action( 'admin_post_ab_mcp_audit_clear', array( $this, 'handle_audit_clear' ) );
		add_action( 'admin_post_ab_mcp_connect_dismiss', array( $this, 'handle_connect_dismiss' ) );
		add_action( 'admin_post_ab_mcp_review_dismiss', array( $this, 'handle_review_dismiss' ) );
		add_action( 'admin_post_ab_mcp_review_go', array( $this, 'handle_review_go' ) );
		// The card «Show the copy to someone» and the section «Password
		// protection» (AB_MCP_Preview_Protection): plain forms.
		add_action( 'admin_post_ab_mcp_preview_protection', array( $this, 'handle_preview_protection' ) );
		// The role of the site, the other site of its pair and the host
		// (free since 4.15.0, AB_MCP_Staging): a plain form.
		add_action( 'admin_post_ab_mcp_staging', array( $this, 'handle_staging_record' ) );
		// «Staging first» (free since 4.15.0, AB_MCP_Staging_Gate): the
		// setting, and the release, revocation and «ask again» of one
		// connection. Plain forms.
		add_action( 'admin_post_ab_mcp_staging_first', array( $this, 'handle_staging_first' ) );
		add_action( 'admin_post_ab_mcp_staging_connection', array( $this, 'handle_staging_connection' ) );
		// The key of a staging site and its anchor on the production site
		// (Z8, decision 4): made, fetched, entered and confirmed by a person
		// here; a tool or the hub prepares at most. Plain forms.
		add_action( 'admin_post_ab_mcp_staging_key', array( $this, 'handle_staging_key' ) );
		add_action( 'admin_post_ab_mcp_staging_key_renew', array( $this, 'handle_staging_key_renew' ) );
		add_action( 'admin_post_ab_mcp_staging_anchor', array( $this, 'handle_staging_anchor' ) );
		// «Save and fetch» (K5): the pairing code of the staging site, pasted
		// by a person on the live site, pairs and confirms its key. A plain form.
		add_action( 'admin_post_ab_mcp_staging_code', array( $this, 'handle_staging_code' ) );
		// «Make a staging copy» on the live site (part K1a of «Einrichtung»):
		// a plain form; the copy reports from its new address by itself.
		add_action( 'admin_post_ab_mcp_staging_copy', array( $this, 'handle_staging_copy' ) );
		// The production site fetches the changes of its staging site there
		// (AB_MCP_Sync_Order); a person switches that off and on here.
		add_action( 'admin_post_ab_mcp_staging_pickup', array( $this, 'handle_staging_pickup' ) );
		// The card «Restore points» on a staging copy (S1): «Save this
		// state» and ✕, each a plain form with a nonce of its own.
		add_action( 'admin_post_ab_mcp_restore_point_save', array( $this, 'handle_restore_point_save' ) );
		add_action( 'admin_post_ab_mcp_restore_point_remove', array( $this, 'handle_restore_point_remove' ) );
		add_action( 'admin_post_ab_mcp_restore_point_back', array( $this, 'handle_restore_point_back' ) );
		// The section «Takeover» (Z8, decision 35, branch 12): each form a
		// handler of its own, each with its nonce bound to its object.
		add_action( 'admin_post_ab_mcp_transfer_abort', array( $this, 'handle_transfer_abort' ) );
		add_action( 'admin_post_ab_mcp_transfer_checked', array( $this, 'handle_transfer_checked' ) );
		add_action( 'admin_post_ab_mcp_transfer_back', array( $this, 'handle_transfer_back' ) );
		add_action( 'admin_post_ab_mcp_transfer_go_on', array( $this, 'handle_transfer_go_on' ) );
		add_action( 'admin_post_ab_mcp_transfer_take', array( $this, 'handle_transfer_take' ) );
		add_action( 'admin_post_ab_mcp_transfer_decide', array( $this, 'handle_transfer_decide' ) );
		add_action( 'admin_post_ab_mcp_transfer_pickup', array( $this, 'handle_transfer_pickup' ) );
		add_action( 'admin_post_ab_mcp_transfer_discard', array( $this, 'handle_transfer_discard' ) );
		add_action( 'admin_post_ab_mcp_transfer_notes', array( $this, 'handle_transfer_notes' ) );
		add_action( 'admin_post_ab_mcp_transfer_all', array( $this, 'handle_transfer_all' ) );
		add_action( 'admin_post_ab_mcp_transfer_all_back', array( $this, 'handle_transfer_all_back' ) );
		// «Put this state live» in the card «Your staging copy is ready» (P).
		add_action( 'admin_post_ab_mcp_put_live', array( $this, 'handle_put_live' ) );
		add_action( 'admin_post_ab_mcp_put_live_undo', array( $this, 'handle_put_live_undo' ) );
		add_action( 'admin_post_ab_mcp_put_live_plugin', array( $this, 'handle_put_live_plugin' ) );
		add_action( 'admin_post_ab_mcp_put_live_post', array( $this, 'handle_put_live_post' ) );
		// The card «Staging» folded or unfolded: the details element folds
		// at once, and admin.js keeps the choice for this user over ajax.
		add_action( 'wp_ajax_ab_mcp_staging_card', array( $this, 'ajax_staging_card' ) );
		// Creating or rotating a token reveals a secret. That is done over
		// authenticated admin-ajax so the plaintext is returned once, directly to
		// the admin's own browser, and is never written to the database — not even
		// to a short-lived transient (which, without a persistent object cache,
		// lands in wp_options).
		add_action( 'wp_ajax_ab_mcp_create_token', array( $this, 'ajax_create_token' ) );
		add_action( 'wp_ajax_ab_mcp_rotate_token', array( $this, 'ajax_rotate_token' ) );
		add_action( 'wp_ajax_ab_mcp_enable_url_auth', array( $this, 'ajax_enable_url_auth' ) );
	}

	/**
	 * Register the menu «AlphaBridge», right below Settings (80), with its two
	 * pages, and the old page under Settings.
	 *
	 * The menu's title stays «AlphaBridge» in every language: it is the name,
	 * and it gives the page hooks their first part. WordPress puts a first
	 * entry under a menu of its own that points at the menu itself; it goes,
	 * so the menu links to its first page, «AI Connection», and shows two
	 * entries. The menu's own address leads there (forward_menu()). Each of
	 * these pages has a callback: without one WordPress ends the request with
	 * «Cannot load» before the load- hook that leads on.
	 *
	 * The old page stays registered under Settings, so its address passes the
	 * access check of WordPress and leads on (forward_old_page()), and so the
	 * SDK of a Pro add-on before 4.16.0 finds it where it looks: it sorts its
	 * own pages behind it, or puts the licence screen in its place. It leaves
	 * the menu only at the end of admin_menu (hide_old_page()).
	 */
	public function menu() {
		self::$hooks['menu'] = add_menu_page(
			'AlphaBridge',
			'AlphaBridge',
			'manage_options',
			AB_MCP_Guidance::MENU,
			array( $this, 'render' ),
			self::menu_icon(),
			81
		);
		self::$hooks['connection'] = add_submenu_page(
			AB_MCP_Guidance::MENU,
			__( 'AI Connection', 'alphabridge-mcp' ),
			__( 'AI Connection', 'alphabridge-mcp' ),
			'manage_options',
			AB_MCP_Guidance::PAGES['connection'],
			array( $this, 'render' )
		);
		self::$hooks['staging'] = add_submenu_page(
			AB_MCP_Guidance::MENU,
			__( 'Staging', 'alphabridge-mcp' ),
			__( 'Staging', 'alphabridge-mcp' ),
			'manage_options',
			AB_MCP_Guidance::PAGES['staging'],
			array( $this, 'render_staging' )
		);
		remove_submenu_page( AB_MCP_Guidance::MENU, AB_MCP_Guidance::MENU );
		self::$hooks['old'] = add_options_page(
			'AlphaBridge MCP',
			'AlphaBridge MCP',
			'manage_options',
			self::OLD_PAGE,
			array( $this, 'render' )
		);
		if ( is_string( self::$hooks['menu'] ) && '' !== self::$hooks['menu'] ) {
			add_action( 'load-' . self::$hooks['menu'], array( $this, 'forward_menu' ) );
		}
		if ( is_string( self::$hooks['old'] ) && '' !== self::$hooks['old'] ) {
			add_action( 'load-' . self::$hooks['old'], array( $this, 'forward_old_page' ) );
		}
		if ( is_string( self::$hooks['staging'] ) && '' !== self::$hooks['staging'] ) {
			// A staging copy reports to its live site when this page opens,
			// before it renders (part K2a, H7); nothing where this site is none.
			add_action( 'load-' . self::$hooks['staging'], array( 'AB_MCP_Sync_Copy', 'at_page' ) );
		}
	}

	/**
	 * The icon of the menu: the double arrow of the AlphaBridge logo, in one
	 * colour, as WordPress colours a menu icon given as an SVG (the fill
	 * follows the colour scheme). The geometry of the logo's vector form;
	 * the frame is cut to the arrow.
	 *
	 * @return string A data: address.
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="18 18 220 220"><path fill="black" d="M28 128 L88 68 L88 104 L168 104 L168 68 L228 128 L168 188 L168 152 L88 152 L88 188 Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the form WordPress takes an SVG menu icon in.
	}

	/**
	 * Take the old page out of the menu, at the very end of admin_menu, while
	 * it is still this plugin's page. The SDK of a Pro add-on before 4.16.0
	 * puts its licence screen in its place, until the licence is activated:
	 * it takes the page's callbacks off and hangs its own on
	 * (override_submenu_action()). Then the entry stays where that add-on
	 * shows it, and the address does not lead on.
	 */
	public function hide_old_page() {
		if ( $this->old_page_is_ours() ) {
			remove_submenu_page( 'options-general.php', self::OLD_PAGE );
		}
	}

	/**
	 * Whether the old page still shows this plugin's screen: its callback
	 * hangs on the page hook WordPress gave back for it.
	 *
	 * @return bool
	 */
	private function old_page_is_ours() {
		$hook = self::$hooks['old'] ?? false;
		return is_string( $hook ) && '' !== $hook && false !== has_action( $hook, array( $this, 'render' ) );
	}

	/**
	 * The menu's own address, admin.php?page=alphabridge, which the menu
	 * does not link to: on to «AI Connection» (load- hook of the page).
	 */
	public function forward_menu() {
		if ( current_user_can( 'manage_options' ) ) {
			self::forward( AB_MCP_Guidance::settings_url() );
		}
	}

	/**
	 * The address of the page before 4.16.0,
	 * options-general.php?page=alphabridge-mcp, from bookmarks, older answers
	 * and older add-ons: on to «AI Connection», unless an older SDK shows its
	 * licence screen there (old_page_is_ours()). An anchor stays with the
	 * browser: it keeps the one of the address it was sent away from (RFC
	 * 9110, section 10.2.2). One of the card «Staging» names a part that is
	 * on «Staging» now; there admin.js goes on (enqueue_assets()).
	 */
	public function forward_old_page() {
		if ( current_user_can( 'manage_options' ) && $this->old_page_is_ours() ) {
			self::forward( AB_MCP_Guidance::settings_url() );
		}
	}

	/**
	 * Send the request on to $target, an address of this site's admin, with
	 * every parameter of its query except «page», unchanged: unslashed first
	 * (WordPress slashes $_GET, wp_magic_quotes()), then encoded key by key
	 * and value by value, nested ones too (RFC 3986), so that wp_redirect()
	 * strips nothing on the way to the header. A GET answers 302; a POST
	 * answers 307, so the browser sends the same form again, with its
	 * method and its fields, to the new address. Nothing of the form goes
	 * into the address. The target is the caller's, never one from the
	 * request.
	 *
	 * @param string $target The address to lead to, without a fragment.
	 */
	public static function forward( $target ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the query goes on as it came; nothing is read from it here, and nothing changes.
		$args = is_array( $_GET ) ? wp_unslash( $_GET ) : array();
		unset( $args['page'] );
		$query  = http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( '' !== $query ) {
			$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $query;
		}
		wp_safe_redirect( $target, 'POST' === $method ? 307 : 302 );
		exit;
	}

	/**
	 * Whether $hook is one of the two pages of the menu, «AI Connection» or
	 * «Staging»: the hook suffix admin_enqueue_scripts passes, against the
	 * ones WordPress gave back for them. A page a user does not get has none
	 * (false), and nothing matches it. An add-on asks this before it loads
	 * its own files.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return bool
	 */
	public static function is_own_screen( $hook ) {
		if ( ! is_string( $hook ) || '' === $hook ) {
			return false;
		}
		foreach ( array( 'connection', 'staging' ) as $page ) {
			if ( isset( self::$hooks[ $page ] ) && $hook === self::$hooks[ $page ] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The «Settings» link in this plugin's row of the plugin list, first in
	 * the row as WordPress plugins usually put it, so the page is one click
	 * away right after activation. Only for those who may open the page; the
	 * others would land on WordPress's «not allowed».
	 *
	 * Bundled in Pro, this file is not a plugin of its own and the filter
	 * never fires; Pro puts the link into its own row.
	 *
	 * @param array $links The row's links.
	 * @return array
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) || ! current_user_can( 'manage_options' ) ) {
			return $links;
		}
		$settings = '<a href="' . esc_url( AB_MCP_Guidance::settings_url() ) . '">' . esc_html__( 'Settings', 'alphabridge-mcp' ) . '</a>';
		return array( 'settings' => $settings ) + $links;
	}

	/**
	 * The tool registry.
	 *
	 * @return AB_MCP_Tool_Registry
	 */
	private function registry() {
		if ( null === $this->registry ) {
			$this->registry = AB_MCP_Plugin::instance()->registry;
		}
		return $this->registry;
	}

	/**
	 * Capability guard.
	 */
	private function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * Save the fine-tuning: the tool switches, and whatever an add-on put
	 * into the same form (filter ab_mcp_fine_group_html), which the add-on
	 * saves on the action ab_mcp_fine_save. One button saves both.
	 */
	public function handle_save() {
		$this->guard();
		check_admin_referer( 'ab_mcp_save' );

		$registry = $this->registry();
		$enabled  = isset( $_POST['enabled_tools'] ) && is_array( $_POST['enabled_tools'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['enabled_tools'] ) )
			: array();

		$state = array();
		foreach ( $registry->all() as $name => $def ) {
			$state[ $name ] = in_array( $name, $enabled, true );
		}
		AB_MCP_Settings::set_tool_state( $state );

		/**
		 * Fires when the fine-tuning is saved, after the core stored the tool
		 * switches. The capability and the form's nonce (ab_mcp_save) are
		 * checked; an add-on stores the fields it added to the form
		 * (ab_mcp_fine_group_html), sanitizing them itself.
		 *
		 * @since 4.5.0
		 *
		 * @param array $posted The posted fields, unslashed.
		 */
		do_action( 'ab_mcp_fine_save', wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each add-on sanitizes the fields it reads; the nonce is checked above.

		// A connected client may cache the tool list it loaded, and this endpoint
		// offers no server-initiated stream, so it cannot push a
		// notifications/tools/list_changed. Say what to do if the change is not visible.
		$this->redirect( 'tools_saved', 'ab-fine' );
	}

	/**
	 * Switch write access on or off (AB_MCP_Site_Mode).
	 *
	 * On only with the one box ticked, and only for the wording in force: a
	 * form loaded under an earlier version (version 3 had two boxes), or
	 * showing another wording (another language, another edition, another
	 * role of the site), is refused, so the record never names a text the
	 * administrator did not have on the screen. Whether the ticked box agreed
	 * to the Terms of Use follows from the wording it showed: it carried
	 * their sentence where AB_MCP_Site_Mode::terms_required(). Each refusal
	 * says what to do and where. Off needs no box; it only takes away.
	 * Switching on switches every tool on
	 * (AB_MCP_Site_Mode::switch_to_full()); the connections and their access
	 * levels stay as they are. A form to switch on that arrives while write
	 * access is already on (an old tab, a second click) changes nothing.
	 */
	public function handle_site_mode() {
		$this->guard();
		check_admin_referer( 'ab_mcp_site_mode' );

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( AB_MCP_Site_Mode::READ === $mode ) {
			AB_MCP_Site_Mode::switch_to_read( get_current_user_id(), AB_MCP_Site_Mode::SOURCE_FORM );
			$this->redirect( 'mode_read' );
		}
		if ( AB_MCP_Site_Mode::FULL !== $mode ) {
			$this->redirect( 'mode_unknown' );
		}
		if ( AB_MCP_Site_Mode::is_full() ) {
			$this->redirect( 'mode_already_full' );
		}
		$version = isset( $_POST['notice_version'] ) ? sanitize_text_field( wp_unslash( $_POST['notice_version'] ) ) : '';
		$hash    = isset( $_POST['notice_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['notice_hash'] ) ) : '';
		if ( AB_MCP_Site_Mode::NOTICE_VERSION !== $version || ! hash_equals( AB_MCP_Site_Mode::notice_hash(), $hash ) ) {
			$this->redirect( 'mode_stale' );
		}
		$confirmed = isset( $_POST['confirm_full'] ) ? sanitize_text_field( wp_unslash( $_POST['confirm_full'] ) ) : '';
		if ( '1' !== $confirmed ) {
			$this->redirect( 'mode_unconfirmed' );
		}
		AB_MCP_Site_Mode::switch_to_full( get_current_user_id(), AB_MCP_Site_Mode::SOURCE_FORM, AB_MCP_Site_Mode::terms_required() );
		$this->redirect( 'mode_full' );
	}

	/**
	 * «Dismiss» on the notice that write access is on without an agreement
	 * to the Terms of Use: remembered for this version of the terms.
	 */
	public function handle_terms_notice_dismiss() {
		$this->guard();
		check_admin_referer( 'ab_mcp_terms_notice' );
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_TERMS_NOTICE, AB_MCP_Site_Mode::TERMS_VERSION );
		$this->redirect( 'terms_notice_dismissed' );
	}

	/**
	 * The notice on this page while write access is on without an agreement
	 * to the Terms of Use where one is needed (AB_MCP_Site_Mode::terms_pending()):
	 * switched on before the plugin asked for it, or by code. It says that
	 * the agreement is asked for the next time write access is switched on,
	 * and write access stays on until then (decision 07.10.2026: a notice,
	 * no pause). Shown on this page only, until an administrator dismisses
	 * it for this version of the terms. A form, so that dismissing works
	 * without JavaScript.
	 *
	 * @return string HTML, escaped; '' when there is nothing to say.
	 */
	private function terms_notice_html() {
		if ( ! AB_MCP_Site_Mode::terms_pending() || AB_MCP_Site_Mode::TERMS_VERSION === AB_MCP_Settings::get( AB_MCP_Settings::KEY_TERMS_NOTICE, '' ) ) {
			return '';
		}
		$html  = '<div class="notice notice-info ab-terms-notice"><p><strong>' . esc_html__( 'New: Terms of Use for write access.', 'alphabridge-mcp' ) . '</strong> ';
		$html .= esc_html__( 'Whoever switches on write access now agrees to the Terms of Use. On this site write access was switched on before that and stays on; an administrator agrees the next time it is switched on.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p class="ab-mode-notice__actions">';
		$html .= '<a class="button" href="' . esc_url( AB_MCP_Site_Mode::terms_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the Terms of Use', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a> ';
		$html .= wp_nonce_field( 'ab_mcp_terms_notice', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_terms_notice"><button type="submit" class="button">' . esc_html__( 'Dismiss', 'alphabridge-mcp' ) . '</button></p></form></div>';
		return $html;
	}

	/**
	 * «Dismiss» on the notice about the update that brought write access.
	 */
	public function handle_mode_notice_dismiss() {
		$this->guard();
		check_admin_referer( 'ab_mcp_mode_notice' );
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_MODE_NOTICE, false );
		$this->redirect( 'mode_notice_dismissed' );
	}

	/**
	 * The notice after the update that brought write access (from a version
	 * before 4.4.0), on the admin screens of administrators until one of them
	 * dismisses it or switches (AB_MCP_Settings::KEY_MODE_NOTICE). The page
	 * «AI Connection» shows it itself, at the top before the heading
	 * (render()), with no link to the page it is on; «Staging» has no switch
	 * and shows the notice as every other screen does.
	 */
	public function mode_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! AB_MCP_Settings::get( AB_MCP_Settings::KEY_MODE_NOTICE, false ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides where the notice is shown; no state is changed.
		if ( isset( $_GET['page'] ) && AB_MCP_Guidance::PAGES['connection'] === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		echo $this->mode_notice_html( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside mode_notice_html().
	}

	/**
	 * The notice about a preview protection stored on this site that does
	 * not apply at this address (AB_MCP_Preview_Protection::state(): it came
	 * with the database of a staging copy pushed to the live site), on the
	 * admin screens of administrators while it is stored: visitors see the
	 * site, what about search engines (preview_inherited_html()), and the
	 * way to the section. Switching the protection on or off ends it, over
	 * either button of sentence 4 too. A protection that applies here has
	 * no notice: its section says it (preview_status_text(), 7 and 11c). On a
	 * staging copy, which has the card in place of the section
	 * (share_card_html()): that it is open, with the way to the card.
	 */
	public function preview_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! AB_MCP_Preview_Protection::state()['inherited'] ) {
			return;
		}
		$link = '<a href="' . esc_url( AB_MCP_Guidance::settings_url( AB_MCP_Preview_Protection::ANCHOR ) ) . '">';
		$html = '<div class="notice notice-warning ab-preview-notice"><p>';
		if ( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ) {
			$html .= esc_html__( 'Open: everyone who knows the address can see this copy.', 'alphabridge-mcp' ) . ' ' . $link . esc_html__( 'Show the copy to someone', 'alphabridge-mcp' ) . '</a></p></div>';
		} else {
			$html .= esc_html__( 'The password protection of your staging copy is off here. Visitors can see this site.', 'alphabridge-mcp' ) . '</p>';
			$html .= $this->preview_inherited_html( true );
			$html .= '<p>' . $link . esc_html__( 'Open Password protection', 'alphabridge-mcp' ) . '</a></p></div>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * For a preview protection stored here that does not apply at this
	 * address: while blog_public is 0, sentence 4b (sentence 5 where the 0
	 * did not come from AlphaBridge); after a push the pair proves, where
	 * AlphaBridge set the 0 (AB_MCP_Preview_Protection::kept_away(), F2),
	 * sentence 4 with its two buttons instead, which send
	 * the form of the protection (handle_preview_protection()): off sets
	 * blog_public back, keep leaves it. Nothing while search engines may
	 * index the site.
	 *
	 * @param bool $notice For the notice (buttons of wp-admin), or the section.
	 * @return string HTML, escaped.
	 */
	private function preview_inherited_html( $notice ) {
		if ( AB_MCP_Preview_Protection::kept_away() ) {
			$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-preview__kept">';
			$html .= '<p>' . esc_html__( 'Search engines are still blocked on this site, as they were on your staging copy.', 'alphabridge-mcp' ) . '</p><p>';
			$html .= self::preview_fields();
			// What this page showed: the protection inherited (A1). The handler
			// switches off nothing that applies here by the time it is sent.
			$html .= '<input type="hidden" name="inherited" value="1">';
			$html .= '<button type="submit" class="' . ( $notice ? 'button button-primary' : 'ab-btn' ) . '" name="preview" value="off">' . esc_html__( 'Allow search engines', 'alphabridge-mcp' ) . '</button> ';
			$html .= '<button type="submit" class="' . ( $notice ? 'button' : 'ab-btn ab-btn--ghost' ) . '" name="preview" value="keep">' . esc_html__( 'Keep them blocked', 'alphabridge-mcp' ) . '</button>';
			return $html . '</p></form>';
		}
		if ( AB_MCP_Preview_Protection::discouraged() ) {
			// Switching off sets back only a remembered value other than 0 (B1).
			$remembered = AB_MCP_Preview_Protection::gives_back();
			if ( null === $remembered || '0' === $remembered ) {
				return '<p>' . esc_html__( 'Search engines are blocked on this site. To allow them, open Settings → Reading in WordPress.', 'alphabridge-mcp' ) . '</p>';
			}
			// 4b: «Switch off» of the section «Password protection» sets it
			// back (shown there for an inherited protection).
			return '<p>' . esc_html__( 'Search engines are still blocked on this site, as they were on your staging copy. To allow them again, click “Switch off” under Password protection.', 'alphabridge-mcp' ) . '</p>';
		}
		return '';
	}

	/**
	 * The request for a review on the Dashboard and the Plugins screen, for
	 * those who may open the plugin's page, once it is due
	 * (AB_MCP_Review_Notice). The plugin's own page shows it as a strip in its
	 * header instead.
	 */
	public function review_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo AB_MCP_Review_Notice::render_notice( self::notice_screen() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside render_notice().
	}

	/**
	 * The way to the first connection on the Dashboard and the Plugins screen
	 * (AB_MCP_Connect_Notice, which decides who sees it and when).
	 */
	public function connect_notice() {
		echo AB_MCP_Connect_Notice::render( self::notice_screen() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside render().
	}

	/**
	 * The screens the plugin's notices stand on besides its own page: the
	 * name a notice carries in its links => the file of wp-admin.
	 */
	const NOTICE_SCREENS = array(
		'dashboard' => 'index.php',
		'plugins'   => 'plugins.php',
	);

	/**
	 * The name of the current screen in NOTICE_SCREENS, or '' for any other.
	 *
	 * @return string
	 */
	private static function notice_screen() {
		global $pagenow;
		return (string) array_search( $pagenow, self::NOTICE_SCREENS, true );
	}

	/**
	 * The notice after the update: the site reads only now, and where write
	 * access is switched on. A form, so that dismissing works without
	 * JavaScript.
	 *
	 * @param bool $elsewhere Shown on another screen than «AI Connection»,
	 *                        with a link to the switch there.
	 * @return string HTML, escaped.
	 */
	private function mode_notice_html( $elsewhere ) {
		$html  = '<div class="notice notice-warning ab-mode-notice"><p><strong>' . esc_html__( 'AlphaBridge MCP now only reads on this site.', 'alphabridge-mcp' ) . '</strong> ';
		$html .= esc_html__( 'Since this update, your AI can read this site, but not create, change or delete anything. To allow it again, switch on write access at the top of AlphaBridge → AI Connection, at your own risk. That switches every tool on; you can switch single tools off there afterwards.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p class="ab-mode-notice__actions">';
		if ( $elsewhere ) {
			$html .= '<a class="button button-primary" href="' . esc_url( AB_MCP_Guidance::settings_url( 'ab-mode' ) ) . '">' . esc_html__( 'Open AlphaBridge → AI Connection', 'alphabridge-mcp' ) . '</a> ';
		}
		$html .= wp_nonce_field( 'ab_mcp_mode_notice', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_mode_notice"><button type="submit" class="button">' . esc_html__( 'Dismiss', 'alphabridge-mcp' ) . '</button></p></form></div>';
		return $html;
	}

	/**
	 * A small icon, drawn here so nothing loads from outside. Always beside
	 * a word that says the same, so it is hidden from screen readers.
	 *
	 * @param string $name power, eye, pen, chevron or gift.
	 * @param int    $size Width and height in pixels.
	 * @return string SVG.
	 */
	private static function icon( $name, $size = 16 ) {
		$paths = array(
			'power'   => '<path d="M12 2v10"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>',
			'eye'     => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'pen'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
			'chevron' => '<path d="M9 6l6 6-6 6"/>',
			'gift'    => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
		);
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return '<svg class="ab-ico ab-ico--' . $name . '" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * The main switch, the first card of the page: «Your AI may change this
	 * site» («this copy» on a confirmed staging site), for every connection
	 * alike, with one line that says the state. Off (the default) the switch
	 * is grey; on it turns green, and the card says since when and by whom it
	 * was confirmed.
	 *
	 * The switch is a button with role switch. Off, it submits the form that
	 * switches on, and that form asks for one box: the agreement to the Terms
	 * of Use where no paid licence makes it unnecessary
	 * (AB_MCP_Site_Mode::terms_required()), and that the AI can change the
	 * site at once, at the owner's own risk (AB_MCP_Site_Mode::checkbox_text()),
	 * with the lines about statutory rights and the backup and the link to
	 * the terms under it. With JavaScript the switch unfolds the box,
	 * «Switch on» and «Cancel» under it (admin.js); without it they stand in
	 * the card as a plain form, and the browser asks for the box before it
	 * sends.
	 * handle_site_mode() refuses the switch without it all the same. On, the
	 * switch submits the form that switches off: one click, no question.
	 *
	 * Without Pro (pro_offered()) a line says what the AI can change with
	 * this plugin and what comes with Pro, with a link to buy it. What the
	 * tools of this plugin read with write access off beyond the ordinary
	 * (reads_also()), and what an add-on adds there (filter
	 * ab_mcp_read_mode_reads_also), stands as a small line. On a production
	 * site of a pair with write access off a tip points to the staging copy.
	 *
	 * @return string HTML, escaped.
	 */
	private function mode_card_html() {
		$full = AB_MCP_Site_Mode::is_full();
		$copy = AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role();

		if ( $full ) {
			$status = $copy
				? __( 'On. Your AI assistant can read and change this staging copy.', 'alphabridge-mcp' )
				: __( 'On. Your AI assistant can read and change this live site.', 'alphabridge-mcp' );
		} else {
			// After a push the pair proves (AB_MCP_Site_Mode::get()), with the
			// write access of the copy stored here: sentence 11 in its place.
			$status = AB_MCP_Site_Mode::carried_over()
				? __( 'Off. Your AI can read this site, but not change it. Switch on to allow changes here.', 'alphabridge-mcp' )
				: __( 'Off. Your AI assistant can read, but not change anything.', 'alphabridge-mcp' );
			$status .= self::mode_pickup_note();
		}

		$html  = '<section class="ab-mode ab-mode--' . ( $full ? 'full' : 'read' ) . '" id="ab-mode" aria-labelledby="ab-mode-title">';
		$html .= '<div class="ab-mode__head"><div class="ab-mode__text">';
		$html .= '<h2 class="ab-mode__title" id="ab-mode-title">' . esc_html( $copy ? __( 'Your AI may change this copy', 'alphabridge-mcp' ) : __( 'Your AI may change this site', 'alphabridge-mcp' ) ) . '</h2>';
		$html .= '<p class="ab-mode__status" id="ab-mode-status">' . esc_html( $status ) . '</p>';
		if ( self::pro_offered() ) {
			$html .= '<p class="ab-mode__pro">' . esc_html__( 'Pages, posts, images, menus, SEO and more. Files, code and database come with Pro.', 'alphabridge-mcp' ) . ' <a class="ab-mode__get-pro" href="' . esc_url( self::PRO_CHECKOUT . '?billing_cycle=annual' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
		}
		$reads = self::reads_also( $this->registry() );
		/**
		 * What the tools of an add-on read with write access off beyond the
		 * ordinary, as one sentence, or '' for nothing; it stands in the
		 * small line of the switch, after the core's own (reads_also()).
		 * Escaped here. AB_MCP_Admin::addon_text() has the Pro add-on's
		 * sentences in the core's languages.
		 *
		 * @param string               $also     Sentence, '' by default.
		 * @param AB_MCP_Tool_Registry $registry The tools of this site.
		 */
		$also  = trim( (string) apply_filters( 'ab_mcp_read_mode_reads_also', '', $this->registry() ) );
		$reads = trim( $reads . ' ' . $also );
		if ( '' !== $reads ) {
			$html .= '<p class="ab-mode__reads">' . esc_html( $reads ) . '</p>';
		}
		$html .= '</div>';
		$html .= '<button type="submit" form="ab-mode-form" class="ab-power" role="switch" aria-checked="' . ( $full ? 'true' : 'false' ) . '" aria-labelledby="ab-mode-title" aria-describedby="ab-mode-status"' . ( $full ? '' : ' aria-haspopup="dialog" aria-controls="ab-mode-confirm" aria-expanded="false"' ) . '>';
		$html .= '<span class="ab-power__word ab-power__word--on" aria-hidden="true">' . esc_html( _x( 'On', 'main switch', 'alphabridge-mcp' ) ) . '</span>';
		$html .= '<span class="ab-power__word ab-power__word--off" aria-hidden="true">' . esc_html( _x( 'Off', 'main switch', 'alphabridge-mcp' ) ) . '</span>';
		$html .= '<span class="ab-power__knob" aria-hidden="true">' . self::icon( 'power', 34 ) . '</span>';
		$html .= '</button></div>';

		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-mode__form" id="ab-mode-form">';
		$html .= wp_nonce_field( 'ab_mcp_site_mode', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_site_mode">';
		if ( $full ) {
			$html .= '<input type="hidden" name="mode" value="' . esc_attr( AB_MCP_Site_Mode::READ ) . '">';
		} else {
			$html .= '<input type="hidden" name="mode" value="' . esc_attr( AB_MCP_Site_Mode::FULL ) . '">';
			$html .= '<input type="hidden" name="notice_version" value="' . esc_attr( AB_MCP_Site_Mode::NOTICE_VERSION ) . '">';
			$html .= '<input type="hidden" name="notice_hash" value="' . esc_attr( AB_MCP_Site_Mode::notice_hash() ) . '">';
			$lines = AB_MCP_Site_Mode::notice_lines();
			$html .= '<div class="ab-mode__dialog" id="ab-mode-confirm" aria-labelledby="ab-mode-title" aria-describedby="ab-mode-rights ab-mode-backup">';
			$html .= '<label class="ab-mode__confirm"><input type="checkbox" name="confirm_full" value="1" required><span>' . esc_html( AB_MCP_Site_Mode::checkbox_text() ) . '</span></label>';
			$html .= '<p class="ab-mode__rights" id="ab-mode-rights">' . esc_html( $lines[0] ) . '</p>';
			$html .= '<p class="ab-mode__rights" id="ab-mode-backup">' . esc_html( $lines[1] ) . '</p>';
			$html .= '<p class="ab-mode__terms-link"><a href="' . esc_url( AB_MCP_Site_Mode::terms_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the Terms of Use', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
			$html .= '<p class="ab-mode__actions"><button type="submit" class="ab-btn ab-mode__go">' . esc_html__( 'Switch on', 'alphabridge-mcp' ) . '</button><button type="button" class="ab-btn ab-btn--ghost ab-mode__cancel" hidden>' . esc_html__( 'Cancel', 'alphabridge-mcp' ) . '</button></p>';
			$html .= '</div>';
		}
		$html .= '</form>';

		if ( $full ) {
			$html .= '<p class="ab-mode__since">' . esc_html( AB_MCP_Site_Mode::full_since_text() ) . '</p>';
		} elseif ( self::production_of_a_pair() ) {
			$html .= '<p class="ab-mode__tip">' . esc_html__( 'Tip: let your AI work on the staging copy. This live site can stay as it is.', 'alphabridge-mcp' ) . '</p>';
		}
		$html .= '</section>';

		return $html;
	}

	/**
	 * Is this site the confirmed production site of a pair? Then the card of
	 * the switch suggests, with write access off, to let the AI work on the
	 * staging copy instead.
	 *
	 * @return bool
	 */
	private static function production_of_a_pair() {
		$record = AB_MCP_Staging::record();
		return null !== $record['role'] && AB_MCP_Staging::ROLE_PRODUCTION === $record['role']['value'] && null !== $record['pair'];
	}

	/**
	 * The bar above the heading of both pages (V, H4): which site this is,
	 * where its role is confirmed. «Staging copy · changes here are not
	 * live» on the staging site, «Live site · your visitors see this site»
	 * on the production site. None while the role is open (PA3): a fresh
	 * site, or one that may be a copy, is not called the live site from a
	 * guess; the card «Is your AI connected?» shows the way to «Staging».
	 * The dot is decoration, the words say it.
	 *
	 * @return string HTML, escaped; '' without a confirmed role.
	 */
	private function where_html() {
		$role = AB_MCP_Staging::role();
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			$kind = 'staging';
			$text = __( 'Staging copy · changes here are not live', 'alphabridge-mcp' );
		} elseif ( AB_MCP_Staging::ROLE_PRODUCTION === $role ) {
			$kind = 'live';
			$text = __( 'Live site · your visitors see this site', 'alphabridge-mcp' );
		} else {
			return '';
		}
		return '<p class="ab-where ab-where--' . $kind . '"><span class="ab-where__dot" aria-hidden="true"></span>' . esc_html( $text ) . '</p>';
	}

	/**
	 * The card «Is your AI connected?» (V), the first of «AI Connection»:
	 * one row for the staging copy and one for the live site, in that
	 * order, as in the picture of 18.12.2026. It only shows; it changes no
	 * connection, no write access, no role and no pair.
	 *
	 * The row of this site says what AB_MCP_Auth::connection_state()
	 * measures: green «Connected» with the last use, or grey «Not connected
	 * yet» with the way to «Connect your AI» below; never red. On the
	 * production site the row of the copy: without a pair grey «No staging
	 * copy yet» and a link to «Staging» (the box before a copy stays there);
	 * with one what the copy answered to the last question, as of its time
	 * (copy_row()), else «Not checked yet.». On the staging
	 * site the row of the live site has no state, as this site cannot know
	 * it (F1 A): a sentence and, with a pair, the button that opens the
	 * live site's «AI Connection». While the role is open (PA3) the rows
	 * say «This site» and «Staging: not set up» with the way to «Staging»;
	 * never «Live site» from a guess. No app is named (F4 A): «Your
	 * connections» lists them.
	 *
	 * @return string HTML, escaped.
	 */
	private function connected_card_html() {
		$record = AB_MCP_Staging::record();
		$role   = null !== $record['role'] ? $record['role']['value'] : AB_MCP_Staging::ROLE_UNCONFIRMED;
		$pair   = $record['pair'];

		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			$side = null !== $pair ? $this->ext_button( AB_MCP_Guidance::page_of_other_site( $pair['partner_url'], 'connection', 'ab-connected', true ), __( 'Open the live site', 'alphabridge-mcp' ) ) : '';
			$rows = self::own_row_now()
				. self::linked_row( '', __( 'Live site', 'alphabridge-mcp' ), '', __( 'Shown on the live site: open it to see whether your AI is connected there.', 'alphabridge-mcp' ), $side );
		} elseif ( AB_MCP_Staging::ROLE_PRODUCTION === $role ) {
			$rows = $this->copy_row( $pair ) . self::own_row_now();
		} else {
			$rows = self::own_row_now()
				. self::linked_row( 'off', __( 'Staging: not set up', 'alphabridge-mcp' ), '', '', self::side_link( AB_MCP_Guidance::settings_url( '', 'staging' ), __( 'Set up staging', 'alphabridge-mcp' ) ) );
		}

		$html  = '<section class="ab-card ab-linked" id="ab-connected">';
		$html .= '<h2 class="ab-card__title">' . esc_html__( 'Is your AI connected?', 'alphabridge-mcp' ) . '</h2>';
		return $html . '<ul class="ab-linked__rows">' . $rows . '</ul></section>';
	}

	/**
	 * The row of this site in the card «Is your AI connected?».
	 *
	 * @param string $name  The name of the row.
	 * @param array  $state AB_MCP_Auth::connection_state().
	 * @param bool   $here  Whether the row says «this site» at its end (not
	 *                      where its name says so).
	 * @return string HTML, escaped.
	 */
	private static function own_row( $name, array $state, $here ) {
		// The mark admin.js finds the row by, to put in the one the server
		// measures again after a connection was made (A2 of Codex at the
		// end of V).
		$mark = ' data-ab-own="1"';
		if ( ! $state['connected'] ) {
			return self::linked_row( 'off', $name, __( 'Not connected yet', 'alphabridge-mcp' ), '', self::side_link( '#ab-connect', __( 'connect below', 'alphabridge-mcp' ) ), $mark );
		}
		/* translators: %s: date and time of the last use of a connection. */
		$small = $state['last_used'] > 0 ? sprintf( __( 'Last used %s', 'alphabridge-mcp' ), self::site_datetime( $state['last_used'] ) ) : __( 'Not used yet', 'alphabridge-mcp' );
		$side  = $here ? '<span class="ab-linked__side ab-linked__here">' . esc_html( _x( 'this site', 'the row of the site you are on', 'alphabridge-mcp' ) ) . '</span>' : '';
		return self::linked_row( 'ok', $name, __( 'Connected', 'alphabridge-mcp' ), $small, $side, $mark );
	}

	/**
	 * The row of this site as measured now (AB_MCP_Auth::connection_state()),
	 * named by its confirmed role: «Staging copy», «Live site», or «This
	 * site» while the role is open (PA3). For the card, and for the answer of
	 * the ajax that makes or renews a connection on this page, which admin.js
	 * puts in the card without a reload: a reload would hide the secret
	 * shown once (A2 of Codex at the end of V).
	 *
	 * @return string HTML, escaped.
	 */
	private static function own_row_now() {
		$record = AB_MCP_Staging::record();
		$role   = null !== $record['role'] ? $record['role']['value'] : AB_MCP_Staging::ROLE_UNCONFIRMED;
		$own    = AB_MCP_Auth::connection_state();
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			return self::own_row( __( 'Staging copy', 'alphabridge-mcp' ), $own, true );
		}
		if ( AB_MCP_Staging::ROLE_PRODUCTION === $role ) {
			return self::own_row( __( 'Live site', 'alphabridge-mcp' ), $own, true );
		}
		return self::own_row( __( 'This site', 'alphabridge-mcp' ), $own, false );
	}

	/**
	 * The row of the staging copy on the production site. Without a pair
	 * grey «No staging copy yet» with the link to «Staging»; where the key of
	 * the copy is not confirmed here nothing can be asked: «Not checked
	 * yet.» with the sentence of that case and its way. Otherwise what the
	 * copy answered to the last question of this pair
	 * (AB_MCP_Sync_Pickup::copy_status(), copy_view()), as of the time of
	 * that question, with «Check again» (copy_again_form()).
	 *
	 * The page never asks the copy itself (F3 A of the Steuerung): where
	 * there is no finding or it is older than STATUS_DUE, the row carries
	 * the mark data-ab-copy-due, and admin.js asks in the background over
	 * the handler of the form (handle_copy_status()); data-ab-copy carries
	 * the words and the form of the time it then sets the row in, never a
	 * text of the copy. Without JavaScript the row stays as drawn here.
	 *
	 * @param array|null $pair The pair of this site (AB_MCP_Staging::record()).
	 * @return string HTML, escaped.
	 */
	private function copy_row( $pair ) {
		$name = __( 'Staging copy', 'alphabridge-mcp' );
		if ( null === $pair ) {
			return self::linked_row( 'off', $name, __( 'No staging copy yet', 'alphabridge-mcp' ), '', self::side_link( AB_MCP_Guidance::settings_url( '', 'staging' ), __( 'Make a staging copy', 'alphabridge-mcp' ) ) );
		}
		if ( ! class_exists( 'AB_MCP_Sync_Pickup' ) ) {
			return self::linked_row( 'off', $name, __( 'Not checked yet.', 'alphabridge-mcp' ), '', '' );
		}
		if ( null === AB_MCP_Sync_Anchor::pair_print() ) {
			return self::linked_row( 'off', $name, __( 'Not checked yet.', 'alphabridge-mcp' ), AB_MCP_Sync_Pickup::said( 'anchor' )->get_error_message(), '' );
		}
		$view  = $this->copy_view( $pair );
		$found = AB_MCP_Sync_Pickup::copy_status();
		$when  = '';
		if ( null === $found ) {
			$tone  = 'off';
			$word  = __( 'Not checked yet.', 'alphabridge-mcp' );
			$small = '';
			$go    = '';
		} else {
			$tone  = self::copy_tone( $found );
			$word  = $view['words'][ $tone ];
			$small = self::copy_small( $found, $view );
			$go    = $view['go'][ $found['code'] ] ?? $view['go'][ $tone ];
			// A red finding has its one line for the way: the time of its
			// question stands beside the word (B2 of Codex at the end of V).
			$when = 'bad' === $tone ? '· ' . sprintf( $view['checked'], self::site_datetime( $found['at'] ) ) : '';
		}
		$due   = null === $found || $found['at'] <= time() - AB_MCP_Sync_Pickup::STATUS_DUE;
		$attrs = ' data-ab-copy="' . esc_attr( (string) wp_json_encode( $view, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) ) . '"' . ( $due ? ' data-ab-copy-due="1"' : '' );
		$side  = '<span class="ab-linked__acts"><span class="ab-linked__open">' . $go . '</span>' . self::copy_again_form() . '</span>';
		return self::linked_row( $tone, $name, $word, $small, $side, $attrs, $when );
	}

	/**
	 * What the row of the copy says for each finding, in this site's words:
	 * the word of each tone, the small line of the times, the one line with
	 * the way of each code of a question that failed (the sentence of its
	 * case in said(), or for an answer that is no answer the line to update
	 * the copy, PB1 and PB3), the sentences while the script asks, the
	 * button of each tone (to the copy's «AI Connection»), or of a code that
	 * has its own (LOST: the link to the card on this site that leads back,
	 * copy_lost_html()), and the form and zone of the time (time_form()).
	 * The same words for the page and for admin.js (data-ab-copy).
	 *
	 * @param array $pair The pair of this site.
	 * @return array
	 */
	private function copy_view( array $pair ) {
		$ways = array();
		foreach ( AB_MCP_Sync_Pickup::STATUS_CODES as $code ) {
			$ways[ $code ] = self::copy_way( $code );
		}
		$open = $this->ext_button( AB_MCP_Guidance::page_of_other_site( $pair['partner_url'], 'connection', 'ab-connected' ), __( 'Open the copy', 'alphabridge-mcp' ) );
		$back = self::side_link( AB_MCP_Guidance::settings_url( self::COPY_SHARE, 'staging' ), __( 'Reconnect', 'alphabridge-mcp' ) );
		return array(
			'words'    => array(
				'ok'  => __( 'Connected', 'alphabridge-mcp' ),
				'off' => __( 'Not connected yet', 'alphabridge-mcp' ),
				'bad' => __( 'Not reachable', 'alphabridge-mcp' ),
			),
			/* translators: %s: date and time of the last use of a connection. */
			'used'     => __( 'Last used %s', 'alphabridge-mcp' ),
			'unused'   => __( 'Not used yet', 'alphabridge-mcp' ),
			/* translators: %s: date and time of the question to the staging copy. */
			'checked'  => __( 'Checked %s', 'alphabridge-mcp' ),
			'ways'     => $ways,
			'running'  => __( 'A fetch is running. Check again in a moment.', 'alphabridge-mcp' ),
			'failed'   => self::copy_failed(),
			'checking' => __( 'Checking…', 'alphabridge-mcp' ),
			'go'       => array(
				'ok'  => $open,
				'off' => $this->ext_button( AB_MCP_Guidance::page_of_other_site( $pair['partner_url'], 'connection', 'ab-connect' ), __( 'Connect on the copy', 'alphabridge-mcp' ) ),
				'bad' => $open,
			) + array_fill_keys( AB_MCP_Sync_Pickup::LOST, $back ),
			'time'     => self::time_form(),
		);
	}

	/**
	 * What to do where the copy gave no answer to a question, or refused it:
	 * the sentence of its case in said(), or for an answer that is no answer
	 * and for a route it does not know the line to update the copy (PB1,
	 * PB3); for one that does not answer at all (no_connection) to open it
	 * and look; for a copy that is no staging site any more (role) the
	 * sentence of one with another key, as the way is the same card
	 * (copy_lost_html()).
	 *
	 * @param string $code One of AB_MCP_Sync_Pickup::STATUS_CODES, or no_route.
	 * @return string Unescaped text.
	 */
	private static function copy_way( $code ) {
		if ( 'no_connection' === $code ) {
			return __( 'The copy does not answer right now. Open it to see whether it is still there.', 'alphabridge-mcp' );
		}
		return 'no_answer' === $code || 'no_route' === $code
			? __( 'Update AlphaBridge on the copy, then check its page AlphaBridge → Staging.', 'alphabridge-mcp' )
			: AB_MCP_Sync_Pickup::said( 'role' === $code ? 'key' : $code )->get_error_message();
	}

	/**
	 * The tone of a finding of the copy: ok (green) where an AI is connected
	 * there, off (grey) where none is, bad (red) where the question failed.
	 *
	 * @param array $found AB_MCP_Sync_Pickup::copy_status().
	 * @return string ok, off or bad.
	 */
	private static function copy_tone( array $found ) {
		if ( '' !== $found['code'] ) {
			return 'bad';
		}
		return $found['connected'] ? 'ok' : 'off';
	}

	/**
	 * The one small line of the row of the copy: the way of a question that
	 * failed; else the time of the question, after the last use where an AI
	 * is connected there.
	 *
	 * @param array $found AB_MCP_Sync_Pickup::copy_status().
	 * @param array $view  copy_view().
	 * @return string Unescaped text.
	 */
	private static function copy_small( array $found, array $view ) {
		if ( '' !== $found['code'] ) {
			return $view['ways'][ $found['code'] ];
		}
		$checked = sprintf( $view['checked'], self::site_datetime( $found['at'] ) );
		if ( ! $found['connected'] ) {
			return $checked;
		}
		return ( $found['last_used'] > 0 ? sprintf( $view['used'], self::site_datetime( $found['last_used'] ) ) : $view['unused'] ) . ' · ' . $checked;
	}

	/**
	 * The form «Check again» of the row of the copy (handle_copy_status()).
	 *
	 * @return string HTML, escaped.
	 */
	private static function copy_again_form() {
		$html  = '<form class="ab-linked__again" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="ab_mcp_copy_status">' . wp_nonce_field( 'ab_mcp_copy_status', '_wpnonce', true, false );
		return $html . '<button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Check again', 'alphabridge-mcp' ) . '</button></form>';
	}

	/**
	 * One row of the card «Is your AI connected?»: the dot, hidden from
	 * screen readers as the word next to it says the same; the name of the
	 * site, the word of its state and at most one small line; at its end
	 * where it stands or what to do.
	 *
	 * @param string      $tone  ok (green), off (grey), or '' for no dot.
	 * @param string      $name  The name of the row.
	 * @param string      $word  The word of the state, '' for none.
	 * @param string      $small The small line, '' for none.
	 * @param string      $side  HTML, escaped, for the end of the row; '' for none.
	 * @param string      $attrs Attributes of the row, escaped, for admin.js.
	 * @param string|null $when  The row of the copy alone (admin.js sets it):
	 *                           the time of a red finding beside the word, ''
	 *                           for none; with it the small line always
	 *                           stands, and after it the note the script
	 *                           writes in while it asks («Checking…»), empty
	 *                           here. Null for every other row.
	 * @return string HTML, escaped.
	 */
	private static function linked_row( $tone, $name, $word, $small, $side, $attrs = '', $when = null ) {
		$html  = '<li class="ab-linked__row ab-linked__row--' . ( '' === $tone ? 'plain' : esc_attr( $tone ) ) . '"' . $attrs . '>';
		$html .= '' !== $tone ? '<span class="ab-linked__dot ab-linked__dot--' . esc_attr( $tone ) . '" aria-hidden="true"></span>' : '';
		$html .= '<span class="ab-linked__text"><span class="ab-linked__name">' . esc_html( $name ) . '</span>';
		$html .= '' !== $word ? ' <span class="ab-linked__word">' . esc_html( $word ) . '</span>' : '';
		$html .= null !== $when ? ' <span class="ab-linked__when">' . esc_html( $when ) . '</span>' : '';
		$html .= '' !== $small || null !== $when ? '<small class="ab-linked__small">' . esc_html( $small ) . '</small>' : '';
		$html .= null !== $when ? '<span class="ab-linked__note" role="status"></span>' : '';
		return $html . '</span>' . $side . '</li>';
	}

	/**
	 * A link at the end of a row of the card, on this site.
	 *
	 * @param string $url   Address.
	 * @param string $label Text.
	 * @return string HTML, escaped.
	 */
	private static function side_link( $url, $label ) {
		return '<a class="ab-linked__side ab-linked__go" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Is Pro offered on this site: the box about Pro and the line of the
	 * switch about what comes with Pro? Not where an add-on reports a Pro or
	 * Agency licence or a trial of Pro through `ab_mcp_site_edition`: the
	 * site has it or tries it right now. Every other value, an expired
	 * licence and one that is not a string included, reads as the free
	 * edition, as it does in the site's self-description. The one place of
	 * this class that compares the edition; the question of «Put this state
	 * live» asks it for Pz through pro_hint_html() (AB_MCP_Transfer_View, F2
	 * of «Pro-Klick»).
	 *
	 * @return bool
	 */
	public static function pro_offered() {
		$edition = apply_filters( 'ab_mcp_site_edition', 'free' );
		return ! ( is_string( $edition ) && in_array( $edition, array( 'pro', 'agency', 'trial' ), true ) );
	}

	/**
	 * With write access off on a staging site whose live site fetches from
	 * it (AB_MCP_Sync_Order::permit()): the half-sentence of the card that
	 * the live site still fetches and where that is switched off; else ''.
	 *
	 * @return string Plain text, with a space before it.
	 */
	private static function mode_pickup_note() {
		$permit = class_exists( 'AB_MCP_Sync_Order' ) ? AB_MCP_Sync_Order::permit() : null;
		if ( null === $permit || $permit['off'] ) {
			return '';
		}
		/* translators: %s: address of the live site. */
		return ' ' . sprintf( __( 'The live site %s still fetches its changes from here; switch that off on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), $permit['live'] );
	}

	/**
	 * Rename or delete a token. Creating and rotating (which reveal a secret) are
	 * handled over authenticated ajax instead — see ajax_create_token() /
	 * ajax_rotate_token() — so no plaintext token is ever persisted.
	 */
	public function handle_token() {
		$this->guard();
		check_admin_referer( 'ab_mcp_token' );

		if ( isset( $_POST['rename_token'] ) ) {
			AB_MCP_Settings::rename_token(
				sanitize_text_field( wp_unslash( $_POST['rename_token'] ) ),
				sanitize_text_field( wp_unslash( $_POST['rename_label'] ?? '' ) )
			);
			$this->redirect( 'saved' );
		}

		if ( isset( $_POST['delete_token'] ) ) {
			AB_MCP_Settings::delete_token( sanitize_text_field( wp_unslash( $_POST['delete_token'] ) ) );
			$this->redirect( 'token_deleted' );
		}

		$this->redirect( 'saved' );
	}

	/**
	 * «Remove old connections» beside sentence 10 in «Your connections» (the steering
	 * 19.12., decision A): after a push the pair proves, the connections
	 * that came along with the staging copy are stored without applying,
	 * and under the host of the copy they apply all the same (named limit
	 * K2). Only taking them out of the database closes that, and only a
	 * person's click does it: a POST from the button, with manage_options
	 * and the nonce of its form. Under the lock of the record
	 * (AB_MCP_Staging::locked(), which it takes itself)
	 * AB_MCP_Settings::remove_tokens_left_out() removes what does not
	 * apply at this moment, never one that applies,
	 * so a click from a page loaded before a new connection leaves the new
	 * one; it reads back. Every refusal names its way and removes nothing.
	 * Write access that came along stays as it is (the steering: it needs
	 * nothing new).
	 */
	public function handle_tokens_left_out() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nothing was removed. Only an administrator can remove old connections. Ask an administrator to do it.', 'alphabridge-mcp' ), '', array( 'response' => 403 ) );
		}
		// The button of the page only: admin-post.php also runs the action
		// for a GET, and nothing happens on that, nor on a nonce of another
		// form or of a page loaded too long ago.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		$nonce  = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Nothing was removed. Open AlphaBridge → AI Connection and click “Remove old connections” there.', 'alphabridge-mcp' ), '', array( 'response' => 405 ) );
		}
		// A form of a page loaded too long ago, or of another form: sentence
		// 16 with its way, as the error page of WordPress leads back nowhere.
		if ( ! wp_verify_nonce( $nonce, 'ab_mcp_tokens_left_out' ) ) {
			wp_die( esc_html__( 'This page was out of date. Nothing was changed. Open AlphaBridge → AI Connection again and try again.', 'alphabridge-mcp' ), '', array( 'response' => 403 ) );
		}
		$removed = AB_MCP_Settings::remove_tokens_left_out();
		if ( is_wp_error( $removed ) ) {
			$this->redirect( 'left_out_busy', 'ab-connections' );
		}
		if ( false === $removed ) {
			$this->redirect( 'left_out_kept', 'ab-connections' );
		}
		$this->redirect( $removed > 0 ? 'left_out_removed' : 'left_out_none', 'ab-connections' );
	}

	/**
	 * Save one of the settings for how apps connect.
	 *
	 *  - oauth_enabled: sign-in for apps (Claude's and ChatGPT's Connect
	 *    button, OAuth). Off = the well-known metadata, consent page and
	 *    OAuth endpoints all disappear; existing connections keep working
	 *    (they are ordinary tokens).
	 *  - connector_url_auth_enabled: a connector address with the token in it.
	 *
	 * Each setting has a form of its own that names it (the field
	 * «setting»): the switch of the sign-in under «More settings» →
	 * «Connection check», the button «Let apps sign in» in the part of Claude
	 * and of ChatGPT while it is off (the box sent ticked), the connector
	 * address under «More settings» → «Address with token». Only the named
	 * setting is written, from its box being posted or not (an unticked box
	 * is not posted); no other form sends it along. Nothing else is
	 * touched: whether ChatGPT and Codex may sign in directly (oauth_cimd)
	 * is switched by the link under the status line (handle_direct_signin()),
	 * and the MCP revision 2026-07-28 (modern_protocol) is no longer on the
	 * page — the setting keeps the value a site stored, and the
	 * ab_mcp_modern_protocol filter stays. The firewall self-test runs again
	 * with every save: the finding it leaves decides whether the discovery
	 * metadata offers the direct sign-in (AB_MCP_OAuth::metadata()). The
	 * page then lands on the part of the app the form names (the field
	 * «panel»), or on the connector address.
	 */
	public function handle_connection_settings() {
		$this->guard();
		check_admin_referer( 'ab_mcp_connection_settings' );
		$setting = isset( $_POST['setting'] ) ? sanitize_key( wp_unslash( $_POST['setting'] ) ) : '';
		$panel   = isset( $_POST['panel'] ) ? sanitize_key( wp_unslash( $_POST['panel'] ) ) : '';
		if ( in_array( $setting, array( 'oauth_enabled', 'connector_url_auth_enabled' ), true ) ) {
			AB_MCP_Settings::set( $setting, isset( $_POST[ $setting ] ) );
		}
		AB_MCP_OAuth::run_firewall_check();
		if ( 'connector_url_auth_enabled' === $setting ) {
			$anchor = 'ab-url-auth';
		} else {
			$anchor = in_array( $panel, array( 'claude', 'chatgpt' ), true ) ? 'ab-oauth-' . $panel : '';
		}
		$this->redirect( 'saved', $anchor );
	}

	/**
	 * The link under the status line: switch the direct sign-in of ChatGPT
	 * and Codex (an app that names its metadata document instead of
	 * registering, AB_MCP_OAuth::cimd_enabled()) off, or on again. Any
	 * other value changes nothing.
	 */
	public function handle_direct_signin() {
		$this->guard();
		check_admin_referer( 'ab_mcp_direct_signin' );
		$choice = isset( $_POST['direct_signin'] ) ? sanitize_key( wp_unslash( $_POST['direct_signin'] ) ) : '';
		if ( 'on' === $choice || 'off' === $choice ) {
			AB_MCP_Settings::set( 'oauth_cimd', 'on' === $choice );
		}
		$this->redirect( 'saved', 'ab-oauth-chatgpt' );
	}

	/**
	 * The button «Check again» under the status line: run the firewall
	 * self-test now and land on its finding, the block «How ChatGPT signs
	 * in» under «More settings» → «Connection check» (#ab-signin; admin.js
	 * unfold() opens the row around it), where the notice says it stands.
	 */
	public function handle_firewall_check() {
		$this->guard();
		check_admin_referer( 'ab_mcp_firewall_check' );
		AB_MCP_OAuth::run_firewall_check();
		$this->redirect( 'checked', 'ab-signin' );
	}

	/**
	 * The button «Run check» of the card «Connection check»: run every check
	 * of AB_MCP_Connection_Doctor now, keep the result and land on the card.
	 * Only here, behind the nonce and the capability: the page itself never
	 * sends the requests on load, since they take up to a few seconds each.
	 */
	public function handle_connection_check() {
		$this->guard();
		check_admin_referer( 'ab_mcp_connection_check' );
		AB_MCP_Connection_Doctor::run_and_store();
		$this->redirect( 'connection_checked', 'ab-doctor' );
	}

	/**
	 * «Check again» in the row of the staging copy of «Is your AI
	 * connected?», and the question admin.js asks there in the background
	 * when the page opens (V, A1): one handler for both. A POST with
	 * manage_options and the nonce ab_mcp_copy_status; a GET goes back to
	 * the card and asks nothing (PB2 e). Only a confirmed live site with a
	 * pair asks, through AB_MCP_Sync_Pickup::ask_status(), which asks only
	 * for a person (no token), never while a fetch holds the lock, and not
	 * without a confirmed key; with due=1 (the question on opening) once per
	 * five minutes, «Check again» every time (PA2). The form goes back to
	 * the card with what happened; the background question (reply=json)
	 * gets copy_answer() and nothing else.
	 */
	public function handle_copy_status() {
		$this->guard();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		if ( 'POST' !== $method ) {
			wp_safe_redirect( AB_MCP_Guidance::settings_url( 'ab-connected' ) );
			exit;
		}
		check_admin_referer( 'ab_mcp_copy_status' );
		$json  = isset( $_POST['reply'] ) && 'json' === (string) wp_unslash( $_POST['reply'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with 'json'.
		$due   = isset( $_POST['due'] ) && '1' === (string) wp_unslash( $_POST['due'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with '1'.
		$asked = self::production_of_a_pair() && class_exists( 'AB_MCP_Sync_Pickup' ) ? AB_MCP_Sync_Pickup::ask_status( null, $due ) : 'role';
		$asked = is_wp_error( $asked ) ? 'role' : $asked;
		if ( $json ) {
			wp_send_json( self::copy_answer( $asked ) );
		}
		if ( is_array( $asked ) || 'running' === $asked ) {
			$this->redirect( is_array( $asked ) ? 'copy_checked' : 'copy_running', 'ab-connected' );
		}
		if ( 'failed' === $asked ) {
			// A fault of this site: never «Checked.» (B7 of Codex at the end of V).
			$this->redirect( 'copy_failed', 'ab-connected' );
		}
		// Nothing asked (no confirmed key, no live site of a pair): the card
		// says why and the way.
		wp_safe_redirect( AB_MCP_Guidance::settings_url( 'ab-connected' ) );
		exit;
	}

	/**
	 * The answer to the background question (A1, PB2 b): the tone of the
	 * row (ok, off, bad), the time of the question as a timestamp and the
	 * code ('' where the copy answered; one of
	 * AB_MCP_Sync_Pickup::STATUS_CODES where the question failed); where the
	 * copy answered, its four values as it sent them. Where nothing was asked
	 * the code says why (running: a fetch holds the lock; anchor: the key of
	 * the copy is not confirmed here; role: no confirmed live site with a
	 * pair), with the tone and time of the finding the row keeps; so does
	 * failed, a fault of this site (the order or the finding not stored).
	 * Never a text: the words are the page's (copy_view()).
	 *
	 * @param array|string $asked What AB_MCP_Sync_Pickup::ask_status() gave, or 'role'.
	 * @return array
	 */
	private static function copy_answer( $asked ) {
		if ( ! is_array( $asked ) ) {
			$found = 'running' === $asked || 'failed' === $asked ? AB_MCP_Sync_Pickup::copy_status() : null;
			return array(
				'state' => null === $found ? 'off' : self::copy_tone( $found ),
				'at'    => null === $found ? 0 : (int) $found['at'],
				'code'  => (string) $asked,
			);
		}
		$out = array(
			'state' => self::copy_tone( $asked ),
			'at'    => (int) $asked['at'],
			'code'  => (string) $asked['code'],
		);
		if ( '' === $asked['code'] ) {
			$out += array(
				'purpose'   => 'status',
				'connected' => (bool) $asked['connected'],
				'writes'    => (bool) $asked['writes'],
				'last_used' => (int) $asked['last_used'],
			);
		}
		return $out;
	}

	/**
	 * The forms of the cards «Show the copy to someone» and «Restore points»
	 * on the live site (R2, copy_share_html(); R3a, copy_points_html()):
	 * «Check again», one question for both, and the steps share and private,
	 * and point_save, point_remove, point_ask and point_back, which the COPY
	 * takes (AB_MCP_Sync_Pickup::ask_board()); nothing here shares, closes or
	 * opens this site, sets or removes a restore point on it, or takes it
	 * back to one. A POST with
	 * manage_options and the nonce ab_mcp_copy_board; a GET goes back to the
	 * card. Only on a live site with its copy (has_copy()), and only a step of
	 * AB_MCP_Copy_Board::STEPS with the state its page showed. A point goes,
	 * and the copy goes back to one, only with the field of the question;
	 * without it nothing goes to the copy and the page asks (no JavaScript
	 * needed), as on the copy.
	 *
	 * «Back to» a point asks the copy first (point_ask): the page that comes
	 * back shows the question with the numbers of that moment, kept for this
	 * person (RP_ASK). «Yes, go back» sends what names that question
	 * (point_back); where the copy says that it is another one by now,
	 * nothing changed there, and the page asks again with the new numbers.
	 *
	 * A step waits up to $step_wait seconds for the lock: it is then sent
	 * once, as nothing went out before (running). What came of it the card
	 * says (share_said()); the password, where this site cannot keep it, the
	 * answer to this very click (password_once()). That the page cache of the
	 * private copy could not be emptied is said once, for this click.
	 *
	 * With reply=json the question of admin.js: html and points, the two cards
	 * as they stand then ('' for none); later, where the lock was held: with
	 * due=1 (the question when the page opens, only where it is due) that is
	 * no fault, and it asks again later; and gone, where this site has no such
	 * copy any more, so the cards go too. A step always answers as a form.
	 */
	public function handle_copy_board() {
		$this->guard();
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		if ( 'POST' !== $method ) {
			$this->redirect( '', self::COPY_SHARE );
		}
		check_admin_referer( 'ab_mcp_copy_board' );
		$do    = isset( $_POST['preview'] ) ? sanitize_key( wp_unslash( $_POST['preview'] ) ) : '';
		$shown = isset( $_POST['shown'] ) ? sanitize_key( wp_unslash( $_POST['shown'] ) ) : '';
		$json  = '' === $do && isset( $_POST['reply'] ) && 'json' === (string) wp_unslash( $_POST['reply'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with 'json'.
		$due   = $json && isset( $_POST['due'] ) && '1' === (string) wp_unslash( $_POST['due'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with '1'.
		// Whose form it is: the answer stands on that card.
		$points = AB_MCP_Copy_Board::about_points( $do ) || ( isset( $_POST['card'] ) && 'points' === (string) wp_unslash( $_POST['card'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with 'points'.
		if ( $json ) {
			$end   = self::has_copy() ? AB_MCP_Sync_Pickup::ask_board( '', '', null, $due ) : null;
			$later = $due && is_array( $end ) && 'running' === $end['code'];
			$cards = ! $later && is_array( $end );
			$said  = $cards ? self::share_end( '', $end, $points ) : '';
			wp_send_json(
				array(
					'html'   => $cards ? $this->copy_share_html( $points ? '' : $said ) : '',
					'points' => $cards ? $this->copy_points_html( $points ? $said : '' ) : '',
					'later'  => $later,
					'gone'   => ! self::has_copy(),
				)
			);
		}
		$point = isset( $_POST['point'] ) ? sanitize_key( wp_unslash( $_POST['point'] ) ) : '';
		$asks  = static function ( array $args ): void {
			wp_safe_redirect( add_query_arg( $args, AB_MCP_Guidance::settings_url( '', 'staging' ) ) . '#' . self::POINTS );
			exit;
		};
		if ( in_array( $do, array( 'point_remove', 'point_ask', 'point_back' ), true ) ) {
			if ( 'point_ask' !== $do && '1' !== ( isset( $_POST['confirm'] ) ? sanitize_key( wp_unslash( $_POST['confirm'] ) ) : '' ) ) {
				$asks( array( 'point_remove' === $do ? 'ab_rp_remove' : 'ab_rp_back' => $point ) );
			}
			$shown .= ':' . $point;
		}
		$step   = array(
			'kind' => $do,
			'ref'  => $shown,
		);
		$anchor = $points ? self::POINTS : self::COPY_SHARE;
		$prefix = $points ? 'points_' : 'share_';
		if ( ! self::has_copy() ) {
			// Another window removed the pair: the page has no such card any more.
			$this->redirect( '' === $do ? '' : 'preview_stale', self::COPY_SHARE );
		}
		if ( '' !== $do && ! AB_MCP_Copy_Board::listed( array( $step ) ) ) {
			$this->redirect( $prefix . 'stale', $anchor );
		}
		$until = microtime( true ) + ( '' === $do ? 0 : self::$step_wait );
		$end   = AB_MCP_Sync_Pickup::ask_board( $do, $shown );
		while ( is_array( $end ) && 'running' === $end['code'] && microtime( true ) < $until ) {
			usleep( 250000 );
			$end = AB_MCP_Sync_Pickup::ask_board( $do, $shown );
		}
		if ( is_wp_error( $end ) || 'anchor' === $end['code'] ) {
			$this->redirect( '' === $do ? '' : 'preview_stale', self::COPY_SHARE );
		}
		if ( 'share' === $do && 'done' === $end['outcome'] && '' !== $end['share_password'] && ! hash_equals( $end['share_password'], (string) AB_MCP_Sync_Pickup::share_password() ) ) {
			self::password_once( $end['share_password'], $end['found']['board']['until'], self::copy_address() . '/', self::COPY_SHARE );
		}
		$said = self::share_end( $do, $end, $points );
		if ( '' === $said && $end['cache_left'] ) {
			set_transient( self::CACHE_LEFT . get_current_user_id(), 1, 5 * MINUTE_IN_SECONDS );
			$said = 'cache';
		}
		if ( $points && '' !== AB_MCP_Sync_Pickup::lost() ) {
			// The card that leads back to the copy stands there now, and this one not.
			$this->redirect( '', self::COPY_SHARE );
		}
		if ( AB_MCP_Copy_Board::goes_back( $do ) ) {
			self::ask_back( $end['ask'] );
			if ( null !== $end['ask'] && in_array( $said, array( '', 'stale' ), true ) ) {
				$asks( ( '' === $said ? array() : array( 'ab_notice' => $prefix . $said ) ) + array( 'ab_rp_back' => $point ) );
			}
		} elseif ( $points && '' !== $do && '' === $said && 'done' === $end['outcome'] ) {
			$this->redirect( 'point_save' === $do ? 'rp_saved' : 'rp_removed', $anchor );
		}
		$this->redirect( '' === $said ? '' : $prefix . $said, $anchor );
	}

	/**
	 * Keep the question before «Back to» a restore point of the copy for the
	 * page this person comes back to (RP_ASK), or take the one before away.
	 *
	 * @param array|null $ask AB_MCP_Copy_Board::asked(), null for none.
	 */
	private static function ask_back( $ask ) {
		$name = self::RP_ASK . get_current_user_id();
		if ( null === $ask ) {
			delete_transient( $name );
			return;
		}
		set_transient( $name, array( 'pair' => (string) AB_MCP_Sync_Anchor::pair_print() ) + $ask, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * The question kept for this person (ask_back()), only for the copy she
	 * asked.
	 *
	 * @return array|null AB_MCP_Copy_Board::asked(); null for none.
	 */
	private static function asked_back() {
		$kept = get_transient( self::RP_ASK . get_current_user_id() );
		return is_array( $kept ) && is_string( $kept['pair'] ?? null ) && '' !== $kept['pair'] && hash_equals( (string) AB_MCP_Sync_Anchor::pair_print(), $kept['pair'] ) ? AB_MCP_Copy_Board::asked( $kept ) : null;
	}

	/**
	 * What the card on the live site is to say of a question or a step that
	 * just ended, as a key of share_said(); '' where the card says it itself,
	 * from the state it keeps or the code beside it. The card «Restore
	 * points» leaves that code to the other card, which says it for both, and
	 * says it only as the answer to its own click.
	 *
	 * @param string $do     The step, '' for a question.
	 * @param array  $end    AB_MCP_Sync_Pickup::ask_board().
	 * @param bool   $points Whether it was a form of the card «Restore points».
	 * @return string
	 */
	private static function share_end( $do, array $end, $points ) {
		if ( 'fresh' === $end['code'] || ( $end['kept'] && in_array( $end['code'], AB_MCP_Sync_Pickup::LOST, true ) ) ) {
			return '';
		}
		if ( in_array( $end['code'], array( 'running', 'stale' ), true ) ) {
			return $end['code'];
		}
		if ( '' !== $do && 'nothing' === $end['outcome'] ) {
			if ( 'failed' === $end['code'] ) {
				// A fault of this site.
				return 'unsaved';
			}
			if ( 'run' === $end['code'] ) {
				return 'run';
			}
			// Proven: nothing happened. Only why, where the way is to update the copy, or where a step before it may have changed something.
			return 'no_route' === $end['code'] || ( $end['found'][ $points ? 'points_unclear' : 'unclear' ] ?? false ) ? $end['code'] : 'nothing';
		}
		if ( $end['kept'] ) {
			// That the end of a step is not known the card keeps itself (points_unclear); a question has no such end.
			return $points && ( AB_MCP_Copy_Board::reads( $do ) || 'unclear' !== $end['outcome'] ) ? $end['code'] : '';
		}
		if ( AB_MCP_Copy_Board::reads( $do ) || 'done' === $end['outcome'] ) {
			return 'failed';
		}
		return 'code' === $end['outcome'] ? $end['code'] : 'unclear';
	}

	/**
	 * The one sentence of the card on the live site for what a question or a
	 * step ran into. «Nothing was changed» only where that is proven
	 * (AB_MCP_Sync_Pickup::ask_board()): for a step that never reached the
	 * copy (nothing), that it refused (stale, not_staging, address, busy,
	 * image, too_big, not_finished), or that this site did not send (run).
	 * What a question alone runs into says why, not that. None for full and
	 * unavailable: the card «Restore points» says these from its list.
	 *
	 * @param string $key    share_end(), or the code beside the state kept.
	 * @param bool   $points Whether the card «Restore points» says it.
	 * @return string Unescaped text; '' for none.
	 */
	private static function share_said( $key, $points = false ) {
		if ( $points && 'not_staging' === $key ) {
			return __( 'That did not work: restore points exist only on a staging copy. Nothing was changed. On your live site, AlphaBridge → Staging shows how to make one.', 'alphabridge-mcp' );
		}
		switch ( $key ) {
			case 'busy':
				return __( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', 'alphabridge-mcp' );
			case 'unread':
				return __( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' );
			case 'run':
				return __( '“Put this state live” is still open on this site. Finish or cancel it first, then try again. Nothing was changed on the copy.', 'alphabridge-mcp' );
			case 'image':
			case 'too_big':
			case 'not_finished':
				return AB_MCP_Restore_Points::not_back( $key, self::asked_back() );
			case 'cache':
				return __( 'The copy is private, but its page cache could not be emptied, so visitors may still see old pages of the copy. Open the copy and empty the cache in the settings of its cache plugin.', 'alphabridge-mcp' );
			case 'nothing':
				return __( 'That did not work: the copy could not be reached. Nothing was changed. Try again in a minute.', 'alphabridge-mcp' );
			case 'unclear':
				return __( 'The copy did not answer in time. Click «Check again» to see whether it worked.', 'alphabridge-mcp' );
			case 'stale':
				return __( 'This page was out of date. Nothing was changed. Please try again.', 'alphabridge-mcp' );
			case 'running':
				return __( 'A fetch is running. Check again in a moment.', 'alphabridge-mcp' );
			case 'unsaved':
				return AB_MCP_Guidance::with_cause( __( 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), 'options' );
			case 'failed':
				return self::copy_failed();
			case 'address':
				// The cards on the copy go by its role, not by this address (AB_MCP_Preview_Protection::share(), AB_MCP_Restore_Points::applies()), so it works there.
				if ( $points ) {
					return __( 'This does not work from the live site: the address of the copy could not be confirmed. Nothing was changed. Open the copy and use the card «Restore points» there.', 'alphabridge-mcp' );
				}
				return __( 'This does not work from the live site: the address of the copy could not be confirmed. Nothing was changed. Open the copy and use the card «Show the copy to someone» there.', 'alphabridge-mcp' );
			case 'not_staging':
				return __( 'That did not work: only a staging copy can be shared or made private. Nothing was changed.', 'alphabridge-mcp' );
			case 'no_connection':
			case 'no_answer':
			case 'no_route':
			case 'no_permit':
			case 'permit_account':
			case 'key':
			case 'role':
				return self::copy_way( $key );
		}
		return '';
	}

	/**
	 * The sentence of a fault of this site in the question to the copy (B7
	 * of Codex at the end of V): the order or the finding could not be
	 * stored here; the card shows the last finding. For the notice of the
	 * form and the note of admin.js.
	 *
	 * @return string Unescaped text.
	 */
	private static function copy_failed() {
		return AB_MCP_Guidance::with_cause( __( 'The check could not be saved on this site; the card shows the last result. Check again. If it stays so, the database of this site is not accepting changes at the moment; check again later.', 'alphabridge-mcp' ), 'options' );
	}

	/**
	 * The button «Close the record» of an address change that is not
	 * finished (AB_MCP_Site_Address_Journal), on the card «Connection check»:
	 * removes the record the page showed, and nothing else, behind the nonce
	 * and the capability. The form carries the fingerprint of that record,
	 * so a page loaded before the record changed closes nothing; while a
	 * change of the site runs nothing is closed either. Lands on the card
	 * with what happened.
	 */
	public function handle_address_journal() {
		$this->guard();
		check_admin_referer( 'ab_mcp_address_journal' );
		$fingerprint = isset( $_POST['entry'] ) ? sanitize_text_field( wp_unslash( $_POST['entry'] ) ) : '';
		$this->redirect( 'address_journal_' . AB_MCP_Site_Address_Journal::close( $fingerprint ), 'ab-doctor' );
	}

	/**
	 * The buttons of the card «Show the copy to someone» and of the section
	 * «Password protection» (AB_MCP_Preview_Protection), each a plain form:
	 * share (always with a new password), private, off, and keep for «Keep
	 * them blocked» of sentence 4 (preview_inherited_html()), which lets an
	 * inherited protection go and leaves blog_public as it is. Each carries
	 * the state its page showed (preview_fields()): where someone decided
	 * since, in another window or through an assistant, nothing changes, and
	 * the page says so. Any other value changes nothing either.
	 *
	 * What came of it the card says itself, so there is no notice for it;
	 * the password is on the card alone, never in the address it leads to.
	 * Where this server cannot store it to be shown again, the person gets
	 * it in the answer to this very click (password_once()). Where the copy
	 * is private and its page cache could not be emptied, the card says that
	 * too, once, for this click (cache_left()).
	 */
	public function handle_preview_protection() {
		$this->guard();
		check_admin_referer( 'ab_mcp_preview_protection' );
		$choice = isset( $_POST['preview'] ) ? sanitize_key( wp_unslash( $_POST['preview'] ) ) : '';
		$shown  = isset( $_POST['shown'] ) ? sanitize_key( wp_unslash( $_POST['shown'] ) ) : null;
		$anchor = AB_MCP_Preview_Protection::ANCHOR;
		$user   = get_current_user_id();
		// The buttons of sentence 4 were shown for an inherited protection
		// (preview_inherited_html()): sent once it applies here, they switch
		// nothing off (A1).
		AB_MCP_Settings::forget_cached();
		if ( null === $shown || ! hash_equals( AB_MCP_Preview_Protection::fingerprint(), $shown ) || ( ! empty( $_POST['inherited'] ) && ! AB_MCP_Preview_Protection::state()['inherited'] ) ) {
			$this->redirect( 'preview_stale', $anchor );
		}
		switch ( $choice ) {
			case 'share':
			case 'private':
				$done = 'share' === $choice
					? AB_MCP_Preview_Protection::share( $user, AB_MCP_Preview_Protection::SOURCE_FORM, $shown )
					: AB_MCP_Preview_Protection::make_private( $user, AB_MCP_Preview_Protection::SOURCE_FORM, $shown );
				if ( '' !== $done['error'] ) {
					$this->redirect( 'store' === $done['error'] ? 'preview_kept' : 'preview_' . $done['error'], $anchor );
				}
				if ( '' !== $done['password'] && null === AB_MCP_Preview_Protection::share_password() ) {
					self::password_once( $done['password'], $done['until'], home_url( '/' ), $anchor );
				}
				if ( 'private' === $choice && array() !== $done['page_cache']['failed'] ) {
					set_transient( self::CACHE_LEFT . $user, 1, 5 * MINUTE_IN_SECONDS );
					$this->redirect( 'preview_cache', $anchor );
				}
				$this->redirect( '', $anchor );
				break;
			case 'off':
			case 'keep':
				$off = 'off' === $choice
					? AB_MCP_Preview_Protection::disable( $user, AB_MCP_Preview_Protection::SOURCE_FORM, $shown )
					: AB_MCP_Preview_Protection::keep( $user, AB_MCP_Preview_Protection::SOURCE_FORM, $shown );
				if ( ! empty( $off['kept'] ) || ! empty( $off['stale'] ) ) {
					$this->redirect( empty( $off['kept'] ) ? 'preview_stale' : 'preview_kept', $anchor );
				}
				if ( 'keep' === $choice ) {
					$this->redirect( 'saved', $anchor );
				}
				$this->redirect( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ? '' : 'preview_off', $anchor );
				break;
		}
		$this->redirect( 'preview_stale', $anchor );
	}

	/**
	 * The answer to «Share with a password» where the password cannot be
	 * stored to be shown again (AB_MCP_Preview_Protection::seal(): a server
	 * without sodium): link and password, once, on a page of their own that
	 * no cache keeps. The card says from then on that it cannot show it. Also
	 * on the live site, where that cannot keep it (handle_copy_board()).
	 *
	 * @param string $password The password.
	 * @param int    $until    When the sharing ends, 0 for no end.
	 * @param string $link     The address of the copy.
	 * @param string $anchor   Id of the card the page leads back to.
	 */
	private static function password_once( $password, $until, $link, $anchor ) {
		nocache_headers();
		$title = __( 'Show the copy to someone', 'alphabridge-mcp' );
		$html  = '<h1>' . esc_html( $title ) . '</h1>';
		$html .= '<p>' . esc_html( AB_MCP_Preview_Protection::shared_text( $until ) ) . '<br>' . esc_html__( 'Anyone with this link and this password can see the copy.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p><strong>' . esc_html__( 'Note this password down now — it is shown only once.', 'alphabridge-mcp' ) . '</strong></p>';
		$html .= '<p>' . esc_html__( 'Link', 'alphabridge-mcp' ) . '<br><code>' . esc_html( $link ) . '</code></p>';
		$html .= '<p>' . esc_html__( 'Password', 'alphabridge-mcp' ) . '<br><code>' . esc_html( $password ) . '</code></p>';
		$html .= '<p><a href="' . esc_url( AB_MCP_Guidance::settings_url( $anchor ) ) . '">AlphaBridge → ' . esc_html__( 'Staging', 'alphabridge-mcp' ) . '</a></p>';
		wp_die( $html, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * The form «Role of this site» (AB_MCP_Staging): the role, the address
	 * of the other site and the host, saved together. Nothing is saved when
	 * anything is wrong; the notice names the first problem. A part that
	 * stays as it was keeps who confirmed it, when and where; a part the hub
	 * set takes this form as its source, a person having confirmed it here
	 * (AB_MCP_Staging::save()).
	 */
	public function handle_staging_record() {
		$this->guard();
		check_admin_referer( 'ab_mcp_staging' );
		$role    = isset( $_POST['staging_role'] ) ? sanitize_key( wp_unslash( $_POST['staging_role'] ) ) : '';
		// The address as typed: AB_MCP_Staging::save() trims it, checks it
		// and stores it only as an http(s) address of a host (anything else,
		// a value that is no text included, is refused or read as empty);
		// sanitize_text_field() would take percent-encoded characters out of
		// its path and so change an unchanged pair on every save.
		$partner = isset( $_POST['partner_url'] ) ? wp_unslash( $_POST['partner_url'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by AB_MCP_Staging::normalize_url() in save().
		$host    = isset( $_POST['host'] ) ? sanitize_key( wp_unslash( $_POST['host'] ) ) : '';
		if ( ! AB_MCP_Staging::is_host_choice( $host ) ) {
			$this->redirect( 'staging_bad_host', AB_MCP_Staging::ANCHOR );
		}
		$saved = AB_MCP_Staging::save( $role, $partner, null, get_current_user_id(), AB_MCP_Staging::SOURCE_FORM );
		// The key of the staging site was not stored (Z8): nothing was saved.
		if ( is_wp_error( $saved ) && 'ab_mcp_staging_invalid' !== $saved->get_error_code() ) {
			$this->redirect( self::trust_notice( $saved ), self::STAGING_TRUST );
		}
		if ( is_wp_error( $saved ) ) {
			$data = $saved->get_error_data();
			$this->redirect( 'staging_bad_' . ( is_array( $data ) && isset( $data['problems'][0] ) ? $data['problems'][0] : 'role' ), AB_MCP_Staging::ANCHOR );
		}
		AB_MCP_Staging::set_host( $host, get_current_user_id() );
		$this->redirect( 'staging_saved', AB_MCP_Staging::ANCHOR );
	}

	/**
	 * The setting «Staging first» (AB_MCP_Staging_Gate): off, ask or
	 * require. A change takes every «ask no more» of the connections back;
	 * the notice says so only when there was one to take back. Where
	 * another holds the lock of the connections, nothing is saved, and the
	 * notice of that lock says so.
	 */
	public function handle_staging_first() {
		$this->guard();
		check_admin_referer( 'ab_mcp_staging_first' );
		$value = isset( $_POST['staging_first'] ) ? sanitize_key( wp_unslash( $_POST['staging_first'] ) ) : '';
		$saved = AB_MCP_Staging_Gate::set_setting( $value );
		if ( is_wp_error( $saved ) ) {
			$this->redirect( 'ab_mcp_staging_busy' === $saved->get_error_code() ? 'staging_trust_staging_busy' : 'staging_first_unknown', AB_MCP_Staging_Gate::ANCHOR );
		}
		$this->redirect( is_int( $saved ) && $saved > 0 ? 'staging_first_reset' : 'staging_first_saved', AB_MCP_Staging_Gate::ANCHOR );
	}

	/**
	 * One connection under «Staging first» (AB_MCP_Staging_Gate): release
	 * it to work without staging for 24 hours (require), revoke that, or
	 * ask it again (ask, after «no more»). The connection is a token entry
	 * by its hash, or, for the abilities adapter, an account by its id; the
	 * three actions are the same for both. A token entry is written under
	 * the lock of the connections (AB_MCP_Settings::update_token_fields());
	 * where another holds it, nothing is written, and the notice of that
	 * lock says so.
	 */
	public function handle_staging_connection() {
		$this->guard();
		check_admin_referer( 'ab_mcp_staging_connection' );
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$hash = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
		$user = isset( $_POST['account'] ) ? absint( wp_unslash( $_POST['account'] ) ) : 0;
		$conn = '' !== $hash
			? array(
				'kind' => 'token',
				'id'   => $hash,
			)
			: array(
				'kind' => 'user',
				'id'   => (string) $user,
			);
		if ( AB_MCP_Staging_Gate::known( $conn ) ) {
			if ( 'release' === $do ) {
				$done = false !== AB_MCP_Staging_Gate::release( $conn, get_current_user_id() );
				$this->redirect( $done ? 'staging_released' : 'staging_trust_staging_busy', AB_MCP_Staging_Gate::ANCHOR );
			}
			if ( 'revoke' === $do ) {
				$done = null !== AB_MCP_Staging_Gate::revoke( $conn, get_current_user_id() );
				$this->redirect( $done ? 'staging_revoked' : 'staging_trust_staging_busy', AB_MCP_Staging_Gate::ANCHOR );
			}
			if ( 'ask_again' === $do ) {
				$done = AB_MCP_Staging_Gate::ask_again( $conn );
				$this->redirect( $done ? 'staging_ask_again' : 'staging_trust_staging_busy', AB_MCP_Staging_Gate::ANCHOR );
			}
		}
		$this->redirect( 'staging_connection_unknown', AB_MCP_Staging_Gate::ANCHOR );
	}

	/**
	 * The key of this staging site, made by a person where it has none
	 * (AB_MCP_Sync_Key::make(): a key that is there stays). Z8, decision 4.
	 */
	public function handle_staging_key() {
		$this->guard();
		check_admin_referer( 'ab_mcp_staging_key' );
		$made = AB_MCP_Sync_Key::make();
		if ( is_wp_error( $made ) ) {
			$this->redirect( self::trust_notice( $made ), self::STAGING_TRUST );
		}
		$this->redirect( $made['made'] ? 'staging_key_made' : 'staging_key_kept', self::STAGING_TRUST );
	}

	/**
	 * A new key of this staging site, by a person («Renew the key»,
	 * AB_MCP_Sync_Key::replace()); the role stays. Z8, decision 4.
	 */
	public function handle_staging_key_renew() {
		$this->guard();
		// The form of the page only: admin-post.php also runs the action for a
		// GET with the nonce in its address, and nothing happens on that.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Nothing was changed: «Renew the key» works only from the button on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'ab_mcp_staging_key_renew' );
		$key = AB_MCP_Sync_Key::replace();
		$this->redirect( is_wp_error( $key ) ? self::trust_notice( $key ) : 'staging_key_renewed', self::STAGING_TRUST );
	}

	/**
	 * Fetching by the production site switched on or off by a person
	 * (AB_MCP_Sync_Order::allow(), forbid()); off removes the packages it
	 * fetched at once.
	 */
	public function handle_staging_pickup() {
		$this->guard();
		$this->transfer_post_only();
		check_admin_referer( 'ab_mcp_staging_pickup' );
		$allow = isset( $_POST['pickup'] ) && 'allow' === sanitize_key( wp_unslash( $_POST['pickup'] ) );
		$done  = $allow ? AB_MCP_Sync_Order::allow( get_current_user_id() ) : AB_MCP_Sync_Order::forbid( get_current_user_id() );
		if ( is_wp_error( $done ) ) {
			$this->redirect( self::trust_notice( $done ), self::STAGING_TRUST );
		}
		$this->redirect( $allow ? 'staging_pickup_allowed' : 'staging_pickup_forbidden', self::STAGING_TRUST );
	}

	/**
	 * The anchor of the key of the staging site, on the production site
	 * (AB_MCP_Sync_Anchor, Z8, decision 4): fetch the key over https and
	 * prepare it, prepare it from the pairing code a person entered, or
	 * confirm the prepared key with the fingerprint the page showed. Only
	 * here does a key become active.
	 */
	public function handle_staging_anchor() {
		$this->guard();
		check_admin_referer( 'ab_mcp_staging_anchor' );
		$do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$user_id = get_current_user_id();
		if ( 'fetch' === $do ) {
			$result = AB_MCP_Sync_Anchor::prepare_from_partner( $user_id );
			$done   = 'staging_anchor_prepared';
		} elseif ( 'code' === $do ) {
			// The code as entered: AB_MCP_Sync_Key::read_code() takes it only
			// in the one spelling the staging site writes.
			$result = AB_MCP_Sync_Anchor::prepare_from_code( isset( $_POST['pairing_code'] ) ? wp_unslash( $_POST['pairing_code'] ) : '', $user_id ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only in its one spelling by AB_MCP_Sync_Key::read_code().
			$done   = 'staging_anchor_prepared';
		} elseif ( 'confirm' === $do ) {
			$result = AB_MCP_Sync_Anchor::confirm( isset( $_POST['fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['fingerprint'] ) ) : '', $user_id );
			$done   = 'staging_anchor_confirmed';
		} else {
			$this->redirect( 'staging_anchor_unknown', self::STAGING_TRUST );
		}
		$this->redirect( is_wp_error( $result ) ? self::trust_notice( $result ) : $done, self::STAGING_TRUST );
	}

	/**
	 * «Save and fetch» (K5): manage_options, a POST and its own nonce; the
	 * code as entered goes to AB_MCP_Sync_Copy::save_code(), which refuses a
	 * token and checks the code before anything is written, with the pair
	 * and the key the form showed (shown, H4 of the fix; a form without it
	 * showed neither). Every outcome shows with its whole sentence at the
	 * section «Takeover», that of the card that leads back to the copy
	 * (copy_lost_html()) on top of the page.
	 */
	public function handle_staging_code() {
		$this->guard();
		$this->transfer_post_only();
		check_admin_referer( 'ab_mcp_staging_code' );
		$shown = isset( $_POST['shown'] ) ? sanitize_key( wp_unslash( $_POST['shown'] ) ) : '';
		$this->transfer_done( AB_MCP_Sync_Copy::save_code( isset( $_POST['pairing_code'] ) ? wp_unslash( $_POST['pairing_code'] ) : '', get_current_user_id(), null, $shown ), 0, isset( $_POST['card'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only in its one spelling by AB_MCP_Sync_Key::read_code().
	}

	/**
	 * «Make a staging copy» (part K1a of «Einrichtung»): manage_options, a
	 * POST and its own nonce; AB_MCP_Sync_Copy::prepare() confirms this site
	 * as the production site where its role is open and stores the secret
	 * the copy reports with. The outcome shows at the section «Takeover».
	 *
	 * Since O1 (H3, in the order B1 after Prüfstelle 1) only with the one
	 * box, for the wording in force: (1) a form that showed another wording
	 * (an older tab, another licence, another language) or comes without
	 * the box prepares nothing and says what to do on which page; (2) the
	 * agreement is stored first, bound to no copy, and noted in the log
	 * (AB_MCP_Site_Mode::record_copy_consent()); where it does not read
	 * back nothing is prepared; (3) prepare() as before; (4) where it
	 * prepared, the agreement is bound to that preparation, under its lock
	 * (AB_MCP_Site_Mode::bind_copy_consent()); where it refused, the
	 * agreement stays unbound and holds for no copy. Where the binding
	 * fails, the preparation stays as it is (nothing switches write access
	 * of the copy on without a bound agreement), and the page says so with
	 * its way instead of «Ready until …» (A1 of Codex at the end of O1).
	 * The box does not switch write access of this site on.
	 *
	 * prepare() notes the state of this site first; where that takes more
	 * than one request, the place of the button says so and its form sends
	 * «Go on» here (step go_on), with the agreement of the click that began
	 * it, which is bound once the preparation stands.
	 */
	public function handle_staging_copy() {
		$this->guard();
		$this->transfer_post_only();
		check_admin_referer( 'ab_mcp_staging_copy' );
		if ( 'go_on' === ( isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '' ) ) {
			$given = AB_MCP_Site_Mode::copy_consent();
			if ( null === $given || get_current_user_id() !== (int) $given['user_id'] ) {
				$this->transfer_done( new WP_Error( 'ab_mcp_copy_unconfirmed', __( 'No staging copy was prepared: tick the box above the button on the page AlphaBridge → Staging, then click Make a staging copy again.', 'alphabridge-mcp' ) ) );
			}
			// Bound already: another tab came to the end, and an old «Go on»
			// begins nothing anew without the box; the place says where it stands.
			$this->staging_copy_prepared( 0 === (int) $given['until'] ? AB_MCP_Sync_Copy::prepare( get_current_user_id(), false ) : array( 'until' => 0 ), $given );
		}
		$version = isset( $_POST['notice_version'] ) ? sanitize_text_field( wp_unslash( $_POST['notice_version'] ) ) : '';
		$hash    = isset( $_POST['notice_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['notice_hash'] ) ) : '';
		if ( AB_MCP_Site_Mode::NOTICE_VERSION !== $version || ! hash_equals( AB_MCP_Site_Mode::copy_notice_hash(), $hash ) ) {
			$this->transfer_done( new WP_Error( 'ab_mcp_copy_stale', __( 'No staging copy was prepared: the text of the box has changed since this page was loaded. Open the page AlphaBridge → Staging again, tick the box and click Make a staging copy.', 'alphabridge-mcp' ) ) );
		}
		$ticked = isset( $_POST['copy_consent'] ) ? sanitize_text_field( wp_unslash( $_POST['copy_consent'] ) ) : '';
		if ( '1' !== $ticked ) {
			$this->transfer_done( new WP_Error( 'ab_mcp_copy_unconfirmed', __( 'No staging copy was prepared: tick the box above the button on the page AlphaBridge → Staging, then click Make a staging copy again.', 'alphabridge-mcp' ) ) );
		}
		$consent = AB_MCP_Site_Mode::record_copy_consent( get_current_user_id() );
		if ( null === $consent ) {
			$this->transfer_done( new WP_Error( 'ab_mcp_copy_unsaved', AB_MCP_Guidance::with_cause( __( 'No staging copy was prepared: your agreement could not be saved, because the database of this site is not accepting changes at the moment. Try again later on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), 'options' ) ) );
		}
		$this->staging_copy_prepared( AB_MCP_Sync_Copy::prepare( get_current_user_id() ), $consent );
	}

	/**
	 * The end of a step of «Make a staging copy»: back to the place of the
	 * button while the state of this site is not noted to its end (the place
	 * says so); else the agreement bound to the preparation, and its outcome.
	 *
	 * @param array|WP_Error $prepared What AB_MCP_Sync_Copy::prepare() gave.
	 * @param array          $consent  The agreement of the click.
	 */
	private function staging_copy_prepared( $prepared, array $consent ) {
		if ( ! is_wp_error( $prepared ) && 0 === $prepared['until'] ) {
			wp_safe_redirect( AB_MCP_Guidance::settings_url( '', 'staging' ) . '#ab-staging-place' );
			exit;
		}
		if ( ! is_wp_error( $prepared ) && ! AB_MCP_Site_Mode::bind_copy_consent( $consent, $prepared['until'] ) ) {
			$this->transfer_done( new WP_Error( 'ab_mcp_copy_unbound', __( 'Your agreement could not be saved. Try again on AlphaBridge → Staging.', 'alphabridge-mcp' ) ) );
		}
		$this->transfer_done( AB_MCP_Sync_Copy::outcome( $prepared ) );
	}

	/* ---------------------------------------- restore points (S1) */

	/**
	 * «Save this state» on the card «Restore points» (S1, A and E): a point
	 * by hand, under the point lock (10 s at most, else sentence 55), while
	 * fewer than the most live (else sentence 15). The checks of every form
	 * of the card first (restore_points_form()).
	 */
	public function handle_restore_point_save() {
		$this->guard();
		$this->restore_points_form( 'ab_mcp_restore_point_save' );
		$done = AB_MCP_Restore_Points::set_point( AB_MCP_Restore_Points::ORIGIN_HAND, get_current_user_id() );
		$this->restore_points_done( is_array( $done ) ? 'saved' : $done );
	}

	/**
	 * ✕ on the card «Restore points»: the point falls only with the field of
	 * the question; without it nothing changes and the page asks itself
	 * (no JavaScript needed). The copy stays as it is.
	 */
	public function handle_restore_point_remove() {
		$this->guard();
		$number = isset( $_POST['point'] ) ? absint( wp_unslash( $_POST['point'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$this->restore_points_form( 'ab_mcp_restore_point_remove_' . $number );
		$asked = isset( $_POST['confirm'] ) ? sanitize_key( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( '1' !== $asked ) {
			wp_safe_redirect( add_query_arg( array( 'ab_rp_remove' => $number ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) . '#ab-restore-points' );
			exit;
		}
		$this->restore_points_done( AB_MCP_Restore_Points::remove_point( $number ) ? 'removed' : 'stale' );
	}

	/**
	 * «Back to <time>» on the card (G 1, S1-2): only with the field of the
	 * question; without it nothing changes and the page asks (no JavaScript
	 * needed). Then, for a person with manage_options, with the nonce of
	 * this point and without a token (restore_points_form()), the run
	 * goes on when the browser leaves, under the point lock
	 * (back_to() of the restore points). The card says what came of it
	 * from the stored result (G 6); a refusal is said once as a notice.
	 */
	public function handle_restore_point_back() {
		$this->guard();
		$number = isset( $_POST['point'] ) ? absint( wp_unslash( $_POST['point'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$this->restore_points_form( 'ab_mcp_restore_point_back_' . $number );
		$asked = isset( $_POST['confirm'] ) ? sanitize_key( wp_unslash( $_POST['confirm'] ) ) : '';
		if ( '1' !== $asked ) {
			wp_safe_redirect( add_query_arg( array( 'ab_rp_back' => $number ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) . '#ab-restore-points' );
			exit;
		}
		ignore_user_abort( true );
		$done = AB_MCP_Restore_Points::back_to( $number, get_current_user_id() );
		if ( is_wp_error( $done ) ) {
			set_transient( self::RP_SAID . get_current_user_id(), $done->get_error_message(), 10 * MINUTE_IN_SECONDS );
			$this->restore_points_done( 'said' );
		}
		$this->restore_points_done( 'back' );
	}

	/**
	 * What every form of the card checks first: a POST, its own nonce and no
	 * token (else sentence 40: open the page again), the role staging
	 * confirmed here (else sentence 41), points hold here (else the card
	 * says why). Ends the request where one fails.
	 *
	 * @param string $action The action of the nonce.
	 */
	private function restore_points_form( $action ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.', 'alphabridge-mcp' ), '', array( 'response' => 405 ) );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) || '' !== AB_MCP_Auth::current_token_hash() ) {
			$this->restore_points_done( 'stale' );
		}
		$why = AB_MCP_Restore_Points::applies();
		if ( 'role' === $why || 'network' === $why ) {
			$this->restore_points_done( 'not_staging' );
		}
		if ( '' !== $why ) {
			$this->restore_points_done( 'unavailable' );
		}
	}

	/**
	 * Back to the card with the note of an outcome (notice(), rp_*).
	 *
	 * @param string $outcome saved, removed, busy, full, stale, not_staging,
	 *                        unread, said (what «Back to» refused, kept for
	 *                        this person), back (the card says it); any
	 *                        other shows the card alone.
	 */
	private function restore_points_done( $outcome ) {
		$this->redirect( 'rp_' . ( in_array( $outcome, array( 'saved', 'removed', 'busy', 'full', 'stale', 'not_staging', 'unread', 'said', 'back' ), true ) ? $outcome : 'unavailable' ), 'ab-restore-points' );
	}

	/* ------------------------------------------------- the takeover */

	/**
	 * Abort an open run (Z8, decision 15: a person with manage_options in
	 * wp-admin), through AB_MCP_Transfer::abort().
	 */
	public function handle_transfer_abort() {
		$run_id = $this->transfer_guard( 'abort', 'run_id' );
		$this->transfer_done( AB_MCP_Transfer::abort( $run_id ) );
	}

	/**
	 * Close an interrupted run as checked (Z8, decision 18, way a), through
	 * AB_MCP_Transfer::close_checked(), on the interruption the page showed.
	 */
	public function handle_transfer_checked() {
		$run_id = $this->transfer_guard( 'checked', 'run_id' );
		$print  = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in transfer_guard().
		$this->transfer_done( AB_MCP_Transfer::close_checked( $run_id, $print, true ) );
	}

	/**
	 * Take one pair of a closed run back (Z8, decision 35), on the plan the
	 * page showed, through AB_MCP_Transfer::take_back().
	 */
	public function handle_transfer_back() {
		$this->guard();
		$this->transfer_post_only();
		$run_id = isset( $_POST['run_id'] ) ? absint( wp_unslash( $_POST['run_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$seq    = isset( $_POST['seq'] ) ? absint( wp_unslash( $_POST['seq'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		check_admin_referer( 'ab_mcp_transfer_back_' . $run_id . '_' . $seq );
		$state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
		$this->transfer_done( AB_MCP_Transfer::take_back( $run_id, $seq, $state, true ), $run_id );
	}

	/**
	 * Take one piece over (the partial takeover, T1 of plan-t1t2.md), on the
	 * plan the page showed, through AB_MCP_Transfer::take_over(): only with
	 * manage_options, as a POST, with the nonce bound to the report and the
	 * entry. Back to the page with its run where one was begun or gone on
	 * with, so that the page shows the steps its sentence points to.
	 */
	public function handle_transfer_take() {
		$this->guard();
		$this->transfer_post_only();
		$report_id = isset( $_POST['report_id'] ) ? sanitize_key( wp_unslash( $_POST['report_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$entry     = isset( $_POST['entry'] ) ? absint( wp_unslash( $_POST['entry'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		check_admin_referer( 'ab_mcp_transfer_take_' . $report_id . '_' . $entry );
		$state  = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
		$run_id = 0;
		$taken  = AB_MCP_Transfer::take_over( $report_id, $entry, $state, true, $run_id );
		$this->transfer_done( $taken, $run_id );
	}

	/**
	 * Decide a page, post or image on both sites for the staging version and
	 * take it over in one click (P2b of «Paaren»), on the plan the page
	 * showed, through AB_MCP_Transfer::decide(): only with manage_options,
	 * as a POST, with the nonce bound to the report, the entry and the
	 * choice. Back to the page with its run, as Take over.
	 */
	public function handle_transfer_decide() {
		$this->guard();
		$this->transfer_post_only();
		$report_id = isset( $_POST['report_id'] ) ? sanitize_key( wp_unslash( $_POST['report_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$entry     = isset( $_POST['entry'] ) ? absint( wp_unslash( $_POST['entry'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$choice    = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		check_admin_referer( 'ab_mcp_transfer_decide_' . $report_id . '_' . $entry . '_' . $choice );
		$state   = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
		$run_id  = 0;
		$decided = AB_MCP_Transfer::decide( $report_id, $entry, $choice, $state, true, $run_id );
		$this->transfer_done( $decided, $run_id );
	}

	/**
	 * «Take over all» (step 6 of «alles übernehmen»): one step of the chain
	 * of the person, the first with the choice the page showed, through
	 * AB_MCP_Transfer_All::take(): only with manage_options, as a POST, with
	 * the nonce bound to the report and the print of the choice, and with
	 * do=go. Back to the page, which shows where the chain stands.
	 */
	public function handle_transfer_all() {
		$this->guard();
		$this->transfer_post_only();
		$report_id = isset( $_POST['report_id'] ) ? sanitize_key( wp_unslash( $_POST['report_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$state     = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$state     = 1 === preg_match( '/^[0-9a-f]{64}\z/', $state ) ? $state : '';
		check_admin_referer( 'ab_mcp_transfer_all_' . $report_id . '_' . $state );
		$go = isset( $_POST['do'] ) && 'go' === (string) wp_unslash( $_POST['do'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with 'go'.
		AB_MCP_Transfer::load();
		$this->transfer_done( AB_MCP_Transfer_All::take( $report_id, $state, $go ) );
	}

	/**
	 * «Take all back» (step 8 of «alles übernehmen», M3): one step of the
	 * way back of all of an ended chain of the person, through
	 * AB_MCP_Transfer_All::back(): only with manage_options, as a POST, with
	 * the nonce bound to the print of the chain and the print of its way
	 * back the page showed. Back to the page, which shows where it stands.
	 */
	public function handle_transfer_all_back() {
		$this->guard();
		$this->transfer_post_only();
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$back  = isset( $_POST['back'] ) ? sanitize_key( wp_unslash( $_POST['back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$state = 1 === preg_match( '/^[0-9a-f]{64}\z/', $state ) ? $state : '';
		$back  = 1 === preg_match( '/^[0-9a-f]{64}\z/', $back ) ? $back : '';
		check_admin_referer( 'ab_mcp_transfer_all_back_' . $state . '_' . $back );
		AB_MCP_Transfer::load();
		$this->transfer_done( AB_MCP_Transfer_All::back( $state, $back, true ) );
	}

	/**
	 * «Put this state live» (P): the click, each step the page sends while
	 * it goes on, «Yes, put live» and «Cancel» of its question, through
	 * AB_MCP_Put_Live::step(): only with manage_options, as a POST, with
	 * the nonce of the form (bound to the print of the question for «Yes»
	 * and «Cancel», and to that of an interruption the card names). Back to the card, which shows where the click stands
	 * and the answer of the step; where it stopped and the copy is not
	 * connected any more, to the top of the page, where the card that leads
	 * back to the copy stands (copy_lost_html()). An «Undo» needs no copy
	 * and goes back to its card always.
	 */
	public function handle_put_live() {
		$this->guard();
		$this->transfer_post_only();
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$state = 1 === preg_match( '/^[0-9a-f]{64}\z/', $state ) ? $state : '';
		check_admin_referer( 'ab_mcp_put_live' . ( '' === $state ? '' : '_' . $state ) );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		AB_MCP_Transfer::load();
		$of   = isset( $_POST['language'] ) ? sanitize_text_field( wp_unslash( $_POST['language'] ) ) : '';
		$said = AB_MCP_Put_Live::step( in_array( $do, array( 'go', 'cancel', 'anew', 'checked', 'texts' ), true ) && '' !== $state ? $do : '', $state, true, null, $of );
		AB_MCP_Transfer::keep_outcome( $said );
		$lost = '' !== AB_MCP_Sync_Pickup::lost();
		if ( $lost && ! is_wp_error( $said ) ) {
			// One that stops half way says so on its card and gives no refusal.
			$click = AB_MCP_Put_Live::shown()['click'];
			$lost  = null !== $click && 'take' === $click['phase'] && $click['stop'];
		}
		wp_safe_redirect( add_query_arg( array( 'ab_notice' => 'put_live' ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) . ( $lost ? '' : '#ab-ready-title' ) );
		exit;
	}

	/**
	 * The button beside a plugin the page names (AB_MCP_Put_Live_Plugin): it
	 * is turned off or on here, through AB_MCP_Put_Live::turn_plugin(): only
	 * with manage_options and the right to turn exactly this plugin, as a
	 * POST, with the nonce of its form, bound to the plugin and the direction.
	 * Back to where the button stood. Where the plugin ends the request as it
	 * is turned on, the way back is sent before, as the page Plugins of
	 * WordPress does.
	 */
	public function handle_put_live_plugin() {
		$this->guard();
		$this->transfer_post_only();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is bound to them and checked right below.
		$ref = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
		$on  = isset( $_POST['turn'] ) && 'on' === sanitize_key( wp_unslash( $_POST['turn'] ) );
		// phpcs:enable
		AB_MCP_Transfer::load();
		if ( ! AB_MCP_Put_Live_Plugin::may_all( $ref, $on ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'alphabridge-mcp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( AB_MCP_Put_Live_Plugin::nonce( $ref, $on ) );
		$card = isset( $_POST['at'] ) && AB_MCP_Put_Live_Plugin::AT_CARD === sanitize_key( wp_unslash( $_POST['at'] ) );
		$url  = AB_MCP_Guidance::settings_url( '', 'staging' );
		$to   = $card ? '#ab-ready-title' : '#' . AB_MCP_Transfer::ANCHOR;
		$told = add_query_arg( array( 'ab_notice' => $card ? 'put_live' : 'transfer' ), $url ) . $to;
		wp_safe_redirect( $told );
		$said = AB_MCP_Put_Live::turn_plugin( $ref, $on, true );
		if ( '' !== $said ) {
			AB_MCP_Transfer::keep_outcome( $said );
		}
		// Off, the page says so by itself.
		wp_safe_redirect( '' === $said ? $url . $to : $told );
		exit;
	}

	/**
	 * The button beside a page or post «Takeover» names (AB_MCP_Put_Live_Post):
	 * it is taken out of the trash here, put there, or the draft a click left
	 * here is published, through AB_MCP_Put_Live::post(): only with manage_options and
	 * the right to do this with exactly this post, as a POST, with the nonce of
	 * its form, bound to the post and to what it does. Back to «Takeover».
	 */
	public function handle_put_live_post() {
		$this->guard();
		$this->transfer_post_only();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is bound to them and checked right below.
		$id   = isset( $_POST['post'] ) ? absint( wp_unslash( $_POST['post'] ) ) : 0;
		$what = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		// phpcs:enable
		AB_MCP_Transfer::load();
		if ( ! AB_MCP_Put_Live_Post::may( $what, $id ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'alphabridge-mcp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( AB_MCP_Put_Live_Post::nonce( $what, $id ) );
		$said = AB_MCP_Put_Live::post( $what, $id, true );
		if ( '' !== $said ) {
			// In the trash now, or there still as it could not be brought back: the button that does it stands beside what the page says.
			AB_MCP_Transfer::keep_outcome( $said, false, ( is_wp_error( $said ) ? AB_MCP_Put_Live_Post::RESTORE : AB_MCP_Put_Live_Post::TRASH ) === $what ? $id : 0 );
		}
		wp_safe_redirect( add_query_arg( array( 'ab_notice' => 'transfer' ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) . '#' . AB_MCP_Transfer::ANCHOR );
		exit;
	}

	/**
	 * «Undo» of the newest click of «Put this state live» of the person (P,
	 * D), and each step the page sends while it goes on, through
	 * AB_MCP_Put_Live::undo(): only with manage_options, as a POST, with the
	 * nonce of its form bound to the print of the click, to that of an
	 * interruption the card names beside it, and to that of the site without a
	 * connection to a staging copy; no question first.
	 * Back to the card, whose line shows where the Undo stands.
	 */
	public function handle_put_live_undo() {
		$this->guard();
		$this->transfer_post_only();
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		$state = 1 === preg_match( '/^[0-9a-f]{64}\z/', $state ) ? $state : '';
		$ended = isset( $_POST['ended'] ) ? sanitize_key( wp_unslash( $_POST['ended'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as state.
		$ended = 1 === preg_match( '/^[0-9a-f]{64}\z/', $ended ) ? $ended : '';
		$alone = isset( $_POST['alone'] ) ? sanitize_key( wp_unslash( $_POST['alone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- as state.
		$alone = 1 === preg_match( '/^[0-9a-f]{64}\z/', $alone ) ? $alone : '';
		check_admin_referer( 'ab_mcp_put_live_undo_' . $state . ( '' === $ended ? '' : '_' . $ended ) . ( '' === $alone ? '' : '_alone_' . $alone ) );
		AB_MCP_Transfer::load();
		AB_MCP_Transfer::keep_outcome( AB_MCP_Put_Live::undo( $state, true, $ended, $alone ) );
		wp_safe_redirect( add_query_arg( array( 'ab_notice' => 'put_live' ), AB_MCP_Guidance::settings_url( '', 'staging' ) ) . '#ab-ready-title' );
		exit;
	}

	/**
	 * Fetch the state of the staging site (the pickup, T5): one click
	 * begins it, «Continue fetching» goes on with it, through
	 * AB_MCP_Sync_Pickup::begin() and go_on(): only with manage_options, as
	 * a POST, with the nonce of the form; the order to the staging site
	 * only after these checks.
	 */
	public function handle_transfer_pickup() {
		$this->guard();
		$this->transfer_post_only();
		check_admin_referer( 'ab_mcp_transfer_pickup' );
		$go_on = isset( $_POST['pickup'] ) && 'go_on' === (string) wp_unslash( $_POST['pickup'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with 'go_on'.
		$this->transfer_done( $go_on ? AB_MCP_Sync_Pickup::go_on() : AB_MCP_Sync_Pickup::begin( true ) );
	}

	/**
	 * Go on with a way back or the takeover of one piece this person began
	 * here, through AB_MCP_Transfer::go_on().
	 */
	public function handle_transfer_go_on() {
		$run_id = $this->transfer_guard( 'go_on', 'run_id' );
		$this->transfer_done( AB_MCP_Transfer::go_on( $run_id ), $run_id );
	}

	/**
	 * Discard a pair, on the state the page showed, through
	 * AB_MCP_Transfer::discard().
	 */
	public function handle_transfer_discard() {
		$pair_id = $this->transfer_guard( 'discard', 'pair_id' );
		$state   = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in transfer_guard().
		$this->transfer_done( AB_MCP_Transfer::discard( $pair_id, $state ) );
	}

	/**
	 * The switch «Hide edition notes» of the section «Takeover»
	 * (AB_MCP_Transfer_Moments).
	 */
	public function handle_transfer_notes() {
		$this->guard();
		$this->transfer_post_only();
		check_admin_referer( 'ab_mcp_transfer_notes' );
		$hidden = isset( $_POST['hidden'] ) && '1' === (string) wp_unslash( $_POST['hidden'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared exactly with '1'.
		AB_MCP_Transfer_Moments::set_hidden( $hidden );
		$this->transfer_done( $hidden ? __( 'The edition notes are hidden on this site; what each moment says of this site stays.', 'alphabridge-mcp' ) : __( 'The edition notes show again on this site.', 'alphabridge-mcp' ) );
	}

	/**
	 * The checks of a form of the section «Takeover»: manage_options, a POST
	 * (admin-post.php also runs an action for a GET with the nonce in its
	 * address, and nothing happens on that), and the nonce bound to the
	 * object the form names.
	 *
	 * @param string $what  The form: abort, checked, go_on, discard.
	 * @param string $field The field of its object.
	 * @return int The object.
	 */
	private function transfer_guard( $what, $field ) {
		$this->guard();
		$this->transfer_post_only();
		$id = isset( $_POST[ $field ] ) ? absint( wp_unslash( $_POST[ $field ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is bound to it and checked right below.
		check_admin_referer( 'ab_mcp_transfer_' . $what . '_' . $id );
		return $id;
	}

	/**
	 * A form of the section «Takeover» acts on a POST only, and with the
	 * memory WordPress asks for on every page of wp-admin (admin.php;
	 * admin-post.php does not ask): the click «Put this state live», its
	 * «Undo», the fetching and the other forms of the section come through
	 * here after guard(). It never lowers the limit; where the host does not
	 * let it be raised, it stays as it is (GRENZEN-CODE.md, G-5-52).
	 */
	private function transfer_post_only() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? wp_unslash( $_SERVER['REQUEST_METHOD'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared exactly with 'POST' below, never stored or shown.
		if ( 'POST' !== $method ) {
			wp_die( esc_html__( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ), '', array( 'response' => 405 ) );
		}
		@wp_raise_memory_limit( 'admin' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a host with an upper limit (max_memory_limit of PHP) answers with a warning, and a redirect follows.
	}

	/**
	 * Keep the outcome of a form for the section and go back to it, with the
	 * run it acted on where it names one.
	 *
	 * @param string|WP_Error $outcome Outcome.
	 * @param int             $run_id  The run to show; 0 for none.
	 * @param bool            $top     Whether the page opens and says it on top (render_staging()).
	 */
	private function transfer_done( $outcome, $run_id = 0, $top = false ) {
		AB_MCP_Transfer::keep_outcome( $outcome, $top );
		$args = array( 'ab_notice' => $top ? 'copy_code' : 'transfer' );
		if ( $run_id > 0 ) {
			$args['run'] = (int) $run_id;
		}
		wp_safe_redirect( add_query_arg( $args, AB_MCP_Guidance::settings_url( '', 'staging' ) ) . ( $top ? '' : '#' . AB_MCP_Transfer::ANCHOR ) );
		exit;
	}

	/**
	 * The notice of a refusal of the key or the anchor: staging_trust_ and
	 * its code without ab_mcp_ (trust_notices()).
	 *
	 * @param WP_Error $error Refusal.
	 * @return string
	 */
	private static function trust_notice( WP_Error $error ) {
		return 'staging_trust_' . preg_replace( '/^ab_mcp_/', '', (string) $error->get_error_code() );
	}

	/**
	 * AJAX: keep whether the current user folded the card «Staging»
	 * (STAGING_CARD_FOLDED), from the click on its summary (admin.js).
	 * folded=1 folds it, anything else unfolds it. Only the user's own
	 * choice; nothing of the site changes.
	 */
	public function ajax_staging_card() {
		$this->ajax_guard();
		check_ajax_referer( 'ab_mcp_ajax', 'nonce' );
		$folded  = isset( $_POST['folded'] ) && '1' === sanitize_key( wp_unslash( $_POST['folded'] ) );
		$user_id = get_current_user_id();
		if ( $folded ) {
			update_user_meta( $user_id, self::STAGING_CARD_FOLDED, '1' );
		} else {
			delete_user_meta( $user_id, self::STAGING_CARD_FOLDED );
		}
		wp_send_json_success( array( 'folded' => $folded ) );
	}

	/**
	 * AJAX: create a connection (token) and return the plaintext ONCE.
	 *
	 * The secret is sent only in this JSON response, straight to the authenticated
	 * admin's browser, and is never stored in readable form.
	 */
	public function ajax_create_token() {
		$this->ajax_guard();
		check_ajax_referer( 'ab_mcp_ajax', 'nonce' );

		$user_id = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : get_current_user_id();
		// The token acts as that user; only someone who may edit the user may
		// hand out its authority (see AB_MCP_Auth::may_issue_token_for()).
		if ( ! AB_MCP_Auth::may_issue_token_for( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot create a connection for that user.', 'alphabridge-mcp' ) ), 403 );
		}
		$label   = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		if ( '' === $label ) {
			$label = __( 'Connection', 'alphabridge-mcp' );
		}
		$scope   = AB_MCP_Settings::sanitize_scope(
			isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : 'full'
		);
		$days    = isset( $_POST['expires_days'] ) ? absint( wp_unslash( $_POST['expires_days'] ) ) : 0;
		$days    = min( $days, 3650 ); // Cap at ~10 years so a fat-fingered value can't overflow.
		$expires = $days > 0 ? time() + ( $days * DAY_IN_SECONDS ) : 0;

		$plain = AB_MCP_Settings::add_token( $user_id, $label, $scope, $expires );
		$this->send_token_json( $plain );
	}

	/**
	 * AJAX: rotate a connection's secret and return the new plaintext ONCE.
	 */
	public function ajax_rotate_token() {
		$this->ajax_guard();
		check_ajax_referer( 'ab_mcp_ajax', 'nonce' );

		$hash  = isset( $_POST['hash'] ) ? sanitize_text_field( wp_unslash( $_POST['hash'] ) ) : '';
		// Rotating hands out a fresh secret for the entry's user: the same rule
		// as creating one for that user.
		$entry = AB_MCP_Settings::get_token_by_hash( $hash );
		if ( null === $entry ) {
			wp_send_json_error( array( 'message' => __( 'This page was out of date. Nothing was changed. Open AlphaBridge → AI Connection again and try again.', 'alphabridge-mcp' ) ), 404 );
		}
		if ( ! AB_MCP_Auth::may_issue_token_for( isset( $entry['user_id'] ) ? (int) $entry['user_id'] : 0 ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot rotate a connection that belongs to that user.', 'alphabridge-mcp' ) ), 403 );
		}
		$plain = AB_MCP_Settings::rotate_token( $hash );
		if ( '' === (string) $plain ) {
			wp_send_json_error( array( 'message' => __( 'This page was out of date. Nothing was changed. Open AlphaBridge → AI Connection again and try again.', 'alphabridge-mcp' ) ), 404 );
		}
		$this->send_token_json( $plain );
	}

	/**
	 * AJAX: switch connector-URL (token-in-path) authentication on from the reveal
	 * box. Same option as the Advanced form below — this is the one-click path so
	 * that a connector URL is only ever shown when it will actually authenticate.
	 */
	public function ajax_enable_url_auth() {
		$this->ajax_guard();
		check_ajax_referer( 'ab_mcp_ajax', 'nonce' );

		AB_MCP_Settings::set( 'connector_url_auth_enabled', true );
		wp_send_json_success( array( 'pathAuth' => true ) );
	}

	/**
	 * Capability guard for the token ajax endpoints. The nonce is verified inline
	 * in each handler, right after this call, so it is checked before any request
	 * data is read.
	 */
	private function ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'alphabridge-mcp' ) ), 403 );
		}
	}

	/**
	 * Emit the one-time token JSON payload: the plaintext, the (opt-in) connector
	 * URL, the freshly rendered connections-table row and the row of this site
	 * in «Is your AI connected?», so the UI can update in place without a
	 * reload (which would lose the never-again-shown secret).
	 *
	 * @param string $plain Plaintext token just created or rotated.
	 */
	private function send_token_json( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			wp_send_json_error( array( 'message' => __( 'Could not create the connection.', 'alphabridge-mcp' ) ), 500 );
		}

		// add_token()/rotate_token() both leave the affected entry last; it
		// carries the mark of this site, so it applies here.
		$tokens = AB_MCP_Settings::applying_tokens();
		$entry  = ! empty( $tokens ) ? end( $tokens ) : array();

		$endpoint  = untrailingslashit( rest_url( AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE ) );
		$path_auth = (bool) AB_MCP_Settings::get( 'connector_url_auth_enabled', false );

		wp_send_json_success(
			array(
				'token'     => $plain,
				'endpoint'  => $endpoint,
				'connector' => $path_auth ? $endpoint . '/' . $plain : '',
				'pathAuth'  => $path_auth,
				'hash'      => isset( $entry['hash'] ) ? (string) $entry['hash'] : '',
				'row'       => is_array( $entry ) && ! empty( $entry ) ? $this->connection_row_html( $entry ) : '',
				// The row of this site in «Is your AI connected?», measured
				// again (A2 of Codex at the end of V).
				'own'       => self::own_row_now(),
			)
		);
	}

	/**
	 * Clear audit log.
	 */
	public function handle_audit_clear() {
		$this->guard();
		check_admin_referer( 'ab_mcp_audit_clear' );
		AB_MCP_Audit_Log::clear();
		$this->redirect( 'audit_cleared' );
	}

	/**
	 * «Don't ask again» on the review notice. Final — see AB_MCP_Review_Notice.
	 * From the Dashboard or the Plugins screen the browser goes back there;
	 * the target is one of these two fixed screens, never an address from the
	 * request.
	 */
	public function handle_review_dismiss() {
		$this->guard();
		check_admin_referer( 'ab_mcp_review_dismiss' );
		AB_MCP_Review_Notice::dismiss();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked above by check_admin_referer().
		$from = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '';
		if ( isset( self::NOTICE_SCREENS[ $from ] ) ) {
			wp_safe_redirect( admin_url( self::NOTICE_SCREENS[ $from ] ) );
			exit;
		}
		$this->redirect( 'review_dismissed' );
	}

	/**
	 * «Dismiss» on a notice of AB_MCP_Connect_Notice: put away for this
	 * account, then back to the screen it stood on. No guard(): an account
	 * the site lets approve connections sees the notice without the right to
	 * the settings page, and the nonce is its own; all this writes is the
	 * account's own preference. The target is one of two fixed screens, never
	 * an address from the request.
	 */
	public function handle_connect_dismiss() {
		check_admin_referer( 'ab_mcp_connect_dismiss' );
		AB_MCP_Connect_Notice::dismiss( isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '' );
		$from = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : '';
		wp_safe_redirect( admin_url( isset( self::NOTICE_SCREENS[ $from ] ) ? self::NOTICE_SCREENS[ $from ] : 'index.php' ) );
		exit;
	}

	/**
	 * «Write a review»: the question counts as answered, then the browser goes
	 * on to the review form on WordPress.org. Recorded here and not by
	 * JavaScript, so it holds wherever the link is followed. The address is
	 * this plugin's fixed review form, never one from the request.
	 */
	public function handle_review_go() {
		$this->guard();
		check_admin_referer( 'ab_mcp_review_go' );
		AB_MCP_Review_Notice::dismiss();
		wp_redirect( AB_MCP_Review_Notice::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- a fixed address on wordpress.org, not from the request.
		exit;
	}

	/**
	 * Redirect back with a notice code, to the page the anchor is on
	 * (AB_MCP_Guidance::settings_url()): the forms of the card «Staging» to
	 * «Staging», every other form to «AI Connection».
	 *
	 * @param string $notice Notice key; '' for none, where the page says itself what came of it.
	 * @param string $anchor Id on the page to land on, '' for the top.
	 */
	private function redirect( $notice, $anchor = '' ) {
		$url  = AB_MCP_Guidance::settings_url( $anchor );
		$hash = strpos( $url, '#' );
		$base = false === $hash ? $url : substr( $url, 0, $hash );
		wp_safe_redirect( ( '' === $notice ? $base : add_query_arg( array( 'ab_notice' => $notice ), $base ) ) . ( false === $hash ? '' : substr( $url, $hash ) ) );
		exit;
	}

	/**
	 * Render the page «AI Connection», which carries what the settings page
	 * carried before 4.16.0 but the card «Staging».
	 *
	 * Top to bottom (O1, the picture of 18.12.2026): the notice after the
	 * update that brought write access and the one about the Terms of Use,
	 * where they are due; the bar that says which site this is (V,
	 * where_html()); the heading; then one column of cards
	 * (render_main_column()). No band and no side column any more: the
	 * figures of the band are said by the switch and «Your connections», the
	 * side column went into the cards «AlphaBridge Pro» and «Help».
	 */
	public function render() {
		$this->guard();

		$tokens   = AB_MCP_Settings::applying_tokens();
		$registry = $this->registry();
		$groups   = $registry->groups();
		$all      = $registry->all();

		// The firewall self-test, when its finding is missing or old: the
		// part of ChatGPT and the status line read what it leaves.
		AB_MCP_OAuth::firewall_check_if_due();

		echo '<div class="wrap ab-mcp">';
		// The two notices first, before the heading and the cards.
		if ( AB_MCP_Settings::get( AB_MCP_Settings::KEY_MODE_NOTICE, false ) ) {
			echo $this->mode_notice_html( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside mode_notice_html().
		}
		echo $this->terms_notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside terms_notice_html().
		echo $this->where_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside where_html().
		echo '<h1 class="ab-title">' . esc_html__( 'AI Connection', 'alphabridge-mcp' ) . '</h1>';
		// WordPress moves admin notices right after this marker.
		echo '<hr class="wp-header-end">';
		$this->notice();

		$this->render_main_column( $tokens, $groups, $all );
		echo '</div>'; // wrap.
	}

	/**
	 * Render the page «Staging» (O1, the picture of 18.12.2026): the bar that
	 * says which site this is (V, where_html()), its heading and one
	 * sentence, the marker WordPress puts admin notices after, the
	 * notice of a form, the line of an interrupted run (Z8); then one column:
	 * the card of the state with «Make a staging copy» and its box
	 * (transfer_pickup_html()), on a staging copy «Restore points» and «Show
	 * the copy to someone» (share_card_html()), the card «AlphaBridge Pro»
	 * (free edition only), on a live site with its copy «Show the copy to
	 * someone» (copy_share_html(); where the copy is not connected any more,
	 * the card in its place stands first) and its «Restore points»
	 * (copy_points_html()), the section «Takeover» (Z8, decision 35; AB_MCP_Transfer,
	 * AB_MCP_Transfer_View), the open swaps of plugins and themes where no
	 * add-on names them (Z8b branch 10), and «More settings», folded (14a):
	 * the card «Staging» as it stood (it folds per user inside, as before)
	 * and the boxes add-ons hang below it. «More settings» opens after a
	 * form of its own (staging_form_came()) and, in the browser, to an
	 * address naming a part inside (admin.js unfold()). No side column.
	 */
	public function render_staging() {
		$this->guard();

		echo '<div class="wrap ab-mcp ab-mcp--staging">';
		echo $this->where_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside where_html().
		echo '<h1 class="ab-title">' . esc_html__( 'Staging', 'alphabridge-mcp' ) . '</h1>';
		echo '<p class="ab-lead">' . esc_html__( 'Try changes on a private copy first. Put them live when you like them.', 'alphabridge-mcp' ) . '</p>';
		echo '<hr class="wp-header-end">';
		$this->notice();
		// The section «Takeover» (Z8, decision 35), read once for the page:
		// an interrupted run shows first, above the card (decision 18).
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which run, which page of the runs, the pairs and the pieces to show; nothing is changed.
		$transfer = AB_MCP_Transfer::view(
			array(
				'run'          => isset( $_GET['run'] ) ? absint( wp_unslash( $_GET['run'] ) ) : 0,
				'pairs_after'  => isset( $_GET['pairs_after'] ) ? absint( wp_unslash( $_GET['pairs_after'] ) ) : 0,
				'runs_after'   => isset( $_GET['runs_after'] ) ? absint( wp_unslash( $_GET['runs_after'] ) ) : 0,
				'pieces_after' => isset( $_GET['pieces_after'] ) ? absint( wp_unslash( $_GET['pieces_after'] ) ) : 0,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo AB_MCP_Transfer_View::interrupted_line( $transfer['open'], $transfer['put'] ?? null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside interrupted_line().
		echo '<div class="ab-main">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; no state is changed.
		$notice = isset( $_GET['ab_notice'] ) ? sanitize_key( wp_unslash( $_GET['ab_notice'] ) ) : '';
		// The outcome of the card that leads back to the copy. While a refusal stands, nothing here fetches by itself (AB_MCP_Transfer_View).
		$coded             = 'copy_code' === $notice ? AB_MCP_Transfer::take_outcome( true ) : null;
		$transfer['coded'] = null !== $coded && ! $coded['ok'];
		echo AB_MCP_Transfer_View::outcome_html( array( 'outcome' => $coded ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside outcome_html().
		if ( ! empty( $transfer['store']['missing'] ) ) {
			// On a staging copy: the live site sends the person here to read it (AB_MCP_Sync_Pickup::said(), store_none).
			echo '<section class="ab-card"><p class="ab-direct__status">' . esc_html( (string) $transfer['store']['message'] ) . '</p></section>';
		}
		$share = $this->copy_share_html( 0 === strpos( $notice, 'share_' ) ? substr( $notice, strlen( 'share_' ) ) : '' );
		// Where the copy is not connected any more, the way back to it stands before the button that replaces it.
		$first = class_exists( 'AB_MCP_Sync_Pickup' ) && '' !== AB_MCP_Sync_Pickup::lost();
		echo $first ? $share : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside copy_share_html().
		echo $this->transfer_pickup_html( $transfer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside transfer_pickup_html().
		echo $this->restore_points_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside restore_points_card_html().
		echo $this->share_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside share_card_html().
		echo $this->pro_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pro_card_html().
		echo $first ? '' : $share; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside copy_share_html().
		echo $this->copy_points_html( 0 === strpos( $notice, 'points_' ) ? substr( $notice, strlen( 'points_' ) ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside copy_points_html().
		echo AB_MCP_Transfer_View::swaps_html( AB_MCP_Transfer::swaps_shown() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside AB_MCP_Transfer_View::swaps_html().

		// The section «Takeover» with the fetching folds under «More
		// settings» (P, F2 A): «Put this state live» in the card above takes
		// its place; every form of it stays.
		echo '<details class="ab-moreset ab-moreset--staging"' . ( self::staging_form_came() ? ' open' : '' ) . '><summary class="ab-moreset__summary">' . esc_html__( 'More settings', 'alphabridge-mcp' ) . '</summary>';
		echo $this->transfer_fetch_html( $transfer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside transfer_fetch_html().
		echo AB_MCP_Transfer_View::html( $transfer ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside AB_MCP_Transfer_View::html().
		echo $this->staging_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside staging_card_html().

		/**
		 * Add-ons render boxes on the page «Staging» here, below the card
		 * «Staging»: the Pro add-on's undo window and Site Deploy. Since O1
		 * at the end of «More settings» there.
		 *
		 * @since 4.16.0
		 */
		do_action( 'ab_mcp_admin_boxes_staging' );
		echo '</details>';

		echo '</div>'; // column.
		echo '</div>'; // wrap.
	}

	/**
	 * The one column of «AI Connection», top to bottom: «Is your AI
	 * connected?» (V, connected_card_html()); the switch for write
	 * access; the card «AlphaBridge Pro» (free edition only); «Connect your
	 * AI» with the choice of the app in it; the review request, where it is
	 * due; the connections; boxes from add-ons; the log; «Help»; «More
	 * settings» with the connection check and the sign-in for apps, the
	 * fine-tuning of the tool switches and the address with a token
	 * (more_settings_html()).
	 *
	 * @param array $tokens Connections that apply here (AB_MCP_Settings::applying_tokens()).
	 * @param array $groups Tool groups from the registry.
	 * @param array $all    Every registered tool (name => definition).
	 */
	private function render_main_column( $tokens, $groups, $all ) {
		echo '<div class="ab-main">';
		echo $this->connected_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside connected_card_html().
		echo $this->mode_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside mode_card_html().
		echo $this->pro_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pro_card_html().
		echo $this->connect_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside connect_card_html().
		// The one-time review request, under the card that connects: only
		// here, only once the site has really used the plugin, and never
		// again once it is answered (AB_MCP_Review_Notice).
		echo AB_MCP_Review_Notice::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside AB_MCP_Review_Notice::render().
		$this->render_connections_card( $tokens );

		/**
		 * Add-ons render boxes in the main column of «AI Connection» here.
		 *
		 * @since 4.16.0
		 */
		do_action( 'ab_mcp_admin_boxes_connection' );

		/**
		 * The same place under its name from before 4.16.0, when it was the
		 * one main column of the settings page; a Pro add-on before 4.16.0
		 * hangs its boxes here (its undo window, its Site-Deploy connection).
		 */
		do_action( 'ab_mcp_admin_main_boxes' );

		$this->render_audit();
		echo $this->help_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside help_card_html(); add-on boxes escape their own output.
		$this->render_more_settings( $groups, $all );
		echo '</div>';
	}

	/**
	 * The apps the card «Connect your AI» offers, in that order, key => name.
	 * Claude and ChatGPT connect with this site's login and approval (OAuth),
	 * Cursor through the hub with that sign-in too, or with a token. Every
	 * other client connects with a token, under «More settings» → «Address
	 * with token»; a choice «other» remembered in the browser from before
	 * falls back to Claude (admin.js).
	 *
	 * @return array<string,string>
	 */
	private function clients() {
		return array(
			'claude'  => 'Claude',
			'chatgpt' => 'ChatGPT',
			'cursor'  => 'Cursor',
		);
	}

	/**
	 * The setup video in the admin's language: German for German, English
	 * otherwise. Linked, never embedded — nothing loads from YouTube until the
	 * viewer clicks.
	 *
	 * @return string
	 */
	private static function video_url() {
		$locale = function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
		return 0 === strpos( (string) $locale, 'de' ) ? 'https://www.youtube.com/watch?v=M262gCOc7gM' : 'https://www.youtube.com/watch?v=DlMJ9tfrqJg';
	}

	/**
	 * A read-only field with a copy button.
	 *
	 * @param string $value  What is shown and copied.
	 * @param string $label  The field's accessible name.
	 * @param string $button Button text; «Copy» when empty.
	 * @return string HTML, escaped.
	 */
	private function copy_field( $value, $label, $button = '' ) {
		$button = '' !== $button ? $button : __( 'Copy', 'alphabridge-mcp' );
		return '<div class="ab-field"><input type="text" readonly value="' . esc_attr( $value ) . '" class="ab-select" aria-label="' . esc_attr( $label ) . '"><button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-copy" data-copy="' . esc_attr( $value ) . '">' . esc_html( $button ) . '</button></div>';
	}

	/**
	 * A link to another site, opening in a new tab, with a small icon.
	 *
	 * @param string $url   Address.
	 * @param string $label Text.
	 * @param string $icon  One character.
	 * @return string HTML, escaped.
	 */
	private function ext_link( $url, $label, $icon ) {
		return '<a class="ab-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><span class="ab-link__ico" aria-hidden="true">' . esc_html( $icon ) . '</span>' . esc_html( $label ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a>';
	}

	/**
	 * A button-styled link to another site, opening in a new tab.
	 *
	 * @param string $url   Address.
	 * @param string $label Text.
	 * @return string HTML, escaped.
	 */
	private function ext_button( $url, $label ) {
		return '<a class="ab-btn ab-btn--sm" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a>';
	}

	/**
	 * One numbered step.
	 *
	 * @param int    $n     Number.
	 * @param string $title Title (plain text).
	 * @param string $body  HTML, already escaped.
	 * @return string HTML.
	 */
	private function step( $n, $title, $body ) {
		return '<div class="ab-step"><h3 class="ab-step__title"><span class="ab-step__n" aria-hidden="true">' . (int) $n . '</span>' . esc_html( $title ) . '</h3>' . $body . '</div>';
	}

	/**
	 * What the part of Claude or ChatGPT says while this site's sign-in for
	 * apps (OAuth) is switched off: both connect with this site's login and
	 * approval, so their steps cannot work then and are not shown. One
	 * sentence, and a button that switches the sign-in on: the form of the
	 * switch under «More settings» (handle_connection_settings()), with the
	 * box sent ticked and the part it stands in, so the page lands here again
	 * (#ab-oauth-claude, #ab-oauth-chatgpt). The switch under «More
	 * settings» switches it on as well; nothing is ever written by itself.
	 * Claude keeps the way it had before OAuth, a token in its connector
	 * address: a link to it under «More settings» → «Address with token».
	 *
	 * @param string $panel claude or chatgpt.
	 * @return string HTML, escaped.
	 */
	private function signin_off_html( $panel ) {
		$html  = '<div class="ab-callout ab-signin-off"><p>' . esc_html__( 'Apps cannot sign in to this site right now.', 'alphabridge-mcp' ) . '</p>';
		$html .= $this->setting_form_open( 'oauth_enabled', $panel );
		$html .= '<input type="hidden" name="oauth_enabled" value="1">';
		$html .= '<p class="ab-signin-off__go"><button type="submit" class="ab-btn">' . esc_html__( 'Let apps sign in', 'alphabridge-mcp' ) . '</button></p></form>';
		if ( 'claude' === $panel ) {
			$html .= '<p class="ab-links"><a class="ab-more" href="#ab-url-auth">' . esc_html__( 'Address with token', 'alphabridge-mcp' ) . '</a></p>';
		}
		return $html . '</div>';
	}

	/**
	 * Is the status line of ChatGPT and Codex showing what the host's
	 * firewall blocks, with its two steps (direct_signin_html())? Then the
	 * part of ChatGPT in the card shows them as well: the status line stands
	 * under «More settings», and whoever connects ChatGPT needs the steps.
	 *
	 * @return bool
	 */
	private static function firewall_steps_shown() {
		$finding = AB_MCP_OAuth::firewall_check();
		if ( null === $finding || 'blocked' !== $finding['verdict'] ) {
			return false;
		}
		if ( has_filter( 'ab_mcp_oauth_cimd' ) ) {
			return AB_MCP_OAuth::cimd_enabled();
		}
		return (bool) AB_MCP_Settings::get( 'oauth_cimd', true ) && ! AB_MCP_OAuth::outbound_blocked();
	}

	/**
	 * The card «Connect your AI»: the choice of the app (Claude, ChatGPT,
	 * Cursor; Claude chosen) and under it the part of the chosen app.
	 *
	 * Claude: three steps through the hub with this site's address, «Open
	 * Claude» into Claude's directory, then «Directly» as the second way
	 * (this site's endpoint as a custom connector). ChatGPT: its three steps
	 * with this site's endpoint; where the host's firewall blocks the direct
	 * sign-in, the case and its two steps under them. Cursor: through the
	 * hub with «Add to Cursor». Each needs the sign-in for apps; while it is
	 * off, Claude and ChatGPT show the sentence and the button that switches
	 * it on (signin_off_html()), and Cursor the steps with a token, whose form
	 * stands under «More settings» → «Address with token». The elements
	 * #ab-oauth-claude and #ab-oauth-chatgpt hold that part: the switch, «Check
	 * again» and the link of the status line land there.
	 *
	 * @return string HTML, escaped.
	 */
	private function connect_card_html() {
		$endpoint = untrailingslashit( rest_url( AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE ) );
		$oauth    = self::oauth_on();

		$html  = '<div class="ab-card ab-connect" id="ab-connect">';
		$html .= '<h2 class="ab-card__title">' . esc_html__( 'Connect your AI', 'alphabridge-mcp' ) . '</h2>';
		$html .= '<p class="ab-lead">' . esc_html__( 'Choose your app, then three short steps.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<div class="ab-clients" role="group" aria-label="' . esc_attr__( 'Assistant', 'alphabridge-mcp' ) . '">';
		foreach ( $this->clients() as $key => $name ) {
			$html .= '<button type="button" class="ab-client" data-client="' . esc_attr( $key ) . '" aria-controls="ab-panel-' . esc_attr( $key ) . '" aria-pressed="' . ( 'claude' === $key ? 'true' : 'false' ) . '">' . esc_html( $name ) . '</button>';
		}
		$html .= '</div>';

		// Claude: through the hub, which checks this site and leads on to Claude, then directly.
		$html .= '<div class="ab-panel" id="ab-panel-claude" data-panel="claude"><div class="ab-signin-part" id="ab-oauth-claude">';
		if ( $oauth ) {
			/* translators: %s: the name of the app, Claude. */
			$back  = sprintf( __( '%s brings you back to this page. One click and it is connected.', 'alphabridge-mcp' ), 'Claude' );
			$html .= '<div class="ab-steps">';
			$html .= $this->step( 1, __( 'Check this site', 'alphabridge-mcp' ), '<p>' . esc_html__( 'The button checks your site and remembers its address, so you do not have to type it.', 'alphabridge-mcp' ) . '</p>' . $this->ext_button( AB_MCP_Connect_Notice::start_url(), __( 'Connect Claude', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 2, __( 'Open AlphaBridge in Claude and click the button next to its name', 'alphabridge-mcp' ), '<p>' . esc_html__( 'There you see this address again: confirm it. Does an empty address field appear? Then enter this address.', 'alphabridge-mcp' ) . '</p>' . $this->copy_field( home_url(), __( 'This site’s address', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 3, __( 'Say yes here', 'alphabridge-mcp' ), '<p>' . esc_html( $back ) . '</p>' );
			$html .= '</div>';
			$html .= '<section class="ab-way ab-way--second">' . $this->way_title( __( 'Directly', 'alphabridge-mcp' ), __( 'this site only', 'alphabridge-mcp' ) );
			$html .= '<div class="ab-steps">';
			$html .= $this->step( 1, __( 'Add a custom connector in Claude', 'alphabridge-mcp' ), '<p>' . esc_html__( 'In Claude: Customize → Connectors → Add → Add custom connector. Paste this address.', 'alphabridge-mcp' ) . '</p>' . $this->copy_field( $endpoint, __( 'Endpoint URL', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 2, __( 'Sign in here and approve', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Claude sends you to this site; no token to copy. The connection then shows up under Your connections.', 'alphabridge-mcp' ) . '</p>' );
			$html .= '</div></section>';
		} else {
			$html .= $this->signin_off_html( 'claude' );
		}
		$html .= '</div></div>';

		// ChatGPT: an app of its own, pointed at this site's endpoint.
		$html .= '<div class="ab-panel" id="ab-panel-chatgpt" data-panel="chatgpt" hidden><div class="ab-signin-part" id="ab-oauth-chatgpt">';
		if ( $oauth ) {
			$html .= '<p class="ab-req">' . esc_html__( 'Needs ChatGPT Plus, Pro, Business, Enterprise or Edu.', 'alphabridge-mcp' ) . '</p>';
			$html .= '<div class="ab-steps">';
			$html .= $this->step( 1, __( 'Open ChatGPT’s plugins', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Sign in to ChatGPT and open the plugins page.', 'alphabridge-mcp' ) . '</p>' . $this->ext_button( 'https://chatgpt.com/plugins', __( 'Open ChatGPT', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 2, __( 'Create an MCP app with this endpoint', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Give it a name, paste this endpoint as the server URL, choose OAuth and leave the advanced fields empty.', 'alphabridge-mcp' ) . '</p>' . $this->copy_field( $endpoint, __( 'Endpoint URL', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 3, __( 'Approve on this site', 'alphabridge-mcp' ), '<p>' . esc_html__( 'ChatGPT opens this site’s consent page in the same tab. Choose the access level and allow.', 'alphabridge-mcp' ) . '</p>' );
			$html .= '</div>';
			if ( self::firewall_steps_shown() ) {
				// The case and its two steps, as the status line says them.
				$html .= '<div class="ab-direct ab-direct--card">' . self::firewall_blocked_html() . '<p class="ab-direct__again"><button type="submit" form="ab-firewall-form" class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Check again', 'alphabridge-mcp' ) . '</button></p></div>';
			}
		} else {
			$html .= $this->signin_off_html( 'chatgpt' );
		}
		$html .= '</div></div>';

		// Cursor: through the hub with one click (Cursor's install link, then
		// the sign-in on this site, no token). The hub signs in through this
		// site's OAuth, so without it the steps with a token stand here.
		$html .= '<div class="ab-panel" id="ab-panel-cursor" data-panel="cursor" hidden>';
		if ( $oauth ) {
			$html .= '<div class="ab-steps">';
			$html .= $this->step( 1, __( 'Add AlphaBridge to Cursor', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Cursor opens and asks you to confirm.', 'alphabridge-mcp' ) . '</p><a class="ab-btn ab-btn--sm" href="' . esc_url( self::CURSOR_INSTALL, array( 'cursor' ) ) . '">' . esc_html__( 'Add to Cursor', 'alphabridge-mcp' ) . '</a>' );
			$html .= $this->step( 2, __( 'Start the sign-in, enter this address', 'alphabridge-mcp' ), '<p>' . esc_html__( 'In Cursor, open Customize → MCPs and start the sign-in next to alphabridge. The hub asks for your site’s address.', 'alphabridge-mcp' ) . '</p>' . $this->copy_field( home_url(), __( 'This site’s address', 'alphabridge-mcp' ), __( 'Copy address', 'alphabridge-mcp' ) ) );
			$html .= $this->step( 3, __( 'Sign in here and approve', 'alphabridge-mcp' ), '<p>' . esc_html__( 'This site asks you to sign in and to approve. The connection then shows up under Your connections.', 'alphabridge-mcp' ) . '</p>' );
			$html .= '</div>';
		} else {
			$html .= '<div class="ab-steps">' . $this->cursor_token_steps() . '</div>';
			$html .= '<p class="ab-links"><a class="ab-more" href="#ab-token">' . esc_html__( 'Address with token', 'alphabridge-mcp' ) . '</a></p>';
		}
		$html .= '</div>';

		$html .= '</div>';

		return $html;
	}

	/**
	 * Cursor's three steps with a token: in the card while the sign-in for
	 * apps is off, and under «More settings» → «Address with token».
	 *
	 * @return string HTML, escaped.
	 */
	private function cursor_token_steps() {
		$html  = $this->step( 1, __( 'Create a connection', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Cursor connects with a token. Create one below.', 'alphabridge-mcp' ) . '</p>' );
		$html .= $this->step( 2, __( 'Copy the configuration', 'alphabridge-mcp' ), '<p>' . esc_html__( 'It appears right after you create the connection, and only then.', 'alphabridge-mcp' ) . '</p>' );
		$html .= $this->step( 3, __( 'Paste it into Cursor', 'alphabridge-mcp' ), '<p>' . esc_html__( 'Open Cursor’s MCP settings (for all projects: ~/.cursor/mcp.json), paste, save and reload the servers.', 'alphabridge-mcp' ) . '</p>' );
		return $html;
	}

	/**
	 * «More settings», open from the start (decision 15:25:57): three rows,
	 * each with a small sentence and a button that unfolds its part, folded
	 * until then (a details element each, so it folds without JavaScript too;
	 * an address that names an element inside opens it, admin.js unfold()).
	 *
	 * - «Connection check»: the card of the connection check and the switch
	 *   of the sign-in for apps with the status line of ChatGPT and Codex
	 *   (signin_setting_html()), and the two forms the status line posts.
	 * - «Single tools»: the fine-tuning of the tool switches.
	 * - «Address with token»: everything that connects with a token
	 *   (token_way_html()).
	 *
	 * @param array $groups Tool groups from the registry.
	 * @param array $all    Every registered tool (name => definition).
	 */
	private function render_more_settings( $groups, $all ) {
		$post = esc_url( admin_url( 'admin-post.php' ) );

		echo '<details class="ab-moreset" id="ab-more-settings" open><summary class="ab-moreset__summary">' . esc_html__( 'More settings', 'alphabridge-mcp' ) . '</summary><div class="ab-moreset__rows">';

		echo $this->more_row_open( __( 'Connection check', 'alphabridge-mcp' ), __( 'Tests whether apps can reach this site.', 'alphabridge-mcp' ), _x( 'Run', 'button that opens the connection check', 'alphabridge-mcp' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside more_row_open().
		echo $this->doctor_card_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside doctor_card_html().
		echo $this->signin_setting_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside signin_setting_html().
		// The forms behind «Check again» and the link that switches the
		// direct sign-in (direct_signin_html()); their buttons name them.
		echo '<form method="post" action="' . $post . '" id="ab-firewall-form">' . wp_nonce_field( 'ab_mcp_firewall_check', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_firewall_check"></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the address is escaped above, the nonce field by WordPress.
		echo '<form method="post" action="' . $post . '" id="ab-direct-signin-form">' . wp_nonce_field( 'ab_mcp_direct_signin', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_direct_signin"></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the address is escaped above, the nonce field by WordPress.
		echo '</div></details>';

		echo $this->more_row_open( __( 'Single tools', 'alphabridge-mcp' ), __( 'Switch off what your AI should never do.', 'alphabridge-mcp' ), _x( 'Open', 'button that opens the single tools', 'alphabridge-mcp' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside more_row_open().
		echo $this->capabilities_card_html( $groups, $all ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside capabilities_card_html().
		echo '</div></details>';

		echo $this->more_row_open( __( 'Address with token', 'alphabridge-mcp' ), __( 'For scripts and other clients.', 'alphabridge-mcp' ), _x( 'Show', 'button that opens the address with token', 'alphabridge-mcp' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside more_row_open().
		echo $this->token_way_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside token_way_html().
		echo '</div></details>';

		echo '</div></details>';
	}

	/**
	 * The opening of one row of «More settings»: its title, its small
	 * sentence and its button in the summary; its part follows, folded, and
	 * the row closes with «</div></details>».
	 *
	 * @param string $title  Plain text.
	 * @param string $small  Plain text.
	 * @param string $button Plain text.
	 * @return string HTML, escaped.
	 */
	private function more_row_open( $title, $small, $button ) {
		$html  = '<details class="ab-moreset__row"><summary class="ab-moreset__head">';
		$html .= '<span class="ab-moreset__text"><span class="ab-moreset__title">' . esc_html( $title ) . '</span> <span class="ab-moreset__small">' . esc_html( $small ) . '</span></span>';
		$html .= '<span class="ab-moreset__button" aria-hidden="true">' . esc_html( $button ) . '</span></summary>';
		return $html . '<div class="ab-moreset__body">';
	}

	/**
	 * «Address with token» under «More settings»: the endpoint for Claude
	 * Code, scripts and other clients, Cursor's way with a token, the token
	 * form, the one-time reveal of a new token (a rotation under «Your
	 * connections» reveals here too; admin.js opens the row) and the
	 * connector address with the token in it.
	 *
	 * @return string HTML, escaped.
	 */
	private function token_way_html() {
		$endpoint = untrailingslashit( rest_url( AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE ) );

		$html  = '<section class="ab-way">';
		$html .= '<h3 class="ab-way__title">' . esc_html__( 'Claude Code, scripts and other clients', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<p class="ab-lead">' . esc_html__( 'Create a token and send it with every request to this endpoint as “Authorization: Bearer …” — or paste the ready-made configuration.', 'alphabridge-mcp' ) . '</p>';
		$html .= $this->copy_field( $endpoint, __( 'Endpoint URL', 'alphabridge-mcp' ) );
		$html .= '</section>';
		$html .= '<section class="ab-way">' . $this->way_title( __( 'Connect Cursor', 'alphabridge-mcp' ), __( 'this site only', 'alphabridge-mcp' ) );
		$html .= '<div class="ab-steps">' . $this->cursor_token_steps() . '</div></section>';
		$html .= $this->token_form_html();
		$html .= $this->reveal_html();
		$html .= $this->url_auth_setting_html();
		$html .= '<div class="ab-links">' . $this->ext_link( 'https://www.alphabridge-mcp.com/docs', __( 'Setup guide', 'alphabridge-mcp' ), '?' ) . '</div>';
		return $html;
	}

	/**
	 * The card «Staging», on the page «Staging» (render_staging(); until
	 * 4.15.0 between the connection check and the fine-tuning of the one
	 * settings page): the way to a staging site and everything it needs on
	 * this site, in the order of its checklist. Top to bottom: the
	 * checklist with the next step (staging_checklist_html(), the one
	 * wp_staging_status reports);
	 * the role of the site, the other site of its pair and the host
	 * (staging_record_html()); how to make the
	 * staging copy, with the host's own guide where one is known
	 * (staging_host_html()); a password protection that is on or came along
	 * outside a staging copy (preview_section_html());
	 * «Staging first» with every connection (staging_first_html()). Each part
	 * keeps its form, its action, its nonce and the anchor the tools and
	 * the notices link to; the card adds none of them.
	 *
	 * Under the title a line says where the site stands, and the rest folds
	 * away (a details element, so it folds without JavaScript too); admin.js
	 * remembers the choice of each user (ajax_staging_card()). It folds,
	 * and is never taken off the page: the links of wp_staging_status, of
	 * the preview protection and of the refusal of «Staging first» lead into
	 * it (an address naming a part inside opens it, admin.js unfold()), and
	 * a staging site needs its role whatever «Staging first» says. Folded, it is one line. Nothing in it advertises: no
	 * edition, no price, no trial (the staging concept, section 7, until the
	 * first report of differences).
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_card_html() {
		$report = AB_MCP_Staging::report( false );

		$html  = '<section class="ab-card ab-staging-card" id="' . esc_attr( self::STAGING_CARD ) . '" aria-labelledby="ab-staging-card-title">';
		$html .= '<p class="ab-eyebrow">' . esc_html__( 'Staging', 'alphabridge-mcp' ) . '</p>';
		$html .= '<h2 class="ab-card__title" id="ab-staging-card-title">' . esc_html__( 'Work on a staging site first', 'alphabridge-mcp' ) . '</h2>';
		$html .= '<p class="ab-direct__status ab-staging-card__state">' . esc_html( $this->staging_state_text( $report ) ) . '</p>';
		$html .= '<details class="ab-staging-card__fold"' . ( $this->staging_card_open() ? ' open' : '' ) . '>';
		$html .= '<summary class="ab-staging-card__summary">' . esc_html__( 'Steps and settings', 'alphabridge-mcp' ) . '</summary>';
		$html .= '<p class="ab-lead">' . esc_html__( 'A staging site is a copy of this site where changes are made and checked first, then carried over to the production site once they are approved. Here you see where this site stands on that way and set what it needs.', 'alphabridge-mcp' ) . '</p>';
		$html .= $this->staging_checklist_html( $report );
		$html .= $this->staging_record_html();
		$html .= $this->staging_trust_html();
		if ( AB_MCP_Staging::ROLE_STAGING !== $report['role']['value'] ) {
			$html .= $this->staging_host_html( $report['host'] );
		}
		$html .= $this->preview_section_html();
		$html .= $this->staging_first_html();
		$html .= '</details></section>';
		return $html;
	}

	/**
	 * The line under the title of the card «Staging»: the role, how much of
	 * the checklist is done, and the setting «Staging first».
	 *
	 * @param array $report AB_MCP_Staging::report().
	 * @return string Unescaped text.
	 */
	private function staging_state_text( array $report ) {
		$labels  = self::staging_role_labels();
		$setting = array(
			AB_MCP_Staging_Gate::OFF     => _x( 'off', 'staging first setting', 'alphabridge-mcp' ),
			AB_MCP_Staging_Gate::ASK     => _x( 'ask', 'staging first setting', 'alphabridge-mcp' ),
			AB_MCP_Staging_Gate::REQUIRE => _x( 'require', 'staging first setting', 'alphabridge-mcp' ),
		);
		/* translators: 1: role of the site, such as Production site, 2: items of the checklist done, 3: all items, 4: the setting Staging first: off, ask or require. */
		return sprintf( __( '%1$s. Checklist: %2$d of %3$d done. Staging first: %4$s.', 'alphabridge-mcp' ), $labels[ $report['role']['value'] ], self::done_count( $report['checklist'] ), count( $report['checklist'] ), $setting[ AB_MCP_Staging_Gate::setting() ] );
	}

	/**
	 * Whether the card «Staging» opens unfolded: unless this user folded it
	 * (STAGING_CARD_FOLDED); always after a form of the card, whose notice
	 * and anchor land in it.
	 *
	 * @return bool
	 */
	private function staging_card_open() {
		if ( self::staging_form_came() ) {
			return true;
		}
		return '1' !== (string) get_user_meta( get_current_user_id(), self::STAGING_CARD_FOLDED, true );
	}

	/**
	 * Did the page come from a form of the card «Staging»: a notice of the
	 * role, the key, «Staging first» or the section «Password protection»
	 * (on a staging copy its card stands above, share_card_html())? Then the
	 * card and «More settings» around it open, so its notice and anchor
	 * land in sight.
	 *
	 * @return bool
	 */
	private static function staging_form_came() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; no state is changed.
		$notice = isset( $_GET['ab_notice'] ) ? sanitize_key( wp_unslash( $_GET['ab_notice'] ) ) : '';
		return 0 === strpos( $notice, 'staging_' ) || ( 0 === strpos( $notice, 'preview_' ) && AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() );
	}

	/**
	 * The checklist of the card «Staging»: the items wp_staging_status
	 * reports (AB_MCP_Staging::report(), the same call, nothing counted
	 * again), each with its state as a word, its finding and, while open,
	 * its steps and fallback. The next step is the item the tool's
	 * next_step names (AB_MCP_Staging::next_item(), one decision for both):
	 * the first open item; else the check an assistant makes from here,
	 * said for the person (the tool's check is written for the assistant);
	 * else a staging site that could not be asked, whose finding says why.
	 * Where the way is in place, the tool's next_step says what to do now.
	 * The other site is not asked from here.
	 *
	 * @param array $report AB_MCP_Staging::report().
	 * @return string HTML, escaped.
	 */
	private function staging_checklist_html( array $report ) {
		$items = $report['checklist'];
		$next  = AB_MCP_Staging::next_item( $items );
		$id    = null !== $next['item'] ? $next['item']['id'] : '';

		$html  = '<div class="ab-staging ab-staging-checklist" id="ab-staging-checklist">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Where this site stands', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<ol class="ab-staging-checklist__list">';
		foreach ( $items as $item ) {
			if ( true === $item['done'] ) {
				$state = array( 'done', __( 'Done', 'alphabridge-mcp' ), 'on' );
			} elseif ( $id === $item['id'] ) {
				$state = array( 'next', __( 'Next step', 'alphabridge-mcp' ), 'partial' );
			} elseif ( false === $item['done'] ) {
				$state = array( 'open', __( 'Open', 'alphabridge-mcp' ), 'off' );
			} else {
				$state = array( 'unchecked', __( 'Not checked', 'alphabridge-mcp' ), 'read' );
			}
			$html .= '<li class="ab-staging-checklist__item ab-staging-checklist__item--' . esc_attr( $state[0] ) . '">';
			$html .= '<p class="ab-staging-checklist__title"><span class="ab-pill ab-pill--' . esc_attr( $state[2] ) . '">' . esc_html( $state[1] ) . '</span> <b>' . esc_html( $item['title'] ) . '</b></p>';
			$html .= '<p class="ab-direct__status">' . esc_html( $item['finding'] ) . '</p>';
			if ( false === $item['done'] && '' !== (string) $item['steps'] ) {
				$html .= '<p class="ab-direct__steps">' . esc_html( $item['steps'] ) . '</p>';
			}
			if ( false === $item['done'] && isset( $item['fallback'] ) ) {
				$html .= '<p class="ab-note">' . esc_html( $item['fallback'] ) . '</p>';
			}
			if ( AB_MCP_Staging::NEXT_CHECK === $next['kind'] && $id === $item['id'] ) {
				$html .= '<p class="ab-direct__steps ab-staging-checklist__check">' . esc_html__( 'An assistant checks it from here: wp_staging_status with check_partner=true asks the other site once whether AlphaBridge MCP answers there.', 'alphabridge-mcp' ) . '</p>';
			}
			$html .= '</li>';
		}
		$html .= '</ol>';
		if ( AB_MCP_Staging::NEXT_IN_PLACE === $next['kind'] ) {
			$html .= '<p class="ab-direct__status ab-staging-checklist__in-place">' . esc_html( AB_MCP_Staging::next_step( $items, $report['role']['value'], $report['pair'] ) ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * How many items of a checklist are done.
	 *
	 * @param array $items Checklist.
	 * @return int
	 */
	private static function done_count( array $items ) {
		return count( array_filter( array_column( $items, 'done' ), static fn( $d ) => true === $d ) );
	}

	/**
	 * How to make the staging copy, in the card «Staging», on a site that
	 * is not the confirmed staging site: the host's own guide where one is
	 * known (AB_MCP_Staging::HOST_GUIDES, as wp_staging_status reports it),
	 * else the ways that work with any host. Nothing of a host is said that
	 * its guide does not say.
	 *
	 * @param array $host As AB_MCP_Staging::host() reports it.
	 * @return string HTML, escaped.
	 */
	private function staging_host_html( array $host ) {
		$html  = '<div class="ab-staging ab-staging-copy" id="ab-staging-copy">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Making the staging copy', 'alphabridge-mcp' ) . '</h3>';
		if ( '' !== $host['name'] && is_string( $host['guide'] ) && '' !== $host['guide'] ) {
			/* translators: %s: name of the host, such as Kinsta. */
			$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( '%s has a staging function of its own, and its guide says how to make the copy.', 'alphabridge-mcp' ), $host['name'] ) ) . '</p>';
			/* translators: %s: name of the host, such as Kinsta. */
			$html .= '<p>' . $this->ext_button( $host['guide'], sprintf( __( 'Staging guide of %s', 'alphabridge-mcp' ), $host['name'] ) ) . '</p>';
			$html .= '<p class="ab-note">' . esc_html__( 'Other ways: a staging plugin from the WordPress plugin directory, or a staging site you already have, connected by its address above.', 'alphabridge-mcp' ) . '</p>';
		} else {
			$html .= '<p class="ab-direct__status">' . esc_html__( 'Ways to make the copy, with any host:', 'alphabridge-mcp' ) . '</p>';
			$html .= '<ol class="ab-direct__steps">';
			$html .= '<li>' . esc_html__( 'The staging function of your host, if it has one: its control panel or its help pages show it.', 'alphabridge-mcp' ) . '</li>';
			$html .= '<li>' . esc_html__( 'A staging plugin from the WordPress plugin directory, which makes the copy in its own screen.', 'alphabridge-mcp' ) . '</li>';
			$html .= '<li>' . esc_html__( 'A staging site you already have: install AlphaBridge MCP there and enter its address above.', 'alphabridge-mcp' ) . '</li>';
			$html .= '</ol>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * The card «Show the copy to someone» (AB_MCP_Preview_Protection), only
	 * on a site whose role staging is confirmed here. One of three states,
	 * each with its one next click: private («Share with a password»);
	 * shared, until when, with link and password and one button that copies
	 * both, a new password and «Make private again»; open («Make this copy
	 * private»). Under it, in the free edition, the small card about Pro, and
	 * folded what the protection does not cover and «Open the copy to
	 * everyone». A loader that is missing, and the question whether this is
	 * the live site where the addresses do not fit, stand open, and so does
	 * a page cache a private copy could not empty (cache_left()).
	 *
	 * The one place that shows the password, for manage_options only
	 * (share_password() asks for it again), as long as the copy is shared.
	 * The page is not stored on the way: WordPress sends nocache_headers()
	 * before every page of wp-admin (wp-admin/admin.php).
	 *
	 * @return string HTML, escaped.
	 */
	private function share_card_html() {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return '';
		}
		$board = AB_MCP_Copy_Board::sharing();
		$html  = '<section class="ab-card ab-share" id="' . esc_attr( AB_MCP_Preview_Protection::ANCHOR ) . '" aria-labelledby="ab-share-title">';
		$html .= '<h2 class="ab-card__title" id="ab-share-title">' . esc_html__( 'Show the copy to someone', 'alphabridge-mcp' ) . '</h2>';
		if ( self::cache_left() && $board['on'] && ! $board['shared'] ) {
			$html .= '<div class="notice notice-warning inline ab-share__said"><p>' . esc_html__( 'This copy is private, but its page cache could not be emptied, so visitors may still see old pages. Empty the cache in the settings of your cache plugin.', 'alphabridge-mcp' ) . '</p></div>';
		}
		$html .= self::share_state_html( $board, home_url( '/' ), self::preview_fields() );
		$live  = $board['on'] ? $this->preview_live_html() : '';
		$fits  = self::address_fits();
		if ( $board['on'] ) {
			$html .= $this->preview_loader_html() . ( $fits ? '' : $live );
		}
		$html .= self::pro_hint_html( __( 'Pro shares without a time limit', 'alphabridge-mcp' ) );
		if ( $board['on'] ) {
			$html .= '<details class="ab-share__more"><summary>' . esc_html__( 'Good to know', 'alphabridge-mcp' ) . '</summary>';
			$html .= $this->preview_limits_html() . ( $fits ? $live : '' ) . $this->preview_host_html();
			$html .= '<p class="ab-note">' . esc_html__( 'Everyone who knows the address then sees the copy, and search engines may list it.', 'alphabridge-mcp' ) . '</p>';
			$html .= self::preview_button( 'off', __( 'Open the copy to everyone', 'alphabridge-mcp' ), 'ab-btn ab-btn--ghost' ) . '</details>';
		}
		return $html . '</section>';
	}

	/**
	 * Is the page cache of this copy still to be emptied, as far as this very
	 * page knows? The try made as the page opened says it
	 * (AB_MCP_Sync_Copy::cache_left()); without one, the click that led here
	 * (handle_preview_protection()): after it nothing tries again, so that is
	 * said once, to the person who clicked, and never again from the same
	 * address, when she may have emptied it.
	 *
	 * @return bool
	 */
	private static function cache_left() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; what it leads to is said to this user alone, once.
		$left  = isset( $_GET['ab_notice'] ) && 'preview_cache' === sanitize_key( wp_unslash( $_GET['ab_notice'] ) ) && self::cache_click();
		$tried = class_exists( 'AB_MCP_Sync_Copy' ) ? AB_MCP_Sync_Copy::cache_left() : null;
		return null === $tried ? $left : $tried;
	}

	/**
	 * Did a click of this person leave a page cache full, and is that not
	 * said yet (CACHE_LEFT)? Asked once: after it, no more.
	 *
	 * @return bool
	 */
	private static function cache_click() {
		$click = self::CACHE_LEFT . get_current_user_id();
		$left  = false !== get_transient( $click );
		if ( $left ) {
			delete_transient( $click );
		}
		return $left;
	}

	/**
	 * Does this site show the card «Show the copy to someone» of its copy: a
	 * confirmed live site with a pair, whose key is confirmed here, so the
	 * copy can be asked?
	 *
	 * @return bool
	 */
	private static function has_copy() {
		return self::production_of_a_pair() && class_exists( 'AB_MCP_Sync_Pickup' ) && null !== AB_MCP_Sync_Anchor::pair_print();
	}

	/**
	 * The stored address of the copy of this live site, without «/» at its end.
	 *
	 * @return string
	 */
	private static function copy_address() {
		return untrailingslashit( (string) AB_MCP_Staging::record()['pair']['partner_url'] );
	}

	/**
	 * The card «Show the copy to someone» on the live site (R2), only with
	 * its copy (has_copy()): the same three states and clicks as on the copy
	 * (share_state_html()), from what the copy sent last
	 * (AB_MCP_Sync_Pickup::copy_board()), as of the time it says at its end,
	 * with «Check again». Its forms go to handle_copy_board(), which has the
	 * copy take the step. The link to send is the address of the copy.
	 * Opening the copy to everyone and what the protection does not cover
	 * stay on the card there; a link leads to it.
	 *
	 * The page never asks the copy itself: where the question is due
	 * (AB_MCP_Sync_Pickup::board_due()) the card carries data-ab-share-due,
	 * and admin.js asks in the background and puts in the card it gets.
	 * Without JavaScript «Check again» asks. The password shows for
	 * manage_options only (share_password()), while the copy is shared.
	 *
	 * Where a step went out whose end is not known (unclear), the card says
	 * so first, until the copy gives its state, and has neither link nor
	 * password till then: the password may be over.
	 *
	 * Where it is sure that the copy is not connected any more, the card that
	 * leads back stands in its place (copy_lost_html()).
	 *
	 * @param string $said What a form came back with (share_said()); '' for
	 *                     none: then why the last question brought no state.
	 * @return string HTML, escaped.
	 */
	private function copy_share_html( $said = '' ) {
		if ( ! self::has_copy() ) {
			return '';
		}
		AB_MCP_Sync_Pickup::settle_board();
		$lost = AB_MCP_Sync_Pickup::lost();
		if ( '' !== $lost ) {
			return $this->copy_lost_html( $lost, $said );
		}
		$found = AB_MCP_Sync_Pickup::copy_board();
		$board = $found['board'] ?? null;
		$copy  = self::copy_address();
		if ( 'cache' === $said && ! ( self::cache_click() && ( $board['on'] ?? false ) && ! $board['shared'] ) ) {
			// Said already, or the copy is not private any more.
			$said = '';
		}
		$why   = '' !== self::share_said( $said ) ? $said : (string) ( $found['code'] ?? '' );
		$text  = self::share_said( $why );
		$open  = ( $found['unclear'] ?? false ) ? self::share_said( 'unclear' ) : '';
		$html  = '<section class="ab-card ab-share" id="' . esc_attr( self::COPY_SHARE ) . '" aria-labelledby="ab-share-title"' . ( AB_MCP_Sync_Pickup::board_due( $found ) ? ' data-ab-share-due="1"' : '' ) . '>';
		$html .= '<h2 class="ab-card__title" id="ab-share-title">' . esc_html__( 'Show the copy to someone', 'alphabridge-mcp' ) . '</h2>';
		$html .= $this->copy_said_html( $open, $text, $why );
		if ( null === $board ) {
			$html .= '' === $open . $text ? '<p class="ab-share__state">' . esc_html__( 'Not checked yet.', 'alphabridge-mcp' ) . '</p>' : '';
		} else {
			$fields = self::copy_board_fields() . '<input type="hidden" name="shown" value="' . esc_attr( $board['shown'] ) . '">';
			$html  .= self::share_state_html( array( 'share_password' => $found['unclear'] ? null : (string) AB_MCP_Sync_Pickup::share_password() ) + $board, $copy . '/', $fields );
			// A step is missing on the copy itself: its loader, or its addresses do not fit.
			$html  .= $board['step'] ? self::copy_frame( __( 'The copy needs one more step from you. Open it: the card «Show the copy to someone» there says which one.', 'alphabridge-mcp' ), $this->copy_button( AB_MCP_Preview_Protection::ANCHOR ) ) : '';
			$html  .= 0 !== $board['days'] ? self::pro_hint_html( __( 'Pro shares without a time limit', 'alphabridge-mcp' ) ) : '';
		}
		return $html . self::copy_share_foot( null !== $board ? $found['at'] : 0, AB_MCP_Preview_Protection::ANCHOR ) . '</section>';
	}

	/**
	 * The card «Restore points» on the live site (R3a), under «Show the copy
	 * to someone» and only with it: the points of the copy as its own card
	 * shows them (restore_points_body()), from what the copy sent last; set
	 * one, and after the question remove one or have the copy go back to one
	 * (R3b). One question and one row for both cards
	 * (AB_MCP_Sync_Pickup::ask_board(), copy_board()), asked by the other one
	 * where it is due; what holds for both that one says too. No card where
	 * the copy has none either (a network).
	 *
	 * Where a step went out whose end is not known (points_unclear), the card
	 * says so first, until the copy gives its state, and nothing of what came
	 * of the «Back to» before it; the page asks for it by itself meanwhile
	 * (data-ab-rp-going, empty: the line says already what stands at its end).
	 *
	 * @param string $said What a form of this card came back with (share_said()); '' for none.
	 * @return string HTML, escaped.
	 */
	private function copy_points_html( $said = '' ) {
		if ( ! self::has_copy() || '' !== AB_MCP_Sync_Pickup::lost() ) {
			return '';
		}
		$found = AB_MCP_Sync_Pickup::copy_board();
		$board = $found['board'] ?? null;
		$list  = $board['points'] ?? null;
		if ( in_array( $list['why'] ?? '', array( 'network', 'role' ), true ) ) {
			return '';
		}
		$text = self::share_said( $said, true );
		if ( '' === $text && null === $list && ( null !== $board || 'no_route' === ( $found['code'] ?? '' ) ) ) {
			// A copy of an older version sends none.
			$text = self::share_said( 'no_route' );
		}
		$open  = ( $found['points_unclear'] ?? false ) ? self::share_said( 'unclear' ) : '';
		if ( null !== $list && '' !== $open ) {
			$list['back'] = '';
		}
		$html  = self::restore_points_head() . $this->copy_said_html( $open, $text, $said, ' data-ab-rp-going=""', self::POINTS );
		$html .= null === $list && '' === $open . $text ? '<p class="ab-rp__state">' . esc_html__( 'Not checked yet.', 'alphabridge-mcp' ) . '</p>' : '';
		$html .= null === $list ? '' : self::restore_points_body( $list, self::copy_board_fields() . '<input type="hidden" name="shown" value="' . esc_attr( $list['shown'] ) . '">' );
		return $html . self::copy_share_foot( null !== $board ? $found['at'] : 0, self::POINTS, 'points' ) . '</section>';
	}

	/**
	 * What both cards on the live site say above their state: where it works;
	 * that the end of a step is not known; and what a form or the last
	 * question ran into.
	 *
	 * @param string $open Unescaped text, '' for none.
	 * @param string $text Unescaped text, '' for none.
	 * @param string $why  Its key in share_said().
	 * @param string $mark An attribute of the line $open, HTML, escaped; '' for none.
	 * @param string $card Id of the card on the copy the sentence of address names.
	 * @return string HTML, escaped.
	 */
	private function copy_said_html( $open, $text, $why, $mark = '', $card = AB_MCP_Preview_Protection::ANCHOR ) {
		$html  = '<p class="ab-share__where">' . esc_html__( 'This works on your staging copy. Your live site stays as it is.', 'alphabridge-mcp' ) . '</p>';
		$html .= '' !== $open ? self::copy_frame( $open, '', $mark ) : '';
		$link  = 'no_connection' === $why ? $this->ext_button( self::copy_address() . '/', __( 'Open the copy', 'alphabridge-mcp' ) ) : '';
		$link  = 'address' === $why ? $this->copy_button( $card ) : $link;
		return $html . ( '' !== $text && $open !== $text ? self::copy_frame( $text, $link ) : '' );
	}

	/**
	 * «Open the copy», under a sentence that sends the person to a card of its
	 * page «Staging»: leads to that very card.
	 *
	 * @param string $anchor Id of the card there.
	 * @return string HTML, escaped.
	 */
	private function copy_button( $anchor ) {
		return $this->ext_button( self::copy_staging_page( $anchor ), __( 'Open the copy', 'alphabridge-mcp' ) );
	}

	/**
	 * One line in a frame on a card of the live site.
	 *
	 * @param string $line Unescaped text.
	 * @param string $link A button under it, HTML, escaped; '' for none.
	 * @param string $mark An attribute of the line, HTML, escaped; '' for none.
	 * @return string HTML, escaped.
	 */
	private static function copy_frame( $line, $link = '', $mark = '' ) {
		return '<div class="notice notice-warning inline ab-share__said"><p' . $mark . '>' . esc_html( $line ) . '</p>' . ( '' === $link ? '' : '<p>' . $link . '</p>' ) . '</div>';
	}

	/**
	 * The end of a card on the live site: the time of what it shows, «Check
	 * again», the link to the card on the copy, and the note of admin.js.
	 *
	 * @param int    $at     The time, 0 for none.
	 * @param string $anchor Id of the card on the copy, '' for no link.
	 * @param string $card   What the form says of the card it stands on, '' for «Show the copy to someone».
	 * @return string HTML, escaped.
	 */
	private static function copy_share_foot( $at, $anchor = '', $card = '' ) {
		$more = '' === $anchor ? '' : '<a href="' . esc_url( self::copy_staging_page( $anchor ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'More about this on the copy', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a>';
		$html = '<div class="ab-share__foot">';
		if ( $at > 0 ) {
			/* translators: %s: date and time of the question to the staging copy. */
			$html .= '<span class="ab-share__when">' . esc_html( sprintf( __( 'Checked %s', 'alphabridge-mcp' ), self::site_datetime( $at ) ) ) . '</span>';
		}
		$html .= '<form class="ab-share__again" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . self::copy_board_fields();
		$html .= '' === $card ? '' : '<input type="hidden" name="card" value="' . esc_attr( $card ) . '">';
		$html .= '<button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Check again', 'alphabridge-mcp' ) . '</button></form>' . $more;
		return $html . '<span class="ab-share__note" role="status" data-checking="' . esc_attr__( 'Checking…', 'alphabridge-mcp' ) . '" data-working="' . esc_attr__( 'Working…', 'alphabridge-mcp' ) . '"></span></div>';
	}

	/**
	 * The page «Staging» of the copy of this live site, at one of its parts.
	 *
	 * @param string $anchor Id of the part.
	 * @return string
	 */
	private static function copy_staging_page( $anchor ) {
		return AB_MCP_Guidance::page_of_other_site( self::copy_address(), 'staging', $anchor );
	}

	/**
	 * The card instead of «Show the copy to someone» where it is sure
	 * that the copy is not connected any more (AB_MCP_Sync_Pickup::lost();
	 * K1), on the page above «Make a staging copy», which would replace the
	 * copy with the work on it (render_staging()): what happened, «Reconnect», the steps, and the form for the
	 * pairing code of «More settings». «Reconnect» is a link and changes
	 * nothing: it opens the page «Staging» of the copy at its pairing code
	 * (where its key is missing, at «Make the key»), or, where it is no
	 * staging site any more, at its role; for that the address of this site
	 * stands here to copy. What a person pastes here is checked and saved by
	 * handle_staging_code() alone. No link and no password of the sharing of
	 * before.
	 *
	 * @param string $lost One of AB_MCP_Sync_Pickup::LOST.
	 * @param string $said See copy_share_html(); only what this site itself ran into is said.
	 * @return string HTML, escaped.
	 */
	private function copy_lost_html( $lost, $said ) {
		$found = AB_MCP_Sync_Pickup::copy_board();
		$role  = 'role' === $lost;
		$way   = $role
			? __( '1. Click «Reconnect». The copy opens. Choose «Staging site» there, enter the address shown below and click «Save». 2. Copy the pairing code that appears. 3. Paste it here and click «Save and fetch».', 'alphabridge-mcp' )
			: __( '1. Click «Reconnect». The copy opens. Copy the pairing code there. 2. Paste it here and click «Save and fetch».', 'alphabridge-mcp' );
		$html  = '<section class="ab-card ab-share ab-share--lost" id="' . esc_attr( self::COPY_SHARE ) . '" aria-labelledby="ab-share-title" data-ab-lost="1"' . ( AB_MCP_Sync_Pickup::board_due( $found ) ? ' data-ab-share-due="1"' : '' ) . '>';
		$html .= '<h2 class="ab-card__title" id="ab-share-title">' . esc_html__( 'Your staging copy is no longer connected', 'alphabridge-mcp' ) . '</h2>';
		if ( in_array( $said, array( 'running', 'failed' ), true ) ) {
			$html .= '<div class="notice notice-warning inline ab-share__said"><p>' . esc_html( self::share_said( $said ) ) . '</p></div>';
		}
		$html .= '<p>' . esc_html__( 'This happens when the copy was made again, or its role or key was changed. Your live site stays as it is.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p><a class="ab-btn ab-btn--big" href="' . esc_url( self::copy_staging_page( $role ? AB_MCP_Staging::ANCHOR : self::STAGING_TRUST ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Reconnect', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
		// Each step on a line of its own.
		$html .= '<p class="ab-share__steps">' . preg_replace( '/ (?=[23]\. )/', '<br>', esc_html( $way ) ) . '</p>';
		if ( $role ) {
			// The address the code of the copy must name (AB_MCP_Sync_Anchor::check_code()).
			$html .= $this->copy_field( AB_MCP_Sync_Key::site_form( home_url() ), __( 'Address of the other site', 'alphabridge-mcp' ) );
		}
		return $html . $this->staging_code_html( false ) . self::copy_share_foot( $found['asked'] ) . '</section>';
	}

	/**
	 * The fields every form of handle_copy_board() carries: its nonce and its
	 * action.
	 *
	 * @return string HTML, escaped.
	 */
	private static function copy_board_fields() {
		return wp_nonce_field( 'ab_mcp_copy_board', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_copy_board">';
	}

	/**
	 * One of the three states of the card «Show the copy to someone» with
	 * its next click, from the list AB_MCP_Copy_Board::sharing() gives: on the
	 * staging copy its own, on the live site the one the copy sent.
	 *
	 * @param array  $board  AB_MCP_Copy_Board::sharing().
	 * @param string $link   The address of the copy, to send to someone.
	 * @param string $fields The fields each form carries, HTML, escaped.
	 * @return string HTML, escaped.
	 */
	private static function share_state_html( array $board, $link, $fields ) {
		if ( ! $board['on'] ) {
			return '<p class="ab-share__state">' . esc_html__( 'Open: everyone who knows the address can see this copy.', 'alphabridge-mcp' ) . '</p>'
				. self::preview_button( 'private', __( 'Make this copy private', 'alphabridge-mcp' ), 'ab-btn ab-btn--big', $fields );
		}
		if ( $board['shared'] ) {
			return self::shared_html( $board, $link, $fields );
		}
		$days  = $board['days'];
		$html  = '<p class="ab-share__state">' . esc_html__( 'Private: only people who can log in to this copy see it.', 'alphabridge-mcp' ) . '</p>';
		$html .= self::preview_button( 'share', __( 'Share with a password', 'alphabridge-mcp' ), 'ab-btn ab-btn--big', $fields );
		$html .= '<p class="ab-note">' . esc_html(
			0 === $days
				? __( 'The link works until you make the copy private again.', 'alphabridge-mcp' )
				/* translators: %d: days the copy stays shared. */
				: sprintf( _n( 'The link works for %d day. Then the copy is private again.', 'The link works for %d days. Then the copy is private again.', $days, 'alphabridge-mcp' ), $days )
		) . '</p>';
		if ( $board['ended'] > 0 ) {
			/* translators: %s: date and time, such as 21 Dec, 14:12. */
			$html .= '<p class="ab-note">' . esc_html( sprintf( __( 'Last shared until %s.', 'alphabridge-mcp' ), AB_MCP_Preview_Protection::end_text( $board['ended'] ) ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * The card while the copy is shared (share_state_html()). Where the
	 * password cannot be shown any more (none in the list: other salts, or a
	 * server without sodium), a sentence with the way in its place, and no
	 * button that would copy the link alone. With null for the password it is
	 * not known whether it still opens the copy: neither link nor password.
	 *
	 * @param array  $board  As for share_state_html().
	 * @param string $link   As for share_state_html().
	 * @param string $fields As for share_state_html().
	 * @return string HTML, escaped.
	 */
	private static function shared_html( array $board, $link, $fields ) {
		$days     = $board['days'];
		$password = $board['share_password'];
		$html     = '<p class="ab-share__state">' . esc_html( AB_MCP_Preview_Protection::shared_text( $board['until'] ) ) . '</p>';
		if ( null !== $password ) {
			$html .= '<p>' . esc_html__( 'Anyone with this link and this password can see the copy.', 'alphabridge-mcp' ) . '</p>';
			$html .= '<label class="ab-share__field ab-field"><span>' . esc_html__( 'Link', 'alphabridge-mcp' ) . '</span><input type="text" readonly value="' . esc_attr( $link ) . '" class="ab-select ab-share__link"></label>';
		}
		if ( '' === $password ) {
			$html .= '<p class="ab-share__gone">' . esc_html__( 'This password can no longer be shown here. For one you can copy, click «New password».', 'alphabridge-mcp' ) . '</p>';
		} elseif ( null !== $password ) {
			$html .= '<label class="ab-share__field ab-field"><span>' . esc_html__( 'Password', 'alphabridge-mcp' ) . '</span><input type="text" readonly value="' . esc_attr( $password ) . '" autocomplete="off" class="ab-select ab-share__password"></label>';
			/* translators: %s: the password. The second line of what the button copies, after the link. */
			$copy  = $link . "\n" . sprintf( __( 'Password: %s', 'alphabridge-mcp' ), $password );
			// With the seconds the sharing has left, after which the button copies nothing (admin.js).
			$html .= '<p><button type="button" class="ab-btn ab-btn--big ab-copy" data-copy="' . esc_attr( $copy ) . '"' . ( $board['until'] > 0 ? ' data-left="' . max( 0, $board['until'] - time() ) . '"' : '' ) . '>' . esc_html__( 'Copy link and password', 'alphabridge-mcp' ) . '</button></p>';
		}
		$html .= '<div class="ab-share__quiet"><div>' . self::preview_button( 'share', __( 'New password', 'alphabridge-mcp' ), 'ab-btn ab-btn--ghost', $fields );
		$html .= '<p class="ab-note">' . esc_html(
			0 === $days
				? __( 'The old password stops working at once.', 'alphabridge-mcp' )
				/* translators: %d: days the copy stays shared. */
				: sprintf( _n( 'The old password stops working at once, and the %d day starts again.', 'The old password stops working at once, and the %d days start again.', $days, 'alphabridge-mcp' ), $days )
		) . '</p></div>';
		return $html . self::preview_button( 'private', __( 'Make private again', 'alphabridge-mcp' ), 'ab-btn ab-btn--ghost', $fields ) . '</div>';
	}

	/**
	 * One button of the card «Show the copy to someone» or of the section
	 * «Password protection», as a form of its own (handle_preview_protection()).
	 *
	 * @param string $choice share, private or off.
	 * @param string $label  Plain text.
	 * @param string $button Class of the button.
	 * @param string $fields The fields of another handler, HTML, escaped; '' for preview_fields().
	 * @return string HTML, escaped.
	 */
	private static function preview_button( $choice, $label, $button, $fields = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-preview__' . esc_attr( $choice ) . '">' . ( '' !== $fields ? $fields : self::preview_fields() )
			. '<input type="hidden" name="preview" value="' . esc_attr( $choice ) . '"><button type="submit" class="' . esc_attr( $button ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The fields every form of handle_preview_protection() carries: its
	 * nonce, its action and the state the page shows
	 * (AB_MCP_Preview_Protection::fingerprint()).
	 *
	 * @return string HTML, escaped.
	 */
	private static function preview_fields() {
		return wp_nonce_field( 'ab_mcp_preview_protection', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_preview_protection"><input type="hidden" name="shown" value="' . esc_attr( AB_MCP_Preview_Protection::fingerprint() ) . '">';
	}

	/**
	 * The section «Password protection» in the card «Staging», only outside a
	 * staging copy (which has the card share_card_html()), and only where a
	 * protection is on here or came along with a copy: what it does, its
	 * state, since when, and «Switch off». It switches nothing on: no page of
	 * a live site has a button that closes it. The same anchor as the card
	 * (AB_MCP_Preview_Protection::ANCHOR), so every link finds one of them.
	 *
	 * @return string HTML, escaped.
	 */
	private function preview_section_html() {
		$state = AB_MCP_Preview_Protection::state();
		if ( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() || ( ! $state['on'] && ! $state['inherited'] ) ) {
			return '';
		}
		$html  = '<div class="ab-staging ab-preview" id="' . esc_attr( AB_MCP_Preview_Protection::ANCHOR ) . '">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Password protection', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<p class="ab-note">' . esc_html__( 'For a staging site: visitors without a login see a password page instead of the site, and search engines are told to stay away. Signed-in users, connected apps and the hub keep working as before.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p class="ab-direct__status ab-preview-status">' . esc_html( $this->preview_status_text() ) . '</p>';
		if ( $state['on'] ) {
			$html .= '<p class="ab-note ab-preview-since">' . esc_html( $this->preview_since_text() ) . '</p>' . $this->preview_live_html() . $this->preview_host_html();
		} else {
			// A protection stored that does not apply at this address: what
			// about search engines, with the two buttons of F2 where they are due.
			$html .= $this->preview_inherited_html( false );
		}
		$html .= '<div class="ab-preview__actions">' . self::preview_button( 'off', __( 'Switch off', 'alphabridge-mcp' ), 'ab-btn ab-btn--ghost' ) . '</div>';
		return $html . $this->preview_limits_html() . ( $state['on'] ? $this->preview_loader_html() : '' ) . '</div>';
	}

	/**
	 * The counter case, a named limit: on a live site whose own address
	 * still names the copy, the protection of the copy applies, and
	 * AlphaBridge cannot tell the two apart. While on, what to do there:
	 * sentence 7, or 11c where WP_HOME is set, with the technical line small
	 * under it, as for the address.
	 *
	 * @return string HTML, escaped.
	 */
	private function preview_live_html() {
		if ( defined( self::$home_constant ) ) {
			return '<p class="ab-note ab-preview__live">' . esc_html__( 'Is this your live site, and nobody switched this on? Then it still uses the address of your staging copy. What you can do: open the file manager of your hosting. First make a copy of the file wp-config.php. Then open it and put the address of your live site in the line with WP_HOME.', 'alphabridge-mcp' ) . '<br><small class="ab-preview__live-host">' . esc_html__( 'Technical detail: WP_HOME in wp-config.php still names the staging copy.', 'alphabridge-mcp' ) . '</small></p>';
		}
		return '<p class="ab-note ab-preview__live">' . esc_html__( 'Is this your live site, and nobody switched this on? Then it still uses the address of your staging copy. Correct it under Settings → General.', 'alphabridge-mcp' ) . '</p>';
	}

	/**
	 * Do the addresses this site knows of itself name one site? Not where
	 * WP_HOME names another one than the database (wp_home_text()), nor where
	 * the pages and WordPress itself (the options home and siteurl, not what
	 * a language plugin makes of them) lie on two hosts, as on a live site
	 * that got only one of them back. Also for the state the live site gets
	 * (AB_MCP_Copy_Board::read()).
	 *
	 * @return bool
	 */
	public static function address_fits() {
		$host = static function ( $url ) {
			return (string) preg_replace( '/^www\./', '', strtolower( is_string( $url ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '' ) );
		};
		$core = $host( get_option( 'siteurl' ) );
		return ( '' === $core || $core === $host( get_option( 'home' ) ) ) && '' === self::wp_home_text();
	}

	/**
	 * K1, a named limit: where WP_HOME follows the request, a request under
	 * another host name passes the protection. Where WP_HOME is set, the way
	 * that holds anyway.
	 *
	 * @return string HTML, escaped.
	 */
	private function preview_host_html() {
		return ! defined( self::$home_constant ) ? '' : '<p class="ab-note ab-preview__host">' . esc_html__( 'On this server the password may not stop every visitor. To be safe, also use the password protection of your host.', 'alphabridge-mcp' ) . '</p>';
	}

	/**
	 * What the protection does not cover (AB_MCP_Preview_Protection::limits(),
	 * for the person).
	 *
	 * @return string HTML, escaped.
	 */
	private function preview_limits_html() {
		return '<p class="ab-note">' . esc_html__( 'What it does not cover: files under /wp-content/uploads/ stay reachable by their address unless a rule of the server closes that folder; a cache outside PHP (a host cache, a CDN) may still show pages until you purge it there; what a plugin answers before WordPress has read the request (payment callbacks such as the wc-api of WooCommerce, downloads such as ?download_file=) and the pingbacks of xmlrpc.php are not held back; the shared password identifies nobody, so it suits a staging site shown to a client, not confidential data.', 'alphabridge-mcp' ) . '</p>';
	}

	/**
	 * The requests WordPress serves without plugins: where the loader for
	 * them is missing while the protection is on, the file to create by hand.
	 *
	 * @return string HTML, escaped; '' while it is there.
	 */
	private function preview_loader_html() {
		if ( AB_MCP_Preview_Protection::loader_current() ) {
			return '';
		}
		return '<div class="notice notice-warning inline ab-preview__loader"><p class="ab-preview__loader-text">' . esc_html( $this->preview_loader_note() ) . '</p>'
			. '<details><summary>' . esc_html__( 'File content', 'alphabridge-mcp' ) . '</summary><textarea readonly rows="12" class="ab-preview__source" aria-label="' . esc_attr__( 'File content', 'alphabridge-mcp' ) . '">' . esc_textarea( AB_MCP_Preview_Protection::loader_source() ) . '</textarea></details></div>';
	}

	/**
	 * The section «Staging first» in the card «Staging» (AB_MCP_Staging_Gate):
	 * the setting with its three values, and, with it on, every connection
	 * with its state and the one button it takes: «Work without staging»
	 * and «Revoke» (require), «Ask again» (ask, for a connection that said
	 * «no more»). The abilities adapter has no connection; its callers are
	 * listed by account once the gate has answered one of their calls, with
	 * the same states and buttons. Plain forms
	 * (handle_staging_first(), handle_staging_connection()).
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_first_html() {
		$setting = AB_MCP_Staging_Gate::setting();
		$now     = time();
		$labels  = array(
			AB_MCP_Staging_Gate::OFF     => __( 'Off: nothing is asked.', 'alphabridge-mcp' ),
			AB_MCP_Staging_Gate::ASK     => __( 'Ask: the first change a connection makes here is paused once; the assistant offers staging, with the reason and the way, and goes ahead when the person says so. The question comes back after 7 days, then with the answers «remind me in a week» and «ask no more».', 'alphabridge-mcp' ),
			AB_MCP_Staging_Gate::REQUIRE => __( 'Require: every change here is refused until you release the connection below, for 24 hours or until you revoke it.', 'alphabridge-mcp' ),
		);

		$html  = '<div class="ab-staging ab-staging-first" id="' . esc_attr( AB_MCP_Staging_Gate::ANCHOR ) . '">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Staging first', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<p class="ab-note">' . esc_html__( 'While this site counts as the production site (no confirmed staging role, no pair), a change through an assistant is visible to visitors at once. Staging first has the assistant offer a staging site before the first change. It never holds back an undo, the password protection, the caches, comments or an order status.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-staging-first__form">';
		$html .= wp_nonce_field( 'ab_mcp_staging_first', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_first">';
		$html .= '<fieldset class="ab-staging-first__setting"><legend class="screen-reader-text">' . esc_html__( 'Staging first', 'alphabridge-mcp' ) . '</legend>';
		foreach ( $labels as $value => $label ) {
			$html .= '<p><label><input type="radio" name="staging_first" value="' . esc_attr( $value ) . '"' . checked( $setting, $value, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		$html .= '</fieldset>';
		$html .= '<p><button class="ab-btn">' . esc_html__( 'Save', 'alphabridge-mcp' ) . '</button></p>';
		$html .= '</form>';

		if ( AB_MCP_Staging_Gate::OFF !== $setting ) {
			$rows = '';
			foreach ( AB_MCP_Settings::applying_tokens() as $entry ) {
				if ( empty( $entry['hash'] ) ) {
					continue;
				}
				$rows .= $this->staging_connection_row( ! empty( $entry['label'] ) ? (string) $entry['label'] : '—', $entry, array( 'hash' => (string) $entry['hash'] ), $setting, $now );
			}
			foreach ( AB_MCP_Staging_Gate::user_states() as $id => $state ) {
				$user  = get_user_by( 'id', $id );
				$login = ( is_object( $user ) && isset( $user->user_login ) ) ? (string) $user->user_login : '#' . $id;
				/* translators: %s: user name of the account. */
				$rows .= $this->staging_connection_row( sprintf( __( 'WordPress abilities adapter, account %s', 'alphabridge-mcp' ), $login ), $state, array( 'account' => (string) $id ), $setting, $now );
			}
			if ( '' !== $rows ) {
				$html .= '<div class="ab-table-wrap"><table class="ab-table ab-staging-first__table"><thead><tr><th scope="col">' . esc_html__( 'Connection', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Staging first', 'alphabridge-mcp' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'alphabridge-mcp' ) . '</span></th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
			}
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * One row of the table under «Staging first»: the connection, its
	 * state and its button. The state comes from the gate's own decision
	 * for this connection (AB_MCP_Staging_Gate::would_hold_next(), the one
	 * the tool call and the server instructions follow): what its next
	 * writing call meets, and why. A site outside the gate (the confirmed
	 * staging site, or paired) says so for every connection; a release or
	 * a «no more» that stands all the same is shown with its button, so a
	 * person can take it back.
	 *
	 * @param string $label   Name of the connection.
	 * @param array  $state   AB_MCP_Staging_Gate::state(): the token entry, or the account's state.
	 * @param array  $id      The hidden field that names it: hash => …, or account => ….
	 * @param string $setting ASK or REQUIRE.
	 * @param int    $now     Current time.
	 * @return string HTML, escaped.
	 */
	private function staging_connection_row( $label, array $state, array $id, $setting, $now ) {
		$conn    = isset( $id['hash'] )
			? array(
				'kind' => 'token',
				'id'   => (string) $id['hash'],
			)
			: array(
				'kind' => 'user',
				'id'   => (string) ( isset( $id['account'] ) ? $id['account'] : 0 ),
			);
		$outcome = AB_MCP_Staging_Gate::would_hold_next( $now, $conn, $state );
		$never   = isset( $state[ AB_MCP_Staging_Gate::FIELD_NEVER ] ) && is_array( $state[ AB_MCP_Staging_Gate::FIELD_NEVER ] );
		$button  = '';
		$text    = '';
		if ( AB_MCP_Staging_Gate::RUNS === $outcome && AB_MCP_Staging_Gate::site_exempt( $setting ) ) {
			$text = __( 'Not held: this site is the confirmed staging site, or paired with one.', 'alphabridge-mcp' );
		}
		if ( AB_MCP_Staging_Gate::REQUIRE === $setting ) {
			if ( AB_MCP_Staging_Gate::REQUIRE === $outcome ) {
				$text   = __( 'Not released: every change is refused.', 'alphabridge-mcp' );
				$button = array( 'release', __( 'Work without staging (24 hours)', 'alphabridge-mcp' ) );
			} elseif ( AB_MCP_Staging_Gate::released( $state, $now ) ) {
				$by = isset( $state[ AB_MCP_Staging_Gate::FIELD_RELEASE_BY ]['user_login'] ) && '' !== $state[ AB_MCP_Staging_Gate::FIELD_RELEASE_BY ]['user_login'] ? $state[ AB_MCP_Staging_Gate::FIELD_RELEASE_BY ]['user_login'] : '#' . (int) ( isset( $state[ AB_MCP_Staging_Gate::FIELD_RELEASE_BY ]['user_id'] ) ? $state[ AB_MCP_Staging_Gate::FIELD_RELEASE_BY ]['user_id'] : 0 );
				/* translators: 1: date and time, 2: user name. */
				$text   = trim( $text . ' ' . sprintf( __( 'Released to work without staging until %1$s, by %2$s.', 'alphabridge-mcp' ), self::site_datetime( (int) $state[ AB_MCP_Staging_Gate::FIELD_RELEASE ] ), $by ) );
				$button = array( 'revoke', __( 'Revoke', 'alphabridge-mcp' ) );
			}
		} elseif ( AB_MCP_Staging_Gate::ASK === $outcome ) {
			$text = AB_MCP_Staging_Gate::asked_before( $state )
				? __( 'Asks again with the next change.', 'alphabridge-mcp' )
				: __( 'Asks with the first change.', 'alphabridge-mcp' );
		} elseif ( $never ) {
			/* translators: %s: date and time. */
			$text   = trim( $text . ' ' . sprintf( __( 'Asks no more, since %s.', 'alphabridge-mcp' ), self::site_datetime( (int) ( isset( $state[ AB_MCP_Staging_Gate::FIELD_NEVER ]['at'] ) ? $state[ AB_MCP_Staging_Gate::FIELD_NEVER ]['at'] : 0 ) ) ) );
			$button = array( 'ask_again', __( 'Ask again', 'alphabridge-mcp' ) );
		} elseif ( '' === $text ) {
			/* translators: 1: date and time of the answer, 2: date and time the question comes back. */
			$text = sprintf( __( 'Went ahead here on %1$s; asks again from %2$s.', 'alphabridge-mcp' ), self::site_datetime( (int) $state[ AB_MCP_Staging_Gate::FIELD_ACK ] ), self::site_datetime( (int) $state[ AB_MCP_Staging_Gate::FIELD_ACK ] + AB_MCP_Staging_Gate::ACK_DAYS * DAY_IN_SECONDS ) );
		}

		$html = '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( $text ) . '</td><td class="ab-actions">';
		if ( is_array( $button ) ) {
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$html .= wp_nonce_field( 'ab_mcp_staging_connection', '_wpnonce', true, false );
			$html .= '<input type="hidden" name="action" value="ab_mcp_staging_connection"><input type="hidden" name="do" value="' . esc_attr( $button[0] ) . '">';
			foreach ( $id as $key => $value ) {
				$html .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			}
			$html .= '<button class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html( $button[1] ) . '</button></form>';
		}
		return $html . '</td></tr>';
	}

	/**
	 * The form «Role of this site» in the card «Staging» (AB_MCP_Staging):
	 * the confirmed role with who and when, the suggestion from what the
	 * site shows (a hint, never proof), the address of the other site of
	 * the pair, and the host as detected or chosen. One plain form
	 * (handle_staging_record()).
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_record_html() {
		$record     = AB_MCP_Staging::record();
		$role       = null !== $record['role'] ? $record['role']['value'] : AB_MCP_Staging::ROLE_UNCONFIRMED;
		$suggestion = AB_MCP_Staging::suggestion();
		$detected   = AB_MCP_Staging::detect_host();
		$chosen     = null !== $record['host'] ? $record['host']['value'] : '';
		$labels     = self::staging_role_labels();

		$wp_home    = self::wp_home_text();

		$html  = '<div class="ab-staging" id="' . esc_attr( AB_MCP_Staging::ANCHOR ) . '">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Role of this site', 'alphabridge-mcp' ) . '</h3>';
		$html .= '<p class="ab-direct__status ab-staging-status">' . esc_html( $this->staging_status_text( $record ) ) . '</p>';
		// At the question of the role after a push the pair proves
		// (sentence 1): sentence 18 of the list before 20.12.2026, which the
		// new wording has no sentence for here (push-saetze-offen.md).
		if ( null === $record['role'] && AB_MCP_Settings::push_state() ) {
			$html .= '<p class="ab-note ab-staging-older">' . esc_html( self::older_copy_text() ) . '</p>';
		}
		if ( '' !== $wp_home ) {
			// Sentence 9, with the small technical line under it.
			$html .= '<p class="ab-note ab-staging-wp-home">' . esc_html( $wp_home ) . '<br><small class="ab-staging-wp-home__host">' . esc_html__( 'Technical detail: WP_HOME in wp-config.php differs from the Site Address in the database.', 'alphabridge-mcp' ) . '</small></p>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-staging__form">';
		$html .= wp_nonce_field( 'ab_mcp_staging', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging">';
		$html .= '<fieldset class="ab-staging__role"><legend class="screen-reader-text">' . esc_html__( 'Role of this site', 'alphabridge-mcp' ) . '</legend>';
		foreach ( array( AB_MCP_Staging::ROLE_UNCONFIRMED, AB_MCP_Staging::ROLE_PRODUCTION, AB_MCP_Staging::ROLE_STAGING ) as $value ) {
			$html .= '<label><input type="radio" name="staging_role" value="' . esc_attr( $value ) . '"' . checked( $role, $value, false ) . '> ' . esc_html( $labels[ $value ] ) . '</label> ';
		}
		$html .= '</fieldset>';
		$html .= '<p class="ab-note ab-staging__suggestion">' . esc_html( $this->staging_suggestion_text( $suggestion ) ) . '</p>';
		$html .= '<p class="ab-field"><label for="ab-staging-partner">' . esc_html__( 'Address of the other site', 'alphabridge-mcp' ) . '</label> ';
		$html .= '<input type="url" id="ab-staging-partner" name="partner_url" class="regular-text" value="' . esc_attr( null !== $record['pair'] ? $record['pair']['partner_url'] : '' ) . '" placeholder="https://"></p>';
		$html .= '<p class="ab-note">' . esc_html__( 'The staging site when this is the production site, the production site when this is the staging site. Empty: no pair.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p class="ab-field"><label for="ab-staging-host">' . esc_html__( 'Host', 'alphabridge-mcp' ) . '</label> ';
		$html .= '<select id="ab-staging-host" name="host" class="ab-select">';
		$auto  = '' !== $detected['host']
			/* translators: %s: name of the host, such as Kinsta. */
			? sprintf( __( 'As detected: %s', 'alphabridge-mcp' ), AB_MCP_Staging::HOSTS[ $detected['host'] ] )
			: __( 'As detected: nothing found', 'alphabridge-mcp' );
		$html .= '<option value=""' . selected( $chosen, '', false ) . '>' . esc_html( $auto ) . '</option>';
		$html .= '<option value="' . esc_attr( AB_MCP_Staging::HOST_UNKNOWN ) . '"' . selected( $chosen, AB_MCP_Staging::HOST_UNKNOWN, false ) . '>' . esc_html__( 'Not known', 'alphabridge-mcp' ) . '</option>';
		foreach ( AB_MCP_Staging::HOSTS as $key => $name ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $chosen, $key, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$html .= '</select></p>';
		$html .= '<p><button class="ab-btn">' . esc_html__( 'Save', 'alphabridge-mcp' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * The key that lets the production site take changes over from its
	 * staging site (Z8, decision 4), a part of the card «Staging» below the
	 * role: on the confirmed staging site its key with the fingerprint and
	 * the pairing code, or the button that makes it; on the confirmed
	 * production site paired with a staging site the anchor, confirmed or
	 * not, a prepared key with its fingerprint and the button that confirms
	 * it, and the two ways to prepare one (fetch over https, pairing code).
	 * A key becomes active here and only here (AB_MCP_Sync_Anchor::confirm()).
	 * Its texts are translated with the interface of the takeover (branch
	 * 13, text/z8).
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_trust_html() {
		$html = '<div class="ab-staging ab-staging-trust" id="' . esc_attr( self::STAGING_TRUST ) . '">';
		$role = AB_MCP_Staging::role();
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			$html .= $this->staging_key_html();
		} elseif ( AB_MCP_Staging::ROLE_PRODUCTION === $role && ! is_wp_error( AB_MCP_Sync_Anchor::partner() ) ) {
			$html .= $this->staging_code_html() . $this->staging_anchor_html( AB_MCP_Sync_Anchor::partner() );
		} else {
			$html .= $this->staging_code_html();
		}
		return $html . '</div>';
	}

	/**
	 * «Save and fetch» on a site that is no staging site (K5): the pairing
	 * code of the staging site, pasted here, pairs this site with it and
	 * confirms its key in one click (AB_MCP_Sync_Copy::save_code()); also
	 * without a role or a pair. The sentence above the button says that it
	 * pairs this site with the staging site the code names (H3 of the fix);
	 * where this site has a pair or a valid anchor, also that the code
	 * replaces them. The form carries the pair and the key it shows
	 * (AB_MCP_Sync_Copy::shown(), H4): where they changed by the click,
	 * nothing is saved.
	 *
	 * @param bool $titled False on the card that leads back to the copy (copy_lost_html()), which has a title of its own.
	 * @return string HTML, escaped.
	 */
	private function staging_code_html( $titled = true ) {
		$pair  = AB_MCP_Staging::record()['pair'];
		$html  = $titled ? '<h3 class="ab-setting__title">' . esc_html__( 'Key for taking changes over', 'alphabridge-mcp' ) . '</h3>' : '';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_staging_code', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_code"><input type="hidden" name="shown" value="' . esc_attr( class_exists( 'AB_MCP_Sync_Copy' ) ? AB_MCP_Sync_Copy::shown() : '' ) . '">';
		$html .= $titled ? '' : '<input type="hidden" name="card" value="1">';
		$html .= '<p class="ab-field"><label>' . esc_html__( 'Pairing code of the staging site', 'alphabridge-mcp' ) . ' <textarea name="pairing_code" class="large-text code" rows="3"></textarea></label></p>';
		$html .= '<p class="ab-note">' . esc_html__( 'Save and fetch pairs this site with the staging site the code names and fetches its state.', 'alphabridge-mcp' );
		if ( null !== $pair || null !== AB_MCP_Sync_Anchor::active() ) {
			/* translators: %s: address of the staging site this site is paired with. */
			$html .= ' ' . esc_html( sprintf( __( 'Save and fetch replaces the pair with the staging site %s, and a key confirmed for it, with the site and the key of the code; the old key is withdrawn only once fetching with the new one works.', 'alphabridge-mcp' ), null !== $pair ? $pair['partner_url'] : '' ) );
		}
		$html .= '</p><p><button class="ab-btn">' . esc_html__( 'Save and fetch', 'alphabridge-mcp' ) . '</button></p></form>';
		return $html;
	}

	/**
	 * That this staging site has no key yet, and the button that makes it
	 * (handle_staging_key()).
	 *
	 * @return string HTML, escaped.
	 */
	private static function make_key_html() {
		$html  = '<p class="ab-direct__status">' . esc_html__( 'This staging site has no key yet. The production site takes changes over only from a staging site whose key a person confirmed there.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_staging_key', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_key">';
		return $html . '<p><button class="ab-btn">' . esc_html__( 'Make the key', 'alphabridge-mcp' ) . '</button></p></form>';
	}

	/**
	 * The pairing code of this staging site, to copy for «Save and fetch» on
	 * its live site (K5).
	 *
	 * @param string $live Address of the live site.
	 * @return string HTML, escaped.
	 */
	private function pairing_code_html( $live ) {
		/* translators: %s: address of the live site. */
		return '<p class="ab-direct__status">' . esc_html( sprintf( __( 'Copy this code and paste it on the live site %s, on its page AlphaBridge → Staging, then click Save and fetch.', 'alphabridge-mcp' ), $live ) ) . '</p>' . $this->copy_field( (string) AB_MCP_Sync_Key::pairing_code(), __( 'Pairing code', 'alphabridge-mcp' ) );
	}

	/**
	 * The key of this staging site (staging_trust_html()); where it has a
	 * pair, its pairing code first (pairing_code_html()).
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_key_html() {
		$html   = '<h3 class="ab-setting__title">' . esc_html__( 'Key of this staging site', 'alphabridge-mcp' ) . '</h3>';
		$answer = AB_MCP_Sync_Key::answer();
		if ( null === $answer ) {
			return $html . self::make_key_html();
		}
		$pair   = AB_MCP_Staging::record()['pair'];
		$html  .= null !== $pair ? $this->pairing_code_html( $pair['partner_url'] ) : '';
		/* translators: %s: the fingerprint of the key, as code. */
		$html .= '<p class="ab-direct__status">' . sprintf( esc_html__( 'Fingerprint: %s', 'alphabridge-mcp' ), '<code class="ab-staging-trust__fingerprint">' . esc_html( $answer['fingerprint'] ) . '</code>' ) . '</p>';
		$html .= '<p class="ab-note">' . esc_html__( 'On the production site, paste the pairing code below on its page AlphaBridge → Staging and click Save and fetch; or fetch this key there over https, compare the fingerprint it shows with this one, and confirm it.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p class="ab-field"><label>' . esc_html__( 'Pairing code', 'alphabridge-mcp' ) . ' <textarea class="large-text code ab-staging-trust__code" rows="3" readonly>' . esc_textarea( (string) AB_MCP_Sync_Key::pairing_code() ) . '</textarea></label></p>';
		$html .= '<p class="ab-note ab-staging-trust__renew">' . esc_html__( 'Renew the key where the production site no longer accepts this one (it was replaced or revoked there, for instance when the pair was removed), or where it may be known to others. The role of this site stays. Packages and fetch addresses of this key are given out no more at once; the production site reads new packages of this site once a person has confirmed the new key there, with its new pairing code or by fetching it. Copies of packages delivered before stay readable there for up to 24 hours while this key is confirmed there; confirming the new key, or removing the pair there, ends that.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_staging_key_renew', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_key_renew">';
		$html .= '<p><button class="ab-btn ab-btn--ghost">' . esc_html__( 'Renew the key', 'alphabridge-mcp' ) . '</button></p></form>';
		return $html . $this->staging_pickup_html();
	}

	/**
	 * What the production site does here, with the one switch that holds all
	 * of it (staging_key_html()): it fetches, and it shares this copy and
	 * uses its restore points (AB_MCP_Sync_Order::board()); empty where it
	 * has nothing to fetch from.
	 *
	 * @return string HTML, escaped.
	 */
	private function staging_pickup_html() {
		$permit = class_exists( 'AB_MCP_Sync_Order' ) ? AB_MCP_Sync_Order::permit() : null;
		if ( null === $permit ) {
			return '';
		}
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_staging_pickup', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_pickup">';
		if ( $permit['off'] ) {
			/* translators: %s: address of the live site. */
			$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( 'Fetching is switched off: the live site %s fetches nothing from here. Switch fetching on to let it fetch again.', 'alphabridge-mcp' ), $permit['live'] ) ) . '</p>';
			$html .= '<input type="hidden" name="pickup" value="allow">';
			$html .= '<p><button class="ab-btn">' . esc_html__( 'Switch fetching on', 'alphabridge-mcp' ) . '</button></p></form>';
			return $html;
		}
		/* translators: %s: address of the live site. */
		$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( 'The live site %s fetches changes from here, shares this copy and uses its restore points. Switch fetching off if it should not.', 'alphabridge-mcp' ), $permit['live'] ) ) . '</p>';
		$html .= '<input type="hidden" name="pickup" value="forbid">';
		$html .= '<p><button class="ab-btn ab-btn--ghost">' . esc_html__( 'Switch fetching off', 'alphabridge-mcp' ) . '</button></p></form>';
		return $html;
	}

	/**
	 * The top of the page «Staging» on the production site: the card «Your
	 * staging copy is ready» with «Put this state live» (copy_ready_html())
	 * and where the copy stands (place_html()); without a confirmed key of
	 * the staging site the clicks the person can take back
	 * (undo_alone_html()) and where the site stands. The form of the fetching
	 * (T5) stands under «More settings» since P (transfer_fetch_html()).
	 *
	 * @param array $transfer AB_MCP_Transfer::view() of the page; the answer of a step of «Put this state live» leaves it for the card.
	 * @return string HTML, escaped.
	 */
	private function transfer_pickup_html( array &$transfer ) {
		$print = class_exists( 'AB_MCP_Sync_Pickup' ) && class_exists( 'AB_MCP_Sync_Anchor' ) ? AB_MCP_Sync_Anchor::pair_print() : null;
		if ( null === $print ) {
			// Without a confirmed key: where the site stands, with its one
			// next step (part K4a of «Einrichtung»).
			$lage = self::place_lage();
			return $this->undo_alone_html( $transfer ) . ( null === $lage ? '' : $this->place_html( $lage ) );
		}
		// Right after the report of a copy the live site says what the copy
		// says (M1), with the button of a new copy that replaces it (M7),
		// above the button that fetches; else where its copy stands, and with
		// nothing under way the button of a new copy that replaces this
		// staging site once it reports (B9 of the fix).
		$lage = class_exists( 'AB_MCP_Sync_Copy' ) && class_exists( 'AB_MCP_Sync_Order' ) ? AB_MCP_Sync_Copy::state() : null;
		$pair = AB_MCP_Staging::record()['pair'];
		if ( null !== $lage && 'none' === $lage['state'] && null !== $pair ) {
			$lage['state']   = 'replace';
			$lage['address'] = $pair['partner_url'];
		}
		$put = self::put_outcome( $transfer );
		if ( null !== $put ) {
			// Where only the small card says the end of an «Undo», once, no
			// fetching begins by itself on this page (transfer_fetch_html());
			// nor where the server ended the check of the copy twice, as it
			// would go on into the same end.
			if ( is_array( $transfer['put'] ?? null ) ) {
				$transfer['put']['ended'] = 'ab_mcp_put_live_check_ended' === ( $put['code'] ?? '' ) || ( ! self::whole_card( $transfer, (string) $put['text'] ) && AB_MCP_Transfer_View::put_ended( $transfer ) );
			}
		}
		return $this->copy_ready_html( $transfer, $pair, null === $put ? '' : (string) $put['text'], null === $put || ! empty( $put['ok'] ), null !== $put ) . ( null !== $lage && 'none' !== $lage['state'] ? $this->place_html( $lage ) : '' );
	}

	/**
	 * The answer of a step of «Put this state live» or of its «Undo», which
	 * stands in the card (P, E) and not in the section «Takeover»; null for
	 * none.
	 *
	 * @param array $transfer AB_MCP_Transfer::view() of the page; the answer is taken from it.
	 * @return array|null
	 */
	private static function put_outcome( array &$transfer ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; no state is changed.
		$put = isset( $_GET['ab_notice'] ) && 'put_live' === sanitize_key( wp_unslash( $_GET['ab_notice'] ) ) && is_array( $transfer['outcome'] ?? null ) ? $transfer['outcome'] : null;
		if ( null !== $put ) {
			$transfer['outcome'] = null;
			if ( is_array( $transfer['put'] ?? null ) ) {
				$transfer['put']['cause'] = (string) ( $put['cause'] ?? '' );
			}
		}
		return $put;
	}

	/**
	 * The card with the lines of the clicks the person can take back, or whose
	 * «Undo» goes on, while this live site is connected to no staging copy
	 * (alone of AB_MCP_Transfer::view()), with the answer of the last step; ''
	 * for none.
	 *
	 * @param array $transfer AB_MCP_Transfer::view() of the page.
	 * @return string HTML, escaped.
	 */
	private function undo_alone_html( array &$transfer ) {
		if ( '' === (string) ( $transfer['alone'] ?? '' ) ) {
			return '';
		}
		$put  = self::put_outcome( $transfer );
		$undo = AB_MCP_Transfer_View::put_undo_html( $transfer, null === $put || ! empty( $put['ok'] ), null !== $put, null === $put ? '' : (string) $put['text'] );
		return '' === $undo ? '' : '<section class="ab-card ab-ready" id="ab-ready-title">' . $undo . '</section>';
	}

	/**
	 * The form of the fetching (T5), under «More settings» with the section
	 * «Takeover» (P, F2 A); '' without a confirmed key.
	 *
	 * @param array $transfer AB_MCP_Transfer::view() of the page; its outcome may be taken.
	 * @return string HTML, escaped.
	 */
	private function transfer_fetch_html( array &$transfer ) {
		$print = class_exists( 'AB_MCP_Sync_Pickup' ) && class_exists( 'AB_MCP_Sync_Anchor' ) ? AB_MCP_Sync_Anchor::pair_print() : null;
		if ( null === $print ) {
			return '';
		}
		$pickup = $transfer['entrance']['pickup'] ?? AB_MCP_Sync_Pickup::state();
		return AB_MCP_Transfer_View::pickup_html( $pickup, $transfer, AB_MCP_Sync_Pickup::footprint(), AB_MCP_Transfer_View::auto_key( 'pickup|' . $print ) );
	}

	/**
	 * «Your staging copy is ready» (O1; B3 after Codex), on the live site
	 * in the state ready, the same for every administrator: the key of its
	 * copy is confirmed (the section «Takeover» reads anchored), the latest
	 * report of that copy is complete (report done) and the fetch of the
	 * pair is done with all its steps (pair_fetched(); A5 and the Stoppfall
	 * of Codex at the end of O1). While «Continue fetching» is still
	 * needed, after a step that failed, and where nobody fetched, the
	 * sentences of fetching and replacing say where it stands; they stay
	 * below this card after it too. The address of the copy, and «Open the
	 * copy» in a new tab (opening it without signing in again comes with
	 * the branch E); the card «Show the copy to someone» stands below on
	 * this page (copy_share_html()). Beside «Open the copy» «Put
	 * this state live» (P, E; AB_MCP_Transfer_View::put_html()), also while
	 * its click fetches (then the fetch of the pair is not done),
	 * with the answer of its last step (B6; also one that names a button of
	 * «More settings», then with the way there, P2-B1) and while that of another
	 * person goes on; under it, only where the button stands
	 * (AB_MCP_Transfer_View::put_button()), what goes live with this
	 * button and, where Pro is offered, what the AI puts live with Pro (F3
	 * of Prüfstelle 2) and «Get Pro».
	 *
	 * In any other state the card says nothing of the copy and holds only the
	 * line of the click with its «Undo», where the person has one to click or
	 * one that goes on (AB_MCP_Transfer_View::put_undo_html()): a report holds
	 * a day, a backup longer. So it is while the copy is not connected any
	 * more, then with the answer of the last step.
	 *
	 * @param array      $transfer AB_MCP_Transfer::view() of the page.
	 * @param array|null $pair     The pair of this site (AB_MCP_Staging::record()).
	 * @param string     $said     The answer of the last step of «Put this state live», '' for none.
	 * @param bool       $ok       Whether that step went through.
	 * @param bool       $stepped  Whether a step of the card opened the page.
	 * @return string HTML, escaped.
	 */
	private function copy_ready_html( array $transfer, $pair, $said = '', $ok = true, $stepped = false ) {
		if ( empty( $transfer['anchored'] ) || ! is_array( $pair ) ) {
			return '';
		}
		if ( ! self::whole_card( $transfer, $said ) ) {
			$undo = AB_MCP_Transfer_View::put_undo_html( $transfer, $ok, $stepped, $said );
			return '' === $undo ? '' : '<section class="ab-card ab-ready" id="ab-ready-title">' . $undo . '</section>';
		}
		$address = (string) $pair['partner_url'];
		$html    = '<section class="ab-card ab-ready" aria-labelledby="ab-ready-title">';
		$html   .= '<p class="ab-ready__head"><span class="ab-ready__tick" aria-hidden="true">✓</span><span><span class="ab-ready__title" id="ab-ready-title">' . esc_html__( 'Your staging copy is ready', 'alphabridge-mcp' ) . '</span><small class="ab-ready__address">' . esc_html( $address ) . '</small></span></p>';
		$html   .= '<div class="ab-ready__go"><a class="ab-btn ab-btn--big" href="' . esc_url( $address ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the copy', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a>' . AB_MCP_Transfer_View::put_html( $transfer, $said, $ok ) . '</div>';
		$html   .= '<p class="ab-ready__small">' . esc_html__( 'Look at it and let your AI work there.', 'alphabridge-mcp' ) . '</p>';
		if ( AB_MCP_Transfer_View::put_button( $transfer ) ) {
			// What the button puts live; under it the small card about Pro,
			// which says nothing where Pro already runs (decision B). Only
			// with the button: without it (the question stands, or another
			// person puts live) neither (Codex B at the end of P).
			// With an entrance the click brings what Pro lists too.
			$html .= '<p class="ab-ready__small">' . ( null === AB_MCP_Put_Live::admitted() ? esc_html__( 'This button puts pages, posts and media live.', 'alphabridge-mcp' ) : esc_html__( 'This button puts pages, posts, media, design, plugins and settings live. You see what goes live before you confirm.', 'alphabridge-mcp' ) ) . '</p>';
			$html .= self::pro_hint_html( __( 'With Pro, menus, design, plugins and settings go live too.', 'alphabridge-mcp' ) );
			$html .= '<p class="ab-ready__small">' . esc_html( AB_MCP_Transfer_View::own_text() ) . '</p>';
		}
		return $html . '</section>';
	}

	/**
	 * Whether the card stands whole (copy_ready_html()): the copy is ready, or
	 * a click of «Put this state live» holds it (one that goes on or stopped,
	 * or its question, not one that rests; that of another person; the answer
	 * of the last step). While the copy is not connected any more
	 * (AB_MCP_Sync_Pickup::lost()) nothing new goes live from it: then only
	 * for a click half way through (take), which comes to its end.
	 *
	 * @param array  $transfer AB_MCP_Transfer::view() of the page.
	 * @param string $said     The answer of the last step, '' for none.
	 * @return bool
	 */
	private static function whole_card( array $transfer, $said ) {
		$report = $transfer['report'] ?? null;
		$put    = is_array( $transfer['put'] ?? null ) ? $transfer['put'] : null;
		$phase  = (string) ( $put['click']['phase'] ?? '' );
		if ( 'take' !== $phase && '' !== AB_MCP_Sync_Pickup::lost() ) {
			return false;
		}
		if ( null !== $put && ( $put['other'] || in_array( $phase, array( 'check', 'take' ), true ) || ( 'confirm' === $phase && ! $put['click']['rests'] ) || '' !== AB_MCP_Put_Live::plain( $said ) ) ) {
			return true;
		}
		return is_array( $report ) && ! empty( $report['done'] ) && self::pair_fetched();
	}

	/**
	 * Whether the fetch of this pair is done (O1, the Stoppfall after Codex
	 * at the end of the branch): true only where the one fetch this site
	 * keeps (AB_MCP_Sync_Pickup::OPTION, of whichever administrator ran it)
	 * belongs to the pair as it is and stands at done without a code, so
	 * every administrator reads the same answer. Reads only.
	 *
	 * @return bool
	 */
	private static function pair_fetched() {
		$print = AB_MCP_Sync_Anchor::pair_print();
		$state = get_option( AB_MCP_Sync_Pickup::OPTION, null );
		return null !== $print && is_array( $state ) && hash_equals( $print, (string) ( $state['pair'] ?? '' ) ) && 'done' === ( $state['stage'] ?? '' ) && '' === (string) ( $state['code'] ?? '' );
	}

	/**
	 * Where a site without a confirmed key of its staging site stands, for
	 * the place of the button (part K4a): on the staging site copy_no_key
	 * where its own key is missing (AB_MCP_Sync_Key::missing(); its live
	 * site sends the person here to look), staging_copy
	 * for the first day after the report of a copy wrote its pair (M1; the
	 * staging site does not learn when its live site fetched), and
	 * copy_new_key where its key is younger than that pair, as the report
	 * stores the key first (AB_MCP_Sync_Copy::take()): a person made it here
	 * since, and the live site needs its pairing code; else nothing
	 * (its key and the way to it stand under «Key of this staging site»);
	 * elsewhere AB_MCP_Sync_Copy::state(), where that reads none or
	 * connected and a pair stands the state of the key of that pair:
	 * no_https, key_prepared, no_key. Null where nothing is to be said.
	 *
	 * @return array{state:string,until:int,address:string,at:int}|null
	 */
	private static function place_lage() {
		if ( ! class_exists( 'AB_MCP_Sync_Copy' ) || ! class_exists( 'AB_MCP_Sync_Order' ) ) {
			return null;
		}
		$record = AB_MCP_Staging::record();
		$pair   = $record['pair'];
		if ( null !== $record['role'] && AB_MCP_Staging::ROLE_STAGING === $record['role']['value'] ) {
			if ( AB_MCP_Sync_Key::missing() ) {
				return array(
					'state'   => 'copy_no_key',
					'until'   => 0,
					'address' => '',
					'at'      => 0,
				);
			}
			if ( null === $pair || AB_MCP_Staging::SOURCE_COPY !== $pair['source'] || $pair['at'] < time() - DAY_IN_SECONDS ) {
				return null;
			}
			$key = AB_MCP_Sync_Key::current();
			return array(
				'state'   => null !== $key && $key['created'] > $pair['at'] ? 'copy_new_key' : 'staging_copy',
				'until'   => 0,
				'address' => $pair['partner_url'],
				'at'      => 0,
			);
		}
		$lage = AB_MCP_Sync_Copy::state();
		if ( null === $pair || ! in_array( $lage['state'], array( 'none', 'connected' ), true ) ) {
			return $lage;
		}
		$state = 0 !== strpos( $pair['partner_url'], 'https://' ) ? 'no_https' : ( null !== AB_MCP_Sync_Anchor::prepared() ? 'key_prepared' : 'no_key' );
		return array(
			'state'   => $state,
			'until'   => 0,
			'address' => $pair['partner_url'],
			'at'      => 0,
		);
	}

	/**
	 * What the person does beside «Make a staging copy» where this site has
	 * no protected store (AB_MCP_Transfer::store_way()). Every other reason
	 * keeps its own sentence (AB_MCP_Protected_Store::message()).
	 *
	 * @param array $store AB_MCP_Protected_Store::proof(), not available.
	 * @return string Plain text.
	 */
	private static function store_way( array $store ) {
		return AB_MCP_Transfer::store_way( $store, false ) ?? (string) ( $store['message'] ?? '' );
	}

	/**
	 * The place of the button, per state of place_lage() (part K4a): one
	 * sentence and its way. The button «Make a staging copy» only where it is
	 * a step of a live site (none, expired; beside a staging site that
	 * stands, connected, replace and a pair without a confirmed key, whose
	 * sentence then says that a new copy replaces it once it reports, B9 and
	 * M7 of the fix); a copy never shows it (M3). Connected says neutrally
	 * that the copy reported, not that it keeps the key (4 of Beh-3). While
	 * this person's click still notes the state of this site (taking,
	 * stopped), the place says not to copy yet and carries «Go on»; taking
	 * goes on by itself. Other ways: the form of role and address, or the key
	 * of the pair. A staging copy whose key is missing, or was made anew, has
	 * here what stands under «Key of this staging site» then
	 * (make_key_html(), pairing_code_html()).
	 *
	 * @param array $lage What place_lage() gave.
	 * @return string HTML, escaped.
	 */
	private function place_html( array $lage ) {
		if ( 'copy_no_key' === $lage['state'] ) {
			return '<section class="ab-card ab-staging-place" id="ab-staging-place">' . self::make_key_html() . '</section>';
		}
		$address = $lage['address'];
		$until   = wp_date( 'Y-m-d H:i', (int) $lage['until'] );
		$button  = false;
		$look    = '';
		$link    = '#' . AB_MCP_Staging::ANCHOR;
		switch ( $lage['state'] ) {
			case 'none':
				$text   = __( 'Make a staging copy here first, then make the copy with the staging function of your host or with a staging plugin within 24 hours: it connects by itself as soon as it runs at its new address.', 'alphabridge-mcp' );
				$button = true;
				break;
			case 'taking':
				/* translators: %s: a number of items. */
				$text = sprintf( __( 'Do not make the copy yet. AlphaBridge first notes what this site looks like now (%s items so far), so that your changes on the copy can go live later. This page goes on by itself.', 'alphabridge-mcp' ), (string) (int) $lage['objects'] );
				$link = '';
				break;
			case 'stopped':
				$text = __( 'Do not make the copy yet: AlphaBridge has not finished noting what this site looks like now. Click Go on, and it continues where it stopped.', 'alphabridge-mcp' );
				$link = '';
				break;
			case 'waiting':
				/* translators: %s: date and time. */
				$text = sprintf( __( 'Ready until %s. Make the copy now with the staging function of your host or with a staging plugin: it connects by itself as soon as it runs at its new address.', 'alphabridge-mcp' ), $until );
				/* translators: %s: date and time. */
				$look = sprintf( __( 'The copy has not reported yet (ready until %s). Once the copy runs at its new address, use Check again, and fetching begins by itself.', 'alphabridge-mcp' ), $until );
				break;
			case 'expired':
				$text   = __( 'No copy reported in time: the copy connects by itself only within 24 hours after the click. Make a staging copy again, then make the copy.', 'alphabridge-mcp' );
				$button = true;
				break;
			case 'connected':
				/* translators: %s: address of the staging copy. */
				$text   = sprintf( __( 'The copy %s reported and its key is confirmed here; that the copy keeps it is not confirmed yet. Fetch its state now, so pages are paired while both sites are still the same.', 'alphabridge-mcp' ), $address ) . ' ' . self::replace_text( $address );
				$button = true;
				break;
			case 'replace':
				$text   = self::replace_text( $address );
				$button = true;
				break;
			case 'copy_connecting':
				$text = AB_MCP_Sync_Copy::line( $lage );
				$link = '';
				break;
			case 'copy_used':
			case 'copy_expired':
			case 'copy_trying':
			case 'copy_address':
			case 'same_db':
				$text = AB_MCP_Sync_Copy::line( $lage );
				break;
			case 'no_key':
				/* translators: %s: address of the staging site. */
				$text   = sprintf( __( 'The staging site %s is paired with this site, but its key is not confirmed here yet: copy the pairing code from its page AlphaBridge → Staging, paste it under Other ways and click Save and fetch.', 'alphabridge-mcp' ), $address ) . ' ' . self::replace_text( $address );
				$button = true;
				break;
			case 'key_prepared':
				/* translators: %s: address of the staging site. */
				$text   = sprintf( __( 'The key of the staging site %s is prepared, not confirmed: compare its fingerprint under Other ways and confirm it.', 'alphabridge-mcp' ), $address ) . ' ' . self::replace_text( $address );
				$button = true;
				break;
			case 'no_https':
				/* translators: %s: address of the staging site. */
				$text   = sprintf( __( 'Fetching works only over https, and the address of the staging site %s is not an https:// address: switch on https for the staging site in the settings of its hosting, then copy its new pairing code from its page AlphaBridge → Staging, paste it under Other ways and click Save and fetch.', 'alphabridge-mcp' ), $address ) . ' ' . self::replace_text( $address );
				$button = true;
				break;
			case 'copy_new_key':
			case 'staging_copy':
				/* translators: %s: address of the live site. */
				$text = sprintf( __( 'This copy is connected to %s. Open the Staging page there now, so pages are paired while both sites are still the same.', 'alphabridge-mcp' ), $address );
				$link = AB_MCP_Guidance::page_of_other_site( $address, 'staging', '', true );
				break;
			default: // unread.
				$text = __( 'Where the staging copy stands could not be read: the database did not answer. Open this page again in a minute. If it stays so, the database of this site does not answer at the moment; try again later.', 'alphabridge-mcp' );
		}
		$html = '<section class="ab-card ab-staging-place" id="ab-staging-place">';
		if ( $button ) {
			// Where the button stands: the card «Make a staging copy» (O1),
			// above the sentence of the state as it was.
			$html .= '<h2 class="ab-card__title">' . esc_html__( 'Make a staging copy', 'alphabridge-mcp' ) . '</h2>';
			$html .= '<p class="ab-place__lead">' . esc_html__( 'A private twin of this site. Your AI works there. Nothing changes here until you say so.', 'alphabridge-mcp' ) . '</p>';
		}
		$html .= 'copy_new_key' === $lage['state'] ? $this->pairing_code_html( $address ) : '<p class="ab-direct__status">' . esc_html( $text ) . '</p>';
		if ( '' !== $look ) {
			// While the live site waits for its copy the page looks again by
			// itself with the look of free#190 (admin.js look(): 1, 6, 21, 36
			// and 51 minutes after opening); once the copy reported, that look
			// shows the form that fetches as the page opens. The form only
			// carries the mark for the script (no field, button or nonce:
			// nothing it could send); the sentence with «Check again», a link
			// on this page, stands after the five times (part K4b). The key
			// follows the end, so a new click counts anew.
			$html .= '<form data-ab-auto-key="' . esc_attr( AB_MCP_Transfer_View::auto_key( 'place|' . (int) $lage['until'] ) ) . '" data-ab-auto-look="0"><p class="ab-note" data-ab-auto-hide>' . esc_html( $look ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=' . AB_MCP_Guidance::PAGES['staging'] ) ) . '">' . esc_html__( 'Check again', 'alphabridge-mcp' ) . '</a></p></form>';
		}
		if ( isset( $lage['objects'] ) ) {
			$html .= AB_MCP_Transfer_View::start_html( $lage );
		}
		if ( $button ) {
			// Before the copy is made: without the protected store nothing of
			// it can be fetched, and this site notes no state for it.
			$store = class_exists( 'AB_MCP_Protected_Store' ) ? AB_MCP_Protected_Store::proof() : array( 'available' => true );
			$html .= $store['available'] ? '' : '<p class="ab-note ab-place__store">' . esc_html( self::store_way( $store ) ) . '</p>';
			$html .= self::copy_form_html();
		}
		if ( in_array( $lage['state'], array( 'copy_new_key', 'staging_copy' ), true ) ) {
			$html .= '<p>' . $this->ext_button( $link, __( 'Open the Staging page of the live site', 'alphabridge-mcp' ) ) . '</p>';
		} elseif ( '' !== $link ) {
			// Beside the button, Other ways jumps to «Save and fetch» (K5).
			$html .= '<p class="ab-note"><a href="' . esc_attr( $button ? '#' . self::STAGING_TRUST : $link ) . '">' . esc_html__( 'Other ways', 'alphabridge-mcp' ) . '</a></p>';
		}
		return $html . '</section>';
	}

	/**
	 * The form of «Make a staging copy» (H3 of O1): the one box before the
	 * button, in the wording of AB_MCP_Site_Mode::copy_checkbox_text() (the
	 * Terms of Use only without a paid licence), the lines about statutory
	 * rights and the backup and the link to the terms under it, then the big
	 * button. The form carries the version and the hash of the wording it
	 * shows, so handle_staging_copy() records exactly that. The browser asks
	 * for the box before it sends (required); admin.js keeps the button
	 * locked until it is ticked. «Other ways» beside it asks for no box.
	 *
	 * @return string HTML, escaped.
	 */
	private static function copy_form_html() {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-place__form">' . wp_nonce_field( 'ab_mcp_staging_copy', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_staging_copy">';
		$html .= '<input type="hidden" name="notice_version" value="' . esc_attr( AB_MCP_Site_Mode::NOTICE_VERSION ) . '">';
		$html .= '<input type="hidden" name="notice_hash" value="' . esc_attr( AB_MCP_Site_Mode::copy_notice_hash() ) . '">';
		$html .= '<div class="ab-place__agree">';
		$html .= '<label class="ab-mode__confirm"><input type="checkbox" class="ab-place__consent" name="copy_consent" value="1" required><span>' . esc_html( AB_MCP_Site_Mode::copy_checkbox_text() ) . '</span></label>';
		foreach ( AB_MCP_Site_Mode::notice_lines() as $line ) {
			$html .= '<p class="ab-mode__rights">' . esc_html( $line ) . '</p>';
		}
		$html .= '<p class="ab-mode__terms-link"><a href="' . esc_url( AB_MCP_Site_Mode::terms_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the Terms of Use', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
		$html .= '</div>';
		return $html . '<p><button class="ab-btn ab-btn--big ab-place__go">' . esc_html__( 'Make a staging copy', 'alphabridge-mcp' ) . '</button></p></form>';
	}

	/**
	 * The sentence beside the button where a staging site stands (B9 of the
	 * fix): a new copy replaces it once it reports, not before.
	 *
	 * @param string $address The staging site that stands.
	 * @return string
	 */
	private static function replace_text( $address ) {
		/* translators: %1$s: address of the staging site. */
		return sprintf( __( 'Make a staging copy to replace the staging site %1$s: the new copy takes its place as soon as it reports; until then %1$s stays paired with this site.', 'alphabridge-mcp' ), $address );
	}

	/**
	 * The next step after «Save» of role and address (part K4a): the title
	 * of the next item of the checklist, or what to do now that the way is
	 * in place (AB_MCP_Staging::next_item(), as the card shows it).
	 *
	 * @return string Plain text, with a space before it.
	 */
	private static function saved_next() {
		$report = AB_MCP_Staging::report( false );
		$next   = AB_MCP_Staging::next_item( $report['checklist'] );
		if ( null === $next['item'] ) {
			return ' ' . $report['next_step'];
		}
		/* translators: %s: title of the next item of the checklist, such as Pair set. */
		return ' ' . sprintf( __( 'Next step: %s, marked in the checklist below.', 'alphabridge-mcp' ), $next['item']['title'] );
	}

	/**
	 * The anchor of the key of the staging site on this production site
	 * (staging_trust_html()).
	 *
	 * @param string $partner Address of the staging site.
	 * @return string HTML, escaped.
	 */
	private function staging_anchor_html( $partner ) {
		$post     = esc_url( admin_url( 'admin-post.php' ) );
		$form     = '<form method="post" action="' . $post . '">' . wp_nonce_field( 'ab_mcp_staging_anchor', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_staging_anchor">';
		$active   = AB_MCP_Sync_Anchor::active();
		$prepared = AB_MCP_Sync_Anchor::prepared();

		// The way of before, folded under «Other ways» once a key is
		// confirmed (part K4a); open while it is the next step.
		$html  = '<details class="ab-staging-other-ways"' . ( null === $active ? ' open' : '' ) . '><summary>' . esc_html__( 'Other ways', 'alphabridge-mcp' ) . '</summary>';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Key of the staging site', 'alphabridge-mcp' ) . '</h3>';
		if ( null !== $active ) {
			$who   = get_user_by( 'id', $active['user_id'] );
			/* translators: 1: login of the person, 2: date and time, 3: address of the staging site, 4: the fingerprint of the key, as code. */
			$html .= '<p class="ab-direct__status">' . sprintf( esc_html__( 'Confirmed by %1$s on %2$s: the key of the staging site %3$s with the fingerprint %4$s. This site reads the packages signed with it.', 'alphabridge-mcp' ), esc_html( is_object( $who ) && isset( $who->user_login ) ? (string) $who->user_login : '#' . $active['user_id'] ), esc_html( wp_date( 'Y-m-d H:i', $active['at'] ) ), esc_html( $partner ), '<code class="ab-staging-trust__fingerprint">' . esc_html( $active['fingerprint'] ) . '</code>' ) . '</p>';
		} else {
			/* translators: %s: address of the staging site. */
			$html .= '<p class="ab-direct__status">' . esc_html( sprintf( __( 'No key of the staging site %s is confirmed here yet, so this site takes nothing over from it.', 'alphabridge-mcp' ), $partner ) ) . '</p>';
		}
		if ( null !== $prepared ) {
			$code  = '<code class="ab-staging-trust__fingerprint">' . esc_html( $prepared['fingerprint'] ) . '</code>';
			$at    = esc_html( wp_date( 'Y-m-d H:i', $prepared['at'] ) );
			$html .= '<p class="ab-direct__status">' . ( 'route' === $prepared['via']
				/* translators: 1: date and time, 2: the fingerprint of the key, as code. */
				? sprintf( esc_html__( 'Fetched on %1$s, not confirmed: the key with the fingerprint %2$s. Compare it with the fingerprint the staging site shows on its page AlphaBridge → Staging, and confirm it only if the two are the same.', 'alphabridge-mcp' ), $at, $code )
				/* translators: 1: date and time, 2: the fingerprint of the key, as code. */
				: sprintf( esc_html__( 'Entered on %1$s, not confirmed: the key with the fingerprint %2$s. Compare it with the fingerprint the staging site shows on its page AlphaBridge → Staging, and confirm it only if the two are the same.', 'alphabridge-mcp' ), $at, $code ) ) . '</p>';
			$html .= $form . '<input type="hidden" name="do" value="confirm"><input type="hidden" name="fingerprint" value="' . esc_attr( $prepared['fingerprint'] ) . '">';
			$html .= '<p><button class="ab-btn">' . esc_html__( 'Confirm the key', 'alphabridge-mcp' ) . '</button></p></form>';
		}
		if ( 0 === strpos( $partner, 'https://' ) ) {
			$html .= $form . '<input type="hidden" name="do" value="fetch">';
			$html .= '<p><button class="ab-btn ab-btn--ghost">' . esc_html__( 'Fetch the key from the staging site', 'alphabridge-mcp' ) . '</button></p></form>';
		} else {
			$html .= '<p class="ab-note">' . esc_html__( 'The address of the staging site is not an https:// address, so its key is not fetched from here: enter its pairing code.', 'alphabridge-mcp' ) . '</p>';
		}
		// The pairing code goes to «Save and fetch» above (K5); do=code of
		// handle_staging_anchor() stays, without a field.
		$html .= '<p class="ab-note">' . esc_html__( 'A fetched key is only prepared: this site reads nothing signed with it until a person confirms it here. A pairing code saved with Save and fetch confirms its key at once.', 'alphabridge-mcp' ) . '</p>';
		return $html . '</details>';
	}

	/**
	 * The suggestion for the role, from what the site shows: a hint, never
	 * proof.
	 *
	 * @param array $suggestion AB_MCP_Staging::suggestion().
	 * @return string Unescaped text.
	 */
	private function staging_suggestion_text( array $suggestion ) {
		if ( array() !== $suggestion['hints'] ) {
			/* translators: %s: what the site shows, one or more sentences. */
			return sprintf( __( 'Suggestion: staging site. %s', 'alphabridge-mcp' ), implode( ' ', array_column( $suggestion['hints'], 'finding' ) ) ) . ' ' . __( 'A suggestion is a hint, not proof.', 'alphabridge-mcp' );
		}
		return __( 'Suggestion: production site; nothing on this site points to a staging site.', 'alphabridge-mcp' );
	}

	/**
	 * The names of the roles on the settings page.
	 *
	 * @return array<string,string>
	 */
	private static function staging_role_labels() {
		return array(
			AB_MCP_Staging::ROLE_UNCONFIRMED => __( 'Not confirmed (counts as the production site)', 'alphabridge-mcp' ),
			AB_MCP_Staging::ROLE_PRODUCTION  => __( 'Production site', 'alphabridge-mcp' ),
			AB_MCP_Staging::ROLE_STAGING     => __( 'Staging site', 'alphabridge-mcp' ),
		);
	}

	/**
	 * Sentence 18 of the list before 20.12.2026, after a push the pair
	 * proves (AB_MCP_Settings::push_state()):
	 * a database put back from an older copy of this site (a clone pushed
	 * again, a backup) brings back what was removed or switched off here
	 * since, as any older database does (named limit (1) of branch 2). At the
	 * question of the role, never as a notice, in the words of sentence 12
	 * with the page instead of «here» (the steering 20.12.2026); «Your
	 * connections» says it in sentence 12.
	 *
	 * @return string Unescaped text.
	 */
	private static function older_copy_text() {
		return __( 'After a push, check under AlphaBridge → AI Connection which AIs are connected. An older copy can bring back connections you had removed.', 'alphabridge-mcp' );
	}

	/**
	 * The state line of the role and the pair: who confirmed what, when
	 * and where.
	 *
	 * @param array $record AB_MCP_Staging::record().
	 * @return string Unescaped text.
	 */
	private function staging_status_text( array $record ) {
		if ( null === $record['role'] ) {
			// A role stored, but not confirmed at this address
			// (AB_MCP_Staging::inherited()): what happened, without naming
			// another address, which is not known.
			$inherited = AB_MCP_Staging::inherited();
			if ( null !== $inherited ) {
				return AB_MCP_Settings::INHERITED_PUSH === $inherited['reason']
					? __( 'Your staging copy was put on this site. Is this your live site? Confirm it below.', 'alphabridge-mcp' )
					: __( 'This site has a new address. Is it your live site or a staging copy? Choose below.', 'alphabridge-mcp' );
			}
			return __( 'Not confirmed: this site counts as the production site.', 'alphabridge-mcp' );
		}
		$labels = self::staging_role_labels();
		$where  = static function ( array $part ) {
			if ( AB_MCP_Staging::SOURCE_COPY === $part['source'] ) {
				return __( 'by the copy itself', 'alphabridge-mcp' );
			}
			return AB_MCP_Staging::SOURCE_HUB === $part['source'] ? __( 'in the hub', 'alphabridge-mcp' ) : __( 'on the page AlphaBridge → Staging', 'alphabridge-mcp' );
		};
		$who    = static function ( array $part ) {
			return '' !== $part['user_login'] ? $part['user_login'] : '#' . $part['user_id'];
		};
		$role   = $record['role'];
		/* translators: 1: role such as Production site, 2: user name, 3: date and time, 4: where, such as on the settings page. */
		$text = sprintf( __( '%1$s, confirmed by %2$s on %3$s %4$s.', 'alphabridge-mcp' ), $labels[ $role['value'] ], $who( $role ), self::site_datetime( $role['at'] ), $where( $role ) );
		$pair = $record['pair'];
		if ( null !== $pair ) {
			/* translators: 1: address, 2: role such as Staging site, 3: user name, 4: date and time, 5: where, such as in the hub. */
			$text .= ' ' . sprintf( __( 'Other site: %1$s (%2$s), entered by %3$s on %4$s %5$s.', 'alphabridge-mcp' ), $pair['partner_url'], $labels[ $pair['partner_role'] ], $who( $pair ), self::site_datetime( $pair['at'] ), $where( $pair ) );
		}
		return $text;
	}

	/**
	 * The sentence for a WP_HOME in wp-config.php that names another site
	 * than the option home stored in the database (read as its row, past
	 * every cache, WP_HOME and filter: AB_MCP_Sync_Order::row_read()), both
	 * in the form of AB_MCP_Settings::site_form(). AlphaBridge reads this
	 * site as WP_HOME (WordPress gives it for the option), so a WP_HOME that
	 * still names the staging copy after a push makes the live site read as
	 * the copy. Read for this sentence only, never for the mark, the role,
	 * the preview protection or a connection.
	 *
	 * @return string Unescaped text; '' where WP_HOME is not set, names the
	 *                stored site, or either names no site.
	 */
	private static function wp_home_text() {
		if ( ! defined( self::$home_constant ) || ! class_exists( 'AB_MCP_Sync_Order' ) ) {
			return '';
		}
		$wp_home = constant( self::$home_constant );
		$row     = AB_MCP_Sync_Order::row_read( 'home' );
		$form    = AB_MCP_Settings::site_form( $wp_home );
		$stored  = is_string( $row ) ? AB_MCP_Settings::site_form( $row ) : '';
		if ( '' === $form || '' === $stored || $form === $stored ) {
			return '';
		}
		/* translators: 1: the address WP_HOME names, 2: the address stored as the option home. */
		return sprintf( __( 'This site is set up with two different addresses: it uses %1$s, the database has %2$s. If %1$s is right, you need to do nothing. If it is wrong: open the file manager of your hosting. First make a copy of the file wp-config.php. Then open it and put the right address in the line with WP_HOME.', 'alphabridge-mcp' ), trim( (string) $wp_home ), trim( $row ) );
	}

	/**
	 * The sentence for a loader that could not be written, with its path.
	 *
	 * @return string Unescaped text.
	 */
	private function preview_loader_note() {
		/* translators: %s: path of the file. */
		return sprintf( __( 'WordPress serves a few requests without loading plugins (wp-activate.php: feeds and the REST API), and the loader that answers them for the protection could not be written to %s. Create that file by hand with the content below, or give the folder write permission; until then those requests answer without the password.', 'alphabridge-mcp' ), AB_MCP_Preview_Protection::loader_path() );
	}

	/**
	 * The state line of the password protection (sentence 6): on, for the
	 * visitors of which address (the option home, as the protection reads
	 * it), with what happens to search engines; private, where there is no
	 * password (AB_MCP_Preview_Protection::state()); or one stored that does
	 * not apply here (sentence 3). Since when and by whom stands small under
	 * it (preview_since_text()).
	 *
	 * @return string Unescaped text.
	 */
	private function preview_status_text() {
		$state = AB_MCP_Preview_Protection::state();
		if ( $state['inherited'] ) {
			return __( 'The password protection of your staging copy is off here. Visitors can see this site.', 'alphabridge-mcp' );
		}
		if ( ! $state['shared'] ) {
			return __( 'Private: visitors cannot see this site', 'alphabridge-mcp' );
		}
		$home = get_option( 'home' );
		/* translators: %s: the address of this site. */
		return sprintf( __( 'On. Visitors of %s need the password. Search engines are blocked until you switch this off.', 'alphabridge-mcp' ), is_string( $home ) ? trim( $home ) : '' );
	}

	/**
	 * Small under the state line while the password protection applies
	 * here (sentence 6): since when and by whom.
	 *
	 * @return string Unescaped text.
	 */
	private function preview_since_text() {
		$state = AB_MCP_Preview_Protection::state();
		$who = '' !== $state['user_login'] ? $state['user_login'] : '#' . $state['user_id'];
		/* translators: 1: date and time, 2: user name. */
		return sprintf( __( 'Switched on %1$s by %2$s.', 'alphabridge-mcp' ), self::site_datetime( $state['since'] ), $who );
	}

	/**
	 * The card «Connection check», right under the connect card: the last
	 * result of AB_MCP_Connection_Doctor with its age, each check with its
	 * status as a word (not only a colour), its finding and the numbered
	 * steps, with «Check again» under them where one says to run the check
	 * again, then what a request from the site to itself cannot see, and
	 * the button «Run check». The page never runs the check on load; only
	 * a button does (handle_connection_check()).
	 *
	 * @return string HTML, escaped.
	 */
	private function doctor_card_html() {
		$labels = array(
			'ok'   => array( __( 'Passed', 'alphabridge-mcp' ), 'on' ),
			'warn' => array( __( 'Warning', 'alphabridge-mcp' ), 'partial' ),
			'fail' => array( __( 'Problem', 'alphabridge-mcp' ), 'off' ),
			'info' => array( __( 'Note', 'alphabridge-mcp' ), 'read' ),
			'skip' => array( __( 'Not checked', 'alphabridge-mcp' ), 'read' ),
		);
		$result = AB_MCP_Connection_Doctor::stored();

		$html  = '<div class="ab-card ab-doctor" id="ab-doctor">';
		$html .= '<p class="ab-eyebrow">' . esc_html__( 'Diagnostics', 'alphabridge-mcp' ) . '</p>';
		$html .= '<h2 class="ab-card__title">' . esc_html__( 'Connection check', 'alphabridge-mcp' ) . '</h2>';
		$html .= '<p class="ab-lead">' . esc_html__( 'If an app cannot connect, this check looks for the usual causes and says how to fix each one. The site sends a few requests to itself; nothing is changed.', 'alphabridge-mcp' ) . '</p>';
		$html .= $this->address_journal_html();

		if ( null === $result ) {
			$html .= '<p class="ab-direct__status">' . esc_html__( 'Not run yet.', 'alphabridge-mcp' ) . '</p>';
		} else {
			$ts    = (int) $result['checked'];
			$html .= '<p class="ab-direct__status">';
			if ( isset( $result['summary']['text'] ) ) {
				$html .= '<b>' . esc_html( (string) $result['summary']['text'] ) . '</b> ';
			}
			/* translators: 1: date and time of the last run, 2: how long ago, e.g. «5 mins». */
			$html .= esc_html( sprintf( __( 'Last run %1$s, %2$s ago.', 'alphabridge-mcp' ), self::site_datetime( $ts ), human_time_diff( $ts, time() ) ) ) . '</p>';
			$html .= '<ul class="ab-doctor__list" aria-label="' . esc_attr__( 'Results of the connection check', 'alphabridge-mcp' ) . '">';
			foreach ( (array) $result['checks'] as $check ) {
				if ( ! is_array( $check ) ) {
					continue;
				}
				$status = isset( $check['status'], $labels[ $check['status'] ] ) ? $check['status'] : 'skip';
				$html  .= '<li class="ab-setting ab-doctor__check ab-doctor__check--' . esc_attr( $status ) . '">';
				$html  .= '<h3 class="ab-setting__title"><span class="ab-pill ab-pill--' . esc_attr( $labels[ $status ][1] ) . '">' . esc_html( $labels[ $status ][0] ) . '</span> ' . esc_html( isset( $check['title'] ) ? (string) $check['title'] : '' ) . '</h3>';
				$html  .= '<p class="ab-direct__status">' . esc_html( isset( $check['finding'] ) ? (string) $check['finding'] : '' ) . '</p>';
				$steps  = isset( $check['steps'] ) ? array_filter( (array) $check['steps'], 'is_string' ) : array();
				if ( ! empty( $steps ) ) {
					$html .= '<ol class="ab-direct__steps">';
					foreach ( $steps as $step ) {
						$html .= '<li>' . esc_html( $step ) . '</li>';
					}
					$html .= '</ol>';
				}
				$html .= ( empty( $check['again'] ) ? '' : self::doctor_form( __( 'Check again', 'alphabridge-mcp' ), ' ab-btn--ghost ab-btn--sm' ) ) . '</li>';
			}
			$html .= '</ul>';
			$html .= '<p class="ab-note">' . esc_html( isset( $result['limits'] ) ? (string) $result['limits'] : AB_MCP_Connection_Doctor::limits() ) . '</p>';
		}

		return $html . self::doctor_form( __( 'Run check', 'alphabridge-mcp' ) ) . '</div>';
	}

	/**
	 * The form that runs the connection check (handle_connection_check()): at
	 * the end of its card, and under a finding that says to run it again.
	 *
	 * @param string $label What its button says.
	 * @param string $class Classes of the button beside its own.
	 * @return string HTML, escaped.
	 */
	private static function doctor_form( $label, $class = '' ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'ab_mcp_connection_check', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_connection_check">';
		return $html . '<p class="ab-settings__save"><button type="submit" class="ab-btn' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></p></form>';
	}

	/**
	 * The notice of an address change that is not finished
	 * (AB_MCP_Site_Address_Journal), at the top of the card «Connection
	 * check», or '' while there is none: the old and the new address (the
	 * WordPress Address beside it where it differs), the state as a
	 * sentence, when and by whom it started, what is still open, the next
	 * step, and the button that closes the record (handle_address_journal()).
	 * A record that cannot be read is named as such, with the same button; a
	 * lookup that failed says so, without one.
	 *
	 * @return string HTML, escaped.
	 */
	private function address_journal_html() {
		$entry = AB_MCP_Site_Address_Journal::read();
		if ( null === $entry ) {
			return '';
		}
		$html = '<div class="ab-callout ab-address-journal" id="ab-address-journal">';
		if ( $entry['lookup_failed'] ) {
			return $html . '<p><b>' . esc_html( AB_MCP_Site_Address_Journal::lookup_failed_text() ) . '</b></p></div>';
		}
		if ( ! $entry['readable'] ) {
			$html .= '<p><b>' . esc_html( AB_MCP_Site_Address_Journal::unreadable_text() ) . '</b></p>';
		} else {
			$html .= '<p><b>' . esc_html( AB_MCP_Site_Address_Journal::title_text() ) . '</b> ' . esc_html( AB_MCP_Site_Address_Journal::state_text( $entry['state'] ) ) . '</p>';
			$html .= '<p>' . esc_html(
				$entry['old']['home'] === $entry['old']['siteurl']
					/* translators: %s: the address of the site before the change. */
					? sprintf( __( 'Old address: %s', 'alphabridge-mcp' ), $entry['old']['home'] )
					/* translators: 1: the address of the site before the change, 2: its WordPress Address. */
					: sprintf( __( 'Old address: %1$s (WordPress Address: %2$s)', 'alphabridge-mcp' ), $entry['old']['home'], $entry['old']['siteurl'] )
			) . '<br>' . esc_html(
				$entry['new']['home'] === $entry['new']['siteurl']
					/* translators: %s: the address of the site the change writes. */
					? sprintf( __( 'New address: %s', 'alphabridge-mcp' ), $entry['new']['home'] )
					/* translators: 1: the address of the site the change writes, 2: its WordPress Address. */
					: sprintf( __( 'New address: %1$s (WordPress Address: %2$s)', 'alphabridge-mcp' ), $entry['new']['home'], $entry['new']['siteurl'] )
			) . '</p>';
			if ( null !== $entry['time'] ) {
				$user = null !== $entry['user'] ? get_user_by( 'id', $entry['user'] ) : false;
				$html .= '<p>' . esc_html(
					$user && isset( $user->display_name ) && '' !== (string) $user->display_name
						/* translators: 1: date and time, 2: the name of an account. */
						? sprintf( __( 'Started %1$s by %2$s.', 'alphabridge-mcp' ), self::site_datetime( $entry['time'] ), (string) $user->display_name )
						/* translators: %s: date and time. */
						: sprintf( __( 'Started %s.', 'alphabridge-mcp' ), self::site_datetime( $entry['time'] ) )
				) . '</p>';
			}
			if ( array() !== $entry['rest'] ) {
				$html .= '<p>' . esc_html__( 'Still open:', 'alphabridge-mcp' ) . '</p><ul class="ab-address-journal__rest">';
				foreach ( $entry['rest'] as $item ) {
					$html .= '<li>' . esc_html( $item ) . '</li>';
				}
				$html .= '</ul>';
			}
			if ( null !== $entry['next'] ) {
				/* translators: %s: the next step, one or more sentences. */
				$html .= '<p>' . esc_html( sprintf( __( 'Next step: %s', 'alphabridge-mcp' ), $entry['next'] ) ) . '</p>';
			}
		}
		$html .= '<p>' . esc_html__( 'Check under Settings › General which address the site has now. Close the record once the address is right and nothing is open any more: closing removes only the record and changes nothing on the site.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= wp_nonce_field( 'ab_mcp_address_journal', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_address_journal">';
		$html .= '<input type="hidden" name="entry" value="' . esc_attr( $entry['fingerprint'] ) . '">';
		$html .= '<p><button type="submit" class="ab-btn ab-btn--ghost">' . esc_html__( 'Close the record', 'alphabridge-mcp' ) . '</button></p>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * The title of one way in (Claude: through the hub, or directly), with
	 * what sets it apart in small print.
	 *
	 * @param string $title Plain text.
	 * @param string $small Plain text.
	 * @return string HTML, escaped.
	 */
	private function way_title( $title, $small ) {
		return '<h3 class="ab-way__title">' . esc_html( $title ) . ' <small>' . esc_html( $small ) . '</small></h3>';
	}

	/**
	 * The opening of a settings form: one form per setting
	 * (handle_connection_settings()).
	 *
	 * @param string $setting oauth_enabled or connector_url_auth_enabled.
	 * @param string $panel   The part of the card to land on after the save
	 *                        (claude, chatgpt), or other.
	 * @return string HTML, escaped.
	 */
	private function setting_form_open( $setting, $panel ) {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-setting__form">';
		$html .= wp_nonce_field( 'ab_mcp_connection_settings', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_connection_settings">';
		$html .= '<input type="hidden" name="setting" value="' . esc_attr( $setting ) . '">';
		$html .= '<input type="hidden" name="panel" value="' . esc_attr( $panel ) . '">';
		return $html;
	}

	/**
	 * The end of a settings form: its Save.
	 *
	 * @return string HTML, escaped.
	 */
	private function setting_form_close() {
		return '<p class="ab-settings__save"><button class="ab-btn">' . esc_html__( 'Save', 'alphabridge-mcp' ) . '</button></p></form>';
	}

	/**
	 * The switch of the sign-in for apps (oauth_enabled: the Connect button
	 * of Claude, ChatGPT and the hub, OAuth), once, under «More settings» →
	 * «Connection check» (decision Thomas 18.12.2026 18:23:02, A): it
	 * switches off there and on again. Off = the well-known metadata, consent
	 * page and OAuth endpoints all disappear; existing connections keep
	 * working (they are ordinary tokens). While it is on, the status line for
	 * ChatGPT and Codex follows (direct_signin_html()). The save lands on the
	 * part of ChatGPT in the card, which then shows what the switch did; the
	 * notice of «Check again» names this block by its title.
	 *
	 * @return string HTML, escaped.
	 */
	private function signin_setting_html() {
		$on = (bool) AB_MCP_Settings::get( 'oauth_enabled', true );

		$html  = '<section class="ab-setting" id="ab-signin">';
		/* translators: %s: Claude or ChatGPT. */
		$html .= '<h3 class="ab-setting__title">' . esc_html( sprintf( __( 'How %s signs in', 'alphabridge-mcp' ), 'ChatGPT' ) ) . '</h3>';
		$html .= $this->setting_form_open( 'oauth_enabled', 'chatgpt' );
		/* translators: %s: Claude or ChatGPT. */
		$html .= '<label class="ab-check"><input type="checkbox" name="oauth_enabled" value="1"' . checked( $on, true, false ) . '><span>' . esc_html( sprintf( __( '%s and other apps can sign in with their Connect button.', 'alphabridge-mcp' ), 'ChatGPT' ) ) . ' <span class="description">' . esc_html__( 'You approve every connection on this site. Switch off only if no app should sign in.', 'alphabridge-mcp' ) . '</span></span></label>';
		if ( $on ) {
			// With the sign-in off there is nothing to say about how ChatGPT
			// signs in: the card says to switch it on first.
			$html .= $this->direct_signin_html();
		}
		return $html . $this->setting_form_close() . '</section>';
	}

	/**
	 * A connector address with the token in it (connector_url_auth_enabled),
	 * for apps without a password field: under «Address with token», with
	 * the token form.
	 *
	 * @return string HTML, escaped.
	 */
	private function url_auth_setting_html() {
		$on    = (bool) AB_MCP_Settings::get( 'connector_url_auth_enabled', false );
		$html  = '<section class="ab-setting" id="ab-url-auth">';
		$html .= '<h3 class="ab-setting__title">' . esc_html__( 'Connector address with token', 'alphabridge-mcp' ) . '</h3>';
		$html .= $this->setting_form_open( 'connector_url_auth_enabled', 'other' );
		$html .= '<label class="ab-check"><input type="checkbox" name="connector_url_auth_enabled" value="1"' . checked( $on, true, false ) . '><span>' . esc_html__( 'Also offer an address that contains the token.', 'alphabridge-mcp' ) . ' <span class="description">' . esc_html__( 'For apps without a password field. Off by default: anyone who sees this address can use the connection, so treat it like a password.', 'alphabridge-mcp' ) . '</span></span></label>';
		return $html . $this->setting_form_close() . '</section>';
	}

	/**
	 * The token form, under «Address with token», for Cursor and every other
	 * client that needs a token. Claude and ChatGPT never do.
	 *
	 * @return string HTML, escaped.
	 */
	private function token_form_html() {
		$users = wp_dropdown_users(
			array(
				'name'     => 'user_id',
				'selected' => get_current_user_id(),
				'show'     => 'user_login',
				'echo'     => 0,
			)
		);

		$html  = '<div class="ab-token" id="ab-token">';
		$html .= '<div class="ab-create-form">';
		$html .= '<button type="button" class="ab-btn ab-create"><span aria-hidden="true">＋</span> ' . esc_html__( 'Create connection', 'alphabridge-mcp' ) . '</button>';
		$html .= '<details class="ab-advanced"><summary>' . esc_html__( 'Label, user, access, expiry (optional)', 'alphabridge-mcp' ) . '</summary>';
		$html .= '<div class="ab-advanced__fields">';
		$html .= '<label>' . esc_html__( 'Label', 'alphabridge-mcp' ) . ' <input type="text" name="label" placeholder="' . esc_attr__( 'e.g. Cursor on my laptop', 'alphabridge-mcp' ) . '" class="regular-text"></label>';
		$html .= '<label>' . esc_html__( 'User', 'alphabridge-mcp' ) . ' ' . $users . '</label>';
		$html .= '<label>' . esc_html__( 'Access', 'alphabridge-mcp' ) . ' <select name="scope"><option value="full">' . esc_html__( 'Full', 'alphabridge-mcp' ) . '</option><option value="content">' . esc_html__( 'Content only', 'alphabridge-mcp' ) . '</option><option value="read">' . esc_html__( 'Read only', 'alphabridge-mcp' ) . '</option></select></label>';
		$html .= '<label>' . esc_html__( 'Expires in', 'alphabridge-mcp' ) . ' <input type="number" name="expires_days" min="0" max="3650" step="1" value="0"> ' . esc_html__( 'days (0 = never)', 'alphabridge-mcp' ) . '</label>';
		$html .= '</div>';
		$html .= '<p class="ab-note">' . esc_html__( 'Default: full access for you, no expiry. Choose “Content only” or “Read only” to hand a client a deliberately limited key.', 'alphabridge-mcp' ) . '</p>';
		$html .= '</details></div>';
		$html .= '<p class="ab-note">' . esc_html__( 'The token is shown in full only once, right after you create it. Rotate or delete it under Your connections.', 'alphabridge-mcp' ) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * One-time reveal of a new token — appears in place the moment a connection
	 * is created or rotated. Populated by JS from the ajax response and never
	 * shown again (only the hash is stored server-side).
	 *
	 * @return string HTML, escaped.
	 */
	private function reveal_html() {
		$html  = '<div class="ab-reveal" hidden>';
		$html .= '<p class="ab-reveal__ok">' . esc_html__( '✓ Connection created.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<div class="notice notice-warning inline ab-reveal__warn"><p><strong>' . esc_html__( 'Note this down now — it is shown in full only once.', 'alphabridge-mcp' ) . '</strong> ' . esc_html__( 'The token is never stored in readable form. Save it somewhere safe (e.g. a password manager). If you lose it, rotate the connection to get a new one.', 'alphabridge-mcp' ) . '</p></div>';

		// 1) Connector URL with the token embedded — shown ONLY when connector-URL
		// authentication is on, so a copied URL always works; otherwise a one-click
		// enable button takes its place (same option and warning as further down).
		$html .= '<p class="ab-reveal__label"><strong>' . esc_html__( 'Connector URL', 'alphabridge-mcp' ) . '</strong> <span class="description">' . esc_html__( '(for Claude.ai — token included)', 'alphabridge-mcp' ) . '</span></p>';
		$html .= '<div class="ab-reveal-url-row ab-field" hidden><input type="text" readonly value="" class="ab-select ab-reveal-url" aria-label="' . esc_attr__( 'Connector URL', 'alphabridge-mcp' ) . '"><button type="button" class="ab-btn ab-btn--sm ab-copy" data-copy-target=".ab-reveal-url">' . esc_html__( 'Copy', 'alphabridge-mcp' ) . '</button></div>';
		$html .= '<div class="ab-reveal-url-enable ab-callout" hidden>';
		$html .= '<p>' . esc_html__( 'Claude.ai connects via a URL that embeds the token in its path. This is currently switched off, so no connector URL is offered yet.', 'alphabridge-mcp' ) . ' <span class="description">' . esc_html__( 'A token in a URL leaks more easily via referrers, proxy logs and history — treat the connector URL like a password.', 'alphabridge-mcp' ) . '</span></p>';
		$html .= '<button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-enable-url-auth">' . esc_html__( 'Enable and show the connector URL', 'alphabridge-mcp' ) . '</button>';
		$html .= '</div>';

		// 2) Bearer token — for clients that take a URL and a token separately.
		$html .= '<p class="ab-reveal__label"><strong>' . esc_html__( 'Bearer token', 'alphabridge-mcp' ) . '</strong> <span class="description">' . esc_html__( '(URL + token entered separately)', 'alphabridge-mcp' ) . '</span></p>';
		$html .= '<div class="ab-field"><input type="text" readonly value="" class="ab-select ab-reveal-token" aria-label="' . esc_attr__( 'Bearer token', 'alphabridge-mcp' ) . '"><button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-copy" data-copy-target=".ab-reveal-token">' . esc_html__( 'Copy', 'alphabridge-mcp' ) . '</button></div>';

		// 3) Claude Code: one command that adds the server over HTTP with the
		// token in the Authorization header, as the guide on the website shows.
		// The config of 4) does not suit it: Claude Code fills ${AUTH} from the
		// shell, not from the config's env, and /mcp then reports AUTH missing.
		$html .= '<p class="ab-reveal__label"><strong>' . esc_html__( 'Command for Claude Code', 'alphabridge-mcp' ) . '</strong> <span class="description">' . esc_html__( '(run it in your project folder)', 'alphabridge-mcp' ) . '</span></p>';
		$html .= '<div class="ab-field"><input type="text" readonly value="" class="ab-select ab-reveal-cli" aria-label="' . esc_attr__( 'Command for Claude Code', 'alphabridge-mcp' ) . '"><button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-copy" data-copy-target=".ab-reveal-cli">' . esc_html__( 'Copy', 'alphabridge-mcp' ) . '</button></div>';

		// 4) Ready-made config for Cursor (header authentication through mcp-remote).
		$html .= '<p class="ab-reveal__label"><strong>' . esc_html__( 'Config for Cursor', 'alphabridge-mcp' ) . '</strong></p>';
		$html .= '<div class="ab-field ab-field--top"><textarea readonly rows="9" class="ab-reveal-json ab-select" aria-label="' . esc_attr__( 'Config for Cursor', 'alphabridge-mcp' ) . '"></textarea><button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-copy" data-copy-target=".ab-reveal-json">' . esc_html__( 'Copy', 'alphabridge-mcp' ) . '</button></div>';
		$html .= '<p class="ab-note">' . esc_html__( 'Claude.ai: open Connectors, add a custom connector and paste the Connector URL. Claude Code: run the command in your project folder. Cursor: paste the config into ~/.cursor/mcp.json.', 'alphabridge-mcp' ) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * The main groups of the fine-tuning, in the order shown, slug => label.
	 *
	 * Seven at most with the Pro add-on, so the card shows a handful of rows
	 * that each open to their tool groups. «More tools» comes last and takes
	 * every tool group that no main group claims, so a tool of an unknown
	 * add-on always has a row; like every main group it shows only when it
	 * has tools.
	 *
	 * @return array<string,string>
	 */
	public static function main_groups() {
		$mains = array(
			'content'   => _x( 'Content', 'main group of tools', 'alphabridge-mcp' ),
			'site'      => _x( 'Site & users', 'main group of tools', 'alphabridge-mcp' ),
			'code'      => _x( 'Plugins, themes & code', 'main group of tools', 'alphabridge-mcp' ),
			'system'    => _x( 'Database & operations', 'main group of tools', 'alphabridge-mcp' ),
			'shop'      => _x( 'Shop (WooCommerce)', 'main group of tools', 'alphabridge-mcp' ),
			'undo'      => _x( 'Undo', 'main group of tools', 'alphabridge-mcp' ),
			'abilities' => _x( 'Abilities of other plugins', 'main group of tools', 'alphabridge-mcp' ),
		);
		/**
		 * The main groups of the fine-tuning, slug => label, in the order
		 * shown. An add-on may add one and claim its tool groups for it with
		 * ab_mcp_tool_main_group. «More tools» is added after this filter and
		 * stays last.
		 *
		 * @param array<string,string> $mains Slug => label.
		 */
		$filtered = apply_filters( 'ab_mcp_tool_main_groups', $mains );
		$out      = array();
		foreach ( is_array( $filtered ) ? $filtered : $mains as $slug => $label ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && self::MAIN_MORE !== $slug && is_scalar( $label ) && '' !== trim( (string) $label ) ) {
				$out[ $slug ] = (string) $label;
			}
		}
		$out[ self::MAIN_MORE ] = _x( 'More tools', 'main group of tools', 'alphabridge-mcp' );
		return $out;
	}

	/**
	 * The main group a tool group shows in.
	 *
	 * @param string                    $group Slug of the tool group, as registered.
	 * @param string                    $label Its label.
	 * @param array<string,string>|null $mains main_groups(), when the caller has it.
	 * @return string Slug of a main group.
	 */
	public static function main_group_of( $group, $label = '', $mains = null ) {
		$mains = is_array( $mains ) ? $mains : self::main_groups();
		$group = (string) $group;
		$main  = isset( self::MAIN_OF[ $group ] ) ? self::MAIN_OF[ $group ] : self::MAIN_MORE;
		/**
		 * The main group a tool group shows in on the fine-tuning. An add-on
		 * names it for its own tool groups; a slug that is no main group
		 * counts as «More tools». Only the display follows it.
		 *
		 * @param string $main  Slug of the main group.
		 * @param string $group Slug of the tool group, as registered.
		 * @param string $label Label of the tool group.
		 */
		$main = apply_filters( 'ab_mcp_tool_main_group', $main, $group, (string) $label );
		return is_string( $main ) && isset( $mains[ $main ] ) ? $main : self::MAIN_MORE;
	}

	/**
	 * The line under the name of a main group: what is in it. A main group
	 * of one kind of thing says it in words; one of several tool groups names
	 * them, so the line never promises a tool this site does not have.
	 *
	 * @param string   $main   Slug of the main group.
	 * @param string[] $labels Names of its tool groups, in the order shown.
	 * @return string Unescaped text.
	 */
	public static function main_description( $main, array $labels ) {
		$fixed = array(
			'shop'      => __( 'Products, orders, coupons and customers', 'alphabridge-mcp' ),
			'undo'      => __( 'Take back changes of AI assistants', 'alphabridge-mcp' ),
			'abilities' => __( 'Actions that other plugins offer to AI assistants', 'alphabridge-mcp' ),
		);
		if ( isset( $fixed[ $main ] ) ) {
			return $fixed[ $main ];
		}
		/* translators: separator between the names of tool groups in a list. */
		return implode( _x( ', ', 'list separator', 'alphabridge-mcp' ), array_map( 'strval', $labels ) );
	}

	/**
	 * The name of a tool group under its main group, in the admin's
	 * language. The core names the groups of the Pro add-on as well: Pro
	 * ships no translations, and the names show on the core's page. Any other
	 * group keeps the label it was registered with.
	 *
	 * @param string $slug  Slug of the tool group.
	 * @param string $label Label it was registered with.
	 * @return string
	 */
	public static function group_label( $slug, $label = '' ) {
		$labels = array(
			'content'        => _x( 'Posts and pages', 'tool group', 'alphabridge-mcp' ),
			'builders'       => _x( 'Page builders', 'tool group', 'alphabridge-mcp' ),
			'media'          => _x( 'Media', 'tool group', 'alphabridge-mcp' ),
			'taxonomy'       => _x( 'Terms and comments', 'tool group', 'alphabridge-mcp' ),
			'widgets'        => _x( 'Widgets', 'tool group', 'alphabridge-mcp' ),
			'seo'            => _x( 'SEO', 'tool group', 'alphabridge-mcp' ),
			'search'         => _x( 'Search and bulk actions', 'tool group', 'alphabridge-mcp' ),
			'options'        => _x( 'Settings and options', 'tool group', 'alphabridge-mcp' ),
			'users'          => _x( 'Users and menus', 'tool group', 'alphabridge-mcp' ),
			'meta-auth'      => _x( 'Meta and application passwords', 'tool group', 'alphabridge-mcp' ),
			'multisite'      => _x( 'Multisite network', 'tool group', 'alphabridge-mcp' ),
			'lifecycle'      => _x( 'Install and update', 'tool group', 'alphabridge-mcp' ),
			'plugins-themes' => _x( 'Plugins and themes', 'tool group', 'alphabridge-mcp' ),
			'files'          => _x( 'Plugin files and uploads', 'tool group', 'alphabridge-mcp' ),
			'php-snippets'   => _x( 'PHP snippets (Code Snippets, WPCode)', 'tool group', 'alphabridge-mcp' ),
			'deploy'         => _x( 'Site Deploy (FTP/SFTP)', 'tool group', 'alphabridge-mcp' ),
			'transfer'       => _x( 'Large uploads in parts', 'tool group', 'alphabridge-mcp' ),
			'blueprint'      => _x( 'Blueprint (site structure)', 'tool group', 'alphabridge-mcp' ),
			'migration'      => _x( 'Export', 'tool group', 'alphabridge-mcp' ),
			'database'       => _x( 'Database', 'tool group', 'alphabridge-mcp' ),
			'system'         => _x( 'System and maintenance', 'tool group', 'alphabridge-mcp' ),
			'ops'            => _x( 'Cron, transients and site health', 'tool group', 'alphabridge-mcp' ),
			'woocommerce'    => 'WooCommerce',
			'undo'           => _x( 'Undo', 'tool group', 'alphabridge-mcp' ),
			'abilities'      => _x( 'Abilities of other plugins', 'tool group', 'alphabridge-mcp' ),
			'staging'        => _x( 'Staging', 'tool group', 'alphabridge-mcp' ),
			'other'          => _x( 'Other', 'tool group', 'alphabridge-mcp' ),
		);
		$slug = (string) $slug;
		if ( isset( $labels[ $slug ] ) ) {
			return $labels[ $slug ];
		}
		return '' !== (string) $label ? (string) $label : $slug;
	}

	/**
	 * The tool groups of the registry sorted into main groups: only main
	 * groups with at least one tool, in the order of main_groups(), each with
	 * its tool groups (known ones in the order of MAIN_OF, so Pro's page
	 * builders follow posts and pages, others after them in registry order)
	 * and how many of its tools read and how many write
	 * (AB_MCP_Tool_Registry::is_read_only()); the same counts per tool group.
	 *
	 * @param array $groups AB_MCP_Tool_Registry::groups().
	 * @param array $all    Every registered tool (name => definition).
	 * @return array<string,array{label:string,groups:array<string,array{label:string,tools:string[],reads:int,writes:int}>,reads:int,writes:int,count:int}>
	 */
	public static function fine_groups( array $groups, array $all ) {
		$mains = self::main_groups();
		$out   = array();
		foreach ( $mains as $slug => $label ) {
			$out[ $slug ] = array(
				'label'  => $label,
				'groups' => array(),
				'reads'  => 0,
				'writes' => 0,
				'count'  => 0,
			);
		}
		foreach ( $groups as $gslug => $g ) {
			$tools = isset( $g['tools'] ) ? array_values( (array) $g['tools'] ) : array();
			if ( array() === $tools ) {
				continue;
			}
			$glabel = isset( $g['label'] ) ? (string) $g['label'] : '';
			$main   = self::main_group_of( (string) $gslug, $glabel, $mains );
			$sub    = array(
				'label'  => self::group_label( (string) $gslug, $glabel ),
				'tools'  => $tools,
				'reads'  => 0,
				'writes' => 0,
			);
			foreach ( $tools as $tname ) {
				$def  = isset( $all[ $tname ] ) ? (array) $all[ $tname ] : array();
				$kind = AB_MCP_Tool_Registry::is_read_only( (string) $tname, $def ) ? 'reads' : 'writes';
				++$sub[ $kind ];
				++$out[ $main ][ $kind ];
				++$out[ $main ]['count'];
			}
			$out[ $main ]['groups'][ (string) $gslug ] = $sub;
		}
		$rank = array_flip( array_keys( self::MAIN_OF ) );
		foreach ( $out as $slug => $m ) {
			$order = array();
			$i     = 0;
			foreach ( array_keys( $m['groups'] ) as $gslug ) {
				$order[ $gslug ] = array( isset( $rank[ $gslug ] ) ? $rank[ $gslug ] : count( $rank ), $i++ );
			}
			uksort(
				$out[ $slug ]['groups'],
				static function ( $a, $b ) use ( $order ) {
					return $order[ $a ] <=> $order[ $b ];
				}
			);
		}
		return array_filter(
			$out,
			static function ( $m ) {
				return $m['count'] > 0;
			}
		);
	}

	/**
	 * The badge that says whether a tool reads or writes: the only two
	 * badges of the fine-tuning, each a symbol and a word («Reads» with an
	 * eye, «Writes» with a pen), so neither depends on colour. Public for
	 * add-ons that list more on the fine-tuning (the Pro add-on's abilities of
	 * other plugins), so the words come translated from the core.
	 *
	 * @param bool $reads Whether the tool only reads.
	 * @return string HTML, escaped.
	 */
	public static function kind_badge( $reads ) {
		if ( $reads ) {
			return '<span class="ab-pill ab-pill--reads">' . self::icon( 'eye', 13 ) . esc_html( _x( 'Reads', 'tool badge', 'alphabridge-mcp' ) ) . '</span>';
		}
		return '<span class="ab-pill ab-pill--writes">' . self::icon( 'pen', 13 ) . esc_html( _x( 'Writes', 'tool badge', 'alphabridge-mcp' ) ) . '</span>';
	}

	/**
	 * A note in plain text next to a tool's badge, no badge of its own.
	 *
	 * @param string $kind 'full_only': a reader that runs only with write
	 *                     access on (code, files, the database, logs,
	 *                     credentials); 'deletes' (or 'destructive', its
	 *                     name before 4.5.0): it deletes or overwrites what is
	 *                     there (for add-ons, e.g. abilities of other plugins).
	 * @return string HTML, escaped; '' for an unknown kind.
	 */
	public static function tool_note( $kind ) {
		$texts = array(
			'full_only' => _x( 'only with write access', 'tool note', 'alphabridge-mcp' ),
			'deletes'   => _x( 'deletes', 'tool note', 'alphabridge-mcp' ),
		);
		$kind = 'destructive' === $kind ? 'deletes' : (string) $kind;
		if ( ! isset( $texts[ $kind ] ) ) {
			return '';
		}
		return '<span class="ab-tool-row__note ab-tool-row__note--' . esc_attr( $kind ) . '">' . esc_html( $texts[ $kind ] ) . '</span>';
	}

	/**
	 * How many tools read and how many write, as the two badges with their
	 * numbers; a kind with none is left out. Public for add-ons.
	 *
	 * @param int $reads  Tools that only read.
	 * @param int $writes Tools that write.
	 * @return string HTML, escaped.
	 */
	public static function count_badges( $reads, $writes ) {
		$out = array();
		if ( $reads > 0 ) {
			/* translators: %d: number of tools that only read. */
			$out[] = '<span class="ab-pill ab-pill--reads">' . self::icon( 'eye', 13 ) . esc_html( sprintf( _x( '%d read', 'tool badge with a number', 'alphabridge-mcp' ), (int) $reads ) ) . '</span>';
		}
		if ( $writes > 0 ) {
			/* translators: %d: number of tools that write. */
			$out[] = '<span class="ab-pill ab-pill--writes">' . self::icon( 'pen', 13 ) . esc_html( sprintf( _x( '%d write', 'tool badge with a number', 'alphabridge-mcp' ), (int) $writes ) ) . '</span>';
		}
		return implode( ' ', $out );
	}

	/**
	 * What the box «Off: read only» adds about personal data and orders:
	 * user accounts and, while WooCommerce is active, the shop's products,
	 * orders, customers and coupons are read with write access off. An owner
	 * relying on the switch would not expect that, so the box names them, as
	 * long as those readers run (registered, switched on, running in Read).
	 * Pro said this itself until 4.7.0; since then these readers are tools of
	 * this plugin.
	 *
	 * @param AB_MCP_Tool_Registry|null $registry The tools of this site.
	 * @return string One sentence, or '' for nothing.
	 */
	public static function reads_also( $registry ) {
		if ( ! $registry instanceof AB_MCP_Tool_Registry ) {
			return '';
		}
		$runs  = static function ( array $names ) use ( $registry ) {
			foreach ( $names as $name ) {
				$def = $registry->get( $name );
				if ( is_array( $def ) && AB_MCP_Site_Mode::runs_in_read( $name, $def ) && AB_MCP_Settings::is_tool_enabled( $name, $def ) ) {
					return true;
				}
			}
			return false;
		};
		$users = $runs( array( 'wp_list_users', 'wp_get_user' ) );
		$shop  = class_exists( 'WooCommerce' ) && $runs( array( 'wp_wc_list_orders', 'wp_wc_get_order', 'wp_wc_list_customers', 'wp_wc_list_products', 'wp_wc_get_product', 'wp_wc_list_coupons' ) );
		if ( $users && $shop ) {
			return __( 'They also read user accounts and the shop\'s products, orders, customers and coupons.', 'alphabridge-mcp' );
		}
		if ( $users ) {
			return __( 'They also read user accounts.', 'alphabridge-mcp' );
		}
		return $shop ? __( 'They also read the shop\'s products, orders, customers and coupons.', 'alphabridge-mcp' ) : '';
	}

	/**
	 * Texts an add-on shows on this page, in the core's languages: the Pro
	 * add-on ships no translations.
	 *
	 * reads_also_users, reads_also_shop, reads_also_users_shop: what Pro's
	 * tools read with write access off (filter ab_mcp_read_mode_reads_also);
	 * abilities_lead: what the abilities of other plugins are and when they
	 * run; abilities_write_off: that none runs with write access off;
	 * abilities_need_wp: WordPress is older than 6.9 (one %s, the version);
	 * abilities_none: no plugin offers any; abilities_kept_off: the start of
	 * a list of switched-off abilities whose plugin is not active right now.
	 * abilities_lead and abilities_kept_off describe the Pro add-on's
	 * switches, on until switched off; this plugin's own approvals (since
	 * 4.12.0, AB_MCP_Ability_Switches) have abilities_approve_lead and
	 * abilities_kept_on: none runs until it is switched on, and switching on
	 * write access switches none on.
	 *
	 * @param string $key One of the keys above.
	 * @return string Unescaped text; '' for an unknown key.
	 */
	public static function addon_text( $key ) {
		switch ( (string) $key ) {
			case 'reads_also_users':
			case 'reads_also_shop':
			case 'reads_also_users_shop':
				// Since 4.7.0 these readers are tools of this plugin, and the
				// box names them itself (reads_also()); Pro adds nothing then.
				return '';
			case 'abilities_lead':
				return __( 'Plugins offer their actions to AI assistants as abilities (WordPress Abilities API). With write access on, every ability runs, reading or writing, unless you switch it off here; each one also checks the rights of the connected account.', 'alphabridge-mcp' );
			case 'abilities_write_off':
				return __( 'Write access is off, so no ability runs; switch it on at the top of this page.', 'alphabridge-mcp' );
			case 'abilities_need_wp':
				/* translators: %s: WordPress version */
				return __( 'This site runs WordPress %s. Abilities of other plugins need WordPress 6.9 or newer (Abilities API); update WordPress under Dashboard → Updates to use them.', 'alphabridge-mcp' );
			case 'abilities_none':
				return __( 'No plugin on this site offers abilities yet.', 'alphabridge-mcp' );
			case 'abilities_kept_off':
				return __( 'Also switched off, not offered right now (kept):', 'alphabridge-mcp' );
			case 'abilities_approve_lead':
				return __( 'Plugins offer their actions to AI assistants as abilities (WordPress Abilities API). None of them runs until you switch it on here, reading or writing, and only with write access on; switching on write access switches no ability on. Each one also checks the rights of the connected account.', 'alphabridge-mcp' );
			case 'abilities_kept_on':
				return __( 'Also switched on, not offered right now (kept):', 'alphabridge-mcp' );
		}
		return '';
	}

	/**
	 * One row of the fine-tuning: its switch, the name in code, a short
	 * label, a note in plain text and the badge Reads or Writes. The switch
	 * is a checkbox with role switch that posts with the fine-tuning's form
	 * (form="ab-caps"), wherever the row stands. Public: the Pro add-on draws
	 * its abilities of other plugins with it, so they look and post like the
	 * tools.
	 *
	 * @param array $a {
	 *     @type string $name     Name of the field, e.g. 'enabled_tools[]'.
	 *     @type string $value    Its value, e.g. the tool's name.
	 *     @type bool   $checked  Whether it is on.
	 *     @type string $code     Shown in code; the value when empty.
	 *     @type string $label    Short label, plain text.
	 *     @type string $describe Longer text behind an «i», plain text; '' for none.
	 *     @type bool   $reads    Whether it only reads (the badge).
	 *     @type string $note     A kind for tool_note(), '' for none.
	 *     @type string $class    Class of the switch: 'ab-tool' for a tool
	 *                            of the registry (counted), 'ab-item' for an
	 *                            add-on's item (the default; moved by the
	 *                            switches for its group and for all).
	 *     @type string $id       Id of the row, '' for none.
	 *     @type string $search   More words the search finds the row by, such
	 *                            as the names of its groups; '' for none.
	 * }
	 * @return string HTML, escaped.
	 */
	public static function fine_row_html( array $a ) {
		$a        = wp_parse_args(
			$a,
			array(
				'name'     => '',
				'value'    => '',
				'checked'  => true,
				'code'     => '',
				'label'    => '',
				'describe' => '',
				'reads'    => false,
				'note'     => '',
				'class'    => 'ab-item',
				'id'       => '',
				'search'   => '',
			)
		);
		$value    = (string) $a['value'];
		$code     = '' !== (string) $a['code'] ? (string) $a['code'] : $value;
		$label    = (string) $a['label'];
		$describe = (string) $a['describe'];
		$kind     = $a['reads'] ? _x( 'Reads', 'tool badge', 'alphabridge-mcp' ) : _x( 'Writes', 'tool badge', 'alphabridge-mcp' );
		$note     = self::tool_note( (string) $a['note'] );
		$search   = $code . ' ' . $label . ' ' . $describe . ' ' . $kind . ( '' !== $note ? ' ' . wp_strip_all_tags( $note ) : '' ) . ( '' !== (string) $a['search'] ? ' ' . (string) $a['search'] : '' );
		$class    = 'ab-tool' === $a['class'] ? 'ab-tool' : 'ab-item';
		$tip      = 'ab-tip-' . preg_replace( '/[^A-Za-z0-9_-]+/', '-', $code );

		$html  = '<li class="ab-tool-row"' . ( '' !== $a['id'] ? ' id="' . esc_attr( (string) $a['id'] ) . '"' : '' ) . ' data-search="' . esc_attr( strtolower( $search ) ) . '">';
		$html .= '<label class="ab-switch ab-switch--sm"><input type="checkbox" role="switch" class="' . $class . '" name="' . esc_attr( (string) $a['name'] ) . '" value="' . esc_attr( $value ) . '" form="ab-caps"' . checked( (bool) $a['checked'], true, false ) . '><span class="ab-switch__track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $code ) . '</span></label>';
		$html .= '<code>' . esc_html( $code ) . '</code>';
		$html .= '<span class="ab-tool-row__what"><span class="ab-tool-row__label">' . esc_html( $label ) . '</span>';
		if ( '' !== $describe && $describe !== $label ) {
			/* translators: %s: name of a tool or ability. */
			$html .= '<button type="button" class="ab-info" aria-label="' . esc_attr( sprintf( __( 'Full description of %s', 'alphabridge-mcp' ), $code ) ) . '" aria-describedby="' . esc_attr( $tip ) . '">i<span class="ab-tip" role="tooltip" id="' . esc_attr( $tip ) . '">' . esc_html( $describe ) . '</span></button>';
		}
		$html .= '</span>';
		$html .= $note . self::kind_badge( (bool) $a['reads'] ) . '</li>';
		return $html;
	}

	/**
	 * A tool group of the fine-tuning (the second level): its switch, name
	 * and badges on a row that opens its list, folded until opened. Public:
	 * the Pro add-on draws the abilities of each plugin with it.
	 *
	 * @param array $a {
	 *     @type string $id     Unique slug; the list gets the id ab-sub-<id>.
	 *     @type string $title  Name, plain text.
	 *     @type int    $reads  How many of its items read.
	 *     @type int    $writes How many write.
	 *     @type string $rows   The rows (fine_row_html()), HTML.
	 *     @type string $after  More inside the list's area, below the rows (a
	 *                          note), HTML; '' for none.
	 *     @type bool   $open   Open from the start.
	 *     @type string $group  Value of data-group, e.g. the tool group's slug.
	 * }
	 * @return string HTML; the rows and $after as given, the rest escaped.
	 */
	public static function fine_sub_html( array $a ) {
		$a    = wp_parse_args(
			$a,
			array(
				'id'     => '',
				'title'  => '',
				'reads'  => 0,
				'writes' => 0,
				'rows'   => '',
				'after'  => '',
				'open'   => false,
				'group'  => '',
			)
		);
		$id   = 'ab-sub-' . sanitize_key( (string) $a['id'] );
		$open = (bool) $a['open'];

		$html  = '<div class="ab-sub' . ( $open ? ' is-open' : '' ) . '"' . ( '' !== $a['group'] ? ' data-group="' . esc_attr( (string) $a['group'] ) . '"' : '' ) . '>';
		$html .= '<div class="ab-sub__head">';
		/* translators: %s: name of a group of tools or abilities. */
		$html .= '<label class="ab-switch ab-switch--sm"><input type="checkbox" role="switch" class="ab-sub-toggle" checked><span class="ab-switch__track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( sprintf( __( 'All in %s', 'alphabridge-mcp' ), (string) $a['title'] ) ) . '</span></label>';
		$html .= '<button type="button" class="ab-sub__toggle" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id ) . '">';
		$html .= '<span class="ab-sub__name">' . esc_html( (string) $a['title'] ) . '</span>';
		$html .= '<span class="ab-sub__badges">' . self::count_badges( (int) $a['reads'], (int) $a['writes'] ) . '</span>';
		$html .= '<span class="ab-chev">' . self::icon( 'chevron', 16 ) . '</span>';
		$html .= '</button></div>';
		$html .= '<div class="ab-sub__body" id="' . esc_attr( $id ) . '"' . ( $open ? '' : ' hidden' ) . '><ul class="ab-tool-list">' . $a['rows'] . '</ul>' . $a['after'] . '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * One tool: its row (fine_row_html()) with its short name in the admin's
	 * language as the label (AB_MCP_Tool_Labels), the description, which is
	 * written for the assistant, behind the «i», and «only with write access»
	 * for a reader that waits for write access. A tool without a short name
	 * shows the first sentence of its description. The search finds a tool by
	 * its name in code, its short name, its description and the names of its
	 * groups.
	 *
	 * @param string $tname   Tool name.
	 * @param array  $def     Tool definition.
	 * @param bool   $enabled Whether it is switched on.
	 * @param string $groups  The names of its tool group and main group, for the search.
	 * @return string HTML, escaped.
	 */
	private function tool_row_html( $tname, array $def, $enabled, $groups = '' ) {
		$reads = AB_MCP_Tool_Registry::is_read_only( (string) $tname, $def );
		$desc  = trim( wp_strip_all_tags( (string) ( $def['description'] ?? '' ) ) );
		$label = class_exists( 'AB_MCP_Tool_Labels' ) ? AB_MCP_Tool_Labels::get( (string) $tname ) : '';
		if ( '' === $label ) {
			$parts = preg_split( '/(?<=[.!?])\s+/', $desc, 2 );
			$label = is_array( $parts ) ? (string) $parts[0] : $desc;
		}
		return self::fine_row_html(
			array(
				'name'     => 'enabled_tools[]',
				'value'    => (string) $tname,
				'checked'  => (bool) $enabled,
				'label'    => $label,
				'describe' => $desc !== $label ? $desc : '',
				'reads'    => $reads,
				'note'     => $reads && ! AB_MCP_Site_Mode::runs_in_read( (string) $tname, $def ) ? 'full_only' : '',
				'class'    => 'ab-tool',
				'id'       => 'ab-tool-' . (string) $tname,
				'search'   => (string) $groups,
			)
		);
	}

	/**
	 * The fine-tuning, open from the start: what it is for and what switching
	 * on write access does to it, a bar with the switch for all tools, a
	 * search, the badges of all tools and how many are on, then one row per
	 * main group (fine_groups()). A main group's row has its switch, name,
	 * what is in it, its badges and how many are on; its button opens the
	 * tool groups, and each of those opens its tools. A search opens what it
	 * finds.
	 *
	 * Every tool is on until an administrator switches it off here, and
	 * switching write access on switches every tool on again; whether a
	 * switched-on tool may run is the main switch's question. One form
	 * (#ab-caps) and one button save the tool switches (enabled_tools[] and
	 * the list of all tools) and whatever an add-on adds to a main group
	 * (filter ab_mcp_fine_group_html, saved on ab_mcp_fine_save). The form
	 * element holds only its hidden fields; every switch and the button join
	 * it with the form attribute, so a group can hold anything. The switches
	 * for all, for a main group and for a tool group carry no name: they only
	 * set the switches below them.
	 *
	 * @param array $groups Tool groups from the registry.
	 * @param array $all    Every registered tool (name => definition).
	 * @return string HTML, escaped.
	 */
	private function capabilities_card_html( $groups, $all ) {
		$on_total = 0;
		$reads    = 0;
		$writes   = 0;
		$rows     = '';
		foreach ( self::fine_groups( (array) $groups, (array) $all ) as $main => $m ) {
			$on     = 0;
			$body   = '';
			$many   = count( $m['groups'] ) > 1;
			$labels = array();
			foreach ( $m['groups'] as $gslug => $g ) {
				$labels[] = $g['label'];
				$items    = '';
				foreach ( $g['tools'] as $tname ) {
					$def     = isset( $all[ $tname ] ) ? (array) $all[ $tname ] : array();
					$enabled = AB_MCP_Settings::is_tool_enabled( $tname, $def );
					$on     += $enabled ? 1 : 0;
					$items  .= $this->tool_row_html( (string) $tname, $def, $enabled, $g['label'] . ' ' . $m['label'] );
				}
				if ( $many ) {
					$body .= self::fine_sub_html(
						array(
							'id'     => (string) $gslug,
							'title'  => $g['label'],
							'reads'  => (int) $g['reads'],
							'writes' => (int) $g['writes'],
							'rows'   => $items,
							'group'  => (string) $gslug,
						)
					);
				} else {
					$body .= '<ul class="ab-tool-list ab-tool-list--direct" data-group="' . esc_attr( (string) $gslug ) . '">' . $items . '</ul>';
				}
			}
			/**
			 * More in a main group of the fine-tuning, below its tools: an
			 * add-on's settings that belong to these tools (the Pro add-on
			 * puts the abilities of other plugins here, each with its switch).
			 * Escaped HTML, inside no form: fields post with the fine-tuning
			 * through form="ab-caps" (fine_row_html() sets it) and are saved on
			 * the action ab_mcp_fine_save; a switch with the class ab-item is
			 * moved by the switches for its group and for all. A form of its
			 * own stays possible (an add-on before 4.5.0 brings one).
			 *
			 * @param string   $html   '' by default.
			 * @param string   $main   Slug of the main group.
			 * @param string[] $groups Slugs of the tool groups in it.
			 */
			$extra = apply_filters( 'ab_mcp_fine_group_html', '', (string) $main, array_map( 'strval', array_keys( $m['groups'] ) ) );
			if ( is_string( $extra ) && '' !== $extra ) {
				$body .= '<div class="ab-group__addon">' . $extra . '</div>';
			}
			$on_total += $on;
			$reads    += (int) $m['reads'];
			$writes   += (int) $m['writes'];
			$n         = (int) $m['count'];
			$id        = 'ab-group-' . sanitize_key( (string) $main );

			$rows .= '<div class="ab-group" data-main="' . esc_attr( (string) $main ) . '">';
			$rows .= '<div class="ab-group__head">';
			/* translators: %s: name of a main group of tools. */
			$rows .= '<label class="ab-switch ab-group-switch"><input type="checkbox" role="switch" class="ab-group-toggle"' . checked( $n > 0 && $on >= $n, true, false ) . '><span class="ab-switch__track" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( sprintf( __( 'All tools in %s', 'alphabridge-mcp' ), $m['label'] ) ) . '</span></label>';
			$rows .= '<button type="button" class="ab-group__toggle" id="' . esc_attr( $id ) . '-button" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">';
			$rows .= '<span class="ab-group__text"><span class="ab-group__name">' . esc_html( $m['label'] ) . '</span><span class="ab-group__desc">' . esc_html( self::main_description( (string) $main, $labels ) ) . '</span></span>';
			$rows .= '<span class="ab-group__badges">' . self::count_badges( (int) $m['reads'], (int) $m['writes'] ) . '</span>';
			$rows .= '<span class="ab-group__right">' . $this->group_status( $on, $n ) . '<span class="ab-chev">' . self::icon( 'chevron', 18 ) . '</span></span>';
			$rows .= '</button></div>';
			$rows .= '<div class="ab-group__body" id="' . esc_attr( $id ) . '" hidden>' . $body . '</div>';
			$rows .= '</div>';
		}
		$total = count( $all );

		$html  = '<section class="ab-card ab-fine" id="ab-fine" aria-labelledby="ab-fine-title">';
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="ab-caps" class="ab-caps">';
		$html .= wp_nonce_field( 'ab_mcp_save', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_save">';
		$html .= '<input type="hidden" name="all_tools" value="' . esc_attr( implode( ',', array_keys( $all ) ) ) . '">';
		$html .= '</form>';
		$html .= '<h2 class="ab-card__title" id="ab-fine-title">' . esc_html__( 'Switch single tools on and off', 'alphabridge-mcp' ) . '</h2>';
		$html .= '<p class="ab-lead">' . esc_html__( 'Every tool is on until you switch it off here. No AI assistant sees a switched-off tool. Writing tools run only with write access on, and so do the reading ones noted “only with write access”: they read code, files, the database or logs.', 'alphabridge-mcp' ) . '</p>';
		$html .= '<p class="ab-lead ab-fine__reset">' . esc_html__( 'Switching on write access switches everything here on; what you switch off afterwards stays off until write access is switched on the next time.', 'alphabridge-mcp' ) . '</p>';
		if ( AB_MCP_Site_Mode::is_full() && AB_MCP_Settings::get( AB_MCP_Settings::KEY_LEGACY_SWITCHES, false ) ) {
			$html .= '<p class="ab-lead ab-fine__legacy">' . esc_html__( 'On this site, tools that read code, files, the database, logs or credentials and were switched off before the update that brought write access stay off until you switch them on here or switch on write access again.', 'alphabridge-mcp' ) . '</p>';
		}
		$html .= '<div class="ab-capbar">';
		$html .= '<label class="ab-capbar__item"><span class="ab-switch"><input type="checkbox" role="switch" class="ab-all-toggle"' . checked( $total > 0 && $on_total === $total, true, false ) . '><span class="ab-switch__track" aria-hidden="true"></span></span>' . esc_html__( 'All tools', 'alphabridge-mcp' ) . '</label>';
		$html .= '<input type="search" class="ab-search" placeholder="' . esc_attr__( 'Find a tool…', 'alphabridge-mcp' ) . '" aria-label="' . esc_attr__( 'Find a tool', 'alphabridge-mcp' ) . '">';
		$html .= '<span class="ab-capbar__badges">' . self::count_badges( $reads, $writes ) . '</span>';
		/* translators: 1: tools switched on, 2: all tools. */
		$html .= '<span class="ab-capbar__count">' . sprintf( esc_html__( '%1$s of %2$s on', 'alphabridge-mcp' ), '<b class="ab-on-count">' . (int) $on_total . '</b>', '<b>' . (int) $total . '</b>' ) . '<span class="ab-capbar__more" hidden></span></span>';
		$html .= '</div>';
		$html .= '<div class="ab-groups">' . $rows . '</div>';
		$html .= '<p class="ab-note ab-caps__none" hidden>' . esc_html__( 'No tool matches.', 'alphabridge-mcp' ) . '</p>';
		// AlphaBridge's tools as WordPress abilities, for the MCP adapter:
		// one switch of its own, off by default, saved with this form.
		if ( class_exists( 'AB_MCP_Own_Abilities' ) ) {
			$html .= AB_MCP_Own_Abilities::fine_html();
		}
		$html .= '<div class="ab-savebar"><button type="submit" form="ab-caps" class="ab-btn">' . esc_html__( 'Save changes', 'alphabridge-mcp' ) . '</button>';
		$html .= '<span class="ab-savebar__text" data-dirty="' . esc_attr__( 'Unsaved changes — save to apply them.', 'alphabridge-mcp' ) . '">' . esc_html__( 'New connections see the change at once. An assistant that is already connected may load the tool list again only when you connect it again.', 'alphabridge-mcp' ) . '</span></div>';
		/* translators: %d: requests per minute. */
		$html .= '<p class="ab-note">' . esc_html( sprintf( __( 'Abuse protection active: %d requests/min.', 'alphabridge-mcp' ), (int) AB_MCP_Settings::get( 'rate_limit_per_min', 120 ) ) ) . '</p>';
		$html .= '</section>';

		return $html;
	}

	/**
	 * How many tools of a main group are on, in plain text: «x of y on».
	 * admin.js keeps it current while switches change (same words), and
	 * fills the line under it with the items of an add-on in the group that
	 * are off («1 ability off»): the switch of the group moves them too.
	 *
	 * @param int $on    Tools switched on.
	 * @param int $total Tools in the group.
	 * @return string HTML, escaped.
	 */
	private function group_status( $on, $total ) {
		$state = $on <= 0 ? 'off' : ( $on >= $total ? 'on' : 'partial' );
		/* translators: 1: tools switched on, 2: all tools. */
		return '<span class="ab-group__state ab-status" data-state="' . $state . '"><span class="ab-status__count">' . esc_html( sprintf( __( '%1$s of %2$s on', 'alphabridge-mcp' ), (int) $on, (int) $total ) ) . '</span><span class="ab-status__more" hidden></span></span>';
	}

	/**
	 * The connections card: the table. How apps connect is set in the
	 * card «Connect your AI» and under «More settings». After a push the
	 * pair proves, one sentence says why the connections that came along
	 * with the staging copy are not listed (AB_MCP_Settings::tokens_left_out()),
	 * with the button «Remove old connections» (handle_tokens_left_out()),
	 * sentence 10. While the push state holds, sentence 12. Where WP_HOME is
	 * set, two more: K2 (sentence 14) while such connections lie (under
	 * the address of the copy the push state does not hold, so they apply
	 * in that request; the button or the host ends that), K1 before the
	 * role is confirmed here (a request under the address of the copy
	 * gives the record a new value, store_copy(), and what was made here
	 * since the push stops applying; a confirmation ends that).
	 *
	 * @param array $tokens Connections that apply here (AB_MCP_Settings::applying_tokens()).
	 */
	private function render_connections_card( $tokens ) {
		echo '<div class="ab-card ab-connections" id="ab-connections">';
		echo '<p class="ab-eyebrow">' . esc_html__( 'Connections', 'alphabridge-mcp' ) . '</p>';
		echo '<h2 class="ab-card__title">' . esc_html__( 'Your connections', 'alphabridge-mcp' ) . '</h2>';
		echo '<p class="ab-lead">' . esc_html__( 'Every assistant and client connected to this site.', 'alphabridge-mcp' ) . '</p>';
		$left_out = AB_MCP_Settings::tokens_left_out();
		if ( $left_out ) {
			// Sentence 10 whole only while no connection that applies here is
			// listed; beside one, only its second sentence with the button.
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-connections__left-out"><p class="ab-note">' . ( empty( $tokens ) ? esc_html__( 'Your AI is not connected to this site yet. The connections of your staging copy do not work here.', 'alphabridge-mcp' ) : esc_html__( 'The connections of your staging copy do not work here.', 'alphabridge-mcp' ) ) . ' ';
			echo wp_nonce_field( 'ab_mcp_tokens_left_out', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_tokens_left_out">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the nonce field by WordPress, the rest fixed.
			echo '<button type="submit" class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Remove old connections', 'alphabridge-mcp' ) . '</button></p></form>';
		}
		$staging = AB_MCP_Settings::get( AB_MCP_Settings::KEY_STAGING, array() );
		if ( AB_MCP_Settings::push_state( $staging ) ) {
			echo '<p class="ab-note ab-connections__older">' . esc_html__( 'After a push, check here which AIs are connected. An older copy can bring back connections you had removed.', 'alphabridge-mcp' ) . '</p>';
			if ( defined( self::$home_constant ) && $left_out ) {
				echo '<p class="ab-note ab-connections__host-copy">' . esc_html__( 'On this server the old connections may still work. Click “Remove old connections” to be safe.', 'alphabridge-mcp' ) . '</p>';
			}
			if ( defined( self::$home_constant ) && AB_MCP_Settings::staging_inherited( $staging ) ) {
				echo '<p class="ab-note ab-connections__host">' . esc_html__( 'On this server, connections you make here may stop working until you confirm whether this is your live site. Confirm it under AlphaBridge → Staging. If a connection stopped working, connect your AI again.', 'alphabridge-mcp' ) . '</p>';
			}
		}
		$this->render_connection_table( $tokens );
		echo '</div>';
	}

	/**
	 * Where the host's firewall blocks the direct sign-in: what is the case
	 * (in bold on the page) and what to do about it. The status line under
	 * «More settings» and the part of ChatGPT in the card say it, the readme's
	 * FAQ too. Nothing works by itself here: the app still holds the connector
	 * it made for the direct sign-in, so the person adds it again; and the
	 * hub is the way round a firewall that blocks more than that.
	 *
	 * @return string Unescaped text.
	 */
	private static function firewall_blocked_text() {
		return __( 'Your host’s firewall blocks the direct sign-in. ChatGPT and Codex register with the site instead.', 'alphabridge-mcp' );
	}

	/**
	 * The hub's endpoint, the second way in behind such a firewall: the
	 * app connects to the hub, the hub asks for the site's address.
	 */
	const HUB_ADDRESS = 'https://connect.alphabridge-mcp.com/mcp';

	/**
	 * Cursor's install link for the hub, as the website's «Add to Cursor»
	 * gives it: name alphabridge, config the server entry {"url": HUB_ADDRESS}
	 * in base64. No token in it: Cursor signs in through the hub, which asks
	 * for the site's address.
	 */
	const CURSOR_INSTALL = 'cursor://anysphere.cursor-deeplink/mcp/install?name=alphabridge&config=eyJ1cmwiOiJodHRwczovL2Nvbm5lY3QuYWxwaGFicmlkZ2UtbWNwLmNvbS9tY3AifQ==';

	/**
	 * What is the case behind such a firewall, in bold, and the two steps
	 * to sign in all the same: the connector anew, else through the hub.
	 * The status line and the part of ChatGPT in the card show it; the
	 * readme's FAQ says the same.
	 *
	 * @return string HTML, escaped.
	 */
	private static function firewall_blocked_html() {
		$html  = '<p class="ab-direct__status ab-direct__status--blocked"><b>' . esc_html( self::firewall_blocked_text() ) . '</b></p>';
		$html .= '<ol class="ab-direct__steps">';
		$html .= '<li>' . esc_html__( 'In the app, remove the connector for this site and add it again. The sign-in now goes through.', 'alphabridge-mcp' ) . '</li>';
		/* translators: %s: the hub's address, as code. */
		$html .= '<li>' . sprintf( esc_html__( 'If it still fails, add the connector once more, this time with this address instead of your site’s: %s. When you click Authenticate, the free AlphaBridge hub asks for your site’s address. Enter it and approve on your site as usual.', 'alphabridge-mcp' ), '<code>' . esc_html( self::HUB_ADDRESS ) . '</code>' ) . '</li>';
		return $html . '</ol>';
	}


	/**
	 * The status line for ChatGPT and Codex under the switch for the
	 * sign-in: they sign in directly (their metadata document) unless the
	 * host's firewall blocks that, the direct sign-in was switched off by
	 * the link here, or code decides (the ab_mcp_oauth_cimd filter,
	 * WP_HTTP_BLOCK_EXTERNAL; a filter that keeps it on does not lift the
	 * firewall, so the two steps follow there too). One sentence in bold says what is the case,
	 * then the last check with what it found and «Check again», then the
	 * link that switches the direct sign-in off (with the reason one would)
	 * or on again. Behind a firewall: the two steps to sign in all the
	 * same and «Check again», no link — the direct sign-in is already out
	 * of the way there. Nothing is
	 * claimed without a clear answer from the check: the direct sign-in
	 * then simply stays on.
	 *
	 * @return string HTML, escaped.
	 */
	private function direct_signin_html() {
		$on      = (bool) AB_MCP_Settings::get( 'oauth_cimd', true );
		$finding = AB_MCP_OAuth::firewall_check();
		$again   = ' <button type="submit" form="ab-firewall-form" class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Check again', 'alphabridge-mcp' ) . '</button>';
		$link    = static function ( $value, $text ) {
			return '<button type="submit" form="ab-direct-signin-form" name="direct_signin" value="' . esc_attr( $value ) . '" class="ab-linklike">' . esc_html( $text ) . '</button>';
		};
		// The link to switch the direct sign-in off, with the reason one would.
		/* translators: %s: the link «Switch the direct sign-in off». */
		$off = '<p class="ab-direct__switch">' . sprintf( esc_html__( '%s if a sign-in ends with “Not Acceptable”, or if this site must not contact other servers.', 'alphabridge-mcp' ), $link( 'off', __( 'Switch the direct sign-in off', 'alphabridge-mcp' ) ) ) . '</p>';

		$html = '<div class="ab-direct" id="ab-direct">';
		if ( has_filter( 'ab_mcp_oauth_cimd' ) ) {
			// Code decides, whatever the link says: say so, and what is in force.
			$html .= '<p class="ab-direct__status">' . esc_html( AB_MCP_OAuth::cimd_enabled() ? __( 'Code on this site (the ab_mcp_oauth_cimd filter) decides this setting; right now apps with a metadata document are accepted.', 'alphabridge-mcp' ) : __( 'Code on this site (the ab_mcp_oauth_cimd filter) decides this setting; right now apps with a metadata document are not accepted.', 'alphabridge-mcp' ) ) . '</p>';
			if ( AB_MCP_OAuth::cimd_enabled() && null !== $finding && 'blocked' === $finding['verdict'] ) {
				// The filter keeps the direct sign-in on, the firewall still
				// blocks it (the discovery metadata leaves it out all the
				// same, AB_MCP_OAuth::metadata()): the steps stay, as in 4.6.3.
				$html .= self::firewall_blocked_html() . '<p class="ab-direct__again">' . trim( $again ) . '</p>';
			}
		} elseif ( ! $on ) {
			$html .= '<p class="ab-direct__status"><b>' . esc_html__( 'You switched the direct sign-in off: ChatGPT and Codex register with the site.', 'alphabridge-mcp' ) . '</b></p>';
			$html .= '<p class="ab-direct__switch">' . $link( 'on', __( 'Switch it on', 'alphabridge-mcp' ) ) . '</p>';
		} elseif ( AB_MCP_OAuth::outbound_blocked() ) {
			$html .= '<p class="ab-direct__status">' . esc_html__( 'This site blocks requests to other servers (WP_HTTP_BLOCK_EXTERNAL in wp-config.php), so it cannot load these files and does not offer this way to connect; apps that can register with the site do that instead. To use it anyway, list the app hosts in WP_ACCESSIBLE_HOSTS and switch it on with the ab_mcp_oauth_cimd filter.', 'alphabridge-mcp' ) . '</p>';
		} elseif ( null !== $finding && 'blocked' === $finding['verdict'] ) {
			// The direct sign-in is already out of the way here: no link to
			// switch it off, only the steps and the check.
			$html .= self::firewall_blocked_html() . '<p class="ab-direct__again">' . trim( $again ) . '</p>';
		} else {
			$html .= '<p class="ab-direct__status"><b>' . esc_html__( 'ChatGPT and Codex sign in without registering first.', 'alphabridge-mcp' ) . '</b> ';
			if ( null === $finding ) {
				$html .= esc_html__( 'Not checked yet.', 'alphabridge-mcp' );
			} else {
				/* translators: 1: date and time of the last check, 2: what it found. */
				$html .= esc_html( sprintf( __( 'Checked %1$s: %2$s', 'alphabridge-mcp' ), self::check_datetime( $finding['checked'] ), 'open' === $finding['verdict'] ? __( 'works.', 'alphabridge-mcp' ) : __( 'no clear result; this stays on.', 'alphabridge-mcp' ) ) );
			}
			$html .= $again . '</p>';
			$html .= $off;
		}
		return $html . '</div>';
	}

	/**
	 * The time of the last check, in the site's time zone: «12 Oct 2026,
	 * 10:48».
	 *
	 * @param int $ts Unix timestamp.
	 * @return string Unescaped text.
	 */
	private static function check_datetime( $ts ) {
		/* translators: date and time format for PHP date(), for the time of the last firewall check; see https://www.php.net/manual/datetime.format.php */
		$text = wp_date( _x( 'j M Y, H:i', 'date and time of the last check', 'alphabridge-mcp' ), (int) $ts );
		return is_string( $text ) ? $text : '—';
	}

	/**
	 * The connections table (label, access, token, expiry, last used, actions).
	 * Just the table — connections are created in the connect card above.
	 *
	 * @param array $tokens Tokens.
	 */
	private function render_connection_table( $tokens ) {
		echo '<div class="ab-table-wrap"><table class="ab-table"><thead><tr><th scope="col">' . esc_html__( 'Label', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Access', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Token', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Expires', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Last used', 'alphabridge-mcp' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'alphabridge-mcp' ) . '</span></th></tr></thead><tbody class="ab-conn-rows">';
		echo '<tr class="ab-empty-row"' . ( empty( $tokens ) ? '' : ' hidden' ) . '><td colspan="6"><em>' . esc_html__( 'No connections yet — pick your assistant at the top and follow the steps.', 'alphabridge-mcp' ) . '</em></td></tr>';
		$older = AB_MCP_Settings::older_of_same_app( $tokens );
		foreach ( $tokens as $t ) {
			$is_older = isset( $t['hash'] ) && isset( $older[ (string) $t['hash'] ] );
			echo $this->connection_row_html( $t, $is_older ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside connection_row_html().
		}
		echo '</tbody></table></div>';
		echo '<p class="ab-note">' . esc_html__( 'Rotate re-issues a connection’s token (the old one stops working at once). Delete removes it.', 'alphabridge-mcp' ) . '</p>';
	}

	/**
	 * One connections-table row for a stored token entry. Shared by the initial
	 * render and by the ajax create/rotate response so a new or rotated row can be
	 * inserted in place without a reload. Everything is escaped here.
	 *
	 * The five cells before the actions carry no attributes; the tests read them
	 * as plain cells.
	 *
	 * @param array $t        Token entry (hash, prefix, label, scope, expires, last_used).
	 * @param bool  $is_older The same app has a newer connection for the same
	 *                        user (AB_MCP_Settings::older_of_same_app()).
	 * @return string A single <tr>…</tr>.
	 */
	private function connection_row_html( $t, $is_older = false ) {
		$scope_labels = array(
			'read'    => __( 'Read', 'alphabridge-mcp' ),
			'content' => __( 'Content', 'alphabridge-mcp' ),
			'full'    => __( 'Full', 'alphabridge-mcp' ),
		);
		// last_used and expires are stored as time(), UTC timestamps, and shown
		// as the site's date and time in digits, like the log below. They used
		// to read «%s ago» and «in %s» around human_time_diff(): WordPress
		// translates the time span, the words around it need this plugin's own
		// language pack, and without one a German site read «2 Wochen ago».
		$used      = ! empty( $t['last_used'] ) ? self::site_datetime( (int) $t['last_used'] ) : '—';
		$scope_key = isset( $t['scope'] ) && isset( $scope_labels[ $t['scope'] ] ) ? (string) $t['scope'] : 'full';
		$exp       = isset( $t['expires'] ) ? (int) $t['expires'] : 0;
		if ( $exp <= 0 ) {
			$exp_txt = '<span class="ab-muted">' . esc_html__( 'never', 'alphabridge-mcp' ) . '</span>';
		} elseif ( time() > $exp ) {
			$exp_txt = '<span class="ab-bad">' . esc_html__( 'expired', 'alphabridge-mcp' ) . '</span>';
		} else {
			$exp_txt = esc_html( self::site_datetime( $exp ) );
		}
		$hash = isset( $t['hash'] ) ? (string) $t['hash'] : '';

		$html = '<tr data-hash="' . esc_attr( $hash ) . '"><td><strong>' . esc_html( ! empty( $t['label'] ) ? $t['label'] : '—' ) . '</strong>';
		if ( $is_older ) {
			// A hint, not a verdict: the older connection may still be in use.
			$html .= '<br><span class="description ab-older">' . esc_html__( 'The same app connected again later. Compare “Last used” before you delete this older connection.', 'alphabridge-mcp' ) . '</span>';
		}
		$html .= '</td>';
		$html .= '<td><span class="ab-pill ab-pill--' . esc_attr( $scope_key ) . '">' . esc_html( $scope_labels[ $scope_key ] ) . '</span></td>';
		$html .= '<td><code>' . esc_html( isset( $t['prefix'] ) ? $t['prefix'] : '' ) . '…</code></td>';
		$html .= '<td>' . $exp_txt . '</td>';
		$html .= '<td>' . esc_html( $used ) . '</td>';
		$html .= '<td class="ab-actions">';
		// Rotate reveals a new secret, so it runs over ajax like create.
		$html .= '<button type="button" class="ab-btn ab-btn--ghost ab-btn--sm ab-rotate" data-hash="' . esc_attr( $hash ) . '" data-confirm="' . esc_attr__( 'Issue a new secret for this connection? The current token stops working immediately.', 'alphabridge-mcp' ) . '">' . esc_html__( 'Rotate', 'alphabridge-mcp' ) . '</button> ';
		// Delete reveals nothing, so it stays a plain nonce-protected form post.
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-confirm-form" data-confirm="' . esc_attr__( 'Delete connection?', 'alphabridge-mcp' ) . '">';
		$html .= wp_nonce_field( 'ab_mcp_token', '_wpnonce', true, false );
		$html .= '<input type="hidden" name="action" value="ab_mcp_token"><input type="hidden" name="delete_token" value="' . esc_attr( $hash ) . '"><button class="ab-btn ab-btn--ghost ab-btn--sm ab-btn--danger">' . esc_html__( 'Delete', 'alphabridge-mcp' ) . '</button></form></td></tr>';

		return $html;
	}

	/**
	 * Audit log card.
	 */
	private function render_audit() {
		echo '<div class="ab-card ab-log" id="ab-log">';
		echo '<p class="ab-eyebrow">' . esc_html__( 'Log', 'alphabridge-mcp' ) . '</p>';
		echo '<h2 class="ab-card__title">' . esc_html__( 'Recent tool calls', 'alphabridge-mcp' ) . '</h2>';
		echo '<p class="ab-lead">' . esc_html__( 'Tool calls are always logged.', 'alphabridge-mcp' ) . '</p>';
		$log = AB_MCP_Audit_Log::recent( 15 );
		echo '<div class="ab-table-wrap"><table class="ab-table"><thead><tr><th scope="col">' . esc_html__( 'Time', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Tool', 'alphabridge-mcp' ) . '</th><th scope="col">' . esc_html__( 'Status', 'alphabridge-mcp' ) . '</th></tr></thead><tbody>';
		if ( empty( $log ) ) {
			echo '<tr><td colspan="3"><em>' . esc_html__( 'No entries yet.', 'alphabridge-mcp' ) . '</em></td></tr>';
		}
		// The stored status stays the word in code; the table shows it in the
		// site's language. A status this list does not know is shown as stored.
		$statuses = array(
			'ok'     => _x( 'ok', 'status of a tool call in the log', 'alphabridge-mcp' ),
			'denied' => _x( 'denied', 'status of a tool call in the log', 'alphabridge-mcp' ),
			'error'  => _x( 'error', 'status of a tool call in the log', 'alphabridge-mcp' ),
			// «Staging first» answered instead of the tool (AB_MCP_Staging_Gate).
			'held'   => _x( 'held', 'status of a tool call in the log', 'alphabridge-mcp' ),
		);
		/* translators: date and time of a log entry, with seconds; a format of PHP's date(). */
		$format = _x( 'Y-m-d H:i:s', 'date and time format with seconds', 'alphabridge-mcp' );
		foreach ( $log as $row ) {
			$dot = 'ok' === $row['status'] ? 'ab-dot' : ( in_array( $row['status'], array( 'denied', 'held' ), true ) ? 'ab-dot ab-dot--warn' : 'ab-dot ab-dot--bad' );
			// ts is time(), a UTC timestamp. wp_date() shows it in the site's
			// timezone, like every other date in WordPress. date_i18n() reads its
			// argument as a timestamp already shifted to local time and printed
			// the UTC clock instead.
			$status = isset( $statuses[ $row['status'] ] ) ? $statuses[ $row['status'] ] : $row['status'];
			// A call that came through the MCP adapter (AB_MCP_Own_Abilities), not a connection.
			$via = isset( $row['via'] ) && 'ability' === $row['via'] ? ' <span class="ab-log__via">' . esc_html__( 'via the MCP Adapter', 'alphabridge-mcp' ) . '</span>' : '';
			echo '<tr><td>' . esc_html( wp_date( $format, (int) $row['ts'] ) ) . '</td><td><code>' . esc_html( $row['tool'] ) . '</code>' . $via . '</td><td><span class="' . esc_attr( $dot ) . '" aria-hidden="true"></span> ' . esc_html( $status ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $via is built from escaped parts above.
		}
		echo '</tbody></table></div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-log__clear">';
		wp_nonce_field( 'ab_mcp_audit_clear' );
		echo '<input type="hidden" name="action" value="ab_mcp_audit_clear"><button class="ab-btn ab-btn--ghost ab-btn--sm">' . esc_html__( 'Clear log', 'alphabridge-mcp' ) . '</button></form></div>';
	}

	/**
	 * The card «Help» of «AI Connection»: the video, the guide that connects
	 * step by step and all tools on the website; the invitation to the
	 * affiliate programme; boxes from add-ons (until O1 in a side column,
	 * which the page no longer has).
	 *
	 * @return string HTML; add-on boxes escape their own output.
	 */
	private function help_card_html() {
		ob_start();
		/**
		 * Add-ons render boxes in the card «Help» of «AI Connection» here,
		 * below the invitation to the affiliate programme — the Pro add-on's
		 * affiliate box, for one. Until O1 the side column of the page.
		 *
		 * @since 4.3.10
		 */
		do_action( 'ab_mcp_admin_side_boxes' );
		$addons = (string) ob_get_clean();

		$new_tab = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span>';
		$links   = array(
			array( self::video_url(), '<span aria-hidden="true">▶</span> ' . esc_html__( 'Watch the video', 'alphabridge-mcp' ) ),
			array( 'https://www.alphabridge-mcp.com/connector.html', esc_html__( 'Step-by-step guide', 'alphabridge-mcp' ) ),
			array( 'https://www.alphabridge-mcp.com/docs', esc_html__( 'All tools', 'alphabridge-mcp' ) ),
		);

		$html  = '<div class="ab-card ab-help"><h2 class="ab-card__title">' . esc_html__( 'Help', 'alphabridge-mcp' ) . '</h2><p class="ab-help__links">';
		foreach ( $links as $l ) {
			$html .= '<a class="ab-btn ab-btn--ghost" href="' . esc_url( $l[0] ) . '" target="_blank" rel="noopener">' . $l[1] . $new_tab . '</a>';
		}
		$html .= '</p>' . $this->affiliate_invite_html() . $addons . '</div>';

		return $html;
	}

	/**
	 * One line that invites to the affiliate programme, or ''.
	 *
	 * Like the card «AlphaBridge Pro» it stands only on the plugin's OWN pages
	 * (WordPress.org guideline 11). It links to the programme's page on the
	 * product website, which carries the current terms and how to apply; the
	 * address has no query and so no tracking. The commission is paid on Pro and
	 * Agency sales, never on this free plugin, and the line says so.
	 *
	 * The line names no rate (decision of 26.10.2026: the commission is not held
	 * under every customer's nose). It says that one can become an affiliate and
	 * profit from a recommendation; the rate and the terms stand on the
	 * programme's page. So a change of the terms at Freemius needs no release.
	 *
	 * Where the Pro add-on reads the site's own affiliate state from Freemius,
	 * its box on ab_mcp_admin_side_boxes, in the card «Help» (figures,
	 * invitation or pending application)
	 * takes this line's place. From Pro 4.5.14 the add-on answers the filter
	 * `ab_mcp_affiliate_invite`; an older Pro that already hangs its affiliate
	 * box on that hook has no answer, so the line then stays away rather
	 * than stand next to that box.
	 *
	 * @return string HTML, escaped.
	 */
	private function affiliate_invite_html() {
		/**
		 * Whether the card «Help» shows the invitation to the affiliate programme.
		 *
		 * @since 4.3.11
		 *
		 * @param bool $show False wherever the Pro add-on's affiliate box (ab_mcp_pro_aff_side_box)
		 *                   hangs on ab_mcp_admin_side_boxes, true everywhere else. From Pro 4.5.14 the
		 *                   add-on gives its own answer.
		 */
		$show = (bool) apply_filters( 'ab_mcp_affiliate_invite', false === has_action( 'ab_mcp_admin_side_boxes', 'ab_mcp_pro_aff_side_box' ) );
		if ( ! $show ) {
			return '';
		}

		$html  = '<div class="ab-invite">';
		$html .= '<span class="ab-invite__icon">' . self::icon( 'gift', 20 ) . '</span>';
		$html .= '<p><strong>' . esc_html__( 'Recommend AlphaBridge and profit.', 'alphabridge-mcp' ) . '</strong> ';
		$html .= esc_html__( 'As an affiliate you profit from every Pro and Agency purchase made through your link.', 'alphabridge-mcp' );
		$html .= ' <a class="ab-more" href="' . esc_url( 'https://www.alphabridge-mcp.com/affiliates.html' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Become an affiliate', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * The card «AlphaBridge Pro», or '' where Pro already runs: on «AI
	 * Connection» after the switch (decision 16:56:06: on both pages, without
	 * a ✕, F7 A). What the separately sold Pro adds, in two columns side by
	 * side (what the AI works on, what the staging copy gains; decision of
	 * 19.12.2026 23:42:49), «Get Pro» and the two prices under it; no trial
	 * (there is none). One card per page, complete; a smaller hint at one
	 * place is pro_hint_html().
	 *
	 * Allowed on the plugin's OWN pages (WordPress.org guidelines 5, 8, 9,
	 * 11): it advertises a separately distributed product and says that
	 * nothing in THIS plugin is limited; no feature here is shown locked, no
	 * pop-up, no counter, no deadline, nothing outside these pages. Its look
	 * comes from assets/admin.css, which ships with the plugin; nothing loads
	 * from outside, and nothing is installed from here.
	 *
	 * «Get Pro» opens the Freemius checkout of the Pro plan for the yearly
	 * price, each price the checkout of its interval (decision F5 B, Thomas
	 * 16:39:25 «ein Button, wo man direkt zum Kaufen von Pro kommt»); each in
	 * a new tab. The query says only the billing cycle and carries no
	 * tracking and no referral.
	 *
	 * The card has no id: it is the same card on both pages, and every id of
	 * a page belongs to that page (AB_MCP_Guidance::STAGING_ANCHORS).
	 *
	 * A site whose add-on reports a Pro or Agency licence or a trial of Pro
	 * through `ab_mcp_site_edition` is not offered what it already has or
	 * tries right now (pro_offered()).
	 *
	 * @return string HTML, escaped.
	 */
	private function pro_card_html() {
		if ( ! self::pro_offered() ) {
			return '';
		}

		$checkout = self::PRO_CHECKOUT;
		$new_tab  = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span>';
		$link     = static function ( $cycle, $label, $class = '' ) use ( $checkout, $new_tab ) {
			return '<a' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' href="' . esc_url( $checkout . '?billing_cycle=' . $cycle ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . $new_tab . '</a>';
		};
		$columns  = array(
			__( 'Your AI works on', 'alphabridge-mcp' )  => array(
				__( 'Theme files and design', 'alphabridge-mcp' ),
				__( 'PHP code and snippets, undone at once if the check finds a critical error', 'alphabridge-mcp' ),
				__( 'Plugin files and plugin settings', 'alphabridge-mcp' ),
				__( 'Database', 'alphabridge-mcp' ),
			),
			__( 'Your staging copy', 'alphabridge-mcp' ) => array(
				__( 'Design, plugins and settings go live too', 'alphabridge-mcp' ),
				__( 'Share without time limit', 'alphabridge-mcp' ),
				__( 'Up to 10 restore points, kept until you remove them', 'alphabridge-mcp' ),
				__( 'Your AI can put the copy live for you', 'alphabridge-mcp' ),
			),
		);

		$html  = '<section class="ab-card ab-procard" aria-label="AlphaBridge Pro"><div class="ab-procard__text">';
		$html .= '<p class="ab-procard__eyebrow">AlphaBridge Pro</p>';
		$html .= '<h2 class="ab-procard__title">' . esc_html__( 'Let your AI run the whole site', 'alphabridge-mcp' ) . '</h2>';
		$html .= '<p class="ab-procard__lead">' . esc_html__( 'With Pro you get more for your site and for your copy:', 'alphabridge-mcp' ) . '</p>';
		$html .= '<div class="ab-procard__cols">';
		foreach ( $columns as $head => $items ) {
			$html .= '<div class="ab-procard__col"><h3 class="ab-procard__head">' . esc_html( $head ) . '</h3><ul class="ab-procard__list">';
			foreach ( $items as $item ) {
				$html .= '<li>' . esc_html( $item ) . '</li>';
			}
			$html .= '</ul></div>';
		}
		$html .= '</div></div><div class="ab-procard__buy">';
		$html .= $link( 'annual', __( 'Get Pro', 'alphabridge-mcp' ), 'ab-procard__cta' );
		$html .= '<p class="ab-procard__price">' . sprintf(
			/* translators: 1: link with the yearly price, 2: link with the monthly price. */
			esc_html( _x( '%1$s or %2$s', 'the two prices of Pro', 'alphabridge-mcp' ) ),
			/* translators: yearly price of AlphaBridge MCP Pro in US dollars; keep the amount. */
			$link( 'annual', __( '$99/year', 'alphabridge-mcp' ) ),
			/* translators: monthly price of AlphaBridge MCP Pro in US dollars; keep the amount. */
			$link( 'monthly', __( '$19/month', 'alphabridge-mcp' ) )
		) . '</p></div>';
		$html .= '<p class="ab-procard__note">' . esc_html__( 'A separate plugin. Everything in this free plugin is complete on its own and stays fully functional without it.', 'alphabridge-mcp' ) . '</p>';
		$html .= '</section>';

		return $html;
	}

	/**
	 * The card «Restore points» (S1, E): only on a site whose role staging
	 * is confirmed here, outside a network, right before the card
	 * «AlphaBridge Pro» (PB11), whether undo is on or off (F5). Where points
	 * do not hold here, one sentence says why and what to do (no pair 44,
	 * no tables 52, not InnoDB 45, an older database server: before any
	 * click). Otherwise the first point of the copy where it is missing
	 * (F2 A), the head (sentences 2 and 3), what came of the last «Back
	 * to» (G 6: sentence 33 while it runs, then 30 or 32 from the stored
	 * result, or 49 where its time ended without one), sentence 35 where
	 * the restore points are full, a row for each point, newest first (an
	 * incomplete one says sentence 46), «Save this state» (closed when all
	 * are used, sentence 15, and while the copy goes back), the notes of
	 * points that expired (16) or ended (47), and sentence 17 with «Get
	 * Pro» only where pro_offered(). Where more points stand than hold
	 * here, because Pro ended, the head says how many stand (SP1) and the
	 * line under «Save this state» down to how many to remove (SP2). That
	 * line, or sentence 15, does not stand while the copy goes back, when
	 * ✕ is closed (restore_points_no_room()).
	 *
	 * @return string HTML, escaped.
	 */
	private function restore_points_card_html() {
		if ( is_multisite() || AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return '';
		}
		return self::restore_points_head() . self::restore_points_body( AB_MCP_Copy_Board::points() ) . '</section>';
	}

	/**
	 * The beginning of the card «Restore points», on the copy and on its
	 * live site.
	 *
	 * @return string HTML, escaped.
	 */
	private static function restore_points_head() {
		return '<section class="ab-card ab-rp" id="' . self::POINTS . '" aria-labelledby="ab-restore-points-title">'
			. '<h2 class="ab-card__title" id="ab-restore-points-title">' . esc_html__( 'Restore points', 'alphabridge-mcp' ) . '</h2>';
	}

	/**
	 * What the card «Restore points» shows (restore_points_card_html()), from
	 * the list AB_MCP_Copy_Board::points() gives: on the staging copy its own,
	 * on the live site the one the copy sent (copy_points_html()).
	 *
	 * @param array  $list The list.
	 * @param string $live On the live site the fields each of its forms
	 *                     carries, HTML, escaped: its forms go to
	 *                     handle_copy_board() and name a point by its id.
	 *                     '' on the copy.
	 * @return string HTML, escaped.
	 */
	private static function restore_points_body( array $list, $live = '' ) {
		$html = '';
		$say  = self::restore_points_obstacle( $list );
		if ( array() !== $say ) {
			$html .= '<p class="ab-rp__state">' . esc_html( $say[0] ) . '</p>';
			if ( isset( $say[1] ) ) {
				$html .= '<p class="ab-rp__note">' . esc_html( $say[1] ) . '</p>';
			}
			return $html;
		}
		$max   = $list['max'];
		$count = count( $list['points'] );
		$going = 'going' === $list['back'];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which point the question is about; nothing is changed.
		$asked = isset( $_GET['ab_rp_remove'] ) ? sanitize_key( wp_unslash( $_GET['ab_rp_remove'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which point the question is about; nothing is changed.
		$back  = isset( $_GET['ab_rp_back'] ) ? sanitize_key( wp_unslash( $_GET['ab_rp_back'] ) ) : '';
		$html .= '<p class="ab-rp__lead">' . esc_html(
			$count > $max
				/* translators: %d: restore points that stand; always more than one. */
				? sprintf( __( '%d restore points.', 'alphabridge-mcp' ), $count )
				/* translators: 1: restore points that stand, 2: how many there may be. */
				: sprintf( __( '%1$d of %2$d used.', 'alphabridge-mcp' ), $count, $max )
		) . ' ' . (
			'' === $live
				? esc_html__( 'Go back to a restore point to undo changes made on this copy since then.', 'alphabridge-mcp' )
				: esc_html__( 'Go back to a restore point to undo changes made on the copy since then.', 'alphabridge-mcp' )
		) . '</p>';
		$html .= self::restore_points_outcome( $list, '' !== $live );
		if ( $list['first'] ) {
			// B5 after Codex: the first point could not be set.
			$html .= '<p class="ab-rp__state">' . esc_html__( 'The first restore point of this copy could not be saved. Reload this page. If this message stays, reload it again later.', 'alphabridge-mcp' ) . '</p>';
			$html .= '<p class="ab-rp__note">' . esc_html__( 'Technical detail: the first restore point could not be written to the database of this site.', 'alphabridge-mcp' ) . '</p>';
		}
		if ( 'full' === $list['room'] ) {
			$html .= '<p class="ab-rp__state">' . esc_html__( 'The storage space for restore points is full. Your AI cannot change this copy until you remove a restore point.', 'alphabridge-mcp' ) . '</p>';
		} elseif ( 'unread' === $list['room'] ) {
			// B6: the room cannot be counted, and the gate is closed.
			$html .= '<p class="ab-rp__state">' . esc_html__( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' ) . '</p>';
		}
		if ( 0 !== $count ) {
			$html .= '<ul class="ab-rp__list">';
			foreach ( $list['points'] as $point ) {
				$key   = (string) ( '' === $live ? $point['number'] : $point['id'] );
				$html .= self::restore_point_row(
					$point,
					$key,
					array(
						'live'   => $live,
						'locked' => $going,
						'remove' => $asked === $key,
						'back'   => $back === $key,
					)
				);
			}
			$html .= '</ul>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ab-rp__save">'
			. ( '' !== $live ? $live . '<input type="hidden" name="preview" value="point_save">' : wp_nonce_field( 'ab_mcp_restore_point_save', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="ab_mcp_restore_point_save">' )
			. '<button type="submit" class="ab-btn"' . ( $count >= $max || $going ? ' disabled' : '' ) . '>' . esc_html__( 'Save this state', 'alphabridge-mcp' ) . '</button></form>';
		$say   = $going ? '' : self::restore_points_no_room( $count, $max );
		if ( '' !== $say ) {
			$html .= '<p class="ab-rp__note">' . esc_html( $say ) . '</p>';
		}
		if ( $list['expired'] > 0 ) {
			/* translators: 1: restore points, 2: days they were kept. */
			$html .= '<p class="ab-rp__note">' . esc_html( sprintf( _n( '%1$d restore point expired after %2$d days.', '%1$d restore points expired after %2$d days.', $list['expired'], 'alphabridge-mcp' ), $list['expired'], $list['expired_days'] ) ) . '</p>';
		}
		if ( $list['ended'] > 0 ) {
			/* translators: 1: restore points, 2: date and time they ended. */
			$html .= '<p class="ab-rp__note">' . esc_html( sprintf( _n( '%1$d restore point ended on %2$s, because changes were not recorded for a while.', '%1$d restore points ended on %2$s, because changes were not recorded for a while.', $list['ended'], 'alphabridge-mcp' ), $list['ended'], self::check_datetime( $list['ended_at'] ) ) ) . '</p>';
		}
		if ( $list['offer'] ) {
			$html .= '<p class="ab-rp__pro">' . esc_html__( 'Free keeps 3 restore points for 7 days each. Pro keeps 10, until you remove them.', 'alphabridge-mcp' ) . ' <a href="' . esc_url( self::PRO_CHECKOUT . '?billing_cycle=annual' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'alphabridge-mcp' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></p>';
		}
		return $html;
	}

	/**
	 * Why «Save this state» saves no new point, for the card and for the
	 * note of a refused click: all are used (sentence 15); or, where more
	 * stand than hold here, because Pro ended, how many there is room for
	 * and down to how many to remove (SP2). Nothing where there is room;
	 * and not to be asked while the copy goes back: ✕ is closed then.
	 *
	 * @param int $count How many stand.
	 * @param int $max   How many there may be.
	 * @return string Unescaped text; '' for nothing to say.
	 */
	private static function restore_points_no_room( $count, $max ) {
		if ( $count < $max ) {
			return '';
		}
		if ( $count > $max ) {
			/* translators: 1: how many restore points there is room for without Pro, 2: how many may be left so that a new one can be saved (one less). */
			return sprintf( __( 'Without Pro there is room for %1$d restore points. To save a new one, remove restore points with ✕ until only %2$d are left.', 'alphabridge-mcp' ), $max, $max - 1 );
		}
		/* translators: %d: how many restore points there may be. */
		return sprintf( __( 'All %d restore points are used. Remove one with ✕ to save a new one.', 'alphabridge-mcp' ), $max );
	}

	/**
	 * What came of the last «Back to», as the card says it (G 6), also
	 * where the answer of the click was lost: sentence 33 while the copy
	 * goes back; sentence 49 where «going» stands with its time over and no
	 * result of its run (it rolled back, or its process ended); else
	 * sentence 30 (nothing stayed) or 32 with the numbers of the stored
	 * result. Nothing before the first run, and after a point saved by
	 * hand. While the copy goes back, the page of the live site asks it again
	 * by itself, and says what stands in the mark where no answer comes
	 * (data-ab-rp-going, admin.js).
	 *
	 * @param array $list AB_MCP_Copy_Board::points().
	 * @param bool  $live Whether the card stands on the live site.
	 * @return string HTML, escaped.
	 */
	private static function restore_points_outcome( array $list, $live ) {
		$when = self::check_datetime( $list['back_time'] );
		if ( 'going' === $list['back'] ) {
			/* translators: %s: date and time of the restore point. */
			return '<p class="ab-rp__state" role="status"' . ( $live ? ' data-ab-rp-going="' . esc_attr( self::share_said( 'unclear' ) ) . '"' : '' ) . '>' . esc_html( sprintf( __( 'Going back to %s …', 'alphabridge-mcp' ), $when ) ) . '</p>';
		}
		if ( 'failed' === $list['back'] ) {
			return '<p class="ab-rp__state">' . esc_html__( 'Going back did not work. Nothing was changed. Try again under AlphaBridge → Staging.', 'alphabridge-mcp' ) . '</p>';
		}
		if ( 'done' !== $list['back'] ) {
			return '';
		}
		return '<p class="ab-rp__state">' . esc_html(
			0 === $list['kept']
				/* translators: 1: date and time of the restore point, 2: what was put back (pages, posts, products, categories, settings), 3: posts moved to the trash. */
				? sprintf( __( 'Done: the copy is back at %1$s. Put back: %2$d. Moved to the trash: %3$d.', 'alphabridge-mcp' ), $when, $list['written'], $list['trash'] )
				/* translators: 1: date and time of the restore point, 2: what was put back (pages, posts, products, categories, settings), 3: posts moved to the trash, 4: what stayed as it is. */
				: sprintf( __( 'Done: the copy is back at %1$s. Put back: %2$d. Moved to the trash: %3$d. Stayed as they are: %4$d. These can be new or deleted images, new pages and posts if the trash is turned off, or pages and posts changed straight in the database.', 'alphabridge-mcp' ), $when, $list['written'], $list['trash'], $list['kept'] )
		) . '</p>';
	}

	/**
	 * Why points do not hold on this staging copy, as the card says it: the
	 * line for the person and, where the database lacks something, a second
	 * technical line; array() where they hold.
	 *
	 * @param array $obstacle AB_MCP_Copy_Board::points(): why, table, engine.
	 * @return string[] Unescaped lines.
	 */
	private static function restore_points_obstacle( array $obstacle ) {
		switch ( $obstacle['why'] ) {
			case 'unread':
				return array( __( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' ) );
			case 'pair':
				return array( __( 'Restore points work once this copy is connected to your live site. Connect it under More settings → Role of this site on this page.', 'alphabridge-mcp' ) );
			case 'tables':
				return array( self::restore_points_host_first(), __( 'Technical detail: the database did not create the two tables of the restore points. The database user needs the right CREATE TABLE.', 'alphabridge-mcp' ) );
			case 'engine':
				/* translators: 1: name of a database table, 2: its engine (MyISAM, for example). */
				return array( self::restore_points_host_first(), sprintf( __( 'Technical detail: the database table %1$s uses %2$s. Restore points need InnoDB (ALTER TABLE %1$s ENGINE=InnoDB).', 'alphabridge-mcp' ), $obstacle['table'], $obstacle['engine'] ) );
			case 'server':
				return array( self::restore_points_host_first(), __( 'Technical detail: restore points need MySQL 5.7.5 or newer, or MariaDB 10.0.2 or newer.', 'alphabridge-mcp' ) );
		}
		return array();
	}

	/**
	 * The line for the person where the database keeps restore points from
	 * working on this copy; the line «Technical detail» follows it.
	 *
	 * @return string Unescaped text.
	 */
	private static function restore_points_host_first() {
		return __( 'Restore points do not work on this copy yet: its database lacks something they need. Once it is there, reload this page and try again.', 'alphabridge-mcp' );
	}

	/**
	 * A row of the card: when, how long it stays, who set it and how much
	 * changed since, «Back to <time>» (not on an incomplete point, which
	 * says sentence 46 instead of who and how much) and ✕. Each button
	 * sends its form without the field of the question: the page that
	 * comes back asks (no JavaScript needed). Beside them each question
	 * waits hidden, shown at once by a click with JavaScript (T7), or
	 * shown as it stands where the page asks about this point; only its
	 * «Yes» sends the form with the field. While the copy goes back the
	 * buttons are closed and nothing asks (G 6). On the live site the
	 * question of «Back to» stands only where the copy just gave its numbers
	 * (asked_back()), so its button always asks the copy.
	 *
	 * @param array  $point One of the points of AB_MCP_Copy_Board::points().
	 * @param string $key   What names it: its number, on the live site its id.
	 * @param array  $how   live: the fields of the live site; locked: the copy
	 *                      goes back; remove, back: the page asks about that.
	 * @return string HTML, escaped.
	 */
	private static function restore_point_row( array $point, $key, array $how ) {
		$when = self::check_datetime( $point['time'] );
		$live = '' !== $how['live'];
		$back = 0 === $point['incomplete'];
		if ( $point['incomplete'] > 0 ) {
			/* translators: %s: date and time of the change that could not be recorded. */
			$small = sprintf( __( 'incomplete: a change on %s was not recorded. You cannot go back to this point. Remove it with ✕.', 'alphabridge-mcp' ), self::check_datetime( $point['incomplete'] ) );
		} else {
			$small  = AB_MCP_Restore_Points::ORIGIN_HAND === $point['origin'] ? __( 'saved by you', 'alphabridge-mcp' ) : __( 'when the copy was made', 'alphabridge-mcp' );
			$small .= null === $point['changes'] ? '' : ' · ' . ( 0 === $point['changes']
				? __( 'nothing changed since', 'alphabridge-mcp' )
				/* translators: %d: pages, posts and other objects changed or made since the restore point. */
				: sprintf( _n( '%d change since then', '%d changes since then', $point['changes'], 'alphabridge-mcp' ), $point['changes'] ) );
		}
		$key    = esc_attr( $key );
		$post   = ' method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		$named  = '<input type="hidden" name="point" value="' . $key . '">';
		$closed = $how['locked'] ? ' disabled' : '';
		$html   = '<li class="ab-rp__point"><span class="ab-rp__time">' . esc_html( $when ) . '</span> <span class="ab-rp__left">' . esc_html( self::restore_point_left( $point['expires'] ) ) . '</span> <span class="ab-rp__small">' . esc_html( $small ) . '</span>';
		if ( $back ) {
			/* translators: %s: date and time of the restore point. */
			$label = esc_html( sprintf( __( 'Back to %s', 'alphabridge-mcp' ), $when ) );
			$html .= '<form id="ab-rp-back-' . $key . '"' . $post . ' class="ab-rp__back">' . ( $live
				? $how['live'] . '<input type="hidden" name="preview" value="point_ask">' . $named . '<button type="submit" class="ab-btn ab-btn--ghost"' . $closed . '>' . $label
				: '<input type="hidden" name="action" value="ab_mcp_restore_point_back">' . $named . wp_nonce_field( 'ab_mcp_restore_point_back_' . $key, '_wpnonce', true, false ) . '<button type="submit" class="ab-btn ab-btn--ghost ab-rp__open" data-ask="ab-rp-ask-back-' . $key . '" aria-controls="ab-rp-ask-back-' . $key . '" aria-expanded="' . ( $how['back'] && ! $how['locked'] ? 'true' : 'false' ) . '"' . $closed . '>' . $label ) . '</button></form>';
		}
		$label = __( 'Remove restore point', 'alphabridge-mcp' );
		$html .= '<form id="ab-rp-remove-' . $key . '"' . $post . ' class="ab-rp__remove">'
			. ( $live ? $how['live'] . '<input type="hidden" name="preview" value="point_remove">' . $named : '<input type="hidden" name="action" value="ab_mcp_restore_point_remove">' . $named . wp_nonce_field( 'ab_mcp_restore_point_remove_' . $key, '_wpnonce', true, false ) )
			. '<button type="submit" class="ab-rp__x ab-rp__open" data-ask="ab-rp-ask-remove-' . $key . '" aria-controls="ab-rp-ask-remove-' . $key . '" aria-expanded="' . ( $how['remove'] && ! $how['locked'] ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . $closed . '>✕</button></form>';
		if ( $how['locked'] ) {
			return $html . '</li>';
		}
		if ( $back && ! $live ) {
			$html .= self::restore_point_back_ask( $key, $when, AB_MCP_Restore_Points::preview( $point ), AB_MCP_Restore_Points::has_trash(), $how['back'], 'ab-rp-back-' . $key, false );
		}
		$ask = $back && $live && $how['back'] ? self::asked_back() : null;
		if ( null !== $ask && $ask['id'] === $point['id'] ) {
			$html .= '<form id="ab-rp-yes-' . $key . '"' . $post . ' hidden>' . self::copy_board_fields() . '<input type="hidden" name="shown" value="' . esc_attr( $ask['shown'] ) . '"><input type="hidden" name="preview" value="point_back">' . $named . '</form>'
				. self::restore_point_back_ask( $key, $when, $ask, $ask['bin'], true, 'ab-rp-yes-' . $key, true );
		}
		$html .= '<div class="ab-rp__ask" id="ab-rp-ask-remove-' . $key . '"' . ( $how['remove'] ? '' : ' hidden' ) . '><p><strong>' . esc_html__( 'Remove this restore point?', 'alphabridge-mcp' ) . '</strong> ' . esc_html(
			sprintf(
				/* translators: %s: date and time of the restore point. */
				__( 'You can then no longer go back to %s. The copy itself stays as it is.', 'alphabridge-mcp' ),
				$when
			)
		) . '</p><p>' . self::restore_point_yes( 'ab-rp-remove-' . $key, __( 'Yes, remove', 'alphabridge-mcp' ) ) . '</p></div>';
		return $html . '</li>';
	}

	/**
	 * The question before «Back to» a point (G, part 2b), from the same
	 * reckoning as the transaction (AB_MCP_Restore_Points::preview()):
	 * sentence 18, which takes the focus when the question opens (tabindex
	 * -1, admin.js), so Enter does not go back at once; 19 with what goes
	 * back or to the trash (or 20 where nothing changed); 21; 23, or 23b
	 * where this copy keeps no trash (the test of «Back to»); 24 with what
	 * stays; 25; folded under «What is not taken back» (details, no
	 * JavaScript) 48 with the line on orders and 48b; 54; «Yes, go back»
	 * and «Cancel».
	 *
	 * @param string     $key     What names the point in its row, escaped.
	 * @param string     $when    Its date and time as the card writes it.
	 * @param array|null $count   What going back would do (written, trash, kept); null where it does not read.
	 * @param bool       $bin     Whether the copy keeps a trash.
	 * @param bool       $visible Whether the page asks about it now.
	 * @param string     $form    Id of the form «Yes, go back» sends.
	 * @param bool       $live    Whether it stands on the live site, where «this copy» is «the copy».
	 * @return string HTML, escaped.
	 */
	private static function restore_point_back_ask( $key, $when, $count, $bin, $visible, $form, $live ) {
		/* translators: %s: date and time of the restore point. */
		$lines = array( '<strong class="ab-rp__title" tabindex="-1">' . esc_html( sprintf( __( 'Go back to %s?', 'alphabridge-mcp' ), $when ) ) . '</strong>' );
		$back  = null === $count ? 0 : $count['written'] + $count['trash'];
		if ( $back > 0 ) {
			/* translators: 1: what goes back or to the trash (pages, posts, products, categories, settings), 2: date and time of the restore point. */
			$lines[] = esc_html( sprintf( _n( '%1$d change made on the copy after %2$s will be taken back.', '%1$d changes made on the copy after %2$s will be taken back.', $back, 'alphabridge-mcp' ), $back, $when ) );
		} elseif ( null !== $count && 0 === $count['kept'] ) {
			/* translators: %s: date and time of the restore point. */
			$lines[] = esc_html( sprintf( __( 'Nothing was changed on the copy after %s.', 'alphabridge-mcp' ), $when ) );
		}
		$lines[] = esc_html__( 'Your live site is not touched.', 'alphabridge-mcp' );
		$lines[] = $bin
			? esc_html__( 'Pages and posts made since then go to the trash. New images stay in the media library, and deleted ones do not come back.', 'alphabridge-mcp' )
			: ( $live
				? esc_html__( 'Pages and posts made since then stay, because the trash is turned off on the copy. New images stay in the media library, and deleted ones do not come back.', 'alphabridge-mcp' )
				: esc_html__( 'Pages and posts made since then stay, because the trash is turned off on this copy. New images stay in the media library, and deleted ones do not come back.', 'alphabridge-mcp' ) );
		if ( null !== $count && $count['kept'] > 0 ) {
			/* translators: %d: what stays as it is (new or deleted images, new pages and posts on a site without trash, pages and posts changed directly in the database). */
			$lines[] = esc_html( sprintf( _n( '%d change cannot be taken back and stays.', '%d changes cannot be taken back and stay.', $count['kept'], 'alphabridge-mcp' ), $count['kept'] ) );
		}
		$lines[] = esc_html__( 'Restore points saved later are removed. This cannot be undone.', 'alphabridge-mcp' );
		return '<div class="ab-rp__ask" id="ab-rp-ask-back-' . $key . '"' . ( $visible ? '' : ' hidden' ) . '><p>' . implode( ' ', $lines ) . '</p>'
			. '<details class="ab-rp__more"><summary>' . esc_html__( 'What is not taken back', 'alphabridge-mcp' ) . '</summary><p>'
			. esc_html__( 'Image files, plugins, themes, users, comments, orders and the sales numbers of products. Settings and categories go back only where the AI changed them.', 'alphabridge-mcp' ) . ' '
			. esc_html__( 'Orders placed on the copy stay. If you cancel one of them later, its items go back into stock a second time.', 'alphabridge-mcp' ) . ' '
			. ( $live
				? esc_html__( 'Some plugins write changes straight into the database. Those changes stay. If the same page, post or product was also changed in WordPress, it goes back completely. Pages and posts added straight into the database since then also go to the trash. You can restore them from there. If the trash is turned off on the copy, new pages and posts stay.', 'alphabridge-mcp' )
				: esc_html__( 'Some plugins write changes straight into the database. Those changes stay. If the same page, post or product was also changed in WordPress, it goes back completely. Pages and posts added straight into the database since then also go to the trash. You can restore them from there. If the trash is turned off on this copy, new pages and posts stay.', 'alphabridge-mcp' ) ) . '</p></details><p><strong>'
			. esc_html__( 'Do not edit the copy until this is done.', 'alphabridge-mcp' ) . '</strong></p><p>'
			. self::restore_point_yes( $form, __( 'Yes, go back', 'alphabridge-mcp' ) ) . '</p></div>';
	}

	/**
	 * «Yes» of a question and «Cancel»: «Yes» sends the form of the row
	 * with the field of the question; «Cancel» hides the question (with
	 * JavaScript) or opens the card again.
	 *
	 * @param string $form  Id of the form of the row.
	 * @param string $label «Yes, go back» or «Yes, remove».
	 * @return string HTML, escaped.
	 */
	private static function restore_point_yes( $form, $label ) {
		return '<button type="submit" form="' . esc_attr( $form ) . '" name="confirm" value="1" class="ab-btn">' . esc_html( $label ) . '</button> <a class="ab-btn ab-btn--ghost ab-rp__cancel" href="' . esc_url( AB_MCP_Guidance::settings_url( 'ab-restore-points' ) ) . '">' . esc_html__( 'Cancel', 'alphabridge-mcp' ) . '</a>';
	}

	/**
	 * How long a point stays, in days of the site's calendar (sentences 4
	 * to 7).
	 *
	 * @param int $expires Its end; 0 for none.
	 * @return string Unescaped text.
	 */
	private static function restore_point_left( $expires ) {
		if ( 0 === (int) $expires ) {
			return __( 'kept until you remove it', 'alphabridge-mcp' );
		}
		$days = (int) round( ( strtotime( wp_date( 'Y-m-d', (int) $expires ) . ' 00:00:00 UTC' ) - strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
		if ( $days <= 0 ) {
			return __( 'expires today', 'alphabridge-mcp' );
		}
		if ( 1 === $days ) {
			return __( 'expires tomorrow', 'alphabridge-mcp' );
		}
		/* translators: %d: days until the restore point expires. */
		return sprintf( _n( '%d day left', '%d days left', $days, 'alphabridge-mcp' ), $days );
	}

	/**
	 * The small card about Pro, for one place of a page: the one bold line
	 * of what Pro brings exactly there, and «Get Pro» (the same checkout
	 * link as the card «AlphaBridge Pro», for the yearly price, in a new
	 * tab), or '' where Pro already runs (pro_offered(), as the big card).
	 * Inside the same bounds as pro_card_html(): only on this plugin's own
	 * pages, nothing shown locked, no pop-up, no deadline, no counter,
	 * nothing loaded from outside. No id: a place may hold it more than once
	 * per page. Public for Pz of the question of «Put this state live»
	 * (AB_MCP_Transfer_View, Thomas 19.12.2026: small hints about Pro as
	 * this small card).
	 *
	 * @param string $line What Pro brings at this place: translated plain text, escaped here.
	 * @return string HTML, escaped.
	 */
	public static function pro_hint_html( $line ) {
		if ( ! self::pro_offered() ) {
			return '';
		}

		return '<div class="ab-prohint"><p class="ab-prohint__line"><strong>' . esc_html( $line ) . '</strong></p>'
			. '<a class="ab-prohint__cta" href="' . esc_url( self::PRO_CHECKOUT . '?billing_cycle=annual' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'alphabridge-mcp' )
			. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'alphabridge-mcp' ) . '</span></a></div>';
	}

	/**
	 * Enqueue the script of the plugin's pages (copy buttons, the choice of
	 * assistant, the capability switches and search, the token create/rotate
	 * flow and the fold of the card «Staging») and
	 * its stylesheet — on «AI Connection» and «Staging» only
	 * (is_own_screen()).
	 *
	 * A Pro add-on before 4.16.0 loads the stylesheets of its boxes only on
	 * the hook of the old page; its boxes stand on «AI Connection» all the
	 * same (ab_mcp_admin_main_boxes, ab_mcp_admin_side_boxes). Where such an
	 * add-on runs, without ab_mcp_pro_is_core_screen(), its loaders are
	 * called here with that hook, after this plugin's stylesheet, which they
	 * build on. A newer add-on asks is_own_screen() itself.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		if ( ! self::is_own_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'ab-mcp-admin', AB_MCP_URL . 'assets/admin.css', array(), AB_MCP_VERSION );
		wp_enqueue_script(
			'ab-mcp-admin',
			AB_MCP_URL . 'assets/admin.js',
			array(),
			AB_MCP_VERSION,
			true
		);
		wp_localize_script(
			'ab-mcp-admin',
			'abMcpAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'ab_mcp_ajax' ),
				'copied'     => __( 'Copied', 'alphabridge-mcp' ),
				'working'    => __( 'Working…', 'alphabridge-mcp' ),
				'createHint' => __( 'A connection is active. Copy the token above now — it is not shown again.', 'alphabridge-mcp' ),
				'failed'     => __( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' ),
				/* translators: 1: tools switched on, 2: all tools. */
				'partial'    => __( '%1$s of %2$s on', 'alphabridge-mcp' ),
				/* translators: %s: number of abilities of other plugins switched off under Single tools. */
				'itemOff'    => _n( '%s ability off', '%s abilities off', 1, 'alphabridge-mcp' ),
				/* translators: %s: number of abilities of other plugins switched off under Single tools. */
				'itemsOff'   => _n( '%s ability off', '%s abilities off', 2, 'alphabridge-mcp' ),

				// The anchors of «Staging» and its address, for an address of
				// the page before 4.16.0 that names a part of the card
				// «Staging» (…alphabridge-mcp#ab-preview): the server leads it
				// on to «AI Connection» and never sees the anchor, so admin.js
				// goes on to «Staging» there (the table of
				// AB_MCP_Guidance::settings_url(), not a second list).
				'screen'         => ( self::$hooks['staging'] ?? false ) === $hook ? 'staging' : 'connection',
				'stagingAnchors' => array_values( AB_MCP_Guidance::STAGING_ANCHORS ),
				'stagingUrl'     => AB_MCP_Guidance::settings_url( '', 'staging' ),
			)
		);
		if ( ! function_exists( 'ab_mcp_pro_is_core_screen' ) ) {
			foreach ( self::OLD_PRO_ASSETS as $loader ) {
				if ( function_exists( $loader ) ) {
					$loader( self::OLD_PRO_HOOK );
				}
			}
		}
	}

	/**
	 * Whether this site's OAuth flow (connecting from Claude) is switched on.
	 *
	 * @return bool
	 */
	private static function oauth_on() {
		return class_exists( 'AB_MCP_OAuth' ) && AB_MCP_OAuth::enabled();
	}

	/**
	 * A stored UTC timestamp as the site's date and time, in the form of the
	 * admin's language: «2026-09-27 12:52» in English, «27.09.2026, 12:52»
	 * in German. The same format as the line under the switch for write
	 * access (AB_MCP_Site_Mode::full_since_text()), so every date of the
	 * settings page reads alike; the log keeps its own column with seconds.
	 * Minutes, not seconds: AB_MCP_Settings::touch_token() writes last_used at
	 * most every five minutes.
	 *
	 * @param int $ts Unix timestamp (time()).
	 * @return string Unescaped text.
	 */
	private static function site_datetime( $ts ) {
		/* translators: date and time format for PHP date(), as on the settings page; see https://www.php.net/manual/datetime.format.php */
		$text = wp_date( _x( 'Y-m-d H:i', 'date and time format', 'alphabridge-mcp' ), (int) $ts );
		return is_string( $text ) ? $text : '—';
	}

	/**
	 * How the page writes a time, for admin.js (the row of the copy in «Is
	 * your AI connected?», copy_view()): the form of site_datetime() in the
	 * admin's language, the time zone of the site, and its offset now for a
	 * browser that does not know that zone.
	 *
	 * @return array{format:string,zone:string,offset:int}
	 */
	private static function time_form() {
		return array(
			/* translators: date and time format for PHP date(), as on the settings page; see https://www.php.net/manual/datetime.format.php */
			'format' => _x( 'Y-m-d H:i', 'date and time format', 'alphabridge-mcp' ),
			'zone'   => wp_timezone_string(),
			'offset' => (int) wp_date( 'Z' ),
		);
	}

	/**
	 * Render admin notices from the ab_notice query arg.
	 */
	private function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; no state is changed.
		if ( empty( $_GET['ab_notice'] ) ) {
			return;
		}
		$map = array(
			'saved'         => array( 'success', __( 'Saved.', 'alphabridge-mcp' ) ),
			'checked'       => array( 'success', __( 'Checked. The finding is shown under “How ChatGPT signs in”.', 'alphabridge-mcp' ) ),
			'connection_checked' => array( 'success', __( 'Checked. The result is shown under “Connection check”.', 'alphabridge-mcp' ) ),
			// «Check again» in the row of the staging copy (handle_copy_status()).
			'copy_checked'  => array( 'success', __( 'Checked. The result is shown in the card “Is your AI connected?”.', 'alphabridge-mcp' ) ),
			'copy_running'  => array( 'warning', __( 'A fetch is running. Check again in a moment.', 'alphabridge-mcp' ) ),
			'copy_failed'   => array( 'error', self::copy_failed() ),
			// The record of an address change (AB_MCP_Site_Address_Journal::close()).
			'address_journal_closed'  => array( 'success', __( 'The record of the address change was removed. Nothing else on the site was changed.', 'alphabridge-mcp' ) ),
			'address_journal_gone'    => array( 'success', __( 'There was no record of an address change any more; nothing was changed.', 'alphabridge-mcp' ) ),
			'address_journal_changed' => array( 'error', __( 'Nothing was removed: the record of the address change has changed since this page was loaded. Read it again under “Connection check”, then close it.', 'alphabridge-mcp' ) ),
			'address_journal_busy'    => array( 'error', __( 'Nothing was removed: a change of the site is running right now (an address change, an update or an activation). Try again in a few minutes.', 'alphabridge-mcp' ) ),
			'address_journal_kept'    => array( 'error', __( 'The record of the address change could not be removed. Try again; if it stays, the database error log names the cause.', 'alphabridge-mcp' ) ),
			'tools_saved'   => array( 'success', __( 'Saved. Clients may cache the tool list they loaded. If the change is not visible in a connected client, refresh its tool list or reconnect it (Claude: in Connectors, refresh this connector’s tool list or disconnect and connect again; Claude Code: /mcp, then reconnect).', 'alphabridge-mcp' ) ),
			'token_created' => array( 'success', __( 'Connection created.', 'alphabridge-mcp' ) ),
			'token_deleted' => array( 'success', __( 'Connection deleted.', 'alphabridge-mcp' ) ),
			// «Remove old connections» beside sentence 10 (handle_tokens_left_out()).
			'left_out_removed' => array( 'success', __( 'Old connections removed. The connections you made on this site are still there.', 'alphabridge-mcp' ) ),
			'left_out_none'    => array( 'success', __( 'Old connections removed. The connections you made on this site are still there.', 'alphabridge-mcp' ) ),
			'left_out_kept'    => array( 'error', AB_MCP_Guidance::with_cause( __( 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), 'options' ) ),
			'left_out_busy'    => array( 'error', __( 'Nothing was changed: the pair or the key of the staging site is being changed on this site at this moment, for example by the report of a staging copy. Wait a minute, then do it again.', 'alphabridge-mcp' ) ),
			'audit_cleared' => array( 'success', __( 'Log cleared.', 'alphabridge-mcp' ) ),
			'review_dismissed' => array( 'success', __( 'Noted — the plugin will not ask for a review again.', 'alphabridge-mcp' ) ),
			'mode_full'        => array( 'success', __( 'Write access is on. AI assistants can now create, change and delete through every tool, and every tool is switched on; you can switch any of them off under Single tools. What you agreed to is recorded with your account, the time and the version of the notice. You can switch write access off at the top of this page at any time.', 'alphabridge-mcp' ) ),
			'mode_already_full' => array( 'success', __( 'Write access was already on; nothing was changed. What you switched off under Single tools stays off.', 'alphabridge-mcp' ) ),
			'mode_read'        => array( 'success', __( 'Write access is off. AI assistants only read now: content, media, terms, comments, settings and the structure of the site; every tool that creates, changes or deletes, and every reading tool noted “only with write access”, is refused.', 'alphabridge-mcp' ) ),
			'mode_unconfirmed' => array( 'error', __( 'Write access was not switched on: tick the box under the switch at the top of AlphaBridge → AI Connection, then click “Switch on” again.', 'alphabridge-mcp' ) ),
			'mode_stale'       => array( 'error', __( 'Write access was not switched on: the text of the box has changed since this page was loaded. Open the page AlphaBridge → AI Connection again, tick the box and click “Switch on”.', 'alphabridge-mcp' ) ),
			'mode_unknown'     => array( 'error', __( 'Unknown setting; nothing was changed. Use the switch at the top of this page.', 'alphabridge-mcp' ) ),
			'mode_notice_dismissed' => array( 'success', __( 'Noted. Whether AI assistants may write on this site is shown at the top of this page.', 'alphabridge-mcp' ) ),
			'terms_notice_dismissed' => array( 'success', __( 'Noted. The agreement to the Terms of Use is asked for the next time write access is switched on.', 'alphabridge-mcp' ) ),
			'preview_off'      => array( 'success', __( 'The password protection is off: visitors see the site again, and the search engine visibility is back as it was before.', 'alphabridge-mcp' ) ),
			'preview_not_staging' => array( 'error', __( 'That did not work: only a staging copy can be shared or made private. Nothing was changed.', 'alphabridge-mcp' ) ),
			'preview_stale'    => array( 'error', __( 'This page was out of date. Nothing was changed. Please try again.', 'alphabridge-mcp' ) ),
			'preview_kept'     => array( 'error', AB_MCP_Guidance::with_cause( __( 'That did not work: the change could not be saved. Please try again. If it happens again, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), 'options' ) ),
			'staging_saved'    => array( 'success', __( 'Saved: the role of this site, the address of the other site and the host.', 'alphabridge-mcp' ) . ( 'staging_saved' === $_GET['ab_notice'] ? self::saved_next() : '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- compared only.
			// «Staging first» (AB_MCP_Staging_Gate).
			'staging_first_saved'        => array( 'success', __( 'Saved: Staging first.', 'alphabridge-mcp' ) ),
			'staging_first_reset'        => array( 'success', __( 'Saved: Staging first. Every connection that asked no more is asked again.', 'alphabridge-mcp' ) ),
			'staging_first_unknown'      => array( 'error', __( 'Nothing was saved: the setting must be off, ask or require.', 'alphabridge-mcp' ) ),
			'staging_released'           => array( 'success', __( 'Released: this connection may change the site without staging for 24 hours. Revoke it below at any time.', 'alphabridge-mcp' ) ),
			'staging_revoked'            => array( 'success', __( 'Revoked: this connection is refused again until you release it.', 'alphabridge-mcp' ) ),
			'staging_ask_again'          => array( 'success', __( 'Noted: this connection is asked again with its next change.', 'alphabridge-mcp' ) ),
			'staging_connection_unknown' => array( 'error', __( 'Nothing was changed: that connection is not known any more, or the action was not one of release, revoke or ask again.', 'alphabridge-mcp' ) ),
			// The card «Restore points» (S1).
			'rp_saved'       => array( 'success', __( 'Restore point saved.', 'alphabridge-mcp' ) ),
			'rp_removed'     => array( 'success', __( 'Restore point removed.', 'alphabridge-mcp' ) ),
			'rp_busy'        => array( 'error', __( 'That did not work: something else is running on this copy right now. Nothing was changed. Wait a minute, then try again.', 'alphabridge-mcp' ) ),
			'rp_stale'       => array( 'error', __( 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.', 'alphabridge-mcp' ) ),
			'rp_not_staging' => array( 'error', __( 'That did not work: restore points exist only on a staging copy. Nothing was changed. On your live site, AlphaBridge → Staging shows how to make one.', 'alphabridge-mcp' ) ),
			'rp_unread'      => array( 'error', __( 'Something went wrong. Please reload and try again.', 'alphabridge-mcp' ) ),
		);
		// What the form «Role of this site» refused, with the first problem.
		foreach ( array( 'role', 'partner_url', 'self', 'ipv6', 'no_role', 'partner_role', 'same_roles', 'host' ) as $code ) {
			/* translators: %s: what is wrong, one or more sentences. */
			$map[ 'staging_bad_' . $code ] = array( 'error', sprintf( __( 'Nothing was saved: %s', 'alphabridge-mcp' ), AB_MCP_Staging::problem( $code ) ) );
		}
		// The key of a staging site and its anchor (Z8).
		$map += self::trust_notices();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice key; no state is changed.
		$key = sanitize_key( wp_unslash( $_GET['ab_notice'] ) );
		if ( 'rp_full' === $key ) {
			// The sentence of the card, as the points stand now: the address
			// can be opened again later, when it holds no more.
			$state = AB_MCP_Restore_Points::read_state();
			$say   = null === $state || null !== AB_MCP_Restore_Points::going( $state ) ? '' : self::restore_points_no_room( count( $state['points'] ), AB_MCP_Restore_Points::max_points() );
			if ( '' !== $say ) {
				$map[ $key ] = array( 'error', $say );
			}
		}
		if ( 'rp_said' === $key ) {
			// What «Back to» refused, kept for this person, said once (S1-2).
			$said = get_transient( self::RP_SAID . get_current_user_id() );
			delete_transient( self::RP_SAID . get_current_user_id() );
			if ( is_string( $said ) && '' !== $said ) {
				$map[ $key ] = array( 'error', $said );
			}
		}
		if ( isset( $map[ $key ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $map[ $key ][0] ) . ' is-dismissible"><p>' . esc_html( $map[ $key ][1] ) . '</p></div>';
		}
	}
}

/*
 * The sign that this core draws the menu «AlphaBridge» (since 4.16.0), with
 * the menu's slug: the Pro add-on asks for it where it draws its boxes, on
 * «Staging» with this core, under the old hook with an older one, whose page
 * sits under Settings. Set where the class is, which registers the menu.
 */
define( 'AB_MCP_ADMIN_MENU', AB_MCP_Guidance::MENU );
