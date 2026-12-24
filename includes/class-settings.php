<?php
/**
 * Settings + token storage.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Settings
 */
class AB_MCP_Settings {

	const OPT_OPTIONS   = 'ab_mcp_options';
	const OPT_TOKENS    = 'ab_mcp_tokens';
	const OPT_TOOLSTATE = 'ab_mcp_tool_state';

	/**
	 * Key in OPT_OPTIONS: true while the notice about the update to the site
	 * mode is due (see AB_MCP_Admin::mode_notice()).
	 */
	const KEY_MODE_NOTICE = 'mode_notice';

	/**
	 * Key in OPT_OPTIONS: the version of the Terms of Use
	 * (AB_MCP_Site_Mode::TERMS_VERSION) whose notice an administrator
	 * dismissed (see AB_MCP_Admin::terms_notice_html()). A newer version
	 * shows the notice again.
	 */
	const KEY_TERMS_NOTICE = 'terms_notice';

	/**
	 * Key in OPT_OPTIONS: true while OPT_TOOLSTATE still holds switches
	 * saved before the site mode existed, on a site updated from such a
	 * version (see is_tool_enabled()). Saving the switches clears it.
	 */
	const KEY_LEGACY_SWITCHES = 'tool_state_legacy';

	/**
	 * Key in OPT_OPTIONS: the record of role and pair (AB_MCP_Staging::KEY),
	 * named here for the mark below, which the loader of the preview
	 * protection reads without AB_MCP_Staging.
	 */
	const KEY_STAGING = 'staging';

	/**
	 * The field of a stored record that holds its mark (site_mark()): the
	 * address of the site where a person, the report of a copy, a tool or
	 * the hub set it. A host that pushes a staging copy to the live site
	 * takes the record along, but not the address it was set at.
	 */
	const MARK = 'site';

	/**
	 * The field of the record of role and pair that holds the mark of the
	 * site where the push state held when its role was confirmed
	 * (push_state()).
	 */
	const MARK_PUSHED = 'pushed';

	/**
	 * The field that holds the push a stored value belongs to (push_id()):
	 * in an entry of OPT_TOKENS and in the confirmation of write access,
	 * made, rotated or switched on in the push state (marked()); in the
	 * record of role and pair, the push its role was confirmed in
	 * (store_staging()).
	 */
	const PUSH_ID = 'push_id';

	/**
	 * The field of the record of role and pair that a staging copy gives a
	 * new random value where it was cloned again from its live site while
	 * that stood in the push state (cloned_after_push(), store_copy()), with
	 * the mark of the address it was set for beside it (MARK). It goes into
	 * the push the record stands for on the live site (push_id()), so a push
	 * of that clone is never the push the live site connected in before.
	 */
	const COPY = 'copy';

	/**
	 * Why a stored role is not confirmed at this address
	 * (AB_MCP_Staging::inherited()): the pair names this site (a push of the
	 * staging copy to the live site), or the role was set at another address.
	 */
	const INHERITED_PUSH    = 'push';
	const INHERITED_ADDRESS = 'address';

	/**
	 * Key in OPT_OPTIONS: the record of the preview protection
	 * (AB_MCP_Preview_Protection::KEY), named here for store_staging(),
	 * which holds its state in the one write of the role.
	 */
	const KEY_PREVIEW = 'preview_protection';

	/**
	 * The mark of «another address», 64 zeros, the mark of no site: a
	 * preview protection that did not apply when a role was confirmed here
	 * is held with it (store_staging()) and never applies again until a
	 * person or a tool switches it on at this address.
	 */
	const MARK_ELSEWHERE = '0000000000000000000000000000000000000000000000000000000000000000';

	/**
	 * Default options. These are fixed product defaults; the abuse-protection
	 * limits and the always-on behaviours are intentionally not exposed in the
	 * admin UI (owners can still override them via the documented filters).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'rate_limit_per_min'         => 120,
			'audit_enabled'              => true,
			// Write access off ('read') or on ('full'), see
			// AB_MCP_Site_Mode. Off unless an administrator confirmed the
			// notice; it replaces the read-only switch of earlier versions.
			'site_mode'                  => 'read',
			// Token-in-URL authentication is OFF by default. Header auth
			// (Authorization / X-Api-Key) is always available; putting the token in
			// the connector URL path is a convenience an admin must opt into, because
			// URLs leak more easily (referrers, history, logs, shoulder-surfing).
			'connector_url_auth_enabled' => false,
			// MCP revision 2026-07-28 next to the older ones. On: clients of
			// either generation are served. See
			// AB_MCP_REST_Controller::modern_enabled().
			'modern_protocol'            => true,
			// OAuth clients that identify themselves with a client metadata
			// document (an https URL as client_id). See
			// AB_MCP_OAuth::cimd_enabled(), which also honours
			// WP_HTTP_BLOCK_EXTERNAL and a filter.
			'oauth_cimd'                 => true,
			// AlphaBridge's tools as WordPress abilities, for the MCP
			// adapter (AB_MCP_Own_Abilities). OFF until an administrator
			// switches it on under Single tools: the adapter is a second way
			// in, without an AlphaBridge connection, its token and its access
			// level; every account that signs in there (an application
			// password) could use the tools with its WordPress rights. A site
			// updated from before 4.12.0 has no such key and reads this
			// default, so the update switches nothing on.
			'own_abilities'              => false,
			// «Staging first» (AB_MCP_Staging_Gate, free since 4.15.0): before
			// the first change a connection makes on a site that counts as the
			// production site, the assistant is asked to offer a staging site.
			// Ask for every site, those updated from an earlier version
			// included (Thomas, 31.10.2026); off and require are the other two.
			'staging_first'              => 'ask',
		);
	}

	/**
	 * Ensure the default options and the (empty) token store exist, and bring
	 * the options of an earlier version up to date.
	 *
	 * A site whose options exist but carry no site mode was installed before
	 * the mode existed. It starts in Read like a new one, whatever its
	 * read-only switch said; the switch itself is dropped, and the
	 * administrators see a notice once (KEY_MODE_NOTICE). Its tool switches
	 * stay, read by the rule for switches saved before (KEY_LEGACY_SWITCHES):
	 * in Full, powerful tools that only read keep what they had, so the
	 * update lets assistants read nothing there they could not read before.
	 */
	public static function install_defaults() {
		$stored   = get_option( self::OPT_OPTIONS, false );
		$existing = is_array( $stored ) ? $stored : array();
		// An earlier version wrote its options on activation, and on a site of
		// a network where it ran without being activated there, at the latest
		// with the first connection or saved switch.
		$upgrade = is_array( $stored )
			? ! empty( $stored ) && ! array_key_exists( 'site_mode', $stored )
			: false !== get_option( self::OPT_TOKENS ) || false !== get_option( self::OPT_TOOLSTATE );

		if ( $upgrade ) {
			unset( $existing['read_only'] );
			$existing['site_mode']                 = 'read';
			$existing[ self::KEY_MODE_NOTICE ]     = true;
			$existing[ self::KEY_LEGACY_SWITCHES ] = true;
		}
		update_option( self::OPT_OPTIONS, wp_parse_args( $existing, self::defaults() ) );

		if ( false === get_option( self::OPT_TOKENS ) ) {
			update_option( self::OPT_TOKENS, array() );
		}

		// One-time migration: a pre-1.2 Safe-Mode allow-list becomes per-tool
		// "enabled" overrides so previously allowed dangerous tools stay enabled.
		if ( false === get_option( self::OPT_TOOLSTATE ) ) {
			$state   = array();
			$allowed = isset( $existing['allowed_dangerous'] ) && is_array( $existing['allowed_dangerous'] ) ? $existing['allowed_dangerous'] : array();
			foreach ( $allowed as $name ) {
				$state[ (string) $name ] = true;
			}
			update_option( self::OPT_TOOLSTATE, $state );
		}

		self::rename_tool_state_keys();
	}

