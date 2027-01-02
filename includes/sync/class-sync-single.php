<?php
/**
 * The run of one piece (the partial takeover, T2 of the plan of 13.12.2026,
 * part P1): one entry of a report with the images that go with it, written
 * although some of what it names does not come along. The rule is one table
 * of the places of the references (TABLE, read by judge() alone); the
 * report, the plan and the writers ask it, none decides on its own.
 *
 * THE PLACES. Each reference of an entry has a place (at, as the inventory
 * writes it) and a class: E the parent of a post or page, I a number in the
 * contents, the title, the excerpt or a field, B the featured image, Z the
 * assignment to a term, or the field of a plugin that names one of the terms
 * (its primary category), which stays out where its term does, A the parent
 * of an attachment (weak). An at the
 * table does not know, or none, is I: a reference in the contents is never
 * left out, a number left standing would name another object on the live
 * site (class_of()).
 *
 * THE CASES. How the target of a reference is named on this site
 * (AB_MCP_Sync_Decision::target()): by its pair, created in the same run (0),
 * or one of the reasons 1 to 8, 11 and 12; 9 where a target that would go
 * with the piece is held back itself, 12 where it waits only for the rest
 * of a takeover taken back (place()). The verdict of a place: locked (the
 * piece does not go; the target and the way are named), waits (first the
 * step of a person), out (left out and named), with (goes in the same run),
 * bound (named by its pair). For the piece the strictest wins: locked
 * before waits before out before with. A piece whose action before the
 * waiting is choose (changed on both sides) waits: a run of one piece makes
 * no choice. Case 10 (the lock of the plan) is the plan's: locked stays
 * locked, waits follows this table only where the action before the waiting
 * was create or take_over (verdict()).
 *
 * THE MODE. A plan judges by this table only in the mode of one piece
 * (MODE, in the selection of the plan, so plan_hash and its state bind it).
 * It is an argument of AB_MCP_Sync_Push::plan() alone, never of the tool
 * (AB_MCP_Sync_Push::selection_of() refuses it there): the run of an
 * assistant is Pro. Without the mode a plan judges as before; only cases 11
 * and 12 hold an entry back in the report now, where before the check of
 * the run aborted.
 *
 * WHAT P1 IS. The table, the verdict of the piece in each entry of the report
 * (single: the verdict, the action before the waiting, what goes with it,
 * what is left out or holds it back with its place, target and case, and the
 * pair of each reference a pair names), the verdict of the plan in the mode
 * and the two lists of each step (out; bound, the pairs of the targets named
 * with their print and live number, bound in the state); after every lock of
 * the plan the piece goes whole or its plan is refused (whole()).
 *
 * WHAT P2 IS. P2a: the writer of posts reads the list out of its step
 * (AB_MCP_Sync_Post_Writer::single_of(), left_out()): a reference left out
 * asks no number, and where the step writes over, the place keeps the
 * values of this site (in the target form as well); the step names what it
 * left out in its result. A run of one piece takes nothing out (verdict()).
 * P2b: the writer of attachments does the same at the parent (A), the
 * image (B) and the terms (Z) of an attachment, the parent step of a new
 * attachment carries the lists of its attachment, and the check before the
 * first write and the boundary of each step read every bound target again
 * (unbound()): its pair there and active, its print, the number of this
 * site the map of the run gives it, and its object here, or nothing is
 * written. Until T1 a run in the mode is reached through the test helper
 * only.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-field-refs.php';

/**
 * Class AB_MCP_Sync_Single
 */
final class AB_MCP_Sync_Single {

	/** The name of the mode in the selection of a plan (never «piece», which a package of media names). */
	const MODE = 'single_item';

	/**
	 * The kinds that go with a piece where the same run creates them (case
	 * 0, with), by kind and subtype, a fixed list (1E, Thomas «2a» of
	 * 13.12.2026): images whole, a category and a tag (of a type of its own as
	 * well, listed()), a synced pattern; none by a filter, and only where a writer of this site writes them
	 * (case 0 says so). Each other taxonomy or type of post judges as before.
	 */
	const GOES_WITH = array(
		'attachment' => true,
		'term'       => array( 'category', 'post_tag' ),
		'post'       => array( 'wp_block', 'wpcf7_contact_form', 'wpforms' ),
	);

	/** The verdicts of a place, the strictest first. */
	const ORDER = array( 'locked', 'waits', 'out', 'with', 'bound' );

	/**
	 * The table of the cases 1 to 12 (case 0 by the kind of its target,
	 * judge()): case => class => verdict.
	 */
	const TABLE = array(
		// Case 1 at A: out where the attachment is on this site already, with where it is new and its parent is the piece itself (place()).
		1  => array( 'E' => 'waits', 'I' => 'waits', 'B' => 'waits', 'Z' => 'waits', 'A' => 'waits' ),
		2  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		3  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		4  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		5  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		6  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		7  => array( 'E' => 'waits', 'I' => 'waits', 'B' => 'waits', 'Z' => 'waits', 'A' => 'waits' ),
		8  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		9  => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		11 => array( 'E' => 'locked', 'I' => 'locked', 'B' => 'out', 'Z' => 'out', 'A' => 'out' ),
		12 => array( 'E' => 'waits', 'I' => 'waits', 'B' => 'waits', 'Z' => 'waits', 'A' => 'waits' ),
	);

