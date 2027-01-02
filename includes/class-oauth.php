<?php
/**
 * OAuth sign-in — a minimal OAuth 2.1 authorization server for this
 * site's own MCP endpoint, so MCP clients (Claude.ai, Claude Desktop, …) can
 * connect with their native "Connect" button: the user is sent to THIS site's
 * normal WordPress login, approves on a consent screen, and the client receives
 * an ordinary AlphaBridge connection token. No new account anywhere — the
 * authorization is the site's own wp-login.
 *
 * Implements exactly what that flow needs and nothing more:
 *  - RFC 9728 protected-resource metadata + RFC 8414 server metadata, served
 *    under /.well-known/… (and referenced from 401s via WWW-Authenticate).
 *  - RFC 7591 dynamic client registration (public clients, no secrets).
 *  - Client ID Metadata Documents (CIMD, the registration MCP 2026-07-28
 *    prefers): a client id that is an HTTPS URL is resolved by fetching the
 *    JSON document there. This is the only outbound request the OAuth flow
 *    makes: on the consent page only once an approver is logged in, at the
 *    token endpoint only for the client id an approver consented to. The
 *    address is the app's choice either way, so cimd_fetch() limits where
 *    the request may go.
 *  - Authorization-code grant with PKCE (S256 REQUIRED, RFC 7636) and
 *    resource indication (RFC 8707); the issuer in every authorization
 *    response (RFC 9207).
 *
 * Issued access tokens ARE the existing abmcp_ connection tokens
 * (AB_MCP_Settings::add_token) — hashed at rest, scoped, revocable in the
 * connections table like any manually created connection.
 *
 * Security invariants:
 *  - Never redirect to a redirect_uri that is not an exact, pre-registered
 *    match (invalid requests get an error PAGE, not a redirect).
 *  - Authorization codes are single-use (deleted before validation completes),
 *    expire after 120 seconds and are bound to client + redirect_uri + user +
 *    scope + PKCE challenge.
 *  - Consent requires a logged-in user with the ab_mcp_oauth_capability
 *    (default manage_options) and a CSRF nonce.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

// The fetch of a client metadata document, tied to the checked addresses of its host.
require_once __DIR__ . '/class-outbound.php';

/**
 * The calls of the well-known relay to the outside (AB_MCP_OAuth::
 * well_known_from_other_site() and its lock): the fetch, the cache, the disk
 * and the two statements of the lock row. Each passes straight on to
 * WordPress or PHP. Only the tests put another object in their place, to
 * inject faults (AB_MCP_OAuth::well_known_calls(); conventions «Heikle
 * Zweige», point 2).
 */
final class AB_MCP_OAuth_Well_Known_Calls {

	/**
	 * GET an address of this site's own host (wp_safe_remote_get()).
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments.
	 * @return array|WP_Error
	 */
	public function fetch( $url, array $args ) {
		return wp_safe_remote_get( $url, $args );
	}

	/**
	 * Read a kept answer.
	 *
	 * @param string $key Transient.
	 * @return mixed
	 */
	public function get_transient( $key ) {
		return get_transient( $key );
	}

	/**
	 * Keep an answer.
	 *
	 * @param string $key   Transient.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Seconds.
	 * @return bool
	 */
	public function set_transient( $key, $value, $ttl ) {
		return set_transient( $key, $value, $ttl );
	}