	/**
	 * Run install_defaults() where an update left it undone.
	 *
	 * WordPress runs the activation hook on activation only, not when a
	 * plugin is updated in place, so the plugin checks on every load whether
	 * its options know the site mode. That costs one read of an option that
	 * is loaded anyway; it writes only the one time it finds them out of date
	 * or missing (a core bundled by an add-on is never activated itself).
	 */
	public static function maybe_upgrade() {
		$stored = get_option( self::OPT_OPTIONS, false );
		if ( is_array( $stored ) && array_key_exists( 'site_mode', $stored ) ) {
			return;
		}
		self::install_defaults();
	}

	/**
	 * Tools renamed in 4.3.0, old name => new name.
	 *
	 * @var array<string,string>
	 */
	const RENAMED_TOOLS = array(
		'seo_detect' => 'wp_seo_detect',
		'seo_get'    => 'wp_seo_get',
		// A Pro tool when the names changed, free since 4.8.0. The map lives
		// here because the Pro plugin embeds this file, and one place for the
		// whole family beats two that drift apart.
		'seo_set'    => 'wp_seo_set',
		// The WooCommerce tools, also Pro. Same rule, same reason.
		'wc_create_coupon'       => 'wp_wc_create_coupon',
		'wc_get_order'           => 'wp_wc_get_order',
		'wc_get_product'         => 'wp_wc_get_product',
		'wc_list_coupons'        => 'wp_wc_list_coupons',
		'wc_list_customers'      => 'wp_wc_list_customers',
		'wc_list_orders'         => 'wp_wc_list_orders',
		'wc_list_products'       => 'wp_wc_list_products',
		'wc_update_order_status' => 'wp_wc_update_order_status',
		'wc_update_product'      => 'wp_wc_update_product',
	);

	/**
	 * Carry per-tool on/off overrides across a rename.
	 *
	 * The override map is keyed by tool name. After a rename the old key points
	 * at nothing and the tool falls back to its default — which for these two
	 * is "on". An admin who had deliberately switched the SEO tool off would
	 * find it back after updating, with no error and nothing to see in the
	 * settings. Silently re-enabling something somebody switched off is the
	 * kind of regression nobody reports, because it looks like it was always
	 * that way.
	 *
	 * Runs with install_defaults(): on activation, and through
	 * maybe_upgrade() once on the update that brought the site mode. A new
	 * name already present wins: it is the more recent decision.
	 */
	private static function rename_tool_state_keys() {
		$state = get_option( self::OPT_TOOLSTATE );
		if ( ! is_array( $state ) ) {
			return;
		}

		$changed = false;
		foreach ( self::RENAMED_TOOLS as $old => $new ) {
			if ( ! array_key_exists( $old, $state ) ) {
				continue;
			}
			if ( ! array_key_exists( $new, $state ) ) {
				$state[ $new ] = $state[ $old ];
			}
			unset( $state[ $old ] );
			$changed = true;
		}

		if ( $changed ) {
			update_option( self::OPT_TOOLSTATE, $state );
		}
	}

	/* -------------------------------------------------------------- Tool state */

