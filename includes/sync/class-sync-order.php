<?php
/**
 * The way the production site fetches from its staging site without an AI
 * connection (T5, the pickup, part P1): the route alphabridge/v1/staging-order
 * of the staging site. No route of WordPress: serve() answers on
 * rest_pre_dispatch, beside the route of the chunks (AB_MCP_Sync_Grant).
 *
 * The way. The production site opens an order (32 hex, once, a short time)
 * and asks GET <staging>/staging-order?order=… with a secret of 32 bytes in
 * the header X-AlphaBridge-Order-Secret (64 hex, never in the address).
 * proven() answers every request that is not exactly right as WordPress
 * answers a route it does not know (rest_no_route, the request goes on): GET
 * without a body, the one parameter order (rest_route aside, which routed
 * it), the header, the confirmed role staging site with a pair and a key;
 * then, under a lock of the database (one at a time), an order never seen
 * before (SHA-256 of the last ones, SEEN_TTL) and at most RATE questions
 * without a valid sheet in RATE_WINDOW (an order the production site
 * confirmed does not count); then the question back to the address stored in the pair,
 * GET <live>/?rest_route=/alphabridge/v1/staging-order-of&order=… (TIMEOUT,
 * MAX_BYTES, no redirect followed, AB_MCP_Outbound::get_partner()). The
 * production site gives its order sheet (FORMAT) once: exactly the fields
 * FIELDS, both addresses as stored, the key id of its anchor, a time a
 * little ahead, and secret = SHA-256 of the header as sent (64 hex text),
 * compared with hash_equals(). Anything else: rest_no_route.
 *
 * Who may order. The confirmed pair is the permission (decision of the
 * Steuerung 16.12. 10:30:20: no extra click), with the account that
 * confirmed it on this site (its user_id in the record of the pair), while
 * the pair stands and while that account exists and has manage_options at
 * that moment. A person can switch fetching off (forbid(): OPTION_OFF,
 * bound to the value AB_MCP_Staging::bind() has now) and on again (allow():
 * OPTION_ON, the same binding; from then on with the account of that person
 * while it has manage_options).
 *
 * After the question back only a code of CODES, with 409 (decision A5): the
 * production site never shows text of the staging site. Then the package:
 * AB_MCP_Sync_Export::make_for_pair() under the account of the permission,
 * the switch around it alone and back in finally (no cookie, no nonce, no
 * session); with write access on and off (part K3 of «Einrichtung»: the AI
 * connection stays refused with it off; mode stays in CODES for a staging
 * site of an older version). An order is for the inventory or the
 * environment (a series, each package with the cursor of the one before;
 * the environment always with the file lists of the attachments, which a
 * production site that orders it takes: E3 of «Pro-Klick»), or for the
 * objects, the files of attachments or the files of units of code a report
 * of the production site named (its report_hash and refs; code only where
 * a packer of code makes it here, else code_none, as where no file of the
 * units could be packed). A chunk goes out (gives()): of a package this
 * route made only while fetching is not switched off and its mark holds
 * bind() as it is now; of any other only with write access on. A switch
 * that does not read counts as off (row_read()).
 * An order of copy (R1, R3a) makes no package: it is for the state of «Show
 * the copy to someone» and of the «Restore points» on this copy, or names one
 * of the steps of AB_MCP_Copy_Board, with the state its page showed. Everything
 * is asked before the step, at one place (cleared()), and nothing after it.
 * Each package this route made is marked (OPTION_MADE); the export quota
 * (three open exports of an account) is made room for by removing marked
 * packages only, never the one a cursor of this order continues, never a
 * package of an AI connection; switching off removes every marked package,
 * a new pair or a new role every one marked for another bind()
 * (AB_MCP_Protected_Store::remove()). After make() the package is marked,
 * then the switch and bind() are read again past every cache; switched off
 * or another pair, the package goes too.
 *
 * Locks, seen orders, rate and marks are rows of the options table read and
 * written through $wpdb only, never through the options API (no object
 * cache in between); the lock is taken with INSERT IGNORE as
 * AB_MCP_OAuth::well_known_lock() does, an expired one taken over only by a
 * conditional UPDATE, freed only by a conditional DELETE of its own token.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Order
 */
final class AB_MCP_Sync_Order {

	/** The route of the orders, under the namespace of the plugin. */
	const ROUTE = '/staging-order';

	/** The route of the order sheet on the production site (T5, part P2). */
	const LIVE_ROUTE = '/staging-order-of';

	/** The format of the order sheet. */
	const FORMAT = 'ab-sync-order/1';

	/** The header that carries the secret of the order (64 hex). */
	const HEADER = 'X-AlphaBridge-Order-Secret';

	/** The header of the order that announces what the production site takes besides (ACCEPTED), read only after proven(). */
	const ACCEPTS = 'X-AlphaBridge-Order-Accepts';

	/** What an announcement may name, its value after trim() exactly one of them: the time of the last save on the lines, also on one a credential holds. */
	const ACCEPTED = array( 'modified' );

	/** The header that announces, with the value 1, that the production site takes the hash of each widget of an area besides, and which plugins and themes were deleted on staging (AB_MCP_Sync_Gone::units()); one of its own, as ACCEPTS is read as a whole. */
	const WIDGETS = 'X-AlphaBridge-Order-Widgets';

	/** The header that announces, with the value 1, that the production site writes rows of a theme that hold a header image, so that the menus and the additional CSS beside it are read (AB_MCP_Sync_Db_Kind::header_rows()). */
	const HEADER_ROWS = 'X-AlphaBridge-Order-Header-Rows';

	/** The header that announces, with the value 1, that the production site takes the forms of other plugins an object shows (AB_MCP_Sync_Forms). */
	const FORMS = 'X-AlphaBridge-Order-Forms';

	/** The header that announces, as words with a comma between them (READ), what else the production site reads as objects of its own. */
	const READS = 'X-AlphaBridge-Order-Reads';

	/** The words of READS: the popups of Popup Maker (AB_MCP_Sync_Popups). */
	const READ = array( 'popups' );

	/** The header that announces, with the value 1, that the production site writes what a person translated by hand with TranslatePress (AB_MCP_Sync_Translations). */
	const TRANSLATIONS = 'X-AlphaBridge-Order-Translations';

