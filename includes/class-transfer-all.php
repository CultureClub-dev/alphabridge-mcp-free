<?php
/**
 * «Take over all» on the page «Staging» («alles übernehmen»; Thomas
 * 16.12.2026 16:35:38, point 4; Variante 0 with W-R (b), decisions of the
 * steering 03:57:37 and 04:23:34): one button above the list takes over,
 * piece by piece with the plan and the writers of the button of its row,
 * what is new on staging or changed only there. A row that differs on both
 * sites never goes with it: it keeps its own button and waits, and the
 * block above the list says how many wait, why, and the way.
 *
 * One place decides what goes (goes_along()); choose() asks it for every
 * piece of the first page and counts every other row under exactly one
 * reason.
 *
 * The click begins a chain (take(), part A2b): its entry keeps what the
 * page showed, and each POST of the person takes one step of it under the
 * lock of the chains, one piece over AB_MCP_Transfer::take_over() with its
 * state as shown, or on with its open run; the page sends the next POST by
 * itself while the chain moved in the last ten minutes. «Take all back»
 * comes with A3.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Transfer_All
 */
final class AB_MCP_Transfer_All {

	/**
	 * The reasons a row of the first page waits, each with its number, its
	 * sentence and its way (N5 (3) and M4 of the order): single, a row
	 * changed on both sites with its own button; chosen_later, such a row
	 * past the first AB_MCP_Transfer::CHOSEN, whose contents fetching does
	 * not bring yet; unpaired_later, rows on both sites past the first
	 * AB_MCP_Transfer::PIECES; later, pieces past the first page; next, a
	 * piece that brings something new an earlier piece brings as well (its
	 * plan refuses it after that piece, Messung (c)), so it comes with the
	 * next fetching; locked, a row without a button and without a result.
	 */
	const WAITS = array( 'single', 'chosen_later', 'unpaired_later', 'later', 'next', 'locked' );

	/**
	 * The option of the chains, the newest first, at most CHAINS, not
	 * autoloaded: each the choice of its click (report_id, goes, counts,
	 * waits, run, print) with the person (user), begun, moved (its last
	 * step) and held (the sentence of a refusal that ended it, '' for
	 * none); each piece of goes with its run (0 before it began), is ('',
	 * done, closed, arrived, waits) and for one that waits the code and the
	 * sentence of its refusal.
	 */
	const OPTION = 'ab_mcp_transfer_all';

	/**
	 * How many chains the option keeps.
	 */
	const CHAINS = 5;

	/**
	 * The lock of the chains (AB_MCP_Sync_Order::lock()) and its seconds,
	 * those of the lock of the fetching (AB_MCP_Sync_Pickup::LOCK_TTL),
	 * longer than any request: one step of a chain at a time.
	 */
	const LOCK = 'ab_mcp_transfer_all_lock';

	/**
	 * Seconds of LOCK.
	 */
	const LOCK_TTL = 300;

	/**
	 * Seconds after its last step that a chain counts as ended (M2), the ten
	 * minutes of the mark of the page (AB_MCP_Transfer_View::AUTO_FRESH).
	 */
	const FRESH = 600;

	/**
	 * Refusals of a takeover that do not concern its piece: they end the
	 * chain without counting the piece (M1).
	 */
	const NOT_THE_PIECE = array( 'ab_mcp_sync_run_open', 'ab_mcp_sync_run_busy', 'ab_mcp_sync_order_lock', 'ab_mcp_sync_pickup_lock' );

	/**
	 * Whether a row goes with «Take over all» (Variante 0, the one place
	 * that decides it): a piece of the list «Changed on staging», new there
	 * (create) or changed only there (take_over: its pair active, the live
	 * version as at the last takeover by the hash of the pair), its verdict
	 * goes, with the state of its form and without a result. A row changed
	 * on both sites (a conflict of an active pair, an unclear pair) never
	 * goes, whatever its dates: it has no action of TAKEABLE.
	 *
	 * @param array $row A piece as AB_MCP_Transfer::piece_shown() gives it, or a row of the block on both sites.
	 * @return bool
	 */
	public static function goes_along( array $row ) {
		return in_array( $row['action'] ?? null, AB_MCP_Transfer::TAKEABLE, true )
			&& 'goes' === ( $row['verdict'] ?? null )
			&& is_string( $row['form'] ?? null )
			&& 1 === preg_match( '/^[0-9a-f]{64}\z/', $row['form'] )
			&& null === ( $row['result'] ?? null );
	}

