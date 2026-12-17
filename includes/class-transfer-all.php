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
 * reason. The chain of the click and its handler come with part A2b,
 * «Take all back» with A3.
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
