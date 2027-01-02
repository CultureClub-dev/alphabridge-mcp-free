<?php
/**
 * The pickup on the production site (T5, part P2): a person in wp-admin
 * fetches the state of the staging site of the pair without an AI
 * connection, with one click and «Continue» while it goes on.
 *
 * The way (AB_MCP_Sync_Order is the side of the staging site). begin() and
 * go_on() run only for a person (AB_MCP_Staging_Gate::as_person():
 * manage_options, no token), the click checked before (POST, nonce: the
 * handler), and never twice at once (a lock of the database). A step opens
 * an order: 32 hex, once, ORDER_TTL seconds, kept as its SHA-256 with the
 * SHA-256 of a secret of 32 bytes (OPTION_ORDER, a row of the options table
 * read past every cache, because the question back of the staging site
 * arrives in another request); the order goes to GET
 * <staging>/staging-order?order=… with the secret in the header
 * AB_MCP_Sync_Order::HEADER, through the fetcher handed in (that of
 * production, AB_MCP_Sync_Fetcher, when none). serve() gives the order
 * sheet of an open order once, before its time is up, at the route
 * alphabridge/v1/staging-order-of; every other request there is answered
 * as WordPress answers a route it does not know (rest_no_route). The
 * answer of the staging site is the package that AB_MCP_Sync_Export::make()
 * gave, or a code of AB_MCP_Sync_Order::CODES; this site never shows text
 * of the staging site, only its own sentence for the code (said()).
 *
 * The package is taken over with AB_MCP_Sync_Import::call() (manifest,
 * purpose, fetch) until it is complete; the next order continues the
 * series with the cursor the package named. After the last package of the
 * inventory the same click fetches the environment of the staging site
 * (its versions, plugins, themes and files; E3 of «Pro-Klick»: always, also
 * without Pro) as a series of its own the same way; a staging site of an
 * older version, which takes no order of the environment, leaves it out,
 * and the report says then that the environment is not compared, as
 * before. After the last package AB_MCP_Sync_Report::call() reckons the
 * report of the person with the packages of both series, and goes on with
 * its report_id until it is done.
 * Where that first report has entries to pair, the stage pairs comes next
 * (P1 of «Paaren»): what is the same on both sites gets its pair without a
 * click (same()), in parts of $pairs_step entries, each in one transaction
 * of the pairs; then the report is made once more, once. The same click then
 * brings the contents of the pieces of the first page
 * of the report (P3, AB_MCP_Transfer::piece_refs(): each piece that goes
 * and what goes with it): orders of objects, then of media (MAX_MEDIA
 * attachments each; what a package of media leaves out is in the next
 * order), each taken over with the report_hash, so the form of a piece is
 * there without a further click. A caller of begin() and go_on() may name
 * what it needs beside the pieces ($names, N1 of «Pro-Klick»: called once
 * with the report_id when the report is done): objects and attachments go
 * with those of the pieces, and the files of units of code come last, in
 * packages of code for the same report (as many as their files need; a
 * staging site without a packer of code, or of an older version, gives
 * none, and the units are left out without a sentence here: code_of()
 * names the packages that came); what names through one of NAMERS stays
 * with the pickup, also for a step of another request (F2). A fetch address that does not answer (it
 * expired) is not renewed on the staging site: the package is ordered anew,
 * once in the same click.
 * All under the switch of the person: what the person fetched is hers, not
 * that of the same account over a tool. Each request works BUDGET seconds,
 * then the page says that it goes on.
 *
 * Beside the fetching, over the same line and under the same lock: the
 * question whether an AI is connected on the copy (ask_status()), and «Show
 * the copy to someone» from here (R1, ask_board()): its state, and one of
 * two steps a person has the copy take.
 *
 * Nothing beside an open run: a new report removes the earlier report of
 * the person (AB_MCP_Sync_Report::replace_own()), which an open run of a
 * piece still reads.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Sync_Pickup
 */
final class AB_MCP_Sync_Pickup {

	/** The route of the order sheet on the production site. */
	const ROUTE = '/staging-order-of';

	/** The state of the pickup (one at a time on this site). */
	const OPTION = 'ab_mcp_sync_pickup';

	/** The open order: SHA-256 of the order and of its secret, its time, its sheet, whether it was given. */
	const OPTION_ORDER = 'ab_mcp_sync_pickup_order';

	/** The lock: one pickup request at a time. */
	const OPTION_LOCK = 'ab_mcp_sync_pickup_lock';

	/** Seconds an order is open. */
	const ORDER_TTL = 120;

	/** Seconds of the lock; longer than one request may take. */
	const LOCK_TTL = 300;

	/** Seconds after the time its state was last kept the pickup of another person counts as left off (B1 of the Behebung of «Holen»). */
	const LEFT = 600;

	/** Seconds one request works before the page says that it goes on. */
	const BUDGET = 20;

	/** Seconds the staging site may take for an order (question back and make()). */
	const TIMEOUT = 45;

	/** Units of code one order names (F1 of «Pro-Klick»): the staging site reads each whole, up to AB_MCP_Sync_Env::UNIT_BUDGET seconds, within TIMEOUT. */
	const CODE_UNITS = 1;

	/**
	 * Units of one file one order names at most, by kind (asked()): they come
	 * together in one package, for a fetching takes at most
	 * AB_MCP_Sync_Proposal::MAX_PACKAGES of them. Translations are small, a
	 * file of the uploads may be large; the staging site reads each whole
	 * within TIMEOUT.
	 */
	const FILE_UNITS = array(
		'language' => 200,
		'upload'   => 20,
		'font'     => 20,
	);

	/** Bytes of an order sheet (AB_MCP_Sync_Order::MAX_BYTES) kept for all it names beside its refs (sheet()): some 350, and the addresses of the two sites. */
	const SHEET_REST = 2048;

	/** Bytes of the answer to an order at most (the package without its chunks). */
	const MAX_BYTES = 1048576;

	/**
	 * The finding of the last question to the staging copy whether an AI is
	 * connected there (V; ask_status()): pair (pair_print() when asked), at,
	 * code ('' or one of STATUS_CODES), connected, writes, last_used. Never a
	 * text of the copy. No autoload; uninstall.php removes it.
	 */
	const OPTION_STATUS = 'ab_mcp_copy_status';

	/** Seconds the question whether an AI is connected on the copy waits at most (V). */
	const STATUS_TIMEOUT = 15;

	/** Seconds a finding counts as fresh for the question when the page opens (V, F3 A). */
	const STATUS_DUE = 300;

	/**
	 * The codes of a question to the copy that failed (V, PB3): the
	 * sentences of no_connection, no_permit, permit_account and key of
	 * said(), and no_answer, the case of every other answer (a copy that
	 * does not know the question, or one that did not take this order); role
	 * as in LOST.
	 */
	const STATUS_CODES = array( 'no_connection', 'no_permit', 'permit_account', 'key', 'no_answer', 'role' );

	/**
	 * The codes that say for sure that the copy is not connected with this
	 * site any more (silent(), lost()): key, it has another key than the one
	 * confirmed here; role, it is no confirmed staging site at its address.
	 */
	const LOST = array( 'key', 'role' );

	/**
	 * What this site knows of «Show the copy to someone» on its staging copy
	 * (R1; ask_board(), copy_board()): pair (pair_print() when asked), asked
	 * (when it asked last, 0 where it is to ask at once), code ('' or why the
	 * last question or step brought no state, one of BOARD_CODES), unclear
	 * (whether a step went out since that state whose end is not known;
	 * points_unclear: one about its restore points, R3a), at
	 * (when the copy gave the state), board (AB_MCP_Copy_Board::state(), null for
	 * none yet), share_password (R2: while the copy is shared its password,
	 * sealed with the salts of this site, AB_MCP_Preview_Protection::seal();
	 * '' for none, never the password as it is). No autoload; it goes with
	 * the pair (forget_board()) and on uninstall, the password also with the
	 * end of the sharing (settle_board()).
	 */
	const OPTION_BOARD = 'ab_mcp_copy_board';

	/** What may stand under code in OPTION_BOARD, beside the codes of AB_MCP_Copy_Board::REFUSED. */
	const BOARD_CODES = array( 'no_connection', 'no_answer', 'no_route', 'role' );

	/**
	 * Seconds this site asks no more by itself where the copy answered as for
	 * a route it does not know (R1): a copy of an older version counts every
	 * such order as a failed try, and AB_MCP_Sync_Order::RATE of them in a
	 * minute hold back fetching too.
	 */
	const BOARD_PAUSE = 3600;

	/** Seconds the page a click leads to has to open before it counts as loaded again (board_due()). */
	const BOARD_READ = 10;

	/** The clock of the budget; a callable returning seconds, null for microtime(). Set by tests only. */
	public static $clock = null;

	/** Seconds between two orders while the staging site still works on one it did not answer in time (units_step()); a test sets 0. */
	public static $pause = 2;

	/** At most this many entries the stage pairs takes in one step (P1 of «Paaren»); a test sets it smaller. */
	public static $pairs_step = 200;

	/** The value of the lock while this request decides under it (idle_for()); null otherwise. */
	private static $idle = null;

	/** What the caller of begin() or go_on() names beside the pieces (a callable of the report_id), while its steps run; null otherwise. */
	private static $names = null;

	/**
	 * The callables of $names a pickup keeps in its state (F2 of «Pro-Klick»):
	 * one given as one of these names stays with the pickup it was given to,
	 * so a step of another request that goes on with it (the button «Fetch
	 * the state from staging» passes none) still names what its caller
	 * needs. Only these: the state never holds another callable.
	 */
	const NAMERS = array( 'AB_MCP_Put_Live::names' );

	/**
	 * The pairs a person discarded on the page (W3 of «Paaren»,
	 * AB_MCP_Transfer::discard()): the SHA-256 of each (apart_key()), at most
	 * APART_MAX, the oldest first; the stage pairs gives them no pair again.
	 */
	const OPTION_APART = 'ab_mcp_sync_pairs_apart';

	/** At most this many pairs discarded on the page are kept apart. */
	const APART_MAX = 2000;

	/**
	 * What the stage pairs gives a pair (takes()), by kind: its subtypes,
	 * null for every one; an option by its name
	 * (AB_MCP_Sync_Option_Schema::everyday()). What a run can write, also where
	 * only the writers of AlphaBridge Pro do; and the settings of a theme,
	 * which none writes yet (open_locks()): the pair says which site changed
	 * one. A list of what may.
	 */
	const TAKES = array(
		'post'        => array( 'post', 'page', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wpcf7_contact_form', 'wpforms', 'popup', 'popup_theme' ),
		'attachment'  => null,
		'term'        => array( 'category', 'post_tag', 'wp_pattern_category' ),
		'menu'        => null,
		'menu_item'   => null,
		'widget_area' => null,
		'custom_css'  => null,
		'theme_mod'   => null,
		'plugin_settings' => null,
	);

	/** The kinds of terms the numbers of the page count (counted()). */
	const PAIRS_TERMS = array( 'category', 'post_tag' );

	/** The lines of both sites of the report the stage pairs works with, once per request: report_id, s, l. */
	private static $pairs_lines = null;

	/** The fetcher codes whose own sentence names the way (AB_MCP_Sync_Fetcher::get()). */
	const FETCHER_SAID = array( 'ab_mcp_sync_not_https', 'ab_mcp_sync_not_partner', 'ab_mcp_sync_dot_segment' );

	/** The codes of find() for no report of the person, or one outdated. */
	const NO_REPORT = array( 'ab_mcp_sync_report_unknown', 'ab_mcp_sync_report_expired', 'ab_mcp_sync_report_stale', 'ab_mcp_sync_report_foreign' );

	/** The codes of a package of this fetching that is gone (removed after a day, or the pair changed since): a new beginning, never a second try (Behebung K1). */
	const GONE = array( 'ab_mcp_sync_import_unknown', 'ab_mcp_sync_import_pair_changed', 'ab_mcp_sync_manifest_expired' );

	/** The codes of the plan of a piece whose contents are not here, or of an earlier fetch. */
	const NO_CONTENTS = array( 'ab_mcp_sync_push_packages', 'ab_mcp_sync_objects_missing', 'ab_mcp_sync_objects_report' );

	/* ------------------------------------------------------- order sheet */

	/**
	 * The route of the order sheet, on rest_pre_dispatch: the sheet of the
	 * open order once (200, no-store); every other request goes on to
	 * WordPress, which answers rest_no_route.
	 *
	 * @param mixed           $result  What another filter chose, or null.
	 * @param WP_REST_Server  $server  Server (unused).
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function serve( $result, $server, $request ) {
		unset( $server );
		if ( ! empty( $result ) || ! $request instanceof WP_REST_Request || '/' . AB_MCP_REST_NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $result;
		}
		$sheet = self::sheet( $request );
		if ( null === $sheet ) {
			return $result;
		}
		$response = new WP_REST_Response( $sheet, 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The sheet of the open order this request names, given once; null for
	 * every other request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|null
	 */
	private static function sheet( WP_REST_Request $request ) {
		if ( 'GET' !== $request->get_method() || '' !== (string) $request->get_body() ) {
			return null;
		}
		$query = $request->get_query_params();
		unset( $query['rest_route'] );
		if ( array( 'order' ) !== array_keys( $query ) || ! is_string( $query['order'] ) || 1 !== preg_match( '/^[0-9a-f]{32}\z/', $query['order'] ) ) {
			return null;
		}
		$old  = AB_MCP_Sync_Order::row( self::OPTION_ORDER );
		$open = is_string( $old ) ? json_decode( $old, true ) : null;
		if ( ! is_array( $open ) || ! isset( $open['hash'], $open['expires'], $open['pair'] ) || ! is_string( $open['hash'] ) || ! hash_equals( $open['hash'], hash( 'sha256', $query['order'] ) ) ) {
			return null;
		}
		if ( false !== ( $open['given'] ?? null ) || (int) $open['expires'] <= time() ) {
			return null;
		}
		$active  = AB_MCP_Sync_Anchor::active();
		$partner = AB_MCP_Sync_Anchor::partner();
		if ( null === $active || is_wp_error( $partner ) || ! hash_equals( (string) $open['pair'], (string) AB_MCP_Sync_Anchor::pair_print() ) ) {
			return null;
		}
		// Once: only the request that turns this very row to given.
		$open['given'] = true;
		if ( ! AB_MCP_Sync_Order::swap( self::OPTION_ORDER, $old, (string) wp_json_encode( $open ) ) ) {
			return null;
		}
		return array(
			'format'      => AB_MCP_Sync_Order::FORMAT,
			'order'       => $query['order'],
			'purpose'     => (string) $open['purpose'],
			'cursor'      => $open['cursor'],
			'report_hash' => $open['report_hash'],
			'refs'        => $open['refs'],
			'live'        => AB_MCP_Sync_Key::site_form( home_url() ),
			'staging'     => AB_MCP_Sync_Key::site_form( $partner ),
			'key_id'      => (string) $active['key_id'],
			'expires'     => (int) $open['expires'],
			'secret'      => (string) $open['secret'],
		);
	}

	/* ---------------------------------------------------- begin, go on */

	/**
	 * Begin a pickup: the click of a person (POST and nonce checked by the
	 * handler, $confirmed true then). A pickup begun before is replaced: the
	 * own one, or one of another person left off (LEFT); not one of another
	 * person that goes on, nor where it cannot be read (fresh()).
	 *
	 * @param bool          $confirmed True only after the nonce was checked.
	 * @param object|null   $fetcher   An object with get( $url, $args ), as AB_MCP_Sync_Fetcher; that one when null.
	 * @param callable|null $names     What the caller needs beside the pieces (N1 of «Pro-Klick»), called once with
	 *                                 the report_id when the report is done: objects, media (each kind and ref on
	 *                                 the staging site) and code (kind, ref and, where only some files are wanted,
	 *                                 paths), each a list; anything else names nothing. Null: only what Free fetches.
	 *                                 Pass the same to go_on(); one of NAMERS stays with this pickup, also for a
	 *                                 go_on() without it (F2).
	 * @return string|WP_Error What the page says.
	 */
	public static function begin( $confirmed, $fetcher = null, $names = null ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_staging_person', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
		}
		return self::locked(
			static function () use ( $fetcher, $names ) {
				$state = self::fresh();
				return is_wp_error( $state ) ? $state : self::run( $state, $fetcher, $names );
			}
		);
	}

	/**
	 * Go on with the pickup of this person, where it stood.
	 *
	 * @param object|null   $fetcher See begin().
	 * @param callable|null $names   See begin(); null: what the pickup keeps (NAMERS), else nothing.
	 * @return string|WP_Error What the page says.
	 */
	public static function go_on( $fetcher = null, $names = null ) {
		return self::locked(
			static function () use ( $fetcher, $names ) {
				$state = self::mine();
				if ( null === $state || 'done' === $state['stage'] ) {
					return self::said( 'nothing' );
				}
				// An open takeover keeps the report it works with (as fresh()).
				return self::run_open() ? self::said( 'run' ) : self::run( $state, $fetcher, $names );
			}
		);
	}

	/**
	 * The first fetching of a copy this site made of itself, while its guard
	 * stands (AB_MCP_Own_Copy_Arrive::state()): nobody could change the copy
	 * yet, so what it names now is what it got, and that is the base of its
	 * side of every pair (pairs_made(), AB_MCP_Sync_Unit_Proof::base()). One
	 * call begins it, or goes on with it, for BUDGET seconds. That it is this
	 * one stands in its state (arrival; no other has the field), so a request of another tab
	 * that goes on with it sets no other base.
	 *
	 * At its end, and only there, every pair stands: its stage is done, the
	 * stage pairs was not left (pairs_skipped), and the state the copy began
	 * from is used up. Without that it begins anew.
	 *
	 * @param object $fetcher See begin().
	 * @return array{done:bool,failed:bool,anew:bool} failed: no answer or a
	 *                                      refusal, anew: it began anew; neither
	 *                                      where another request or person fetches.
	 */
	public static function arrival( $fetcher ) {
		$over = static fn( $state ): bool => is_array( $state ) && ! empty( $state['arrival'] ) && 'done' === $state['stage'];
		$anew = false;
		$said = self::locked(
			static function () use ( $fetcher, $over, &$anew ) {
				$state = self::mine();
				if ( $over( $state ) && self::arrived_whole( $state ) ) {
					return '';
				}
				// What it took over is gone: it can only begin anew (GONE).
				if ( null === $state || empty( $state['arrival'] ) || $over( $state ) || 'ab_mcp_sync_pickup_gone' === $state['code'] ) {
					$anew  = null !== $state && ! empty( $state['arrival'] );
					$state = self::fresh();
					if ( is_wp_error( $state ) ) {
						return $state;
					}
					$state['arrival'] = true;
				} elseif ( self::run_open() ) {
					return self::said( 'run' );
				}
				require_once __DIR__ . '/class-sync-env.php';
				AB_MCP_Sync_Env::$arrival = true;
				try {
					return self::run( $state, $fetcher );
				} finally {
					AB_MCP_Sync_Env::$arrival = false;
				}
			}
		);
		$state = self::mine();
		$waits = is_wp_error( $said ) && in_array( $said->get_error_code(), array( 'ab_mcp_sync_pickup_running', 'ab_mcp_sync_pickup_another' ), true );
		return array(
			'done'   => ! is_wp_error( $said ) && $over( $state ) && self::arrived_whole( $state ),
			'failed' => ! $waits && is_wp_error( $said ),
			'anew'   => ! $waits && $anew,
		);
	}

	/**
	 * Whether the stage pairs of an arrival came to its end (arrival()).
	 *
	 * @param array $state The state, done.
	 * @return bool
	 */
	private static function arrived_whole( array $state ) {
		self::load();
		return ! in_array( 'pairs_skipped', (array) $state['notes'], true ) && '' === AB_MCP_Sync_Start::group( self::source() ) && '' !== AB_MCP_Sync_Start::noted( self::source() );
	}

	/**
	 * The packages of code the pickup of this person took over for its
	 * report (N1 of «Pro-Klick»: the files of the units of code its caller
	 * named), for the run of the code its caller begins with them: the
	 * report_id, the package ids and the units left out for the number of
	 * their files (short: kind, ref and the limit in MB of the memory of PHP
	 * that does not reach for them, 0 where no order names so many,
	 * units_step()); null where the pickup of this person for the pair as it
	 * is is not done. Reads only.
	 *
	 * @return array{report_id:string,packages:string[],short:array[]}|null
	 */
	public static function code_of() {
		$state = self::mine();
		if ( null === $state || 'done' !== $state['stage'] || ! is_string( $state['report_id'] ?? null ) ) {
			return null;
		}
		return array(
			'report_id' => (string) $state['report_id'],
			'packages'  => array_values( array_map( 'strval', (array) ( $state['code_ids'] ?? array() ) ) ),
			'short'     => array_values( (array) ( $state['short'] ?? array() ) ),
		);
	}

	/**
	 * Forget the pickup and its open order (the packages and the report
	 * the person has stay hers).
	 */
	public static function cancel() {
		delete_option( self::OPTION );
		delete_option( self::OPTION_ORDER );
	}

	/**
	 * The pickup of this person as the page shows it: its stage (inventory,
	 * report, pairs, objects, media, done), the packages taken over, the code
	 * of the last refusal ('' for none), the codes of files a package of
	 * media left out (media_too_large, media_unread) and of the stage pairs
	 * left (pairs_skipped), how many the stage pairs paired as the same
	 * (same) and as waiting for a click (open); null where there is none for
	 * this person and pair.
	 *
	 * @return array{stage:string,packages:int,code:string,notes:string[],same:int,open:int}|null
	 */
	public static function state() {
		$state = self::mine();
		return null === $state ? null : array(
			'stage'    => $state['stage'],
			'packages' => self::count_of( $state ),
			'code'     => $state['code'],
			'notes'    => array_values( (array) ( $state['notes'] ?? array() ) ),
			'same'     => (int) ( $state['same'] ?? 0 ),
			'open'     => (int) ( $state['open'] ?? 0 ),
		);
	}