	/**
	 * The canonical path of a file or directory, false where there is none
	 * or open_basedir hides it (no warning).
	 *
	 * @param string $path Path.
	 * @return string|false
	 */
	public function realpath( $path ) {
		return @realpath( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir: no warning, just no.
	}

	/**
	 * One statement on the database (the INSERT IGNORE of the lock, the
	 * DELETE of an expired one).
	 *
	 * @param string $sql Prepared statement.
	 * @return int|bool
	 */
	public function query( $sql ) {
		global $wpdb;
		return $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- prepared by the caller; an atomic insert is the point.
	}

	/**
	 * Remove a row (the lock, given back).
	 *
	 * @param string $table Table.
	 * @param array  $where Column => value.
	 * @return int|false
	 */
	public function delete( $table, array $where ) {
		global $wpdb;
		return $wpdb->delete( $table, $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the row of the lock; one that stays expires.
	}
}

/**
 * Class AB_MCP_OAuth
 */
class AB_MCP_OAuth {

	const OPT_CLIENTS   = 'ab_mcp_oauth_clients';
	const CODE_TTL      = 120;
	const MAX_CLIENTS   = 100;

	/**
	 * Wie lange ein Zaehlfenster gilt. Fest: kein Versuch verlaengert es.
	 *
	 * Eine Ausnahme, weil sie sonst niemand kennt: laeuft die Uhr rueckwaerts
	 * (NTP-Sprung, VM-Schnappschuss), greift der Ablauf bei einem negativen
	 * Abstand nicht, und die Restlaufzeit faellt um die Sprunggroesse zu gross
	 * aus — das Fenster gilt dann laenger als eine Stunde. Es heilt von selbst
	 * und ist nach oben durch den Sprung begrenzt, aber «nicht verlaengerbar»
	 * waere eine Zusage, die der Code nicht einloest.
	 *
	 * Ein festes Fenster hat einen bekannten Randeffekt: wer das Fenster
	 * ausschoepft und gleich nach seinem Ende ein neues ausschoepft, bringt in
	 * wenigen Sekunden das Doppelte durch — bei dreissig also sechzig. Das ist in Kauf genommen. Ein gleitendes Fenster waere genauer,
	 * braeuchte aber je Absender eine Liste von Zeitpunkten in wp_options —
	 * teurer als das, was es abwehrt. Und die Transienten von WordPress duerfen
	 * ohnehin frueher verschwinden; die Ablaufzeit ist eine Hoechstdauer, keine
	 * Zusage. Codex, 15.09.2026.
	 */
	const RATE_WINDOW_SECONDS = HOUR_IN_SECONDS;

	/**
	 * Registrierungen je Absender und Fenster.
	 *
	 * Zehn waren zu wenig. Die Bremse ist nicht der Schutz — eine Registrierung
	 * gewaehrt fuer sich nichts, und gegen das Vollschreiben des Speichers hilft
	 * MAX_CLIENTS mit Verdraengung. Getroffen wurde fast nur ehrliche Nutzung:
	 * wer eine Verbindung herstellt, trennt und neu herstellt, war nach zehn
	 * Anlaeufen draussen. Ueber einen gehosteten Hub kommen ausserdem alle
	 * Verbindungen einer Site von wenigen Adressen. Am 15.09.2026 zweimal
	 * dagegengelaufen, beim blossen Pruefen.
	 */
	const MAX_REGISTRATIONS_PER_WINDOW = 30;
	const CODE_PREFIX   = 'abac_';
	const CLIENT_PREFIX = 'abc_';

	/**
	 * Client names the hub of AlphaBridge MCP (connect.alphabridge-mcp.com)
	 * registers itself under (RFC 7591 `client_name`): the name it has used so
	 * far, and the one it takes when its own pages are renamed. AlphaBridge
	 * Connect is from 21.10.2026 the name of a separate product line, the hub
	 * belongs to AlphaBridge MCP. Connections created by the hub are labelled
	 * with the name it registered under, alone, so a site owner sees at a
	 * glance that the connection came through the hub rather than from a client
	 * that talks to this site directly.
	 *
	 * The name is SELF-ASSERTED. Dynamic client registration lets any client pick
	 * any name, so this label says "this client called itself AlphaBridge MCP Hub",
	 * not "this is verified to be the hub". That is true of every client name in
	 * the list, and the label grants nothing — it is a reading aid. A client that
	 * connects with a metadata document (CIMD) instead is tied to the domain that
	 * serves the document, and the consent screen names that domain; the name
	 * inside the document is still whatever that domain says.
	 *
	 * The old name leaves this list before the platform AlphaBridge Connect
	 * connects to sites itself, so that its connections are not labelled as the
	 * hub's.
	 */
	const HUB_CLIENT_NAMES = array( 'AlphaBridge Connect', 'AlphaBridge MCP Hub' );

	/**
	 * Limits for fetching a client metadata document. 5 KB is the maximum the
	 * CIMD draft recommends; a real document is a few hundred bytes. Five
	 * seconds bound the wait of the person on the consent screen.
	 */
	const CIMD_MAX_BYTES = 5120;
	const CIMD_TIMEOUT   = 5;

	/**
	 * How long a fetched document is reused, in seconds, when its response
	 * names no lifetime (Cache-Control max-age), and the most it is ever kept.
	 * One connection takes three requests within a few minutes (consent page,
	 * approval, token), so five minutes cover it without a second fetch; the
	 * upper bound keeps a withdrawn redirect address from living on for long.
	 */
	const CIMD_DEFAULT_TTL = 300;
	const CIMD_MAX_TTL     = DAY_IN_SECONDS;

	/**
	 * The firewall self-test. Some hosts run a firewall (Bluehost with
	 * Mod_Security, measured on 12.10.2026) that answers 406 Not Acceptable
	 * in the site's place as soon as a web address stands in client_id, in
	 * state or in a query parameter it does not know; addresses in
	 * redirect_uri, resource and url pass. An app with a metadata document
	 * sends exactly that (ChatGPT: client_id=https://chatgpt.com/oauth/codex/
	 * client.json) and never reaches the consent screen, while an app that
	 * registers has an opaque client id and gets through. Such a firewall
	 * does not sit in the site's own code, so the site asks itself: one
	 * request to its own authorization endpoint with an address as client id,
	 * sent the way a browser would send it. The endpoint marks every answer
	 * it gives with MARK_HEADER; an answer without the mark came from
	 * somewhere else (firewall_verdict()).
	 *
	 * The finding is kept in an option with its time, not in a transient:
	 * a transient would vanish after its lifetime (or earlier, under an
	 * object cache) and the discovery metadata would offer the blocked way
	 * again until someone opened the settings page. FIREWALL_TTL says how
	 * old a finding may be before the settings page checks again.
	 *
	 * Some firewalls let requests from the site's own server pass; the test
	 * then finds nothing, and the setting "Accept apps with a metadata
	 * document" stays the way by hand.
	 */
	const FIREWALL_OPTION     = 'ab_mcp_firewall';
	const FIREWALL_TTL        = 6 * HOUR_IN_SECONDS;
	const FIREWALL_TIMEOUT    = 5;
	const FIREWALL_PROBE_ID   = 'https://example.com/client.json';
	const FIREWALL_USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';
	const MARK_HEADER         = 'X-AB-MCP';
	const MARK_AUTHORIZE      = 'authorize';

	/**
	 * Another WordPress on this domain, in a subfolder (a staging copy): what
	 * this site relays of its well-known documents (well_known_answer()).
	 * Its path has at most this many segments; the fetch ends after this many
	 * seconds and this many bytes (a response that long counts as failed);
	 * what came back, or that nothing usable did, is kept this many seconds.
	 */
	const WELL_KNOWN_MAX_SEGMENTS = 4;
	const WELL_KNOWN_TIMEOUT      = 3;
	const WELL_KNOWN_MAX_BYTES    = 65536;
	const WELL_KNOWN_CACHE_TTL    = 300;

	/**
	 * The REST routes (in self::ns()) under which every site serves its own
	 * two well-known documents a second time, by well-known name
	 * (register_routes()). For two cases: a site in a subfolder of its host,
	 * where the site at the root fetches them to relay them
	 * (well_known_from_other_site()), so the subfolder needs no /.well-known/
	 * of its own; and a site whose web server answers /.well-known/ itself,
	 * so that WordPress never sees the request.
	 */
	const WELL_KNOWN_ROUTES = array(
		'oauth-authorization-server' => '/oauth/authorization-server',
		'oauth-protected-resource'   => '/oauth/protected-resource',
	);

	/** The calls of the well-known relay to the outside (the seam); only the tests put another object here. */
	private static $naht_oauth_well_known = null;

	/**
	 * The answers of this request at the well-known addresses
	 * (well_known_answer_of_request()): the start of the request they belong
	 * to (REQUEST_TIME_FLOAT, a float) and the answers by site (its id and
	 * home address) and request URI.
	 */
	private static $well_known_request = array(
		'start'   => null,
		'answers' => array(),
	);

	/**
	 * Address ranges a metadata document is never fetched from: this machine,
	 * private and shared networks, link-local (cloud metadata services live at
	 * 169.254.169.254), documentation, benchmarking, multicast and reserved
	 * space, and the IPv6 forms that can carry one of those inside (mapped,
	 * translated, IPv4-compatible, NAT64 with the well-known and the local
	 * prefix, 6to4, Teredo). WordPress's own check for safe requests misses
	 * link-local, shared address space and IPv6.
	 */
	const NON_PUBLIC_RANGES = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'::/96',
		'::ffff:0:0/96',
		'::ffff:0:0:0/96',
		'64:ff9b::/96',
		'64:ff9b:1::/48',
		'100::/64',
		'2001::/32',
		'2001:2::/48',
		'2001:db8::/32',
		'2002::/16',
		'3fff::/20',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/* ---------------------------------------------------------------- state */

	/**
	 * Is Claude Connect switched on? Default yes — nothing is ever issued
	 * without an admin approving on the consent screen, so the endpoints being
	 * reachable grants nothing by themselves.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AB_MCP_Settings::get( 'oauth_enabled', true );
	}

	/**
	 * REST namespace (falls back for standalone test harnesses).
	 *
	 * @return string
	 */
	private static function ns() {
		return defined( 'AB_MCP_REST_NAMESPACE' ) ? AB_MCP_REST_NAMESPACE : 'alphabridge/v1';
	}

	/**
	 * The OAuth issuer: this site.
	 *
	 * @return string
	 */
	public static function issuer() {
		return untrailingslashit( home_url() );
	}

	/**
	 * Whether this site lives in a subfolder of its host: the path of
	 * home_url() is neither empty nor "/". The home decides, not site_url():
	 * a site at the root with its core in /wp is a site at the root.
	 *
	 * @return bool
	 */
	private static function home_in_subfolder() {
		$path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		return '' !== $path && '/' !== $path;
	}

	/**
	 * The protected resource: this site's MCP endpoint.
	 *
	 * @return string
	 */
	public static function resource() {
		$route = defined( 'AB_MCP_REST_ROUTE' ) ? AB_MCP_REST_ROUTE : '/mcp';
		return untrailingslashit( rest_url( self::ns() . $route ) );
	}

	/**
	 * Where a 401 should point clients for discovery.
	 *
	 * A site in a subfolder of its host (home_in_subfolder()) with pretty
	 * permalinks (its resource has no query) points to its own REST route of
	 * the protected-resource metadata (WELL_KNOWN_ROUTES), which it serves
	 * whatever its web server does with /.well-known/ in the subfolder.
	 * So does a staging copy a site made of itself (AB_MCP_OWN_COPY), with
	 * plain permalinks too: nginx hands /.well-known/ in the subfolder to the
	 * site the copy lies in, which could only redirect to the copy, and
	 * Claude's servers follow no redirect.
	 * Otherwise, the URL is the issuer followed by
	 * /.well-known/oauth-protected-resource and the path component of the
	 * resource URL. Its query is omitted. Such a site serves the route too,
	 * for a web server that answers /.well-known/ itself, but the 401 does
	 * not name it: a client has to know the address.
	 *
	 * @return string
	 */
	public static function resource_metadata_url() {
		if ( ! self::home_in_subfolder() || ( ! defined( 'AB_MCP_OWN_COPY' ) && null !== wp_parse_url( self::resource(), PHP_URL_QUERY ) ) ) {
			$path = (string) wp_parse_url( self::resource(), PHP_URL_PATH );
			return self::issuer() . '/.well-known/oauth-protected-resource' . $path;
		}
		return untrailingslashit( rest_url( self::ns() . self::WELL_KNOWN_ROUTES['oauth-protected-resource'] ) );
	}

	/* ------------------------------------------------------------- metadata */

	/**
	 * RFC 8414 authorization-server metadata.
	 *
	 * @return array
	 */
	public static function metadata() {
		$meta = array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => home_url( '/?ab_mcp_oauth=authorize' ),
			'token_endpoint'                        => rest_url( self::ns() . '/oauth/token' ),
			'registration_endpoint'                 => rest_url( self::ns() . '/oauth/register' ),
			'revocation_endpoint'                   => rest_url( self::ns() . '/oauth/revoke' ),
			'revocation_endpoint_auth_methods_supported' => array( 'none' ),
			'response_types_supported'              => array( 'code' ),
			'grant_types_supported'                 => array( 'authorization_code' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none' ),
			'scopes_supported'                      => array_keys( AB_MCP_Tool_Registry::scopes() ),
			'authorization_response_iss_parameter_supported' => true,
		);
		// Dynamic registration stays: clients that only know it keep working.
		// Where the host's firewall blocks client ids in address form, the
		// way is not offered either: a client that saw it would try it first
		// and fail every time, while registration gets through.
		if ( self::cimd_enabled() && ! self::firewall_blocks_url_client_ids() ) {
			$meta['client_id_metadata_document_supported'] = true;
		}
		return $meta;
	}

	/**
	 * RFC 9728 protected-resource metadata.
	 *
	 * @return array
	 */
	public static function resource_metadata() {
		return array(
			'resource'                 => self::resource(),
			'authorization_servers'    => array( self::issuer() ),
			'bearer_methods_supported' => array( 'header' ),
			'resource_name'            => get_bloginfo( 'name' ),
		);
	}

	/* ------------------------------------------- dynamic client registration */

	/**
	 * Register a public OAuth client (RFC 7591). Pure logic — no HTTP here.
	 *
	 * @param array $body Parsed registration request body.
	 * @return array RFC 7591 client response, or array( 'error' => …, 'error_description' => … ).
	 */
	public static function register_client( $body ) {
		$body = is_array( $body ) ? $body : array();

		$clean_uris = self::clean_redirect_uris( isset( $body['redirect_uris'] ) ? $body['redirect_uris'] : null );
		if ( isset( $clean_uris['error'] ) ) {
			// The app reads this answer, not a person: the standard's English.
			return array(
				'error'             => $clean_uris['error'],
				'error_description' => $clean_uris['error_description'],
			);
		}

		$name = isset( $body['client_name'] ) ? sanitize_text_field( (string) $body['client_name'] ) : '';
		$name = substr( $name, 0, 80 );
		if ( '' === $name ) {
			$name = 'MCP client';
		}

		$client_id = self::CLIENT_PREFIX . bin2hex( random_bytes( 16 ) );

		$clients = get_option( self::OPT_CLIENTS, array() );
		$clients = is_array( $clients ) ? $clients : array();
		// Cap storage; registration is unauthenticated by spec, so the list must
		// not grow without bound. Eviction is USED-AWARE: a flood of dormant
		// registrations can never push out a client that has actually completed a
		// connection (its 'used' timestamp is set in redeem_code). Never-used
		// clients go first (oldest created first), only then the least-recently
		// used — so an active client such as Claude survives a registration flood.
		if ( count( $clients ) >= self::MAX_CLIENTS ) {
			uasort(
				$clients,
				static function ( $a, $b ) {
					$au = (int) ( $a['used'] ?? 0 );
					$bu = (int) ( $b['used'] ?? 0 );
					// Unused (used === 0) sort before used; within each group, oldest first.
					if ( ( 0 === $au ) !== ( 0 === $bu ) ) {
						return 0 === $au ? -1 : 1;
					}
					$ak = 0 !== $au ? $au : (int) ( $a['created'] ?? 0 );
					$bk = 0 !== $bu ? $bu : (int) ( $b['created'] ?? 0 );
					return $ak <=> $bk;
				}
			);
			$clients = array_slice( $clients, count( $clients ) - self::MAX_CLIENTS + 1, null, true );
		}
		$clients[ $client_id ] = array(
			'name'          => $name,
			'redirect_uris' => $clean_uris,
			'created'       => time(),
			'used'          => 0,
		);
		update_option( self::OPT_CLIENTS, $clients );

		return array(
			'client_id'                  => $client_id,
			'client_id_issued_at'        => time(),
			'client_name'                => $name,
			'redirect_uris'              => $clean_uris,
			'token_endpoint_auth_method' => 'none',
			'grant_types'                => array( 'authorization_code' ),
			'response_types'             => array( 'code' ),
		);
	}

	/**
	 * The redirect addresses a client may use, checked the same way for a
	 * registration and for a metadata document: at most 20, each https (or
	 * http on a loopback host, which native and development clients use by
	 * spec), in the strict form redirect_host() reads, so without a fragment
	 * and at most 2000 characters.
	 *
	 * The answer to a registration keeps error and error_description as the
	 * OAuth standards word them, in English (RFC 6749 allows only ASCII
	 * there); 'problem' says the same in the site's language for the consent
	 * screen, where a person reads it (cimd_validate()).
	 *
	 * @param mixed $uris redirect_uris as the client sent them.
	 * @return array The addresses as a list, or array( 'error' => …, 'error_description' => …, 'problem' => … ).
	 */
	private static function clean_redirect_uris( $uris ) {
		$uris = is_array( $uris ) ? $uris : array();
		if ( empty( $uris ) ) {
			return array(
				'error'             => 'invalid_client_metadata',
				'error_description' => 'redirect_uris is required.',
				'problem'           => __( 'redirect_uris is required.', 'alphabridge-mcp' ),
			);
		}
		if ( count( $uris ) > 20 ) {
			return array(
				'error'             => 'invalid_client_metadata',
				'error_description' => 'Too many redirect_uris.',
				'problem'           => __( 'Too many redirect_uris.', 'alphabridge-mcp' ),
			);
		}

		$clean_uris = array();
		foreach ( $uris as $uri ) {
			if ( ! is_string( $uri ) || ! self::redirect_uri_acceptable( $uri ) ) {
				return array(
					'error'             => 'invalid_redirect_uri',
					'error_description' => 'redirect_uris must be https (or http on localhost) without fragments.',
					'problem'           => __( 'redirect_uris must be https (or http on localhost) without fragments.', 'alphabridge-mcp' ),
				);
			}
			$clean_uris[] = $uri;
		}
		return $clean_uris;
	}

	/**
	 * Whether a client may be sent to this redirect address: in the strict
	 * form redirect_host() reads, https, or http on a loopback host.
	 *
	 * @param string $uri Redirect address.
	 * @return bool
	 */
	public static function redirect_uri_acceptable( $uri ) {
		$uri  = (string) $uri;
		$host = self::redirect_host( $uri );
		if ( null === $host ) {
			return false;
		}
		if ( 'https://' === strtolower( substr( $uri, 0, 8 ) ) ) {
			return true;
		}
		// Loopback redirects stay http by spec (native/dev clients).
		return self::is_loopback_host( $host );
	}

	/**
	 * The host of a redirect address as a BROWSER reads it, or null when the
	 * address is not built strictly enough to say so for certain.
	 *
	 * wp_parse_url() and browsers read some strings differently. A browser
	 * decodes %2E in a host to a dot and turns letters of other alphabets
	 * into punycode: of https://claude.ai%2Eattacker.example/cb
	 * wp_parse_url() reads the host claude.ai%2Eattacker.example while the
	 * browser goes to claude.ai.attacker.example, and claude.ai spelt with a
	 * Cyrillic letter es (U+0441) for the c leads to xn--laude-0ye.ai. Of
	 * https://attacker.example\@claude.ai/cb PHP makes the host claude.ai, a
	 * browser attacker.example; that one only lands at claude.ai because
	 * wp_redirect() happens to strip the backslash. Hence only one form, in
	 * which both see the same: scheme, ASCII host (or an IPv6 address in
	 * brackets, written as the browser writes it), port, path and query; no
	 * user name, backslash, space, control character or fragment.
	 *
	 * @param string $uri Redirect address.
	 * @return string|null Lower-case host ("[::1]" with its brackets), or null.
	 */
	public static function redirect_host( $uri ) {
		$uri = (string) $uri;
		if ( strlen( $uri ) > 2000 || 1 === preg_match( '/[\x00-\x20\x7F\\\\]/', $uri ) ) {
			return null;
		}
		$match = array();
		if ( 1 !== preg_match( '~^https?://([A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:.]+\])(?::([0-9]{1,5}))?(?:[/?][^#]*)?\z~i', $uri, $match ) ) {
			return null;
		}
		// A port above 65535 is no address to a browser; wp_parse_url()
		// refused it before, the pattern alone does not.
		if ( isset( $match[2] ) && '' !== $match[2] && (int) $match[2] > 65535 ) {
			return null;
		}
		$host = strtolower( $match[1] );
		// An IPv6 address only as the browser writes it (shortest form, no
		// dotted IPv4 part), so that the screen shows the same and [::1] is
		// known as this computer: [0:0:0:0:0:0:0:1] is [::1] to a browser,
		// [abcd] no address at all.
		if ( '[' === $host[0] ) {
			$ip     = substr( $host, 1, -1 );
			$packed = inet_pton( $ip );
			if ( false === $packed || false !== strpos( $ip, '.' ) || inet_ntop( $packed ) !== $ip ) {
				return null;
			}
			return $host;
		}
		// A host whose last label is a number is an IPv4 address to a browser
		// (URL standard, "ends in a number"), decimal or 0x, and the browser
		// then also reads octal, hex and short forms: 0177.0.0.1 and 127.0x1
		// are 127.0.0.1. So that the screen shows where the browser goes, only
		// the usual four numbers up to 255 without leading zeros count then.
		// Domains like 0x123.example or 1password.com do not end in a number.
		$labels = explode( '.', $host );
		if ( 1 === preg_match( '/^(?:[0-9]+|0x[0-9a-f]*)$/', (string) end( $labels ) )
			&& 1 !== preg_match( '/^(?:(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])\.){3}(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])$/', $host ) ) {
			return null;
		}
		return $host;
	}

	/**
	 * Whether a host (as redirect_host() returns it) is this computer.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_loopback_host( $host ) {
		return in_array( strtolower( (string) $host ), array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
	}

	/**
	 * Look up a client: a registered one, or one named by the URL of its
	 * metadata document.
	 *
	 * @param string $client_id Client id.
	 * @return array|false Name and redirect_uris, or false.
	 */
	public static function get_client( $client_id ) {
		$client = self::resolve_client( $client_id );
		return is_wp_error( $client ) ? false : $client;
	}

	/**
	 * Look up a client, with the reason when there is none.
	 *
	 * A client id that is an HTTPS URL is a Client ID Metadata Document: the
	 * document at that URL describes the client, no registration needed.
	 * Every other id must have been registered here.
	 *
	 * @param string $client_id Client id.
	 * @return array|WP_Error Name and redirect_uris ('cimd' => true for a
	 *                        document), or what went wrong, said so that the
	 *                        person on the consent screen can act on it.
	 */
	public static function resolve_client( $client_id ) {
		$client_id = (string) $client_id;

		if ( self::is_cimd_client_id( $client_id ) ) {
			if ( ! self::cimd_enabled() ) {
				return new WP_Error( 'ab_mcp_cimd_off', __( 'This site does not accept apps that identify themselves with a metadata document (switched off under AlphaBridge → AI Connection → More settings → Connection check → "Switch the direct sign-in off", by WP_HTTP_BLOCK_EXTERNAL or by the ab_mcp_oauth_cimd filter). The app can register with the site instead.', 'alphabridge-mcp' ) );
			}
			return self::cimd_client( $client_id );
		}

		$clients = get_option( self::OPT_CLIENTS, array() );
		if ( is_array( $clients ) && isset( $clients[ $client_id ] ) ) {
			return $clients[ $client_id ];
		}
		return new WP_Error( 'ab_mcp_unknown_client', __( 'Unknown client. Ask the connecting app to register again.', 'alphabridge-mcp' ) );
	}

	/* ------------------------------------- client id metadata documents */

	/**
	 * Whether this site resolves client ids that are URLs. On by default; off
	 * by the setting, or while WordPress blocks outgoing requests. Off leaves
	 * dynamic registration as the only way in, as before CIMD existed.
	 *
	 * Advertising CIMD where the documents cannot be loaded would cost
	 * connections: a client prefers CIMD over registration as soon as the
	 * server metadata offers it, and would then fail on every attempt.
	 *
	 * @return bool
	 */
	public static function cimd_enabled() {
		$enabled = (bool) AB_MCP_Settings::get( 'oauth_cimd', true ) && ! self::outbound_blocked();

		/**
		 * Whether OAuth clients may identify themselves with a Client ID
		 * Metadata Document (an HTTPS URL as client_id). Off, such a client id
		 * is unknown, as before, and the discovery metadata stops advertising
		 * it. The setting and WP_HTTP_BLOCK_EXTERNAL provide the starting
		 * value; the filter has the last word, for example on a site that
		 * blocks outgoing requests but lists the app hosts in
		 * WP_ACCESSIBLE_HOSTS.
		 *
		 * @param bool $enabled Starting value.
		 */
		return (bool) apply_filters( 'ab_mcp_oauth_cimd', $enabled );
	}

	/**
	 * Whether WordPress refuses requests to other servers
	 * (WP_HTTP_BLOCK_EXTERNAL). Which app hosts WP_ACCESSIBLE_HOSTS lets
	 * through cannot be known in advance, so a block counts as a block.
	 *
	 * @return bool
	 */
	public static function outbound_blocked() {
		return defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL;
	}

	/* ------------------------------------------------ firewall self-test */

	/**
	 * What one answer of the site to its own probe says. A table of cases:
	 *
	 *  - the mark the authorization endpoint sends is there, whatever the
	 *    status: 'open' — the request reached the site;
	 *  - 403 or 406 without the mark: 'blocked' — something in front of the
	 *    site answered in its place, the way a firewall does;
	 *  - everything else: 'unknown' — no answer at all (unreachable, timed
	 *    out), a redirect elsewhere, a 5xx, any page without the mark.
	 *
	 * Unknown is never read as blocked: the absence of an answer says
	 * nothing about a firewall, only that the site did not reach itself.
	 *
	 * @param int|null     $status HTTP status of the answer; null without one.
	 * @param string|array $mark   What the answer carried in MARK_HEADER; '' for nothing.
	 * @return string 'open', 'blocked' or 'unknown'.
	 */
	public static function firewall_verdict( $status, $mark ) {
		foreach ( (array) $mark as $value ) {
			if ( is_string( $value ) && self::MARK_AUTHORIZE === trim( $value ) ) {
				return 'open';
			}
		}
		if ( in_array( (int) $status, array( 403, 406 ), true ) ) {
			return 'blocked';
		}
		return 'unknown';
	}

	/**
	 * The probe: this site's own authorization endpoint with an address as
	 * client id, the redirect address being this site. Without cookies, so
	 * the endpoint answers with the redirect to the login and never gets
	 * to load the document at that address.
	 *
	 * @return string
	 */
	public static function firewall_probe_url() {
		return home_url( '/?ab_mcp_oauth=authorize&client_id=' . rawurlencode( self::FIREWALL_PROBE_ID ) . '&redirect_uri=' . rawurlencode( home_url( '/' ) ) . '&response_type=code' );
	}

	/**
	 * How the probe is sent: like a browser (a firewall may let the site's
	 * own user agent pass), without following the redirect (the answer with
	 * the mark is the redirect itself), with the certificate check WordPress
	 * uses for requests to the site itself, and with the HTTP Basic login
	 * of the current request where a staging site is behind one.
	 *
	 * @return array
	 */
	private static function firewall_probe_args() {
		$headers = array( 'Cache-Control' => 'no-cache' );
		if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- passed on to this site itself, as WordPress's own loopback test does.
		}
		return array(
			'timeout'     => self::FIREWALL_TIMEOUT,
			'redirection' => 0,
			/** This filter is documented in wp-includes/class-wp-http-streams.php */
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
			'user-agent'  => self::FIREWALL_USER_AGENT,
			'headers'     => $headers,
			'cookies'     => array(),
		);
	}

	/**
	 * Send the probe and judge the answer, without keeping anything. The
	 * kept finding decides whether the discovery metadata offers the direct
	 * sign-in (metadata()), so only an administrator's action may store it
	 * (run_firewall_check()); the read-only tool wp_connection_doctor probes
	 * with this and leaves the sign-in as it is.
	 *
	 * @return array{verdict:string,status:int|null,checked:int}
	 */
	public static function firewall_probe() {
		$response = wp_remote_get( self::firewall_probe_url(), self::firewall_probe_args() );
		$failed   = is_wp_error( $response );
		$status   = $failed ? null : (int) wp_remote_retrieve_response_code( $response );
		$mark     = $failed ? '' : wp_remote_retrieve_header( $response, self::MARK_HEADER );
		return array(
			'verdict' => self::firewall_verdict( $status, $mark ),
			'status'  => $status,
			'checked' => time(),
		);
	}

	/**
	 * Send the probe, judge the answer, keep the finding with its time.
	 *
	 * @return array{verdict:string,status:int|null,checked:int}
	 */
	public static function run_firewall_check() {
		$finding = self::firewall_probe();
		update_option( self::FIREWALL_OPTION, $finding );
		return $finding;
	}

	/**
	 * The kept finding, or null before the first check.
	 *
	 * @return array{verdict:string,status:int|null,checked:int}|null
	 */
	public static function firewall_check() {
		$finding = get_option( self::FIREWALL_OPTION );
		if ( ! is_array( $finding ) || ! isset( $finding['verdict'], $finding['checked'] ) ) {
			return null;
		}
		return array(
			'verdict' => in_array( $finding['verdict'], array( 'open', 'blocked', 'unknown' ), true ) ? $finding['verdict'] : 'unknown',
			'status'  => isset( $finding['status'] ) && null !== $finding['status'] ? (int) $finding['status'] : null,
			'checked' => (int) $finding['checked'],
		);
	}

	/**
	 * The kept finding, checked again first when there is none or it is
	 * older than FIREWALL_TTL. For the settings page; the discovery
	 * metadata only reads (firewall_blocks_url_client_ids()), since a
	 * public request must not make the site send requests.
	 *
	 * @return array{verdict:string,status:int|null,checked:int}
	 */
	public static function firewall_check_if_due() {
		$finding = self::firewall_check();
		if ( null !== $finding && time() - $finding['checked'] < self::FIREWALL_TTL ) {
			return $finding;
		}
		return self::run_firewall_check();
	}

	/**
	 * Whether the last check found the host's firewall blocking client ids
	 * in address form. Only a finding of 'blocked' counts; 'unknown' and
	 * no finding at all leave everything as it is.
	 *
	 * @return bool
	 */
	public static function firewall_blocks_url_client_ids() {
		$finding = self::firewall_check();
		return null !== $finding && 'blocked' === $finding['verdict'];
	}

	/**
	 * Whether a client id names a metadata document. Registered ids start
	 * with CLIENT_PREFIX, so the two can never be confused.
	 *
	 * @param mixed $client_id Client id.
	 * @return bool
	 */
	public static function is_cimd_client_id( $client_id ) {
		return is_string( $client_id ) && 0 === strpos( $client_id, 'https://' );
	}

	/**
	 * The client a metadata document describes, from the cache or fetched.
	 *
	 * @param string $url Client id, the document's URL.
	 * @return array|WP_Error
	 */
	private static function cimd_client( $url ) {
		$problem = self::cimd_url_problem( $url );
		if ( null !== $problem ) {
			return self::cimd_error( $url, $problem );
		}

		$key    = 'ab_mcp_cimd_' . substr( hash( 'sha256', $url ), 0, 40 );
		$cached = get_transient( $key );
		if ( is_array( $cached ) && self::cimd_cache_valid( $key, $url, $cached ) ) {
			return $cached['client'];
		}

		$fetched = self::cimd_fetch( $url );
		if ( is_wp_error( $fetched ) ) {
			return $fetched;
		}

		if ( $fetched['ttl'] > 0 ) {
			$expires = time() + $fetched['ttl'];
			$sig     = self::cimd_sig( $key, $url, $fetched['client'], $expires );
			if ( null !== $sig ) {
				set_transient(
					$key,
					array(
						'client'  => $fetched['client'],
						'expires' => $expires,
						'sig'     => $sig,
					),
					$fetched['ttl']
				);
			}
		}
		return $fetched['client'];
	}

	/**
	 * What is wrong with a client id URL by the CIMD rules: https, a host, a
	 * path, no fragment, no user or password, no dot segments.
	 *
	 * @param string $url Client id.
	 * @return string|null The problem, or null.
	 */
	private static function cimd_url_problem( $url ) {
		if ( strlen( $url ) > 2000 || 1 === preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
			return __( 'the address is too long or contains spaces or control characters', 'alphabridge-mcp' );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || 'https' !== $parts['scheme'] ) {
			return __( 'the address is not a valid https URL', 'alphabridge-mcp' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return __( 'the address must not contain a user name, a password or a fragment', 'alphabridge-mcp' );
		}
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		if ( '' === $path || '/' === $path ) {
			return __( 'the address has no path; a client id names a document, for example https://app.example/client.json', 'alphabridge-mcp' );
		}
		if ( 1 === preg_match( '#(^|/)\.{1,2}(/|$)#', $path ) ) {
			return __( 'the address contains "." or ".." path segments', 'alphabridge-mcp' );
		}
		return null;
	}

	/**
	 * Fetch and check a metadata document. The request goes only to a public
	 * address, through WordPress's safe HTTP API, without following
	 * redirects, for at most CIMD_TIMEOUT seconds and CIMD_MAX_BYTES.
	 *
	 * The connection goes to the addresses checked here and nowhere else
	 * (AB_MCP_Outbound::get(), which checks them once more): cURL would
	 * otherwise look the name up again, and a name that answers differently
	 * the second time (DNS rebinding) could lead the request to an address
	 * never checked. The name still serves for TLS, so the certificate must
	 * match it. Where the request could not be tied, it is not sent: without
	 * cURL, or where WordPress would send it through its proxy
	 * (WP_PROXY_HOST) unless the host is in WP_PROXY_BYPASS_HOSTS; a proxy
	 * from the environment of PHP is switched off for the request.
	 *
	 * @param string $url Document URL.
	 * @return array|WP_Error array( 'client' => …, 'ttl' => seconds to keep it ).
	 */
	private static function cimd_fetch( $url ) {
		$host      = (string) wp_parse_url( $url, PHP_URL_HOST );
		$addresses = self::cimd_host_addresses( $host );
		if ( is_string( $addresses ) ) {
			return self::cimd_error( $url, $addresses );
		}

		$response = AB_MCP_Outbound::get(
			$url,
			array(
				'timeout'             => self::CIMD_TIMEOUT,
				// The document must sit at its own URL (its client_id says so);
				// a redirect could only lead somewhere this check did not see.
				'redirection'         => 0,
				// One byte over the limit, so that an oversized document shows
				// as such instead of as a cut-off one.
				'limit_response_size' => self::CIMD_MAX_BYTES + 1,
				'headers'             => array( 'Accept' => 'application/json' ),
				// WordPress's default user agent names this site's address; the
				// document's host has no need to learn it.
				'user-agent'          => 'AlphaBridge-MCP/' . AB_MCP_VERSION,
			),
			$addresses
		);
		if ( is_wp_error( $response ) ) {
			return self::cimd_error( $url, self::cimd_fetch_problem( $response ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code the server answered with. */
			return self::cimd_error( $url, sprintf( __( 'it answered HTTP %d instead of 200 (redirects are not followed)', 'alphabridge-mcp' ), $code ) );
		}
		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > self::CIMD_MAX_BYTES ) {
			/* translators: %d: the largest size a metadata document may have, in bytes. */
			return self::cimd_error( $url, sprintf( __( 'it is larger than %d bytes', 'alphabridge-mcp' ), self::CIMD_MAX_BYTES ) );
		}
		$doc = json_decode( $body, true );
		if ( ! is_array( $doc ) ) {
			return self::cimd_error( $url, __( 'it is not a JSON object', 'alphabridge-mcp' ) );
		}

		$client = self::cimd_validate( $url, $doc );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$cache_control = wp_remote_retrieve_header( $response, 'cache-control' );
		return array(
			'client' => $client,
			'ttl'    => self::cimd_ttl( is_array( $cache_control ) ? implode( ',', $cache_control ) : (string) $cache_control ),
		);
	}

	/**
	 * Check a fetched document and take from it what the flow needs.
	 *
	 * @param string $url Document URL.
	 * @param array  $doc Decoded document.
	 * @return array|WP_Error Name, redirect_uris and 'cimd' => true.
	 */
	private static function cimd_validate( $url, array $doc ) {
		// Exact string comparison, as the draft requires: the document
		// vouches for this very URL, not for a variant of it.
		if ( ! isset( $doc['client_id'] ) || ! is_string( $doc['client_id'] ) || $doc['client_id'] !== $url ) {
			return self::cimd_error( $url, __( 'its client_id does not match its own address', 'alphabridge-mcp' ) );
		}
		if ( array_key_exists( 'client_secret', $doc ) || array_key_exists( 'client_secret_expires_at', $doc ) ) {
			return self::cimd_error( $url, __( 'it contains a client secret, which a public document must never carry', 'alphabridge-mcp' ) );
		}
		$auth = self::cimd_auth_problem( $doc );
		if ( '' !== $auth ) {
			return self::cimd_error( $url, $auth );
		}
		if ( isset( $doc['grant_types'] ) && ( ! is_array( $doc['grant_types'] ) || ! in_array( 'authorization_code', $doc['grant_types'], true ) ) ) {
			return self::cimd_error( $url, __( 'its grant_types do not include authorization_code', 'alphabridge-mcp' ) );
		}
		if ( isset( $doc['response_types'] ) && ( ! is_array( $doc['response_types'] ) || ! in_array( 'code', $doc['response_types'], true ) ) ) {
			return self::cimd_error( $url, __( 'its response_types do not include code', 'alphabridge-mcp' ) );
		}

		$uris = self::clean_redirect_uris( isset( $doc['redirect_uris'] ) ? $doc['redirect_uris'] : null );
		if ( isset( $uris['error'] ) ) {
			/* translators: %s: what is wrong with the redirect addresses. */
			return self::cimd_error( $url, sprintf( __( 'its redirect_uris are missing or invalid (%s)', 'alphabridge-mcp' ), $uris['problem'] ) );
		}

		$name = isset( $doc['client_name'] ) && is_string( $doc['client_name'] ) ? substr( sanitize_text_field( $doc['client_name'] ), 0, 80 ) : '';
		if ( '' === $name ) {
			return self::cimd_error( $url, __( 'it has no client_name', 'alphabridge-mcp' ) );
		}

		return array(
			'name'          => $name,
			'redirect_uris' => $uris,
			'cimd'          => true,
		);
	}

	/**
	 * Whether a document lets this site treat the app as a public client.
	 *
	 * This site authenticates no client at the token endpoint ("none", PKCE
	 * required). A document may name its preferred method in
	 * token_endpoint_auth_method and list every method it can use in
	 * token_endpoint_auth_methods_supported. ChatGPT, for one, prefers
	 * private_key_jwt and lists "none" as well. The rules follow the
	 * negotiation of the authorization server library behind the AlphaBridge
	 * hub (@cloudflare/workers-oauth-provider 0.10.3), with "none" as the only
	 * method this site accepts:
	 *  - a shared client secret is never accepted, it cannot be kept in a
	 *    public document;
	 *  - the list, where given, must be a list of strings and contain the
	 *    preferred method;
	 *  - without a list, the preferred method alone counts, and without
	 *    either field the client is public.
	 *
	 * @param array $doc Decoded document.
	 * @return string The problem, or '' when "none" is on offer.
	 */
	private static function cimd_auth_problem( array $doc ) {
		$public_only = __( 'it asks for client authentication at the token endpoint; this site serves public clients ("none") only', 'alphabridge-mcp' );
		$method      = array_key_exists( 'token_endpoint_auth_method', $doc ) ? $doc['token_endpoint_auth_method'] : null;
		if ( null !== $method && ! is_string( $method ) ) {
			return $public_only;
		}

		$offered = null === $method ? array( 'none' ) : array( $method );
		if ( array_key_exists( 'token_endpoint_auth_methods_supported', $doc ) ) {
			$list = $doc['token_endpoint_auth_methods_supported'];
			if ( ! is_array( $list ) || array_values( $list ) !== $list || count( array_filter( $list, 'is_string' ) ) !== count( $list )
				|| ( null !== $method && ! in_array( $method, $list, true ) ) ) {
				return __( 'its token_endpoint_auth_methods_supported is not a list of methods that contains its token_endpoint_auth_method', 'alphabridge-mcp' );
			}
			$offered = $list;
		}

		if ( in_array( $method, array( 'client_secret_basic', 'client_secret_post', 'client_secret_jwt' ), true ) || ! in_array( 'none', $offered, true ) ) {
			return $public_only;
		}
		return '';
	}

	/**
	 * The addresses a metadata host may be fetched from, or why it may not.
	 *
	 * Every address the host resolves to must be public, IPv4 and IPv6 alike,
	 * since the connection may use either. cimd_fetch() then connects to
	 * exactly these addresses, so a name that changes its answer in between
	 * (DNS rebinding) gains nothing.
	 *
	 * @param string $host Host of the document URL.
	 * @return string[]|string The addresses, or the problem.
	 */
	private static function cimd_host_addresses( $host ) {
		$host = strtolower( trim( (string) $host, '[]' ) );
		if ( '' === $host || 'localhost' === $host || '.localhost' === substr( $host, -10 ) ) {
			return __( 'its host is this machine', 'alphabridge-mcp' );
		}
		$not_public = __( 'its host resolves to an address that is not public; documents are fetched only from public addresses', 'alphabridge-mcp' );

		/**
		 * The addresses a metadata host resolves to, before the plugin looks
		 * them up itself. Return a list to answer from elsewhere (a resolver
		 * of your own, a fixed mapping); null leaves the lookup to the plugin
		 * (AB_MCP_Outbound::public_addresses(), with its filter
		 * ab_mcp_outbound_addresses, then the A and AAAA records). Every
		 * address is checked either way: a filter cannot open the way to a
		 * private one. The request then connects to these addresses.
		 *
		 * @param string[]|null $addresses Null.
		 * @param string        $host      Host name.
		 */
		$addresses = apply_filters( 'ab_mcp_oauth_cimd_addresses', null, $host );
		if ( null === $addresses ) {
			$addresses = AB_MCP_Outbound::public_addresses( $host );
		}
		if ( 'local' === $addresses ) {
			return $not_public;
		}
		if ( ! is_array( $addresses ) || empty( $addresses ) ) {
			return __( 'its host name could not be resolved', 'alphabridge-mcp' );
		}
		$checked = array();
		foreach ( $addresses as $address ) {
			if ( ! self::is_public_ip( (string) $address ) ) {
				return $not_public;
			}
			$checked[] = (string) $address;
		}
		return $checked;
	}

	/**
	 * Why a document could not be fetched, from the refusal of
	 * AB_MCP_Outbound::get() or the error of the transport: a clause for
	 * cimd_error(), with the way where the site's own rules refused.
	 *
	 * @param WP_Error $error The refusal or the error.
	 * @return string
	 */
	private static function cimd_fetch_problem( WP_Error $error ) {
		switch ( $error->get_error_code() ) {
			case 'ab_mcp_outbound_proxy':
				return __( 'this site sends its requests through a proxy (WP_PROXY_HOST), which looks the name up itself, so the request could not be tied to the checked addresses and was not sent; an administrator can add the host to WP_PROXY_BYPASS_HOSTS in wp-config.php', 'alphabridge-mcp' );
			case 'ab_mcp_outbound_unbound':
				return __( 'WordPress sends its requests on this site without cURL, and only cURL can be tied to the checked addresses, so the request was not sent; the PHP extension curl is missing on this server', 'alphabridge-mcp' );
		}
		/* translators: %s: the error WordPress reports for the request. */
		return sprintf( __( 'it could not be loaded (%s)', 'alphabridge-mcp' ), $error->get_error_message() );
	}

	/**
	 * Whether an address is a public one: valid, and in none of the
	 * NON_PUBLIC_RANGES.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function is_public_ip( $ip ) {
		$packed = false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return false;
		}
		foreach ( self::NON_PUBLIC_RANGES as $range ) {
			list( $network, $bits ) = explode( '/', $range );
			$net                    = inet_pton( $network );
			if ( false === $net || strlen( $net ) !== strlen( $packed ) ) {
				continue;
			}
			$bits  = (int) $bits;
			$bytes = intdiv( $bits, 8 );
			$rest  = $bits % 8;
			if ( substr( $packed, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return false;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			if ( ( $packed[ $bytes ] & $mask ) === ( $net[ $bytes ] & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Seconds to keep a fetched document, from its Cache-Control header:
	 * no-store, no-cache and max-age=0 keep nothing, max-age is honoured up to
	 * CIMD_MAX_TTL, and without either CIMD_DEFAULT_TTL applies.
	 *
	 * @param string $cache_control Header value.
	 * @return int
	 */
	private static function cimd_ttl( $cache_control ) {
		$cache_control = strtolower( $cache_control );
		if ( false !== strpos( $cache_control, 'no-store' ) || false !== strpos( $cache_control, 'no-cache' ) ) {
			return 0;
		}
		if ( 1 === preg_match( '/(?:^|[,\s])max-age\s*=\s*"?(\d+)/', $cache_control, $m ) ) {
			return min( (int) $m[1], self::CIMD_MAX_TTL );
		}
		return self::CIMD_DEFAULT_TTL;
	}

	/**
	 * Signature over a cached document. The transient store is shared with
	 * every plugin and with generic "set transient" tools, like the consent
	 * records (see code_sig()): a cache entry written any other way could
	 * slip a foreign redirect address into a trusted client id.
	 *
	 * @param string $key     Transient key.
	 * @param string $url     Client id.
	 * @param array  $client  Cached client.
	 * @param int    $expires Unix time the entry ends.
	 * @return string|null
	 */
	private static function cimd_sig( $key, $url, array $client, $expires ) {
		$canonical = wp_json_encode(
			array(
				'key'           => (string) $key,
				'url'           => (string) $url,
				'name'          => isset( $client['name'] ) ? (string) $client['name'] : '',
				'redirect_uris' => isset( $client['redirect_uris'] ) && is_array( $client['redirect_uris'] ) ? array_values( $client['redirect_uris'] ) : array(),
				'expires'       => (int) $expires,
			)
		);
		if ( ! is_string( $canonical ) || '' === $canonical ) {
			return null;
		}
		return hash_hmac( 'sha256', $canonical, wp_salt( 'auth' ) );
	}

	/**
	 * Whether a cache entry is one cimd_client() wrote for this URL and is
	 * still within its lifetime (checked here too, as a rewritten transient
	 * can carry any expiry). Only name and redirect_uris are signed, so only
	 * those are taken from it.
	 *
	 * @param string $key   Transient key.
	 * @param string $url   Client id.
	 * @param array  $entry Cached entry.
	 * @return bool
	 */
	private static function cimd_cache_valid( $key, $url, array $entry ) {
		if ( ! isset( $entry['client'], $entry['expires'], $entry['sig'] ) || ! is_array( $entry['client'] ) || ! is_string( $entry['sig'] ) ) {
			return false;
		}
		if ( (int) $entry['expires'] < time() ) {
			return false;
		}
		if ( array_diff( array_keys( $entry['client'] ), array( 'name', 'redirect_uris', 'cimd' ) ) ) {
			return false;
		}
		$expected = self::cimd_sig( $key, $url, $entry['client'], (int) $entry['expires'] );
		return null !== $expected && hash_equals( $expected, $entry['sig'] );
	}

	/**
	 * An error about a metadata document that says where it lives and what
	 * is wrong, so the person approving can tell the app's maker.
	 *
	 * @param string $url     Document URL.
	 * @param string $problem What is wrong.
	 * @return WP_Error
	 */
	private static function cimd_error( $url, $problem ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return new WP_Error(
			'ab_mcp_cimd',
			sprintf(
				/* translators: 1: host name, 2: what is wrong with the document, a clause starting in lower case. */
				__( 'The app identifies itself with a metadata document on %1$s, and this site cannot use it: %2$s. If the document is at fault, the sign-in works once it is corrected. Until then, or if this site cannot reach other servers, an administrator can switch the direct sign-in off under AlphaBridge → AI Connection → More settings → Connection check; an app that can register with the site then does that instead.', 'alphabridge-mcp' ),
				'' !== $host ? $host : substr( $url, 0, 200 ),
				$problem
			)
		);
	}

	/* --------------------------------------------------- codes and redeeming */

	/**
	 * Transient key for a code — the code itself is never stored.
	 *
	 * @param string $code Authorization code.
	 * @return string
	 */
	private static function code_key( $code ) {
		return 'ab_mcp_oac_' . substr( hash( 'sha256', (string) $code ), 0, 40 );
	}

	/**
	 * Create a single-use authorization code after consent.
	 *
	 * @param string $client_id    Registered client.
	 * @param string $redirect_uri Exact redirect target the code is bound to.
	 * @param int    $user_id      Approving user.
	 * @param string $scope        Requested scope (clamped fail-closed).
	 * @param string $challenge    PKCE S256 code challenge.
	 * @return string The code.
	 */
	public static function create_auth_code( $client_id, $redirect_uri, $user_id, $scope, $challenge ) {
		$code = self::CODE_PREFIX . bin2hex( random_bytes( 32 ) );
		$data = array(
			'client_id'    => (string) $client_id,
			'redirect_uri' => (string) $redirect_uri,
			'user_id'      => (int) $user_id,
			'scope'        => AB_MCP_Settings::sanitize_scope( $scope ),
			'challenge'    => (string) $challenge,
			'created'      => time(),
		);
		$key = self::code_key( $code );
		$sig = self::code_sig( $key, $data );
		if ( null === $sig ) {
			return ''; // Nothing stored: a record that cannot be signed cannot be redeemed either.
		}
		$data['sig'] = $sig;
		set_transient( $key, $data, self::CODE_TTL );
		return $code;
	}

	/**
	 * Signature over a consent record. The transient store is shared with every
	 * plugin on the site and with generic "set transient" tools, so a record
	 * found under a code key is not by itself proof that the consent step wrote
	 * it. The HMAC binds every field that redeem_code() trusts, plus the key the
	 * record is filed under, to this site's auth salt: a record written any
	 * other way, or moved under another code, does not verify.
	 *
	 * The fields are serialised as JSON with a fixed key order. A separator
	 * join would not do: a redirect URI may legally contain any character the
	 * client registered, so two different field splits could produce the same
	 * bytes. JSON escapes the boundaries.
	 *
	 * @param string $key  Transient key the record lives under.
	 * @param array  $data Consent record without its signature.
	 * @return string|null The signature, or null when the record cannot be
	 *                     serialised — signing an empty string instead would
	 *                     give every unencodable record the same signature.
	 */
	private static function code_sig( $key, array $data ) {
		$canonical = wp_json_encode(
			array(
				'key'          => (string) $key,
				'client_id'    => isset( $data['client_id'] ) ? (string) $data['client_id'] : '',
				'redirect_uri' => isset( $data['redirect_uri'] ) ? (string) $data['redirect_uri'] : '',
				'user_id'      => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
				'scope'        => isset( $data['scope'] ) ? (string) $data['scope'] : '',
				'challenge'    => isset( $data['challenge'] ) ? (string) $data['challenge'] : '',
				'created'      => isset( $data['created'] ) ? (int) $data['created'] : 0,
			)
		);
		if ( ! is_string( $canonical ) || '' === $canonical ) {
			return null;
		}
		return hash_hmac( 'sha256', $canonical, wp_salt( 'auth' ) );
	}

	/**
	 * Whether a stored consent record is one the consent step wrote for this
	 * key, is still within its lifetime, and names a scope the registry knows.
	 * The lifetime is checked here and not only through the transient's own
	 * expiry, because a rewritten transient can carry any expiry.
	 *
	 * @param string $key  Transient key the record was loaded from.
	 * @param array  $data Record as loaded from the transient store.
	 * @return bool
	 */
	private static function code_record_valid( $key, array $data ) {
		if ( ! isset( $data['sig'] ) || ! is_string( $data['sig'] ) ) {
			return false;
		}
		$expected = self::code_sig( $key, $data );
		if ( null === $expected || ! hash_equals( $expected, $data['sig'] ) ) {
			return false;
		}
		$created = isset( $data['created'] ) ? (int) $data['created'] : 0;
		if ( $created <= 0 || $created + self::CODE_TTL < time() ) {
			return false;
		}
		$scope = isset( $data['scope'] ) ? (string) $data['scope'] : '';
		if ( ! array_key_exists( $scope, AB_MCP_Tool_Registry::scopes() ) ) {
			return false;
		}
		return isset( $data['user_id'] ) && (int) $data['user_id'] > 0;
	}

	/**
	 * Exchange an authorization code for an access token. Pure logic — the REST
	 * callback wraps this. Returns the RFC 6749 token response, or an error
	 * array with an RFC error code.
	 *
	 * @param array $p grant_type, code, redirect_uri, client_id, code_verifier, resource?.
	 * @return array
	 */
	public static function redeem_code( $p ) {
		$p = is_array( $p ) ? $p : array();

		if ( ! isset( $p['grant_type'] ) || 'authorization_code' !== $p['grant_type'] ) {
			return array( 'error' => 'unsupported_grant_type' );
		}

		$code = isset( $p['code'] ) ? (string) $p['code'] : '';
		if ( '' === $code || 0 !== strpos( $code, self::CODE_PREFIX ) ) {
			return array( 'error' => 'invalid_grant' );
		}

		// Single use: fetch and burn BEFORE any validation, so even a failed
		// attempt consumes the code and it can never be retried or replayed.
		$key  = self::code_key( $code );
		$data = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $data ) ) {
			return array( 'error' => 'invalid_grant' );
		}
		// A record that did not come from create_auth_code() for this very key,
		// or that has outlived a code's two minutes, must not become a token,
		// whatever it says about user and scope.
		if ( ! self::code_record_valid( $key, $data ) ) {
			return array( 'error' => 'invalid_grant' );
		}

		// The id is compared before the client is looked up: looking up an id
		// that is a URL fetches it, and the id in this request is the
		// caller's choice, while the one in the record is what an approver
		// consented to.
		$client_id = isset( $p['client_id'] ) ? (string) $p['client_id'] : '';
		if ( ! hash_equals( (string) $data['client_id'], $client_id ) ) {
			return array( 'error' => 'invalid_client' );
		}
		$client = self::get_client( $client_id );
		if ( false === $client ) {
			return array( 'error' => 'invalid_client' );
		}

		$redirect = isset( $p['redirect_uri'] ) ? (string) $p['redirect_uri'] : '';
		if ( ! hash_equals( (string) $data['redirect_uri'], $redirect ) ) {
			return array( 'error' => 'invalid_grant' );
		}

		// PKCE S256, mandatory: challenge = BASE64URL( SHA256( verifier ) ). The
		// verifier must be 43-128 chars of the RFC 7636 unreserved set.
		$verifier = isset( $p['code_verifier'] ) ? (string) $p['code_verifier'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) ) {
			return array( 'error' => 'invalid_grant' );
		}
		// BASE64URL( SHA256( verifier ) ) — the PKCE S256 transform (RFC 7636), not obfuscation.
		$computed = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- required PKCE encoding.
		if ( ! hash_equals( (string) $data['challenge'], $computed ) ) {
			return array( 'error' => 'invalid_grant' );
		}

		// Resource indication (RFC 8707): if the client names an audience it
		// must be THIS site's MCP endpoint — tokens are never minted for a
		// different resource.
		if ( isset( $p['resource'] ) && '' !== (string) $p['resource'] ) {
			if ( untrailingslashit( (string) $p['resource'] ) !== self::resource() ) {
				return array( 'error' => 'invalid_target' );
			}
		}

		$user = get_user_by( 'id', (int) $data['user_id'] );
		if ( ! $user ) {
			return array( 'error' => 'invalid_grant' );
		}

		// Mark the client as used, so a flood of dormant registrations can never
		// evict a client that has actually completed a connection (see the
		// used-aware eviction in register_client()).
		$all = get_option( self::OPT_CLIENTS, array() );
		if ( is_array( $all ) && isset( $all[ $client_id ] ) ) {
			$all[ $client_id ]['used'] = time();
			update_option( self::OPT_CLIENTS, $all );
		}

		/**
		 * Lifetime (seconds) for a token issued through Claude Connect, or 0 for
		 * no expiry (the default — the connection is revocable in the settings
		 * list at any time, like a manually created one). Return a positive
		 * number to force connect-issued tokens to expire.
		 *
		 * @param int    $ttl   Seconds until expiry, 0 = never.
		 * @param string $scope Approved scope.
		 */
		$ttl     = (int) apply_filters( 'ab_mcp_oauth_token_ttl', 0, (string) $data['scope'] );
		$expires = $ttl > 0 ? time() + $ttl : 0;

		$label = self::connection_label( isset( $client['name'] ) ? (string) $client['name'] : '' );
		$token = AB_MCP_Settings::add_token( (int) $data['user_id'], $label, (string) $data['scope'], $expires, $client_id );

		return array(
			'access_token' => $token,
			'token_type'   => 'Bearer',
			'scope'        => (string) $data['scope'],
		);
	}

