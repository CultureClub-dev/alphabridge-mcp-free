<?php
/**
 * What of a chain of «Take over all» or of a click of «Put this state live»
 * only leaves its piece behind, and what stops the whole: the one place that
 * decides it. Only a rule of the piece itself leaves it: a fixed list, never
 * a sentence. What did not read, a missing right, missing means, a package,
 * a run closed by hand or one that wrote stops as before. And why it stays,
 * for its person (text()): the one place that chooses the sentence. And
 * whether a run that wrote counts as done (done()), and what it left as a
 * draft (draft()), so that the chain, the click and the row of the piece say
 * the same.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-put-live-way.php';

/**
 * Class AB_MCP_Transfer_Held
 */
final class AB_MCP_Transfer_Held {

	/**
	 * The locks (AB_MCP_Sync_Post_Writer::locked()) that are a rule of the
	 * piece itself, found before the first write: nothing of it is written
	 * and nothing else hangs on it, so the others go on. A lock that is not
	 * here stops: among them *:unreadable_value, post:content_missing and
	 * attachment:missing_file (the same for «not there» and «not read»), and
	 * what holds for the whole site.
	 */
	const LOCKS = array(
		'*:meta_without_rule',
		'*:meta_refused',
		'*:possible_reference',
		'*:credential_field',
		'*:unread_credential',
		'*:script',
		'*:html_outside_kses',
		'*:php_object',
		'*:reference_spelling',
		'*:unread_reference',
		'*:language',
		'*:language_apart',
		'post:create_with_object_meta',
		'post:reference_unmapped',
		'post:field_unmapped',
		'post:taxonomy_rule',
		'post:sanitizer',
		'post:slug_collision',
		'post:password_protected',
		'post:page_template',
		'post:builder',
		'post:builder_unknown',
		'post:builder_right',
		'post:builder_inactive',
		'post:builder_site',
		'post:builder_missing',
		'post:builder_off',
		'post:builder_design',
		'post:builder_text',
		'post:status_rule',
		'post:status_date',
		'post:menu_automatic',
		'post:home',
		'post:author_unknown',
		'post:thumbnail',
		'post:meta_rule',
		'post:meta_spelling',
		'post:term_order',
		'attachment:replace_file',
		'attachment:shared_path',
		'attachment:file_type',
		'attachment:file_too_large',
		'attachment:unsafe_path',
		self::ELSEWHERE,
	);

	/**
	 * The lock of a new post or page a run left as an unpublished draft
	 * (drafts()): no rule found before the first write, so not in LOCKS.
	 */
	const DRAFT = 'post:draft';

	/**
	 * The lock of a page the copy unpublished that is the home page or the
	 * posts page of this site (AB_MCP_Sync_Out::places()): it stays published
	 * until another page is that. Its facts: home, front or posts_page, and id.
	 */
	const HOME = 'post:home';

	/**
	 * The lock of a navigation that would show in a navigation block without a
	 * menu of its own, in place of the one there. Only the runs of the entrance
	 * of a click write navigations (AB_MCP_Put_Live::held_of()).
	 */
	const NAVIGATION = 'post:navigation_fallback';

	/**
	 * The lock of a setting of the home page (Settings → Reading) whose page is
	 * not published on this site: visitors would find nothing there. As
	 * NAVIGATION only of the runs of the entrance, whose writer names it.
	 */
	const UNPUBLISHED = 'option:page_unpublished';

	/**
	 * The lock of a setting of a theme the theme offers in no settings of this
	 * site, only because its versions on the two sites are not the same. Its
	 * fact: theme, the name of the theme. As NAVIGATION only of the entrance.
	 */
	const VERSION = 'theme_mod:version';

	/**
	 * The code of a swap of running code that ended a page of the site in an
	 * error, so that its old version went back at once (code of the result of
	 * its step, written by Pro): the step failed, and the run went on.
	 */
	const BROKE = 'code:broke';

	/** The lock of a setting of a theme the theme does not offer here, for any other reason. Of the entrance as well. */
	const UNOFFERED = 'theme_mod:unoffered';

	/**
	 * The lock of an image whose folder or address code decides on one of the
	 * two sites (AB_MCP_Sync_Media::uploads()): the click cannot bring its
	 * files, the person uploads it on the live site and changes the page
	 * there. Its facts: cause, the hook; none for a page that waits for such
	 * an image.
	 */
	const ELSEWHERE = 'attachment:uploads_by_code';

	/**
	 * The refusals before a run begins that concern its piece alone: it is
	 * not as the page showed it or the report compared it, or it is no piece
	 * the click takes. Every other stops the chain.
	 */
	const PIECE = array(
		'ab_mcp_sync_push_shown',
		'ab_mcp_sync_push_changed',
		'ab_mcp_sync_push_gone',
		'ab_mcp_sync_push_pair',
		'ab_mcp_sync_push_compared',
		'ab_mcp_sync_push_undecidable',
		'ab_mcp_sync_push_kept',
		'ab_mcp_sync_push_piece',
		'ab_mcp_sync_push_kind',
		'ab_mcp_sync_push_writer',
		'ab_mcp_sync_push_nothing',
		'ab_mcp_sync_objects_changed',
	);

