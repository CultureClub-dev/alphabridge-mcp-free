<?php
/**
 * How a staging copy this site makes of itself gets ready without a click:
 * the workers of its steps prepare, report, state and open (AB_MCP_Own_Copy). The way
 * itself is the one every copy goes (AB_MCP_Sync_Copy): this site prepares,
 * the copy reports with the secret of the preparation at the end of one of its
 * requests, is then the staging site of this one, makes itself private and has
 * its write access switched on. This class begins it, and looks whether all of
 * it stands.
 *
 * NO STEP SLEEPS. Where something else has to happen first, the order stops
 * with the code waits, and the next request tries the same step again. Every
 * wait has an end: TRIES, or the time of the order. Each other code is a halt;
 * a person may have it tried once more, and it counts from the beginning.
 *
 * PREPARE. The agreement counts that the person who began gave after that, and
 * that no other preparation has (no_consent). begun says since when a
 * preparation is this order's: one that waits since then is bound to the
 * agreement (unbound: that failed), one that is being read goes on, and where
 * there is neither, it is begun; but not where one was seen already (ran):
 * then a person took it back (withdrawn). AB_MCP_Sync_Copy::prepare() takes up
 * to 20 seconds, so a request calls it once, before anything else. no_start:
 * the state this copy begins from is not noted, as this site has no protected
 * store or its reading gets no further. Then no table of a copy is made, as
 * what somebody changes there could never be told from what changed here.
 * Done, at says start, the name of that state; it stays with the order, and by
 * it the order knows its own preparation.
 *
 * REPORT. Every piece looks first, and only reads: in the tables of the copy,
 * in its folder, and at the pair of this site. Nothing missing (looks()) is the
 * only way to its end; what the copy says of itself is none. key_id is the key
 * this site took from the copy, in at from the moment it has it, so that
 * whoever removes the copy ends exactly this pair. The secret is no row the
 * tables bring along: it goes by itself (AB_MCP_Own_Copy_Db::put_secret()),
 * within the database, and only to a copy that can still report. The copy
 * reports at the end of any of its requests, and behind its guard only this
 * site makes one (calls()): at most one in GAP seconds, which is longer than
 * the copy waits between two tries, and at most TRIES. This site waits a moment
 * for the answer and ends its own request, as on a server with two processes
 * the report of the copy needs one of them. Before the first one it finds out
 * which addresses the copy has (AB_MCP_Own_Copy_Addresses); the secret goes
 * after that, so that no answer to it waits for a report. Codes:
 *  - used: this site took a key from the copy that it does not have, as its
 *    request ended in between; no report counts any more;
 *  - withdrawn: this site waits for another copy or none, or has another pair;
 *  - half: the copy is connected, but missing says what it lacks, and it does
 *    nothing more about it by itself;
 *  - no_knock: each time the guard did not take the key of this site;
 *    no_answer: whatever else came, the copy did not report;
 *  - expired: its time was over before it reported; not_ours: the tables or
 *    the folder are not those of this order.
 *
 * STATE. What the copy got only the copy knows, and as long as the guard stands
 * nobody can change it. So this site fetches its state once before the guard
 * goes (AB_MCP_Sync_Pickup::arrival()), and notes it as where the copy began:
 * a copy nobody changed yet has nothing to take over, whatever this site
 * changed while it was made. A request calls it once, before anything else, as
 * it takes up to 20 seconds. Its end is every pair; less would let a later
 * fetching begin with a copy somebody changed. again counts, over every new
 * beginning, the requests that got no answer, had to begin anew or ended in
 * the middle (try); after TRIES of them the order holds (no_state), and the
 * copy stays shut. Where somebody else fetches, it waits and does not count;
 * nor does a package that did not come, or was not asked for, as this request
 * had too little time left.
 *
 * OPEN. As long as the guard stands, this site asks with its key, and the copy
 * answers as it will answer a visitor without the guard: with the page of the
 * preview protection, and with its refusal of the REST API, where the plugins
 * load and where WordPress loads none. Only after all three the guard goes. So
 * wherever a request ends, before that the guard keeps everybody out and after
 * it the protection does, and nothing has to be put back. Then a visitor is
 * asked for, as a server may keep the old file for a while. Each answer has the
 * sign of this order, as one of an earlier copy at this address proves nothing.
 * guard: one of the four did not come in TRIES requests. The pair is asked for
 * each time, also where the guard is gone already (withdrawn).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-addresses.php';
require_once __DIR__ . '/class-own-copy-config.php';
require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * What fetches from a copy behind its guard: the fetcher of this site with the
 * key of the guard. That one asks no other address than the one of the copy
 * (AB_MCP_Sync_Fetcher::get()), so the key goes nowhere else.
 */
