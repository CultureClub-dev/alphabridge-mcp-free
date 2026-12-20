<?php
/**
 * «Put this state live» on the page «Staging» of the live site (P; Thomas
 * 18.12.2026 16:39:25, «13b»: what the click puts live replaces what was
 * changed on the live site; decisions of the steering 19.12.2026, F1 A,
 * F2 A, F3 A): one click fetches the state of the copy anew, asks in the
 * card with the numbers, and after «Yes, put live» takes over round after
 * round what Free takes over (pages, posts, images), each round a chain of
 * «Take over all» (AB_MCP_Transfer_All) over a fresh fetching, until all
 * the question counted is live or waits with its reason.
 *
 * A click is one entry of OPTION (the newest first, not autoloaded): user,
 * begun, moved (its last step), phase (check: fetching for the question;
 * confirm: the question stands; take: the rounds; done; undone), stop and
 * held (where it stopped and the sentence of the cause, '' for none),
 * report_id, count (n and m of the question), hidden (how many of n are
 * not published on the copy; B8 after Codex), set (every conflict of an
 * active pair of the whole report the question confirmed, by its pair,
 * with the fingerprint of its version on the live site then: the hash
 * its writer reads, as Take all back compares it), goal (every piece n
 * counts and each of set, by its key, with the version the question
 * binds of it on both sites: bound()), print (of the question, over
 * report_id, n, m, set and the newest run of the site), rounds (each with
 * the report and the print of its chain, kept before its chain begins),
 * fetch (a fetching for the next round goes on), took (every object a run
 * of the click wrote, by key), seen (the runs read for it), kept (what
 * the copy did not replace because it was changed on the live site after
 * the question or was not in it, by key: its live object), again (what
 * the click wrote and the copy changed again, which waits), done (the
 * changes that went live), wait (the rows of the last fetched report
 * that wait for their own button: unclear pairs and rows changed on both
 * sites outside set, which sentence 17 counts as well; B7 after Codex at
 * the end of P), left and named (what waits at the end: the number of
 * sentence 17, the titles of sentence 21), ended; undo (its
 * Undo as AB_MCP_Transfer_All::put_back() keeps it, null before) and
 * undone (the time the Undo took every run back, 0 before; phase undone
 * from its first step on).
 *
 * Every step runs for a person (AB_MCP_Staging_Gate::as_person()) on the
 * confirmed live site, under the lock of the chains (AB_MCP_Transfer_All::
 * LOCK): P, «Take over all» and «Take all back» exclude each other. Every
 * piece goes over AB_MCP_Transfer_All, so over begin_piece() or
 * begin_decided() as there; nothing here writes on the site. A click of
 * another person that does not rest holds a new one (sentence 19).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Put_Live
 */
final class AB_MCP_Put_Live {

	/**
	 * The option of the clicks (see the head of the file), not autoloaded;
	 * uninstall.php removes it.
	 */
	const OPTION = 'ab_mcp_put_live';

	/**
	 * The buttons the card never names as a way (H3): they stand under
	 * «More settings» → «Takeover» only.
	 */
	const NAMES = array( 'Fetch the state from staging', 'Take over all', 'Take all back' );

	/**
	 * The parts of what the question binds of a thing it counts (bound())
	 * that are of this site; every other part is of the copy (since()).
	 */
	const LIVE = array( 'ref', 'live' );

	/* ----------------------------------------------------------- the step */

	/**
	 * One step of «Put this state live» (the handler, and the page sends
	 * the next while the click goes on): only with $confirmed true (the
	 * nonce of the form checked), for a person, on the live site with the
	 * confirmed key, under the lock of the chains. $do '' is the click or
	 * the next step, go «Yes, put live» with the print of the question,
	 * cancel «Cancel».
	 *
	 * @param string      $do        '', go or cancel.
	 * @param string      $print     The print of the question the card showed ('' for the click).
	 * @param bool        $confirmed True only after the nonce of the form was checked.
	 * @param object|null $fetcher   The fetcher of the fetching (AB_MCP_Sync_Pickup::begin()); null for that of production.
	 * @return string|WP_Error What the card says once ('' where its state says it).
	 */
	public static function step( $do, $print, $confirmed, $fetcher = null ) {
		return self::gated( $confirmed, static fn() => self::locked( (string) $do, (string) $print, $fetcher ) );
	}

	/**
	 * One step of «Undo» of the newest click of the person (D, H1): the
	 * handler, and the page sends the next while it goes on. Only with
	 * $confirmed true (the nonce of the form, bound to the print of the
	 * click, checked), for a person, on the live site with the confirmed
	 * key, under the lock of the chains, and only for the newest click of
	 * the person with $print that put something live; else nothing
	 * happens. No question first (as in the picture): the first step sets
	 * the click undone (after it no round begins), then AB_MCP_Transfer_All::
	 * put_back(), one run a step.
	 *
	 * @param string $print     The print of the click the line showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @return string|WP_Error What the card says once ('' where its line says it).
	 */
	public static function undo( $print, $confirmed ) {
		return self::gated( $confirmed, static fn() => self::undo_locked( (string) $print ) );
	}