	/**
	 * Whether a refusal before the run of a piece begins concerns that piece
	 * alone.
	 *
	 * @param WP_Error $refused The refusal (its code and data as the plan gave them).
	 * @return bool
	 */
	public static function refused( WP_Error $refused ) {
		$code = (string) $refused->get_error_code();
		if ( 'ab_mcp_sync_locked' === $code ) {
			return in_array( ( (array) $refused->get_error_data() )['lock']['key'] ?? null, self::LOCKS, true );
		}
		return in_array( $code, self::PIECE, true );
	}

	/**
	 * Whether a closed run took its piece over, the one place that reads it:
	 * closed as done; or written whole, where its check afterwards only could
	 * not tell something (came_to()); or found a new fatal error in the log
	 * beside that, where its click stopped for one, after this run or one
	 * before, and the person let it go on (AB_MCP_Put_Live::told()). Reads only.
	 *
	 * @param array        $run   The run (AB_MCP_Sync_Run::get()).
	 * @param array[]|null $steps Its steps; null to read them.
	 * @return bool
	 */
	public static function done( array $run, $steps = null ) {
		$is = self::came_to( $run, $steps )['is'];
		return in_array( $is, array( 'done', 'unchecked' ), true ) || ( 'fatal' === $is && AB_MCP_Put_Live::told( (int) $run['run_id'] ) );
	}

	/**
	 * What a closed run came to, by the class each finding of its check has
	 * (AB_MCP_Sync_Engine::run_verify()), never by a sentence: done, closed
	 * without a finding; unchecked, every finding is of that class; fatal,
	 * the same but for the new fatal error in the log; closed, anything else.
	 * Only done where the check came to its end, counted a write step or
	 * more, each of them written, and every step of the run is done; a
	 * finding without a class, one that does not read, a way back: closed.
	 * Reads only.
	 *
	 * @param array        $run   The run.
	 * @param array[]|null $steps Its steps; null to read them.
	 * @return array{is:string,fatal:bool,down?:bool,unsure:bool} is; fatal, whether a new
	 *               fatal error is among its findings, whatever is; down, only
	 *               where a page that answered before the run ends in an error after
	 *               it (AB_MCP_Sync_Engine::goes_down()), or ended in one still
	 *               once a swap was taken back (down of its step), whatever is; unsure,
	 *               whether the check did not run whole (ordinary new lines of
	 *               the log are read, so they alone say nothing of that), also
	 *               where the run left a draft (draft()) or objects its check
	 *               before the first write refused, as the click goes on over
	 *               them.
	 */
	public static function came_to( array $run, $steps = null ) {
		$out = array(
			'is'     => 'closed_done' === ( $run['state'] ?? null ) ? 'done' : 'closed',
			'fatal'  => false,
			'unsure' => false,
		);
		if ( 'closed_findings' !== ( $run['state'] ?? null ) ) {
			return $out;
		}
		$steps = $steps ?? AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		$check = null;
		$whole = is_array( $steps );
		$draft = false;
		$down  = false;
		foreach ( $whole ? $steps : array() as $step ) {
			// A swap that broke the site, and the site ends in an error still, its old version back or not.
			$down  = $down || ( is_array( $step ) && 'write' === ( $step['op'] ?? null ) && ! empty( $step['result']['down'] ) );
			// A run that left a draft, or what its check before the first write refused, went on over it.
			$draft = $draft || ( is_array( $step ) && ( self::draft( $step ) > 0 || ( 'check' === ( $step['op'] ?? null ) && ! empty( $step['result']['fell'] ) ) ) );
			$whole = $whole && is_array( $step ) && ! isset( $step['unread'] ) && 'done' === ( $step['state'] ?? null ) && 'revert' !== ( $step['op'] ?? null );
			$check = 'verify' === ( $step['op'] ?? null ) && is_array( $step['result'] ?? null ) ? $step['result'] : $check;
		}
		$found = is_array( $check['findings'] ?? null ) ? $check['findings'] : array();
		$keys  = array();
		$wrong = array();
		foreach ( $found as $one ) {
			$key = is_array( $one ) ? (string) ( $one['key'] ?? '' ) : '';
			if ( 'unchecked' === ( is_array( $one ) ? ( $one['class'] ?? null ) : null ) ) {
				$keys[] = $key;
			} else {
				$wrong[] = $key;
			}
		}
		$unsure       = array() !== array_diff( $keys, array( 'log_lines' ) );
		$out['fatal'] = in_array( 'log_fatal', $wrong, true );
		if ( $down || in_array( true, array_column( array_filter( $found, 'is_array' ), 'down' ), true ) ) {
			$out['down'] = true;
		}
		if ( ! $whole || array() === $found || isset( $check['stage'] ) || (int) ( $check['writes'] ?? 0 ) < 1 || (int) ( $check['written'] ?? 0 ) !== (int) $check['writes'] || array() !== array_diff( $wrong, array( 'log_fatal' ) ) ) {
			$out['unsure'] = $draft && $unsure;
			return $out;
		}
		$out['is']     = $out['fatal'] ? 'fatal' : 'unchecked';
		$out['unsure'] = $unsure;
		return $out;
	}

