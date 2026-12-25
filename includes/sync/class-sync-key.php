<?php
/**
 * The key of a staging source (Z8, decision 4 of the plan of 01.11.2026).
 *
 * When a person confirms the role staging site (AB_MCP_Staging::save(), on
 * the page AlphaBridge → Staging or from the hub), the site gets a new
 * source id and a new Ed25519 key pair (sodium_crypto_sign_keypair();
 * WordPress brings sodium_compat where PHP lacks the extension): renew(),
 * called before the role is written. renew() reads back exactly what it
 * made; where the options did not keep it, it removes the key and says so,
 * and save() writes no role (no confirmation without the new key, no old
 * key that signs on). A site whose role is anything else keeps neither
 * (forget()). A staging site whose role was confirmed before there were
 * keys has none until a person makes it on that page (make()), which never
 * replaces a key that is there. A new key for the same role a person makes
 * there with «Renew the key» (replace()): the way where the production
 * site revoked or replaced the old one.
 *
 * WHERE. Two options of their own, without autoload:
 *  - OPTION_SOURCE: the source id, the key id, the public key, when made;
 *  - OPTION_SECRET: the private key and the key id it belongs to, read by
 *    this class only to check and to sign, never put into an answer, a
 *    report, a package, the log or a page (tests hold that). The option
 *    guard keeps both from the option tools (an ab_mcp_ name is the
 *    plugin's own, AB_MCP_Option_Guard).
 * They are written one after the other, so a key counts only where both
 * agree: the private key's key id is the public key's, and the key pair its
 * seed makes is exactly that private key with that public key
 * (sodium_crypto_sign_seed_keypair()). Anything else reads as no key
 * (current() null), signs nothing and is shown to nobody; the page offers
 * to make a new one.
 *
 * NO ERROR SHOWS THE PRIVATE KEY. A query that fails is reported by wpdb
 * with its full text (wpdb::print_error(): the PHP error log, the page with
 * show_errors, the list $EZSQL_ERROR), and the text stays in last_query,
 * func_call, last_error (a syntax error quotes it) and, with SAVEQUERIES,
 * in queries. The private key is written with wpdb's error output off and
 * every one of these traces of its query taken away (store_secret()); a
 * refusal names the options and what went wrong, never a value.
 *
 * IDS. The source id is 16 random bytes in hex. The key id is the first 32
 * hex characters of the SHA-256 of the public key, so it names that key and
 * no other. The fingerprint a person compares on both sites is the SHA-256
 * of format, source id, key id and public key, its first 32 hex characters
 * in capitals and groups of four (fingerprint()).
 *
 * WHAT ANOTHER SITE LEARNS. The route alphabridge/v1/staging-key answers the
 * public part to anyone (answer(), rest_key()), so that the production site
 * can fetch it over https before a person confirms it there; a site that is
 * not a confirmed staging site with a key answers 404 and says so. The
 * pairing code is the same public part as one string, for a person to carry
 * over by hand where the production site cannot ask (pairing_code()), and
 * where the staging site has a pair, the address of its live site at the
 * end (K5, M7); the production site reads either with read_answer() or
 * read_code(), which accept exactly what this class writes (a code without
 * that address too, as written before).
 *
 * ADDRESSES of a key and of a package are compared in the form site_form()
 * gives: as normalize_url() stores them, a host of an international domain
 * name in its xn-- form (idn_to_ascii(), UTS #46, nontransitional), where
 * PHP has intl; without it byte for byte, and a refusal names the xn-- form
 * as the way (idn_hint()).
 *
 * Base64 is PHP's (base64_encode(), base64_decode() in its strict mode), and
 * a text counts only where encoding the bytes again gives it back
 * unchanged: one spelling per key and code. The round trip, not the
 * decoder, makes it strict: PHP's decoder takes white space, a missing
 * padding and bits that encode nothing, and so does sodium_compat where
 * WordPress brings it.
 *
 * Messages are in gettext, in the language of the site, as the other
 * classes of the takeover; each names the way. Codes and machine values
 * (kinds, purposes, parameters, fields) stay as the tools name them.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-staging.php';

/**
 * Class AB_MCP_Sync_Key
 */
final class AB_MCP_Sync_Key {

	/** The public part: source id, key id, public key, when made. No autoload. */
	const OPTION_SOURCE = 'ab_mcp_sync_source';

	/** The private key and its key id. No autoload; read only here. */
	const OPTION_SECRET = 'ab_mcp_sync_secret';

	/**
	 * The option of the secret of the MACs of this site (mac()): 32 random
	 * bytes as hex with the key id they belong to, made, written and removed
	 * with the key, without autoload, written as the private key is.
	 */
	const OPTION_MAC = 'ab_mcp_sync_mac';

	/** The format of the public part, the route's answer and the pairing code. */
	const FORMAT = 'ab-sync-key/1';

	/** The REST route of the key, under AB_MCP_REST_NAMESPACE. */
	const ROUTE = '/staging-key';