	/** Fetching switched off by a person: bind, at, user_id; no autoload. */
	const OPTION_OFF = 'ab_mcp_sync_order_off';

	/** Fetching switched on by a person: bind, user_id, at; no autoload (the account of the permission, account()). */
	const OPTION_ON = 'ab_mcp_sync_order_on';

	/** The packages this route made: a JSON list of package, series and the bind() they were made for. */
	const OPTION_MADE = 'ab_mcp_sync_order_made';

	/** The orders seen: a JSON object SHA-256 => time. */
	const OPTION_SEEN = 'ab_mcp_sync_order_seen';

	/** The rate of the questions back without a valid sheet: «start:count». */
	const OPTION_RATE = 'ab_mcp_sync_order_rate';

	/** The lock of the question back: «until:token». */
	const OPTION_LOCK = 'ab_mcp_sync_order_lock';

	/** The lock of the making of a package: «until:token». */
	const OPTION_MAKING = 'ab_mcp_sync_order_making';

	/** The fields of the order sheet, sorted. */
	const FIELDS = array( 'cursor', 'expires', 'format', 'key_id', 'live', 'order', 'purpose', 'refs', 'report_hash', 'secret', 'staging' );

	/** What an order is for; status asks whether an AI is connected here (V), nothing is made for it; env and code since «Pro-Klick» (F1); copy is the state of the sharing and one step of AB_MCP_Copy_Board::STEPS (R1). */
	const PURPOSES = array( 'inventory', 'env', 'objects', 'media', 'code', 'status', 'copy' );

	/** The purposes of a series: each package with the cursor of the one before, no report. */
	const SERIES = array( 'inventory', 'env' );

	/** The codes after the question back, for a package and status; those for copy are AB_MCP_Copy_Board::REFUSED (code_none: no file of the units of an order of code is packed here, or no packer of code makes it). */
	const CODES = array( 'no_permit', 'permit_account', 'mode', 'key', 'busy', 'quota', 'store_none', 'store_full', 'unknown', 'media_none', 'code_none', 'failed' );

	/** The refusals of make() that read as unknown: the series is gone or stale. */
	const UNKNOWN = array( 'ab_mcp_sync_export_unknown', 'ab_mcp_sync_export_stale', 'ab_mcp_sync_cursor_invalid', 'ab_mcp_sync_export_index' );

	/** Seconds the lock of the question back holds at most (TIMEOUT and some). */
	const LOCK_TTL = 30;

	/** Seconds the lock of the making holds at most. */
	const MAKING_TTL = 120;

	/** Seconds an order stays seen. */
	const SEEN_TTL = 600;

	/** Orders kept seen at most. */
	const SEEN_MAX = 64;

	/** Questions back without a valid sheet in RATE_WINDOW at most. */
	const RATE = 6;

	/** Seconds of the rate. */
	const RATE_WINDOW = 60;

	/** Seconds the question back waits at most. */
	const TIMEOUT = 10;

	/** Bytes of the order sheet at most (a longer answer is cut, and refused). */
	const MAX_BYTES = 262144;

	/** Seconds an order sheet may be good for at most. */
	const EXPIRES_MAX = 180;

	/** Objects one package of the inventory reads at most (measured: 1.3 to 1.5 s for 1000). */
	const OBJECTS = 1000;

	/** Refs of one order of objects at most. */
	const MAX_REFS = 500;

	/** Attachments of one order of media at most. */
	const MAX_MEDIA = 20;

	/* -------------------------------------------------------------- route */

	/**
	 * The route of the orders, on rest_pre_dispatch: with the fetcher of
	 * production (this class).
	 *
	 * @param mixed           $result  What another filter chose, or null.
	 * @param WP_REST_Server  $server  Server (unused).
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function serve( $result, $server, $request ) {
		unset( $server );
		return self::respond( $result, $request, new self() );
	}

	/**
	 * Answer an order: the package (200) or a code (409) for one that passed
	 * the question back; every other request goes on to WordPress.
	 *
	 * @param mixed           $result  What another filter chose, or null.
	 * @param WP_REST_Request $request Request.
	 * @param object          $fetcher What asks the production site: get( $url, $args ).
	 * @return mixed
	 */
	public static function respond( $result, $request, $fetcher ) {
		// Like WordPress, which serves whatever is not empty here.
		if ( ! empty( $result ) || ! $request instanceof WP_REST_Request || '/' . AB_MCP_REST_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $result;
		}
		$order = self::proven( $request, $fetcher );
		if ( null === $order ) {
			return $result;
		}
		require_once __DIR__ . '/class-sync-db-kinds.php';
		$make   = static fn() => self::fulfil( $order, self::accepts( $request ), '1' === $request->get_header( self::WIDGETS ) );
		$fulfil = static fn() => AB_MCP_Sync_Translations::for_order( '1' === $request->get_header( self::TRANSLATIONS ), $make );
		return AB_MCP_Sync_Db_Kind::for_header_rows( '1' === $request->get_header( self::HEADER_ROWS ), static fn() => AB_MCP_Sync_Forms::for_order( '1' === $request->get_header( self::FORMS ), $fulfil, self::read( $request->get_header( self::READS ) ) ) );
	}

	/**
	 * The words of READS an order announces; any other is passed by.
	 *
	 * @param mixed $value The header.
	 * @return string[]
	 */
	private static function read( $value ) {
		return array_values( array_intersect( self::READ, array_map( 'trim', explode( ',', is_string( $value ) ? $value : '' ) ) ) );
	}

	/**
	 * Whether a confirmed order announces modified: its header ACCEPTS,
	 * after trim(), exactly an entry of ACCEPTED. Anything else (none, an
	 * empty one, one sent twice, other words beside it) is not announced,
	 * never a refusal. It decides only whether the lines carry the date,
	 * and frees nothing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function accepts( WP_REST_Request $request ) {
		$value = $request->get_header( self::ACCEPTS );
		return is_string( $value ) && in_array( trim( $value ), self::ACCEPTED, true );
	}

	/**
	 * GET the production site of the pair, at its stored address only: https,
	 * below that address, no redirect followed (the fetcher of production).
	 *
	 * @param string $url  Address.
	 * @param array  $args Request arguments of WordPress.
	 * @return array|WP_Error
	 */
	public function get( $url, array $args = array() ) {
		$url  = (string) $url;
		$pair = AB_MCP_Staging::record()['pair'];
		$base = null === $pair ? '' : AB_MCP_Sync_Key::site_form( $pair['partner_url'] );
		if ( '' === $base || 0 !== strpos( $url, 'https://' ) || 0 !== strpos( $url, $base . '/' ) ) {
			// Never shown: the order then reads as not confirmed (rest_no_route).
			return new WP_Error( 'ab_mcp_sync_order_address' );
		}
		$args['redirection'] = 0;
		return AB_MCP_Outbound::get_partner( $url, $args );
	}