final class AB_MCP_Own_Copy_Fetcher {

	/** Seconds the copy may read for one package (AB_MCP_Sync_Export): with less left, this request asks for no further one, as the copy would go on with it for nobody. */
	const LEAST = 20;

	/** @var string The key of the guard. */
	private $key;

	/** @var float When this request ends at the latest (microtime( true )): no answer is waited for longer. */
	private $ends;

	/** @var bool Whether it asked already. */
	private $asked = false;

	/** @var bool Whether the last it was asked for was a package, and not the first thing: that had only the time the others left. */
	private $later = false;

	/**
	 * @param array $order Order.
	 * @param float $ends  When this request ends at the latest.
	 */
	public function __construct( array $order, $ends ) {
		$this->key  = AB_MCP_Own_Copy_Config::key( $order );
		$this->ends = (float) $ends;
	}

	/**
	 * Whether the last package had less time than the next request gives it,
	 * which asks for it first: that none came says nothing yet.
	 *
	 * @return bool
	 */
	public function was_later() {
		return $this->later;
	}

	/**
	 * @param string $url  Address.
	 * @param array  $args As AB_MCP_Sync_Fetcher::get().
	 * @return array|WP_Error
	 */
	public function get( $url, array $args = array() ) {
		$args['headers'] = array( AB_MCP_Own_Copy_Config::HEADER => $this->key ) + (array) ( $args['headers'] ?? array() );
		$left            = $this->ends - microtime( true );
		$args['timeout'] = min( (float) ( $args['timeout'] ?? AB_MCP_Sync_Pickup::TIMEOUT ), max( 1.0, $left ) );
		$this->later     = $this->asked && false !== strpos( (string) $url, AB_MCP_Sync_Order::ROUTE . '&order=' );
		$this->asked     = true;
		if ( $this->later && $left < self::LEAST ) {
			return new WP_Error( 'http_request_failed' );
		}
		return ( new AB_MCP_Sync_Fetcher() )->get( $url, $args );
	}
}

/**
 * Class AB_MCP_Own_Copy_Arrive
 */
final class AB_MCP_Own_Copy_Arrive {

	/** So often a step tries the same before the order holds. */
	const TRIES = 5;

	/** Seconds a request of state takes with what it waits for: many servers end one after 30. */
	const REQUEST = 28;

	/** Seconds between two requests that have the copy report: a little more than those between two tries of the copy (AB_MCP_Sync_Copy::TRY_GAP), so none comes too early for it. */
	const GAP = 75;

	/** Seconds this site waits for the answer of the first one, and of a later one: some servers end a request nobody waits for. */
	const FIRST = 1;
	const LATER = 8;

	/* ---------------------------------------------------------- prepare */