	/**
	 * What «Take over all» takes and what waits, read from the entrance of
	 * the first page (AB_MCP_Transfer::entrance(), the same reading for the
	 * page and for the click). goes, the pieces goes_along() takes, each
	 * with its entry and the state of its form, in the order the chain
	 * takes them: a piece another one brings along comes after it (it then
	 * arrives with it); a piece that brings something new a piece before it
	 * brings as well waits (next, M4). counts: goes; public, those published
	 * on staging; replaces, those that replace a version on the live site
	 * (take_over); files, those whose image file there is replaced; sizes,
	 * those where only sizes of it are replaced or old sizes go into the
	 * backup. waits: every other row of the first page under exactly one of
	 * WAITS. print, the SHA-256 over the report, goes, counts, waits and the
	 * newest run of the site, which the form of the click carries. Null
	 * without a done report, on a later page, or where a part of the report
	 * does not read. Reads only.
	 *
	 * @param array|null $entrance AB_MCP_Transfer::entrance().
	 * @param int        $latest   The newest run of the site (latest()).
	 * @return array|null report_id, goes, counts, waits, run, print.
	 */
	public static function choose( $entrance, $latest = 0 ) {
		if ( ! is_array( $entrance ) || ! is_array( $entrance['report'] ?? null ) || empty( $entrance['report']['done'] ) || (int) ( $entrance['after'] ?? 0 ) > 0 || ! is_array( $entrance['unpaired'] ?? null ) ) {
			return null;
		}
		$pieces = array_values( (array) ( $entrance['pieces'] ?? array() ) );
		$both   = $entrance['unpaired'];
		$waits  = array_fill_keys( self::WAITS, 0 );
		$counts = array_fill_keys( array( 'goes', 'public', 'replaces', 'files', 'sizes' ), 0 );
		$takes  = array();
		foreach ( $pieces as $piece ) {
			if ( self::goes_along( $piece ) ) {
				$takes[] = $piece;
			} elseif ( null === ( $piece['result'] ?? null ) ) {
				++$waits['locked'];
			}
		}
		$goes = array();
		$seen = array();
		foreach ( self::in_order( $takes ) as $piece ) {
			$with = self::keys( (array) ( $piece['with'] ?? array() ) );
			if ( array() !== array_intersect_key( $with, $seen ) ) {
				++$waits['next'];
				continue;
			}
			$seen  += $with + array( self::key( $piece ) => true );
			$goes[] = array(
				'n'     => (int) $piece['n'],
				'state' => (string) $piece['form'],
			);
			$plan = is_array( $piece['plan'] ?? null ) ? $piece['plan'] : array();
			++$counts['goes'];
			$counts['public']   += 'publish' === ( $piece['status'] ?? null ) ? 1 : 0;
			$counts['replaces'] += 'take_over' === $piece['action'] ? 1 : 0;
			$counts['files']    += empty( $plan['replaces'] ) ? 0 : 1;
			$counts['sizes']    += empty( $plan['replaces'] ) && ( ! empty( $plan['sizes'] ) || ! empty( $plan['retires'] ) ) ? 1 : 0;
		}
		$rows = array_values( (array) ( $both['rows'] ?? array() ) );
		foreach ( $rows as $row ) {
			$decide = is_array( $row['decide'] ?? null ) ? $row['decide'] : array();
			$way    = (string) ( $decide['way'] ?? '' );
			if ( 'form' === $way ) {
				++$waits['single'];
			} elseif ( 'refused' === $way && ! empty( $decide['later'] ) ) {
				++$waits['chosen_later'];
			} elseif ( ! in_array( $way, array( 'run', 'result' ), true ) ) {
				++$waits['locked'];
			}
		}
		$waits['unpaired_later'] = max( 0, (int) ( $both['count'] ?? 0 ) - count( $rows ) );
		$waits['later']          = max( 0, (int) ( $both['pieces'] ?? 0 ) - count( $pieces ) );
		$out                     = array(
			'report_id' => (string) $entrance['report']['report_id'],
			'goes'      => $goes,
			'counts'    => $counts,
			'waits'     => $waits,
			'run'       => (int) $latest,
		);
		$out['print']            = self::print_of( $out );
		return $out;
	}