	/** The code of the route where this site is, for sure, no confirmed staging site at its address (rest_key()). */
	const NOT_STAGING = 'ab_mcp_staging_key_role';

	/** Bytes of an Ed25519 public key, private key and signature. */
	const PUBLIC_BYTES    = 32;
	const SECRET_BYTES    = 64;
	const SIGNATURE_BYTES = 64;

	/** A source id and a key id: 32 hex characters in lower case. */
	const ID = '/^[0-9a-f]{32}\z/';

	/** At most this many characters in a pairing code. */
	const MAX_CODE = 2048;

	/** The fields of the pairing code, in their order; also of the answer of the route (with the fingerprint). */
	const CODE_FIELDS = array( 'format', 'site', 'source_id', 'key_id', 'public_key' );

	/** The fields of the pairing code of a staging site with a pair: the address of its live site at the end (K5, M7). */
	const CODE_FIELDS_LIVE = array( 'format', 'site', 'source_id', 'key_id', 'public_key', 'live' );

	/**
	 * The key pair a staging copy names in its report (draft()), in the
	 * memory of this one request only, until adopt() stores it; never in an
	 * option, a transient, a file or an argument (part K2a of «Einrichtung»,
	 * H5).
	 *
	 * @var array{secret:string,public:string,source:string,mac:string}|null
	 */
	private static $draft = null;

	/* ------------------------------------------------------------- make */

	/**
	 * A new source id and key pair, replacing what is there:
	 * AB_MCP_Staging::save() calls it before it writes the role staging site,
	 * make() on a confirmed staging site. Read back exactly as made; where
	 * the options did not keep it, the key is removed (no old key signs on)
	 * and the refusal says so.
	 *
	 * @param int|null $now Time; now when null.
	 * @return array|WP_Error The public part (current()).
	 */
	public static function renew( $now = null ) {
		$made = self::pair();
		return is_wp_error( $made ) ? $made : self::keep( $now );
	}

	/**
	 * A new key pair for the report of a staging copy (AB_MCP_Sync_Copy,
	 * part K2a of «Einrichtung»), held in the memory of this request only
	 * (self::$draft): nothing is written. adopt() stores exactly this pair
	 * once the live site confirmed it; a later draft() replaces it.
	 *
	 * @return array{source_id:string,key_id:string,public_key:string}|WP_Error The public part.
	 */
	public static function draft() {
		$made = self::pair();
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		return array(
			'source_id'  => self::$draft['source'],
			'key_id'     => self::key_id( self::$draft['public'] ),
			'public_key' => self::to_base64( self::$draft['public'] ),
		);
	}

	/**
	 * Store the pair of draft() whose key id the live site confirmed, as
	 * renew() stores a new one (keep(): the private key and the secret of
	 * the MACs through store_secret(), read back; where they do not read
	 * back, no key stays). Taken from memory either way; no pair of draft()
	 * with this key id: ab_mcp_sync_key_draft, nothing written.
	 *
	 * @param string $key_id The key id the confirmed report named.
	 * @return array|WP_Error The public part (current()).
	 */
	public static function adopt( $key_id ) {
		if ( null === self::$draft || self::key_id( self::$draft['public'] ) !== $key_id ) {
			self::$draft = null;
			// Only AB_MCP_Sync_Copy calls this, right after draft(): it says
			// the way itself.
			return new WP_Error( 'ab_mcp_sync_key_draft' );
		}
		return self::keep( null );
	}

