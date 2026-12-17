<?php
/**
 * The staging copy of «Einrichtung» on the live site (part K1a): one click
 * «Make a staging copy» confirms this site as the production site where its
 * role is open and stores a secret of 32 bytes for TTL (prepare()); a copy of
 * this site's database, running at another address, reports to this site
 * once with that secret (serve(): the route alphabridge/v1/staging-copy on
 * rest_pre_dispatch, no route of WordPress), and its pair and key are then
 * confirmed here without a second click (Thomas 16.12.2026 15:54:39).
 *
 * The rule before every other: this site takes no package of a key that
 * nothing confirmed which went out from an administrator of this site. The
 * secret is made only by prepare(), which only the handler of the page calls
 * (manage_options, a POST, its own nonce, no token); no tool, no route and no
 * token of the hub makes one or confirms a key.
 *
 * The report. GET <live>/?rest_route=/alphabridge/v1/staging-copy with no
 * other parameter, everything in the one header HEADER: base64 of JSON with
 * exactly FIELDS in that order, read only in its one spelling (as
 * AB_MCP_Sync_Key::read_code()). to is this site, from the copy (https), both
 * as AB_MCP_Sync_Key::site_form() writes them; source_id, key_id and
 * public_key the key of the copy (key_id that of the public key); tag the
 * HMAC-SHA256 with the 32 bytes as key over «ab-copy/1|tag|<to>», mac the
 * same over «ab-copy/1|claim|» and the other fields in their order, each
 * joined by «|» (no field can hold one). The answer carries result, claim
 * (SHA-256 of the header as sent) and mac over «ab-copy/1|answer|ok|<claim>»;
 * for used, mac is the proof kept in the receipt, over
 * «ab-copy/1|answer|used|<to>». Every comparison with hash_equals(). Neither
 * the secret nor an HMAC stands in an address.
 *
 * Who answers. Only the site whose own() (the row home of its own options
 * table, past every cache, WP_HOME and filter) is the origin stored with the
 * secret and is to, with the role production, read past every cache
 * (AB_MCP_Sync_Order::row_read(); not readable is silence). A copy that
 * inherited secret and role has another row home and never answers as the
 * live site; a table two addresses share has one row home, so no report is
 * taken over it. Multisite: silence, and prepare() refuses.
 *
 * Under the lock OPTION_LOCK (AB_MCP_Sync_Order::lock(); held: silence) the
 * receipt is read first (A2): there with this tag and the same header → the
 * stored answer, byte for byte; with this tag and another header → used; not
 * readable → silence. Only no receipt of this tag and a readable, valid
 * secret lead on: couple() writes the pair and the anchor (part K1b) and the
 * receipt in its place, read back; then the secret goes through
 * delete_option() and must read back as no row (N3). Where it does not, the
 * answer is still ok, and the next report, state() and the end of the time
 * remove it again (tidy()). Everything else, and every failure on the way:
 * the request goes on to WordPress, which answers as for a route it does not
 * know (rest_no_route), word for word.
 *
 * The secret and the receipt are written only through
 * AB_MCP_Sync_Key::store_secret() (no query, error or log of wpdb keeps
 * them), without autoload; the mark in the settings (MARK: the origin as hex
 * and the end) carries no secret, so a copy knows itself without a query per
 * request (part K2). Origin and secret are hex, so a search and replace of
 * the address over a clone leaves them as they are.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Copy
 */
final class AB_MCP_Sync_Copy {

	/** The route of the report, under the namespace of the plugin. */
	const ROUTE = '/staging-copy';

	/** The header of the report. */
	const HEADER = 'X-AlphaBridge-Copy';

	/** The format of the report, and the start of every HMAC. */
	const FORMAT = 'ab-copy/1';

	/** The fields of the report, in this order. */
	const FIELDS = array( 'format', 'to', 'from', 'source_id', 'key_id', 'public_key', 'tag', 'mac' );

	/** The secret while this site waits: secret, origin (hex), user_id, at, until. */
	const OPTION_SECRET = 'ab_mcp_sync_copy';