	/* ------------------------------------------------------------ table */

	/**
	 * The class of a place: B only at meta:_thumbnail_id, Z only at
	 * term:<taxonomy> and at a field that names a term
	 * (AB_MCP_Sync_Field_Refs::target()), E and A only at post_parent (A where the reference is
	 * weak, the parent of an attachment); any other or empty place is I.
	 *
	 * @param string $at       The place, as the inventory writes it.
	 * @param string $strength strong or weak.
	 * @return string E, I, B, Z or A.
	 */
	public static function class_of( $at, $strength ) {
		$at = (string) $at;
		if ( 'meta:_thumbnail_id' === $at ) {
			return 'B';
		}
		if ( 1 === preg_match( '/^term:[a-z0-9_-]+\z/', $at ) || ( 0 === strpos( $at, 'meta:' ) && 'term' === ( AB_MCP_Sync_Field_Refs::target( substr( $at, 5 ) )['space'] ?? null ) ) ) {
			return 'Z';
		}
		if ( 'post_parent' === $at ) {
			return 'weak' === $strength ? 'A' : 'E';
		}
		return 'I';
	}

	/**
	 * The verdict of one place: the one function that reads the table.
	 * Case 0 by the kind and subtype of its target: one of GOES_WITH goes
	 * with the piece where it names it as E, I, B or Z; any other target
	 * created in the same run locks E and I («take it over first») and
	 * leaves B, Z and A out; a place that names the piece itself goes with
	 * it. A case the table does not know locks.
	 *
	 * @param int|string  $case     The case (0 to 12), or pair.
	 * @param string      $class    E, I, B, Z or A.
	 * @param string|null $kind     The kind of the target, where known.
	 * @param string|null $subtype  Its subtype (post type, taxonomy), where known.
	 * @param bool        $of_piece Whether the target is the piece itself.
	 * @return string locked, waits, out, with or bound.
	 */
	public static function judge( $case, $class, $kind, $subtype, $of_piece ) {
		if ( 'pair' === $case ) {
			return 'bound';
		}
		if ( 0 === $case ) {
			if ( $of_piece ) {
				return 'with';
			}
			$early = self::listed( $kind, $subtype ) ? array( 'E', 'I', 'B', 'Z' ) : array();
			if ( in_array( $class, $early, true ) ) {
				return 'with';
			}
			return in_array( $class, array( 'E', 'I' ), true ) ? 'locked' : 'out';
		}
		return self::TABLE[ $case ][ $class ] ?? 'locked';
	}

	/**
	 * Whether a kind and subtype is one of GOES_WITH: an object of it goes
	 * with the piece where it is new on the staging site.
	 *
	 * @param string|null $kind    Kind.
	 * @param string|null $subtype Subtype.
	 * @return bool
	 */
	public static function listed( $kind, $subtype ) {
		$list = self::GOES_WITH[ (string) $kind ] ?? false;
		return true === $list || ( is_array( $list ) && in_array( (string) $subtype, $list, true ) ) || ( 'term' === $kind && AB_MCP_Sync_Types::terms( $subtype ) );
	}

	/**
	 * Whether a run of this installation writes objects of a kind and
	 * subtype (case 11 where not): the registration of the writers, the
	 * engine loaded here, as AB_MCP_Transfer::load() loads it, because the
	 * report alone (wp_site_diff) does not load it.
	 *
	 * @param string      $kind    Kind.
	 * @param string|null $subtype Subtype.
	 * @return bool
	 */
	public static function written( $kind, $subtype ) {
		require_once __DIR__ . '/class-sync-engine.php';
		return null !== AB_MCP_Sync_Engine::writer( (string) $kind, (string) $subtype );
	}

	/**
	 * Whether a place the report keeps apart from the piece for want of a
	 * writer (case 11, left out or holding it back) would go with it where
	 * its kind is written: as judge() of case 0 gives it, its target one of
	 * GOES_WITH named as E, I, B or Z. A weak parent (A) is left out then as
	 * well, so it is no target that goes with the piece (1E, Codex F6). A
	 * place of a report made before it named the class counts as strong.
	 *
	 * @param array $site A place of out or held (piece()).
	 * @return bool
	 */
	public static function goes_once_written( array $site ) {
		if ( 11 !== ( $site['case'] ?? null ) || ! isset( $site['kind'] ) ) {
			return false;
		}
		$class = $site['class'] ?? self::class_of( $site['at'] ?? '', 'strong' );
		return 'with' === self::judge( 0, $class, $site['kind'], $site['subtype'] ?? null, false );
	}

	/* ----------------------------------------------------------- report */