	/* ------------------------------------------------------------ rate limit */

	/**
	 * Sliding per-IP counter. Registration and token endpoints are public by
	 * spec; this keeps them from being hammered.
	 *
	 * @param string $bucket 'reg' or 'tok'.
	 * @param int    $max    Allowed hits per hour.
	 * @return bool True when the request is still within the limit.
	 */
	public static function within_rate_limit( $bucket, $max ) {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- used only hashed, for a counter key.
		$key = 'ab_mcp_o' . $bucket . '_' . md5( $ip );
		$now = time();

		// Zaehler und Fensteranfang gehoeren zusammen: ohne Anfang ist ein
		// Zaehler wertlos, weil niemand weiss, wann er ablaeuft. Darum werden
		// beide nur gemeinsam uebernommen. Eine aeltere Fassung legte hier eine
		// blosse Zahl ab; die faellt damit weg und kostet einmalig eine
		// Schonfrist — die harmlosere Seite des Irrtums.
		$data  = get_transient( $key );
		$start = 0;
		$count = 0;
		if ( is_array( $data ) && isset( $data['start'], $data['count'] ) ) {
			$start = (int) $data['start'];
			$count = (int) $data['count'];
		}

		if ( 0 === $start || $now - $start >= self::RATE_WINDOW_SECONDS ) {
			$start = $now;
			$count = 0;
		}

		if ( $count >= $max ) {
			return false;
		}

		// Die Laufzeit ist der REST des Fensters, nicht eine neue volle Stunde.
		// Mit einer vollen Stunde je Schreibvorgang begann die Zaehlung erst nach
		// einer Stunde ohne zugelassene Anfrage von vorn: zehn Anfragen mit
		// jeweils weniger als einer Stunde Abstand erreichten die Grenze, auch
		// ueber einen Nachmittag verteilt. Abgewiesene Anfragen schreiben nicht
		// (siehe oben), eine Sperre lief also eine Stunde nach der zehnten
		// zugelassenen Anfrage ab. Eine fruehere Fassung dieses Kommentars
		// behauptete «kommt nie wieder heraus» - das stimmte nicht.
		$rest = self::RATE_WINDOW_SECONDS - ( $now - $start );
		set_transient( $key, array( 'count' => $count + 1, 'start' => $start ), max( 1, $rest ) );
		return true;
	}

