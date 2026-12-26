<?php
/**
 * «Take over all» (its button: «Put all live») on the page «Staging» («alles übernehmen»; Thomas
 * 16.12.2026 16:35:38, point 4; Variante 0 with W-R (b), decisions of the
 * steering 03:57:37 and 04:23:34): one button above the list takes over,
 * piece by piece with the plan and the writers of the button of its row,
 * what is new on staging or changed only there, and a row changed on both
 * sites, a conflict of an active pair with its form, with the choice of
 * the staging version: the copy wins (Thomas 18.12.2026 16:39:25, «13b»),
 * and the version on the live site goes into the backup of its run. A row
 * of an unclear pair keeps its own button and waits, and the block above
 * the list says how many wait, why, and the way.
 *
 * One place decides what goes (goes_along()); choose() asks it for every
 * piece of the first page and counts every other row under exactly one
 * reason.
 *
 * The click begins a chain (take(), part A2b): its entry keeps what the
 * page showed, and each POST of the person takes one step of it under the
 * lock of the chains, one piece over AB_MCP_Transfer::take_over() with its
 * state as shown, or on with its open run; the page sends the next POST by
 * itself while the chain moved in the last ten minutes. «Take all back» (its button: «Undo all»)
 * (A3, back()) takes the runs of an ended chain back as a chain of its own,
 * one run a POST, the youngest first, each with its whole way back.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-transfer-held.php';

/**
 * Class AB_MCP_Transfer_All
 */
final class AB_MCP_Transfer_All {

	/**
	 * The reasons a row of the first page waits, each with its number, its
	 * sentence and its way (N5 (3) and M4 of the order): single, a row on
	 * both sites with its own button that is no conflict of an active pair
	 * (an unclear pair, «13b»), or one that names an image in its contents
	 * that does not go before it (needs of AB_MCP_Transfer::unpaired());
	 * chosen_later, a row changed on both sites
	 * past the first AB_MCP_Transfer::CHOSEN, whose contents fetching does
	 * not bring yet; unpaired_later, rows on both sites past the first
	 * AB_MCP_Transfer::PIECES; later, pieces past the first page; next, a
	 * piece that brings something new an earlier piece brings as well (its
	 * plan refuses it after that piece, Messung (c)), so it comes with the
	 * next fetching; locked, a row without a button and without a result.
	 */
	const WAITS = array( 'single', 'chosen_later', 'unpaired_later', 'later', 'next', 'locked' );

	/**
	 * The option of the chains, the newest first, those kept() keeps, not
	 * autoloaded: each the choice of its click (report_id, goes, counts,
	 * waits, run, print) with the person (user), begun, moved (its last
	 * step) and held (the sentence of a refusal that ended it, '' for
	 * none); each piece of goes with its run (0 before it began), is ('',
	 * done, closed, arrived, waits) and for one that waits the code and the
	 * sentence of its refusal (a run it has then wrote nothing), and needs,
	 * the entries of the images that must be here before it begins; once «Take all back» was clicked, back: its
	 * print, begun, moved, held and its runs, each with run, state (of the
	 * plan of its way back), way (its run of the way back) and is ('', back,
	 * findings); asked, when its Take all back without numbers was clicked
	 * (ask()).
	 */
	const OPTION = 'ab_mcp_transfer_all';

	/**
	 * The chains of the person, the newest first, whose block shows what
	 * Take all back takes (back_of(), which reads the plan and the live
	 * object of every step of their runs); an older one shows its button
	 * without numbers until it is clicked (ask()).
	 */
	const PREVIEWS = 5;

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
	 * Seconds after the first try that met a lock held by another request
	 * (LOCKED) that the Undo of «Put this state live» goes on trying by itself
	 * (put_back()).
	 */
	const BUSY = 60;

	/**
	 * The refusals of a lock another request holds and gives back at its end:
	 * that of the write boundary (a step of a run, or an activation or an
	 * update of the code) and that of the fetching, which the page «Staging»
	 * begins by itself where no report holds. Nothing failed there (put_back(),
	 * AB_MCP_Transfer_View::undo_end()).
	 */
	const LOCKED = array( 'ab_mcp_sync_run_busy', 'ab_mcp_sync_pickup_lock' );

	/**
	 * Whether a row goes with «Take over all» (Variante 0, the one place
	 * that decides it): a piece of the list «Changed on staging», new there
	 * (create) or changed only there (take_over: its pair active, the live
	 * version as at the last takeover by the hash of the pair), its verdict
	 * goes, with the state of its form and without a result; and a row
	 * changed on both sites that is a conflict of an active pair with its
	 * form (AB_MCP_Transfer::decision_of(), conflict), whatever its dates:
	 * the copy wins («13b»). A row of an unclear pair, with a form or not,
	 * never goes.
	 *
	 * @param array $row A piece as AB_MCP_Transfer::piece_shown() gives it, or a row of the block on both sites.
	 * @return bool
	 */
	public static function goes_along( array $row ) {
		if ( is_array( $row['decide'] ?? null ) ) {
			$decide = $row['decide'];
			return 'form' === ( $decide['way'] ?? null )
				&& true === ( $decide['conflict'] ?? null )
				&& is_string( $decide['form'] ?? null )
				&& 1 === preg_match( '/^[0-9a-f]{64}\z/', $decide['form'] );
		}
		return in_array( $row['action'] ?? null, AB_MCP_Transfer::TAKEABLE, true )
			&& 'goes' === ( $row['verdict'] ?? null )
			&& is_string( $row['form'] ?? null )
			&& 1 === preg_match( '/^[0-9a-f]{64}\z/', $row['form'] )
			&& null === ( $row['result'] ?? null );
	}