	/**
	 * The worker of prepare.
	 *
	 * @param array $order Order.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function prepare( array $order ) {
		// Here and not above: it loads the classes of the takeover with it.
		require_once dirname( __DIR__ ) . '/sync/class-sync-start.php';
		$at    = $order['at'];
		$begun = $at['begun'] ?? 0;
		$found = self::prepared( $order, $begun );
		if ( null === $found ) {
			return self::prepares_again( $at, -1 );
		}
		list( $until, $start, $row ) = $found;
		$given = AB_MCP_Site_Mode::copy_consent();
		if ( null === $given || (int) $given['user_id'] !== $order['user_id'] || (int) $given['time'] < $order['began'] || ! in_array( (int) $given['until'], array( 0, $until ), true ) ) {
			return self::says( 'no_consent' );
		}
		if ( 0 === $begun ) {
			return self::says( 'waits', array( 'begun' => time() ) );
		}
		if ( 0 !== $until ) {
			if ( '' === $start ) {
				// Not under the lock, or not gone: once more.
				return true === AB_MCP_Staging::locked( array( 'AB_MCP_Sync_Copy', 'withdraw' ) ) ? self::says( 'no_start' ) : self::prepares_again( $at, -1 );
			}
			if ( $until !== (int) $given['until'] && ! AB_MCP_Site_Mode::bind_copy_consent( $given, $until ) ) {
				return self::says( 'unbound', $at );
			}
			return array( 'done' => true ) + self::says( '', array( 'start' => $start ) );
		}
		if ( null === $row && isset( $at['ran'] ) ) {
			return self::says( 'withdrawn', $at );
		}
		AB_MCP_Sync_Copy::prepare( $order['user_id'], null === $row );
		$now = self::prepared( $order, $begun );
		// Where nobody names it, a request that died holds the lock of the reading still.
		if ( null !== $now && ( 0 !== $now[0] || null !== $now[2] ) ) {
			$at['ran'] = true;
		}
		$row = $now[2] ?? $row;
		return null !== $now && 0 !== $now[0] ? self::says( '', $at ) : self::prepares_again( $at, null === $row ? -1 : AB_MCP_Sync_Start::at( $row ) );
	}

	/**
	 * The preparation of this order: one that began since $begun.
	 *
	 * @param array $order Order.
	 * @param int   $begun Since when one is this order's, 0 for none yet.
	 * @return array{0:int,1:string,2:array|null}|null The end of the one that
	 *         waits (0 for none) and the state it names, and the row of the
	 *         one that is being read; null where that does not read.
	 */
	private static function prepared( array $order, $begun ) {
		$start = AB_MCP_Sync_Copy::waiting_start();
		$is    = AB_MCP_Sync_Copy::state();
		if ( null === $start || 'unread' === $is['state'] ) {
			return null;
		}
		$row = AB_MCP_Sync_Start::taking( $order['user_id'], AB_MCP_Sync_Copy::own() );
		return array(
			0 !== $begun && 'waiting' === $is['state'] && $is['until'] - AB_MCP_Sync_Copy::TTL >= $begun ? $is['until'] : 0,
			$start,
			0 !== $begun && null !== $row && $row['at'] >= $begun ? $row : null,
		);
	}

	/**
	 * The preparation is not there yet. It ends where it gets no further in
	 * TRIES requests, and not before the lock of one that died has run out.
	 *
	 * @param array $at    Where the order stands.
	 * @param int   $place How far the reading is now; -1 for none.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function prepares_again( array $at, $place ) {
		if ( ( $at['place'] ?? null ) !== $place ) {
			$at = array(
				'place' => $place,
				'since' => time(),
				'tries' => 0,
			) + $at;
		}
		++$at['tries'];
		return $at['tries'] > self::TRIES && time() - $at['since'] > AB_MCP_Sync_Start::LOCK_TTL ? self::says( 'no_start' ) : self::says( 'waits', $at );
	}

	/* ----------------------------------------------------------- report */