	/**
	 * Per-tool enable overrides: tool name => bool. A tool NOT present here is
	 * on, except on a site updated from before the site mode (see
	 * is_tool_enabled()).
	 *
	 * @return array<string,bool>
	 */
	public static function get_tool_state() {
		$state = get_option( self::OPT_TOOLSTATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Persist the full per-tool override map. What is written here follows
	 * the current rule, so the rule for switches saved before the site mode
	 * existed no longer applies.
	 *
	 * @param array $state Map of tool name => bool.
	 */
	public static function set_tool_state( array $state ) {
		$clean = array();
		foreach ( $state as $name => $on ) {
			$clean[ (string) $name ] = (bool) $on;
		}
		update_option( self::OPT_TOOLSTATE, $clean );
		if ( self::get( self::KEY_LEGACY_SWITCHES, false ) ) {
			self::set( self::KEY_LEGACY_SWITCHES, false );
		}
	}

	/**
	 * Switch every tool on: no stored switch, and the rule for switches
	 * saved before the site mode no longer applies. Runs when write access is
	 * switched on (AB_MCP_Site_Mode::switch_to_full()): whoever switches it on
	 * wants everything to work, and single tools can be switched off under
	 * Single tools afterwards.
	 */
	public static function switch_all_tools_on() {
		update_option( self::OPT_TOOLSTATE, array() );
		if ( self::get( self::KEY_LEGACY_SWITCHES, false ) ) {
			self::set( self::KEY_LEGACY_SWITCHES, false );
		}
	}

	/**
	 * Is a tool switched on (exposed via MCP + REST)? Every tool is on until
	 * an administrator switches it off under Single tools, and switching write
	 * access on switches every tool on again (switch_all_tools_on()). Whether
	 * it may run is a separate question, answered by the switch for write
	 * access (AB_MCP_Site_Mode): with write access off every writing tool and
	 * every Mighty one is refused, switched on or not, so a switch decides
	 * only with write access on.
	 *
	 * Switches saved before the site mode existed held the powerful
	 * ("dangerous") tools off by default, saved or not, and saving the form
	 * wrote that off for every one of them. Until the switches are saved
	 * again or write access is switched on, those of a site updated from such
	 * a version are read by two rules, which matter with write access on only
	 * (a site that was in Full under 4.4.0 keeps them after the update to
	 * 4.5.0 until then: an update alone resets nothing):
	 *
	 * - A powerful tool that writes counts as on, whatever was stored: such an
	 *   off records the old default, not a decision, and Full, which an
	 *   administrator confirmed, is the mode that opens writing.
	 * - A powerful tool that only reads keeps what it had, a stored value or
	 *   the old default, off. Full opens writing, not reading code, files, the
	 *   database, logs or credentials that the site kept closed before, and
	 *   the settings page showed such a tool as off.
	 *
	 * A tool marked Mighty only since the site mode ('mighty_since', see
	 * AB_MCP_Tool_Registry) had no such default: it was an ordinary tool
	 * then, on unless switched off, or did not exist. Without a stored value
	 * it is on, like every tool. A switched-off tool that was on by default
	 * stays off either way.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return bool
	 */
	public static function is_tool_enabled( $name, $def ) {
		$name   = (string) $name;
		$def    = is_array( $def ) ? $def : array();
		$state  = self::get_tool_state();
		$legacy = AB_MCP_Tool_Registry::is_mighty( $def ) && self::get( self::KEY_LEGACY_SWITCHES, false );
		if ( ! array_key_exists( $name, $state ) ) {
			return ! ( $legacy && AB_MCP_Tool_Registry::is_read_only( $name, $def ) && empty( $def['mighty_since'] ) );
		}
		if ( $state[ $name ] ) {
			return true;
		}
		return $legacy && ! AB_MCP_Tool_Registry::is_read_only( $name, $def );
	}

	/**
	 * Get one option value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$opts = get_option( self::OPT_OPTIONS, array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		$opts = wp_parse_args( $opts, self::defaults() );
		return array_key_exists( $key, $opts ) ? $opts[ $key ] : $default;
	}

	/**
	 * Set one option value.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public static function set( $key, $value ) {
		$opts = get_option( self::OPT_OPTIONS, array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		$opts         = wp_parse_args( $opts, self::defaults() );
		$opts[ $key ] = $value;
		update_option( self::OPT_OPTIONS, $opts );
	}

	/* --------------------------------------------------------------- Site mark */

	/**
	 * The form of an address that names a site, as AB_MCP_Staging::same_site()
	 * compares two addresses: the rules of AB_MCP_Staging::normalize_url()
	 * (scheme and host in lower case, the port unless it is the one of the
	 * scheme, the path without a slash at the end; nothing for anything that
	 * is no http(s) address of a host, holds a space, a control character
	 * or a character an address writes encoded, or carries a user name, a
	 * password, a query or a fragment), without the scheme. Kept here
	 * because the loader of the preview protection loads this class, not
	 * AB_MCP_Staging; a test binds both to the same answer.
	 *
	 * @param mixed $url Address.
	 * @return string '' where it names no site.
	 */
	public static function site_form( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( strlen( $url ) > 2048 || ! preg_match( '#^https?://#i', $url ) || preg_match( '/[\x00-\x20\x7f"<>\\\\^`{|}]/', $url ) ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- the loader may run before wp_parse_url() is there.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$out    = strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) && (int) $parts['port'] !== ( 'https' === $scheme ? 443 : 80 ) ) {
			$out .= ':' . (int) $parts['port'];
		}
		return $out . rtrim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
	}

	/**
	 * The mark of an address: sha256 of «ab-mcp-site|» and its form
	 * (site_form()), 64 hex digits, without a salt, so that the same site
	 * has the same mark in every database. An address of no form has none.
	 *
	 * @param mixed $url Address.
	 * @return string '' where it names no site.
	 */
	public static function site_mark( $url ) {
		$form = self::site_form( $url );
		return '' === $form ? '' : hash( 'sha256', 'ab-mcp-site|' . $form );
	}

	/**
	 * The mark of this site: of the option home alone (WP_HOME where it is
	 * set), never of home_url(), which a filter changes per request (a path
	 * or a domain per language) and which a filter pushed along with a copy
	 * may still give as the address of the copy. The push replaces exactly
	 * this option.
	 *
	 * @return string '' where the option names no site.
	 */
	public static function this_site_mark() {
		return self::site_mark( get_option( 'home' ) );
	}

	/**
	 * Does a stored mark name this site?
	 *
	 * @param mixed $mark Stored value.
	 * @return bool
	 */
	public static function names_this_site( $mark ) {
		$own = self::this_site_mark();
		return '' !== $own && is_string( $mark ) && hash_equals( $own, $mark );
	}

	/**
	 * Do two forms of site_form() name the same site? The same form, or
	 * forms whose host differs only by a leading «www.» (A4): the pair may
	 * name www.example.test while the live site stores example.test; or
	 * only by the spelling of an internationalized name, Unicode or xn--
	 * (ascii_form()). Where a host not in ASCII does not convert, it is
	 * unclear: the copy rule does not lock and the pair rule proves no push
	 * (Thomas 19.12.: in doubt open). Only for comparing the pair with this
	 * site, never for a mark or AB_MCP_Staging::normalize_url().
	 *
	 * @param string $a Form.
	 * @param string $b Form.
	 * @return bool|null True the same site, false another, null unclear.
	 */
	private static function same_form( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		$a = self::ascii_form( preg_replace( '/^www\./', '', $a ) );
		$b = self::ascii_form( preg_replace( '/^www\./', '', $b ) );
		return null === $a || null === $b ? null : $a === $b;
	}

	/**
	 * A form of site_form() with its host through idn_to_ascii() (UTS #46,
	 * nontransitional), so that bücher.example.test and
	 * xn--bcher-kva.example.test read alike. Where the function is missing
	 * or refuses the host, a host in ASCII stays as it is.
	 *
	 * @param string $form Form, its «www.» already taken off.
	 * @return string|null Null where a host not in ASCII does not convert.
	 */
	private static function ascii_form( $form ) {
		preg_match( '#^(\[[^\]]*\]|[^:/]*)(.*)$#s', $form, $m );
		$ascii = function_exists( 'idn_to_ascii' ) && defined( 'INTL_IDNA_VARIANT_UTS46' ) ? idn_to_ascii( $m[1], IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 ) : false;
		if ( is_string( $ascii ) && '' !== $ascii ) {
			return $ascii . $m[2];
		}
		return preg_match( '/[^\x00-\x7f]/', $m[1] ) ? null : $form;
	}

	/**
	 * Is a stored record of role and pair inherited: a role is stored, and
	 * its mark does not name this site (another one, none, or not a mark)?
	 * Then its role and its pair were not confirmed at this address, and
	 * the site reads as unconfirmed (AB_MCP_Staging::record()). Nothing is
	 * written for a record without a mark: it reads as one with another.
	 *
	 * @param mixed $raw The record as stored.
	 * @return bool
	 */
	public static function staging_inherited( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['role'] ) || ! is_array( $raw['role'] ) || ! isset( $raw['role']['value'] ) || ! in_array( $raw['role']['value'], array( 'production', 'staging' ), true ) ) {
			return false;
		}
		return ! self::names_this_site( isset( $raw[ self::MARK ] ) ? $raw[ self::MARK ] : null );
	}

	/**
	 * The pair rule: the stored role is staging and the stored pair names a
	 * production site whose address is this site (in the form of
	 * site_form()). What the database of a staging copy holds after a host
	 * pushed it to the live site.
	 *
	 * @param mixed $raw The record as stored.
	 * @return bool
	 */
	public static function pair_names_this_site( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['role'], $raw['pair'] ) || ! is_array( $raw['role'] ) || ! is_array( $raw['pair'] ) ) {
			return false;
		}
		if ( ! isset( $raw['role']['value'], $raw['pair']['partner_url'], $raw['pair']['partner_role'] ) || 'staging' !== $raw['role']['value'] || 'production' !== $raw['pair']['partner_role'] ) {
			return false;
		}
		return true === self::same_form( self::site_form( get_option( 'home' ) ), self::site_form( $raw['pair']['partner_url'] ) );
	}

	/**
	 * The push state: the record is inherited and the pair rule holds (a
	 * host pushed the staging copy to this live site), or, once the role was
	 * confirmed here, the record keeps the mark of this site under
	 * MARK_PUSHED.
	 *
	 * @param array|null $raw The record as stored; null reads it.
	 * @return bool
	 */
	public static function push_state( $raw = null ) {
		$raw = null === $raw ? self::get( self::KEY_STAGING, array() ) : $raw;
		$raw = is_array( $raw ) ? $raw : array();
		if ( self::staging_inherited( $raw ) && self::pair_names_this_site( $raw ) ) {
			return true;
		}
		return self::names_this_site( isset( $raw[ self::MARK_PUSHED ] ) ? $raw[ self::MARK_PUSHED ] : null );
	}

	/**
	 * The push the push state stands for (push_state()); '' outside it.
	 * Before the role is confirmed here, a value of the record the staging
	 * copy brought along (carried_push()), which only a confirmation, or a
	 * new value under COPY of a copy cloned again (store_copy()), changes.
	 * Once the role is confirmed here, the value the record keeps under
	 * PUSH_ID (store_staging()); a record of a build before, without one,
	 * gives its mark under MARK_PUSHED.
	 *
	 * @param array|null $raw The record as stored; null reads it.
	 * @return string
	 */
	public static function push_id( $raw = null ) {
		$raw = null === $raw ? self::get( self::KEY_STAGING, array() ) : $raw;
		$raw = is_array( $raw ) ? $raw : array();
		if ( ! self::push_state( $raw ) ) {
			return '';
		}
		if ( self::staging_inherited( $raw ) && self::pair_names_this_site( $raw ) ) {
			return self::carried_push( $raw );
		}
		return isset( $raw[ self::PUSH_ID ] ) && is_string( $raw[ self::PUSH_ID ] ) && '' !== $raw[ self::PUSH_ID ] ? $raw[ self::PUSH_ID ] : (string) $raw[ self::MARK_PUSHED ];
	}

	/**
	 * The push a record of a staging copy stands for on its live site, before
	 * the live site confirms its role (push_id()): a hash of its mark, role,
	 * pair and bind (a random value), and of COPY where one is stored; the
	 * same on the copy as on the live site it is pushed to.
	 *
	 * @param array $raw The record as stored.
	 * @return string
	 */
	private static function carried_push( array $raw ) {
		$parts = array(
			isset( $raw[ self::MARK ] ) ? $raw[ self::MARK ] : null,
			isset( $raw['role'] ) ? $raw['role'] : null,
			isset( $raw['pair'] ) ? $raw['pair'] : null,
			isset( $raw['bind'] ) ? $raw['bind'] : null,
		);
		if ( isset( $raw[ self::COPY ] ) ) {
			$parts[] = $raw[ self::COPY ];
		}
		return hash( 'sha256', 'ab-mcp-push|' . wp_json_encode( $parts ) );
	}

	/**
	 * Is this site a staging copy cloned again from its live site while that
	 * stood in the push state before it confirmed its role (Codex A)? Its
	 * record names this site and pairs it with another site, outside the
	 * push state, and a connection or the confirmation of write access holds
	 * the push the record stands for there (carried_push()): made on the
	 * live site since the push, they came back with the clone. After a
	 * clone at the same address the record is the one the copy pushed, byte
	 * for byte; only these entries tell the clone. Never where the record
	 * names another site: the live site itself, also under a foreign host,
	 * or a copy at another address.
	 *
	 * @param array|null $raw The record as stored; null reads it.
	 * @return bool
	 */
	public static function cloned_after_push( $raw = null ) {
		$raw = null === $raw ? self::get( self::KEY_STAGING, array() ) : $raw;
		$raw = is_array( $raw ) ? $raw : array();
		if ( ! self::names_this_site( isset( $raw[ self::MARK ] ) ? $raw[ self::MARK ] : null ) || ! self::pair_names_another_site( $raw ) || self::push_state( $raw ) ) {
			return false;
		}
		$push    = self::carried_push( $raw );
		$entries = self::get_tokens();
		if ( class_exists( 'AB_MCP_Site_Mode' ) ) {
			$entries[] = self::get( AB_MCP_Site_Mode::KEY_CONFIRMATION );
		}
		foreach ( $entries as $entry ) {
			if ( is_array( $entry ) && isset( $entry[ self::PUSH_ID ] ) && is_string( $entry[ self::PUSH_ID ] ) && hash_equals( $push, $entry[ self::PUSH_ID ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Give the record of role and pair a new random value under COPY, with
	 * the mark of this address beside it, where it is the record of a clone
	 * (cloned_after_push()): under the lock of the caller
	 * (AB_MCP_Staging::at_shutdown()), on the settings read past the cache
	 * and decided on again, so it is written once per clone. Nothing else in
	 * them changes: role, pair, mark, bind, the preview protection and the
	 * connections stay as they are.
	 *
	 * @return bool Whether a new value was stored and reads back so.
	 */
	public static function store_copy() {
		self::forget_cached();
		$opts = get_option( self::OPT_OPTIONS, array() );
		$raw  = is_array( $opts ) && isset( $opts[ self::KEY_STAGING ] ) && is_array( $opts[ self::KEY_STAGING ] ) ? $opts[ self::KEY_STAGING ] : null;
		if ( null === $raw || ! self::cloned_after_push( $raw ) ) {
			return false;
		}
		try {
			$id = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $e ) {
			return false;
		}
		$raw[ self::COPY ]         = array(
			'id'       => $id,
			self::MARK => self::this_site_mark(),
		);
		$opts[ self::KEY_STAGING ] = $raw;
		update_option( self::OPT_OPTIONS, $opts );
		self::forget_cached();
		$back = get_option( self::OPT_OPTIONS, array() );
		return is_array( $back ) && isset( $back[ self::KEY_STAGING ] ) && $back[ self::KEY_STAGING ] === $raw;
	}

	/**
	 * Does a connection (an entry of OPT_TOKENS) or the confirmation of
	 * write access (AB_MCP_Site_Mode::confirmation()) apply on this site?
	 * Outside the push state always, as before. In it only where it was
	 * made, rotated or switched on here after the push: its mark names this
	 * site and it holds the push (push_id(), marked()). Thomas 19.12.: after
	 * a push the pair proves, those that came along with the staging copy do
	 * not apply on the live site; the lead after Codex A: whatever stood in
	 * the database when the push came came along, one made on this site
	 * before the clone too, so a revocation, rotation or switching off here
	 * since is not undone by the push. One without a mark, of a build
	 * before, came along as well.
	 *
	 * @param mixed       $record The entry or the record as stored.
	 * @param string|null $push   push_id(), where the caller has it; null reads it.
	 * @return bool
	 */
	public static function applies_here( $record, $push = null ) {
		$push = null === $push ? self::push_id() : (string) $push;
		if ( '' === $push ) {
			return true;
		}
		return is_array( $record ) && self::names_this_site( isset( $record[ self::MARK ] ) ? $record[ self::MARK ] : null )
			&& isset( $record[ self::PUSH_ID ] ) && is_string( $record[ self::PUSH_ID ] ) && hash_equals( $push, $record[ self::PUSH_ID ] );
	}

	/**
	 * An entry of OPT_TOKENS or the confirmation of write access as it is
	 * written now, made, rotated or switched on here: with the mark of this
	 * site, and in the push state with the push (applies_here()). Old values
	 * go; where the option home names no site, there is none.
	 *
	 * @param array $record The entry or the record.
	 * @return array
	 */
	public static function marked( array $record ) {
		unset( $record[ self::MARK ], $record[ self::PUSH_ID ] );
		$mark = self::this_site_mark();
		if ( '' === $mark ) {
			return $record;
		}
		$record[ self::MARK ] = $mark;
		$push                 = self::push_id();
		if ( '' !== $push ) {
			$record[ self::PUSH_ID ] = $push;
		}
		return $record;
	}

	/**
	 * Store the record of role and pair (AB_MCP_Staging::save_locked()) with
	 * the mark of this address, and where the push state held before, that
	 * mark as MARK_PUSHED too and the push under PUSH_ID, together with a
	 * preview protection switched on without the mark of this site, held
	 * as it holds: one write of OPT_OPTIONS, so a role is never stored new
	 * beside a protection as it was. Where the option home names no site,
	 * the record is stored without a mark, and so is not confirmed here,
	 * and the protection stays as it is.
	 *
	 * @param array $record The record to store.
	 * @param bool  $pushed Whether the push state held before this write.
	 * @return bool Whether the record stands as stored (read back past the
	 *              cache); false where the database refused or changed it.
	 */
	public static function store_staging( array $record, $pushed ) {
		$mark = self::this_site_mark();
		unset( $record[ self::MARK ] );
		if ( '' !== $mark ) {
			$record[ self::MARK ] = $mark;
			if ( $pushed ) {
				$record[ self::MARK_PUSHED ] = $mark;
			}
		}
		// Read past the cache of this request, as the copy does (A2): a
		// protection another request switched on since is held as it is.
		self::forget_cached();
		$opts = get_option( self::OPT_OPTIONS, array() );
		$opts = wp_parse_args( is_array( $opts ) ? $opts : array(), self::defaults() );
		// The push it is confirmed in goes along (push_id() of the record as
		// stored), so what was made here since the push still applies; where
		// there is none, a value the copy brought along stays out.
		unset( $record[ self::PUSH_ID ] );
		if ( '' !== $mark && $pushed ) {
			$id = self::push_id( isset( $opts[ self::KEY_STAGING ] ) ? $opts[ self::KEY_STAGING ] : array() );
			if ( '' !== $id ) {
				$record[ self::PUSH_ID ] = $id;
			}
		}
		// The preview protection, read now, right before the one write, and
		// held as it holds at this instant, with the record as stored before
		// it: a role confirmed here never makes an inherited protection apply
		// again, nor stops one that applies. One of this site is written as
		// it is.
		$preview = isset( $opts[ self::KEY_PREVIEW ] ) ? $opts[ self::KEY_PREVIEW ] : null;
		if ( '' !== $mark && self::preview_stored_on( $preview ) && ! self::names_this_site( isset( $preview[ self::MARK ] ) ? $preview[ self::MARK ] : null ) ) {
			$preview[ self::MARK ]      = self::preview_applies( $preview, isset( $opts[ self::KEY_STAGING ] ) ? $opts[ self::KEY_STAGING ] : array() ) ? $mark : self::MARK_ELSEWHERE;
			$opts[ self::KEY_PREVIEW ] = $preview;
		}
		$opts[ self::KEY_STAGING ] = $record;
		update_option( self::OPT_OPTIONS, $opts );
		// Stored only where it reads back so (B2): the caller cleans up and
		// says «saved» on true alone.
		self::forget_cached();
		$back = get_option( self::OPT_OPTIONS, array() );
		return is_array( $back ) && isset( $back[ self::KEY_STAGING ] ) && $back[ self::KEY_STAGING ] === $record;
	}

	/**
	 * Drop the options of this request from the object cache, so the next
	 * read is the row (AB_MCP_Sync_Copy::fresh()).
	 */
	private static function forget_cached() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( self::OPT_OPTIONS, 'options' );
		}
	}

	/* ------------------------------------------------------ Preview protection */

	/**
	 * Is a stored record of the preview protection switched on: exactly true
	 * under on, with a hash? Anything else reads as off, so a broken record
	 * never locks (AB_MCP_Preview_Protection::state()).
	 *
	 * @param mixed $raw The record as stored.
	 * @return bool
	 */
	public static function preview_stored_on( $raw ) {
		return is_array( $raw ) && isset( $raw['on'], $raw['hash'] ) && true === $raw['on'] && is_string( $raw['hash'] ) && '' !== $raw['hash'];
	}

	/**
	 * Does a stored preview protection apply at this address? Where its mark
	 * names this site, always; where it is the mark of another address
	 * (MARK_ELSEWHERE), never; otherwise (the mark of another site, or none)
	 * by the copy rule: the stored role is staging and the stored pair names
	 * another site than this one, a copy that moved. A protection that came
	 * with a push (the pair names this site) or from another address without
	 * a pair does not apply: the live site is never locked by the protection
	 * of its staging copy (Thomas 19.12.: in doubt it is open). Only the
	 * option home decides, wherever it comes from (WP_HOME, a filter); where
	 * it follows the request and the server takes foreign host names, a
	 * request under another host passes the protection of a copy (K1, a
	 * named limit: the section «Preview protection» names the password
	 * protection of the host where WP_HOME is set). Whether it is switched
	 * on is preview_stored_on()'s to say.
	 *
	 * @param mixed      $preview The record of the protection as stored.
	 * @param array|null $staging The record of role and pair as stored; null reads it.
	 * @return bool
	 */
	public static function preview_applies( $preview, $staging = null ) {
		$mark = is_array( $preview ) && isset( $preview[ self::MARK ] ) ? $preview[ self::MARK ] : null;
		if ( self::names_this_site( $mark ) ) {
			return true;
		}
		if ( self::MARK_ELSEWHERE === $mark ) {
			return false;
		}
		return self::pair_names_another_site( null === $staging ? self::get( self::KEY_STAGING, array() ) : $staging );
	}

	/**
	 * The copy rule: the stored role is staging and the stored pair names a
	 * site other than this one, in the form of site_form(). Only addresses
	 * of a valid form count (B4); www.example.test and example.test are the
	 * same site (same_form(), A4), and so are the Unicode and the xn--
	 * spelling of a name; where that is unclear, the rule does not hold.
	 *
	 * @param mixed $raw The record of role and pair as stored.
	 * @return bool
	 */
	private static function pair_names_another_site( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['role'], $raw['pair'] ) || ! is_array( $raw['role'] ) || ! is_array( $raw['pair'] ) ) {
			return false;
		}
		if ( ! isset( $raw['role']['value'], $raw['pair']['partner_url'] ) || 'staging' !== $raw['role']['value'] ) {
			return false;
		}
		$partner = self::site_form( $raw['pair']['partner_url'] );
		$own     = self::site_form( get_option( 'home' ) );
		return '' !== $partner && '' !== $own && false === self::same_form( $own, $partner );
	}

	/* ------------------------------------------------------------------ Tokens */

	/**
	 * All tokens.
	 *
	 * @return array
	 */
	public static function get_tokens() {
		$tokens = get_option( self::OPT_TOKENS, array() );
		return is_array( $tokens ) ? $tokens : array();
	}

	/**
	 * The connections that apply on this site (applies_here()): every one
	 * outside the push state, in it those made or rotated here since the
	 * push. What lets a call in, counts as connected and is listed. Nothing
	 * is removed or changed: get_tokens() stays the stored list for the
	 * writers.
	 *
	 * @return array
	 */
	public static function applying_tokens() {
		$tokens = self::get_tokens();
		$push   = self::push_id();
		if ( '' === $push ) {
			return $tokens;
		}
		return array_values(
			array_filter(
				$tokens,
				static function ( $entry ) use ( $push ) {
					return self::applies_here( $entry, $push );
				}
			)
		);
	}

	/**
	 * Is a connection stored that does not apply here (applying_tokens()),
	 * one that came along with the staging copy? «Your connections» says so.
	 *
	 * @return bool
	 */
	public static function tokens_left_out() {
		$push = self::push_id();
		if ( '' === $push ) {
			return false;
		}
		foreach ( self::get_tokens() as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['hash'] ) && ! self::applies_here( $entry, $push ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Remove the connections that do not apply here, those tokens_left_out()
	 * finds and sentence 10 names: by a person's click on «Remove old
	 * connections» (AB_MCP_Admin::handle_tokens_left_out()), through
	 * change_tokens(), under the lock of the record (AB_MCP_Staging::locked()),
	 * on the list and the record of role and pair read past the cache and
	 * decided on at this moment.
	 * A connection made or rotated here since the page was loaded applies and stays;
	 * never one that applies, outside the push state none. Under the host
	 * of the copy the removed ones let nothing in any more (K2). Only
	 * entries go; every other one stays byte for byte, nothing else changes.
	 *
	 * @return int|false|WP_Error How many were removed (0 where none was
	 *                            left); false where the list did not read
	 *                            back as written; the refusal of locked()
	 *                            where another holds the lock, nothing removed.
	 */
	public static function remove_tokens_left_out() {
		$gone = 0;
		$done = self::change_tokens(
			static function ( array $tokens ) use ( &$gone ) {
				$push = self::push_id();
				if ( '' === $push ) {
					return null;
				}
				$keep = array();
				foreach ( $tokens as $entry ) {
					if ( ! is_array( $entry ) || empty( $entry['hash'] ) || self::applies_here( $entry, $push ) ) {
						$keep[] = $entry;
					}
				}
				$gone = count( $tokens ) - count( $keep );
				return 0 === $gone ? null : $keep;
			}
		);
		return false === $done || is_wp_error( $done ) ? $done : $gone;
	}

	/**
	 * Change the stored connections (OPT_TOKENS) by one change: under the
	 * lock of the record (AB_MCP_Staging::locked()), which «Remove old
	 * connections» holds too, on the list read past the cache; only the
	 * change is applied to it, written and read back. So a writer that read
	 * the list earlier in its request (WordPress loads it with the options)
	 * never writes that copy back over a change made since (GitHub-Codex
	 * at 0c9a5d16: the connections removed came back). The lock is tried
	 * once, never waited for (AB_MCP_Sync_Order::lock()); a call within
	 * one that holds it is refused too, so nothing waits on another,
	 * unless the caller says it holds it ($held: the body of
	 * AB_MCP_Staging::save_locked(), AB_MCP_Staging_Gate::on_role_changed()).
	 * Every writer of OPTION_TOKENS that runs in a request no person in
	 * wp-admin started (the AI requests, OAuth) goes through here (the
	 * steering, 20.12.2026); add_token() and delete_token(), which answer
	 * OAuth requests, wait for the lock a little (change_tokens_waiting());
	 * rotate_token() and rename_token() (wp-admin only) read the list
	 * fresh just before they write (fresh_tokens()), without the lock.
	 *
	 * @param callable $change Gets the list as stored; gives the list to
	 *                         write, or null where nothing is to change.
	 * @param bool     $held   The caller holds the lock of locked().
	 * @return array|null|false|WP_Error The list as written; null where
	 *                                   nothing changed; false where it did
	 *                                   not read back as written; the
	 *                                   refusal of locked() where another
	 *                                   holds the lock.
	 */
	public static function change_tokens( callable $change, $held = false ) {
		$body = static function () use ( $change ) {
			self::forget_tokens();
			$tokens = call_user_func( $change, self::get_tokens() );
			if ( ! is_array( $tokens ) ) {
				return null;
			}
			update_option( self::OPT_TOKENS, $tokens );
			self::forget_tokens();
			return get_option( self::OPT_TOKENS, array() ) === $tokens ? $tokens : false;
		};
		return ! $held && class_exists( 'AB_MCP_Staging' ) ? AB_MCP_Staging::locked( $body ) : call_user_func( $body );
	}

	/**
	 * change_tokens() for add_token() and delete_token(): they answer OAuth
	 * requests and have no way to tell the client «not now», so the lock is
	 * tried again every 0.1 seconds, for about two seconds (GitHub-Codex at
	 * b4076aa8: an entry made or removed over OAuth while «Remove old
	 * connections» cleans up brought the removed ones back). Where a long
	 * work on the pair holds it all that time, the change is written as
	 * before, without the lock, on the list read fresh: the named limit.
	 * While the lock is held, the click cannot clean up either
	 * (left_out_busy).
	 *
	 * @param callable $change See change_tokens().
	 * @return array|null|false See change_tokens(); never the refusal.
	 */
	private static function change_tokens_waiting( callable $change ) {
		$until = microtime( true ) + 2;
		do {
			$done = self::change_tokens( $change );
			if ( ! is_wp_error( $done ) ) {
				return $done;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $until );
		return self::change_tokens( $change, true );
	}

	/**
	 * The list of connections read past the cache, for a writer that
	 * changes it right after (not through change_tokens()): so it writes
	 * on the list as stored, not on the copy its request loaded at its
	 * start.
	 *
	 * @return array
	 */
	private static function fresh_tokens() {
		self::forget_tokens();
		return self::get_tokens();
	}

	/**
	 * Drop the list of connections and the options of this request from
	 * the object cache, so the next read is the row.
	 */
	private static function forget_tokens() {
		self::forget_cached();
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPT_TOKENS, 'options' );
		}
	}

	/**
	 * Create and store a token bound to a user.
	 *
	 * @param int    $user_id User id.
	 * @param string $label   Human label.
	 * @param string $scope   Token scope: 'read' | 'content' | 'full' (default).
	 * @param int    $expires   Unix timestamp after which the token stops working,
	 *                          or 0 for no expiry.
	 * @param string $client_id OAuth client the token was issued to, '' for a
	 *                          connection an admin created by hand. Lets the
	 *                          list show which connections belong to the same
	 *                          app (older_of_same_app()); it grants nothing.
	 * @return string The plaintext token.
	 */
	public static function add_token( $user_id, $label = '', $scope = 'full', $expires = 0, $client_id = '' ) {
		$token = AB_MCP_Auth::generate_token();

		// Only the SHA-256 hash and a short prefix are stored. The token itself is
		// shown to the admin exactly once, at creation — there is no reversible
		// copy at rest, so a database leak cannot recover a usable token.
		$entry = array(
			'hash'      => hash( 'sha256', $token ),
			'prefix'    => substr( $token, 0, 12 ),
			'user_id'   => (int) $user_id,
			'label'     => sanitize_text_field( $label ),
			'scope'     => self::sanitize_scope( $scope ),
			'expires'   => max( 0, (int) $expires ),
			'created'   => time(),
			'last_used' => 0,
			'client_id' => sanitize_text_field( (string) $client_id ),
		);
		// On the list as stored, under the lock (change_tokens_waiting());
		// with the mark of the address it is made at, and the push
		// (applies_here()).
		self::change_tokens_waiting(
			static function ( array $tokens ) use ( $entry ) {
				$tokens[] = self::marked( $entry );
				return $tokens;
			}
		);
		return $token;
	}

	/**
	 * The connections a newer one of the same app has followed, for the same
	 * user: another entry with the same client_id and user_id is newer.
	 *
	 * A client that connects again gets a new token and need not hand back the
	 * old one — ChatGPT's «reconnect» leaves the earlier connection working
	 * (seen on 26.09.2026). Nothing is revoked here, on purpose: a second
	 * connection of the same app can be wanted, one for reading and one for
	 * writing, or two people sharing an app registration and a WordPress
	 * account. This only tells the admin which entries to look at; "older" does
	 * not mean "unused", which is what the Last used column is for.
	 *
	 * Only tokens the OAuth flow issued from 4.3.5 on carry a client_id.
	 * Connections made by hand and older entries are never grouped. "Newer"
	 * means a later `created`; on a tie the entry further down the list wins,
	 * because add_token() appends.
	 *
	 * @param array $tokens Stored token entries, in stored order.
	 * @return array<string,bool> Hash => true for every older entry.
	 */
	public static function older_of_same_app( array $tokens ) {
		$groups = array();
		foreach ( $tokens as $i => $t ) {
			// empty() on the offset of anything that is not an entry is true,
			// so a stray value is skipped here as well.
			if ( empty( $t['hash'] ) || empty( $t['client_id'] ) ) {
				continue;
			}
			$key              = (int) ( isset( $t['user_id'] ) ? $t['user_id'] : 0 ) . "\n" . (string) $t['client_id'];
			$groups[ $key ][] = array( (int) ( isset( $t['created'] ) ? $t['created'] : 0 ), $i, (string) $t['hash'] );
		}

		$older = array();
		foreach ( $groups as $members ) {
			$newest = $members[0];
			foreach ( $members as $m ) {
				if ( $m[0] >= $newest[0] ) {
					$newest = $m;
				}
			}
			foreach ( $members as $m ) {
				if ( $m[1] !== $newest[1] ) {
					$older[ $m[2] ] = true;
				}
			}
		}
		return $older;
	}

	/**
	 * Clamp a scope to a known value; anything unknown becomes the safe default.
	 *
	 * @param string $scope Requested scope.
	 * @return string
	 */
	public static function sanitize_scope( $scope ) {
		$scope = (string) $scope;
		// Fail closed: an unrecognised scope becomes the most restrictive one
		// (read), never the widest one. A caller who wants full access must ask
		// for it by name.
		return array_key_exists( $scope, AB_MCP_Tool_Registry::scopes() ) ? $scope : 'read';
	}

	/**
	 * The stored entry for a token hash, or null when there is none. Used to
	 * learn whose connection an admin is about to rotate.
	 *
	 * @param string $hash Token hash.
	 * @return array|null
	 */
	public static function get_token_by_hash( $hash ) {
		foreach ( self::get_tokens() as $entry ) {
			if ( ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], (string) $hash ) ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Rotate a token: issue a fresh secret for an existing entry, keeping its
	 * user, label, scope and expiry. The old secret stops working immediately.
	 * Returns the new plaintext token, or '' if the hash was not found.
	 *
	 * @param string $hash Existing token hash.
	 * @return string
	 */
	public static function rotate_token( $hash ) {
		$tokens = self::fresh_tokens();
		$new    = '';
		foreach ( $tokens as $i => $entry ) {
			if ( ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], (string) $hash ) ) {
				$new                = AB_MCP_Auth::generate_token();
				$entry['hash']      = hash( 'sha256', $new );
				$entry['prefix']    = substr( $new, 0, 12 );
				$entry['created']   = time();
				$entry['last_used'] = 0;
				// The mark of the address it is rotated at, and the push
				// (applies_here()): rotated on a copy, it does not apply on
				// the live site after a push.
				$entry = self::marked( $entry );
				// Move the rotated entry to the end so it becomes the "primary"
				// connection whose new URL the post-rotate notice shows.
				unset( $tokens[ $i ] );
				$tokens   = array_values( $tokens );
				$tokens[] = $entry;
				break;
			}
		}
		if ( '' !== $new ) {
			update_option( self::OPT_TOKENS, $tokens );
		}
		return $new;
	}

	/**
	 * Stamp a token's last-used time (called on successful authentication),
	 * through change_tokens(): on the list as stored, never on the copy this
	 * request read at its start, so a connection removed since stays
	 * removed. The time is only shown, so the lock is tried once: where
	 * another holds it, the time is left out; where the entry is no longer
	 * stored, nothing is written.
	 *
	 * @param string $hash Token hash.
	 */
	public static function touch_token( $hash ) {
		// Throttle: last_used is informational; rewriting the whole token
		// option on every request would hammer the DB on busy sites. Asked
		// of the list this request has first, so a request whose time is
		// not due takes no lock either.
		if ( null === self::to_touch( self::get_tokens(), $hash ) ) {
			return;
		}
		self::change_tokens(
			static function ( array $tokens ) use ( $hash ) {
				$i = self::to_touch( $tokens, $hash );
				if ( null === $i ) {
					return null;
				}
				$tokens[ $i ]['last_used'] = time();
				return $tokens;
			}
		);
	}

	/**
	 * The key of the entry of a token in a list where its last-used time is
	 * due (older than five minutes); null where it is not, or the entry is
	 * not in the list.
	 *
	 * @param array  $tokens Token entries.
	 * @param string $hash   Token hash.
	 * @return int|string|null
	 */
	private static function to_touch( array $tokens, $hash ) {
		foreach ( $tokens as $i => $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], (string) $hash ) ) {
				return time() - (int) ( isset( $entry['last_used'] ) ? $entry['last_used'] : 0 ) > 5 * MINUTE_IN_SECONDS ? $i : null;
			}
		}
		return null;
	}

	/**
	 * Write fields of a token entry, by its hash: the acknowledgement and
	 * the release of «Staging first» (AB_MCP_Staging_Gate) live in the
	 * entry. A field set to null is removed. The fields that identify the
	 * entry (hash, user_id) are not written here.
	 *
	 * The acknowledgement runs in an AI request, so the fields are written
	 * through change_tokens(): on the entry as stored, never on the copy
	 * of the request, under the lock, tried once.
	 *
	 * @param string      $hash   Token hash.
	 * @param array       $fields Field => value.
	 * @param string|null $role   The role of the site the fields were asked
	 *                            for (the «no more» of the gate): written
	 *                            only where the site has it still, read
	 *                            under the lock, so a change of the role
	 *                            that finished since does not keep it
	 *                            (GitHub-Codex at b4076aa8, B).
	 * @return bool Whether they were written: false where no entry has that
	 *              hash, where another holds the lock, where the role is
	 *              another now, or where the list did not read back;
	 *              nothing written then.
	 */
	public static function update_token_fields( $hash, array $fields, $role = null ) {
		unset( $fields['hash'], $fields['user_id'] );
		$done = self::change_tokens(
			static function ( array $tokens ) use ( $hash, $fields, $role ) {
				if ( null !== $role && AB_MCP_Staging::role() !== $role ) {
					return null;
				}
				foreach ( $tokens as $i => $entry ) {
					if ( is_array( $entry ) && ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], (string) $hash ) ) {
						foreach ( $fields as $key => $value ) {
							if ( null === $value ) {
								unset( $tokens[ $i ][ $key ] );
							} else {
								$tokens[ $i ][ $key ] = $value;
							}
						}
						return $tokens;
					}
				}
				return null;
			}
		);
		return is_array( $done );
	}

	/**
	 * Rename a token by its hash.
	 *
	 * @param string $hash  Token hash.
	 * @param string $label New label.
	 */
	public static function rename_token( $hash, $label ) {
		$tokens = self::fresh_tokens();
		foreach ( $tokens as &$entry ) {
			if ( ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], (string) $hash ) ) {
				$entry['label'] = sanitize_text_field( $label );
				break;
			}
		}
		unset( $entry );
		update_option( self::OPT_TOKENS, $tokens );
	}

	/**
	 * Delete a token by its stored hash.
	 *
	 * @param string $hash Token hash.
	 */
	public static function delete_token( $hash ) {
		self::change_tokens_waiting(
			static function ( array $tokens ) use ( $hash ) {
				return array_values(
					array_filter(
						$tokens,
						static function ( $entry ) use ( $hash ) {
							return empty( $entry['hash'] ) || ! hash_equals( (string) $entry['hash'], (string) $hash );
						}
					)
				);
			}
		);
	}
}
