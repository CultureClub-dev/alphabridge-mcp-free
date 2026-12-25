<?php
/**
 * The staging record of a site and its status (free since 4.15.0).
 *
 * The guided way to a staging site needs to know what a site is: the
 * production site the public sees, or the staging site where the work is
 * done first. Only a person can say that, so the role is what a person
 * confirmed, on the settings page or in the hub; what the site shows (the
 * environment type WordPress reports, the address, the preview protection,
 * the search engine visibility) is offered as a suggestion and never taken
 * as proof. A site whose role nobody confirmed counts as the production
 * site (the plan of 31.10.2026, decision 7): the later pre-check of writes
 * holds such a site back rather than wave it through.
 *
 * The record, in AB_MCP_Settings::OPT_OPTIONS under KEY (the option
 * ab_mcp_options, which uninstall.php removes):
 *
 * - role: production or staging, with who confirmed it, when, and where
 *   (SOURCE_FORM on the settings page, SOURCE_HUB from the hub,
 *   SOURCE_COPY from the report of a staging copy, AB_MCP_Sync_Copy,
 *   SOURCE_CODE from a pairing code a person pasted in wp-admin, K5, that
 *   named this live site, SOURCE_CODE_UNBOUND from one that names none). No
 *   role is «unconfirmed». Saving the form on the settings page is a
 *   confirmation by a person: a part the hub or a copy wrote takes the
 *   form as its source then, with who and when, also when its values stay
 *   the same
 *   («Staging first» with the setting require counts the form only,
 *   AB_MCP_Staging_Gate::site_exempt()).
 * - pair: the address of the other site and its role (always the other
 *   one: a pair is one production site and one staging site), with who
 *   confirmed it, when and where. A pair needs a confirmed role; a stored
 *   pair whose role equals this site's role, or a pair without a role,
 *   reads as no pair, so a broken record never counts as paired.
 * - host: the host a person chose, or «unknown»; without a choice the host
 *   is what detect_host() finds.
 *
 * The same record is written by the form on the settings page (a site
 * without the hub, a local copy) and by the hub over the REST route ROUTE
 * with the site token of the person who confirmed the pair there (the
 * plan, decision 6): both say the same, and wp_staging_status reports both
 * the same way, naming the source. Over the route a connection (the hub
 * or an AI assistant with a token) sets the first pair, reads it and sends
 * the stored values again; a pair in force, and the role of a staging
 * site, only a person changes or removes, on the settings page (3a,
 * route_may_write()).
 *
 * The check whether the other site answers is a request from this site to
 * the stored address, made only when asked for (check_partner()): every A
 * and AAAA address of its host must be public, and the connection is tied
 * to exactly these addresses (AB_MCP_Outbound::get(), against DNS
 * rebinding); the request goes through wp_safe_remote_get(), which checks
 * it again, and follows no redirect. It asks the MCP endpoint of the other
 * site without a token, whose 401 names AlphaBridge MCP
 * (AB_MCP_Connection_Doctor::is_own_answer()); the preview protection
 * leaves that endpoint open, so a protected staging site answers too.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-preview-protection.php';
require_once __DIR__ . '/class-outbound.php';
// The key of a staging source and the anchor of a production site follow
// the record (Z8, decision 4): save() and remove_pair() hand them on.
require_once __DIR__ . '/sync/class-sync-key.php';
require_once __DIR__ . '/sync/class-sync-anchor.php';

/**
 * Class AB_MCP_Staging
 */
class AB_MCP_Staging {

	/**
	 * Key of the record in AB_MCP_Settings::OPT_OPTIONS.
	 */
	const KEY = 'staging';

	/**
	 * The roles. UNCONFIRMED is no stored value: it is what a site without
	 * a confirmed role reads as.
	 */
	const ROLE_UNCONFIRMED = 'unconfirmed';
	const ROLE_PRODUCTION  = 'production';
	const ROLE_STAGING     = 'staging';

	/**
	 * Where a role or a pair was confirmed.
	 */
	const SOURCE_FORM = 'form';
	const SOURCE_HUB  = 'hub';
	const SOURCE_COPY = 'copy';
	const SOURCE_CODE = 'code';

	/**
	 * A pairing code that names no live site (written before K5, or by a
	 * staging site without a pair): paired as with SOURCE_CODE, but the pair
	 * does not count with REQUIRE (AB_MCP_Staging_Gate::site_exempt(), H3 of
	 * the fix), since nothing bound the code to this site; the settings page
	 * confirms it as SOURCE_FORM.
	 */
	const SOURCE_CODE_UNBOUND = 'code_unbound';

	/**
	 * The host a person may choose when it is not detected, or to say it
	 * is none of HOSTS.
	 */
	const HOST_UNKNOWN = 'unknown';

	/**
	 * The hosts a person can choose, the ones the staging concept of
	 * 30.10.2026 names. Only some are detected (detect_host()); the others
	 * are chosen by the person.
	 */
	const HOSTS = array(
		'kinsta'     => 'Kinsta',
		'wpengine'   => 'WP Engine',
		'siteground' => 'SiteGround',
		'cloudways'  => 'Cloudways',
		'hostinger'  => 'Hostinger',
		'infomaniak' => 'Infomaniak',
	);

	/**
	 * The guide of a host to its own staging function, on the host's own
	 * site, in English: each page read on 31.10.2026, and each describes
	 * making a staging copy of a WordPress site in the host's control panel.
	 * A host of HOSTS without an entry here (Infomaniak: its guides describe
	 * a second installation by hand, no staging function of its own) is
	 * named with the ways that work with any host, never with a staging
	 * function nobody has read about.
	 */
	const HOST_GUIDES = array(
		'kinsta'     => 'https://kinsta.com/docs/wordpress-hosting/staging-environment/',
		'wpengine'   => 'https://wpengine.com/support/environments/',
		'siteground' => 'https://www.siteground.com/tutorials/staging/create-staging',
		'cloudways'  => 'https://support.cloudways.com/en/articles/5124886-how-to-create-a-staging-environment',
		'hostinger'  => 'https://www.hostinger.com/support/5720286-how-to-create-a-wordpress-staging-environment-in-hostinger/',
	);

	/**
	 * The REST route of the hub, under AB_MCP_REST_NAMESPACE.
	 */
	const ROUTE = '/staging-pair';

	/**
	 * Anchor of the form on the settings page.
	 */
	const ANCHOR = 'ab-staging';

	/**
	 * Beginnings of a host name that suggest a staging site.
	 */
	const DOMAIN_PREFIXES = array( 'staging.', 'stage.', 'dev.', 'test.' );

	/**
	 * Endings of a host name reserved for testing and local networks
	 * (RFC 6761: .test and .localhost; RFC 6762: .local), which suggest a
	 * copy for development.
	 */
	const DOMAIN_SUFFIXES = array( '.test', '.local', '.localhost' );

	/**
	 * The kinds of the next step (next_item()).
	 */
	const NEXT_OPEN      = 'open';
	const NEXT_CHECK     = 'check';
	const NEXT_UNREACHED = 'unreached';
	const NEXT_IN_PLACE  = 'in_place';

	/**
	 * How long the check of the other site waits, in seconds.
	 */
	const CHECK_TIMEOUT = 10;

	/* ----------------------------------------------------------- record */

	/**
	 * The stored record in a known shape. A part that is not exactly what
	 * save() writes reads as absent. A role whose mark does not name this
	 * site (AB_MCP_Settings::staging_inherited(): set at another address, or
	 * before the mark existed) reads as unconfirmed, with no pair: after a
	 * host pushed the staging copy to the live site, the live site does not
	 * hold itself for the copy. The host stays.
	 *
	 * @param array|null $raw The record as read past every cache
	 *                        (AB_MCP_Sync_Anchor::stand()); null reads it.
	 * @return array{role:array|null,pair:array|null,host:array|null}
	 */
	public static function record( $raw = null ) {
		$raw  = null === $raw ? AB_MCP_Settings::get( self::KEY, array() ) : $raw;
		$raw  = is_array( $raw ) ? $raw : array();
		$held = self::held( $raw );
		if ( AB_MCP_Settings::staging_inherited( $raw ) ) {
			$held['role'] = null;
			$held['pair'] = null;
		}
		return $held;
	}

	/**
	 * The record as stored, in the shape of record(), whatever its mark says.
	 *
	 * @param array $raw The record as stored.
	 * @return array{role:array|null,pair:array|null,host:array|null}
	 */
	private static function held( array $raw ) {
		$role = self::read_role( isset( $raw['role'] ) ? $raw['role'] : null );
		return array(
			'role' => $role,
			'pair' => null !== $role ? self::read_pair( isset( $raw['pair'] ) ? $raw['pair'] : null, $role['value'] ) : null,
			'host' => self::read_host( isset( $raw['host'] ) ? $raw['host'] : null ),
		);
	}

	/**
	 * Where the stored role reads as unconfirmed because it was not
	 * confirmed at this address (record()): the role stored and why, for
	 * the page AlphaBridge → Staging and the tools. push where the pair
	 * names this site as the production site of a staging site (a host
	 * pushed the copy to the live site), address otherwise.
	 *
	 * @param array|null $raw The record as stored; null reads it.
	 * @return array{role:string,reason:string}|null Null where the record is not inherited.
	 */
	public static function inherited( $raw = null ) {
		$raw = null === $raw ? AB_MCP_Settings::get( self::KEY, array() ) : $raw;
		if ( ! AB_MCP_Settings::staging_inherited( $raw ) ) {
			return null;
		}
		return array(
			'role'   => $raw['role']['value'],
			'reason' => AB_MCP_Settings::pair_names_this_site( $raw ) ? AB_MCP_Settings::INHERITED_PUSH : AB_MCP_Settings::INHERITED_ADDRESS,
		);
	}

	/**
	 * The random value every change of the role or the pair renews (save(),
	 * remove_pair(); a mere confirmation keeps it, H10), stored beside them
	 * in the record: what a package of
	 * the takeover is bound to besides who confirmed what and when
	 * (AB_MCP_Sync_Export::binding()), so a pair that goes and comes back
	 * within the same second is no longer the pair it was. Null where none
	 * is stored as rebind() writes it.
	 *
	 * @param array|null $raw The record as read past every cache
	 *                        (AB_MCP_Sync_Order::bound()); null reads it.
	 * @return string|null 32 hex digits.
	 */
	public static function bind( $raw = null ) {
		$raw = null === $raw ? AB_MCP_Settings::get( self::KEY, array() ) : $raw;
		return is_array( $raw ) && isset( $raw['bind'] ) && is_string( $raw['bind'] ) && 1 === preg_match( '/^[0-9a-f]{32}\z/', $raw['bind'] ) ? $raw['bind'] : null;
	}

	/**
	 * Store a new value of bind() in the record, on its own: for a record
	 * without one (AB_MCP_Sync_Export). A value that does not read back is
	 * none.
	 *
	 * @return string|null The value, or null.
	 */
	public static function new_bind() {
		$raw = AB_MCP_Settings::get( self::KEY, array() );
		$raw = self::rebind( is_array( $raw ) ? $raw : array() );
		if ( ! isset( $raw['bind'] ) ) {
			return null;
		}
		AB_MCP_Settings::set( self::KEY, $raw );
		return self::bind() === $raw['bind'] ? $raw['bind'] : null;
	}