	/** The receipt of the report taken: tag, claim, answer, used, from, until. */
	const OPTION_DONE = 'ab_mcp_sync_copy_done';

	/** The lock of every writer of role, pair, anchor and secret (H4). */
	const OPTION_LOCK = 'ab_mcp_sync_copy_lock';

	/** The key of the mark in AB_MCP_Settings: origin (hex) and until. */
	const MARK = 'staging_copy';

	/** How long a prepared copy may report: 24 hours by the clock, never extended. */
	const TTL = 86400;

	/** Seconds of the lock. */
	const LOCK_TTL = 30;

	/** The longest header read. */
	const MAX_HEADER = 4096;

	/** An HMAC, a tag and a claim: 64 hex. */
	const HEX64 = '/^[0-9a-f]{64}\z/';

	/* ------------------------------------------------------------ prepare */

	/**
	 * Prepare a staging copy (the handler of the page only): confirm this site
	 * as the production site where its role is open, then the mark and the
	 * secret for TTL, each read back; a receipt of an earlier copy goes first.
	 * A pair that stands stays until a copy reports. Refused with nothing
	 * written: a token or no manage_options (person); multisite or an address
	 * own() does not read (same_db); a confirmed staging site (staging: the
	 * role is never changed, else its key goes); the lock held or a write that
	 * does not read back (store); a refusal of AB_MCP_Staging::save() as it
	 * comes.
	 *
	 * @param int $user_id Who prepares.
	 * @return array{until:int}|WP_Error
	 */
	public static function prepare( $user_id ) {
		$user_id = (int) $user_id;
		if ( '' !== AB_MCP_Auth::current_token_hash() || $user_id < 1 || ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_person' );
		}
		if ( is_multisite() || '' === self::own() ) {
			return new WP_Error( 'ab_mcp_sync_copy_same_db' );
		}
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		try {
			return self::prepare_locked( $user_id );
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
	}

	/**
	 * prepare() under the lock: the state read again, past every cache.
	 *
	 * @param int $user_id Who prepares.
	 * @return array{until:int}|WP_Error
	 */
	private static function prepare_locked( $user_id ) {
		$role = self::role();
		if ( null === $role ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			return new WP_Error( 'ab_mcp_sync_copy_staging' );
		}
		if ( AB_MCP_Staging::ROLE_PRODUCTION !== $role ) {
			// This call holds OPTION_LOCK, which save() takes: its body (A4).
			$saved = AB_MCP_Staging::save_locked( AB_MCP_Staging::ROLE_PRODUCTION, '', null, $user_id, AB_MCP_Staging::SOURCE_FORM );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( AB_MCP_Staging::ROLE_PRODUCTION !== self::role() ) {
				return new WP_Error( 'ab_mcp_sync_copy_store' );
			}
		}
		$own = self::own();
		if ( '' === $own ) {
			return new WP_Error( 'ab_mcp_sync_copy_same_db' );
		}
		try {
			$secret = bin2hex( random_bytes( 32 ) );
		} catch ( Throwable $e ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		$origin = bin2hex( $own );
		$until  = time() + self::TTL;
		// This site waits for a new copy now: the receipt of an earlier one
		// goes first (the place shows waiting, M3).
		if ( ! self::drop( self::OPTION_DONE ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		AB_MCP_Settings::set(
			self::MARK,
			array(
				'origin' => $origin,
				'until'  => $until,
			)
		);
		$mark = self::mark();
		if ( ! is_array( $mark ) || $origin !== $mark['origin'] || $until !== $mark['until'] ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		AB_MCP_Sync_Key::store_secret(
			self::OPTION_SECRET,
			array(
				'secret'  => $secret,
				'origin'  => $origin,
				'user_id' => $user_id,
				'at'      => time(),
				'until'   => $until,
			)
		);
		$back = self::prep();
		if ( ! is_array( $back ) || ! hash_equals( $secret, $back['secret'] ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		return array( 'until' => $until );
	}

	/**
	 * The outcome of prepare() for the page: its sentence, in the language of
	 * the site; a refusal of save() as it comes.
	 *
	 * @param array|WP_Error $result What prepare() gave.
	 * @return string|WP_Error
	 */
	public static function outcome( $result ) {
		if ( ! is_wp_error( $result ) ) {
			/* translators: %s: date and time. */
			return sprintf( __( 'Ready until %s: make the staging copy now, with the staging function of your host or a staging plugin. The copy connects to this site by itself when it first runs at its new address.', 'alphabridge-mcp' ), wp_date( 'Y-m-d H:i', (int) $result['until'] ) );
		}
		$code = (string) $result->get_error_code();
		$text = self::said( $code );
		return '' === $text ? $result : new WP_Error( $code, $text );
	}

	/**
	 * The sentence of a refusal of prepare(), '' for one it does not make.
	 *
	 * @param string $code The code.
	 * @return string
	 */
	private static function said( $code ) {
		if ( 'ab_mcp_sync_copy_person' === $code ) {
			return __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' );
		}
		if ( 'ab_mcp_sync_copy_same_db' === $code ) {
			return __( 'This address uses the database of the live site, or its address is set outside the database, so it does not connect by itself. Connect it with the pairing code under Other ways.', 'alphabridge-mcp' );
		}
		if ( 'ab_mcp_sync_copy_staging' === $code ) {
			$pair = AB_MCP_Staging::record()['pair'];
			return null !== $pair
				/* translators: %s: address of the live site. */
				? sprintf( __( 'This site is already the staging copy of %s; prepare a copy on the live site.', 'alphabridge-mcp' ), $pair['partner_url'] )
				: __( 'This site is already a staging copy; prepare a copy on the live site.', 'alphabridge-mcp' );
		}
		if ( 'ab_mcp_sync_copy_store' === $code ) {
			return __( 'Nothing was prepared: another change is being saved, or the database refused the write. Try again in a moment; if it keeps failing, ask the host to check that the database accepts writes to the options of this site.', 'alphabridge-mcp' );
		}
		return '';
	}

	/* -------------------------------------------------------------- state */

	/**
	 * Where the copy stands, for the place of the button (part K4), in the
	 * order of M3: connected (a receipt; address: the copy), waiting (a secret;
	 * until), expired (something past its end, removed by this call), none;
	 * unread where a row does not read. Under the lock, where it is free, it
	 * first removes a secret beside a receipt (A2) and what is past its end.
	 *
	 * @return array{state:string,until:int,address:string}
	 */
	public static function state() {
		$past = false;
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null !== $lock ) {
			try {
				$past = self::tidy();
			} finally {
				AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
			}
		}
		$done = self::receipt();
		$prep = self::prep();
		if ( false === $done || false === $prep ) {
			return self::lage( 'unread' );
		}
		if ( is_array( $done ) ) {
			return self::lage( 'connected', $done['until'], $done['from'] );
		}
		if ( is_array( $prep ) ) {
			return self::lage( $prep['until'] < time() ? 'expired' : 'waiting', $prep['until'] );
		}
		return self::lage( $past ? 'expired' : 'none' );
	}

	/**
	 * @param string $state   The state.
	 * @param int    $until   Its end, 0 for none.
	 * @param string $address The address of the copy, '' for none.
	 * @return array{state:string,until:int,address:string}
	 */
	private static function lage( $state, $until = 0, $address = '' ) {
		return array(
			'state'   => $state,
			'until'   => (int) $until,
			'address' => (string) $address,
		);
	}

	/**
	 * Under the lock: a secret beside a receipt goes again (A2, N3); a secret
	 * and a receipt past their end go, and the mark of this site with them
	 * (the mark of a copy stays, part K2). A row that does not read stays.
	 *
	 * @return bool Whether something past its end was there.
	 */
	private static function tidy() {
		$now  = time();
		$done = self::receipt();
		$prep = self::prep();
		$past = false;
		if ( is_array( $done ) && $done['until'] < $now ) {
			$past = true;
			self::drop( self::OPTION_DONE );
		}
		if ( is_array( $prep ) && ( $prep['until'] < $now || is_array( $done ) ) ) {
			$past = $past || $prep['until'] < $now;
			self::drop( self::OPTION_SECRET );
		}
		$mark = self::mark();
		if ( is_array( $mark ) && $mark['until'] < $now && bin2hex( self::own() ) === $mark['origin'] ) {
			AB_MCP_Settings::set( self::MARK, null );
		}
		return $past;
	}

	/* -------------------------------------------------------------- route */

	/**
	 * The route of the report, on rest_pre_dispatch.
	 *
	 * @param mixed           $result  What another filter chose, or null.
	 * @param WP_REST_Server  $server  Server (unused).
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function serve( $result, $server, $request ) {
		unset( $server );
		// Like WordPress, which serves whatever is not empty here.
		if ( ! empty( $result ) || ! $request instanceof WP_REST_Request || '/' . AB_MCP_REST_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $result;
		}
		$answer = self::answer( $request );
		return null === $answer ? $result : $answer;
	}

	/**
	 * The answer to a report that is exactly right; null for every other.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|null
	 */
	private static function answer( WP_REST_Request $request ) {
		if ( 'GET' !== $request->get_method() || '' !== (string) $request->get_body() || is_multisite() ) {
			return null;
		}
		$query = $request->get_query_params();
		unset( $query['rest_route'] );
		$header = $request->get_header( self::HEADER );
		$claim  = array() === $query ? self::claim( $header ) : null;
		$own    = null === $claim ? '' : self::own();
		if ( '' === $own || $own !== $claim['to'] || $own === $claim['from'] ) {
			return null;
		}
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return null;
		}
		try {
			return self::answer_locked( $claim, hash( 'sha256', (string) $header ) );
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
	}

	/**
	 * answer() under the lock: the receipt first (A2), then the secret, each
	 * read again past every cache.
	 *
	 * @param array  $claim The report, read (claim()).
	 * @param string $sum   SHA-256 of the header as sent.
	 * @return WP_REST_Response|null
	 */
	private static function answer_locked( array $claim, $sum ) {
		$done = self::receipt();
		if ( false === $done ) {
			return null;
		}
		if ( is_array( $done ) && $done['until'] >= time() && hash_equals( $done['tag'], $claim['tag'] ) ) {
			self::tidy();
			// A report that broke off after its receipt: (d) and (e) now (A3).
			AB_MCP_Sync_Anchor::settle();
			return self::respond(
				hash_equals( $done['claim'], $sum )
					? (array) json_decode( $done['answer'], true )
					: array(
						'result' => 'used',
						'claim'  => $sum,
						'mac'    => $done['used'],
					)
			);
		}
		if ( self::tidy() ) {
			return null;
		}
		$prep = self::prep();
		$own  = self::own();
		if ( ! is_array( $prep ) || '' === $own || $own !== $claim['to'] || bin2hex( $own ) !== $prep['origin'] || AB_MCP_Staging::ROLE_PRODUCTION !== self::role() ) {
			return null;
		}
		$key   = (string) hex2bin( $prep['secret'] );
		$parts = array( 'claim' );
		foreach ( array_slice( self::FIELDS, 0, -1 ) as $field ) {
			$parts[] = $claim[ $field ];
		}
		if ( ! hash_equals( self::mac( $key, array( 'tag', $claim['to'] ) ), $claim['tag'] ) || ! hash_equals( self::mac( $key, $parts ), $claim['mac'] ) ) {
			return null;
		}
		// The pair the copy names must be one save() stores.
		if ( array() !== AB_MCP_Staging::validate( AB_MCP_Staging::ROLE_PRODUCTION, $claim['from'], null, AB_MCP_Staging::SOURCE_FORM )['problems'] ) {
			return null;
		}
		$answer  = (string) wp_json_encode(
			array(
				'result' => 'ok',
				'claim'  => $sum,
				'mac'    => self::mac( $key, array( 'answer', 'ok', $sum ) ),
			)
		);
		$receipt = array(
			'tag'    => $claim['tag'],
			'claim'  => $sum,
			'answer' => $answer,
			'used'   => self::mac( $key, array( 'answer', 'used', $claim['to'] ) ),
			'from'   => $claim['from'],
			'until'  => $prep['until'],
		);
		$write   = static function () use ( $receipt ) {
			return self::put_receipt( $receipt );
		};
		if ( ! self::couple( $claim, $prep, $write ) ) {
			return null;
		}
		// Gone only where it reads back as no row; else ok all the same, and
		// tidy() removes it again (A2, N3).
		self::drop( self::OPTION_SECRET );
		return self::respond( (array) json_decode( $answer, true ) );
	}

	/**
	 * The pair and the anchor of the copy that reported (part K1b), under the
	 * lock this call holds, in single rows each read back past every cache
	 * (A3, N1, M2): (a) the anchor with active old and next new, its
	 * partner_url byte for byte as save() stores it
	 * (AB_MCP_Sync_Anchor::confirm_from_copy()); (b) the pair with the
	 * source copy, written anew also at the same address, through the body
	 * of save() (save_locked()); its one write switches
	 * AB_MCP_Sync_Anchor::active() to the new key, which is read back; (c)
	 * $receipt; (d) retire() of the old key where it is another; (e) next
	 * becomes the active part (settle(); tidying only, the next writer of the
	 * anchor does it where it fails). A write failing at (a) to (d), and an
	 * active() after (b) that is not the new key: the record of the role and
	 * the pair goes back from the image taken before (a) (one row; active()
	 * holds for the old one again), then next and the receipt go (where the
	 * record does not read back, next stays: active() holds for the pair that
	 * stands); false then, and the secret stays. Up to (b) the old anchor
	 * holds, from (b) on the new one: an abort leaves one of the two, never
	 * none.
	 *
	 * @param array    $claim   The report, checked: from, source_id, key_id, public_key.
	 * @param array    $prep    The secret as stored (prep()): user_id, until.
	 * @param callable $receipt Writes the receipt and reads it back; gives bool.
	 * @return bool Whether the report is taken (the receipt stands).
	 */
	private static function couple( array $claim, array $prep, callable $receipt ) {
		// The address as save() stores it and as the record reads it again
		// (AB_MCP_Staging::record() reads no other), so the pair written at
		// (b) is the one next names (N1).
		$partner = AB_MCP_Staging::normalize_url( $claim['from'] );
		$image   = self::options();
		if ( null === $image || '' === $partner || AB_MCP_Staging::normalize_url( $partner ) !== $partner || ! isset( $image[ AB_MCP_Staging::KEY ] ) ) {
			return false;
		}
		$record = $image[ AB_MCP_Staging::KEY ];
		$old    = AB_MCP_Sync_Anchor::confirm_from_copy( $claim, $partner, $prep['user_id'] );
		if ( false === $old ) {
			return false;
		}
		$undo = static function () use ( $record ) {
			$now = self::options();
			if ( ! isset( $now[ AB_MCP_Staging::KEY ] ) || $record !== $now[ AB_MCP_Staging::KEY ] ) {
				AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
				$now = self::options();
				// Not back: next stays, so active() holds for the pair that
				// stands, as after an abort past (b).
				if ( ! isset( $now[ AB_MCP_Staging::KEY ] ) || $record !== $now[ AB_MCP_Staging::KEY ] ) {
					return false;
				}
			}
			AB_MCP_Sync_Anchor::withdraw();
			self::drop( self::OPTION_DONE );
			return false;
		};
		$saved  = AB_MCP_Staging::save_locked( AB_MCP_Staging::ROLE_PRODUCTION, $partner, AB_MCP_Staging::ROLE_STAGING, $prep['user_id'], AB_MCP_Staging::SOURCE_COPY );
		$now    = self::options();
		$pair   = isset( $now[ AB_MCP_Staging::KEY ]['pair'] ) ? $now[ AB_MCP_Staging::KEY ]['pair'] : null;
		$active = AB_MCP_Sync_Anchor::active();
		if ( is_wp_error( $saved ) || ! is_array( $pair ) || ! isset( $pair['partner_url'], $pair['source'] ) || $partner !== $pair['partner_url'] || AB_MCP_Staging::SOURCE_COPY !== $pair['source'] || null === $active || $claim['key_id'] !== $active['key_id'] ) {
			return $undo();
		}
		if ( true !== call_user_func( $receipt ) || ( '' !== $old && $claim['key_id'] !== $old && ! AB_MCP_Sync_Anchor::retire( $old ) ) ) {
			return $undo();
		}
		AB_MCP_Sync_Anchor::settle();
		return true;
	}

	/**
	 * Write the receipt and read it back.
	 *
	 * @param array $receipt The receipt.
	 * @return bool
	 */
	private static function put_receipt( array $receipt ) {
		AB_MCP_Sync_Key::store_secret( self::OPTION_DONE, $receipt );
		$back = self::receipt();
		return is_array( $back ) && hash_equals( $receipt['tag'], $back['tag'] ) && hash_equals( $receipt['claim'], $back['claim'] );
	}

	/**
	 * @param array $data The answer.
	 * @return WP_REST_Response
	 */
	private static function respond( array $data ) {
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The report in the header, exactly as the copy writes it; null for any
	 * other (no key of the copy is written here, none read further).
	 *
	 * @param mixed $header The header as sent.
	 * @return array<string,string>|null
	 */
	private static function claim( $header ) {
		if ( ! is_string( $header ) || '' === $header || strlen( $header ) > self::MAX_HEADER ) {
			return null;
		}
		$json = base64_decode( $header, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- the report, read back in its one spelling.
		if ( AB_MCP_Sync_Key::to_base64( $json ) !== $header ) {
			return null;
		}
		$data = json_decode( (string) $json, true, 3 );
		if ( ! is_array( $data ) || self::FIELDS !== array_keys( $data ) || array_filter( $data, 'is_string' ) !== $data || wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) !== $json ) {
			return null;
		}
		$public = AB_MCP_Sync_Key::from_base64( $data['public_key'], AB_MCP_Sync_Key::PUBLIC_BYTES );
		$ok     = self::FORMAT === $data['format']
			&& '' !== $data['to'] && AB_MCP_Sync_Key::site_form( $data['to'] ) === $data['to']
			&& 0 === strpos( $data['from'], 'https://' ) && AB_MCP_Sync_Key::site_form( $data['from'] ) === $data['from']
			&& 1 === preg_match( AB_MCP_Sync_Key::ID, $data['source_id'] )
			&& null !== $public && AB_MCP_Sync_Key::key_id( $public ) === $data['key_id']
			&& 1 === preg_match( self::HEX64, $data['tag'] ) && 1 === preg_match( self::HEX64, $data['mac'] );
		return $ok ? $data : null;
	}

	/**
	 * HMAC-SHA256 over FORMAT and the parts, each joined by «|».
	 *
	 * @param string   $key   The 32 bytes.
	 * @param string[] $parts The parts.
	 * @return string 64 hex.
	 */
	private static function mac( $key, array $parts ) {
		return hash_hmac( 'sha256', self::FORMAT . '|' . implode( '|', $parts ), $key );
	}

	/* -------------------------------------------------------------- rows */

	/**
	 * The address of this site from its own table: the row home, past every
	 * cache, WP_HOME and filter (AB_MCP_Sync_Order::row_read()), in the form
	 * of AB_MCP_Sync_Key::site_form(), only where it reads and is
	 * site_form( home_url() ); else '' (unclear: same_db, G1, G2).
	 *
	 * @return string
	 */
	public static function own() {
		$row  = AB_MCP_Sync_Order::row_read( 'home' );
		$form = is_string( $row ) ? AB_MCP_Sync_Key::site_form( $row ) : '';
		return '' !== $form && AB_MCP_Sync_Key::site_form( home_url() ) === $form ? $form : '';
	}

	/**
	 * The secret as stored, past every cache: the row, null for none (or one
	 * not as prepare() writes it), false where it does not read.
	 *
	 * @return array{secret:string,origin:string,user_id:int,at:int,until:int}|null|false
	 */
	private static function prep() {
		$row = self::row( self::OPTION_SECRET );
		if ( ! is_array( $row ) ) {
			return false === $row ? false : null;
		}
		$ok = isset( $row['secret'], $row['origin'], $row['user_id'], $row['at'], $row['until'] )
			&& is_string( $row['secret'] ) && 1 === preg_match( self::HEX64, $row['secret'] )
			&& is_string( $row['origin'] ) && 1 === preg_match( '/^(?:[0-9a-f]{2})+\z/', $row['origin'] )
			&& is_int( $row['user_id'] ) && is_int( $row['at'] ) && is_int( $row['until'] );
		return $ok ? $row : null;
	}

	/**
	 * The receipt as stored, past every cache: the row, null for none, false
	 * where it does not read or is not as answer_locked() writes it (then
	 * nothing is taken).
	 *
	 * @return array{tag:string,claim:string,answer:string,used:string,from:string,until:int}|null|false
	 */
	private static function receipt() {
		$row = self::row( self::OPTION_DONE );
		if ( ! is_array( $row ) ) {
			return null === $row ? null : false;
		}
		$ok = isset( $row['tag'], $row['claim'], $row['answer'], $row['used'], $row['from'], $row['until'] )
			&& is_string( $row['tag'] ) && 1 === preg_match( self::HEX64, $row['tag'] )
			&& is_string( $row['claim'] ) && 1 === preg_match( self::HEX64, $row['claim'] )
			&& is_string( $row['used'] ) && 1 === preg_match( self::HEX64, $row['used'] )
			&& is_string( $row['answer'] ) && is_string( $row['from'] ) && is_int( $row['until'] );
		return $ok ? $row : false;
	}

	/**
	 * The mark in the settings, past every cache: origin and until, null for
	 * none, false where the settings do not read.
	 *
	 * @return array{origin:string,until:int}|null|false
	 */
	private static function mark() {
		$options = self::options();
		if ( null === $options ) {
			return false;
		}
		$mark = isset( $options[ self::MARK ] ) ? $options[ self::MARK ] : null;
		return is_array( $mark ) && isset( $mark['origin'], $mark['until'] ) && is_string( $mark['origin'] ) && is_int( $mark['until'] ) ? $mark : null;
	}

	/**
	 * The role stored now, past every cache: its value, '' for none, null
	 * where the settings do not read.
	 *
	 * @return string|null
	 */
	private static function role() {
		$options = self::options();
		if ( null === $options ) {
			return null;
		}
		$staging = isset( $options[ AB_MCP_Staging::KEY ] ) && is_array( $options[ AB_MCP_Staging::KEY ] ) ? $options[ AB_MCP_Staging::KEY ] : array();
		return isset( $staging['role']['value'] ) && is_string( $staging['role']['value'] ) ? $staging['role']['value'] : '';
	}

	/**
	 * The settings as stored, past every cache; null where they do not read.
	 *
	 * @return array|null
	 */
	private static function options() {
		$row = self::row( AB_MCP_Settings::OPT_OPTIONS );
		if ( false === $row ) {
			return null;
		}
		return is_array( $row ) ? $row : array();
	}

	/**
	 * A row of the options table, past every cache, unpacked: its value, null
	 * for none, false where it does not read.
	 *
	 * @param string $name Option name.
	 * @return mixed
	 */
	private static function row( $name ) {
		$row = AB_MCP_Sync_Order::row_read( $name );
		return is_string( $row ) ? maybe_unserialize( $row ) : $row;
	}

	/**
	 * Remove a row through delete_option() (the object cache with it, N3), and
	 * whether it reads back as no row.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	private static function drop( $name ) {
		delete_option( $name );
		return null === AB_MCP_Sync_Order::row_read( $name );
	}
}