	/**
	 * The order sheet of a request that is exactly right, confirmed by the
	 * production site of the pair; null for every other (decision A1).
	 *
	 * @param WP_REST_Request $request Request.
	 * @param object          $fetcher See respond().
	 * @return array|null The sheet and, beside its FIELDS, bind: the pair
	 *                    whose production site was asked back (cleared()).
	 */
	private static function proven( WP_REST_Request $request, $fetcher ) {
		if ( 'GET' !== $request->get_method() || '' !== (string) $request->get_body() ) {
			return null;
		}
		$query = $request->get_query_params();
		unset( $query['rest_route'] );
		if ( array( 'order' ) !== array_keys( $query ) || ! is_string( $query['order'] ) || 1 !== preg_match( '/^[0-9a-f]{32}\z/', $query['order'] ) ) {
			return null;
		}
		$secret = $request->get_header( self::HEADER );
		if ( ! is_string( $secret ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $secret ) ) {
			return null;
		}
		$pair = AB_MCP_Staging::record()['pair'];
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() || null === $pair || null === AB_MCP_Sync_Key::current() ) {
			return null;
		}
		$live = AB_MCP_Sync_Key::site_form( $pair['partner_url'] );
		$bind = AB_MCP_Staging::bind(); // Of the record $pair was read from.
		$lock = self::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return null;
		}
		try {
			// The counter only under the lock, so in turn (B3).
			if ( ! self::unseen( $query['order'] ) || ! self::rate( false ) ) {
				return null;
			}
			$answer = $fetcher->get(
				$live . '/?rest_route=/' . AB_MCP_REST_NAMESPACE . self::LIVE_ROUTE . '&order=' . $query['order'],
				array(
					'timeout'             => self::TIMEOUT,
					'limit_response_size' => self::MAX_BYTES,
					'redirection'         => 0,
					'headers'             => array( 'Accept' => 'application/json' ),
				)
			);
			// A question back longer than the lock lost it to another
			// request: nothing more is done (read past every cache).
			if ( $lock !== self::row( self::OPTION_LOCK ) ) {
				return null;
			}
			$sheet = self::sheet( $answer, $query['order'], $secret, $live );
			// Only a question back without a valid sheet counts: an order
			// the production site confirmed is a click of a person there.
			if ( null === $sheet ) {
				self::rate( true );
			}
		} finally {
			self::unlock( self::OPTION_LOCK, $lock );
		}
		return null === $sheet ? null : $sheet + array( 'bind' => $bind );
	}

	/**
	 * The order sheet in the answer of the production site, or null where it
	 * is not exactly one for this order, this pair and this secret.
	 *
	 * @param mixed  $answer The answer of the fetcher.
	 * @param string $order  The order.
	 * @param string $secret The header as sent.
	 * @param string $live   The address of the production site as stored.
	 * @return array|null
	 */
	private static function sheet( $answer, $order, $secret, $live ) {
		if ( ! is_array( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ) {
			return null;
		}
		$body = wp_remote_retrieve_body( $answer );
		if ( ! is_string( $body ) || '' === $body || strlen( $body ) >= self::MAX_BYTES ) {
			return null;
		}
		$sheet = json_decode( $body, true );
		if ( ! is_array( $sheet ) ) {
			return null;
		}
		$keys = array_keys( $sheet );
		sort( $keys, SORT_STRING );
		if ( self::FIELDS !== $keys || self::FORMAT !== $sheet['format'] || $order !== $sheet['order'] || ! in_array( $sheet['purpose'], self::PURPOSES, true ) ) {
			return null;
		}
		if ( $live !== $sheet['live'] || AB_MCP_Sync_Key::site_form( home_url() ) !== $sheet['staging'] ) {
			return null;
		}
		if ( ! is_string( $sheet['key_id'] ) || 1 !== preg_match( AB_MCP_Sync_Key::ID, $sheet['key_id'] ) ) {
			return null;
		}
		$now = time();
		if ( ! is_int( $sheet['expires'] ) || $sheet['expires'] <= $now || $sheet['expires'] > $now + self::EXPIRES_MAX ) {
			return null;
		}
		if ( ! is_string( $sheet['secret'] ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $sheet['secret'] ) || ! hash_equals( hash( 'sha256', $secret ), $sheet['secret'] ) ) {
			return null;
		}
		if ( in_array( $sheet['purpose'], self::SERIES, true ) ) {
			return null === $sheet['report_hash'] && array() === $sheet['refs'] && ( null === $sheet['cursor'] || is_array( $sheet['cursor'] ) ) ? $sheet : null;
		}
		if ( 'status' === $sheet['purpose'] ) {
			// Nothing is made for it: no series, no report, no refs.
			return null === $sheet['cursor'] && null === $sheet['report_hash'] && array() === $sheet['refs'] ? $sheet : null;
		}
		if ( 'copy' === $sheet['purpose'] ) {
			// The state alone, or exactly one step of the fixed list.
			return null === $sheet['cursor'] && null === $sheet['report_hash'] && AB_MCP_Copy_Board::listed( $sheet['refs'] ) ? $sheet : null;
		}
		$max = 'media' === $sheet['purpose'] ? self::MAX_MEDIA : self::MAX_REFS;
		if ( null !== $sheet['cursor'] || ! is_string( $sheet['report_hash'] ) || 1 !== preg_match( '/^[0-9a-f]{64}\z/', $sheet['report_hash'] ) ) {
			return null;
		}
		return is_array( $sheet['refs'] ) && array_is_list( $sheet['refs'] ) && array() !== $sheet['refs'] && count( $sheet['refs'] ) <= $max ? $sheet : null;
	}

	/**
	 * A confirmed order: the package, or a code. With the memory WordPress
	 * asks for on every page of wp-admin, as nothing asked for it over REST:
	 * a package of a large plugin holds the list of its files
	 * (GRENZEN-CODE.md, G-5-52).
	 *
	 * @param array $order    The order sheet.
	 * @param bool  $modified Whether the order announced modified (accepts()).
	 * @param bool  $widgets  Whether it announced the hash of each widget (WIDGETS).
	 * @return WP_REST_Response
	 */
	private static function fulfil( array $order, $modified = false, $widgets = false ) {
		@wp_raise_memory_limit( 'admin' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a host with an upper limit (max_memory_limit of PHP) answers with a warning, and this answer is JSON.
		if ( 'copy' === $order['purpose'] ) {
			return self::board( $order );
		}
		$bind = AB_MCP_Staging::bind();
		// A switch that does not read counts as off. Write access off does
		// not refuse the pair (make_for_pair()); the AI connection stays as it is.
		if ( false !== self::off() ) {
			return self::refused( 'no_permit' );
		}
		$user_id = self::account();
		if ( 0 === $user_id ) {
			return self::refused( 'permit_account' );
		}
		$key = AB_MCP_Sync_Key::current();
		if ( null === $key || ! hash_equals( (string) $key['key_id'], $order['key_id'] ) ) {
			return self::refused( 'key' );
		}
		if ( 'status' === $order['purpose'] ) {
			return self::status( $bind, $user_id );
		}
		// One making at a time (busy only after the question back, B5).
		$making = self::lock( self::OPTION_MAKING, self::MAKING_TTL );
		if ( null === $making ) {
			return self::refused( 'busy' );
		}
		$free = self::freed( self::OPTION_MAKING, $making );
		try {
			return self::make( $order, $user_id, $bind, $modified, $widgets );
		} finally {
			$free();
		}
	}

	/**
	 * The answer to the question of the production site whether an AI is
	 * connected here (V, H2), after the same question back and the same
	 * three checks as a package: the three values of
	 * AB_MCP_Auth::connection_state() and its purpose, nothing else (no
	 * label, prefix, hash, account or address). No package, no mark, no
	 * switch of the account, not under the lock of the making; nothing is
	 * written but what every order writes (seen, rate, lock). Switched off,
	 * another pair or another account while the connections were read: the
	 * same last check as before a package goes out (make()), past every
	 * cache, and no_permit without a state (A1 of Codex at the end of V).
	 *
	 * @param string|null $bind    AB_MCP_Staging::bind() before.
	 * @param int         $user_id The account of the permission before.
	 * @return WP_REST_Response 200, no-store; or no_permit.
	 */
	private static function status( $bind, $user_id ) {
		$state = AB_MCP_Auth::connection_state();
		if ( self::bound() !== $bind || false !== self::off( true ) || self::account() !== $user_id ) {
			return self::refused( 'no_permit' );
		}
		$response = new WP_REST_Response(
			array(
				'purpose'   => 'status',
				'connected' => (bool) $state['connected'],
				'writes'    => (bool) $state['writes'],
				'last_used' => max( 0, (int) $state['last_used'] ),
			),
			200
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The one check before every step the production site has done on this
	 * copy (and before its state goes out), right before it, on the settings
	 * and the key read past the cache of this request, as the question back
	 * took its time: the role staging site, confirmed at this address; an
	 * own table, whose row home names this very site
	 * (AB_MCP_Sync_Copy::own(): with a table the live site shares, a step
	 * here would be one there; role and row are needed both, as WP_HOME can
	 * give this address over a row that names the live site); fetching not
	 * switched off; the account of the permission still an administrator;
	 * the key of the order the one here; and last, the pair still the one
	 * whose production site was asked back (an order of a pair that ended
	 * meanwhile does nothing for the new one, whose key may be the same).
	 * After it nothing is asked again that could turn a step that was done
	 * into a refusal.
	 *
	 * @param array $order The order sheet, with bind (proven()).
	 * @return int|string The account; else the code of AB_MCP_Copy_Board::REFUSED.
	 */
	private static function cleared( array $order ) {
		AB_MCP_Settings::forget_cached();
		wp_cache_delete( AB_MCP_Sync_Key::OPTION_SOURCE, 'options' );
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return 'not_staging';
		}
		if ( '' === AB_MCP_Sync_Copy::own() ) {
			return 'address';
		}
		if ( false !== self::off( true ) ) {
			return 'no_permit';
		}
		$user_id = self::account();
		if ( 0 === $user_id ) {
			return 'permit_account';
		}
		$key = AB_MCP_Sync_Key::current();
		if ( null === $key || ! hash_equals( (string) $key['key_id'], $order['key_id'] ) ) {
			return 'key';
		}
		return self::bound() === $order['bind'] ? $user_id : 'no_permit';
	}

	/**
	 * The state of «Show the copy to someone» and of the restore points for
	 * the production site of the pair, after the one step its order names,
	 * where it names one (AB_MCP_Copy_Board), under the account of the
	 * permission (cleared()).
	 * Where only the state was asked, and the permission went while it was
	 * read, no state, as in status().
	 *
	 * @param array $order The order sheet, with bind (proven()).
	 * @return WP_REST_Response 200, no-store: purpose, did (the step, '' for
	 *                          none), code and, after private, page_cache,
	 *                          before going back to a point ask
	 *                          (AB_MCP_Copy_Board::act()), and the
	 *                          state; or 409 with a code of
	 *                          AB_MCP_Copy_Board::REFUSED: nothing was done.
	 */
	private static function board( array $order ) {
		$user_id = self::cleared( $order );
		if ( is_string( $user_id ) ) {
			return self::refused( $user_id );
		}
		$step   = $order['refs'][0] ?? null;
		$before = get_current_user_id();
		try {
			wp_set_current_user( $user_id );
			// After an update nobody may have opened the admin here, which makes the tables of the restore points.
			AB_MCP_Restore_Points::maybe_upgrade();
			$done  = null === $step ? null : AB_MCP_Copy_Board::act( $step['kind'], $step['ref'], $user_id );
			$state = AB_MCP_Copy_Board::read();
		} finally {
			wp_set_current_user( $before );
		}
		if ( null === $step && ( self::bound() !== $order['bind'] || false !== self::off( true ) || self::account() !== $user_id ) ) {
			return self::refused( 'no_permit' );
		}
		if ( null !== $done && 'not_staging' === $done['code'] ) {
			// The role went between the check and the lock of the step: not done.
			return self::refused( 'not_staging' );
		}
		if ( $state['shared'] && '' === $state['share_password'] && null !== $done ) {
			// This server cannot store it to be shown again: this once.
			$state['share_password'] = $done['share_password'];
		}
		$response = new WP_REST_Response(
			array(
				'purpose' => 'copy',
				'did'     => null === $step ? '' : $step['kind'],
				'code'    => null === $done ? '' : $done['code'],
			) + array_intersect_key( (array) $done, array( 'page_cache' => true, 'ask' => true ) ) + $state,
			200
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Make the package under the account of the permission, mark it, and
	 * read the permission again.
	 *
	 * @param array       $order    The order sheet.
	 * @param int         $user_id  The account of the permission.
	 * @param string|null $bind     AB_MCP_Staging::bind() before (null for a pair of an older version).
	 * @param bool        $modified Whether the order announced modified: only the inventory carries it.
	 * @param bool        $widgets  Whether it announced the hash of each widget: likewise.
	 * @return WP_REST_Response
	 */
	private static function make( array $order, $user_id, $bind, $modified = false, $widgets = false ) {
		require_once __DIR__ . '/class-sync-export.php';
		$marks  = self::marks();
		$series = null;
		if ( null !== $order['cursor'] ) {
			// Only a series this route began for this permission goes on.
			$package = isset( $order['cursor']['package'] ) && is_string( $order['cursor']['package'] ) ? $order['cursor']['package'] : '';
			foreach ( $marks as $mark ) {
				if ( $package === $mark['package'] ) {
					$series = $mark['series'];
				}
			}
			if ( null === $series ) {
				return self::refused( 'unknown' );
			}
		} else {
			self::make_room( $marks, $user_id );
		}
		// The switch on the account of the permission around make() alone.
		$before = get_current_user_id();
		try {
			wp_set_current_user( $user_id );
			if ( 'inventory' === $order['purpose'] ) {
				$made = AB_MCP_Sync_Export::make_for_pair( 'inventory', $order['cursor'], self::OBJECTS, array( 'modified' => true === $modified, 'widgets' => true === $widgets ) );
			} elseif ( 'env' === $order['purpose'] ) {
				// Only a production site that orders the environment orders it
				// (E3 of «Pro-Klick»), and that one takes the file lists.
				$made = AB_MCP_Sync_Export::make_for_pair( 'env', $order['cursor'], null, array( 'attachment_lists' => true, 'gone' => true === $widgets ) );
			} else {
				$made = AB_MCP_Sync_Export::make_for_pair(
					$order['purpose'],
					null,
					null,
					array(
						'report_hash' => $order['report_hash'],
						'refs'        => $order['refs'],
					)
				);
			}
		} finally {
			wp_set_current_user( $before );
		}
		if ( is_wp_error( $made ) ) {
			return self::refusal( $made );
		}
		$package = (string) $made['package_id'];
		// A pair of an older version had no bind(): the one make() stored
		// for it (AB_MCP_Sync_Export::binding()) is the one to hold to.
		$bind = null === $bind ? self::bound() : $bind;
		if ( ! self::mark( $package, null === $series ? $package : $series, $bind ) ) {
			// Its package was written: the database did not take the mark, so the storage is no reason.
			AB_MCP_Protected_Store::remove( 'out', $package );
			return self::refused( 'failed' );
		}
		// Switched off, another pair or another account meanwhile (B4):
		// marked first, then read past every cache.
		if ( self::bound() !== $bind || false !== self::off( true ) || self::account() !== $user_id ) {
			self::remove_marked( array( array( 'package' => $package ) ) );
			return self::refused( 'no_permit' );
		}
		$response = new WP_REST_Response( $made, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Room for a new export of the account where the quota is full: the
	 * packages this route made go (none of a series an order continues,
	 * since this is called for a new one only); nothing else of the store.
	 *
	 * @param array[] $marks   The marks.
	 * @param int     $user_id The account.
	 */
	private static function make_room( array $marks, $user_id ) {
		if ( array() === $marks ) {
			return;
		}
		$out = AB_MCP_Protected_Store::stock( 'out' );
		$in  = AB_MCP_Protected_Store::stock( 'in' );
		if ( is_wp_error( $out ) || is_wp_error( $in ) ) {
			return; // make() names the cause.
		}
		$refused = AB_MCP_Store_Budget::package_refusal( array_merge( $out, $in ), 'out', (int) $user_id, 1 );
		if ( is_wp_error( $refused ) && 'ab_mcp_store_quota' === $refused->get_error_code() ) {
			self::remove_marked( $marks );
		}
	}

	/**
	 * The code of a refusal of make().
	 *
	 * @param WP_Error $error Refusal.
	 * @return WP_REST_Response
	 */
	private static function refusal( WP_Error $error ) {
		$code = (string) $error->get_error_code();
		if ( 'ab_mcp_sync_export_media_none' === $code ) {
			// The lists of refs alone, and the number withheld; no text.
			$data  = $error->get_error_data();
			$media = is_array( $data ) && isset( $data['media'] ) && is_array( $data['media'] ) ? $data['media'] : array();
			$refs  = static function ( $key ) use ( $media ) {
				return isset( $media[ $key ] ) && is_array( $media[ $key ] ) ? array_values( array_map( 'strval', array_column( $media[ $key ], 'ref' ) ) ) : array();
			};
			return self::refused(
				'media_none',
				array(
					'too_large' => $refs( 'too_large' ),
					'unread'    => $refs( 'unread' ),
					'withheld'  => is_array( $data ) && isset( $data['withheld']['count'] ) ? (int) $data['withheld']['count'] : 0,
				)
			);
		}
		if ( in_array( $code, array( 'ab_mcp_sync_export_code_none', 'ab_mcp_sync_packer_none' ), true ) ) {
			// No file of these units is packed here, or no packer of code
			// makes a package of code here: the code alone, no list.
			return self::refused( 'code_none' );
		}
		if ( 'ab_mcp_store_quota' === $code ) {
			// The limit of the account (open exports) or of the site (packages, bytes).
			$data = $error->get_error_data();
			return self::refused( 'quota', array( 'limit' => is_array( $data ) && 'exports' === ( $data['quota'] ?? null ) ? 'account' : 'site' ) );
		}
		if ( 'ab_mcp_store_unavailable' === $code && 'none' === ( ( (array) $error->get_error_data() )['reason'] ?? null ) ) {
			// No place for the store: this site says on its page what the person does (AB_MCP_Transfer::store_way()).
			return self::refused( AB_MCP_Protected_Store::unwritable( (array) $error->get_error_data() ) ? 'store_full' : 'store_none' );
		}
		if ( 'ab_mcp_store_write' === $code ) {
			return self::refused( 'store_full' );
		}
		if ( in_array( $code, self::UNKNOWN, true ) ) {
			return self::refused( 'unknown' );
		}
		if ( 'ab_mcp_sync_export_capability' === $code ) {
			return self::refused( 'permit_account' );
		}
		if ( 'ab_mcp_sync_export_mode' === $code ) {
			return self::refused( 'mode' );
		}
		return self::refused( 'failed' );
	}

	/**
	 * A code of CODES, or of AB_MCP_Copy_Board::REFUSED for copy, with 409 and no-store.
	 *
	 * @param string $code Code.
	 * @param array  $more The lists of media_none; the limit of quota.
	 * @return WP_REST_Response
	 */
	private static function refused( $code, array $more = array() ) {
		$response = new WP_REST_Response( array( 'refused' => $code ) + $more, 409 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/* --------------------------------------------------------- permission */

	/**
	 * The permission as the page shows it: the production site, the account
	 * that confirmed the pair (0 where it is gone or no administrator), and
	 * whether fetching is switched off; null on a site that is not the
	 * confirmed staging site with a pair.
	 *
	 * @return array{live:string,user_id:int,confirmed_by:int,off:bool}|null
	 */
	public static function permit() {
		$pair = AB_MCP_Staging::record()['pair'];
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() || null === $pair ) {
			return null;
		}
		return array(
			'live'         => AB_MCP_Sync_Key::site_form( $pair['partner_url'] ),
			'user_id'      => self::account(),
			'confirmed_by' => (int) $pair['user_id'],
			'off'          => false !== self::off(),
		);
	}

	/**
	 * Switch fetching on again (a person, on the page AlphaBridge → Staging):
	 * from now on it works with the account of that person, while it has
	 * manage_options (account()), bound to the pair as it is now.
	 *
	 * Where no bind() can be had or the database refuses the write, the
	 * account that confirmed the pair stays the one.
	 *
	 * @param int $user_id Who switched it on.
	 * @return true|WP_Error ab_mcp_sync_order_role on a site that is not the
	 *                       confirmed staging site with a pair; the page
	 *                       says it (AB_MCP_Admin::trust_notices()).
	 */
	public static function allow( $user_id ) {
		if ( null === self::permit() ) {
			return new WP_Error( 'ab_mcp_sync_order_role' );
		}
		$bind = AB_MCP_Staging::bind();
		$bind = null === $bind ? AB_MCP_Staging::new_bind() : $bind;
		if ( null !== $bind ) {
			update_option(
				self::OPTION_ON,
				array(
					'bind'    => $bind,
					'user_id' => (int) $user_id,
					'at'      => time(),
				),
				false
			);
		}
		delete_option( self::OPTION_OFF );
		return true;
	}

	/**
	 * Switch fetching off: first the switch, bound to the pair as it is now,
	 * then every package this route made goes (decision F6: at once).
	 *
	 * @param int $user_id Who switched it off.
	 * @return true|WP_Error ab_mcp_sync_order_role (see allow());
	 *                       ab_mcp_sync_order_store where the switch is not
	 *                       stored or a package stays in the store.
	 */
	public static function forbid( $user_id ) {
		if ( null === self::permit() ) {
			return new WP_Error( 'ab_mcp_sync_order_role' );
		}
		$bind = AB_MCP_Staging::bind();
		$bind = null === $bind ? AB_MCP_Staging::new_bind() : $bind;
		if ( null === $bind ) {
			return new WP_Error( 'ab_mcp_sync_order_store' );
		}
		update_option(
			self::OPTION_OFF,
			array(
				'bind'    => $bind,
				'at'      => time(),
				'user_id' => (int) $user_id,
			),
			false
		);
		if ( true !== self::off() ) {
			return new WP_Error( 'ab_mcp_sync_order_store' );
		}
		return self::remove_marked( self::marks() ) ? true : new WP_Error( 'ab_mcp_sync_order_store' );
	}

	/**
	 * A new pair or a new role (AB_MCP_Staging::save(), remove_pair()): the
	 * packages of the old permission go, and an old switch with them (and
	 * the account that switched it on); with a new pair fetching is on
	 * again, for the account that confirmed it. Only what is bound to
	 * another bind() than the one stored now goes: where the record was not
	 * stored, everything stays as it was, and a switch or a package of the
	 * new pair stays.
	 *
	 * @return bool Whether every marked package of another bind() is gone.
	 */
	public static function forget() {
		$bind = self::bound();
		foreach ( array( self::OPTION_OFF, self::OPTION_ON ) as $name ) {
			$was = self::stored( $name );
			if ( null !== $was && ( null === $bind || ! is_array( $was ) || ! isset( $was['bind'] ) || $bind !== $was['bind'] ) ) {
				delete_option( $name );
			}
		}
		$old = array();
		foreach ( self::marks() as $mark ) {
			if ( null === $bind || $bind !== $mark['bind'] ) {
				$old[] = $mark;
			}
		}
		return self::remove_marked( $old );
	}

	/**
	 * The packages this route made, as marked.
	 *
	 * @return array<int,array{package:string,series:string,bind:string|null}>
	 */
	public static function made() {
		return self::marks();
	}

	/**
	 * Whether fetching is switched off for the pair as it is now: true,
	 * false, or null where the switch does not read (row_read()); null
	 * counts as off where a package is made or given out and as not stored
	 * in forbid(). The switch is read past every cache.
	 *
	 * @param bool $past_cache Read bind() past every cache too.
	 * @return bool|null
	 */
	private static function off( $past_cache = false ) {
		$row = self::row_read( self::OPTION_OFF );
		if ( false === $row ) {
			return null;
		}
		$off  = null === $row ? null : maybe_unserialize( $row );
		$bind = $past_cache ? self::bound() : AB_MCP_Staging::bind();
		return is_array( $off ) && isset( $off['bind'] ) && is_string( $off['bind'] ) && null !== $bind && $bind === $off['bind'];
	}

	/**
	 * Whether a chunk of this package is given out (AB_MCP_Sync_Export::
	 * deliver()): one this route made only while fetching is not switched
	 * off (read past every cache; a switch that does not read counts as off)
	 * and while its mark holds bind() as it is now, with write access on and
	 * off; any other only with write access on, as before (the AI connection).
	 *
	 * @param string $package Package.
	 * @return bool
	 */
	public static function gives( $package ) {
		foreach ( self::marks() as $mark ) {
			if ( $package === $mark['package'] ) {
				return null !== $mark['bind'] && self::bound() === $mark['bind'] && false === self::off( true );
			}
		}
		return AB_MCP_Site_Mode::is_full();
	}

	/**
	 * The value of an option as stored, past every cache; null for none.
	 *
	 * @param string $name Option name.
	 * @return mixed
	 */
	private static function stored( $name ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return get_option( $name, null ); // Without a database (the unit tests).
		}
		$row = self::row( $name );
		return null === $row ? null : maybe_unserialize( $row );
	}

	/**
	 * AB_MCP_Staging::bind() as stored now, past every cache.
	 *
	 * @return string|null
	 */
	private static function bound() {
		$options = self::stored( AB_MCP_Settings::OPT_OPTIONS );
		return AB_MCP_Staging::bind( is_array( $options ) && isset( $options[ AB_MCP_Staging::KEY ] ) && is_array( $options[ AB_MCP_Staging::KEY ] ) ? $options[ AB_MCP_Staging::KEY ] : array() );
	}

	/**
	 * The account of the permission: the one that switched fetching on for
	 * the pair as it is now (allow()), else the one that confirmed the pair
	 * on this site; each while it exists and has manage_options; else 0.
	 *
	 * @return int
	 */
	private static function account() {
		$on   = get_option( self::OPTION_ON, null );
		$bind = AB_MCP_Staging::bind();
		if ( is_array( $on ) && isset( $on['bind'], $on['user_id'] ) && null !== $bind && $bind === $on['bind'] ) {
			$user = get_userdata( (int) $on['user_id'] );
			if ( $user instanceof WP_User && user_can( $user, 'manage_options' ) ) {
				return (int) $user->ID;
			}
		}
		$pair = AB_MCP_Staging::record()['pair'];
		if ( null === $pair || $pair['user_id'] < 1 ) {
			return 0;
		}
		$user = get_userdata( (int) $pair['user_id'] );
		return $user instanceof WP_User && user_can( $user, 'manage_options' ) ? (int) $user->ID : 0;
	}

	/* -------------------------------------------------------------- marks */

	/**
	 * The marks as stored; a row that does not read as a list of them is none.
	 *
	 * @return array<int,array{package:string,series:string,bind:string|null}>
	 */
	private static function marks() {
		$list  = json_decode( (string) self::row( self::OPTION_MADE ), true );
		$marks = array();
		foreach ( is_array( $list ) ? $list : array() as $mark ) {
			if ( is_array( $mark ) && isset( $mark['package'], $mark['series'] ) && is_string( $mark['package'] ) && is_string( $mark['series'] ) && 1 === preg_match( '/^[0-9a-f]{32}\z/', $mark['package'] ) ) {
				$marks[] = array(
					'package' => $mark['package'],
					'series'  => $mark['series'],
					'bind'    => isset( $mark['bind'] ) && is_string( $mark['bind'] ) ? $mark['bind'] : null,
				);
			}
		}
		return $marks;
	}

	/**
	 * Mark a package this route made.
	 *
	 * @param string      $package Package.
	 * @param string      $series  The first package of its series.
	 * @param string|null $bind    The bind() it was made for.
	 * @return bool Whether the mark reads back.
	 */
	private static function mark( $package, $series, $bind ) {
		$marks   = self::marks();
		$marks[] = array(
			'package' => $package,
			'series'  => $series,
			'bind'    => $bind,
		);
		self::put_row( self::OPTION_MADE, (string) wp_json_encode( $marks ) );
		return in_array( $package, array_column( self::marks(), 'package' ), true );
	}

	/**
	 * Remove marked packages from the store and their marks; a mark stays
	 * only for a package still in the store.
	 *
	 * @param array[] $marks Marks (package).
	 * @return bool Whether every one of them is gone.
	 */
	private static function remove_marked( array $marks ) {
		$stays = array();
		foreach ( $marks as $mark ) {
			if ( ! AB_MCP_Protected_Store::remove( 'out', $mark['package'] ) ) {
				$stays[] = $mark['package'];
			}
		}
		if ( array() !== $stays ) {
			// remove() says false also for a package that is gone already.
			$stock = AB_MCP_Protected_Store::stock( 'out' );
			if ( ! is_wp_error( $stock ) ) {
				$stays = array_values( array_intersect( $stays, array_column( $stock, 'gid' ) ) );
			}
		}
		$gone = array_diff( array_column( $marks, 'package' ), $stays );
		if ( array() !== $gone ) {
			$keep = array();
			foreach ( self::marks() as $mark ) {
				if ( ! in_array( $mark['package'], $gone, true ) ) {
					$keep[] = $mark;
				}
			}
			self::put_row( self::OPTION_MADE, (string) wp_json_encode( $keep ) );
		}
		return array() === $stays;
	}

	/* ------------------------------------------------------ seen and rate */

	/**
	 * Whether an order was never seen (in SEEN_TTL); seen from now on. Under
	 * the lock.
	 *
	 * @param string $order Order.
	 * @return bool
	 */
	private static function unseen( $order ) {
		$now  = time();
		$seen = json_decode( (string) self::row( self::OPTION_SEEN ), true );
		$seen = is_array( $seen ) ? $seen : array();
		$keep = array();
		foreach ( $seen as $hash => $at ) {
			if ( is_string( $hash ) && is_int( $at ) && $at > $now - self::SEEN_TTL ) {
				$keep[ $hash ] = $at;
			}
		}
		$hash = hash( 'sha256', $order );
		if ( isset( $keep[ $hash ] ) ) {
			return false;
		}
		$keep[ $hash ] = $now;
		arsort( $keep );
		$keep = array_slice( $keep, 0, self::SEEN_MAX, true );
		return self::put_row( self::OPTION_SEEN, (string) wp_json_encode( $keep ) );
	}

	/**
	 * Whether one more question back fits the rate; with $count, one more
	 * that brought no valid sheet is counted. Under the lock.
	 *
	 * @param bool $count Count one.
	 * @return bool Whether it fits; with $count, whether it was counted.
	 */
	private static function rate( $count ) {
		$now  = time();
		$rate = explode( ':', (string) self::row( self::OPTION_RATE ) );
		$from = isset( $rate[0] ) ? (int) $rate[0] : 0;
		$done = isset( $rate[1] ) ? (int) $rate[1] : 0;
		if ( $from > $now || $now - $from >= self::RATE_WINDOW ) {
			$from = $now;
			$done = 0;
		}
		if ( ! $count ) {
			return $done < self::RATE;
		}
		return self::put_row( self::OPTION_RATE, $from . ':' . ( $done + 1 ) );
	}

	/* ------------------------------------------------------ rows and locks */

	/**
	 * The value of a row of the options table, past every cache; null where
	 * there is none. Also for the open order of AB_MCP_Sync_Pickup.
	 *
	 * @param string $name Option name.
	 * @return string|null
	 */
	public static function row( $name ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			$value = get_option( $name, null ); // Without a database (the unit tests).
			return is_string( $value ) ? $value : null;
		}
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
		return is_string( $value ) ? $value : null;
	}

	/**
	 * The value of a row of the options table, past every cache: the value,
	 * null where there is none, false where it does not read (the error is
	 * read as in held()).
	 *
	 * @param string $name Option name.
	 * @return string|null|false
	 */
	public static function row_read( $name ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			$value = get_option( $name, null ); // Without a database (the unit tests): the row as stored.
			return null === $value ? null : (string) maybe_serialize( $value );
		}
		$suppress = $wpdb->suppress_errors( true );
		$value    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
		$failed   = '' !== (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		if ( $failed ) {
			return false;
		}
		return is_string( $value ) ? $value : null;
	}

	/**
	 * Write a row of the options table (no autoload), past every cache.
	 *
	 * @param string $name  Option name.
	 * @param string $value Value.
	 * @return bool
	 */
	public static function put_row( $name, $value ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			return update_option( $name, $value, false ) || get_option( $name, null ) === $value;
		}
		$suppress = $wpdb->suppress_errors( true );
		$done     = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
		$wpdb->suppress_errors( $suppress );
		return false !== $done;
	}

	/**
	 * Change a row only where it still holds the value read: to $new, or
	 * gone where $new is null (each order once, AB_MCP_Sync_Pickup).
	 *
	 * @param string      $name Option name.
	 * @param string      $old  The value read.
	 * @param string|null $new  The new value; null removes the row.
	 * @return bool Whether this call changed it.
	 */
	public static function swap( $name, $old, $new ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			// Without a database (the unit tests).
			if ( get_option( $name, null ) !== $old ) {
				return false;
			}
			return null === $new ? delete_option( $name ) : update_option( $name, $new, false );
		}
		$suppress = $wpdb->suppress_errors( true );
		$done     = null === $new
			? $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $old ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
			: $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, $name, $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache on purpose; table name from $wpdb.
		$wpdb->suppress_errors( $suppress );
		wp_cache_delete( $name, 'options' );
		return 1 === $done;
	}

	/**
	 * Take a lock: a row «until:token» added with INSERT IGNORE (atomic over
	 * the unique name); an expired one taken over only by a conditional
	 * UPDATE of the value read (B3).
	 *
	 * @param string $name Option name.
	 * @param int    $ttl  Seconds.
	 * @return string|null The value to free it with; null where another holds it or the database refuses.
	 */
	public static function lock( $name, $ttl ) {
		global $wpdb;
		try {
			$value = ( time() + (int) $ttl ) . ':' . bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $e ) {
			return null;
		}
		if ( ! ( $wpdb instanceof wpdb ) ) {
			// Without a database (the unit tests).
			$old = get_option( $name, null );
			if ( is_string( $old ) && (int) $old >= time() ) {
				return null;
			}
			update_option( $name, $value, false );
			return $value;
		}
		$suppress = $wpdb->suppress_errors( true ); // No database message inside a JSON answer.
		$added    = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		if ( 0 === $added ) {
			$old   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			$added = is_string( $old ) && (int) $old < time()
				? $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $old ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
				: 0;
		}
		$wpdb->suppress_errors( $suppress );
		return 1 === $added ? $value : null;
	}

	/**
	 * A lock of lock() that goes with this request at the latest. A request the
	 * server ends (its time or its memory is used up) runs no finally: the lock
	 * goes at the end of PHP then, after every other function there, and after a
	 * transaction the request left open is rolled back (roll_back_left() of the
	 * runs and of the pairs), as that would take the removal back with it; and
	 * only the row that still holds the value of this request.
	 *
	 * @param string $name  Option name.
	 * @param string $value What lock() gave.
	 * @return callable Frees it now (for the finally of the caller).
	 */
	public static function freed( $name, $value ): callable {
		$held = true;
		$free = static function () use ( &$held, $name, $value ): void {
			if ( $held ) {
				self::unlock( $name, $value );
				$held = false;
			}
		};
		$last = static function () use ( &$held, $free ): void {
			foreach ( $held ? array( 'AB_MCP_Sync_Run', 'AB_MCP_Sync_Pairs' ) : array() as $class ) {
				if ( class_exists( $class, false ) ) {
					$class::roll_back_left();
				}
			}
			$free();
		};
		register_shutdown_function(
			static function () use ( $last ): void {
				register_shutdown_function( $last );
			}
		);
		return $free;
	}

	/**
	 * Whether a lock of lock() is held now (its time is not over), read
	 * past every cache; one that cannot be read counts as held. Reads only.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function held( $name ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			$old = get_option( $name, null );
			return is_string( $old ) && (int) $old >= time();
		}
		$suppress = $wpdb->suppress_errors( true );
		$old      = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		$failed   = '' !== (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		return $failed || ( is_string( $old ) && (int) $old >= time() );
	}

	/**
	 * Free a lock: only the row that still holds this value goes.
	 *
	 * @param string $name  Option name.
	 * @param string $value The value lock() gave.
	 */
	public static function unlock( $name, $value ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			if ( get_option( $name, null ) === $value ) {
				delete_option( $name );
			}
			return;
		}
		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		$wpdb->suppress_errors( $suppress );
	}
}