	/**
	 * A new source id, key pair and secret of the MACs, made in memory
	 * (self::$draft, replacing what is there; no argument or return value
	 * carries the private key).
	 *
	 * @return true|WP_Error
	 */
	private static function pair() {
		self::$draft = null;
		try {
			$pair        = sodium_crypto_sign_keypair();
			self::$draft = array(
				'secret' => sodium_crypto_sign_secretkey( $pair ),
				'public' => sodium_crypto_sign_publickey( $pair ),
				'source' => bin2hex( random_bytes( 16 ) ),
				'mac'    => bin2hex( random_bytes( 32 ) ),
			);
			return true;
		} catch ( Throwable $e ) {
			return new WP_Error( 'ab_mcp_sync_key_failed', __( 'No key was made: PHP could not make an Ed25519 key pair or random bytes on this server. Once PHP on this server can make both (the PHP extension sodium makes key pairs), make the key on the page AlphaBridge → Staging.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * Store the pair pair() made (self::$draft, taken from memory here),
	 * replacing what is there, and read it back exactly as made (renew(),
	 * adopt()); where the options did not keep it, the key is removed (no
	 * old key signs on) and the refusal says so.
	 *
	 * @param int|null $now Time; now when null.
	 * @return array|WP_Error The public part (current()).
	 */
	private static function keep( $now ) {
		$secret      = self::$draft['secret'];
		$public      = self::$draft['public'];
		$source      = self::$draft['source'];
		$mac         = self::$draft['mac'];
		self::$draft = null;
		$key_id = self::key_id( $public );
		self::store_secret(
			self::OPTION_SECRET,
			array(
				'key_id'     => $key_id,
				'secret_key' => self::to_base64( $secret ),
			)
		);
		self::store_secret(
			self::OPTION_MAC,
			array(
				'key_id' => $key_id,
				'mac'    => $mac,
			)
		);
		update_option(
			self::OPTION_SOURCE,
			array(
				'format'     => self::FORMAT,
				'source_id'  => $source,
				'key_id'     => $key_id,
				'public_key' => self::to_base64( $public ),
				'created'    => null === $now ? time() : (int) $now,
			),
			false
		);
		// What was made, not any key that reads: its source id, and the secret
		// of the MACs made with it, which reads only for the key id stored now
		// (mac_secret()), so the key read is the one made (the private key of
		// that key id is the one of its seed, found()).
		$found = self::found();
		if ( null === $found || $found['key']['source_id'] !== $source || self::mac_secret() !== hex2bin( $mac ) ) {
			self::forget();
			return new WP_Error(
				'ab_mcp_sync_key_failed',
				/* translators: 1, 2, 3: names of the three options of the key. */
				sprintf( __( 'Nothing was saved: the new key of this staging site did not read back from the options %1$s, %2$s and %3$s (the database refused or changed the write), and the old key was removed, so this site signs nothing until a new key is stored. Once the database of this site accepts changes again, confirm the role staging site on the page AlphaBridge → Staging, or, where it is confirmed, make the key there under «Key of this staging site».', 'alphabridge-mcp' ), self::OPTION_SECRET, self::OPTION_SOURCE, self::OPTION_MAC ),
				array( 'options' => array( self::OPTION_SECRET, self::OPTION_SOURCE, self::OPTION_MAC ) )
			);
		}
		return $found['key'];
	}

	/**
	 * The key of a confirmed staging site that has none, made by a person on
	 * the page AlphaBridge → Staging. A key that is there stays: replacing it
	 * would take the confirmation of the production site away.
	 *
	 * @return array{made:bool,key:array}|WP_Error
	 */
	public static function make() {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return self::role_refusal();
		}
		$key = self::current();
		if ( null !== $key ) {
			// A key without the secret of its MACs gets one here as well.
			if ( ! self::mac_ready() ) {
				return self::mac_refusal();
			}
			return array(
				'made' => false,
				'key'  => $key,
			);
		}
		$key = self::renew();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		return array(
			'made' => true,
			'key'  => $key,
		);
	}

	/**
	 * Is it sure that this confirmed staging site has no key: a row of it is
	 * not there, read past every cache? A row that does not read, or that
	 * holds something else than a key, is no missing key. Reads only.
	 *
	 * @return bool
	 */
	public static function missing() {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() || null !== self::current() ) {
			return false;
		}
		$rows = array( AB_MCP_Sync_Order::row_read( self::OPTION_SOURCE ), AB_MCP_Sync_Order::row_read( self::OPTION_SECRET ) );
		return ! in_array( false, $rows, true ) && in_array( null, $rows, true );
	}

	/**
	 * A new key for this confirmed staging site, made by a person on the
	 * page AlphaBridge → Staging («Renew the key»): where the production
	 * site no longer accepts the old one (it was replaced or revoked there)
	 * or it may be known. The role stays as it is; the production site reads
	 * packages of this site again once a person confirmed the new key there,
	 * and packages made with the old one are no longer given out (their
	 * binding names it, AB_MCP_Sync_Export::binding()).
	 *
	 * @return array|WP_Error The new key.
	 */
	public static function replace() {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return self::role_refusal();
		}
		return self::renew();
	}

	/**
	 * Whether the key of this confirmed staging site has the secret of its
	 * MACs; where it has none (a key stored before it, or one whose secret
	 * went), one is made for it with the protected writer and read back.
	 *
	 * @return bool
	 */
	public static function mac_ready() {
		$key = self::current();
		if ( null === $key ) {
			return false;
		}
		if ( null !== self::mac_secret() ) {
			return true;
		}
		try {
			$mac = bin2hex( random_bytes( 32 ) );
		} catch ( Throwable $e ) {
			return false;
		}
		self::store_secret(
			self::OPTION_MAC,
			array(
				'key_id' => $key['key_id'],
				'mac'    => $mac,
			)
		);
		return self::mac_secret() === hex2bin( $mac );
	}

	/**
	 * @return WP_Error The secret of the MACs could not be stored.
	 */
	public static function mac_refusal() {
		return new WP_Error(
			'ab_mcp_sync_mac_failed',
			/* translators: %s: name of the option. */
			sprintf( __( 'This staging site has its key, but the secret its fetch addresses are signed with is missing and could not be stored in the option %s (the database refused or changed the write, or PHP has no random bytes). Once the database of this site accepts changes again and PHP has random bytes, call again; the key and its confirmation on the production site stay.', 'alphabridge-mcp' ), self::OPTION_MAC ),
			array( 'option' => self::OPTION_MAC )
		);
	}

	/**
	 * Remove the key: the site is no staging site any more.
	 */
	public static function forget() {
		delete_option( self::OPTION_SECRET );
		delete_option( self::OPTION_SOURCE );
		delete_option( self::OPTION_MAC );
	}

	/* ------------------------------------------------------------- read */

	/**
	 * The key of this site where both options agree, or null.
	 *
	 * @return array{source_id:string,key_id:string,public_key:string,fingerprint:string,created:int}|null
	 */
	public static function current() {
		$found = self::found();
		return null !== $found ? $found['key'] : null;
	}

	/**
	 * Sign bytes with the private key of this site, if it is the key named.
	 * The caller puts the source id and the key id of current() into the
	 * bytes first; a key that changed in between signs nothing.
	 *
	 * @param string $message Bytes.
	 * @param string $key_id  The key id the bytes name.
	 * @return string|WP_Error The detached signature (64 bytes).
	 */
	public static function sign( $message, $key_id ) {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return self::role_refusal();
		}
		$found = self::found();
		if ( null === $found ) {
			return new WP_Error( 'ab_mcp_sync_key_missing', __( 'This staging site has no usable key: make it on the page AlphaBridge → Staging under «Key of this staging site», confirm it on the production site, then call again.', 'alphabridge-mcp' ) );
		}
		if ( ! is_string( $key_id ) || ! hash_equals( $found['key']['key_id'], $key_id ) ) {
			return new WP_Error( 'ab_mcp_sync_key_changed', __( 'The key of this staging site changed while the package was signed; nothing was signed. Call again: the new key is used, and the production site needs it confirmed.', 'alphabridge-mcp' ) );
		}
		try {
			return sodium_crypto_sign_detached( (string) $message, $found['secret'] );
		} catch ( Throwable $e ) {
			return new WP_Error( 'ab_mcp_sync_key_failed', __( 'Nothing was signed: PHP could not sign with the key of this site. Once PHP on this server can sign (the PHP extension sodium does that), call again.', 'alphabridge-mcp' ) );
		}
	}

