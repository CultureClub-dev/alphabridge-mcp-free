<?php
/**
 * How a staging copy this site makes of itself gets ready without a click:
 * the workers of its steps prepare and report (AB_MCP_Own_Copy). The way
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
 * and only to a copy that can still report. Codes:
 *  - used: this site took a key from the copy that it does not have, as its
 *    request ended in between; no report counts any more;
 *  - withdrawn: this site waits for another copy or none, or has another pair;
 *  - half: the copy is connected, but missing says what it lacks, and it does
 *    nothing more about it by itself;
 *  - expired: its time was over before it reported; not_ours: the tables or
 *    the folder are not those of this order.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-config.php';
require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Arrive
 */
final class AB_MCP_Own_Copy_Arrive {

	/** So often a step tries the same before the order holds. */
	const TRIES = 5;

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
	 * @param int   $place How far the reading was as this request began; -1 for none.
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
					'url'    => $order['url'],
					'key_id' => $is['key_id'],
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
		if ( ! $is['role'] && ! $is['waits'] && $is['marked'] && '' === $is['key_id'] ) {
			$code = self::hands_over( $ours, $db );
			if ( '' !== $code ) {
				return self::says( $code, $at );
			}
		}
		return self::says( 'waits', $at );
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

	/**
	 * The secret of the preparation of this order goes to the copy.
	 *
	 * @param string             $ours The state that preparation names.
	 * @param AB_MCP_Own_Copy_Db $db   The tables of the copy.
	 * @return string Code.
	 */
	private static function hands_over( $ours, AB_MCP_Own_Copy_Db $db ) {
		$raw = AB_MCP_Sync_Order::row_read( AB_MCP_Sync_Copy::OPTION_SECRET );
		if ( ! is_string( $raw ) ) {
			return 'waits';
		}
		return ( self::read( $raw )['start'] ?? null ) === $ours ? $db->put_secret( AB_MCP_Sync_Copy::OPTION_SECRET, $raw ) : 'withdrawn';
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