	/**
	 * The print of a choice (choose()): SHA-256 over its report, the
	 * ordered goes, every number and the newest run of the site, so that a
	 * click on a page that showed another choice or another number writes
	 * nothing.
	 *
	 * @param array $chosen report_id, goes, counts, waits, run.
	 * @return string 64 hex characters.
	 */
	public static function print_of( array $chosen ) {
		return hash(
			'sha256',
			(string) wp_json_encode(
				array(
					'report' => (string) $chosen['report_id'],
					'goes'   => array_map( static fn( array $one ): array => array( (int) $one['n'], (string) $one['state'] ), (array) $chosen['goes'] ),
					'counts' => array_map( 'intval', (array) $chosen['counts'] ),
					'waits'  => array_map( 'intval', (array) $chosen['waits'] ),
					'run'    => (int) $chosen['run'],
				)
			)
		);
	}

	/**
	 * The newest run of the site (0 for none), as the form of a decision
	 * binds it (AB_MCP_Sync_Push::chosen_form()): a run since the page was
	 * loaded changes the print. Reads only.
	 *
	 * @return int
	 */
	public static function latest() {
		$runs = AB_MCP_Sync_Run::page( 0, 1 );
		return is_array( $runs ) && isset( $runs['runs'][0]['run_id'] ) ? (int) $runs['runs'][0]['run_id'] : 0;
	}

	/* ---------------------------------------------------- the chain (A2b) */