	/**
	 * A place as the graph of the report notes it (AB_MCP_Sync_Decision::
	 * graph()): its place, class and target, the item of the target on the
	 * staging side, its pair, its case and why.
	 *
	 * @param array       $ref  The reference (space, id, at, strength).
	 * @param int|null    $j    The item of the target.
	 * @param array|null  $p    The pair of the target.
	 * @param int|string  $case The case of target().
	 * @param string|true $why  The why of target().
	 * @param string|null $kind    The kind of the target, where it has an item.
	 * @param string|null $subtype Its subtype (post type, taxonomy), where it has an item.
	 * @return array
	 */
	public static function site( array $ref, $j, $p, $case, $why, $kind, $subtype ) {
		return array(
			'at'    => (string) ( $ref['at'] ?? '' ),
			'class' => self::class_of( $ref['at'] ?? '', $ref['strength'] ?? 'strong' ),
			'space' => (string) $ref['space'],
			'id'    => (int) $ref['id'],
			'kind'    => $kind,
			'subtype' => $subtype,
			'j'       => $j,
			'pair'  => null === $p ? null : (int) $p['id'],
			'case'  => $case,
			'why'   => is_string( $why ) ? $why : null,
		);
	}

	/**
	 * The verdict of each item a takeover writes, as a piece of its own
	 * (single, in its entry; AB_MCP_Sync_Decision::entry()).
	 *
	 * @param array[] $items  Items (changed in place), with their places.
	 * @param array[] $locked The locks of each item, by item (none: not locked).
	 */
	public static function pieces( array &$items, array $locked ) {
		foreach ( $items as $i => $item ) {
			if ( in_array( $item['action'], array( 'take_over', 'create', 'choose' ), true ) && null !== $item['s'] ) {
				$items[ $i ]['single'] = self::piece( $items, $i, $locked );
			}
		}
	}

	/**
	 * The verdict of one item as the piece: of each place, the strictest;
	 * what goes with it, through what goes with that.
	 *
	 * @param array[] $items  Items.
	 * @param int     $i      The item.
	 * @param array[] $locked The locks of each item, by item (none: not locked).
	 * @return array verdict, action; with, out, held, bound where not empty.
	 */
	private static function piece( array $items, $i, array $locked ) {
		$memo  = array( $i => true );
		$lists = array(
			'with'  => array(),
			'out'   => array(),
			'held'  => array(),
			'bound' => array(),
		);
		$worst = 'bound';
		$queue = array( $i );
		$went  = array( $i => true );
		while ( array() !== $queue ) {
			$x = array_shift( $queue );
			foreach ( $items[ $x ]['sites'] ?? array() as $site ) {
				list( $verdict, $case, $why ) = self::place( $items, $site, $i, $locked, $memo, $x );
				if ( 'with' === $verdict && ! isset( $went[ $site['j'] ] ) ) {
					$went[ $site['j'] ] = true;
					$queue[]            = $site['j'];
					$lists['with'][]    = array(
						'kind'    => (string) $items[ $site['j'] ]['kind'],
						'ref'     => (string) $items[ $site['j'] ]['s']['ref'],
						'subtype' => (string) $items[ $site['j'] ]['subtype'],
						'name'    => self::name_of( $items, $site['j'] ),
					);
				}
				if ( $x !== $i ) {
					// What goes with it goes whole (goes()): its own places are its step's.
					continue;
				}
				$worst = array_search( $verdict, self::ORDER, true ) < array_search( $worst, self::ORDER, true ) ? $verdict : $worst;
				$named = array(
					'at'    => $site['at'],
					'space' => $site['space'],
					'id'    => $site['id'],
				) + ( null === $site['kind'] ? array() : array( 'kind' => $site['kind'] ) );
				// What is left out or holds it back names its subtype and class as well (1E; goes_once_written()).
				$typed = $named + ( null === $site['kind'] ? array() : array( 'subtype' => (string) $site['subtype'] ) ) + array( 'class' => $site['class'] );
				if ( 'bound' === $verdict ) {
					$lists['bound'][] = $named + array(
						'pair' => $site['pair'],
						'name' => self::name_of( $items, $site['j'] ),
					);
				} elseif ( 'out' === $verdict ) {
					// Case 9 names its image and why, with the reason of its lock (T2-P2, Codex); case 1 the parent that stays (B3).
					$lists['out'][] = $typed + array( 'case' => $case ) + ( in_array( $case, array( 1, 9 ), true ) ? array_filter(
						array(
							'name' => self::name_of( $items, $site['j'] ),
							'why'  => $why,
						),
						'is_string'
					) : array() );
				} elseif ( 'with' !== $verdict ) {
					$lists['held'][] = $typed + array(
						'name'    => self::name_of( $items, $site['j'] ),
						'case'    => $case,
						'verdict' => $verdict,
						'why'     => $why,
					);
				}
			}
		}
		$action  = (string) $items[ $i ]['action'];
		$verdict = in_array( $worst, array( 'locked', 'waits' ), true ) ? $worst : 'goes';
		if ( array() !== $locked[ $i ] ) {
			$verdict = 'locked';
		} elseif ( 'choose' === $action && 'locked' !== $verdict ) {
			$verdict = 'waits';
		}
		return array(
			'verdict' => $verdict,
			'action'  => $action,
		) + array_filter( $lists );
	}