	/* ------------------------------------------------------------------ HTTP */

	/**
	 * Wire the HTTP surface. Called once from the plugin bootstrap.
	 */
	public static function boot() {
		// serve_well_known runs on template_redirect (priority 0, before
		// redirect_canonical), NOT on init: the core boots itself on init, so an
		// init callback registered here would be added mid-init and never fire for
		// the current request. template_redirect fires after init on every
		// front-end request — including the 404 that /.well-known/… would be — so
		// the handler reliably intercepts before WordPress renders a 404.
		add_action( 'template_redirect', array( __CLASS__, 'serve_well_known' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_authorize' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		// wp-login.php is no admin screen, so this hangs here and not with
		// the settings page.
		add_filter( 'login_message', array( __CLASS__, 'login_message' ) );
	}

	/**
	 * Above the login form, when signing in leads to the consent page: what
	 * the sign-in is for and what comes next. Whoever connects an assistant
	 * arrives here from another website and would otherwise see a bare login.
	 * The app is not named: its name comes with the request and is not
	 * checked yet at this point. Only a sentence; the sign-in itself stays as
	 * it is, and a login page that does not ask for this filter goes without.
	 *
	 * @param string $message What stands there already.
	 * @return string
	 */
	public static function login_message( $message ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only decides whether a fixed sentence is shown, the way wp-login.php reads both.
		$action = isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : 'login'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
		$target = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only, in is_consent_url().
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'login' !== $action || ! self::enabled() || ! self::is_consent_url( $target ) ) {
			return $message;
		}
		$why = 'manage_options' === self::approve_capability()
			? __( 'Sign in as an administrator to connect your AI assistant.', 'alphabridge-mcp' )
			: __( 'Sign in to connect your AI assistant.', 'alphabridge-mcp' );
		return $message . '<p class="message"><strong>' . esc_html( $why ) . '</strong> ' . esc_html__( 'Next you choose what it may do on this site.', 'alphabridge-mcp' ) . '</p>';
	}

	/**
	 * Whether an address is this site's consent page: the host, port and path
	 * of home_url() (WordPress itself may lie in another folder), and
	 * ab_mcp_oauth=authorize among its parameters. http and https count as
	 * the same site: behind a proxy that ends HTTPS, WordPress sees http and
	 * builds the address to return to with it.
	 *
	 * @param mixed $url Address, as the request names it.
	 * @return bool
	 */
	private static function is_consent_url( $url ) {
		$to   = is_string( $url ) ? wp_parse_url( $url ) : false;
		$home = self::site_of( (array) wp_parse_url( home_url( '/' ) ) );
		if ( ! is_array( $to ) || '' === $home || self::site_of( $to ) !== $home ) {
			return false;
		}
		parse_str( isset( $to['query'] ) ? $to['query'] : '', $args );
		return isset( $args['ab_mcp_oauth'] ) && 'authorize' === $args['ab_mcp_oauth'];
	}

	/**
	 * Host, port and path of an address, for comparing two of them; '' when
	 * it is no web address.
	 *
	 * @param array $parts From wp_parse_url().
	 * @return string
	 */
	private static function site_of( array $parts ) {
		$ports  = array(
			'http'  => 80,
			'https' => 443,
		);
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( ! isset( $ports[ $scheme ] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$port = isset( $parts['port'] ) && $ports[ $scheme ] !== $parts['port'] ? ':' . $parts['port'] : '';
		return strtolower( $parts['host'] ) . $port . '/' . trim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
	}

	/**
	 * Serve /.well-known/oauth-authorization-server and
	 * /.well-known/oauth-protected-resource[/…] as JSON. These live at the site
	 * root, outside the REST prefix, so they are intercepted on template_redirect
	 * (before WordPress would render a 404 for the unknown URL). What is
	 * answered is decided in well_known_answer(); respond_well_known() carries
	 * it out, as for the preview protection.
	 */
	public static function serve_well_known() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		self::respond_well_known( self::well_known_answer_of_request( (string) $_SERVER['REQUEST_URI'] ), false ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- path is only matched; what is fetched is rebuilt from validated segments.
	}

	/**
	 * The answer of this request: well_known_answer() once per request URI,
	 * then the same answer again for the rest of the request. The preview
	 * protection asks on parse_request and, for a request that passed, once
	 * more on template_redirect; the handler asks on template_redirect. They
	 * carry out one answer, and the other site is fetched at most once per
	 * request, whatever the persistent cache keeps (a cache that fails to
	 * keep anything does not make the next asker fetch again, nor turn a
	 * document that came back into a 404).
	 *
	 * Kept under the start of the request (REQUEST_TIME_FLOAT, the float
	 * itself, compared exactly), the site (get_current_blog_id() and
	 * home_url()) and the request URI: another start, another site of a
	 * network or another home address, another address each get a decision
	 * of their own. Without REQUEST_TIME_FLOAT nothing is kept and every call
	 * decides afresh: every HTTP request has it, and the promise of at most
	 * one fetch is one for HTTP requests.
	 *
	 * Limit: under PHP-FPM and mod_php every request starts with fresh static
	 * values anyway. A PHP runtime that keeps state between requests (the
	 * worker mode of FrankenPHP or RoadRunner, Swoole) is told one request
	 * from the next by its start together with site and URI; two requests
	 * that start in the same microsecond for the same site and URI count as
	 * one.
	 *
	 * @param string $request_uri The request URI as received.
	 * @return array{kind:string,document?:array} As well_known_answer().
	 */
	public static function well_known_answer_of_request( $request_uri ) {
		if ( ! isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ) {
			return self::well_known_answer( $request_uri );
		}
		$start = (float) $_SERVER['REQUEST_TIME_FLOAT']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a number, compared only.
		if ( $start !== self::$well_known_request['start'] ) {
			self::$well_known_request = array(
				'start'   => $start,
				'answers' => array(),
			);
		}
		$key = implode( "\n", array( get_current_blog_id(), home_url(), (string) $request_uri ) );
		if ( ! array_key_exists( $key, self::$well_known_request['answers'] ) ) {
			self::$well_known_request['answers'][ $key ] = self::well_known_answer( $request_uri );
		}
		return self::$well_known_request['answers'][ $key ];
	}

	/**
	 * Carry out an answer of well_known_answer() (through
	 * well_known_answer_of_request()): the one place that turns it into a
	 * response, for this plugin's handler (serve_well_known()) and for
	 * the preview protection (AB_MCP_Preview_Protection, clause well_known),
	 * so the two never disagree.
	 *
	 * - A document: sent as JSON, and the request ends (send_json()).
	 * - A refusal: a 404. For the handler, and only a 404: not a canonical
	 *   redirect and not a permalink WordPress guesses from the last segment
	 *   (redirect_guess_404_permalink()); a client would read that page, HTML
	 *   with 200, as the document and give up instead of trying its next
	 *   address. WordPress then renders its 404 page. For a visitor of a site
	 *   behind the preview protection ($protected), the 404 alone, without
	 *   content, and the request ends here: no theme (its 404 page has the
	 *   menus and sidebars the protection hides) and no later handler.
	 * - Anything else ('none'): nothing; the request goes on as before.
	 *
	 * @param array $answer    What well_known_answer() decided (kind, and the
	 *                         document where it is one).
	 * @param bool  $protected True from the preview protection, for a visitor.
	 */
	public static function respond_well_known( array $answer, $protected ) {
		if ( 'document' === $answer['kind'] ) {
			self::send_json( $answer['document'] );
		}
		if ( 'refused' !== $answer['kind'] ) {
			return;
		}
		if ( $protected ) {
			status_header( 404 );
			exit;
		}
		global $wp_query;
		if ( is_object( $wp_query ) && method_exists( $wp_query, 'set_404' ) ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
		add_filter( 'redirect_canonical', '__return_false' );
		add_filter( 'do_redirect_guess_404_permalink', '__return_false' );
	}

	/**
	 * The one place that decides what this site answers at a well-known
	 * address of its OAuth server.
	 *
	 * RFC 8414 and RFC 9728 put the path of the issuer or the resource AFTER
	 * the well-known name, at the root of the domain:
	 * /.well-known/oauth-authorization-server/staging/123 is the server
	 * metadata of the issuer https://<host>/staging/123. On a domain with this
	 * site at the root and another WordPress in a subfolder (a staging copy),
	 * such requests reach this site although they are about the other one.
	 * Up to 4.10.0, and on this line of development until the hotfix 4.10.1
	 * was carried into it, this site answered them with its own metadata,
	 * and a client signed in at the wrong site. A redirect to the other site
	 * does not help every client: Claude's servers do not follow it.
	 *
	 * The path as sent, the home path of a WordPress in a sub-directory taken
	 * off the front, nothing normalised (//.well-known/… is none of ours):
	 *
	 * - The path after the name is this site's own (none, its home path, or
	 *   the path of its MCP resource; a trailing slash does not count): its
	 *   own document, as before.
	 * - It names another site on this host (well_known_from_other_site()):
	 *   that site's document, fetched from it and relayed, if it is the
	 *   document of exactly that issuer or resource.
	 * - Otherwise: refused, a 404.
	 *
	 * @param string $request_uri The request URI as received.
	 * @return array{kind:string,document?:array} kind 'document' (with
	 *         document), 'refused' (one of our names, answered with a 404) or
	 *         'none' (not ours).
	 */
	public static function well_known_answer( $request_uri ) {
		$none = array( 'kind' => 'none' );
		if ( ! self::enabled() ) {
			return $none;
		}
		$path = (string) wp_parse_url( (string) $request_uri, PHP_URL_PATH );

		// When WordPress lives in a subdirectory, .well-known sits under the
		// HOME path — strip that prefix before matching.
		$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		if ( '' !== $home_path && '/' !== $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}

		if ( ! preg_match( '#\A/\.well-known/(oauth-authorization-server|oauth-protected-resource)(/.*)?\z#s', $path, $m ) ) {
			return $none;
		}
		$name   = $m[1];
		$suffix = isset( $m[2] ) ? $m[2] : '';
		// At most one slash at the end, and no empty segment anywhere: a
		// path with // is no path of this or any other site (4.10.0 and main
		// before the hotfix answered /.well-known/oauth-authorization-server//
		// with the own metadata).
		if ( false !== strpos( $suffix, '//' ) ) {
			return array( 'kind' => 'refused' );
		}
		if ( '/' === substr( $suffix, -1 ) ) {
			$suffix = substr( $suffix, 0, -1 );
		}

		$resource_path = rtrim( (string) wp_parse_url( self::resource(), PHP_URL_PATH ), '/' );
		if ( in_array( $suffix, array( '', rtrim( $home_path, '/' ), $resource_path ), true ) ) {
			return array(
				'kind'     => 'document',
				'document' => 'oauth-authorization-server' === $name ? self::metadata() : self::resource_metadata(),
			);
		}

		$document = self::well_known_from_other_site( $name, $suffix, rtrim( $home_path, '/' ) );
		return null === $document ? array( 'kind' => 'refused' ) : array(
			'kind'     => 'document',
			'document' => $document,
		);
	}

	/**
	 * The calls object of the relay: the stand-in of a test, else the real
	 * calls.
	 *
	 * @return AB_MCP_OAuth_Well_Known_Calls
	 */
	private static function well_known_calls() {
		return self::$naht_oauth_well_known ?? new AB_MCP_OAuth_Well_Known_Calls();
	}

	/**
	 * The well-known document of another site on this host, or null.
	 *
	 * The other site's path P comes from the request: for the server metadata
	 * it is the path after the name; for the resource metadata it is what
	 * precedes the MCP route (/<rest prefix>/alphabridge/v1/mcp) there, as an
	 * AlphaBridge site names its resource. P is 1 to WELL_KNOWN_MAX_SEGMENTS
	 * segments of [A-Za-z0-9._~-], none starting with a dot, no "..": never
	 * this site's own path, never .well-known again (so a fetch never makes
	 * this site fetch once more), never another host.
	 *
	 * The document is fetched from the route of its name in WELL_KNOWN_ROUTES
	 * at that site, as with plain permalinks (whatever its REST prefix, and
	 * whether or not its web server lets /.well-known/ through):
	 * <scheme://host:port of home_url()>P/?rest_route=/<namespace><route>,
	 * without following redirects, within WELL_KNOWN_TIMEOUT seconds and
	 * WELL_KNOWN_MAX_BYTES, as application/json. It is relayed only when it
	 * is the document of exactly that issuer (https://host/P) or resource,
	 * in the form AlphaBridge gives it, and only with the fields that form
	 * has (relayable_server_metadata(), relayable_resource_metadata()).
	 * Document or failure is kept WELL_KNOWN_CACHE_TTL seconds per site,
	 * under the whole identity asked for (issuer, and resource) and the URL
	 * fetched (an entry kept for another URL is not read), and checked
	 * again when it is read. While one request fetches for a path, another
	 * for the same path gets the 404 without fetching (a lock that expires
	 * after the time limit, see well_known_lock()).
	 *
	 * The fetch goes to this site's own address with wp_safe_remote_get(),
	 * not through AB_MCP_Outbound, which ties requests to OTHER hosts to the
	 * addresses it checked (DNS rebinding): scheme, host and port come from
	 * home_url() alone, from the request only the path, checked strictly; a
	 * rebinding of this site's own name needs control over how that name
	 * resolves. WordPress lets a request to the site's own host through even
	 * where it resolves to an internal address (wp_http_validate_url()), as
	 * for the other requests of the site to itself.
	 *
	 * Nothing is fetched unless a WordPress is installed under P in the same
	 * web directory as this site (wordpress_on_disk()): a path that names no
	 * site costs a look at the disk, no request and no stored entry.
	 *
	 * Limits, by design:
	 * - The fetch goes to this site's own address and waits for the answer of
	 *   the other site. Where both share one PHP worker (or every worker is
	 *   busy), the other site cannot answer before this request ends: the
	 *   fetch runs into the time limit and this request ends with the 404
	 *   after WELL_KNOWN_TIMEOUT seconds, as for a site that cannot reach
	 *   itself. The client then fails as with 4.10.0, but without a client
	 *   registered at this site.
	 * - A home_url() with an IPv6 literal as host is refused by WordPress'
	 *   check of safe addresses (wp_http_validate_url()): no relay there.
	 *   Nor where a filter makes home_url() name another host than the
	 *   stored home: WordPress' exception for the site's own host may then
	 *   not apply.
	 * - A site in the subfolder that is not installed under this site's web
	 *   directory (its own virtual host, a symlink to elsewhere, another
	 *   document root) is not relayed: the 404, as 4.10.0 without its own
	 *   metadata.
	 * - The other site needs the two routes of WELL_KNOWN_ROUTES: AlphaBridge
	 *   of this version or later, the sign-in on, its REST API open to
	 *   visitors. Otherwise this site gets the 404 of that REST API (or another
	 *   refusal) and keeps the failure for WELL_KNOWN_CACHE_TTL seconds (300).
	 * - Where the database refuses the lock (no right to insert, another
	 *   table layout), the document is fetched without it.
	 * - A request that dies while it holds the lock (a fatal error, the time
	 *   limit of PHP, a Throwable of a foreign hook) leaves the lock row; the
	 *   path is refused without a fetch until it expires
	 *   (WELL_KNOWN_TIMEOUT + 2 seconds), then taken over.
	 *
	 * @param string $name      oauth-authorization-server or oauth-protected-resource.
	 * @param string $suffix    The path after the name, without trailing slash, not this site's own.
	 * @param string $home_path This site's home path, without trailing slash.
	 * @return array|null
	 */
	private static function well_known_from_other_site( $name, $suffix, $home_path ) {
		$site_path = $suffix;
		if ( 'oauth-protected-resource' === $name ) {
			$prefix = function_exists( 'rest_get_url_prefix' ) ? trim( (string) rest_get_url_prefix(), '/' ) : 'wp-json';
			$route  = defined( 'AB_MCP_REST_ROUTE' ) ? AB_MCP_REST_ROUTE : '/mcp';
			$tail   = '/' . $prefix . '/' . self::ns() . $route;
			if ( strlen( $suffix ) <= strlen( $tail ) || substr( $suffix, -strlen( $tail ) ) !== $tail ) {
				return null;
			}
			$site_path = substr( $suffix, 0, -strlen( $tail ) );
		}
		if ( ! preg_match( '#\A(?:/[A-Za-z0-9_~-][A-Za-z0-9._~-]*){1,' . self::WELL_KNOWN_MAX_SEGMENTS . '}\z#', $site_path )
			|| false !== strpos( $site_path, '..' ) || $site_path === $home_path
			|| ! self::wordpress_on_disk( $site_path ) ) {
			return null;
		}

		$home = wp_parse_url( home_url() );
		if ( ! is_array( $home ) || empty( $home['scheme'] ) || empty( $home['host'] ) ) {
			return null;
		}
		$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		$calls    = self::well_known_calls();
		$issuer   = $origin . $site_path;
		$resource = 'oauth-protected-resource' === $name ? $origin . $suffix : '';
		$url      = $issuer . '/?rest_route=/' . self::ns() . self::WELL_KNOWN_ROUTES[ $name ];
		$hash     = md5( $name . '|' . $issuer . '|' . $resource . '|' . $url );
		$key      = 'ab_mcp_wk_' . $hash;
		$cached   = $calls->get_transient( $key );
		if ( is_array( $cached ) && array_key_exists( 'document', $cached ) ) {
			return is_array( $cached['document'] ) ? self::relayable( $name, $cached['document'], $issuer, $resource ) : null;
		}

		$lock = self::well_known_lock( $hash );
		if ( '' === $lock ) {
			return null;
		}

		$document = null;
		$response = $calls->fetch(
			$url,
			array(
				'timeout'             => self::WELL_KNOWN_TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::WELL_KNOWN_MAX_BYTES,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$type = wp_remote_retrieve_header( $response, 'content-type' );
			$body = (string) wp_remote_retrieve_body( $response );
			$data = null;
			if ( is_string( $type ) && 'application/json' === strtolower( trim( explode( ';', $type )[0] ) )
				&& strlen( $body ) < self::WELL_KNOWN_MAX_BYTES ) {
				$data = json_decode( $body, true );
			}
			if ( is_array( $data ) ) {
				$document = self::relayable( $name, $data, $issuer, $resource );
			}
		}
		$calls->set_transient( $key, array( 'document' => $document ), self::WELL_KNOWN_CACHE_TTL );
		if ( null !== $lock ) {
			self::well_known_unlock( $lock );
		}
		return $document;
	}

	/**
	 * Take the lock for fetching one path: a row in the options table that
	 * INSERT IGNORE adds only where it does not exist yet (atomic in the
	 * database, unlike add_option(), which looks first and then inserts),
	 * holding when it expires. An expired lock (a request that died while
	 * fetching) is removed and taken once more. Where the database refuses
	 * a statement itself (an error, not an existing row; also when removing
	 * an expired lock), the fetch goes ahead without a lock: null. Without a
	 * database (the unit tests) add_option() stands in. The row is never read
	 * through the options API, so no option cache is involved.
	 *
	 * @param string $hash Identity of the path.
	 * @return string|null The lock's option name; '' while another request
	 *                     holds it; null where the database gives no lock.
	 */
	private static function well_known_lock( $hash ) {
		global $wpdb;
		$name  = 'ab_mcp_wk_lock_' . $hash;
		$until = time() + self::WELL_KNOWN_TIMEOUT + 2;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			if ( add_option( $name, $until, '', false ) ) {
				return $name;
			}
			if ( (int) get_option( $name, 0 ) >= time() ) {
				return '';
			}
			delete_option( $name );
			return add_option( $name, $until, '', false ) ? $name : '';
		}
		$calls    = self::well_known_calls();
		$insert   = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $until ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		$suppress = $wpdb->suppress_errors( true ); // No database message inside a JSON answer.
		$added    = $calls->query( $insert );
		if ( 0 === $added ) {
			$expired = $calls->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %d", $name, time() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			$added   = false === $expired ? false : $calls->query( $insert );
		}
		$wpdb->suppress_errors( $suppress );
		if ( false === $added ) {
			return null;
		}
		return 1 === (int) $added ? $name : '';
	}

	/**
	 * Whether a WordPress is installed at this path of the domain, in this
	 * site's web directory: <document root>P/wp-load.php exists and lies
	 * inside the document root. The document root is ABSPATH less the path
	 * of site_url(), which is where WordPress' core lies under it: right for
	 * a site at the root, for a site in a folder and for the core in its own
	 * folder (home /, site_url /wp). Where ABSPATH does not end in that path:
	 * no. P passed the strict check of segments before. A symlink out of the
	 * document root, a path open_basedir hides: no (warnings suppressed).
	 *
	 * @param string $site_path The other site's path P.
	 * @return bool
	 */
	private static function wordpress_on_disk( $site_path ) {
		$root = rtrim( str_replace( '\\', '/', (string) ABSPATH ), '/' );
		$core = rtrim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $core ) {
			if ( substr( $root, -strlen( $core ) ) !== $core ) {
				return false;
			}
			$root = substr( $root, 0, -strlen( $core ) );
		}
		if ( '' === $root ) {
			return false;
		}
		$calls     = self::well_known_calls();
		$real_root = $calls->realpath( $root );
		$real_load = $calls->realpath( $root . $site_path . '/wp-load.php' );
		return is_string( $real_root ) && is_string( $real_load )
			&& 0 === strpos( str_replace( '\\', '/', $real_load ), rtrim( str_replace( '\\', '/', $real_root ), '/' ) . '/' );
	}

	/**
	 * Give the lock of well_known_lock() back.
	 *
	 * @param string $name The lock's option name.
	 */
	private static function well_known_unlock( $name ) {
		global $wpdb;
		if ( $wpdb instanceof wpdb ) {
			$suppress = $wpdb->suppress_errors( true ); // No database message inside a JSON answer.
			self::well_known_calls()->delete( $wpdb->options, array( 'option_name' => $name ) );
			$wpdb->suppress_errors( $suppress );
			return;
		}
		delete_option( $name );
	}

	/**
	 * The relayable form of a document of another site, or null.
	 *
	 * @param string $name     oauth-authorization-server or oauth-protected-resource.
	 * @param array  $data     Decoded document.
	 * @param string $issuer   The issuer asked for.
	 * @param string $resource The resource asked for ('' for server metadata).
	 * @return array|null
	 */
	private static function relayable( $name, array $data, $issuer, $resource ) {
		return 'oauth-authorization-server' === $name
			? self::relayable_server_metadata( $data, $issuer )
			: self::relayable_resource_metadata( $data, $resource, $issuer );
	}

	/**
	 * Server metadata of another AlphaBridge site to relay: only when it names
	 * exactly $issuer, its endpoints lie under that issuer and it offers the
	 * code flow with PKCE S256; rebuilt from the fields metadata() has.
	 *
	 * @param array  $data   Decoded document.
	 * @param string $issuer The issuer the request is about.
	 * @return array|null
	 */
	private static function relayable_server_metadata( array $data, $issuer ) {
		if ( ! isset( $data['issuer'] ) || $issuer !== $data['issuer'] ) {
			return null;
		}
		$out = array( 'issuer' => $issuer );
		foreach ( array( 'authorization_endpoint', 'token_endpoint', 'registration_endpoint', 'revocation_endpoint' ) as $key ) {
			if ( ! isset( $data[ $key ] ) ) {
				if ( 'revocation_endpoint' === $key ) {
					continue;
				}
				return null;
			}
			if ( ! self::is_under_issuer( $data[ $key ], $issuer ) ) {
				return null;
			}
			$out[ $key ] = $data[ $key ];
		}
		$lists = array( 'revocation_endpoint_auth_methods_supported', 'response_types_supported', 'grant_types_supported', 'code_challenge_methods_supported', 'token_endpoint_auth_methods_supported', 'scopes_supported' );
		foreach ( $lists as $key ) {
			if ( isset( $data[ $key ] ) && self::is_string_list( $data[ $key ] ) ) {
				$out[ $key ] = $data[ $key ];
			}
		}
		if ( ! in_array( 'code', $out['response_types_supported'] ?? array(), true )
			|| ! in_array( 'S256', $out['code_challenge_methods_supported'] ?? array(), true ) ) {
			return null;
		}
		foreach ( array( 'authorization_response_iss_parameter_supported', 'client_id_metadata_document_supported' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_bool( $data[ $key ] ) ) {
				$out[ $key ] = $data[ $key ];
			}
		}
		// The order metadata() gives them.
		return array_merge( array_intersect_key( array_flip( array( 'issuer', 'authorization_endpoint', 'token_endpoint', 'registration_endpoint', 'revocation_endpoint', 'revocation_endpoint_auth_methods_supported', 'response_types_supported', 'grant_types_supported', 'code_challenge_methods_supported', 'token_endpoint_auth_methods_supported', 'scopes_supported', 'authorization_response_iss_parameter_supported', 'client_id_metadata_document_supported' ) ), $out ), $out );
	}

	/**
	 * Resource metadata of another AlphaBridge site to relay: only when it
	 * names exactly $resource and $issuer as its one authorization server;
	 * rebuilt from the fields resource_metadata() has.
	 *
	 * @param array  $data     Decoded document.
	 * @param string $resource The resource the request is about.
	 * @param string $issuer   That site's issuer.
	 * @return array|null
	 */
	private static function relayable_resource_metadata( array $data, $resource, $issuer ) {
		if ( ! isset( $data['resource'], $data['authorization_servers'] ) || $resource !== $data['resource']
			|| array( $issuer ) !== $data['authorization_servers'] ) {
			return null;
		}
		$out = array(
			'resource'              => $resource,
			'authorization_servers' => array( $issuer ),
		);
		if ( isset( $data['bearer_methods_supported'] ) && self::is_string_list( $data['bearer_methods_supported'] ) ) {
			$out['bearer_methods_supported'] = $data['bearer_methods_supported'];
		}
		if ( isset( $data['resource_name'] ) && is_string( $data['resource_name'] ) ) {
			$out['resource_name'] = $data['resource_name'];
		}
		return $out;
	}

	/**
	 * Whether an endpoint lies under the issuer, also after the path is
	 * normalised: the issuer, a slash, then a path without empty, "." or ".."
	 * segments and without percent signs, backslashes, fragments, spaces or
	 * control characters; a query after that is allowed (AlphaBridge's own
	 * ?ab_mcp_oauth=… and, with plain permalinks, ?rest_route=…).
	 *
	 * @param mixed  $url    Endpoint.
	 * @param string $issuer Issuer.
	 * @return bool
	 */
	private static function is_under_issuer( $url, $issuer ) {
		if ( ! is_string( $url ) || 0 !== strpos( $url, $issuer . '/' ) || preg_match( '/[\x00-\x20\x7F%#\\\\]/', $url ) ) {
			return false;
		}
		$path     = (string) strtok( substr( $url, strlen( $issuer ) ), '?' );
		$segments = explode( '/', substr( $path, 1 ) );
		$last     = count( $segments ) - 1;
		foreach ( $segments as $i => $segment ) {
			if ( '.' === $segment || '..' === $segment || ( '' === $segment && $i < $last ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A JSON list of strings.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_string_list( $value ) {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return false;
		}
		foreach ( $value as $item ) {
			if ( ! is_string( $item ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Emit a public JSON document and stop. Metadata is public by definition
	 * (RFC 8414), so CORS is wide open on purpose.
	 *
	 * @param array $data Payload.
	 */
	private static function send_json( $data ) {
		// We intercept on template_redirect, where WordPress has already resolved
		// the unknown /.well-known/ URL to a 404 and queued that status. Force 200
		// so the metadata is served as a normal document, not an error.
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Cache-Control: no-store' );
		header( 'Access-Control-Allow-Origin: *' );
		echo wp_json_encode( $data ); // phpcs:ignore WordPress.Security.EscapeOutput -- JSON endpoint, wp_json_encode output.
		exit;
	}

	/**
	 * REST endpoints for registration, token exchange and revocation, public
	 * by OAuth specification (the "client" is not a WordPress user); abuse is
	 * limited per IP, and none grants anything without a consented code.
	 * And the two well-known documents once more (WELL_KNOWN_ROUTES): for the
	 * site at the root to relay those of a site in a subfolder, and for a
	 * site whose web server answers /.well-known/ itself.
	 */
	public static function register_routes() {
		if ( ! self::enabled() ) {
			return;
		}
		register_rest_route(
			self::ns(),
			self::WELL_KNOWN_ROUTES['oauth-authorization-server'],
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_metadata' ),
				'permission_callback' => '__return_true', // Public by RFC 8414: this site's own document, nothing else.
			)
		);
		register_rest_route(
			self::ns(),
			self::WELL_KNOWN_ROUTES['oauth-protected-resource'],
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_resource_metadata' ),
				'permission_callback' => '__return_true', // Public by RFC 9728: this site's own document, nothing else.
			)
		);
		register_rest_route(
			self::ns(),
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_register' ),
				'permission_callback' => '__return_true', // Public by RFC 7591; rate-limited, grants no access by itself.
			)
		);
		register_rest_route(
			self::ns(),
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_token' ),
				'permission_callback' => '__return_true', // Public by RFC 6749; PKCE + single-use consented codes gate it.
			)
		);
		register_rest_route(
			self::ns(),
			'/oauth/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_revoke' ),
				'permission_callback' => '__return_true', // Public by RFC 7009: the presented token IS the credential.
			)
		);
	}

	/**
	 * GET /oauth/authorization-server: metadata().
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_metadata() {
		return self::rest_json( self::metadata(), 200 );
	}

	/**
	 * GET /oauth/protected-resource: resource_metadata().
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_resource_metadata() {
		return self::rest_json( self::resource_metadata(), 200 );
	}

	/**
	 * POST /oauth/register.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_register( $request ) {
		if ( ! self::within_rate_limit( 'reg', self::MAX_REGISTRATIONS_PER_WINDOW ) ) {
			return self::rest_json(
				array(
					'error'             => 'invalid_client_metadata',
					'error_description' => 'Too many registrations, try later.',
				),
				429
			);
		}
		$body = $request->get_json_params();
		$out  = self::register_client( is_array( $body ) ? $body : array() );
		return self::rest_json( $out, isset( $out['error'] ) ? 400 : 201 );
	}

	/**
	 * POST /oauth/token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_token( $request ) {
		if ( ! self::within_rate_limit( 'tok', 60 ) ) {
			return self::rest_json(
				array(
					'error'             => 'invalid_grant',
					'error_description' => 'Too many attempts, try later.',
				),
				429
			);
		}
		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$json   = $request->get_json_params();
			$params = is_array( $json ) ? $json : array();
		}
		$out = self::redeem_code( $params );
		if ( isset( $out['error'] ) ) {
			return self::rest_json( $out, 'invalid_client' === $out['error'] ? 401 : 400 );
		}
		return self::rest_json( $out, 200 );
	}

	/**
	 * POST /oauth/revoke — RFC 7009 token revocation.
	 *
	 * The presented token is itself the credential, so the endpoint needs no
	 * further authentication. RFC 7009 section 2.2 requires HTTP 200 with an
	 * empty body whenever the request is well formed, whether or not the token
	 * existed: an attacker must not be able to tell a valid token from an
	 * invalid one by the response. The only non-200 answers are a missing
	 * `token` parameter (400, per section 2.1) and the rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_revoke( $request ) {
		// Defence in depth only. Guessing a token is infeasible (192 bits), but a
		// public endpoint that touches stored state gets the same brake as the
		// other two. The bound is generous: a hub revokes on disconnect, rarely.
		if ( ! self::within_rate_limit( 'rev', 60 ) ) {
			return self::rest_json(
				array(
					'error'             => 'invalid_request',
					'error_description' => 'Too many attempts, try later.',
				),
				429
			);
		}

		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$json   = $request->get_json_params();
			$params = is_array( $json ) ? $json : array();
		}

		// `token` must be a string: a caller can post token[]=x, and casting an
		// array raises a PHP warning and yields the literal "Array". A length cap
		// keeps an unauthenticated request from making the site hash megabytes.
		// Issued tokens are 54 characters ("abmcp_" + 48 hex); 512 is generous.
		$token = isset( $params['token'] ) && is_string( $params['token'] ) ? $params['token'] : '';
		if ( strlen( $token ) > 512 ) {
			$token = '';
		}
		if ( '' === $token ) {
			// RFC 7009 section 2.1: `token` is REQUIRED. A request without it is
			// malformed, not "a token that happens not to exist".
			return self::rest_json(
				array(
					'error'             => 'invalid_request',
					'error_description' => 'Parameter token is required.',
				),
				400
			);
		}

		// token_type_hint (section 2.1) is optional and advisory. This server
		// issues exactly one kind of token, so an unknown or wrong hint must not
		// change the outcome — RFC 7009 requires the server to keep searching.
		self::revoke_token( $token );

		$response = new WP_REST_Response( null, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Revoke one access token. Pure logic — no HTTP, so it is testable and can
	 * be called from elsewhere.
	 *
	 * @param string $token Presented plaintext token.
	 * @return bool True when a stored token was removed, false when none matched.
	 */
	public static function revoke_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			return false;
		}

		// Tokens are stored as SHA-256 hashes only (see AB_MCP_Settings::add_token),
		// so revocation works on the hash of what was presented.
		$hash  = hash( 'sha256', $token );
		$known = false;
		foreach ( AB_MCP_Settings::get_tokens() as $entry ) {
			// hash_equals for the comparison, and no early break: the loop costs
			// the same whether the match sits first or last, so its duration says
			// nothing about WHERE a token is stored.
			if ( ! empty( $entry['hash'] ) && hash_equals( (string) $entry['hash'], $hash ) ) {
				$known = true;
			}
		}

		// One residual difference is accepted knowingly: a hit writes the option,
		// a miss does not, and that is measurable. The alternative — writing on
		// every request — would turn a public endpoint into a write amplifier that
		// anyone can aim at the database with junk tokens. Guessing a token to
		// exploit the timing means guessing 192 bits; the write amplifier needs
		// nothing but a loop. The cheaper attack is the one that gets closed.
		if ( $known ) {
			AB_MCP_Settings::delete_token( $hash );
		}

		return $known;
	}

	/**
	 * The label a connection gets in the settings list, derived from the OAuth
	 * client that created it: the client's name and "OAuth", for example
	 * "ChatGPT · OAuth".
	 *
	 * The suffix names the way the connection was made, not a product. It used
	 * to read "· Claude Connect", which put Claude's name on every client that
	 * connects this way — "ChatGPT · Claude Connect" on 26.09.2026. "OAuth" is
	 * true for all of them and reads the same in every language; the label is
	 * stored as it is, it is not translated later.
	 *
	 * A connection made through the hub of AlphaBridge MCP is labelled with the
	 * name the hub registered under (HUB_CLIENT_NAMES), alone: the site owner
	 * should see at a glance that it came through the hub, and under the name
	 * the consent screen showed. A registration without a name is stored as
	 * "MCP client" (register_client()), so an empty name only reaches this
	 * helper for a client record that has none; it then reads "OAuth" alone
	 * rather than a dangling separator.
	 *
	 * @param string $client_name RFC 7591 `client_name` of the registered client.
	 * @return string
	 */
	public static function connection_label( $client_name ) {
		$client_name = trim( (string) $client_name );

		foreach ( self::HUB_CLIENT_NAMES as $hub_name ) {
			if ( 0 === strcasecmp( $client_name, $hub_name ) ) {
				return $hub_name;
			}
		}

		if ( '' === $client_name ) {
			return 'OAuth';
		}

		return $client_name . ' · OAuth';
	}

	/**
	 * JSON REST response with no-store (token responses carry the secret).
	 *
	 * @param array $data   Payload.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function rest_json( $data, $status ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/* ----------------------------------------------------- authorize/consent */

	/**
	 * Is this request the authorization endpoint's, /?ab_mcp_oauth=authorize?
	 * The one routing decision of handle_authorize(), which serves exactly
	 * these requests and ends every one of them; any other value of the
	 * parameter, an array, or no parameter is not it. The preview protection
	 * asks the same question (AB_MCP_Preview_Protection), so what it hands to
	 * the handler is exactly what the handler serves.
	 *
	 * @return bool
	 */
	public static function is_authorize_request() {
		return isset( $_GET['ab_mcp_oauth'] ) && is_string( $_GET['ab_mcp_oauth'] ) && 'authorize' === $_GET['ab_mcp_oauth']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; the consent POST is nonce-verified in handle_authorize().
	}

	/**
	 * The authorization endpoint: /?ab_mcp_oauth=authorize. GET renders the
	 * consent screen (behind wp-login), POST (nonce-checked) issues the code
	 * and redirects back to the client. Every request it serves ends here:
	 * the consent screen, the redirect to the login, the redirect back to the
	 * client and the error page each exit or wp_die(); only a request that is
	 * not the endpoint's returns. Hooked on template_redirect (boot()); while
	 * the preview protection is on, its gate calls it earlier, on
	 * parse_request, before another plugin can answer the request.
	 */
	public static function handle_authorize() {
		if ( ! self::is_authorize_request() ) {
			return;
		}
		// Every answer of this endpoint carries the mark the firewall
		// self-test looks for (firewall_verdict()): the redirect to the
		// login, the error page, the consent screen. Before anything below
		// can end the request.
		self::send_mark();
		if ( ! self::enabled() ) {
			self::error_page( __( 'Connecting from Claude is disabled on this site.', 'alphabridge-mcp' ) );
		}

		// Read the OAuth request parameters from $_REQUEST so the SAME fields are
		// seen on both legs: the initial GET (Claude sends them as query params on
		// the authorization_endpoint) and the approval POST (the consent form
		// resubmits them as hidden fields; only ab_mcp_oauth is in the action URL).
		// Every value is validated strictly against the registered client below
		// and never reaches output or a redirect unvalidated; the state-changing
		// POST branch is additionally gated by the nonce + login + capability.
		$get = wp_unslash( $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth params validated against the registered client; the mutation below is nonce-verified.

		$client_id = isset( $get['client_id'] ) ? (string) $get['client_id'] : '';

		// A client id that is a URL makes this site fetch it. Only a logged-in
		// approver may set that off, the order the MCP specification draws
		// (authenticate, then fetch): otherwise any visitor could have the site
		// request addresses of their choosing through this page.
		if ( self::is_cimd_client_id( $client_id ) ) {
			self::require_approver();
		}

		$client = self::resolve_client( $client_id );
		if ( is_wp_error( $client ) ) {
			self::error_page( $client->get_error_message() );
		}

		$redirect = isset( $get['redirect_uri'] ) ? (string) $get['redirect_uri'] : '';
		// Registered exactly AND acceptable today: an address stored before the
		// strict form (registered with 4.6.8 or earlier, or a cached metadata
		// document) does not get through.
		if ( ! in_array( $redirect, (array) $client['redirect_uris'], true ) || ! self::redirect_uri_acceptable( $redirect ) ) {
			// Unregistered target: error PAGE — never redirect to it.
			self::error_page( __( 'The redirect address is not registered for this client.', 'alphabridge-mcp' ) );
		}

		$state = isset( $get['state'] ) ? substr( (string) $get['state'], 0, 512 ) : '';

		$response_type = isset( $get['response_type'] ) ? (string) $get['response_type'] : '';
		if ( 'code' !== $response_type ) {
			self::client_error_redirect( $redirect, 'unsupported_response_type', $state );
		}

		$challenge = isset( $get['code_challenge'] ) ? (string) $get['code_challenge'] : '';
		$method    = isset( $get['code_challenge_method'] ) ? (string) $get['code_challenge_method'] : '';
		if ( '' === $challenge || 'S256' !== $method || ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $challenge ) ) {
			self::client_error_redirect( $redirect, 'invalid_request', $state );
		}

		// The audience, when named, must be this site's MCP endpoint.
		if ( isset( $get['resource'] ) && '' !== (string) $get['resource']
			&& untrailingslashit( (string) $get['resource'] ) !== self::resource() ) {
			self::client_error_redirect( $redirect, 'invalid_target', $state );
		}

		self::require_approver();

		$scopes = AB_MCP_Tool_Registry::scopes();

		// Approval POST: issue the code and send the user back to the client.
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'ab_mcp_oauth_approve' ) ) {
				self::error_page( __( 'The approval expired. Please try connecting again.', 'alphabridge-mcp' ) );
			}
			if ( isset( $_POST['ab_deny'] ) ) {
				self::client_error_redirect( $redirect, 'access_denied', $state );
			}
			// Clamped fail-closed to a known scope inside create_auth_code().
			// An absent field means the choice the page opened with: the full
			// access level. Whether the connection may write is decided by the
			// switch for write access on the site, off until an administrator
			// confirms it (AB_MCP_Site_Mode), not by the access level.
			$scope = isset( $_POST['ab_scope'] ) ? sanitize_text_field( wp_unslash( $_POST['ab_scope'] ) ) : self::default_scope( $scopes );
			$code  = self::create_auth_code( $client_id, $redirect, get_current_user_id(), $scope, $challenge );
			if ( '' === $code ) {
				self::error_page( __( 'The connection could not be started. Please try again.', 'alphabridge-mcp' ) );
			}

			// RFC 9207: identify the issuer in the authorization response so the
			// client can detect a mix-up if it talks to several servers.
			$location = $redirect . ( false === strpos( $redirect, '?' ) ? '?' : '&' )
				. 'code=' . rawurlencode( $code )
				. '&iss=' . rawurlencode( self::issuer() )
				. ( '' !== $state ? '&state=' . rawurlencode( $state ) : '' );
			wp_redirect( $location ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- target is an exact pre-registered client redirect_uri, validated above.
			exit;
		}

		self::consent_page( $client, $get, $state, $scopes );
	}