	/**
	 * What «Take over all» takes and what waits, read from the entrance of
	 * the first page (AB_MCP_Transfer::entrance(), the same reading for the
	 * page and for the click). goes, the pieces and the rows on both sites
	 * goes_along() takes, each with its entry and the state of its form, a
	 * row on both sites with choice staging and the print of what it writes
	 * here (effect, effect_print(); «13b»), in the order of the report as
	 * the chain takes them: a piece another one brings along comes after it
	 * (it then arrives with it); one that brings something new one before
	 * it brings as well waits (next, M4); along, where one brings objects
	 * past the first 50 along, how many (they go with it, Beh-B B4; after
	 * it was taken over they arrived and are no later ones, Beh-C B4).
	 * counts: goes, with those along; public, those published
	 * on staging; replaces, those that replace a version on the live site
	 * (take_over); both, the rows on both sites that replace a version
	 * changed on the live site as well; files, those whose image file there
	 * is replaced; sizes, those where only sizes of it are replaced or old
	 * sizes go into the backup. waits: every other row of the first page under exactly one of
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
		$rows   = array_values( (array) ( $both['rows'] ?? array() ) );
		$needs  = (array) ( $both['put']['needs'] ?? array() );
		$waits  = array_fill_keys( self::WAITS, 0 );
		$counts = array_fill_keys( array( 'goes', 'public', 'replaces', 'files', 'sizes', 'both' ), 0 );
		$takes  = array();
		foreach ( $pieces as $piece ) {
			if ( self::goes_along( $piece ) ) {
				$takes[] = $piece + array( 'needs' => (array) ( $needs[ $piece['kind'] . '|' . $piece['ref'] ] ?? array() ) );
			} elseif ( null === ( $piece['result'] ?? null ) ) {
				++$waits['locked'];
			}
		}
		foreach ( $rows as $row ) {
			$decide = is_array( $row['decide'] ?? null ) ? $row['decide'] : array();
			$way    = (string) ( $decide['way'] ?? '' );
			if ( self::goes_along( $row ) ) {
				// The copy wins («13b»): the row goes with the choice of the
				// staging version and the state of its form.
				$takes[] = array(
					'n'      => (int) $row['n'],
					'form'   => (string) $decide['form'],
					'with'   => (array) ( $decide['with'] ?? array() ),
					'choice' => 'staging',
					'effect' => self::effect_print( $decide['effect'] ?? null ),
					'images' => (array) ( $decide['effect']['images'] ?? array() ),
					'needs'  => (array) ( $needs[ (string) ( $both['put']['rows'][ (int) $row['n'] ]['key'] ?? '' ) ] ?? array() ),
				);
			} elseif ( 'form' === $way ) {
				++$waits['single'];
			} elseif ( 'refused' === $way && ! empty( $decide['later'] ) ) {
				++$waits['chosen_later'];
			} elseif ( ! in_array( $way, array( 'run', 'result' ), true ) ) {
				++$waits['locked'];
			}
		}
		// In the order of the report, the pieces and the rows on both sites.
		usort( $takes, static fn( array $a, array $b ): int => (int) $a['n'] <=> (int) $b['n'] );
		$goes = array();
		$seen = array();
		$page = self::keys( array_merge( $pieces, $rows ) );
		$past = 0;
		$went = array();
		// What a takeover of this report brought here already.
		$here = array_column( array_filter( array_merge( $pieces, $rows ), static fn( array $one ): bool => 'done' === ( $one['result']['state'] ?? $one['decide']['result']['state'] ?? null ) ), 'n' );
		foreach ( self::in_order( $takes ) as $piece ) {
			// An image its contents name, on both sites and changed on staging,
			// comes before it or it does not go: without it the page would
			// stand here with an address no file has.
			$need = array_diff( $piece['needs'], $here );
			if ( array() !== array_diff( $need, array_column( $goes, 'n' ) ) ) {
				++$waits['single'];
				continue;
			}
			$with = self::keys( (array) ( $piece['with'] ?? array() ) );
			if ( array() !== array_intersect_key( $with, $seen ) ) {
				++$waits['next'];
				continue;
			}
			// What it brings along past the first 50 goes with it: counted
			// here, not among the later ones (Beh-B B4).
			$along  = array_diff_key( $with, $page );
			$past  += count( $along );
			$went  += $along;
			$seen  += $with + self::keys( array( $piece ) );
			$goes[] = array(
				'n'     => (int) $piece['n'],
				'state' => (string) $piece['form'],
			) + ( isset( $piece['choice'] ) ? array(
				'choice' => (string) $piece['choice'],
				'effect' => (string) $piece['effect'],
			) : array() ) + ( array() !== $along ? array( 'along' => count( $along ) ) : array() ) + ( array() !== $need ? array( 'needs' => array_values( $need ) ) : array() );
			++$counts['goes'];
			if ( isset( $piece['choice'] ) ) {
				// Its image file or only sizes of it, read from what it writes (effect.images).
				$ways             = array_column( array_filter( (array) $piece['images'], static fn( $one ): bool => is_array( $one ) && (int) ( $one['n'] ?? 0 ) === (int) $piece['n'] ), 'way' );
				$counts['both']  += 1;
				$counts['files'] += in_array( 'replaces', $ways, true ) ? 1 : 0;
				$counts['sizes'] += ! in_array( 'replaces', $ways, true ) && in_array( 'retires', $ways, true ) ? 1 : 0;
				continue;
			}
			$plan = is_array( $piece['plan'] ?? null ) ? $piece['plan'] : array();
			$counts['public']   += 'publish' === ( $piece['status'] ?? null ) ? 1 : 0;
			$counts['replaces'] += 'take_over' === $piece['action'] ? 1 : 0;
			$counts['files']    += empty( $plan['replaces'] ) ? 0 : 1;
			$counts['sizes']    += empty( $plan['replaces'] ) && ( ! empty( $plan['sizes'] ) || ! empty( $plan['retires'] ) ) ? 1 : 0;
		}
		$counts['goes'] += $past;
		// What a piece taken over brought along past the first 50 arrived
		// with it: no later one after the chain either (Beh-C B4).
		foreach ( $pieces as $piece ) {
			if ( 'done' === ( $piece['result']['state'] ?? null ) ) {
				$went += array_diff_key( self::keys( (array) ( $piece['with'] ?? array() ) ), $page );
			}
		}
		$waits['unpaired_later'] = max( 0, (int) ( $both['count'] ?? 0 ) - count( $rows ) );
		$waits['later']          = max( 0, (int) ( $both['pieces'] ?? 0 ) - count( $pieces ) - count( $went ) );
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
					'goes'   => array_map( static fn( array $one ): array => array( (int) $one['n'], (string) $one['state'] ) + ( isset( $one['choice'] ) ? array( 2 => (string) $one['choice'] ) : array() ), (array) $chosen['goes'] ),
					'counts' => array_map( 'intval', (array) $chosen['counts'] ),
					'waits'  => array_map( 'intval', (array) $chosen['waits'] ),
					'run'    => (int) $chosen['run'],
				)
			)
		);
	}

	/**
	 * The print of what the takeover of a row on both sites writes on this
	 * site (effect of AB_MCP_Transfer::decision_of()), which the chain keeps
	 * with the row (chosen_state()).
	 *
	 * @param mixed $effect The effect.
	 * @return string 64 hex characters.
	 */
	private static function effect_print( $effect ) {
		return hash( 'sha256', (string) wp_json_encode( $effect ) );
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
	 * The first click (no open chain of the person with this print and
	 * report; an ended one with it answers where it stands only where the
	 * choice changed since, Beh-B B1) reads the entrance anew
	 * (AB_MCP_Transfer::entrance(), the reading of
	 * the page) and begins the chain only where its print is the one the
	 * page showed, and while no other chain is open (that of a click of «Put
	 * this state live» that stopped is not, halted()); its entry is kept
	 * before the first piece begins. Every POST then takes the next piece
	 * of the entry with the state the page showed, or goes on with its open
	 * run; the print is computed over the entry, never over what fetching
	 * shows now, so what was written stays and a piece that changed since
	 * waits with the sentence of its refusal. A run begun stands in the
	 * entry before its steps write (B2), also where going on with it was
	 * refused (M1); an open run the chain did not begin ends it (B3); a refusal that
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
		$ended  = null;
		foreach ( $chains as $i => $one ) {
			if ( null === $at && null === $ended && $me === (int) $one['user'] && $report_id === (string) $one['report_id'] && hash_equals( (string) $one['print'], $state ) ) {
				// Only an open chain is the one of the click: an ended one
				// with the same print (no run, a lock, a first request that
				// died) does not swallow it (Beh-B B1). What a request that
				// ended early left is cleared first, kept before it goes on (A1).
				$cleared = self::assigned_kept( $chains, $i );
				if ( is_wp_error( $cleared ) ) {
					return $cleared;
				}
				$chains[ $i ] = self::settle( $cleared, true );
				$at           = self::open( self::halted( $chains[ $i ] ) ) ? $i : null;
				$ended        = null === $at ? $i : null;
			}
		}
		if ( null === $at ) {
			foreach ( $chains as $one ) {
				$one = self::halted( self::settle( $one ) );
				if ( self::open( $one ) ) {
					/* translators: %s: date and time (UTC). */
					return new WP_Error( 'ab_mcp_transfer_all_other', sprintf( __( 'Nothing was taken over: another Put all live goes on on this site, at the latest until %s UTC. Wait until it is done, then load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ), gmdate( 'Y-m-d H:i', (int) $one['moved'] + self::FRESH ) ) );
				}
				if ( self::back_open( $one['back'] ?? null ) ) {
					return self::other_back( $one['back'] );
				}
			}
			$chosen = self::chosen_now();
			if ( ! is_array( $chosen ) || $report_id !== (string) $chosen['report_id'] || ! hash_equals( (string) $chosen['print'], $state ) || array() === $chosen['goes'] ) {
				if ( null === $ended ) {
					return self::changed();
				}
				// What it takes changed since: the ended chain says where it stands.
				self::save( $chains );
				return self::taken( $chains[ $ended ], $me );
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
			$chains = array_merge( array( $chain ), self::kept( $chains ) );
			$at     = 0;
			// The entry stands before the first piece begins ((ii)); not kept,
			// that piece does not begin (one()).
			self::save( $chains );
		}
		$chain = self::settle( $chains[ $at ], true );
		if ( ! hash_equals( self::print_of( $chain ), $state ) ) {
			return self::changed();
		}
		$answer = null;
		if ( self::open( $chain ) ) {
			list( $chain, $answer ) = self::one( $chain, $chains, $at );
		}
		$chains[ $at ] = $chain;
		self::save( $chains );
		return null !== $answer ? $answer : self::taken( $chain, $me );
	}

	/* ------------------------------------- the rounds of «Put this state live» */

	/**
	 * Begin a round of a click of «Put this state live» (P, C): a chain of
	 * the person over $chosen (choose() with what P left out, its print
	 * computed again over it), marked with the click (put), kept before its
	 * first piece begins, as the first click of take() keeps its chain; the
	 * same refusals while another chain or way back of all is open; one of
	 * this click still open ends (this site did not keep that it stopped).
	 * Where this site does not keep the new one, nothing begins (unkept()).
	 * Only with the lock of the chains held by the caller (AB_MCP_Put_Live).
	 *
	 * @param array  $chosen choose(), its goes as P takes them, its print over them.
	 * @param string $put    The click.
	 * @return true|WP_Error
	 */
	public static function put_round( array $chosen, $put ) {
		$chains = self::chains();
		foreach ( $chains as $i => $one ) {
			$one = self::settle( $one );
			if ( self::open( $one ) && (string) $put === (string) ( $one['put'] ?? '' ) ) {
				$chains[ $i ]['moved'] = time() - self::FRESH;
				continue;
			}
			if ( self::open( self::halted( $one ) ) || self::back_open( $one['back'] ?? null ) ) {
				return self::other_back( self::back_open( $one['back'] ?? null ) ? $one['back'] : $one );
			}
		}
		$now   = time();
		$chain = array_intersect_key( $chosen, array_flip( array( 'report_id', 'goes', 'counts', 'waits', 'run', 'print' ) ) ) + array(
			'user'  => (int) get_current_user_id(),
			'begun' => $now,
			'moved' => $now,
			'held'  => '',
			'put'   => (string) $put,
		);
		foreach ( $chain['goes'] as $k => $one ) {
			$chain['goes'][ $k ] = $one + array(
				'run'  => 0,
				'is'   => '',
				'code' => '',
				'said' => '',
			);
		}
		return self::save( array_merge( array( $chain ), self::kept( $chains ) ) ) ? true : self::unkept();
	}

	/**
	 * One step of the open chain of a click of «Put this state live» with
	 * $print: its next piece (one()), as a step of take() takes it. Only with
	 * the lock of the chains held by the caller. Null where the person has
	 * no such chain. With $finish only the run of its next piece goes on,
	 * also in a chain that ended by its age (M2), and the chain keeps that
	 * age: it begins no piece more (F3 of GitHub Codex on #206).
	 *
	 * @param string $put    The click.
	 * @param string $print  The print of its round.
	 * @param bool   $finish Whether only the open run of the chain goes on.
	 * @return array|null answer (of the piece, null for none), chain (put_status()).
	 */
	public static function put_step( $put, $print, $finish = false ) {
		$chains = self::chains();
		$me     = (int) get_current_user_id();
		foreach ( $chains as $at => $one ) {
			if ( $me !== (int) $one['user'] || (string) $put !== (string) ( $one['put'] ?? '' ) || ! hash_equals( (string) $one['print'], (string) $print ) ) {
				continue;
			}
			$chain = self::assigned_kept( $chains, $at );
			if ( is_wp_error( $chain ) ) {
				return array(
					'answer' => $chain,
					'chain'  => self::put_status( self::settle( $chains[ $at ] ), $me ),
				);
			}
			$chain  = self::settle( $chain, true );
			$answer = null;
			$left   = array_values( array_filter( $chain['goes'], static fn( array $piece ): bool => '' === (string) $piece['is'] ) );
			$own    = $finish && '' === (string) $chain['held'] && (int) ( $left[0]['run'] ?? 0 ) > 0;
			if ( $own || ( ! $finish && self::open( $chain ) ) ) {
				$moved                  = (int) $chain['moved'];
				list( $chain, $answer ) = self::one( $chain, $chains, $at );
				$chain['moved']         = $own ? $moved : $chain['moved'];
			}
			$chains[ $at ] = $chain;
			self::save( $chains );
			return array(
				'answer' => $answer,
				'chain'  => self::put_status( $chain, $me ),
			);
		}
		return null;
	}

	/**
	 * The chains of a click of «Put this state live», the newest first,
	 * each where it stands (put_status()). Reads only.
	 *
	 * @param string $put The click.
	 * @return array[]
	 */
	public static function put_chains( $put ) {
		$me  = (int) get_current_user_id();
		$out = array();
		foreach ( self::chains() as $one ) {
			if ( '' !== (string) $put && (string) $put === (string) ( $one['put'] ?? '' ) ) {
				$out[] = self::put_status( self::settle( $one ), $me );
			}
		}
		return $out;
	}

	/**
	 * The click of «Put this state live» whose chain holds a run in a piece;
	 * '' for none. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return string
	 */
	public static function put_of( $run_id ) {
		foreach ( self::chains() as $one ) {
			if ( in_array( (int) $run_id, array_map( 'intval', array_column( $one['goes'], 'run' ) ), true ) ) {
				return (string) ( $one['put'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * What a visitor got before the first write of the chain of a run, as the
	 * check of an earlier run of it kept it (AB_MCP_Sync_Engine::run_check()):
	 * visitor_status, null for no answer; empty where none kept it. Never of
	 * another chain, so of no other click. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array{visitor_status?:int|null}
	 */
	public static function visitor( $run_id ) {
		foreach ( self::chains() as $one ) {
			$runs = array_filter( array_map( 'intval', array_column( $one['goes'], 'run' ) ) );
			foreach ( in_array( (int) $run_id, $runs, true ) ? $runs : array() as $id ) {
				$check = (array) ( array_column( (array) AB_MCP_Sync_Run::steps( $id ), 'result', 'op' )['check'] ?? array() );
				if ( array_key_exists( 'visitor_status', $check ) ) {
					return array( 'visitor_status' => $check['visitor_status'] );
				}
			}
		}
		return array();
	}

	/**
	 * Where a chain of a click of «Put this state live» stands: status()
	 * without what Take all back takes, with its runs (ran()), those of a
	 * piece that waits aside (wrote), and those of them it took back whole
	 * (whole()).
	 *
	 * @param array $chain The chain, settled.
	 * @param int   $me    The person.
	 * @return array
	 */
	private static function put_status( array $chain, $me ) {
		$out = self::status( $chain, $me, false );
		unset( $out['back'] );
		return $out + array(
			'runs'  => self::ran( $chain, true ),
			'wrote' => self::ran( $chain ),
			'whole' => array_keys( self::whole( $chain ) ),
		);
	}

	/**
	 * The answer of a step that took no piece: where its chain stands.
	 *
	 * @param array $chain The chain, settled.
	 * @param int   $me    The person who clicked.
	 * @return string
	 */
	private static function taken( array $chain, $me ) {
		$shown = self::status( $chain, $me );
		/* translators: 1: changes put live so far, 2: changes of the question. */
		return sprintf( __( '%1$d of %2$d changes went live.', 'alphabridge-mcp' ), $shown['done'], $shown['of'] );
	}

	/**
	 * The next piece of an open chain: on with its open run, else its
	 * takeover with the state the page showed, a row on both sites with its
	 * choice (AB_MCP_Transfer::begin_decided(), chosen_state(); «13b»). Its
	 * run stands in the entry as soon as it is begun, kept before its steps
	 * write (M1, Beh-B B2); an open run the chain did not begin ends it,
	 * never taken over (B3).
	 *
	 * The order before anything is written on this site (P, A1): (1) the
	 * piece holds begins, the time, kept; (2) its run is begun, which
	 * writes nothing here; (3) its run stands in the piece, kept; (4) only
	 * then it goes on. Where this site does not keep (1) or (3) (save()),
	 * nothing goes on: the run just begun is closed before it writes, and the
	 * chain ends with that sentence (unkept()). A piece with begins and
	 * without a run (a request that ended between (1) and (3)) is cleared
	 * before this is called (assigned()); one whose run could not be read
	 * waits for that.
	 *
	 * @param array   $chain  The chain, settled.
	 * @param array[] $chains The chains, to keep the run of the piece.
	 * @param int     $at     The place of the chain among them.
	 * @return array{0:array,1:string|WP_Error|null} The chain and the answer of the step.
	 */
	private static function one( array $chain, array $chains, $at ) {
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( '' !== $piece['is'] ) {
				continue;
			}
			$run_id = (int) $piece['run'];
			if ( $run_id < 1 && array() !== array_diff( (array) ( $piece['needs'] ?? array() ), self::here( $chain ) ) ) {
				// An image its contents name stays behind: so does the piece, without a run.
				$chain['goes'][ $k ]['is']   = 'waits';
				$chain['goes'][ $k ]['code'] = 'ab_mcp_transfer_all_image';
				$chain['goes'][ $k ]['said'] = AB_MCP_Transfer_Held::text();
				$chain['moved']              = time();
				return array( $chain, $chain['goes'][ $k ]['said'] );
			}
			if ( $run_id < 1 && ! empty( $piece['begins'] ) ) {
				// Its run did not read (assigned()): nothing begins twice.
				$chain['held'] = __( 'Nothing was written here: taking over all is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', 'alphabridge-mcp' );
				return array( $chain, null );
			}
			if ( $run_id < 1 ) {
				// (1) The time it begins stands in the piece before its run is made.
				$chain['goes'][ $k ]['begins'] = self::now();
				$chain['moved']                = time();
				$chains[ $at ]                 = $chain;
				if ( ! self::save( $chains ) ) {
					unset( $chain['goes'][ $k ]['begins'] );
					$refused       = self::unkept();
					$chain['held'] = $refused->get_error_message();
					return array( $chain, $refused );
				}
				$more           = array_intersect_key( $piece, array( 'address' => true ) );
				$begun          = AB_MCP_Sync_Rows::heard(
					static fn() => isset( $piece['choice'] )
						? AB_MCP_Transfer::begin_decided( (string) $chain['report_id'], (int) $piece['n'], (string) $piece['choice'], self::chosen_state( $chain, $piece ), true, (string) $chain['print'], $more )
						: AB_MCP_Transfer::begin_piece( (string) $chain['report_id'], (int) $piece['n'], (string) $piece['state'], true, (string) $chain['print'], $more ),
					$unread
				);
				$chain['moved'] = time();
				if ( $unread && is_wp_error( $begun ) && AB_MCP_Transfer_Held::refused( $begun ) ) {
					// The database refused a query of it: the piece is not said as changed or gone.
					$begun = AB_MCP_Transfer::refusal_for_person( new WP_Error( 'ab_mcp_sync_rows_unread', '' ) );
				}
				if ( is_wp_error( $begun ) || empty( $begun['created_now'] ) ) {
					// No run of its own: the piece holds no begins.
					unset( $chain['goes'][ $k ]['begins'] );
				}
				if ( is_wp_error( $begun ) && ! AB_MCP_Transfer_Held::refused( $begun ) ) {
					// Nothing of the piece alone: the chain ends without counting it (M1).
					$chain['held'] = $begun->get_error_message();
					return array( $chain, $begun );
				}
				if ( is_wp_error( $begun ) ) {
					// The piece itself was refused: it waits, the chain goes on (N4).
					$chain['goes'][ $k ]['is']   = 'waits';
					$chain['goes'][ $k ]['code'] = (string) $begun->get_error_code();
					$chain['goes'][ $k ]['said'] = $begun->get_error_message();
					return array( $chain, $begun->get_error_message() );
				}
				if ( empty( $begun['created_now'] ) ) {
					// An open run the chain did not begin (the row of the piece
					// in another tab) is never taken over: the chain ends with
					// the sentence and the way (Beh-B B3).
					$refused       = AB_MCP_Transfer::refusal_for_person( new WP_Error( 'ab_mcp_sync_run_open', '', array( 'run_id' => (int) $begun['run_id'], 'state' => 'open' ) ) );
					$chain['held'] = $refused->get_error_message();
					return array( $chain, $refused );
				}
				// (3) Its run stands in the entry before its steps write, so
				// that a request that ends early never leaves a run of the
				// chain outside it (Beh-B B2).
				$run_id                     = (int) $begun['run_id'];
				$chain['goes'][ $k ]['run'] = $run_id;
				$chains[ $at ]              = $chain;
				if ( ! self::save( $chains ) ) {
					$refused       = self::unkept( $run_id );
					$chain         = self::settle( $chain, true );
					$chain['held'] = $refused->get_error_message();
					return array( $chain, $refused );
				}
			}
			$answer         = AB_MCP_Transfer::go_on( $run_id );
			$chain['moved'] = time();
			$chain          = self::settle( $chain, true );
			if ( '' === $chain['goes'][ $k ]['is'] && is_wp_error( $answer ) ) {
				// Its run stays open after a refusal: the chain ends there (M1).
				$chain['held'] = $answer->get_error_message();
			}
			return array( $chain, $answer );
		}
		return array( $chain, null );
	}

	/**
	 * The entries of the chain that are on this site as staging has them:
	 * taken over, or arrived with another.
	 *
	 * @param array $chain The chain, settled.
	 * @return int[]
	 */
	private static function here( array $chain ) {
		return array_map( 'intval', array_column( array_filter( $chain['goes'], static fn( array $piece ): bool => in_array( $piece['is'], array( 'done', 'arrived' ), true ) ), 'n' ) );
	}

	/**
	 * The state of the form a row on both sites of the chain begins with
	 * (one()): the one the page showed; but the form of a choice binds the
	 * newest run of the site as well (AB_MCP_Sync_Push::plan_for_person(),
	 * so that an old form is stale after every run), and the runs of the
	 * chain itself would stale it before its turn. So where every run since
	 * the choice (its run) is one of this chain, the state of its form now,
	 * as long as what it writes on this site is still what the page showed
	 * (the print of its effect); else the one shown, which the plan then
	 * refuses as not shown (the row waits with that sentence). A chain of a
	 * click of «Put this state live» (put) counts the runs of every chain of
	 * that click as its own. Reads only.
	 *
	 * @param array $chain The chain.
	 * @param array $piece The row: n, state, choice, effect.
	 * @return string
	 */
	private static function chosen_state( array $chain, array $piece ) {
		AB_MCP_Transfer::load();
		$shown = (string) $piece['state'];
		$ours  = array_flip( self::ran( $chain, true ) );
		if ( '' !== (string) ( $chain['put'] ?? '' ) ) {
			foreach ( self::chains() as $one ) {
				$ours += (string) ( $one['put'] ?? '' ) === (string) $chain['put'] ? array_flip( self::ran( $one, true ) ) : array();
			}
		}
		$runs = AB_MCP_Sync_Run::page( 0, max( count( $chain['goes'] ), count( $ours ) ) + 1 );
		if ( ! is_array( $runs ) ) {
			return $shown;
		}
		$new = false;
		foreach ( $runs['runs'] as $run ) {
			if ( (int) $run['run_id'] <= (int) $chain['run'] ) {
				break;
			}
			if ( ! isset( $ours[ (int) $run['run_id'] ] ) ) {
				return $shown;
			}
			$new = true;
		}
		if ( ! $new ) {
			return $shown;
		}
		$plan = AB_MCP_Staging_Gate::as_person(
			static fn() => AB_MCP_Sync_Push::plan_for_person(
				array(
					'report_id' => (string) $chain['report_id'],
					'entry'     => (int) $piece['n'],
					'choice'    => (string) $piece['choice'],
				)
			)
		);
		if ( ! is_array( $plan ) || ! is_string( $plan['form'] ?? null ) || ! hash_equals( (string) ( $piece['effect'] ?? '' ), self::effect_print( $plan['effect'] ?? null ) ) ) {
			return $shown;
		}
		return $plan['form'];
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
	 * Keep the chains, not autoloaded: whether they stand as given
	 * (update_option() says false also where nothing changed, so then what
	 * stands counts; as AB_MCP_Put_Live keeps its clicks).
	 *
	 * @param array[] $chains The chains, the newest first.
	 * @return bool
	 */
	private static function save( array $chains ) {
		$chains = array_values( $chains );
		if ( update_option( self::OPTION, $chains, false ) ) {
			return true;
		}
		wp_cache_delete( self::OPTION, 'options' );
		return get_option( self::OPTION, null ) === $chains;
	}

	/**
	 * The refusal where this site did not keep the chains (save()), in the
	 * words of AB_MCP_Put_Live: no run writes whose number does not stand in
	 * its piece, as neither Take all back nor the Undo would know it, so the
	 * run just begun or found is closed.
	 *
	 * @param int $run_id The run; 0 for none.
	 * @return WP_Error
	 */
	private static function unkept( $run_id = 0 ) {
		if ( (int) $run_id > 0 ) {
			AB_MCP_Transfer::abort( (int) $run_id );
		}
		return AB_MCP_Put_Live::unkept();
	}

	/**
	 * The older chains that stay when a new one begins (Beh-C A4): each
	 * with a run that «Take all back» can still return, its backups not
	 * gone (AB_MCP_Transfer::backups()) and the run not taken back whole by
	 * its way back of all; one whose run or table does not read stays as
	 * well. A chain without a run, or whose every run is gone or back,
	 * goes: never one in its period, so the option grows only with those.
	 * The chains of one click of «Put this state live» (put) stay together
	 * while one of them stays: its one Undo needs them all (P, B).
	 *
	 * @param array[] $chains The chains, the newest first.
	 * @return array[]
	 */
	private static function kept( array $chains ) {
		$by   = self::kept_runs( $chains );
		$puts = array();
		foreach ( $by as $i => $yes ) {
			$puts[ (string) ( $chains[ $i ]['put'] ?? '' ) ] = true;
		}
		unset( $puts[''] );
		$out = array();
		foreach ( $chains as $i => $one ) {
			if ( isset( $by[ $i ] ) || isset( $puts[ (string) ( $one['put'] ?? '' ) ] ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/**
	 * The chains kept() keeps by their runs, by their place.
	 *
	 * @param array[] $chains The chains, the newest first.
	 * @return array<int,true>
	 */
	private static function kept_runs( array $chains ) {
		$keep = false;
		$out  = array();
		foreach ( $chains as $i => $one ) {
			$back = self::whole( $one );
			foreach ( self::ran( $one ) as $id ) {
				if ( isset( $back[ $id ] ) ) {
					continue;
				}
				$keep = false === $keep ? AB_MCP_Sync_Schema::backup_rows() : $keep;
				$run  = AB_MCP_Sync_Run::get( $id );
				if ( is_wp_error( $run ) || ( is_array( $run ) && 'gone' !== AB_MCP_Transfer::backups( $run, $keep )['state'] ) ) {
					$out[ $i ] = true;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * The runs of a chain that its «Take all back» took back whole: each
	 * closed as taken back, without a step left out of its plan.
	 *
	 * @param array $chain The chain.
	 * @return array<int,true> By run.
	 */
	private static function whole( array $chain ) {
		$out = array();
		foreach ( (array) ( $chain['back']['runs'] ?? array() ) as $way ) {
			if ( is_array( $way ) && 'back' === (string) ( $way['is'] ?? '' ) && ! isset( $way['steps'] ) ) {
				$out[ (int) ( $way['run'] ?? 0 ) ] = true;
			}
		}
		return $out;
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
		return new WP_Error( 'ab_mcp_transfer_all_changed', __( 'Nothing was taken over and nothing was written: what Put all live takes changed since the page was loaded. Load the page AlphaBridge → Staging again and use Put all live there.', 'alphabridge-mcp' ) );
	}

	/**
	 * The pieces whose run closed since the entry was kept, read at their
	 * run, never at the entry (the handlers of a row do not know the chain):
	 * done where it took the piece over (AB_MCP_Transfer_Held::done()); waits where its check found only rules of the
	 * piece itself, nothing written, or it left only a draft of it
	 * (AB_MCP_Transfer_Held::of()), so that the
	 * chain goes on; closed otherwise, with live where all of it is written
	 * and only a new fatal error in the log stops here. With $arrive, the pieces its steps
	 * wrote along arrive (N5 (2)).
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
			$chain['goes'][ $k ]['is'] = AB_MCP_Transfer_Held::done( $run ) ? 'done' : 'closed';
			if ( 'closed' === $chain['goes'][ $k ]['is'] ) {
				$chain['goes'][ $k ]['live'] = 'fatal' === AB_MCP_Transfer_Held::came_to( $run )['is'];
			}
			if ( 'closed' === $chain['goes'][ $k ]['is'] && null !== AB_MCP_Transfer_Held::of( $run ) ) {
				$chain['goes'][ $k ]['is']   = 'waits';
				$chain['goes'][ $k ]['code'] = 'ab_mcp_sync_locked';
				$chain['goes'][ $k ]['said'] = AB_MCP_Transfer_Held::said( $run );
				$chain['goes'][ $k ]['why']  = AB_MCP_Transfer_Held::why( $run );
				if ( 'closed_findings' === $run['state'] ) {
					// It left a draft, and what went with it: its way back takes it too (ran()).
					$chain['goes'][ $k ]['wrote'] = true;
				}
			}
			$chain                     = $arrive ? self::arrivals( $chain, $run ) : $chain;
		}
		return $chain;
	}

	/**
	 * The pieces of the chain not begun that a closed run wrote along: a
	 * step of their object that wrote (done, or unclear with its number
	 * here; AB_MCP_Transfer::result_of()), not only named in its plan. What
	 * came with a post its run left as a draft is there for that draft alone
	 * (its image): it is not taken again, and it counts as nothing that went
	 * live (drafted, status()).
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
		$draft = false;
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$draft = $draft || AB_MCP_Transfer_Held::draft( $step ) > 0;
			$state = $step['state'] ?? null;
			if ( 'write' === ( $step['op'] ?? null ) && isset( $of[ (int) ( $step['seq'] ?? 0 ) ] ) && ( 'done' === $state || ( 'unclear' === $state && (int) ( $step['result']['live_ref'] ?? 0 ) > 0 ) ) ) {
				$wrote[ $of[ (int) $step['seq'] ] ] = true;
			}
		}
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( '' === (string) $piece['is'] && (int) $piece['run'] < 1 && isset( $wrote[ (int) $piece['n'] ] ) ) {
				$chain['goes'][ $k ]['is'] = 'arrived';
				if ( $draft ) {
					$chain['goes'][ $k ]['drafted'] = true;
				}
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
	 * An open chain of a click of «Put this state live» (put) as that click
	 * holds it: where the click goes on no more (AB_MCP_Put_Live::halt()) and
	 * this site did not keep that its chain ended, with the cause of the
	 * click as held, so that it is open no more. Only the click goes on with
	 * it: neither the page by itself nor the form of «Take over all». Any
	 * other chain as it is. Reads only, and what it gives is never kept.
	 *
	 * @param array $chain The chain, settled.
	 * @return array
	 */
	private static function halted( array $chain ) {
		$cause = '' === (string) ( $chain['put'] ?? '' ) || ! self::open( $chain ) ? null : AB_MCP_Put_Live::halt( (string) $chain['put'] );
		if ( null === $cause ) {
			return $chain;
		}
		return array(
			'held'  => $cause,
			'moved' => '' === $cause ? 0 : $chain['moved'],
		) + $chain;
	}

	/**
	 * Where a chain stands, for the page and the answer. What only came with
	 * a draft (drafted, arrivals()) is not done: no visitor sees it.
	 *
	 * @param array $chain   The chain, settled.
	 * @param int   $me      The person who reads.
	 * @param bool  $preview Whether its Take all back shows what it takes (back_status()).
	 * @return array print, report_id, mine, open, done, live (what its closed piece put live all the same, settle()), of, left, waits, said, held, closed, run, begun, moved, back (back_status()).
	 */
	private static function status( array $chain, $me, $preview = true ) {
		$out = array(
			'print'     => (string) $chain['print'],
			'report_id' => (string) $chain['report_id'],
			'mine'      => (int) $me === (int) $chain['user'],
			'open'      => self::open( $chain ),
			'done'      => 0,
			'live'      => 0,
			'of'        => 0,
			'left'      => 0,
			'waits'     => 0,
			'said'      => array(),
			'held'      => (string) $chain['held'],
			'closed'    => 0,
			'run'       => 0,
			'begun'     => (int) ( $chain['begun'] ?? 0 ),
			'moved'     => (int) $chain['moved'],
			'back'      => null,
		);
		foreach ( $chain['goes'] as $piece ) {
			$is            = (string) $piece['is'];
			$one           = 1 + (int) ( $piece['along'] ?? 0 );
			$out['of']    += $one;
			$out['done']  += in_array( $is, array( 'done', 'arrived' ), true ) && empty( $piece['drafted'] ) ? $one : 0;
			$out['live']  += 'closed' === $is && ! empty( $piece['live'] ) ? $one : 0;
			$out['waits'] += 'waits' === $is ? 1 : 0;
			$out['left']  += '' === $is ? 1 : 0;
			$out['closed'] = 'closed' === $is ? (int) $piece['run'] : $out['closed'];
			$out['run']    = '' === $is && (int) $piece['run'] > 0 ? (int) $piece['run'] : $out['run'];
			$now           = AB_MCP_Transfer_Held::now( $piece['why'] ?? null );
			if ( $now !== ( $piece['why'] ?? null ) ) {
				// Its address is free by now (what holds it is none any more), or that does not read.
				$piece['said'] = null === $now ? AB_MCP_Transfer_View::look_again() : AB_MCP_Transfer_Held::text();
			}
			if ( AB_MCP_Transfer_Held::DRAFT === ( $piece['why']['lock'] ?? null ) ) {
				// Whether a draft of it is here is asked each time it is shown.
				$piece['said'] = AB_MCP_Transfer_Held::text( $piece['why'] );
			}
			if ( 'waits' === $is && '' !== (string) $piece['said'] && ! in_array( (string) $piece['said'], $out['said'], true ) ) {
				$out['said'][] = (string) $piece['said'];
			}
		}
		$out['back'] = $out['open'] ? null : self::back_status( $chain, $out['mine'], $preview );
		return $out;
	}

	/**
	 * The chain the page shows: one that is open or whose way back of all
	 * is open, of any person, else the newest of the person who reads; null
	 * for none. older, beside the newest of the person where none is open,
	 * her older chains with a run (status() each, with back), so that Take
	 * all back of each stays on the page as long as its backups are kept,
	 * not only until a newer chain (Beh-A A4); else none. What Take all back
	 * takes only for the PREVIEWS newest of the person and one she asked
	 * for (ask()). Reads only (back_of() plans and writes nothing).
	 *
	 * @return array|null status() with older.
	 */
	public static function shown() {
		$me    = (int) get_current_user_id();
		$open  = null;
		$own   = array();
		foreach ( self::chains() as $one ) {
			$one  = self::halted( self::settle( $one ) );
			$open = null === $open && ( self::open( $one ) || self::back_open( $one['back'] ?? null ) ) ? $one : $open;
			$own  = $me === (int) $one['user'] ? array_merge( $own, array( $one ) ) : $own;
		}
		$pick = $open ?? ( $own[0] ?? null );
		return null === $pick ? null : self::status( $pick, $me ) + array( 'older' => null === $open ? self::older( array_slice( $own, 1 ), $me ) : array() );
	}

	/**
	 * The older chains of the person with a run, as the page shows them
	 * beside her newest (shown()).
	 *
	 * @param array[] $chains Her chains after the newest, settled, the newest first.
	 * @param int     $me     The person.
	 * @return array[] status() each, what Take all back takes for the PREVIEWS newest with the newest and one asked for.
	 */
	private static function older( array $chains, $me ) {
		$out = array();
		foreach ( $chains as $one ) {
			$shown = self::status( $one, $me, count( $out ) < self::PREVIEWS - 1 || time() - (int) ( $one['asked'] ?? 0 ) < self::FRESH );
			if ( null !== $shown['back'] ) {
				$out[] = $shown;
			}
		}
		return $out;
	}

	/**
	 * The click on Take all back of an older chain the page showed without
	 * numbers (older()), the lock held: it takes nothing back and keeps no
	 * way back; the chain is marked asked, so that for FRESH seconds the
	 * page shows what it takes and the form with that print, as for a newer
	 * one.
	 *
	 * @param array[] $chains The chains.
	 * @param int     $at     The chain of the click.
	 * @return string
	 */
	private static function ask( array $chains, $at ) {
		$chains[ $at ]['asked'] = time();
		self::save( $chains );
		return __( 'Nothing was taken back yet: the page now shows what Undo all of that takeover takes. Check it, then click Undo all there.', 'alphabridge-mcp' );
	}

	/* ------------------------------------------- «Take all back» (A3, M3) */

	/**
	 * One step of «Take all back» (step 8 in the one version of M3), only
	 * with $confirmed true (the nonce of the form checked), under the lock
	 * of the chains for the whole step, like take().
	 *
	 * The first click on the block under an ended chain of the person
	 * reads its way back anew (back_of()) and begins only where its print
	 * is the one the page showed and no run and no other chain of the site
	 * is open: the entry keeps the runs of this one takeover of all with
	 * the state of the plan of each, the youngest first, before the first
	 * goes back; never a run made otherwise. Every POST then takes one run
	 * of it back over AB_MCP_Transfer::take_run_back() with its state as
	 * kept, never computed anew. A run whose way back closed with findings
	 * counts and the chain goes on; a refusal before it begins, or a way
	 * back that stays open, ends it, with its sentence (held), and the
	 * block computes the rest anew; a click with the print of that ended
	 * way back reads it anew as well, never only its sentence (Beh-B B1).
	 *
	 * @param string $print      The print of the chain of «Take over all».
	 * @param string $back_print The print of its way back the page showed (back_of()).
	 * @param bool   $confirmed  True only after the nonce of the form was checked.
	 * @return string|WP_Error The answer of the step.
	 */
	public static function back( $print, $back_print, $confirmed ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_transfer_all_unconfirmed', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
		}
		$lock = AB_MCP_Sync_Order::lock( self::LOCK, self::LOCK_TTL );
		if ( null === $lock ) {
			return new WP_Error( 'ab_mcp_transfer_all_busy', __( 'Nothing was written here: taking all back is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', 'alphabridge-mcp' ) );
		}
		try {
			return self::back_step( (string) $print, (string) $back_print );
		} finally {
			AB_MCP_Sync_Order::unlock( self::LOCK, $lock );
		}
	}

	/**
	 * The step of back(), the lock held.
	 *
	 * @param string $print      The print of the chain.
	 * @param string $back_print The print of its way back.
	 * @return string|WP_Error
	 */
	private static function back_step( $print, $back_print ) {
		$chains = self::chains();
		$me     = (int) get_current_user_id();
		$at     = null;
		foreach ( $chains as $i => $one ) {
			if ( null === $at && $me === (int) $one['user'] && hash_equals( (string) $one['print'], $print ) ) {
				$at = $i;
			}
		}
		if ( null === $at || self::open( self::halted( self::settle( $chains[ $at ] ) ) ) ) {
			return self::back_changed();
		}
		$chain = $chains[ $at ];
		$back  = is_array( $chain['back'] ?? null ) ? $chain['back'] : null;
		if ( null !== $back ) {
			// What a request that ended early left is cleared first, kept (A2).
			$cleared = self::back_assigned( $back, $me );
			if ( $cleared !== $back ) {
				$back                   = $cleared;
				$chain['back']          = $back;
				$chains[ $at ]['back']  = $back;
				self::save( $chains );
			}
		}
		// Only an open way back is the one of the click: an ended one with
		// the same print (its first run refused before it began) does not
		// swallow it, the click reads it anew (Beh-B B1).
		$ended = null !== $back && hash_equals( (string) $back['print'], $back_print ) && ! self::back_open( $back );
		if ( null === $back || ! hash_equals( (string) $back['print'], $back_print ) || $ended ) {
			foreach ( $chains as $one ) {
				if ( self::open( self::halted( self::settle( $one ) ) ) || self::back_open( $one['back'] ?? null ) ) {
					return self::other_back( self::back_open( $one['back'] ?? null ) ? $one['back'] : $one );
				}
			}
			if ( '' === $back_print ) {
				return self::ask( $chains, $at );
			}
			$shown = self::back_of( $chain );
			if ( $shown['open'] > 0 ) {
				/* translators: %d: run number. */
				return new WP_Error( 'ab_mcp_sync_run_open', sprintf( __( 'No. %d is not finished yet. Click Go on or Abort in its row below, then click Undo all again.', 'alphabridge-mcp' ), $shown['open'] ) );
			}
			if ( array() === $shown['runs'] || ! hash_equals( $shown['print'], $back_print ) ) {
				return $ended ? self::back_answer( $back ) : self::back_changed();
			}
			$now  = time();
			$back = array(
				'print' => $back_print,
				'begun' => $now,
				'moved' => $now,
				'held'  => '',
				'runs'  => array(),
			);
			foreach ( $shown['runs'] as $one ) {
				$back['runs'][] = $one + array(
					'way' => 0,
					'is'  => '',
				);
			}
			$chain['back'] = $back;
			$chains[ $at ] = $chain;
			// The entry stands before the first run goes back.
			self::save( $chains );
		}
		$answer = null;
		if ( self::back_open( $back ) ) {
			$keep                  = static function ( array $kept ) use ( &$chains, $at ): void {
				$chains[ $at ]['back'] = $kept;
				self::save( $chains );
			};
			list( $back, $answer ) = self::back_one( $back, $keep );
			$chain['back']         = $back;
			$chains[ $at ]         = $chain;
			self::save( $chains );
		}
		return is_wp_error( $answer ) ? $answer : self::back_answer( $back );
	}

	/**
	 * The answer of a step of the way back of all: how far it is, or how it
	 * ended.
	 *
	 * @param array $back The way back of the chain.
	 * @return string
	 */
	private static function back_answer( array $back ) {
		$said = self::back_said( $back );
		if ( self::back_open( $back ) ) {
			/* translators: 1: runs taken back, 2: runs of the click. */
			return sprintf( __( 'Undoing… %1$d of %2$d', 'alphabridge-mcp' ), $said['done'], $said['of'] );
		}
		/* translators: 1: how many are undone completely, 2: how many the click put live. */
		return '' !== (string) $back['held'] ? (string) $back['held'] : sprintf( __( 'Undone completely: %1$d of %2$d.', 'alphabridge-mcp' ), $said['whole'], $said['of'] );
	}

	/**
	 * The next run of an open way back of all, or of the Undo of «Put this
	 * state live» (the same function): taken back with the state of its
	 * plan and its steps as kept (entry_of()), in this order before
	 * anything is written on this site (P, A2): (1) the run holds begins,
	 * the time, kept; (2) its way back is begun (AB_MCP_Transfer::
	 * begin_run_back()), which writes nothing here; (3) way, its run, stands
	 * in it, kept; (4) only then it goes on (AB_MCP_Transfer::go_on()). A
	 * run whose way back stands in it and is not closed goes on with it.
	 * Where the calls or the time of this request ended before that way back
	 * did, the way back of all stays open and the next request goes on with
	 * it, but only where fewer of its steps are left than before; else it
	 * ends here, held (no request repeats the one before without an end).
	 * $keep keeps the way back each time ((1), (3)); where it gives a
	 * WP_Error back (the Undo, whose click this site did not keep; A2 after
	 * Codex at the end of P), nothing goes on and that is the answer.
	 *
	 * @param array    $back The way back of the chain.
	 * @param callable $keep Keeps the way back: function ( array $back ), a WP_Error where it was not kept.
	 * @return array{0:array,1:string|WP_Error|null} The way back and the answer of the step.
	 */
	private static function back_one( array $back, callable $keep ) {
		// A run whose way back began goes on first; then the youngest left.
		$order = array_keys( $back['runs'] );
		usort( $order, static fn( $a, $b ): int => ( (int) ( $back['runs'][ $b ]['way'] ?? 0 ) > 0 ) <=> ( (int) ( $back['runs'][ $a ]['way'] ?? 0 ) > 0 ) ?: $a <=> $b );
		foreach ( $order as $k ) {
			$one = $back['runs'][ $k ];
			if ( '' !== (string) $one['is'] ) {
				continue;
			}
			$way = (int) ( $one['way'] ?? 0 );
			if ( $way < 1 ) {
				// (1) The time its way back begins stands in it before that run is made.
				$back['runs'][ $k ]['begins'] = self::now();
				$back['moved']                = time();
				$kept                         = $keep( $back );
				if ( is_wp_error( $kept ) ) {
					unset( $back['runs'][ $k ]['begins'] );
					return array( $back, $kept );
				}
				$begun         = AB_MCP_Transfer::begin_run_back( (int) $one['run'], (string) $one['state'], true, $one['steps'] ?? null, $one['accept'] ?? null );
				$back['moved'] = time();
				if ( is_wp_error( $begun ) ) {
					// Refused before it began (M3): the way back of all ends here.
					unset( $back['runs'][ $k ]['begins'] );
					$back['held'] = $begun->get_error_message();
					$back['code'] = (string) $begun->get_error_code();
					return array( $back, $begun );
				}
				// (3) Its run stands in it before its steps write.
				$way                       = (int) $begun;
				$back['runs'][ $k ]['way'] = $way;
				$kept                      = $keep( $back );
				if ( is_wp_error( $kept ) ) {
					// Begun, not kept: it does not go on; the next step finds it by begins (back_assigned()).
					return array( $back, $kept );
				}
			}
			$before        = self::steps_left( $way );
			$answer        = AB_MCP_Transfer::go_on( $way );
			$back['moved'] = time();
			$closed        = AB_MCP_Sync_Run::get( $way );
			if ( is_array( $closed ) && in_array( (string) $closed['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
				$back['runs'][ $k ]['is'] = 'closed_reverted' === $closed['state'] ? 'back' : 'findings';
				return array( $back, null );
			}
			$left = is_array( $closed ) && ! is_wp_error( $answer ) ? self::steps_left( $way ) : null;
			if ( null !== $before && null !== $left && $left < $before ) {
				// It got on, only this request ended: the next one goes on with it.
				$back['held'] = '';
				$back['code'] = '';
				return array( $back, null );
			}
			// Its way back stays open: the way back of all ends here (M3).
			$back['held'] = is_wp_error( $answer ) ? $answer->get_error_message() : (string) $answer;
			$back['code'] = is_wp_error( $answer ) ? (string) $answer->get_error_code() : '';
			return array( $back, $answer );
		}
		return array( $back, null );
	}

	/**
	 * How many steps of a way back are left (planned); null where they do
	 * not read.
	 *
	 * @param int $way The way back.
	 * @return int|null
	 */
	private static function steps_left( $way ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $way );
		return is_array( $steps ) ? count( array_filter( $steps, static fn( $step ): bool => 'planned' === ( $step['state'] ?? null ) ) ) : null;
	}

	/**
	 * The way back with each run that holds begins and no way cleared (P,
	 * A2): its way entered where the person began it at begins or later (a
	 * run of the type revert whose plan names it first, as AB_MCP_Transfer::
	 * way_back_next() reads it), open or closed; a closed one counts as
	 * back_one() counts its end; begins dropped where none was made, so that
	 * it begins anew. A run that does not read leaves it as it is. Reads the
	 * runs, writes nothing.
	 *
	 * @param array $back The way back (runs).
	 * @param int   $user The person whose way back it is.
	 * @return array
	 */
	private static function back_assigned( array $back, $user ) {
		foreach ( (array) $back['runs'] as $k => $one ) {
			if ( '' !== (string) ( $one['is'] ?? '' ) ) {
				continue;
			}
			if ( (int) ( $one['way'] ?? 0 ) > 0 ) {
				// Its way back closed since (a request that ended, or its row): it counts.
				$closed = AB_MCP_Sync_Run::get( (int) $one['way'] );
				if ( is_array( $closed ) && in_array( (string) $closed['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
					$back['runs'][ $k ]['is'] = 'closed_reverted' === $closed['state'] ? 'back' : 'findings';
				}
				continue;
			}
			if ( empty( $one['begins'] ) ) {
				continue;
			}
			$run   = (int) $one['run'];
			$found = self::begun_since( (int) $user, (int) $one['begins'], static fn( array $way ): bool => 'revert' === $way['type'] && $run === (int) ( $way['plan']['reverts'][0] ?? 0 ) );
			if ( is_int( $found ) && $found > 0 ) {
				$back['runs'][ $k ]['way'] = $found;
				$closed                    = AB_MCP_Sync_Run::get( $found );
				if ( is_array( $closed ) && in_array( (string) $closed['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
					$back['runs'][ $k ]['is'] = 'closed_reverted' === $closed['state'] ? 'back' : 'findings';
				}
			} elseif ( 0 === $found ) {
				unset( $back['runs'][ $k ]['begins'] );
			}
		}
		return $back;
	}

	/* ------------------------------- the Undo of «Put this state live» (D) */

	/**
	 * One step of the Undo of a click of «Put this state live» (P, D, H1),
	 * the lock of the chains held by the caller (AB_MCP_Put_Live), for the
	 * person of the click. Its runs are those of every chain of the click
	 * (ran()), the youngest first, never another. First what a request that
	 * ended early left is cleared (A1 for the pieces of its chains, A2 for
	 * the runs of the Undo; where $keep does not keep that, the step ends
	 * there) and its chains end (no piece of them goes on);
	 * then an open run: one of the click is aborted (AB_MCP_Transfer::
	 * abort()), the way back of a run of the Undo goes on without what a
	 * person changed since it was planned (leave_out()), any other holds
	 * the Undo (code ab_mcp_sync_run_open, sentence 22) and nothing is taken
	 * back; then, in each step that finds no way back open (a request that
	 * ended may have kept a plan, and a person changed something since), the
	 * Undo reads its runs anew (backs()): those taken back stay as they
	 * went, each other with the state of its plan, and on a click of the
	 * person (the Undo does not go on by itself) also what the way back of a
	 * run left to take back (undo_plan()); then one run a step
	 * (back_one(), the function of «Take all back»). The runs of the
	 * entrance of the click ($more, N5 of «Pro-Klick») go back with them, by
	 * age among them, the youngest first, each with the numbers of $accept
	 * as given (F5 of «Pro-Klick»: the plan of its way back and its begin
	 * take them; a refusal is not tried again with others), and without the steps
	 * $changed names (what a person changed on the live site since: it stays
	 * as it is and counts as later, sentence 15).
	 *
	 * Where another request writes on the live site or fetches right now (a
	 * code of LOCKED), nothing failed: the Undo stays open and the next step tries
	 * again, for BUSY seconds since the first such try (busy, the time, in the
	 * Undo as kept); then it is held with that code until the next click,
	 * which begins that time anew, as any other step ends it.
	 *
	 * @param string     $put  The click.
	 * @param int        $user Its person.
	 * @param string     $seed The print of the click (the print of the Undo).
	 * @param array|null $back The Undo as kept; null before its first step.
	 * @param callable   $keep Keeps the Undo: function ( array $back ), a WP_Error where it was not kept (back_one()).
	 * @param int[]      $more   The runs the entrance of the click made (AB_MCP_Put_Live), none without it.
	 * @param array      $accept By run of $more, accept for its way back (AB_MCP_Put_Live: accept_back() of the entrance); none for a run without.
	 * @param callable|null $changed The steps of a run whose unit was changed on the live site since, by seq: function ( int $run_id ): array|null, null where that does not read (AB_MCP_Put_Live: changed_since() of the entrance); null for none.
	 * @param string     $busy The code of LOCKED that kept the caller from closing an open run of the person that holds the Undo up, '' for none.
	 * @return array{0:array,1:string|WP_Error|null} The Undo and the answer of the step.
	 */
	public static function put_back( $put, $user, $seed, $back, callable $keep, array $more = array(), array $accept = array(), $changed = null, $busy = '' ) {
		// The page sends only an open Undo by itself; any other step is a click.
		$click = ! self::back_open( $back );
		$since = $click ? 0 : (int) ( $back['busy'] ?? 0 );
		$back  = is_array( $back ) ? array_diff_key( $back, array( 'busy' => true ) + ( $click ? array( 'twice' => true ) : array() ) ) : null;
		$step  = self::undo_step( $put, $user, $seed, $back, $keep, $more, $accept, $changed, $click, $busy );
		if ( in_array( $step[0]['code'] ?? '', self::LOCKED, true ) ) {
			$since = $since > 0 ? $since : time();
			if ( time() - $since < self::BUSY ) {
				$step[0] = array_merge(
					$step[0],
					array(
						'busy' => $since,
						'held' => '',
						'code' => '',
					)
				);
			}
		}
		return $step;
	}

	/**
	 * The step of put_back(), without what holds where the live site is busy.
	 *
	 * @param string        $put     As put_back().
	 * @param int           $user    As put_back().
	 * @param string        $seed    As put_back().
	 * @param array|null    $back    As put_back(), without busy.
	 * @param callable      $keep    As put_back().
	 * @param int[]         $more    As put_back().
	 * @param array         $accept  As put_back().
	 * @param callable|null $changed As put_back().
	 * @param bool          $click   Whether the person clicked «Undo» for this step.
	 * @param string        $busy    As put_back().
	 * @return array{0:array,1:string|WP_Error|null}
	 */
	private static function undo_step( $put, $user, $seed, $back, callable $keep, array $more, array $accept, $changed, $click, $busy ) {
		AB_MCP_Transfer::load();
		$chains = self::chains();
		$ids    = array();
		$ended  = false;
		// What an earlier step read of the click stays: chains that do not read now end nothing.
		foreach ( array_merge( $more, (array) ( $back['ids'] ?? array() ), array_column( (array) ( $back['runs'] ?? array() ), 'run' ) ) as $id ) {
			$ids[ (int) $id ] = (int) $id;
		}
		unset( $ids[0] );
		foreach ( $chains as $i => $one ) {
			if ( '' === (string) $put || (string) $put !== (string) ( $one['put'] ?? '' ) ) {
				continue;
			}
			$one = self::assigned_kept( $chains, $i );
			$one = is_wp_error( $one ) ? $chains[ $i ] : $one;
			$one = self::settle( $one );
			foreach ( self::ran( $one ) as $id ) {
				$ids[ $id ] = $id;
			}
			if ( self::open( $one ) ) {
				// No piece of the click goes on after the Undo began (H1).
				$chains[ $i ]['moved'] = time() - self::FRESH;
				$ended                 = true;
			}
		}
		if ( $ended ) {
			self::save( $chains );
		}
		krsort( $ids );
		$ids  = array_values( $ids );
		$now  = time();
		$back = is_array( $back ) ? $back : array(
			'print'   => (string) $seed,
			'begun'   => $now,
			'moved'   => $now,
			'held'    => '',
			'code'    => '',
			'runs'    => array(),
			'gone'    => 0,
			'unread'  => 0,
			'already' => 0,
			'anew'    => true,
		);
		$cleared = self::back_assigned( $back, $user );
		if ( $cleared !== $back ) {
			$back = $cleared;
			$kept = $keep( $back );
			if ( is_wp_error( $kept ) ) {
				// Entered, not kept: no way back goes on (A2 of the closed confirmation, as back_one()).
				return array( $back, $kept );
			}
		}
		$open = AB_MCP_Sync_Run::open_run();
		if ( is_wp_error( $open ) ) {
			return array( self::undo_held( $back, $open->get_error_code(), count( $ids ) ), $open );
		}
		if ( is_array( $open ) ) {
			$id   = (int) $open['run_id'];
			$ways = array();
			foreach ( $back['runs'] as $one ) {
				$ways[ (int) ( $one['way'] ?? 0 ) ] = '' === (string) $one['is'] ? (int) $one['run'] : 0;
			}
			if ( in_array( $id, $ids, true ) ) {
				// An open run of the click is aborted; what its steps wrote goes back with it.
				$aborted = AB_MCP_Transfer::abort( $id );
				if ( is_wp_error( $aborted ) ) {
					return array( self::undo_held( $back, $aborted->get_error_code(), count( $ids ) ), $aborted );
				}
			} elseif ( ! empty( $ways[ $id ] ) ) {
				// The way back of a run of the Undo goes on; afterwards it reads
				// anew (undo_one()). Where what a person changed since is not
				// known or not left out, nothing goes on.
				$left = self::leave_out( $ways[ $id ], $id, $changed );
				if ( is_wp_error( $left ) ) {
					return array( self::undo_held( $back, $left->get_error_code(), count( $ids ) ), null );
				}
				return self::undo_one( $back, $keep, $ids, (string) $seed, $accept, $changed );
			} else {
				// Another run is open: nothing is taken back (sentence 22), or only
				// a lock kept the caller from closing it.
				return array( self::undo_held( $back, '' === $busy ? 'ab_mcp_sync_run_open' : $busy, count( $ids ) ), null );
			}
		}
		$back = self::undo_plan( $back, $ids, (string) $seed, $accept, $keep, $changed, $click );
		return self::back_open( $back ) ? self::undo_one( $back, $keep, $ids, (string) $seed, $accept, $changed ) : array( $back, null );
	}

	/**
	 * The open way back $way of $run without the steps whose unit a person
	 * changed on the live site since it was planned ($changed, asked again):
	 * each one not taken back yet is left out of it
	 * (AB_MCP_Sync_Revert::leave_out()).
	 *
	 * @param int           $run     The run of the click.
	 * @param int           $way     Its way back, open.
	 * @param callable|null $changed As put_back().
	 * @return true|WP_Error An error where $changed does not say or a step is not left out: the way back does not go on.
	 */
	private static function leave_out( $run, $way, $changed ) {
		$since = null === $changed ? array() : $changed( (int) $run );
		if ( null === $since ) {
			return new WP_Error( 'ab_mcp_sync_revert_unread', '' );
		}
		return array() === $since ? true : AB_MCP_Sync_Revert::leave_out( (int) $way, $since );
	}

	/**
	 * The plan of the Undo of a click over its runs not yet taken back
	 * (backs()): those taken back stay as they went, each other with the
	 * state of its plan and what that leaves out (later, by key: a later run
	 * wrote it, or a person changed it since), kept with $keep; held (sentence
	 * 22) where a run of the site is open, then nothing is planned.
	 *
	 * A run whose way back ended with something left to take back (steps it
	 * never began, as it was closed as checked, or one that may be tried
	 * again: AB_MCP_Sync_Revert::takes_back()) is planned again only on a
	 * click of the person ($click), never by itself, so that no step is tried
	 * without an end: the new entry of the run holds the one before (was),
	 * which stands again where a later plan finds nothing left. Where no run
	 * is left to go, again counts those runs, and the Undo is not at its end
	 * (AB_MCP_Put_Live::undo_locked()). Of these it plans once more by itself,
	 * at most once a click of the person (twice), where the old home page came
	 * back only behind the setting that names it (AB_MCP_Sync_Out::
	 * place_free()): then the setting goes, and with it the new home page.
	 *
	 * @param array    $back   The Undo.
	 * @param int[]    $ids    The runs of the click, the youngest first (put_back()).
	 * @param string   $seed   The print of the click.
	 * @param array    $accept As put_back().
	 * @param callable $keep   As put_back().
	 * @param callable|null $changed As put_back().
	 * @param bool     $click  Whether the person clicked «Undo» for this step.
	 * @return array The Undo.
	 */
	private static function undo_plan( array $back, array $ids, $seed, array $accept, callable $keep, $changed = null, $click = false ) {
		$done = array();
		$part = array();
		foreach ( $back['runs'] as $one ) {
			$ended = '' !== (string) $one['is'];
			$was   = $ended ? $one : ( $one['was'] ?? null );
			if ( null === $was ) {
				continue;
			}
			$done[ (int) $one['run'] ] = $was;
			if ( 'back' !== $was['is'] || isset( $was['steps'] ) ) {
				// Not back whole: whether it is planned in this step.
				$part[ (int) $one['run'] ] = $click || ! $ended;
			}
		}
		$plan = static fn( array $runs ): array => self::backs( array_values( array_intersect( $ids, $runs ) ), (string) $seed, array_intersect_key( $accept, array_flip( $ids ) ), $changed );
		$calc = $plan( array_diff( $ids, array_keys( $done ) ) );
		$more = $plan( array_keys( $part, true, true ) );
		if ( $calc['open'] + $more['open'] > 0 ) {
			return self::undo_held( $back, 'ab_mcp_sync_run_open', count( $ids ) );
		}
		$later = $calc['each'] + $more['each'];
		$again = (int) $more['unread'];
		$next  = array_merge( $calc['runs'], $more['runs'] );
		usort( $next, static fn( $a, $b ): int => (int) $b['run'] <=> (int) $a['run'] );
		if ( array() === $next ) {
			// Where a run began meanwhile (open), nothing is planned and nothing said.
			$rest = $plan( array_keys( $part, false, true ) );
			if ( array() !== $rest['runs'] && empty( $back['twice'] ) && AB_MCP_Sync_Out::place_free( $ids ) ) {
				// Once: the old home page is back only now.
				return self::undo_plan( array( 'twice' => true ) + $back, $ids, (string) $seed, $accept, $keep, $changed, true );
			}
			$again += count( $rest['runs'] ) + (int) $rest['unread'] + (int) $rest['open'];
		}
		$new = array();
		// No number of the preview goes into a run: its line counts what its way back did (undo_said()).
		foreach ( $next as $one ) {
			$run   = (int) $one['run'];
			$new[] = $one + array(
				'way' => 0,
				'is'  => '',
			) + array_filter(
				array(
					'later' => array_keys( $later[ $run ]['later'] ),
					'was'   => array_diff_key( $done[ $run ] ?? array(), array( 'was' => true ) ),
				)
			);
			unset( $later[ $run ], $done[ $run ] );
		}
		foreach ( array_intersect_key( $later, $done ) as $run => $each ) {
			// Nothing of it is planned again: what a person changed since stands in its entry.
			$done[ $run ]['later'] = array_keys( array_fill_keys( (array) ( $done[ $run ]['later'] ?? array() ), true ) + $each['later'] );
			unset( $later[ $run ] );
		}
		foreach ( $calc['past'] as $run ) {
			// Taken back before, not by this Undo: in it only where that left something or does not read (undo_said()).
			$result = self::undo_result( $run, array() );
			if ( null === $result || array() !== (array) $result['left'] + (array) ( $result['rest'] ?? array() ) ) {
				$done[ $run ] = array(
					'run'   => $run,
					'state' => '',
					'way'   => 0,
					'is'    => 'back',
				);
			}
		}
		$runs = array_merge( array_values( $done ), $new );
		$back = array_merge(
			$back,
			array(
				'ids'     => $ids,
				'runs'    => $runs,
				'gone'    => (int) $calc['gone'],
				'unread'  => (int) $calc['unread'],
				'already' => (int) $calc['already'],
				'again'   => $again,
				// A run whose every object a later run wrote, or a person changed
				// since, is not in runs: which they are (one_key()) still counts,
				// one of two runs once (a plugin made in one, switched on in the
				// next; undo_said()).
				'later'   => array_keys( array_replace( array(), ...array_column( $later, 'later' ) ) ),
				'held'    => '',
				'code'    => '',
				'left'    => 0,
				'moved'   => time(),
				'anew'    => false,
			)
		);
		$keep( $back );
		return $back;
	}

	/**
	 * One run of the Undo of a click (back_one()); where its way back ended,
	 * the runs left are planned anew (anew), each after the way back of the
	 * younger one ended: a plan made before reads what that way back changed
	 * no more (a font file whose faces go back only then; A after Codex on
	 * 107682e2). That is the rule of its end as well (the steering
	 * 20.12.2026, «bau-undo-ende»): where the way back of its last run
	 * ended, the Undo plans anew at once, in the same step (undo_plan(),
	 * nothing begun), so it ends only where that plan has no run left, and
	 * an Undo without such a run ends in that step as before; a run the
	 * fresh plan takes goes back from the next step on.
	 *
	 * @param array    $back   The Undo.
	 * @param callable $keep   As put_back().
	 * @param int[]    $ids    The runs of the click, the youngest first (put_back()).
	 * @param string   $seed   The print of the click.
	 * @param array    $accept As put_back().
	 * @param callable|null $changed As put_back().
	 * @return array{0:array,1:string|WP_Error|null}
	 */
	private static function undo_one( array $back, callable $keep, array $ids, $seed, array $accept, $changed = null ) {
		$ended = count( array_filter( (array) $back['runs'], static fn( $one ): bool => '' !== (string) ( $one['is'] ?? '' ) ) );
		$step  = self::back_one( $back, $keep );
		if ( count( array_filter( (array) $step[0]['runs'], static fn( $one ): bool => '' !== (string) ( $one['is'] ?? '' ) ) ) > $ended ) {
			$step[0]['anew'] = true;
			if ( null === $step[1] && ! self::back_open( $step[0] ) ) {
				$step[0] = self::undo_plan( $step[0], $ids, (string) $seed, $accept, $keep, $changed );
			}
		}
		return $step;
	}

	/**
	 * The Undo held with $code, its step at an end; before it read its runs,
	 * left, how many runs of the click it did not take back.
	 *
	 * @param array  $back The Undo.
	 * @param string $code Why.
	 * @param int    $left The runs of the click.
	 * @return array
	 */
	private static function undo_held( array $back, $code, $left ) {
		$back['held']  = 'held';
		$back['code']  = (string) $code;
		$back['moved'] = time();
		$back['left']  = array() === $back['runs'] ? (int) $left : 0;
		return $back;
	}

	/**
	 * Where the Undo of a click stands, for its line (P, D): open (it goes
	 * on), of (its runs), done (taken back), pending (not yet), held and
	 * code (why it stopped: ab_mcp_sync_run_open for sentence 22,
	 * one of LOCKED where another request held a lock, put_back()), and the
	 * numbers of its end: changed and later (sentence 15), gone (23), rest
	 * (25), unread and findings (26; findings of a run that changed or rest
	 * do not explain). The numbers of its runs have one source, what their
	 * ways back did (the rule of the steering after Codex on ce0127a3),
	 * never the preview, not even in part: for a run whose way back ended,
	 * the result of its run (AB_MCP_Transfer::result(), as back_said()):
	 * changed, each object its way back left as it is now, whole or in the
	 * parts that changed, because a person changed it since or a later run
	 * wrote it (left of the result, by its key: changed), each once over all
	 * runs of the click, also beside later; rest, the images
	 * that stay, only where the Undo took all else of the click back
	 * (all_else_back()): anything that stays may use them; files, how many of
	 * those are no images (a PDF); findings, every
	 * other object that stays: what the way back
	 * could not take back for any other reason, or for one that is not known,
	 * as in an Undo an older version kept (left, else than changed; it wins
	 * over changed in another run), a rest that is no such image (a page changed
	 * since, a menu item; with the way to «Takeover»), and a run whose way
	 * back did not close as taken back where nothing of that explains it;
	 * unread, beside the runs whose plan did not read, each run whose result
	 * does not read now: what stayed of it is not known, so the Undo is not
	 * said as whole (sentence 14).
	 * A run of the code (its units under code.units, objects empty) counts
	 * each unit by its name as an object (AB_MCP_Transfer::result_of(), by
	 * its steps that write on this site): a plugin its way back left out (a
	 * later run wrote it) as changed, one taken back whole as nothing. A
	 * run not taken back counts
	 * only as pending; later only for the runs not in the Undo (each of
	 * their objects a later run wrote, or a person changed since), without
	 * what counts as changed already (a plugin made in one run, which went
	 * back without it, and switched on in the next); an Undo an older
	 * version kept holds only how many. Reads only.
	 *
	 * @param array|null $back The Undo as kept.
	 * @return array
	 */
	public static function undo_said( $back ) {
		$out = array(
			'open'     => false,
			'of'       => 0,
			'done'     => 0,
			'pending'  => 0,
			'held'     => false,
			'code'     => '',
			'changed'  => 0,
			'later'    => 0,
			'gone'     => 0,
			'rest'     => 0,
			'files'    => 0,
			'unread'   => 0,
			'findings' => 0,
			'moved'    => 0,
		);
		if ( ! is_array( $back ) ) {
			return $out;
		}
		$out['open']   = self::back_open( $back );
		$out['held']   = '' !== (string) ( $back['held'] ?? '' );
		$out['code']   = (string) ( $back['code'] ?? '' );
		$out['gone']   = (int) ( $back['gone'] ?? 0 );
		$out['unread'] = (int) ( $back['unread'] ?? 0 );
		$out['moved']  = (int) ( $back['moved'] ?? 0 );
		$left          = array();
		foreach ( (array) ( $back['runs'] ?? array() ) as $one ) {
			$is      = (string) ( $one['is'] ?? '' );
			$result  = '' === $is ? null : self::undo_result( (int) ( $one['run'] ?? 0 ), (array) ( $one['later'] ?? array() ) );
			$stays   = is_array( $result ) ? (array) $result['left'] : array();
			$rest    = is_array( $result ) ? (int) ( $result['images'] ?? 0 ) : 0;
			$other   = is_array( $result ) ? max( 0, count( (array) ( $result['rest'] ?? array() ) ) - $rest ) : 0;
			foreach ( $stays as $key => $why ) {
				$left[ $key ] = 'changed' === ( $left[ $key ] ?? 'changed' ) ? $why : $left[ $key ];
			}

			$own              = count( $stays ) + $rest + $other;
			$out['of']       += 1;
			$out['done']     += '' === $is ? 0 : 1;
			$out['pending']  += '' === $is ? 1 : 0;
			$out['rest']     += $rest;
			$out['files']    += is_array( $result ) ? (int) ( $result['files'] ?? 0 ) : 0;
			$out['unread']   += '' !== $is && null === $result ? 1 : 0;
			$out['findings'] += $other + ( 'findings' === $is && null !== $result && 0 === $own ? 1 : 0 );
		}
		if ( $out['rest'] > 0 && ! self::all_else_back( (array) ( $back['ids'] ?? array_column( (array) ( $back['runs'] ?? array() ), 'run' ) ) ) ) {
			$out['findings'] += $out['rest'];
			$out['rest']      = 0;
		}
		$later            = $back['later'] ?? 0;
		$out['changed']   = count( array_keys( $left, 'changed', true ) );
		$out['findings'] += count( $left ) - $out['changed'];
		$out['later']     = is_array( $later ) ? count( array_diff_key( array_fill_keys( $later, true ), $left ) ) : (int) $later;
		// Held before it read its runs: every run of the click is left.
		$out['pending'] += array() === (array) ( $back['runs'] ?? array() ) ? (int) ( $back['left'] ?? 0 ) : 0;
		return $out;
	}

	/**
	 * Whether it is proven that nothing of these runs stays on this site but
	 * new images: only then nothing uses an image any more. Proven where each
	 * run went back but for its images, each step of it and of its ways back
	 * is there (numbered from 1 without a gap) and reads, and each of the run
	 * and each that counts as taken back (AB_MCP_Sync_Revert::takes_back();
	 * not one a later way back made up for) is done. Whatever else stays may
	 * use an image (a draft, a post a plugin changed as it was published, one
	 * a person edited since, also one of another round), and what a step in
	 * any other state left is not known. Reads only.
	 *
	 * @param int[] $ids Runs of a click.
	 * @return bool
	 */
	private static function all_else_back( array $ids ) {
		foreach ( $ids as $id ) {
			$result = self::undo_result( (int) $id, array() );
			$backs  = null === $result ? null : AB_MCP_Sync_Run::reverts_of( (int) $id );
			if ( ! is_array( $backs ) || count( (array) $result['left'] ) + count( (array) $result['rest'] ) > (int) $result['images'] ) {
				return false;
			}
			foreach ( array_merge( array( array( 'run_id' => $id ) ), $backs ) as $i => $way ) {
				$steps = AB_MCP_Sync_Run::steps( (int) $way['run_id'] );
				if ( ! is_array( $steps ) || array() !== array_column( $steps, 'unread' ) || range( 1, max( 1, count( $steps ) ) ) !== array_keys( array_column( $steps, null, 'seq' ) ) ) {
					return false;
				}
				foreach ( $steps as $step ) {
					if ( 'done' !== $step['state'] && ( 0 === $i || AB_MCP_Sync_Revert::takes_back( $way, $step ) ) ) {
						return false;
					}
				}
			}
		}
		return true;
	}

	/**
	 * The result of a run whose way back in the Undo ended (undo_said()),
	 * as its row says it (AB_MCP_Transfer::result()); null where it does not
	 * read (the run then counts as unread).
	 *
	 * @param int   $run_id The run.
	 * @param array $later  What the plan of its way back left out, by key (undo_plan()).
	 * @return array|null
	 */
	private static function undo_result( $run_id, array $later ) {
		if ( $run_id < 1 || ! class_exists( 'AB_MCP_Sync_Run' ) ) {
			return null;
		}
		$run    = AB_MCP_Sync_Run::get( $run_id );
		$result = is_array( $run ) ? AB_MCP_Transfer::result( $run + array( 'kept' => true, 'later' => $later ) ) : null;
		return is_array( $result ) && 'unread' !== ( $result['state'] ?? 'unread' ) ? $result : null;
	}

	/**
	 * Whether a way back of all is open: not held, a run left or the live
	 * site busy as it began (put_back()), its last step less than FRESH
	 * seconds ago (M2, the same rule as forward).
	 *
	 * @param mixed $back The way back of a chain, or null.
	 * @return bool
	 */
	private static function back_open( $back ) {
		if ( ! is_array( $back ) || '' !== (string) ( $back['held'] ?? '' ) || time() - (int) ( $back['moved'] ?? 0 ) >= self::FRESH ) {
			return false;
		}
		foreach ( (array) ( $back['runs'] ?? array() ) as $one ) {
			if ( '' === (string) ( $one['is'] ?? '' ) ) {
				return true;
			}
		}
		return ! empty( $back['busy'] );
	}

	/**
	 * What «Take all back» of a chain takes now (the block under an ended
	 * chain, and the first click compares with it): the runs this takeover
	 * of all kept in its entry, the youngest first, each with the state of
	 * the plan of its whole way back (AB_MCP_Sync_Revert::plan_for_person()
	 * without steps; entry_of()), and the sum of those plans (M3, (iv)):
	 * whole, an object that goes back as it was (will back, out, in or into
	 * the trash) where the live version is still the one this run wrote
	 * (as_written()); trash, those of them that go into the trash; changed,
	 * every other object of the plans, which the way back leaves as it is
	 * now whole or in the parts that changed; rest, new images that stay;
	 * each object once over the steps of its run (goes()); later, objects a
	 * later run wrote since (later_of()), each once by its
	 * pair, also one its run made and hung under its post in two steps
	 * (Beh-C M3): the way back of all leaves them out (Beh-A A2), the run
	 * goes back with the steps of the others, and a run with none left is
	 * not in it.
	 * Runs not in it, each counted: gone (backups no longer kept), already
	 * (taken back already), unread (the plan does not read). open, a run
	 * of the site that is open (N6), then nothing is planned. until, the
	 * earliest end of the backups of the runs in it. print, over the print
	 * of the chain, the runs, their states and steps. Reads only.
	 *
	 * @param array $chain The chain.
	 * @return array runs, whole, trash, changed, rest, later, gone, already, unread, open, until, print.
	 */
	private static function back_of( array $chain ) {
		return array_diff_key(
			self::backs( self::ran( $chain ), (string) $chain['print'] ),
			array(
				'each' => true,
				'past' => true,
			)
		);
	}

	/**
	 * The calculation of back_of() over a list of runs, the youngest first
	 * (P, D): «Take all back» of a chain passes its runs, the Undo of «Put
	 * this state live» the runs of every chain of its click; each counts
	 * as back_of() says, its print over $seed and the runs. each, by run,
	 * changed and rest (how many) and later (which, by key) of that run; the
	 * Undo reads only later of a run that is not in runs (undo_said()). A run
	 * of $accept plans its way back with that accept, and its entry holds it
	 * for the begin (F5 of «Pro-Klick»). The steps $changed names of a run
	 * are left out as those of later_of() are, and count with them: a person
	 * changed what they wrote on the live site since. Where the plan of such
	 * a run finds no step at all although one is not taken back
	 * (AB_MCP_Sync_Revert::reach()), they count too, never as taken back
	 * already; where that does not read, or $changed gives null, the run
	 * counts as unread and is not planned, as what a person changed is not
	 * known.
	 *
	 * @param int[]  $ids    The runs, the youngest first.
	 * @param string $seed   What the print begins with (the print of the chain or of the click).
	 * @param array  $accept By run, accept for its way back, as given; none for a run without.
	 * @param callable|null $changed As put_back(); null for «Take all back».
	 * @return array back_of() with each and past (the runs already counts).
	 */
	private static function backs( array $ids, $seed, array $accept = array(), $changed = null ) {
		$out = array(
			'runs'    => array(),
			'whole'   => 0,
			'trash'   => 0,
			'changed' => 0,
			'rest'    => 0,
			'later'   => 0,
			'gone'    => 0,
			'already' => 0,
			'unread'  => 0,
			'open'    => 0,
			'until'   => 0,
			'print'   => '',
			'each'    => array(),
			'past'    => array(),
		);
		$run = array() === $ids ? null : AB_MCP_Sync_Run::open_run();
		if ( is_array( $run ) || is_wp_error( $run ) ) {
			$out['open']   = is_array( $run ) ? (int) $run['run_id'] : 0;
			$out['unread'] = is_array( $run ) ? 0 : count( $ids );
			return $out;
		}
		$keep   = array() === $ids ? null : AB_MCP_Sync_Schema::backup_rows();
		$source = null;
		$again  = array();
		foreach ( $ids as $id ) {
			$run = AB_MCP_Sync_Run::get( $id );
			if ( ! is_array( $run ) ) {
				++$out['unread'];
				continue;
			}
			if ( 'gone' === AB_MCP_Transfer::backups( $run, $keep )['state'] ) {
				++$out['gone'];
				continue;
			}
			$with  = isset( $accept[ $id ] ) ? array( 'accept' => $accept[ $id ] ) : array();
			$plan  = AB_MCP_Sync_Revert::plan_for_person( array( 'run_id' => $id ) + $with );
			$since = null === $changed ? array() : $changed( $id );
			$units = array_column( array_filter( (array) ( $run['plan']['code']['units'] ?? array() ), 'is_array' ), null, 'seq' );
			// A number that is no step of the plan of the run names nothing.
			$since = null === $since ? null : array_intersect_key( $since, $units + array_column( array_filter( (array) ( $run['plan']['objects'] ?? array() ), 'is_array' ), null, 'seq' ) );
			// What a step left out counts as: its unit of the code (also a stage of it), else its pair, else itself.
			$as = static fn( int $seq, int $pair ) => AB_MCP_Transfer::one_key( isset( $units[ $seq ] ) ? (string) ( $units[ $seq ]['kind'] ?? '' ) . ' ' . (string) ( $units[ $seq ]['ref'] ?? '' ) : null, $pair, 'seq:' . $id . ':' . $seq );
			// Where the plan finds no step, what of the run is not taken back yet: nothing, or unread where it does not read.
			$left = array() !== $since && is_wp_error( $plan ) && 'ab_mcp_sync_revert_nothing' === $plan->get_error_code() ? ( AB_MCP_Sync_Revert::reach( $run )['back'] ?? 'unread' ) : 'nothing';
			if ( 'unread' === $left || ( null === $since && ( 'nothing' !== $left || ! is_wp_error( $plan ) ) ) ) {
				++$out['unread'];
				continue;
			}
			if ( 'nothing' !== $left ) {
				$out['each'][ $id ] = array(
					'changed' => 0,
					'rest'    => 0,
					'later'   => array_fill_keys( array_map( static fn( $seq ) => $as( (int) $seq, 0 ), array_keys( $since ) ), true ),
				);
				continue;
			}
			$later = is_wp_error( $plan ) ? array() : self::later_of( $id, $plan ) + $since;
			$entry = is_wp_error( $plan ) ? $plan : self::entry_of( $id, $plan, $later, $with );
			if ( is_wp_error( $entry ) ) {
				if ( 'ab_mcp_sync_revert_nothing' === $entry->get_error_code() ) {
					++$out['already'];
					$out['past'][] = (int) $id;
				} else {
					++$out['unread'];
				}
				continue;
			}
			$objects = array();
			$each    = array(
				'changed' => 0,
				'rest'    => 0,
				'later'   => array(),
			);
			foreach ( (array) $plan['shown'] as $item ) {
				if ( isset( $later[ (int) $item['seq'] ] ) ) {
					$key                   = $as( (int) $item['seq'], (int) ( $item['pair_id'] ?? 0 ) );
					$again[ $key ]         = true;
					$each['later'][ $key ] = true;
					continue;
				}
				$key             = (int) ( $item['pair_id'] ?? 0 ) > 0 ? 'pair:' . (int) $item['pair_id'] : 'seq:' . (int) $item['seq'];
				$objects[ $key ] = max( $objects[ $key ] ?? 0, self::goes( $run, $item, $source ) );
			}
			foreach ( $objects as $goes ) {
				$out['whole']    += $goes < 2 ? 1 : 0;
				$out['trash']    += 1 === $goes ? 1 : 0;
				$out['changed']  += 2 === $goes ? 1 : 0;
				$out['rest']     += 3 === $goes ? 1 : 0;
				$each['changed'] += 2 === $goes ? 1 : 0;
				$each['rest']    += 3 === $goes ? 1 : 0;
			}
			$out['each'][ $id ] = $each;
			if ( null === $entry ) {
				continue;
			}
			$out['runs'][] = $entry;
			$until         = (int) $run['keep_until'];
			$out['until']  = $until > 0 && ( 0 === $out['until'] || $until < $out['until'] ) ? $until : $out['until'];
		}
		$out['later'] = count( $again );
		$out['print'] = hash( 'sha256', (string) wp_json_encode( array( (string) $seed, $out['runs'] ) ) );
		return $out;
	}

	/**
	 * How a step of a plan of the way back counts in back_of(): 0 whole, 1
	 * whole into the trash, 2 changed since, 3 a new object that stays (a
	 * rest). The steps of one object count once, as the highest of them
	 * (back_of()): a new image its run made and hung under its post in two
	 * steps stays, so it does not count as going back whole as well (free#195
	 * P2-2).
	 *
	 * @param array      $run    The run.
	 * @param array      $item   A step as the plan shows it.
	 * @param array|null $source The source of this site (as_written()).
	 * @return int
	 */
	private static function goes( array $run, array $item, &$source ) {
		$will = (string) ( $item['will'] ?? '' );
		if ( 'rest' === $will ) {
			return 3;
		}
		if ( in_array( $will, array( 'back', AB_MCP_Sync_Revert::OUT, AB_MCP_Sync_Revert::IN, AB_MCP_Sync_Revert::TRASH ), true ) && self::as_written( $run, $item, $source ) ) {
			return AB_MCP_Sync_Revert::TRASH === $will ? 1 : 0;
		}
		return 2;
	}

	/**
	 * The steps of a plan of the way back of $run_id whose object a later
	 * run wrote since: its pair is there and names a later run as its
	 * last_run (a run of the tool, or a takeover of one piece). Its way back
	 * is that of the later run; the way back of all leaves it out, so it
	 * neither takes back what that run wrote nor marks its pair (Beh-A A2).
	 * Only a run made after $run_id is later: a pair that names an earlier
	 * one (a removal of Pro sets its pair unclear and keeps the run before)
	 * goes back with $run_id (A after Codex on 107682e2).
	 *
	 * @param int   $run_id The run.
	 * @param array $plan   Its plan (AB_MCP_Sync_Revert::plan_for_person()).
	 * @return array<int,true> By the seq of the step.
	 */
	private static function later_of( $run_id, array $plan ) {
		$later = array();
		foreach ( (array) $plan['shown'] as $item ) {
			$pair = (int) ( $item['pair_id'] ?? 0 ) > 0 ? AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] ) : null;
			if ( is_array( $pair ) && (int) ( $pair['last_run'] ?? 0 ) > (int) $run_id ) {
				$later[ (int) $item['seq'] ] = true;
			}
		}
		return $later;
	}

	/**
	 * The entry of a run in the way back of all (back_of()): the run and
	 * the state of the plan its click begins; where a later run wrote some
	 * of its objects since (later_of()), steps, the seqs of the others, with
	 * the state of their plan (AB_MCP_Sync_Revert::plan_for_person() with
	 * steps, as AB_MCP_Transfer::take_run_back() begins it). Null where a
	 * later run wrote each; the refusal where that plan does not read. With
	 * accept (backs()), the entry holds it for the begin of its way back.
	 *
	 * @param int             $run_id The run.
	 * @param array           $plan   Its whole plan.
	 * @param array<int,true> $later  later_of().
	 * @param array           $with   accept of the run (backs()), or none.
	 * @return array|null|WP_Error run, state, steps (only with later), accept (only with it).
	 */
	private static function entry_of( $run_id, array $plan, array $later, array $with = array() ) {
		if ( array() === $later ) {
			return array(
				'run'   => (int) $run_id,
				'state' => (string) $plan['state'],
			) + $with;
		}
		$steps = array();
		foreach ( (array) $plan['items'] as $item ) {
			if ( ! isset( $later[ (int) $item['forward_seq'] ] ) ) {
				$steps[] = (int) $item['forward_seq'];
			}
		}
		if ( array() === $steps ) {
			return null;
		}
		sort( $steps );
		$part = AB_MCP_Sync_Revert::plan_for_person(
			array(
				'run_id' => (int) $run_id,
				'steps'  => $steps,
			) + $with
		);
		return is_wp_error( $part ) ? $part : array(
			'run'   => (int) $run_id,
			'state' => (string) $part['state'],
			'steps' => $steps,
		) + $with;
	}

	/**
	 * The runs a chain kept in its entry, the youngest first, never another;
	 * for a piece with begins and without a run (a request that ended before
	 * its run stood in it, A1) the run assigned() would enter. The run of a
	 * piece that waits wrote nothing, but where it left a draft (wrote): only
	 * with $all. Reads only.
	 *
	 * @param array $chain The chain.
	 * @param bool  $all   Whether also those of the pieces that wait.
	 * @return int[]
	 */
	private static function ran( array $chain, $all = false ) {
		$ids = array();
		foreach ( $chain['goes'] as $piece ) {
			if ( ! $all && 'waits' === (string) ( $piece['is'] ?? '' ) && empty( $piece['wrote'] ) ) {
				continue;
			}
			$id = (int) ( $piece['run'] ?? 0 );
			if ( $id < 1 && ! empty( $piece['begins'] ) ) {
				$found = self::run_of( $chain, $piece );
				$id    = is_int( $found ) ? $found : 0;
			}
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		krsort( $ids );
		return array_values( $ids );
	}

	/* ------------------------- what a request that ended early left (A1, A2) */

	/**
	 * The chain with each piece that holds begins and no run cleared (P,
	 * A1): its run entered, or begins dropped where none was made, so that
	 * it begins anew. A run that does not read leaves the piece as it is
	 * (one() then begins nothing for it). Reads the runs, writes nothing.
	 *
	 * @param array $chain The chain.
	 * @return array
	 */
	private static function assigned( array $chain ) {
		foreach ( $chain['goes'] as $k => $piece ) {
			if ( (int) ( $piece['run'] ?? 0 ) > 0 || empty( $piece['begins'] ) ) {
				continue;
			}
			$found = self::run_of( $chain, $piece );
			if ( is_int( $found ) && $found > 0 ) {
				$chain['goes'][ $k ]['run'] = $found;
			} elseif ( 0 === $found ) {
				unset( $chain['goes'][ $k ]['begins'] );
			}
		}
		return $chain;
	}

	/**
	 * assigned() for the chain at $i, kept where it changed, before anything
	 * goes on with the run it entered (A1); not kept, that run is closed and
	 * nothing goes on (unkept()).
	 *
	 * @param array[] $chains The chains; the one at $i as assigned() gives it.
	 * @param int     $i      The place of the chain.
	 * @return array|WP_Error The chain.
	 */
	private static function assigned_kept( array &$chains, $i ) {
		$chain = self::assigned( $chains[ $i ] );
		if ( $chain !== $chains[ $i ] ) {
			$found        = array_diff( array_column( $chain['goes'], 'run' ), array_column( $chains[ $i ]['goes'], 'run' ) );
			$chains[ $i ] = $chain;
			if ( ! self::save( $chains ) ) {
				return self::unkept( (int) end( $found ) );
			}
		}
		return $chain;
	}

	/**
	 * The run of a piece that holds begins (A1): the takeover of one piece
	 * of the person of the chain (begun on the page, AB_MCP_Sync_AI_Run::
	 * of_person()) whose plan names the chain that began it (chain, its
	 * print, one()), the report of the chain and the piece
	 * (its single_item; with a choice as well), made at begins or later,
	 * open or closed; 0 for none. One the person made in the row of the piece
	 * names no chain and is never that run.
	 *
	 * @param array $chain The chain.
	 * @param array $piece The piece.
	 * @return int|WP_Error
	 */
	private static function run_of( array $chain, array $piece ) {
		return self::begun_since( (int) $chain['user'], (int) $piece['begins'], static fn( array $run ): bool => self::ours( $run, $chain, $piece ) );
	}

	/**
	 * Whether $run is the run of a piece of the chain that holds begins
	 * (run_of()).
	 *
	 * @param array $run   The run.
	 * @param array $chain The chain.
	 * @param array $piece The piece, with begins.
	 * @return bool
	 */
	private static function ours( array $run, array $chain, array $piece ) {
		return 'push' === $run['type'] && (int) $run['user_id'] === (int) $chain['user'] && AB_MCP_Sync_AI_Run::of_person( $run )
			&& (int) $run['created'] >= (int) ( $piece['begins'] ?? PHP_INT_MAX )
			&& (string) $chain['print'] === (string) ( $run['plan']['chain'] ?? '' )
			&& (string) $chain['report_id'] === (string) ( $run['plan']['report_id'] ?? '' )
			&& isset( $run['plan']['selection']['single_item'] ) && (int) $piece['n'] === (int) $run['plan']['selection']['single_item'];
	}

	/**
	 * The oldest run of $user made at $begins or later that $match accepts:
	 * the one a request that ended early left (A1, A2), read over the runs
	 * of the site, the newest first, until one made before $begins
	 * (AB_MCP_Sync_Run::page(), as AB_MCP_Transfer::taken() reads them); 0
	 * for none. Only one made at most LOCK_TTL after $begins: the step that
	 * kept begins makes its run while it holds the lock of the chains, so a
	 * run made later (the row of the piece taken over by hand) is never
	 * that run (A1 after Codex at the end of P). Also for the run a step
	 * of the entrance of «Put this state live» began (AB_MCP_Put_Live, N2
	 * of «Pro-Klick»). Reads only.
	 *
	 * @param int      $user   The person.
	 * @param int      $begins When it began.
	 * @param callable $match  Whether a run of the person is the one.
	 * @return int|WP_Error
	 */
	public static function begun_since( $user, $begins, callable $match ) {
		AB_MCP_Transfer::load();
		$found = 0;
		$after = 0;
		for ( $read = 0; $read < AB_MCP_Transfer::RESULT_RUNS; $read += 200 ) {
			$page = AB_MCP_Sync_Run::page( $after, 200 );
			if ( ! is_array( $page ) ) {
				return is_wp_error( $page ) ? $page : 0;
			}
			foreach ( $page['runs'] as $run ) {
				if ( (int) $run['created'] < (int) $begins ) {
					return $found;
				}
				if ( (int) $run['created'] - (int) $begins <= self::LOCK_TTL && (int) $run['user_id'] === (int) $user && AB_MCP_Sync_AI_Run::of_person( $run ) && $match( $run ) ) {
					$found = (int) $run['run_id'];
				}
			}
			if ( null === $page['next'] ) {
				break;
			}
			$after = (int) $page['next'];
		}
		return $found;
	}

	/**
	 * The time a piece or a way back begins (begins): the time of the site,
	 * as the created of a run is where no clock of the store is set.
	 *
	 * @return int
	 */
	private static function now() {
		return time();
	}

	/**
	 * Whether the object of a step of a plan of the way back is on this
	 * site as $run wrote it: the hash of the live object now is the target
	 * of the step (its parts.object.target), what the engine compares
	 * before it takes a new object out (take_out()). A pair discarded since
	 * is no reason against it, as the engine takes the object out without
	 * it (Beh-A A1); one a later run wrote is left out before (later_of()).
	 * Where one does not read (the step, the pair, the live object): false.
	 *
	 * @param array      $run    The run.
	 * @param array      $item   A step as the plan shows it.
	 * @param array|null $source The source of this site (AB_MCP_Sync_Inventory::source()), read once.
	 * @return bool
	 */
	private static function as_written( array $run, array $item, &$source ) {
		$pair   = (int) ( $item['pair_id'] ?? 0 ) > 0 ? AB_MCP_Sync_Pairs::get( (int) $item['pair_id'] ) : null;
		$step   = AB_MCP_Sync_Run::step( (int) $run['run_id'], (int) ( $item['seq'] ?? 0 ) );
		$target = is_array( $step ) ? (string) ( $step['parts']['object']['target'] ?? '' ) : '';
		if ( is_wp_error( $pair ) || '' === $target || ! AB_MCP_Sync_Engine::is_ref( $item['live_ref'] ?? null ) ) {
			return false;
		}
		$writer = AB_MCP_Sync_Engine::writer_of( array( 'object' => (array) ( $step['parts']['object'] ?? array() ) ) );
		if ( null === $source ) {
			$partner = AB_MCP_Sync_Anchor::partner();
			$source  = is_wp_error( $partner ) ? array() : AB_MCP_Sync_Inventory::source( array( home_url(), (string) $partner ), AB_MCP_Sync_Inventory::BUDGET );
		}
		// The ref as its writer takes it, a name as well (live_of(); A after Codex on 107682e2).
		$hash = null === $writer || ! is_array( $source ) || array() === $source ? null : $writer::live_hash( AB_MCP_Sync_Engine::live_of( $writer, $item['live_ref'] ), AB_MCP_Sync_Acf::source( $source, $step['parts']['object'] ) );
		return is_string( $hash ) && hash_equals( $target, $hash );
	}

	/**
	 * What a way back of all did, from the results of its runs (AB_MCP_
	 * Transfer::result()), never from its preview ((iv)): whole, runs taken
	 * back with nothing left; part, those that went back only in part; rest,
	 * new images that stay; not, runs not taken back; done, runs whose way
	 * back ended; of, its runs; stays, the other rests, new pages and posts
	 * that stay (changed on the live site since), never said as images
	 * (Beh-A A3).
	 *
	 * @param array $back The way back of a chain.
	 * @return array{whole:int,part:int,rest:int,not:int,done:int,of:int,stays:int}
	 */
	private static function back_said( array $back ) {
		$out = array(
			'whole' => 0,
			'part'  => 0,
			'rest'  => 0,
			'not'   => 0,
			'done'  => 0,
			'of'    => count( (array) $back['runs'] ),
			'stays' => 0,
		);
		foreach ( (array) $back['runs'] as $one ) {
			$out['done'] += '' === (string) $one['is'] ? 0 : 1;
			$run          = AB_MCP_Sync_Run::get( (int) $one['run'] );
			$result       = is_array( $run ) ? AB_MCP_Transfer::result( $run + array( 'kept' => true ) ) : array( 'state' => 'unread' );
			$rest         = (array) ( $result['rest'] ?? array() );
			$out['whole'] += 'back' === $result['state'] && array() === $rest ? 1 : 0;
			$out['part']  += 'partly' === $result['state'] ? 1 : 0;
			$out['not']   += in_array( $result['state'], array( 'back', 'partly' ), true ) ? 0 : 1;
			$images        = (int) ( $result['images'] ?? 0 );
			$out['rest']  += $images;
			$out['stays'] += count( $rest ) - $images;
		}
		return $out;
	}

	/**
	 * «Take all back» of a chain as the page shows it (back_html() of the
	 * view): open, how far an open way back of all is (done, of, its
	 * print, moved); held and said (back_said()) of one that ended; and,
	 * for the person whose chain it is and while none is open, preview,
	 * what a click takes back now (back_of()), or ask where the page shows
	 * its button without numbers (older()). Null for a chain without a
	 * run.
	 *
	 * @param array $chain   The chain, settled and ended.
	 * @param bool  $mine    Whether it is the chain of the person who reads.
	 * @param bool  $preview Whether it computes preview; else ask, the button without numbers (older()).
	 * @return array|null
	 */
	private static function back_status( array $chain, $mine, $preview = true ) {
		if ( array() === self::ran( $chain ) ) {
			return null;
		}
		$back = is_array( $chain['back'] ?? null ) ? $chain['back'] : null;
		$out  = array(
			'open'    => self::back_open( $back ),
			'print'   => null === $back ? '' : (string) $back['print'],
			'moved'   => null === $back ? 0 : (int) $back['moved'],
			'held'    => null === $back ? '' : (string) $back['held'],
			'said'    => null === $back ? null : self::back_said( $back ),
			'preview' => null,
			'ask'     => false,
		);
		$out['ask']     = $mine && ! $out['open'] && ! $preview;
		$out['preview'] = $mine && ! $out['open'] && $preview ? self::back_of( $chain ) : null;
		return $out;
	}

	/**
	 * The refusal while another chain or way back of all is open on the
	 * site, with the time it ends at the latest.
	 *
	 * @param array $one The chain or its way back (moved).
	 * @return WP_Error
	 */
	private static function other_back( array $one ) {
		/* translators: %s: date and time (UTC). */
		return new WP_Error( 'ab_mcp_transfer_all_other', sprintf( __( 'Nothing was written: another Put all live or Undo all goes on on this site, at the latest until %s UTC. Wait until it is done, then load the page AlphaBridge → Staging again.', 'alphabridge-mcp' ), gmdate( 'Y-m-d H:i', (int) $one['moved'] + self::FRESH ) ) );
	}

	/**
	 * The refusal where the print of the form is not the one of the way
	 * back of all now.
	 *
	 * @return WP_Error
	 */
	private static function back_changed() {
		return new WP_Error( 'ab_mcp_transfer_all_back_changed', __( 'Nothing was taken back and nothing was written: what Undo all takes changed since the page was loaded. Load the page AlphaBridge → Staging again and use Undo all there.', 'alphabridge-mcp' ) );
	}

	/**
	 * The pieces in the order the chain takes them: a piece that another
	 * one brings along (in its with) after the last such one, so that it
	 * arrives with it instead of being refused there; an image another one
	 * names in its contents (its needs) before all; otherwise the order of the
	 * report.
	 *
	 * @param array[] $pieces The pieces goes_along() takes.
	 * @return array[]
	 */
	private static function in_order( array $pieces ) {
		$carried = array();
		$needed  = array();
		foreach ( $pieces as $piece ) {
			$carried += self::keys( (array) ( $piece['with'] ?? array() ) );
			$needed  += array_flip( (array) ( $piece['needs'] ?? array() ) );
		}
		$images = array();
		$first  = array();
		$after  = array();
		foreach ( $pieces as $piece ) {
			if ( isset( $needed[ (int) $piece['n'] ] ) ) {
				$images[] = $piece;
			} elseif ( array() !== array_intersect_key( self::keys( array( $piece ) ), $carried ) ) {
				$after[] = $piece;
			} else {
				$first[] = $piece;
			}
		}
		return array_merge( $images, $first, $after );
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