	/**
	 * The verdict of one place for the piece $piece: the table, and case 9
	 * where its target would go with the piece but is held back itself;
	 * where it is locked itself, why gives the reason of each of its locks
	 * after it, with the way (a file of an image lacking on the staging
	 * site, the round of Codex on T2-P2); where a place of its own holds it
	 * back (its new parent category with meta), the why of that place after
	 * it, through each one behind it (Prüfstelle 4 of 1E). Where it waits
	 * only for the rest of a takeover taken back (its parent category still
	 * paired as such after «back»), the place waits with that case and way
	 * (12; plan-1e §1: a new takeover of the piece waits for the rests),
	 * never case 9.
	 *
	 * @param array[] $items  Items.
	 * @param array   $site   The place (site()).
	 * @param int     $piece  The item of the piece.
	 * @param array[] $locked The locks of each item, by item (none: not locked).
	 * @param array   $memo   Whether an item goes with the piece, by item.
	 * @param int     $from   The item whose place it is.
	 * @return array verdict, case, why.
	 */
	private static function place( array $items, array $site, $piece, array $locked, array &$memo, $from ) {
		if ( in_array( $site['class'], array( 'B', 'Z' ), true ) && AB_MCP_Sync_Types::goes( $items[ $from ]['subtype'] ?? '' ) ) {
			// An entry of a type of its own goes whole or not at all: its image and its categories are what it is.
			$site['class'] = 'I';
		}
		$verdict = self::judge( $site['case'], $site['class'], $site['kind'], $site['subtype'], $piece === $site['j'] );
		if ( 1 === $site['case'] && 'A' === $site['class'] ) {
			// The parent of an attachment whose pair is unclear (B3 of the Behebung at the end of «Paaren», after Codex):
			// on this site already, its parent here stays as it is (out), so the image never waits for the page that waits for it;
			// new here, it goes with the choice of its parent where that is the piece (its own step sets the parent after it),
			// else it waits: created now, it would stand here without its parent, and the choice of the page later never sets it.
			if ( null !== ( $items[ $from ]['l'] ?? null ) ) {
				$verdict = 'out';
			} elseif ( $piece === $site['j'] ) {
				$verdict = 'with';
			}
		}
		// What stays for its language holds what names it as its category or its image as well, and is never left out: without it the piece would be another one here.
		$held = in_array( $site['class'], array( 'B', 'Z' ), true ) && isset( $site['j'], $locked[ $site['j'] ][ AB_MCP_Sync_Languages::LOCK ] );
		$goes = ( 'with' === $verdict || ( $held && 0 === $site['case'] ) ) && $piece !== $site['j'] ? self::goes( $items, $site['j'], $piece, $locked, $memo ) : true;
		if ( is_string( $goes ) ) {
			return array( self::judge( 12, $site['class'], $site['kind'], $site['subtype'], false ), 12, $goes );
		}
		if ( true !== $goes ) {
			$why = array( sprintf( 'It needs the %1$s %2$s of the staging site, which is created in the same run but is held back itself (locked, or waiting for another).', (string) $site['kind'], (string) $site['id'] ) );
			foreach ( $locked[ $site['j'] ] as $lock ) {
				$why[] = is_string( $lock['reason'] ?? null ) ? $lock['reason'] : '';
			}
			// Held back by a place of its own (its parent, through each one behind it): that place's why, with the way (1E, Prüfstelle 4).
			$why[] = is_array( $goes ) ? $goes['why'] : '';
			return array( $held ? 'locked' : self::judge( 9, $site['class'], $site['kind'], $site['subtype'], false ), 9, implode( ' ', array_unique( array_filter( $why ) ) ) );
		}
		if ( 'locked' === $verdict && 0 === $site['case'] ) {
			return array( $verdict, 0, sprintf( 'Its target, the %1$s %2$s of the staging site, is new and does not go with this piece: take it over first in a run of its own, then make a new report (wp_site_diff).', (string) $site['kind'], (string) $site['id'] ) );
		}
		return array( $verdict, $site['case'], $site['why'] );
	}

	/**
	 * Whether an item that would go with the piece goes: not locked, and
	 * none of its places locks or waits (a cycle of strong references is
	 * locked already, mutual references). Where it is not locked and each
	 * place that holds it back waits for the rest of a takeover taken back
	 * (case 12), the why of the first of them: the piece waits for it too.
	 * Where a place of its own holds it back otherwise, the why of that
	 * place (which names the item behind it in turn), so the piece names it.
	 *
	 * @param array[] $items  Items.
	 * @param int     $j      The item.
	 * @param int     $piece  The item of the piece.
	 * @param array[] $locked The locks of each item, by item (none: not locked).
	 * @param array   $memo   Whether an item goes, by item (changed).
	 * @return bool|string|array True where it goes, the why of the rest it waits for, why => the why of the place that holds it back, else false (locked itself).
	 */
	private static function goes( array $items, $j, $piece, array $locked, array &$memo ) {
		if ( isset( $memo[ $j ] ) ) {
			return $memo[ $j ];
		}
		$memo[ $j ] = array() === $locked[ $j ];
		$rest       = null;
		foreach ( $items[ $j ]['sites'] ?? array() as $site ) {
			if ( true !== $memo[ $j ] ) {
				break;
			}
			list( $verdict, $case, $why ) = self::place( $items, $site, $piece, $locked, $memo, $j );
			if ( 'locked' === $verdict || ( 'waits' === $verdict && 12 !== $case ) ) {
				$memo[ $j ] = array( 'why' => (string) $why );
			} elseif ( 'waits' === $verdict && null === $rest ) {
				$rest = (string) $why;
			}
		}
		if ( true === $memo[ $j ] && null !== $rest ) {
			$memo[ $j ] = $rest;
		}
		return $memo[ $j ];
	}