	/**
	 * A record with a new random value of bind(), or with none where PHP
	 * has no random bytes (a package then binds to nothing and is given out
	 * to nobody).
	 *
	 * @param array $raw The stored record.
	 * @return array
	 */
	private static function rebind( array $raw ) {
		try {
			$raw['bind'] = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $e ) {
			unset( $raw['bind'] );
		}
		return $raw;
	}

	/**
	 * The confirmed role, or ROLE_UNCONFIRMED.
	 *
	 * @return string
	 */
	public static function role() {
		$role = self::record()['role'];
		return null !== $role ? $role['value'] : self::ROLE_UNCONFIRMED;
	}

	/**
	 * What the site counts as: the staging site only where that is
	 * confirmed; the production site otherwise, unconfirmed included.
	 *
	 * @return string ROLE_PRODUCTION or ROLE_STAGING.
	 */
	public static function treated_as() {
		return self::ROLE_STAGING === self::role() ? self::ROLE_STAGING : self::ROLE_PRODUCTION;
	}

	/**
	 * The other role of a pair.
	 *
	 * @param string $role ROLE_PRODUCTION or ROLE_STAGING.
	 * @return string
	 */
	public static function other_role( $role ) {
		return self::ROLE_STAGING === $role ? self::ROLE_PRODUCTION : self::ROLE_STAGING;
	}

	/**
	 * Is a value a role that can be confirmed?
	 *
	 * @param mixed $role Value.
	 * @return bool
	 */
	public static function is_role( $role ) {
		return self::ROLE_PRODUCTION === $role || self::ROLE_STAGING === $role;
	}

