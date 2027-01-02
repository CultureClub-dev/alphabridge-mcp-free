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
 * not published on the copy; B8 after Codex) and unseen (the keys of those
 * the live site does not show either, also of what goes into the trash), set (every conflict of an active
 * pair of the whole report the question confirmed, by its pair,
 * with the fingerprint of its version on the live site then: the hash
 * its writer reads, as Take all back compares it), goal (every piece n
 * counts and each of set, by its key, with the version the question
 * binds of it on both sites: bound()), print (of the question, over
 * report_id, n, m, set and the newest run of the site), binds (all the
 * question says and binds but the report: binds()) and late (that of the
 * question a late «Yes» confirmed, while this click fetches anew), yes (the
 * print of that question once it went live), rounds (each with
 * the report and the print of its chain, kept before its chain begins),
 * fetch (a fetching for the next round goes on), took (every object a run
 * of the click wrote, by key), seen (the runs read for it), kept (what
 * the copy did not replace because it was changed on the live site after
 * the question or was not in it, by key: its live object), read (the
 * report it read last, with «Undo» the newest there was, and how much took of
 * the click and of its entrance held then: what it wrote after that stands in
 * this report all the same, remains()), again (what
 * the click wrote and the copy changed again, which waits), refused (the
 * pieces whose run or plan found a rule of their own, by key, each with
 * its lock: the click leaves them, left_of()), retried (after which round
 * it tried those of AGAIN once more, 0 before, retry()), unsure (whether
 * the check of a run of it could not run whole: said once at the end),
 * fatal (the run after which it stopped for a new fatal error in the log of
 * this site, 0 for none; it stops for that once, judged()) and fatals
 * (whether a later run found more), done (the changes that went live),
 * wait (how many rows of the report of the question wait for their own
 * button: unclear pairs and rows changed on both sites outside set; B7
 * after Codex at the end of P), open and named (at its end: what it counted
 * and did not bring, by key; the titles of sentence 21), stayed (the titles
 * of the pages and posts it was to lay into the trash that were changed on
 * the live site after the question), still (the menu items, categories and
 * tags it was to take out of it, the same, by key), behind (each widget area and menu
 * its theme switch left behind: kind, name), ended; past (the print of the
 * interruption the person went past last, past()), half (that of one that
 * could not be closed, as files are only half here), passes (the run the
 * person goes past and that print, while its close is not noted), back (the
 * print of the interruption its Undo began from), closes (the run that Undo
 * closes, until what it left without an object is out, 0 for none), orphans
 * (the runs that may have left something new nobody proves, orphans()) and
 * redo (by key what a request the server ended was writing then, whether the
 * click bound it anew since, redone()); undo (its Undo as
 * AB_MCP_Transfer_All::put_back() keeps it, null before) and
 * undone (the time the Undo took every run back, 0 before; phase undone
 * from its first step on); stay and more (what the question says of the
 * changes of the copy that are no piece: how many stay as they are on
 * the live site, and without Pro how many would go with Pro; Pz of
 * «Pro-Klick»); trash (what it says of each page and post, menu item,
 * category and tag removed on the copy, trash_said()); pro (null where no entrance listed anything): the part
 * of the entrance (see admit()) with the list its question confirmed
 * (list, by key; the print binds it), the groups and names its sentences
 * say (groups, new, gone, on, off, theme), where the rounds stand (part: code, chain or
 * content; round, from: what was taken when it began; fetch: a fresh
 * fetching before the part; chain: the print of the chain of the round;
 * fresh: the click goes on after it stopped or rested; mend: the run the
 * person went past whose units the entrance still pairs anew, 0 for none),
 * begins (the time
 * a step of the entrance began that may begin a run, 0 for none), runs
 * (each run of the entrance by its part, kept before it writes: N2),
 * took and seen (what those runs wrote, by key, and the runs read), places
 * and moved (with a theme switch in the list: what it can move on this
 * site, at the question and right before the step that switches, and the
 * logo the switch would leave behind; in the
 * Undo also before the step that switches back; AB_MCP_Put_Live_Theme).
 *
 * With an entrance that lists something (F2 of «Pro-Klick»), a round has
 * three parts: (1) the part code of the entrance; (2) the chain of the
 * pieces as without it, over a fresh fetching where the part before
 * wrote; (3) the part content of the entrance, the same. A part with
 * nothing to do is left out (skip). Each request takes one step of a
 * part, never after a fetching (H1 of the probe K1). Without it, or
 * where it lists nothing, a round is the chain of the pieces, as before.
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

require_once __DIR__ . '/class-put-live-theme.php';
require_once __DIR__ . '/class-put-live-address.php';
require_once __DIR__ . '/class-put-live-plugin.php';
require_once __DIR__ . '/class-put-live-way.php';
require_once __DIR__ . '/class-put-live-post.php';
require_once __DIR__ . '/class-transfer-view.php';

/**
 * Class AB_MCP_Put_Live
 */
final class AB_MCP_Put_Live {

	/**
	 * The option of the clicks (see the head of the file), not autoloaded;
	 * uninstall.php removes it.
	 */
	const OPTION = 'ab_mcp_put_live';

	/** @var bool Whether this request goes on with a click (ended_here()) and is not at its end (came_through()). */
	private static $goes = false;

	/**
	 * The buttons the card never names as a way (H3): they stand under
	 * «More settings» → «Takeover» only.
	 */
	const NAMES = array( 'Fetch the state from staging', 'Put all live', 'Undo all', 'Put live' );

	/**
	 * The parts of what the question binds of a thing it counts (bound())
	 * that are of this site; every other part is of the copy (since()).
	 */
	const LIVE = array( 'ref', 'live', 'places' );

	/**
	 * The static methods an entrance has (admit(); N2 of «Pro-Klick»):
	 * names( $report_id ), what fetching brings beside the pieces, as
	 * AB_MCP_Sync_Pickup::begin() takes it (null for nothing);
	 * listed( $in ), over the entrance of the person (AB_MCP_Transfer::
	 * entrance()) of the question: list (what its click puts live, each by
	 * its key kind|ref on staging, a unit of code subtype|ref, as the entry
	 * of the report it lists: kind, subtype, staging ref, live ref and
	 * single.with, a unit kind environment, subtype and ref, and name where
	 * sentence 21 names it otherwise; the question adds bound, what it binds
	 * of it, pro_bound(), and the print binds the list; in step() the
	 * entrance writes a thing only where confirmed() says it is still the
	 * one confirmed, F4), groups
	 * (GROUPS, how many of each go live), new and gone (the names of the
	 * plugins and themes that go live in a new version, and that are
	 * removed into a backup), on, off and theme (the names of the plugins
	 * that are turned on and turned off, and of the theme that is switched
	 * to; «bau-undo-ende», Punkt 2; each as name of its entry in list, by
	 * which the end of the click finds it, announced()), both (BOTH), quiet
	 * (QUIET), and of an entrance without quiet stay
	 * (how many changes of the copy stay as they are on the live site; not
	 * the pieces); null for nothing; step( $part, $click,
	 * $keep ), one step of the part code or content (STEPS: skip, step,
	 * wrote, end; a WP_Error stops the click with its sentence): $click
	 * holds put, user, round, list, runs (by run, its part), took (what the
	 * click wrote, by key) and finish (go on only with an open run of the
	 * click); it calls $keep( $run_id ) for a run it began, after it was
	 * begun and before its first step writes, and goes on only where that
	 * gave true (else it answers the WP_Error $keep gave); whether a run it
	 * closed counts as done, so that the part goes on, it asks
	 * AB_MCP_Transfer_Held::done(), as the chain does; runs( $run_ids ),
	 * what each closed run of the entrance wrote beside the objects of its
	 * plan (its units of code), by key; accept_back( $run_id ), the
	 * numbers of the steps of a run whose way back needs accept (F5).
	 *
	 * One method more is voluntary, not in SEAM (an older entrance has none
	 * and the Undo goes as without it; pro_changed()): changed_since(
	 * $run_id ), array<int,true> by the seq of each write step of the closed
	 * run whose unit is on the live site no longer as that run left it, as a
	 * person changed its files since, and is not taken back; every such step
	 * of the unit, also the one that switched it. The Undo leaves these steps
	 * out, so the unit stays as it is, and its line counts it (sentence 15).
	 * An empty array for none; it only reads, and is asked at each plan of the
	 * Undo and again before a way back an earlier request left open goes on.
	 * Any other answer (it throws, a WP_Error, a single value, a key that
	 * is no seq, a value that is no boolean) is none: the run stays as it is
	 * and counts as not read (sentence 26), and a way back left open does not
	 * go on.
	 *
	 * Another voluntary one: mend( $run_id, $click ), one step of pairing anew
	 * the units of code of a run of the click the person closed as checked
	 * (past()), whose pairs that left unclear or never made: step, it goes on
	 * with the next request; end, it is over. An entrance without it leaves a
	 * run the server ended as before: no click goes past it (broke()).
	 *
	 * And prepare( $report_id ), asked once a report is fetched, before
	 * listed(): what that needs over the report and takes much memory, found and
	 * kept; true where it was found only now, so the next request asks the
	 * question where little memory is left (prepares()).
	 */
	const SEAM = array( 'names', 'listed', 'step', 'runs', 'accept_back' );

	/**
	 * What a step of an entrance answers: skip, nothing to do in this part
	 * (it is left out, nothing begun; the click goes on in the same
	 * request); step, a step made, the part goes on; wrote, the part is at
	 * its end and wrote (the next part goes over a fresh fetching); end,
	 * the part is at its end and wrote nothing.
	 */
	const STEPS = array( 'skip', 'step', 'wrote', 'end' );

	/**
	 * The key of listed() of the entrance under which it says how many things
	 * of its list this site changed as well: the question counts them with
	 * its own (sentence 7). An entrance lists such a thing only over a Free
	 * with this constant.
	 */
	const BOTH = 'both';

	/**
	 * The key of listed() of the entrance under which it names, each by its
	 * key as in list, the changes of the copy it leaves out on purpose (an
	 * empty entry WordPress makes by itself; an empty array for none): they
	 * are in no number and no name of the card. How many stay is then counted
	 * here, out of the same report as the names; stay is read only of an
	 * entrance that does not give this key.
	 */
	const QUIET = 'quiet';

	/**
	 * The field of an entry of the list of an entrance that says in which line
	 * the question names it: new, not on the live site yet; both, changed there
	 * as well, and replaced. Without it the question counts it only.
	 */
	const LINE = 'line';

	/**
	 * The third line (LINE): what a person deleted on the copy and the click
	 * takes out of the live site: a page or a post into its trash, a menu item,
	 * a category or a tag altogether. This plugin lists it itself
	 * (listed()), an entrance never does. By this constant an entrance knows
	 * that the click does so; whether the click does here, trashes() says.
	 */
	const TRASH = 'trash';

	/**
	 * The key of listed() of the entrance under which it names, each by its
	 * key as in put of AB_MCP_Transfer::unpaired(), what the click would take
	 * out of the live site (TRASH) and the entrance holds back, an item of a
	 * menu that keeps its position for example: it is in no list of the click,
	 * stays, and the list says why: held_menu of a menu item, held_link of a
	 * category or tag, and of a page or post, which the entrance names only
	 * where a menu that stays with its position links to it. One above such a
	 * page it names with under instead (key => under), and with empty an item of
	 * a menu whose new items stay on the copy (key => empty); removed of every
	 * other.
	 */
	const KEEPS = 'keeps';

	/** words of the question where the copy sends what a person translated there, but some of its translations stay. */
	const SOME = 'some';

	/**
	 * The key of listed() of the entrance under which it names the menus the
	 * list has a sentence of its own for, each by its key as in put of
	 * AB_MCP_Transfer::unpaired(): name, the click would write it, but another
	 * menu of this site has its name; place, it was deleted on the copy, and the
	 * menu that takes a position there which it still has here is not there yet;
	 * so each of its items the list names by itself. In the place of place the
	 * keys of the menus that take its positions, where each goes with the click.
	 */
	const MENUS = 'menus';

	/**
	 * The key of listed() of the entrance under which it names the settings of
	 * a theme that stay for a reason of their own, each by its key as in put of
	 * AB_MCP_Transfer::unpaired(): lock (AB_MCP_Transfer_Held::VERSION or
	 * UNOFFERED) and, for VERSION, theme, the name of the theme.
	 */
	const SETTINGS = 'settings_held';

	/** The groups of listed() the question names («Also going live: …»). */
	const GROUPS = array( 'design', 'plugins', 'settings' );

	/**
	 * The rounds a click with an entrance takes beyond max( 1, n ): one for
	 * the font file after its family and faces, one for the plugin a run
	 * made that is switched on in the next (N4 of «Pro-Klick»).
	 */
	const PRO_ROUNDS = 2;

	/** @var string|null The class of the entrance (admit()), null for none. */
	private static $entrance = null;

	/** @var array|null The list of the click whose step of the entrance goes on (confirmed()), null outside one. */
	private static $asked = null;

	/** @var array<string,true> What that click wrote so far, by key (its took; confirmed(), K5). */
	private static $made = array();

	/** @var array<int,string> The runs of the entrance of that click, by id (first_on()). */
	private static $runs = array();

	/** @var array|null The report that step goes over (report of entrance()), read once for all confirmed() is asked in it. */
	private static $over = null;

	/** @var array[] What context() read of a report, by report and source (one at a time). */
	private static $context = array();

	/** The locks something else of the same click can lift: another piece frees the address, a part of the entrance brings the template (retry()). */
	const AGAIN = array( 'post:slug_collision', 'post:page_template' );

	/** The refusals of a unit another round of the same click can lift: a must-use file whose folder comes first, a pair the next report reads anew, the time of one call (refused_units()). */
	const ROUND_AGAIN = array( 'code:mu_folder', 'code:pair', 'code:means' );

	/**
	 * Units of one file (AB_MCP_Sync_Pickup::FILE_UNITS) one round of a click
	 * brings at most, all kinds together (deal()): each takes two steps of the
	 * run of the code, and both that run and a fetching have a limit
	 * (AB_MCP_Sync_Run::MAX_STEPS, AB_MCP_Sync_Proposal::MAX_PACKAGES). The
	 * others come in the next rounds of the same click.
	 */
	const ROUND_FILES = 600;

	/** @var int The files one round brings; a test sets it smaller. */
	public static $round_files = self::ROUND_FILES;

	/** @var array|null While a step of a click fetches, the entry of that click (fetch(), fetches()); else null. */
	private static $fetching = null;

	/* ------------------------------------------------------- the entrance */

	/**
	 * Admit the entrance of «Put this state live» (N2 of «Pro-Klick»): a
	 * loaded class with every static method of SEAM, one per request (a
	 * second one is refused); null forgets it (a test, or a Pro whose
	 * licence ended in the request). Without one the click puts live what
	 * Free puts live, as before.
	 *
	 * @param string|null $class The class.
	 * @return bool Whether it is the entrance now (true for null).
	 */
	public static function admit( $class ) {
		if ( null === $class ) {
			self::$entrance = null;
			return true;
		}
		if ( ! is_string( $class ) || ! class_exists( $class ) || ( null !== self::$entrance && $class !== self::$entrance ) ) {
			return false;
		}
		foreach ( self::SEAM as $method ) {
			if ( ! is_callable( array( $class, $method ) ) ) {
				return false;
			}
		}
		self::$entrance = $class;
		return true;
	}

	/**
	 * The class of the entrance, null for none.
	 *
	 * @return string|null
	 */
	public static function admitted() {
		return self::$entrance;
	}

	/**
	 * Whether a click lays pages and posts into the trash of the live site
	 * (L1-2): the entrance of the click is there, and the one into the trash
	 * (AB_MCP_Sync_Out) takes both types. The one place that says so: an older
	 * Pro has the first alone, whose click takes nothing out, and where this
	 * is false nothing of it is worked out, said or bound.
	 *
	 * @return bool
	 */
	public static function trashes() {
		if ( null === self::$entrance ) {
			return false;
		}
		// The engine first, at which another plugin admits the entrance into the trash.
		require_once __DIR__ . '/sync/class-sync-engine.php';
		return array() === array_filter( AB_MCP_Sync_Out::TYPES, static fn( string $type ): bool => ! AB_MCP_Sync_Out::takes( 'post', $type ) );
	}

	/**
	 * Whether a click also takes menu items, categories, tags and widgets out of
	 * the live site: the entrance takes every kind this core asks it for
	 * (AB_MCP_Sync_Out::KINDS), whole menus aside, which an older one leaves.
	 * Such a Pro takes out with «Undo» what was new
	 * as well, and the question says so.
	 *
	 * @return bool
	 */
	public static function takes_all_out() {
		return self::trashes() && array() === array_filter( array_diff( AB_MCP_Sync_Out::KINDS, array( 'menu' ) ), static fn( string $kind ): bool => ! AB_MCP_Sync_Out::takes( $kind, 'term' === $kind ? 'category' : null ) );
	}

	/**
	 * What fetching brings beside the pieces for a report (N1 of
	 * «Pro-Klick»): the names() of the entrance, null without one. A
	 * fetching keeps this name (AB_MCP_Sync_Pickup::NAMERS), so a step of
	 * the button «Fetch the state from staging» that goes on with a
	 * fetching of the click still names it (F2). Without the units a run of
	 * the click that fetches has refused (refused_units()): this site would
	 * refuse the same files again; the next click names them again. Of the
	 * units of one file those of the round that fetches (deal()); before
	 * «Yes», and without a click, as many as the first round brings.
	 *
	 * @param string $report_id The report of the person, done.
	 * @return array|null
	 */
	public static function names( $report_id ) {
		$class = self::$entrance;
		$said  = null === $class ? null : $class::names( (string) $report_id );
		if ( ! is_array( $said ) || ! is_array( $said['code'] ?? null ) ) {
			return $said;
		}
		$pro   = (array) ( self::fetches()['pro'] ?? array() );
		$key   = static fn( $one ): string => is_array( $one ) ? self::key( (string) ( $one['kind'] ?? '' ), (string) ( $one['ref'] ?? '' ) ) : '';
		$files = array_filter( array_map( $key, $said['code'] ), array( self::class, 'one_file' ) );
		sort( $files, SORT_STRING );
		$round = (int) ( $pro['round'] ?? 0 ) > 0 && isset( $pro['files'] ) ? array_keys( (array) $pro['files'], (int) $pro['round'], true ) : array_slice( $files, 0, self::$round_files );
		$none  = self::pro_left( $pro ) + array_fill_keys( array_diff( $files, $round ), true );

		$said['code'] = array_values( array_filter( $said['code'], static fn( $one ): bool => ! isset( $none[ $key( $one ) ] ) ) );
		return $said;
	}

	/**
	 * What the click passes to the fetching as its names: names(), where an
	 * entrance is admitted; null otherwise.
	 *
	 * @return string|null
	 */
	private static function namer() {
		return null === self::$entrance ? null : __CLASS__ . '::names';
	}

	/* ----------------------------------------------------------- the step */

	/**
	 * One step of «Put this state live» (the handler, and the page sends
	 * the next while the click goes on): only with $confirmed true (the
	 * nonce of the form checked), for a person, on the live site with the
	 * confirmed key, under the lock of the chains. $do '' is the click or
	 * the next step, go «Yes, put live» with the print of the question,
	 * cancel «Cancel»; anew the question once more, in place of the one of the
	 * person that stands with that print, once a plugin something waited for
	 * runs here; checked the click of the person beside the sentence
	 * that a request ended in the middle of a change, with the print of that
	 * interruption (past()): the form that carries it has no mark, so the page
	 * never sends it by itself.
	 *
	 * texts makes what a person translated on the copy go where this site has
	 * another translation, of one language, and begins anew with its question
	 * (AB_MCP_Sync_Translations::release()); its print is that of the question,
	 * or of the report the list of what stays is of (print_of()).
	 *
	 * @param string      $do        '', go, cancel, anew, checked or texts.
	 * @param string      $print     The print of the question the card showed, or of the interruption ('' for the click).
	 * @param bool        $confirmed True only after the nonce of the form was checked.
	 * @param object|null $fetcher   The fetcher of the fetching (AB_MCP_Sync_Pickup::begin()); null for that of production.
	 * @param string      $language  The language of texts.
	 * @return string|WP_Error What the card says once ('' where its state says it).
	 */
	public static function step( $do, $print, $confirmed, $fetcher = null, $language = '' ) {
		return self::gated(
			$confirmed,
			static function () use ( $do, $print, $fetcher, $language ) {
				$said = self::locked( (string) $do, (string) $print, $fetcher, (string) $language );
				self::came_through();
				return $said;
			}
		);
	}

	/**
	 * One step of «Undo» of the click of the person the card offers it for,
	 * her newest, then click by click the one before (undo_at(); D, H1): the
	 * handler, and the page sends the next while it goes on. Only with
	 * $confirmed true (the nonce of the form, bound to the print of the
	 * click, checked), for a person, on the live site with the confirmed
	 * key, under the lock of the chains, and only for that click with $print,
	 * that put something live; else nothing
	 * happens. No question first (as in the picture): the first step sets
	 * the click undone (after it no round begins), then AB_MCP_Transfer_All::
	 * put_back(), one run a step. Also while this live site is connected to no
	 * staging copy (alone()), then with the print of that state the form
	 * carries; where the connection came or went since, nothing begins.
	 *
	 * @param string $print     The print of the click the line showed.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @param string $ended     The print of the interruption the card named beside it, '' for none.
	 * @param string $alone     The print of the site without a connection the card was shown with (alone()), '' for one with it.
	 * @return string|WP_Error What the card says once ('' where its line says it).
	 */
	public static function undo( $print, $confirmed, $ended = '', $alone = '' ) {
		return self::gated( $confirmed, static fn() => hash_equals( self::alone(), (string) $alone ) ? self::undo_locked( (string) $print, (string) $ended ) : self::stale(), true );
	}

	/**
	 * Turn one plugin the page names off or on here (AB_MCP_Put_Live_Plugin),
	 * behind the gates of step(): not while a click or its Undo goes on, of
	 * whoever it is; a question that stands is none of them, and «Yes» goes on
	 * from it as before, for its print binds what the report says. One that
	 * «Undo» brought back and could not turn on again, without a report and
	 * also while this live site is connected to no staging copy.
	 *
	 * @param string $ref       The plugin, as the form names it.
	 * @param bool   $on        On, else off.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @return string|WP_Error What the page says once ('' where it says it by itself).
	 */
	public static function turn_plugin( $ref, $on, $confirmed ) {
		return self::gated(
			$confirmed,
			static function () use ( $ref, $on ) {
				if ( self::is_busy() ) {
					return self::busy();
				}
				$off = $on ? self::off_after_undo() : array();
				if ( isset( $off[ $ref ] ) ) {
					return AB_MCP_Put_Live_Plugin::turn( array( 'turned' => $off ), array(), $ref, true ) ?? self::stale();
				}
				$in = self::entrance();
				if ( ! is_array( $in ) || empty( $in['report']['done'] ) ) {
					return self::stale();
				}
				// What waits for a plugin, as the list of this page says it now.
				$waits = $on ? AB_MCP_Transfer_View::awaited( (array) ( self::remains( $in, self::entries() )['stays'] ?? array() ), $in ) : array();
				return AB_MCP_Put_Live_Plugin::turn( (array) ( $in['unpaired']['put'] ?? array() ), $waits, $ref, $on ) ?? self::stale();
			},
			true
		);
	}

	/**
	 * The plugins «Undo» of the person brought back and could not turn on
	 * again, which the page names then (off of AB_MCP_Transfer_All::undo_said()).
	 * Reads only.
	 *
	 * @return array<string,string[]>
	 */
	private static function off_after_undo() {
		$me  = (int) get_current_user_id();
		$out = array();
		foreach ( self::entries() as $one ) {
			$out += $me === (int) $one['user'] && is_array( $one['undo'] ) ? AB_MCP_Transfer_All::undo_said( $one['undo'] )['off'] : array();
		}
		return $out;
	}

	/**
	 * Take a post the page names out of the trash here, put it there, or publish
	 * a draft a click left here (AB_MCP_Put_Live_Post), behind the same gates,
	 * and also while this live site is connected to no staging copy, for the
	 * page says then what «Undo» did not bring back.
	 *
	 * @param string $what      What the form asks for (AB_MCP_Put_Live_Post::RESTORE, PUBLISH, TRASH).
	 * @param int    $id        The post, as the form names it.
	 * @param bool   $confirmed True only after the nonce of the form was checked.
	 * @return string|WP_Error What the page says once ('' for nothing).
	 */
	public static function post( $what, $id, $confirmed ) {
		return self::gated(
			$confirmed,
			static function () use ( $what, $id ) {
				if ( self::is_busy() ) {
					return self::busy();
				}
				$in  = self::entrance();
				$in  = is_array( $in ) && ! empty( $in['report']['done'] ) ? $in : array();
				$put = self::shown( array() === $in ? null : $in );
				// The posts the page names for it now, and no other.
				$named = AB_MCP_Transfer_View::named_posts( $what, $put['stays'], $in, self::not_back(), AB_MCP_Transfer_All::shown(), array_filter( array( $put['line'], $put['past'], $put['back'] ) ) );
				return isset( $named[ (int) $id ] ) ? AB_MCP_Put_Live_Post::act( $what, (int) $id, $named[ (int) $id ] ) ?? self::stale() : self::stale();
			},
			true
		);
	}

	/**
	 * Whether a click or its Undo goes on, of whoever it is (a question that
	 * stands is none of them), or a run of an assistant is open, or does not
	 * read: then no button beside something the page names does anything.
	 *
	 * @return bool
	 */
	private static function is_busy() {
		foreach ( self::entries() as $one ) {
			if ( 'confirm' !== $one['phase'] && self::runs( $one ) ) {
				return true;
			}
		}
		return null !== AB_MCP_Sync_Run::open_run();
	}

	/**
	 * The gates of step() and undo() (Regel 4, H4): the nonce checked, the
	 * live site with the confirmed key, or for an Undo without one (alone()), a
	 * person, the lock of the chains, which goes with the request
	 * (AB_MCP_Sync_Order::freed()); then $fn.
	 *
	 * @param bool     $confirmed True only after the nonce of the form was checked.
	 * @param callable $fn        The step, the lock held.
	 * @param bool     $undo      Whether it is one of an Undo.
	 * @return string|WP_Error
	 */
	private static function gated( $confirmed, callable $fn, $undo = false ) {
		if ( true !== $confirmed ) {
			return new WP_Error( 'ab_mcp_put_live_unconfirmed', __( 'Nothing was changed: the forms of the takeover work only from their buttons on the page AlphaBridge → Staging. Open that page and click it there.', 'alphabridge-mcp' ) );
		}
		AB_MCP_Transfer::load();
		require_once __DIR__ . '/sync/class-sync-pickup.php';
		if ( ! self::here() && ( ! $undo || '' === self::alone() ) ) {
			return AB_MCP_Sync_Pickup::said( 'anchor' );
		}
		return AB_MCP_Staging_Gate::as_person(
			static function () use ( $fn ) {
				$lock = AB_MCP_Sync_Order::lock( AB_MCP_Transfer_All::LOCK, AB_MCP_Transfer_All::LOCK_TTL );
				if ( null === $lock ) {
					return self::busy();
				}
				$free = AB_MCP_Sync_Order::freed( AB_MCP_Transfer_All::LOCK, $lock );
				try {
					return $fn();
				} finally {
					$free();
				}
			}
		);
	}

