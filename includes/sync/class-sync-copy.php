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
 * them), without autoload; the mark (OPTION_MARK: the origin as hex and
 * the end) carries no secret and loads with the options WordPress loads
 * anyway, so a copy knows itself without a query per request (part K2).
 * Each of them is a row of its own: no writer of the copy writes the
 * settings beside them (H4 of the confirmation), only role and pair through
 * AB_MCP_Staging, on the settings read past every cache (fresh()). Origin and secret are hex, so a search and replace of
 * the address over a clone leaves them as they are (measured, M1).
 *
 * The copy (part K2a): claim(), at the end of every request while the mark
 * holds (at_shutdown()) and when the page AlphaBridge → Staging opens. It
 * writes nothing before an answer with a valid proof but the time of its
 * try (OPTION_TRY); its key lives in memory until the live site confirmed
 * it, then the copy stores it (AB_MCP_Sync_Key::adopt()) and itself as
 * the staging site of the live site, with the source copy. Then it arrives
 * (arrive()): it makes itself private and switches its write access on, as
 * agreed before it was made, and only then its preparation goes.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-outbound.php';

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

	/** The secret while this site waits: secret, origin (hex), user_id, at, until, start (the state this site had, AB_MCP_Sync_Start; '' for none). */
	const OPTION_SECRET = 'ab_mcp_sync_copy';

	/** The receipt of the report taken: tag, claim, answer, used, from, until. */
	const OPTION_DONE = 'ab_mcp_sync_copy_done';

	/** The lock of every writer of role, pair, anchor and secret (H4). */
	const OPTION_LOCK = 'ab_mcp_sync_copy_lock';

	/** The mark, a row of its own that loads with the options: origin (hex) and until. */
	const OPTION_MARK = 'ab_mcp_sync_copy_mark';

	/** How long a prepared copy may report: 24 hours by the clock, never extended. */
	const TTL = 86400;

	/** Seconds of the lock. */
	const LOCK_TTL = 30;

	/** The longest header read. */
	const MAX_HEADER = 4096;

	/** The time of the last try of a copy to report (G3): no autoload, past every cache. */
	const OPTION_TRY = 'ab_mcp_sync_copy_try';

	/** Seconds between two tries of a copy (G3). */
	const TRY_GAP = 60;

	/** Seconds of each of the at most TRIES requests of a try (H7). */
	const TIMEOUT = 5;

	/** Requests of one try with the same header (B13 of the fix). */
	const TRIES = 3;

	/** Seconds between two requests of one try (B13). */
	const PAUSE = 2;

	/** Looks of take() at the lock, 0.2 seconds apart (B13). */
	const LOCK_LOOKS = 15;

	/** An HMAC, a tag and a claim: 64 hex. */
	const HEX64 = '/^[0-9a-f]{64}\z/';

	/** @var bool|null What came of emptying the page cache in the last claim() of this request (cache_left()). */
	private static $cache_left = null;

	/* ------------------------------------------------------------ prepare */

	/**
	 * Prepare a staging copy (the handler of the page only): note the state of
	 * this site first (AB_MCP_Sync_Start, up to its seconds a call), with the
	 * entry of its additional CSS (css_entry()), then
	 * confirm this site as the production site where its role is open, then
	 * the mark and the secret for TTL, each read back; a receipt of an
	 * earlier copy goes first. So a copy that reports with the secret was
	 * made after its state was noted. A preparation that still waits is
	 * withdrawn as the noting begins (a copy of it would report with a state
	 * nobody keeps). Where the noting is not whole yet, or stopped, no
	 * secret is made; where it is not possible here, the copy is prepared
	 * without it (AB_MCP_Sync_Start::without()).
	 * A pair that stands stays until a copy reports. Refused with nothing
	 * written: a token or no manage_options (person); multisite or an address
	 * own() does not read (same_db); a site without an https address (https:
	 * its copy could not report, reachable()); a confirmed staging site
	 * (staging: the role is never changed, else its key goes); the lock held
	 * or a write that does not read back (store); a refusal of
	 * AB_MCP_Staging::save() as it comes.
	 *
	 * @param int  $user_id Who prepares.
	 * @param bool $anew    A click on the button; false for «Go on» of the same person.
	 * @return array{until:int}|WP_Error until 0 while the state is not noted
	 *                                   to its end (state() says where it stands).
	 */
	public static function prepare( $user_id, $anew = true ) {
		$user_id = (int) $user_id;
		if ( '' !== AB_MCP_Auth::current_token_hash() || $user_id < 1 || ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_person' );
		}
		$own = is_multisite() ? '' : self::own();
		if ( '' === $own ) {
			return new WP_Error( 'ab_mcp_sync_copy_same_db' );
		}
		require_once __DIR__ . '/class-sync-start.php';
		if ( ! $anew && null === self::taking( $user_id, $own ) ) {
			// Over already: another tab came to the end, or something newer is here. Nothing begins anew.
			$prep = self::prep();
			return array( 'until' => is_array( $prep ) && $prep['user_id'] === $user_id && $prep['until'] >= time() ? $prep['until'] : 0 );
		}
		if ( 0 !== strpos( $own, 'https://' ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_https' );
		}
		if ( $anew ) {
			$begun = self::under_lock( array( __CLASS__, 'begin_locked' ) );
			if ( is_wp_error( $begun ) ) {
				return $begun;
			}
			self::css_entry();
		}
		$start = AB_MCP_Sync_Start::take( $user_id, $own, (bool) $anew );
		if ( is_wp_error( $start ) && ! AB_MCP_Sync_Start::without( $start ) ) {
			return array( 'until' => 0 );
		}
		if ( ! is_wp_error( $start ) && ! $start['done'] ) {
			return array( 'until' => 0 );
		}
		$gid  = is_wp_error( $start ) ? '' : $start['gid'];
		$done = self::under_lock(
			static function () use ( $user_id, $gid ) {
				return self::prepare_locked( $user_id, $gid );
			}
		);
		if ( ! is_wp_error( $done ) ) {
			AB_MCP_Sync_Start::leave();
			AB_MCP_Sync_Start::clean();
		}
		return $done;
	}

	/**
	 * The entry WordPress keeps the additional CSS of the theme that runs in,
	 * made empty, as WordPress makes it, where this site never had one and
	 * something here takes CSS over (AlphaBridge Pro). A takeover changes CSS
	 * and never makes it, so the first CSS a person writes on the copy would
	 * stay there; with the entry on both sites it is a change, and «Undo»
	 * empties it again. Made before the state is noted, so the state and the
	 * copy have it. WordPress shows nothing of an empty one. Where it is not
	 * made, the copy is prepared without it.
	 */
	private static function css_entry() {
		require_once __DIR__ . '/class-sync-engine.php';
		if ( null !== AB_MCP_Sync_Engine::writer( 'custom_css', '' ) && null === wp_get_custom_css_post() ) {
			wp_update_custom_css_post( '' );
		}
	}

	/**
	 * The noting of this person that goes on (AB_MCP_Sync_Start::taking()),
	 * null where its row says nothing any more: a request that ended early
	 * can leave the row behind, and it holds only while nothing newer is
	 * here. Newer is a secret made since it began (its own, or that of
	 * another person), the receipt of a copy prepared since (the secret of
	 * that copy is gone), and an agreement that is not this person's, or is
	 * bound to a preparation already: «Go on» would be refused.
	 *
	 * @param int    $user_id The person.
	 * @param string $own     This site.
	 * @return array|null
	 */
	private static function taking( $user_id, $own ) {
		$row = AB_MCP_Sync_Start::taking( $user_id, $own );
		if ( null === $row ) {
			return null;
		}
		$prep  = self::prep();
		$done  = self::receipt();
		$given = AB_MCP_Site_Mode::copy_consent();
		$over  = ( is_array( $prep ) && $prep['at'] >= $row['at'] )
			|| ( is_array( $done ) && $done['until'] - self::TTL >= $row['at'] )
			|| null === $given || (int) $user_id !== (int) $given['user_id'] || 0 !== (int) $given['until'];
		return $over ? null : $row;
	}

	/**
	 * The group of the state the secret now waiting names
	 * (AB_MCP_Sync_Start::clean()): '' for none, null where its row does not
	 * read.
	 *
	 * @return string|null
	 */
	public static function waiting_start() {
		$prep = self::prep();
		return false === $prep ? null : (string) ( $prep['start'] ?? '' );
	}

	/**
	 * Under OPTION_LOCK, or the refusal store where it is held.
	 *
	 * @param callable $run What runs.
	 * @return mixed|WP_Error
	 */
	private static function under_lock( callable $run ) {
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return new WP_Error( 'ab_mcp_sync_copy_store' );
		}
		try {
			return $run();
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
	}

	/**
	 * What stops a preparation before anything is read, and the preparation
	 * that still waits withdrawn.
	 *
	 * @return true|WP_Error
	 */
	private static function begin_locked() {
		self::fresh();
		$role = self::role();
		if ( AB_MCP_Staging::ROLE_STAGING === $role ) {
			return new WP_Error( 'ab_mcp_sync_copy_staging' );
		}
		return null === $role || ! self::withdraw() ? new WP_Error( 'ab_mcp_sync_copy_store' ) : true;
	}

	/**
	 * prepare() under the lock: the state read again, past every cache.
	 *
	 * @param int    $user_id Who prepares.
	 * @param string $start   The group of the state noted (AB_MCP_Sync_Start), or ''.
	 * @return array{until:int}|WP_Error
	 */
	private static function prepare_locked( $user_id, $start ) {
		self::fresh();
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
		update_option(
			self::OPTION_MARK,
			array(
				'origin' => $origin,
				'until'  => $until,
			),
			true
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
				'start'   => $start,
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
		if ( 'ab_mcp_sync_copy_https' === $code ) {
			return __( 'This site has no https address, and a staging copy connects over https only. Switch on https first, then make the copy.', 'alphabridge-mcp' );
		}
		if ( 'ab_mcp_sync_copy_staging' === $code ) {
			$pair = AB_MCP_Staging::record()['pair'];
			return null !== $pair
				/* translators: %s: address of the live site. */
				? sprintf( __( 'This site is already the staging copy of %s; prepare a copy on the live site.', 'alphabridge-mcp' ), $pair['partner_url'] )
				: __( 'This site is already a staging copy; prepare a copy on the live site.', 'alphabridge-mcp' );
		}
		if ( 'ab_mcp_sync_copy_store' === $code ) {
			return AB_MCP_Guidance::with_cause( __( 'Nothing was prepared: another change is being saved, or the database refused the write. Try again in a moment. If it keeps failing, the database of this site is not accepting changes at the moment; try again later.', 'alphabridge-mcp' ), 'options' );
		}
		return '';
	}

	/* -------------------------------------------------------------- state */

	/**
	 * Where the copy stands, for the place of the button (part K4), in the
	 * order of M3: connected (a receipt of the pair and the anchor that stand;
	 * address: the copy; whether the copy keeps the key is not said here),
	 * before it taking and stopped (this person's noting of the state of this
	 * site goes on, or a step of it was refused; objects and parts so far), waiting (a secret; until), expired (something past its end, removed by
	 * this call), none;
	 * unread where a row does not read. Under the lock, where it is free, it
	 * first removes a secret beside a receipt (A2) and what is past its end.
	 * On a copy the place of the copy instead (copy_state(), M3 of part K2b),
	 * never that of a live site.
	 *
	 * @return array{state:string,until:int,address:string,at:int,objects?:int,parts?:int}
	 */
	public static function state() {
		$past = false;
		// same_db first: where own() is unclear (a shared table) nothing is
		// written or removed, no lock either (M6).
		$lock = '' === self::own() ? null : AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null !== $lock ) {
			try {
				$past = self::tidy();
			} finally {
				AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
			}
		}
		$copy = self::copy_state();
		if ( null !== $copy ) {
			return $copy;
		}
		// The noting of this person before the copy: not whole yet.
		require_once __DIR__ . '/class-sync-start.php';
		$taking = self::taking( get_current_user_id(), self::own() );
		if ( null !== $taking ) {
			return self::lage( '' === $taking['code'] ? 'taking' : 'stopped' ) + array(
				'objects' => $taking['objects'],
				'parts'   => AB_MCP_Sync_Start::at( $taking ),
			);
		}
		$done = self::receipt();
		$prep = self::prep();
		if ( false === $done || false === $prep ) {
			return self::lage( 'unread' );
		}
		// connected only where the receipt names the pair and the anchor that
		// stand, on one stand read past every cache (B11). An older receipt
		// says nothing.
		$stand = is_array( $done ) ? AB_MCP_Sync_Anchor::stand() : null;
		if ( false === $stand ) {
			return self::lage( 'unread' );
		}
		$active = null !== $stand ? AB_MCP_Sync_Anchor::active( $stand ) : null;
		if ( null !== $active && AB_MCP_Staging::normalize_url( $done['from'] ) === $stand['partner'] && hash_equals( $done['key_id'], (string) $active['key_id'] ) ) {
			return self::lage( 'connected', $done['until'], $done['from'] );
		}
		if ( is_array( $prep ) ) {
			return self::lage( $prep['until'] < time() ? 'expired' : 'waiting', $prep['until'] );
		}
		return self::lage( $past ? 'expired' : 'none' );
	}

	/**
	 * The place of a copy (M3 of part K2b), from the rows it has: its mark
	 * names another origin than this address. With a word (used, or expired:
	 * past its end; the secret is gone, the mark stays until a person saves
	 * role or pair here, settled()): copy_used, copy_expired. With the
	 * secret: copy_trying after a try (at: the time in the row of the try),
	 * copy_connecting before; without it, or past its end, copy_expired;
	 * copy_address where own() is no public https address, or the live site
	 * no https address, so it cannot report (B10 of the fix). same_db where own() is unclear (a second address on the table of the
	 * live site, G2). address: the live site. null on a site that is no
	 * copy: no mark, the mark of this address, a role staging stored.
	 *
	 * @return array{state:string,until:int,address:string,at:int}|null
	 */
	private static function copy_state() {
		$mark = self::mark();
		if ( ! is_array( $mark ) || self::is_origin( AB_MCP_Sync_Key::site_form( home_url() ), $mark ) ) {
			return null;
		}
		$live = (string) hex2bin( $mark['origin'] );
		$own  = self::own();
		if ( '' === $own ) {
			return self::lage( 'same_db', $mark['until'], $live );
		}
		if ( AB_MCP_Staging::ROLE_STAGING === self::role() ) {
			return null;
		}
		if ( isset( $mark['word'] ) ) {
			return self::lage( 'used' === $mark['word'] ? 'copy_used' : 'copy_expired', $mark['until'], $live );
		}
		$prep = self::prep();
		$try  = AB_MCP_Sync_Order::row_read( self::OPTION_TRY );
		if ( false === $prep || false === $try ) {
			return self::lage( 'unread' );
		}
		if ( null === $prep || $prep['origin'] !== $mark['origin'] || $mark['until'] < time() ) {
			return self::lage( 'copy_expired', $mark['until'], $live );
		}
		if ( ! self::reachable( $own, $live ) ) {
			return self::lage( 'copy_address', $mark['until'], $live );
		}
		return is_string( $try ) ? self::lage( 'copy_trying', $mark['until'], $live, (int) $try ) : self::lage( 'copy_connecting', $mark['until'], $live );
	}

	/**
	 * The routes of this plugin that WP Staging lets through without its
	 * login on a copy it made, by their methods. Each checks who asks before
	 * it answers anything: the order of the live site, proven there, and the
	 * package under the signature of this copy (404 for everyone else, as for
	 * a route WordPress does not know), and the endpoint of the AI, which asks
	 * for its key (401). No other route: not the pages of the sign-in, not
	 * the endpoint with the key in its address, not the key or the pair of
	 * this site. The methods are no limit: WordPress lets a request name
	 * another one (_method, X-HTTP-Method-Override), which behind_login()
	 * does not see. Nothing hangs on them, as each route checks who asks
	 * whatever the method.
	 */
	const BEHIND_LOGIN = array(
		'/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Order::ROUTE => array( 'GET' ),
		'/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Grant::ROUTE => array( 'GET' ),
		'/' . AB_MCP_REST_NAMESPACE . AB_MCP_REST_ROUTE        => array( 'POST', 'GET' ),
	);

	/**
	 * The filter wpstg.frontend.allowRestRequestWithoutLogin of WP Staging:
	 * whether a route of the REST API is served without a login on a copy it
	 * made. True for the routes of BEHIND_LOGIN, spelled exactly so, on a
	 * staging site only, and only where it is the route WordPress serves, as
	 * rest_api_loaded() hands it on: a rest_route in the query goes before the
	 * path, so a route read from the address could be another. Every other
	 * route, and every route of a live site, keeps the answer it had. It lifts
	 * the login of WP Staging alone, never a check of ours.
	 *
	 * @param mixed $allowed The answer so far.
	 * @param mixed $route   The route, as WordPress asks for it.
	 * @return mixed
	 */
	public static function behind_login( $allowed, $route = '' ) {
		$methods = is_string( $route ) ? self::BEHIND_LOGIN[ $route ] ?? array() : array();
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared only.
		$served  = $GLOBALS['wp']->query_vars['rest_route'] ?? null;
		$is      = is_string( $served ) && untrailingslashit( $served ) === $route;
		return $is && in_array( $method, $methods, true ) && AB_MCP_Staging::ROLE_STAGING === self::role() ? true : $allowed;
	}

	/**
	 * The sentence of the place of a copy (M3): copy_connecting, copy_trying
	 * (the reason, the last try, the way), copy_used, copy_expired,
	 * copy_address (B10 of the fix: the reason and the way; where the live
	 * site has no https address, that is the reason) and same_db; '' for
	 * every other (part K4). The page and the checklist say it (B12).
	 *
	 * @param array $lage What state() gave.
	 * @return string
	 */
	public static function line( array $lage ) {
		if ( 'copy_connecting' === $lage['state'] ) {
			/* translators: %s: address of the live site. */
			return sprintf( __( 'Connecting with %s by itself.', 'alphabridge-mcp' ), $lage['address'] );
		}
		if ( 'copy_used' === $lage['state'] ) {
			/* translators: %s: address of the live site. */
			return sprintf( __( 'The live site %s already took a report of this preparation, with a key this copy does not keep, so it does not connect by itself. Use Other ways: save this site as its staging site with the address of the live site, copy the pairing code it then shows, and paste it on the live site, on its page AlphaBridge → Staging, with Save and fetch.', 'alphabridge-mcp' ), $lage['address'] );
		}
		if ( 'copy_expired' === $lage['state'] ) {
			/* translators: %s: address of the live site. */
			return sprintf( __( 'This copy did not connect with %s in time, so it does not connect by itself. Prepare a new copy on the live site and copy it again, or connect this site with the pairing code under Other ways.', 'alphabridge-mcp' ), $lage['address'] );
		}
		if ( 'copy_trying' === $lage['state'] ) {
			/* translators: 1: address of the live site, 2: date and time of the last try, 3: date and time. */
			return sprintf( __( 'No confirmation from %1$s yet. Last try: %2$s. It keeps trying until %3$s; or use Other ways.', 'alphabridge-mcp' ), $lage['address'], wp_date( 'Y-m-d H:i', (int) $lage['at'] ), wp_date( 'Y-m-d H:i', (int) $lage['until'] ) );
		}
		if ( 'copy_address' === $lage['state'] && 0 !== strpos( $lage['address'], 'https://' ) ) {
			/* translators: %s: address of the live site. */
			return sprintf( __( 'The live site %s has no https address, and the two sites connect over https only. Switch on https there, then use Other ways to connect this copy with a key.', 'alphabridge-mcp' ), $lage['address'] );
		}
		if ( 'copy_address' === $lage['state'] ) {
			/* translators: %s: address of the live site. */
			return sprintf( __( 'This copy cannot reach %s by itself: it needs a public https address. Use Other ways to connect it with a key.', 'alphabridge-mcp' ), $lage['address'] );
		}
		return 'same_db' === $lage['state'] ? self::said( 'ab_mcp_sync_copy_same_db' ) : '';
	}

	/**
	 * The sentence of the place of this site where it is a copy (line() of
	 * copy_state()), for the checklist (B12 of the fix); '' elsewhere.
	 * Reads only.
	 *
	 * @return string
	 */
	public static function copy_line() {
		$lage = self::copy_state();
		return null === $lage ? '' : self::line( $lage );
	}

	/**
	 * Whether the live site can be reached from $own: an https address whose
	 * host resolves to public addresses only (G2), as the live site takes
	 * only such a pair; and the live site at an https address, as nothing of
	 * the pair goes over http (a staging site asks its live site back only
	 * over https too, AB_MCP_Sync_Order::get()).
	 *
	 * @param string $own  This site, own().
	 * @param string $live The origin of the preparation.
	 * @return bool
	 */
	private static function reachable( $own, $live ) {
		return 0 === strpos( $live, 'https://' ) && 0 === strpos( $own, 'https://' ) && is_array( AB_MCP_Outbound::public_addresses( (string) wp_parse_url( $own, PHP_URL_HOST ) ) );
	}

	/**
	 * @param string $state   The state.
	 * @param int    $until   Its end, 0 for none.
	 * @param string $address The address of the copy (of the live site on a copy), '' for none.
	 * @param int    $at      The last try of a copy, 0 for none.
	 * @return array{state:string,until:int,address:string,at:int}
	 */
	private static function lage( $state, $until = 0, $address = '', $at = 0 ) {
		return array(
			'state'   => $state,
			'until'   => (int) $until,
			'address' => (string) $address,
			'at'      => (int) $at,
		);
	}

	/**
	 * Under the lock: a secret beside a receipt goes again (A2, N3); a secret
	 * and a receipt past their end go, and the mark of this site with them;
	 * the mark of a copy stays, with the word expired (M3 of part K2b), set
	 * only where no secret is left (M4). A row that does not read stays.
	 *
	 * @return bool Whether something past its end was there.
	 */
	private static function tidy() {
		$now  = time();
		$done = self::receipt();
		$prep = self::prep();
		$past = false;
		$gone = null === $prep;
		$kept = false;
		if ( is_array( $prep ) && ( $prep['until'] < $now || is_array( $done ) ) ) {
			$past = $prep['until'] < $now;
			$gone = self::drop( self::OPTION_SECRET );
			$kept = ! $gone;
		}
		// The receipt only after the secret, read back gone: a secret that
		// stays keeps its receipt, so no second copy couples (K-2 of Beh-3).
		if ( is_array( $done ) && $done['until'] < $now ) {
			$past = true;
			if ( ! $kept ) {
				self::drop( self::OPTION_DONE );
			}
		}
		$mark = self::mark();
		$own  = self::own();
		if ( is_array( $mark ) && $mark['until'] < $now && self::is_origin( $own, $mark ) ) {
			self::drop( self::OPTION_MARK );
		} elseif ( $gone && is_array( $mark ) && $mark['until'] < $now && '' !== $own && ! isset( $mark['word'] ) ) {
			self::word( $mark, 'expired' );
		}
		return $past;
	}

	/* ----------------------------------------------------------- the copy */

	/**
	 * At the end of every request (shutdown; front end, wp-admin, REST,
	 * cron), as long as the mark of a prepared copy holds and names another
	 * address as its origin: claim() (H7); past its end too, so the secret
	 * goes with the first request after it (M5). The check reads the
	 * options WordPress has loaded already (the mark loads with them), so a
	 * site without the mark asks nothing.
	 */
	public static function at_shutdown() {
		$all  = wp_load_alloptions();
		$mark = isset( $all[ self::OPTION_MARK ] ) ? maybe_unserialize( $all[ self::OPTION_MARK ] ) : null;
		if ( ! is_array( $mark ) || isset( $mark['word'] ) || ! isset( $mark['origin'], $mark['until'] ) || ! is_int( $mark['until'] ) ) {
			return;
		}
		if ( self::is_origin( AB_MCP_Sync_Key::site_form( home_url() ), $mark ) ) {
			return;
		}
		self::claim();
	}

	/**
	 * When the page AlphaBridge → Staging opens, before it renders (H7):
	 * claim(). What is left of an arrival is done right there, whenever the
	 * last try was, so the card says of the page cache what is true as the
	 * page opens (cache_left()), also a moment after a person emptied it.
	 */
	public static function at_page() {
		self::claim( null, true );
	}

	/**
	 * Did the try of this request leave the page cache of this copy full, so
	 * visitors may still get pages from before it was private? Of this
	 * request alone, nothing is stored: a later try that works, and the end
	 * of the preparation, after which there is none, end it.
	 *
	 * @return bool|null null where this request made no try.
	 */
	public static function cache_left() {
		return self::$cache_left;
	}

	/**
	 * The copy reports to its live site (part K2a of «Einrichtung»), at the
	 * end of a request (at_shutdown()) and when the page AlphaBridge →
	 * Staging opens (at_page()); no scheduled event.
	 *
	 * A copy is only a site that carries the mark and a readable secret of
	 * the same origin, before their end, that origin an https address, and
	 * whose own() is another one, https and public (G2); own() unclear (the row home
	 * does not read, or the address comes from wp-config.php or a filter)
	 * counts as a shared table: no report, nothing written, nothing removed
	 * (same_db). A role staging stored already is a site a person took over
	 * by hand, or one whose report was taken: no report either; where its
	 * mark stayed, a copy that did not arrive to the end does the rest now
	 * (rest()), then the secret goes, and only then the mark and the row of
	 * the try (M4).
	 *
	 * Before an answer with a valid proof the copy writes only the row
	 * OPTION_TRY with the time, right before the report (G3), and only
	 * where no other request of this site reports (GET_LOCK, named with
	 * $wpdb->options, writes nothing), where that row is not younger than
	 * TRY_GAP seconds and reads, and where AB_MCP_Staging::validate()
	 * takes the pair it would save (S2). The key it names lives in memory
	 * only (AB_MCP_Sync_Key::draft()). One try is one header sent through
	 * AB_MCP_Outbound::get() (no redirect, TIMEOUT seconds), up to TRIES
	 * times with PAUSE seconds between where no answer with status 200
	 * came (send(); the same header meets the receipt of the live site, H2,
	 * B13). Where a person decided here while it reported (take(): none),
	 * one header with another key tells the live site that this copy keeps
	 * not the key it took (B13).
	 *
	 * ok, with its mac over the claim: under OPTION_LOCK the key first
	 * (AB_MCP_Sync_Key::adopt(): exactly the pair named, read back), then
	 * the role staging site paired with the live site, with the source copy
	 * and the account of who prepared it (AB_MCP_Staging::save_locked(),
	 * which leaves this key as it is; never save(), whose lock is this
	 * one), read back past every cache; then the copy arrives (arrive())
	 * and its page cache is emptied; only then the secret goes
	 * (delete_option(), read back), then the mark and the row of the try.
	 * Where one of the two fails, all three stay, and a later request does
	 * the rest (rest()).
	 * Where the key or the role does not read back, the secret stays: the
	 * next try names a new key, reads used and ends there (limits (b) and
	 * (g)). used, with its proof: the mark carries the word used, the secret
	 * goes, and a site that is no staging site keeps no key (S2). Past its
	 * end the mark carries the word expired and the secret goes, nothing
	 * else (M3 of part K2b); no request.
	 *
	 * @param object|null $fetcher An object with get( $url, $args ) as
	 *                             AB_MCP_Outbound::get(); anything else for
	 *                             that.
	 * @param bool        $now     What is left of an arrival without waiting
	 *                             for TRY_GAP (at_page()).
	 * @return string The word: ok, used; none (no copy here, or nothing to
	 *                do), same_db, address (one of the two not https, or
	 *                this one not public),
	 *                expired, wait (another report, a try within
	 *                TRY_GAP, a row that does not read), invalid (S2),
	 *                unreached (no answer with a valid proof), store (the
	 *                confirmed key or role not stored, or the copy connected
	 *                but did not arrive or empty its page cache yet).
	 */
	public static function claim( $fetcher = null, $now = false ) {
		// A hook without arguments hands over '' (do_action()).
		$fetcher = is_object( $fetcher ) ? $fetcher : null;

		self::$cache_left = null;
		if ( is_multisite() ) {
			return 'none';
		}
		$mark = self::mark();
		if ( ! is_array( $mark ) ) {
			return 'none';
		}
		if ( isset( $mark['word'] ) ) {
			return 'used' === $mark['word'] ? 'used' : 'none';
		}
		$own = self::own();
		if ( '' === $own ) {
			return 'same_db';
		}
		if ( self::is_origin( $own, $mark ) ) {
			return 'none';
		}
		$prep   = self::prep();
		$staged = self::staged();
		if ( false === $prep || false === $staged ) {
			return 'wait';
		}
		if ( AB_MCP_Staging::ROLE_STAGING === self::role_in( $staged ) ) {
			// Within a minute of the last try the pages of the copy only read.
			return ! $now && self::due( $mark, $prep, $staged ) && self::just_tried() ? 'wait' : self::rest( $now );
		}
		if ( null === $prep || $prep['origin'] !== $mark['origin'] ) {
			return 'none';
		}
		if ( $mark['until'] < time() || $prep['until'] < time() ) {
			return self::spent( $mark, 'expired' );
		}
		$live = (string) hex2bin( $prep['origin'] );
		if ( ! self::reachable( $own, $live ) ) {
			return 'address';
		}
		$name = self::report_lock();
		if ( null === $name ) {
			return 'wait';
		}
		try {
			return self::report( $live, $own, $prep, $mark, $staged, $fetcher );
		} finally {
			self::report_unlock( $name );
		}
	}

	/**
	 * claim() under GET_LOCK: the try, the report, the answer.
	 *
	 * @param string      $to      The live site (origin), as site_form() writes it.
	 * @param string      $from    This copy, own().
	 * @param array       $prep    The secret as stored (prep()).
	 * @param array       $mark    The mark as stored (mark()).
	 * @param array|null  $staged  The record of role and pair as stored (staged()).
	 * @param object|null $fetcher See claim().
	 * @return string See claim().
	 */
	private static function report( $to, $from, array $prep, array $mark, $staged, $fetcher ) {
		if ( self::just_tried() ) {
			return 'wait';
		}
		// The pair this copy names must be one save() stores here (S2).
		if ( array() !== AB_MCP_Staging::validate( AB_MCP_Staging::ROLE_STAGING, $to, AB_MCP_Staging::ROLE_PRODUCTION, AB_MCP_Staging::SOURCE_COPY )['problems'] ) {
			return 'invalid';
		}
		$draft = AB_MCP_Sync_Key::draft();
		if ( is_wp_error( $draft ) ) {
			return 'store';
		}
		$key    = (string) hex2bin( $prep['secret'] );
		$header = self::header( $key, $to, $from, $draft );
		$sum    = hash( 'sha256', $header );
		if ( ! AB_MCP_Sync_Order::put_row( self::OPTION_TRY, (string) time() ) ) {
			return 'wait';
		}
		ignore_user_abort( true );
		$url  = $to . '/?rest_route=/' . AB_MCP_REST_NAMESPACE . self::ROUTE;
		$word = self::answered( self::send( $url, $header, $fetcher ), $key, $to, $sum );
		if ( 'ok' === $word ) {
			return self::take( $to, $draft['key_id'], $prep, $mark, $staged );
		}
		if ( 'used' === $word ) {
			return self::spent( $mark );
		}
		return 'unreached';
	}

	/**
	 * Was the last try within TRY_GAP seconds? True too where its row does
	 * not read.
	 *
	 * @return bool
	 */
	private static function just_tried() {
		$try = AB_MCP_Sync_Order::row_read( self::OPTION_TRY );
		return false === $try || ( is_string( $try ) && abs( time() - (int) $try ) < self::TRY_GAP );
	}

	/**
	 * The header of a report: base64 of JSON with FIELDS in their order.
	 *
	 * @param string $key   The 32 bytes.
	 * @param string $to    The live site.
	 * @param string $from  This copy.
	 * @param array  $draft The public part of the key (AB_MCP_Sync_Key::draft()).
	 * @return string
	 */
	private static function header( $key, $to, $from, array $draft ) {
		$data        = array(
			'format'     => self::FORMAT,
			'to'         => $to,
			'from'       => $from,
			'source_id'  => $draft['source_id'],
			'key_id'     => $draft['key_id'],
			'public_key' => $draft['public_key'],
		);
		$data['tag'] = self::mac( $key, array( 'tag', $to ) );
		$data['mac'] = self::mac( $key, array_merge( array( 'claim' ), array_values( $data ) ) );
		return AB_MCP_Sync_Key::to_base64( (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * One header to the live site, up to TRIES times with PAUSE seconds
	 * between (B13 of the fix): again after a transport error (a live site
	 * too slow for TIMEOUT) and after any status but 200 (5xx; silence, as
	 * where its lock is held). The same header meets the receipt of the one
	 * it took and gets the same answer, so each try is harmless.
	 *
	 * @param string      $url     The route of the live site.
	 * @param string      $header  The header.
	 * @param object|null $fetcher See claim().
	 * @return array|WP_Error The last answer.
	 */
	private static function send( $url, $header, $fetcher ) {
		$args = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'headers'     => array( self::HEADER => $header ),
		);
		for ( $try = 1; ; $try++ ) {
			$response = null === $fetcher ? AB_MCP_Outbound::get( $url, $args ) : $fetcher->get( $url, $args );
			if ( $try >= self::TRIES || ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) ) {
				return $response;
			}
			sleep( self::PAUSE );
		}
	}

	/**
	 * The word of an answer of the live site: ok or used where its proof
	 * holds (status 200, exactly result, claim and mac; claim the SHA-256
	 * of the header sent; mac over «ab-copy/1|answer|ok|<claim>», for used
	 * over «ab-copy/1|answer|used|<to>»), '' for every other.
	 *
	 * @param array|WP_Error $response The answer.
	 * @param string         $key      The 32 bytes.
	 * @param string         $to       The live site.
	 * @param string         $sum      SHA-256 of the header sent.
	 * @return string
	 */
	private static function answered( $response, $key, $to, $sum ) {
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true, 2 );
		if ( ! is_array( $data ) || array( 'result', 'claim', 'mac' ) !== array_keys( $data ) || array_filter( $data, 'is_string' ) !== $data || ! hash_equals( $sum, $data['claim'] ) ) {
			return '';
		}
		if ( 'ok' === $data['result'] && hash_equals( self::mac( $key, array( 'answer', 'ok', $sum ) ), $data['mac'] ) ) {
			return 'ok';
		}
		if ( 'used' === $data['result'] && hash_equals( self::mac( $key, array( 'answer', 'used', $to ) ), $data['mac'] ) ) {
			return 'used';
		}
		return '';
	}

	/**
	 * After ok, under OPTION_LOCK (waited for up to LOCK_LOOKS looks, B13):
	 * mark, secret and the record of role and
	 * pair read again first (H4); where a person decided here meanwhile (a
	 * role or pair saved, the mark gone), nothing is taken, and the secret
	 * goes (finish()): the place of this site is then the one stored. Else
	 * the key (adopt()), then the role staging site paired with $to
	 * (save_locked(), source copy), each read back past every cache, with
	 * nothing in between; then the copy arrives (arrive()) and its page cache
	 * is emptied (emptied()); only then the secret goes, and where it reads
	 * back as gone, the mark and the row of the try (M4; else claim() tries
	 * again at a later request). Where the key or the role does not stand,
	 * the copy did not arrive or the cache was not emptied, the secret stays.
	 *
	 * @param string     $to     The live site.
	 * @param string     $key_id The key id the live site confirmed.
	 * @param array      $prep   The secret as claim() read it.
	 * @param array      $mark   The mark as claim() read it.
	 * @param array|null $staged The record as claim() read it (staged()).
	 * @return string ok, none (a person decided here), wait or store.
	 */
	private static function take( $to, $key_id, array $prep, array $mark, $staged ) {
		// Another request of this site holds the lock for a moment: wait for
		// it (B13), so the key the live site took is not lost for that.
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		for ( $look = 1; null === $lock && $look < self::LOCK_LOOKS; $look++ ) {
			usleep( 200000 );
			$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		}
		if ( null === $lock ) {
			return 'store';
		}
		try {
			$now_mark   = self::mark();
			$now_prep   = self::prep();
			$now_staged = self::staged();
			if ( false === $now_mark || false === $now_prep || false === $now_staged ) {
				return 'store';
			}
			if ( $mark !== $now_mark || ! is_array( $now_prep ) || ! hash_equals( $prep['secret'], $now_prep['secret'] ) || $staged !== $now_staged ) {
				// A person decided here meanwhile: what this claim read ends,
				// in its own rows; a younger preparation stays (finish()).
				self::finish( $prep, $mark );
				return 'none';
			}
			$key = AB_MCP_Sync_Key::adopt( $key_id );
			if ( is_wp_error( $key ) || $key_id !== $key['key_id'] ) {
				return 'store';
			}
			// This call holds OPTION_LOCK, which save() takes: its body (A4),
			// on the settings as stored now, not as this request read them (H4).
			self::fresh();
			$saved = AB_MCP_Staging::save_locked( AB_MCP_Staging::ROLE_STAGING, $to, AB_MCP_Staging::ROLE_PRODUCTION, (int) $prep['user_id'], AB_MCP_Staging::SOURCE_COPY );
			$now   = AB_MCP_Sync_Key::current();
			if ( is_wp_error( $saved ) || null === $now || $key_id !== $now['key_id'] || ! self::paired( $to, self::staged() ) ) {
				return 'store';
			}
			$arrived = self::arrive( $prep );
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
		return self::emptied( $prep, $mark, $arrived );
	}

	/**
	 * The end of a try (take(), rest()), once OPTION_LOCK is free, as this
	 * takes its time: the page cache of a copy that is private is emptied,
	 * as it may hold pages from before, whether its write access went on or
	 * not. Only where the copy arrived and every cache was emptied its
	 * preparation goes, under the lock again: exactly this one, as a person
	 * may have decided here meanwhile (finish()). Else it stays, and a later
	 * request does both again (rest()).
	 *
	 * @param array $prep    The preparation this copy reported with.
	 * @param array $mark    Its mark.
	 * @param bool  $arrived What arrive() gave.
	 * @return string See claim(): ok, wait or store.
	 */
	private static function emptied( array $prep, array $mark, $arrived ) {
		if ( ! $arrived && ! AB_MCP_Preview_Protection::is_on() ) {
			return 'store'; // Still open: nothing to hide.
		}
		// A copy this site made of itself had no visitor yet, and a cache of pages may be the one of its live site.
		self::$cache_left = ! defined( 'AB_MCP_OWN_COPY' ) && array() !== AB_MCP_Page_Cache::purge_site()['failed'];
		if ( self::$cache_left || ! $arrived ) {
			return 'store';
		}
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return 'wait';
		}
		try {
			self::finish( $prep, $mark );
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
		return 'ok';
	}

	/**
	 * The copy arrives, under OPTION_LOCK, once its role stands: it makes
	 * itself private, read back, then switches its write access on with the
	 * agreement bound to this preparation, read back. So write access is
	 * never on without the role staging, which keeps it off on the live site
	 * where a host puts the database of the copy over it
	 * (AB_MCP_Settings::applies_here()). Each step can be done again, and
	 * neither takes back what a person decided on this copy. An add-on that
	 * fails on the way is no reason to break the page of this request.
	 *
	 * @param array $prep The preparation this copy reported with.
	 * @return bool Whether both stand.
	 */
	private static function arrive( array $prep ) {
		self::fresh();
		try {
			return AB_MCP_Preview_Protection::arrive( (int) $prep['user_id'] ) && AB_MCP_Site_Mode::arrive( $prep );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * What is left on a site whose role staging stands, under OPTION_LOCK and
	 * read again there. Where its preparation still holds and the pair came
	 * from its report, the copy had not arrived yet or its page cache was not
	 * emptied (due()): both are done now (arrive(), emptied()), TRY_GAP
	 * seconds after the last try at the earliest, which claim() asks before
	 * the lock too, or at once with $now. On a site a person connected by hand
	 * and past the end of the preparation the rows go at once (finish()); there
	 * the page cache of such a copy is emptied once more before, whether that
	 * works or not, under the lock, so that of many requests only one does it.
	 *
	 * @param bool $now See claim().
	 * @return string See claim(): ok, wait, store or none.
	 */
	private static function rest( $now ) {
		ignore_user_abort( true );
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return 'none';
		}
		try {
			$mark   = self::mark();
			$prep   = self::prep();
			$staged = self::staged();
			if ( false === $mark || false === $prep || false === $staged ) {
				return 'wait'; // Not readable now: nothing goes before it is known whether the copy arrived.
			}
			if ( ! self::due( $mark, $prep, $staged ) ) {
				if ( ! defined( 'AB_MCP_OWN_COPY' ) && self::reported( $mark, $prep, $staged ) ) {
					AB_MCP_Page_Cache::purge_site();
				}
				self::finish();
				return 'none';
			}
			if ( ( ! $now && self::just_tried() ) || ! AB_MCP_Sync_Order::put_row( self::OPTION_TRY, (string) time() ) ) {
				return 'wait';
			}
			$arrived = self::arrive( $prep );
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
		return self::emptied( $prep, $mark, $arrived );
	}

	/**
	 * Is something of the arrival of this copy still to do (reported()), and
	 * does its preparation hold?
	 *
	 * @param array|null $mark   mark(), read.
	 * @param array|null $prep   prep(), read.
	 * @param array|null $staged staged(), read.
	 * @return bool
	 */
	private static function due( $mark, $prep, $staged ) {
		return self::reported( $mark, $prep, $staged ) && min( $prep['until'], $mark['until'] ) >= time();
	}

	/**
	 * Does the preparation left here belong to a copy whose report was taken:
	 * the one record given holds the role staging and the pair of its report?
	 *
	 * @param array|null $mark   mark(), read.
	 * @param array|null $prep   prep(), read.
	 * @param array|null $staged staged(), read.
	 * @return bool
	 */
	private static function reported( $mark, $prep, $staged ) {
		return is_array( $mark ) && is_array( $prep ) && $prep['origin'] === $mark['origin']
			&& AB_MCP_Staging::ROLE_STAGING === self::role_in( $staged ) && self::paired( (string) hex2bin( $prep['origin'] ), $staged );
	}

	/**
	 * Whether a record holds the role staging site and the pair with $to
	 * from the report of a copy.
	 *
	 * @param string           $to     The live site.
	 * @param array|null|false $staged The record (staged()).
	 * @return bool
	 */
	private static function paired( $to, $staged ) {
		return isset( $staged['role']['value'], $staged['pair']['partner_url'], $staged['pair']['partner_role'], $staged['pair']['source'] )
			&& AB_MCP_Staging::ROLE_STAGING === $staged['role']['value']
			&& AB_MCP_Staging::normalize_url( $to ) === $staged['pair']['partner_url']
			&& AB_MCP_Staging::ROLE_PRODUCTION === $staged['pair']['partner_role']
			&& AB_MCP_Staging::SOURCE_COPY === $staged['pair']['source'];
	}

	/**
	 * The record of role and pair as stored, past every cache: null for
	 * none, false where the settings do not read.
	 *
	 * @return array|null|false
	 */
	private static function staged() {
		$options = self::options();
		if ( null === $options ) {
			return false;
		}
		return isset( $options[ AB_MCP_Staging::KEY ] ) && is_array( $options[ AB_MCP_Staging::KEY ] ) ? $options[ AB_MCP_Staging::KEY ] : null;
	}

	/**
	 * The end of a copy, under OPTION_LOCK, in its own rows only, never the
	 * settings (H4 of the confirmation): the secret goes, read back; only
	 * where it is gone, the row of the try and the mark go too (M4); else
	 * they stay, and claim() tries again at the next request. Given what a
	 * claim read, only that ends: a younger secret stays with everything,
	 * a younger mark or one with its word stays (take()).
	 *
	 * @param array|null $prep The secret as the claim read it; null for any.
	 * @param array|null $mark The mark as the claim read it; null for any.
	 * @return bool Whether the secret is gone.
	 */
	private static function finish( $prep = null, $mark = null ) {
		$now = self::prep();
		if ( false === $now || ( is_array( $now ) && null !== $prep && ! hash_equals( $prep['secret'], $now['secret'] ) ) || ! self::drop( self::OPTION_SECRET ) ) {
			return false;
		}
		self::drop( self::OPTION_TRY );
		if ( null === $mark || $mark === self::mark() ) {
			self::drop( self::OPTION_MARK );
		}
		return true;
	}

	/**
	 * Forget the options this request read, so the next read of the
	 * settings comes from the table: a request that waited (the report of a
	 * copy) may hold them as they were before another request wrote, and a
	 * write of role and pair through AB_MCP_Staging then changes only those
	 * (H4 of the confirmation).
	 */
	private static function fresh() {
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( AB_MCP_Settings::OPT_OPTIONS, 'options' );
	}

	/**
	 * After used, or past its end (expired), under OPTION_LOCK where it is
	 * free (else the next try does it): the secret goes, and only where it
	 * reads back as gone the mark carries the word (M4; else the next
	 * request tries again); after used a site that is no staging site keeps
	 * no key (S2). Role and pair stay.
	 *
	 * @param array  $mark The mark as read (mark()).
	 * @param string $word used or expired.
	 * @return string The word.
	 */
	private static function spent( array $mark, $word = 'used' ) {
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return $word;
		}
		try {
			if ( ! self::drop( self::OPTION_SECRET ) ) {
				return $word;
			}
			self::word( $mark, $word );
			if ( 'used' === $word && AB_MCP_Staging::ROLE_STAGING !== self::role() ) {
				AB_MCP_Sync_Key::forget();
			}
			return $word;
		} finally {
			AB_MCP_Sync_Order::unlock( self::OPTION_LOCK, $lock );
		}
	}

	/**
	 * The mark of a copy with its word (used, expired), origin and end as
	 * they were: it stays until a person saves role or pair here (M3).
	 *
	 * @param array  $mark The mark as read (mark()).
	 * @param string $word The word.
	 */
	private static function word( array $mark, $word ) {
		update_option(
			self::OPTION_MARK,
			array(
				'origin' => $mark['origin'],
				'until'  => $mark['until'],
				'word'   => $word,
			),
			true
		);
	}

	/**
	 * A person saved role or pair on this site (AB_MCP_Staging::save(), under
	 * OPTION_LOCK): the secret of a copy goes, and where it reads back as
	 * gone, the row of the try and the mark (finish(); M3: the mark stays
	 * with its word until then). The mark of this address and every mark
	 * where own() is unclear stay.
	 */
	public static function settled() {
		$mark = self::mark();
		$own  = self::own();
		if ( ! is_array( $mark ) || '' === $own || self::is_origin( $own, $mark ) ) {
			return;
		}
		self::finish();
	}

	/**
	 * A person changed the role or the pair of this site, or removed the
	 * pair (AB_MCP_Staging, under OPTION_LOCK, before anything is written):
	 * a preparation of this site that waits for its copy is withdrawn (H1),
	 * the secret first, then the mark of this address, each read back past
	 * every cache; a copy made before can couple no more. A noting that still
	 * goes on for one (AB_MCP_Sync_Start) ends with it, else its page would
	 * go on by itself to a new secret over this decision. The secret and
	 * the mark of another origin are those of a copy (settled()). Where
	 * own() is unclear (same_db, or the row home does not read) whose they
	 * are cannot be told: every one goes; a row that does not read is never
	 * a success (H1 of the confirmation).
	 *
	 * @return bool Whether none of them reads back.
	 */
	public static function withdraw() {
		$own  = self::own();
		$any  = '' === $own;
		$prep = self::prep();
		$mark = self::mark();
		if ( false === $prep || false === $mark ) {
			return false;
		}
		if ( is_array( $prep ) && ( $any || self::is_origin( $own, $prep ) ) && ! self::drop( self::OPTION_SECRET ) ) {
			return false;
		}
		if ( is_array( $mark ) && ( $any || self::is_origin( $own, $mark ) ) && ! self::drop( self::OPTION_MARK ) ) {
			return false;
		}
		require_once __DIR__ . '/class-sync-start.php';
		return self::drop( AB_MCP_Sync_Start::OPTION_TAKING );
	}

	/**
	 * GET_LOCK for the report of this site, never waiting; its name carries
	 * the database and $wpdb->options (two prefixes in one database are two
	 * sites). Writes nothing.
	 *
	 * @return string|null The name, null where another request holds it or
	 *                     the server grants none.
	 */
	private static function report_lock() {
		global $wpdb;
		$db   = isset( $wpdb->dbname ) ? (string) $wpdb->dbname : ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' );
		$name = 'ab_mcp_sync_copy_' . md5( $db . '|' . (string) $wpdb->options );
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ? $name : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, no table.
	}

	/**
	 * @param string $name The name report_lock() gave.
	 */
	private static function report_unlock( $name ) {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a named lock, no table.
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
		$claim  = array() === $query ? self::read_claim( $header ) : null;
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
	 * read again past every cache. The same header that finds its receipt
	 * gets its answer again only where the key it named is the anchor now
	 * (a change that was undone, or a next part left, is no ok); else, with
	 * the secret still there, the receipt goes and the report is taken anew,
	 * and without it there is silence (not yet; the copy tries again).
	 * Another header with the tag of the receipt gets used. The secret is
	 * taken only before its end, checked here on the row read now (H2),
	 * whatever tidy() read.
	 *
	 * @param array  $claim The report, read (read_claim()).
	 * @param string $sum   SHA-256 of the header as sent.
	 * @return WP_REST_Response|null
	 */
	private static function answer_locked( array $claim, $sum ) {
		$done = self::receipt();
		if ( false === $done ) {
			return null;
		}
		if ( is_array( $done ) && $done['until'] >= time() && hash_equals( $done['tag'], $claim['tag'] ) ) {
			// A report that broke off after its receipt: (d) and (e) now (A3),
			// on anchor and pair read once under the lock; where they do not
			// read or settle, not yet, and the receipt stays (H3 and HOCH of
			// the confirmation: a pair read stale never takes it away).
			$stand = AB_MCP_Sync_Anchor::settle();
			if ( false === $stand ) {
				return null;
			}
			$active = AB_MCP_Sync_Anchor::active( $stand );
			$same   = hash_equals( $done['claim'], $sum );
			if ( ! $same || ( null !== $active && $claim['key_id'] === $active['key_id'] ) ) {
				if ( $same && ! self::bound( $done['start'], $claim['source_id'] ) ) {
					return null;
				}
				self::tidy();
				return self::respond(
					$same
						? (array) json_decode( $done['answer'], true )
						: array(
							'result' => 'used',
							'claim'  => $sum,
							'mac'    => $done['used'],
						)
				);
			}
			// Not the anchor: no ok. With the secret, the receipt goes and the
			// report is taken anew below; else not yet.
			if ( ! is_array( self::prep() ) || ! self::drop( self::OPTION_DONE ) ) {
				return null;
			}
		}
		if ( self::tidy() ) {
			return null;
		}
		$prep = self::prep();
		$own  = self::own();
		if ( ! is_array( $prep ) || $prep['until'] < time() || '' === $own || $own !== $claim['to'] || bin2hex( $own ) !== $prep['origin'] || AB_MCP_Staging::ROLE_PRODUCTION !== self::role() ) {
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
			'key_id' => $claim['key_id'],
			'until'  => $prep['until'],
			'start'  => $prep['start'],
		);
		$write   = static function () use ( $receipt ) {
			return self::put_receipt( $receipt );
		};
		if ( ! self::couple( $claim, $prep, $write ) ) {
			return null;
		}
		if ( ! self::bound( $prep['start'], $claim['source_id'] ) ) {
			return null;
		}
		// Gone only where it reads back as no row; else ok all the same, and
		// tidy() removes it again (A2, N3).
		self::drop( self::OPTION_SECRET );
		return self::respond( (array) json_decode( $answer, true ) );
	}

	/**
	 * The state noted before the secret bound to the copy that reported with
	 * it, for it is the one this copy began from; read back. No ok before it:
	 * where the request ended after its receipt or the row was not written,
	 * the same report binds it as it comes again (the receipt names it).
	 *
	 * @param string $start     The group of the state, or ''.
	 * @param string $source_id The source of the copy.
	 * @return bool
	 */
	private static function bound( $start, $source_id ) {
		require_once __DIR__ . '/class-sync-start.php';
		return AB_MCP_Sync_Start::bind( $start, $source_id );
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
	 * stands); false then, and the secret stays. At the same address (b) must
	 * have written the record anew (M2): a record unchanged is a write that
	 * did not go through, undone before the old key is retired (M1). The
	 * undo checks what it does: next goes first, read back (withdraw()), and
	 * only where it is gone the receipt goes too; where next stays, so does
	 * the receipt, and a report that finds it gets ok only where that next
	 * holds (answer_locked(), M3). Every check after (b) reads anchor and
	 * pair once (AB_MCP_Sync_Anchor::stand()), and role and pair are
	 * written on the settings as stored (fresh()). After (e) true only
	 * where the new key reads back as the anchor; else false, the receipt
	 * and the secret stay, and the next report of the same header finds
	 * them (not yet). Up to (b) the old anchor holds, from (b) on the new
	 * one: an abort leaves one of the two, never none.
	 *
	 * The same change for a pairing code a person pasted (K5, H8: via code,
	 * couple_code()): next via code (AB_MCP_Sync_Anchor::confirm_from_code()),
	 * the pair with the source code where the code named this live site,
	 * else code_unbound (H3), $receipt what the caller gives (true
	 * where there is nothing to check), the undo never touches the receipt
	 * of a copy (OPTION_DONE), and (e) takes the prepared part away too.
	 *
	 * @param array    $claim   The report, checked: from, source_id, key_id, public_key; live for a code.
	 * @param array    $prep    The secret as stored (prep()): user_id, until.
	 * @param callable $receipt Writes the receipt and reads it back; gives bool.
	 * @param string   $via     copy, or code (couple_code()).
	 * @return bool Whether the report is taken (the receipt stands).
	 */
	private static function couple( array $claim, array $prep, callable $receipt, $via = 'copy' ) {
		$copy = 'copy' === $via;
		// The address as save() stores it and as the record reads it again
		// (AB_MCP_Staging::record() reads no other), so the pair written at
		// (b) is the one next names (N1).
		$partner = AB_MCP_Staging::normalize_url( $claim['from'] );
		$image   = self::options();
		if ( null === $image || '' === $partner || AB_MCP_Staging::normalize_url( $partner ) !== $partner || ! isset( $image[ AB_MCP_Staging::KEY ] ) ) {
			return false;
		}
		$record = $image[ AB_MCP_Staging::KEY ];
		$undo   = static function () use ( $record, $copy ) {
			$now = self::options();
			if ( ! isset( $now[ AB_MCP_Staging::KEY ] ) || $record !== $now[ AB_MCP_Staging::KEY ] ) {
				self::fresh();
				AB_MCP_Settings::set( AB_MCP_Staging::KEY, $record );
				$now = self::options();
				// Not back: next stays, so active() holds for the pair that
				// stands, as after an abort past (b).
				if ( ! isset( $now[ AB_MCP_Staging::KEY ] ) || $record !== $now[ AB_MCP_Staging::KEY ] ) {
					return false;
				}
			}
			// next first: only where it reads back as gone, the receipt goes
			// too, so the two stand or go together (see above, M3); a code
			// has none (P1-N5 of K5).
			if ( AB_MCP_Sync_Anchor::withdraw() && $copy ) {
				self::drop( self::OPTION_DONE );
			}
			return false;
		};
		$old = $copy ? AB_MCP_Sync_Anchor::confirm_from_copy( $claim, $partner, $prep['user_id'] ) : AB_MCP_Sync_Anchor::confirm_from_code( $claim, $partner, $prep['user_id'] );
		if ( false === $old ) {
			return false;
		}
		if ( null === $old ) {
			return $undo();
		}
		self::fresh();
		$source = $copy ? AB_MCP_Staging::SOURCE_COPY : ( empty( $claim['live'] ) ? AB_MCP_Staging::SOURCE_CODE_UNBOUND : AB_MCP_Staging::SOURCE_CODE );
		$saved  = AB_MCP_Staging::save_locked( AB_MCP_Staging::ROLE_PRODUCTION, $partner, AB_MCP_Staging::ROLE_STAGING, $prep['user_id'], $source );
		$stand  = AB_MCP_Sync_Anchor::stand();
		$now    = false === $stand ? null : $stand['record'];
		$pair   = isset( $now['pair'] ) ? $now['pair'] : null;
		$active = false === $stand ? null : AB_MCP_Sync_Anchor::active( $stand );
		if ( is_wp_error( $saved ) || $record === $now || ! is_array( $pair ) || ! isset( $pair['partner_url'], $pair['source'] ) || $partner !== $pair['partner_url'] || $source !== $pair['source'] || null === $active || $claim['key_id'] !== $active['key_id'] ) {
			return $undo();
		}
		if ( true !== call_user_func( $receipt ) || ( '' !== $old && $claim['key_id'] !== $old && ! AB_MCP_Sync_Anchor::retire( $old ) ) ) {
			return $undo();
		}
		$stand  = AB_MCP_Sync_Anchor::settle( ! $copy );
		$active = AB_MCP_Sync_Anchor::active( false === $stand ? AB_MCP_Sync_Anchor::stand() : $stand );
		// Only now what is known of the copy of the old pair goes: undo() needs it.
		if ( class_exists( 'AB_MCP_Sync_Pickup' ) ) {
			AB_MCP_Sync_Pickup::forget_board();
		}
		return null !== $active && $claim['key_id'] === $active['key_id'];
	}

	/**
	 * Pair this site with the staging site of a pairing code a person pasted
	 * in wp-admin, and confirm its key (K5, the rest of the handler of
	 * «Save and fetch»): the change of couple() via code, under the lock its
	 * caller holds (AB_MCP_Staging::locked(); none of its own, A4), which has
	 * checked the code there (AB_MCP_Sync_Anchor::check_code()) and stored a
	 * role (couple() needs one). Refused with nothing written: a token or no
	 * manage_options (person, as prepare()). Where that key is the anchor of
	 * this very pair already (a second click), nothing is written and there
	 * is no new print; only a preparation of a copy that waits here is
	 * withdrawn, as by every code (AB_MCP_Staging::withdraw_copy()). After a
	 * change that went through, the mark of a copy goes as after save()
	 * (settled()).
	 *
	 * @param array         $key     The key as check_code() gives it: site, source_id, key_id, public_key.
	 * @param int           $user_id Who pasted the code.
	 * @param callable|null $receipt (c) of the change, before the old key is retired; gives true
	 *                               where it holds. Null: nothing to check.
	 * @return array{written:bool}|WP_Error written false where the key was the anchor of
	 *                                      the pair already; the refusal of withdraw_copy(),
	 *                                      or AB_MCP_Sync_Anchor::write_failed() where the change
	 *                                      did not go through (also where $receipt gave false).
	 */
	public static function couple_code( array $key, $user_id, $receipt = null ) {
		$user_id = (int) $user_id;
		if ( '' !== AB_MCP_Auth::current_token_hash() || $user_id < 1 || ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_person', self::said( 'ab_mcp_sync_copy_person' ) );
		}
		self::fresh();
		$partner = AB_MCP_Staging::normalize_url( isset( $key['site'] ) ? $key['site'] : '' );
		$stand   = AB_MCP_Sync_Anchor::settle();
		$active  = false === $stand ? null : AB_MCP_Sync_Anchor::active( $stand );
		if ( null !== $active && $partner === $stand['partner'] && isset( $key['key_id'] ) && $key['key_id'] === $active['key_id'] ) {
			$withdrawn = AB_MCP_Staging::withdraw_copy();
			return is_wp_error( $withdrawn ) ? $withdrawn : array( 'written' => false );
		}
		$claim = array(
			'from'       => $partner,
			'source_id'  => isset( $key['source_id'] ) ? $key['source_id'] : '',
			'key_id'     => isset( $key['key_id'] ) ? $key['key_id'] : '',
			'public_key' => isset( $key['public_key'] ) ? $key['public_key'] : '',
			// Whether the code named this live site (check_code() refused one
			// that names another): only then the pair counts with REQUIRE (H3).
			'live'       => isset( $key['live'] ),
		);
		$check = null !== $receipt ? $receipt : static function () {
			return true;
		};
		if ( ! is_callable( $check ) || ! self::couple( $claim, array( 'user_id' => $user_id ), $check, 'code' ) ) {
			return AB_MCP_Sync_Anchor::write_failed();
		}
		self::settled();
		return array( 'written' => true );
	}

	/**
	 * «Save and fetch» on the live site (K5, the handler
	 * admin_post_ab_mcp_staging_code): the code a person pasted in wp-admin,
	 * checked before anything is written (AB_MCP_Sync_Anchor::check_code(),
	 * so a bad code costs no pair and no anchor) and again under the lock
	 * of AB_MCP_Staging::locked(); where no role is stored, the role
	 * production first (P1-H1, as prepare_locked(): couple() needs a
	 * record); then couple_code(). Where this site has a pair or a valid
	 * anchor, the code replaces it (the page says so before the click), and
	 * the receipt of the change is fetching with the new key
	 * (AB_MCP_Sync_Pickup::begin()): the old key is retired only once that
	 * went through, that is fetching ended or took at least one package over
	 * (fetched(), H1 of the fix), else undo() leaves the old pair and its
	 * anchor, read back (not_replaced(), H2), and the page says so before
	 * the sentence of the fetching, with the way to paste the code again.
	 * Where the fetcher of the plugin would ask the staging site of the code
	 * over http, the change does not begin (it asks over https only). The
	 * form carries the pair and the key it showed (shown(), H4): where they
	 * changed since, nothing is saved. Without a pair, and where the key was
	 * the anchor of this pair already, fetching begins after the lock; a
	 * fetching that fails does not take the saving back (M6). What the page
	 * says after a pair stands names the staging site of the code. Refused
	 * with nothing written: a token or no manage_options.
	 *
	 * @param mixed       $code    The code as entered.
	 * @param int         $user_id Who pasted it.
	 * @param object|null $fetcher See AB_MCP_Sync_Pickup::begin().
	 * @param string|null $shown   What shown() gave as the page showed the form; null checks nothing.
	 * @return string|WP_Error What the page says, each refusal with its way.
	 */
	public static function save_code( $code, $user_id, $fetcher = null, $shown = null ) {
		$user_id = (int) $user_id;
		if ( '' !== AB_MCP_Auth::current_token_hash() || $user_id < 1 || ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'ab_mcp_sync_copy_person', self::said( 'ab_mcp_sync_copy_person' ) );
		}
		$key = AB_MCP_Sync_Anchor::check_code( $code );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$fetched = null;
		$done    = AB_MCP_Staging::locked(
			static function () use ( $code, $user_id, $fetcher, $shown, &$fetched ) {
				return self::save_code_locked( $code, $user_id, $fetcher, $shown, $fetched );
			}
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$said = true === $done ? $fetched : AB_MCP_Sync_Pickup::begin( true, $fetcher );
		/* translators: %s: address of the staging site the pairing code names. */
		$paired = sprintf( __( 'This site is paired with the staging site %s.', 'alphabridge-mcp' ), AB_MCP_Staging::normalize_url( $key['site'] ) );
		return is_wp_error( $said ) ? new WP_Error( $said->get_error_code(), $paired . ' ' . self::why( $said, $key ), $said->get_error_data() ) : $paired . ' ' . $said;
	}

	/**
	 * The pair and the key the form «Save and fetch» shows (H4 of the fix):
	 * '' where this site has neither, else a print of the pair (address,
	 * source, who, when) and the key id of the active anchor. The form
	 * carries it, and save_code() compares it under the lock with the stand
	 * read then.
	 *
	 * @param array|false|null $stand What AB_MCP_Sync_Anchor::stand() gave; null reads the cache.
	 * @return string
	 */
	public static function shown( $stand = null ) {
		if ( false === $stand ) {
			return 'unread';
		}
		$pair   = null === $stand ? AB_MCP_Staging::record()['pair'] : AB_MCP_Staging::record( is_array( $stand['record'] ) ? $stand['record'] : array() )['pair'];
		$active = AB_MCP_Sync_Anchor::active( $stand );
		if ( null === $pair && null === $active ) {
			return '';
		}
		$seen = array(
			null === $pair ? null : array( $pair['partner_url'], $pair['source'], $pair['user_id'], $pair['at'] ),
			null === $active ? null : $active['key_id'],
		);
		return substr( hash( 'sha256', (string) wp_json_encode( $seen ) ), 0, 16 );
	}

	/**
	 * save_code() under the lock, the state read again past every cache.
	 *
	 * @param mixed                $code    See save_code().
	 * @param int                  $user_id See save_code().
	 * @param object|null          $fetcher See save_code().
	 * @param string|null          $shown   See save_code().
	 * @param string|WP_Error|null $fetched What fetching said where it was the receipt.
	 * @return bool|WP_Error true where the code replaced a pair and fetching went
	 *                       through (it said $fetched); false where fetching is to begin.
	 */
	private static function save_code_locked( $code, $user_id, $fetcher, $shown, &$fetched ) {
		self::fresh();
		$key = AB_MCP_Sync_Anchor::check_code( $code );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$was = AB_MCP_Sync_Anchor::stand();
		if ( null !== $shown && ! hash_equals( self::shown( $was ), (string) $shown ) ) {
			// The pair or the key changed since the page showed the form (H4):
			// nothing is saved, and the page says what stands now.
			$now  = false === $was ? null : AB_MCP_Staging::record( is_array( $was['record'] ) ? $was['record'] : array() )['pair'];
			$text = __( 'Nothing was saved: the pair of this site or its key changed since this page was opened.', 'alphabridge-mcp' );
			if ( null !== $now ) {
				$text .= ' ' . self::replaces( $now['partner_url'] );
			}
			return new WP_Error( 'ab_mcp_sync_copy_shown', $text . ' ' . __( 'Open the page AlphaBridge → Staging again to see the pair as it is now, then paste the code there and click Save and fetch.', 'alphabridge-mcp' ) );
		}
		$role = self::role();
		if ( null === $role ) {
			return new WP_Error( 'ab_mcp_sync_copy_store', self::said( 'ab_mcp_sync_copy_store' ) );
		}
		if ( AB_MCP_Staging::ROLE_PRODUCTION !== $role ) {
			// This call holds OPTION_LOCK, which save() takes: its body (A4).
			$saved = AB_MCP_Staging::save_locked( AB_MCP_Staging::ROLE_PRODUCTION, '', null, $user_id, AB_MCP_Staging::SOURCE_FORM );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( AB_MCP_Staging::ROLE_PRODUCTION !== self::role() ) {
				return new WP_Error( 'ab_mcp_sync_copy_store', self::said( 'ab_mcp_sync_copy_store' ) );
			}
		}
		$pair    = AB_MCP_Staging::record()['pair'];
		// A valid anchor needs this pair (AB_MCP_Sync_Anchor::partner()).
		$replace = null !== $pair;
		$site    = AB_MCP_Staging::normalize_url( $key['site'] );
		$active  = false === $was ? null : AB_MCP_Sync_Anchor::active( $was );
		$same    = null !== $active && $site === $was['partner'] && $key['key_id'] === $active['key_id'];
		if ( $replace && ! $same && ( null === $fetcher || $fetcher instanceof AB_MCP_Sync_Fetcher ) && 0 !== strpos( $site, 'https://' ) ) {
			// The fetcher of the plugin asks over https only (MITTEL 2 of
			// the fix): fetching with the new key could not go through, so
			// the change does not begin (a second click of the key that is
			// the anchor of this pair already changes nothing anyway).
			$https = AB_MCP_Sync_Fetcher::refusal( 'ab_mcp_sync_not_https', $site );
			return new WP_Error( $https->get_error_code(), self::stays( $pair ) . ' ' . $https->get_error_message(), $https->get_error_data() );
		}
		$taken   = null;
		$receipt = ! $replace ? null : static function () use ( $fetcher, &$fetched, &$taken ) {
			$fetched = AB_MCP_Sync_Pickup::begin( true, $fetcher );
			$taken   = self::fetched();
			return $taken;
		};
		$was     = $replace ? AB_MCP_Sync_Anchor::stand() : $was;
		$coupled = self::couple_code( $key, $user_id, $receipt );
		if ( $replace && is_wp_error( $coupled ) ) {
			return self::not_replaced( $coupled, $was, $key, $pair, false === $taken ? $fetched : null );
		}
		if ( is_wp_error( $coupled ) ) {
			return $coupled;
		}
		return $replace && $coupled['written'];
	}

	/**
	 * Whether fetching with the new key went through as far as the receipt
	 * of the change of a pairing code needs (H1 of the fix): it ended, or it
	 * took at least one package of the staging site over. Read from the
	 * state the pickup keeps, nothing stored besides; a sentence of the
	 * pickup alone (its time ran out) is no receipt.
	 *
	 * @return bool
	 */
	private static function fetched() {
		$state = AB_MCP_Sync_Pickup::state();
		return null !== $state && ( 'done' === $state['stage'] || $state['packages'] > 0 );
	}

	/**
	 * The code did not replace the pair (couple_code() refused): undo() of
	 * couple() ran, read back here on the stand past every cache (H2 of the
	 * fix). Back in full (the record as before, no next part, and the key
	 * that held before holds again): the old pair stays, and the page says
	 * so with what fetching said and the way to paste the code again
	 * (MITTEL 1); a refusal before the receipt as couple_code() gave it.
	 * Not read back so (the stand before or now did not read, or a write,
	 * withdraw() or retire() of the change did not go through): which pair
	 * and key stand is unclear, so nothing is retired or withdrawn here (on
	 * a stand not read for sure that could cost the only anchor that holds,
	 * or retire the old key itself), and the page says so with the way out:
	 * a new key on the staging site of the code, its new code pasted here
	 * (Weg A of the fix).
	 *
	 * @param WP_Error             $coupled What couple_code() gave.
	 * @param array|false          $was     The stand before the change.
	 * @param array                $key     The code, checked.
	 * @param array                $pair    The pair before the change.
	 * @param string|WP_Error|null $fetched What fetching said where it was the receipt and
	 *                                      refused; null where the change failed otherwise.
	 * @return WP_Error
	 */
	private static function not_replaced( WP_Error $coupled, $was, array $key, array $pair, $fetched ) {
		$now  = AB_MCP_Sync_Anchor::stand();
		$old  = false === $was ? null : AB_MCP_Sync_Anchor::active( $was );
		$held = false === $now ? null : AB_MCP_Sync_Anchor::active( $now );
		$back = false !== $was && false !== $now && $was['record'] === $now['record'] && null === $now['next'] && ( null === $old ? null === $held : null !== $held && $old['key_id'] === $held['key_id'] );
		if ( ! $back ) {
			/* translators: %s: address of the staging site the pairing code names. */
			$text = sprintf( __( 'The code did not replace the pair, and taking the change back could not be confirmed, so which pair and key stand now is unclear and no key was withdrawn here: on the staging site %s, click «Renew the key» under «Key of this staging site» on its page AlphaBridge → Staging, then paste its new pairing code on this page and click Save and fetch.', 'alphabridge-mcp' ), AB_MCP_Staging::normalize_url( $key['site'] ) );
			return new WP_Error( 'ab_mcp_sync_copy_undo', $text, array( 'option' => AB_MCP_Sync_Anchor::OPTION ) );
		}
		if ( null === $fetched ) {
			return $coupled;
		}
		$why  = is_wp_error( $fetched ) ? self::why( $fetched, $key ) : __( 'Fetching with the key of the code took no package of the staging site over within one click.', 'alphabridge-mcp' );
		$text = self::stays( $pair ) . ' ' . $why . ' ' . sprintf(
			/* translators: %s: address of the staging site the pairing code names. */
			__( 'So the code of %s did not replace that pair: once that is fixed, paste the code again on the page AlphaBridge → Staging and click Save and fetch; Continue fetching would go on with the old pair.', 'alphabridge-mcp' ),
			AB_MCP_Staging::normalize_url( $key['site'] )
		);
		return new WP_Error( is_wp_error( $fetched ) ? $fetched->get_error_code() : 'ab_mcp_sync_copy_not_fetched', $text, is_wp_error( $fetched ) ? $fetched->get_error_data() : null );
	}

	/**
	 * Why fetching with a code failed, in the words of that code. One that
	 * names no live site: its copy knows none, so it takes no order
	 * (AB_MCP_Sync_Order::proven()), until a person enters the address there.
	 * One whose key the copy has replaced since (key): it is to be copied
	 * again; that the copy is not connected (said()) would speak of the pair
	 * that stays. Else what the fetching said.
	 *
	 * @param WP_Error $fetched What the fetching said.
	 * @param array    $key     The code, checked.
	 * @return string
	 */
	private static function why( WP_Error $fetched, array $key ) {
		if ( ! isset( $key['live'] ) ) {
			/* translators: %s: address of this live site. «the address of the other site» and «Save» are the field and the button of the form «Role of this site». */
			return sprintf( __( 'The code names no live site. On the staging copy, on its page AlphaBridge → Staging, enter %s as the address of the other site and click Save, then copy its new pairing code.', 'alphabridge-mcp' ), AB_MCP_Sync_Key::site_form( home_url() ) );
		}
		return 'ab_mcp_sync_pickup_key' === $fetched->get_error_code() ? __( 'The key of the staging site is not the one this site confirmed: copy the pairing code of the staging site again from its page AlphaBridge → Staging, paste it here on the page AlphaBridge → Staging and click Save and fetch.', 'alphabridge-mcp' ) : $fetched->get_error_message();
	}

	/**
	 * The sentence that this site stays paired with the staging site it was.
	 *
	 * @param array $pair The pair as AB_MCP_Staging::record() gives it.
	 * @return string
	 */
	private static function stays( array $pair ) {
		/* translators: %s: address of the staging site this site stays paired with. */
		return sprintf( __( 'Nothing was changed: this site stays paired with %s.', 'alphabridge-mcp' ), $pair['partner_url'] );
	}

	/**
	 * Sentence (a) of «Save and fetch» where this site has a pair (K5): the
	 * code replaces it, the old key goes only once fetching works.
	 *
	 * @param string $address The staging site of the pair.
	 * @return string
	 */
	public static function replaces( $address ) {
		/* translators: %s: address of the staging site this site is paired with. */
		return sprintf( __( 'Save and fetch replaces the pair with the staging site %s, and a key confirmed for it, with the site and the key of the code; the old key is withdrawn only once fetching with the new one works.', 'alphabridge-mcp' ), $address );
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
	private static function read_claim( $header ) {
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
	 * of AB_MCP_Sync_Key::site_form(), only where it reads and names the
	 * website of site_form( home_url() ) (same()); else '' (unclear: same_db,
	 * G1, G2). Where the two differ in the scheme, the https address.
	 *
	 * @return string
	 */
	public static function own() {
		$row  = AB_MCP_Sync_Order::row_read( 'home' );
		$form = is_string( $row ) ? AB_MCP_Sync_Key::site_form( $row ) : '';
		$here = AB_MCP_Sync_Key::site_form( home_url() );
		if ( ! self::same( $form, $here ) ) {
			return '';
		}
		return 0 === strpos( $form, 'https://' ) ? $form : $here;
	}

	/**
	 * Do two addresses, as AB_MCP_Sync_Key::site_form() writes them, name one
	 * website? The same address, or one that differs only in http:// against
	 * https:// and has no port of its own: WordPress gives home_url() the
	 * https of a request over https also where the row home says http://, and
	 * the scheme of the row in every other request (cron, the command line).
	 * Every other difference is another website.
	 *
	 * @param string $a Address.
	 * @param string $b Address.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		$https = static function ( $form ) {
			return preg_replace( '~^http://(?=[^/:]+(?:/|\z))~', 'https://', $form );
		};
		return '' !== $a && $https( $a ) === $https( $b );
	}

	/**
	 * Is an address of this site the origin a preparation names (same())? The
	 * one question whether this is the live site or its copy, also for the
	 * noting of its state before (AB_MCP_Sync_Start::taking()). The report
	 * itself is held to the byte (answer(), answer_locked()): it is taken
	 * where the address this request came to is the one it names.
	 *
	 * @param string $form The address, own() or site_form( home_url() ).
	 * @param array  $row  The mark, the secret or the noting, with its origin.
	 * @return bool
	 */
	public static function is_origin( $form, array $row ) {
		return is_string( $row['origin'] ) && 1 === preg_match( '/^(?:[0-9a-f]{2})+\z/', $row['origin'] ) && self::same( $form, hex2bin( $row['origin'] ) );
	}

	/**
	 * The secret as stored, past every cache: the row, null for none (or one
	 * not as prepare() writes it), false where it does not read.
	 *
	 * @return array{secret:string,origin:string,user_id:int,at:int,until:int,start:string}|null|false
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
		// A secret of a version before it names no state.
		return $ok ? array( 'start' => is_string( $row['start'] ?? null ) ? $row['start'] : '' ) + $row : null;
	}

	/**
	 * The receipt as stored, past every cache: the row, null for none, false
	 * where it does not read or is not as answer_locked() writes it (then
	 * nothing is taken). A receipt without key_id (written before it named
	 * the key, a32025da) counts as past its end, so tidy() takes it away
	 * (5 of Beh-3). One of a version before it names no state.
	 *
	 * @return array{tag:string,claim:string,answer:string,used:string,from:string,key_id:string,until:int,start:string}|null|false
	 */
	private static function receipt() {
		$row = self::row( self::OPTION_DONE );
		if ( ! is_array( $row ) ) {
			return null === $row ? null : false;
		}
		if ( ! array_key_exists( 'key_id', $row ) ) {
			$row = array(
				'key_id' => '',
				'until'  => 0,
			) + $row;
		}
		$ok = isset( $row['tag'], $row['claim'], $row['answer'], $row['used'], $row['from'], $row['key_id'], $row['until'] )
			&& is_string( $row['key_id'] ) && is_string( $row['tag'] ) && 1 === preg_match( self::HEX64, $row['tag'] )
			&& is_string( $row['claim'] ) && 1 === preg_match( self::HEX64, $row['claim'] )
			&& is_string( $row['used'] ) && 1 === preg_match( self::HEX64, $row['used'] )
			&& is_string( $row['answer'] ) && is_string( $row['from'] ) && is_int( $row['until'] );
		return $ok ? array( 'start' => is_string( $row['start'] ?? null ) ? $row['start'] : '' ) + $row : false;
	}

	/**
	 * The mark, past every cache: origin and until, null for none, false
	 * where its row does not read.
	 *
	 * @return array{origin:string,until:int}|null|false
	 */
	private static function mark() {
		$mark = self::row( self::OPTION_MARK );
		if ( false === $mark ) {
			return false;
		}
		return is_array( $mark ) && isset( $mark['origin'], $mark['until'] ) && is_string( $mark['origin'] ) && is_int( $mark['until'] ) ? $mark : null;
	}

	/**
	 * The role stored now, past every cache: its value, '' for none and for
	 * a role not confirmed at this address (AB_MCP_Settings::staging_inherited(),
	 * as AB_MCP_Staging::record() reads it: after a push of the copy to the
	 * live site, «Make a staging copy» goes the way of an unconfirmed site),
	 * null where the settings do not read.
	 *
	 * @return string|null
	 */
	private static function role() {
		return self::role_in( self::staged() );
	}

	/**
	 * role() in a record that was read already.
	 *
	 * @param array|null|false $staged The record (staged()).
	 * @return string|null
	 */
	private static function role_in( $staged ) {
		if ( false === $staged ) {
			return null;
		}
		if ( AB_MCP_Settings::staging_inherited( (array) $staged ) ) {
			return '';
		}
		return isset( $staged['role']['value'] ) && is_string( $staged['role']['value'] ) ? $staged['role']['value'] : '';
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