	/**
	 * One step of «Take over all» (step 6 of the order with (ii), M1, M2,
	 * N4 and N5 (2)), only with $confirmed true (the nonce of the form
	 * checked and do=go), under the lock of the chains for the whole step;
	 * without it nothing is read or written and the answer says so.
	 *
	 * The first click (no chain of the person with this print and report)
	 * reads the entrance anew (AB_MCP_Transfer::entrance(), the reading of
	 * the page) and begins the chain only where its print is the one the
	 * page showed, and while no other chain is open; its entry is kept
	 * before the first piece begins. Every POST then takes the next piece
	 * of the entry with the state the page showed, or goes on with its open
	 * run; the print is computed over the entry, never over what fetching
	 * shows now, so what was written stays and a piece that changed since
	 * waits with the sentence of its refusal. A run begun stands in the
	 * entry also where going on with it was refused (M1); a refusal that
	 * does not concern the piece, a run that closed otherwise than done or
	 * that stays open after a refusal ends the chain. A piece another one
	 * of the chain wrote along arrives with it and begins nothing.
	 *
	 * @param string $report_id The report the page showed.
	 * @param string $state     The print the form carried.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @return string|WP_Error The answer of the step: the sentence of its takeover, or where it stands.
	 */
	public static function take( $report_id, $state, $confirmed ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_transfer_all_unconfirmed', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
		}
		$lock = AB_MCP_Sync_Order::lock( self::LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return new WP_Error( 'ab_mcp_transfer_all_busy', __( 'Nothing was written here: taking over all is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', 'alphabridge-mcp' ) );
		}
		try {
			return self::step( (string) $report_id, (string) $state );
		} finally {
			AB_MCP_Sync_Order::unlock( self::LOCK, $lock );
		}
	}

	/**
	 * The step of take(), the lock held.
	 *
	 * @param string $report_id The report the page showed.
	 * @param string $state     The print the form carried.
	 * @return string|WP_Error
	 */
	private static function step( $report_id, $state ) {
		$chains = self::chains();
		$me     = (int) get_current_user_id();
		$at     = null;
		foreach ( $chains as $i => $one ) {
			if ( null === $at && $me === (int) $one['user'] && $report_id === (string) $one['report_id'] && hash_equals( (string) $one['print'], $state ) ) {
				$at = $i;
			}
		}
		if ( null === $at ) {
			foreach ( $chains as $one ) {
				$one = self::settle( $one );
				if ( self::open( $one ) ) {
					/* translators: %s: date and time (UTC). */
					return new WP_Error( 'ab_mcp_transfer_all_other', sprintf( __( 'Nothing was taken over: another Take over all goes on on this site, at the latest until %s UTC. Wait until it is done, then load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ), gmdate( 'Y-m-d H:i', (int) $one['moved'] + self::FRESH ) ) );
				}
			}
			$chosen = self::chosen_now();
			if ( ! is_array( $chosen ) || $report_id !== (string) $chosen['report_id'] || ! hash_equals( (string) $chosen['print'], $state ) || array() === $chosen['goes'] ) {
				return self::changed();
			}
			$now   = time();
			$chain = $chosen + array(
				'user'  => $me,
				'begun' => $now,
				'moved' => $now,
				'held'  => '',
			);
			foreach ( $chain['goes'] as $k => $one ) {
				$chain['goes'][ $k ] = $one + array(
					'run'  => 0,
					'is'   => '',
					'code' => '',
					'said' => '',
				);
			}
			array_unshift( $chains, $chain );
			$chains = array_slice( $chains, 0, self::CHAINS );
			$at     = 0;
			// The entry stands before the first piece begins ((ii)).
			self::save( $chains );
		}
		$chain = self::settle( $chains[ $at ], true );
		if ( ! hash_equals( self::print_of( $chain ), $state ) ) {
			return self::changed();
		}
		$answer = null;
		if ( self::open( $chain ) ) {
			list( $chain, $answer ) = self::one( $chain );
		}
		$chains[ $at ] = $chain;
		self::save( $chains );
		if ( null !== $answer ) {
			return $answer;
		}
		$shown = self::status( $chain, $me );
		/* translators: 1: pieces taken over, 2: pieces of the click. */
		return sprintf( __( 'Taken over: %1$d of %2$d.', 'alphabridge-mcp' ), $shown['done'], $shown['of'] );
	}

	/**
	 * The next piece of an open chain: on with its open run, else its
	 * takeover with the state the page showed. Its run stands in the entry
	 * once there is one (M1).
	 *
	 * @param array $chain The chain, settled.
	 * @return array{0:array,1:string|WP_Error|null} The chain and the answer of the step.
	 */
	private static function one( array $chain ) {
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( '' !== $piece['is'] ) {
				continue;
			}
			$run_id = (int) $piece['run'];
			$answer = $run_id > 0 ? AB_MCP_Transfer::go_on( $run_id ) : AB_MCP_Transfer::take_over( (string) $chain['report_id'], (int) $piece['n'], (string) $piece['state'], true, $run_id );
			$chain['moved'] = time();
			if ( $run_id > 0 ) {
				$chain['goes'][ $k ]['run'] = (int) $run_id;
				$chain                      = self::settle( $chain, true );
				if ( '' === $chain['goes'][ $k ]['is'] && is_wp_error( $answer ) ) {
					// Its run stays open after a refusal: the chain ends there (M1).
					$chain['held'] = $answer->get_error_message();
				}
				return array( $chain, $answer );
			}
			if ( is_wp_error( $answer ) && in_array( (string) $answer->get_error_code(), self::NOT_THE_PIECE, true ) ) {
				$chain['held'] = $answer->get_error_message();
				return array( $chain, $answer );
			}
			if ( is_wp_error( $answer ) ) {
				// The piece itself was refused: it waits, the chain goes on (N4).
				$chain['goes'][ $k ]['is']   = 'waits';
				$chain['goes'][ $k ]['code'] = (string) $answer->get_error_code();
				$chain['goes'][ $k ]['said'] = $answer->get_error_message();
				return array( $chain, $answer->get_error_message() );
			}
			return array( $chain, $answer );
		}
		return array( $chain, null );
	}

	/**
	 * The chains of the option, those in a known shape. Reads past the cache
	 * of the options, as the lock is taken past it.
	 *
	 * @return array[]
	 */
	private static function chains() {
		wp_cache_delete( self::OPTION, 'options' );
		$list = get_option( self::OPTION, array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $one ) {
			if ( is_array( $one ) && isset( $one['print'], $one['report_id'], $one['user'], $one['moved'] ) && is_array( $one['goes'] ?? null ) ) {
				$out[] = $one + array( 'held' => '' );
			}
		}
		return $out;
	}

	/**
	 * Keep the chains, at most CHAINS, not autoloaded.
	 *
	 * @param array[] $chains The chains, the newest first.
	 * @return void
	 */
	private static function save( array $chains ) {
		update_option( self::OPTION, array_values( array_slice( $chains, 0, self::CHAINS ) ), false );
	}

	/**
	 * What «Take over all» takes now, read as the page reads it: the
	 * entrance of the person with the confirmed key. Null without it.
	 *
	 * @return array|null choose().
	 */
	private static function chosen_now() {
		$active = AB_MCP_Sync_Anchor::active();
		if ( ! is_array( $active ) || '' === (string) ( $active['source_id'] ?? '' ) ) {
			return null;
		}
		$in = AB_MCP_Transfer::entrance( (string) $active['source_id'] );
		return is_array( $in ) && is_array( $in['all'] ?? null ) ? $in['all'] : null;
	}

	/**
	 * The refusal where the print of the form is not the one of the choice.
	 *
	 * @return WP_Error
	 */
	private static function changed() {
		return new WP_Error( 'ab_mcp_transfer_all_changed', __( 'Nothing was taken over and nothing was written: what Take over all takes changed since the page was loaded. Load the page AlphaBridge → Staging again and use Take over all there.', 'alphabridge-mcp' ) );
	}

	/**
	 * The pieces whose run closed since the entry was kept, read at their
	 * run, never at the entry (the handlers of a row do not know the chain):
	 * done where it closed done, closed otherwise. With $arrive, the pieces
	 * its steps wrote along arrive (N5 (2)).
	 *
	 * @param array $chain  The chain.
	 * @param bool  $arrive Whether the pieces a closed run wrote along arrive.
	 * @return array
	 */
	private static function settle( array $chain, $arrive = false ) {
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( '' !== (string) ( $piece['is'] ?? '' ) || (int) ( $piece['run'] ?? 0 ) < 1 ) {
				continue;
			}
			$run = AB_MCP_Sync_Run::get( (int) $piece['run'] );
			if ( ! is_array( $run ) || ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				continue;
			}
			$chain['goes'][ $k ]['is'] = 'closed_done' === $run['state'] ? 'done' : 'closed';
			$chain                     = $arrive ? self::arrivals( $chain, $run ) : $chain;
		}
		return $chain;
	}

	/**
	 * The pieces of the chain not begun that a closed run wrote along: a
	 * step of their object that wrote (done, or unclear with its number
	 * here; AB_MCP_Transfer::result_of()), not only named in its plan.
	 *
	 * @param array $chain The chain.
	 * @param array $run   The closed run.
	 * @return array
	 */
	private static function arrivals( array $chain, array $run ) {
		$of = array();
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && isset( $object['seq'], $object['n'] ) ) {
				$of[ (int) $object['seq'] ] = (int) $object['n'];
			}
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$wrote = array();
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$state = $step['state'] ?? null;
			if ( 'write' === ( $step['op'] ?? null ) && isset( $of[ (int) ( $step['seq'] ?? 0 ) ] ) && ( 'done' === $state || ( 'unclear' === $state && (int) ( $step['result']['live_ref'] ?? 0 ) > 0 ) ) ) {
				$wrote[ $of[ (int) $step['seq'] ] ] = true;
			}
		}
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( '' === (string) $piece['is'] && (int) $piece['run'] < 1 && isset( $wrote[ (int) $piece['n'] ] ) ) {
				$chain['goes'][ $k ]['is'] = 'arrived';
			}
		}
		return $chain;
	}

	/**
	 * Whether a chain is open: a piece not done, none closed otherwise, not
	 * held, and its last step less than FRESH seconds ago; else it counts as
	 * ended (M2).
	 *
	 * @param array $chain The chain, settled.
	 * @return bool
	 */
	private static function open( array $chain ) {
		if ( '' !== (string) $chain['held'] || time() - (int) $chain['moved'] >= self::FRESH ) {
			return false;
		}
		$left = false;
		foreach ( $chain['goes'] as $piece ) {
			if ( 'closed' === $piece['is'] ) {
				return false;
			}
			$left = $left || '' === $piece['is'];
		}
		return $left;
	}

	/**
	 * Where a chain stands, for the page and the answer.
	 *
	 * @param array $chain The chain, settled.
	 * @param int   $me    The person who reads.
	 * @return array print, report_id, mine, open, done, of, left, waits, said, held, closed, run, moved.
	 */
	private static function status( array $chain, $me ) {
		$out = array(
			'print'     => (string) $chain['print'],
			'report_id' => (string) $chain['report_id'],
			'mine'      => (int) $me === (int) $chain['user'],
			'open'      => self::open( $chain ),
			'done'      => 0,
			'of'        => count( $chain['goes'] ),
			'left'      => 0,
			'waits'     => 0,
			'said'      => array(),
			'held'      => (string) $chain['held'],
			'closed'    => 0,
			'run'       => 0,
			'moved'     => (int) $chain['moved'],
		);
		foreach ( $chain['goes'] as $piece ) {
			$is            = (string) $piece['is'];
			$out['done']  += in_array( $is, array( 'done', 'arrived' ), true ) ? 1 : 0;
			$out['waits'] += 'waits' === $is ? 1 : 0;
			$out['left']  += '' === $is ? 1 : 0;
			$out['closed'] = 'closed' === $is ? (int) $piece['run'] : $out['closed'];
			$out['run']    = '' === $is && (int) $piece['run'] > 0 ? (int) $piece['run'] : $out['run'];
			if ( 'waits' === $is && '' !== (string) $piece['said'] && ! in_array( (string) $piece['said'], $out['said'], true ) ) {
				$out['said'][] = (string) $piece['said'];
			}
		}
		return $out;
	}

	/**
	 * The chain the page shows: one that is open, of any person, else the
	 * newest of the person who reads; null for none. Reads only.
	 *
	 * @return array|null status().
	 */
	public static function shown() {
		$me   = (int) get_current_user_id();
		$open = null;
		$own  = null;
		foreach ( self::chains() as $one ) {
			$one  = self::settle( $one );
			$open = null === $open && self::open( $one ) ? $one : $open;
			$own  = null === $own && $me === (int) $one['user'] ? $one : $own;
		}
		$pick = $open ?? $own;
		return null === $pick ? null : self::status( $pick, $me );
	}

	/**
	 * The pieces in the order the chain takes them: a piece that another
	 * one brings along (in its with) after the last such one, so that it
	 * arrives with it instead of being refused there; otherwise the order
	 * of the report.
	 *
	 * @param array[] $pieces The pieces goes_along() takes.
	 * @return array[]
	 */
	private static function in_order( array $pieces ) {
		$carried = array();
		foreach ( $pieces as $piece ) {
			$carried += self::keys( (array) ( $piece['with'] ?? array() ) );
		}
		$first = array();
		$after = array();
		foreach ( $pieces as $piece ) {
			if ( isset( $carried[ self::key( $piece ) ] ) ) {
				$after[] = $piece;
			} else {
				$first[] = $piece;
			}
		}
		return array_merge( $first, $after );
	}

	/**
	 * The objects a list names (with of a piece: kind and ref on staging),
	 * by key.
	 *
	 * @param array[] $list The list.
	 * @return array<string,true>
	 */
	private static function keys( array $list ) {
		$out = array();
		foreach ( $list as $one ) {
			if ( is_array( $one ) && isset( $one['kind'], $one['ref'] ) ) {
				$out[ self::key( $one ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * The key of an object on staging: its kind and ref.
	 *
	 * @param array $one kind, ref.
	 * @return string
	 */
	private static function key( array $one ) {
		return (string) $one['kind'] . "\0" . (string) $one['ref'];
	}
}