	/**
	 * @return WP_Error Another request holds the lock of the chains, or that of the write boundary.
	 */
	private static function busy() {
		return new WP_Error( 'ab_mcp_put_live_busy', __( 'Nothing was written here: taking over all is already running in another tab, or a request ended early; this frees itself within five minutes. Wait a moment, then load this page again.', 'alphabridge-mcp' ) );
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
	 * The print of this confirmed live site while it is connected to no staging
	 * copy (AB_MCP_Sync_Anchor::alone_print()), with the tables of the takeover:
	 * then nothing goes live, but what went live goes back. '' otherwise. Reads
	 * only.
	 *
	 * @return string
	 */
	public static function alone() {
		return class_exists( 'AB_MCP_Staging' ) && AB_MCP_Sync_Schema::available() ? (string) AB_MCP_Sync_Anchor::alone_print() : '';
	}

	/**
	 * Why the click $put goes on no more (AB_MCP_Transfer_All::halted(), for
	 * a chain of it): the sentence of the cause where it stopped, '' where
	 * that has none, also of a click at its end or undone; null while it goes
	 * on or rests, and where it is not kept. Reads only.
	 *
	 * @param string $put The click.
	 * @return string|null
	 */
	public static function halt( $put ) {
		foreach ( self::entries() as $one ) {
			if ( (string) $put === (string) $one['id'] ) {
				return ! empty( $one['stop'] ) || in_array( $one['phase'], array( 'done', 'undone' ), true ) ? (string) $one['held'] : null;
			}
		}
		return null;
	}

	/**
	 * Does a click go on, or its question wait for the answer, of whoever it
	 * is (runs())? The copy does not go back to a restore point then
	 * (AB_MCP_Sync_Pickup::ask_board()). An Undo is none: it takes nothing
	 * of the copy. Reads only.
	 *
	 * @return bool
	 */
	public static function goes_on() {
		foreach ( self::entries() as $one ) {
			if ( 'undone' !== $one['phase'] && self::runs( $one ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is a click or the Undo of one under way, of whoever it is (runs())? What
	 * a writer leaves for the time after it, such as a file the theme makes of
	 * its settings, waits until none is. Reads only.
	 *
	 * @return bool
	 */
	public static function at_work() {
		return array() !== array_filter( self::entries(), array( __CLASS__, 'runs' ) );
	}

	/**
	 * The refusal of a click that would begin, or go on after a stop or a
	 * rest, while the copy goes back to a restore point (going) or gives no
	 * word whether it did (unclear): what the click takes over would change
	 * under it. Nothing was fetched and nothing changed.
	 *
	 * @param string $how AB_MCP_Sync_Pickup::copy_goes_back().
	 * @return WP_Error
	 */
	private static function goes_back( $how ) {
		return new WP_Error(
			'ab_mcp_put_live_goes_back',
			'going' === $how
				? __( 'Your staging copy is going back to a restore point right now. Nothing was changed on your live site. Wait a minute, then click “Put this state live” again.', 'alphabridge-mcp' )
				: __( 'Your staging copy has not confirmed your last step on its restore points yet. Nothing was changed on your live site. Wait a minute, then click “Put this state live” again.', 'alphabridge-mcp' )
		);
	}

	/**
	 * The step of step(), the lock held, for the person. While the copy goes
	 * back to a restore point no click begins, and none that stopped or rests
	 * goes on (goes_back()); one that goes on holds the going back up itself
	 * (goes_on()).
	 *
	 * @param string      $do      '', go, cancel, anew or checked.
	 * @param string      $print   The print the form carried.
	 * @param object|null $fetcher See step().
	 * @return string|WP_Error
	 */
	private static function locked( $do, $print, $fetcher, $language = '' ) {
		$me      = (int) get_current_user_id();
		$entries = self::entries();
		foreach ( $entries as $one ) {
			if ( $me !== (int) $one['user'] && self::runs( $one ) ) {
				return new WP_Error( 'ab_mcp_put_live_other', __( 'Another person is putting this state live on this site. Wait until it is done, then reload this page.', 'alphabridge-mcp' ) );
			}
		}
		$at    = null;
		$undos = false;
		foreach ( $entries as $i => $one ) {
			$at    = null === $at && $me === (int) $one['user'] ? $i : $at;
			$undos = $undos || ( $me === (int) $one['user'] && 'undone' === $one['phase'] && self::runs( $one ) );
		}
		$e = null === $at ? null : $entries[ $at ];
		if ( in_array( $do, array( 'cancel', 'anew' ), true ) && ( null === $e || 'confirm' !== $e['phase'] || ! hash_equals( (string) $e['print'], $print ) ) ) {
			// The page showed a question that no longer stands (B6 after Codex).
			return self::stale();
		}
		if ( 'cancel' === $do ) {
			// «Cancel» ends the question without a run, and with it what the button under the sentence on translations chose.
			$back = array() === (array) $e['chosen'] ? true : AB_MCP_Sync_Translations::withdraw( (string) ( AB_MCP_Sync_Anchor::active()['source_id'] ?? '' ), (array) $e['chosen'] );
			if ( is_wp_error( $back ) ) {
				return $back;
			}
			unset( $entries[ $at ] );
			self::save( $entries );
			return '';
		}
		$goes = $undos || ( null !== $e && self::runs( $e ) ) ? '' : AB_MCP_Sync_Pickup::copy_goes_back( $fetcher );
		if ( '' !== $goes ) {
			return self::goes_back( $goes );
		}
		if ( 'go' === $do ) {
			return self::yes( $entries, $at, $print, $undos ? null : static fn( array $entries, array $late ) => self::anew( $entries, $fetcher, $late + array( 'chosen' => (array) ( $e['chosen'] ?? array() ) ) ) );
		}
		$chosen = null !== $e && in_array( $e['phase'], array( 'check', 'confirm' ), true ) ? (array) $e['chosen'] : array();
		if ( 'texts' === $do ) {
			$released = self::released( $undos ? null : $entries, $at, $print, $language );
			if ( ! is_array( $released ) ) {
				return $released;
			}
			foreach ( $released as $ref => $texts ) {
				foreach ( $texts as $key => $one ) {
					// Of one chosen twice what was before the first time.
					$chosen[ $ref ][ $key ] = isset( $chosen[ $ref ][ $key ] ) ? array( $chosen[ $ref ][ $key ][0], $one[1] ) : $one;
				}
			}
		}
		if ( $undos ) {
			// While an Undo of the person goes on, no click begins a round and
			// no new click begins (H1), also that of an older click (undo_at()).
			return '';
		}
		if ( null !== $e && ! empty( $e['passes'] ) ) {
			// The request that closed a run for the person ended as well (past()).
			$e              = self::went_past( $e );
			$entries[ $at ] = $e;
			if ( ! self::save( $entries ) ) {
				return self::unkept();
			}
		}
		if ( 'checked' === $do ) {
			$past = self::past( $entries, $at, $print );
			if ( true !== $past ) {
				return $past;
			}
		}
		if ( null !== $e && 'take' === $e['phase'] ) {
			if ( self::ended_here( $entries[ $at ] ) > 1 ) {
				// Nothing got on between two ends: it stands still, and the card names both ways, on and back.
				$entries[ $at ] = array( 'twice' => true ) + self::stopped( $entries[ $at ], '' );
				return self::save( $entries ) ? '' : self::unkept();
			}
			return self::take( $entries, $at, $fetcher );
		}
		if ( null !== $e && 'check' === $e['phase'] && ! self::rests( $e ) ) {
			return self::check( $entries, $at, $fetcher, false );
		}
		if ( null !== $e && 'confirm' === $e['phase'] && ! in_array( $do, array( 'anew', 'texts' ), true ) && ! self::rests( $e ) ) {
			// The question stands: only «Yes» or «Cancel» go on.
			return '';
		}
		// A new click: a new entry with a new question; a check or a
		// question that rests, or that the person asks anew, ends without a run.
		if ( null !== $e && in_array( $e['phase'], array( 'check', 'confirm' ), true ) ) {
			unset( $entries[ $at ] );
		}
		return self::anew( $entries, $fetcher, array() === $chosen ? array() : array( 'chosen' => $chosen ) );
	}

	/**
	 * The print of a report, to which the button of the list of what stays is
	 * bound where no question stands.
	 *
	 * @param mixed $report_id The report.
	 * @return string
	 */
	public static function print_of( $report_id ) {
		return hash( 'sha256', 'report|' . (string) $report_id );
	}

	/**
	 * What a person translated on the copy goes from now on where this site has
	 * another translation, or none any more: only what the page showed so, by
	 * the print of its question or of its report, and while no click goes on.
	 *
	 * @param array[]|null $entries  The entries; null while an «Undo» goes on.
	 * @param int|null     $at       The newest of the person.
	 * @param string       $print    The print.
	 * @param string       $language The language.
	 * @return array|string|WP_Error What AB_MCP_Sync_Translations::release() gives, or what the card says.
	 */
	private static function released( $entries, $at, $print, $language ) {
		$e    = null === $entries || null === $at ? null : $entries[ $at ];
		$asks = null !== $e && 'confirm' === $e['phase'];
		if ( null === $entries || '' === $print || ! AB_MCP_Sync_Translations::taken_here() || ( null !== $e && in_array( $e['phase'], array( 'check', 'take' ), true ) ) ) {
			return self::stale();
		}
		$in = self::entrance( null === $e ? array() : $e );
		$id = is_array( $in ) && ! empty( $in['report']['done'] ) ? (string) $in['report']['report_id'] : '';
		if ( '' === $id || ! ( hash_equals( self::print_of( $id ), $print ) || ( $asks && hash_equals( (string) $e['print'], $print ) && (string) $e['report_id'] === $id ) ) ) {
			return self::stale();
		}
		return AB_MCP_Sync_Translations::release( $id, (string) ( AB_MCP_Sync_Anchor::active()['source_id'] ?? '' ), $language );
	}

	/**
	 * The open run of a click that a request the server ended left with a
	 * step begun (interrupted), as the card shows it: run, print
	 * (AB_MCP_Sync_Run::interruption_print(), which a close as checked is
	 * bound to), key, the thing of the question that step was writing ('' for
	 * none: a check, the caches), and half, whether its files are only half
	 * here. Null for none; for a way back; where the entrance does not pair
	 * anew what such a run left (mend() of SEAM, an older Pro); and of a run of
	 * the code without an entrance, for nothing here proves its files. Reads
	 * only.
	 *
	 * @param array $e The entry.
	 * @return array{run:int,print:string,key:string,half:bool}|null
	 */
	private static function broke( array $e ) {
		if ( ( 'take' !== $e['phase'] && ( 'undone' !== $e['phase'] || (int) $e['undone'] > 0 ) ) || ( null !== self::$entrance && ! is_callable( array( self::$entrance, 'mend' ) ) ) ) {
			return null;
		}
		$run = AB_MCP_Sync_Run::open_run();
		if ( ! is_array( $run ) || 'interrupted' !== $run['state'] || 'push' !== $run['type'] || ! in_array( (int) $run['run_id'], self::runs_of( $e ), true ) || ( null === self::$entrance && array_key_exists( 'code', (array) $run['plan'] ) ) ) {
			return null;
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( ! is_array( $steps ) || AB_MCP_Sync_Run::on_way_back( $run, $steps ) ) {
			return null;
		}
		$begun = array_column( array_filter( $steps, static fn( array $step ): bool => 'begun' === $step['state'] && 'write' === $step['op'] ), 'seq' );
		$keys  = array_intersect_key( self::keys_of( $run, true, true ), array_flip( $begun ) );
		// What only goes with a page or post is named by that one.
		$keys[] = self::keys_of( $run, false )[ (int) array_search( $run['plan']['selection']['single_item'] ?? null, array_column( (array) ( $run['plan']['objects'] ?? array() ), 'n', 'seq' ), true ) ] ?? '';
		$known  = array_filter( $keys, static fn( string $key ): bool => isset( $e['goal'][ $key ] ) || isset( $e['pro']['list'][ $key ] ) );
		$print  = AB_MCP_Sync_Run::interruption_print( $run, $steps );
		return array(
			'run'   => (int) $run['run_id'],
			'print' => $print,
			'key'   => array() === $begun ? '' : (string) reset( $known ),
			'half'  => hash_equals( (string) $e['half'], $print ),
		);
	}

	/**
	 * Whether the server ended a request of the «Undo» of a click in the middle
	 * of a change with which its next step goes on
	 * (AB_MCP_Sync_Revert::begun_again()), so that the card has the way past it
	 * (AB_MCP_Transfer::card_leads()): the open run is the way back of a run of
	 * it, and the step left begun none of the code. Reads only.
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function broke_back( array $e ) {
		if ( 'undone' !== $e['phase'] || (int) $e['undone'] > 0 || ! is_array( $e['undo'] ) ) {
			return false;
		}
		$run = AB_MCP_Sync_Run::open_run();
		if ( ! is_array( $run ) || 'interrupted' !== $run['state'] || 'revert' !== $run['type'] || ! in_array( (int) $run['run_id'], array_map( 'intval', array_column( (array) ( $e['undo']['runs'] ?? array() ), 'way' ) ), true ) ) {
			return false;
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		return is_array( $steps ) && null !== AB_MCP_Sync_Revert::left_begun( $run, $steps );
	}

	/**
	 * The click of the person who looked at her live site after a request
	 * ended in the middle of a change (broke()): closes that run as checked
	 * (AB_MCP_Transfer::close_checked()), only where it is still the very
	 * interruption the card showed, so that the click goes on. Nothing here
	 * says whether the change is whole; where the proof of the files refuses the
	 * close (code:checked), nothing is closed and the card says that they are
	 * only half here (half). What that step was writing is kept before (redo):
	 * the click binds it anew over its next report (redone()), and its pair, left
	 * unclear, is aligned to what is here now, so that the copy counts
	 * (went_past()). That the click goes past this run is kept before the close
	 * as well (passes): where the server ends this request too, the next one
	 * does what is left.
	 *
	 * @param array[]  $entries The entries (changed).
	 * @param int|null $at      The newest entry of the person.
	 * @param string   $print   The print of the interruption the form carried.
	 * @return true|string|WP_Error True: the click goes on; '' where the card says it; else why not.
	 */
	private static function past( array &$entries, $at, $print ) {
		$e = null === $at ? null : $entries[ $at ];
		if ( null === $e || '' === $print ) {
			return self::stale();
		}
		if ( hash_equals( (string) $e['past'], $print ) ) {
			// The same click again (a second tab): the click goes on by its form.
			return '';
		}
		$broke = self::broke( $e );
		if ( null === $broke || ! hash_equals( $broke['print'], $print ) ) {
			return self::stale();
		}
		if ( '' !== $broke['key'] ) {
			$e['redo'][ $broke['key'] ] = false;
		}
		// A new menu the click made and gave no position yet is its own as well.
		$run   = AB_MCP_Sync_Run::get( $broke['run'] );
		$steps = is_array( $run ) ? AB_MCP_Sync_Run::steps( $broke['run'] ) : null;
		$ended = is_array( $steps ) ? array_flip( array_column( array_filter( $steps, static fn( array $step ): bool => 'done' === $step['state'] ), 'seq' ) ) : array();
		foreach ( is_array( $steps ) ? self::unplaced( $run, array_diff_key( self::keys_of( $run, false ), $ended ) ) : array() as $key ) {
			$e['redo'][ $key ] = false;
		}
		// The click goes on as one that stopped, over a fresh fetching.
		$e['stop']      = true;
		$e['passes']    = array( $broke['run'], $print );
		$entries[ $at ] = $e;
		if ( ! self::save( $entries ) ) {
			return self::unkept();
		}
		$closed         = AB_MCP_Transfer::close_checked( $broke['run'], $print, true, 'on' );
		$entries[ $at ] = self::went_past( $e );
		if ( is_wp_error( $closed ) && 'code:checked' === $closed->get_error_code() ) {
			$entries[ $at ]['half'] = $print;
			return self::save( $entries ) ? '' : self::unkept();
		}
		$kept = self::save( $entries );
		return is_wp_error( $closed ) ? self::not_closed( $closed ) : ( $kept ? true : self::unkept() );
	}

	/**
	 * @param WP_Error $why Why a run was not closed for the person (past(), undo_locked()).
	 * @return WP_Error What the card says of it.
	 */
	private static function not_closed( WP_Error $why ) {
		$code = (string) $why->get_error_code();
		return in_array( $code, AB_MCP_Transfer_All::LOCKED, true ) ? self::busy() : ( 'ab_mcp_sync_run_changed' === $code ? self::stale() : $why );
	}

	/**
	 * What a run closed for its person left of something new without its object
	 * goes out of the live site, where it is proven to be of that run
	 * (AB_MCP_Sync_Out::scraps()), before the click makes it anew or its «Undo»
	 * says that all is as before. The entry with the run noted (orphans) where
	 * something of that stays, or a step of it may have left a new object that
	 * nothing proves as its own (AB_MCP_Sync_Engine::made_of()): the «Undo»
	 * leaves it there and counts it (undo_said()).
	 *
	 * @param array $e      The entry.
	 * @param int   $run_id The run.
	 * @return array
	 */
	private static function orphans( array $e, $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$left = AB_MCP_Sync_Out::scraps( $step );
			if ( false === $left || ( null === $left && ! empty( $step['result']['unsure'] ) ) ) {
				$e['orphans'][ (int) $run_id ] = true;
			}
		}
		return $e;
	}

	/**
	 * The entry once the run its person goes past (passes, kept by past()) is
	 * closed as checked: its objects aligned (aligned()), its units of code to
	 * be paired anew by the entrance (mend), and past the print of it, so that
	 * the same click does nothing twice. Where the run was not closed, nothing
	 * but that note goes: the card names the interruption again.
	 *
	 * @param array $e The entry.
	 * @return array
	 */
	private static function went_past( array $e ) {
		list( $run_id, $print ) = $e['passes'];
		$run                    = AB_MCP_Sync_Run::get( (int) $run_id );
		$e['passes']            = null;
		if ( ! is_array( $run ) || 'closed_checked' !== $run['state'] ) {
			return $e;
		}
		self::aligned( (int) $run_id );
		$e         = self::orphans( $e, (int) $run_id );
		$e['past'] = (string) $print;
		$e['half'] = '';
		if ( ! is_array( $e['pro'] ) ) {
			// Its round broke off: it counts no more, as one whose chain never began (take()).
			array_pop( $e['rounds'] );
		} elseif ( isset( $e['pro']['runs'][ (int) $run_id ] ) ) {
			$e['pro']['mend'] = (int) $run_id;
		}
		return $e;
	}

	/**
	 * The pairs of objects a close as checked left unclear (past()), aligned to
	 * their version here now, with the copy as the side that counts
	 * (AB_MCP_Sync_Push::STAGING_COUNTS, as for the choice of a person): the
	 * next report takes the version of the copy again, whole. A new object that
	 * step made here (its number noted at the close) gets its pair so, or the
	 * click would make it a second time. What that step was taking out of this
	 * site keeps its pair: where it was only half out it is whole again first
	 * (AB_MCP_Sync_Engine::out_anew()), so that the click takes it out from
	 * there and its «Undo» finds it as it was. Not the pair of a unit of code
	 * (the entrance), nor of an object that does not read here.
	 *
	 * @param int $run_id The run, closed as checked.
	 */
	private static function aligned( $run_id ) {
		require_once __DIR__ . '/sync/class-sync-proposal.php';
		$run   = AB_MCP_Sync_Run::get( (int) $run_id );
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$of    = is_array( $run ) ? array_column( (array) ( $run['plan']['objects'] ?? array() ), null, 'seq' ) : array();
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$one = $of[ (int) $step['seq'] ] ?? null;
			if ( null === $one || 'unclear' !== $step['state'] || ! isset( $step['result']['closed_checked_by'] ) ) {
				continue;
			}
			if ( 'remove' === ( $one['op'] ?? null ) ) {
				AB_MCP_Sync_Engine::out_anew( $run, $step );
				continue;
			}
			$object = (array) ( $step['parts']['object'] ?? array() );
			$pair   = isset( $step['pair_id'] ) ? AB_MCP_Sync_Pairs::get( (int) $step['pair_id'] ) : null;
			$made   = null === $pair && 'create' === ( $object['op'] ?? null ) ? (string) ( $object['live_ref'] ?? '' ) : '';
			$live = is_array( $pair ) && 'unclear' === $pair['state'] ? (string) $pair['live_ref'] : $made;
			$kind = (string) ( $one['kind'] ?? '' );
			$now  = '' === $live || AB_MCP_Sync_Pairs::is_unit( $kind ) ? null : AB_MCP_Sync_Proposal::live_lines_now( array( array( 'kind' => $kind, 'ref' => $live ) ) );
			$hash = is_array( $now ) ? $now[ $kind . "\0" . $live ]['hash'] ?? null : null;
			if ( ! is_string( $hash ) ) {
				continue;
			}
			$bases = array(
				'canon'        => AB_MCP_Sync_Canon::VERSION,
				'base_live'    => $hash,
				'base_staging' => AB_MCP_Sync_Push::STAGING_COUNTS,
			);
			if ( null === $pair ) {
				$new = array( 'source_id' => (string) $run['source_id'], 'kind' => $kind, 'live_ref' => $live, 'staging_ref' => (string) $one['staging_ref'], 'base_origin' => 'push', 'state' => 'active' ) + $bases;
				if ( AB_MCP_Sync_Out::DELETED === ( $object['back'] ?? null ) ) {
					// Made in the place of one that was deleted here: its pair waits for it (AB_MCP_Sync_Engine::pair_waits()).
					$print = AB_MCP_Sync_Pairs::snapshot( (int) $object['pair_id'] );
					$pair  = is_string( $print ) ? AB_MCP_Sync_Pairs::made_again( (int) $object['pair_id'], $new, AB_MCP_Sync_Pairs::snapshot_hash( $print ) ) : $print;
				} else {
					$pair = AB_MCP_Sync_Pairs::create( $new );
				}
				if ( is_array( $pair ) ) {
					// With it the way back of that step takes the pair out as well.
					AB_MCP_Sync_Run::update_step( (int) $run_id, (int) $step['seq'], array( 'pair_id' => (int) $pair['id'] ), 'unclear' );
				}
				continue;
			}
			$snapshot = AB_MCP_Sync_Pairs::snapshot( (int) $pair['id'] );
			if ( is_string( $snapshot ) ) {
				AB_MCP_Sync_Pairs::realign( (int) $pair['id'], $bases, AB_MCP_Sync_Pairs::snapshot_hash( $snapshot ), true );
			}
		}
	}

	/**
	 * The entry with what a request the server ended was writing (redo) as the
	 * first report after it finds it, once: a thing that is the same on both
	 * sites went live and counts as taken, and so does a unit of code the click
	 * made with the files of the copy (the next round switches it on), and one
	 * the copy no longer had at the question that is gone here now; of any
	 * other the version here now is the one the click replaces, for the question
	 * bound the one before that request. A change here after that report counts
	 * as one of a person again.
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person, with that report.
	 * @return array
	 */
	private static function redone( array $e, $in ) {
		$due   = array_keys( (array) $e['redo'], false, true );
		$parts = array() === $due ? null : self::parts( $in );
		if ( null === $parts ) {
			return $e;
		}
		$source = null;
		$live   = array_flip( self::LIVE );
		$anchor = AB_MCP_Sync_Anchor::active();
		foreach ( $due as $key ) {
			$e['redo'][ $key ] = true;
			$one               = $e['pro']['list'][ $key ] ?? null;
			$unit              = is_array( $one ) ? self::pro_unit( $key, $one ) : '';
			if ( '' !== $unit ) {
				$was = (array) ( $one['bound'] ?? array() );
				$now = self::pro_bound( $key, $one, $in, $source );
				if ( ! is_array( $now ) || '' === $now['ref'] ) {
					if ( is_array( $now ) && '' !== (string) ( $was['ref'] ?? '' ) && array() === ( $was['staging'] ?? null ) ) {
						$e['pro']['took'][ $key ] = true;
					}
					continue;
				}
				$files = '' === (string) ( $was['ref'] ?? '' ) && '' !== (string) ( $now['live']['files'] ?? '' ) && ( $was['staging']['files'] ?? null ) === $now['live']['files'];
				if ( $files || ( ! in_array( '', $now['live'], true ) && $now['live'] === ( $was['staging'] ?? null ) ) ) {
					$e['pro']['took'][ $key ] = true;
				} else {
					$e['pro']['list'][ $key ]['bound'] = array_intersect_key( $now, $live ) + $was;
				}
				continue;
			}
			list( $kind, $ref ) = explode( '|', $key, 2 );
			$pair               = is_array( $anchor ) ? AB_MCP_Sync_Pairs::find_staging( (string) $anchor['source_id'], $kind, $ref ) : null;
			if ( ! isset( $in['unpaired']['put']['names'][ $key ] ) ) {
				if ( is_array( $pair ) && 'active' === $pair['state'] ) {
					$of          = isset( $e['goal'][ $key ] ) ? 'goal' : 'pro';
					$e['took']  += 'goal' === $of ? array( $key => true ) : array();
					if ( 'pro' === $of ) {
						$e['pro']['took'][ $key ] = true;
					}
				}
			} elseif ( isset( $e['goal'][ $key ], $parts[ $key ] ) ) {
				$e['goal'][ $key ] = array_intersect_key( self::bound( $parts[ $key ], $source ), $live ) + $e['goal'][ $key ];
			} elseif ( isset( $one['bound'] ) ) {
				// One the question did not find here is the one the click made since: its pair names it.
				$made                              = empty( $one['live']['ref'] ) && is_array( $pair ) ? array( 'live' => array( 'ref' => 'theme_mod' === $kind ? (string) $pair['live_ref'] : (int) $pair['live_ref'] ) ) : array();
				$e['pro']['list'][ $key ]['bound'] = array_intersect_key( (array) self::pro_bound( $key, $made + $one, $in, $source ), $live ) + $one['bound'];
			}
		}
		return $e;
	}

	/**
	 * The entry with the settings of a plugin the live site had none of at the
	 * question and has now as the copy, since a run of the click turned the
	 * plugin on: they went live with it, and count as taken.
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person, with the report read now.
	 * @return array
	 */
	private static function came_alike( array $e, $in ) {
		$source = null;
		foreach ( is_array( $e['pro'] ) && isset( $in['unpaired']['put']['names'] ) ? array_diff_key( (array) $e['pro']['list'], (array) $e['pro']['took'], $in['unpaired']['put']['names'] ) : array() as $key => $one ) {
			$pair = isset( $one['bound'] ) && empty( $one['live']['ref'] ) ? self::settings_pair( $key, (array) $e['pro']['runs'] ) : null;
			$now  = null === $pair ? null : self::pro_bound( $key, $one, $in, $source );
			if ( is_array( $now ) && '' === self::since( $one['bound'], $now ) ) {
				$e['pro']['took'][ $key ] = true;
			}
		}
		return $e;
	}

	/**
	 * The pair of the settings of a plugin that a run of a click gave them as it
	 * turned the plugin on, or as it wrote them after that; null for none, and
	 * for a thing of any other kind.
	 *
	 * @param string            $key  The key of the list.
	 * @param array<int,string> $runs The runs of the entrance of the click, by id.
	 * @return array|null
	 */
	private static function settings_pair( $key, array $runs ) {
		list( $kind, $ref ) = explode( '|', (string) $key, 2 ) + array( '', '' );
		$anchor             = 'plugin_settings' === $kind ? AB_MCP_Sync_Anchor::active() : null;
		$pair               = is_array( $anchor ) ? AB_MCP_Sync_Pairs::find_staging( (string) $anchor['source_id'], $kind, $ref ) : null;
		return is_array( $pair ) && 'active' === $pair['state'] && isset( $runs[ (int) $pair['last_run'] ] ) ? $pair : null;
	}

	/**
	 * What the live site holds now of the settings of a plugin it had none of at
	 * the question: still none, as the question bound them, where they are what
	 * the plugin made there itself as a run of this click turned it on (the base
	 * of the pair of that run, the same for both sites). Anything a person set
	 * there since is another, also where a pair was aligned to it (aligned()).
	 *
	 * @param string $key  The key of the list.
	 * @param array  $was  What the question bound.
	 * @param array  $now  The same read now.
	 * @param array  $runs See settings_pair().
	 * @return array $now.
	 */
	private static function first_on( $key, array $was, array $now, array $runs ) {
		$pair = AB_MCP_Sync_Engine::is_ref( $was['ref'] ?? 0 ) || '' === (string) $now['live'] ? null : self::settings_pair( $key, $runs );
		return null !== $pair && $pair['base_live'] === $pair['base_staging'] && (string) $pair['base_live'] === (string) $now['live'] ? array_intersect_key( $was, array_flip( self::LIVE ) ) + $now : $now;
	}

	/**
	 * A new click of the person: its entry, and the fetching for its question
	 * begins. With $late, that of a «Yes» that came late (yes()): what it
	 * confirmed (late) and its print, by which the same «Yes» again finds it.
	 *
	 * @param array[]     $entries The other entries.
	 * @param object|null $fetcher See step().
	 * @param array       $late    late and print; none for a new question.
	 * @return string|WP_Error
	 */
	private static function anew( array $entries, $fetcher, array $late = array() ) {
		$entries = array_merge( array( array_merge( self::blank(), $late ) ), self::kept( array_values( $entries ) ) );
		// The entry stands before the fetching begins.
		self::save( $entries );
		return self::check( $entries, 0, $fetcher, true );
	}

	/**
	 * The step of undo(), the lock held, for the person (D): only the
	 * newest click of the person, or the one before where that wrote nothing
	 * or is taken back whole (undo_at()), with $print, in phase take (stopped,
	 * resting or going on), done or undone, with a run; the first step sets
	 * it undone and keeps it before anything else (H1: no round after it);
	 * then the Undo one run a step (AB_MCP_Transfer_All::put_back()), kept
	 * in the click (undo) after each; its end (undone, the time) once it
	 * took every run back and a plan after its last way back has no run
	 * left (anew, «bau-undo-ende») and found none that does not read (unread)
	 * and none whose way back left something to take back (again): the next
	 * click plans these again. Where it switched the theme back, the next step
	 * puts the widgets and menus back first (AB_MCP_Put_Live_Theme::
	 * returned()), and it ends only after that. The line of the card says where it stands; a
	 * step for another click or state says so (stale()), and one this site
	 * did not keep (unkept()) takes nothing back.
	 *
	 * Where the server ended a request of the click in the middle of a change,
	 * the «Undo» beside the sentence that names it closes that run first (the
	 * way back, not the proof of its files, says what of it is here) and takes
	 * it back as the youngest of the click; only for the very interruption the
	 * card showed ($ended, kept as back for the steps after it), never one of
	 * a card from before it, nor once the click went past that interruption: a
	 * form left in another tab takes nothing back that went live since.
	 *
	 * @param string $print The print of the click.
	 * @param string $ended As undo().
	 * @return string|WP_Error
	 */
	private static function undo_locked( $print, $ended = '' ) {
		$entries = self::entries();
		$at      = self::undo_at( $entries, (int) get_current_user_id(), $print );
		$e       = null === $at ? null : $entries[ $at ];
		if ( null !== $e && is_array( $e['pro'] ) ) {
			// A run of the entrance a request left outside the click is entered first (N2).
			$e              = self::pro_found( $e );
			$entries[ $at ] = $e;
		}
		if ( null === $e || '' === $print || ! hash_equals( (string) $e['print'], $print ) || ! in_array( $e['phase'], array( 'take', 'done', 'undone' ), true ) || ( 'undone' !== $e['phase'] && ! self::undoable( $e ) ) ) {
			// The page showed another click or state (B6 after Codex).
			return self::stale();
		}
		if ( 'undone' === $e['phase'] && (int) $e['undone'] > 0 ) {
			// Undone whole already: nothing twice.
			return '';
		}
		$broke = self::broke( $e );
		if ( null !== $broke ? ! hash_equals( $broke['print'], '' === $ended ? (string) $e['back'] : $ended ) : '' !== $ended && ! hash_equals( (string) $e['back'], $ended ) ) {
			// Also where the click went past the interruption of the form since.
			return self::stale();
		}
		if ( 'undone' !== $e['phase'] || ( null !== $broke && $broke['print'] !== $e['back'] ) ) {
			// The newest report does not know what goes back now (remains()).
			$last        = AB_MCP_Sync_Report::mine();
			$e['read']   = is_string( $last ) ? array( $last, 0, 0 ) : $e['read'];
			$e['back']   = null === $broke ? '' : $broke['print'];
			$e['closes'] = null === $broke ? 0 : $broke['run'];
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
		if ( null !== $broke ) {
			$closed = AB_MCP_Transfer::close_checked( $broke['run'], $broke['print'], true, 'back' );
			if ( is_wp_error( $closed ) ) {
				return self::not_closed( $closed );
			}
		}
		if ( (int) $e['closes'] > 0 ) {
			// Also where the request that closed it ended right after.
			$e              = self::orphans( $e, (int) $e['closes'] );
			$e['closes']    = 0;
			$entries[ $at ] = $e;
			if ( ! self::save( $entries ) ) {
				return self::unkept();
			}
		}
		$busy = '';
		foreach ( $entries as $i => $one ) {
			// A newer click that wrote nothing holds this Undo up with no run;
			// where only a lock keeps it open, the Undo waits for that.
			$said = $i < $at && (int) $e['user'] === (int) $one['user'] ? self::clear( $one ) : false;
			$busy = is_wp_error( $said ) && in_array( $said->get_error_code(), AB_MCP_Transfer_All::LOCKED, true ) ? (string) $said->get_error_code() : $busy;
		}
		// The Undo is kept before each run goes back (A2 after Codex).
		$keep   = static function ( array $back ) use ( &$entries, $at ) {
			$entries[ $at ]['undo']  = $back;
			$entries[ $at ]['moved'] = time();
			return self::save( $entries ) ? true : self::unkept();
		};
		$due  = is_array( $e['pro'] ) && AB_MCP_Put_Live_Theme::returning( $e );
		if ( is_array( $e['pro'] ) ) {
			$e              = AB_MCP_Put_Live_Theme::leaving( AB_MCP_Put_Live_Theme::returned( $e ) );
			$entries[ $at ] = $e;
			if ( ! self::save( $entries ) ) {
				return self::unkept();
			}
		}
		// Where only the widgets and menus were due, no run is planned again.
		$left                    = AB_MCP_Transfer_All::undo_said( $e['undo'] );
		$step                    = $due && is_array( $e['undo'] ) && ! $left['open'] && ! $left['held'] && 0 === $left['pending'] ? array( $e['undo'], null ) : AB_MCP_Transfer_All::put_back( (string) $e['id'], (int) $e['user'], (string) $e['print'], is_array( $e['undo'] ) ? $e['undo'] : null, $keep, self::pro_runs( $e ), self::pro_accept( $e ), self::pro_changed( $e ), $busy );
		$entries[ $at ]['undo']  = $step[0];
		$entries[ $at ]['moved'] = time();
		if ( is_array( $e['pro'] ) ) {
			$entries[ $at ] = AB_MCP_Put_Live_Theme::back( $entries[ $at ] );
		}
		$said                    = self::undo_said( $entries[ $at ] );
		// Its end only where its plan was made after the end of its last way
		// back and has no run left (anew; the steering 20.12.2026), also none
		// that did not read: unread of the plan, never the one of undo_said(),
		// which counts a run that went back and whose result does not read now;
		// and none a click may plan again (again; AB_MCP_Transfer_All::undo_plan()).
		if ( ! $said['open'] && ! $said['held'] && 0 === $said['pending'] && empty( $step[0]['anew'] ) && 0 === (int) ( $step[0]['unread'] ?? 0 ) + (int) ( $step[0]['again'] ?? 0 ) ) {
			$entries[ $at ]['undone'] = time();
		}
		self::save( $entries );
		return is_wp_error( $step[1] ) && 'ab_mcp_put_live_unkept' === $step[1]->get_error_code() ? $step[1] : '';
	}

	/**
	 * Whether a click can be undone: in phase take (also while it goes on:
	 * the Undo ends it, H1) or done, with a run of its chains (as long as a
	 * chain of it is kept, a backup of its runs is) that «Take all back» did
	 * not take back whole, or of its entrance whose backup is kept
	 * (pro_kept()). The card offers the button only where it does not go on
	 * (undo_status()).
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function undoable( array $e ) {
		if ( ! in_array( $e['phase'], array( 'take', 'done' ), true ) ) {
			return false;
		}
		if ( self::pro_kept( $e ) ) {
			return true;
		}
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			if ( array() !== array_diff( (array) $chain['wrote'], (array) $chain['whole'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The place of the click of the person whose Undo holds: her newest; but
	 * where that does not go on and wrote nothing on the live site
	 * (wrote_nothing()), or its Undo took it back whole (undone), the newest
	 * before it that is neither, as long as it can be undone or its Undo began.
	 * So a click that came to nothing takes no Undo away, one that wrote
	 * something leaves only its own, and the Undo goes back click by click
	 * (L1-2): nothing older while anything of a newer one is still to go back,
	 * and after a newer one went back only what still has a backup
	 * (pro_kept()). Where none holds, the last one taken back since the newest
	 * was made, whose line says so, else the newest. Null for no click.
	 *
	 * @param array[] $entries The entries, the newest first.
	 * @param int     $me      The person.
	 * @param string  $print   The print of a form: of a click taken back since then, it finds that click, not the one before it; '' for none.
	 * @return int|null
	 */
	private static function undo_at( array $entries, $me, $print = '' ) {
		$newest = null;
		$last   = null;
		$whole  = false;
		foreach ( $entries as $i => $one ) {
			if ( $me !== (int) $one['user'] ) {
				continue;
			}
			$newest = $newest ?? $i;
			$last   = $last ?? $i;
			if ( self::wrote_nothing( $one ) ) {
				continue;
			}
			if ( 'undone' === $one['phase'] && (int) $one['undone'] > 0 ) {
				$whole = true;
				$last  = (int) $one['undone'] > (int) $entries[ $newest ]['begun'] ? $i : $last;
				if ( $last === $i && '' !== $print && hash_equals( (string) $one['print'], $print ) ) {
					return $i;
				}
				continue;
			}
			$holds = 'undone' === $one['phase'] || ( self::undoable( $one ) && ( ! $whole || self::pro_kept( $one, self::runs_of( $one ) ) ) );
			return $holds ? $i : $last;
		}
		return $last;
	}

	/**
	 * The runs of a click: those of its entrance and of its chains.
	 *
	 * @param array $e The entry.
	 * @return int[]
	 */
	private static function runs_of( array $e ) {
		$ids = self::pro_runs( $e );
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) $chain['runs'] ) );
		}
		return $ids;
	}

	/**
	 * Whether a click that does not go on wrote nothing on the live site: no
	 * run of its chains or of its entrance has a write step that began. Where
	 * a run may stand outside it (begins of its entrance) or steps do not
	 * read, nothing says so. Reads only.
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function wrote_nothing( array $e ) {
		if ( 'undone' === $e['phase'] || self::runs( $e ) || (int) ( $e['pro']['begins'] ?? 0 ) > 0 ) {
			return false;
		}
		$pro = self::pro_runs( $e );
		foreach ( self::runs_of( $e ) as $id ) {
			if ( ! self::unwritten( $id, ! in_array( $id, $pro, true ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Of these runs those that wrote nothing on the live site and whose click
	 * went on past them: a later run of it was made, it goes on, or it came to
	 * its end. The list «What went live so far» leaves them out; what they left
	 * on the copy stands under «Stayed on the copy». The run a click stopped at
	 * stays in the list, and one of no click this site still keeps. Reads only.
	 *
	 * @param array[] $runs Runs (AB_MCP_Sync_Run::page()).
	 * @return array<int,true> By run.
	 */
	public static function passed( array $runs ) {
		$ids = array_column( array_filter( $runs, static fn( array $run ): bool => 'closed_aborted' === $run['state'] ), 'run_id' );
		$out = array();
		foreach ( array() === $ids ? array() : self::entries() as $e ) {
			$of = self::runs_of( $e );
			$on = self::runs( $e ) || ( (int) $e['ended'] > 0 && empty( $e['stop'] ) );
			foreach ( array_intersect( array_map( 'intval', $ids ), $of ) as $id ) {
				if ( ( $on || max( $of ) > $id ) && self::unwritten( $id ) ) {
					$out[ $id ] = true;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether no write step of a run began; false where its steps do not
	 * read. With $journal, for a run whose write steps this plugin takes
	 * itself (that of a chain), one that failed without a journal (parts)
	 * never began either: the write that sets a step begun sets its journal
	 * with it (AB_MCP_Sync_Engine), and nothing takes that away again. That
	 * it failed alone says nothing. Nor did one write that only staged the
	 * files of a unit of code, away from the site: only where the step says so
	 * itself, in its result (staged) or its journal (the op of its unit); its
	 * swap is a step of its own. Nor did a swap whose old version went back at
	 * once, proved there (back; AB_MCP_Transfer_Held::BROKE), but for one after
	 * which the site still ended in an error (down): what it left in the database
	 * is not nothing, and the undo of an older click would not mend it. Reads only.
	 *
	 * @param int  $run_id  The run.
	 * @param bool $journal Whether a missing journal counts.
	 * @return bool
	 */
	private static function unwritten( $run_id, $journal = false ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		if ( ! is_array( $steps ) ) {
			return false;
		}
		foreach ( $steps as $step ) {
			$never  = $journal && 'failed' === ( $step['state'] ?? null ) && null === ( $step['parts'] ?? null );
			$staged = isset( $step['result']['staged']['kind'], $step['result']['staged']['ref'] ) || 'stage' === ( $step['parts']['unit']['op'] ?? null );
			$back   = 'failed' === ( $step['state'] ?? null ) && ! empty( $step['result']['back'] ) && empty( $step['result']['down'] );
			$known  = ( $never || $staged || $back ) && ! isset( $step['unread'] );
			if ( 'write' === ( $step['op'] ?? null ) && ! $known && ! in_array( $step['state'] ?? null, array( 'planned', 'skipped' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Close the open run of the site where it is one of the click $e and
	 * none of its write steps began (unwritten()): one a request that ended
	 * left, or whose first step was refused. It wrote nothing, and while it
	 * is open neither the click fetches anew nor an Undo takes anything back.
	 * Never another run: one of another person, or begun by hand in its row,
	 * is no run of a click. Whether it wrote is read under the lock of the
	 * write boundary that closes it, so no step of another request comes
	 * between. Not closed (that lock is held), it stays, and what comes next
	 * stops at it as before; only the Undo waits for the lock.
	 *
	 * @param array $e The entry of a click of the person, which does not go on.
	 * @return bool|WP_Error Whether one was closed; why not, where it was refused.
	 */
	private static function clear( array $e ) {
		$open = AB_MCP_Sync_Run::open_run();
		$id   = is_array( $open ) ? (int) $open['run_id'] : 0;
		if ( $id < 1 || ! in_array( $id, self::runs_of( $e ), true ) ) {
			return false;
		}
		$said = AB_MCP_Sync_Run::under_lock(
			static fn() => self::unwritten( $id ) ? AB_MCP_Transfer::abort( $id ) : false,
			/* translators: %d: run number. */
			sprintf( __( 'Run %d is not aborted.', 'alphabridge-mcp' ), $id )
		);
		return is_wp_error( $said ) ? $said : false !== $said;
	}

	/**
	 * The fetching for the question (phase check): begun with the click,
	 * then on with each step; once it is done, the question. Where a late
	 * «Yes» began it (late) and the question is the one it confirmed, to
	 * everything it says and binds (binds()), the click goes on as after
	 * «Yes» (begin()); else the new question stands. A refusal of
	 * the fetching ends the click without a run, with its sentence; so does a
	 * check the server ended twice at the same place (ended_here()).
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @param bool        $begin   Whether the fetching begins.
	 * @return string|WP_Error
	 */
	private static function check( array $entries, $at, $fetcher, $begin ) {
		if ( self::ended_here( $entries[ $at ] ) > 1 ) {
			$limit  = self::ends()['limit'];
			$button = __( 'Put this state live', 'alphabridge-mcp' );
			unset( $entries[ $at ] );
			self::save( $entries );
			return $limit > 0
				/* translators: 1: the memory limit of PHP in MB, 2: the button «Put this state live». */
				? new WP_Error( 'ab_mcp_put_live_check_ended', sprintf( __( 'Checking the copy stopped twice before its end. This site has too little memory for it: PHP allows it only %1$d MB. Nothing changed on your live site. Raise the memory limit of PHP (memory_limit) in the settings of your hosting, then click “%2$s” again.', 'alphabridge-mcp' ), (int) round( $limit / MB_IN_BYTES ), $button ) )
				/* translators: %s: the button «Put this state live». */
				: new WP_Error( 'ab_mcp_put_live_check_ended', sprintf( __( 'Checking the copy stopped twice before its end. This usually means that this site has too little memory for it. Nothing changed on your live site. Raise the memory limit of PHP (memory_limit) in the settings of your hosting, then click “%s” again.', 'alphabridge-mcp' ), $button ) );
		}
		$fetches = $begin || ! self::fetched();
		$said    = self::fetch( $entries[ $at ], $begin, $fetcher );
		if ( is_wp_error( $said ) ) {
			unset( $entries[ $at ] );
			self::save( $entries );
			return $said;
		}
		$entries[ $at ]['moved'] = time();
		$asks                    = self::fetched() && ! ( $fetches && AB_MCP_Sync_Resources::tight() );
		if ( $asks && self::prepares() ) {
			// What it found is kept.
			self::got_on();
			$asks = ! AB_MCP_Sync_Resources::tight();
		}
		if ( ! $asks ) {
			self::save( $entries );
			return '';
		}
		$in       = self::entrance( $entries[ $at ] );
		$question = self::question( $in );
		// Nothing to ask where neither a piece nor the entrance has something (F2).
		if ( null === $question || ( 0 === $question['asks'] && null === $question['pro'] ) ) {
			unset( $entries[ $at ] );
			self::save( $entries );
			if ( null === $question ) {
				return AB_MCP_Sync_Pickup::said( 'report' );
			}
			$rest = self::remains( $in, $entries );
			self::said( $in );
			return null !== $rest && $rest['n'] > 0 ? AB_MCP_Transfer_View::nothing_text( $rest['n'], $rest['names'] ) : __( 'No new pages, posts or media on the copy yet.', 'alphabridge-mcp' );
		}
		$late           = (string) $entries[ $at ]['late'];
		$print          = (string) $entries[ $at ]['print'];
		$entries[ $at ] = array_merge(
			$entries[ $at ],
			$question,
			array(
				'phase' => 'confirm',
				'late'  => '',
			)
		);
		if ( '' !== $late && hash_equals( $late, $question['binds'] ) ) {
			$entries[ $at ]['yes'] = $print;
			return self::begin( $entries, $at, $in, true );
		}
		self::save( $entries );
		return '';
	}

	/**
	 * How many requests in a row the server ended (its time or its memory was
	 * used up) at the place where this one goes on with the click, while the
	 * copy is checked (check()) or it goes live (locked()): kept beside the
	 * clicks (ends_key()) before this one does anything, so that the next one
	 * knows; came_through() says at the end of a request that it was none of
	 * them. A click that got on since (place()) begins to count anew.
	 *
	 * @param array $e The entry of the click.
	 * @return int
	 */
	private static function ended_here( array $e ) {
		$was   = self::ends();
		$place = self::place( $e );
		$ended = $was['click'] !== (string) $e['id'] ? 0 : ( $place === $was['place'] ? $was['ended'] + 1 : 1 );
		self::keep_ends(
			array(
				'click'  => (string) $e['id'],
				'place'  => $place,
				'ended'  => $ended,
				'memory' => 0,
				'limit'  => 1 === $ended || ( $ended > 1 && $was['limit'] > 0 ) ? $was['memory'] : 0,
			)
		);
		if ( ! self::$goes ) {
			register_shutdown_function( array( self::class, 'note_end' ) );
		}
		self::$goes = true;
		return $ended;
	}

	/**
	 * At the end of a request that goes on with a click and did not come to its
	 * end: where PHP says that its memory was used up, the limit it had, for the
	 * request that counts that end (ended_here()).
	 *
	 * @internal A shutdown function.
	 */
	public static function note_end() {
		$error = self::$goes ? error_get_last() : null;
		if ( is_array( $error ) && E_ERROR === $error['type'] && 1 === preg_match( '/^Allowed memory size of (\d+) bytes exhausted/', (string) $error['message'], $of ) ) {
			self::keep_ends( array( 'memory' => (int) $of[1] ) + self::ends() );
		}
	}

	/**
	 * This request of a click got on, though it is not at its end (check()):
	 * what the server ended before counts no more.
	 */
	private static function got_on() {
		self::keep_ends( array( 'ended' => 0 ) + self::ends() );
	}

	/**
	 * This request of a click came to its end (ended_here()).
	 */
	private static function came_through() {
		if ( self::$goes ) {
			self::$goes = false;
			delete_transient( self::ends_key() );
		}
	}

	/**
	 * @return string The transient of ends(): gone with each request that came to its end, and by itself within an hour.
	 */
	private static function ends_key() {
		return self::OPTION . '_ends';
	}

	/**
	 * What ended_here() kept: the click, the place, how many requests ended there
	 * in a row; memory, the memory limit in bytes
	 * the last one that ended used up (note_end(), 0 where it ended otherwise),
	 * and limit, that of the last of those counted where each of them did.
	 *
	 * @return array{click:string,place:string,ended:int,memory:int,limit:int}
	 */
	private static function ends() {
		$kept = get_transient( self::ends_key() );
		return ( is_array( $kept ) ? $kept : array() ) + array(
			'click'  => '',
			'place'  => '',
			'ended'  => 0,
			'memory' => 0,
			'limit'  => 0,
		);
	}

	/**
	 * @param array $ends As ends().
	 */
	private static function keep_ends( array $ends ) {
		set_transient( self::ends_key(), $ends, HOUR_IN_SECONDS );
	}

	/**
	 * Where a click stands, as a print that moves with each thing it gets done:
	 * its part and round, what it took, how far its newest run is
	 * (AB_MCP_Sync_Run::far()), and while it fetches the print of the fetching
	 * (AB_MCP_Sync_Pickup::footprint()); not that where the next request begins
	 * the fetching anew, as then nothing of the one before counts.
	 *
	 * @param array $e The entry.
	 * @return string
	 */
	private static function place( array $e ) {
		$pro = (array) $e['pro'];
		return md5(
			(string) wp_json_encode(
				array(
					$e['phase'],
					! empty( $e['stop'] ),
					! empty( $e['fetch'] ),
					count( (array) $e['rounds'] ),
					count( (array) $e['took'] ),
					array_intersect_key( $pro, array_flip( array( 'part', 'round', 'from', 'fetch', 'chain', 'fresh' ) ) ),
					count( (array) ( $pro['took'] ?? array() ) ),
					count( (array) ( $pro['runs'] ?? array() ) ),
					'take' === $e['phase'] ? AB_MCP_Sync_Run::far() : '',
					'check' === $e['phase'] || ! empty( $e['fetch'] ) ? AB_MCP_Sync_Pickup::footprint() : '',
				)
			)
		);
	}

	/**
	 * «Yes, put live» (do=go): only with the print of the question that
	 * stands and only where it is still the print of the state now (the
	 * report, the numbers, the fingerprints of set and the newest run of
	 * the site); else sentence 18 and nothing written. The «Yes» of another
	 * question leaves the one that stands (stale()). Then round 1 over the
	 * confirmed report (begin()). Where the question stood so long that it
	 * rests, its report says nothing of now: the same click fetches anew
	 * ($anew), and goes live only where that gives the same question
	 * (check()); not while an Undo of the person goes on.
	 *
	 * @param array[]       $entries The entries.
	 * @param int|null      $at      The newest entry of the person.
	 * @param string        $print   The print the form carried.
	 * @param callable|null $anew    anew() with the other entries and late; null where no new click may begin.
	 * @return string|WP_Error
	 */
	private static function yes( array $entries, $at, $print, $anew ) {
		$e    = null === $at ? null : $entries[ $at ];
		$its  = null !== $e && '' !== $print && hash_equals( (string) $e['print'], $print );
		$late = $its && in_array( $e['phase'], array( 'check', 'confirm' ), true ) && self::rests( $e );
		$once = null !== $e && '' !== $print && hash_equals( (string) $e['yes'], $print );
		if ( ( $its && ! $late && 'check' === $e['phase'] ) || ( ( $its || $once ) && in_array( $e['phase'], array( 'take', 'done' ), true ) ) ) {
			// The same «Yes» again (a second tab), also one that came late: the click goes on by its form.
			return '';
		}
		if ( $its && in_array( $e['phase'], array( 'check', 'confirm' ), true ) && '' !== AB_MCP_Sync_Pickup::lost() ) {
			// A page from before: it is sure by now that the copy is not connected any more, so nothing begins.
			unset( $entries[ $at ] );
			self::save( $entries );
			return AB_MCP_Sync_Pickup::said( 'key' );
		}
		if ( $late && null !== $anew ) {
			unset( $entries[ $at ] );
			return $anew(
				$entries,
				array(
					// Left while it fetched for a late «Yes», what that confirmed.
					'late'  => (string) $e[ 'check' === $e['phase'] ? 'late' : 'binds' ],
					'print' => $print,
				)
			);
		}
		if ( null !== $e && 'confirm' === $e['phase'] && ! $its ) {
			// The «Yes» of a page that showed another question (a second tab):
			// the one that stands stays, however long it stood.
			return self::stale();
		}
		$stale = __( 'Putting live did not work: the copy or the live site changed in the meantime. Nothing was put live. Click Put this state live again.', 'alphabridge-mcp' );
		$asked = null !== $e && 'confirm' === $e['phase'];
		$now   = $asked && ! $late ? self::entrance( $e ) : null;
		$again = null === $now ? null : self::question( $now );
		if ( null === $again || ! hash_equals( (string) $e['print'], (string) $again['print'] ) ) {
			if ( $asked ) {
				unset( $entries[ $at ] );
				self::save( $entries );
			}
			return $stale;
		}
		return self::begin( $entries, $at, $now );
	}

	/**
	 * Round 1 of a click whose question is confirmed, over the entrance it
	 * was asked of; kept before it begins.
	 *
	 * @param array[] $entries The entries.
	 * @param int     $at      The entry of the click, with its question.
	 * @param array   $now     The entrance.
	 * @param bool    $fetched Whether this request fetched: the first step of an entrance is then the next one's (pro_go()).
	 * @return string|WP_Error
	 */
	private static function begin( array $entries, $at, array $now, $fetched = false ) {
		$entries[ $at ]['phase'] = 'take';
		$entries[ $at ]['moved'] = time();
		if ( is_array( $entries[ $at ]['pro'] ) ) {
			// Round 1 over the report of the question, its part code first (F2).
			$entries[ $at ]['pro'] = array_merge(
				$entries[ $at ]['pro'],
				array(
					'part'  => 'code',
					'round' => 1,
					'from'  => 0,
					'fetch' => false,
					'chain' => '',
				)
			);
			$entries[ $at ]        = self::deal( $entries[ $at ] );
		}
		if ( ! self::save( $entries ) ) {
			// Not kept: no round begins (A2 after Codex).
			return self::unkept();
		}
		if ( ! is_array( $entries[ $at ]['pro'] ) ) {
			return self::round( $entries, $at, $now );
		}
		// Where little memory is left, the next request does the first step without what the question took.
		return $fetched || AB_MCP_Sync_Resources::tight() ? '' : self::pro_go( $entries, $at, null, $now );
	}

	/**
	 * A step of a click in phase take (each POST of the page, or a new
	 * click of the person): its open chain, one piece; its chain at an end,
	 * the fetching for the next round, then the round. A click that stopped
	 * or rests goes on with a fresh fetching (H2): set and goal stay; an
	 * open run of its chain goes to its end before (F3), or is closed where
	 * it wrote nothing and does not go on (clear()).
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @return string|WP_Error
	 */
	private static function take( array $entries, $at, $fetcher ) {
		if ( is_array( $entries[ $at ]['pro'] ) ) {
			return self::pro_take( $entries, $at, $fetcher );
		}
		$e     = $entries[ $at ];
		$fresh = ! empty( $e['stop'] ) || self::rests( $e );
		if ( $fresh ) {
			$e['stop']    = false;
			$e['held']    = '';
			$e['fetch']   = false;
			$e['drafts']  = self::drafts( $e );
			$e['refused'] = array();
		}
		$e['moved'] = time();
		$round      = end( $e['rounds'] );
		$chain      = null;
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $one ) {
			$chain = null === $chain && is_array( $round ) && hash_equals( (string) $one['print'], (string) $round['print'] ) ? $one : $chain;
		}
		if ( is_array( $round ) && null === $chain && empty( $e['fetch'] ) ) {
			// Its round stood, its chain never began (a request that ended
			// between, B4 after Codex): the click goes on with a fresh
			// fetching, and the round counts no more.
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
		if ( ! empty( $e['stop'] ) ) {
			// A run of it closed meanwhile found a new fatal error (judged()).
			$entries[ $at ] = $e;
			self::save( $entries );
			return '';
		}
		if ( $fresh ) {
			// The round a pause or a stop broke off, or whose chain never began, is no round for the guard (A4).
			self::clear( $e );
			array_pop( $e['rounds'] );
		}
		if ( empty( $e['fetch'] ) ) {
			if ( ! $fresh && is_array( $chain ) && ( '' !== (string) $chain['held'] || (int) $chain['closed'] > 0 ) ) {
				// The chain stopped: so does the click (sentence 16).
				$entries[ $at ] = self::stopped( $e, (string) $chain['held'] );
				self::save( $entries );
				return '';
			}
			if ( ! $fresh && is_array( $round ) && self::settled( $e ) <= (int) ( $round['took'] ?? 0 ) && count( $e['rounds'] ) !== (int) $e['retried'] ) {
				// A round that took nothing the question counted, and left nothing more behind, ends the click; not right after retry().
				$entries[ $at ] = $e;
				return self::end( $entries, $at );
			}
			$e['fetch'] = true;
			$said       = self::fetch( $e, true, $fetcher );
		} else {
			$said = self::fetch( $e, false, $fetcher );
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
		return self::round( $entries, $at, self::entrance( $e ) );
	}

	/**
	 * A round (A3, A4, H1, H2): what choose() gives over the fetched report,
	 * without what this click wrote already (it waits: again), without what
	 * the question did not count (goal; new on the copy since, it waits for
	 * the next click: F1 of GitHub Codex on #206) and without what is no
	 * longer as the question bound it (since(), before anything of it is
	 * written): changed on the live site since, or not to be read there, or
	 * a conflict the question did not count as one (set) (it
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
		$left                   = count( (array) $entries[ $at ]['refused'] );
		list( $e, $all, $goes ) = self::goes( $entries[ $at ], $in );
		if ( null === $all ) {
			$entries[ $at ] = self::stopped( $e, '' );
			self::save( $entries );
			return '';
		}
		$entries[ $at ] = $e;
		if ( array() === $goes && count( (array) $e['refused'] ) > $left ) {
			// What its plan refused made room for the next ones: they come with a fresh fetching.
			$entries[ $at ]['fetch'] = false;
			return self::save( $entries ) ? '' : self::unkept();
		}
		if ( array() === $goes ) {
			return self::end( $entries, $at, $in );
		}
		if ( count( $e['rounds'] ) - (int) $e['retried'] >= max( 1, (int) $e['count']['n'] ) ) {
			// The guard against a loop (A4): the click ends here (sentence 16 where something is open).
			return self::end( $entries, $at, $in, true );
		}
		return self::chain_begin( $entries, $at, $all, $goes );
	}

	/**
	 * What a round of the chain takes of the entrance (round()): the entry
	 * with what waits noted (again, kept), the choice of «Take over
	 * all» (null where the report or its lines do not read) and its goes
	 * as the round takes them. Writes nothing.
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person.
	 * @return array{0:array,1:array|null,2:array[]}
	 */
	private static function goes( array $e, $in ) {
		$e     = self::took( $e );
		$all   = is_array( $in ) && is_array( $in['all'] ?? null ) ? $in['all'] : null;
		$parts = null === $all ? null : self::parts( $in );
		if ( null === $parts ) {
			return array( $e, null, array() );
		}
		$e         = self::reads( $e, $in );
		$mine      = $e['took'] + ( is_array( $e['pro'] ) ? (array) $e['pro']['took'] : array() );
		$pieces    = array_column( (array) $in['pieces'], null, 'n' );
		$rows      = (array) ( $in['unpaired']['put']['rows'] ?? array() );
		// The home page the copy unpublished waits, without a run, until a setting of this click named another one (pro_round()),
		// also one that becomes it only with the setting this click still brings: the live site shows the latest posts now.
		$turns         = isset( $e['pro']['list']['option|show_on_front'] ) && ! isset( $mine['option|show_on_front'] );
		$e['refused'] += array_intersect_key( self::homes( $in, array(), $turns ), (array) $e['goes'] );
		$source    = null;
		$goes      = array();
		foreach ( (array) ( $in['unpaired']['rows'] ?? array() ) as $row ) {
			// A conflict its plan refuses for a rule of its own has no run: left here, so that the next one takes its place.
			if ( is_array( $row['decide']['refused']['why'] ?? null ) ) {
				$e['refused'] += array( (string) $rows[ (int) $row['n'] ]['key'] => $row['decide']['refused']['why'] );
			}
		}
		foreach ( (array) $all['goes'] as $one ) {
			$n   = (int) $one['n'];
			$row = isset( $one['choice'] ) ? (array) ( $rows[ $n ] ?? array() ) : array();
			$key = isset( $one['choice'] ) ? (string) ( $row['key'] ?? '' ) : self::key( (string) ( $pieces[ $n ]['kind'] ?? '' ), (string) ( $pieces[ $n ]['ref'] ?? '' ) );
			if ( isset( $mine[ $key ] ) ) {
				// Written by this click already (H1), also by a run of its entrance: not twice, it waits.
				$e['again'][ $key ] = true;
				continue;
			}
			if ( ! isset( $e['goal'][ $key ] ) || isset( $e['refused'][ $key ] ) || self::unnamed( $e, $key ) ) {
				// Not counted by the question (new on the copy since), or among
				// what it said stays: it waits for the next click (F1 of
				// GitHub Codex on #206). Or a rule of its own holds it, as its
				// run found: not tried again.
				continue;
			}
			$now   = self::bound( (array) ( $parts[ $key ] ?? array() ), $source );
			$since = self::since( (array) $e['goal'][ $key ], $now );
			// A conflict goes only where the question counted this piece as one
			// (set): one changed on the live site after the comparison and
			// before the question is bound as it was then, but nothing warned
			// the person that the copy replaces it. What the click itself was
			// writing when the server ended a request is none of these (redo).
			$warned = ! isset( $one['choice'] ) || isset( $e['redo'][ $key ] ) || $key === (string) ( $e['set'][ 'p' . (int) ( $row['pair'] ?? 0 ) ]['key'] ?? '' );
			if ( 'live' === $since || ! $warned ) {
				// Changed on the live site since the question, also a conflict
				// set back there (A3, F1 A, (2) of the local Codex on r3), or a
				// conflict it did not count: not replaced, it waits (sentence 21).
				$e['kept'][ $key ] = $now['ref'] > 0 ? $now['ref'] : (int) ( $e['goal'][ $key ]['ref'] ?? 0 );
				continue;
			}
			if ( '' !== $since ) {
				// Changed on the copy since the question, or what goes with
				// it (its featured image, its status; (1) of the local Codex
				// on r3): it waits for the next click, which counts it.
				continue;
			}
			$goes[ $key ] = $one;
		}
		// The address a page here gives up for one of them goes with it, in its run.
		foreach ( is_array( $e['pro'] ) ? array_intersect_key( AB_MCP_Put_Live_Address::steps( $in, (array) $e['pro']['list'], (array) $e['goes'] ), $goes ) : array() as $key => $step ) {
			$goes[ $key ]['address'] = $step;
		}
		return array( $e, $all, array_values( $goes ) );
	}

	/**
	 * Whether the question did not count a piece among what goes live (goes of
	 * going()): something held it then, its parent page in the trash there for
	 * one, and may let it go since. Nobody said Yes to it, for the person read
	 * that it does not go, so it waits for the next click, which counts it.
	 * False for a click whose question did not keep them.
	 *
	 * @param array  $e   The entry.
	 * @param string $key The key of the piece.
	 * @return bool
	 */
	private static function unnamed( array $e, $key ) {
		return is_array( $e['goes'] ) && ! isset( $e['goes'][ $key ] );
	}

	/**
	 * The entry with the report it reads from now on, where that is a new
	 * one, and how much it had written by then (read), with what it finds of a
	 * request the server ended (redone()) and of settings that came with their
	 * plugin (came_alike()).
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person.
	 * @return array
	 */
	private static function reads( array $e, $in ) {
		$id = (string) ( $in['report']['report_id'] ?? '' );
		if ( '' !== $id && $id !== (string) $e['read'][0] ) {
			$e         = self::came_alike( self::redone( $e, $in ), $in );
			$e['read'] = array( $id, count( (array) $e['took'] ), count( (array) ( $e['pro']['took'] ?? array() ) ) );
		}
		return $e;
	}

	/**
	 * Begin the chain of a round over $goes of the choice $all: its print
	 * computed again, the round kept in the entry before its chain begins
	 * (with an entrance, its print as the chain of the round), then its
	 * first piece.
	 *
	 * @param array[] $entries The entries.
	 * @param int     $at      The entry of the click.
	 * @param array   $all     The choice of «Take over all» (goes()).
	 * @param array[] $goes    What the round takes of it.
	 * @return string|WP_Error
	 */
	private static function chain_begin( array $entries, $at, array $all, array $goes ) {
		$e               = $entries[ $at ];
		$chosen          = $all;
		$chosen['goes']  = $goes;
		$chosen['print'] = AB_MCP_Transfer_All::print_of( $chosen );
		$e['rounds'][]   = array(
			'report_id' => (string) $chosen['report_id'],
			'print'     => (string) $chosen['print'],
			'took'      => self::settled( $e ),
		);
		$e['fetch']      = false;
		$e['moved']      = time();
		if ( is_array( $e['pro'] ) ) {
			$e['pro']['chain'] = (string) $chosen['print'];
		}
		$entries[ $at ] = $e;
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
		$e          = $entries[ $at ];
		$round      = end( $e['rounds'] );
		$step       = AB_MCP_Transfer_All::put_step( (string) $e['id'], (string) $round['print'], $finish );
		$answer     = $step['answer'] ?? null;
		$e['moved'] = time();
		$e          = self::took( $e );
		// A chain this site did not keep does not say itself that it stopped:
		// the click stops here, never step after step (sentence 16).
		$entries[ $at ] = is_wp_error( $answer ) && 'ab_mcp_put_live_unkept' === $answer->get_error_code() ? self::stopped( $e, $answer->get_error_message() ) : $e;
		self::save( $entries );
		return '';
	}

	/* ------------------------------------- the rounds with an entrance (F2) */

	/**
	 * A step of a click with an entrance in phase take (take()). A click
	 * that stopped or rests goes on (H2, fresh): an open run of it goes to
	 * its end first, of its entrance (step with finish) or of its chain
	 * (F3); then a new round over a fresh fetching, whatever the guard against
	 * a loop says: each needs a click of the person. A run of the entrance a
	 * request left outside the click is entered first (pro_found()).
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @return string|WP_Error
	 */
	private static function pro_take( array $entries, $at, $fetcher ) {
		$e = $entries[ $at ];
		if ( ! empty( $e['stop'] ) || self::rests( $e ) ) {
			$e['stop']         = false;
			$e['held']         = '';
			$e['fetch']        = false;
			$e['drafts']       = self::drafts( $e );
			$e['refused']      = array();
			$e['pro']['left']  = array();
			$e['pro']['fell']  = array();
			$e['pro']['fresh'] = true;
		}
		$e['moved']     = time();
		$e              = self::pro_found( self::took( $e ) );
		$entries[ $at ] = $e;
		if ( ! empty( $e['stop'] ) ) {
			// As in take().
			self::save( $entries );
			return '';
		}
		if ( empty( $e['pro']['fresh'] ) ) {
			return self::pro_go( $entries, $at, $fetcher );
		}
		$open = AB_MCP_Sync_Run::open_run();
		$id   = is_array( $open ) ? (int) $open['run_id'] : 0;
		if ( $id > 0 && isset( $e['pro']['runs'][ $id ] ) ) {
			// Its open run goes to its end first; its part says nothing more now.
			$said = self::part_step( $entries, $at, (string) $e['pro']['runs'][ $id ], true );
			if ( 'skip' !== $said ) {
				return '';
			}
		}
		$chain = self::pro_chain( $entries[ $at ] );
		if ( is_array( $chain ) && '' === (string) $chain['held'] && (int) $chain['run'] > 0 ) {
			return self::chain_step( $entries, $at, true );
		}
		if ( ! empty( $entries[ $at ]['pro']['mend'] ) && ! self::mended( $entries, $at ) ) {
			return self::save( $entries ) ? '' : self::unkept();
		}
		$e = $entries[ $at ];
		self::clear( $e );
		// The round it was left in is no round for the guard (pro_turn()): the next one has its number.
		--$e['pro']['round'];
		$e['pro']['fresh'] = false;
		// It goes on: each file it did not write has its turn again.
		$e['pro']['files'] = array();
		$entries[ $at ]    = $e;
		return self::pro_round( $entries, $at );
	}

	/**
	 * One step of the entrance that pairs anew the units of a run the person
	 * went past (mend() of SEAM), before the fetching whose report reads the
	 * pairs: whether it is over. What it refuses stops nothing: the units
	 * stay as they are, and the card names what did not go live.
	 *
	 * @param array[] $entries The entries (changed; the caller keeps them).
	 * @param int     $at      The entry of the click.
	 * @return bool
	 */
	private static function mended( array &$entries, $at ) {
		$e    = $entries[ $at ];
		$said = null === self::$entrance || ! is_callable( array( self::$entrance, 'mend' ) ) ? 'end' : call_user_func( array( self::$entrance, 'mend' ), (int) $e['pro']['mend'], self::click_of( $e, (array) $e['pro']['list'], false ) );
		if ( 'step' === $said ) {
			return false;
		}
		$entries[ $at ]['pro']['mend'] = 0;
		return true;
	}

	/**
	 * A click as its entrance gets it (step() and mend() of SEAM).
	 *
	 * @param array $e      The entry.
	 * @param array $list   What of its list the step may take.
	 * @param bool  $finish Whether it goes on only with an open run of the click.
	 * @return array
	 */
	private static function click_of( array $e, array $list, $finish ) {
		return array(
			'put'    => (string) $e['id'],
			'user'   => (int) $e['user'],
			'round'  => (int) $e['pro']['round'],
			'list'   => $list,
			'runs'   => (array) $e['pro']['runs'],
			'took'   => $e['took'] + (array) $e['pro']['took'],
			'finish' => (bool) $finish,
		);
	}

	/**
	 * Whether a click with an entrance may begin another round: the guard
	 * against a loop (A4) with the rounds the entrance needs (PRO_ROUNDS)
	 * and those its files need beyond the first (deal()). A round a pause or a
	 * stop broke off does not count (pro_take()).
	 *
	 * @param array $e The entry.
	 * @return bool
	 */
	private static function pro_turn( array $e ) {
		$files = count( array_filter( array_keys( (array) $e['pro']['list'] ), array( self::class, 'one_file' ) ) );
		return (int) $e['pro']['round'] - (int) $e['retried'] < max( 1, (int) $e['count']['n'] ) + self::PRO_ROUNDS + intdiv( max( 0, $files - 1 ), self::$round_files );
	}

	/**
	 * Whether a key of the list of the click is a unit of one file, whose
	 * number a round limits (deal()).
	 *
	 * @param string $key The key.
	 * @return bool
	 */
	private static function one_file( $key ) {
		return isset( AB_MCP_Sync_Pickup::FILE_UNITS[ (string) strstr( (string) $key, '|', true ) ] );
	}

	/**
	 * The units of one file of the list of the click that its runs neither
	 * wrote nor refused, by key, in the order the rounds bring them.
	 *
	 * @param array $e The entry, with pro.
	 * @return array<string,true>
	 */
	private static function files_open( array $e ) {
		$files = array_filter( array_keys( (array) $e['pro']['list'] ), array( self::class, 'one_file' ) );
		sort( $files, SORT_STRING );
		return array_diff_key( array_fill_keys( $files, true ), (array) $e['took'], (array) $e['pro']['took'], (array) ( $e['pro']['left'] ?? array() ) );
	}

	/**
	 * The entry with the units of one file the round that stands brings, at
	 * most $round_files (files of pro: by key the round that brought each
	 * last): first those no round brought yet, then, where there is room,
	 * those a round brought that are still open. Its fetching names these
	 * alone (names()), and its part code asks the entrance for these alone
	 * (part_step()).
	 *
	 * @param array $e The entry, with pro.
	 * @return array
	 */
	private static function deal( array $e ) {
		$open  = self::files_open( $e );
		$known = (array) ( $e['pro']['files'] ?? array() );
		$next  = array_keys( array_diff_key( $open, $known ) + $open );

		$e['pro']['files'] = array_fill_keys( array_slice( $next, 0, self::$round_files ), (int) $e['pro']['round'] ) + $known;
		return $e;
	}

	/**
	 * A new round of a click with an entrance: its part code over a fresh
	 * fetching; kept. The next request fetches.
	 *
	 * @param array[] $entries The entries.
	 * @param int     $at      The entry of the click.
	 * @return string|WP_Error
	 */
	private static function pro_round( array $entries, $at ) {
		$e        = $entries[ $at ];
		$e['pro'] = array_merge(
			$e['pro'],
			array(
				'part'  => 'code',
				'round' => (int) $e['pro']['round'] + 1,
				'from'  => self::settled( $e ),
				'fetch' => true,
				'chain' => '',
			)
		);
		$e['moved']     = time();
		// The home page this click held is none any more: the round takes it, and fetches it for that.
		$e['refused']   = array_filter( (array) $e['refused'], static fn( array $one ): bool => AB_MCP_Transfer_Held::HOME !== ( $one['lock'] ?? null ) || null !== AB_MCP_Transfer_Held::now( $one ) );
		$entries[ $at ] = self::deal( $e );
		return self::save( $entries ) ? '' : self::unkept();
	}

	/**
	 * The parts of the round of a click with an entrance, as far as one
	 * request goes (H1 of the probe K1): a fetching where one goes on or the
	 * part before wrote; then the part where it stands: code, texts (what a
	 * person translated, AB_MCP_Sync_Translations) and content one
	 * step of the entrance (never after a fetching in the same request),
	 * the chain one piece (begun over the entrance fetched, or of the
	 * question); a part with nothing to do is left out and the next goes on
	 * in the same request. After the part content the round is at its end
	 * (pro_next()).
	 *
	 * @param array[]     $entries The entries.
	 * @param int         $at      The entry of the click.
	 * @param object|null $fetcher See step().
	 * @param array|null  $in      The entrance read in this request (of the question), null for none.
	 * @return string|WP_Error
	 */
	private static function pro_go( array $entries, $at, $fetcher, $in = null ) {
		$fetched = false;
		for ( $turn = 0; $turn < 7; $turn++ ) {
			$e = $entries[ $at ];
			if ( ! empty( $e['fetch'] ) || ! empty( $e['pro']['fetch'] ) ) {
				if ( $fetched ) {
					break;
				}
				$begin             = empty( $e['fetch'] );
				if ( $begin ) {
					// No run is open here, and the report to come reads the pairs.
					$e = AB_MCP_Put_Live_Theme::settle(
						$e,
						static function ( array $e ) use ( $entries, $at ): bool {
							$entries[ $at ] = $e;
							return self::save( $entries );
						}
					);
				}
				$e['fetch']        = true;
				$e['pro']['fetch'] = false;
				$fetched           = $begin || ! self::fetched();
				$said              = self::fetch( $e, $begin, $fetcher );
				if ( is_wp_error( $said ) ) {
					$entries[ $at ] = self::stopped( $e, $said->get_error_message() );
					break;
				}
				$entries[ $at ] = $e;
				if ( ! self::fetched() || ( $fetched && AB_MCP_Sync_Resources::tight() ) ) {
					break;
				}
				$entries[ $at ]['fetch'] = false;
				$in                      = self::entrance( $e );
				$entries[ $at ]          = self::reads( $entries[ $at ], $in );
				continue;
			}
			$part = (string) $e['pro']['part'];
			if ( 'chain' === $part ) {
				$chain = self::pro_chain( $e );
				if ( '' === (string) $e['pro']['chain'] ) {
					list( $e, $all, $goes ) = self::goes( $e, $in ?? self::entrance( $e ) );
					if ( null === $all ) {
						$entries[ $at ] = self::stopped( $e, '' );
						break;
					}
					if ( array() === $goes ) {
						// Nothing of the pieces: the chain is left out.
						$e['pro']['part'] = 'content';
						$entries[ $at ]   = $e;
						continue;
					}
					$entries[ $at ] = $e;
					if ( $fetched ) {
						// No piece after a fetching in the same request (H1, B
						// after Codex on 107682e2): kept, the next request begins it.
						break;
					}
					return self::chain_begin( $entries, $at, $all, $goes );
				}
				if ( null === $chain ) {
					// Its round stood, its chain never began (B4 after Codex):
					// the round counts no more, it goes on with a fresh fetching.
					array_pop( $e['rounds'] );
					$e['pro']['chain'] = '';
					$e['pro']['fetch'] = true;
					$entries[ $at ]    = $e;
					continue;
				}
				if ( $chain['open'] || ( '' === (string) $chain['held'] && (int) $chain['run'] > 0 ) ) {
					return self::chain_step( $entries, $at, ! $chain['open'] );
				}
				$e = self::took( $e );
				if ( '' !== (string) $chain['held'] || (int) $chain['closed'] > 0 ) {
					// The chain stopped: so does the click (sentence 16).
					$entries[ $at ] = self::stopped( $e, (string) $chain['held'] );
					break;
				}
				// Its end: the part content, over a fresh fetching where it wrote.
				$e['pro']['part']  = 'content';
				$e['pro']['fetch'] = (int) $chain['done'] > 0;
				$entries[ $at ]    = $e;
				continue;
			}
			if ( in_array( $part, array( 'code', 'texts', 'content' ), true ) ) {
				if ( $fetched ) {
					// No step of a part after a fetching in the same request (H1).
					break;
				}
				$said = self::part_step( $entries, $at, $part );
				if ( 'skip' === $said ) {
					continue;
				}
				return 'unkept' === $said ? self::unkept() : '';
			}
			return self::pro_next( $entries, $at );
		}
		self::save( $entries );
		return '';
	}

	/**
	 * The end of a round of a click with an entrance: a round that took
	 * nothing the question counted ends the click, unless files wait that no
	 * round brought yet (deal()); else the next round, as long as the guard
	 * lets it (pro_turn(); else it ends there, and stops, sentence 16, where
	 * something is open: end()).
	 *
	 * @param array[] $entries The entries.
	 * @param int     $at      The entry of the click.
	 * @return string|WP_Error
	 */
	private static function pro_next( array $entries, $at ) {
		$e              = self::took( $entries[ $at ] );
		$entries[ $at ] = $e;
		$files          = null === self::$entrance ? array() : array_diff_key( self::files_open( $e ), (array) ( $e['pro']['files'] ?? $e['pro']['list'] ) );
		if ( self::settled( $e ) <= (int) $e['pro']['from'] && array() === $files ) {
			return self::end( $entries, $at );
		}
		return self::pro_turn( $e ) ? self::pro_round( $entries, $at ) : self::end( $entries, $at, null, true );
	}

	/**
	 * One step of the part code or content of the entrance: begins (the
	 * time) kept before it, so a run a request left before it stood in the
	 * click is found (pro_found()); $keep enters each run it begins, kept,
	 * before its first step writes (N2). skip: the part is left out (the
	 * next part goes on); wrote and end: the part is at its end, the next
	 * stands (after wrote over a fresh fetching); step: it goes on; a
	 * refusal stops the click with its sentence (R5: what was written stays
	 * for the Undo). Without an entrance (its licence ended in the click,
	 * R4) every part is left out, and what it lists waits (sentence 17).
	 *
	 * @param array[] $entries The entries (changed).
	 * @param int     $at      The entry of the click.
	 * @param string  $part    code or content.
	 * @param bool    $finish  Whether it goes on only with an open run of the click.
	 * @return string skip, step, wrote, end; stop where it stopped the click, unkept where this site did not keep begins.
	 */
	private static function part_step( array &$entries, $at, $part, $finish = false ) {
		$class = self::$entrance;
		if ( null === $class ) {
			$said = 'skip';
		} else {
			// The report the step goes over stands with begins: a run found by
			// it names that report (pro_found()).
			$in                              = self::entrance();
			$entries[ $at ]['pro']['begins'] = time();
			$entries[ $at ]['pro']['report'] = is_array( $in ) ? (string) ( $in['report']['report_id'] ?? '' ) : '';
			$was                             = null;
			if ( isset( $entries[ $at ]['pro']['list'][ AB_MCP_Put_Live_Theme::CHOICE ] ) && ! isset( $entries[ $at ]['pro']['took'][ AB_MCP_Put_Live_Theme::CHOICE ] ) ) {
				// This step may switch the theme: what it can move, as it is now.
				// Null once the theme runs: a request that ended in the switch
				// keeps what the step before it found.
				$last = $entries[ $at ]['pro']['moved'] ?? null;
				$was  = AB_MCP_Put_Live_Theme::before( $entries[ $at ]['pro']['list'], self::theme_of( $in ), $last );

				$entries[ $at ]['pro']['moved'] = $was ?? $last;
			}
			if ( ! self::save( $entries ) ) {
				// Not kept: no step of the entrance (A2 after Codex).
				$entries[ $at ]['pro']['begins'] = 0;
				return 'unkept';
			}
			AB_MCP_Put_Live_Theme::keep_logo( $was );
			$keep  = static function ( $run_id ) use ( &$entries, $at, $part ) {
				if ( (int) $run_id < 1 ) {
					return self::unkept();
				}
				$entries[ $at ]['pro']['runs'][ (int) $run_id ] = (string) $part;
				$entries[ $at ]['pro']['begins']                = 0;
				return self::save( $entries ) ? true : self::unkept();
			};
			$e     = $entries[ $at ];
			$list  = (array) $e['pro']['list'];
			$round = $e['pro']['files'] ?? null;
			$later = null === $round ? array() : array_filter( $list, static fn( $key ): bool => self::one_file( $key ) && (int) $e['pro']['round'] !== ( $round[ $key ] ?? 0 ), ARRAY_FILTER_USE_KEY );
			// Without what a run of this click refused: no round tries it again (names()); nor the files of another round (deal()).
			$click = self::click_of( $e, array_diff_key( $list, self::pro_left( $e['pro'] ), $later ), $finish );
			// confirmed() answers for the list of this click while its step goes on (F4).
			self::$asked = $click['list'];
			self::$made  = $click['took'];
			self::$runs  = $click['runs'];
			self::$over  = is_array( $in ) ? array( 'report' => $in['report'] ) : null;
			try {
				$said = $class::step( (string) $part, $click, $keep );
			} finally {
				self::$asked = null;
				self::$made  = array();
				self::$runs  = array();
				self::$over  = null;
			}
			$entries[ $at ]['pro']['begins'] = 0;
		}
		$e          = $entries[ $at ];
		$e['moved'] = time();
		$said       = is_wp_error( $said ) ? self::only_stays( $e, $said ) : $said;
		if ( is_wp_error( $said ) ) {
			$e              = self::took( $e );
			$entries[ $at ] = ! empty( $e['stop'] ) ? $e : self::stopped( $e, $said->get_error_message() );
			self::save( $entries );
			return 'stop';
		}
		if ( ! in_array( $said, self::STEPS, true ) ) {
			// No answer of the contract: the click stops (sentence 16), never a
			// step without end (B after Codex on 107682e2; what was written
			// stays for the Undo).
			$entries[ $at ] = self::stopped( self::took( $e ), '' );
			self::save( $entries );
			return 'stop';
		}
		if ( 'step' !== $said && ! $finish ) {
			// The translations before the pages, where the list has any: a page is never live without the one a person made for it.
			$texts             = array() !== preg_grep( '/^' . AB_MCP_Sync_Translations::KIND . '\|/', array_map( 'strval', array_keys( (array) $e['pro']['list'] ) ) );
			$e['pro']['part']  = array( 'code' => $texts ? 'texts' : 'chain', 'texts' => 'chain' )[ $part ] ?? '';
			$e['pro']['fetch'] = 'wrote' === $said;
		}
		$entries[ $at ] = self::took( $e );
		if ( 'skip' !== $said ) {
			self::save( $entries );
		}
		return $said;
	}

	/**
	 * What a refusal of the entrance is where it says no more than that each
	 * object of a plan stays for a reason of its own: before a run (locked, by
	 * AB_MCP_Sync_Push::plan()) or in the check of the run that ended just now
	 * (AB_MCP_Sync_Engine::falls()). The part is at its end then, and the click
	 * goes on with the rest. Any other refusal stays what it is; so does that of
	 * a run nothing is left of because something did not read: the click stops,
	 * and the next try asks again.
	 *
	 * @param array    $e    The entry, before it read the run (took()).
	 * @param WP_Error $said The refusal.
	 * @return string|WP_Error skip, end, or the refusal.
	 */
	private static function only_stays( array $e, WP_Error $said ) {
		$data = $said->get_error_data();
		if ( is_array( $data ) && ! empty( $data['locked'] ) ) {
			return 'skip';
		}
		$runs = self::pro_runs( $e );
		$id   = array() === $runs ? 0 : max( $runs );
		$run  = $id > 0 && ! isset( $e['pro']['seen'][ $id ] ) ? AB_MCP_Sync_Run::get( $id ) : null;
		return 'ab_mcp_sync_run_aborted' === $said->get_error_code() && is_array( $run ) && 'closed_aborted' === $run['state'] && array() !== self::fell_in( $id ) && array() === preg_grep( AB_MCP_Sync_Engine::UNREAD, array_column( (array) ( self::check_in( $id )['findings'] ?? array() ), 'code' ) ) ? 'end' : $said;
	}

	/**
	 * What no round of the click tries again: the units of code a run of it
	 * refused (left), and what of the contents stayed in one (fell).
	 *
	 * @param array $pro The entry pro of a click.
	 * @return array<string,true> By key.
	 */
	private static function pro_left( array $pro ) {
		return (array) ( $pro['left'] ?? array() ) + (array) ( $pro['fell'] ?? array() );
	}

	/**
	 * The chain of the round of a click with an entrance (its print in
	 * pro); null where none began or it is no longer kept.
	 *
	 * @param array $e The entry.
	 * @return array|null AB_MCP_Transfer_All::put_chains() of it.
	 */
	private static function pro_chain( array $e ) {
		$print = (string) ( $e['pro']['chain'] ?? '' );
		if ( '' === $print ) {
			return null;
		}
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $one ) {
			if ( hash_equals( (string) $one['print'], $print ) ) {
				return $one;
			}
		}
		return null;
	}

	/**
	 * The entry with the run a step of its entrance began after begins and
	 * a request left before it stood in the click (N2, as AB_MCP_Transfer_All
	 * finds that of a piece, A1): a run of the person made since, of the
	 * type push, that the click does not hold yet, whose plan names the
	 * report the step went over (report, kept with begins) and that is no
	 * takeover of one piece, unless that piece is in the list of the click
	 * (a row taken over by hand meanwhile is not the click's; B3 of
	 * Prüfstelle 2, B after Codex on 107682e2), entered with the part that
	 * stands; begins dropped where none was made. A run that does not read
	 * leaves it as it is. Reads the runs, writes nothing.
	 *
	 * @param array $e The entry.
	 * @return array
	 */
	private static function pro_found( array $e ) {
		$begins = (int) ( $e['pro']['begins'] ?? 0 );
		if ( $begins < 1 ) {
			return $e;
		}
		$known = (array) $e['pro']['runs'];
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			$known += array_flip( array_map( 'intval', (array) $chain['runs'] ) );
		}
		$report = (string) ( $e['pro']['report'] ?? '' );
		$list   = (array) $e['pro']['list'];
		$found  = AB_MCP_Transfer_All::begun_since( (int) $e['user'], $begins, static fn( array $run ): bool => 'push' === $run['type'] && ! isset( $known[ (int) $run['run_id'] ] ) && '' !== $report && $report === (string) ( $run['plan']['report_id'] ?? '' ) && self::listed_piece( $run, $list ) );
		if ( is_int( $found ) && $found > 0 ) {
			$e['pro']['runs'][ $found ] = (string) $e['pro']['part'];
			$e['pro']['begins']         = 0;
		} elseif ( 0 === $found ) {
			$e['pro']['begins'] = 0;
		}
		return $e;
	}

	/**
	 * Whether a run is no takeover of one piece, or one of a piece the list
	 * of the click holds (by its key kind|ref on staging, as the object of
	 * its plan names it; pro_found()).
	 *
	 * @param array $run  The run.
	 * @param array $list The list of the click.
	 * @return bool
	 */
	private static function listed_piece( array $run, array $list ) {
		$n = $run['plan']['selection']['single_item'] ?? null;
		if ( null === $n ) {
			return true;
		}
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && (int) ( $object['n'] ?? 0 ) === (int) $n && isset( $object['kind'], $object['staging_ref'] ) && isset( $list[ self::key( (string) $object['kind'], (string) $object['staging_ref'] ) ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The runs of the entrance of a click (N5), none without one.
	 *
	 * @param array $e The entry.
	 * @return int[]
	 */
	private static function pro_runs( array $e ) {
		return is_array( $e['pro'] ) ? array_values( array_filter( array_map( 'intval', array_keys( (array) $e['pro']['runs'] ) ) ) ) : array();
	}

	/**
	 * What uses the new objects an Undo of the person left of the runs of the
	 * entrance (AB_MCP_Transfer_All::uses_of()), for the page «Takeover»: such
	 * a run stands in no chain, whose «Undo all» shows its own. Reads only.
	 *
	 * @return array<string,array{state:string,places:array[],kind:string,live:int}>
	 */
	public static function uses() {
		return self::after_undo( static fn( array $runs ): array => AB_MCP_Transfer_All::uses_of( $runs ) );
	}

	/**
	 * What an Undo of the person did not bring back of what a request the server
	 * ended was taking out, and where it is now (AB_MCP_Sync_Out::not_back()),
	 * and what it left of something new such a request was making (orphans(),
	 * AB_MCP_Sync_Out::left_over()), for the page «Takeover». Reads only.
	 *
	 * @return array<string,array{at:string,kind:string,live:int|string}>
	 */
	public static function not_back() {
		return self::after_undo(
			static fn( array $runs, array $e ): array => array_merge(
				array(),
				...array_map( array( 'AB_MCP_Sync_Out', 'not_back' ), $runs ),
				...array_map( array( 'AB_MCP_Sync_Out', 'left_over' ), array_keys( $e['orphans'] ) )
			)
		);
	}

	/**
	 * What $of says of the runs of the entrance of each click of the person
	 * whose Undo began and does not go on.
	 *
	 * @param callable $of Of runs and the entry of their click, by key.
	 * @return array
	 */
	private static function after_undo( callable $of ) {
		$me  = (int) get_current_user_id();
		$out = array();
		foreach ( self::entries() as $one ) {
			if ( $me === (int) $one['user'] && is_array( $one['undo'] ) && ! self::runs( $one ) ) {
				$out += $of( self::pro_runs( $one ), $one );
			}
		}
		return $out;
	}

	/**
	 * Whether a run of the entrance of a click can still go back, by the
	 * rule by which AB_MCP_Transfer_All::kept_runs() keeps a chain: one the
	 * Undo of the click did not take back whole whose backups are not gone
	 * (AB_MCP_Transfer::backups()), or that does not read (A1 of Prüfstelle
	 * 2: a click is not kept by its runs without end). Reads only.
	 *
	 * @param array      $e   The entry.
	 * @param int[]|null $ids Other runs of the click (runs_of()); null for those of its entrance.
	 * @return bool
	 */
	private static function pro_kept( array $e, $ids = null ) {
		$back = array();
		foreach ( (array) ( is_array( $e['undo'] ) ? ( $e['undo']['runs'] ?? array() ) : array() ) as $way ) {
			if ( is_array( $way ) && 'back' === (string) ( $way['is'] ?? '' ) && ! isset( $way['steps'] ) ) {
				$back[ (int) ( $way['run'] ?? 0 ) ] = true;
			}
		}
		$keep = false;
		foreach ( $ids ?? self::pro_runs( $e ) as $id ) {
			if ( isset( $back[ $id ] ) ) {
				continue;
			}
			$keep = false === $keep ? AB_MCP_Sync_Schema::backup_rows() : $keep;
			$run  = AB_MCP_Sync_Run::get( $id );
			if ( is_wp_error( $run ) || ( is_array( $run ) && 'gone' !== AB_MCP_Transfer::backups( $run, $keep )['state'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * accept for the way back of each run of the entrance of a click (F5 of
	 * «Pro-Klick»): accept_back() of the entrance, by run, as it answers it
	 * (a list); none where it answers none or no entrance is admitted (the
	 * way back then plans without). Which numbers the core takes is the
	 * entrance's to choose (B1 of the probe K1); a refusal is not tried
	 * again with others.
	 *
	 * @param array $e The entry.
	 * @return array<int,array>
	 */
	private static function pro_accept( array $e ) {
		$class = self::$entrance;
		$out   = array();
		foreach ( null === $class ? array() : self::pro_runs( $e ) as $id ) {
			$said = $class::accept_back( $id );
			if ( is_array( $said ) && array() !== $said ) {
				$out[ $id ] = $said;
			}
		}
		return $out;
	}

	/**
	 * What of a run of the entrance of a click a person changed on the live
	 * site since, as its voluntary method changed_since() names it (see
	 * SEAM), asked where the Undo plans, as the way back of a run may take
	 * long; none for a run of its chains. Null without an entrance or with
	 * one that has no such method (an older one). One that has it and gives no
	 * such answer, or does not end with one, says nothing of what a person
	 * changed: null for that run, never none (backs() leaves it as it is).
	 *
	 * @param array $e The entry.
	 * @return callable|null function ( int $run_id ): array|null, by the seq of the step.
	 */
	private static function pro_changed( array $e ) {
		$class = self::$entrance;
		if ( null === $class || ! method_exists( $class, 'changed_since' ) ) {
			return null;
		}
		$runs = self::pro_runs( $e );
		return static function ( $run_id ) use ( $class, $runs ): ?array {
			if ( ! in_array( (int) $run_id, $runs, true ) ) {
				return array();
			}
			try {
				$said = $class::changed_since( (int) $run_id );
			} catch ( \Throwable $error ) {
				return null;
			}
			if ( ! is_array( $said ) ) {
				return null;
			}
			foreach ( $said as $seq => $yes ) {
				if ( ! is_int( $seq ) || $seq < 1 || ! is_bool( $yes ) ) {
					return null;
				}
			}
			return array_filter( $said );
		};
	}

	/**
	 * The end of a click: phase done, what went live (done), what waits of
	 * what the question counted (open, without what sentence 21 names, with
	 * what the click wrote and the copy changed again;
	 * with a unit of the list the click made on the live site, or whose
	 * switch the question announced (announced()), whose activation there is
	 * not the one bound of the copy, «bau-undo-ende»; and with a plugin it
	 * announced to be turned off and to go live in a new version, whose files
	 * there are not those bound of the copy; and with a unit to be removed
	 * that is still there)
	 * and the titles of what the copy did not replace (named: sentence 21), or
	 * did not take into the trash as it was changed here since (stayed), nor
	 * out of the site, a menu item, category or tag (still); one
	 * that is gone from this site by another hand is neither, nor open.
	 * Before it ends it tries once more what it can have lifted (retry()).
	 * Sentence 13 only where nothing the question counted is open on any
	 * page of the report (open()); else it stopped (sentence 16; (3) of the
	 * local Codex on r3), and only where something went live that a visitor
	 * sees: where all of it is unpublished, as on the copy, the sentence of
	 * the question on it (unseen), without what went into the trash, which
	 * stays unpublished nowhere; and where nothing a visitor sees went live
	 * and something is still only on the copy, or all of it went into the
	 * trash, that nothing changed for them, with what is still there
	 * (remains()).
	 *
	 * Where the guard against a loop lets no further round begin ($last), it
	 * tries nothing again, and it stops where anything of the question did not
	 * go live, also what its entrance listed: the comparison says so, never how
	 * many rounds it had.
	 *
	 * @param array[]    $entries The entries.
	 * @param int        $at      The entry of the click.
	 * @param array|null $in      The entrance of the last fetching; null to read it.
	 * @param bool       $last    Whether the guard lets no further round begin.
	 * @return string|WP_Error What it says, a line each, or '' where it stopped or goes on (retry()).
	 */
	private static function end( array $entries, $at, $in = null, $last = false ) {
		$e     = self::took( $entries[ $at ] );
		$again = empty( $e['stop'] ) && ! $last ? self::retry( $e ) : null;
		if ( null !== $again ) {
			$entries[ $at ] = $again;
			return is_array( $again['pro'] ) ? self::pro_round( $entries, $at ) : ( self::save( $entries ) ? '' : self::unkept() );
		}
		if ( empty( $e['stop'] ) ) {
			$in = $in ?? self::entrance( $e );
			$e  = self::open( $e, $in ) ? self::stopped( $e, '' ) : $e;
		}
		$e          = AB_MCP_Put_Live_Theme::css_back( AB_MCP_Put_Live_Theme::logo_back( $e ) );
		$e['phase'] = 'done';
		$e['fetch'] = false;
		$e['ended'] = time();
		$e['done']  = self::went( $e );
		$kept       = array_diff_key( (array) $e['kept'], $e['took'] );
		$pro        = is_array( $e['pro'] ) ? (array) $e['pro']['took'] : array();
		$open       = array_diff_key( (array) $e['goal'], $e['took'], $pro, $kept ) + array_intersect_key( (array) $e['again'], $e['goal'] );
		$title      = static function ( int $live ): string {
			$post = $live > 0 ? get_post( $live ) : null;
			return $post instanceof WP_Post && '' !== (string) $post->post_title ? (string) $post->post_title : '#' . $live;
		};
		$e['named']  = array_map( static fn( $live ): string => $title( (int) $live ), array_values( $kept ) );
		$e['stayed'] = array();
		// The number here of each of these, for its button (AB_MCP_Put_Live_Post::TRASH).
		$e['posts'] = array();
		$e['still'] = array();
		// Where each of them is here, for the way to it (AB_MCP_Put_Live_Way).
		$e['where'] = array();
		if ( is_array( $e['pro'] ) ) {
			// What the entrance listed beside the pieces and its runs did not
			// write: changed on the live site since the question, it was not
			// replaced (sentence 21, by its name); else it waits (sentence 17;
			// N3 and N5 of «Pro-Klick», F4).
			$source = null;
			$now    = $in ?? self::entrance( $e );
			$rest   = array();
			$stays  = array();
			foreach ( array_diff_key( (array) $e['pro']['list'], (array) $e['goal'], $e['took'], $pro ) as $key => $one ) {
				$bound = is_array( $one['bound'] ?? null ) ? self::pro_bound( (string) $key, $one, $now, $source ) : null;
				$here  = is_array( $bound ) && 'live' === self::since( $one['bound'], AB_MCP_Put_Live_Theme::given_up( $one['bound'], $bound, $e['pro']['list'], $pro, self::TRASH === ( $one[ self::LINE ] ?? null ) ) );
				if ( self::TRASH === ( $one[ self::LINE ] ?? null ) ) {
					if ( ! AB_MCP_Sync_Out::here( $one['kind'], (int) $one['live']['ref'] ) ) {
						// Gone from this site by another hand.
						continue;
					}
					if ( $here && 'post' !== $one['kind'] ) {
						$e['still'][ $key ] = AB_MCP_Transfer_View::out_word( $one['kind'], (string) $one['subtype'], $one['live']['ref'] );
						$e['where'][]       = array( 'kind' => (string) $one['kind'], 'subtype' => (string) $one['subtype'], 'live' => (string) $one['live']['ref'] );
						continue;
					}
					if ( $here ) {
						$e['stayed'][] = $title( (int) $one['live']['ref'] );
						$e['posts'][]  = (int) $one['live']['ref'];
						continue;
					}
				}
				if ( AB_MCP_Put_Live_Theme::stays( $e['pro'], $key, $here ) ) {
					$stays[ $key ] = array( (string) $one['kind'], self::admin_name( (string) $key, $one, $now ), (int) ( $one['live']['ref'] ?? 0 ) );
				} elseif ( $here ) {
					$e['named'][] = self::pro_name( (string) $key, $one );
				} else {
					$rest[ $key ] = true;
				}
			}
			// What is set for a theme this site does not run waits for that theme, whose sentence says why.
			$rest = array_diff_key( $rest, self::unswitched( $e ) ? AB_MCP_Put_Live_Theme::waiting( $rest, self::theme_there( $now ) ) : array() );
			$e['behind'] = array_values( $stays );
			// What names a menu that is not here and stays waits for it alone,
			// whose sentence says why: its items, an area with its navigation.
			$menus = array_keys( array_filter( $stays, static fn( $key ): bool => 0 === ( $e['pro']['list'][ $key ]['live']['ref'] ?? 0 ), ARRAY_FILTER_USE_KEY ) );
			foreach ( array_keys( $rest ) as $key ) {
				if ( array() === array_intersect( self::context( $now, false )['menus'][ $key ] ?? array(), $menus ) ) {
					$open[ $key ] = true;
				}
			}
			// A unit of the list a run of its entrance wrote whose activation on
			// the live site is not the one the question bound of the copy waits
			// as well, where the click made it there (not there at the question)
			// or the question announced its switch: its switching did not happen
			// (sentence 17; the steering 20.12.2026 16:2x, «bau-undo-ende»). One
			// that was switched another way there before, of which the question
			// said nothing, does not wait. Where the report or the activation of
			// the copy does not read, nothing says so. A plugin the question
			// announced to be turned off and to go live in a new version was
			// taken with its first step, the switch: it waits as well where its
			// files there are not the ones bound of the copy, both read (new of
			// its line is its text in that list, where it names the version); with
			// its switch that failed too it waits once. So does a unit the copy
			// no longer had at the question (it goes: gone) that is still there,
			// as a plugin turned off whose removal was refused; where its files
			// there were changed since the question, it is named instead
			// (sentence 21), never both.
			foreach ( array_intersect_key( (array) $e['pro']['list'], $pro ) as $key => $one ) {
				$was    = is_array( $one['bound'] ?? null ) ? $one['bound'] : array();
				$want   = is_array( $was['staging'] ?? null ) ? $was['staging'] : array();
				$unit   = self::pro_unit( (string) $key, $one );
				$name   = self::pro_name( (string) $key, $one );
				$switch = '' !== $unit && '' !== (string) ( $want['activation'] ?? '' ) && ( '' === (string) ( $was['ref'] ?? '' ) || self::announced( $e['pro'], (string) $key, $one ) );
				$files  = 'plugin' === $unit && '' !== (string) ( $want['files'] ?? '' ) && in_array( $name, (array) ( $e['pro']['off'] ?? array() ), true ) && in_array( (string) ( $one['new'] ?? $name ), (array) ( $e['pro']['new'] ?? array() ), true );
				$goes   = '' !== $unit && array() === ( $was['staging'] ?? null ) && '' !== (string) ( $was['ref'] ?? '' );
				$bound  = $switch || $files || $goes ? self::pro_bound( (string) $key, $one, $now, $source ) : null;
				$there  = is_array( $bound ) ? (string) ( $bound['live']['files'] ?? '' ) : '';
				if ( $goes && '' !== (string) ( $bound['ref'] ?? '' ) ) {
					$had = (string) ( $was['live']['files'] ?? '' );
					if ( '' !== $had && '' !== $there && $had !== $there ) {
						$e['named'][] = $name;
					} else {
						$open[ $key ] = true;
					}
					continue;
				}
				if ( is_array( $bound ) && ( ( $switch && (string) $want['activation'] !== (string) ( $bound['live']['activation'] ?? '' ) ) || ( $files && '' !== $there && (string) $want['files'] !== $there ) ) ) {
					$open[ $key ] = true;
				}
			}
		}
		if ( $last && array() !== $open && empty( $e['stop'] ) ) {
			$e = self::stopped( $e, '' );
		}
		$e['open']      = array_fill_keys( array_keys( $open ), true );
		$entries[ $at ] = $e;
		self::save( $entries );
		if ( ! empty( $e['stop'] ) ) {
			return '';
		}
		self::said( $in );
		$wrote = $e['took'] + $pro;
		$seen  = array_diff_key( $wrote, (array) $e['unseen'] );
		$there = array_diff_key( $wrote, self::laid( is_array( $e['pro'] ) ? (array) $e['pro']['list'] : array() ) );
		$said  = array();
		if ( (int) $e['done'] > 0 && array() !== $wrote ) {
			$live = array() !== $seen ? __( 'Live. Your visitors see it now.', 'alphabridge-mcp' ) : AB_MCP_Transfer_View::hidden_text( count( $there ) );
			$said = array_merge( array() !== $seen + $there ? array( $live ) : array(), self::check_said( $e ) );
		}
		$rest = array() === $seen ? self::remains( $in, $entries ) : null;
		$n    = (int) ( $rest['n'] ?? 0 );
		if ( array() === $seen && ( $n > 0 || ( array() !== $wrote && array() === $there ) ) ) {
			$said[] = AB_MCP_Transfer_View::nothing_text( $n, (array) ( $rest['names'] ?? array() ) );
		}
		return implode( "\n", $said );
	}

	/**
	 * What is still only on the copy: the one number the card says of it, with
	 * the names of the same things, out of the newest report of the person.
	 * n counts what a click brings (going(), the list of
	 * an entrance), what waits for its own button and what stays (listed()
	 * with an entrance, without what it leaves out, QUIET). From it goes what a click wrote after it
	 * read that report, and on top comes what the click counted, did not
	 * bring and the report does not name (open), each thing once. goes, how
	 * many of them the click has not tried; stay, how many a click leaves
	 * there, those it tried and left among them, and stays, the same by key,
	 * each with why (AB_MCP_Transfer::why_stays(); next where the next click
	 * takes it, next(); without an entrance that
	 * brings it nothing goes «with Pro» that Pro did not list; draft, a new
	 * post or page of which the click left a draft here,
	 * AB_MCP_Transfer_Held::draft_here()), and beside them each page or post
	 * the next click lays into the trash (TRASH), as out next, and each menu item,
	 * category and tag it takes out, as out next_out, where the card
	 * names it with the way to this list: after a click that came to its end,
	 * or that stopped before it; ended,
	 * whether a click came to its end over this report; listed, whether an
	 * entrance lists something of it. The card, the question
	 * (over its report alone) and the list under «Takeover» read this and
	 * nothing else. Null without a done report, and where an «Undo»
	 * went on after it was made: then more is only on the copy than it says.
	 * Reads only.
	 *
	 * @param array|null       $in      The entrance of the person.
	 * @param array[]          $entries The entries.
	 * @param array|null|false $listed  listed() of it; false to ask.
	 * @return array{n:int,goes:int,ended:bool,listed:bool,names:array[],stay:int,stays:array<string,array>}|null
	 */
	private static function remains( $in, array $entries, $listed = false ) {
		$put = is_array( $in ) && ! empty( $in['report']['done'] ) ? ( $in['unpaired']['put'] ?? null ) : null;
		if ( ! is_array( $put ) ) {
			return null;
		}
		$made  = (int) $in['report']['created'];
		$gone  = array();
		$open  = array();
		$next  = array();
		$draft = array();
		$held  = array();
		$still = array();
		$ended = false;
		$waits = false;
		$live  = array();
		foreach ( $entries as $e ) {
			$read = (string) $in['report']['report_id'] === (string) $e['read'][0];
			if ( 'undone' === $e['phase'] && ( $read || $made < (int) $e['moved'] ) ) {
				return null;
			}
			if ( $read && in_array( $e['phase'], array( 'take', 'done' ), true ) ) {
				$gone += array_slice( (array) $e['took'], (int) $e['read'][1], null, true ) + array_slice( (array) ( $e['pro']['took'] ?? array() ), (int) $e['read'][2], null, true );
				$next += self::next( $e + array( 'goes' => null ), array_diff_key( (array) $e['open'], $open ), $in );
				$open += (array) $e['open'];
				$held += (array) ( $e['pro']['held'] ?? array() );
				$still += (array) ( $e['still'] ?? array() );
				foreach ( array_intersect_key( self::drafts( $e + array( 'refused' => array(), 'drafts' => array() ) ), (array) $e['open'] ) as $key => $why ) {
					$id     = AB_MCP_Transfer_Held::draft_here( $why );
					$live  += AB_MCP_Transfer_Held::draft_public( $why ) > 0 ? array( $key => true ) : array();
					$draft += $id > 0 ? array(
						$key => array(
							'kind'    => 'post',
							'subtype' => (string) get_post_type( $id ),
							'live'    => (string) $id,
							'ref'     => (string) ( explode( '|', $key, 2 )[1] ?? '' ),
							'name'    => '',
							'why'     => 'draft',
						),
					) : array();
				}
				$ended = $ended || ( 'done' === $e['phase'] && empty( $e['stop'] ) );
				$waits = $waits || ( 'done' === $e['phase'] && self::unswitched( $e ) );
			}
		}
		// A draft a click left that a person published since is live: it counts as what the click took.
		$gone  += $live;
		$open   = array_diff_key( $open, $live );
		$listed = false === $listed ? self::listed( $in ) : $listed;
		$list   = null === $listed ? array() : $listed['list'];
		$names  = (array) ( $put['names'] ?? array() );
		// The settings that stay with their page say so, before a click and after it.
		$held += array_map( static fn( array $one ): array => $one['held'], (array) ( $listed['front'] ?? array() ) );
		foreach ( array_intersect_key( $held, $names ) as $key => $why ) {
			if ( 'menu:place' === ( $why['lock'] ?? null ) ) {
				// Its place is taken with the click, unless one left the menu that takes it. That visitors still need it comes before any other reason,
				// but where its place is taken, what shows it there does: once deleted, that would be empty.
				$by          = array_flip( $why['facts']['by'] );
				$why['lock'] = array() !== $by && array() === array_intersect_key( $by, $open ) ? 'menu:next' : 'menu:place';
				if ( 'menu:next' === $why['lock'] && 'menu_used' === ( $names[ $key ]['out'] ?? null ) ) {
					continue;
				}
				$names[ $key ]['why'] = 'removed';
			}
			$names[ $key ]['held'] = $why;
		}
		foreach ( (array) ( $listed[ self::KEEPS ] ?? array() ) as $key => $why ) {
			if ( in_array( $names[ $key ]['held']['lock'] ?? null, array( 'menu:place', 'menu:next' ), true ) ) {
				continue;
			}
			$names[ $key ] = ( 'removed' === $why ? array( 'why' => $why ) : array( 'why' => 'out', 'out' => $why ) ) + $names[ $key ];
		}
		$going  = self::going( $in, $list );
		$counts = $going['goes'] + $going['brought'] + $list;
		$quiet  = null === $listed ? array() : $listed[ self::QUIET ];
		// What is set for the theme the click did not switch to waits for it (end()); nor does what listed() counts of it as staying.
		$waits  = $waits ? AB_MCP_Put_Live_Theme::waiting( $names + $counts, self::theme_there( $in ) ) : array();
		$less   = count( array_diff_key( array_intersect_key( $names, $waits ), $counts, $quiet ) );
		$names  = array_diff_key( $names, $waits );
		$counts = array_diff_key( $counts, $waits );
		$goes   = array_diff_key( $counts, array_diff_key( $gone, $open ) );
		$tried  = array_intersect_key( $goes, $open );
		$left   = array_diff_key( $names, $counts, $quiet );
		$laid   = array_filter( array_intersect_key( $names, $goes, self::laid( $list ) ), static fn( $key ): bool => isset( $tried[ $key ] ) ? isset( $next[ $key ] ) : $ended, ARRAY_FILTER_USE_KEY );
		foreach ( $laid as $key => $one ) {
			// One changed here after «Yes» (end()), though the report is older.
			$laid[ $key ]['out'] = isset( $still[ $key ] ) ? 'edited' : ( 'post' === $one['kind'] ? 'next' : 'next_out' );
		}
		// The files of the translations that stay are one change, whether the click tried them or not.
		$stay   = count( array_diff_key( $tried, $names ) ) + count( self::folded( array_intersect_key( $names, $tried ) + $left ) ) - count( self::folded( $left ) );
		$stay  += self::each( array_diff_key( $open, $names, $counts ) ) + (int) ( null === $listed ? $going['stay'] : $listed['stay'] ) + (int) ( $put['wait'] ?? 0 ) - $less;
		return array(
			'n'      => self::each( array_diff_key( $goes, $tried ) ) + $stay,
			'goes'   => self::each( array_diff_key( $goes, $tried ) ),
			'live'   => count( $live ),
			'ended'  => $ended,
			'listed' => array() !== $list,
			'names'  => array_values( self::folded( array_intersect_key( $names, $goes ) + self::without_struck( $left ), array_diff_key( $goes, $tried ) ) + $draft ),
			'stay'   => $stay,
			'stays'  => self::folded(
				array_map(
					static fn( array $one ): array => null !== self::$entrance && 'pro' === ( $one['why'] ?? null ) ? array( 'why' => array( 'theme_mod' => 'theme', 'plugin_settings' => 'plugin_settings' )[ $one['kind'] ?? '' ] ?? '' ) + $one : $one,
					$draft + $laid + array_replace_recursive( array_intersect_key( $names, $tried ), array_intersect_key( $next, $names, $tried ) ) + $left
				)
			),
		);
	}

	/**
	 * Without what the list names and no number counts: an area where all that
	 * differs is a widget WordPress took out of it on the copy
	 * (AB_MCP_Transfer::stayed()).
	 *
	 * @param array[] $names As the names of unpaired(), by key.
	 * @return array[]
	 */
	private static function without_struck( array $names ) {
		return array_filter( $names, static fn( array $one ): bool => empty( $one['struck']['alone'] ) );
	}

	/**
	 * What stays on the copy, with the files of the translations as one change:
	 * WordPress brings hundreds of them with one plugin, and no person knows
	 * one by its name. files, how many they are. Without an entrance those
	 * AlphaBridge Pro takes are another one, as their sentence is. So are the
	 * texts of a language a person translated, with how many they are (n).
	 *
	 * @param array[] $names As the names of unpaired(), by key.
	 * @param array   $goes  By key what does not stay: left as it is.
	 * @return array[]
	 */
	private static function folded( array $names, array $goes = array() ) {
		$out = array();
		foreach ( $names as $key => $one ) {
			$language = AB_MCP_Sync_Translations::language_of( $key );
			if ( '' !== $language ) {
				$key         = self::key( AB_MCP_Sync_Translations::KIND, ( isset( $goes[ $key ] ) ? "\0" : "\0\0" ) . $language );
				$out[ $key ] = array( 'n' => (int) ( $one['n'] ?? 0 ) + (int) ( $out[ $key ]['n'] ?? 0 ) ) + $one;
				continue;
			}
			if ( 'language' !== ( $one['kind'] ?? null ) || isset( $goes[ $key ] ) ) {
				$out[ $key ] = $one;
				continue;
			}
			$why         = null === self::$entrance && 'pro' === $one['why'] ? 'pro' : 'language';
			$key         = self::key( 'language', "\0" . $why );
			$out[ $key ] = array(
				'why'   => $why,
				'files' => 1 + (int) ( $out[ $key ]['files'] ?? 0 ),
			) + $one;
		}
		return $out;
	}

	/**
	 * Of what a click left open (open of remains()) what the next click can
	 * take, as nothing of its own held it: a click that stopped did not come
	 * to its end, and one that did left what the question did not name
	 * (unnamed()), what it wrote and the copy changed again, and what the copy
	 * changed since the question (open() is the same rule for the whole).
	 * The rest it could not take, nor can another; nor a page or post it was to
	 * lay into the trash and could not (TRASH). Reads only.
	 *
	 * @param array      $e    The entry of the click.
	 * @param array      $open Of its open, by key.
	 * @param array|null $in   The entrance of the person.
	 * @return array<string,array{next:true}>
	 */
	private static function next( array $e, array $open, $in ) {
		$parts = array() === $open || ! empty( $e['stop'] ) ? array() : self::parts( $in );
		$laid  = self::laid( is_array( $e['pro'] ) ? (array) $e['pro']['list'] : array() );
		$takes = static fn( $key ): bool => ! empty( $e['stop'] ) || ( ! isset( $laid[ $key ] ) && ( isset( $e['again'][ $key ] ) || self::unnamed( $e, $key ) || ( is_array( $parts ) && ! self::as_bound( $e, $key, $parts ) ) ) );
		return array_map( static fn(): array => array( 'next' => true ), array_filter( $open, $takes, ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * Whether the copy still holds what a click bound of a piece (goal): its
	 * version, and that of what goes with it.
	 *
	 * @param array   $e     The entry of the click.
	 * @param string  $key   The key of the piece.
	 * @param array[] $parts parts().
	 * @return bool
	 */
	private static function as_bound( array $e, $key, array $parts ) {
		return isset( $parts[ $key ], $e['goal'][ $key ] ) && '' === self::since(
			(array) $e['goal'][ $key ],
			array(
				'staging' => $parts[ $key ]['staging'],
				'with'    => $parts[ $key ]['with'],
			)
		);
	}

	/**
	 * A click came to its end over this report, so its card and its list name
	 * what stays on the copy: noted for what no click may read
	 * (AB_MCP_Sync_Start::said()). Not where the click stopped or was left at
	 * its question.
	 *
	 * @param array|null $in The entrance of the person.
	 */
	private static function said( $in ) {
		$active = AB_MCP_Sync_Anchor::active();
		if ( is_array( $active ) && is_array( $in ) ) {
			AB_MCP_Sync_Start::said( (string) $active['source_id'], (array) ( $in['unpaired']['put']['names'] ?? array() ) );
		}
	}

	/**
	 * What the person does herself after a click that went live, each a
	 * sentence of its own under sentence 13: its check could not run (whole),
	 * and more fatal errors came after the one it stopped for.
	 *
	 * @param array $e The entry.
	 * @return string[]
	 */
	private static function check_said( array $e ) {
		$said = array();
		if ( ! empty( $e['unsure'] ) ) {
			$said[] = __( 'The automatic check afterwards could not run on this site. Please open your site once and see that everything looks right. If something is wrong, click Undo to take back what went live.', 'alphabridge-mcp' );
		}
		if ( ! empty( $e['fatals'] ) ) {
			$said[] = __( 'Your live site reported more critical errors while the changes were going live. Open it and check that it works. If it does not, click Undo to take back what went live.', 'alphabridge-mcp' );
		}
		return $said;
	}

	/**
	 * Whether the question announced the switch of a unit of the list of an
	 * entrance, by the name it says it by (pro_name()): a plugin in on or
	 * off, the theme that runs (theme_choice) in theme. The files of a theme
	 * (theme) have no switch of their own.
	 *
	 * @param array  $pro The part of the entrance of the click (on, off, theme).
	 * @param string $key The key of the list.
	 * @param array  $one The entry of the list.
	 * @return bool
	 */
	private static function announced( array $pro, $key, array $one ) {
		$in    = array(
			'plugin'       => array( 'on', 'off' ),
			'theme_choice' => array( 'theme' ),
		);
		$names = array();
		foreach ( $in[ self::pro_unit( $key, $one ) ] ?? array() as $list ) {
			$names = array_merge( $names, array_values( (array) ( $pro[ $list ] ?? array() ) ) );
		}
		return in_array( self::pro_name( $key, $one ), $names, true );
	}

	/**
	 * How sentence 21 names a thing of the list of an entrance: its name
	 * where the entrance gives one, else its ref on staging (the name of a
	 * setting or of a unit, or the number of an object).
	 *
	 * @param string $key The key of the list.
	 * @param array  $one The entry of the list.
	 * @return string
	 */
	private static function pro_name( $key, array $one ) {
		$name = $one['name'] ?? null;
		if ( is_string( $name ) && '' !== $name ) {
			return $name;
		}
		$cut = strpos( $key, '|' );
		$ref = false === $cut ? $key : substr( $key, $cut + 1 );
		return ctype_digit( $ref ) ? '#' . $ref : $ref;
	}

	/**
	 * How wp-admin names a widget area or menu of the list: the area as the
	 * theme registers it, the menu as this site has it or, where it is not
	 * here, as the copy named it.
	 *
	 * @param string     $key The key of the list.
	 * @param array      $one The entry of the list.
	 * @param array|null $in  The entrance of the person.
	 * @return string
	 */
	private static function admin_name( $key, array $one, $in ) {
		if ( 'menu' === $one['kind'] ) {
			$menu = wp_get_nav_menu_object( (int) ( $one['live']['ref'] ?? 0 ) );
			$name = $menu ? (string) $menu->name : self::menu_line( $in, (string) $one['staging']['ref'] )['name'];
		} else {
			$name = (string) ( $GLOBALS['wp_registered_sidebars'][ $one['staging']['ref'] ]['name'] ?? '' );
		}
		return '' === $name ? self::pro_name( $key, $one ) : $name;
	}

	/**
	 * Why what the entrance listed did not go live with a click that ended or
	 * stopped: it began with one, something of its list is open, this request
	 * has none, and Pro says that its licence ended. Pro alone knows that;
	 * without its word the card says nothing of it. Asked each time the card
	 * is drawn, never stored: no more once the licence holds again. A sentence
	 * beside the click, no cause: it stops nothing and stands in for none.
	 * Where a page or post it was to lay into the trash is open, it names
	 * these as well.
	 *
	 * @param array $e The entry.
	 * @return string The sentence, '' for none.
	 */
	private static function licence_ended( array $e ) {
		$open = is_array( $e['pro'] ) ? array_diff_key( (array) $e['pro']['list'], (array) $e['goal'], (array) $e['took'], (array) $e['pro']['took'] ) : array();
		if ( self::runs( $e ) || ! in_array( $e['phase'], array( 'take', 'done' ), true ) || null !== self::$entrance || array() === $open ) {
			return '';
		}
		/**
		 * Filters whether the licence of AlphaBridge Pro on this site ended.
		 * Asked only for a sentence on the card, where a click began with Pro
		 * and ended or stopped without it; nothing is locked by it.
		 *
		 * @param bool $ended Whether it ended. Default false.
		 */
		if ( true !== apply_filters( 'ab_mcp_pro_licence_ended', false ) ) {
			return '';
		}
		return in_array( 'post', array_column( self::laid( $open ), 'kind' ), true )
			? __( 'Your Pro licence has ended, so design, plugins, settings and deleted pages and posts cannot go live now. Renew it first.', 'alphabridge-mcp' )
			: __( 'Your Pro licence has ended, so design, plugins and settings cannot go live now. Renew it first.', 'alphabridge-mcp' );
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
		$e['twice'] = false;
		$e['held']  = (string) $cause;
		$e['fetch'] = false;
		// The bases its theme switch gave go back; going on gives them anew.
		return is_array( $e['pro'] ) ? AB_MCP_Put_Live_Theme::back( $e ) : $e;
	}

	/* ------------------------------------------------- what the click did */

	/**
	 * The entry with what the runs of its chains wrote (took), read once a
	 * run is closed (seen): each object a write step wrote (done, or
	 * unclear with its object here), by its key on staging, as the chains
	 * read their arrivals; and refused, the piece of a run whose check found
	 * only rules of the piece itself (left_of()): the click leaves it; and
	 * what the check of each run found afterwards (judged(), which can stop
	 * the click).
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
					$e['refused']          += self::left_of( (int) $id );
					$e                      = AB_MCP_Put_Live_Address::moved( $e, (int) $id );
					$e                      = self::judged( $e, (int) $id );
				}
			}
		}
		return is_array( $e['pro'] ) ? self::pro_took( $e ) : $e;
	}

	/**
	 * The entry with what the check of a closed run of the click found
	 * (AB_MCP_Transfer_Held::came_to()): unsure; and the first new fatal
	 * error in the log of this site, or the first page that answered before
	 * and ends in an error now, at which the click stops with that cause,
	 * once: where the person lets it go on, a later one is only noted. Of a
	 * page that is down its end says so as well (check_said()), also where
	 * nothing more is left to go live.
	 *
	 * @param array $e      The entry.
	 * @param int   $run_id The run.
	 * @return array
	 */
	private static function judged( array $e, $run_id ) {
		$run         = AB_MCP_Sync_Run::get( (int) $run_id );
		$came        = is_array( $run ) ? AB_MCP_Transfer_Held::came_to( $run ) : array(
			'fatal'  => false,
			'unsure' => false,
		);
		$down        = ! empty( $came['down'] );
		$e['unsure'] = $e['unsure'] || $came['unsure'];
		$e['fatals'] = $e['fatals'] || $down;
		if ( ! $came['fatal'] && ! $down ) {
			return $e;
		}
		if ( (int) $e['fatal'] > 0 ) {
			$e['fatals'] = true;
			return $e;
		}
		$e['fatal'] = (int) $run_id;
		return self::stopped( $e, __( 'Your live site reported a critical error while the changes were going live. Open it and check that it works. The error may have nothing to do with these changes.', 'alphabridge-mcp' ) );
	}

	/**
	 * Whether the click of a run stopped for a fatal error in the log, and the
	 * person let it go on: the same cause does not stop it again after a later
	 * run, and the run it stopped after counts as well, also where the click
	 * stops once more after a later one (AB_MCP_Transfer_Held::done()). Reads
	 * only.
	 *
	 * @param int $run_id The run.
	 * @return bool
	 */
	public static function told( $run_id ) {
		$put = AB_MCP_Transfer_All::put_of( (int) $run_id );
		foreach ( self::entries() as $e ) {
			$seen = $e['seen'] + (array) ( $e['pro']['seen'] ?? array() ) + array( 0 => true );
			$on   = (int) $e['fatal'] !== (int) $run_id || empty( $e['stop'] ) || max( array_keys( $seen ) ) > (int) $run_id;
			if ( (int) $e['fatal'] > 0 && $on && ( (string) $e['id'] === $put || isset( $e['pro']['runs'][ (int) $run_id ] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The piece of a closed run that only stays behind
	 * (AB_MCP_Transfer_Held::why()), by its key: lock, the key of the lock its
	 * check found, and facts, what the sentence of it names; none for any
	 * other run. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,array{lock:string,facts:array}>
	 */
	private static function left_of( $run_id ) {
		$run   = AB_MCP_Sync_Run::get( (int) $run_id );
		$why   = is_array( $run ) ? AB_MCP_Transfer_Held::why( $run ) : null;
		$piece = null === $why ? null : AB_MCP_Transfer_Held::piece( $run );
		return null === $piece ? array() : array( self::key( (string) $piece['kind'], (string) $piece['staging_ref'] ) => $why );
	}

	/**
	 * What the newest click of the person left behind for a rule of the piece
	 * itself (refused), by key, only while the copy still holds what the
	 * click bound of it (goal): its version, and that of what goes with it.
	 * A click that only asks yet has tried nothing: the one before counts.
	 * Reads only.
	 *
	 * @param array $in The entrance of the person, with its report.
	 * @return array<string,array{lock:string,facts:array}>
	 */
	public static function left( array $in ) {
		foreach ( self::entries() as $e ) {
			if ( (int) get_current_user_id() !== (int) $e['user'] || in_array( $e['phase'], array( 'check', 'confirm' ), true ) ) {
				continue;
			}
			$parts = array() === (array) $e['refused'] ? array() : (array) self::parts( $in );
			return array_filter( (array) $e['refused'], static fn( $key ): bool => self::as_bound( $e, $key, $parts ), ARRAY_FILTER_USE_KEY );
		}
		return array();
	}

	/**
	 * The entry of a click that would end, so that it tries once more what
	 * it left for a lock of AGAIN, or for a plugin that runs here by now (one it
	 * brought new runs only with the round after), over a fresh fetching: since then it can
	 * have lifted it itself. Once a click, and only where it wrote something;
	 * the guard against a loop (A4) counts the rounds from here. Else null.
	 *
	 * @param array $e The entry.
	 * @return array|null
	 */
	private static function retry( array $e ) {
		$left = array_filter( (array) $e['refused'], static fn( array $one ): bool => ! in_array( $one['lock'], self::AGAIN, true ) && ( ! isset( AB_MCP_Sync_Forms::PLUGINS[ $one['facts']['form'] ?? '' ] ) || null !== AB_MCP_Transfer_Held::now( $one ) ) );
		if ( (int) $e['retried'] > 0 || count( $left ) === count( (array) $e['refused'] ) || array() === (array) $e['took'] + (array) ( $e['pro']['took'] ?? array() ) ) {
			return null;
		}
		return array_merge(
			$e,
			array(
				'refused' => $left,
				// Never 0, which says that it did not try again yet: a pause may have taken every round off the count.
				'retried' => max( 1, is_array( $e['pro'] ) ? (int) $e['pro']['round'] : count( $e['rounds'] ) ),
				'fetch'   => false,
				'moved'   => time(),
			)
		);
	}

	/**
	 * The findings of the click that it left a draft here (AB_MCP_Transfer_Held::
	 * DRAFT), kept as it goes on after a pause: it tries each piece again then
	 * (refused is empty), but reads no run a second time (seen).
	 *
	 * @param array $e The entry.
	 * @return array<string,array> By key.
	 */
	private static function drafts( array $e ) {
		return array_filter( (array) $e['refused'], static fn( array $one ): bool => AB_MCP_Transfer_Held::DRAFT === ( $one['lock'] ?? null ) ) + (array) $e['drafts'];
	}

	/**
	 * The objects of a run of the contents that stay, by key, as its check
	 * before the first write found them (AB_MCP_Sync_Engine::falls()): what it
	 * refused and what hangs on that. Not what only waits for another order
	 * (order): the next round takes it. Nor what waits for a target the click
	 * may still bring (waits), such as a new page that waits for its own new
	 * template, or for a plugin that does not run here yet (one the click brought
	 * new runs with the next round): the next round asks for it again. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,true>
	 */
	private static function fell_of( $run_id ) {
		$run  = AB_MCP_Sync_Run::get( (int) $run_id );
		$off  = array_filter( (array) ( self::check_in( $run_id )['findings'] ?? array() ), static fn( array $one ): bool => isset( AB_MCP_Sync_Forms::PLUGINS[ $one['facts']['form'] ?? '' ] ) );
		$fell = array_diff_key( array_diff( self::fell_in( $run_id ), array( 'order', 'waits' ) ), array_flip( array_column( $off, 'seq' ) ) );
		return is_array( $run ) && array() !== $fell ? array_fill_keys( array_values( array_intersect_key( self::keys_of( $run, false ), $fell ) ), true ) : array();
	}

	/**
	 * What the check before the first write of a run let stay, by seq, each
	 * with how (AB_MCP_Sync_Engine::falls_for()). Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<int,string>
	 */
	private static function fell_in( $run_id ) {
		$fell = self::check_in( $run_id )['fell'] ?? null;
		return is_array( $fell ) ? $fell : array();
	}

	/**
	 * The result of the check before the first write of a run; none where that
	 * check did not go over every object of the plan. Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array
	 */
	private static function check_in( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$step  = is_array( $steps ) ? array_column( $steps, null, 'op' )['check'] ?? null : null;
		return is_array( $step ) && ( 'done' === $step['state'] || true === ( $step['result']['whole'] ?? null ) ) ? (array) $step['result'] : array();
	}


	/**
	 * How far the click came with what the question counted: what it took and
	 * what it left for good (refused; of its entrance fell). A round that
	 * moves neither ends it.
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function settled( array $e ) {
		return self::goal_taken( $e ) + count( (array) $e['refused'] ) + count( (array) ( $e['pro']['fell'] ?? array() ) );
	}

	/**
	 * The entry with what the runs of its entrance wrote (pro took, N5),
	 * read once a run is closed (pro seen): the objects of its plan as
	 * written() reads them, and what the entrance says the run wrote beside
	 * them (runs(), its units of code), by key.
	 *
	 * @param array $e The entry, with pro.
	 * @return array
	 */
	private static function pro_took( array $e ) {
		$closed = array();
		foreach ( self::pro_runs( $e ) as $id ) {
			$keys = isset( $e['pro']['seen'][ $id ] ) ? null : self::written( $id );
			if ( null !== $keys ) {
				$closed[ $id ] = $keys;
			}
		}
		$class = array() === $closed ? null : self::$entrance;
		$said  = null === $class ? array() : $class::runs( array_keys( $closed ) );
		foreach ( $closed as $id => $keys ) {
			foreach ( is_array( $said ) && is_array( $said[ $id ] ?? null ) ? $said[ $id ] : array() as $key => $yes ) {
				if ( is_string( $key ) && '' !== $key && true === $yes ) {
					$keys[ $key ] = true;
				}
			}
			$e['pro']['seen'][ $id ] = true;
			$e['pro']['took']       += $keys;
			$e['pro']['held']        = self::held_of( $id ) + (array) ( $e['pro']['held'] ?? array() );
			$e['pro']['left']        = array_fill_keys( array_keys( self::refused_units( $id ) ), true ) + (array) ( $e['pro']['left'] ?? array() );
			$e['pro']['fell']        = self::fell_of( $id ) + (array) ( $e['pro']['fell'] ?? array() );
			$e                       = self::judged( $e, $id );
		}
		return $e;
	}

	/**
	 * What the check before the first write of a run of the entrance refused
	 * for a reason the list «Stayed on the copy» has a sentence of its own for
	 * (AB_MCP_Transfer_Held::NAVIGATION, UNPUBLISHED, VERSION and UNOFFERED; a plugin of a form or a
	 * popup that does not run here, AB_MCP_Sync_Forms::PLUGINS; its language, AB_MCP_Sync_Languages), by key, as why()
	 * there. The settings of the home page go together or not at all, so what
	 * holds one of them holds the three. Beside them each unit of code whose old
	 * version went back at once (BROKE there, refused_units()). Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,array{lock:string,facts:array}>
	 */
	private static function held_of( $run_id ) {
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$check = is_array( $steps ) ? array_column( $steps, 'result', 'op' )['check'] ?? null : null;
		$out   = array_fill_keys(
			array_keys( self::refused_units( $run_id ), AB_MCP_Transfer_Held::BROKE, true ),
			array(
				'lock'  => AB_MCP_Transfer_Held::BROKE,
				'facts' => array(),
			)
		);
		foreach ( (array) ( $check['findings'] ?? array() ) as $one ) {
			$lock = (string) ( $one['lock'] ?? '' );
			$refs = array(
				AB_MCP_Transfer_Held::NAVIGATION  => array( (string) ( $one['staging_ref'] ?? '' ) ),
				AB_MCP_Transfer_Held::UNPUBLISHED => array( 'show_on_front', ...array_values( AB_MCP_Sync_Out::PLACES ) ),
				AB_MCP_Transfer_Held::VERSION     => array( (string) ( $one['staging_ref'] ?? '' ) ),
				AB_MCP_Transfer_Held::UNOFFERED   => array( (string) ( $one['staging_ref'] ?? '' ) ),
			);
			$refs[ $lock ] = isset( AB_MCP_Sync_Forms::PLUGINS[ $one['facts']['form'] ?? '' ] ) || in_array( $one['facts']['form'] ?? null, array( AB_MCP_Sync_Popups::CALLED, AB_MCP_Sync_Popups::UNREAD ), true ) ? array( (string) ( $one['staging_ref'] ?? '' ) ) : $refs[ $lock ] ?? array();
			$refs[ $lock ] = isset( $one['facts']['language'] ) ? array( (string) ( $one['staging_ref'] ?? '' ) ) : $refs[ $lock ];
			$refs[ $lock ] = 0 === strpos( $lock, 'plugin_settings:' ) ? array( (string) ( $one['staging_ref'] ?? '' ) ) : $refs[ $lock ];
			foreach ( $refs[ $lock ] as $ref ) {
				$out[ self::key( (string) $one['kind'], $ref ) ] = array(
					'lock'  => $lock,
					'facts' => array_intersect_key( (array) ( $one['facts'] ?? array() ), array( 'theme' => true, 'form' => true, 'popup' => true, 'language' => true, 'of' => true ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * The units of code a run of the entrance refused, by key, each with the
	 * code of its refusal: a step of the unit failed or was left out with it; not one another
	 * round can lift (ROUND_AGAIN, and a reading the time of a call ran out for:
	 * its code begins as an option does, so no constant holds it). Reads only.
	 *
	 * @param int $run_id The run.
	 * @return array<string,string>
	 */
	private static function refused_units( $run_id ) {
		$run   = AB_MCP_Sync_Run::get( (int) $run_id );
		$steps = AB_MCP_Sync_Run::steps( (int) $run_id );
		$units = is_array( $run ) ? array_column( (array) ( $run['plan']['code']['units'] ?? array() ), null, 'seq' ) : array();
		$again = array_merge( self::ROUND_AGAIN, array( 'ab_mcp_read_late' ) );
		$out   = array();
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			$unit = $units[ (int) $step['seq'] ] ?? null;
			$code = (string) ( $step['result']['code'] ?? '' );
			if ( isset( $unit['kind'], $unit['ref'] ) && in_array( $step['state'], array( 'failed', 'skipped' ), true ) && '' !== $code && ! in_array( $code, $again, true ) ) {
				// The switch of the theme stands in the list by a key of its own, not by the theme.
				$out[ 'theme_choice' === ( $unit['unit_op'] ?? null ) ? AB_MCP_Put_Live_Theme::CHOICE : self::key( (string) $unit['kind'], (string) $unit['ref'] ) ] = $code;
			}
		}
		return $out;
	}

	/**
	 * The objects a closed run wrote, by key; null while it is open or does
	 * not read. An object without a ref on staging (a font family or face
	 * removed there, AB_MCP_Sync_Push::font_out()) counts by the ref on
	 * staging its pair holds, each on its own, never all under one key
	 * (A after Codex on 107682e2); without one it counts not at all.
	 *
	 * @param int $run_id The run.
	 * @return array<string,true>|null
	 */
	private static function written( $run_id ) {
		$run = AB_MCP_Sync_Run::get( (int) $run_id );
		return is_array( $run ) && in_array( (string) $run['state'], AB_MCP_Sync_Schema::CLOSED, true ) ? self::wrote( $run ) : null;
	}

	/**
	 * What the write steps of a run wrote so far, by key, whether it is
	 * closed or not: the objects of its plan (written()), each with its first
	 * step. With $whole, for the card (goal_shown()), what the run wrote
	 * whole: each only once every write step the plan has for it is done, an
	 * unclear one is not (a plugin turned off whose removal was refused is no
	 * change that went live); and also the units of a run of the code
	 * (plan.code units, by the seq of their steps): subtype|ref, the theme
	 * that runs theme_choice|theme_choice, as the list of an entrance keys
	 * them, their stages aside. Null where its steps do not read. Reads only.
	 *
	 * @param array $run   The run.
	 * @param bool  $whole Whether only what is written whole counts, the units of the code too.
	 * @return array<string,true>|null
	 */
	private static function wrote( array $run, $whole = false ) {
		$of    = self::keys_of( $run, $whole );
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( ! is_array( $steps ) ) {
			// Not read: read again with the next step, never as nothing written (B5 after Codex).
			return null;
		}
		$out  = array();
		$open = $of;
		foreach ( $steps as $step ) {
			$state = $step['state'] ?? null;
			if ( 'write' === ( $step['op'] ?? null ) && isset( $of[ (int) ( $step['seq'] ?? 0 ) ] ) && ( 'done' === $state || ( 'unclear' === $state && (int) ( $step['result']['live_ref'] ?? 0 ) > 0 ) ) ) {
				$out[ $of[ (int) $step['seq'] ] ] = true;
				if ( 'done' === $state ) {
					unset( $open[ (int) $step['seq'] ] );
				}
			}
		}
		return array_diff_key( $out, array_flip( self::unplaced( $run, $open ) ), $whole ? array_flip( $open ) : array() );
	}

	/**
	 * Of the steps of a run that did not end done, by seq with their key
	 * (keys_of()), those that set the positions of a new menu
	 * (AB_MCP_Sync_Push::places_last()): the menu is there, but no visitor sees
	 * it at its position, so it did not go live yet.
	 *
	 * @param array             $run  The run.
	 * @param array<int,string> $open The steps.
	 * @return array<int,string>
	 */
	private static function unplaced( array $run, array $open ) {
		$sets = array_filter( (array) ( $run['plan']['objects'] ?? array() ), static fn( $object ): bool => is_array( $object ) && 'attach' === ( $object['op'] ?? null ) && 'menu' === ( $object['kind'] ?? null ) );
		return array_intersect_key( $open, array_flip( array_map( 'intval', array_column( $sets, 'seq' ) ) ) );
	}

	/**
	 * What each write step of a run writes, by seq: the key of the object of its
	 * plan, and with $units that of the unit of code, as the list of an entrance
	 * keys it (wrote()).
	 *
	 * @param array $run    The run.
	 * @param bool  $units  Whether the units of the code too.
	 * @param bool  $stages Whether also the steps that only lay the files of a unit ready.
	 * @return array<int,string>
	 */
	private static function keys_of( array $run, $units, $stages = false ) {
		$of = array();
		foreach ( $units ? (array) ( $run['plan']['code']['units'] ?? array() ) : array() as $unit ) {
			if ( is_array( $unit ) && isset( $unit['seq'], $unit['kind'], $unit['ref'] ) && ( $stages || 'stage' !== ( $unit['op'] ?? null ) ) ) {
				$of[ (int) $unit['seq'] ] = 'theme_choice' === ( $unit['unit_op'] ?? null ) ? self::key( 'theme_choice', 'theme_choice' ) : self::key( (string) $unit['kind'], (string) $unit['ref'] );
			}
		}
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( ! is_array( $object ) || ! isset( $object['seq'], $object['kind'], $object['staging_ref'] ) || isset( $object[ AB_MCP_Sync_Post_Writer::ADDRESS ] ) ) {
				// Another address for a page here is no change of the copy that went live.
				continue;
			}
			$ref = (string) $object['staging_ref'];
			if ( '' === $ref && (int) ( $object['pair_id'] ?? 0 ) > 0 ) {
				$pair = AB_MCP_Sync_Pairs::get( (int) $object['pair_id'] );
				$ref  = is_array( $pair ) ? (string) ( $pair['staging_ref'] ?? '' ) : '';
			}
			if ( '' !== $ref ) {
				$of[ (int) $object['seq'] ] = self::key( (string) $object['kind'], $ref );
			}
		}
		return $of;
	}

	/**
	 * How many of what the question counted the click took, never more
	 * than it counted (sentence 9): of the pieces and what its entrance
	 * listed beside them (listed_more()), by what its chains and the runs of
	 * its entrance wrote.
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function goal_taken( array $e ) {
		if ( ! is_array( $e['pro'] ) ) {
			return min( (int) $e['count']['n'], count( array_intersect_key( (array) $e['took'], (array) $e['goal'] ) ) );
		}
		$took = (array) $e['took'] + (array) $e['pro']['took'];
		$all  = (array) $e['goal'] + (array) $e['pro']['list'];
		// The translations of a language are live once the last bundle of them is.
		return min( (int) $e['count']['n'] + self::listed_more( $e ), self::each( $all ) - self::each( array_diff_key( $all, $took ) ) );
	}

	/**
	 * How many of what the question counted went live so far, for the card
	 * alone (sentences 9 and 16): goal_taken() with what the runs of the
	 * click wrote that took() has not read yet, as the one a request that
	 * ended left open (wrote(), only what is written whole; each key once).
	 * took and seen stay as they are: they steer the rounds, and a run counts
	 * there only once it is closed. Reads only.
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function goal_shown( array $e ) {
		$ids = array_fill_keys( self::runs_of( $e ), true );
		foreach ( array_keys( array_diff_key( $ids, (array) $e['seen'], (array) ( $e['pro']['seen'] ?? array() ) ) ) as $id ) {
			$run        = AB_MCP_Sync_Run::get( (int) $id );
			$e['took'] += is_array( $run ) ? (array) self::wrote( $run, true ) : array();
		}
		return self::goal_taken( $e );
	}

	/**
	 * How many of what the entrance of the click listed are no piece the
	 * question counts (sentences 9 and 16 count them beside n); 0 without.
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function listed_more( array $e ) {
		return is_array( $e['pro'] ) ? self::each( array_diff_key( (array) $e['pro']['list'], (array) $e['goal'] ) ) : 0;
	}

	/**
	 * How many changes these are for a person: the translations of a language
	 * are one, in however many bundles they go.
	 *
	 * @param array $of By key.
	 * @return int
	 */
	private static function each( array $of ) {
		$out = array();
		foreach ( $of as $key => $any ) {
			$language = AB_MCP_Sync_Translations::language_of( $key );

			$out[ '' === $language ? $key : AB_MCP_Sync_Translations::KIND . '|' . $language ] = true;
		}
		return count( $out );
	}

	/**
	 * The changes that went live with the click, as its chains count them
	 * (taken over, and what they brought along past the first 50), and what
	 * the runs of its entrance wrote (sentence 10, N5).
	 *
	 * @param array $e The entry.
	 * @return int
	 */
	private static function went( array $e ) {
		$done = is_array( $e['pro'] ) ? self::each( (array) $e['pro']['took'] ) : 0;
		foreach ( AB_MCP_Transfer_All::put_chains( (string) $e['id'] ) as $chain ) {
			$done += (int) $chain['done'] + (int) $chain['live'];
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
	 * What the next click leaves as the home page or the posts page here keeps
	 * its address, by key with why (going()), for the list. Reads only.
	 *
	 * @param array $in The entrance of the person, its report done.
	 * @return array<string,array{lock:string,facts:array}>
	 */
	public static function waits( array $in ) {
		$put = (array) $in['unpaired']['put'];
		if ( array() === AB_MCP_Put_Live_Address::holders( (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' ) ) ) {
			return array();
		}
		return self::going( $in, (array) ( self::listed( $in )['list'] ?? array() ) )['waits'];
	}

	/**
	 * What the entrance lists for the question (listed() of SEAM, F2):
	 * list by key (sorted, so the print reads the same twice), with each page
	 * and post that goes into the trash (TRASH), which no entrance adds, groups
	 * (GROUPS, each 0 or more), new, gone, on, off and theme (names, each a
	 * text), quiet (QUIET, by key), keeps (KEEPS, why by key), stay (with quiet counted here), front (the
	 * settings going() takes out of the list, by key; with them the menus of
	 * own_menus(), which stay in it, and own_settings(): remains() tells of each why it stays);
	 * null without an entrance or where it lists nothing it reads.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array|null
	 */
	private static function listed( $in ) {
		$class = self::$entrance;
		$said  = null === $class ? null : $class::listed( $in );
		if ( ! is_array( $said ) ) {
			return null;
		}
		$list = array();
		foreach ( is_array( $said['list'] ?? null ) ? $said['list'] : array() as $key => $one ) {
			if ( is_string( $key ) && '' !== $key && is_array( $one ) && self::TRASH !== ( $one[ self::LINE ] ?? null ) ) {
				$list[ $key ] = $one;
			}
		}
		$put = is_array( $in ) ? (array) ( $in['unpaired']['put'] ?? array() ) : array();
		// What goes into the trash is listed here alone, by the one place that says it (AB_MCP_Sync_Out::each()).
		$trash = array_filter( array_intersect_key( (array) ( $put['trash'] ?? array() ), $put['names'] ?? array() ), static fn( $why ): bool => '' === $why );
		$given = array_filter( (array) ( $said[ self::KEEPS ] ?? array() ), 'is_string' );
		$keeps = array_intersect_key( $trash, array_flip( $given ) + $given );
		foreach ( $keeps as $key => $why ) {
			// To delete it there would take the item out of the menu that stays, also with the term or page it links to: no word of that.
			$keeps[ $key ] = in_array( $given[ $key ] ?? null, array( 'under', 'empty' ), true ) ? $given[ $key ] : ( array( 'menu_item' => 'held_menu', 'term' => 'held_link', 'post' => 'held_link' )[ $put['names'][ $key ]['kind'] ] ?? 'removed' );
		}
		foreach ( array_keys( array_diff_key( $trash, $keeps ) ) as $key ) {
			$one          = $put['names'][ $key ];
			$list[ $key ] = array(
				'kind'     => $one['kind'],
				'subtype'  => $one['subtype'],
				'staging'  => array( 'ref' => $one['ref'] ),
				'live'     => array( 'ref' => $one['live'] ),
				self::LINE => self::TRASH,
			);
		}
		ksort( $list );
		$groups = array();
		foreach ( self::GROUPS as $group ) {
			$groups[ $group ] = max( 0, (int) ( $said['groups'][ $group ] ?? 0 ) );
		}
		$quiet = is_array( $said[ self::QUIET ] ?? null ) ? array_fill_keys( array_filter( $said[ self::QUIET ], 'is_string' ), true ) : null;
		$going = array() === $put ? null : self::going( $in, $list );
		// The settings of the home page that stay with their page are none of the click.
		$front               = (array) ( $going['front'] ?? array() );
		$list                = array_diff_key( $list, $front );
		$groups['settings'] -= min( $groups['settings'], count( $front ) );
		$stay  = null === $quiet || null === $going ? (int) ( $said['stay'] ?? 0 ) + (int) ( $going['held'] ?? 0 ) : count( self::folded( self::without_struck( array_diff_key( (array) ( $put['names'] ?? array() ), $going['goes'], $going['brought'], $list, $quiet ) ) ) ) - (int) ( $put['wait'] ?? 0 );
		// How many texts a person translated go, by their language.
		$texts = array();
		foreach ( $list as $key => $one ) {
			$language = AB_MCP_Sync_Translations::language_of( $key );
			if ( '' !== $language && (int) ( $one['texts'] ?? 0 ) > 0 ) {
				$texts[ $language ] = (int) $one['texts'] + ( $texts[ $language ] ?? 0 );
			}
		}
		$names = static fn( $of ): array => array_values( array_filter( array_map( 'strval', array_filter( is_array( $of ) ? $of : array(), 'is_scalar' ) ), 'strlen' ) );
		return array(
			'list'   => $list,
			'groups' => $groups,
			'new'    => $names( $said['new'] ?? null ),
			'gone'   => $names( $said['gone'] ?? null ),
			'on'     => $names( $said['on'] ?? null ),
			'off'    => $names( $said['off'] ?? null ),
			'theme'  => $names( $said['theme'] ?? null ),
			// The plugins whose settings go, by their folders.
			'of'     => array_values( array_map( static fn( $key ): string => explode( '|', (string) $key, 2 )[1], array_filter( array_keys( $list ), static fn( $key ): bool => 0 === strpos( (string) $key, 'plugin_settings|' ) ) ) ),
			'texts'  => $texts,
			self::BOTH => max( 0, (int) ( $said[ self::BOTH ] ?? 0 ) - count( array_filter( array_column( $front, self::BOTH ) ) ) ),
			self::QUIET => (array) $quiet,
			self::KEEPS => $keeps,
			'stay'   => max( 0, $stay ),
			// A menu that goes itself with the click stays for no reason.
			'front'  => $front + self::own_menus( array_diff_key( (array) ( $said[ self::MENUS ] ?? array() ), self::laid( $list ) ), (array) ( $put['names'] ?? array() ) ) + self::own_settings( array_diff_key( (array) ( $said[ self::SETTINGS ] ?? array() ), $list ), (array) ( $put['names'] ?? array() ) ),
		);
	}

	/**
	 * The settings of a theme, and those of a plugin, the entrance names with a reason of their own
	 * (SETTINGS), by key, each with it as held, as the list reads it
	 * (AB_MCP_Transfer_View::stays_text()). Only a setting of a theme the report
	 * names, and only a reason the list has a sentence for.
	 *
	 * @param array                $said  What the entrance says: by key, lock and theme (the name of the theme, for VERSION).
	 * @param array<string,array> $names names of put.
	 * @return array<string,array{held:array{lock:string,facts:array}}>
	 */
	private static function own_settings( array $said, array $names ) {
		$out = array();
		foreach ( array_intersect_key( $said, $names ) as $key => $why ) {
			$lock  = is_array( $why ) ? $why['lock'] ?? null : null;
			$theme = is_array( $why ) && is_string( $why['theme'] ?? null ) ? $why['theme'] : '';
			if ( ( 'theme_mod' === $names[ $key ]['kind'] && in_array( $lock, array( AB_MCP_Transfer_Held::VERSION, AB_MCP_Transfer_Held::UNOFFERED ), true ) )
				|| ( 'plugin_settings' === $names[ $key ]['kind'] && in_array( $lock, array( AB_MCP_Sync_Plugin_Settings::LOCK_VERSION, AB_MCP_Sync_Plugin_Settings::LOCK_OFF ), true ) ) ) {
				$out[ $key ] = array(
					'held' => array(
						'lock'  => $lock,
						'facts' => '' === $theme ? array() : array( 'theme' => $theme ),
					),
				);
			}
		}
		return $out;
	}

	/**
	 * The menus the entrance names with a reason of their own (MENUS), by key,
	 * each with it as held, as the list reads it
	 * (AB_MCP_Transfer_View::stays_text()): place only of one removed on the
	 * copy, name only of any other.
	 *
	 * @param array                $said  What the entrance says.
	 * @param array<string,array> $names names of put.
	 * @return array<string,array{held:array{lock:string,facts:array{by:string[]}}}> by: the menus that take its place with the click, by key; none where one waits.
	 */
	private static function own_menus( array $said, array $names ) {
		$out = array();
		foreach ( array_intersect_key( $said, $names ) as $key => $why ) {
			$one = $names[ $key ];
			$by  = is_array( $why ) ? $why : array();
			$why = is_array( $why ) ? 'place' : $why;
			if ( in_array( $one['why'] ?? '', array( 'removed', 'out' ), true ) ? 'place' === $why && in_array( $one['kind'], array( 'menu', 'menu_item' ), true ) : 'name' === $why && 'menu' === $one['kind'] ) {
				$out[ $key ] = array(
					'held' => array(
						'lock'  => 'menu:' . $why,
						'facts' => array( 'by' => $by ),
					),
				);
			}
		}
		return $out;
	}

	/**
	 * Of the list of a click what goes into the trash (TRASH), by key.
	 *
	 * @param array $list The list.
	 * @return array
	 */
	private static function laid( array $list ) {
		return array_filter( $list, static fn( $one ): bool => self::TRASH === ( $one[ self::LINE ] ?? null ) );
	}

	/**
	 * What a click brings of the report, over all its rounds: the one place
	 * that says it, which the question, the card and the list read. goes, each
	 * piece of goal and conflict of set that goes, by key: the report lets it
	 * go, no image it needs stays (stays of the entrance) and it is not held
	 * back (held_back()); or it waits only for new things that go themselves,
	 * pieces or what an entrance lists (a page under a new one: a later round
	 * brings it). brought, what goes live with one of those and is no piece (a
	 * new category, a pattern), by key. held, how many of goal and set do not
	 * go; stay, how many changes stay on the copy without an entrance, the held
	 * among them; hidden, how many of goes and brought no visitor sees then, as
	 * they are not published on the copy or go with such ones alone; unseen,
	 * the keys of those the live site does not show now either; more, how many
	 * go with Pro; waits, what does not go as the home page or the posts page
	 * here keeps its address, by key with why (AB_MCP_Put_Live_Address::waits());
	 * front, the settings of the list that stay with a page they name (front()
	 * there). Reads only.
	 *
	 * @param array $in   The entrance of the person, its report done.
	 * @param array $list The list of an entrance, by key.
	 * @return array{goes:array<string,true>,brought:array<string,true>,held:int,stay:int,hidden:int,unseen:array<string,true>,more:int,waits:array<string,array>,front:array}
	 */
	private static function going( array $in, array $list ) {
		// What goes into the trash brings nothing and lifts nothing.
		$laid  = self::laid( $list );
		$list  = array_diff_key( $list, $laid );
		$put   = (array) $in['unpaired']['put'];
		$names = (array) ( $put['names'] ?? array() );
		$all   = (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' );
		$waits = array();
		$front = array();
		do {
			// What waits for its address stays, with it the settings that name it, and with them the page whose place they give away.
			$held  = self::held_back( $in, $list ) + $waits;
			$stays = $held + (array) ( $put['stays'] ?? array() ) + array_filter( (array) ( $put['needs'] ?? array() ), static fn( array $images ): bool => array() !== array_intersect_key( $images, $held ) );
			$can   = array_diff_key( $all, $stays );
			$goes  = array_filter( $can, static fn( array $one ): bool => $one['goes'] );
			do {
				$then  = array_filter( array_diff_key( $can, $goes ), static fn( array $one ): bool => array() !== ( $one['after'] ?? array() ) && array() === array_diff_key( array_flip( $one['after'] ), $goes, $list ) );
				$goes += $then;
			} while ( array() !== $then );
			$more   = AB_MCP_Put_Live_Address::waits( $in, $list, $laid, $goes );
			$waits += $more;
			$with   = AB_MCP_Put_Live_Address::front( $in, $list, array_diff_key( $goes, $more ), $waits );
			$front += $with;
			$list   = array_diff_key( $list, $with );
		} while ( array() !== $more || array() !== $with );
		$drafts  = (array) ( $put['hidden'] ?? array() );
		$brought = array();
		foreach ( $goes as $key => $one ) {
			foreach ( $one['with'] ?? array() as $with ) {
				if ( isset( $names[ $with ] ) && 'row' !== $names[ $with ]['why'] && ! isset( $all[ $with ] ) && ! isset( $list[ $with ] ) ) {
					// Seen as soon as one of what brings it is.
					$brought[ $with ] = ( $brought[ $with ] ?? false ) || ! isset( $drafts[ $key ] );
				}
			}
		}
		$quiet = array_filter( $brought, static fn( bool $seen ): bool => ! $seen );
		$true  = static fn( array $of ): array => array_fill_keys( array_keys( $of ), true );
		return array(
			'goes'    => $true( $goes ),
			'brought' => $true( $brought ),
			'held'    => count( $all ) - count( $goes ),
			'stay'    => (int) ( $put['stay'] ?? 0 ) - count( $names ) + count( self::folded( $names ) ) - count( $brought ) + count( $all ) - count( $goes ),
			'hidden'  => count( array_intersect_key( $goes, $drafts ) ) + count( $quiet ),
			'unseen'  => (array) ( $put['unseen'] ?? array() ) + $true( $quiet ),
			'more'    => count( array_keys( array_column( self::folded( array_diff_key( $names, $brought ) ), 'why' ), 'pro', true ) ),
			'waits'   => $waits,
			'front'   => $front,
		);
	}

	/**
	 * What a click writes on this site: the pieces that go (going()), and what
	 * AlphaBridge Pro takes of the copy, as the report says it (pro of
	 * AB_MCP_Transfer::why_stays()). Asked before the entrance lists anything.
	 *
	 * @param array $in The entrance of the person, its report done.
	 * @return array[] Each kind, subtype, ref (its number on the copy) and live (here, 0 for a new one).
	 */
	public static function writes( array $in ) {
		$put = (array) $in['unpaired']['put'];
		$pro = array_filter( (array) $put['names'], static fn( array $one ): bool => 'pro' === $one['why'] );
		$out = array();
		foreach ( array_intersect_key( (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' ), self::going( $in, $pro )['goes'] ) + $pro as $key => $one ) {
			$out[] = array(
				'kind'    => (string) $one['kind'],
				'subtype' => (string) ( $one['subtype'] ?? '' ),
				'ref'     => (string) ( $one['ref'] ?? explode( '|', (string) $key, 2 )[1] ?? '' ),
				'live'    => (int) $one['live'],
			);
		}
		return $out;
	}

	/**
	 * Of writes() what is here already, by the kind and number it has here, for
	 * what a menu item or term removed on the copy still holds here
	 * (AB_MCP_Sync_Out::each()).
	 *
	 * @param array[] $written writes().
	 * @return array<string,array<int,true>>
	 */
	public static function along( array $written ) {
		$of  = array( 'post' => 'post', 'attachment' => 'post', 'menu_item' => 'menu_item', 'term' => 'term' );
		$out = array();
		foreach ( $written as $one ) {
			if ( isset( $of[ $one['kind'] ] ) && (int) $one['live'] > 0 ) {
				$out[ $of[ $one['kind'] ] ][ (int) $one['live'] ] = true;
			}
		}
		return $out;
	}

	/**
	 * The pieces the entrance itself finds held back, though the report lets
	 * them go, by key: a file did not come along with the contents (bare()),
	 * or the plan of a conflict refuses it for a rule of its own that nothing
	 * else of the click lifts (AGAIN), or it is the home page here (homes()).
	 *
	 * @param array $in   The entrance of the person.
	 * @param array $list The list of an entrance, by key.
	 * @return array<string,true>
	 */
	private static function held_back( array $in, array $list ) {
		$out  = self::bare( $in ) + array_map( '__return_true', self::homes( $in, $list ) );
		$rows = (array) ( $in['unpaired']['put']['rows'] ?? array() );
		foreach ( (array) ( $in['unpaired']['rows'] ?? array() ) as $row ) {
			$lock = $row['decide']['refused']['why']['lock'] ?? null;
			if ( null !== $lock && ! in_array( $lock, self::AGAIN, true ) ) {
				$out[ (string) ( $rows[ (int) $row['n'] ]['key'] ?? '' ) ] = true;
			}
		}
		return $out;
	}

	/**
	 * The pages the copy unpublished that are the home page or the posts page of
	 * this site now, by key, each with why it stays published here
	 * (AB_MCP_Transfer_Held::text()): visitors would find nothing there. None
	 * whose place a setting of $list gives away: it goes with the same click,
	 * after that setting. The writer asks it again
	 * (AB_MCP_Sync_Post_Writer::precheck()). Reads only.
	 *
	 * @param array      $in    The entrance of the person, its report done.
	 * @param array|null $list  The list of an entrance, by key; null to ask it.
	 * @param bool       $turns Whether the pages the settings name count too while this site shows the latest posts (goes()).
	 * @return array<string,array{lock:string,facts:array}>
	 */
	public static function homes( array $in, $list = null, $turns = false ) {
		$put    = (array) ( $in['unpaired']['put'] ?? array() );
		$hidden = array_diff_key( (array) ( $put['hidden'] ?? array() ), (array) ( $put['unseen'] ?? array() ) );
		$places = array() === $hidden ? array() : (array) AB_MCP_Sync_Out::places( ! $turns );
		$out    = array();
		foreach ( array() === $places ? array() : array_intersect_key( (array) $put['goal'] + array_column( (array) $put['set'], null, 'key' ), $hidden ) as $key => $one ) {
			$at = $places[ (int) $one['live'] ] ?? null;
			if ( null === $at ) {
				continue;
			}
			$list = $list ?? ( self::listed( $in )['list'] ?? array() );
			if ( ! isset( $list[ 'option|' . AB_MCP_Sync_Out::PLACES[ $at ] ] ) && ! isset( $list['option|show_on_front'] ) ) {
				$out[ $key ] = array(
					'lock'  => AB_MCP_Transfer_Held::HOME,
					'facts' => array(
						'home' => $at,
						'id'   => (string) (int) $one['live'],
					),
				);
			}
		}
		return $out;
	}

	/**
	 * The pieces of the entrance, and the conflicts among its rows, whose plan
	 * finds a file that did not come along, or nothing to take over, by key: no
	 * other click brings them either. The one place that says so, for the
	 * question, the card and the list (AB_MCP_Transfer::left_rows()).
	 *
	 * @param array $in The entrance of the person.
	 * @return array<string,true>
	 */
	public static function bare( array $in ) {
		$of   = array();
		$rows = (array) ( $in['unpaired']['put']['rows'] ?? array() );
		foreach ( (array) ( $in['pieces'] ?? array() ) as $one ) {
			$of[ self::key( (string) $one['kind'], (string) $one['ref'] ) ] = $one['refused']['code'] ?? '';
		}
		foreach ( (array) ( $in['unpaired']['rows'] ?? array() ) as $row ) {
			$of[ (string) ( $rows[ (int) $row['n'] ]['key'] ?? '' ) ] = $row['decide']['refused']['code'] ?? '';
		}
		return array_map( '__return_true', array_intersect( $of, array( 'ab_mcp_sync_media_missing', 'ab_mcp_sync_push_nothing', 'ab_mcp_sync_push_piece' ) ) );
	}

	/**
	 * The two lines of the question, by what the click makes or replaces on
	 * the live site: new, each piece that goes (going()) and is not there yet,
	 * and each new thing that goes with one, once; both, each conflict it
	 * replaces there. What an entrance lists counts where its entry says its
	 * line (LINE). Pages and posts first, then what goes with them.
	 *
	 * @param array $put   put of AB_MCP_Transfer::unpaired().
	 * @param array $going going() of it.
	 * @param array $list  The list of an entrance, by key.
	 * @return array{new:array<string,array>,both:array<string,array>} By key: what it is, for AB_MCP_Transfer_View::change_word().
	 */
	private static function lines( array $put, array $going, array $list ) {
		$names = (array) ( $put['names'] ?? array() );
		$both  = array_column( (array) $put['set'], null, 'key' );
		$out   = array(
			'new'  => array_filter( array_diff_key( array_intersect_key( (array) $put['goal'], $going['goes'] ), $both ), static fn( array $one ): bool => 0 === (int) $one['live'] ),
			'both' => array_intersect_key( $both, $going['goes'] ),
			'back' => array_intersect_key( (array) $put['goal'], $going['goes'] ),
		);
		$back  = array_filter( $names, static fn( array $one ): bool => ! empty( $one['back'] ) );
		$out   = array_map( static fn( array $all ): array => array_replace( $all, array_intersect_key( $names, $all ) ), $out );
		foreach ( array_keys( $going['brought'] ) as $key ) {
			$out['new']  += '0' === $names[ $key ]['live'] ? array( $key => $names[ $key ] ) : array();
			$out['back'] += array( $key => $names[ $key ] );
		}
		foreach ( $list as $key => $one ) {
			$line = $one[ self::LINE ] ?? null;
			if ( is_string( $line ) && isset( $out[ $line ] ) ) {
				$out[ $line ][ $key ] = ( is_string( $one['name'] ?? null ) && '' !== $one['name'] ? array( 'name' => $one['name'] ) : array() ) + ( $names[ $key ] ?? array(
					'kind'    => 'environment' === ( $one['kind'] ?? null ) ? (string) ( $one['subtype'] ?? '' ) : (string) ( $one['kind'] ?? '' ),
					'subtype' => (string) ( $one['subtype'] ?? '' ),
					'live'    => (string) ( $one['live']['ref'] ?? '0' ),
					'ref'     => (string) ( explode( '|', $key, 2 )[1] ?? '' ),
					'name'    => '',
				) );
			}
			$out['back'] += array( $key => $names[ $key ] ?? array() );
		}
		// What was deleted here and comes back is named as that alone.
		$out['new']  = array_diff_key( $out['new'], $back );
		$out['back'] = array_intersect_key( $out['back'], $back );
		if ( array() === $out['back'] ) {
			unset( $out['back'] );
		}
		return array_map( static fn( array $all ): array => array_filter( $all, static fn( array $one ): bool => 'post' === $one['kind'] ) + $all, $out );
	}

	/**
	 * The question over the entrance: report_id, count (counted()), set with
	 * the fingerprint of the version on the live site of each now, goal with
	 * what it binds of each (bound()), stay (remains()) and more (Pz), pro (with an
	 * entrance that lists something: listed() and where its rounds stand,
	 * none yet), lines (lines(), of each how many and the first words), asks
	 * (how many it says go live, of the pieces and with them) and goes (which
	 * pieces: no other goes with this click, unnamed()), and the print over
	 * report_id, n, m, set, the newest run of the site, each thing of the
	 * lines (key, kind, line) and goes, with pro its list as well, and trash
	 * (trash_said()): each page and post removed on the copy with its line and
	 * why it stays; forms, where the messages of each form that goes go
	 * (AB_MCP_Sync_Forms::mails()); off, the names of the plugins that are off
	 * on the copy and run on here; words, true where text goes and its
	 * translations stay (AB_MCP_Sync_Languages::translates_pages()), and SOME
	 * where the copy sends what a person translated, but not all it has; apart,
	 * of each language how many translations stay as this site has another one,
	 * with the keys of the first; binds, the
	 * same and everything it says without the report (binds()). Null without a done report.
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
			'read'      => array( (string) $in['report']['report_id'], 0, 0 ),
			'count'     => $count,
			'set'       => $set,
			'goal'      => $goal,
		);
		$listed       = self::listed( $in );
		$list         = null === $listed ? array() : $listed['list'];
		$going        = self::going( $in, $list );
		// What it says goes live of the pieces and with them, its own number: n is the limit of the rounds. hidden, how many of
		// those are not published on the copy and go live as they are there, unseen by the visitors (B8 after Codex).
		$out['asks']   = count( $going['goes'] ) + count( $going['brought'] );
		$out['goes']   = $going['goes'];
		$out['hidden'] = $going['hidden'];
		$out['unseen'] = $going['unseen'];
		foreach ( self::laid( $list ) as $key => $one ) {
			$out['unseen'] += 'post' !== $one['kind'] || 'publish' === ( AB_MCP_Sync_Rows::post( (int) $one['live']['ref'] )['post_status'] ?? null ) ? array() : array( $key => true );
		}
		// What the entrance lists that this site changed as well, beside the pieces (BOTH).
		$out['count']['m'] = count( array_intersect_key( array_column( (array) $put['set'], null, 'key' ), $going['goes'] ) ) + ( null === $listed ? 0 : $listed[ self::BOTH ] );
		foreach ( null === $listed ? array() : $listed['list'] as $key => $one ) {
			// Each thing of the list with what the question binds of it (N3 of «Pro-Klick», F4).
			$listed['list'][ $key ]['bound'] = self::pro_bound( (string) $key, $one, $in, $source );
			// The slug of a navigation, by which settle() finds the one WordPress makes here; its name there is its title.
			$listed['list'][ $key ] += array_filter( array( 'slug' => self::context( $in, false )['slugs'][ $key ] ?? '' ) );
		}
		// Where the messages of each form that goes go, alone or with what shows it.
		$forms = array();
		foreach ( $going['goes'] + $going['brought'] + $list as $key => $one ) {
			$one = (array) ( $put['names'][ $key ] ?? $one );
			if ( isset( AB_MCP_Sync_Forms::TYPES[ $one['subtype'] ?? '' ] ) ) {
				$forms[ (string) ( explode( '|', (string) $key, 2 )[1] ?? '' ) ] = (int) ( is_array( $one['live'] ?? 0 ) ? $one['live']['ref'] ?? 0 : $one['live'] ?? 0 );
			}
		}
		$out['forms'] = AB_MCP_Sync_Forms::mails( (string) ( self::$context[ (string) key( self::$context ) ]['found']['index']['report_hash'] ?? '' ), $forms );
		// The plugins that ran on here though they are off on the copy, as the report says it, so that none turned off here since makes it another question (switched());
		// not one an entrance of an older version turns off, as its own line says.
		$off          = array_map( 'strval', array_keys( (array) ( $put['off'] ?? array() ) + (array) ( $put['turned'] ?? array() ) ) );
		$out['off']   = array_values( array_diff( AB_MCP_Transfer_View::plugin_names( $off ), (array) ( $listed['off'] ?? array() ) ) );
		// Text goes, and the translations of it do not. Only then, so that on every other website the question and its print stay as they were.
		$texts = array_filter( $going['goes'] + $going['brought'] + array_filter( $list, static fn( $one ): bool => self::TRASH !== ( $one[ self::LINE ] ?? null ) ), static fn( $key ): bool => in_array( explode( '|', (string) $key, 2 )[0], array( 'post', 'term', 'menu_item', 'widget_area' ), true ) || in_array( (string) $key, array( 'option|blogname', 'option|blogdescription' ), true ), ARRAY_FILTER_USE_KEY );
		$tells = $put['texts'] ?? null;
		if ( null === $tells ? array() !== $texts && AB_MCP_Sync_Languages::translates_pages() : $tells['held'] || $tells['lacks'] || ( $tells['machine'] && array() !== $texts ) ) {
			$out['words'] = null === $tells ? true : self::SOME;
		}
		foreach ( (array) ( $put['names'] ?? array() ) as $one ) {
			if ( 'texts' === ( $one['why'] ?? null ) ) {
				$out['apart'][ $one['ref'] ] = array_intersect_key( $one, array_flip( array( 'n', 'keys' ) ) );
			}
		}
		// What the click leaves on the copy, as the card and the list say it.
		$left         = (array) self::remains( $in, array(), $listed );
		$out['stay']  = (int) ( $left['stay'] ?? 0 );
		$out['more']  = null === $listed ? $going['more'] : 0;
		// What it makes and what it replaces there, by name: the words of the page are those of the question, and the print binds every one.
		$lines        = self::lines( $put, $going, $list );
		$out['lines'] = array_map( static fn( array $all ): array => array( 'n' => count( $all ), 'words' => AB_MCP_Transfer_View::first_words( $all ) ), $lines );
		if ( isset( $lines['back'] ) ) {
			// Each of them, for nothing deleted here comes back unnamed.
			$out['lines']['back']['words'] = AB_MCP_Transfer_View::all_words( $lines['back'] );
		}
		$keys         = array();
		foreach ( $lines as $line => $all ) {
			foreach ( $all as $key => $one ) {
				$keys[] = array( (string) $key, (string) $one['kind'], $line );
			}
		}
		sort( $keys );
		$out['trash'] = self::trash_said( $put, $list, (array) ( $listed[ self::KEEPS ] ?? array() ), (array) ( $listed['front'] ?? array() ) );
		$out['pro']   = null === $listed || array() === $listed['list'] ? null : array_diff_key( $listed, array( 'stay' => true, 'front' => true, self::QUIET => true, self::KEEPS => true ) ) + self::pro_blank();
		if ( isset( $out['pro']['list'][ AB_MCP_Put_Live_Theme::CHOICE ] ) ) {
			// What the switch will move, as the question finds it.
			$out['pro']['places'] = AB_MCP_Put_Live_Theme::places( self::theme_of( $in ) );
		}
		$latest       = AB_MCP_Transfer_All::latest();
		$whys         = array_map( static fn( array $one ): string => (string) ( $one['why'] ?? '' ), (array) ( $left['stays'] ?? array() ) );
		$out['binds'] = self::binds( $out, array( $keys, $whys, $latest, (string) ( AB_MCP_Sync_Anchor::active()['source_id'] ?? '' ) ) );
		$printed      = array( $out['report_id'], $count['n'], $out['count']['m'], array_map( static fn( array $one ): array => array( (int) $one['pair'], (string) $one['hash'] ), array_values( $set ) ), $latest, $keys, array_keys( $going['goes'] ) );
		$printed      = array() === $out['trash'] ? $printed : array_merge( $printed, array( $out['trash'] ) );
		$printed      = array() === $out['forms'] ? $printed : array_merge( $printed, array( $out['forms'] ) );
		$printed      = array() === $out['off'] ? $printed : array_merge( $printed, array( 'off' => $out['off'] ) );
		$printed      = empty( $out['words'] ) ? $printed : array_merge( $printed, array( 'words' => $out['words'] ) );
		$printed      = empty( $out['apart'] ) ? $printed : array_merge( $printed, array( 'apart' => $out['apart'] ) );
		$printed      = null === $out['pro'] ? $printed : array_merge( $printed, array( hash( 'sha256', (string) wp_json_encode( $out['pro']['list'] ) ) ) );
		$out['print'] = hash( 'sha256', (string) wp_json_encode( $printed ) );
		return $out;
	}

	/**
	 * What the question says of each page and post, menu item and term removed on
	 * the copy, by its key: its kind and type, its number here, and either its
	 * line (TRASH, it is in the list of the click and goes) or why it stays
	 * (AB_MCP_Sync_Out::each()); then each widget that goes, by widget|its id
	 * here, its type the area: its area is in the list, and goes as a whole.
	 * Empty without a click that does so (trashes()).
	 *
	 * @param array $put   put of AB_MCP_Transfer::unpaired().
	 * @param array $list  listed() list.
	 * @param array $keeps listed() keeps.
	 * @param array $front listed() front: a menu whose place another one takes stays for that before any other reason, as in the list (own_menus(), remains()).
	 * @return array<string,array{kind:string,subtype:string,live:string,line:string,why:string}>
	 */
	private static function trash_said( array $put, array $list, array $keeps, array $front ) {
		$out   = array();
		$place = array_filter( $front, static fn( $one ): bool => 'menu:place' === ( $one['held']['lock'] ?? null ) );
		// Taken with this click: what still shows it there comes first.
		$place = array_filter( $place, static fn( $one, $key ): bool => array() === $one['held']['facts']['by'] || 'menu_used' !== ( $put['names'][ $key ]['out'] ?? null ), ARRAY_FILTER_USE_BOTH );
		foreach ( array_intersect_key( $put['names'] ?? array(), (array) ( $put['trash'] ?? array() ) ) as $key => $one ) {
			$goes        = self::TRASH === ( $list[ $key ][ self::LINE ] ?? null );
			$out[ $key ] = array(
				'kind'    => $one['kind'],
				'subtype' => $one['subtype'],
				'live'    => $one['live'],
				'line'    => $goes ? self::TRASH : '',
				'why'     => $goes ? '' : ( isset( $place[ $key ] ) && 'menu' === $one['kind'] ? ( array() === $place[ $key ]['held']['facts']['by'] ? 'menu_place' : 'menu_next' ) : ( $keeps[ $key ] ?? $one['out'] ?? $put['trash'][ $key ] ) ),
			);
		}
		foreach ( self::trashes() ? array_intersect_key( (array) ( $put['widgets'] ?? array() ), $list ) : array() as $key => $ids ) {
			foreach ( $ids as $id ) {
				$out[ 'widget|' . $id ] = array(
					'kind'    => 'widget',
					'subtype' => $put['names'][ $key ]['live'],
					'live'    => $id,
					'line'    => self::TRASH,
					'why'     => '',
				);
			}
		}
		return $out;
	}

	/**
	 * What a question says and binds, whatever report says it: all question()
	 * gives but the number of the report, so whatever is added there is bound
	 * here too, and $more, which only its print holds. Two reports with
	 * the same give the same question, over the same versions on both sites;
	 * whatever is not proven the same is another question.
	 *
	 * @param array $question question() so far.
	 * @param array $more     Each thing of its lines, what stays with its reason, the newest run of the site, the source of the copy.
	 * @return string
	 */
	private static function binds( array $question, array $more ) {
		unset( $question['report_id'], $question['read'] );
		return hash( 'sha256', serialize( array( $question, $more ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- only hashed, never read back; JSON would refuse what is not UTF-8.
	}

	/**
	 * Where the rounds of a click with an entrance stand before «Yes» (pro
	 * of the entry beside listed()).
	 *
	 * @return array
	 */
	private static function pro_blank() {
		return array(
			'part'   => '',
			'round'  => 0,
			'from'   => 0,
			'fetch'  => false,
			'chain'  => '',
			'fresh'  => false,
			'begins' => 0,
			'report' => '',
			'runs'   => array(),
			'took'   => array(),
			'seen'   => array(),
			'held'   => array(),
			'left'   => array(),
			'fell'   => array(),
			'files'  => array(),
			'places' => null,
			'moved'  => null,
		);
	}

	/**
	 * The theme that runs on the copy, by the report of an entrance; '' for
	 * none that reads.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return string
	 */
	private static function theme_of( $in ) {
		return (string) ( self::theme_there( $in )['stylesheet'] ?? '' );
	}

	/**
	 * The theme that runs on the copy with its parent (stylesheet, template), by
	 * the report of an entrance; empty for none that reads.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array
	 */
	private static function theme_there( $in ) {
		$context = self::context( $in, true );
		return array_intersect_key( (array) ( $context['env']['s']['theme_choice']['theme_choice'] ?? array() ), array( 'stylesheet' => '', 'template' => '' ) );
	}

	/**
	 * Whether a click came to its end and the theme switch of its list did not
	 * happen. One that stopped goes on with everything.
	 *
	 * @param array $e The entry of the click.
	 * @return bool
	 */
	private static function unswitched( array $e ) {
		return is_array( $e['pro'] ) && empty( $e['stop'] ) && isset( $e['pro']['list'][ AB_MCP_Put_Live_Theme::CHOICE ] ) && ! isset( $e['pro']['took'][ AB_MCP_Put_Live_Theme::CHOICE ] );
	}

	/**
	 * The fingerprint of the version of an object of set, or of the list of
	 * an entrance, on the live site now: the hash its writer reads (as Take
	 * all back compares it, AB_MCP_Transfer_All::as_written()), of the
	 * object its ref names as the writer takes it (AB_MCP_Sync_Engine::
	 * live_of(): an id, or a name for a setting, a widget area or the CSS;
	 * F4 of «Pro-Klick»); '' where none reads.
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
		$ref    = null === $writer ? null : AB_MCP_Sync_Engine::live_of( $writer, $one['live'] ?? 0 );
		$hash   = ! AB_MCP_Sync_Engine::is_ref( $ref ) || ! is_array( $source ) || array() === $source || ! method_exists( $writer, 'live_hash' ) ? null : $writer::live_hash( $ref, $source );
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
		$put      = is_array( $in ) && ! empty( $in['report']['done'] ) ? ( $in['unpaired']['put'] ?? null ) : null;
		$context  = is_array( $put ) ? self::context( $in, false ) : null;
		$versions = is_array( $context ) ? $context['versions'] : null;
		if ( ! is_array( $versions ) ) {
			return null;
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
	 * What the report of an entrance holds to bind a thing by (parts(),
	 * pro_bound()), read once a request for each report: versions, the hash
	 * of each line of the staging site by key, as the report compared it;
	 * widgets, the ids of the widgets of each widget area there; menus, the
	 * terms each widget area and menu item there names, by the key a menu
	 * would have; pages, the page each setting of the home page names there;
	 * with $env also env, the lines of the environment of both sites the
	 * report compared (s, the staging site; l, this site), by kind and ref
	 * (null where they do not read). Null where the report or its lines do
	 * not read. Reads only.
	 *
	 * @param array|null $in  The entrance of the person.
	 * @param bool       $env Whether the lines of the environment are read too.
	 * @return array{versions:array<string,string>,widgets:array<string,string[]>,menus:array<string,string[]>,pages:array<string,string>,slugs:array<string,string>,env:array|null}|null
	 */
	private static function context( $in, $env ) {
		$active = AB_MCP_Sync_Anchor::active();
		if ( ! is_array( $in ) || empty( $in['report']['done'] ) || ! is_array( $active ) ) {
			return null;
		}
		$id = (string) $in['report']['report_id'] . '|' . (string) $active['source_id'];
		if ( ! isset( self::$context[ $id ] ) ) {
			$found = AB_MCP_Sync_Report::find( (string) $in['report']['report_id'], (string) $active['source_id'] );
			$lines = is_array( $found ) ? AB_MCP_Sync_Report::packages( (array) $found['head']['packages'], array( 'AB_MCP_Sync_Report', 'light' ) ) : null;
			if ( ! is_array( $lines ) ) {
				return null;
			}
			$versions = array();
			$widgets  = array();
			$menus    = array();
			$pages    = array();
			$slugs    = array();
			foreach ( (array) $lines['lines'] as $line ) {
				if ( is_array( $line ) && isset( $line['kind'], $line['ref'], $line['hash'] ) ) {
					$ref              = AB_MCP_Sync_Post_Writer::bytes( $line['ref'] );
					$key              = self::key( (string) $line['kind'], $ref );
					$versions[ $key ] = (string) $line['hash'];
					if ( 'option' === $line['kind'] && in_array( $ref, AB_MCP_Sync_Out::PLACES, true ) && 'post' === ( $line['refs'][0]['space'] ?? null ) ) {
						$pages[ $key ] = self::key( 'post', (string) $line['refs'][0]['id'] );
					}
					if ( 'post' === $line['kind'] && 'wp_navigation' === ( $line['identity']['post_type'] ?? null ) ) {
						$slugs[ $key ] = AB_MCP_Sync_Post_Writer::bytes( $line['identity']['post_name'] ?? '' );
					}
					if ( 'widget_area' === $line['kind'] && is_array( $line['instances'] ?? null ) ) {
						$widgets[ $ref ] = array_map( 'strval', array_values( $line['instances'] ) );
					}
					foreach ( in_array( $line['kind'], array( 'widget_area', 'menu_item' ), true ) ? (array) ( $line['refs'] ?? array() ) : array() as $to ) {
						if ( 'term' === ( $to['space'] ?? null ) ) {
							$menus[ $key ][] = self::key( 'menu', (string) $to['id'] );
						}
					}
				}
			}
			// One report at a time: the context of an older one goes.
			self::$context = array(
				$id => array(
					'versions' => $versions,
					'widgets'  => $widgets,
					'menus'    => $menus,
					'pages'    => $pages,
					'slugs'    => $slugs,
					'env'      => false,
					'takes'    => null,
					'found'    => $found,
				),
			);
		}
		if ( $env && false === self::$context[ $id ]['env'] ) {
			$found = self::$context[ $id ]['found'];
			$by    = null;
			// A report without the environment (a copy of an older version,
			// or one that gave none) binds no unit: none read, never one gone
			// from both sites (B2 of Prüfstelle 2).
			$none = array() === (array) ( $found['head']['environment'] ?? array() );
			$s    = $none ? null : AB_MCP_Sync_Report::environment( (array) $found['head']['environment'] );
			$l    = $none || is_wp_error( $s ) ? $s : AB_MCP_Sync_Report::live_environment( $found, microtime( true ) );
			if ( is_array( $l ) && is_array( $l['lines'] ) ) {
				$by = array(
					's' => array(),
					'l' => array(),
				);
				foreach ( array( 's' => $s['lines'], 'l' => $l['lines'] ) as $side => $all ) {
					foreach ( (array) $all as $line ) {
						if ( is_array( $line ) && isset( $line['env'], $line['ref'] ) && is_string( $line['env'] ) ) {
							$by[ $side ][ $line['env'] ][ (string) $line['ref'] ] = $line;
						}
					}
				}
			}
			self::$context[ $id ]['env'] = $by;
		}
		return array(
			'versions' => self::$context[ $id ]['versions'],
			'widgets'  => self::$context[ $id ]['widgets'],
			'menus'    => self::$context[ $id ]['menus'],
			'pages'    => self::$context[ $id ]['pages'],
			'slugs'    => self::$context[ $id ]['slugs'],
			'env'      => false === self::$context[ $id ]['env'] ? null : self::$context[ $id ]['env'],
		);
	}

	/**
	 * The pages the settings of the home page name on the copy, by the key of
	 * the setting; none for one that names none. Reads only.
	 *
	 * @param array $in The entrance of the person, its report done.
	 * @return array<string,string>
	 */
	public static function pages_named( array $in ) {
		return self::context( $in, false )['pages'] ?? array();
	}

	/**
	 * The name of a menu of the copy and the positions it takes (at), by the
	 * contents fetched for the report of an entrance, read once a request; ''
	 * and array( '' ) where they hold no menu of this ref. Reads only.
	 *
	 * @param array|null $in  The entrance of the person.
	 * @param string     $ref The menu on staging.
	 * @return array{name:string,at:string[]}
	 */
	private static function menu_line( $in, $ref ) {
		$context = self::context( $in, false );
		$id      = null === $context ? '' : (string) key( self::$context );
		if ( '' !== $id && null === self::$context[ $id ]['takes'] ) {
			$takes = array();
			$ids   = AB_MCP_Sync_Import::own_for( (string) ( self::$context[ $id ]['found']['index']['report_hash'] ?? '' ) );
			foreach ( is_array( $ids ) ? $ids : array() as $package ) {
				$taken = 'objects' === AB_MCP_Sync_Import::purpose_of( $package ) ? AB_MCP_Sync_Import::taken( $package, 'objects' ) : null;
				foreach ( is_array( $taken ) ? (array) $taken['lines'] : array() as $line ) {
					if ( is_array( $line ) && 'menu' === ( $line['kind'] ?? null ) && is_array( $line['form']['locations']['~set'] ?? null ) ) {
						$takes[ AB_MCP_Sync_Post_Writer::bytes( $line['ref'] ) ] = array(
							'name' => AB_MCP_Sync_Post_Writer::bytes( $line['content']['row']['name'] ?? '' ),
							'at'   => array_values( array_filter( $line['form']['locations']['~set'], 'is_string' ) ),
						);
					}
				}
			}
			self::$context[ $id ]['takes'] = $takes;
		}
		return self::$context[ $id ]['takes'][ (string) $ref ] ?? array(
			'name' => '',
			'at'   => array( '' ),
		);
	}

	/**
	 * What the question binds of a thing the entrance lists (N3 of
	 * «Pro-Klick», F4), as bound() binds a piece: for an object, its version
	 * on staging and that of what goes with it (its single.with) in the
	 * report, its object on this site (live_of(): an id or a name) and the
	 * fingerprint of its version there; for a unit of code (kind
	 * environment, or a kind of AB_MCP_Sync_Decision::UNIT_KINDS), each of
	 * its parts (AB_MCP_Sync_Pairs::PARTS: files, activation) by the hash
	 * part_hash() gives of the line of the copy (staging; also where the unit
	 * is not on this site, B3 of the probe K1: the part activation of a
	 * plugin the copy runs) and of this site (ref, its name, and live; '' and
	 * none where it is not here), '' for a part that does not read. Of a menu
	 * also places, the menu each position it takes has on this site (0 for
	 * none), since it takes them from that one; of a widget area also
	 * widgets, the ids of its widgets on the copy. Null where the report does
	 * not read. Reads only.
	 *
	 * @param string     $key    The key of the list.
	 * @param array      $one    The entry of the list (or of a newer report).
	 * @param array|null $in     The entrance of the report.
	 * @param array|null $source The source of this site, read once.
	 * @return array|null
	 */
	private static function pro_bound( $key, $one, $in, &$source ) {
		$one  = is_array( $one ) ? $one : array();
		$cut  = strpos( (string) $key, '|' );
		$kind = (string) ( $one['kind'] ?? ( false === $cut ? '' : substr( (string) $key, 0, $cut ) ) );
		$unit = self::pro_unit( $key, $one );
		$ref  = false === $cut ? '' : substr( (string) $key, $cut + 1 );
		$context = self::context( $in, '' !== $unit );
		if ( null === $context ) {
			return null;
		}
		if ( '' !== $unit ) {
			if ( null === $context['env'] ) {
				return null;
			}
			$ref   = (string) ( $one['ref'] ?? $ref );
			$s     = $context['env']['s'][ $unit ][ $ref ] ?? null;
			$l     = $context['env']['l'][ $unit ][ $ref ] ?? null;
			$parts = static function ( $line ) use ( $unit ): array {
				$out = array();
				foreach ( null === $line ? array() : ( AB_MCP_Sync_Pairs::PARTS[ $unit ] ?? array() ) as $part ) {
					$hash         = AB_MCP_Sync_Decision::part_hash( $unit, $part, $line );
					$out[ $part ] = is_string( $hash ) ? $hash : '';
				}
				return $out;
			};
			return array(
				'staging' => $parts( $s ),
				'with'    => array(),
				'ref'     => null === $l ? '' : $ref,
				'live'    => $parts( $l ),
			);
		}
		$ref  = (string) ( $one['staging']['ref'] ?? $ref );
		$with = array();
		foreach ( (array) ( $one['single']['with'] ?? array() ) as $other ) {
			if ( is_array( $other ) && isset( $other['kind'], $other['ref'] ) ) {
				$at          = self::key( (string) $other['kind'], (string) $other['ref'] );
				$with[ $at ] = (string) ( $context['versions'][ $at ] ?? '' );
			}
		}
		ksort( $with );
		$bound = self::bound(
			array(
				'kind'    => $kind,
				'subtype' => (string) ( $one['subtype'] ?? '' ),
				'live'    => $one['live']['ref'] ?? 0,
				'staging' => (string) ( $context['versions'][ self::key( $kind, $ref ) ] ?? '' ),
				'with'    => $with,
			),
			$source
		);
		if ( 'widget_area' === $kind ) {
			return $bound + array( 'widgets' => $context['widgets'][ $ref ] ?? array() );
		}
		// A menu takes its positions from whatever menu has them here.
		return 'menu' === $kind ? $bound + array( 'places' => AB_MCP_Put_Live_Theme::held( self::menu_line( $in, $ref )['at'] ) ) : $bound;
	}

	/**
	 * Whether an entry of the report of the fetching a step of the entrance
	 * goes over is still what the question of the click confirmed (N3 of
	 * «Pro-Klick», F4; E1): the entrance asks it in step() for each thing
	 * of its list before it writes it, and writes only where true. Its key
	 * (kind|ref on staging; for a unit of code, kind environment, subtype|ref)
	 * is in the list of the click whose step goes on, and the entry binds
	 * now (pro_bound()) as the question bound it: on the live site neither
	 * changed nor gone nor another (live_of(), also a name), on the copy the
	 * same version and the same of what goes with it, for code each part.
	 * For a unit of code on the live site, also its files there read now,
	 * whole, as the question bound them (AB_MCP_Sync_Env::unit_hash_now(),
	 * the hash a plan of the code binds): a change there after the fetching
	 * is not replaced either (B after Codex on 107682e2). A unit the live
	 * site lacked at the question that a run of this click made there since
	 * (the click took its key, runs() of the entrance; K5): on the copy as
	 * confirmed, on the live site with the files of the copy, now as well;
	 * its activation as the question confirmed it is bound.staging.activation
	 * (the one on the live site is what the step changes; A after Codex on
	 * 107682e2). The settings of a plugin the live site had none of then, only
	 * while they are what the plugin made there as a run of this click turned it
	 * on (first_on()). With a theme switch in the list, a widget area or menu only
	 * once the click found that nothing but the switch changed it
	 * (AB_MCP_Put_Live_Theme::settle()). False outside a step of the
	 * entrance, and where it does not read.
	 *
	 * @param array $entry The entry of the report (kind, subtype, staging ref, live ref, single.with; a unit: kind environment, subtype, ref).
	 * @return bool
	 */
	public static function confirmed( $entry ) {
		if ( ! is_array( $entry ) || ! is_array( self::$asked ) ) {
			return false;
		}
		$key    = self::pro_key( $entry );
		$was    = self::$asked[ $key ]['bound'] ?? null;
		$source = null;
		$now    = '' === $key || ! is_array( $was ) ? null : self::pro_bound( $key, $entry, self::$over ?? self::entrance(), $source );
		if ( ! is_array( $now ) ) {
			return false;
		}
		if ( ! AB_MCP_Put_Live_Theme::goes( self::$asked, $key ) ) {
			return false;
		}
		$now  = AB_MCP_Put_Live_Theme::given_up( $was, $now, self::$asked, self::$made, self::TRASH === ( self::$asked[ $key ][ self::LINE ] ?? null ) );
		$unit = self::pro_unit( $key, $entry );
		if ( '' !== $unit && '' === (string) ( $was['ref'] ?? '' ) && isset( self::$made[ $key ] ) ) {
			if ( '' === (string) $now['ref'] || $now['staging'] !== ( $was['staging'] ?? null ) || ( $now['live']['files'] ?? null ) !== ( $was['staging']['files'] ?? null ) ) {
				return false;
			}
			$files = $was['staging']['files'] ?? null;
		} else {
			if ( '' !== self::since( $was, '' === $unit ? self::first_on( $key, $was, $now, self::$runs ) : $now ) ) {
				return false;
			}
			$files = '' !== $unit && '' !== (string) ( $was['ref'] ?? '' ) ? ( $was['live']['files'] ?? null ) : null;
		}
		return null === $files || AB_MCP_Sync_Env::unit_hash_now( $unit, (string) $now['ref'] ) === (string) $files;
	}

	/**
	 * The kind of unit of code a thing of the list of an entrance is (kind
	 * environment with its subtype, or a kind of AB_MCP_Sync_Decision::
	 * UNIT_KINDS), '' for an object.
	 *
	 * @param string $key The key of the list.
	 * @param array  $one The entry of the list (or of the report).
	 * @return string
	 */
	private static function pro_unit( $key, array $one ) {
		$cut  = strpos( (string) $key, '|' );
		$kind = (string) ( $one['kind'] ?? ( false === $cut ? '' : substr( (string) $key, 0, $cut ) ) );
		return 'environment' === $kind ? (string) ( $one['subtype'] ?? '' ) : ( in_array( $kind, AB_MCP_Sync_Decision::UNIT_KINDS, true ) ? $kind : '' );
	}

	/**
	 * The key of an entry of the report in the list of an entrance:
	 * kind|ref on staging; a unit of code subtype|ref; '' for none.
	 *
	 * @param array $entry The entry.
	 * @return string
	 */
	private static function pro_key( array $entry ) {
		$kind = (string) ( $entry['kind'] ?? '' );
		$ref  = 'environment' === $kind ? ( $entry['ref'] ?? null ) : ( $entry['staging']['ref'] ?? null );
		if ( '' === $kind || ! is_scalar( $ref ) || '' === (string) $ref ) {
			return '';
		}
		return self::key( 'environment' === $kind ? (string) ( $entry['subtype'] ?? '' ) : $kind, (string) $ref );
	}

	/**
	 * What the question binds of a thing it counts (the steering 20.12.2026:
	 * «Die Rückfrage bindet je gezähltes Stück seine Fassung»): its version
	 * on staging and that of each object that goes with it (staging, with),
	 * its object on this site (ref, 0 for none) and the fingerprint of its
	 * version there (live, live_hash(); '' for none). since() compares
	 * part by part, so a click that binds more parts (the seam for Pz)
	 * needs no other compare. The object on this site as its writer takes
	 * it (AB_MCP_Sync_Engine::live_of()): an id, as for every piece, or a
	 * name (a setting, a widget area, the CSS; F4 of «Pro-Klick»); 0 for
	 * none.
	 *
	 * @param array      $one    A part of parts() (or kind, subtype, live, staging and with of pro_bound()).
	 * @param array|null $source The source of this site, read once.
	 * @return array
	 */
	private static function bound( array $one, &$source ) {
		// None here is none, also of a kind whose objects have names («0» would be one).
		$ref = 0 === ( $one['live'] ?? 0 ) ? 0 : AB_MCP_Sync_Engine::live_of( AB_MCP_Sync_Engine::writer( (string) ( $one['kind'] ?? '' ), (string) ( $one['subtype'] ?? '' ) ), $one['live'] );
		$ref = AB_MCP_Sync_Engine::is_ref( $ref ) ? $ref : 0;
		// Deleted here for good, by its own row, it is none here either: a click may make it anew.
		$ref = 0 !== $ref && 'post' === ( $one['kind'] ?? '' ) && AB_MCP_Sync_Out::DELETED === AB_MCP_Sync_Out::deleted( $ref ) ? 0 : $ref;
		return array(
			'staging' => (string) ( $one['staging'] ?? '' ),
			'with'    => array_map( 'strval', (array) ( $one['with'] ?? array() ) ),
			'ref'     => $ref,
			'live'    => 0 !== $ref ? self::live_hash( array( 'live' => $ref ) + $one, $source ) : '',
		);
	}

	/**
	 * Where a thing the question counted stands now ($now, bound()) against
	 * what the question bound of it ($was): '' as bound; live where a part
	 * of this site (LIVE) is another, or its version there does not read
	 * (it is not replaced); copy where only a part of the copy is another:
	 * its own version, or an object goes with it that is not the one bound
	 * (each of a list such as with must be bound as it is now; one that
	 * went live meanwhile goes with it no more). A part may be a list of
	 * hashes (the parts of a unit of code, pro_bound()): one of them that
	 * does not read on this site is not read there either. Such a list
	 * binds whole, both ways: a unit gone from the copy since (no parts) is
	 * another, never a smaller list of the same (B1 of Prüfstelle 2, B after
	 * Codex on 107682e2); only with may hold fewer.
	 *
	 * @param array $was What the question bound.
	 * @param array $now The same read now.
	 * @return string '', live or copy.
	 */
	private static function since( array $was, array $now ) {
		$live = $now['live'] ?? '';
		if ( AB_MCP_Sync_Engine::is_ref( $now['ref'] ?? 0 ) && ( is_array( $live ) ? in_array( '', $live, true ) : '' === (string) $live ) ) {
			return 'live';
		}
		$out = '';
		foreach ( $now as $part => $value ) {
			if ( is_array( $value ) ) {
				$held = 'with' === $part ? array() === array_diff_assoc( $value, (array) ( $was[ $part ] ?? array() ) ) : $value === ( $was[ $part ] ?? null );
			} else {
				$held = (string) $value === (string) ( $was[ $part ] ?? '' );
			}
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
	 * question bound it (since()), so that the click could still take it; not
	 * what the report holds back, the click left, the question did not name
	 * (unnamed()), an image holds up or a file that did not come along;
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
		// What this click does not bring here: an image not counted, changed on
		// the live site, or changed again on the copy.
		// A file that did not come along, and what names it, does not come with another click either.
		$bare  = self::bare( $in );
		$other = static fn( string $image ): bool => ! isset( $e['goal'][ $image ] ) || isset( $e['kept'][ $image ] ) || isset( $e['again'][ $image ] ) || isset( $bare[ $image ] );
		$put   = (array) $in['unpaired']['put'];
		foreach ( $parts as $key => $one ) {
			if ( empty( $one['goes'] ) || isset( $e['refused'][ $key ] ) || self::unnamed( $e, $key ) || isset( $bare[ $key ] ) || isset( $put['stays'][ $key ] ) || array() !== array_filter( array_keys( (array) ( $put['needs'][ $key ] ?? array() ) ), $other ) ) {
				// It cannot go from here, by a rule of its own or for an image it names: it did not go live, but nothing of it is open.
				continue;
			}
			if ( isset( $e['goal'][ $key ] ) && ! isset( $e['took'][ $key ] ) && ! isset( $e['pro']['took'][ $key ] ) && ! isset( $e['kept'][ $key ] ) && '' === self::since( (array) $e['goal'][ $key ], self::bound( $one, $source ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The entrance of the person with the confirmed key, as the click reads
	 * it: only what can go takes a place there, and nothing it left
	 * (refused).
	 *
	 * @param array $e The entry of the click; none where only the report is read.
	 * @return array|null
	 */
	private static function entrance( array $e = array() ) {
		$active = AB_MCP_Sync_Anchor::active();
		return is_array( $active ) ? AB_MCP_Transfer::entrance( (string) $active['source_id'], array( 'leaves' => (array) ( $e['refused'] ?? array() ) ) ) : null;
	}

	/**
	 * Whether the entrance found something over the report only now that its
	 * list needs and that takes much memory (its voluntary method prepare(),
	 * beside SEAM); it keeps it, so another request need not.
	 *
	 * @return bool
	 */
	private static function prepares() {
		$id = AB_MCP_Sync_Report::mine();
		return is_string( $id ) && null !== self::$entrance && method_exists( self::$entrance, 'prepare' ) && true === call_user_func( array( self::$entrance, 'prepare' ), $id );
	}

	/**
	 * A step of a fetching for the click: it brings the contents of what the
	 * click can take next (leaves()). None where it is done already and the
	 * request before left the rest to this one (AB_MCP_Sync_Resources::tight()).
	 *
	 * @param array       $e       The entry.
	 * @param bool        $begin   Whether the fetching begins.
	 * @param object|null $fetcher See step().
	 * @return mixed As AB_MCP_Sync_Pickup::begin() and go_on().
	 */
	private static function fetch( array $e, $begin, $fetcher ) {
		if ( ! $begin && self::fetched() ) {
			return '';
		}
		self::$fetching = $e;
		try {
			return $begin ? AB_MCP_Sync_Pickup::begin( true, $fetcher, self::namer() ) : AB_MCP_Sync_Pickup::go_on( $fetcher, self::namer() );
		} finally {
			self::$fetching = null;
		}
	}

	/**
	 * What the click of the person that fetches now leaves, by key: a piece
	 * whose run found a rule of its own (refused); null where none does. Also
	 * where the page goes on with that fetching by its own button. Reads only.
	 *
	 * @return array<string,array>|null
	 */
	public static function leaves() {
		$e = self::fetches();
		return null === $e ? null : (array) $e['refused'];
	}

	/**
	 * The click of the person that fetches now, also where the page goes on
	 * with that fetching by its own button; null where none does. Reads only.
	 *
	 * @return array|null
	 */
	private static function fetches() {
		if ( null !== self::$fetching ) {
			return self::$fetching;
		}
		foreach ( self::entries() as $one ) {
			if ( (int) get_current_user_id() === (int) $one['user'] ) {
				return in_array( $one['phase'], array( 'check', 'take' ), true ) && self::runs( $one ) ? $one : null;
			}
		}
		return null;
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
			'twice'     => false,
			'held'      => '',
			'report_id' => '',
			'count'     => array(
				'n' => 0,
				'm' => 0,
			),
			'set'       => array(),
			'goal'      => array(),
			'print'     => '',
			'read'      => array( '', 0, 0 ),
			'rounds'    => array(),
			'fetch'     => false,
			'took'      => array(),
			'seen'      => array(),
			'kept'      => array(),
			'again'     => array(),
			'refused'   => array(),
			'drafts'    => array(),
			'retried'   => 0,
			'unsure'    => false,
			'fatal'     => 0,
			'fatals'    => false,
			'hidden'    => 0,
			'unseen'    => array(),
			'done'      => 0,
			'open'      => array(),
			'named'     => array(),
			'stayed'    => array(),
			'still'     => array(),
			'behind'    => array(),
			'ended'     => 0,
			'past'      => '',
			'passes'    => null,
			'half'      => '',
			'back'      => '',
			'closes'    => 0,
			'orphans'   => array(),
			'redo'      => array(),
			'undo'      => null,
			'undone'    => 0,
			'stay'      => 0,
			'more'      => 0,
			'lines'     => array(),
			'trash'     => array(),
			'forms'     => array(),
			'off'       => array(),
			'asks'      => null,
			'goes'      => null,
			'binds'     => '',
			'late'      => '',
			'yes'       => '',
			// What the button under the sentence on translations changed, as long as its question stands (AB_MCP_Sync_Translations::release()).
			'chosen'    => array(),
			'pro'       => null,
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
	 * The refusal where this site did not keep the entries (save()), or the
	 * chains (AB_MCP_Transfer_All::unkept()): the step wrote nothing on it
	 * (A2 after Codex at the end of P).
	 *
	 * @return WP_Error
	 */
	public static function unkept() {
		// The line for the person, then the technical detail.
		return new WP_Error( 'ab_mcp_put_live_unkept', __( 'That did not work: your live site could not save its progress. Wait a minute, then reload this page.', 'alphabridge-mcp' ) . ' ' . __( 'Technical detail: the database of this site refused a write to its options table.', 'alphabridge-mcp' ) );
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
	 * or with a run of its entrance whose backup is kept (pro_kept(): its
	 * runs can go back); the others go.
	 *
	 * @param array[] $entries The entries, the newest first.
	 * @return array[]
	 */
	private static function kept( array $entries ) {
		$out = array();
		foreach ( $entries as $one ) {
			if ( self::runs( $one ) || array() !== AB_MCP_Transfer_All::put_chains( (string) $one['id'] ) || self::pro_kept( $one ) ) {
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
			return self::undo_said( $e )['open'];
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
	 * live» (E): of what is still only on the copy (remains()) either n, its
	 * number alone (sentence 2 or 3; null where no report says it), or rest,
	 * with the names and the way to why: where a click brings none of it, and
	 * where one came to its end over this report; n is 0 then; listed,
	 * whether an entrance lists something of that report; stays, what
	 * a click leaves there, by key with why (the list under «Takeover»); other,
	 * whether a click of another person goes on (sentence 19); marks,
	 * whether the click of the person goes on and does not rest (its form
	 * carries the mark, no other form does); click, the newest click of the
	 * person where it stands, else null; line, that click where it put
	 * something live, else the newest click of the site that did, with
	 * mine; back, beside a line of a click that wrote nothing or is taken back
	 * whole, the click before it whose Undo holds (undo_at()), null for none.
	 * That one carries back also where it is line, as the newest has none; the
	 * Undo of the newest is not offered beside it. past, of the clicks taken
	 * back between these two the last, so that its line says so before the next
	 * «Undo» is offered; null for none. Reads only.
	 *
	 * @param array|null $in The entrance of the person.
	 * @return array{n:int|null,rest:array|null,listed:bool,stays:array[],other:bool,marks:bool,click:array|null,line:array|null,past:array|null,back:array|null}
	 */
	public static function shown( $in = null ) {
		require_once __DIR__ . '/sync/class-sync-pickup.php';
		$all   = self::entries();
		$is    = AB_MCP_Staging_Gate::as_person( static fn() => self::remains( $in, $all ) );
		$is    = is_array( $is ) ? $is : null;
		$named = null !== $is && $is['n'] > 0 && ( 0 === $is['goes'] || $is['ended'] );
		$out   = array(
			'n'      => null === $is ? null : ( $named ? 0 : $is['n'] ),
			'rest'   => $named ? $is : null,
			'listed' => null !== $is && $is['listed'],
			'stays'  => null === $is ? array() : $is['stays'],
			'other'  => false,
			'marks'  => false,
			'click'  => null,
			'line'   => null,
			'past'   => null,
			'back'   => null,
		);
		$me    = (int) get_current_user_id();
		// One the server ended a request in goes on by no request: without a connection only its line says so, at once (put_undo_html()).
		$alone = '' !== self::alone();
		$lined = static fn( array $one ): bool => in_array( $one['phase'], array( 'done', 'undone' ), true ) || ( 'take' === $one['phase'] && ( ! self::runs( $one ) || ( $alone && null !== self::broke( $one ) ) ) );
		$mine  = null;
		$undo  = self::undo_at( $all, $me );
		$begun = 0;
		foreach ( $all as $i => $one ) {
			$out['other'] = $out['other'] || ( $me !== (int) $one['user'] && self::runs( $one ) );
			if ( null !== $out['click'] && null !== $undo && $i < $undo && $me === (int) $one['user'] && (int) $one['undone'] > $begun ) {
				$out['past'] = self::status( $one ) + array(
					'mine' => true,
					'back' => true,
				);
			}
			if ( null === $out['click'] && $me === (int) $one['user'] ) {
				$begun        = (int) $one['begun'];
				$out['click'] = self::status( $one, $in );
				if ( null !== $is && null !== $out['click']['switch'] ) {
					// As the list right below counts them: one turned off here since is none.
					$out['click']['stay'] = $is['stay'];
				}
				$out['marks'] = self::runs( $one ) && in_array( $one['phase'], array( 'check', 'take', 'undone' ), true );
				$undo         = $undo === $i ? null : $undo;
				if ( null !== $undo && is_array( $out['click']['undo'] ) ) {
					// It wrote nothing, or is taken back: the Undo is that of the click before it.
					$out['click']['undo']['can'] = false;
				}
				$mine = $lined( $one ) ? $out['click'] + array( 'mine' => true ) : null;
			}
			if ( null === $out['line'] && $lined( $one ) ) {
				$out['line'] = self::status( $one ) + array( 'mine' => $me === (int) $one['user'] );
			}
		}
		if ( null === $mine ) {
			// The newest has no line of its own: that of the one taken back last first.
			list( $mine, $out['past'] ) = array( $out['past'], null );
		}
		// A later click of another person does not take the line of the
		// newest click of the person, nor its Undo (B2 after Codex).
		$out['line'] = $mine ?? $out['line'];
		if ( null !== $undo ) {
			$back = self::status( $all[ $undo ] ) + array(
				'mine' => true,
				'back' => true,
			);
			if ( null === $mine ) {
				$out['line'] = $back;
			} else {
				// Beside the line of the newest click only when it went live and
				// its Undo: what waits now, the newest says.
				$out['back'] = array(
					'stop'   => false,
					'named'  => array(),
					'stayed' => array(),
					'still'  => array(),
				) + $back;
			}
		}
		return $out;
	}

	/**
	 * Where a click stands, for the card. broke, where the server ended a
	 * request of it in the middle of a change (broke()): print, half, and
	 * what, that change as AB_MCP_Transfer_View::change_word() names it (null
	 * where the step is of none); such a click stands still, whether it noted
	 * that already or not. way, whether it ended one of its «Undo» so
	 * (broke_back()).
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person.
	 * @return array
	 */
	private static function status( array $e, $in = null ) {
		$broke = self::broke( $e );
		if ( null !== $broke ) {
			$e['stop'] = true;
		}
		$stopped = ! empty( $e['stop'] ) || ( 'take' === $e['phase'] && self::rests( $e ) );
		$done    = 'done' === $e['phase'] ? (int) $e['done'] : self::went( $e );
		$taken   = self::goal_shown( $e );
		$fetch   = 'check' === $e['phase'] || ! empty( $e['fetch'] );
		return array(
			'id'     => (string) $e['id'],
			'phase'  => (string) $e['phase'],
			'rests'  => self::rests( $e ),
			'stop'   => $stopped,
			// That the copy is not connected, only while it is so: with it connected again nothing holds the click.
			'held'   => '' === AB_MCP_Sync_Pickup::lost() && AB_MCP_Sync_Pickup::said( 'key' )->get_error_message() === $e['held'] ? '' : (string) $e['held'],
			// What the «Undo» beside it is bound to (undo_locked()).
			'ends'   => null === $broke ? '' : $broke['print'],
			'alone'  => self::alone(),
			'way'    => self::broke_back( $e ),
			'broke'  => null === $broke || 'take' !== $e['phase'] ? null : array(
				'print' => $broke['print'],
				'half'  => $broke['half'],
				'what'  => '' === $broke['key'] ? null : self::thing( $e, $broke['key'], $in ),
			),
			// The server ended two requests of it at one place (ended_here()).
			'twice'  => ! empty( $e['twice'] ),
			'lapsed' => self::licence_ended( $e ),
			'print'  => (string) $e['print'],
			'n'      => (int) $e['count']['n'],
			// What the entrance listed beside the pieces (sentences 9 and 16 count it).
			'p'      => self::listed_more( $e ),
			// What its question says goes live; that of a version before said n.
			'asks'   => (int) ( $e['asks'] ?? $e['count']['n'] ),
			'm'      => (int) $e['count']['m'],
			'h'      => (int) $e['hidden'],
			// The sentences of the question on the rest of the copy (F2, Pz).
			'stay'   => (int) $e['stay'],
			'more'   => (int) $e['more'],
			'lines'  => (array) $e['lines'],
			'trash'  => (array) $e['trash'],
			'forms'  => (array) ( $e['forms'] ?? array() ),
			'off'    => (array) ( $e['off'] ?? array() ),
			'words'  => $e['words'] ?? false,
			'apart'  => (array) ( $e['apart'] ?? array() ),
			'switch' => self::switched( $e, $in ),
			'pro'    => is_array( $e['pro'] ) ? array_intersect_key( $e['pro'], array_flip( array( 'groups', 'new', 'gone', 'on', 'off', 'theme', 'of', 'texts' ) ) ) : null,
			'taken'  => $taken,
			'done'   => $done,
			'named'  => array_values( (array) $e['named'] ),
			'stayed' => array_values( (array) $e['stayed'] ),
			'posts'  => array_values( (array) ( $e['posts'] ?? array() ) ),
			'still'  => array_values( (array) $e['still'] ),
			'where'  => array_values( (array) ( $e['where'] ?? array() ) ),
			'behind' => array_values( (array) ( $e['behind'] ?? array() ) ),
			// The time of its line: one undone before its end has none, so when it began.
			'ended'  => (int) $e['ended'] > 0 ? (int) $e['ended'] : (int) $e['begun'],
			'moved'  => (int) $e['moved'],
			'rounds' => count( (array) $e['rounds'] ),
			// Its runs, whose open one goes on with the click only (AB_MCP_Transfer_View::chain_of()).
			'runs'   => self::runs_of( $e ),
			// What moves with each step, for the mark of the page.
			'stand'  => 'put' . substr( (string) $e['id'], 0, 8 ) . ':' . $e['phase'] . ':' . count( (array) $e['rounds'] ) . ':' . $taken . ':' . $done . ':' . (int) $e['moved'] . ( $fetch ? ':' . AB_MCP_Sync_Pickup::footprint() : '' ),
			'undo'   => self::undo_status( $e ),
		);
	}

	/**
	 * The plugins a question that stands names as off on the copy, as they are
	 * here now: off, those that run, and turned, those turned off here since,
	 * each with its main files. Null for no question, and where the page no
	 * longer has its report.
	 *
	 * @param array      $e  The entry.
	 * @param array|null $in The entrance of the person.
	 * @return array{off:array<string,string[]>,turned:array<string,string[]>}|null
	 */
	private static function switched( array $e, $in ) {
		if ( 'confirm' !== $e['phase'] || (string) ( $e['report_id'] ?? '' ) !== (string) ( $in['report']['report_id'] ?? '' ) || ! is_array( $in['unpaired']['put'] ?? null ) ) {
			return null;
		}
		$named = static fn( $ref ): bool => in_array( AB_MCP_Transfer_View::plugin_names( array( (string) $ref ) )[0], (array) ( $e['off'] ?? array() ), true );
		return array_map( static fn( $of ): array => array_filter( (array) $of, $named, ARRAY_FILTER_USE_KEY ), array( 'off' => $in['unpaired']['put']['off'] ?? array(), 'turned' => $in['unpaired']['put']['turned'] ?? array() ) );
	}

	/**
	 * A thing the question counted, for AB_MCP_Transfer_View::change_word(): as
	 * the report names it, with the name its entrance gives it; else by its
	 * key and its object here.
	 *
	 * @param array      $e   The entry.
	 * @param string     $key The key.
	 * @param array|null $in  The entrance of the person.
	 * @return array
	 */
	private static function thing( array $e, $key, $in ) {
		$one  = (array) ( $e['pro']['list'][ $key ] ?? array() );
		$name = is_string( $one['name'] ?? null ) && '' !== $one['name'] ? array( 'name' => $one['name'] ) : array();
		$ref  = $one['live']['ref'] ?? ( $e['goal'][ $key ]['ref'] ?? 0 );
		list( $kind, $at ) = explode( '|', $key, 2 );
		return $name + (array) ( is_array( $in ) ? $in['unpaired']['put']['names'][ $key ] ?? array() : array() ) + array(
			'kind'    => $kind,
			'subtype' => (string) ( $one['subtype'] ?? ( 'post' === $kind ? get_post_type( (int) $ref ) : '' ) ),
			'live'    => (string) $ref,
			'ref'     => $at,
			'name'    => '',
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
		$said = self::undo_said( $e );
		return array(
			'can'    => $undone ? ! $said['open'] && 0 === (int) $e['undone'] : ! self::runs( $e ) && self::undoable( $e ),
			'undone' => (int) $e['undone'],
		) + $said;
	}

	/**
	 * AB_MCP_Transfer_All::undo_said() of the Undo of a click: open also while
	 * the widgets and menus of its theme switch are due, and with those that
	 * stay among the changed, and those the database did not take among the
	 * findings (AB_MCP_Put_Live_Theme::returned()), as is what a run may have
	 * left (orphans()).
	 *
	 * @param array $e The entry.
	 * @return array
	 */
	private static function undo_said( array $e ) {
		$said             = AB_MCP_Transfer_All::undo_said( $e['undo'] );
		$said['open']     = $said['open'] || ( ! $said['held'] && ! self::rests( $e ) && AB_MCP_Put_Live_Theme::returning( $e ) );
		$said['changed']  += (int) ( $e['pro']['moved']['left'] ?? 0 );
		$said['findings'] += (int) ( $e['pro']['moved']['failed'] ?? 0 ) + count( $e['orphans'] );
		return $said;
	}

	/**
	 * A sentence of a cause the card may show: where it names a button that
	 * stands only under «More settings» → «Takeover» (H3), in English or in
	 * the language of the site, elsewhere() in its place (the cause stands
	 * there, in its row or in the form of the fetching; P2-B1 of Prüfstelle
	 * 2), so the card keeps an answer and a way. Its own button is none of
	 * them, though its name begins like one in some languages (Spanish
	 * «Publicar» and «Publicar este estado»).
	 *
	 * @param string $text The sentence.
	 * @return string
	 */
	public static function plain( $text ) {
		/* translators: %d: how many pages, posts and images the click puts live. The number stands last, in brackets: AB_MCP_Put_Live::plain() finds the name of the button without it. */
		$all   = trim( str_replace( array( '(%d)', '%d' ), '', __( 'Put all live (%d)', 'alphabridge-mcp' ) ) );
		$names = array_merge( self::NAMES, array( __( 'Fetch the state from staging', 'alphabridge-mcp' ), $all, __( 'Undo all', 'alphabridge-mcp' ), __( 'Put live', 'alphabridge-mcp' ) ) );
		$else  = str_replace( array( 'Put this state live', __( 'Put this state live', 'alphabridge-mcp' ) ), '', (string) $text );
		foreach ( array_filter( $names ) as $name ) {
			if ( false !== strpos( $else, (string) $name ) ) {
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