	/**
	 * The new post or page a write step left as an unpublished draft, or
	 * otherwise not surely live (AB_MCP_Sync_Engine::if_live()), the one
	 * place that reads it: it is on this site and does not count as live, so
	 * no count of what went live has it.
	 *
	 * @param array $step The step.
	 * @return int Its number here, 0 for none.
	 */
	public static function draft( array $step ) {
		return 'write' === ( $step['op'] ?? null ) && 'unclear' === ( $step['state'] ?? null ) ? (int) ( $step['result']['draft']['live_ref'] ?? 0 ) : 0;
	}

	/**
	 * Why the piece of a closed run only stays behind: the findings of its
	 * check before the first write (AB_MCP_Sync_Engine::finding(): lock,
	 * facts, kind, staging_ref), or the drafts it left (drafts()); null where
	 * the run says anything else, so that the chain stops at it. Reads only.
	 *
	 * @param array $run The run (AB_MCP_Sync_Run::get()).
	 * @return array[]|null
	 */
	public static function of( array $run ) {
		if ( ! in_array( $run['state'] ?? null, array( 'closed_aborted', 'closed_findings' ), true ) ) {
			return null;
		}
		$steps = AB_MCP_Sync_Run::steps( (int) $run['run_id'] );
		if ( ! is_array( $steps ) ) {
			return null;
		}
		return 'closed_aborted' === $run['state'] ? self::findings( $run, $steps ) : self::drafts( $steps );
	}