	/**
	 * A stored role, or null.
	 *
	 * @param mixed $raw Stored value.
	 * @return array|null
	 */
	private static function read_role( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['value'] ) || ! self::is_role( $raw['value'] ) ) {
			return null;
		}
		return array_merge( array( 'value' => $raw['value'] ), self::read_who( $raw ) );
	}

	/**
	 * A stored pair, or null: the address as save() normalises it and the
	 * other role.
	 *
	 * @param mixed  $raw  Stored value.
	 * @param string $role This site's confirmed role.
	 * @return array|null
	 */
	private static function read_pair( $raw, $role ) {
		if ( ! is_array( $raw ) || ! isset( $raw['partner_url'], $raw['partner_role'] ) ) {
			return null;
		}
		if ( '' === $raw['partner_url'] || self::normalize_url( $raw['partner_url'] ) !== $raw['partner_url'] ) {
			return null;
		}
		if ( ! self::is_role( $raw['partner_role'] ) || $raw['partner_role'] === $role ) {
			return null;
		}
		return array_merge(
			array(
				'partner_url'  => $raw['partner_url'],
				'partner_role' => $raw['partner_role'],
			),
			self::read_who( $raw )
		);
	}

	/**
	 * A stored choice of host, or null.
	 *
	 * @param mixed $raw Stored value.
	 * @return array|null
	 */
	private static function read_host( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['value'] ) || ! is_string( $raw['value'] ) ) {
			return null;
		}
		if ( self::HOST_UNKNOWN !== $raw['value'] && ! isset( self::HOSTS[ $raw['value'] ] ) ) {
			return null;
		}
		return array_merge( array( 'value' => $raw['value'] ), self::read_who( $raw ) );
	}

	/**
	 * Who, when and where of a stored part.
	 *
	 * @param array $raw Stored part.
	 * @return array{user_id:int,user_login:string,source:string,at:int}
	 */
	private static function read_who( array $raw ) {
		$source = isset( $raw['source'] ) ? $raw['source'] : '';
		return array(
			'user_id'    => isset( $raw['user_id'] ) ? (int) $raw['user_id'] : 0,
			'user_login' => isset( $raw['user_login'] ) && is_string( $raw['user_login'] ) ? $raw['user_login'] : '',
			'source'     => in_array( $source, array( self::SOURCE_FORM, self::SOURCE_HUB, self::SOURCE_COPY, self::SOURCE_CODE, self::SOURCE_CODE_UNBOUND ), true ) ? $source : '',
			'at'         => isset( $raw['at'] ) ? (int) $raw['at'] : 0,
		);
	}

	/**
	 * An address of a site as stored: scheme and host in lower case, the
	 * port unless it is the one of the scheme, the path without a slash at
	 * the end; '' for anything that is
	 * no http(s) address of a host, that holds a space, a control character
	 * or a character an address writes encoded (a quote, < >, a backslash,
	 * ^ ` { | }), or that carries a user name, a password, a query or a
	 * fragment (a password does not belong in this record, and the other
	 * parts name no site).
	 *
	 * @param mixed $url Address.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( strlen( $url ) > 2048 || ! preg_match( '#^https?://#i', $url ) || preg_match( '/[\x00-\x20\x7f"<>\\\\^`{|}]/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}
		$scheme = strtolower( $parts['scheme'] );
		$out    = $scheme . '://' . strtolower( $parts['host'] );
		// The port of the scheme is the address without it.
		if ( isset( $parts['port'] ) && (int) $parts['port'] !== ( 'https' === $scheme ? 443 : 80 ) ) {
			$out .= ':' . (int) $parts['port'];
		}
		return $out . rtrim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
	}

	/**
	 * Do two addresses name the same site? As normalize_url() stores them
	 * (host without regard to case, the port of the scheme left out, no
	 * slash at the end), and with either scheme: http:// and https:// of one
	 * host and path are one site.
	 *
	 * @param string $a Address.
	 * @param string $b Address.
	 * @return bool
	 */
	public static function same_site( $a, $b ) {
		$strip = static function ( $url ) {
			return (string) preg_replace( '#^https?://#', '', self::normalize_url( $url ) );
		};
		$a = $strip( $a );
		return '' !== $a && $strip( $b ) === $a;
	}

	/**
	 * Confirm the role of this site and the pair, as the settings page and
	 * the hub do. Nothing is written when anything is wrong. A part that
	 * stays as it was keeps who confirmed it, when and where, unless the
	 * settings page saves it over a record of the hub: that is a person's
	 * confirmation, and the part takes the form as its source, with who and
	 * when (see the head of this class).
	 *
	 * A role of ROLE_UNCONFIRMED takes the confirmed role back (the
	 * settings page only); a pair needs a confirmed role, so it goes with
	 * it, and an address with it is refused. An empty address removes the
	 * pair (the settings page only; the hub always names the other site).
	 * With SOURCE_HUB it writes as it says; the route of the hub decides
	 * before it writes whether a pair in force stays (rest_write(),
	 * route_may_write(), 3a): that rule is one of the two calls of the
	 * route, not of save().
	 *
	 * @param string      $role         ROLE_UNCONFIRMED, ROLE_PRODUCTION or ROLE_STAGING.
	 * @param string      $partner_url  Address of the other site, or ''.
	 * @param string|null $partner_role Its role; null for the other one (the settings page).
	 * @param int         $user_id      Who confirms.
	 * @param string      $source       SOURCE_FORM or SOURCE_HUB.
	 * @return array{role_changed:bool,pair_changed:bool}|WP_Error The
	 *         refusal of validate(), of AB_MCP_Sync_Anchor::forget() where
	 *         the anchored key of the old pair cannot be kept as revoked,
	 *         of AB_MCP_Sync_Key::renew() where the key of a confirmed
	 *         staging site was not stored, of the withdrawal of a staging
	 *         copy prepared here (withdraw_copy()), or of locked().
	 */
	public static function save( $role, $partner_url, $partner_role, $user_id, $source ) {
		return self::locked(
			static function () use ( $role, $partner_url, $partner_role, $user_id, $source ) {
				return self::save_and_settle( $role, $partner_url, $partner_role, $user_id, $source );
			}
		);
	}

	/**
	 * The body of save() under its lock: save_locked(), and where it saved,
	 * the mark of a staging copy on this site goes (AB_MCP_Sync_Copy::settled(),
	 * M3 of «Einrichtung»: it stays until role or pair are saved here).
	 *
	 * @param string      $role         See save().
	 * @param string      $partner_url  See save().
	 * @param string|null $partner_role See save().
	 * @param int         $user_id      See save().
	 * @param string      $source       See save().
	 * @param array|null  $stand        See save_locked().
	 * @return array{role_changed:bool,pair_changed:bool}|WP_Error See save().
	 */
	private static function save_and_settle( $role, $partner_url, $partner_role, $user_id, $source, $stand = null ) {
		$saved = self::save_locked( $role, $partner_url, $partner_role, $user_id, $source, $stand );
		if ( ! is_wp_error( $saved ) && class_exists( 'AB_MCP_Sync_Copy' ) ) {
			AB_MCP_Sync_Copy::settled();
		}
		return $saved;
	}

	/**
	 * The body of save(), for a caller that holds the lock of locked()
	 * already (the report of a copy, AB_MCP_Sync_Copy; A4: the lock is not
	 * taken twice). With SOURCE_COPY the address is required, as from the
	 * hub, and the pair is written anew also where it stays the same (M2):
	 * who prepared the copy, the source, the time; the anchor and the key
	 * are the caller's (keys()). SOURCE_CODE (a pairing code a person pasted,
	 * K5) the same, and a preparation of a copy that waits here is always
	 * withdrawn, also at the same pair: the code is a person's decision for
	 * this pair. The route of the hub gives the stand it decided on
	 * (route_may_write(), A1 and A5 of 3a): the record is the one stored
	 * there, not the one the request holds, and the anchor is not read
	 * again after a preparation of a copy is withdrawn.
	 *
	 * @param string      $role         See save().
	 * @param string      $partner_url  See save().
	 * @param string|null $partner_role See save().
	 * @param int         $user_id      See save().
	 * @param string      $source       SOURCE_FORM, SOURCE_HUB, SOURCE_COPY, SOURCE_CODE or SOURCE_CODE_UNBOUND.
	 * @param array|null  $stand        What AB_MCP_Sync_Anchor::stand() gave under the lock; null reads the record as the request holds it.
	 * @return array{role_changed:bool,pair_changed:bool}|WP_Error See save().
	 */
	public static function save_locked( $role, $partner_url, $partner_role, $user_id, $source, $stand = null ) {
		$checked = self::validate( $role, $partner_url, $partner_role, $source );
		if ( array() !== $checked['problems'] ) {
			return self::invalid( $checked['problems'] );
		}
		$url          = $checked['url'];
		$partner_role = $checked['partner_role'];
		$unconfirm    = self::ROLE_UNCONFIRMED === $role;

		$raw    = null === $stand ? AB_MCP_Settings::get( self::KEY, array() ) : $stand['record'];
		$raw    = is_array( $raw ) ? $raw : array();
		$stored = self::record( $raw );
		$who    = self::who( (int) $user_id, (string) $source );
		// A record whose role was not confirmed at this address (record()):
		// every save is a change here and writes the mark of this address,
		// «Not confirmed» included; its pair, as stored, is the old one.
		$inherited = AB_MCP_Settings::staging_inherited( $raw );
		$held      = self::held( $raw );
		$pushed    = AB_MCP_Settings::push_state( $raw );

		// A person confirms what the hub wrote: the same value, now with the
		// form or the code as its source (by_person()).
		$confirms  = static function ( $part ) use ( $source ) {
			return self::by_person( $source ) && null !== $part && ! self::by_person( $part['source'] );
		};
		$confirmed = false;

		$role_changed = $unconfirm
			? null !== $stored['role']
			: ( null === $stored['role'] || $stored['role']['value'] !== $role );
		if ( $unconfirm ) {
			unset( $raw['role'] );
		} elseif ( $role_changed || $confirms( $stored['role'] ) ) {
			$raw['role'] = array_merge( array( 'value' => $role ), $who );
			$confirmed   = $confirmed || ! $role_changed;
		}

		// A stored pair exists only with a stored role, and its role is the
		// other one; a new role therefore never keeps the old pair.
		$keep_pair    = '' !== $url && null !== $stored['pair']
			&& $stored['pair']['partner_url'] === $url && $stored['pair']['partner_role'] === $partner_role;
		$pair_changed = ! $keep_pair && ( '' !== $url || null !== $held['pair'] );
		if ( '' === $url ) {
			unset( $raw['pair'] );
		} elseif ( ! $keep_pair || $confirms( $stored['pair'] ) || self::anew( $source ) ) {
			$raw['pair'] = array_merge(
				array(
					'partner_url'  => $url,
					'partner_role' => $partner_role,
				),
				$who
			);
			$confirmed   = $confirmed || $keep_pair;
		}

		// A person changes or confirms role or pair: a preparation of a
		// staging copy that waits here is withdrawn first, so a copy made
		// before cannot couple over this decision (H1, withdraws()).
		if ( self::withdraws( $source, $role_changed || $pair_changed || $confirmed || $inherited ) ) {
			$withdrawn = self::withdraw_copy();
			if ( is_wp_error( $withdrawn ) ) {
				return $withdrawn;
			}
		}

		$keys = self::keys( $role, $source, $stored['role'], $pair_changed, $role_changed, $confirms( $stored['role'] ), $stand );
		if ( is_wp_error( $keys ) ) {
			return $keys;
		}

		if ( $role_changed || $pair_changed || $confirmed || $inherited ) {
			// A mere confirmation keeps bind(), and with it the switch and the
			// account of fetching (H10); a copy's pair is a new site (M2).
			// One write, with the mark of this address and the push state
			// as it held before (AB_MCP_Settings::store_staging()).
			// Not stored (B2): nothing is cleaned up, and nothing reads as saved.
			if ( ! AB_MCP_Settings::store_staging( $role_changed || $pair_changed || $inherited || self::anew( $source ) ? self::rebind( $raw ) : $raw, $pushed ) ) {
				return new WP_Error( 'ab_mcp_staging_store', self::store_failed(), array( 'status' => 500 ) );
			}
			// The packages fetched for the old pair go, and a switch with them
			// (bound to another bind() than the one stored now: where the
			// record was not stored, everything stays as it was).
			if ( class_exists( 'AB_MCP_Sync_Order' ) ) {
				AB_MCP_Sync_Order::forget();
			}
			// On the live site a copy or a code may still be taken back: its
			// caller does it then (AB_MCP_Sync_Copy::couple()).
			if ( class_exists( 'AB_MCP_Sync_Pickup' ) && ! ( self::ROLE_PRODUCTION === $role && self::anew( $source ) ) ) {
				AB_MCP_Sync_Pickup::forget_board();
			}
		}
		// The restore points of a staging copy end on a stored decision only
		// (P1 of the Steuerung): a role other than staging stored here, read
		// back after the write (n2 after the confirmation by Codex: set()
		// says nothing of a write that failed), and where this request read
		// the role as unconfirmed only, stored by a person (P2-B1: the hub
		// may write a role there under another host; no point ends by the
		// host of a request, rule of the Steuerung 19.12. 06:37).
		if ( $role_changed && self::ROLE_STAGING !== $role && ( ! $inherited || self::by_person( $source ) ) && class_exists( 'AB_MCP_Restore_Points' ) ) {
			$now = self::record();
			if ( null === $now['role'] || self::ROLE_STAGING !== $now['role']['value'] ) {
				AB_MCP_Restore_Points::on_role_stored();
			}
		}
		// A connection that asked «Staging first» to ask no more said so for
		// the site as it was; with another role it is asked again.
		if ( $role_changed && class_exists( 'AB_MCP_Staging_Gate' ) ) {
			AB_MCP_Staging_Gate::on_role_changed();
		}
		// A site with any other role keeps no key.
		if ( self::ROLE_STAGING !== $role ) {
			AB_MCP_Sync_Key::forget();
		}
		return array(
			'role_changed' => $role_changed,
			'pair_changed' => $pair_changed,
		);
	}

	/**
	 * Does a person write with this source, in wp-admin: the settings page
	 * (SOURCE_FORM) or a pairing code that named this live site
	 * (SOURCE_CODE, K5)? What a person wrote counts as confirmed by a person
	 * (P1-N1 of K5); a code that names no live site does not, so the
	 * settings page confirms its pair (H3 of the fix).
	 *
	 * @param string $source Where.
	 * @return bool
	 */
	private static function by_person( $source ) {
		return self::SOURCE_FORM === $source || self::SOURCE_CODE === $source;
	}

	/**
	 * Is the pair of this source a new site, written anew also at the same
	 * address, with a new bind() (M2): the report of a copy, a pairing code
	 * (K5, also one that names no live site)? Its address is required, its
	 * anchor the caller's (keys()).
	 *
	 * @param string $source Where.
	 * @return bool
	 */
	private static function anew( $source ) {
		return self::SOURCE_COPY === $source || self::code( $source );
	}

	/**
	 * Is the source a pairing code a person pasted (K5): one that named this
	 * live site, or one that names none?
	 *
	 * @param string $source Where.
	 * @return bool
	 */
	private static function code( $source ) {
		return self::SOURCE_CODE === $source || self::SOURCE_CODE_UNBOUND === $source;
	}

	/**
	 * Does a write withdraw a preparation of a staging copy that waits here
	 * (withdraw_copy(), H1): a person's change or confirmation of role or
	 * pair, a pairing code always, also at the same pair (the code is a
	 * person's decision for this pair, K5); the report of a copy never (its
	 * own, A3).
	 *
	 * @param string $source  Where.
	 * @param bool   $changed Whether role or pair change or are confirmed.
	 * @return bool
	 */
	private static function withdraws( $source, $changed ) {
		return self::code( $source ) || ( self::SOURCE_COPY !== $source && $changed );
	}

	/**
	 * The anchor and the key a write of save() changes, before anything is
	 * written. From the report of a copy (SOURCE_COPY) or a pairing code
	 * (SOURCE_CODE): neither; the anchor is the caller's
	 * (AB_MCP_Sync_Copy::couple(), A3: the old pair keeps its trust until
	 * the new anchor stands), and the key of a copy is the one the live site
	 * confirmed (part K2, S1).
	 *
	 * @param string     $role           The role written.
	 * @param string     $source         Where.
	 * @param array|null $stored_role    The stored role.
	 * @param bool       $pair_changed   Another pair.
	 * @param bool       $role_changed   Another role.
	 * @param bool       $role_confirmed The form confirms the stored role.
	 * @param array|null $stand          See save_locked().
	 * @return true|WP_Error
	 */
	private static function keys( $role, $source, $stored_role, $pair_changed, $role_changed, $role_confirmed, $stand = null ) {
		if ( self::anew( $source ) ) {
			return true;
		}
		// Another pair takes the anchor of the old one away (a new role never
		// keeps the pair, see save_locked()); before anything is written, so
		// that a key that cannot be kept as revoked leaves the pair as it was.
		if ( $pair_changed ) {
			$forgot = AB_MCP_Sync_Anchor::forget( $stand );
			if ( is_wp_error( $forgot ) ) {
				return $forgot;
			}
		}
		// The key of a staging source (Z8, decision 4): a person who confirms
		// the role staging site (the role written now, as a new role or as the
		// form's confirmation of the hub's) gives the site a new source id and
		// key, which the production site has to confirm anew. Made before
		// anything is written: where the new key is not stored, nothing is,
		// the role is not confirmed, and renew() has removed the old key. The
		// form that confirms a role a copy wrote keeps its key: the live site
		// confirmed it (H10).
		$adopted = ! $role_changed && null !== $stored_role && self::SOURCE_COPY === $stored_role['source'];
		if ( self::ROLE_STAGING === $role && ( $role_changed || $role_confirmed ) && ! $adopted ) {
			$key = AB_MCP_Sync_Key::renew();
			if ( is_wp_error( $key ) ) {
				return $key;
			}
		}
		return true;
	}

	/**
	 * At the end of every request (shutdown): a staging copy cloned again
	 * from its live site after a push gives its record a new value
	 * (AB_MCP_Settings::cloned_after_push(), store_copy()), so that its push
	 * is a new push there and nothing revoked, rotated or switched off on
	 * the live site since applies again (Codex A, decision A of 19.12.). The
	 * check reads the options WordPress has loaded; the write runs under
	 * the lock of locked() and reads everything again. Where the lock is
	 * held, the next request does it.
	 */
	public static function at_shutdown() {
		if ( AB_MCP_Settings::cloned_after_push() ) {
			self::locked( array( 'AB_MCP_Settings', 'store_copy' ) );
		}
	}

	/**
	 * Withdraw a preparation of a staging copy that waits on this site
	 * (AB_MCP_Sync_Copy::withdraw(), H1): before a person's change of role
	 * or pair is written, under the lock of locked(); also where a pairing
	 * code changes nothing (AB_MCP_Sync_Copy::couple_code(), K5).
	 *
	 * @return true|WP_Error The refusal where secret or mark do not read back as gone.
	 */
	public static function withdraw_copy() {
		if ( ! class_exists( 'AB_MCP_Sync_Copy' ) || ! class_exists( 'AB_MCP_Sync_Order' ) || AB_MCP_Sync_Copy::withdraw() ) {
			return true;
		}
		return new WP_Error( 'ab_mcp_staging_withdraw', __( 'Nothing was changed: the staging copy prepared on this site could not be withdrawn (the database refused or changed the write), and a copy made before could still connect. Once the database of this site accepts changes again, try again.', 'alphabridge-mcp' ), array( 'status' => 500 ) );
	}

	/**
	 * Run a write of the record or the anchor under the lock of the staging
	 * copy (AB_MCP_Sync_Copy::OPTION_LOCK), which the report of a copy holds
	 * while it changes pair and anchor in single rows (A3, A4). Where another
	 * holds it, nothing runs. Without the classes of the takeover loaded
	 * (the unit tests of the page) no report of a copy runs, so there is
	 * nothing to wait for.
	 *
	 * @param callable $body The write; what it gives is given.
	 * @return mixed|WP_Error
	 */
	public static function locked( callable $body ) {
		if ( ! class_exists( 'AB_MCP_Sync_Copy' ) || ! class_exists( 'AB_MCP_Sync_Order' ) ) {
			return call_user_func( $body );
		}
		$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Copy::OPTION_LOCK, AB_MCP_Sync_Copy::LOCK_TTL );
		if ( null === $lock ) {
			return new WP_Error( 'ab_mcp_staging_busy', __( 'Nothing was changed: the pair or the key of the staging site is being changed on this site at this moment, for example by the report of a staging copy. Wait a minute, then do it again.', 'alphabridge-mcp' ), array( 'status' => 409 ) );
		}
		try {
			return call_user_func( $body );
		} finally {
			AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Copy::OPTION_LOCK, $lock );
		}
	}

	/**
	 * What save() checks, without writing: the problems (codes of
	 * problem()), the address as it would be stored and the role of the
	 * other site.
	 *
	 * @param string      $role         See save().
	 * @param string      $partner_url  See save().
	 * @param string|null $partner_role See save().
	 * @param string      $source       See save().
	 * @return array{problems:string[],url:string,partner_role:string|null}
	 */
	public static function validate( $role, $partner_url, $partner_role, $source ) {
		$problems = array();
		$copy     = self::anew( $source );
		$hub      = self::SOURCE_HUB === $source || $copy;
		if ( ! $hub && self::SOURCE_FORM !== $source ) {
			$problems[] = 'source';
		}
		$unconfirm = ! $hub && self::ROLE_UNCONFIRMED === $role;
		if ( ! $unconfirm && ! self::is_role( $role ) ) {
			$problems[] = 'role';
		}
		$partner_url = is_string( $partner_url ) ? trim( $partner_url ) : '';
		$url         = '';
		if ( '' !== $partner_url || $hub ) {
			$url = self::normalize_url( $partner_url );
			if ( '' === $url ) {
				$problems[] = 'partner_url';
			} elseif ( self::same_site( $url, home_url() ) ) {
				$problems[] = 'self';
			} elseif ( false !== filter_var( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
				// WordPress asks no IPv6 address (wp_http_validate_url()
				// reads a host as IPv4 or as a name), so the check could
				// never reach such a partner. An IPv4 address works and
				// stays allowed: a fresh staging server may have no name yet.
				$problems[] = 'ipv6';
			}
			if ( null === $partner_role && ( ! $hub || $copy ) && self::is_role( $role ) ) {
				$partner_role = self::other_role( $role );
			}
			if ( $unconfirm ) {
				$problems[] = 'no_role';
			} elseif ( ! self::is_role( $partner_role ) ) {
				$problems[] = 'partner_role';
			} elseif ( $partner_role === $role ) {
				$problems[] = 'same_roles';
			}
		}
		return array(
			'problems'     => $problems,
			'url'          => $url,
			'partner_role' => $partner_role,
		);
	}

	/**
	 * Is a value a choice of host: a key of HOSTS, HOST_UNKNOWN, or '' for
	 * «as detected»?
	 *
	 * @param mixed $choice Value.
	 * @return bool
	 */
	public static function is_host_choice( $choice ) {
		return '' === $choice || self::HOST_UNKNOWN === $choice || ( is_string( $choice ) && isset( self::HOSTS[ $choice ] ) );
	}

	/**
	 * Choose the host, or take the choice back ('': as detected).
	 *
	 * @param string $choice  A key of HOSTS, HOST_UNKNOWN or ''.
	 * @param int    $user_id Who chooses.
	 * @return bool|WP_Error Whether anything changed.
	 */
	public static function set_host( $choice, $user_id ) {
		if ( ! self::is_host_choice( $choice ) ) {
			return self::invalid( array( 'host' ) );
		}
		$raw    = AB_MCP_Settings::get( self::KEY, array() );
		$raw    = is_array( $raw ) ? $raw : array();
		$stored = self::record()['host'];
		if ( '' === $choice ) {
			if ( null === $stored ) {
				return false;
			}
			unset( $raw['host'] );
		} else {
			if ( null !== $stored && $stored['value'] === $choice ) {
				return false;
			}
			$who = self::who( (int) $user_id, self::SOURCE_FORM );
			unset( $who['source'] );
			$raw['host'] = array_merge( array( 'value' => $choice ), $who );
		}
		AB_MCP_Settings::set( self::KEY, $raw );
		return true;
	}

	/**
	 * Who, when and where for a part written now.
	 *
	 * @param int    $user_id Who.
	 * @param string $source  Where.
	 * @return array
	 */
	private static function who( $user_id, $source ) {
		$user = get_user_by( 'id', $user_id );
		return array(
			'user_id'    => $user_id,
			'user_login' => ( is_object( $user ) && isset( $user->user_login ) ) ? (string) $user->user_login : '',
			'source'     => $source,
			'at'         => time(),
		);
	}

	/**
	 * The sentence of a record of role and pair the database did not store
	 * (B2 of Codex at the end of branch 1), for the error and the notice.
	 *
	 * @return string
	 */
	public static function store_failed() {
		return __( 'Nothing was saved: the role of this site did not read back from the database (the database refused or changed the write). Once the database of this site accepts changes again, try again.', 'alphabridge-mcp' );
	}

	/**
	 * The refusal of save() and set_host(): every problem in one sentence,
	 * the fields in the data, HTTP 400 for the REST route. Also of a pairing
	 * code (AB_MCP_Sync_Anchor::check_code(), K5).
	 *
	 * @param string[] $problems Codes, see problem().
	 * @return WP_Error
	 */
	public static function invalid( array $problems ) {
		$problems = array_values( array_unique( $problems ) );
		return new WP_Error(
			'ab_mcp_staging_invalid',
			/* translators: %s: what is wrong, one or more sentences. */
			sprintf( __( 'Nothing was saved: %s', 'alphabridge-mcp' ), implode( ' ', array_map( array( __CLASS__, 'problem' ), $problems ) ) ),
			array(
				'status'   => 400,
				'problems' => $problems,
			)
		);
	}

	/**
	 * What is wrong, for a code of invalid().
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function problem( $code ) {
		switch ( $code ) {
			case 'source':
				return __( 'The source must be the hub.', 'alphabridge-mcp' );
			case 'role':
				return __( 'The role of this site must be production site or staging site.', 'alphabridge-mcp' );
			case 'partner_role':
				return __( 'The role of the other site must be production site or staging site.', 'alphabridge-mcp' );
			case 'same_roles':
				return __( 'The two roles must differ: a pair is one production site and one staging site.', 'alphabridge-mcp' );
			case 'partner_url':
				return __( 'The address of the other site must be an http:// or https:// address, without user name, password, query or fragment.', 'alphabridge-mcp' );
			case 'self':
				return __( 'The address of the other site is the address of this site.', 'alphabridge-mcp' );
			case 'no_role':
				return __( 'A pair needs the role of this site first: choose production site or staging site.', 'alphabridge-mcp' );
			case 'ipv6':
				return __( 'The address of the other site is an IPv6 address, which WordPress does not ask: use the host name of the other site.', 'alphabridge-mcp' );
			default:
				return __( 'The host must be one of the list, or not known.', 'alphabridge-mcp' );
		}
	}

	/* ------------------------------------------------------- suggestion */

	/**
	 * What the site shows about its role: hints, never proof. Each hint
	 * names where it comes from. The search engine visibility counts only
	 * while the preview protection is off; with it on, the 0 is the
	 * protection's own.
	 *
	 * @return array{role:string,hints:array<int,array{source:string,finding:string}>}
	 */
	public static function suggestion() {
		$hints = array();

		$environment = wp_get_environment_type();
		if ( 'production' !== $environment ) {
			$hints[] = array(
				'source'  => 'environment_type',
				/* translators: %s: the environment type, such as staging or development. */
				'finding' => sprintf( __( 'WordPress reports the environment type “%s”.', 'alphabridge-mcp' ), $environment ),
			);
		}

		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( self::DOMAIN_PREFIXES as $prefix ) {
			if ( 0 === strpos( $host, $prefix ) ) {
				$hints[] = array(
					'source'  => 'domain',
					/* translators: %s: the beginning of the address, such as staging. */
					'finding' => sprintf( __( 'The address begins with “%s”.', 'alphabridge-mcp' ), $prefix ),
				);
			}
		}
		foreach ( self::DOMAIN_SUFFIXES as $suffix ) {
			if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
				$hints[] = array(
					'source'  => 'domain',
					/* translators: %s: the end of the address, such as .test. */
					'finding' => sprintf( __( 'The address ends in “%s”, a name for testing or local development.', 'alphabridge-mcp' ), $suffix ),
				);
			}
		}

		// An inherited protection (AB_MCP_Preview_Protection::state()) set
		// the 0 of blog_public on the staging site it came from: while it is
		// stored, the 0 says nothing about this site.
		$protection = AB_MCP_Preview_Protection::state();
		if ( $protection['on'] ) {
			$hints[] = array(
				'source'  => 'preview_protection',
				'finding' => __( 'The password protection is on.', 'alphabridge-mcp' ),
			);
		} elseif ( ! $protection['inherited'] && '0' === (string) get_option( 'blog_public', '1' ) ) {
			$hints[] = array(
				'source'  => 'blog_public',
				'finding' => __( 'Search engines are discouraged (blog_public is 0).', 'alphabridge-mcp' ),
			);
		}

		return array(
			'role'  => array() !== $hints ? self::ROLE_STAGING : self::ROLE_PRODUCTION,
			'hints' => $hints,
		);
	}

	/* ------------------------------------------------------------- host */

	/**
	 * The host, from what the site shows. The markers are the ones WP Rocket
	 * uses to recognise these hosts (wp-media/wp-rocket,
	 * inc/ThirdParty/Hostings/HostResolver.php, read 31.10.2026), in its
	 * order; Hostinger and Infomaniak have none there and are only chosen.
	 * SiteGround's is its optimisation plugin, which also runs elsewhere:
	 * the evidence says so, and a person's choice overrides it.
	 *
	 * @param array|null $server  Server variables; $_SERVER when null.
	 * @param array|null $plugins Active plugins (basenames); the site's when null.
	 * @return array{host:string,evidence:string[]} host '' when nothing was found.
	 */
	public static function detect_host( $server = null, $plugins = null ) {
		$server  = is_array( $server ) ? $server : $_SERVER; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared, never output.
		$plugins = is_array( $plugins ) ? $plugins : self::active_plugins();
		if ( isset( $server['cw_allowed_ip'] ) ) {
			return self::found( 'cloudways', 'The server variable cw_allowed_ip is set.' );
		}
		if ( isset( $server['DOCUMENT_ROOT'] ) && false !== strpos( (string) $server['DOCUMENT_ROOT'], '.cloudwaysapps.com/' ) ) {
			return self::found( 'cloudways', 'The document root lies below .cloudwaysapps.com/.' );
		}
		if ( class_exists( 'WpeCommon', false ) && function_exists( 'wpe_param' ) ) {
			return self::found( 'wpengine', 'The class WpeCommon and the function wpe_param of WP Engine\'s must-use plugin are loaded.' );
		}
		if ( isset( $server['KINSTA_CACHE_ZONE'] ) ) {
			return self::found( 'kinsta', 'The server variable KINSTA_CACHE_ZONE is set.' );
		}
		if ( in_array( 'sg-cachepress/sg-cachepress.php', $plugins, true ) ) {
			return self::found( 'siteground', 'The plugin SiteGround Speed Optimizer (sg-cachepress) is active; it runs on other hosts too, so this is a hint.' );
		}
		return array(
			'host'     => '',
			'evidence' => array(),
		);
	}

	/**
	 * A detected host with its evidence.
	 *
	 * @param string $host     Key of HOSTS.
	 * @param string $evidence What showed it.
	 * @return array
	 */
	private static function found( $host, $evidence ) {
		return array(
			'host'     => $host,
			'evidence' => array( $evidence ),
		);
	}

	/**
	 * Active plugins of this site and of the network, as basenames.
	 *
	 * @return string[]
	 */
	private static function active_plugins() {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_filter( array_map( 'strval', $active ) ) );
	}

	/**
	 * The guide of a host to its own staging function (HOST_GUIDES).
	 *
	 * @param string $host A key of HOSTS, or HOST_UNKNOWN.
	 * @return string|null The address, or null where none is known.
	 */
	public static function host_guide( $host ) {
		return is_string( $host ) && isset( self::HOST_GUIDES[ $host ] ) ? self::HOST_GUIDES[ $host ] : null;
	}

	/**
	 * The host as it counts: the person's choice, else the detected one,
	 * else unknown; with the guide to its staging function where one is
	 * known (host_guide()).
	 *
	 * @return array{value:string,name:string,source:string,detected:string|null,evidence:string[],chosen_by:array|null,guide:string|null}
	 */
	public static function host() {
		$chosen   = self::record()['host'];
		$detected = self::detect_host();
		if ( null !== $chosen ) {
			$value  = $chosen['value'];
			$source = 'chosen';
		} elseif ( '' !== $detected['host'] ) {
			$value  = $detected['host'];
			$source = 'detected';
		} else {
			$value  = self::HOST_UNKNOWN;
			$source = 'none';
		}
		return array(
			'value'     => $value,
			'name'      => isset( self::HOSTS[ $value ] ) ? self::HOSTS[ $value ] : '',
			'source'    => $source,
			'detected'  => '' !== $detected['host'] ? $detected['host'] : null,
			'evidence'  => $detected['evidence'],
			'chosen_by' => null !== $chosen ? self::who_out( $chosen, false ) : null,
			'guide'     => self::host_guide( $value ),
		);
	}

	/* ------------------------------------------------------ partner check */

	/**
	 * The address the check asks: the MCP endpoint of the other site as a
	 * query, which needs no pretty permalinks there.
	 *
	 * @param string $partner_url Stored address.
	 * @return string
	 */
	public static function check_url( $partner_url ) {
		return $partner_url . '/?rest_route=/' . AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE;
	}

	/**
	 * Ask the other site whether AlphaBridge MCP answers there. One GET to
	 * its MCP endpoint without a token, tied to the checked addresses of its
	 * host (AB_MCP_Outbound::get()); nothing is sent about this site (the
	 * user agent names the plugin only), and no redirect is followed.
	 *
	 * @param string $partner_url Stored address.
	 * @return array{status:string,url:string,http_status:int|null,finding:string,location?:string}
	 */
	public static function check_partner( $partner_url ) {
		$url      = self::check_url( $partner_url );
		$out      = array(
			'url'         => $url,
			'http_status' => null,
		);
		// On the port of the stored address, also one WordPress does not ask
		// by itself (8443), for this request only (AB_MCP_Outbound::get_partner()).
		$response = AB_MCP_Outbound::get_partner(
			$url,
			array(
				'timeout'             => self::CHECK_TIMEOUT,
				'limit_response_size' => 4096,
				'headers'             => array( 'Accept' => 'application/json' ),
				'user-agent'          => 'AlphaBridge-MCP/' . AB_MCP_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			switch ( $response->get_error_code() ) {
				case 'ab_mcp_outbound_local':
					$out['status'] = 'blocked';
					/* translators: %s: address of the other site. */
					$out['finding'] = sprintf( __( 'This site does not contact %s: the address is local or private. A local copy cannot be checked from here.', 'alphabridge-mcp' ), $partner_url );
					break;
				case 'ab_mcp_outbound_unresolved':
					$out['status'] = 'unresolved';
					/* translators: %s: address of the other site. */
					$out['finding'] = sprintf( __( 'The name of the other site %s does not resolve to an address.', 'alphabridge-mcp' ), $partner_url );
					break;
				case 'ab_mcp_outbound_proxy':
					$out['status'] = 'proxy';
					/* translators: %s: address of the other site. */
					$out['finding'] = sprintf( __( 'This site sends its requests through a proxy (WP_PROXY_HOST), which looks the name of %s up itself, so the request could not be tied to the checked address and was not sent.', 'alphabridge-mcp' ), $partner_url );
					break;
				case 'ab_mcp_outbound_unbound':
					$out['status'] = 'unbound';
					/* translators: %s: address of the other site. */
					$out['finding'] = sprintf( __( 'This site does not ask %s: WordPress sends its requests here without cURL, and only cURL can be tied to the checked address.', 'alphabridge-mcp' ), $partner_url );
					break;
				default:
					$out['status'] = 'unreachable';
					/* translators: 1: address of the other site, 2: the error WordPress reports. */
					$out['finding'] = sprintf( __( 'The other site %1$s could not be reached: %2$s', 'alphabridge-mcp' ), $partner_url, $response->get_error_message() );
			}
			return $out;
		}
		$answer = array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => AB_MCP_Connection_Doctor::header_list( wp_remote_retrieve_headers( $response ) ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'error'   => '',
		);
		$out['http_status'] = $answer['status'];
		if ( AB_MCP_Connection_Doctor::is_own_answer( $answer ) ) {
			$out['status'] = 'reachable';
			/* translators: %s: address of the other site. */
			$out['finding'] = sprintf( __( 'The other site %s answers, and AlphaBridge MCP runs there.', 'alphabridge-mcp' ), $partner_url );
		} elseif ( AB_MCP_Connection_Doctor::is_login_challenge( $answer ) ) {
			$out['status'] = 'login';
			/* translators: %s: address of the other site. */
			$out['finding'] = sprintf( __( 'The other site %s asks for an HTTP login, which keeps apps and the hub out.', 'alphabridge-mcp' ), $partner_url );
		} elseif ( $answer['status'] >= 300 && $answer['status'] < 400 && isset( $answer['headers']['location'] ) ) {
			$out['status']   = 'redirect';
			$out['location'] = $answer['headers']['location'];
			/* translators: 1: address of the other site, 2: the address it redirects to. */
			$out['finding'] = sprintf( __( 'The other site %1$s redirects to %2$s.', 'alphabridge-mcp' ), $partner_url, $out['location'] );
		} else {
			$out['status'] = 'not_alphabridge';
			/* translators: 1: address of the other site, 2: HTTP status code. */
			$out['finding'] = sprintf( __( 'The other site %1$s answers with HTTP %2$d, but not as AlphaBridge MCP.', 'alphabridge-mcp' ), $partner_url, $answer['status'] );
		}
		return $out;
	}

	/* ----------------------------------------------------------- report */

	/**
	 * Who, when and where of a part, as the tool and the route report it.
	 *
	 * @param array $part        Stored part.
	 * @param bool  $with_source Whether to name the source.
	 * @return array
	 */
	private static function who_out( array $part, $with_source = true ) {
		$out = array(
			'user_id'    => $part['user_id'],
			'user_login' => $part['user_login'],
			'at'         => $part['at'] > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $part['at'] ) : '',
		);
		if ( $with_source ) {
			$out['source'] = $part['source'];
		}
		return $out;
	}

	/**
	 * The role and the pair as the tool and the REST route report them.
	 *
	 * @return array{role:array,pair:array|null}
	 */
	public static function summary() {
		$record = self::record();
		$role   = $record['role'];
		$pair   = $record['pair'];
		$out    = array(
			'role' => array(
				'value'      => null !== $role ? $role['value'] : self::ROLE_UNCONFIRMED,
				'confirmed'  => null !== $role,
				'treated_as' => self::treated_as(),
				'set_by'     => null !== $role ? self::who_out( $role ) : null,
			),
			'pair' => null !== $pair
				? array(
					'partner_url'  => $pair['partner_url'],
					'partner_role' => $pair['partner_role'],
					'confirmed_by' => self::who_out( $pair ),
				)
				: null,
		);
		// A role stored but not confirmed at this address (record()): for
		// the assistant, in English, what it is and the way.
		$inherited = self::inherited();
		if ( null !== $inherited ) {
			$out['role']['inherited'] = array(
				'role'   => $inherited['role'],
				'reason' => $inherited['reason'],
				'note'   => 'The role and pair stored here were not confirmed at this address, for example because the host pushed the staging site to live. Until the role is confirmed at this address, this site counts as the production site. An administrator can confirm it under AlphaBridge → Staging.',
			);
		}
		return $out;
	}

	/**
	 * Everything wp_staging_status reports, since Z8 with transfer
	 * (AB_MCP_Transfer::status()). Reads only; the check of the other site
	 * is made only with $check.
	 *
	 * @param bool $check Whether to ask the other site.
	 * @return array
	 */
	public static function report( $check ) {
		$out                       = self::summary();
		$out['role']['suggestion'] = array_merge(
			self::suggestion(),
			array( 'note' => 'A suggestion from what the site shows, never proof: only a person confirms the role, on the page AlphaBridge → Staging or in the hub. Until then the site counts as the production site.' )
		);

		$partner_check = null;
		if ( $check ) {
			$partner_check = null !== $out['pair']
				? self::check_partner( $out['pair']['partner_url'] )
				: array( 'status' => 'no_pair' );
		}
		$out['partner_check'] = $partner_check;

		$out['host'] = self::host();
		$protection  = AB_MCP_Preview_Protection::summary();

		$out['preview_protection'] = array(
			'enabled'           => $protection['enabled'],
			'since'             => $protection['since'],
			'shared'            => $protection['shared'],
			'shared_until'      => $protection['shared_until'],
			'last_shared_until' => $protection['last_shared_until'],
		);
		if ( ! empty( $protection['inherited'] ) ) {
			$out['preview_protection']['inherited'] = true;
		}
		$out['blog_public']        = $protection['blog_public'];

		$items            = self::checklist( $out['role']['value'], $out['pair'], $partner_check, $protection, $out['host'] );
		$out['checklist'] = $items;
		$out['next_step'] = self::next_step( $items, $out['role']['value'], $out['pair'] );

		$out['warnings'] = array();
		if ( self::ROLE_PRODUCTION === $out['role']['value'] && $protection['enabled'] ) {
			$out['warnings'][] = __( 'The password protection is on, but this site is confirmed as the production site: its visitors see the password page.', 'alphabridge-mcp' );
		}
		if ( ! empty( $protection['inherited'] ) ) {
			$out['warnings'][] = __( 'A password protection is stored on this site, but it does not apply at this address. Visitors see this site.', 'alphabridge-mcp' );
		}
		// The takeover (Z8, decision 35, branch 12): the key, the anchor,
		// the run that is not closed, an interrupted one with its journal,
		// its parts and its rest (decision 18). Reads only.
		require_once __DIR__ . '/class-transfer.php';
		$out['transfer'] = AB_MCP_Transfer::status();
		return $out;
	}

	/**
	 * How a person makes this site a staging copy or confirms its role: the
	 * steps of the first item of the checklist, and of every refusal that
	 * holds only outside a staging copy (wp_set_preview_protection).
	 *
	 * @return string
	 */
	public static function role_steps() {
		return __( '1. Open the page AlphaBridge → Staging. 2. On the live site, click «Make a staging copy» there: that confirms it as the production site, and the copy made afterwards connects by itself as its staging site. 3. Otherwise choose whether this site is the production site or the staging site; the suggestion there is a hint, not proof. Save.', 'alphabridge-mcp' );
	}

	/**
	 * The checklist of the staging way, in order: role confirmed, a staging
	 * site there and answering, its preview protection on, the pair set; on
	 * a production site with a pair the key of its staging site confirmed.
	 * done is true, false, or null where it is not decided here (checked on
	 * the staging site, or not checked yet: then check says how). An open
	 * item has its steps, and some a fallback for when the steps fail.
	 *
	 * @param string     $role       The confirmed role or ROLE_UNCONFIRMED.
	 * @param array|null $pair       Pair as summary() reports it.
	 * @param array|null $check      Result of check_partner(), or null.
	 * @param array      $protection AB_MCP_Preview_Protection::summary(): enabled, shared, shared_until.
	 * @param array      $host       As host() reports it.
	 * @return array<int,array>
	 */
	public static function checklist( $role, $pair, $check, array $protection, array $host ) {
		$staging = self::ROLE_STAGING === $role;
		$items   = array();

		// 1. The role.
		if ( self::is_role( $role ) ) {
			$items[] = self::item(
				'role_confirmed',
				__( 'Role confirmed', 'alphabridge-mcp' ),
				true,
				$staging ? __( 'This site is confirmed as the staging site.', 'alphabridge-mcp' ) : __( 'This site is confirmed as the production site.', 'alphabridge-mcp' )
			);
		} else {
			$items[] = self::item(
				'role_confirmed',
				__( 'Role confirmed', 'alphabridge-mcp' ),
				false,
				__( 'The role of this site is not confirmed yet, so it counts as the production site.', 'alphabridge-mcp' ),
				self::role_steps()
			);
		}

		// 2. A staging site there and answering.
		$title = __( 'Staging site there and answering', 'alphabridge-mcp' );
		$copy  = null === $pair && ! $staging && class_exists( 'AB_MCP_Sync_Copy' ) && class_exists( 'AB_MCP_Sync_Order' ) ? AB_MCP_Sync_Copy::copy_line() : '';
		if ( $staging ) {
			$items[] = self::item( 'staging_connected', $title, true, __( 'This site is the staging site.', 'alphabridge-mcp' ) );
		} elseif ( '' !== $copy ) {
			// A copy says where it stands (M3), never «Make a staging copy»
			// (B12 of the fix).
			$items[] = self::item( 'staging_connected', $title, false, __( 'No staging site is known for this site yet.', 'alphabridge-mcp' ), $copy );
		} elseif ( null === $pair ) {
			// The button first (part K4a of «Einrichtung»); a host's own
			// staging function only where its guide was read (HOST_GUIDES),
			// with that guide.
			$guide   = isset( $host['guide'] ) && is_string( $host['guide'] ) ? $host['guide'] : '';
			$steps   = '' !== $host['name'] && '' !== $guide
				/* translators: 1: name of the host, such as Kinsta, 2: address of the host's guide. */
				? sprintf( __( '1. Click «Make a staging copy» on the page AlphaBridge → Staging. 2. Within 24 hours, create a staging copy of this site with the staging function in the control panel of %1$s; its guide: %2$s The copy connects by itself as soon as it runs at its new address. 3. Other ways: on a staging site you already have, install and activate AlphaBridge MCP and save it on its page AlphaBridge → Staging as the staging site of this one; then copy the pairing code it shows, paste it on the page AlphaBridge → Staging of this site and click Save and fetch.', 'alphabridge-mcp' ), $host['name'], $guide )
				: __( '1. Click «Make a staging copy» on the page AlphaBridge → Staging. 2. Within 24 hours, create a staging copy of this site: with the staging function of your host, if it has one, or with a staging plugin from the WordPress plugin directory. The copy connects by itself as soon as it runs at its new address. 3. Other ways: on a staging site you already have, install and activate AlphaBridge MCP and save it on its page AlphaBridge → Staging as the staging site of this one; then copy the pairing code it shows, paste it on the page AlphaBridge → Staging of this site and click Save and fetch.', 'alphabridge-mcp' );
			$item             = self::item( 'staging_connected', $title, false, __( 'No staging site is known for this site yet.', 'alphabridge-mcp' ), $steps );
			$item['fallback'] = self::drafts_fallback();
			$items[]          = $item;
		} else {
			$items[] = self::staging_item( $title, $pair['partner_url'], $check );
		}

		// 3. The preview protection of the staging site.
		$title = __( 'Password protection on the staging site', 'alphabridge-mcp' );
		if ( ! $staging ) {
			$items[] = self::item( 'protection_on_staging', $title, null, __( 'The password protection is checked on the staging site itself.', 'alphabridge-mcp' ) );
		} elseif ( ! empty( $protection['enabled'] ) ) {
			$items[] = self::item(
				'protection_on_staging',
				$title,
				true,
				! empty( $protection['shared'] ) ? AB_MCP_Preview_Protection::shared_text( (int) strtotime( $protection['shared_until'] ) ) : __( 'This copy is private.', 'alphabridge-mcp' )
			);
		} else {
			$items[] = self::item(
				'protection_on_staging',
				$title,
				false,
				__( 'Open: everyone who knows the address can see this copy.', 'alphabridge-mcp' ),
				__( 'Click «Make this copy private» on the page AlphaBridge → Staging of this copy.', 'alphabridge-mcp' )
			);
		}

		// 4. The pair.
		$title = __( 'Pair set', 'alphabridge-mcp' );
		if ( null !== $pair ) {
			$items[] = self::item(
				'pair_set',
				$title,
				true,
				self::ROLE_STAGING === $pair['partner_role']
					/* translators: %s: address of the other site. */
					? sprintf( __( 'Paired with the staging site %s.', 'alphabridge-mcp' ), $pair['partner_url'] )
					/* translators: %s: address of the other site. */
					: sprintf( __( 'Paired with the production site %s.', 'alphabridge-mcp' ), $pair['partner_url'] )
			);
		} else {
			$items[] = self::item(
				'pair_set',
				$title,
				false,
				__( 'No pair is set yet.', 'alphabridge-mcp' ),
				__( '1. Confirm the role of this site, if it is not yet. 2. Enter the address of the other site on the page AlphaBridge → Staging and save. 3. On the other site, enter the address of this one.', 'alphabridge-mcp' )
			);
		}

		// 5. The key of the staging site, only for a production site with a
		// pair (part K4a of «Einrichtung»): before it, nothing is taken over.
		if ( self::ROLE_PRODUCTION === $role && null !== $pair ) {
			$title = __( 'Key of the staging site confirmed', 'alphabridge-mcp' );
			if ( null !== AB_MCP_Sync_Anchor::active() ) {
				/* translators: %s: address of the staging site. */
				$items[] = self::item( 'key_confirmed', $title, true, sprintf( __( 'The key of the staging site %s is confirmed here.', 'alphabridge-mcp' ), $pair['partner_url'] ) );
			} else {
				$items[] = self::item(
					'key_confirmed',
					$title,
					false,
					/* translators: %s: address of the staging site. */
					sprintf( __( 'No key of the staging site %s is confirmed here yet, so this site takes nothing over from it.', 'alphabridge-mcp' ), $pair['partner_url'] ),
					__( '1. Open the page AlphaBridge → Staging, Other ways. 2. Fetch the key from the staging site, or enter its pairing code. 3. Compare the fingerprint with the one the staging site shows on its page AlphaBridge → Staging, and confirm it. Or click «Make a staging copy» and copy this site again: the new copy connects by itself.', 'alphabridge-mcp' )
				);
			}
		}

		return $items;
	}

	/**
	 * The item «staging site there and answering» of a production site
	 * with a pair: open while unchecked, then what the check found.
	 *
	 * @param string     $title       Title.
	 * @param string     $partner_url Address of the staging site.
	 * @param array|null $check       Result of check_partner(), or null.
	 * @return array
	 */
	private static function staging_item( $title, $partner_url, $check ) {
		if ( null === $check ) {
			/* translators: %s: address of the other site. */
			$item          = self::item( 'staging_connected', $title, null, sprintf( __( 'The staging site %s is entered; whether it answers has not been checked.', 'alphabridge-mcp' ), $partner_url ) );
			$item['check'] = 'Call wp_staging_status with check_partner=true to check that the staging site answers.';
			return $item;
		}
		switch ( $check['status'] ) {
			case 'reachable':
				return self::item( 'staging_connected', $title, true, $check['finding'] );
			case 'blocked':
			case 'unbound':
				return self::item( 'staging_connected', $title, null, $check['finding'] );
			case 'login':
				return self::item( 'staging_connected', $title, false, $check['finding'], __( '1. On the page AlphaBridge → Staging of this copy, click «Make this copy private», unless it is private already. 2. Switch off the host\'s password protection for the staging site.', 'alphabridge-mcp' ) );
			case 'redirect':
				return self::item( 'staging_connected', $title, false, $check['finding'], __( '1. If that is the staging site, enter that address on the page AlphaBridge → Staging. 2. Check again.', 'alphabridge-mcp' ) );
			case 'proxy':
				return self::item( 'staging_connected', $title, false, $check['finding'], __( '1. To let this site ask the staging site directly, add its host name to WP_PROXY_BYPASS_HOSTS in wp-config.php and check again. 2. Or check by hand: open the address of the staging site in a browser and see that it answers.', 'alphabridge-mcp' ) );
			case 'not_alphabridge':
				return self::item( 'staging_connected', $title, false, $check['finding'], __( '1. Install and activate AlphaBridge MCP on the staging site. 2. Check again.', 'alphabridge-mcp' ) );
			default:
				return self::item( 'staging_connected', $title, false, $check['finding'], __( '1. Open the address in a browser and check that it is the staging site. 2. Correct it on the page AlphaBridge → Staging if it is not.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * One item of the checklist.
	 *
	 * @param string    $id      Id.
	 * @param string    $title   Title.
	 * @param bool|null $done    Done, open, or not decided here.
	 * @param string    $finding What is the case.
	 * @param string    $steps   What to do; only for an open item.
	 * @return array
	 */
	private static function item( $id, $title, $done, $finding, $steps = '' ) {
		$item = array(
			'id'      => $id,
			'title'   => $title,
			'done'    => $done,
			'finding' => $finding,
		);
		if ( false === $done ) {
			$item['steps'] = $steps;
		}
		return $item;
	}

	/**
	 * The first open item of a checklist (done false), or null.
	 *
	 * @param array $items Checklist.
	 * @return array|null
	 */
	public static function first_open( array $items ) {
		foreach ( $items as $item ) {
			if ( is_array( $item ) && array_key_exists( 'done', $item ) && false === $item['done'] ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Which item is the next step, and of what kind, for next_step() and
	 * for the card «Staging» on the settings page alike, so that both say
	 * the same: OPEN, the first open item (its steps); else CHECK, the
	 * first item the assistant can check from here (its check); else
	 * UNREACHED, a staging site that could not be asked from here (a local
	 * or private address: its finding says why); else IN_PLACE, the way is
	 * in place (no item). The key of the staging site (key_confirmed, part
	 * K4a) comes after the check: open, it is the next step once nothing
	 * else is; confirmed, it proves the staging site answered, so IN_PLACE
	 * without the check.
	 *
	 * @param array $items Checklist.
	 * @return array{kind:string,item:array|null}
	 */
	public static function next_item( array $items ) {
		$key  = null;
		$rest = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && 'key_confirmed' === $item['id'] ) {
				$key = $item;
			} else {
				$rest[] = $item;
			}
		}
		$item = self::first_open( $rest );
		if ( null !== $item ) {
			return array(
				'kind' => self::NEXT_OPEN,
				'item' => $item,
			);
		}
		// The key after the check: a staging site that does not answer
		// stays the next step; a confirmed key proves it answered.
		foreach ( null !== $key && true === $key['done'] ? array() : $rest as $item ) {
			if ( isset( $item['check'] ) ) {
				return array(
					'kind' => self::NEXT_CHECK,
					'item' => $item,
				);
			}
			if ( 'staging_connected' === $item['id'] && true !== $item['done'] ) {
				return array(
					'kind' => self::NEXT_UNREACHED,
					'item' => $item,
				);
			}
		}
		if ( null !== $key && false === $key['done'] ) {
			return array(
				'kind' => self::NEXT_OPEN,
				'item' => $key,
			);
		}
		return array(
			'kind' => self::NEXT_IN_PLACE,
			'item' => null,
		);
	}

	/**
	 * The next step: the first open item with its steps, its fallback and
	 * the direct link (AB_MCP_Guidance::compose()); without one, the first
	 * check the assistant can make from here, or why the staging site could
	 * not be asked; without that, what to do now that the way is in place
	 * (next_item()).
	 *
	 * @param array      $items Checklist.
	 * @param string     $role  The confirmed role or ROLE_UNCONFIRMED.
	 * @param array|null $pair  Pair as summary() reports it.
	 * @return string
	 */
	public static function next_step( array $items, $role, $pair ) {
		$next = self::next_item( $items );
		$item = $next['item'];
		switch ( $next['kind'] ) {
			case self::NEXT_OPEN:
				$steps = $item['steps'] . ( isset( $item['fallback'] ) ? ' ' . $item['fallback'] : '' );
				return AB_MCP_Guidance::compose( $item['finding'], $steps, AB_MCP_Guidance::settings_url( self::ANCHOR ) );
			case self::NEXT_CHECK:
				return $item['check'];
			case self::NEXT_UNREACHED:
				return $item['finding'];
		}
		$other = null !== $pair ? $pair['partner_url'] : '';
		return self::ROLE_STAGING === $role
			/* translators: %s: address of the production site. */
			? sprintf( __( 'This site is the protected staging site of %s. Make the changes here. To show them to someone, use «Show the copy to someone» on the page AlphaBridge → Staging of this copy. Once they are approved, open AlphaBridge → Staging on the live site and click «Put this state live».', 'alphabridge-mcp' ), $other )
			/* translators: %s: address of the staging site. */
			: sprintf( __( 'The staging site %s is paired with this site. Make the changes there. Once they are approved, open AlphaBridge → Staging on this site and click «Put this state live».', 'alphabridge-mcp' ), $other );
	}

	/* ----------------------------------------------------------- drafts */

	/**
	 * The way without a staging site, in one place: drafts, for posts and
	 * pages, where media, menus and settings take effect at once. The
	 * server instructions and the hint of «Staging first»
	 * (drafts_in_instructions()), the prompt staging_workflow
	 * (drafts_in_prompt()) and the checklist (drafts_fallback(), translated)
	 * all say it from here, so that a later version with a complete way
	 * back changes it in one place (Thomas, 31.10.2026); a test holds that
	 * no other place writes it. The wording of 4.15.0 stays.
	 *
	 * @return string
	 */
	public static function drafts_in_instructions() {
		return 'drafts for posts and pages alone';
	}

	/**
	 * The same for the prompt staging_workflow, see drafts_in_instructions().
	 *
	 * @return string
	 */
	public static function drafts_in_prompt() {
		return 'For changes to posts and pages alone, drafts and previews published once approved are a way too. Media, menus, settings and the other changes take effect at once, so try them on staging first; without AlphaBridge Pro on the production site, only pages, posts and media go live from there, and the rest is made again on the production site.';
	}

	/**
	 * The same for the checklist of wp_staging_status, in the site's
	 * language, see drafts_in_instructions().
	 *
	 * @return string
	 */
	public static function drafts_fallback() {
		return __( 'If neither the host nor a plugin can make a copy: for changes to posts and pages alone, work in drafts and previews, and publish once the person has approved them; media, menus and settings take effect at once, so they need a staging site.', 'alphabridge-mcp' );
	}

	/**
	 * Whether the assistant of this connection is asked to offer the way to
	 * a staging site: the sentence in the server instructions and the
	 * prompt staging_workflow, under the same condition. wp_staging_status
	 * has to be in the registry the server answers with, and the account
	 * of the connection has to be allowed to call it, by the same check the
	 * call makes (AB_MCP_Security::permits(): its capability manage_options,
	 * its switch, write access and the token's access level), or the
	 * sentence would ask for a call that is refused. And the connection has
	 * to be able to change something «Staging first» would hold: write
	 * access on, and at least one writing tool the gate concerns
	 * (AB_MCP_Staging_Gate::concerns(): not one it exempts, such as
	 * wp_set_preview_protection) that tools/list shows this connection (its
	 * switch on, and allowed for the access level of the token,
	 * AB_MCP_Tool_Registry::scope_allows()). For a connection that only
	 * reads, or whose only writing tools are exempt, the question would be
	 * about a change the gate never holds.
	 *
	 * @param AB_MCP_Tool_Registry|null $registry The tools of the server.
	 * @return bool
	 */
	public static function offered( $registry ) {
		if ( ! $registry instanceof AB_MCP_Tool_Registry ) {
			return false;
		}
		$def = $registry->get( 'wp_staging_status' );
		if ( ! is_array( $def ) || true !== AB_MCP_Security::permits( 'wp_staging_status', $def ) ) {
			return false;
		}
		if ( ! AB_MCP_Site_Mode::is_full() ) {
			return false;
		}
		$scope = AB_MCP_Auth::current_scope();
		foreach ( $registry->all() as $name => $tool ) {
			$writes = class_exists( 'AB_MCP_Staging_Gate' ) ? AB_MCP_Staging_Gate::concerns( $name, $tool ) : ! AB_MCP_Tool_Registry::is_read_only( $name, $tool );
			if ( $writes
				&& AB_MCP_Settings::is_tool_enabled( $name, $tool )
				&& AB_MCP_Tool_Registry::scope_allows( $scope, $name, $tool ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The sentence of the server instructions for a site of a pair (Z8,
	 * decision 35 of the plan of 01.11.2026, branch 12): the way a change
	 * goes from the staging site to the production site, report, approval,
	 * takeover, check and way back; in Free the click of the person («Put
	 * this state live»), and on the staging site what goes live from there:
	 * the copy does not know the edition of its production site, so the
	 * condition stands in the text. Only for a confirmed role with a pair.
	 * On the production site in Free it goes to every connection, one that
	 * only reads too: the click is the person's and needs no access of the
	 * assistant; wp_staging_status is named only where this connection may
	 * call it, the prompt staging_workflow only where it is offered(). On
	 * the staging site and with Pro it stands under the condition of
	 * offered(), and only where the tool it names first is in the registry
	 * and switched on for this connection (on the production site
	 * wp_site_push, on the staging site wp_site_export), so it never names a
	 * tool that is not there. On a production site whose key of the
	 * staging site no person confirmed yet, it says that comes first. Empty
	 * otherwise.
	 *
	 * @param AB_MCP_Tool_Registry|null $registry The tools of the server.
	 * @param bool                      $offered  What offered() says of them, asked by the caller.
	 * @return string With a leading space, or ''.
	 */
	public static function paired_way( $registry, $offered = true ) {
		if ( ! $registry instanceof AB_MCP_Tool_Registry ) {
			return '';
		}
		$record = self::record();
		if ( null === $record['role'] || null === $record['pair'] ) {
			return '';
		}
		$production = self::ROLE_PRODUCTION === $record['role']['value'];
		$first      = $production && null === AB_MCP_Sync_Anchor::active() ? ' First a person confirms the key of the staging site on the page AlphaBridge → Staging.' : '';
		require_once __DIR__ . '/sync/class-sync-ai-run.php';
		if ( $production && ! AB_MCP_Sync_AI_Run::allowed() ) {
			// In Free the takeover is the click of the person («KI nur mit Pro», N6).
			$status = $registry->get( 'wp_staging_status' );
			$more   = '';
			if ( is_array( $status ) && true === AB_MCP_Security::permits( 'wp_staging_status', $status ) ) {
				$more = ' wp_staging_status reports the pair and where the takeover stands' . ( $offered ? ', and the prompt staging_workflow has the steps.' : '.' );
			}
			return ' This site is the production site of a pair: changes are made on its staging site. Once the person has approved them, the person puts them live on the page AlphaBridge → Staging of this site: «Put this state live» shows what will go live, «Yes, put live» begins, and «Undo» there takes the last click back. You cannot do this step for them, and you need no access to this site for it.' . $more . $first;
		}
		$tool = $production ? 'wp_site_push' : 'wp_site_export';
		$def  = $registry->get( $tool );
		if ( ! $offered || ! is_array( $def ) || ! AB_MCP_Settings::is_tool_enabled( $tool, $def ) || ! AB_MCP_Tool_Registry::scope_allows( AB_MCP_Auth::current_scope(), $tool, $def ) ) {
			return '';
		}
		if ( ! $production ) {
			return ' This site is the staging site of a pair: make the changes here, then they are put live on the production site (there, on the page AlphaBridge → Staging, the person clicks «Put this state live»; with AlphaBridge Pro active there you can carry it over yourself: wp_site_export here gives the packages, and the report, the approval of the person, the takeover, its check and the way back come there). Unless AlphaBridge Pro is active on the production site, only new and changed pages, posts and media go live from here; what you delete here stays there. So before you begin, tell the person which part of the change is something else, such as menus, design, plugins or settings: try it here, and once they approve, make it again on the production site if you are connected to it with write access, or tell them how to do it in wp-admin. The prompt staging_workflow has the steps.';
		}
		return ' This site is the production site of a pair: changes are made on its staging site and carried over here by the takeover: the report (wp_site_diff), the approval of the person, the takeover (wp_site_push, confirmed with its token, step by step), its check, and the way back pair by pair (wp_site_revert); wp_staging_status reports it under transfer, and the prompt staging_workflow has the steps.' . $first;
	}

	/* ------------------------------------------------------- REST route */

	/**
	 * GET: the role and the pair.
	 *
	 * @param WP_REST_Request $request Request (unused).
	 * @return WP_REST_Response
	 */
	public static function rest_read( $request ) {
		unset( $request );
		return self::respond( self::summary() );
	}

	/**
	 * An answer of the route, not to be stored on the way: WordPress sends
	 * its no-cache headers only for a user signed in before the route's
	 * own token check.
	 *
	 * @param array $data Answer.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data ) {
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Whether a write of the route may go on (3a): a connection (the hub
	 * or an AI assistant with a token, which the site does not tell apart)
	 * sets the first pair, reads it and sends the stored values again, but
	 * neither changes nor removes a pair in force, nor takes the role
	 * staging site from a site that has it: either can stop the takeover
	 * between the two sites (another pair takes the anchor of the confirmed
	 * key away, keys(); another role takes the key of a staging site). That
	 * is the person's, on the page AlphaBridge → Staging, whose ways do not
	 * come here. Under the lock of locked(), on the record as stored, read
	 * past every cache (AB_MCP_Sync_Anchor::stand()), so that a request
	 * whose options were loaded before a copy coupled does not read «no
	 * pair»; where that read fails, or the row of the settings is there but
	 * does not read as settings, nothing goes on (F4, A4 of 3a). A pair is
	 * the one in force (record()): a broken record reads as none and may be
	 * replaced or cleaned as before. Reads only; the write goes on on the
	 * stand it gives (A1, A5 of 3a: on the record as decided, not as the
	 * request holds it, and with nothing read again after a preparation of
	 * a copy is withdrawn).
	 *
	 * @param string|null $role         The role a POST writes; null for DELETE.
	 * @param string      $url          The address of the POST as validate() gives it.
	 * @param string|null $partner_role The other role of the POST as validate() gives it.
	 * @return array|false|WP_Error The stand read, where the write goes on
	 *                              (no pair in force, or a first pair of a
	 *                              site whose role stays a staging site);
	 *                              false: a POST names role and pair as
	 *                              stored, nothing to write; the refusal
	 *                              otherwise.
	 */
	private static function route_may_write( $role, $url, $partner_role ) {
		$stand = AB_MCP_Sync_Anchor::stand( true );
		if ( false === $stand ) {
			return new WP_Error(
				'ab_mcp_staging_unread',
				AB_MCP_Guidance::compose(
					__( 'Nothing was changed: the staging pair of this site could not be read from the database, and without it this connection cannot tell whether a pair is stored that it has to leave as it is.', 'alphabridge-mcp' ),
					__( 'Wait a minute, then send the same call again. If the database still does not answer, try again later. A person can change the pair on the page AlphaBridge → Staging of this site at any time.', 'alphabridge-mcp' ),
					AB_MCP_Guidance::settings_url( self::ANCHOR )
				),
				array( 'status' => 500 )
			);
		}
		$stored = self::record( null === $stand['record'] ? array() : $stand['record'] );
		$pair   = $stored['pair'];
		if ( null === $role ) {
			$goes = null === $pair;
		} elseif ( null !== $pair ) {
			if ( $stored['role']['value'] === $role && $pair['partner_url'] === $url && $pair['partner_role'] === $partner_role ) {
				return false;
			}
			$goes = false;
		} else {
			$goes = null === $stored['role'] || self::ROLE_STAGING !== $stored['role']['value'] || self::ROLE_STAGING === $role;
		}
		if ( $goes ) {
			return $stand;
		}
		return new WP_Error(
			'ab_mcp_staging_pair_stays',
			AB_MCP_Guidance::compose(
				__( 'The staging pair and the role of this site stay as they are: a connection (the hub or an AI assistant) neither changes nor removes a pair that is stored, nor changes the role of a staging site, because that can stop the takeover between the two sites, for example by revoking the confirmed key of the staging site.', 'alphabridge-mcp' ),
				__( 'A person does it on the page AlphaBridge → Staging of this site, under «Role of this site»: choose the role, enter the other address or empty the field «Address of the other site» to remove the pair, then click «Save». Reading the pair and sending the stored values again stay possible over this connection.', 'alphabridge-mcp' ),
				AB_MCP_Guidance::settings_url( self::ANCHOR )
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * DELETE: a pair in force stays (3a, route_may_write()); only a person
	 * removes it, on the page AlphaBridge → Staging. What DELETE still
	 * does, under the lock of locked(), is what remove_pair_locked() does
	 * without a pair in force: nothing on a site without a pair, and a
	 * broken record cleaned, with what is left of an anchor. The role
	 * stays as it is, with who confirmed it and where. Counts towards the
	 * rate limit of the account like a write, the refusal too; the
	 * permission callback has checked the token, manage_options and the full
	 * access level. The answer is the state as GET reports it, with
	 * role_changed and pair_changed as POST has them; without a pair
	 * nothing is written.
	 *
	 * @param WP_REST_Request $request Request (unused).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_delete( $request ) {
		unset( $request );
		$rate = AB_MCP_Security::check_rate( get_current_user_id() );
		if ( is_wp_error( $rate ) ) {
			return new WP_Error( $rate->get_error_code(), $rate->get_error_message(), array( 'status' => 429 ) );
		}
		$removed = self::locked(
			static function () {
				$may = self::route_may_write( null, '', null );
				return is_array( $may ) ? self::remove_pair_locked( $may ) : $may;
			}
		);
		if ( is_wp_error( $removed ) ) {
			return $removed;
		}
		return self::respond(
			array_merge(
				array(
					'role_changed' => false,
					'pair_changed' => $removed,
				),
				self::summary()
			)
		);
	}

	/**
	 * Remove the stored pair, also one that reads as no pair (a broken
	 * record), and nothing else of the record; with it, first, the anchor
	 * of the key of that pair's staging site (Z8, decision 4). Where that
	 * key cannot be kept as revoked, nothing is removed. The route does not
	 * call it (3a): rest_delete() decides under its own lock and calls
	 * remove_pair_locked() only where no pair is in force.
	 *
	 * @return bool|WP_Error Whether a pair was in force; the refusal of
	 *                       withdraw_copy(), of AB_MCP_Sync_Anchor::forget()
	 *                       or of locked().
	 */
	public static function remove_pair() {
		return self::locked(
			static function () {
				return self::remove_pair_locked();
			}
		);
	}

	/**
	 * The body of remove_pair(), under the lock of locked(). The route of
	 * the hub gives the stand it decided on (rest_delete(), A1 and A5 of
	 * 3a): the record cleaned is the one stored there, not the one the
	 * request holds, and the anchor is not read again.
	 *
	 * @param array|null $stand What AB_MCP_Sync_Anchor::stand() gave under the lock; null reads the record as the request holds it.
	 * @return bool|WP_Error See remove_pair().
	 */
	private static function remove_pair_locked( $stand = null ) {
		$raw = null === $stand ? AB_MCP_Settings::get( self::KEY, array() ) : $stand['record'];
		// A record whose role was not confirmed at this address (record())
		// is not this site's to clean: it stays as it is, with the anchor
		// and a preparation of a copy, until a person confirms the role here.
		if ( AB_MCP_Settings::staging_inherited( $raw ) ) {
			return false;
		}
		if ( is_array( $raw ) && array_key_exists( 'pair', $raw ) ) {
			$withdrawn = self::withdraw_copy();
			if ( is_wp_error( $withdrawn ) ) {
				return $withdrawn;
			}
		}
		$forgot = AB_MCP_Sync_Anchor::forget( $stand );
		if ( is_wp_error( $forgot ) ) {
			return $forgot;
		}
		$had = null !== self::record( is_array( $raw ) ? $raw : array() )['pair'];
		if ( is_array( $raw ) && array_key_exists( 'pair', $raw ) ) {
			unset( $raw['pair'] );
			AB_MCP_Settings::set( self::KEY, self::rebind( $raw ) );
			if ( class_exists( 'AB_MCP_Sync_Order' ) ) {
				AB_MCP_Sync_Order::forget();
			}
			if ( class_exists( 'AB_MCP_Sync_Pickup' ) ) {
				AB_MCP_Sync_Pickup::forget_board();
			}
		}
		return $had;
	}

	/**
	 * POST: the hub confirms the role and the first pair. The body is JSON
	 * with partner_url, role, partner_role and source «hub»; every field is
	 * required. Under the lock of locked(), route_may_write() decides first
	 * (3a): a pair in force, or the role of a staging site, that the body
	 * would change is refused; the values as stored are answered as they
	 * are, with nothing written; otherwise save_and_settle() writes as
	 * save() does. Counts towards the rate limit of the account like a tool
	 * call, the refusal too; the permission callback (AB_MCP_REST_Controller)
	 * has checked the token, manage_options and the access level.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_write( $request ) {
		$rate = AB_MCP_Security::check_rate( get_current_user_id() );
		if ( is_wp_error( $rate ) ) {
			return new WP_Error( $rate->get_error_code(), $rate->get_error_message(), array( 'status' => 429 ) );
		}
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_body_params();
		$body = is_array( $body ) ? $body : array();
		// Values as sent: validate() compares each strictly, so a value of
		// another type is refused there like a wrong one.
		$get = static function ( $key ) use ( $body ) {
			return isset( $body[ $key ] ) ? $body[ $key ] : '';
		};
		// Always as the hub: the settings page's own ways (taking a role
		// back, removing a pair) are not offered here, whatever the body
		// names as its source.
		$checked  = self::validate( $get( 'role' ), $get( 'partner_url' ), $get( 'partner_role' ), self::SOURCE_HUB );
		$problems = $checked['problems'];
		if ( self::SOURCE_HUB !== $get( 'source' ) ) {
			array_unshift( $problems, 'source' );
		}
		if ( array() !== $problems ) {
			return self::invalid( $problems );
		}
		$saved = self::locked(
			static function () use ( $get, $checked ) {
				$may = self::route_may_write( $get( 'role' ), $checked['url'], $checked['partner_role'] );
				if ( ! is_array( $may ) ) {
					return false === $may ? array(
						'role_changed' => false,
						'pair_changed' => false,
					) : $may;
				}
				return self::save_and_settle( $get( 'role' ), $get( 'partner_url' ), $get( 'partner_role' ), get_current_user_id(), self::SOURCE_HUB, $may );
			}
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return self::respond( array_merge( $saved, self::summary() ) );
	}
}