	/**
	 * Whether the pickup of another person goes on (other()): the page
	 * begins none over it by itself (H2 of «Holen»), and begin() refuses
	 * (B1 of the Behebung). Reads only.
	 *
	 * @return bool
	 */
	public static function another() {
		return null !== self::other();
	}

	/**
	 * The seconds until the pickup of another person for the pair as it is,
	 * stored and not done, counts as left off (LEFT after the time its
	 * state was last kept; one kept before that time was kept counts as
	 * left off); 0 where the state cannot be read (fails closed: the page
	 * looks again at most five times, then its button stands); null for
	 * none, the own one or one left off. Reads only.
	 *
	 * @return int|null
	 */
	private static function other() {
		$state = self::stored();
		if ( false === $state ) {
			return 0;
		}
		$print = AB_MCP_Sync_Anchor::pair_print();
		if ( null === $state || null === $print || (int) $state['user'] === get_current_user_id() || ! hash_equals( (string) $state['pair'], $print ) || 'done' === $state['stage'] ) {
			return null;
		}
		// A time ahead of the clock counts as now.
		$left = min( self::LEFT, (int) ( $state['at'] ?? 0 ) + self::LEFT - time() );
		return $left > 0 ? $left : null;
	}

	/**
	 * The state of the pickup as it is stored, read past every cache where
	 * a database answers (begin() asks under the lock): null for none,
	 * false where it cannot be read (an error of the database, or a value
	 * that is no state).
	 *
	 * @return array|false|null
	 */
	private static function stored() {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			// Without a database (the unit tests).
			$state = get_option( self::OPTION, null );
		} else {
			$suppress = $wpdb->suppress_errors( true );
			$raw      = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			$failed   = '' !== (string) $wpdb->last_error;
			$wpdb->suppress_errors( $suppress );
			if ( $failed ) {
				return false;
			}
			$state = null === $raw ? null : maybe_unserialize( $raw );
		}
		if ( null === $state ) {
			return null;
		}
		return is_array( $state ) && isset( $state['user'], $state['pair'], $state['stage'] ) ? $state : false;
	}

	/**
	 * A print of the whole state of the pickup of this person as it is
	 * stored (its order, cursor, report and contents with it) and of the
	 * files of the package it goes on with that arrived so far (arrived()),
	 * for the page to see whether a click moved it on; '' where there is
	 * none. Reads only.
	 *
	 * @return string
	 */
	public static function footprint() {
		$state = self::mine();
		return null === $state ? '' : self::print_of( $state, self::arrived( $state ) );
	}

	/**
	 * The print of a state with the files of its package that arrived.
	 *
	 * @param array $state   State.
	 * @param int   $arrived arrived().
	 * @return string
	 */
	private static function print_of( array $state, $arrived ) {
		// The time it was kept is no progress (B1): a step kept again unchanged leaves the print.
		unset( $state['at'] );
		return substr( hash( 'sha256', (string) wp_json_encode( array( $state, (int) $arrived ) ) ), 0, 16 );
	}

	/**
	 * The files in the protected store of the package the pickup goes on
	 * with ($state['current']) that arrived so far: a part of a package that
	 * arrives moves the pickup on, though its state stays the same until the
	 * package is complete (Behebung S5). While the report is made, its parts
	 * so far, for the same reason. 0 where none goes on or none
	 * arrived, -1 where the store cannot be read. Reads only; the import as
	 * it is.
	 *
	 * @param array $state State.
	 * @return int
	 */
	private static function arrived( array $state ) {
		$id = is_array( $state['current'] ?? null ) ? (string) ( $state['current']['package_id'] ?? '' ) : '';
		if ( '' === $id && ( 'report' !== $state['stage'] || ! is_string( $state['report_id'] ?? null ) ) ) {
			return 0;
		}
		self::load();
		if ( '' === $id ) {
			$files = AB_MCP_Protected_Store::files( 'reports', $state['report_id'] );
			return is_wp_error( $files ) ? -1 : count( $files );
		}
		$groups = AB_MCP_Protected_Store::groups( 'in' );
		if ( is_wp_error( $groups ) ) {
			return -1;
		}
		foreach ( $groups as $group ) {
			if ( AB_MCP_Sync_Import::LABEL . $id === (string) $group['label'] && (int) $group['user_id'] === get_current_user_id() ) {
				$files = AB_MCP_Protected_Store::files( 'in', (string) $group['gid'] );
				return is_wp_error( $files ) ? -1 : count( $files );
			}
		}
		return 0;
	}

	/**
	 * The packages of the staging site taken over so far: those of the
	 * inventory, of the environment, of the contents and of code.
	 *
	 * @param array $state State.
	 * @return int
	 */
	private static function count_of( array $state ) {
		return count( $state['packages'] ) + count( (array) ( $state['env'] ?? array() ) ) + count( (array) ( $state['contents'] ?? array() ) ) + count( (array) ( $state['code_ids'] ?? array() ) );
	}

	/**
	 * Run a function of the pickup for a person, under the lock, which goes with
	 * the request (AB_MCP_Sync_Order::freed()), so the next click goes on at once.
	 *
	 * @param callable $run The function.
	 * @return string|WP_Error
	 */
	private static function locked( callable $run ) {
		return AB_MCP_Staging_Gate::as_person(
			static function () use ( $run ) {
				$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
				if ( null === $lock ) {
					return self::said( 'running' );
				}
				$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
				try {
					return $run();
				} finally {
					$free();
				}
			}
		);
	}

	/**
	 * Run the decision of a person (P2b of «Paaren», E) while the pickup
	 * stands still: under the lock of the pickup, so no fetching begins
	 * during it (the run it opens holds every later one, fresh()), and only
	 * where the pickup of this person is done with this very report; else
	 * the sentence with the way (not_idle()), also where the lock is held. A run begins under it all the same (fetching()).
	 *
	 * @param string   $report_id The report the page showed.
	 * @param callable $fn        The decision.
	 * @return mixed|WP_Error What $fn returns.
	 */
	public static function idle_for( $report_id, callable $fn ) {
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return self::not_idle();
		}
		$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
		try {
			$state = self::mine();
			if ( null === $state || 'done' !== $state['stage'] || ! is_string( $state['report_id'] ?? null ) || ! hash_equals( (string) $state['report_id'], (string) $report_id ) ) {
				return self::not_idle();
			}
			self::$idle = $lock;
			return $fn();
		} finally {
			self::$idle = null;
			$free();
		}
	}

	/**
	 * The refusal of a decision while the pickup does not stand still with
	 * the report the page showed (idle_for()); no case of the fetching
	 * itself (its form keeps its own state).
	 *
	 * @return WP_Error
	 */
	private static function not_idle() {
		return new WP_Error( 'ab_mcp_sync_decide_idle', __( 'This page was not taken over and nothing was written: the state of the staging site is being fetched right now, or another state was fetched since the page was loaded. Wait until the fetching is done, load the page AlphaBridge → Staging again, then use the button of the page.', 'alphabridge-mcp' ) );
	}

	/**
	 * Whether a fetching holds its lock now: held (AB_MCP_Sync_Order::held(),
	 * one that cannot be read counts as held) and not by the decision of this
	 * very request (idle_for()), read past every cache. Reads only.
	 *
	 * @return bool
	 */
	public static function fetching() {
		if ( ! AB_MCP_Sync_Order::held( self::OPTION_LOCK ) ) {
			return false;
		}
		return null === self::$idle || self::$idle !== AB_MCP_Sync_Order::row( self::OPTION_LOCK );
	}

	/**
	 * A new state for this person and the pair as it is, or why none.
	 *
	 * @return array|WP_Error
	 */
	private static function fresh() {
		$partner = AB_MCP_Sync_Anchor::partner();
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		$print = AB_MCP_Sync_Anchor::pair_print();
		if ( null === $print ) {
			return self::said( 'anchor' );
		}
		if ( self::run_open() ) {
			return self::said( 'run' );
		}
		// The pickup of another person goes on, or cannot be read: it stays as it is (B1).
		if ( null !== self::other() ) {
			return self::said( 'another' );
		}
		delete_option( self::OPTION_ORDER );
		return array(
			'user'      => get_current_user_id(),
			'pair'      => $print,
			'stage'     => 'inventory',
			'cursor'    => null,
			'current'   => null,
			'packages'  => array(),
			'report_id' => null,
			'code'      => '',
			// The status of the server of the staging site beside the code copy_failed.
			'http'      => 0,
			'hash'      => null,
			'objects'   => array(),
			'media'     => array(),
			'contents'  => array(),
			// The packages of the environment (E3 of «Pro-Klick»), the units
			// of code still to order (kind, ref, paths) and the packages of code.
			'env'       => array(),
			'units'     => array(),
			'code_ids'  => array(),
			// The units left out for the number of their files: kind, ref, limit (code_of()).
			'short'     => array(),
			// How many units of one file an order may name (asked()): most, once
			// the staging site did not answer in time; next, while an order it
			// could not pack is split; 0 for FILE_UNITS. When it last did not
			// answer in time, and how often it was asked again since (units_step()).
			'most'      => 0,
			'next'      => 0,
			'late'      => 0,
			'waits'     => 0,
			// The name of what its caller names beside the pieces (NAMERS), '' for none (F2).
			'names'     => '',
			'renewed'   => false,
			'notes'     => array(),
			'missed'    => 0,
			// The stage pairs: '' not yet, its part as it goes, 'done'; how many pairs it made, and what the page counts of them (pairs_made()).
			'paired'    => '',
			'made'      => 0,
			'same'      => 0,
			'open'      => 0,
		);
	}

	/**
	 * Whether a takeover is open on this site (its report is not replaced):
	 * also where the runs cannot be read, so the fetching fails closed (H1,
	 * the order after R4 (1)).
	 *
	 * @return bool
	 */
	private static function run_open() {
		self::load();
		if ( ! AB_MCP_Sync_Schema::available() ) {
			return false;
		}
		$open = AB_MCP_Sync_Run::open_run();
		return is_array( $open ) || is_wp_error( $open );
	}

	/**
	 * The state of this person for the pair as it is; null for none.
	 *
	 * @return array|null
	 */
	private static function mine() {
		$state = get_option( self::OPTION, null );
		if ( ! is_array( $state ) || ! isset( $state['user'], $state['pair'], $state['stage'], $state['packages'], $state['code'] ) ) {
			return null;
		}
		$print = AB_MCP_Sync_Anchor::pair_print();
		return (int) $state['user'] === get_current_user_id() && null !== $print && hash_equals( (string) $state['pair'], $print ) ? $state : null;
	}

	/**
	 * Keep the state (no autoload), with the time it was kept: the pickup
	 * of another person counts as left off LEFT after it (B1).
	 *
	 * @param array $state State.
	 */
	private static function keep( array $state ) {
		$state['at'] = time();
		update_option( self::OPTION, $state, false );
	}

	/**
	 * The classes of the import and the report.
	 */
	private static function load() {
		require_once __DIR__ . '/class-sync-export.php';
		require_once __DIR__ . '/class-sync-start.php';
		require_once dirname( __DIR__ ) . '/class-transfer.php';
		AB_MCP_Transfer::load();
	}

	/**
	 * Steps of the pickup for BUDGET seconds, one alone where little memory is
	 * left (AB_MCP_Sync_Resources::tight()).
	 *
	 * @param array         $state   State.
	 * @param object|null   $fetcher See begin().
	 * @param callable|null $names   See begin().
	 * @return string|WP_Error
	 */
	private static function run( array $state, $fetcher, $names = null ) {
		self::load();
		$fetcher = null === $fetcher ? new AB_MCP_Sync_Fetcher() : $fetcher;
		$until   = self::now() + self::BUDGET;
		if ( is_string( $names ) && in_array( $names, self::NAMERS, true ) ) {
			// It stays with this pickup, kept with its state (F2).
			$state['names'] = $names;
		}
		$held        = (string) ( $state['names'] ?? '' );
		$held        = in_array( $held, self::NAMERS, true ) && is_callable( $held ) ? $held : null;
		self::$names = is_callable( $names ) ? $names : $held;
		$first       = true;
		try {
			do {
				$stage = $state['stage'];
				if ( 'report' === $stage ) {
					$step = self::report_step( $state );
				} elseif ( 'pairs' === $stage ) {
					$step = self::pairs_step( $state );
				} elseif ( 'objects' === $stage || 'media' === $stage ) {
					$step = self::contents_step( $state, $fetcher );
				} elseif ( 'units' === $stage ) {
					$step = self::units_step( $state, $fetcher, $first );
				} elseif ( 'env' === $stage ) {
					$step = self::env_step( $state, $fetcher );
				} else {
					$step = self::inventory_step( $state, $fetcher );
				}
				$step          = is_wp_error( $step ) ? self::plain( $step, $stage ) : $step;
				$state['code'] = is_wp_error( $step ) ? (string) $step->get_error_code() : '';
				$state['http'] = is_wp_error( $step ) ? (int) ( ( (array) $step->get_error_data() )['http'] ?? 0 ) : 0;
				self::keep( $state );
				if ( is_wp_error( $step ) ) {
					return $step;
				}
				$first = false;
			} while ( 'done' !== $state['stage'] && false !== $step && self::now() < $until && ! AB_MCP_Sync_Resources::tight() );
		} finally {
			self::$names = null;
		}
		if ( 'done' === $state['stage'] ) {
			$done   = __( 'The state of the staging site is here: its report is ready for the takeover on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
			$missed = (int) ( $state['missed'] ?? 0 );
			/* translators: %d: the files of the staging site that did not come along. */
			return 0 === $missed ? $done : $done . ' ' . sprintf( _n( '%d file of the copy did not come along. Under More settings → Takeover you see which one, and what to do for it.', '%d files of the copy did not come along. Under More settings → Takeover you see which ones, and what to do for each.', $missed, 'alphabridge-mcp' ), $missed );
		}
		return self::goes_on( self::count_of( $state ) );
	}

	/**
	 * A refusal of a step in the words of this page (no names of tools): its
	 * own, one of the fetcher and one of the pair as they are; one of the
	 * storage of this site, of the report or of the import as a plain
	 * sentence with its way; a package or report of it that is gone as the
	 * new beginning (Behebung K1).
	 *
	 * @param WP_Error $error The refusal.
	 * @param string   $stage The stage the step was in.
	 * @return WP_Error
	 */
	private static function plain( WP_Error $error, $stage ) {
		$code = (string) $error->get_error_code();
		if ( 0 === strpos( $code, 'ab_mcp_sync_pickup_' ) || 0 === strpos( $code, 'ab_mcp_sync_anchor_' ) || in_array( $code, self::FETCHER_SAID, true ) ) {
			return $error;
		}
		// WordPress on the staging site newer than here (or a version unread): its own way, not a second try (B3).
		if ( 'ab_mcp_sync_report_wordpress' === $code ) {
			return self::said( 'wordpress' );
		}
		if ( in_array( $code, array_merge( self::NO_REPORT, self::GONE ), true ) ) {
			return self::said( 'gone' );
		}
		if ( 'ab_mcp_store_quota' === $code ) {
			// The packages of earlier fetchings made room already (imported()).
			return self::said( 'too_much' );
		}
		if ( 0 === strpos( $code, 'ab_mcp_store_' ) ) {
			return self::said( 'store_here' );
		}
		if ( 'pairs' === $stage ) {
			return self::said( 'pairs' );
		}
		return self::said( 'report' === $stage ? 'report' : 'import' );
	}

	/**
	 * The sentence while fetching goes on.
	 *
	 * @param int $packages The packages taken over so far.
	 * @return string
	 */
	public static function goes_on( $packages ) {
		/* translators: %d: the packages of the staging site taken over so far. */
		return sprintf( _n( 'Fetching goes on: %d package of the staging site is here so far. Use Continue fetching to go on.', 'Fetching goes on: %d packages of the staging site are here so far. Use Continue fetching to go on.', $packages, 'alphabridge-mcp' ), $packages );
	}

	/**
	 * Seconds, from the clock of the budget.
	 *
	 * @return float
	 */
	private static function now() {
		return null === self::$clock ? microtime( true ) : (float) call_user_func( self::$clock );
	}

	/**
	 * One step of the inventory: order the next package of the series, or
	 * take the package of the last order further.
	 *
	 * @param array  $state   State (changed).
	 * @param object $fetcher Fetcher.
	 * @return null|WP_Error
	 */
	private static function inventory_step( array &$state, $fetcher ) {
		if ( null === $state['current'] ) {
			$package = self::order( 'inventory', $state['cursor'], $fetcher );
			if ( is_wp_error( $package ) ) {
				return $package;
			}
			$state['current'] = array(
				'package_id' => $package['package_id'],
				'fetch'      => $package['fetch'],
				'cursor'     => $package['cursor'],
			);
			$args             = array(
				'package_id' => $package['package_id'],
				'manifest'   => $package['manifest'],
				'purpose'    => 'inventory',
				'fetch'      => $package['fetch'],
			);
		} else {
			$args = array(
				'package_id' => $state['current']['package_id'],
				'fetch'      => $state['current']['fetch'],
			);
		}
		$taken = self::imported( $state, $args, $fetcher );
		if ( true !== $taken ) {
			return $taken;
		}
		$state['packages'][] = (string) $state['current']['package_id'];
		$state['cursor']     = $state['current']['cursor'];
		$state['current']    = null;
		if ( null === $state['cursor'] ) {
			// The environment next, always (E3 of «Pro-Klick»).
			$state['stage'] = 'env';
		} elseif ( count( $state['packages'] ) >= AB_MCP_Sync_Proposal::MAX_PACKAGES ) {
			return self::said( 'failed' );
		}
		return null;
	}

	/**
	 * One step of the environment (E3 of «Pro-Klick»): order the next
	 * package of its series, or take the package of the last order further;
	 * after the last one the report. A staging site that takes no order of
	 * the environment (an older version: order() gives null), or a series
	 * longer than a report takes, leaves the environment out: the report is
	 * made without it and says so with its way, as before. At the arrival
	 * (arrival()) such a copy is one that did not answer: it is asked again.
	 *
	 * @param array  $state   State (changed).
	 * @param object $fetcher Fetcher.
	 * @return null|WP_Error
	 */
	private static function env_step( array &$state, $fetcher ) {
		if ( null === $state['current'] ) {
			$package = self::order( 'env', $state['cursor'], $fetcher );
			if ( null === $package ) {
				return empty( $state['arrival'] ) ? self::without_env( $state ) : self::said( 'not_taken' );
			}
			if ( is_wp_error( $package ) ) {
				return $package;
			}
			$state['current'] = array(
				'package_id' => $package['package_id'],
				'fetch'      => $package['fetch'],
				'cursor'     => $package['cursor'],
			);
			$args             = array(
				'package_id' => $package['package_id'],
				'manifest'   => $package['manifest'],
				'purpose'    => 'env',
				'fetch'      => $package['fetch'],
			);
		} else {
			$args = array(
				'package_id' => $state['current']['package_id'],
				'fetch'      => $state['current']['fetch'],
			);
		}
		$taken = self::imported( $state, $args, $fetcher );
		if ( true !== $taken ) {
			return $taken;
		}
		$state['env'][]   = (string) $state['current']['package_id'];
		$state['cursor']  = $state['current']['cursor'];
		$state['current'] = null;
		if ( null === $state['cursor'] ) {
			$state['stage'] = 'report';
		} elseif ( count( $state['env'] ) >= AB_MCP_Sync_Report::MAX_ENVIRONMENT ) {
			return self::without_env( $state );
		}
		return null;
	}

	/**
	 * The report without the environment (env_step()).
	 *
	 * @param array $state State (changed).
	 * @return null
	 */
	private static function without_env( array &$state ) {
		$state['env']     = array();
		$state['cursor']  = null;
		$state['current'] = null;
		$state['stage']   = 'report';
		return null;
	}

	/**
	 * Before the first report of a fetching: what both sites began from, of
	 * what a person translated by hand (AB_MCP_Sync_Translations::settle()), a
	 * language after the other, under the lock of the runs and in one
	 * transaction of the pairs each. Only where this site takes them. While a
	 * run is open, and on a table without transactions, they stay as they are:
	 * the report goes on, and the next fetching does it.
	 *
	 * @param array $state State (changed): texts, how many languages are done, or done.
	 * @return null|WP_Error
	 */
	private static function texts_settled( array &$state ) {
		$of   = AB_MCP_Sync_Translations::taken_here() ? array_chunk( AB_MCP_Sync_Translations::refs(), count( AB_MCP_Sync_Translations::BUNDLES ) ) : array();
		$at   = (int) ( $state['texts'] ?? 0 );
		$copy = ! isset( $of[ $at ] ) ? null : AB_MCP_Sync_Proposal::staging( $state['packages'] );
		if ( is_wp_error( $copy ) ) {
			return $copy;
		}
		$until = self::now() + AB_MCP_Sync_Translations::SETTLE;
		for ( $source = self::source(); isset( $of[ $at ] ) && self::now() < $until; ++$at ) {
			$lines = array_filter( $copy['lines'], static fn( array $line ): bool => AB_MCP_Sync_Translations::KIND === $line['kind'] && in_array( $line['ref'] ?? null, $of[ $at ], true ) );
			$here  = array() === $lines ? array() : AB_MCP_Sync_Proposal::bundles_now( $of[ $at ] );
			$done  = is_wp_error( $here ) || array() === $here ? $here : AB_MCP_Sync_Run::under_lock(
				static function () use ( $source, $lines, $here ) {
					$open = AB_MCP_Sync_Run::open_run();
					return null !== $open ? $open : AB_MCP_Sync_Pairs::transaction( static fn() => AB_MCP_Sync_Translations::settle( $source, $lines, $here ) );
				},
				self::said( 'pairs' )->get_error_message()
			);
			if ( is_wp_error( $done ) && 'ab_mcp_staging_pairs_engine' !== $done->get_error_code() ) {
				return $done;
			}
		}
		$state['texts'] = isset( $of[ $at ] ) ? $at : 'done';
		return null;
	}

	/**
	 * One step of the report of the person: begun with the packages of the
	 * series and of the environment, gone on with its report_id.
	 *
	 * @param array $state State (changed).
	 * @return null|WP_Error
	 */
	private static function report_step( array &$state ) {
		if ( null === $state['report_id'] && 'done' !== ( $state['texts'] ?? 0 ) ) {
			$settled = self::texts_settled( $state );
			if ( is_wp_error( $settled ) || 'done' !== $state['texts'] ) {
				return $settled;
			}
		}
		$answer = null === $state['report_id']
			? AB_MCP_Sync_Report::call(
				array(
					'packages'    => $state['packages'],
					'environment' => array_values( (array) ( $state['env'] ?? array() ) ),
				)
			)
			: AB_MCP_Sync_Report::call( array( 'report_id' => $state['report_id'] ) );
		if ( is_wp_error( $answer ) ) {
			$state['report_id'] = null;
			return $answer;
		}
		$state['report_id'] = (string) $answer['report_id'];
		if ( empty( $answer['done'] ) ) {
			return null;
		}
		$state['hash'] = (string) $answer['report_hash'];
		// The first report of a fetching with entries to pair, or units
		// (units_wait()), or a pair whose object the copy made anew
		// (anew_wait()), or of a copy with a state it began from
		// (AB_MCP_Sync_Start), also one used up already of which something is
		// still to pair (late()): the stage pairs, once (a state of before it
		// has none: '').
		$first = '' === ( $state['paired'] ?? '' );
		$began = $first ? AB_MCP_Sync_Start::group( self::source() ) : '';
		if ( is_wp_error( $began ) ) {
			return $began;
		}
		$began = '' !== $began;
		$late  = $first && ! $began && array() !== self::late();
		$found = $first ? AB_MCP_Sync_Report::find( $state['report_id'], self::source() ) : null;
		$short = is_array( $found ) && ! empty( $state['arrival'] ) ? self::uploads_short( $found ) : false;
		if ( false !== $short ) {
			if ( is_wp_error( $short ) ) {
				return $short;
			}
			// No other fetching knows what the copy got: both sites read their plugins and files once more.
			$state['report_id'] = null;
			$state['hash']      = null;
			$state['env']       = array();
			$state['cursor']    = null;
			$state['stage']     = 'env';
			return self::said( 'not_taken' );
		}
		$units = is_array( $found ) ? self::units_wait( $found, self::source(), ! empty( $state['arrival'] ) ) : $found;
		if ( is_wp_error( $units ) ) {
			return $units;
		}
		$units = array() !== (array) $units;
		$anew  = is_array( $found ) ? self::anew_wait( $found, self::source() ) : array();
		if ( is_wp_error( $anew ) ) {
			return $anew;
		}
		$anew = array() !== $anew;
		if ( $began || $late || ( $first && ( $units || $anew || (int) ( $answer['counts']['actions']['pair'] ?? 0 ) > 0 ) ) ) {
			$state['paired'] = array(
				'report' => $state['report_id'],
				'start'  => $began || $late ? 0 : null,
				'late'   => $late,
				'units'  => $units,
				'anew'   => $anew,
				'after'  => 0,
				'begun'  => false,
				'again'  => false,
			);
			$state['stage']  = 'pairs';
			return null;
		}
		$state['paired'] = 'done';
		// Of what was removed on the copy before its first fetching only what this report still proves is kept.
		$found = AB_MCP_Sync_Report::find( $state['report_id'], self::source() );
		if ( is_array( $found ) ) {
			AB_MCP_Sync_Start::still( self::source(), (array) ( $found['index']['removed'] ?? array() ) );
		}
		return self::contents_of( $state );
	}

	/**
	 * The same click goes on with the contents of the first page of pieces
	 * of the report of the person, with what the caller names beside them
	 * (named()), then the files of the units of code it names.
	 *
	 * @param array $state State (changed).
	 * @return null|WP_Error
	 */
	private static function contents_of( array &$state ) {
		$refs = AB_MCP_Transfer::piece_refs( $state['report_id'] );
		if ( is_wp_error( $refs ) ) {
			return $refs;
		}
		$named            = self::named( (string) $state['report_id'] );
		$state['objects'] = self::joined( $refs['objects'], $named['objects'] );
		$state['media']   = self::joined( $refs['media'], $named['media'] );
		$state['units']   = $named['code'];
		$state['stage']   = array() !== $state['objects'] ? 'objects' : self::after( $state, 'objects' );
		return null;
	}

	/**
	 * The stage after the contents of $purpose: the media after the
	 * objects, the units of code after both, then done.
	 *
	 * @param array  $state   State.
	 * @param string $purpose objects or media.
	 * @return string
	 */
	private static function after( array $state, $purpose ) {
		if ( 'objects' === $purpose && array() !== (array) ( $state['media'] ?? array() ) ) {
			return 'media';
		}
		return array() !== (array) ( $state['units'] ?? array() ) ? 'units' : 'done';
	}

	/**
	 * What the caller of begin() or go_on() names beside the pieces for the
	 * report (N1 of «Pro-Klick»), each entry as an order takes it: objects
	 * and media by kind and ref on the staging site, code by kind, ref and
	 * paths (a list of texts, or none for every file); each once, anything
	 * else left out. Nothing without a caller that names.
	 *
	 * @param string $report_id The report of the person, done.
	 * @return array{objects:array[],media:array[],code:array[]}
	 */
	private static function named( $report_id ) {
		$out   = array(
			'objects' => array(),
			'media'   => array(),
			'code'    => array(),
		);
		$names = self::$names;
		$said  = null === $names ? null : call_user_func( $names, $report_id );
		if ( ! is_array( $said ) ) {
			return $out;
		}
		foreach ( array_keys( $out ) as $list ) {
			$seen = array();
			foreach ( isset( $said[ $list ] ) && is_array( $said[ $list ] ) ? $said[ $list ] : array() as $one ) {
				if ( ! is_array( $one ) || ! isset( $one['kind'], $one['ref'] ) || ! is_string( $one['kind'] ) || ! is_scalar( $one['ref'] ) || isset( $seen[ $one['kind'] . "\0" . $one['ref'] ] ) ) {
					continue;
				}
				$seen[ $one['kind'] . "\0" . $one['ref'] ] = true;
				$entry = array(
					'kind' => $one['kind'],
					'ref'  => (string) $one['ref'],
				);
				if ( 'code' === $list && isset( $one['paths'] ) ) {
					if ( ! is_array( $one['paths'] ) || ! array_is_list( $one['paths'] ) || array() === $one['paths'] || array_filter( $one['paths'], 'is_string' ) !== $one['paths'] ) {
						continue;
					}
					$entry['paths'] = array_values( array_unique( $one['paths'] ) );
				}
				$out[ $list ][] = $entry;
			}
		}
		return $out;
	}

	/**
	 * The refs of the pieces with those named beside them, each kind and ref
	 * once, those of the pieces first.
	 *
	 * @param array[] $refs  The refs of the pieces.
	 * @param array[] $named The refs named.
	 * @return array[]
	 */
	private static function joined( array $refs, array $named ) {
		$out = array();
		foreach ( array_merge( $refs, $named ) as $one ) {
			$out[ $one['kind'] . "\0" . $one['ref'] ] = $one;
		}
		return array_values( $out );
	}

	/* ------------------------------------------------------------ pairs */

	/**
	 * One step of the stage pairs (P1 of «Paaren»). First, for a copy with a
	 * state it began from (AB_MCP_Sync_Start), the lines of that state, by
	 * kind and ref whatever the report says of them (pairs_began()): each
	 * that counts gets its pair with that state as its base, so the report
	 * tells which site changed the object since; at the arrival of a copy
	 * (arrival()) the side of the copy with what it got. Where that state was used up
	 * before the entrance into the trash of this site was there, the lines
	 * of late() instead, once. Then, at every fetching, the
	 * units both sites have (units_made()), and the pairs whose object a
	 * person made anew on the copy (anew_made()). Then the next part of the
	 * entries of the first report (at most $pairs_step that pairable() lets
	 * through, after the last one), their lines of both sites as the report
	 * compared them (A of «Paaren»), the live objects read fresh once; then
	 * under the lock of the write boundary, while no run is open, the pairs
	 * of the source read once (places, H1), and in one transaction of the
	 * pairs each entry as same() says: a pair active or unclear from the
	 * clone, with the hashes of the lines as its bases. A pair there already
	 * with exactly these objects, bases and origin counts (a part made once
	 * more); where one of the objects has another pair, none is made; a pair
	 * create() refuses for itself stays out (P1-B2 a); any other failure
	 * takes the whole part back. Before the part a mark is kept: a step that
	 * finds it (the request ended between the commit and the state kept, or
	 * the part failed) makes the part once more and counts what it made;
	 * the second time the stage is left with a note, and fetching goes on
	 * (P1-B2 b). When the entries are through, the state is used up (what was
	 * removed on the copy since stays noted, AB_MCP_Sync_Start::removed()), and the
	 * report is made once more where a pair was made, else the contents come.
	 *
	 * @param array $state State (changed).
	 * @return null|false|WP_Error False where the next request goes on.
	 */
	private static function pairs_step( array &$state ) {
		$paired = $state['paired'] ?? 'done';
		if ( ! is_array( $paired ) ) {
			return self::pairs_end( $state );
		}
		$before = $paired;
		if ( ! empty( $paired['begun'] ) ) {
			if ( ! empty( $paired['again'] ) ) {
				return self::pairs_left( $state );
			}
			$paired['again'] = true;
		}
		$paired['begun']  = true;
		$state['paired'] = $paired;
		self::keep( $state );
		$source = self::source();
		$found  = AB_MCP_Sync_Report::find( (string) $paired['report'], $source );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$from    = isset( $paired['start'] );
		$late    = $from && ! empty( $paired['late'] );
		$units   = ! $from && ! empty( $paired['units'] );
		$anew    = ! $from && ! $units && ! empty( $paired['anew'] );
		$arrival = ! empty( $state['arrival'] );
		$lines   = $units ? AB_MCP_Sync_Unit_Proof::of_report( (string) $paired['report'], $source, $arrival ) : self::pairs_lines( $found, $source, $arrival );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		if ( $units || $anew ) {
			$part = $units ? self::units_wait( $found, $source, $arrival ) : self::anew_wait( $found, $source );
			// Those after the last one the request before was through with, by its place in the report: what the list leaves out may change in between.
			$after = (array) ( $paired['unit'] ?? array() );
			$part  = is_wp_error( $part ) ? $part : array( 'entries' => array() === $after ? $part : array_values( array_filter( $part, static fn( $entry ): bool => self::unit_place( $entry ) > $after ) ), 'next' => null );
		} else {
			$part = $from ? self::pairs_began( $lines, (int) $paired['start'], $late, $arrival ) : self::pairs_part( $found, (int) $paired['after'] );
		}
		if ( is_wp_error( $part ) ) {
			return $part;
		}
		$objects = array();
		foreach ( $from || $units || $anew ? array() : $part['entries'] as $entry ) {
			// One of the state has its pair already (pairs_made()): nothing asks what it is now.
			if ( ! self::by_state( $lines, (string) $entry['kind'], (string) $entry['staging']['ref'], (string) $entry['live']['ref'] ) ) {
				$objects[] = array(
					'kind' => (string) $entry['kind'],
					'ref'  => (string) $entry['live']['ref'],
				);
			}
		}
		$now = array() === $objects ? array() : AB_MCP_Sync_Proposal::live_lines_now( $objects );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$apart = array_fill_keys( array_map( 'strval', (array) get_option( self::OPTION_APART, array() ) ), true );
		$made  = array() === $part['entries'] ? array(
			'made' => 0,
			'same' => 0,
			'open' => 0,
		) : AB_MCP_Sync_Run::under_lock(
			static function () use ( $part, $lines, $now, $apart, $source, $units, $anew, $arrival ) {
				$open = AB_MCP_Sync_Run::open_run();
				if ( is_array( $open ) || is_wp_error( $open ) ) {
					return self::said( 'run' );
				}
				if ( $units ) {
					return AB_MCP_Sync_Pairs::transaction( static fn() => self::units_made( $part['entries'], $lines, $apart, $source ) );
				}
				if ( $anew ) {
					return AB_MCP_Sync_Pairs::transaction( static fn() => self::anew_made( $part['entries'] ) );
				}
				$pairs = array();
				$after = 0;
				do {
					$page = AB_MCP_Sync_Pairs::page_source( $source, $after );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
					$pairs = array_merge( $pairs, $page['pairs'] );
					$after = $page['next'];
				} while ( null !== $after );
				$by = AB_MCP_Sync_Proposal::paired( $pairs );
				return AB_MCP_Sync_Pairs::transaction(
					static function () use ( $part, $lines, $now, $apart, $source, $by, $arrival ) {
						return self::pairs_made( $part['entries'], $lines, $now, $apart, $source, $by, $arrival );
					}
				);
			},
			self::said( 'pairs' )->get_error_message()
		);
		if ( is_wp_error( $made ) ) {
			$code = (string) $made->get_error_code();
			if ( 'ab_mcp_staging_pairs_engine' === $code ) {
				// The table keeps no transactions: no stage, fetching goes on as before.
				return self::pairs_left( $state );
			}
			if ( in_array( $code, array( 'ab_mcp_sync_pickup_run', 'ab_mcp_sync_run_busy' ), true ) ) {
				// Nothing was tried: the mark as it was.
				$state['paired'] = $before;
			}
			return $made;
		}
		$done = (int) ( $made['done'] ?? 0 );
		unset( $made['done'] );
		foreach ( $made as $what => $count ) {
			$state[ $what ] = (int) ( $state[ $what ] ?? 0 ) + $count;
		}
		if ( $units && $arrival && $done < count( $part['entries'] ) ) {
			// No other fetching knows what the copy got: the next request goes on with the next unit.
			$state['paired'] = array(
				'unit'  => $done > 0 ? self::unit_place( $part['entries'][ $done - 1 ] ) : ( $paired['unit'] ?? array() ),
				'begun' => false,
				'again' => false,
			) + $before;
			return false;
		}
		if ( $late && null === $part['next'] ) {
			AB_MCP_Sync_Start::late_done( $source, self::late_kinds() );
		}
		if ( $from || $units || $anew || null !== $part['next'] ) {
			// After the last line of the state (start null) the units, then what was made anew, then the entries of the report begin.
			$state['paired'] = array(
				'report' => $paired['report'],
				'start'  => $from ? $part['next'] : null,
				'late'   => $late && null !== $part['next'],
				'units'  => $from && ! empty( $paired['units'] ),
				'anew'   => ( $from || $units ) && ! empty( $paired['anew'] ),
				'after'  => $from || $units || $anew ? 0 : $part['next'],
				'begun'  => false,
				'again'  => false,
			);
			return null;
		}
		if ( $arrival ) {
			$lacks = self::units_lack( $found, (string) $paired['report'], $source, $apart );
			if ( false !== $lacks ) {
				// Once more from the first unit on.
				$state['paired'] = array( 'units' => true, 'unit' => array(), 'after' => 0, 'begun' => false, 'again' => false ) + $before;
				return is_wp_error( $lacks ) ? $lacks : self::said( 'pairs' );
			}
		}
		// What was removed on the copy before now gets no pair: kept here, or no later report could say it. At its arrival nobody removed anything there.
		$removed = $arrival ? array() : (array) ( $found['index']['removed'] ?? array() );
		AB_MCP_Sync_Start::still( $source, $removed );
		AB_MCP_Sync_Start::used( $source, $removed, self::late_kinds(), $arrival ? $lines['s'] : array() );
		return self::pairs_end( $state );
	}

	/** Seconds after which units_made() gives no further file of the uploads a pair: a site may have thousands of them, and the next fetching goes on; at the arrival of a copy (arrival()) the next request. */
	const UPLOAD_PAIRS = 5;

	/**
	 * The units of a report the stage pairs has something to do for
	 * (AB_MCP_Sync_Pairs::COPY_PARTS), the files of the uploads last, those
	 * that are the same on both sites after the others: one both sites have, read whole and
	 * without a lock, that has no pair; or one of an earlier fetching
	 * (AB_MCP_Sync_Pairs::by_copy()) that changed alike on both sites since, or
	 * is the same there after an «Undo» made its pair unclear, or of a plugin
	 * the copy turned on since.
	 * What each gets says AB_MCP_Sync_Unit_Proof::base(): not one that differs
	 * and the state the copy began from does not know. And one that
	 * state knows and one site deleted since: this one, or the copy, which says
	 * so itself (AB_MCP_Sync_Gone::deleted_unit()); its pair keeps it known.
	 * At the arrival of a copy (arrival()) each the copy has and no pair names,
	 * whatever that state knows of it, and none it has not.
	 *
	 * @param array  $found   AB_MCP_Sync_Report::find(), done.
	 * @param string $source  The source of the confirmed key.
	 * @param bool   $arrival Whether this is the arrival.
	 * @return array[]|WP_Error The entries, in the same order for the same report.
	 */
	private static function units_wait( array $found, $source, $arrival = false ) {
		$out   = array( array(), array(), array() );
		$began = AB_MCP_Sync_Start::units( $source );
		if ( is_wp_error( $began ) ) {
			return $began;
		}
		foreach ( array() === (array) ( $found['head']['environment'] ?? array() ) ? array() : $found['index']['parts'] as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				$parts = 'environment' === ( $entry['kind'] ?? null ) ? AB_MCP_Sync_Pairs::COPY_PARTS[ $entry['subtype'] ?? '' ] ?? null : null;
				if ( null === $parts || isset( $entry['held'] ) || ! AB_MCP_Sync_Pairs::valid_ref( $entry['ref'] ) ) {
					// No pair can hold its name: this one stays without, the others get theirs.
					continue;
				}
				if ( 'upload' === $entry['subtype'] && ! AB_MCP_Sync_Env::noted_upload( $entry['ref'] ) ) {
					// It stays with its site: no pair names it.
					continue;
				}
				if ( 'font' === $entry['subtype'] && ! $arrival && empty( $entry['pair'] ) && ! isset( $began[ "font\0" . $entry['ref'] ] ) && ! AB_MCP_Sync_Start::font_told( $source, $entry['ref'] ) ) {
					// Its entry in the font library has no base either.
					continue;
				}
				if ( $arrival && empty( $entry['pair'] ) ) {
					$does = in_array( $entry['result'], array( 'equal', 'differs', 'only_staging' ), true ) || ( is_array( $entry['staging'] ?? null ) && ! empty( $entry['deleted'] ) );
				} elseif ( 'only_staging' === $entry['result'] || ! empty( $entry['deleted'] ) ) {
					// Deleted here since the copy was made, or there: the state says that both had it.
					$does = empty( $entry['pair'] ) && array() === array_diff( $parts, array_keys( $began[ $entry['subtype'] . "\0" . $entry['ref'] ] ?? array() ) );
				} elseif ( empty( $entry['pair'] ) ) {
					$does = in_array( $entry['result'], array( 'equal', 'differs' ), true ) && array() === array_diff( array_intersect( $parts, (array) ( $entry['differs'] ?? array() ) ), array_keys( $began[ $entry['subtype'] . "\0" . $entry['ref'] ] ?? array() ) );
				} else {
					$does = ( 'active' !== $entry['pair']['state'] && 'equal' === $entry['result'] ) || array() !== array_intersect( $parts, array_keys( (array) ( $entry['parts'] ?? array() ), 'changed_alike', true ) )
						|| ( 'open' === ( $entry['parts']['activation'] ?? null ) && AB_MCP_Sync_Pairs::turns_on( (array) ( $entry['staging'] ?? array() ), (array) ( $entry['live'] ?? array() ) ) );
					$pair = $does ? AB_MCP_Sync_Pairs::get( (int) $entry['pair']['id'] ) : null;
					$does = is_array( $pair ) && AB_MCP_Sync_Pairs::by_copy( $pair );
				}
				if ( $does ) {
					$out[ self::unit_place( $entry )[0] ][] = $entry;
				}
			}
		}
		return array_merge( ...$out );
	}

	/**
	 * Where an entry stands in the list of units_wait(), by the report alone.
	 *
	 * @param array $entry The entry.
	 * @return int[] The part of the list, and its number in the report.
	 */
	private static function unit_place( array $entry ) {
		return array( 'upload' !== $entry['subtype'] ? 0 : ( 'equal' !== $entry['result'] ? 1 : 2 ), (int) $entry['n'] );
	}

	/**
	 * Whether one of the sites had too little time to tell the files of its
	 * uploads from those of its images, so that the report names none of them.
	 *
	 * @param array $found AB_MCP_Sync_Report::find(), done.
	 * @return bool|WP_Error
	 */
	private static function uploads_short( array $found ) {
		$units = AB_MCP_Sync_Report::units( $found, array( 'upload' ) );
		return is_wp_error( $units ) ? $units : in_array( 'attachments_too_many', array_column( $units[ "upload\0*" ] ?? array(), 'cause' ), true );
	}

	/**
	 * Whether a unit of the report that gets a pair at the arrival of a copy
	 * has none: what units_made() left out was no unit of this site then, and
	 * is one now. Not one no pair can name.
	 *
	 * @param array  $found  AB_MCP_Sync_Report::find(), done.
	 * @param string $report Its id.
	 * @param string $source The source of the confirmed key.
	 * @param array  $apart  As units_made().
	 * @return bool|WP_Error
	 */
	private static function units_lack( array $found, $report, $source, array $apart ) {
		$list  = self::units_wait( $found, $source, true );
		$proof = is_wp_error( $list ) ? $list : AB_MCP_Sync_Unit_Proof::of_report( $report, $source, true );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
		$has   = array();
		$after = 0;
		do {
			$page = AB_MCP_Sync_Pairs::page_source( $source, $after );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			foreach ( $page['pairs'] as $pair ) {
				$has[ $pair['kind'] . "\0" . $pair['live_ref'] ] = true;
			}
			$after = $page['next'];
		} while ( null !== $after );
		foreach ( $list as $entry ) {
			$kind = (string) $entry['subtype'];
			$ref  = (string) $entry['ref'];
			if ( isset( $has[ $kind . "\0" . $ref ] ) || isset( $apart[ self::apart_key( $source, $kind, $ref, $ref ) ] ) || 1 === preg_match( '/^sha256:[0-9a-f]{64}\z/', $ref )
				|| array() === array_filter( AB_MCP_Sync_Pairs::PARTS[ $kind ], static fn( $part ): bool => null !== $proof->base( $source, $kind, $ref, $part ) ) ) {
				continue;
			}
			$taken = AB_MCP_Sync_Pairs::is_taken( $source, $kind, $ref );
			if ( true !== $taken ) {
				return is_wp_error( $taken ) ? $taken : true;
			}
		}
		return false;
	}

	/**
	 * The pairs of units of one report, inside the transaction of the pairs,
	 * each by set_unit_base() with what that report proves: a new one for a
	 * unit without a pair, and the base of one of an earlier fetching moved on
	 * to now where its part is the same on both sites, for what each site did
	 * to it by itself is no change of the copy. Which main files of a plugin run
	 * goes beside its files, and only where the pair has no base of that yet:
	 * one a click turned on here, and a person off again, stays off. A pair a
	 * person confirmed or a run made is never written. The numbers of the page
	 * count none of them.
	 *
	 * @param array[]                $entries units_wait().
	 * @param AB_MCP_Sync_Unit_Proof $proof   of_report().
	 * @param array                  $apart   apart_key() => true of the pairs discarded on the page.
	 * @param string                 $source  The source of the confirmed key.
	 * @return array{made:int,done:int}|WP_Error made: also what stood there from this report made once before; done: how many of the entries it is through with.
	 */
	private static function units_made( array $entries, AB_MCP_Sync_Unit_Proof $proof, array $apart, $source ) {
		$made  = 0;
		$done  = 0;
		$until = self::now() + self::UPLOAD_PAIRS;
		foreach ( $entries as $entry ) {
			$kind  = (string) $entry['subtype'];
			if ( 'upload' === $kind && self::now() >= $until ) {
				break;
			}
			++$done;
			$ref   = (string) $entry['ref'];
			$parts = array();
			$bases = array();
			$pair  = AB_MCP_Sync_Pairs::find_live( $source, $kind, $ref );
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			foreach ( AB_MCP_Sync_Pairs::PARTS[ $kind ] as $part ) {
				$one = $proof->base( $source, $kind, $ref, $part );
				if ( null !== $one && null !== $pair && ( AB_MCP_Sync_Pairs::is_switch( $kind, $part ) ? null !== AB_MCP_Sync_Pairs::part_bases( $pair, $part ) : 'alike' !== $one['mode'] ) ) {
					// The pair keeps its own.
					$one = null;
				}
				if ( null !== $one ) {
					$bases[ $part ] = array( 'live' => $one['base_live'], 'staging' => $one['base_staging'] );
					$parts[ $part ] = $one;
				}
			}
			if ( array() === $parts || ( null === $pair ? isset( $apart[ self::apart_key( $source, $kind, $ref, $ref ) ] ) : ! AB_MCP_Sync_Pairs::by_copy( $pair ) ) ) {
				continue;
			}
			$op = array( 'kind' => $kind, 'ref' => $ref, 'parts' => $parts, 'lines' => $proof->lines( $kind, $ref ) );
			if ( null !== $pair ) {
				$has = array();
				foreach ( $bases as $part => $base ) {
					$has[ $part ] = AB_MCP_Sync_Pairs::part_bases( $pair, $part );
				}
				if ( 'active' === $pair['state'] && $has === $bases ) {
					// This part made once before.
					++$made;
					continue;
				}
				$op += array( 'pair_id' => (int) $pair['id'], 'expected' => AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] ) ) );
			}
			$set = AB_MCP_Sync_Pairs::set_unit_base( $source, $op, $proof );
			if ( ! is_wp_error( $set ) ) {
				++$made;
			} elseif ( ! in_array( $set->get_error_code(), array( 'ab_mcp_staging_pair_unit', 'ab_mcp_staging_pair_conflict', 'ab_mcp_staging_pair_changed' ), true ) ) {
				return $set;
			}
		}
		return array(
			'made' => $made,
			'done' => $done,
		);
	}

	/**
	 * The object of the copy that stands for one of this site since a person
	 * deleted its counterpart there and made another one under the same name:
	 * the one place that says it, before the first fetching (pairs_began()) and
	 * at every later one (anew_wait()). Its number there, '' for none.
	 *
	 * Only a kind of AB_MCP_Sync_Pairs::RENEWS. A menu only with the note of the
	 * copy that a person deleted it (AB_MCP_Sync_Gone): what a plugin or an
	 * import made anew stays another object. The name is the same three times,
	 * as it was when it was deleted, on this site now, and of the new one: a
	 * menu renamed here stays as it is. A template or a template part needs no
	 * note: WordPress shows the one that has the name and the theme, whoever made
	 * it, and the copy has the former one no more, or in its trash; a note of it
	 * that tells another name is a doubt. A navigation or a pattern needs the note,
	 * as a menu does. Where anything is in doubt, none: the
	 * copy has two of that name, or one whose name it does not tell (held for a
	 * credential), did not read every object of the kind, or not the new one
	 * whole, as this site not its own; or the one of that name was there when
	 * the copy was made, so it stands for another object here and only got the
	 * name since.
	 *
	 * @param string $kind  Pair kind.
	 * @param string $sref  The number on the copy of the one deleted there.
	 * @param string $lref  Its number here.
	 * @param array  $lines pairs_lines().
	 * @return string
	 */
	private static function anew( $kind, $sref, $lref, array $lines ) {
		$gone = $lines['s'][ $kind . "\0" . $sref ] ?? null;
		$live = $lines['l'][ $kind . "\0" . $lref ] ?? null;
		$of   = is_array( $live ) ? AB_MCP_Sync_Start::among( $live ) : '';
		$name = '' !== $of && 'trash' !== ( $live['post_status'] ?? '' ) && self::read_whole( $live ) ? AB_MCP_Sync_Start::known_as( $live ) : null;
		if ( null === $name || empty( $lines['whole'][ $of ] ) || ! self::was_named( $live, $gone, $name ) ) {
			return '';
		}
		$named = $lines['named'][ $of ] ?? array();
		$same  = array_keys( $named, $name, true );
		$new   = 1 === count( $same ) && ! in_array( null, $named, true ) && ! isset( $lines['start'][ $kind . "\0" . $same[0] ] ) ? $lines['s'][ $kind . "\0" . $same[0] ] ?? array() : array();
		return self::read_whole( $new ) ? (string) $same[0] : '';
	}

	/**
	 * Whether the copy has the object no more that had this name there (anew()):
	 * by the note of its deletion or its line in the trash, which tell the same
	 * name (AB_MCP_Sync_Start::name_before()); a template or a template part also
	 * by its line missing.
	 *
	 * @param array      $live The line of the one of this site.
	 * @param array|null $gone Its line of the copy.
	 * @param string     $name AB_MCP_Sync_Start::known_as() of the one of this site.
	 * @return bool
	 */
	private static function was_named( array $live, $gone, $name ) {
		$is = AB_MCP_Sync_Start::is( $live );
		if ( null === $gone ) {
			return null !== $is['name'];
		}
		$was = 'trash' === ( $gone['post_status'] ?? '' ) ? AB_MCP_Sync_Start::name_before( $gone ) : null;
		return null !== $was && hash_equals( $was, 'post' === $is['kind'] ? $name : hash( 'sha256', $name ) );
	}

	/**
	 * Whether a line tells its object whole: a hash of this version of the
	 * canon, nothing left out, no lock (open_locks()) and no second of its
	 * identity.
	 *
	 * @param array $line A line of an inventory.
	 * @return bool
	 */
	private static function read_whole( array $line ) {
		return is_string( $line['hash'] ?? null ) && true === ( $line['complete'] ?? null ) && self::open_locks( $line['kind'] ?? '', $line['locks'] ?? null ) && ! isset( $line['twin'] ) && AB_MCP_Sync_Canon::VERSION === ( $line['canon'] ?? null );
	}

	/**
	 * Whether the locks of an object leave it to the stage pairs: it has none,
	 * or, a setting of a theme, only the one that says that no run writes it yet
	 * (theme_mod:*, at theme_mod, as an older copy gives it to every one of
	 * them), or, of the settings of a plugin, only that they stay on their site: the
	 * pair says then which site changed them; or, a term, only that its taxonomy
	 * is one of a plugin (takes() says of which one it gets a pair); any other, also that one at another place, says that
	 * it was not read as it stands, or holds what no site takes from another
	 * (AB_MCP_Sync_Kind_Option::theme_mods()).
	 *
	 * @param string $kind  Pair kind.
	 * @param mixed  $locks The locks of its line or its entry.
	 * @return bool
	 */
	public static function open_locks( $kind, $locks ) {
		if ( 'plugin_settings' === $kind && is_array( $locks ) && array( 'plugin_settings:stays' ) === array_column( $locks, 'key' ) ) {
			return true;
		}
		// A category of a type of its own that does not go has a pair all the same, so that the entries find it (AB_MCP_Sync_Types).
		if ( 'term' === $kind && is_array( $locks ) && array( 'taxonomy:*' ) === array_column( $locks, 'key' ) ) {
			return true;
		}
		return array() === $locks || ( 'theme_mod' === $kind && is_array( $locks ) && array( array( 'theme_mod:*', 'theme_mod' ) ) === array_values( array_unique( array_map( static fn( $lock ): array => array( (string) ( $lock['key'] ?? '' ), (string) ( $lock['at'] ?? 'theme_mod' ) ), $locks ), SORT_REGULAR ) ) );
	}

	/**
	 * Whether anew() has a say about an object: of a menu only with a click that
	 * takes menu items out (AB_MCP_Sync_Out), of a post only where this site has a
	 * writer for its type. Without one all is as before.
	 *
	 * @param string      $kind    Pair kind.
	 * @param string|null $subtype Post type.
	 * @return bool
	 */
	private static function renews( $kind, $subtype ) {
		// The engine first, at which another plugin admits the entrance and registers its writers.
		require_once __DIR__ . '/class-sync-engine.php';
		return AB_MCP_Sync_Pairs::renews( $kind, $subtype ) && ( 'menu' === $kind ? AB_MCP_Sync_Out::takes( 'menu_item', null ) : null !== AB_MCP_Sync_Engine::writer( $kind, $subtype ) );
	}

	/**
	 * The pairs of a report whose object the copy made anew (anew()), each with
	 * its number there before (from) and now (ref); and those of a setting of a
	 * theme both sites changed to the same since its base, which moves on to
	 * that (alike: the hashes of this site and of the copy), so that a later
	 * change of this site alone is no change of the copy.
	 *
	 * @param array  $found  AB_MCP_Sync_Report::find(), done.
	 * @param string $source The source of the confirmed key.
	 * @return array<int,array{pair:int,from:string,ref:string}>|WP_Error
	 */
	private static function anew_wait( array $found, $source ) {
		$gone  = array();
		$alike = array();
		$any   = (int) ( $found['index']['counts']['results']['changed_alike'] ?? 0 ) > 0;
		foreach ( $any || self::renews( 'menu', null ) || self::renews( 'post', 'wp_template' ) ? (array) ( $found['index']['parts'] ?? array() ) : array() as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				if ( 'active' === ( $entry['pair']['state'] ?? null ) && 'deleted' === ( $entry['sides']['staging'] ?? null ) && isset( $entry['kind'], $entry['staging']['ref'], $entry['live']['ref'] ) && self::renews( $entry['kind'], $entry['subtype'] ?? null ) ) {
					$gone[] = $entry;
				} elseif ( 'theme_mod' === ( $entry['kind'] ?? null ) && 'changed_alike' === $entry['result'] && 'active' === ( $entry['pair']['state'] ?? null ) ) {
					$alike[] = $entry;
				}
			}
		}
		$lines = array() === $gone && array() === $alike ? array() : self::pairs_lines( $found, $source );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$out = array();
		foreach ( $gone as $entry ) {
			$ref = self::anew( (string) $entry['kind'], (string) $entry['staging']['ref'], (string) $entry['live']['ref'], $lines );
			if ( '' !== $ref ) {
				$out[] = array( 'pair' => (int) $entry['pair']['id'], 'from' => (string) $entry['staging']['ref'], 'ref' => $ref );
			}
		}
		foreach ( $alike as $entry ) {
			$now = array( $lines['l'][ "theme_mod\0" . $entry['live']['ref'] ]['hash'] ?? null, $lines['s'][ "theme_mod\0" . $entry['staging']['ref'] ]['hash'] ?? null );
			if ( is_string( $now[0] ) && is_string( $now[1] ) ) {
				$out[] = array( 'pair' => (int) $entry['pair']['id'], 'alike' => $now, 'run' => (int) ( $entry['pair']['last_run'] ?? 0 ) );
			}
		}
		return $out;
	}

	/**
	 * These pairs name the new object of the copy, or have what both sites
	 * changed alike as their base (alike), inside the transaction of
	 * the pairs. One that changed since the report, or whose new object has a
	 * pair of its own by now, stays as it is. The numbers of the page count only
	 * the first.
	 *
	 * @param array[] $entries anew_wait().
	 * @return array{made:int}|WP_Error made: also what was done by this part made once before.
	 */
	private static function anew_made( array $entries ) {
		$made = 0;
		foreach ( $entries as $one ) {
			$pair = AB_MCP_Sync_Pairs::get( $one['pair'] );
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			if ( isset( $one['alike'] ) ) {
				// Not one a run wrote since the report: its base is newer.
				$moved = null === $pair || (int) ( $pair['last_run'] ?? 0 ) !== $one['run'] ? null : self::alike_made( $pair, $one['alike'] );
				if ( is_wp_error( $moved ) ) {
					return $moved;
				}
				continue;
			}
			if ( null !== $pair && $one['from'] === (string) $pair['staging_ref'] ) {
				$was = AB_MCP_Sync_Pairs::snapshot( $one['pair'] );
				if ( is_wp_error( $was ) ) {
					return $was;
				}
				$pair = AB_MCP_Sync_Pairs::renumber( $one['pair'], $one['ref'], AB_MCP_Sync_Pairs::snapshot_hash( $was ) );
			}
			if ( is_wp_error( $pair ) && ! in_array( $pair->get_error_code(), array( 'ab_mcp_staging_pair_conflict', 'ab_mcp_staging_pair_transition', 'ab_mcp_staging_pair_changed' ), true ) ) {
				return $pair;
			}
			$made += is_array( $pair ) && $one['ref'] === (string) $pair['staging_ref'] ? 1 : 0;
		}
		return array( 'made' => $made );
	}

	/**
	 * A pair with what both sites changed alike as its base (anew_made()).
	 *
	 * @param array    $pair The pair as it is.
	 * @param string[] $now  The hash of this site and of the copy.
	 * @return array|null|WP_Error Null where the pair is not active, was moved on already, or changed in between: it stays as it is.
	 */
	private static function alike_made( array $pair, array $now ) {
		if ( 'active' !== $pair['state'] || array( $pair['base_live'], $pair['base_staging'] ) === $now ) {
			return null;
		}
		$was = AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] );
		if ( is_wp_error( $was ) ) {
			return $was;
		}
		$set = AB_MCP_Sync_Pairs::rebase(
			(int) $pair['id'],
			array(
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => $now[0],
				'base_staging' => $now[1],
				'base_origin'  => $pair['base_origin'],
			),
			AB_MCP_Sync_Pairs::snapshot_hash( $was )
		);
		return is_wp_error( $set ) && in_array( $set->get_error_code(), array( 'ab_mcp_staging_pair_conflict', 'ab_mcp_staging_pair_not_active', 'ab_mcp_staging_pair_changed' ), true ) ? null : $set;
	}

	/**
	 * The source of the confirmed key, '' for none.
	 *
	 * @return string
	 */
	private static function source() {
		$anchor = AB_MCP_Sync_Anchor::active();
		return null === $anchor ? '' : (string) $anchor['source_id'];
	}

	/**
	 * What of the state the copy began from is still to pair, though it is
	 * used up (AB_MCP_Sync_Start::late()): of each of late_kinds() its lines.
	 * A kind it has none of is through with that.
	 *
	 * @return array<string,array>
	 */
	private static function late() {
		$source = self::source();
		$out    = AB_MCP_Sync_Start::late( $source, self::late_kinds(), $none );
		if ( array() !== $none ) {
			AB_MCP_Sync_Start::late_done( $source, $none );
		}
		return $out;
	}

	/**
	 * The kinds the stage pairs can pair by the state the copy began from now,
	 * and could not before: the settings of the theme, which had no pair in a
	 * version before; and with a click that lays them into the trash of this
	 * site (AB_MCP_Put_Live::trashes()) the pages and posts removed on the copy
	 * before its first fetching, where no such click was there yet. Without it
	 * what is there to do of them stays for later. And each type of content of
	 * its own that goes now, with each of its taxonomies (AB_MCP_Sync_Types).
	 *
	 * @return string[]
	 */
	private static function late_kinds() {
		return array_merge(
			array( 'theme_mod' ),
			AB_MCP_Put_Live::trashes() ? array( 'post' ) : array(),
			AB_MCP_Sync_Popups::on() ? array( 'post:' . AB_MCP_Sync_Popups::POPUP, 'post:' . AB_MCP_Sync_Popups::THEME ) : array(),
			array_map( static fn( $type ): string => 'post:' . $type, array_values( array_filter( AB_MCP_Sync_Types::all(), array( 'AB_MCP_Sync_Types', 'goes' ) ) ) ),
			array_map( static fn( $taxonomy ): string => 'term:' . $taxonomy, AB_MCP_Sync_Types::taxonomies() )
		);
	}

	/**
	 * The next part of the state the copy began from: of its lines from $at
	 * on those that count (AB_MCP_Sync_Start::counts()), at most $pairs_step,
	 * each as an entry with the same kind and ref on both sites (was: the
	 * line), or where a person made it anew on the copy with its number there
	 * (anew()); next, the line the part after it begins with, null where they
	 * are through.
	 *
	 * @param array $lines pairs_lines().
	 * @param int   $at    The line to begin with, from 0.
	 * @param bool  $late  Whether the lines are those of late(), which count by a rule of their own (AB_MCP_Sync_Start::counts_late()).
	 * @param bool  $arrival Whether this is the arrival of the copy (arrival()): nothing was removed there, so what it has not, or has in its trash, gets no pair.
	 * @return array{entries:array[],next:int|null}
	 */
	private static function pairs_began( array $lines, $at, $late, $arrival = false ) {
		$out  = array(
			'entries' => array(),
			'next'    => null,
		);
		$step = max( 1, (int) self::$pairs_step );
		foreach ( array_slice( $late ? self::late() : $lines['start'], $at, null, true ) as $key => $was ) {
			if ( count( $out['entries'] ) >= $step ) {
				$out['next'] = $at;
				return $out;
			}
			++$at;
			$there = ! $late && self::renews( $was['kind'], $was['subtype'] ) ? self::anew( $was['kind'], $was['ref'], $was['ref'], $lines ) : '';
			$there = '' === $there ? $was['ref'] : $there;
			$both  = array( $lines['s'][ $was['kind'] . "\0" . $there ] ?? null, $lines['l'][ $key ] ?? null );
			if ( $arrival && null === $both[0] ) {
				continue;
			}
			if ( $late ? AB_MCP_Sync_Start::counts_late( $was, ...$both ) : AB_MCP_Sync_Start::counts( $was, $both[0], $both[1], $arrival ? false : null ) ) {
				$out['entries'][] = array(
					'kind'    => $was['kind'],
					'subtype' => $was['subtype'],
					'staging' => array( 'ref' => $there ),
					'live'    => array( 'ref' => $was['ref'] ),
					'was'     => $was,
				);
			}
		}
		return $out;
	}

	/**
	 * The pairs of one part, inside the transaction of the pairs: how many
	 * were made, or stood there from this part made once before (made); of
	 * those, how many the page counts as the same on both sites (same,
	 * counted()) and how many wait for a click (open).
	 *
	 * A line of the state the copy began from (was) gets an active pair:
	 * where it is the same on both sites now (AB_MCP_Sync_Start::alike()),
	 * with both as they are as its bases, else with that state as the base
	 * of both; of an image whose file the copy does not have (left_out())
	 * the copy as it is, so that what the copying tool left out is no change
	 * of a person, and so of everything at the arrival of a copy (arrival()),
	 * whatever this site changed while it was made. Nor is it one where this site names a mail address at the
	 * domain of the copy (that of the agency which keeps the copy on its own
	 * site): the copy sends it as one of this site
	 * (AB_MCP_Sync_Canon::mail_rule()), so its hash is another though nobody
	 * changed anything (as_sent()). An object of that state is
	 * never paired by its name with one of another ref: on the copy it may be
	 * gone and its name taken.
	 *
	 * @param array[] $entries The entries of the part.
	 * @param array   $lines   pairs_lines().
	 * @param array   $now     AB_MCP_Sync_Proposal::live_lines_now() of their live objects.
	 * @param array   $apart   apart_key() => true of the pairs discarded on the page.
	 * @param string  $source  The source of the confirmed key.
	 * @param array   $by      AB_MCP_Sync_Proposal::paired() of every pair of the source.
	 * @param bool    $arrival Whether this is the arrival of the copy.
	 * @return array{made:int,same:int,open:int}|WP_Error
	 */
	private static function pairs_made( array $entries, array $lines, array $now, array $apart, $source, array $by, $arrival = false ) {
		$count = array(
			'made' => 0,
			'same' => 0,
			'open' => 0,
		);
		$sent  = self::as_sent( $entries, $lines );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		foreach ( $entries as $entry ) {
			$kind = (string) $entry['kind'];
			$sref = (string) $entry['staging']['ref'];
			$lref = (string) $entry['live']['ref'];
			$s    = $lines['s'][ $kind . "\0" . $sref ] ?? null;
			$l    = $lines['l'][ $kind . "\0" . $lref ] ?? null;
			if ( is_array( $s ) && is_array( $l ) ) {
				$s['places'] = AB_MCP_Sync_Proposal::places( $s, $by['s'] );
				$l['places'] = AB_MCP_Sync_Proposal::places( $l, $by['l'] );
			}
			$was    = $entry['was'] ?? null;
			$parted = isset( $apart[ self::apart_key( $source, $kind, $sref, $lref ) ] );
			if ( null !== $was ) {
				$how   = $parted ? null : 'active';
				$alike = AB_MCP_Sync_Start::alike( $s, $l, $was ) || ( $sent[ $kind . "\0" . $lref ]['hash'] ?? null ) === ( $s['hash'] ?? '' );
			} elseif ( self::by_state( $lines, $kind, $sref, $lref ) ) {
				continue;
			} else {
				$how   = self::same( $entry, $s, $l, $now[ $kind . "\0" . $lref ] ?? null, $parted );
				$alike = true;
			}
			if ( null === $how ) {
				continue;
			}
			// Of a line of the state that is not alike, both sites as they were then, or the copy as it came; else each as it is.
			$came  = ! $alike && $arrival && is_string( $s['hash'] ?? null );
			$bases = $alike ? array( $l['hash'], $s['hash'] ) : array( $was['hash'], $was['hash'] );
			$bases = ! $alike && ( $came || self::left_out( $s ) ) ? array( $was['hash'], $s['hash'] ) : $bases;
			$areas = $alike ? array( $l['instances'] ?? null, $s['instances'] ?? null ) : array( $was['instances'], $came ? $s['instances'] ?? null : $was['instances'] );
			$says  = 'unclear' === $how ? 'open' : ( $alike && self::counted( $entry ) ? 'same' : '' );
			$on_s  = AB_MCP_Sync_Pairs::find_staging( $source, $kind, $sref );
			$on_l  = AB_MCP_Sync_Pairs::find_live( $source, $kind, $lref );
			if ( is_wp_error( $on_s ) || is_wp_error( $on_l ) ) {
				return is_wp_error( $on_s ) ? $on_s : $on_l;
			}
			if ( null !== $on_s || null !== $on_l ) {
				// This part made once before: exactly this pair counts, by the bases it was given; another one keeps its objects.
				if ( is_array( $on_s ) && is_array( $on_l ) && (string) $on_s['id'] === (string) $on_l['id'] && 'clone' === $on_s['base_origin'] && in_array( array( $on_s['base_live'], $on_s['base_staging'] ), array( $bases, array( $was['hash'] ?? '', $was['hash'] ?? '' ) ), true ) ) {
					$count = self::one_more( $count, $says );
				}
				continue;
			}
			$fields = array(
				'source_id'    => $source,
				'kind'         => $kind,
				'live_ref'     => $lref,
				'staging_ref'  => $sref,
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => $bases[0],
				'base_staging' => $bases[1],
				'base_origin'  => 'clone',
				'state'        => $how,
			);
			if ( 'widget_area' === $kind && is_array( $areas[0] ) && is_array( $areas[1] ) ) {
				// What the report tells a widget removed on the copy by (as AB_MCP_Sync_Pairs_Tool::instances_of()).
				$fields['base_extra'] = array(
					'instances' => array(
						'live'    => array_values( $areas[0] ),
						'staging' => array_values( $areas[1] ),
					),
				);
			}
			$pair = AB_MCP_Sync_Pairs::create( $fields );
			if ( is_wp_error( $pair ) ) {
				// Refused for itself (another request paired one of them in between): only it stays without a pair.
				if ( in_array( $pair->get_error_code(), array( 'ab_mcp_staging_pair_conflict', 'ab_mcp_staging_pair_invalid' ), true ) ) {
					continue;
				}
				return $pair;
			}
			$count = self::one_more( $count, $says );
		}
		return $count;
	}

	/**
	 * The objects to_ask() names, read on this site as the copy sends what it
	 * has of them unchanged: the same hash as there says that nobody changed
	 * anything (pairs_made()).
	 *
	 * @param array[] $entries The entries of the part.
	 * @param array   $lines   pairs_lines().
	 * @return array|WP_Error AB_MCP_Sync_Proposal::live_lines_now().
	 */
	private static function as_sent( array $entries, array $lines ) {
		$objects = self::to_ask( $entries, $lines );
		return array() === $objects ? array() : AB_MCP_Sync_Proposal::live_lines_now( $objects, true );
	}

	/**
	 * Of the lines of the state those that are another on the copy now, and
	 * on this site still those of the state. Not an image whose file the
	 * copy lacks (left_out()): the list of its files is part of its form, so
	 * it is never the same there.
	 *
	 * @param array[] $entries The entries of the part.
	 * @param array   $lines   pairs_lines().
	 * @return array[] Each: kind and ref.
	 */
	private static function to_ask( array $entries, array $lines ) {
		$objects = array();
		foreach ( $entries as $entry ) {
			$ref = (string) $entry['live']['ref'];
			$s   = $lines['s'][ $entry['kind'] . "\0" . $entry['staging']['ref'] ] ?? null;
			$l   = $lines['l'][ $entry['kind'] . "\0" . $ref ] ?? null;
			if ( isset( $entry['was'] ) && ! empty( $s['complete'] ) && ! empty( $l['complete'] )
				&& $entry['was']['hash'] === ( $l['hash'] ?? null ) && $l['hash'] !== ( $s['hash'] ?? null ) && ! self::left_out( $s ) ) {
				$objects[] = array(
					'kind' => (string) $entry['kind'],
					'ref'  => $ref,
				);
			}
		}
		return $objects;
	}

	/**
	 * Whether the copy lacks a file of an image: its line was read whole and
	 * is locked for it (AB_MCP_Sync_Media::note()). What else was changed on
	 * the image there is not told from it and could not go live either.
	 *
	 * @param array|null $copy The line of the copy.
	 * @return bool
	 */
	private static function left_out( $copy ) {
		return 'attachment' === ( $copy['kind'] ?? null ) && is_string( $copy['hash'] ?? null ) && ! empty( $copy['complete'] )
			&& in_array( 'attachment:missing_file', array_column( (array) ( $copy['locks'] ?? array() ), 'key' ), true );
	}

	/**
	 * Whether the state the copy began from has the say about two objects an
	 * entry of the report pairs by their name: it names one of them, and they
	 * have not the same ref, or its line counts and gave them their pair
	 * already.
	 *
	 * @param array  $lines pairs_lines().
	 * @param string $kind  Pair kind.
	 * @param string $sref  Ref on the copy.
	 * @param string $lref  Ref on this site.
	 * @return bool
	 */
	private static function by_state( array $lines, $kind, $sref, $lref ) {
		$was = $lines['start'][ $kind . "\0" . $sref ] ?? null;
		if ( $sref !== $lref ) {
			return null !== $was || isset( $lines['start'][ $kind . "\0" . $lref ] );
		}
		return null !== $was && AB_MCP_Sync_Start::counts( $was, $lines['s'][ $kind . "\0" . $sref ] ?? null, $lines['l'][ $kind . "\0" . $lref ] ?? null );
	}

	/**
	 * One pair more.
	 *
	 * @param array{made:int,same:int,open:int} $count The numbers so far.
	 * @param string                            $says  same, open, or '' for a pair the page does not count.
	 * @return array{made:int,same:int,open:int}
	 */
	private static function one_more( array $count, $says ) {
		++$count['made'];
		if ( '' !== $says ) {
			++$count[ $says ];
		}
		return $count;
	}

	/**
	 * Whether an object the stage pairs paired counts in the numbers of the
	 * page: a page, a post, an image, a category or a tag, as its sentence
	 * names them. The pairs of the others (a menu, a widget area, a setting)
	 * are there for AlphaBridge Pro, which writes them.
	 *
	 * @param array $entry An entry of a part.
	 * @return bool
	 */
	private static function counted( array $entry ) {
		return AB_MCP_Sync_Push::own_piece( $entry ) || ( 'term' === $entry['kind'] && in_array( (string) ( $entry['subtype'] ?? '' ), self::PAIRS_TERMS, true ) );
	}

	/**
	 * The next part of the stage pairs: the entries of the report after the
	 * entry $after that pairable() lets through, at most $pairs_step; next,
	 * the last of them where the part is full (more may follow), else null.
	 *
	 * @param array $found AB_MCP_Sync_Report::find(), done.
	 * @param int   $after The last entry of the part before.
	 * @return array{entries:array[],next:int|null}|WP_Error
	 */
	private static function pairs_part( array $found, $after ) {
		$out  = array(
			'entries' => array(),
			'next'    => null,
		);
		$step = max( 1, (int) self::$pairs_step );
		foreach ( null === $found['index'] ? array() : $found['index']['parts'] as $part ) {
			if ( (int) $part['first'] + (int) $part['count'] - 1 <= $after ) {
				continue;
			}
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list as $entry ) {
				if ( ! is_array( $entry ) || (int) ( $entry['n'] ?? 0 ) <= $after || ! self::pairable( $entry ) ) {
					continue;
				}
				if ( count( $out['entries'] ) >= $step ) {
					$out['next'] = (int) end( $out['entries'] )['n'];
					return $out;
				}
				$out['entries'][] = $entry;
			}
		}
		return $out;
	}

	/**
	 * The lines of both sites as the report compared them (A of «Paaren»):
	 * staging from the packages of the report, live from its inventory;
	 * each side by kind NUL ref; beside them the state the copy began from
	 * (start: AB_MCP_Sync_Start::of()), and for anew() the names of the
	 * objects the copy has now (named: AB_MCP_Sync_Start::names_now()) and
	 * whether it read all of a type (whole). At the arrival of a copy
	 * (arrival()) that state also has each object the copy has and it does not
	 * know, as the copy has it: made here while the copy was. Read once per
	 * request, report and arrival or not.
	 *
	 * @param array  $found   AB_MCP_Sync_Report::find(), done.
	 * @param string $source  The source of the confirmed key.
	 * @param bool   $arrival Whether this is the arrival.
	 * @return array{s:array,l:array,start:array,named:array,whole:array<string,bool>}|WP_Error
	 */
	private static function pairs_lines( array $found, $source, $arrival = false ) {
		if ( null !== self::$pairs_lines && self::$pairs_lines['report'] === (string) $found['gid'] && self::$pairs_lines['arrival'] === (bool) $arrival ) {
			return self::$pairs_lines;
		}
		$staging = AB_MCP_Sync_Report::packages( $found['head']['packages'] );
		if ( is_wp_error( $staging ) ) {
			return $staging;
		}
		$live = AB_MCP_Sync_Proposal::live( $found, AB_MCP_Sync_Report::concurrent() );
		if ( is_wp_error( $live ) ) {
			return $live;
		}
		$start = AB_MCP_Sync_Start::of( $source );
		if ( is_wp_error( $start ) ) {
			return $start;
		}
		$out = array(
			'report'  => (string) $found['gid'],
			'arrival' => (bool) $arrival,
			's'       => array(),
			'l'       => array(),
			'start'   => $start,
			'named'   => AB_MCP_Sync_Start::names_now( $staging['lines'] ),
			'whole'   => array(),
		);
		foreach ( AB_MCP_Sync_Pairs::RENEWS as $kind => $types ) {
			foreach ( $types ?? array( null ) as $type ) {
				$out['whole'][ $kind . "\0" . $type ] = AB_MCP_Sync_Report::complete( $staging, $kind, $type );
			}
		}
		foreach ( array( 's' => $staging['lines'], 'l' => $live['lines'] ) as $side => $list ) {
			foreach ( $list as $line ) {
				if ( is_array( $line ) && isset( $line['kind'], $line['ref'] ) ) {
					$out[ $side ][ (string) $line['kind'] . "\0" . AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = $line;
				}
			}
		}
		foreach ( $arrival ? array_diff_key( $out['s'], $start ) : array() as $key => $line ) {
			$out['start'][ $key ] = AB_MCP_Sync_Start::as_noted( $line );
		}
		self::$pairs_lines = $out;
		return $out;
	}

	/**
	 * The end of the stage pairs: where it paired, the report once more (a
	 * report that fails then is made again, never a second stage); else the
	 * contents.
	 *
	 * @param array $state State (changed).
	 * @return null|WP_Error
	 */
	private static function pairs_end( array &$state ) {
		$state['paired'] = 'done';
		self::$pairs_lines = null;
		if ( (int) ( $state['made'] ?? 0 ) > 0 ) {
			$state['report_id'] = null;
			$state['stage']     = 'report';
			return null;
		}
		return self::contents_of( $state );
	}

	/**
	 * The stage pairs left with a note (P1-B2 b, or a table without
	 * transactions): fetching goes on as it would without it, and the state
	 * the copy began from stays for the next one.
	 *
	 * @param array $state State (changed).
	 * @return null|WP_Error
	 */
	private static function pairs_left( array &$state ) {
		if ( ! in_array( 'pairs_skipped', $state['notes'], true ) ) {
			$state['notes'][] = 'pairs_skipped';
		}
		return self::pairs_end( $state );
	}

	/**
	 * Whether a pair of the report may get a pair by the stage pairs, by the
	 * entry alone (B of «Paaren»): action pair with the proposal equal or
	 * differs, no candidates, no locks (open_locks()), no pair, both sides
	 * with their ref and none held; of a kind that gets pairs (takes()).
	 *
	 * @param array $entry The entry.
	 * @return bool
	 */
	private static function pairable( array $entry ) {
		if ( 'pair' !== ( $entry['action'] ?? null ) || ! in_array( $entry['proposal'] ?? null, array( 'equal', 'differs' ), true ) || isset( $entry['candidates'] ) || ! self::open_locks( $entry['kind'] ?? '', $entry['locks'] ?? array() ) || null !== ( $entry['pair'] ?? null ) ) {
			return false;
		}
		foreach ( array( 'staging', 'live' ) as $side ) {
			if ( ! is_array( $entry[ $side ] ?? null ) || isset( $entry[ $side ]['held'] ) || ! is_string( $entry[ $side ]['ref'] ?? null ) ) {
				return false;
			}
		}
		return self::takes( (string) ( $entry['kind'] ?? '' ), (string) ( $entry['subtype'] ?? '' ), $entry['staging']['ref'] );
	}

	/**
	 * Whether the stage pairs gives an object of this kind a pair at all, by
	 * the state the copy began from or where both sites are the same (TAKES;
	 * an option a person sets in everyday work).
	 *
	 * @param string $kind    Pair kind.
	 * @param string $subtype Subtype, '' for none.
	 * @param string $ref     Ref.
	 * @return bool
	 */
	public static function takes( $kind, $subtype, $ref ) {
		if ( 'option' === $kind ) {
			return AB_MCP_Sync_Option_Schema::everyday( $ref );
		}
		if ( ( 'post' === $kind && AB_MCP_Sync_Types::goes( $subtype ) ) || ( 'term' === $kind && AB_MCP_Sync_Types::taxonomy( $subtype ) ) ) {
			return true;
		}
		if ( 'post' === $kind && isset( AB_MCP_Sync_Popups::TYPES[ $subtype ] ) && ! AB_MCP_Sync_Popups::is( $subtype ) ) {
			return false; // Of a type nobody knows here.
		}
		return array_key_exists( $kind, self::TAKES ) && ( null === self::TAKES[ $kind ] || in_array( (string) $subtype, self::TAKES[ $kind ], true ) );
	}

	/**
	 * Whether an entry of the report is the same on both sites (B of
	 * «Paaren»), the one rule of the stage pairs; reads and writes nothing.
	 * Every one of these, else null (no pair, as before): the entry
	 * pairable(); both lines there, each with its hash, read whole, without
	 * locks (open_locks()), without twins, of the canon of now, in no language «?» (more
	 * than one), a post neither in the trash nor an auto-draft; the live
	 * object read now there, with the hash and the identity (its language
	 * with it) of the live line, not in the trash; not discarded on the page
	 * ($apart). Then active where the proposal is equal, both lines have the
	 * same mapped form and AB_MCP_Sync_Proposal::alike() holds (their places
	 * as the pairs of now name them); else unclear for a page, a post or an
	 * image (it waits for the click), null for every other kind.
	 *
	 * @param array      $entry The entry of the report.
	 * @param array|null $s     Its staging line, with its places.
	 * @param array|null $l     Its live line, with its places.
	 * @param array|null $now   The live object now (AB_MCP_Sync_Proposal::live_lines_now()).
	 * @param bool       $apart Whether the person discarded its pair on the page.
	 * @return string|null active, unclear or null.
	 */
	public static function same( array $entry, $s, $l, $now, $apart ) {
		if ( false !== $apart || ! self::pairable( $entry ) || ! is_array( $s ) || ! is_array( $l ) || ! is_array( $now ) ) {
			return null;
		}
		foreach ( array( $s, $l, $now ) as $line ) {
			if ( ! is_string( $line['hash'] ?? null ) || ! is_array( $line['identity'] ?? null ) || '?' === ( $line['identity']['language'] ?? '' ) ) {
				return null;
			}
		}
		foreach ( array( $s, $l ) as $line ) {
			if ( ! self::read_whole( $line ) || in_array( $line['post_status'] ?? '', array( 'trash', 'auto-draft' ), true ) ) {
				return null;
			}
		}
		if ( AB_MCP_Sync_Post_Writer::bytes( $s['ref'] ?? '' ) !== (string) $entry['staging']['ref'] || AB_MCP_Sync_Post_Writer::bytes( $l['ref'] ?? '' ) !== (string) $entry['live']['ref'] ) {
			return null;
		}
		if ( ! hash_equals( $l['hash'], $now['hash'] ) || AB_MCP_Sync_Canon::encode( $now['identity'] ) !== AB_MCP_Sync_Canon::encode( $l['identity'] ) || 'trash' === ( $now['status'] ?? '' ) ) {
			return null;
		}
		if ( 'equal' === $entry['proposal'] && is_string( $s['mapped'] ?? null ) && is_string( $l['mapped'] ?? null ) && hash_equals( $s['mapped'], $l['mapped'] ) && AB_MCP_Sync_Proposal::alike( $s, $l ) ) {
			return 'active';
		}
		return AB_MCP_Sync_Push::own_piece( $entry ) ? 'unclear' : null;
	}

	/**
	 * The key of a pair discarded on the page (W3 of «Paaren»): the SHA-256
	 * of its source, kind and both refs.
	 *
	 * @param string $source      Source.
	 * @param string $kind        Pair kind.
	 * @param string $staging_ref Ref on the staging site.
	 * @param string $live_ref    Ref on the live site.
	 * @return string
	 */
	public static function apart_key( $source, $kind, $staging_ref, $live_ref ) {
		return hash( 'sha256', AB_MCP_Sync_Canon::encode( array( (string) $source, (string) $kind, (string) $staging_ref, (string) $live_ref ) ) );
	}

	/**
	 * One step of the contents: order the next package of objects (or of
	 * media) for the refs not yet taken over, or take the package of the
	 * last order further. What a package of media leaves out (left) goes
	 * into the next order; files too large or unread are noted. An order of
	 * media of which no file comes along (media_none) is noted the same way
	 * and passed: the next order is for the attachments after it.
	 *
	 * @param array  $state   State (changed).
	 * @param object $fetcher Fetcher.
	 * @return null|WP_Error
	 */
	private static function contents_step( array &$state, $fetcher ) {
		$purpose = $state['stage'];
		if ( null === $state['current'] ) {
			$refs    = array_slice( $state[ $purpose ], 0, 'media' === $purpose ? AB_MCP_Sync_Order::MAX_MEDIA : AB_MCP_Sync_Order::MAX_REFS );
			$package = self::order( $purpose, null, $fetcher, $state['hash'], $refs );
			$none    = 'media' === $purpose && is_wp_error( $package ) ? $package->get_error_data() : null;
			if ( is_array( $none ) && isset( $none['media_none'] ) && is_array( $none['media_none'] ) ) {
				// No file of these attachments came along: noted and counted
				// as the files a package leaves out, then on to the next ones;
				// no click orders the same again.
				self::noted( $state, $none['media_none'] );
				$state['missed'] = (int) ( $state['missed'] ?? 0 ) + count( $refs );
				$state['media']  = array_slice( $state['media'], count( $refs ) );
				if ( array() === $state['media'] ) {
					$state['stage'] = self::after( $state, 'media' );
				}
				return null;
			}
			if ( is_wp_error( $package ) ) {
				return $package;
			}
			$media = 'media' === $purpose && isset( $package['media'] ) && is_array( $package['media'] ) ? $package['media'] : array();
			$left  = isset( $media['left'] ) && is_array( $media['left'] ) ? array_map( 'strval', $media['left'] ) : array();
			self::noted( $state, $media );
			$state['current'] = array(
				'package_id' => $package['package_id'],
				'fetch'      => $package['fetch'],
				// The files of it that do not come along: too large, unread, withheld.
				'missed'     => 'media' === $purpose ? count( (array) ( $media['too_large'] ?? array() ) ) + count( (array) ( $media['unread'] ?? array() ) ) + (int) ( $package['withheld']['count'] ?? 0 ) : 0,
				'rest'       => array_merge(
					array_values( array_filter( $refs, static fn( array $one ): bool => in_array( $one['ref'], $left, true ) ) ),
					array_slice( $state[ $purpose ], count( $refs ) )
				),
			);
			$args             = array(
				'package_id'  => $package['package_id'],
				'manifest'    => $package['manifest'],
				'purpose'     => $purpose,
				'report_hash' => $state['hash'],
				'fetch'       => $package['fetch'],
			);
		} else {
			$args = array(
				'package_id' => $state['current']['package_id'],
				'fetch'      => $state['current']['fetch'],
			);
		}
		$taken = self::imported( $state, $args, $fetcher );
		if ( true !== $taken ) {
			return $taken;
		}
		$state['contents'][] = (string) $state['current']['package_id'];
		$state['missed']     = (int) ( $state['missed'] ?? 0 ) + (int) ( $state['current']['missed'] ?? 0 );
		$state[ $purpose ]   = $state['current']['rest'];
		$state['current']    = null;
		if ( array() === $state[ $purpose ] ) {
			$state['stage'] = self::after( $state, $purpose );
		} elseif ( count( $state['contents'] ) >= AB_MCP_Sync_Proposal::MAX_PACKAGES ) {
			return self::said( 'too_much' );
		}
		return null;
	}

	/**
	 * The units the next order of code names: one plugin, theme or must-use
	 * plugin; of the units of one file (FILE_UNITS) those of one kind that
	 * follow each other, as many as an order may name now (most and next of
	 * the state).
	 *
	 * @param array $state State, with units left.
	 * @return array[]
	 */
	private static function asked( array $state ) {
		$kind = (string) $state['units'][0]['kind'];
		$max  = self::FILE_UNITS[ $kind ] ?? self::CODE_UNITS;
		foreach ( array( 'most', 'next' ) as $limit ) {
			$max = (int) ( $state[ $limit ] ?? 0 ) > 0 ? min( $max, (int) $state[ $limit ] ) : $max;
		}
		$refs = array();
		foreach ( array_slice( $state['units'], 0, $max ) as $one ) {
			if ( $kind !== (string) $one['kind'] ) {
				break;
			}
			$refs[] = $one;
		}
		return $refs;
	}

	/**
	 * One step of the units of code the caller named (N1 of «Pro-Klick»):
	 * order a package of code for the report (the files of the units not
	 * yet taken over; units of one file several at once, asked()), or take
	 * the package of the last order further. The
	 * files a package leaves out (left) go into the next order with their
	 * unit; a unit too large or unread on the staging site stays out. Where
	 * none of the files of an order comes along (code_none: nothing packed
	 * there, or no packer of code on the staging site) or the staging site
	 * takes no order of code (an older version: order() gives null), those
	 * units stay out and the stage goes on with the next ones: no sentence
	 * of this page names them, the run of the code says what stays.
	 *
	 * An order of several units without a package is asked again in parts:
	 * one by one where the staging site does not know such an order; with
	 * half of them, for the rest of this fetching too, where it did not
	 * answer in time, or its server answered with an error; with half of them
	 * where it could not pack them, then with more again, so that a file it
	 * cannot pack stays out alone. A single unit it fails at either way stays
	 * out, and the stage goes on with the next ones. While
	 * it still works on an order it did not answer in time it is busy: the
	 * step waits and asks again.
	 *
	 * Before a package of a unit of many files is taken over, its packer says
	 * whether the memory left reaches for it (AB_MCP_Sync_Packers::short_of()):
	 * PHP would end the request in the middle, and at every next try again.
	 * Where it does not, the next request takes the package, which holds
	 * nothing yet of what this one read; where it does not reach even there,
	 * this unit alone stays out, noted in short (code_of()). So does, before
	 * any package of it is taken over, a unit whose files left out do not fit
	 * on the sheet of the next order, each named there by its path: the
	 * staging site refuses a longer one. Not where this site has all of those
	 * already (here_too()): the first package is enough then. A packer that
	 * cannot say what it is short of (an older version) reads no such note,
	 * and the unit is ordered.
	 *
	 * @param array  $state   State (changed).
	 * @param object $fetcher Fetcher.
	 * @param bool   $first   Whether nothing was done before in this call (run()).
	 * @return null|false|WP_Error False where the next request goes on.
	 */
	private static function units_step( array &$state, $fetcher, $first = true ) {
		if ( null === $state['current'] ) {
			$refs    = self::asked( $state );
			$package = self::order( 'code', null, $fetcher, $state['hash'], $refs );
			$why     = is_wp_error( $package ) ? (array) $package->get_error_data() : array();
			$late    = isset( $why['late'] );
			$failed  = 'failed' === ( $why['refused'] ?? null );
			if ( $late ) {
				$state['late'] = time();
			}
			if ( 1 < count( $refs ) && ( null === $package || $late || $failed ) ) {
				$state['next'] = intdiv( count( $refs ), 2 );
				$state['most'] = null === $package ? 1 : ( $late ? $state['next'] : (int) ( $state['most'] ?? 0 ) );
				return null;
			}
			if ( 'busy' === ( $why['refused'] ?? null ) && time() - (int) ( $state['late'] ?? 0 ) < AB_MCP_Sync_Order::MAKING_TTL ) {
				$state['waits'] = (int) ( $state['waits'] ?? 0 ) + 1;
				sleep( self::$pause );
				return null;
			}
			// An order after a split names more units again.
			$state['next'] = min( max( self::FILE_UNITS ), 2 * (int) ( $state['next'] ?? 0 ) );
			if ( null === $package || isset( $why['code_none'] ) || $late || ( $failed && isset( self::FILE_UNITS[ $refs[0]['kind'] ] ) ) ) {
				$state['units'] = array_slice( $state['units'], count( $refs ) );
				$state['stage'] = array() === $state['units'] ? 'done' : 'units';
				return null;
			}
			if ( is_wp_error( $package ) ) {
				return $package;
			}
			$left = array();
			foreach ( isset( $package['code']['left'] ) && is_array( $package['code']['left'] ) ? $package['code']['left'] : array() as $one ) {
				if ( is_array( $one ) && isset( $one['kind'], $one['ref'], $one['paths'] ) && is_array( $one['paths'] ) && array() !== $one['paths'] ) {
					$left[] = array(
						'kind'  => (string) $one['kind'],
						'ref'   => (string) $one['ref'],
						'paths' => array_values( array_map( 'strval', $one['paths'] ) ),
					);
				}
			}
			$says             = json_decode( (string) ( $package['manifest']['manifest'] ?? '' ), true, 8 );
			$state['current'] = array(
				'package_id' => $package['package_id'],
				'fetch'      => $package['fetch'],
				'rest'       => array_merge( $left, array_slice( $state['units'], count( $refs ) ) ),
				// Of a unit of many files what its packer asks the memory for, as the manifest says it (the import checks it): a line is a piece of a file, its bytes a third longer.
				'unit'       => isset( self::FILE_UNITS[ $refs[0]['kind'] ] ) ? null : array(
					'kind'  => (string) $refs[0]['kind'],
					'ref'   => (string) $refs[0]['ref'],
					'files' => (int) ( $says['objects'] ?? 0 ),
					'bytes' => intdiv( 3 * (int) ( $says['unpacked'] ?? 0 ), 4 ),
					'many'  => strlen( (string) wp_json_encode( $left ) ) > AB_MCP_Sync_Order::MAX_BYTES - self::SHEET_REST && is_callable( array( AB_MCP_Sync_Packers::of( 'code' ), 'short_of' ) ) && ! self::here_too( $state['report_id'], $left[0] ),
				),
			);
			$args             = array(
				'package_id'  => $package['package_id'],
				'manifest'    => $package['manifest'],
				'purpose'     => 'code',
				'report_hash' => $state['hash'],
				'fetch'       => $package['fetch'],
			);
		} else {
			$args = $state['current']['begin'] ?? array(
				'package_id' => $state['current']['package_id'],
				'fetch'      => $state['current']['fetch'],
			);
			unset( $state['current']['begin'] );
		}
		$unit  = $state['current']['unit'] ?? null;
		$limit = is_array( $unit ) && empty( $unit['many'] ) ? AB_MCP_Sync_Packers::short_of( 'code', $unit['files'], $unit['bytes'] ) : null;
		if ( null !== $limit && ! $first ) {
			$state['current']['begin'] = $args;
			return false;
		}
		if ( null !== $limit || ! empty( $unit['many'] ) ) {
			$state['short'][] = array(
				'kind'  => $unit['kind'],
				'ref'   => $unit['ref'],
				'limit' => (int) $limit,
			);
			$state['units']   = array_values( array_filter( $state['current']['rest'], static fn( array $one ): bool => $unit['kind'] !== $one['kind'] || $unit['ref'] !== (string) $one['ref'] ) );
			$state['current'] = null;
			$state['stage']   = array() === $state['units'] ? 'done' : 'units';
			return null;
		}
		$taken = self::imported( $state, $args, $fetcher );
		if ( true !== $taken ) {
			return $taken;
		}
		$state['code_ids'][] = (string) $state['current']['package_id'];
		$state['units']      = $state['current']['rest'];
		$state['current']    = null;
		if ( array() === $state['units'] ) {
			$state['stage'] = 'done';
		} elseif ( count( (array) $state['contents'] ) + count( $state['code_ids'] ) >= AB_MCP_Sync_Proposal::MAX_PACKAGES ) {
			return self::said( 'too_much' );
		}
		return null;
	}

	/**
	 * Whether this site has files of a unit already as the staging site has
	 * them, by the paths the report found to differ: the run of the code takes
	 * those from here. False where the report compared no files of the unit
	 * (new here), or does not read.
	 *
	 * @param string $report_id The report of the person, done.
	 * @param array  $unit      The unit with the paths of the files: kind, ref, paths.
	 * @return bool
	 */
	private static function here_too( $report_id, array $unit ) {
		$found  = AB_MCP_Sync_Report::find( (string) $report_id, self::source() );
		$differ = null;
		foreach ( is_array( $found ) ? (array) ( $found['index']['parts'] ?? array() ) : array() as $part ) {
			$list = AB_MCP_Sync_Proposal::read_part( $found['gid'], $part, AB_MCP_Sync_Report::concurrent() );
			if ( is_wp_error( $list ) ) {
				return false;
			}
			foreach ( $list as $entry ) {
				if ( 'environment' !== ( $entry['kind'] ?? null ) || $unit['kind'] !== ( $entry['subtype'] ?? null ) || $unit['ref'] !== ( $entry['ref'] ?? null ) || ! isset( $entry['paths'] ) ) {
					continue;
				}
				// The first paths of each list, or in an entry of its own the next ones of one list (AB_MCP_Sync_Decision::paged()).
				$lists  = isset( $entry['paths']['list'] ) ? array( $entry['paths']['list'] => $entry['paths']['paths'] ) : $entry['paths'];
				$differ = ( $differ ?? array() ) + array_fill_keys( array_merge( $lists['differs'] ?? array(), $lists['only_staging'] ?? array() ), true );
			}
		}
		return null !== $differ && array() === array_intersect_key( array_fill_keys( $unit['paths'], true ), $differ );
	}

	/**
	 * Note the reasons of files of an order of media that do not come along
	 * (too large, unread), each once.
	 *
	 * @param array $state State (changed).
	 * @param array $media The lists of the order: too_large, unread.
	 * @return void
	 */
	private static function noted( array &$state, array $media ) {
		foreach ( array( 'too_large', 'unread' ) as $list ) {
			if ( ! empty( $media[ $list ] ) && ! in_array( 'media_' . $list, $state['notes'], true ) ) {
				$state['notes'][] = 'media_' . $list;
			}
		}
	}

	/**
	 * Take the package of the last order further: true once it is complete,
	 * null while it goes on. A part that did not arrive (a fetch address
	 * that expired) orders the package anew, once in the same click; after
	 * that, and on every other refusal, the next click orders it. Where the
	 * budgets of the store refuse the package, the packages of this person's
	 * earlier fetchings make room and it is taken once more: this fetching
	 * replaces their report, and no run is open while it goes on.
	 *
	 * @param array  $state   State (changed).
	 * @param array  $args    The arguments of AB_MCP_Sync_Import::call().
	 * @param object $fetcher Fetcher.
	 * @return true|null|WP_Error
	 */
	private static function imported( array &$state, array $args, $fetcher ) {
		$taken = AB_MCP_Sync_Import::call( $args, $fetcher );
		if ( is_wp_error( $taken ) && 'ab_mcp_store_quota' === $taken->get_error_code() ) {
			$keep  = array_merge( $state['packages'], (array) ( $state['env'] ?? array() ), (array) ( $state['contents'] ?? array() ), (array) ( $state['code_ids'] ?? array() ), array( $args['package_id'] ) );
			$taken = AB_MCP_Sync_Import::make_room( $args, array_map( 'strval', $keep ) ) ? AB_MCP_Sync_Import::call( $args, $fetcher ) : $taken;
		}
		$cut = ! is_wp_error( $taken ) && empty( $taken['complete'] ) && ! empty( $taken['failed'] );
		if ( is_wp_error( $taken ) || $cut ) {
			$state['current'] = null;
			if ( $cut && empty( $state['renewed'] ) ) {
				$state['renewed'] = true;
				return null;
			}
			$state['renewed'] = false;
			return is_wp_error( $taken ) ? $taken : self::said( 'chunks' );
		}
		if ( empty( $taken['complete'] ) ) {
			return null;
		}
		$state['renewed'] = false;
		return true;
	}

	/* ------------------------------------------------------------ order */

	/**
	 * Order a package of the staging site: the package the staging site
	 * made, or why there is none (said()). For status (V) the answer to
	 * the question whether an AI is connected there instead, with a wait of
	 * its own (status_of()); for copy (R1) what came of the question for its
	 * sharing, or of the one step in $refs (board_of()).
	 *
	 * @param string      $purpose     inventory, env, objects, media, code, status, copy.
	 * @param array|null  $cursor      The cursor of the series, null for its first package (and for objects, media, code).
	 * @param object      $fetcher     Fetcher.
	 * @param string|null $report_hash The report the objects, media or code are for.
	 * @param array[]     $refs        Their refs: kind, ref (code: paths where named).
	 * @return array|WP_Error|null Null for env and code where the staging site takes no order of it (answered()).
	 */
	private static function order( $purpose, $cursor, $fetcher, $report_hash = null, array $refs = array() ) {
		$partner = AB_MCP_Sync_Anchor::partner();
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		try {
			$order  = bin2hex( random_bytes( 16 ) );
			$secret = bin2hex( random_bytes( 32 ) );
		} catch ( Throwable $e ) {
			return self::said( 'failed' );
		}
		$open = array(
			'hash'        => hash( 'sha256', $order ),
			'secret'      => hash( 'sha256', $secret ),
			'expires'     => time() + self::ORDER_TTL,
			'purpose'     => $purpose,
			'cursor'      => $cursor,
			'report_hash' => $report_hash,
			'refs'        => $refs,
			'pair'        => (string) AB_MCP_Sync_Anchor::pair_print(),
			'given'       => false,
		);
		if ( ! AB_MCP_Sync_Order::put_row( self::OPTION_ORDER, (string) wp_json_encode( $open ) ) ) {
			return self::said( 'failed' );
		}
		$answer = null;
		$rows   = in_array( $purpose, array( 'inventory', 'objects' ), true );
		$texts  = false;
		$reads  = false;
		if ( $rows ) {
			// Only a package of the contents reads the menus and the CSS, and the translations.
			require_once __DIR__ . '/class-sync-db-kinds.php';
			$rows  = AB_MCP_Sync_Db_Kind::header_rows();
			$texts = AB_MCP_Sync_Translations::taken_here();
			$reads = AB_MCP_Sync_Popups::on();
		}
		try {
			$answer = $fetcher->get(
				AB_MCP_Sync_Key::site_form( $partner ) . '/?rest_route=/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Order::ROUTE . '&order=' . $order,
				array(
					'timeout'             => 'status' === $purpose || ( 'copy' === $purpose && array() === $refs ) ? self::STATUS_TIMEOUT : self::TIMEOUT,
					'limit_response_size' => self::MAX_BYTES,
					'redirection'         => 0,
					'headers'             => array(
						'Accept'                   => 'application/json',
						AB_MCP_Sync_Order::HEADER  => $secret,
						AB_MCP_Sync_Order::ACCEPTS => 'modified',
						AB_MCP_Sync_Order::WIDGETS => '1',
						AB_MCP_Sync_Order::FORMS   => '1',
					) + ( $rows ? array( AB_MCP_Sync_Order::HEADER_ROWS => '1' ) : array() ) + ( $texts ? array( AB_MCP_Sync_Order::TRANSLATIONS => '1' ) : array() ) + ( $reads ? array( AB_MCP_Sync_Order::READS => AB_MCP_Sync_Popups::WORD ) : array() ),
				)
			);
		} finally {
			$given = self::closed( $open['hash'] );
		}
		if ( 'copy' === $purpose ) {
			return self::board_of( $answer, $given, $refs[0]['kind'] ?? '' );
		}
		if ( 'status' === $purpose ) {
			return self::status_of( $answer, $given );
		}
		return self::answered( $answer, $purpose, $given );
	}

	/**
	 * Close the open order (each order once): whether its sheet was given.
	 * False is a proof: this very order stood here with its sheet not given,
	 * and this call took it away, so the staging site never had it and gets
	 * it no more. Where the row is missing, does not read, does not go or is
	 * the one of another order, that is not known.
	 *
	 * @param string $hash The SHA-256 of the order.
	 * @return bool|null Null where it is not known.
	 */
	private static function closed( $hash ) {
		for ( $try = 0; $try < 2; $try++ ) {
			$old = AB_MCP_Sync_Order::row_read( self::OPTION_ORDER );
			if ( ! is_string( $old ) ) {
				return null;
			}
			$open = json_decode( $old, true );
			$own  = is_array( $open ) && isset( $open['hash'] ) && hash_equals( $hash, (string) $open['hash'] );
			if ( AB_MCP_Sync_Order::swap( self::OPTION_ORDER, $old, null ) ) {
				return $own && is_bool( $open['given'] ?? null ) ? $open['given'] : null;
			}
		}
		return null;
	}

	/**
	 * The package in the answer of the staging site, or the sentence for
	 * what came instead. Null for an order of the environment or of code
	 * that a staging site answered as a route it does not know, or (the
	 * environment) not in time, after it took the order sheet: a staging
	 * site of an older version does so for a purpose it does not know, and
	 * one whose reading takes longer than the wait (F1 of «Pro-Klick»);
	 * fetching goes on without it. Where the server of the staging site
	 * answered with an error in its place (5xx), that is said, whether it
	 * took the sheet or not (copy_failed). An order of code not answered in
	 * time is not_taken, and one answered with an error copy_failed, with
	 * late as data for the stage of code (units_step()).
	 *
	 * @param mixed     $answer  The answer of the fetcher.
	 * @param string    $purpose The purpose ordered.
	 * @param bool|null $given   Whether this site gave the order sheet (closed()).
	 * @return array|WP_Error|null
	 */
	private static function answered( $answer, $purpose, $given ) {
		$besides = $given && in_array( $purpose, array( 'env', 'code' ), true );
		if ( is_wp_error( $answer ) ) {
			if ( in_array( $answer->get_error_code(), self::FETCHER_SAID, true ) ) {
				return $answer;
			}
			if ( $besides && 'code' === $purpose ) {
				return self::marked( 'not_taken', array( 'late' => 'time' ) );
			}
			return $besides ? null : self::said( $given ? 'not_taken' : 'no_connection' );
		}
		$status = (int) wp_remote_retrieve_response_code( $answer );
		if ( $status >= 300 && $status < 400 ) {
			return self::said( 'no_connection' );
		}
		if ( 404 === $status && $besides ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( 409 === $status && is_array( $data ) && isset( $data['refused'] ) && in_array( $data['refused'], AB_MCP_Sync_Order::CODES, true ) ) {
			// Its own word: another key, or the copy was heard, whatever it refuses.
			self::keep_lost( 'key' === $data['refused'] ? 'key' : '' );
			return self::refused( $data );
		}
		if ( 200 === $status && self::shaped( $data, $purpose ) ) {
			self::keep_lost( '' );
			return $data;
		}
		if ( $status >= 500 ) {
			return self::marked( 'copy_failed', array( 'http' => $status ) + ( $given && 'code' === $purpose ? array( 'late' => 'server' ) : array() ) );
		}
		return self::said( $given ? 'not_taken' : 'not_confirmed' );
	}

	/**
	 * Whether an answer of 200 is a package of this purpose with what the
	 * import needs (the import checks the manifest itself).
	 *
	 * @param mixed  $data    The answer.
	 * @param string $purpose The purpose ordered.
	 * @return bool
	 */
	private static function shaped( $data, $purpose ) {
		return is_array( $data )
			&& isset( $data['package_id'], $data['manifest'], $data['fetch'] )
			&& is_string( $data['package_id'] ) && 1 === preg_match( AB_MCP_Sync_Key::ID, $data['package_id'] )
			&& $purpose === ( $data['purpose'] ?? null )
			&& is_array( $data['manifest'] ) && is_array( $data['fetch'] ) && array_is_list( $data['fetch'] )
			&& array_key_exists( 'cursor', $data ) && ( null === $data['cursor'] || is_array( $data['cursor'] ) );
	}

	/**
	 * The sentence for a code of the staging site; for media_none with its
	 * lists too_large and unread as data (media_none); for code_none the
	 * sentence of failed with code_none as data, for failed and busy theirs
	 * with that code as refused (units_step()).
	 *
	 * @param array $data The answer: refused, and the lists of media_none.
	 * @return WP_Error
	 */
	private static function refused( array $data ) {
		$code = (string) $data['refused'];
		if ( 'media_none' === $code ) {
			if ( ! empty( $data['too_large'] ) ) {
				$said = self::said( 'media_too_large' );
			} elseif ( ! empty( $data['unread'] ) ) {
				$said = self::said( 'media_unread' );
			} else {
				$said = self::said( empty( $data['withheld'] ) ? 'failed' : 'media_withheld' );
			}
			// The lists, for the stage of media: it notes them and goes on.
			return new WP_Error(
				$said->get_error_code(),
				$said->get_error_message(),
				array(
					'media_none' => array(
						'too_large' => (array) ( $data['too_large'] ?? array() ),
						'unread'    => (array) ( $data['unread'] ?? array() ),
					),
				)
			);
		}
		if ( 'code_none' === $code ) {
			// No file of the units of the order came along: marked for the
			// stage of code (units_step()), which passes them by.
			return self::marked( 'failed', array( 'code_none' => true ) );
		}
		if ( 'quota' === $code && 'site' === ( $data['limit'] ?? null ) ) {
			return self::said( 'quota_site' );
		}
		return in_array( $code, array( 'failed', 'busy' ), true ) ? self::marked( $code, array( 'refused' => $code ) ) : self::said( $code );
	}

	/**
	 * The sentence of a case (said()) with data for the stage that asked.
	 *
	 * @param string $code The case.
	 * @param array  $data The data.
	 * @return WP_Error
	 */
	private static function marked( $code, array $data ) {
		$said = self::said( $code, (int) ( $data['http'] ?? 0 ) );
		return new WP_Error( $said->get_error_code(), $said->get_error_message(), $data );
	}

	/* --------------------------------------------- does the copy have it */

	/**
	 * The files the staging copy has now for attachments of it, each read
	 * there from its disk: an order of these objects, as fetching makes one,
	 * whose package is read as it arrives (AB_MCP_Sync_Import::passing()) and
	 * never kept, under the lock of the pickup, so never beside a fetch. The
	 * state of the pickup is not touched.
	 *
	 * Not only for a person, unlike fetching: «Undo» asks it before it takes
	 * new images out (AB_MCP_Sync_Attachment_Writer::take_out()), also where
	 * an AI has it take them back, and nothing of the answer goes to either.
	 *
	 * @param string[]    $refs    Attachments of the copy, at most AB_MCP_Sync_Order::MAX_REFS.
	 * @param object|null $fetcher See begin().
	 * @return array<string,array[]>|null By ref: path, sha256 and size of each
	 *                                    file. None for one that is not there,
	 *                                    lies in the trash there, or whose list
	 *                                    does not read whole;
	 *                                    null where the copy gave no answer.
	 */
	public static function files_there( array $refs, $fetcher = null ) {
		self::load();
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return null;
		}
		$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
		try {
			$fetcher = null === $fetcher ? new AB_MCP_Sync_Fetcher() : $fetcher;
			$refs    = array_map( 'strval', array_values( $refs ) );
			// Such a package is for one report; this one is for none, so it names what it is for.
			$for     = hash( 'sha256', 'files of ' . implode( ',', $refs ) );
			$package = self::order( 'objects', null, $fetcher, $for, array_map( static fn( string $ref ): array => array( 'kind' => 'attachment', 'ref' => $ref ), $refs ) );
			$lines   = is_array( $package ) ? AB_MCP_Sync_Import::passing( $package, array( 'purpose' => 'objects', 'report_hash' => $for ), $fetcher ) : null;
		} finally {
			$free();
		}
		if ( null === $lines ) {
			return null;
		}
		$out = array();
		foreach ( $lines as $line ) {
			// In the trash of the media library there (MEDIA_TRASH) it is about to go, as WordPress empties that by itself.
			if ( 'attachment' === ( $line['kind'] ?? null ) && in_array( $line['ref'] ?? null, $refs, true ) && is_array( $line['form']['files'] ?? null ) && is_string( $line['form']['row']['post_status'] ?? null ) && 'trash' !== $line['form']['row']['post_status'] ) {
				$out[ $line['ref'] ] = $line['form']['files'];
			}
		}
		return $out;
	}

	/* ---------------------------------------------- is an AI connected */

	/**
	 * Ask the staging copy whether an AI is connected there (V, D): for a
	 * person only (as_person()), under the lock of the pickup, so never
	 * beside a fetch and never over the open order of one. Nothing is asked
	 * while the lock is held or the key of the copy is not confirmed here;
	 * the finding then stays as it is. With $due (the question when the
	 * page «AI Connection» opens, F3 A) nothing is asked either while the
	 * finding of this pair is younger than STATUS_DUE, failed or not, read
	 * again under the lock (A4): several tabs ask once. Without $due (Check
	 * again) it asks every time (PA2). Every question asked leaves its
	 * finding (OPTION_STATUS): the three values, or the code of its case.
	 * A fault of this site is no answer of the copy (B7 of Codex at the end
	 * of V): where the order could not be made or stored, nothing goes out
	 * and the last finding stays; where the new finding does not read back
	 * as written, the card shows the last one. Both give 'failed'. The
	 * state of the pickup is not touched.
	 *
	 * @param object|null $fetcher See begin().
	 * @param bool        $due     True for the question when the page opens.
	 * @return array|string|WP_Error The finding (copy_status()); 'running'
	 *                               where the lock is held, 'anchor' without
	 *                               a confirmed key (both cases of said()),
	 *                               'failed' for a fault of this site;
	 *                               WP_Error where the caller is no person.
	 */
	public static function ask_status( $fetcher = null, $due = false ) {
		return AB_MCP_Staging_Gate::as_person(
			static function () use ( $fetcher, $due ) {
				$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
				if ( null === $lock ) {
					return 'running';
				}
				$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
				try {
					$print = AB_MCP_Sync_Anchor::pair_print();
					if ( null === $print ) {
						return 'anchor';
					}
					$found = self::copy_status();
					if ( $due && null !== $found && $found['at'] > time() - self::STATUS_DUE ) {
						return $found;
					}
					$asked = self::order( 'status', null, null === $fetcher ? new AB_MCP_Sync_Fetcher() : $fetcher );
					if ( ! is_array( $asked ) ) {
						// Nothing went out (no partner, no random bytes, the
						// order not stored): this site, not the copy.
						return 'failed';
					}
					$asked['code'] = self::silent( $asked['code'], $fetcher );
					self::keep_lost( in_array( $asked['code'], self::LOST, true ) ? $asked['code'] : '' );
					$found = array( 'pair' => $print, 'at' => time() ) + $asked;
					update_option( self::OPTION_STATUS, $found, false );
					return self::copy_status() === $found ? $found : 'failed';
				} finally {
					$free();
				}
			}
		);
	}

	/**
	 * The finding of the last question to the copy (ask_status()), only
	 * where it belongs to the pair as it is now (pair_print()); null for
	 * none, for one of another pair and for one not as ask_status() writes
	 * it. Reads only.
	 *
	 * @return array{pair:string,at:int,code:string,connected:bool,writes:bool,last_used:int}|null
	 */
	public static function copy_status() {
		$found = get_option( self::OPTION_STATUS, null );
		$print = AB_MCP_Sync_Anchor::pair_print();
		if ( null === $print || ! is_array( $found ) || ! isset( $found['pair'], $found['at'], $found['code'] ) || ! is_string( $found['pair'] ) || ! hash_equals( $print, $found['pair'] ) ) {
			return null;
		}
		if ( ! is_int( $found['at'] ) || ( '' !== $found['code'] && ! in_array( $found['code'], self::STATUS_CODES, true ) ) ) {
			return null;
		}
		return array(
			'pair'      => $found['pair'],
			'at'        => $found['at'],
			'code'      => $found['code'],
			'connected' => '' === $found['code'] && true === ( $found['connected'] ?? null ),
			'writes'    => '' === $found['code'] && true === ( $found['writes'] ?? null ),
			'last_used' => '' === $found['code'] && is_int( $found['last_used'] ?? null ) ? max( 0, $found['last_used'] ) : 0,
		);
	}

	/**
	 * What the answer of the copy to the question says (PB3): with its
	 * sheet given (A2), a 200 with exactly the purpose and the three values
	 * is the state, and a 409 of no_permit, permit_account or key that code;
	 * an error of the transport and a redirect are no_connection, with the
	 * sheet given or not; everything else is no_answer (a copy of an older
	 * version answers as WordPress does for an unknown route). Never the
	 * sentence of not_taken, never a text of the copy.
	 *
	 * @param mixed     $answer The answer of the fetcher.
	 * @param bool|null $given  Whether this site gave the order sheet (closed()).
	 * @return array{code:string,connected:bool,writes:bool,last_used:int}
	 */
	private static function status_of( $answer, $given ) {
		if ( is_wp_error( $answer ) ) {
			return self::status_found( 'no_connection' );
		}
		$status = (int) wp_remote_retrieve_response_code( $answer );
		if ( $status >= 300 && $status < 400 ) {
			return self::status_found( 'no_connection' );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( true !== $given || ! is_array( $data ) ) {
			return self::status_found( 'no_answer' );
		}
		if ( 409 === $status && array( 'refused' ) === array_keys( $data ) && in_array( $data['refused'], array( 'no_permit', 'permit_account', 'key' ), true ) ) {
			return self::status_found( $data['refused'] );
		}
		$keys = array_keys( $data );
		sort( $keys, SORT_STRING );
		if ( 200 !== $status || array( 'connected', 'last_used', 'purpose', 'writes' ) !== $keys || 'status' !== $data['purpose'] || ! is_bool( $data['connected'] ) || ! is_bool( $data['writes'] ) || ! is_int( $data['last_used'] ) || $data['last_used'] < 0 ) {
			return self::status_found( 'no_answer' );
		}
		return array(
			'code'      => '',
			'connected' => $data['connected'],
			'writes'    => $data['writes'],
			'last_used' => $data['last_used'],
		);
	}

	/**
	 * The finding of a question that failed: its code, no state.
	 *
	 * @param string $code One of STATUS_CODES.
	 * @return array{code:string,connected:bool,writes:bool,last_used:int}
	 */
	private static function status_found( $code ) {
		return array(
			'code'      => $code,
			'connected' => false,
			'writes'    => false,
			'last_used' => 0,
		);
	}

	/* -------------------------------- «Show the copy to someone» from here */

	/**
	 * Ask the staging copy for the state of «Show the copy to someone», or
	 * have it take one step of AB_MCP_Copy_Board::STEPS there (R1): for a
	 * person only (as_person()), under the lock of the pickup, one request,
	 * never a second by itself. This site does none of the steps on itself.
	 *
	 * What it says of a step, in outcome:
	 * - done: the copy did it, or stood so already.
	 * - code: the copy answered why not: one of AB_MCP_Copy_Board::REFUSED;
	 *   stale, where someone decided since the page was made (nothing
	 *   changed there, and found is the state as it is), likewise one of
	 *   POINT_CODES for a step about its restore points; no_route, where it
	 *   answered as for a route it does not know (an older version).
	 * - nothing: proven that nothing happened there: nothing went out
	 *   (running, anchor, failed: this site; fresh: see $due; run and stale:
	 *   see «Back to» below), or the copy
	 *   never had the sheet and no longer can (no_connection, no_route,
	 *   no_answer).
	 * - unclear: everything else; whether the copy did it, the next question
	 *   shows, which the next opening of the page then asks at once.
	 *
	 * A password kept here may open nothing after a step. So before a step
	 * goes out the row says that its end is not known (unclear), also for a
	 * request that never comes back; where that cannot be stored, nothing
	 * goes out (failed). A step about the restore points ends no sharing.
	 *
	 * «Back to» a point changes what «Put this state live» takes over, so
	 * neither its question nor itself goes out while a click goes on here or
	 * waits for its answer (run; AB_MCP_Put_Live::goes_on()). Before it goes
	 * out the row says that its end is not known (points_unclear), so that no
	 * click begins meanwhile (copy_goes_back()); without a row there is no
	 * page that showed its question (stale).
	 *
	 * @param string      $do      The step; '' for the state alone.
	 * @param string      $shown   The state the page showed, as in AB_MCP_Copy_Board::STEPS.
	 * @param object|null $fetcher See begin().
	 * @param bool        $due     True for the question when the page opens:
	 *                             it goes out only where it is due
	 *                             (board_due()). A step is never held back.
	 * @return array{outcome:string,code:string,share_password:string,found:array|null,kept:bool,cache_left:bool,ask:array|null}|WP_Error
	 *               share_password: while the copy is shared, where the copy
	 *               gave it. found: copy_board() after it, or what it learned
	 *               where it could not store it. kept: whether this site
	 *               could; false where there was nothing. cache_left: true
	 *               where the copy is private now and says that it could not
	 *               empty its page cache; kept nowhere. ask: the question before
	 *               «Back to» a point, where the copy gave it (AB_MCP_Copy_Board::
	 *               asked()); kept nowhere.
	 *               WP_Error where the caller is no person.
	 */
	public static function ask_board( $do = '', $shown = '', $fetcher = null, $due = false ) {
		return AB_MCP_Staging_Gate::as_person(
			static function () use ( $do, $shown, $fetcher, $due ) {
				$refs = '' === $do ? array() : array(
					array(
						'kind' => $do,
						'ref'  => $shown,
					),
				);
				if ( ! AB_MCP_Copy_Board::listed( $refs ) ) {
					return self::board_end( 'nothing', 'failed' );
				}
				$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
				if ( null === $lock ) {
					return self::board_end( 'nothing', 'running', self::copy_board() );
				}
				$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
				try {
					$print = AB_MCP_Sync_Anchor::pair_print();
					if ( null === $print ) {
						return self::board_end( 'nothing', 'anchor' );
					}
					$found = self::copy_board();
					if ( $due && '' === $do && ! self::board_due( $found ) ) {
						return self::board_end( 'nothing', 'fresh', $found );
					}
					if ( AB_MCP_Copy_Board::goes_back( $do ) ) {
						self::load();
						if ( null === $found || AB_MCP_Put_Live::goes_on() ) {
							return self::board_end( 'nothing', null === $found ? 'stale' : 'run', $found );
						}
					}
					$back = 'point_back' === $do;
					$held = $back || ( '' !== $do && ! AB_MCP_Copy_Board::about_points( $do ) && '' !== ( $found['share_password'] ?? '' ) );
					$mark = array(
						'asked' => 0,
						'code'  => self::lost(),
						$back ? 'points_unclear' : 'unclear' => true,
					);
					if ( $held && ! self::board_put( array_merge( $found, $mark ) ) ) {
						return self::board_end( 'nothing', 'failed', $found );
					}
					$end = self::order( 'copy', null, null === $fetcher ? new AB_MCP_Sync_Fetcher() : $fetcher, null, $refs );
					if ( is_wp_error( $end ) ) {
						// Nothing went out (no partner, no random bytes, the order not stored).
						if ( $held ) {
							self::board_put( $found );
						}
						return self::board_end( 'nothing', 'failed', $found );
					}
					$end['code'] = self::silent( $end['code'], $fetcher );
					return self::board_kept( $end, $print, $do, $found );
				} finally {
					$free();
				}
			}
		);
	}

	/**
	 * Does the copy go back to a restore point right now, or is it not known
	 * whether one ordered here did (points_unclear)? For «Put this state
	 * live», before a click begins or goes on after a rest. Where the last
	 * word of the copy says neither, that is the answer; else it is asked
	 * anew, never answered from what is kept.
	 *
	 * @param object|null $fetcher See begin().
	 * @return string going, unclear (it gave no state), '' for no.
	 */
	public static function copy_goes_back( $fetcher = null ) {
		$open  = static fn( $found ): string => ( $found['points_unclear'] ?? false ) ? 'unclear' : ( 'going' === ( $found['board']['points']['back'] ?? '' ) ? 'going' : '' );
		$found = self::copy_board();
		if ( '' === $open( $found ) || '' !== self::lost() ) {
			return '';
		}
		$end = self::ask_board( '', '', $fetcher );
		return is_wp_error( $end ) || 'done' !== $end['outcome'] ? 'unclear' : $open( $end['found'] );
	}

	/**
	 * Where the copy was silent (no_answer, or no_route, as for a route it
	 * does not know), one question more, to the public route of its key
	 * (AB_MCP_Sync_Anchor::key_there()): is it sure that it is not connected
	 * any more (LOST)? In every other case the code stays as it was, also
	 * where the copy has the very key confirmed here: one that is busy,
	 * closed or of an older version is not gone. role only while the table of
	 * this site is its own (AB_MCP_Sync_Copy::own()): with a shared one,
	 * saving the role on the copy would change the one of this site.
	 *
	 * Once it was sure (lost()), a copy that says nothing changes nothing of
	 * it: that code stays until the copy gives its state, its very key or any
	 * other word of its own.
	 *
	 * @param string      $code    What the order found.
	 * @param object|null $fetcher See begin().
	 * @return string The code to keep.
	 */
	private static function silent( $code, $fetcher ) {
		if ( ! in_array( $code, array( 'no_connection', 'no_answer', 'no_route' ), true ) ) {
			return $code;
		}
		$there = 'no_connection' === $code ? null : AB_MCP_Sync_Anchor::key_there( $fetcher );
		if ( false === $there && class_exists( 'AB_MCP_Sync_Copy' ) && '' !== AB_MCP_Sync_Copy::own() ) {
			return 'role';
		}
		$here = AB_MCP_Sync_Anchor::active();
		if ( is_string( $there ) && null !== $here ) {
			return hash_equals( $here['key_id'], $there ) ? $code : 'key';
		}
		$lost = self::lost();
		return '' === $lost ? $code : $lost;
	}

	/**
	 * Is it sure that the copy of this site is not connected any more, as of
	 * the last word of it (silent())? Reads only.
	 *
	 * @return string One of LOST, '' for no.
	 */
	public static function lost() {
		$code = self::copy_board()['code'] ?? '';
		return in_array( $code, self::LOST, true ) ? $code : '';
	}

	/**
	 * Keep for the page «Staging» (lost()) what the question of «AI
	 * Connection» or the fetching learned: their sentence leads there. Where
	 * the copy was heard again, the finding goes, and the page asks for its
	 * state at once. The row of another pair stays: while «Save and fetch»
	 * tries a new key, the old pair may come back, with what is known of it.
	 *
	 * @param string $code One of LOST, or '' where the copy was heard.
	 * @return void
	 */
	private static function keep_lost( $code ) {
		$last = self::copy_board();
		if ( '' !== $code && ( null !== $last || null === get_option( self::OPTION_BOARD, null ) ) ) {
			self::board_kept( self::board_end( 'code', $code ), (string) AB_MCP_Sync_Anchor::pair_print(), '', $last );
		} elseif ( '' === $code && '' !== self::lost() ) {
			$last['asked'] = 0;
			$last['code']  = '';
			self::board_put( $last );
		}
	}

	/**
	 * Is the question for the sharing of the copy due when the page opens:
	 * nothing is known yet, or the last question is older than STATUS_DUE,
	 * failed or not, or than BOARD_PAUSE after no_route? At once where the
	 * card says of the restore points to reload the page: they do not hold or
	 * read on the copy, the first one could not be set, their room not counted;
	 * and while the copy goes back to one, or the end of a step about them is
	 * not known (points_unclear), until it says what came of it, also after a
	 * question without an answer;
	 * but not on the page a click has just led to (BOARD_READ), whose answer
	 * the cards that come would take away.
	 *
	 * @param array|null $found copy_board().
	 * @return bool
	 */
	public static function board_due( $found ) {
		$list = $found['board']['points'] ?? null;
		return null === $found
			|| ( $found['asked'] < time() - self::BOARD_READ && (
				( null !== $list && '' === $found['code'] && ( '' !== $list['why'] || $list['first'] || 'unread' === $list['room'] ) )
				|| ( 'no_route' !== $found['code'] && ( $found['points_unclear'] || 'going' === ( $list['back'] ?? '' ) ) )
			) )
			|| $found['asked'] <= time() - ( 'no_route' === $found['code'] ? self::BOARD_PAUSE : self::STATUS_DUE );
	}

	/**
	 * What this site knows of the sharing of its copy (OPTION_BOARD), only
	 * where it belongs to the pair as it is now (pair_print()); null for
	 * none, for one of another pair and for one not as ask_board() writes
	 * it. A sharing whose end has come since reads as over, as on the copy
	 * (ended()). Reads only.
	 *
	 * @return array{pair:string,asked:int,code:string,unclear:bool,points_unclear:bool,at:int,board:array|null,share_password:string}|null
	 */
	public static function copy_board() {
		$found = get_option( self::OPTION_BOARD, null );
		$print = AB_MCP_Sync_Anchor::pair_print();
		if ( null === $print || ! is_array( $found ) || array( 'pair', 'asked', 'code', 'unclear', 'points_unclear', 'at', 'board', 'share_password' ) !== array_keys( $found ) || ! is_string( $found['pair'] ) || ! hash_equals( $print, $found['pair'] ) ) {
			return null;
		}
		$known = is_int( $found['asked'] ) && is_bool( $found['unclear'] ) && is_bool( $found['points_unclear'] ) && is_int( $found['at'] ) && is_string( $found['share_password'] )
			&& ( '' === $found['code'] || in_array( $found['code'], self::BOARD_CODES, true ) || in_array( $found['code'], AB_MCP_Copy_Board::REFUSED, true ) )
			&& ( null === $found['board'] || AB_MCP_Copy_Board::state( $found['board'] ) === $found['board'] );
		return $known ? self::ended( $found ) : null;
	}

	/**
	 * The password of the sharing of the copy that runs, to show it on this
	 * site to whoever manages it; null for everyone else, while the copy is
	 * not shared, for another pair, and where the seal does not open. Null
	 * too while it is not known what became of the last step (unclear): it
	 * may open nothing any more; and while the copy is not connected any more
	 * (lost()). The seal stays, and the state of the very same sharing brings
	 * it back (sealed_for()).
	 *
	 * @return string|null
	 */
	public static function share_password() {
		$found = current_user_can( 'manage_options' ) ? self::copy_board() : null;
		return null === $found || $found['unclear'] || '' !== self::lost() ? null : AB_MCP_Preview_Protection::unseal( $found['share_password'] );
	}

	/**
	 * A row of OPTION_BOARD as it stands now: from the second its sharing
	 * names as its end on it is private, as on the copy, and without the
	 * password; and a restore point goes at its end. Where the copy was going
	 * back to one when it was heard last, longer ago than that can take, what
	 * came of it is not known (points_unclear).
	 *
	 * @param array $found The row.
	 * @return array
	 */
	private static function ended( array $found ) {
		$until = ( $found['board']['shared'] ?? false ) ? $found['board']['until'] : 0;
		if ( $until > 0 && $until <= time() ) {
			$found['board']['shared'] = false;
			$found['board']['until']  = 0;
			$found['board']['ended']  = $until;
			$found['share_password']  = '';
		}
		if ( 'going' === ( $found['board']['points']['back'] ?? '' ) && $found['at'] <= time() - AB_MCP_Restore_Points::BACK_SECONDS ) {
			$found['board']['points']['back'] = '';
			$found['points_unclear']          = true;
		}
		if ( isset( $found['board']['points'] ) ) {
			$found['board']['points']['points'] = array_values( array_filter( $found['board']['points']['points'], static fn( array $point ) => 0 === $point['expires'] || $point['expires'] > time() ) );
		}
		return $found;
	}

	/**
	 * The password of a sharing that is over goes from the table of this
	 * site, and a row of a pair that is gone as a whole: when the page
	 * «Staging» opens, and with the daily clean-up of the protected store
	 * (alphabridge-mcp.php). Writes only where there is something to do, and
	 * not beside a question or a fetch; the next opening does it then.
	 *
	 * @return void
	 */
	public static function settle_board() {
		$row = get_option( self::OPTION_BOARD, null );
		if ( null === $row || self::copy_board() === $row ) {
			return;
		}
		$lock = AB_MCP_Sync_Order::lock( self::OPTION_LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return;
		}
		$free = AB_MCP_Sync_Order::freed( self::OPTION_LOCK, $lock );
		try {
			$found = self::copy_board();
			if ( null === $found ) {
				delete_option( self::OPTION_BOARD );
			} else {
				update_option( self::OPTION_BOARD, $found, false );
			}
		} finally {
			$free();
		}
	}

	/**
	 * What this site knows of the sharing of its copy goes with the pair it
	 * was asked for (AB_MCP_Staging::save_locked(), remove_pair_locked());
	 * where the pair stands as it was, it stays.
	 *
	 * @return void
	 */
	public static function forget_board() {
		if ( null === self::copy_board() ) {
			delete_option( self::OPTION_BOARD );
		}
	}

	/**
	 * What came of a question or a step (ask_board()), without a word of the
	 * copy beside its values.
	 *
	 * @param string     $outcome  done, code, nothing or unclear.
	 * @param string     $code     The code, '' for done.
	 * @param array|null $found    The state the copy sent (AB_MCP_Copy_Board::state()), or copy_board().
	 * @param string     $password The password it sent.
	 * @return array{outcome:string,code:string,share_password:string,found:array|null,kept:bool,cache_left:bool,ask:array|null}
	 */
	private static function board_end( $outcome, $code, $found = null, $password = '' ) {
		return array(
			'outcome'        => $outcome,
			'code'           => $code,
			'share_password' => $password,
			'found'          => $found,
			'kept'           => false,
			'cache_left'     => false,
			'ask'            => null,
		);
	}

	/**
	 * What the answer of the copy says (ask_board()). Whether this site gave
	 * the sheet decides first: where it is proven that it did not, and that
	 * it will not (closed() false), nothing happened, whatever came back;
	 * where that is not known (null), it is unclear, whatever came back.
	 *
	 * @param mixed     $answer The answer of the fetcher.
	 * @param bool|null $given  closed().
	 * @param string    $do     The step ordered, '' for none.
	 * @return array board_end(); found: the state the copy sent, null for none.
	 */
	private static function board_of( $answer, $given, $do ) {
		$status = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$data   = 0 === $status ? null : json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		$data   = is_array( $data ) ? $data : array();
		$route  = 404 === $status && 'rest_no_route' === ( $data['code'] ?? null );
		$code   = 0 === $status || ( $status >= 300 && $status < 400 ) ? 'no_connection' : 'no_answer';
		if ( false === $given ) {
			return self::board_end( 'nothing', $route ? 'no_route' : $code );
		}
		if ( true === $given && $route ) {
			return self::board_end( 'code', 'no_route' );
		}
		if ( true === $given && 409 === $status && array( 'refused' ) === array_keys( $data ) && in_array( $data['refused'], AB_MCP_Copy_Board::REFUSED, true ) ) {
			return self::board_end( 'code', $data['refused'] );
		}
		$board    = AB_MCP_Copy_Board::state( $data );
		$password = $data['share_password'] ?? null;
		$points   = AB_MCP_Copy_Board::about_points( $do );
		$ask      = AB_MCP_Copy_Board::goes_back( $do ) ? AB_MCP_Copy_Board::asked( $data['ask'] ?? null ) : null;
		if ( true !== $given || 200 !== $status || null === $board || 'copy' !== ( $data['purpose'] ?? null ) || $do !== ( $data['did'] ?? null )
			|| ! is_string( $password ) || 1 !== preg_match( AB_MCP_Copy_Board::PASSWORD, $password ) || ( $points && null === $board['points'] ) || ( 'point_ask' === $do && '' === ( $data['code'] ?? null ) && null === $ask )
			// store and everything unknown: whether something changed there is not known.
			|| ! in_array( $data['code'] ?? null, array_merge( array( '', 'stale' ), $points ? AB_MCP_Copy_Board::POINT_CODES : array() ), true ) ) {
			return self::board_end( 'unclear', $code );
		}
		$end               = self::board_end( '' === $data['code'] ? 'done' : 'code', $data['code'], $board, $board['shared'] ? $password : '' );
		$end['cache_left'] = 'private' === $do && false === ( $data['page_cache'] ?? null );
		$end['ask']        = $ask;
		return $end;
	}

	/**
	 * Keep what a question or a step brought (OPTION_BOARD): the state the
	 * copy sent, while it is shared with its password under a seal of this
	 * site (sealed_for()); where it sent none the last one stays, with why.
	 * After a step whose end is unclear the next question of the page is due
	 * at once, and unclear stays beside the code until the copy gives its
	 * state, whatever a question in between runs into; the question before
	 * «Back to» a point changes nothing, so its end is never unclear; beside it that the
	 * copy is not connected any more (LOST) stands at once. Whether it could be
	 * stored changes nothing of what came of the step; but where a state the
	 * copy sent could not, and it names another sharing or none, a password
	 * kept beside the one before goes.
	 *
	 * @param array      $end   board_of().
	 * @param string     $print pair_print() when asked.
	 * @param string     $do    The step ordered, '' for none.
	 * @param array|null $last  copy_board() before.
	 * @return array ask_board().
	 */
	private static function board_kept( array $end, $print, $do, $last ) {
		$now     = time();
		$unclear = ! AB_MCP_Copy_Board::reads( $do ) && 'unclear' === $end['outcome'];
		$points  = AB_MCP_Copy_Board::about_points( $do );
		$row     = self::ended(
			array(
				'pair'           => $print,
				'asked'          => $unclear ? 0 : $now,
				'code'           => null !== $end['found'] || ( $unclear && ! in_array( $end['code'], self::LOST, true ) ) ? '' : $end['code'],
				'unclear'        => null === $end['found'] && ( ( $unclear && ! $points ) || ( $last['unclear'] ?? false ) ),
				'points_unclear' => null === $end['found'] && ( ( $unclear && $points ) || ( $last['points_unclear'] ?? false ) ),
				'at'             => null !== $end['found'] ? $now : ( $last['at'] ?? 0 ),
				'board'          => $end['found'] ?? $last['board'] ?? null,
				'share_password' => null !== $end['found'] ? self::sealed_for( $end, $last ) : ( $last['share_password'] ?? '' ),
			)
		);
		$end['kept'] = self::board_put( $row );
		if ( ! $end['kept'] && null !== $end['found'] && '' !== ( $last['share_password'] ?? '' ) && ! self::same_sharing( $end['found'], $last ) ) {
			delete_option( self::OPTION_BOARD );
		}
		$end['found'] = $row;
		return $end;
	}

	/**
	 * Store what this site knows of the sharing of its copy; with a password
	 * the daily clean-up is planned that takes it away after its end.
	 *
	 * @param array $row The row of OPTION_BOARD.
	 * @return bool Whether it reads back as written.
	 */
	private static function board_put( array $row ) {
		if ( '' !== $row['share_password'] ) {
			AB_MCP_Protected_Store::schedule();
		}
		update_option( self::OPTION_BOARD, $row, false );
		return self::copy_board() === $row;
	}

	/**
	 * The password to keep beside a state the copy sent: the one it gave,
	 * sealed; where it gave none, though it is shared (its server cannot
	 * store one), the one kept already, only for the very same sharing.
	 *
	 * @param array      $end  board_of(), with a state.
	 * @param array|null $last copy_board() before.
	 * @return string The seal, '' for none.
	 */
	private static function sealed_for( array $end, $last ) {
		if ( '' !== $end['share_password'] ) {
			return AB_MCP_Preview_Protection::seal( $end['share_password'] );
		}
		return self::same_sharing( $end['found'], $last ) ? $last['share_password'] : '';
	}

	/**
	 * Does the state the copy sent name the sharing this site knows already
	 * (shown: another one after every sharing), and does it go on?
	 *
	 * @param array      $board AB_MCP_Copy_Board::state().
	 * @param array|null $last  copy_board() before.
	 * @return bool
	 */
	private static function same_sharing( array $board, $last ) {
		return $board['shared'] && $board['shown'] === ( $last['board']['shown'] ?? null );
	}

	/* --------------------------------------------------------- entrance */

	/**
	 * The entrance of the person (AB_MCP_Transfer::entrance()) with the
	 * state of the pickup and, for each case, the way of the person beside
	 * the words of the tools (way; the fields of T1 stay as they are):
	 * pickup, its stage, packages and code, with way the sentence of its
	 * refusal or that it goes on (null when done) and notes the sentences
	 * of files a package of media left out (null without a pickup);
	 * another, whether the pickup of another person goes on (another()),
	 * and another_left, the seconds until it counts as left off (other());
	 * said,
	 * no report of the person or one outdated: fetch; packages, none, of an
	 * earlier fetch or incomplete: fetch again; each piece refused for want
	 * of its contents (fetch again), or because its content on the staging
	 * site changed since it was fetched (ab_mcp_sync_objects_changed, found
	 * here: fetch again). Way null where the words of the tools stand alone.
	 *
	 * @param array $out The entrance.
	 * @return array
	 */
	public static function with_ways( array $out ) {
		$state         = self::state();
		$out['pickup'] = null === $state ? null : array(
			'stage'    => $state['stage'],
			'packages' => $state['packages'],
			'code'     => $state['code'],
			'way'      => '' !== $state['code'] ? self::way_of( $state['code'], (int) ( self::mine()['http'] ?? 0 ) ) : ( 'done' === $state['stage'] ? null : self::goes_on( $state['packages'] ) ),
			'notes'    => array_map( static fn( $code ) => self::said( $code )->get_error_message(), $state['notes'] ),
			'same'     => $state['same'],
			'open'     => $state['open'],
		);
		$left                = self::other();
		$out['another']      = null !== $left;
		$out['another_left'] = $left;
		if ( is_array( $out['said'] ) ) {
			$out['said']['way'] = in_array( $out['said']['code'], self::NO_REPORT, true ) ? __( 'No current state of the staging site is on this site: use Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' ) : null;
		}
		if ( is_array( $out['packages'] ) ) {
			$out['packages']['way'] = self::contents_way( 'ab_mcp_sync_push_packages' );
		}
		foreach ( $out['pieces'] as $i => $piece ) {
			if ( is_array( $piece['refused'] ) ) {
				$out['pieces'][ $i ]['refused']['way'] = self::contents_way( $piece['refused']['code'] );
			}
		}
		return $out;
	}

	/**
	 * The way of the person for a refusal of the plan of a piece about its
	 * contents; null for any other.
	 *
	 * @param string $code The code.
	 * @return string|null
	 */
	private static function contents_way( $code ) {
		if ( 'ab_mcp_sync_objects_changed' === $code ) {
			return __( 'Content on the staging site changed since it was fetched: use Fetch the state from staging on the page AlphaBridge → Staging to fetch it again.', 'alphabridge-mcp' );
		}
		return in_array( $code, self::NO_CONTENTS, true ) ? __( 'The contents of the pieces are not on this site yet, or they are from an earlier fetch: use Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' ) : null;
	}

	/**
	 * The sentence of the code a step of the pickup ended with: its own,
	 * the own one of the fetcher for a fetcher code (H1), else failed. It
	 * stands in the form of the fetching, whose button goes on with it.
	 *
	 * @param string $code The code.
	 * @param int    $http The status beside it (said()).
	 * @return string
	 */
	private static function way_of( $code, $http ) {
		$prefix = 'ab_mcp_sync_pickup_';
		if ( 0 === strpos( $code, $prefix ) ) {
			return self::said( substr( $code, strlen( $prefix ) ), $http, __( 'Continue fetching', 'alphabridge-mcp' ) )->get_error_message();
		}
		return in_array( $code, self::FETCHER_SAID, true ) ? AB_MCP_Sync_Fetcher::refusal( $code, '' )->get_error_message() : self::said( 'failed' )->get_error_message();
	}

	/* ------------------------------------------------------------ words */

	/**
	 * The refusal of a case of the pickup, in this site's words, each with
	 * its way (plan-t5 §3 and the decisions after it).
	 *
	 * @param string      $code   The case.
	 * @param int         $http   The status the server of the staging site answered with (copy_failed).
	 * @param string|null $button The button beside the sentence (copy_failed): null for the one of the card, «Put this state live».
	 * @return WP_Error
	 */
	public static function said( $code, $http = 500, $button = null ) {
		switch ( $code ) {
			case 'no_connection':
				$text = __( 'The staging site did not answer in time, or it sent this site elsewhere: check its address and https on the page AlphaBridge → Staging, then try again.', 'alphabridge-mcp' );
				break;
			case 'not_confirmed':
				$text = __( 'The staging site did not confirm the order: it is busy, cannot reach this site, runs an older version of AlphaBridge, or lost its role, its pair or its key. Wait a minute, then use Continue fetching; if it stays so, check the pair on the page AlphaBridge → Staging of the staging site, update AlphaBridge there, or check its address and https (the staging site must reach this site).', 'alphabridge-mcp' );
				break;
			case 'not_taken':
				$text = __( 'The staging site did not take the confirmed order (the secret did not arrive, the address does not match, or the clocks of both sites differ): try again; if it stays so, check the time of both sites and that the server of the staging site passes on its own request headers.', 'alphabridge-mcp' );
				break;
			case 'copy_failed':
				/* translators: 1: the number of the error of the server, e.g. 500; 2: the button that stands there, «Put this state live» or «Continue fetching», in the language of the site. */
				$text = sprintf( __( 'Your copy answered with an error (HTTP %1$d), so this site could not get your changes. Open the copy. If it shows an error, take back what you changed there last, for example deactivate the plugin you added last, then click %2$s again. If the copy works and this happens again, wait a few minutes and try again.', 'alphabridge-mcp' ), $http, $button ?? __( 'Put this state live', 'alphabridge-mcp' ) );
				break;
			case 'no_permit':
				/* translators: %s: the page AlphaBridge → Staging of the staging site. */
				$text = sprintf( __( 'Fetching is switched off on the staging site: switch it on again on its page AlphaBridge → Staging (%s), then try again.', 'alphabridge-mcp' ), self::staging_page() );
				break;
			case 'permit_account':
				/* translators: %s: the page AlphaBridge → Staging of the staging site. */
				$text = sprintf( __( 'The administrator that fetching works with on the staging site is gone there or no administrator any more: on the staging site under AlphaBridge → Staging (%s), switch fetching off and on again, then try again.', 'alphabridge-mcp' ), self::staging_page() );
				break;
			case 'mode':
				// Only a staging site of an older version refuses so (part K3 of «Einrichtung»).
				$text = __( 'The staging site runs an older version of AlphaBridge, which gives nothing out while its write access is off: update AlphaBridge on the staging site, or switch its write access on, then try again.', 'alphabridge-mcp' );
				break;
			case 'key':
				$text = __( 'Your staging copy is no longer connected. Reconnect it on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'busy':
				$text = __( 'The staging site is already making a package for this site: wait a minute, then try again.', 'alphabridge-mcp' );
				break;
			case 'quota':
				$text = __( 'On the staging site three exports of the administrator fetching works with are open already (also from the AI connection): try again tomorrow, or on the staging site under AlphaBridge → Staging switch fetching off and on again as another administrator.', 'alphabridge-mcp' );
				break;
			case 'quota_site':
				$text = __( 'The staging site keeps as many packages as it may (normally 5, or 512 MiB in all): wait until older packages are removed there, normally a day after they were made, then try again.', 'alphabridge-mcp' );
				break;
			case 'store_none':
				$text = __( 'The staging site could not store its state: it has no folder that visitors cannot read. Open AlphaBridge → Staging on the staging site. It says there what to do. Then try again.', 'alphabridge-mcp' );
				break;
			case 'store_full':
				$text = __( 'The staging site could not store its state: its storage is full or cannot be written. Free some space there, for example by deleting files you no longer need, or give its protected folder (ab-mcp-store) write permission. Then try again.', 'alphabridge-mcp' );
				break;
			case 'unknown':
				$text = __( 'The staging site no longer knows this fetch: begin again with Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'media_too_large':
				$text = __( 'A file on the copy is too large to go live with the click: all sizes of one image together may have 48 MB at most. Put a smaller version of it on the copy, then click Put this state live again.', 'alphabridge-mcp' );
				break;
			case 'media_unread':
				$text = __( 'A file on the staging site cannot be read: check it there, then try again.', 'alphabridge-mcp' );
				break;
			case 'media_withheld':
				$text = __( 'The administrator fetching works with on the staging site may not read these files: on the staging site under AlphaBridge → Staging, switch fetching off and on again as an administrator who may read them, then use Continue fetching.', 'alphabridge-mcp' );
				break;
			case 'import':
				$text = __( 'This site could not take over a package of the staging site: use Continue fetching to try once more; if it stays so, begin again with Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'report':
				$text = __( 'This site could not reckon the state of the staging site from its packages: use Continue fetching to try once more; if it stays so, begin again with Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'gone':
				$text = __( 'The packages fetched so far or their report are no longer on this site: they are removed a day after they arrived, or the pair of the sites changed since. Begin again with Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'store_here':
				$text = __( 'The storage of this site is full or cannot be written. What you can do: free some space, for example by deleting files you no longer need, give the protected folder (ab-mcp-store) write permission, or wait until older packages are removed (normally a day after they arrived). Then use Continue fetching.', 'alphabridge-mcp' );
				break;
			case 'too_much':
				$text = __( 'The copy has more changed files than this site can fetch at once. Nothing more was put live. Install or update the largest plugins and themes on the live site yourself, or upload the largest files there, then click Put this state live again.', 'alphabridge-mcp' );
				break;
			case 'chunks':
				$text = __( 'Part of the package did not arrive from the staging site: try again; if it stays so, check its address and https on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'anchor':
				$text = __( 'This site has not confirmed the key of its staging site: confirm it on the page AlphaBridge → Staging first, then try again.', 'alphabridge-mcp' );
				break;
			case 'run':
				$text = __( 'A takeover is still open on this site: finish or abort it on the page AlphaBridge → Staging, then try again.', 'alphabridge-mcp' );
				break;
			case 'running':
				$text = __( 'A fetch is already running on this site: wait a minute, then use Continue fetching.', 'alphabridge-mcp' );
				break;
			case 'nothing':
				$text = __( 'There is nothing to continue: use Fetch the state from staging on the page AlphaBridge → Staging.', 'alphabridge-mcp' );
				break;
			case 'another':
				$text = __( 'Someone else is fetching the state of the staging site right now: wait here, this page reloads by itself when it is done.', 'alphabridge-mcp' );
				break;
			case 'wordpress':
				$text = __( 'WordPress on the staging site is newer than on this site (or the version of one of them cannot be read), and nothing made with a newer WordPress is taken over onto an older one: update WordPress on this site under Dashboard → Updates (and AlphaBridge on both sites to the same version), then use Fetch the state from staging again.', 'alphabridge-mcp' );
				break;
			case 'pairs':
				$text = __( 'This site could not mark the pages, posts, images and categories that are the same on both sites as one and the same: use Continue fetching to try once more; if it stays so, fetching goes on without it.', 'alphabridge-mcp' );
				break;
			case 'pairs_skipped':
				$text = __( 'The pages, posts, images and categories that are the same on both sites could not be marked as one and the same this time, so fetching went on without it: use Fetch the state from staging again later to try once more.', 'alphabridge-mcp' );
				break;
			default:
				$code = 'failed';
				$text = __( 'The staging site could not make the package: try again; if it stays so, check the page AlphaBridge → Staging on both sites.', 'alphabridge-mcp' );
		}
		return new WP_Error( 'ab_mcp_sync_pickup_' . $code, $text );
	}

	/**
	 * The page AlphaBridge → Staging of the staging site, built from its
	 * stored address.
	 *
	 * @return string
	 */
	private static function staging_page() {
		$partner = AB_MCP_Sync_Anchor::partner();
		return AB_MCP_Guidance::page_of_other_site( is_wp_error( $partner ) ? '' : AB_MCP_Sync_Key::site_form( $partner ), 'staging' );
	}
}