	/**
	 * The gates of step() and undo() (Regel 4, H4): the nonce checked, the
	 * live site with the confirmed key, a person, the lock of the chains;
	 * then $fn.
	 *
	 * @param bool     $confirmed True only after the nonce of the form was checked.
	 * @param callable $fn        The step, the lock held.
	 * @return string|WP_Error
	 */
	private static function gated( $confirmed, callable $fn ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_put_live_unconfirmed', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
		}
		AB_MCP_Transfer::load();
		require_once __DIR__ . '/sync/class-sync-pickup.php';
		if ( ! self::here() ) {
			return AB_MCP_Sync_Pickup::said( 'anchor' );
		}
		return AB_MCP_Staging_Gate::as_person(
			static function () use ( $fn ) {
				$lock = AB_MCP_Sync_Order::lock( AB_MCP_Transfer_All::LOCK, AB_MCP_Transfer_All::LOCK_TTL );
				if ( null === $lock ) {
					return new WP_Error( 'ab_mcp_put_live_busy', __( 'Nothing was written here: taking over all is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', 'alphabridge-mcp' ) );
				}
				try {
					return $fn();
				} finally {
					AB_MCP_Sync_Order::unlock( AB_MCP_Transfer_All::LOCK, $lock );
				}
			}
		);
	}

	/**
	 * Whether this site is the live site of a pair with the confirmed key of
	 * its copy and the tables of the takeover (H4). Reads only.
	 *
	 * @return bool
	 */
	public static function here() {
		if ( ! class_exists( 'AB_MCP_Staging' ) || AB_MCP_Staging::ROLE_PRODUCTION !== AB_MCP_Staging::role() || ! is_string( AB_MCP_Sync_Anchor::partner() ) ) {
			return false;
		}
		$active = AB_MCP_Sync_Anchor::active();
		return is_array( $active ) && '' !== (string) ( $active['source_id'] ?? '' ) && AB_MCP_Sync_Schema::available();
	}

	/**
	 * The step of step(), the lock held, for the person.
	 *
	 * @param string      $do      '', go or cancel.
	 * @param string      $print   The print the form carried.
	 * @param object|null $fetcher See step().
	 * @return string|WP_Error
	 */
	private static function locked( $do, $print, $fetcher ) {
		$me      = (int) get_current_user_id();
		$entries = self::entries();
		foreach ( $entries as $one ) {
			if ( $me !== (int) $one['user'] && self::runs( $one ) ) {
				return new WP_Error( 'ab_mcp_put_live_other', __( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', 'alphabridge-mcp' ) );
			}
		}
		$at = null;
		foreach ( $entries as $i => $one ) {
			$at = null === $at && $me === (int) $one['user'] ? $i : $at;
		}
		$e = null === $at ? null : $entries[ $at ];
		if ( 'cancel' === $do ) {
			// «Cancel» ends the question without a run; where the page showed
			// a question that no longer stands, it says so (B6 after Codex).
			if ( null === $e || 'confirm' !== $e['phase'] || ! hash_equals( (string) $e['print'], $print ) ) {
				return self::stale();
			}
			unset( $entries[ $at ] );
			self::save( $entries );
			return '';
		}
		if ( 'go' === $do ) {
			return self::yes( $entries, $at, $print );
		}
		if ( null !== $e && 'undone' === $e['phase'] && self::runs( $e ) ) {
			// While its Undo goes on, the click begins no round and no new
			// click begins (H1).
			return '';
		}
		if ( null !== $e && 'take' === $e['phase'] ) {
			return self::take( $entries, $at, $fetcher );
		}
		if ( null !== $e && 'check' === $e['phase'] && ! self::rests( $e ) ) {
			return self::check( $entries, $at, $fetcher, false );
		}
		if ( null !== $e && 'confirm' === $e['phase'] && ! self::rests( $e ) ) {
			// The question stands: only «Yes» or «Cancel» go on.
			return '';
		}
		// A new click: a new entry with a new question; a check or a
		// question that rests ends without a run.
		if ( null !== $e && in_array( $e['phase'], array( 'check', 'confirm' ), true ) ) {
			unset( $entries[ $at ] );
		}
		$entries = array_merge( array( self::blank() ), self::kept( array_values( $entries ) ) );
		// The entry stands before the fetching begins.
		self::save( $entries );
		return self::check( $entries, 0, $fetcher, true );
	}

	/**
	 * The step of undo(), the lock held, for the person (D): only the
	 * newest click of the person with $print, in phase take (stopped,
	 * resting or going on), done or undone, with a run; the first step sets
	 * it undone and keeps it before anything else (H1: no round after it);
	 * then the Undo one run a step (AB_MCP_Transfer_All::put_back()), kept
	 * in the click (undo) after each; its end (undone, the time) once it
	 * took every run back. The line of the card says where it stands; a
	 * step for another click or state says so (stale()), and one this site
	 * did not keep (unkept()) takes nothing back.
	 *
	 * @param string $print The print of the click.
	 * @return string|WP_Error
	 */
	private static function undo_locked( $print ) {
		$me      = (int) get_current_user_id();
		$entries = self::entries();
		$at      = null;
		foreach ( $entries as $i => $one ) {
			$at = null === $at && $me === (int) $one['user'] ? $i : $at;
		}
		$e = null === $at ? null : $entries[ $at ];
		if ( null === $e || '' === $print || ! hash_equals( (string) $e['print'], $print ) || ! in_array( $e['phase'], array( 'take', 'done', 'undone' ), true ) || ( 'undone' !== $e['phase'] && ! self::undoable( $e ) ) ) {
			// The page showed another click or state (B6 after Codex).
			return self::stale();
		}
		if ( 'undone' === $e['phase'] && (int) $e['undone'] > 0 ) {
			// Undone whole already: nothing twice.
			return '';
		}
		if ( 'undone' !== $e['phase'] ) {
			// After this no round of the click begins (H1).
			$e['phase']     = 'undone';
			$e['fetch']     = false;
			$e['moved']     = time();
			$entries[ $at ] = $e;
			if ( ! self::save( $entries ) ) {
				// Not kept: nothing is taken back (A2 after Codex).
				return self::unkept();
			}
		}
		// The Undo is kept before each run goes back (A2 after Codex).
		$keep   = static function ( array $back ) use ( &$entries, $at ) {
			$entries[ $at ]['undo']  = $back;
			$entries[ $at ]['moved'] = time();
			return self::save( $entries ) ? true : self::unkept();
		};
		$step                    = AB_MCP_Transfer_All::put_back( (string) $e['id'], (int) $e['user'], (string) $e['print'], is_array( $e['undo'] ) ? $e['undo'] : null, $keep );
		$entries[ $at ]['undo']  = $step[0];
		$entries[ $at ]['moved'] = time();
		$said                    = AB_MCP_Transfer_All::undo_said( $step[0] );
		if ( ! $said['open'] && ! $said['held'] && 0 === $said['pending'] ) {
			$entries[ $at ]['undone'] = time();
		}
		self::save( $entries );
		return is_wp_error( $step[1] ) && 'ab_mcp_put_live_unkept' === $step[1]->get_error_code() ? $step[1] : '';
	}

	/**
	 * Whether a click can be undone: in phase take (also while it goes on:
	 * the Undo ends it, H1) or done, with a run of its chains (as long as a
	 * chain of it is kept, a backup of its runs is). The card offers the
	 * button only where it does not go on (undo_status()).
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function undoable( array $e ) {
		if ( ! in_array( $e['phase'], array( 'take', 'done' ), true ) ) {
			return false;
		}
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			if ( array() !== (array) $chain['runs'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The fetching for the question (phase check): begun with the click,
	 * then on with each step; once it is done, the question. A refusal of
	 * the fetching ends the click without a run, with its sentence.
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @param bool        $begin   Whether the fetching begins.
	 * @return string|WP_Error
	 */
	private static function check( array $entries, $at, $fetcher, $begin ) {
		$said = $begin ? AB_MCP_Sync_Pickup::begin( true, $fetcher ) : AB_MCP_Sync_Pickup::go_on( $fetcher );
		if ( is_wp_error( $said ) ) {
			unset( $entries[ $at ] );
			self::save( $entries );
			return $said;
		}
		$entries[ $at ]['moved'] = time();
		if ( ! self::fetched() ) {
			self::save( $entries );
			return '';
		}
		$question = self::question( self::entrance() );
		if ( null === $question || 0 === (int) $question['count']['n'] ) {
			unset( $entries[ $at ] );
			self::save( $entries );
			return null === $question ? AB_MCP_Sync_Pickup::said( 'report' ) : __( 'No new pages, posts or media on the copy yet.', 'alphabridge-mcp' );
		}
		$entries[ $at ] = array_merge( $entries[ $at ], $question, array( 'phase' => 'confirm' ) );
		self::save( $entries );
		return '';
	}

	/**
	 * «Yes, put live» (do=go): only with the print of the question that
	 * stands and only where it is still the print of the state now (the
	 * report, the numbers, the fingerprints of set and the newest run of
	 * the site); else sentence 18 and nothing written. Then round 1 over
	 * the confirmed report.
	 *
	 * @param array[]  $entries The entries.
	 * @param int|null $at      The newest entry of the person.
	 * @param string   $print   The print the form carried.
	 * @return string|WP_Error
	 */
	private static function yes( array $entries, $at, $print ) {
		$e = null === $at ? null : $entries[ $at ];
		if ( null !== $e && in_array( $e['phase'], array( 'take', 'done' ), true ) && '' !== $print && hash_equals( (string) $e['print'], $print ) ) {
			// The same «Yes» again (a second tab): the click goes on by its form.
			return '';
		}
		$stale = __( 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live. Click Put this state live again.', 'alphabridge-mcp' );
		$asked = null !== $e && 'confirm' === $e['phase'];
		$now   = $asked && ! self::rests( $e ) && '' !== $print && hash_equals( (string) $e['print'], $print ) ? self::entrance() : null;
		$again = null === $now ? null : self::question( $now );
		if ( null === $again || ! hash_equals( (string) $e['print'], (string) $again['print'] ) ) {
			if ( $asked ) {
				unset( $entries[ $at ] );
				self::save( $entries );
			}
			return $stale;
		}
		$entries[ $at ]['phase'] = 'take';
		$entries[ $at ]['moved'] = time();
		if ( ! self::save( $entries ) ) {
			// Not kept: no round begins (A2 after Codex).
			return self::unkept();
		}
		return self::round( $entries, $at, $now );
	}

	/**
	 * A step of a click in phase take (each POST of the page, or a new
	 * click of the person): its open chain, one piece; its chain at an end,
	 * the fetching for the next round, then the round. A click that stopped
	 * or rests goes on with a fresh fetching (H2): set and goal stay; an
	 * open run of its chain goes to its end before (F3).
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @return string|WP_Error
	 */
	private static function take( array $entries, $at, $fetcher ) {
		$e     = $entries[ $at ];
		$fresh = ! empty( $e['stop'] ) || self::rests( $e );
		if ( $fresh ) {
			$e['stop']  = false;
			$e['held']  = '';
			$e['fetch'] = false;
		}
		$e['moved'] = time();
		$round      = end( $e['rounds'] );
		$chain      = null;
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $one ) {
			$chain = null === $chain && is_array( $round ) && hash_equals( (string) $one['print'], (string) $round['print'] ) ? $one : $chain;
		}
		if ( is_array( $round ) && null === $chain && empty( $e['fetch'] ) ) {
			// Its round stood, its chain never began (a request that ended
			// between, B4 after Codex): the round counts no more, and the
			// click goes on with a fresh fetching.
			array_pop( $e['rounds'] );
			$fresh = true;
		}
		if ( ! $fresh && empty( $e['fetch'] ) && is_array( $chain ) && $chain['open'] ) {
			$entries[ $at ] = $e;
			return self::chain_step( $entries, $at );
		}
		if ( empty( $e['fetch'] ) && is_array( $chain ) && '' === (string) $chain['held'] && (int) $chain['run'] > 0 ) {
			// A run of the click that a request left open goes on to its
			// end first, also where the click stopped or rests (the
			// fetching refuses while a run is open); then the click fetches
			// anew (F3 of GitHub Codex on #206).
			$entries[ $at ] = $e;
			return self::chain_step( $entries, $at, true );
		}
		$e = self::took( $e );
		if ( empty( $e['fetch'] ) ) {
			if ( ! $fresh && is_array( $chain ) && ( '' !== (string) $chain['held'] || (int) $chain['closed'] > 0 ) ) {
				// The chain stopped: so does the click (sentence 16).
				$entries[ $at ] = self::stopped( $e, (string) $chain['held'] );
				self::save( $entries );
				return '';
			}
			if ( ! $fresh && is_array( $round ) && self::goal_taken( $e ) <= (int) ( $round['took'] ?? 0 ) ) {
				// A round that took nothing the question counted ends the click.
				$entries[ $at ] = $e;
				return self::end( $entries, $at );
			}
			$e['fetch'] = true;
			$said       = AB_MCP_Sync_Pickup::begin( true, $fetcher );
		} else {
			$said = AB_MCP_Sync_Pickup::go_on( $fetcher );
		}
		if ( is_wp_error( $said ) ) {
			$entries[ $at ] = self::stopped( $e, $said->get_error_message() );
			self::save( $entries );
			return '';
		}
		$entries[ $at ] = $e;
		if ( ! self::fetched() ) {
			self::save( $entries );
			return '';
		}
		return self::round( $entries, $at, self::entrance() );
	}

	/**
	 * A round (A3, A4, H1, H2): what choose() gives over the fetched report,
	 * without what this click wrote already (it waits: again), without what
	 * the question did not count (goal; new on the copy since, it waits for
	 * the next click: F1 of GitHub Codex on #206) and without what is no
	 * longer as the question bound it (since(), before anything of it is
	 * written): changed on the live site since, or not to be read there (it
	 * is not replaced and waits: kept), or changed on the copy since, with
	 * what goes with it (it waits for the next click, which counts it); its
	 * print computed again; where something is left, its chain, kept in the
	 * entry before it begins, and its first piece; else the click is done.
	 *
	 * @param array[]    $entries The entries.
	 * @param int        $at      The entry of the click.
	 * @param array|null $in      The entrance of the person (AB_MCP_Transfer::entrance()).
	 * @return string|WP_Error
	 */
	private static function round( array $entries, $at, $in ) {
		$e     = self::took( $entries[ $at ] );
		$all   = is_array( $in ) && is_array( $in['all'] ?? null ) ? $in['all'] : null;
		$parts = null === $all ? null : self::parts( $in );
		if ( null === $parts ) {
			$entries[ $at ] = self::stopped( $e, '' );
			self::save( $entries );
			return '';
		}
		$pieces    = array_column( (array) $in['pieces'], null, 'n' );
		$rows      = (array) ( $in['unpaired']['put']['rows'] ?? array() );
		$e['wait'] = (int) ( $in['unpaired']['put']['wait'] ?? $e['wait'] );
		$source    = null;
		$goes      = array();
		foreach ( (array) $all['goes'] as $one ) {
			$n   = (int) $one['n'];
			$row = isset( $one['choice'] ) ? (array) ( $rows[ $n ] ?? array() ) : array();
			$key = isset( $one['choice'] ) ? (string) ( $row['key'] ?? '' ) : self::key( (string) ( $pieces[ $n ]['kind'] ?? '' ), (string) ( $pieces[ $n ]['ref'] ?? '' ) );
			if ( isset( $e['took'][ $key ] ) ) {
				// Written by this click already (H1): not twice, it waits.
				$e['again'][ $key ] = true;
				continue;
			}
			if ( ! isset( $e['goal'][ $key ] ) ) {
				// Not counted by the question (new on the copy since): it
				// waits for the next click (F1 of GitHub Codex on #206).
				continue;
			}
			$now   = self::bound( (array) ( $parts[ $key ] ?? array() ), $source );
			$since = self::since( (array) $e['goal'][ $key ], $now );
			if ( 'live' === $since ) {
				// Changed on the live site since the question, also a conflict
				// set back there (A3, F1 A, (2) of the local Codex on r3):
				// not replaced, it waits (sentence 21).
				$e['kept'][ $key ] = $now['ref'] > 0 ? $now['ref'] : (int) ( $e['goal'][ $key ]['ref'] ?? 0 );
				continue;
			}
			if ( '' !== $since ) {
				// Changed on the copy since the question, or what goes with
				// it (its featured image, its status; (1) of the local Codex
				// on r3): it waits for the next click, which counts it.
				continue;
			}
			$goes[] = $one;
		}
		$entries[ $at ] = $e;
		if ( array() === $goes ) {
			return self::end( $entries, $at, $in );
		}
		if ( count( $e['rounds'] ) >= max( 1, (int) $e['count']['n'] ) ) {
			// The guard against a loop (A4): the click ends here (sentence 16).
			$entries[ $at ] = array_merge( self::stopped( $e, '' ), array( 'phase' => 'done' ) );
			return self::end( $entries, $at );
		}
		$chosen          = $all;
		$chosen['goes']  = $goes;
		$chosen['print'] = AB_MCP_Transfer_All::print_of( $chosen );
		$e['rounds'][]   = array(
			'report_id' => (string) $chosen['report_id'],
			'print'     => (string) $chosen['print'],
			'took'      => self::goal_taken( $e ),
		);
		$e['fetch']      = false;
		$e['moved']      = time();
		$entries[ $at ]  = $e;
		// The round stands in the entry before its chain begins; not kept,
		// it does not begin (A2 after Codex).
		if ( ! self::save( $entries ) ) {
			return self::unkept();
		}
		$begun = AB_MCP_Transfer_All::put_round( $chosen, (string) $e['id'] );
		if ( is_wp_error( $begun ) ) {
			$entries[ $at ] = self::stopped( $e, $begun->get_error_message() );
			self::save( $entries );
			return '';
		}
		return self::chain_step( $entries, $at );
	}

	/**
	 * One piece of the chain of the last round (AB_MCP_Transfer_All::
	 * put_step()); the chain itself keeps its runs before they write. With
	 * $finish only its open run goes on (take(), F3).
	 *
	 * @param array[] $entries The entries.
	 * @param int     $at      The entry of the click.
	 * @param bool    $finish  Whether only the open run of the chain goes on.
	 * @return string
	 */
	private static function chain_step( array $entries, $at, $finish = false ) {
		$e     = $entries[ $at ];
		$round = end( $e['rounds'] );
		AB_MCP_Transfer_All::put_step( (string) $e['id'], (string) $round['print'], $finish );
		$e['moved']     = time();
		$entries[ $at ] = self::took( $e );
		self::save( $entries );
		return '';
	}

	/**
	 * The end of a click: phase done, what went live (done), what waits of
	 * what the question counted (left: sentence 17, without what sentence
	 * 21 names, with what the click wrote and the copy changed again, and
	 * with the rows that wait for their own button, wait; B7 after Codex)
	 * and the titles of what the copy did not replace (named: sentence 21).
	 * Sentence 13 only where nothing the question counted is open on any
	 * page of the report (open()); else it stopped (sentence 16; (3) of the
	 * local Codex on r3).
	 *
	 * @param array[]    $entries The entries.
	 * @param int        $at      The entry of the click.
	 * @param array|null $in      The entrance of the last fetching; null to read it.
	 * @return string Sentence 13, or '' where it stopped.
	 */
	private static function end( array $entries, $at, $in = null ) {
		$e = self::took( $entries[ $at ] );
		if ( empty( $e['stop'] ) && self::open( $e, $in ?? self::entrance() ) ) {
			$e = self::stopped( $e, '' );
		}
		$e['phase'] = 'done';
		$e['fetch'] = false;
		$e['ended'] = time();
		$e['done']  = self::went( $e );
		$kept       = array_diff_key( (array) $e['kept'], $e['took'] );
		$e['left']  = count( array_diff_key( (array) $e['goal'], $e['took'], $kept ) ) + count( array_intersect_key( (array) $e['again'], $e['goal'] ) ) + (int) $e['wait'];
		$e['named'] = array();
		foreach ( $kept as $live ) {
			$post         = $live > 0 ? get_post( (int) $live ) : null;
			$e['named'][] = $post instanceof WP_Post && '' !== (string) $post->post_title ? (string) $post->post_title : '#' . (int) $live;
		}
		$entries[ $at ] = $e;
		self::save( $entries );
		return empty( $e['stop'] ) ? __( 'Live. Your visitors see it now.', 'alphabridge-mcp' ) : '';
	}

	/**
	 * A click that stops (sentence 16): the cause, '' for none.
	 *
	 * @param array  $e     The entry.
	 * @param string $cause The sentence of the cause.
	 * @return array
	 */
	private static function stopped( array $e, $cause ) {
		$e['stop']  = true;
		$e['held']  = (string) $cause;
		$e['fetch'] = false;
		return $e;
	}

	/* ------------------------------------------------- what the click did */

	/**
	 * The entry with what the runs of its chains wrote (took), read once a
	 * run is closed (seen): each object a write step wrote (done, or
	 * unclear with its object here), by its key on staging, as the chains
	 * read their arrivals.
	 *
	 * @param array $e The entry.
	 * @return array
	 */
	private static function took( array $e ) {
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			foreach ( (array) $chain['runs'] as $id ) {
				if ( isset( $e['seen'][ (int) $id ] ) ) {
					continue;
				}
				$keys = self::written( (int) $id );
				if ( null !== $keys ) {
					$e['seen'][ (int) $id ] = true;
					$e['took']             += $keys;
				}
			}
		}
		return $e;
	}

	/**
	 * The objects a closed run wrote, by key; null while it is open or does
	 * not read.
	 *
	 * @param int $run_id The run.
	 * @return array<string,true>|null
	 */
	private static function written( $run_id ) {
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		if ( ! is_array( $run ) || ! in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ) {
			return null;
		}
		$of = array();
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && isset( $object['seq'], $object['kind'], $object['staging_ref'] ) ) {
				$of[ (int) $object['seq'] ] = self::key( (string) $object['kind'], (string) $object['staging_ref'] );
			}
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		if ( ! is_array( $steps ) ) {
			// Not read: read again with the next step, never as nothing written (B5 after Codex).
			return null;
		}
		$out = array();
		foreach ( $steps as $step ) {
			$state = $step['state'] ?? null;
			if ( 'write' === ( $step['op'] ?? null ) && isset( $of[ (int) ( $step['seq'] ?? 0 ) ] ) && ( 'done' === $state || ( 'unclear' === $state && (int) ( $step['result']['live_ref'] ?? 0 ) > 0 ) ) ) {
				$out[ $of[ (int) $step['seq'] ] ] = true;
			}
		}
		return $out;
	}

	/**
	 * How many of what the question counted the click took, never more
	 * than it counted (sentence 9).
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function goal_taken( array $e ) {
		return min( (int) $e['count']['n'], count( array_intersect_key( (array) $e['took'], (array) $e['goal'] ) ) );
	}

	/**
	 * The changes that went live with the click, as its chains count them
	 * (taken over, and what they brought along past the first 50).
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function went( array $e ) {
		$done = 0;
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			$done += (int) $chain['done'];
		}
		return $done;
	}

	/* --------------------------------------------------------- the question */

	/**
	 * The numbers the question shows (the seam for Pz): n, the pieces of
	 * the whole report a takeover writes and the conflicts of active pairs
	 * of it (set); m, the conflicts. Null without a done report. Reads only.
	 *
	 * @param array|null $in The entrance of the person (AB_MCP_Transfer::entrance()).
	 * @return array{n:int,m:int}|null
	 */
	public static function counted( $in ) {
		$put = is_array( $in ) && ! empty( $in['report']['done'] ) ? ( $in['unpaired']['put'] ?? null ) : null;
		if ( ! is_array( $put ) ) {
			return null;
		}
		return array(
			'n' => count( (array) $put['goal'] ) + count( (array) $put['set'] ),
			'm' => count( (array) $put['set'] ),
		);
	}

	/**
	 * The question over the entrance: report_id, count (counted()), set with
	 * the fingerprint of the version on the live site of each now, goal with
	 * what it binds of each (bound()), and the print over report_id, n, m,
	 * set and the newest run of the site. Null without a done report.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array|null
	 */
	private static function question( $in ) {
		$count = self::counted( $in );
		if ( null === $count ) {
			return null;
		}
		$parts = self::parts( $in );
		if ( null === $parts ) {
			return null;
		}
		$put    = $in['unpaired']['put'];
		$source = null;
		$set    = array();
		$goal   = array();
		foreach ( $parts as $key => $one ) {
			$goal[ $key ] = self::bound( $one, $source );
		}
		foreach ( (array) $put['set'] as $one ) {
			$one                             = array_intersect_key( (array) $one, array_flip( array( 'pair', 'kind', 'subtype', 'live', 'key' ) ) );
			$set[ 'p' . (int) $one['pair'] ] = $one + array( 'hash' => $goal[ (string) $one['key'] ]['live'] );
		}
		ksort( $set );
		$out          = array(
			'report_id' => (string) $in['report']['report_id'],
			'count'     => $count,
			'set'       => $set,
			'goal'      => $goal,
			'wait'      => (int) ( $put['wait'] ?? 0 ),
			// Of n, how many are not published on the copy and go live as
			// they are there, unseen by the visitors (B8 after Codex).
			'hidden'    => (int) ( $put['hidden'] ?? 0 ),
		);
		$out['print'] = hash( 'sha256', (string) wp_json_encode( array( $out['report_id'], $count['n'], $count['m'], array_map( static fn( array $one ): array => array( (int) $one['pair'], (string) $one['hash'] ), array_values( $set ) ), AB_MCP_Transfer_All::latest() ) ) );
		return $out;
	}

	/**
	 * The fingerprint of the version of an object of set on the live site
	 * now: the hash its writer reads (as Take all back compares it,
	 * AB_MCP_Transfer_All::as_written()); '' where none reads.
	 *
	 * @param array      $one    kind, subtype, live.
	 * @param array|null $source The source of this site, read once.
	 * @return string
	 */
	private static function live_hash( array $one, &$source ) {
		if ( null === $source ) {
			$partner = AB_MCP_Sync_Anchor::partner();
			$source  = is_wp_error( $partner ) ? array() : AB_MCP_Sync_Inventory::source( array( home_url(), (string) $partner ), AB_MCP_Sync_Inventory::BUDGET );
		}
		$writer = AB_MCP_Sync_Engine::writer( (string) ( $one['kind'] ?? '' ), (string) ( $one['subtype'] ?? '' ) );
		$hash   = null === $writer || ! is_array( $source ) || array() === $source || ! method_exists( $writer, 'live_hash' ) ? null : $writer::live_hash( (int) ( $one['live'] ?? 0 ), $source );
		return is_string( $hash ) ? $hash : '';
	}

	/**
	 * What the question counts in an entrance, by key: every piece of goal
	 * and each conflict of set over all pages of the report, as
	 * AB_MCP_Transfer::put_part() gives it, with its version on staging
	 * (staging) and that of each object that goes with it (with, by key):
	 * the hashes of the staging lines of the report, which bind a plan to
	 * what the report compared (AB_MCP_Sync_Push::plan()). Null where the
	 * report or its lines do not read. Reads only.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array[]|null
	 */
	private static function parts( $in ) {
		$put    = is_array( $in ) && ! empty( $in['report']['done'] ) ? ( $in['unpaired']['put'] ?? null ) : null;
		$active = AB_MCP_Sync_Anchor::active();
		$found  = is_array( $put ) && is_array( $active ) ? AB_MCP_Sync_Report::find( (string) $in['report']['report_id'], (string) $active['source_id'] ) : null;
		$lines  = is_array( $found ) ? AB_MCP_Sync_Report::packages( (array) $found['head']['packages'] ) : null;
		if ( ! is_array( $lines ) ) {
			return null;
		}
		$versions = array();
		foreach ( (array) $lines['lines'] as $line ) {
			if ( is_array( $line ) && isset( $line['kind'], $line['ref'], $line['hash'] ) ) {
				$versions[ self::key( (string) $line['kind'], AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ) ] = (string) $line['hash'];
			}
		}
		$out = array();
		foreach ( (array) $put['goal'] as $key => $one ) {
			$out[ (string) $key ] = (array) $one;
		}
		foreach ( (array) $put['set'] as $one ) {
			$out[ (string) $one['key'] ] = (array) $one;
		}
		foreach ( $out as $key => $one ) {
			$with                   = array_map( 'strval', (array) ( $one['with'] ?? array() ) );
			$out[ $key ]['staging'] = (string) ( $versions[ $key ] ?? '' );
			$out[ $key ]['with']    = array_combine( $with, array_map( static fn( string $one ): string => (string) ( $versions[ $one ] ?? '' ), $with ) );
		}
		return $out;
	}

	/**
	 * What the question binds of a thing it counts (the steering 20.12.2026:
	 * «Die Rückfrage bindet je gezähltes Stück seine Fassung»): its version
	 * on staging and that of each object that goes with it (staging, with),
	 * its object on this site (ref, 0 for none) and the fingerprint of its
	 * version there (live, live_hash(); '' for none). since() compares
	 * part by part, so a click that binds more parts (the seam for Pz)
	 * needs no other compare.
	 *
	 * @param array      $one    A part of parts().
	 * @param array|null $source The source of this site, read once.
	 * @return array
	 */
	private static function bound( array $one, &$source ) {
		$ref = (int) ( $one['live'] ?? 0 );
		return array(
			'staging' => (string) ( $one['staging'] ?? '' ),
			'with'    => array_map( 'strval', (array) ( $one['with'] ?? array() ) ),
			'ref'     => $ref,
			'live'    => $ref > 0 ? self::live_hash( $one, $source ) : '',
		);
	}

	/**
	 * Where a thing the question counted stands now ($now, bound()) against
	 * what the question bound of it ($was): '' as bound; live where a part
	 * of this site (LIVE) is another, or its version there does not read
	 * (it is not replaced); copy where only a part of the copy is another:
	 * its own version, or an object goes with it that is not the one bound
	 * (each of a list such as with must be bound as it is now; one that
	 * went live meanwhile goes with it no more).
	 *
	 * @param array $was What the question bound.
	 * @param array $now The same read now.
	 * @return string '', live or copy.
	 */
	private static function since( array $was, array $now ) {
		if ( (int) $now['ref'] > 0 && '' === (string) $now['live'] ) {
			return 'live';
		}
		$out = '';
		foreach ( $now as $part => $value ) {
			$held = is_array( $value ) ? array() === array_diff_assoc( $value, (array) ( $was[ $part ] ?? array() ) ) : (string) $value === (string) ( $was[ $part ] ?? '' );
			if ( ! $held && in_array( $part, self::LIVE, true ) ) {
				return 'live';
			}
			$out = $held ? $out : 'copy';
		}
		return $out;
	}

	/**
	 * Whether something the question counted is open: on any page of the
	 * report of $in, not written by the click, not kept, and still as the
	 * question bound it (since()), so that the click could still take it;
	 * also where the report does not read (nothing says that none is).
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the last fetching.
	 * @return bool
	 */
	private static function open( array $e, $in ) {
		$parts  = self::parts( $in );
		$source = null;
		if ( null === $parts ) {
			return true;
		}
		foreach ( $parts as $key => $one ) {
			if ( isset( $e['goal'][ $key ] ) && ! isset( $e['took'][ $key ] ) && ! isset( $e['kept'][ $key ] ) && '' === self::since( (array) $e['goal'][ $key ], self::bound( $one, $source ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The entrance of the person with the confirmed key.
	 *
	 * @return array|null
	 */
	private static function entrance() {
		$active = AB_MCP_Sync_Anchor::active();
		return is_array( $active ) ? AB_MCP_Transfer::entrance( (string) $active['source_id'] ) : null;
	}

	/**
	 * Whether the fetching of the person is done without a code.
	 *
	 * @return bool
	 */
	private static function fetched() {
		$state = AB_MCP_Sync_Pickup::state();
		return is_array( $state ) && 'done' === $state['stage'] && '' === (string) $state['code'];
	}

	/**
	 * The key of an object on staging, as unpaired() keys goal.
	 *
	 * @param string $kind The kind.
	 * @param string $ref  Its ref on staging.
	 * @return string
	 */
	private static function key( $kind, $ref ) {
		return (string) $kind . '|' . (string) $ref;
	}

	/* ----------------------------------------------------------- the entries */

	/**
	 * A new entry, phase check.
	 *
	 * @return array
	 */
	private static function blank() {
		$now = time();
		return array(
			'id'        => bin2hex( random_bytes( 8 ) ),
			'user'      => (int) get_current_user_id(),
			'begun'     => $now,
			'moved'     => $now,
			'phase'     => 'check',
			'stop'      => false,
			'held'      => '',
			'report_id' => '',
			'count'     => array(
				'n' => 0,
				'm' => 0,
			),
			'set'       => array(),
			'goal'      => array(),
			'print'     => '',
			'rounds'    => array(),
			'fetch'     => false,
			'took'      => array(),
			'seen'      => array(),
			'kept'      => array(),
			'again'     => array(),
			'wait'      => 0,
			'hidden'    => 0,
			'done'      => 0,
			'left'      => 0,
			'named'     => array(),
			'ended'     => 0,
			'undo'      => null,
			'undone'    => 0,
		);
	}

	/**
	 * The entries in a known shape, the newest first, past the cache of the
	 * options, as the lock is taken past it.
	 *
	 * @return array[]
	 */
	private static function entries() {
		wp_cache_delete( self::OPTION, 'options' );
		$list = get_option( self::OPTION, array() );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $one ) {
			if ( is_array( $one ) && isset( $one['id'], $one['user'], $one['phase'], $one['moved'], $one['count'], $one['rounds'] ) ) {
				$out[] = $one + self::blank();
			}
		}
		return $out;
	}

	/**
	 * Keep the entries, not autoloaded: whether they stand as given
	 * (update_option() says false also where nothing changed, so then what
	 * stands counts; A2 after Codex at the end of P).
	 *
	 * @param array[] $entries The entries, the newest first.
	 * @return bool
	 */
	private static function save( array $entries ) {
		$entries = array_values( $entries );
		if ( update_option( self::OPTION, $entries, false ) ) {
			return true;
		}
		wp_cache_delete( self::OPTION, 'options' );
		return get_option( self::OPTION, null ) === $entries;
	}

	/**
	 * The refusal where this site did not keep the entries (save()): the
	 * step wrote nothing on it (A2 after Codex at the end of P).
	 *
	 * @return WP_Error
	 */
	private static function unkept() {
		// The line for the person, then the line for the host.
		return new WP_Error( 'ab_mcp_put_live_unkept', __( 'That did not work: your live site could not save its progress. Ask your host for help, then reload this page.', 'alphabridge-mcp' ) . ' ' . __( 'For your host: the database of this site refused a write to its options table.', 'alphabridge-mcp' ) );
	}

	/**
	 * The refusal of «Cancel» or «Undo» from a page that showed a question,
	 * a click or a state that no longer stands: nothing changed (B6 after
	 * Codex at the end of P).
	 *
	 * @return WP_Error
	 */
	private static function stale() {
		return new WP_Error( 'ab_mcp_put_live_stale', __( 'This page was out of date. Nothing was changed. Open AlphaBridge → Staging again and try again.', 'alphabridge-mcp' ) );
	}

	/**
	 * The older entries that stay when a new one begins: a click that holds
	 * others (runs()), and each with a chain «Take over all» still keeps
	 * (its runs can go back); the others go.
	 *
	 * @param array[] $entries The entries, the newest first.
	 * @return array[]
	 */
	private static function kept( array $entries ) {
		$out = array();
		foreach ( $entries as $one ) {
			if ( self::runs( $one ) || array() !== AB_MCP_Transfer_All::put_chains( (string) $one['id'] ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}

	/**
	 * Whether a click goes on and holds a click of another person: not
	 * done, not stopped, its last step less than FRESH seconds ago.
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function runs( array $e ) {
		if ( 'undone' === $e['phase'] ) {
			// Its Undo goes on.
			return AB_MCP_Transfer_All::undo_said( $e['undo'] )['open'];
		}
		return in_array( $e['phase'], array( 'check', 'confirm', 'take' ), true ) && empty( $e['stop'] ) && ! self::rests( $e );
	}

	/**
	 * Whether a click rests: its last step FRESH seconds ago or longer.
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function rests( array $e ) {
		return time() - (int) $e['moved'] >= AB_MCP_Transfer_All::FRESH;
	}

	/* ------------------------------------------------------------- the page */

	/**
	 * What the card «Your staging copy is ready» shows of «Put this state
	 * live» (E): n, the changes of the copy not live yet as the last done
	 * report counts them (sentence 2 or 3; null without one); other,
	 * whether a click of another person goes on (sentence 19); marks,
	 * whether the click of the person goes on and does not rest (its form
	 * carries the mark, no other form does); click, the newest click of the
	 * person where it stands, else null; line, that click where it put
	 * something live, else the newest click of the site that did, with
	 * mine. Reads only.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array{n:int|null,other:bool,marks:bool,click:array|null,line:array|null}
	 */
	public static function shown( $in = null ) {
		require_once __DIR__ . '/sync/class-sync-pickup.php';
		$count = self::counted( $in );
		$out   = array(
			'n'     => null === $count ? null : (int) $count['n'],
			'other' => false,
			'marks' => false,
			'click' => null,
			'line'  => null,
		);
		$me    = (int) get_current_user_id();
		$lined = static fn( array $one ): bool => in_array( $one['phase'], array( 'done', 'undone' ), true ) || ( 'take' === $one['phase'] && ! self::runs( $one ) );
		$mine  = null;
		foreach ( self::entries() as $one ) {
			$out['other'] = $out['other'] || ( $me !== (int) $one['user'] && self::runs( $one ) );
			if ( null === $out['click'] && $me === (int) $one['user'] ) {
				$out['click'] = self::status( $one );
				$out['marks'] = self::runs( $one ) && in_array( $one['phase'], array( 'check', 'take', 'undone' ), true );
				$mine         = $lined( $one ) ? $out['click'] + array( 'mine' => true ) : null;
			}
			if ( null === $out['line'] && $lined( $one ) ) {
				$out['line'] = self::status( $one ) + array( 'mine' => $me === (int) $one['user'] );
			}
		}
		// A later click of another person does not take the line of the
		// newest click of the person, nor its Undo (B2 after Codex).
		$out['line'] = $mine ?? $out['line'];
		return $out;
	}

	/**
	 * Where a click stands, for the card.
	 *
	 * @param array $e The entry.
	 * @return array
	 */
	private static function status( array $e ) {
		$stopped = ! empty( $e['stop'] ) || ( 'take' === $e['phase'] && self::rests( $e ) );
		$done    = 'done' === $e['phase'] ? (int) $e['done'] : self::went( $e );
		$taken   = self::goal_taken( $e );
		$fetch   = 'check' === $e['phase'] || ! empty( $e['fetch'] );
		return array(
			'id'     => (string) $e['id'],
			'phase'  => (string) $e['phase'],
			'rests'  => self::rests( $e ),
			'stop'   => $stopped,
			'held'   => (string) $e['held'],
			'print'  => (string) $e['print'],
			'n'      => (int) $e['count']['n'],
			'm'      => (int) $e['count']['m'],
			'h'      => (int) $e['hidden'],
			'taken'  => $taken,
			'done'   => $done,
			'left'   => (int) $e['left'],
			'named'  => array_values( (array) $e['named'] ),
			'ended'  => (int) $e['ended'],
			'moved'  => (int) $e['moved'],
			'rounds' => count( (array) $e['rounds'] ),
			// What moves with each step, for the mark of the page.
			'stand'  => 'put' . substr( (string) $e['id'], 0, 8 ) . ':' . $e['phase'] . ':' . count( (array) $e['rounds'] ) . ':' . $taken . ':' . $done . ':' . (int) $e['moved'] . ( $fetch ? ':' . AB_MCP_Sync_Pickup::footprint() : '' ),
			'undo'   => self::undo_status( $e ),
		);
	}

	/**
	 * Where «Undo» of a click stands, for its line (D): can, whether the
	 * button is offered (undoable(), or an Undo that stopped before its
	 * end); undone, the time it took every run back (sentence 12), 0
	 * before; and AB_MCP_Transfer_All::undo_said() of it. Null for a click
	 * without one.
	 *
	 * @param array $e The entry.
	 * @return array|null
	 */
	private static function undo_status( array $e ) {
		$undone = 'undone' === $e['phase'];
		if ( ! $undone && ! in_array( $e['phase'], array( 'take', 'done' ), true ) ) {
			return null;
		}
		$said = AB_MCP_Transfer_All::undo_said( $e['undo'] );
		return array(
			'can'    => $undone ? ! $said['open'] && 0 === (int) $e['undone'] : ! self::runs( $e ) && self::undoable( $e ),
			'undone' => (int) $e['undone'],
		) + $said;
	}

	/**
	 * A sentence of a cause the card may show: where it names a button that
	 * stands only under «More settings» → «Takeover» (H3), in English or in
	 * the language of the site, elsewhere() in its place (the cause stands
	 * there, in its row or in the form of the fetching; P2-B1 of Prüfstelle
	 * 2), so the card keeps an answer and a way.
	 *
	 * @param string $text The sentence.
	 * @return string
	 */
	public static function plain( $text ) {
		/* translators: %d: how many pages, posts and images the click takes over. */
		$all   = trim( str_replace( array( '(%d)', '%d' ), '', __( 'Take over all %d', 'alphabridge-mcp' ) ) );
		$names = array_merge( self::NAMES, array( __( 'Fetch the state from staging', 'alphabridge-mcp' ), $all, __( 'Take all back', 'alphabridge-mcp' ) ) );
		foreach ( array_filter( $names ) as $name ) {
			if ( false !== strpos( (string) $text, (string) $name ) ) {
				return self::elsewhere();
			}
		}
		return (string) $text;
	}

	/**
	 * The way to a cause that names a button of «More settings»: the card
	 * shows it as a link to «More settings» → «Takeover»
	 * (AB_MCP_Transfer_View::put_said()).
	 *
	 * @return string
	 */
	public static function elsewhere() {
		return __( 'Why, and what to do, is under More settings → Takeover.', 'alphabridge-mcp' );
	}
}