	/**
	 * The target of a place as a message names it: its type and its slug,
	 * or its file; null where the inventory of the staging site has no item
	 * of it (the message names its kind and number).
	 *
	 * @param array[]  $items Items.
	 * @param int|null $j     The item of the target.
	 * @return string|null
	 */
	private static function name_of( array $items, $j ) {
		if ( null === $j ) {
			return null;
		}
		$identity = $items[ $j ]['s']['identity'] ?? array();
		$type     = '' !== (string) $items[ $j ]['subtype'] ? (string) $items[ $j ]['subtype'] : (string) $items[ $j ]['kind'];
		return self::label( $type, is_array( $identity ) ? $identity : array() );
	}

	/**
	 * An object by its type and name: its type with its slug, post name or
	 * file; null where its identity has none.
	 *
	 * @param string $type     Its subtype, or its kind.
	 * @param array  $identity Its identity.
	 * @return string|null
	 */
	public static function label( $type, array $identity ) {
		foreach ( array( 'post_name', 'slug', 'file' ) as $key ) {
			if ( isset( $identity[ $key ] ) && is_string( $identity[ $key ] ) && '' !== $identity[ $key ] ) {
				return $type . ' ' . $identity[ $key ];
			}
		}
		return null;
	}

	/* ------------------------------------------------------------- plan */

	/**
	 * What the plan of one piece knows of it (AB_MCP_Sync_Push::plan()): the
	 * piece, what goes with it, what is chosen. Refused where the selection
	 * is not the piece with what goes with it.
	 *
	 * The one choice it takes is the one of the person for the piece itself
	 * (P2a of «Paaren»: staging_wins for the entry of the piece, from
	 * AB_MCP_Sync_Push::person_plan() alone, never from the tool, which plans
	 * no run of one piece): then choice is staging_wins, else null.
	 *
	 * @param int   $n         The entry of the piece.
	 * @param array $entries   The entries chosen, by number.
	 * @param array $selection AB_MCP_Sync_Push::selection_of().
	 * @return array|WP_Error n, space, ref, with, chosen, choice.
	 */
	public static function context( $n, array $entries, array $selection ) {
		$piece  = $entries[ $n ] ?? null;
		$choice = array( (int) $n => 'staging_wins' ) === $selection['choices'] ? 'staging_wins' : null;
		if ( ! is_array( $piece ) || ! in_array( $n, $selection['select'], true ) || ! empty( $selection['all'] ) || ( array() !== $selection['choices'] && null === $choice ) || isset( $selection['accept'] ) || 'environment' === $piece['kind'] ) {
			return new WP_Error( 'ab_mcp_sync_push_selection', __( 'A run of one piece takes the entry of the piece in select, beside it only the entries the report names as going with it, and no all, choices or accept. Choose them so and plan again.', 'alphabridge-mcp' ) );
		}
		$chosen = array();
		foreach ( $selection['select'] as $m ) {
			if ( isset( $entries[ $m ]['staging']['ref'] ) ) {
				$chosen[ $entries[ $m ]['kind'] . "\0" . $entries[ $m ]['staging']['ref'] ] = $m;
			}
		}
		$with = array();
		foreach ( $piece['single']['with'] ?? array() as $w ) {
			$with[ $w['kind'] . "\0" . $w['ref'] ] = $w;
		}
		// Beside the piece only what goes with it: no other entry, so no plan
		// of the code either (AB_MCP_Sync_Push::code_plan()).
		foreach ( $selection['select'] as $m ) {
			if ( $m !== $n && ! isset( $with[ $entries[ $m ]['kind'] . "\0" . ( $entries[ $m ]['staging']['ref'] ?? '' ) ] ) ) {
				/* translators: %d: entry number of the report. */
				return new WP_Error( 'ab_mcp_sync_push_selection', sprintf( __( 'In a run of one piece only the piece and what goes with it are taken over, and entry %d is neither. Choose only the piece and the entries the report names as going with it.', 'alphabridge-mcp' ), $m ) );
			}
		}
		return array(
			'n'      => (int) $n,
			'space'  => in_array( $piece['kind'], AB_MCP_Sync_Proposal::SPACES['term'], true ) ? 'term' : 'post',
			'ref'    => (string) ( $piece['staging']['ref'] ?? '' ),
			'with'   => $with,
			'chosen' => $chosen,
			'choice' => $choice,
		);
	}