	/**
	 * The worker of report.
	 *
	 * @param array $order Order.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function report( array $order ) {
		// Here and not above: it loads the classes of the takeover with it.
		require_once dirname( __DIR__ ) . '/sync/class-sync-start.php';
		$at   = array_diff_key( $order['at'], array( 'missing' => true ) );
		$ours = (string) ( $at['start'] ?? '' );
		$db   = new AB_MCP_Own_Copy_Db( $order );
		$owns = $db->owns();
		if ( false === $owns || ! ( new AB_MCP_Own_Copy_Dir( $order ) )->owns() ) {
			return self::says( 'not_ours', $at );
		}
		// Before the pair: a report that comes in between takes the secret away as it brings the key.
		$start = AB_MCP_Sync_Copy::waiting_start();
		$is    = null === $owns ? null : self::looks( $order, $db );
		if ( null === $is || null === $start ) {
			return self::says( 'waits', $at );
		}
		if ( '' !== $is['key_id'] ) {
			$at['key_id'] = $is['key_id'];
		}
		if ( array() === $is['missing'] ) {
			return array( 'done' => true ) + self::says(
				'',
				array(
					'url'       => $order['url'],
					'key_id'    => $is['key_id'],
					'addresses' => $at['addresses'] ?? '',
				)
			);
		}
		if ( '' !== $is['word'] ) {
			return self::says( $is['word'], $at );
		}
		if ( '' === $is['key_id'] && ( $is['role'] || '' === $ours || $start !== $ours ) ) {
			return self::says( 'withdrawn', $at );
		}
		if ( $is['role'] && ! $is['waits'] ) {
			return self::says( 'half', array( 'missing' => $is['missing'] ) + $at );
		}
		$calls = (int) ( $at['calls'] ?? 0 );
		if ( $calls > 0 && time() - $at['called'] < self::GAP ) {
			return self::says( 'waits', $at );
		}
		if ( $calls >= self::TRIES ) {
			$code = $at['shut'] >= self::TRIES ? 'no_knock' : 'no_answer';
			$at   = array_diff_key( $at, array_flip( array( 'calls', 'called', 'shut' ) ) );
			return $is['role'] ? self::says( 'half', array( 'missing' => $is['missing'] ) + $at ) : self::says( $code, $at );
		}
		if ( ! isset( $at['addresses'] ) ) {
			$said = AB_MCP_Own_Copy_Addresses::run( $order );
			return self::says( $said['code'], $said['at'] + $at );
		}
		if ( ! $is['role'] && ! $is['waits'] && $is['marked'] && '' === $is['key_id'] ) {
			$code = $db->put_secret( AB_MCP_Sync_Copy::OPTION_SECRET, $ours );
			if ( '' !== $code ) {
				return self::says( $code, $at );
			}
		}
		return self::says( 'waits', self::calls( $order, $calls ) + $at );
	}

	/**
	 * A request to the copy, at the end of which it reports, or does what is
	 * left. It gives no page: there the copy has a route of its live site only.
	 *
	 * @param array $order Order.
	 * @param int   $calls How many came before.
	 * @return array{calls:int,called:int,shut:int} What of at is new; shut: how
	 *                                              often the guard took no key.
	 */
	private static function calls( array $order, $calls ) {
		$said = AB_MCP_Own_Copy_Addresses::ask( $order, '/index.php?rest_route=/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Copy::ROUTE, 0 === $calls ? self::FIRST : self::LATER );
		$shut = 503 === (int) wp_remote_retrieve_response_code( $said ) && AB_MCP_Own_Copy_Config::CLOSED === wp_remote_retrieve_header( $said, AB_MCP_Own_Copy_Config::HEADER );
		return array(
			'calls'  => $calls + 1,
			'called' => time(),
			'shut'   => (int) ( $order['at']['shut'] ?? 0 ) + (int) $shut,
		);
	}

	/**
	 * What stands of the copy and of its pair, read past every cache. Of the
	 * key of the copy only its id, as this site has it.
	 *
	 * @param array              $order Order.
	 * @param AB_MCP_Own_Copy_Db $db    Its tables.
	 * @return array{role:bool,marked:bool,word:string,waits:bool,key_id:string,missing:string[]}|null
	 *         role: the copy is a staging site; marked: it knows itself as a
	 *         copy, and word how that ended; waits: it has the secret still;
	 *         key_id: the key this site took from it, '' for none; missing:
	 *         what it lacks. Null where something does not read.
	 */
	private static function looks( array $order, AB_MCP_Own_Copy_Db $db ) {
		$rows = array();
		foreach ( array( AB_MCP_Sync_Copy::OPTION_SECRET, AB_MCP_Sync_Copy::OPTION_MARK, AB_MCP_Settings::OPT_OPTIONS, 'blog_public' ) as $name ) {
			$rows[ $name ] = $db->option( $name );
		}
		$own   = AB_MCP_Staging::normalize_url( AB_MCP_Sync_Copy::own() );
		$state = AB_MCP_Sync_Copy::state();
		$stand = AB_MCP_Sync_Anchor::stand();
		if ( in_array( false, $rows, true ) || '' === $own || 'unread' === $state['state'] || false === $stand ) {
			return null;
		}
		$set     = self::read( $rows[ AB_MCP_Settings::OPT_OPTIONS ] );
		$mark    = self::read( $rows[ AB_MCP_Sync_Copy::OPTION_MARK ] );
		$role    = AB_MCP_Staging::ROLE_STAGING === ( $set[ AB_MCP_Staging::KEY ]['role']['value'] ?? null );
		$pair    = $set[ AB_MCP_Staging::KEY ]['pair'] ?? array();
		$private = $set[ AB_MCP_Preview_Protection::KEY ] ?? null;
		// The receipt of this preparation, as the one before went with it: a pair of an earlier copy at the same address is none.
		$took = 'connected' === $state['state'] && AB_MCP_Staging::normalize_url( $order['url'] ) === AB_MCP_Staging::normalize_url( $state['address'] );
		$key  = $took ? AB_MCP_Sync_Anchor::active( $stand ) : null;
		$has  = array(
			'live'    => null !== $key,
			'role'    => $role && ( $pair['partner_url'] ?? null ) === $own && AB_MCP_Staging::ROLE_PRODUCTION === ( $pair['partner_role'] ?? null ) && AB_MCP_Staging::SOURCE_COPY === ( $pair['source'] ?? null ),
			'private' => AB_MCP_Settings::preview_stored_on( $private ) && AB_MCP_Preview_Protection::LOCKED === $private['hash'],
			'loader'  => self::has_loader( $order ),
			'search'  => '0' === $rows['blog_public'],
			'write'   => AB_MCP_Site_Mode::FULL === ( $set[ AB_MCP_Site_Mode::KEY ] ?? null ),
			'secret'  => null === $rows[ AB_MCP_Sync_Copy::OPTION_SECRET ],
		);
		return array(
			'role'    => $role,
			'marked'  => isset( $mark['origin'] ),
			'word'    => in_array( $mark['word'] ?? null, array( 'used', 'expired' ), true ) ? $mark['word'] : '',
			'waits'   => ! $has['secret'],
			'key_id'  => null === $key ? '' : (string) $key['key_id'],
			'missing' => array_keys( array_diff( $has, array( true ) ) ),
		);
	}

	/**
	 * Whether the file is there that keeps visitors out where WordPress loads
	 * no plugin: as this site would write it, or, where its plugin lies outside
	 * the plugins and the file names another folder, of this version.
	 *
	 * @param array $order Order.
	 * @return bool
	 */
	private static function has_loader( array $order ) {
		$its  = AB_MCP_Own_Copy_Config::below( WPMU_PLUGIN_DIR );
		$text = null === $its ? false : @file_get_contents( ABSPATH . $order['name'] . '/' . $its . '/' . AB_MCP_Preview_Protection::LOADER_FILE ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the copy; none is an answer.
		$ours = AB_MCP_Preview_Protection::loader_source();
		if ( $text === $ours || false === $text ) {
			return $text === $ours;
		}
		return 0 !== strpos( wp_normalize_path( AB_MCP_DIR ), wp_normalize_path( WP_PLUGIN_DIR ) . '/' )
			&& 1 === preg_match( '#^// ab-mcp-preview-loader .+$#m', $ours, $line )
			&& in_array( $line[0], explode( "\n", $text ), true );
	}

	/* ------------------------------------------------------------ state */

	/**
	 * The worker of state. Its first piece in a request notes that this one
	 * tries (try: by the end of its time, which no other has), the second one
	 * asks the copy and takes the note away. So one that is still there is of
	 * a request that ended in the middle, and counts.
	 *
	 * @param array $order Order.
	 * @param float $until As every worker gets it.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function state( array $order, $until ) {
		$at = $order['at'];
		if ( true !== AB_MCP_Own_Copy_Config::is_shut( $order ) ) {
			return self::says( 'not_ours', $at );
		}
		$is = self::is_partner( $order );
		if ( true !== $is ) {
			return self::says( null === $is ? 'waits' : 'withdrawn', $at );
		}
		if ( ! isset( $at['again'] ) ) {
			return self::says( 'waits', array( 'again' => 0 ) + $at );
		}
		$try          = sprintf( '%.6F', $until );
		$noted        = $try === ( $at['try'] ?? '' );
		$at['again'] += ! $noted && isset( $at['try'] ) ? 1 : 0;
		unset( $at['try'] );
		// With hardly any time left this request would end between its two pieces, and count as one that did in the middle.
		if ( $at['again'] < self::TRIES && ! $noted && $until - microtime( true ) > 1 ) {
			return self::says( '', array( 'try' => $try ) + $at );
		}
		if ( $at['again'] < self::TRIES ) {
			$fetcher = new AB_MCP_Own_Copy_Fetcher( $order, microtime( true ) + self::REQUEST );
			$said    = AB_MCP_Sync_Pickup::arrival( $fetcher );
			if ( $said['done'] ) {
				return array( 'done' => true ) + self::says( '' );
			}
			$at['again'] += $said['anew'] || ( $said['failed'] && ! $fetcher->was_later() ) ? 1 : 0;
		}
		return $at['again'] < self::TRIES ? self::says( 'waits', $at ) : self::says( 'no_state', array_diff_key( $at, array( 'again' => true ) ) );
	}

	/* ------------------------------------------------------------- open */

	/**
	 * The worker of open.
	 *
	 * @param array $order Order.
	 * @return array{done:bool,at:array,code:string}
	 */
	public static function open( array $order ) {
		// Here and not above: it loads the classes of the takeover with it.
		require_once dirname( __DIR__ ) . '/sync/class-sync-start.php';
		$at   = $order['at'];
		$shut = AB_MCP_Own_Copy_Config::is_shut( $order );
		if ( null === $shut ) {
			return self::says( 'not_ours', $at );
		}
		$is = self::is_partner( $order );
		if ( true !== $is ) {
			return self::says( null === $is ? 'waits' : 'withdrawn', $at );
		}
		if ( $shut ) {
			if ( ! self::shows_the_door( $order, true ) || ! self::refuses_rest( $order, '/index.php' ) || ! self::refuses_rest( $order, '/wp-activate.php' ) ) {
				return self::opens_again( $at );
			}
			$code = AB_MCP_Own_Copy_Config::open( $order );
			if ( '' !== $code ) {
				return self::says( $code, $at );
			}
			// What did not come before is no try of what comes now.
			unset( $at['tries'] );
		}
		return self::shows_the_door( $order, false ) ? array( 'done' => true ) + self::says( '' ) : self::opens_again( $at );
	}

	/**
	 * Whether the front page of the copy is the page of the preview protection.
	 *
	 * @param array $order Order.
	 * @param bool  $key   Whether this site comes with its key, or as a visitor.
	 * @return bool
	 */
	private static function shows_the_door( array $order, $key ) {
		return AB_MCP_Preview_Protection::MARK === wp_remote_retrieve_header( self::refused( $order, '/index.php', $key ), AB_MCP_Preview_Protection::MARK_HEADER );
	}

	/**
	 * Whether the copy refuses the REST API: in exactly the words of the
	 * preview protection, as an error of the server proves nothing.
	 *
	 * @param array  $order  Order.
	 * @param string $script /index.php, or /wp-activate.php, where WordPress
	 *                       loads only what lies in the mu-plugins.
	 * @return bool
	 */
	private static function refuses_rest( array $order, $script ) {
		$says = json_decode( (string) wp_remote_retrieve_body( self::refused( $order, $script . '?rest_route=/wp/v2/posts', true ) ), true );
		return is_array( $says ) && 'ab_mcp_preview_protected' === ( $says['code'] ?? null );
	}

	/**
	 * What this copy, and no other one, answers with 401.
	 *
	 * @param array  $order Order.
	 * @param string $path  What stands behind its address.
	 * @param bool   $key   As shows_the_door().
	 * @return array Empty for any other answer.
	 */
	private static function refused( array $order, $path, $key ) {
		$said = AB_MCP_Own_Copy_Addresses::ask( $order, $path, AB_MCP_Own_Copy_Addresses::TIMEOUT, $key );
		return 401 === (int) wp_remote_retrieve_response_code( $said ) && AB_MCP_Own_Copy_Config::sign( $order ) === wp_remote_retrieve_header( $said, AB_MCP_Own_Copy_Config::SIGN ) ? $said : array();
	}

	/**
	 * One of the answers did not come.
	 *
	 * @param array $at Where the order stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function opens_again( array $at ) {
		$tries = (int) ( $at['tries'] ?? 0 ) + 1;
		return $tries < self::TRIES ? self::says( 'waits', array( 'tries' => $tries ) + $at ) : self::says( 'guard', array_diff_key( $at, array( 'tries' => 0 ) ) );
	}

	/* ---------------------------------------------------------- the pair */

	/**
	 * Whether the staging site of this site is, now, the copy of this order:
	 * its address, and the key it reported with.
	 *
	 * @param array $order Order.
	 * @return bool|null Null where the pair does not read.
	 */
	public static function is_partner( array $order ) {
		$key   = (string) ( $order['figures']['report']['key_id'] ?? $order['at']['key_id'] ?? '' );
		$stand = AB_MCP_Sync_Anchor::stand();
		if ( false === $stand ) {
			return null;
		}
		$active = AB_MCP_Sync_Anchor::active( $stand );
		return '' !== $key && null !== $active && AB_MCP_Staging::normalize_url( $order['url'] ) === $stand['partner'] && hash_equals( $key, (string) $active['key_id'] );
	}

	/* ---------------------------------------------------------- helpers */

	/**
	 * @param string|null $raw A row that holds an array.
	 * @return array Empty for anything else; no class is made.
	 */
	private static function read( $raw ) {
		$value = null === $raw ? null : @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a row that does not read says nothing.
		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param string $code Code.
	 * @param array  $at   Where it stands.
	 * @return array{done:bool,at:array,code:string}
	 */
	private static function says( $code, array $at = array() ) {
		return array(
			'done' => false,
			'at'   => $at,
			'code' => $code,
		);
	}
}