	/**
	 * A message authentication code of this confirmed staging site: HMAC
	 * SHA-256 keyed with the secret of its MACs (OPTION_MAC: random, made
	 * with the key, not derived from it), for one purpose (the context) and
	 * one message, as lower-case hex. Only this site makes and checks it (the
	 * signed addresses of its packages, AB_MCP_Sync_Export). It reads two
	 * options and computes one HMAC, never the private key, so a check that
	 * fails costs what any other answer costs. A new key, made when the role
	 * is confirmed again, comes with a new secret and makes every code before
	 * it worthless. Null on a site that is no confirmed staging site, or whose
	 * secret is missing or belongs to another key.
	 *
	 * @param string $context What the code is for: a-z, 0-9, "-" and "/".
	 * @param string $message Bytes.
	 * @return string|null 64 hex.
	 */
	public static function mac( $context, $message ) {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() || ! is_string( $context ) || 1 !== preg_match( '~^[a-z0-9/-]{1,64}\z~', $context ) ) {
			return null;
		}
		$secret = self::mac_secret();
		if ( null === $secret ) {
			return null;
		}
		return hash_hmac( 'sha256', 'ab-sync-mac/1' . "\n" . $context . "\n" . (string) $message, $secret );
	}

	/**
	 * What the route answers and the page shows: the public part of the key
	 * of a confirmed staging site and its own address, or null. The address
	 * in the form site_form() gives (an international domain name in its
	 * xn-- form where PHP has intl).
	 *
	 * @return array{format:string,site:string,source_id:string,key_id:string,public_key:string,fingerprint:string}|null
	 */
	public static function answer() {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return null;
		}
		$key  = self::current();
		$site = self::site_form( home_url() );
		if ( null === $key || '' === $site ) {
			return null;
		}
		return array(
			'format'      => self::FORMAT,
			'site'        => $site,
			'source_id'   => $key['source_id'],
			'key_id'      => $key['key_id'],
			'public_key'  => $key['public_key'],
			'fingerprint' => $key['fingerprint'],
		);
	}

	/**
	 * The pairing code: answer() without the fingerprint (it follows from the
	 * rest) as JSON, in base64; where this staging site has a pair, live at
	 * the end, the stored address of its live site in the form site_form()
	 * gives (K5, M7). Null where answer() is.
	 *
	 * @return string|null
	 */
	public static function pairing_code() {
		$answer = self::answer();
		if ( null === $answer ) {
			return null;
		}
		$fields = array_intersect_key( $answer, array_flip( self::CODE_FIELDS ) );
		$pair   = AB_MCP_Staging::record()['pair'];
		$live   = null === $pair ? '' : self::site_form( $pair['partner_url'] );
		if ( '' !== $live ) {
			$fields['live'] = $live;
		}
		$json = wp_json_encode( $fields, JSON_UNESCAPED_SLASHES );
		return is_string( $json ) ? base64_encode( $json ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a code to copy, of public data.
	}

	/* ------------------------------------------------- read another site */

	/**
	 * A pairing code a person entered: exactly what pairing_code() writes,
	 * with live or without (a code written before K5). live, where the code
	 * names it, as normalize_url() stores an address.
	 *
	 * @param mixed $code As entered; white space around it is left out.
	 * @return array{site:string,source_id:string,key_id:string,public_key:string,fingerprint:string,live?:string}|WP_Error
	 */
	public static function read_code( $code ) {
		$code = is_string( $code ) ? trim( $code ) : '';
		if ( strlen( $code ) > self::MAX_CODE ) {
			return self::code_refusal();
		}
		$json = base64_decode( $code, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the pairing code, read back in its one spelling.
		// base64_decode() gives false for a character out of base64, which
		// encodes as '' and so fails the round trip too.
		if ( base64_encode( (string) $json ) !== $code ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- the round trip.
			return self::code_refusal();
		}
		$data = json_decode( $json, true, 4 );
		$keys = is_array( $data ) ? array_keys( $data ) : array();
		if ( ( self::CODE_FIELDS !== $keys && self::CODE_FIELDS_LIVE !== $keys ) || wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) !== $json ) {
			return self::code_refusal();
		}
		$offer = self::offer( $data );
		if ( null === $offer ) {
			return self::code_refusal();
		}
		if ( self::CODE_FIELDS === $keys ) {
			return $offer;
		}
		// normalize_url() gives '' for anything that is no text.
		if ( '' === $data['live'] || AB_MCP_Staging::normalize_url( $data['live'] ) !== $data['live'] ) {
			return self::code_refusal();
		}
		$offer['live'] = $data['live'];
		return $offer;
	}

	/**
	 * The body of the route's answer, as the production site fetched it:
	 * the fields of answer(), each as answer() writes it, the fingerprint
	 * the one of the key.
	 *
	 * @param string $body Body.
	 * @return array{site:string,source_id:string,key_id:string,public_key:string,fingerprint:string}|WP_Error
	 */
	public static function read_answer( $body ) {
		$data   = json_decode( (string) $body, true, 4 );
		$fields = array_merge( self::CODE_FIELDS, array( 'fingerprint' ) );
		sort( $fields );
		$keys = is_array( $data ) ? array_keys( $data ) : array();
		sort( $keys );
		if ( $fields !== $keys ) {
			return self::answer_refusal();
		}
		$offer = self::offer( $data );
		if ( null === $offer || ! is_string( $data['fingerprint'] ) || ! hash_equals( $offer['fingerprint'], $data['fingerprint'] ) ) {
			return self::answer_refusal();
		}
		return $offer;
	}

	/**
	 * The public part of a key as a record holds it, checked: a source id
	 * and a key id of 32 hex, a public key of 32 bytes in its one base64
	 * spelling, the key id the one of that key. With the fingerprint.
	 *
	 * @param mixed $raw Record.
	 * @return array{source_id:string,key_id:string,public_key:string,fingerprint:string}|null
	 */
	public static function key_record( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['source_id'], $raw['key_id'], $raw['public_key'] ) ) {
			return null;
		}
		if ( ! is_string( $raw['source_id'] ) || 1 !== preg_match( self::ID, $raw['source_id'] ) || ! is_string( $raw['key_id'] ) ) {
			return null;
		}
		$public = self::from_base64( $raw['public_key'], self::PUBLIC_BYTES );
		if ( null === $public || ! hash_equals( self::key_id( $public ), $raw['key_id'] ) ) {
			return null;
		}
		return array(
			'source_id'   => $raw['source_id'],
			'key_id'      => $raw['key_id'],
			'public_key'  => $raw['public_key'],
			'fingerprint' => self::fingerprint( $raw['source_id'], $raw['key_id'], $raw['public_key'] ),
		);
	}

	/* ------------------------------------------------------------- ids */

	/**
	 * @param string $public Public key, raw.
	 * @return string The key id: the first 32 hex of its SHA-256.
	 */
	public static function key_id( $public ) {
		return substr( hash( 'sha256', (string) $public ), 0, 32 );
	}

	/**
	 * The fingerprint a person compares: SHA-256 of format, source id, key
	 * id and public key, one per line; the first 32 hex in capitals, in
	 * groups of four.
	 *
	 * @param string $source_id  Source id.
	 * @param string $key_id     Key id.
	 * @param string $public_key Public key, base64.
	 * @return string
	 */
	public static function fingerprint( $source_id, $key_id, $public_key ) {
		$hex = strtoupper( substr( hash( 'sha256', self::FORMAT . "\n" . $source_id . "\n" . $key_id . "\n" . $public_key ), 0, 32 ) );
		return implode( ' ', str_split( $hex, 4 ) );
	}

	/**
	 * An address as anchor and manifest compare it: as normalize_url()
	 * stores it (scheme, host in lower case, the port unless the scheme's,
	 * the path), with a host of an international domain name in its xn--
	 * form (idn_to_ascii(), UTS #46 nontransitional, as browsers resolve it)
	 * where PHP has intl. Without intl such a host stays as it is, its ASCII
	 * letters in lower case, and is compared byte for byte. '' for no address,
	 * or a host idn_to_ascii() does not take.
	 *
	 * The host of such an address is read from its text, as
	 * AB_MCP_Outbound::get_bound() reads an authority, not through
	 * parse_url(): that turns every byte the C library counts as a control
	 * character into "_", and macOS's counts 0x80 to 0x9F and 0xAD as such in
	 * the locale C.UTF-8 PHP sets for LC_CTYPE (since PHP 8.1.2), so there
	 * «straße» or «BÜCHER» would come out as another host (glibc keeps them).
	 *
	 * @param mixed               $url Address.
	 * @param callable|false|null $idn idn_to_ascii() or a stand-in; false for
	 *                                 a PHP without intl; null: as PHP has it.
	 * @return string
	 */
	public static function site_form( $url, $idn = null ) {
		$stored = AB_MCP_Staging::normalize_url( $url );
		if ( '' === $stored || ! preg_match( '~^(https?)://([^/?#:@\[\]]+)(:[0-9]+)?(/[^?#]*)?\z~i', trim( (string) $url ), $m ) || ! preg_match( '/[\x80-\xff]/', $m[2] ) ) {
			return $stored;
		}
		$idn  = self::idn( $idn );
		$host = $m[2];
		if ( false !== $idn ) {
			$host = call_user_func( $idn, $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );
			if ( ! is_string( $host ) || '' === $host ) {
				return '';
			}
		}
		// The ASCII letters in lower case, the other bytes as they are
		// (strtolower() follows the locale on PHP 8.0 and 8.1). Port and path
		// as normalize_url() writes them, after a host it reads as it is.
		$host   = strtr( $host, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
		$scheme = strtolower( $m[1] );
		$rest   = substr( AB_MCP_Staging::normalize_url( $scheme . '://host.invalid' . ( isset( $m[3] ) ? $m[3] : '' ) . ( isset( $m[4] ) ? $m[4] : '' ) ), strlen( $scheme . '://host.invalid' ) );
		return $scheme . '://' . $host . $rest;
	}

	/**
	 * The way for two addresses that differ where a host is an international
	 * domain name this server did not read: without PHP's intl, or a name
	 * idn_to_ascii() does not take (also one parse_url() changed when
	 * normalize_url() stored it). Both sites in the xn-- form, naming it where
	 * one of the two is in it.
	 *
	 * @param string              $a   Address.
	 * @param string              $b   Address.
	 * @param callable|false|null $idn See site_form().
	 * @return string A sentence that starts with a space, or ''.
	 */
	public static function idn_hint( $a, $b, $idn = null ) {
		if ( ! preg_match( '/[\x80-\xff]/', (string) $a . (string) $b ) ) {
			return '';
		}
		$read = false !== self::idn( $idn );
		if ( $read && '' !== self::site_form( $a, $idn ) && '' !== self::site_form( $b, $idn ) ) {
			return '';
		}
		$known = preg_match( '#^https?://([a-z0-9-]+\.)*xn--#', (string) $a ) ? (string) $a : ( preg_match( '#^https?://([a-z0-9-]+\.)*xn--#', (string) $b ) ? (string) $b : '' );
		if ( '' !== $known ) {
			return ' ' . ( $read
				/* translators: %s: the address in its xn-- form. */
				? sprintf( __( 'This server cannot read the international domain name as it is stored: store the address on both sites in its xn-- form (Punycode), here %s.', 'alphabridge-mcp' ), $known )
				/* translators: %s: the address in its xn-- form. */
				: sprintf( __( 'This server cannot compare international domain names (PHP has no intl): store the address on both sites in its xn-- form (Punycode), here %s.', 'alphabridge-mcp' ), $known ) );
		}
		return ' ' . ( $read
			? __( 'This server cannot read the international domain name as it is stored: store the address on both sites in its xn-- form (Punycode).', 'alphabridge-mcp' )
			: __( 'This server cannot compare international domain names (PHP has no intl): store the address on both sites in its xn-- form (Punycode).', 'alphabridge-mcp' ) );
	}

	/**
	 * @param string $raw Bytes.
	 * @return string Base64 with padding.
	 */
	public static function to_base64( $raw ) {
		return base64_encode( (string) $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- keys and signatures as text.
	}

	/**
	 * Base64 back to bytes, only in its one spelling and length.
	 *
	 * @param mixed $text  Base64.
	 * @param int   $bytes How many bytes it must hold.
	 * @return string|null
	 */
	public static function from_base64( $text, $bytes ) {
		if ( ! is_string( $text ) ) {
			return null;
		}
		$raw = base64_decode( $text, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- read back in its one spelling.
		if ( strlen( (string) $raw ) !== (int) $bytes || self::to_base64( $raw ) !== $text ) {
			return null;
		}
		return $raw;
	}

	/* ------------------------------------------------------- REST route */

	/**
	 * GET alphabridge/v1/staging-key: the public part of the key, to anyone;
	 * 404 on a site that is not a confirmed staging site with a key. Nothing
	 * is written, nothing counted; not to be stored on the way.
	 *
	 * The code of that 404 is NOT_STAGING only where it is certain that no
	 * role staging site is confirmed at this address, so that the live site
	 * can tell a copy that was made again from one that does not answer
	 * (AB_MCP_Sync_Anchor::key_there()): the row of the settings was read
	 * past every cache, as settings or as none (AB_MCP_Sync_Anchor::stand()),
	 * and holds no such role, as the settings of this request do not; and the
	 * table is the one of this very site (AB_MCP_Sync_Copy::own()), so that
	 * saving the role here changes no other site. Beside it in the data
	 * stands site, the address of this site as in the answer with a key: where
	 * a copy in a folder is gone, the site above it answers in its place. A
	 * key that is missing and every row that does not read keep the code of
	 * before. To anyone it says no more than that; the words are the same.
	 *
	 * @param WP_REST_Request $request Request (unused).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_key( $request ) {
		unset( $request );
		$answer = self::answer();
		if ( null === $answer ) {
			$stand = AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() && class_exists( 'AB_MCP_Sync_Copy' ) && '' !== AB_MCP_Sync_Copy::own() ? AB_MCP_Sync_Anchor::stand( true ) : false;
			$role  = false === $stand ? null : AB_MCP_Staging::record( $stand['record'] ?? array() )['role'];
			$sure  = false !== $stand && ( null === $role || AB_MCP_Staging::ROLE_STAGING !== $role['value'] );
			$data  = array( 'status' => 404 ) + ( $sure ? array( 'site' => self::site_form( home_url() ) ) : array() );
			return new WP_Error( $sure ? self::NOT_STAGING : 'ab_mcp_staging_key_none', __( 'This site has no key of a staging site to give: it is not confirmed as the staging site, or its key is not made yet. On this site, confirm the role staging site and make its key on the page AlphaBridge → Staging; or use the address of the staging site.', 'alphabridge-mcp' ), $data );
		}
		$response = new WP_REST_Response( $answer );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/* ---------------------------------------------------------- private */

	/**
	 * The secret of the MACs, where OPTION_MAC holds it for the key id of the
	 * key stored now (OPTION_SOURCE, read without the private key).
	 *
	 * @return string|null 32 bytes.
	 */
	private static function mac_secret() {
		$raw    = get_option( self::OPTION_MAC, null );
		$source = get_option( self::OPTION_SOURCE, null );
		if ( ! is_array( $raw ) || ! isset( $raw['key_id'], $raw['mac'] ) || ! is_string( $raw['mac'] ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $raw['mac'] ) ) {
			return null;
		}
		if ( ! is_array( $source ) || ! isset( $source['key_id'] ) || $raw['key_id'] !== $source['key_id'] ) {
			return null;
		}
		return (string) hex2bin( $raw['mac'] );
	}

	/**
	 * Write a secret of the key (the private key, the secret of the MACs) so
	 * that no report of a database error carries it. While update_option() writes it, wpdb neither logs nor shows an
	 * error (suppress_errors(), hide_errors()); afterwards both are as they
	 * were, and what wpdb keeps of that query is taken away: last_query,
	 * func_call and last_error (a syntax error quotes the query), the
	 * entries print_error() added to $EZSQL_ERROR, which it fills even with
	 * errors suppressed, and those log_query() added to queries under
	 * SAVEQUERIES. A database layer without wpdb's switches (a drop-in that
	 * does not extend wpdb) is written to as it is.
	 *
	 * Also the secret and the receipt of the staging copy
	 * (AB_MCP_Sync_Copy, part K1a of «Einrichtung»), never another way.
	 *
	 * @param string $option OPTION_SECRET, OPTION_MAC, or the secret or the receipt of AB_MCP_Sync_Copy.
	 * @param array  $value  What it holds.
	 */
	public static function store_secret( $option, array $value ) {
		global $wpdb;
		$db      = is_object( $wpdb ) && method_exists( $wpdb, 'suppress_errors' ) && method_exists( $wpdb, 'hide_errors' ) && method_exists( $wpdb, 'show_errors' ) ? $wpdb : null;
		$errors  = isset( $GLOBALS['EZSQL_ERROR'] ) && is_array( $GLOBALS['EZSQL_ERROR'] ) ? count( $GLOBALS['EZSQL_ERROR'] ) : 0;
		$logged  = null !== $db && isset( $db->queries ) && is_array( $db->queries ) ? count( $db->queries ) : 0;
		$quiet   = null !== $db ? $db->suppress_errors( true ) : false;
		$visible = null !== $db ? $db->hide_errors() : false;
		try {
			update_option( $option, $value, false );
		} finally {
			if ( null !== $db ) {
				$db->suppress_errors( $quiet );
				$db->show_errors( $visible );
				$db->last_query = null;
				$db->func_call  = null;
				$db->last_error = '';
				if ( isset( $db->queries ) && is_array( $db->queries ) ) {
					array_splice( $db->queries, $logged );
				}
			}
			if ( isset( $GLOBALS['EZSQL_ERROR'] ) && is_array( $GLOBALS['EZSQL_ERROR'] ) ) {
				array_splice( $GLOBALS['EZSQL_ERROR'], $errors );
			}
		}
	}

	/**
	 * The key of this site with its private key, read once, where both
	 * options agree; else null.
	 *
	 * @return array{key:array,secret:string}|null
	 */
	private static function found() {
		$source = get_option( self::OPTION_SOURCE, null );
		if ( ! is_array( $source ) || ! isset( $source['format'] ) || self::FORMAT !== $source['format'] ) {
			return null;
		}
		$key = self::key_record( $source );
		if ( null === $key ) {
			return null;
		}
		$secret = self::secret( $key['key_id'], $key['public_key'] );
		if ( null === $secret ) {
			return null;
		}
		$key['created'] = isset( $source['created'] ) && is_int( $source['created'] ) ? $source['created'] : 0;
		return array(
			'key'    => $key,
			'secret' => $secret,
		);
	}

	/**
	 * The private key of the key named, where the option holds it for that
	 * key id and its seed makes exactly it and that public key.
	 *
	 * @param string $key_id     Key id.
	 * @param string $public_key Public key, base64.
	 * @return string|null Raw private key.
	 */
	private static function secret( $key_id, $public_key ) {
		$raw = get_option( self::OPTION_SECRET, null );
		if ( ! is_array( $raw ) || ! isset( $raw['key_id'], $raw['secret_key'] ) || ! is_string( $raw['key_id'] ) || ! hash_equals( (string) $key_id, $raw['key_id'] ) ) {
			return null;
		}
		// The key pair its seed makes must be this private key with this
		// public key: a private key carries its public key in its second half,
		// which a changed seed would not change. A private key that is no
		// base64 of 64 bytes gives a seed sodium refuses with an exception.
		$secret = (string) self::from_base64( $raw['secret_key'], self::SECRET_BYTES );
		try {
			$pair = sodium_crypto_sign_seed_keypair( substr( $secret, 0, 32 ) );
		} catch ( Throwable $e ) {
			return null;
		}
		if ( ! hash_equals( sodium_crypto_sign_secretkey( $pair ), $secret ) ) {
			return null;
		}
		return hash_equals( (string) self::from_base64( $public_key, self::PUBLIC_BYTES ), sodium_crypto_sign_publickey( $pair ) ) ? $secret : null;
	}

	/**
	 * @param callable|false|null $idn See site_form().
	 * @return callable|false idn_to_ascii() where PHP has intl, else false.
	 */
	private static function idn( $idn ) {
		if ( null === $idn ) {
			return function_exists( 'idn_to_ascii' ) ? 'idn_to_ascii' : false;
		}
		return is_callable( $idn ) ? $idn : false;
	}

	/**
	 * What a pairing code or an answer of the route offers: the format, the
	 * address of the staging site as normalize_url() stores it, the key.
	 *
	 * @param array $data Decoded fields.
	 * @return array{site:string,source_id:string,key_id:string,public_key:string,fingerprint:string}|null
	 */
	private static function offer( array $data ) {
		// Both callers took exactly the fields; normalize_url() gives '' for
		// anything that is no text.
		if ( self::FORMAT !== $data['format'] ) {
			return null;
		}
		if ( '' === $data['site'] || AB_MCP_Staging::normalize_url( $data['site'] ) !== $data['site'] ) {
			return null;
		}
		$key = self::key_record( $data );
		if ( null === $key ) {
			return null;
		}
		return array_merge( array( 'site' => $data['site'] ), $key );
	}

	/**
	 * @return WP_Error This site is no confirmed staging site.
	 */
	private static function role_refusal() {
		return new WP_Error( 'ab_mcp_sync_key_role', __( 'Only a confirmed staging site has a key: confirm the role staging site on the page AlphaBridge → Staging of this site first.', 'alphabridge-mcp' ) );
	}

	/**
	 * @return WP_Error The pairing code does not read.
	 */
	private static function code_refusal() {
		return new WP_Error( 'ab_mcp_sync_key_code', __( 'The pairing code does not read as the code of a staging site. Copy it again in full from the page AlphaBridge → Staging of the staging site (under «Key of this staging site») and enter it again.', 'alphabridge-mcp' ) );
	}

	/**
	 * @return WP_Error The answer of the route does not read.
	 */
	private static function answer_refusal() {
		return new WP_Error( 'ab_mcp_sync_key_answer', __( 'The staging site answered, but not with a key this site can read. Update AlphaBridge MCP on the staging site to the version of this site, or enter its pairing code from its page AlphaBridge → Staging instead.', 'alphabridge-mcp' ) );
	}
}