	/**
	 * The verdict of the plan for an entry in the mode of one piece
	 * (AB_MCP_Sync_Push::verdict()): locked through $lock (a removal as
	 * well: the run of one piece takes nothing out); the action before the
	 * waiting and the lists of its step where it goes; null where the plan
	 * judges it as without the mode (locked in the report, or no action a
	 * takeover writes). An entry that is neither the piece nor goes with it
	 * context() refuses already; it is locked here as well.
	 *
	 * @param array    $entry The entry.
	 * @param array    $one   context().
	 * @param callable $lock  The lock of verdict(): function( string $reason ).
	 * @return array|null
	 */
	public static function verdict( array $entry, array $one, callable $lock ) {
		$s     = $entry['single'] ?? null;
		$piece = (int) $entry['n'] === $one['n'];
		if ( 'remove' === $entry['action'] ) {
			// A run of one piece takes nothing out of this site (T2-P2a; before,
			// the plan took a font out as without the mode, font_out()).
			return $lock( __( 'A run of one piece takes nothing out of this site. A font removed on staging is taken out another way: its family and faces in a run of the contents (wp_site_push action=plan, their entries by their numbers in select, without all=true, with AlphaBridge Pro active), and only then its font file in a run of the code.', 'alphabridge-mcp' ) );
		}
		if ( ! in_array( $entry['action'], array( 'take_over', 'create', 'choose', 'waits' ), true ) ) {
			return null;
		}
		if ( ! $piece && ! isset( $one['with'][ $entry['kind'] . "\0" . ( $entry['staging']['ref'] ?? '' ) ] ) ) {
			/* translators: %d: entry number of the report. */
			return $lock( sprintf( __( 'In a run of one piece only the piece and what goes with it are taken over, and entry %d is neither. Choose only the piece and the entries the report names as going with it.', 'alphabridge-mcp' ), (int) $entry['n'] ) );
		}
		if ( ! is_array( $s ) || ! isset( $s['verdict'], $s['action'] ) ) {
			return $lock( __( 'The report does not judge this entry as a piece of its own (an older version made it): make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ) );
		}
		// The choice of the person for the piece itself (P2a of «Paaren», H5;
		// W2 of «Paaren 2»): an unclear pair, or a conflict of an active pair,
		// of the piece that nothing holds back goes as a takeover would; the
		// action stays choose, so the plan judges it as a conflict with
		// staging_wins. What goes with it (a conflict among it as well), a
		// place in held and every call of the tool keep the lock.
		$chosen = $piece && 'staging_wins' === ( $one['choice'] ?? null ) && 'choose' === $s['action'] && in_array( $entry['result'] ?? null, array( 'unclear', 'conflict' ), true ) && array() === ( $s['held'] ?? array() );
		if ( 'choose' === $s['action'] && ! $chosen ) {
			return $lock( __( 'The object is changed on both sides (a conflict, or an unclear pair), and a run of one piece makes no choice: decide a conflict with choices in a run of wp_site_push, or change one side so that it is no conflict; an unclear pair a person confirms first (wp_site_pairs action=propose, then confirm). Then make a new report (wp_site_diff).', 'alphabridge-mcp' ) );
		}
		if ( ! $chosen && ! in_array( $s['action'], array( 'create', 'take_over' ), true ) ) {
			return null;
		}
		$held = array();
		$out  = array();
		foreach ( array_merge( $s['held'] ?? array(), $s['out'] ?? array() ) as $site ) {
			// Of what goes with the piece, a place that names the piece goes with it.
			if ( ! $piece && $one['space'] === $site['space'] && $one['ref'] === (string) $site['id'] ) {
				continue;
			}
			if ( isset( $site['verdict'] ) ) {
				$held[] = $site;
			} else {
				$out[] = $site;
			}
		}
		// The piece of the choice waits for its choice alone (single.php, the
		// verdict of a piece with choose): that is the choice made here.
		if ( array() !== $held || ( $piece && 'goes' !== $s['verdict'] && ! ( $chosen && 'waits' === $s['verdict'] ) ) ) {
			return $lock( self::held_reason( $held ) );
		}
		$missing = array();
		foreach ( $piece ? $one['with'] : ( $s['with'] ?? array() ) as $w ) {
			if ( ! isset( $one['chosen'][ $w['kind'] . "\0" . $w['ref'] ] ) ) {
				$missing[] = $w['kind'] . ' ' . $w['ref'];
			}
		}
		if ( array() !== $missing ) {
			/* translators: %s: the objects, each its kind and id (attachment 12), separated by commas. */
			return $lock( sprintf( __( 'The piece needs %s of the staging site, which go with it in its run: choose their entries of the report as well.', 'alphabridge-mcp' ), implode( ', ', $missing ) ) );
		}
		return array(
			'action' => $s['action'],
			'lists'  => array(
				'out'   => $out,
				'bound' => $s['bound'] ?? array(),
			),
		);
	}

	/**
	 * The reason of a piece that does not go: each place that holds it
	 * back (at most three), its target and the way.
	 *
	 * @param array[] $held The places that hold it back.
	 * @return string
	 */
	private static function held_reason( array $held ) {
		$told = array();
		foreach ( array_slice( $held, 0, 3 ) as $site ) {
			$name   = isset( $site['name'] ) && is_string( $site['name'] ) ? $site['name'] : $site['space'] . ' ' . $site['id'];
			$told[] = sprintf(
				/* translators: 1: the target, its type and slug or file (page about, attachment 2026/10/a.jpg), else its kind and id, 2: where the piece names it (post_parent, post_content:…), 3: why, whole sentences in the language of the site. */
				__( '%1$s, named at %2$s: %3$s', 'alphabridge-mcp' ),
				$name,
				'' === (string) $site['at'] ? '?' : (string) $site['at'],
				AB_MCP_Sync_Said::text( (string) ( $site['why'] ?? '' ) )
			);
		}
		/* translators: %s: each place that holds the piece back with its target and why, whole sentences in the language of the site. */
		return sprintf( __( 'This piece does not go on its own. %s Resolve what each names, then make a new report (wp_site_diff) and plan the piece again.', 'alphabridge-mcp' ), implode( ' ', $told ) );
	}

	/**
	 * The piece whole, after every lock of the plan (those after the verdict
	 * of the piece as well: a path two images share, the order of the run):
	 * the piece and each entry that goes with it have their step, else the
	 * plan of the piece is refused whole, with the number and reason of each
	 * entry missing (a run of one piece writes it with what goes with it, or
	 * nothing). Then its targets bound (bind()).
	 *
	 * @param array[] $items  The items of the plan by entry number (changed in place).
	 * @param array   $one    context().
	 * @param array[] $locked The locks of the plan.
	 * @return array|WP_Error bind().
	 */
	public static function whole( array &$items, array $one, array $locked ) {
		$lock = array_column( $locked, null, 'n' );
		$told = array();
		foreach ( array_merge( array( $one['n'] ), array_values( array_intersect_key( $one['chosen'], $one['with'] ) ) ) as $n ) {
			if ( ! isset( $items[ $n ] ) ) {
				$l      = ( $lock[ $n ] ?? array() ) + array(
					'kind'    => '',
					'subtype' => '',
					'reason'  => '',
				);
				/* translators: 1: entry number of the report, 2: kind of the object, as the tools name it, 3: its subtype (post type, taxonomy, …), 4: why the entry is locked, a whole sentence. */
				$told[] = sprintf( __( 'Entry %1$d (%2$s %3$s): %4$s', 'alphabridge-mcp' ), $n, $l['kind'], $l['subtype'], $l['reason'] );
			}
		}
		if ( array() !== $told ) {
			/* translators: %s: each entry of the piece without a step, with its number, kind, subtype and why it is locked. */
			return new WP_Error( 'ab_mcp_sync_push_piece', sprintf( __( 'A run of one piece writes the piece with what goes with it, or nothing, and this plan has no step for: %s Resolve what each names, then make a new report (wp_site_diff) and plan the piece again.', 'alphabridge-mcp' ), implode( ' ', $told ) ), array( 'locked' => $locked ) );
		}
		return self::bind( $items );
	}

	/**
	 * The targets the steps of a piece name by a pair, bound (K6): each pair
	 * read as the plan reads the pair of an object it writes over (there,
	 * active, its print) and its object of this site there (live_now());
	 * each place of a step gets the print and the live number. The state of
	 * the plan binds them.
	 *
	 * @param array[] $items The items of the plan (changed in place).
	 * @return array|WP_Error pair id => print, kind, live; by id.
	 */
	public static function bind( array &$items ) {
		$state = array();
		foreach ( $items as $item ) {
			foreach ( $item['single']['bound'] ?? array() as $site ) {
				$id = (int) $site['pair'];
				if ( isset( $state[ $id ] ) ) {
					continue;
				}
				$pair = AB_MCP_Sync_Pairs::get( $id );
				if ( is_wp_error( $pair ) ) {
					return $pair;
				}
				if ( null === $pair || 'active' !== $pair['state'] ) {
					/* translators: %d: pair number. */
					return new WP_Error( 'ab_mcp_sync_push_pair', sprintf( __( 'The pair %d of a target this piece names is gone or no longer active since the report, so the piece is not planned. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $id ) );
				}
				$state[ $id ] = array(
					'print' => AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $id ) ),
					'kind'  => (string) $pair['kind'],
					'live'  => (string) $pair['live_ref'],
				);
			}
		}
		$now = array() === $state ? array() : AB_MCP_Sync_Proposal::live_now( array_map( static fn( $b ) => array( 'kind' => $b['kind'], 'ref' => $b['live'] ), array_values( $state ) ) );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		foreach ( $state as $id => $b ) {
			if ( 'gone' === ( $now[ $b['kind'] . "\0" . $b['live'] ] ?? 'gone' ) ) {
				/* translators: 1: kind of the object, as the tools name it (post, term, …), 2: its reference on this site, 3: pair number. */
				return new WP_Error( 'ab_mcp_sync_push_gone', sprintf( __( 'The %1$s %2$s of this site, the target of the pair %3$d this piece names, is gone since the report. Make a new report (wp_site_diff) and plan again.', 'alphabridge-mcp' ), $b['kind'], $b['live'], $id ) );
			}
		}
		foreach ( $items as $n => $item ) {
			foreach ( $item['single']['bound'] ?? array() as $k => $site ) {
				$items[ $n ]['single']['bound'][ $k ] += array(
					'print' => $state[ (int) $site['pair'] ]['print'],
					'live'  => $state[ (int) $site['pair'] ]['live'],
				);
			}
		}
		ksort( $state );
		return $state;
	}

	/**
	 * The first target a step names by a pair that is no longer bound as
	 * the plan bound it (K6; bind()): its pair gone, no longer active, or
	 * changed since (its print), or the map of the run gives the place
	 * another object of this site than the plan bound; or, bound so, its
	 * object of this site is gone since (gone(), as bind() reads it: an
	 * image only in the contents would leave a dead reference). The one
	 * function the check before the first write and the boundary of each
	 * step ask (AB_MCP_Sync_Engine), before the writer's target_of(): where
	 * it answers, nothing is written for the step. Nothing without the mode.
	 *
	 * @param array $item The item of the plan (single.bound).
	 * @param array $map  The map of the run: space => staging id => live id.
	 * @return WP_Error|null
	 */
	public static function unbound( array $item, array $map ) {
		$kept = array();
		foreach ( $item['single']['bound'] ?? array() as $site ) {
			$id   = (int) $site['pair'];
			$pair = AB_MCP_Sync_Pairs::get( $id );
			if ( is_wp_error( $pair ) ) {
				return $pair;
			}
			$live = $map[ (string) $site['space'] ][ (int) $site['id'] ] ?? null;
			if ( is_array( $pair ) && 'active' === $pair['state'] && hash_equals( (string) ( $site['print'] ?? '' ), AB_MCP_Sync_Pairs::snapshot_hash( AB_MCP_Sync_Pairs::snapshot( $id ) ) ) && (string) $live === (string) ( $site['live'] ?? '' ) ) {
				$kept[] = $site + array( 'live_kind' => (string) $pair['kind'] );
				continue;
			}
			/* translators: 1: the target, its type and slug or file (page about, category news), else its kind and id on the staging site, 2: where the piece names it (post_parent, term:category, …), 3: pair number, 4: kind of the object, as the tools name it (post, term, …), 5: its reference on this site the plan bound. */
			return new WP_Error( 'ab_mcp_sync_bound', sprintf( __( 'The target %1$s this piece names at %2$s is no longer bound as the plan bound it (the pair %3$d to the %4$s %5$s of this site): the pair is gone, no longer active or changed, or another object of this site stands for it now. Make a new report (wp_site_diff) and plan the piece again.', 'alphabridge-mcp' ), self::bound_name( $site ), (string) $site['at'], $id, (string) ( $site['kind'] ?? $site['space'] ), (string) ( $site['live'] ?? '?' ) ) );
		}
		return self::gone( $kept );
	}

	/**
	 * The first target still bound as the plan bound it whose object of
	 * this site is gone since (unbound(); read fresh, as bind() reads it).
	 *
	 * @param array[] $kept The places of unbound() whose pair holds, each with the kind of its pair (live_kind).
	 * @return WP_Error|null
	 */
	private static function gone( array $kept ) {
		if ( array() === $kept ) {
			return null;
		}
		$now = AB_MCP_Sync_Proposal::live_now( array_map( static fn( $site ) => array( 'kind' => $site['live_kind'], 'ref' => (string) $site['live'] ), $kept ) );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		foreach ( $kept as $site ) {
			if ( 'gone' === ( $now[ $site['live_kind'] . "\0" . $site['live'] ] ?? 'gone' ) ) {
				/* translators: 1: the target, its type and slug or file (attachment 2026/10/a.jpg, page about), else its kind and id on the staging site, 2: where the piece names it (post_content:…, post_parent, …), 3: kind of the object, as the tools name it (post, term, …), 4: its reference on this site the plan bound, 5: pair number. */
				return new WP_Error( 'ab_mcp_sync_bound', sprintf( __( 'The target %1$s this piece names at %2$s is gone on this site since the plan (the %3$s %4$s, pair %5$d). Make a new report (wp_site_diff) and plan the piece again.', 'alphabridge-mcp' ), self::bound_name( $site ), (string) $site['at'], $site['live_kind'], (string) $site['live'], (int) $site['pair'] ) );
			}
		}
		return null;
	}

	/**
	 * The name of a target a step names by a pair: its type and slug or
	 * file where the report gave them, else its kind and id there.
	 *
	 * @param array $site The place (single.bound).
	 * @return string
	 */
	private static function bound_name( array $site ) {
		return isset( $site['name'] ) && is_string( $site['name'] ) ? $site['name'] : ( $site['kind'] ?? $site['space'] ) . ' ' . $site['id'];
	}
}