	/**
	 * Mark the answer of the authorization endpoint for the firewall
	 * self-test: the header MARK_HEADER with MARK_AUTHORIZE, sent while
	 * headers can still go out. The action carries the same line, so that
	 * a test, or code that watches what the site answers, sees that and
	 * when the mark was sent: before any body, before the request ends.
	 */
	private static function send_mark() {
		$line = self::MARK_HEADER . ': ' . self::MARK_AUTHORIZE;
		if ( ! headers_sent() ) {
			header( $line );
		}
		/**
		 * Fires when the authorization endpoint has marked its answer for
		 * the firewall self-test, before the answer itself.
		 *
		 * @param string $line The header line sent.
		 */
		do_action( 'ab_mcp_oauth_mark_sent', $line );
	}

	/**
	 * Stop unless a logged-in user who may approve connections is here: send
	 * a visitor to wp-login (and back), refuse anyone else.
	 */
	private static function require_approver() {
		if ( ! is_user_logged_in() ) {
			auth_redirect(); // Sends to wp-login and returns here afterwards.
			exit;
		}

		if ( ! current_user_can( self::approve_capability() ) ) {
			self::error_page( __( 'Your account is not allowed to approve connections on this site. Ask an administrator.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * The capability an account needs to approve a connection on the consent
	 * page. The notice that offers to connect asks the same question
	 * (AB_MCP_Connect_Notice).
	 *
	 * @return string
	 */
	public static function approve_capability() {
		/**
		 * Capability required to approve a Claude Connect authorization.
		 * Connections act as the approving user, so this defaults to admins —
		 * the same audience that can create tokens manually.
		 *
		 * @param string $capability Capability name.
		 */
		return apply_filters( 'ab_mcp_oauth_capability', 'manage_options' );
	}

	/**
	 * Redirect an OAuth protocol error back to the (already validated) client.
	 *
	 * @param string $redirect Registered redirect_uri.
	 * @param string $error    RFC 6749 error code.
	 * @param string $state    Opaque client state.
	 */
	private static function client_error_redirect( $redirect, $error, $state ) {
		$location = $redirect . ( false === strpos( $redirect, '?' ) ? '?' : '&' )
			. 'error=' . rawurlencode( $error )
			. '&iss=' . rawurlencode( self::issuer() ) // RFC 9207 issuer identification.
			. ( '' !== $state ? '&state=' . rawurlencode( $state ) : '' );
		wp_redirect( $location ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- target is an exact pre-registered client redirect_uri.
		exit;
	}

	/**
	 * Minimal, dependency-free error page (never leaks request data unescaped).
	 *
	 * @param string $message Human message.
	 */
	private static function error_page( $message ) {
		status_header( 400 );
		nocache_headers();
		self::send_frame_deny();
		wp_die( esc_html( $message ), esc_html__( 'AlphaBridge MCP', 'alphabridge-mcp' ), array( 'response' => 400 ) );
	}

	/**
	 * Refuse framing on the interactive pages. WordPress only emits frame
	 * protection on wp-admin / wp-login; the consent and error pages render on
	 * the front end, so we must send it ourselves — otherwise the consent screen
	 * could be clickjacked (UI-redressed) into an approval, since the CSRF nonce
	 * lives inside the real framed page and would pass.
	 */
	private static function send_frame_deny() {
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
	}

	/**
	 * The access level checked when the consent screen opens: the full one.
	 * Whoever connects an assistant wants it to do everything they ask; what
	 * can harm the site is held back by the switch for write access, which
	 * every site starts with off and only an administrator switches on, with
	 * a confirmed notice (AB_MCP_Site_Mode). The screen says so next to the
	 * choice. A narrower level stays a deliberate choice; without a full
	 * level among the scopes, the narrowest one.
	 *
	 * @param array $scopes Scope => sentence.
	 * @return string
	 */
	private static function default_scope( array $scopes ) {
		return isset( $scopes['full'] ) ? 'full' : 'read';
	}

	/**
	 * The choice of access level on the consent screen: one radio button per
	 * scope, narrowest first, each with its name and one sentence on what the
	 * connection may then do and what not (AB_MCP_Tool_Registry::scopes()).
	 *
	 * Posts ab_scope as the select before it did; the approval reads it the
	 * same way and clamps it fail-closed.
	 *
	 * @param array  $scopes  Scope => sentence.
	 * @param string $default The scope checked when the page opens.
	 * @return string HTML, escaped.
	 */
	private static function scope_choices_html( array $scopes, $default ) {
		$labels = AB_MCP_Tool_Registry::scope_labels();
		$html   = '<fieldset class="scopes"><legend>' . esc_html__( 'Access level', 'alphabridge-mcp' ) . '</legend>';
		foreach ( $scopes as $key => $sentence ) {
			$name  = isset( $labels[ $key ] ) ? $labels[ $key ] : (string) $key;
			$html .= '<label class="scope"><input type="radio" name="ab_scope" value="' . esc_attr( (string) $key ) . '"' . checked( (string) $key, (string) $default, false ) . '>';
			$html .= '<span><b>' . esc_html( $name ) . '</b><span class="scope-text">' . esc_html( (string) $sentence ) . '</span></span></label>';
		}
		return $html . '</fieldset>';
	}

	/**
	 * Send the consent screen and end the request.
	 *
	 * @param array  $client Registered client (name, redirect_uris).
	 * @param array  $get    Validated request parameters.
	 * @param string $state  Opaque state.
	 * @param array  $scopes scope => description.
	 */
	private static function consent_page( $client, $get, $state, $scopes ) {
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		self::send_frame_deny();
		self::render_consent( $client, $get, $state, $scopes );
		exit;
	}

	/**
	 * Echo the consent screen. Self-contained styling — no theme involved.
	 *
	 * Apart from consent_page(), which sends the headers and ends the request,
	 * so that the page itself, the access level checked when it opens
	 * included, can be rendered and looked at on its own.
	 *
	 * Above the access levels the page says that the switch for write
	 * access on the site decides whether assistants may write, whatever level
	 * is chosen, and whether it is on: the level is granted as chosen, but
	 * with write access off the connection reads only, and approving should
	 * not suggest otherwise.
	 *
	 * @param array  $client Registered client (name, redirect_uris).
	 * @param array  $get    Validated request parameters.
	 * @param string $state  Opaque state.
	 * @param array  $scopes scope => description.
	 */
	private static function render_consent( $client, $get, $state, $scopes ) {
		$user = wp_get_current_user();
		$site = get_bloginfo( 'name' );
		$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 96 ) : '';

		// The destination host of the (already exact-match-validated) redirect_uri.
		// Shown prominently so the approver can see WHERE the authorization goes —
		// the client name alone is attacker-chosen and not trustworthy. Read as
		// the browser reads it (redirect_host()), not as wp_parse_url() does.
		$dest_host = (string) self::redirect_host( (string) $get['redirect_uri'] );

		$default_scope = self::default_scope( $scopes );

		$self_url = home_url( '/?ab_mcp_oauth=authorize' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: site name */ __( 'Connect to %s', 'alphabridge-mcp' ), $site ) ); ?></title>
<style>
	body{margin:0;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;background:#f0f0f1;color:#1d2327;display:flex;min-height:100vh;align-items:center;justify-content:center}
	.card{background:#fff;border:1px solid #dcdcde;border-radius:10px;max-width:440px;width:calc(100% - 32px);padding:32px;box-shadow:0 1px 3px rgba(0,0,0,.06)}
	.icon{width:56px;height:56px;border-radius:12px;display:block;margin:0 auto 14px}
	h1{font-size:19px;margin:0 0 6px;text-align:center}
	p.sub{margin:0 0 20px;text-align:center;color:#50575e}
	.who{background:#f6f7f7;border:1px solid #e2e4e7;border-radius:6px;padding:10px 14px;margin:0 0 10px;font-size:13px;color:#3c434a}
	.dest{border:1px solid #dba617;background:#fcf9e8;border-radius:6px;padding:10px 14px;margin:0 0 16px;font-size:13px;color:#3c434a}
	.dest b{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;word-break:break-all}
	fieldset.scopes{border:0;margin:0 0 6px;padding:0;min-width:0}
	fieldset.scopes legend{font-weight:600;margin:0 0 6px;padding:0}
	label.scope{display:flex;gap:10px;align-items:flex-start;margin:0 0 8px;padding:10px 12px;border:1px solid #dcdcde;border-radius:6px;cursor:pointer}
	label.scope:has(input:checked){border-color:#2271b1;background:#f0f6fc}
	label.scope input{margin:4px 0 0;flex:none}
	label.scope b{display:block}
	label.scope span.scope-text{display:block;font-size:13px;color:#50575e}
	p.scope-hint{font-size:12px;color:#646970;margin:0 0 20px}
	.actions{display:flex;gap:10px}
	button{flex:1;padding:10px 0;border-radius:6px;font-size:15px;font-weight:600;cursor:pointer}
	.allow{background:#2271b1;border:1px solid #2271b1;color:#fff}
	.allow:hover{background:#135e96}
	.deny{background:#fff;border:1px solid #8c8f94;color:#3c434a}
	p.fine{font-size:12px;color:#646970;margin:18px 0 0;text-align:center}
</style>
</head>
<body>
<div class="card">
		<?php
		if ( $icon ) :
			?>
			<img class="icon" src="<?php echo esc_url( $icon ); ?>" alt=""><?php endif; ?>
	<h1><?php echo esc_html( sprintf( /* translators: 1: client name, 2: site name */ __( '%1$s wants to connect to %2$s', 'alphabridge-mcp' ), $client['name'], $site ) ); ?></h1>
	<p class="sub"><?php esc_html_e( 'It will act on this website through the AlphaBridge MCP connection you approve here.', 'alphabridge-mcp' ); ?></p>
	<div class="who"><?php echo esc_html( sprintf( /* translators: %s: user login */ __( 'Approving as: %s — the connection can do at most what this account can do.', 'alphabridge-mcp' ), $user->user_login ) ); ?></div>
	<div class="dest">
		<?php
		echo wp_kses(
			sprintf(
				/* translators: %s: destination host name the user is redirected to */
				__( 'On approval you are sent to <b>%s</b>. Only continue if you recognise it as the app you are connecting.', 'alphabridge-mcp' ),
				esc_html( '' === $dest_host ? __( '(unknown)', 'alphabridge-mcp' ) : $dest_host )
			),
			array( 'b' => array() )
		);
		?>
	</div>
	<?php if ( self::is_loopback_host( $dest_host ) ) : ?>
		<div class="dest"><?php esc_html_e( 'That address is on your own computer, where any program can use it, so the app\'s name proves nothing here. Only continue if you started this connection yourself just now.', 'alphabridge-mcp' ); ?></div>
	<?php endif; ?>
	<?php if ( ! empty( $client['cimd'] ) ) : ?>
		<div class="who">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: host name serving the app's metadata document */
				__( 'The app identifies itself with a document on %s; its name above comes from there.', 'alphabridge-mcp' ),
				(string) wp_parse_url( (string) $get['client_id'], PHP_URL_HOST )
			)
		);
		?>
		</div>
	<?php endif; ?>
	<div class="<?php echo esc_attr( AB_MCP_Site_Mode::is_full() ? 'who mode-full' : 'dest mode-read' ); ?>" role="note"><?php echo esc_html( AB_MCP_Site_Mode::consent_text() ); ?></div>
	<form method="post" action="<?php echo esc_url( $self_url ); ?>">
		<?php wp_nonce_field( 'ab_mcp_oauth_approve' ); ?>
		<input type="hidden" name="client_id" value="<?php echo esc_attr( (string) $get['client_id'] ); ?>">
		<input type="hidden" name="redirect_uri" value="<?php echo esc_attr( (string) $get['redirect_uri'] ); ?>">
		<input type="hidden" name="response_type" value="code">
		<input type="hidden" name="code_challenge" value="<?php echo esc_attr( (string) $get['code_challenge'] ); ?>">
		<input type="hidden" name="code_challenge_method" value="S256">
		<?php
		if ( isset( $get['resource'] ) ) :
			?>
			<input type="hidden" name="resource" value="<?php echo esc_attr( (string) $get['resource'] ); ?>"><?php endif; ?>
		<input type="hidden" name="state" value="<?php echo esc_attr( $state ); ?>">
		<?php echo self::scope_choices_html( $scopes, $default_scope ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside scope_choices_html(). ?>
		<p class="scope-hint"><?php esc_html_e( 'You can revoke this connection at any time under AlphaBridge → AI Connection.', 'alphabridge-mcp' ); ?></p>
		<div class="actions">
			<button type="submit" class="allow" name="ab_allow" value="1"><?php esc_html_e( 'Allow', 'alphabridge-mcp' ); ?></button>
			<button type="submit" class="deny" name="ab_deny" value="1"><?php esc_html_e( 'Cancel', 'alphabridge-mcp' ); ?></button>
		</div>
	</form>
	<p class="fine"><?php esc_html_e( 'Powered by AlphaBridge MCP — the connection token is stored only as a hash and never shown again.', 'alphabridge-mcp' ); ?></p>
</div>
</body>
</html>
		<?php
	}
}