	/**
	 * The new posts and pages a run left as drafts for a cause of their own
	 * (draft(), held), as findings with the lock DRAFT and its number here, and
	 * those a lock of LOCKS held right before their first write (left), only where nothing
	 * else is wrong with the run: every other write step is done or was
	 * skipped, as it waits for one of these, and its check came to its end
	 * and found nothing wrong but these steps.
	 *
	 * @param array[] $steps The steps of a run closed with findings.
	 * @return array[]|null
	 */
	public static function drafts( array $steps ) {
		$out   = array();
		$check = null;
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || isset( $step['unread'] ) || 'revert' === ( $step['op'] ?? null ) ) {
				return null;
			}
			if ( 'verify' === $step['op'] ) {
				$check = is_array( $step['result'] ?? null ) ? $step['result'] : null;
			}
			if ( 'write' !== $step['op'] || in_array( $step['state'], array( 'done', 'skipped' ), true ) ) {
				continue;
			}
			$left = 'failed' === $step['state'] ? $step['result']['left'] ?? null : null;
			if ( in_array( $left['lock'] ?? null, self::LOCKS, true ) ) {
				$out[] = $left;
				continue;
			}
			if ( self::draft( $step ) < 1 || empty( $step['result']['draft']['held'] ) ) {
				return null;
			}
			$out[] = array(
				'seq'   => (int) $step['seq'],
				'lock'  => self::DRAFT,
				'facts' => array( 'live_ref' => self::draft( $step ) ),
			);
		}
		foreach ( (array) ( $check['findings'] ?? array() ) as $one ) {
			if ( 'unchecked' !== ( $one['class'] ?? null ) && 'step' !== ( $one['key'] ?? null ) ) {
				return null;
			}
		}
		return null === $check || isset( $check['stage'] ) || array() === $out ? null : $out;
	}

	/**
	 * The finding of a draft a click left, by its number here.
	 *
	 * @param int $id Its number here.
	 * @return array lock and facts, as why() has them.
	 */
	public static function finding( $id ) {
		return array(
			'lock'  => self::DRAFT,
			'facts' => array( 'live_ref' => (int) $id ),
		);
	}

	/**
	 * The draft a click left of a new post or page (why(), lock DRAFT), only
	 * where it is one now and the person may edit it: a private post, one
	 * published or put in the trash since is none. Reads only.
	 *
	 * @param array|null $why why().
	 * @return int Its number here, 0 for none.
	 */
	public static function draft_here( $why ) {
		$id = self::DRAFT === ( $why['lock'] ?? null ) ? (int) ( $why['facts']['live_ref'] ?? 0 ) : 0;
		return $id > 0 && 'draft' === get_post_status( $id ) && current_user_can( 'edit_post', $id ) ? $id : 0;
	}

	/**
	 * Such a draft a person published since, by hand or with the button of the
	 * page (AB_MCP_Put_Live_Post): what the click brought of it is live then, as
	 * she wanted it. Reads only.
	 *
	 * @param array|null $why why().
	 * @return int Its number here, 0 for none.
	 */
	public static function draft_public( $why ) {
		$id = self::DRAFT === ( $why['lock'] ?? null ) ? (int) ( $why['facts']['live_ref'] ?? 0 ) : 0;
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0;
	}

	/**
	 * The findings of of(), only where all of it holds: the check went over
	 * every object of the plan (whole, which only its end sets) and failed;
	 * each finding is a lock of LOCKS; and no write step began, the steps
	 * being exactly those the plan has.
	 *
	 * @param array   $run   The run.
	 * @param array[] $steps Its steps (AB_MCP_Sync_Run::steps()).
	 * @return array[]|null
	 */
	public static function findings( array $run, array $steps ) {
		$found = null;
		$seqs  = array();
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || isset( $step['unread'] ) ) {
				return null;
			}
			$op = $step['op'] ?? null;
			if ( 'write' === $op ) {
				if ( 'planned' !== ( $step['state'] ?? null ) ) {
					return null;
				}
				$seqs[] = (int) $step['seq'];
			} elseif ( 'check' === $op ) {
				$result = is_array( $step['result'] ?? null ) ? $step['result'] : array();
				$found  = 'failed' === ( $step['state'] ?? null ) && true === ( $result['whole'] ?? null ) && is_array( $result['findings'] ?? null ) ? $result['findings'] : null;
			}
		}
		$plan = array_map( 'intval', array_column( (array) ( $run['plan']['objects'] ?? array() ), 'seq' ) );
		sort( $plan );
		sort( $seqs );
		if ( null === $found || array() === $found || array() === $plan || $plan !== $seqs ) {
			return null;
		}
		foreach ( $found as $one ) {
			if ( ! is_array( $one ) || ! in_array( $one['lock'] ?? null, self::LOCKS, true ) ) {
				return null;
			}
		}
		return array_values( $found );
	}

	/**
	 * Why an entry of a closed run stays behind (reason()); null where the run
	 * says no such reason (of()). Reads only.
	 *
	 * @param array $run The run.
	 * @param int   $n   The entry; 0 for the piece of the run.
	 * @return array{lock:string,facts:array}|null
	 */
	public static function why( array $run, $n = 0 ) {
		$found = self::of( $run );
		return null === $found ? null : self::reason( $run, $found, $n );
	}

	/**
	 * A reason as it stands when it is shown: an address that is free by now
	 * is none any more; where that does not read, it names nothing, so that
	 * text() gives the general sentence. Nor is a page that was the home page
	 * and is no more, nor a plugin that runs here by now. Reads only.
	 *
	 * @param array|null $why why().
	 * @return array{lock:string,facts:array}|null
	 */
	public static function now( $why ) {
		if ( self::HOME === ( $why['lock'] ?? null ) && isset( $why['facts']['id'] ) ) {
			$places = AB_MCP_Sync_Out::places( true );
			return null === $places || isset( $places[ (int) $why['facts']['id'] ] ) ? $why : null;
		}
		if ( isset( AB_MCP_Sync_Forms::PLUGINS[ $why['facts']['form'] ?? '' ] ) ) {
			return AB_MCP_Sync_Forms::runs( $why['facts']['form'] ) ? null : $why;
		}
		if ( ! isset( $why['facts']['slug'] ) ) {
			return $why;
		}
		$free = AB_MCP_Sync_Post_Writer::slug_free( $why['facts'] );
		return true === $free ? null : ( null === $free ? array( 'facts' => array() ) + $why : $why );
	}

	/**
	 * The reason of an entry of a run in its findings: the key of the lock,
	 * its own before that of what goes with it, and the facts the sentence
	 * names, only where its own finding is the only one: with another beside
	 * it, what the sentence asks for is not enough. Null for what only went
	 * with the piece and has no finding of its own.
	 *
	 * @param array   $run   The run.
	 * @param array[] $found Its findings (of()).
	 * @param int     $n     The entry; 0 for the piece of the run.
	 * @return array{lock:string,facts:array}|null
	 */
	private static function reason( array $run, array $found, $n = 0 ) {
		$piece = self::piece( $run );
		$seqs  = array_column( (array) $run['plan']['objects'], 'seq', 'n' );
		$seq   = (int) ( $seqs[ $n > 0 ? (int) $n : (int) ( $piece['n'] ?? 0 ) ] ?? 0 );
		$own   = array_values( array_filter( $found, static fn( array $one ): bool => (int) ( $one['seq'] ?? 0 ) === $seq ) );
		if ( array() === $own && $n > 0 && (int) ( $piece['n'] ?? 0 ) !== (int) $n ) {
			return null;
		}
		return array(
			'lock'  => (string) ( $own[0] ?? $found[0] )['lock'],
			'facts' => 1 === count( $found ) ? (array) ( $own[0]['facts'] ?? array() ) : array(),
		);
	}

	/**
	 * The object of a run that is its piece (selection single_item); null
	 * where its plan names none.
	 *
	 * @param array $run The run.
	 * @return array|null
	 */
	public static function piece( array $run ) {
		foreach ( (array) ( $run['plan']['objects'] ?? array() ) as $object ) {
			if ( is_array( $object ) && (int) ( $object['n'] ?? 0 ) === (int) ( $run['plan']['selection']['single_item'] ?? -1 ) ) {
				return $object;
			}
		}
		return null;
	}

	/**
	 * Why the plan refused the piece before a run, as why() gives it: a lock
	 * of LOCKS, with its facts where the plan refused the entry itself
	 * (AB_MCP_Sync_Push::effect()); null for any other refusal.
	 *
	 * @param WP_Error $refused The refusal.
	 * @param int      $n       The entry.
	 * @return array{lock:string,facts:array}|null
	 */
	public static function why_refused( WP_Error $refused, $n ) {
		if ( 'ab_mcp_sync_locked' !== $refused->get_error_code() || ! self::refused( $refused ) ) {
			return null;
		}
		$data = (array) $refused->get_error_data();
		return array(
			'lock'  => (string) $data['lock']['key'],
			'facts' => (int) ( $data['n'] ?? 0 ) === (int) $n ? (array) ( $data['facts'] ?? array() ) : array(),
		);
	}

	/**
	 * Why an entry the report holds back stays, as why(), where its page is one
	 * of a page builder, shows a form that does not go along or opens a popup that does not,
	 * or needs a plugin for either that does not run here
	 * (form, AB_MCP_Sync_Forms), is new and would not have its language here
	 * (language, AB_MCP_Sync_Languages), is a form
	 * that sends no messages on the copy (silent), or is an
	 * image whose files lie where code decides
	 * (ELSEWHERE); null for every other lock. With another lock beside
	 * it, what its sentence asks for would not be enough: only the builder
	 * itself is named then.
	 *
	 * @param array $entry The entry.
	 * @return array{lock:string,facts:array}|null
	 */
	public static function of_entry( array $entry ) {
		$keys = array_column( (array) ( $entry['locks'] ?? array() ), 'key' );
		$apart = AB_MCP_Sync_Languages::APART === ( $entry['language'] ?? null );
		if ( isset( $entry['language'] ) && AB_MCP_Sync_Languages::UNCLEAR !== $entry['language'] && ( ! $apart || 1 === count( $keys ) ) ) {
			// To create it here by hand is right whatever else holds it; the same language on both sites lets it go only where nothing else does.
			return array(
				'lock'  => $apart ? AB_MCP_Sync_Languages::LOCK_APART : AB_MCP_Sync_Languages::LOCK,
				'facts' => AB_MCP_Sync_Languages::facts( $entry['language'], (string) $entry['kind'], (string) ( $entry['subtype'] ?? '' ) ),
			);
		}
		if ( ! empty( $entry['form'] ) ) {
			return array(
				'lock'  => (string) ( $keys[0] ?? '' ),
				'facts' => AB_MCP_Sync_Forms::facts( $entry['form'], $entry['popup'] ?? 0 ) + ( 'conflict' === ( $entry['result'] ?? null ) ? array( 'both' => '1' ) : array() ),
			);
		}
		if ( 'plugin_settings' === ( $entry['kind'] ?? null ) ) {
			// What they name and wait for is the image of their logo.
			$lock = $keys[0] ?? ( empty( $entry['waits_for'] ) ? null : 'plugin_settings:reference_unmapped' );
			return null === $lock ? null : array( 'lock' => $lock, 'facts' => array() );
		}
		if ( isset( $entry['silent'] ) && 1 === count( $keys ) ) {
			return array(
				'lock'  => $keys[0],
				'facts' => AB_MCP_Sync_Forms::silent_facts( $entry['silent'], (string) ( $entry['subtype'] ?? AB_MCP_Sync_Forms::TYPE ) ),
			);
		}
		if ( in_array( 'post:builder', $keys, true ) ) {
			return array(
				'lock'  => 'post:builder',
				'facts' => array_intersect_key( $entry, array( 'builder' => true ) ),
			);
		}
		if ( array( self::ELSEWHERE ) === array_values( array_unique( $keys ) ) ) {
			return array(
				'lock'  => self::ELSEWHERE,
				'facts' => array( 'cause' => (string) ( $entry['locks'][0]['at'] ?? '' ) ),
			);
		}
		return 1 === count( $keys ) && 0 === strpos( $keys[0], 'post:builder_' ) ? array( 'lock' => $keys[0], 'facts' => array() ) : null;
	}

	/**
	 * The sentence of the piece of a closed run that stays behind (why()), by
	 * its title on the staging site as the packages of the run hold it.
	 * Reads only.
	 *
	 * @param array $run The run.
	 * @return string
	 */
	public static function said( array $run ) {
		$why   = (array) self::why( $run );
		$piece = self::piece( $run );
		$lines = null === $piece || array() === (array) ( $why['facts'] ?? array() ) ? null : AB_MCP_Staging_Gate::as_person( static fn() => AB_MCP_Sync_Engine::lines( $run ) );
		$title = is_array( $lines ) ? ( $lines['lines'][ $piece['kind'] . "\0" . $piece['staging_ref'] ]['content']['row']['post_title'] ?? null ) : null;
		return self::text( $why, null === $title ? '' : (string) AB_MCP_Sync_Post_Writer::bytes( $title ), 'create' === ( $piece['op'] ?? null ), (string) ( $piece['kind'] ?? '' ) );
	}

	/**
	 * Which place in the settings of the home page the page here has whose
	 * address a lock found taken (AB_MCP_Sync_Post_Writer::slug_refusal()):
	 * front or posts_page; '' for any other page or post. Reads only.
	 *
	 * @param array $facts Of that lock: slug, id, type, parent.
	 * @return string
	 */
	private static function place_with( array $facts ) {
		$facts += array_fill_keys( array( 'id', 'type', 'parent' ), '' );
		foreach ( (array) AB_MCP_Sync_Out::places( true ) as $id => $at ) {
			$row = (int) $id === (int) $facts['id'] ? null : AB_MCP_Sync_Rows::post( (int) $id );
			if ( is_array( $row ) && (string) $row['post_name'] === (string) $facts['slug'] && ( 'attachment' === $facts['type'] || ( $row['post_type'] === $facts['type'] && (int) $row['post_parent'] === (int) $facts['parent'] ) ) ) {
				return (string) $at;
			}
		}
		return '';
	}

	/**
	 * The sentence of a piece that stays behind, for its person: its address
	 * is not free on this site, and whether the home page or the posts page
	 * here has it; the two sites read a field of Advanced Custom
	 * Fields apart, with the way to have it alike; its field would name a page
	 * or an image that is not here, or a plugin here protects it, only for a
	 * piece that is here already; of a new one a draft is here (draft_here());
	 * it is the home page or the posts page here (HOME); a navigation that
	 * would show in place of another (NAVIGATION); a setting names a page that
	 * is not published here (UNPUBLISHED); an image whose files lie where code
	 * decides (ELSEWHERE); a file another lock of attachment: holds, whether
	 * another file lies at its place here (its fact file) or not;
	 * it is new and would not have its language here (its fact language);
	 * it shows a form the click does not take along, or opens a popup (its fact form), or is one that
	 * sends no messages on the copy (its fact silent, the title); a page of a page
	 * builder, by what keeps it back; else, also where nothing says which, the general one.
	 *
	 * @param array  $why  why(); none for a piece an image of which stays.
	 * @param string $name Its name; '' where it is not known.
	 * @param bool   $new  Whether nothing of it is on this site.
	 * @param string $kind Its kind (attachment); a page that waits for a file has the lock of that file.
	 * @param string $way  Set to the way the sentence sends the person (AB_MCP_Put_Live_Way); '' for none.
	 * @return string
	 */
	public static function text( array $why = array(), $name = '', $new = false, $kind = '', &$way = '' ) {
		$way = '';
		if ( self::draft_here( $why ) > 0 ) {
			return __( 'This did not go live completely: on the live site it is a draft your visitors do not see. Open the draft, compare it with the copy and publish it.', 'alphabridge-mcp' );
		}
		if ( self::HOME === ( $why['lock'] ?? null ) && isset( $why['facts']['home'] ) ) {
			$way = AB_MCP_Put_Live_Way::READING;
			return 'posts_page' === $why['facts']['home']
				? __( 'This page stays as it is on the live site with this click, because it is the posts page there and would no longer be published. Once another page is the posts page there (Settings → Reading), click Put this state live again.', 'alphabridge-mcp' )
				: __( 'This page stays as it is on the live site with this click, because it is the home page there and would no longer be published. Once another page is the home page there (Settings → Reading), click Put this state live again.', 'alphabridge-mcp' );
		}
		if ( isset( $why['facts']['silent'] ) ) {
			return AB_MCP_Sync_Forms::silent_text( $why['facts']['silent'], $why['facts']['type'] ?? AB_MCP_Sync_Forms::TYPE );
		}
		if ( self::NAVIGATION === ( $why['lock'] ?? null ) ) {
			$way = AB_MCP_Put_Live_Way::COPY_EDITOR;
			return __( 'This navigation does not go live with the click, because a Navigation block of the site has no menu of its own. It always shows the newest menu, so your visitors would suddenly see a different one there. What needs this navigation waits with it; the other changes go live. On the copy, under Appearance → Editor, click that block (often in the header), choose its menu and save, then click Put this state live again.', 'alphabridge-mcp' );
		}
		if ( self::UNPUBLISHED === ( $why['lock'] ?? null ) ) {
			return __( 'This setting stays as it is on the live site with this click, because the page it names is not published there. Once that page is live there, click Put this state live again.', 'alphabridge-mcp' );
		}
		if ( self::ELSEWHERE === ( $why['lock'] ?? null ) && isset( $why['facts']['cause'] ) ) {
			$way = AB_MCP_Put_Live_Way::MEDIA;
			return __( 'This file does not go live with the click, because a plugin on one of the two sites decides where uploads are kept. Upload it on the live site yourself, the same way as on the copy, and change the page it belongs to there as well.', 'alphabridge-mcp' );
		}
		if ( 'attachment' === $kind && 0 === strpos( (string) ( $why['lock'] ?? '' ), 'attachment:' ) ) {
			$named = 'attachment:replace_file' === $why['lock'] && isset( $why['facts']['file'] );
			$way   = $named ? '' : AB_MCP_Put_Live_Way::MEDIA;
			return $named
				? __( 'This file does not go live with the click, because the live site already has another file with the same name. Upload it on the copy again under another file name, use that one instead of this one and delete this one there, then click Put this state live again.', 'alphabridge-mcp' )
				: __( 'This file does not go live with the click. Please upload it on the live site yourself and use it there where you need it.', 'alphabridge-mcp' );
		}
		$lock  = '' === (string) $name ? '' : (string) ( $why['lock'] ?? '' );
		$facts = (array) ( $why['facts'] ?? array() );
		if ( 'post:slug_collision' === $lock && isset( $facts['slug'] ) ) {
			$way = AB_MCP_Put_Live_Way::COPY;
			$at  = self::place_with( $facts );
			if ( 'front' === $at ) {
				return sprintf(
					$new
						/* translators: 1: the name of the page, 2: its address (slug). */
						? __( '“%1$s” is not on the live site yet: its address “%2$s” belongs to the home page there. Please give it another address on the copy, then click Put this state live again.', 'alphabridge-mcp' )
						/* translators: 1: the name of the page, 2: its address (slug). */
						: __( '“%1$s” was not changed on the live site: its address “%2$s” belongs to the home page there. Please give it another address on the copy, then click Put this state live again.', 'alphabridge-mcp' ),
					$name,
					$facts['slug']
				);
			}
			if ( 'posts_page' === $at ) {
				return sprintf(
					$new
						/* translators: 1: the name of the page, 2: its address (slug). */
						? __( '“%1$s” is not on the live site yet: its address “%2$s” belongs to the posts page there. Please give it another address on the copy, then click Put this state live again.', 'alphabridge-mcp' )
						/* translators: 1: the name of the page, 2: its address (slug). */
						: __( '“%1$s” was not changed on the live site: its address “%2$s” belongs to the posts page there. Please give it another address on the copy, then click Put this state live again.', 'alphabridge-mcp' ),
					$name,
					$facts['slug']
				);
			}
			return sprintf(
				$new
					/* translators: 1: the name of the page, post or image, 2: its address (slug). */
					? __( '"%1$s" is not on the live site yet. Its address "%2$s" is not free there. If the same page is already there, make your change there. Otherwise, perhaps an image or something in the trash has the address: give this one another address on the copy, then click Put this state live again.', 'alphabridge-mcp' )
					/* translators: 1: the name of the page, post or image, 2: its address (slug). */
					: __( '"%1$s" was not changed on the live site. Its address "%2$s" is not free there, perhaps because an image or something in the trash already has it. Please give it another address on the copy, then click Put this state live again.', 'alphabridge-mcp' ),
				$name,
				$facts['slug']
			);
		}
		if ( '' !== $lock && '' !== AB_MCP_Sync_Languages::text( $name, $facts['language'] ?? '' ) ) {
			$way = AB_MCP_Put_Live_Way::language( $facts['language'], $facts['of'] ?? '' );
			return AB_MCP_Sync_Languages::text( $name, $facts['language'] );
		}
		if ( AB_MCP_Sync_Forms::NEXT === ( $facts['form'] ?? null ) ) {
			return AB_MCP_Transfer_View::look_again();
		}
		if ( '' !== $lock && isset( $facts['form'], $facts['both'] ) ) {
			// What the person did on this site stands, and the advice to do it is not said again.
			return __( 'Both sites changed this since you made the copy, so the click keeps the version of the live site. If you still want your change from the copy, make it on the live site as well.', 'alphabridge-mcp' );
		}
		if ( AB_MCP_Sync_Popups::UNREAD === ( $facts['form'] ?? null ) ) {
			$way = AB_MCP_Put_Live_Way::PIECE;
			return AB_MCP_Sync_Popups::unread_text();
		}
		if ( '' !== $lock && AB_MCP_Sync_Popups::CALLED === ( $facts['form'] ?? null ) ) {
			$way = AB_MCP_Put_Live_Way::place( $facts['popup'] ?? '' );
			return AB_MCP_Sync_Popups::called_text( $name, $facts['popup'] ?? '' );
		}
		if ( '' !== $lock && isset( AB_MCP_Sync_Forms::PLUGINS[ $facts['form'] ?? '' ] ) ) {
			return AB_MCP_Sync_Forms::plugin_text( $name, $facts['form'] );
		}
		if ( '' !== $lock && AB_MCP_Sync_Forms::POPUP_OFF === ( $facts['form'] ?? null ) ) {
			$way = AB_MCP_Put_Live_Way::popup( $facts['popup'] ?? 0 );
			/* translators: %1$s: the name of the page, pattern, template or widget area. A popup of the plugin Popup Maker. «Put this state live» is the button of this page. */
			return sprintf( __( '“%1$s” stays on the copy, because it opens a popup that is switched off on the live site. Check that popup there and switch it on. Then click Put this state live again.', 'alphabridge-mcp' ), $name );
		}
		if ( '' !== $lock && AB_MCP_Sync_Forms::POPUP === ( $facts['form'] ?? null ) ) {
			/* translators: %1$s: the name of the page, pattern, template or widget area, twice. A popup of the plugin Popup Maker. */
			return sprintf( __( '“%1$s” stays on the copy, because it opens a popup the click does not take along. Create this popup on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.', 'alphabridge-mcp' ), $name );
		}
		if ( '' !== $lock && isset( $facts['form'] ) ) {
			/* translators: %1$s: the name of the page, pattern, template or widget area, twice. */
			return sprintf( __( '“%1$s” stays on the copy, because it shows a form the click does not take along. Create this form on the live site, in the same plugin, and make the changes to “%1$s” there by hand. The other changes are not affected.', 'alphabridge-mcp' ), $name );
		}
		switch ( $lock ) {
			case 'post:builder_inactive':
				/* translators: %1$s: the name of the page or post. */
				return sprintf( __( '“%1$s” stays on the copy: it is built with Elementor, and Elementor is not active on the live site. Install and activate Elementor there, then click Put this state live again.', 'alphabridge-mcp' ), $name );
			case 'post:builder_missing':
				/* translators: %1$s: the name of the page or post. */
				return sprintf( __( '“%1$s” stays on the copy: Elementor on the live site does not have one of its elements. Update Elementor there to the version of the copy, then click Put this state live again.', 'alphabridge-mcp' ), $name );
			case 'post:builder_off':
				$way = AB_MCP_Put_Live_Way::ELEMENTOR;
				/* translators: %1$s: the name of the page or post. */
				return sprintf( __( '“%1$s” stays on the copy: one of its elements is switched off in Elementor on the live site. Switch it on there, then click Put this state live again.', 'alphabridge-mcp' ), $name );
			case 'post:builder_site':
				return __( 'This page is built with Elementor and does not go live with the click, because Elementor is not active in the same version on both sites. The other changes are not affected. Please make sure Elementor is active on the copy and on the live site, in the same version, then click Put this state live again.', 'alphabridge-mcp' );
			case 'post:builder':
			case 'post:builder_design':
			case 'post:builder_text':
				$builder = AB_MCP_Builders::signature( 'post:builder' === $lock ? (string) ( $facts['builder'] ?? '' ) : 'elementor' );
				if ( isset( $builder['name'] ) ) {
					$way = AB_MCP_Put_Live_Way::PIECE;
					/* translators: %s: the name of a page builder, e.g. Elementor or Divi. */
					return sprintf( __( 'This page is built with %s and does not go live with the click, because it could look different there than on the copy. The other changes are not affected. Please add or change this page directly on the live site.', 'alphabridge-mcp' ), $builder['name'] );
				}
		}
		// The field by the name the person knows, where the plugin that made it has one.
		$field = (string) ( $facts['label'] ?? $facts['field'] ?? '' );
		if ( '' !== $field && isset( $facts['apart'] ) ) {
			// Without the name of the page: every page with this field stands under the one sentence.
			/* translators: %s: the name of the field. ACF → Tools: the menu of Advanced Custom Fields, as the plugin names it in this language. */
			return sprintf( __( 'The copy and the live site read the field “%s” of Advanced Custom Fields differently, so this stays on the copy. Bring AlphaBridge to the same version on both sites. If it is the same already: Advanced Custom Fields must be active on both sites, with the same field group: export it under ACF → Tools on the site where it is up to date (usually the copy) and import it on the other one. The import replaces the group there, so if it has changes of its own, export it first. Then click Put this state live again.', 'alphabridge-mcp' ), $field );
		}
		if ( in_array( $lock, array( 'post:field_unmapped', '*:possible_reference' ), true ) && 'post' === ( $facts['space'] ?? null ) && isset( $facts['field'] ) && ! $new ) {
			$way = AB_MCP_Put_Live_Way::PIECE;
			/* translators: 1: the name of the page, post or image, 2: the name of the field. */
			return sprintf( __( '"%1$s" was not changed on the live site. Its field "%2$s" could point to the wrong image or page there, so everything stayed as it is. Please make this change directly on the live site.', 'alphabridge-mcp' ), $name, $field );
		}
		if ( '*:meta_refused' === $lock && isset( $facts['field'] ) && ! $new ) {
			$way = AB_MCP_Put_Live_Way::PIECE;
			/* translators: 1: the name of the page, post or image, 2: the name of the field. */
			return sprintf( __( '"%1$s" was not changed on the live site. A plugin there protects the field "%2$s", so everything stayed as it is. Please make this change directly on the live site.', 'alphabridge-mcp' ), $name, $field );
		}
		$way = AB_MCP_Put_Live_Way::PIECE;
		return __( 'This page does not go live with the click, because it contains something a click does not take over. The other changes are not affected. Please add or change this page directly on the live site.', 'alphabridge-mcp' );
	}
}
