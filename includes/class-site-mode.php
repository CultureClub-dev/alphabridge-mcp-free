<?php
/**
 * Write access for AI assistants: the main switch of the site.
 *
 * Out of the box write access is off and AlphaBridge MCP only reads, and only
 * the ordinary things: content, media, terms, comments, settings and how the
 * site is built. With write access off («read», the slug of before), every
 * tool that AB_MCP_Tool_Registry::is_read_only() does not classify as reading
 * is refused, and so is every reading tool marked Mighty
 * (AB_MCP_Tool_Registry::is_mighty(), the readers of code, files, the
 * database or logs among them), whatever its switch says and whatever the
 * connection's access level allows. It holds for every connection alike:
 * Claude, ChatGPT, Cursor and any other client.
 *
 * Write access on («full») lets the switched-on tools run, the powerful ones
 * included. An administrator switches it on only by ticking one box: that
 * the AI can change the site at once, at the owner's own risk, and that not
 * everything can be undone; without a paid licence the same box agrees to
 * the Terms of Use (terms_required()). Switching it on switches every tool,
 * and through ab_mcp_reset_switches every item of an add-on, on
 * (switch_to_full()). Switching it off needs no confirmation. A staging copy
 * made with «Make a staging copy» comes with it on: the same box, ticked
 * before that click, is the agreement for the copy (arrive()).
 *
 * The interface calls the two states «write access off (read only)» and
 * «write access on (full power)» (label()); the slugs, the option and this
 * class's methods keep the names Read and Full they had in 4.4.0, so add-ons
 * and stored records stay valid.
 *
 * The state lives in the plugin's own option (AB_MCP_Settings::OPT_OPTIONS,
 * key 'site_mode'), so it is per site on a multisite network. Anything stored
 * there other than exactly 'full' reads as write access off: a mistake never
 * widens what assistants may do.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Site_Mode
 */
class AB_MCP_Site_Mode {

	const READ = 'read';
	const FULL = 'full';

	/**
	 * Key of the mode in AB_MCP_Settings::OPT_OPTIONS.
	 */
	const KEY = 'site_mode';

	/**
	 * Key of the record of the last confirmation of Full in
	 * AB_MCP_Settings::OPT_OPTIONS (see confirmation()).
	 */
	const KEY_CONFIRMATION = 'full_confirmation';

	/**
	 * Option with the agreement before «Make a staging copy» (see
	 * copy_consent()). One record: the next click replaces it. A row of its
	 * own, not autoloaded, not a key of AB_MCP_Settings::OPT_OPTIONS: saving
	 * it never writes the settings, so it can never write back an older
	 * site_mode over a switch-off at the same moment (A3 of Codex at the
	 * end of O1).
	 */
	const OPT_COPY_CONSENT = 'ab_mcp_copy_consent';

	/**
	 * Version of the wording an administrator agrees to when switching write
	 * access on (checkbox_text(), notice_text() and terms_text()). The record
	 * names the version shown, so raise this whenever an English text
	 * changes; a form loaded under an older version is then refused instead
	 * of recorded as agreement to a text that was not on the screen. A test
	 * ties this number to the English wording.
	 *
	 * Version 1 was the notice of 4.4.0 («Full … can be destructive»),
	 * version 2 the one of 4.5.0 with one box («Understood: …»). Version 3
	 * (4.6.0) had a notice and two boxes, the second for the Terms of Use.
	 * Version 4 has one box (decision Thomas 18.12.2026): the agreement to
	 * the Terms of Use, except with a paid licence, and the risk in one
	 * sentence, with the lines about statutory rights and the backup under
	 * it (the second: decision Thomas 18.12.2026 23:54:07); the same box
	 * stands before «Make a staging copy», for «the copy» (copy_checkbox_text()).
	 * A record of
	 * an earlier version stays valid: nobody has to switch again after the
	 * update, and the record keeps the wording of its time.
	 *
	 * The wording comes from wordings(), not from gettext, so a language pack
	 * cannot change it; the record still holds the wording shown and its
	 * hash (notice_hash()).
	 */
	const NOTICE_VERSION = '4';

	/**
	 * The version of the Terms of Use the box agrees to: the date of that
	 * version on the website, as YYYY-MM-DD. The text of the box names it,
	 * so raise both together, with NOTICE_VERSION, and only when the website
	 * publishes the new version; it keeps every earlier one at an address of
	 * its own (terms 12.4).
	 */
	const TERMS_VERSION = '2026-10-07';

	/**
	 * Where the Terms of Use are: one page with the English version and,
	 * under #de, the German one. Both are equally binding.
	 */
	const TERMS_URL = 'https://alphabridge-mcp.com/terms';

	/**
	 * How write access came on, in the record of the confirmation: confirmed
	 * with the box on the settings page, set by code (a provisioning script, a
	 * test site), where nobody ticked anything, or by a staging copy itself as
	 * it connected, with the box before «Make a staging copy» (arrive()).
	 */
	const SOURCE_FORM = 'settings_form';
	const SOURCE_CODE = 'code';
	const SOURCE_COPY = 'staging_copy';

	/**
	 * Option with the history of the switch: every switch on or off,
	 * oldest first, at most HISTORY_MAX. The record of the last confirmation
	 * is replaced by the next one, and the log keeps 200 entries of every
	 * kind and can be cleared; this keeps the earlier switches, and «Clear
	 * log» leaves it alone. Its own option, not autoloaded: nothing reads it
	 * on an ordinary request.
	 */
	const OPT_HISTORY = 'ab_mcp_mode_history';
	const HISTORY_MAX = 20;

	/**
	 * The state of this site: self::FULL with write access on, self::READ
	 * with it off. After a push the pair proves, write access that came
	 * along with the staging copy reads off until it is switched on here:
	 * its confirmation must carry the mark of this site and the push
	 * (AB_MCP_Settings::applies_here(), carried_over()).
	 *
	 * @return string self::READ or self::FULL.
	 */
	public static function get() {
		if ( self::FULL !== AB_MCP_Settings::get( self::KEY, self::READ ) ) {
			return self::READ;
		}
		return AB_MCP_Settings::applies_here( AB_MCP_Settings::get( self::KEY_CONFIRMATION, null ) ) ? self::FULL : self::READ;
	}

	/**
	 * Is write access stored on, but came along with the staging copy, so
	 * that it does not apply here (get())? The card «AI Connection» says so.
	 *
	 * @return bool
	 */
	public static function carried_over() {
		return self::FULL === AB_MCP_Settings::get( self::KEY, self::READ ) && ! self::is_full();
	}

	/**
	 * Is write access on?
	 *
	 * @return bool
	 */
	public static function is_full() {
		return self::FULL === self::get();
	}

	/**
	 * May a tool run in the current state? With write access on, yes; with
	 * it off only when runs_in_read() says so. The tool's own switch and the
	 * token scope are checked separately.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return bool
	 */
	public static function allows( $name, array $def ) {
		return self::is_full() || self::runs_in_read( $name, $def );
	}

	/**
	 * Does a tool run with write access off? Only a tool the registry
	 * classifies as reading (an unknown tool counts as writing) and that is
	 * not marked Mighty. A Mighty reader writes nothing, but what it reads —
	 * code, files, the database, logs, credentials — is what the site owner
	 * opens with write access, not what «read only» promises.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition.
	 * @return bool
	 */
	public static function runs_in_read( $name, array $def ) {
		return AB_MCP_Tool_Registry::is_read_only( (string) $name, $def ) && ! AB_MCP_Tool_Registry::is_mighty( $def );
	}

	/**
	 * The answer to a tool that is refused because write access is off. It
	 * says why — the tool writes, or it is one of the readers that run only
	 * with write access on — and the way, with a direct link to the switch
	 * (AB_MCP_Guidance::compose()): an administrator switches write access on
	 * at the top of AlphaBridge → AI Connection, at the site owner's own risk.
	 * It does not say what a Mighty reader reads: wp_get_user_meta reads
	 * profile fields, not code, files, the database, logs or credentials.
	 *
	 * @param string $name Tool name.
	 * @param array  $def  Tool definition; without one the name decides, as
	 *                     in AB_MCP_Tool_Registry::is_read_only().
	 * @return WP_Error Code ab_mcp_read_mode.
	 */
	public static function refusal( $name, array $def = array() ) {
		$reason = AB_MCP_Tool_Registry::is_read_only( (string) $name, $def )
			/* translators: %s: tool name */
			? sprintf( __( 'Write access is off on this site, so the tool "%s" did not run: it is one of the reading tools that run only with write access on.', 'alphabridge-mcp' ), (string) $name )
			/* translators: %s: tool name */
			: sprintf( __( 'Write access is off on this site, so the tool "%s" did not run: it changes the site, and with write access off AI assistants only read.', 'alphabridge-mcp' ), (string) $name );
		return new WP_Error(
			'ab_mcp_read_mode',
			AB_MCP_Guidance::compose( $reason, self::way_text(), AB_MCP_Guidance::settings_url( 'ab-mode' ) )
		);
	}

	/**
	 * What the person does to switch write access on, in one sentence: who,
	 * where, and that it is at the site owner's own risk.
	 *
	 * @return string
	 */
	public static function way_text() {
		return __( 'To allow it, an administrator can switch on write access at the top of AlphaBridge → AI Connection and confirm the notice there; that is at the site owner\'s own risk, and a current backup is advised.', 'alphabridge-mcp' );
	}

	/**
	 * The name of a state, for the settings page: «Write access off (read
	 * only)» or «Write access on (full power)».
	 *
	 * @param string $mode self::READ or self::FULL.
	 * @return string
	 */
	public static function label( $mode ) {
		return self::FULL === $mode ? _x( 'Write access on (full power)', 'site mode', 'alphabridge-mcp' ) : _x( 'Write access off (read only)', 'site mode', 'alphabridge-mcp' );
	}

	/**
	 * The box and the two lines under it, in the wording the Terms of Use
	 * describe (4.3, 1.7): English, and German as du and as Sie.
	 *
	 * terms: the sentence that agrees to the Terms of Use in the version
	 * TERMS_VERSION; it opens the box where terms_required(). risk: the rest
	 * of the box, what switching on means; on a staging site risk_copy says
	 * «this copy» instead of «this site», and before «Make a staging copy»
	 * risk_before says «the copy». rights: the line under the box,
	 * that statutory rights and the liability rules of the terms remain
	 * unaffected, so «at my own risk» reads as the decision it is and not as
	 * a waiver (terms 10.6). Thomas approved the English and German wording
	 * on 18.12.2026 (recommendation A of question F2); the line under the box
	 * keeps the German of the notice of version 3. backup: the second line
	 * under it, the clause about the backup of the box of version 3 as a
	 * sentence of its own, «and» left out (decision Thomas 18.12.2026
	 * 23:54:07, option A).
	 *
	 * They are declarations an administrator makes, so they come from here
	 * and never from gettext: a language pack from translate.wordpress.org
	 * wins over the bundled translations and could change what is agreed to,
	 * and these texts are not in any gettext call, so no language pack has
	 * them. The Terms of Use exist in English and German only; every other
	 * language shows English (wording_key()).
	 *
	 * The box states no fact («read», «understood», «I have a backup»): a
	 * confirmation of a fact in pre-formulated terms is void (§ 309 Nr. 12
	 * lit. b BGB).
	 *
	 * Changing a text here means raising NOTICE_VERSION, and the date in
	 * «terms» is TERMS_VERSION.
	 *
	 * @return array<string,array{terms:string,risk:string,risk_copy:string,risk_before:string,rights:string,backup:string}>
	 */
	private static function wordings() {
		$terms  = 'Ich bin mit den Nutzungsbedingungen (Fassung vom 7. Oktober 2026) einverstanden.';
		$risk   = 'Meine KI kann diese Website sofort ändern, auf mein eigenes Risiko; nicht alles lässt sich rückgängig machen.';
		$copy   = 'Meine KI kann diese Kopie sofort ändern, auf mein eigenes Risiko; nicht alles lässt sich rückgängig machen.';
		$before = 'Meine KI kann die Kopie sofort ändern, auf mein eigenes Risiko; nicht alles lässt sich rückgängig machen.';
		$backup = 'Für ein aktuelles Backup sorge ich selbst.';
		return array(
			'en'     => array(
				'terms'       => 'I agree to the Terms of Use (version of 7 October 2026).',
				'risk'        => 'My AI can change this site at once, at my own risk; not everything can be undone.',
				'risk_copy'   => 'My AI can change this copy at once, at my own risk; not everything can be undone.',
				'risk_before' => 'My AI can change the copy at once, at my own risk; not everything can be undone.',
				'rights'      => 'Your statutory rights and the liability rules of the Terms of Use remain unaffected.',
				'backup'      => 'Keeping a current backup is up to me.',
			),
			'de_sie' => array(
				'terms'       => $terms,
				'risk'        => $risk,
				'risk_copy'   => $copy,
				'risk_before' => $before,
				'rights'      => 'Ihre gesetzlichen Rechte und die Haftungsregeln der Nutzungsbedingungen bleiben unberührt.',
				'backup'      => $backup,
			),
			'de_du'  => array(
				'terms'       => $terms,
				'risk'        => $risk,
				'risk_copy'   => $copy,
				'risk_before' => $before,
				'rights'      => 'Deine gesetzlichen Rechte und die Haftungsregeln der Nutzungsbedingungen bleiben unberührt.',
				'backup'      => $backup,
			),
		);
	}

	/**
	 * Which wording of wordings() a locale gets: German addresses the reader
	 * as du in de_DE, de_AT and every …_informal locale, as Sie in every
	 * other German one (de_DE_formal, de_CH, …), the way the bundled
	 * translations do; any other language reads English. No German text here
	 * has an ß, so Swiss German needs no wording of its own.
	 *
	 * @param string $locale A WordPress locale such as de_CH.
	 * @return string 'en', 'de_du' or 'de_sie'.
	 */
	public static function wording_key( $locale ) {
		$locale = (string) $locale;
		if ( 'de' !== $locale && 0 !== strpos( $locale, 'de_' ) ) {
			return 'en';
		}
		if ( in_array( $locale, array( 'de_DE', 'de_AT' ), true ) || '_informal' === substr( $locale, -9 ) ) {
			return 'de_du';
		}
		return 'de_sie';
	}

	/**
	 * The locale of the person in front of the settings page.
	 *
	 * @return string
	 */
	private static function viewer_locale() {
		return (string) ( function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale() );
	}

	/**
	 * One text of wordings() in the viewer's language.
	 *
	 * @param string $part 'terms', 'risk', 'risk_copy', 'risk_before', 'rights' or 'backup'.
	 * @return string
	 */
	private static function wording( $part ) {
		$all = self::wordings();
		return $all[ self::wording_key( self::viewer_locale() ) ][ $part ];
	}

	/**
	 * The two small lines under the box, each shown as a line of its own:
	 * statutory rights and the liability rules of the Terms of Use remain
	 * unaffected, and keeping a current backup is up to the administrator.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function notice_lines() {
		return array( self::wording( 'rights' ), self::wording( 'backup' ) );
	}

	/**
	 * The lines under the box (notice_lines()), one per line, as the hash
	 * and the record hold them. Versioned by NOTICE_VERSION.
	 *
	 * @return string
	 */
	public static function notice_text() {
		return implode( "\n", self::notice_lines() );
	}

	/**
	 * The text of the one box, as this site shows it: the sentence of
	 * terms_text() first where terms_required(), then what switching on
	 * means, for «this copy» on a confirmed staging site and «this site»
	 * otherwise. Required to switch on. Versioned by NOTICE_VERSION.
	 *
	 * @return string
	 */
	public static function checkbox_text() {
		$risk = self::wording( AB_MCP_Staging::ROLE_STAGING === AB_MCP_Staging::role() ? 'risk_copy' : 'risk' );
		return self::terms_required() ? self::terms_text() . ' ' . $risk : $risk;
	}

	/**
	 * The text of the one box before «Make a staging copy» (H3 of O1): the
	 * sentence of terms_text() first where terms_required(), then what the
	 * copy means for «the copy». Required to prepare a copy. Versioned by
	 * NOTICE_VERSION, held by copy_notice_hash().
	 *
	 * @return string
	 */
	public static function copy_checkbox_text() {
		$risk = self::wording( 'risk_before' );
		return self::terms_required() ? self::terms_text() . ' ' . $risk : $risk;
	}

	/**
	 * The sentence of the box that agrees to the Terms of Use in the version
	 * TERMS_VERSION. The box carries it only without a paid licence
	 * (terms_required()). Versioned by NOTICE_VERSION.
	 *
	 * @return string
	 */
	public static function terms_text() {
		return self::wording( 'terms' );
	}

	/**
	 * The address of the Terms of Use in the viewer's language: the German
	 * version for German, the English one otherwise.
	 *
	 * @return string
	 */
	public static function terms_url() {
		return 'en' === self::wording_key( self::viewer_locale() ) ? self::TERMS_URL : self::TERMS_URL . '#de';
	}

	/**
	 * Does switching write access on need the agreement to the Terms of Use,
	 * the first sentence of the box? Yes, unless the site has a valid paid
	 * licence: the edition the Pro add-on reports through
	 * ab_mcp_site_edition, which is 'pro' or 'agency' only while its licence
	 * is active and not expired. Such a customer agreed to the terms when
	 * buying; a new version of them must not lock a paid feature (terms 12.2
	 * and 12.5), so there the box does not carry that sentence. A trial of
	 * Pro without an active licence ('trial') bought nothing, so for it, as
	 * for every other value, the box carries it.
	 *
	 * @return bool
	 */
	public static function terms_required() {
		$edition = apply_filters( 'ab_mcp_site_edition', 'free' );
		return ! ( is_string( $edition ) && in_array( $edition, array( 'pro', 'agency' ), true ) );
	}

	/**
	 * Did the switch-on of a record agree to the Terms of Use in this
	 * plugin? Records of notice versions 1 and 2 and switches by code did not.
	 *
	 * @param array|null $record A record of confirmation(); null for the one in force.
	 * @return bool
	 */
	public static function terms_agreed( $record = null ) {
		$record = null === $record ? self::confirmation() : $record;
		return is_array( $record ) && ! empty( $record['terms_agreed'] ) && '' !== (string) ( $record['terms_version'] ?? '' );
	}

	/**
	 * Is write access on without an agreement to the Terms of Use where one
	 * is needed? Then the settings page says once that it will be asked for
	 * the next time write access is switched on; write access stays on
	 * (decision 07.10.2026: a notice, no pause).
	 *
	 * @return bool
	 */
	public static function terms_pending() {
		return self::is_full() && self::terms_required() && ! self::terms_agreed();
	}

	/**
	 * A hash of the wording as the administrator sees it, in the current
	 * language, edition and role of the site: sha256 of notice_text(),
	 * checkbox_text() and shown_terms_text(), each on its own line. The form
	 * carries it, and handle_site_mode() switches only while it still
	 * matches, so the record names exactly the wording on the screen; a form
	 * loaded before the licence or the role changed is refused.
	 *
	 * @return string 64 hex characters.
	 */
	public static function notice_hash() {
		return hash( 'sha256', self::notice_text() . "\n" . self::checkbox_text() . "\n" . self::shown_terms_text() );
	}

	/**
	 * The sentence about the Terms of Use as the box shows it: terms_text()
	 * where terms_required(), '' where the box does not carry it.
	 *
	 * @return string
	 */
	private static function shown_terms_text() {
		return self::terms_required() ? self::terms_text() : '';
	}

	/**
	 * notice_hash() for the box before «Make a staging copy»: sha256 of
	 * notice_text(), copy_checkbox_text() and shown_terms_text(), each on
	 * its own line. Its form carries it, and AB_MCP_Admin::handle_staging_copy()
	 * prepares only while it still matches.
	 *
	 * @return string 64 hex characters.
	 */
	public static function copy_notice_hash() {
		return hash( 'sha256', self::notice_text() . "\n" . self::copy_checkbox_text() . "\n" . self::shown_terms_text() );
	}

	/**
	 * Record the agreement given with the box before «Make a staging copy»,
	 * bound to no copy yet (until 0), and note it in the log (B1 of O1, step
	 * 2): who, when, the version and the wording shown, the language, the
	 * edition, and whether it agreed to the Terms of Use (as with write
	 * access, only where the box carried them). It replaces the record of
	 * an earlier click, so an agreement never carries over to a new copy.
	 * The caller has checked the capability, the nonce, the box and that the
	 * form showed the wording in force (copy_notice_hash()).
	 *
	 * @param int $user_id The administrator who ticked the box.
	 * @return array|null The record, or null where it did not read back
	 *                    (the database refused the write); then nothing is
	 *                    to be prepared.
	 */
	public static function record_copy_consent( $user_id ) {
		$user_id = (int) $user_id;
		$edition = apply_filters( 'ab_mcp_site_edition', 'free' );
		$agreed  = self::terms_required();
		$record  = array(
			'user_id'        => $user_id,
			'user_login'     => self::login_of( $user_id ),
			'time'           => time(),
			'notice_version' => self::NOTICE_VERSION,
			'plugin_version' => defined( 'AB_MCP_VERSION' ) ? AB_MCP_VERSION : '',
			'locale'         => (string) ( function_exists( 'get_user_locale' ) ? get_user_locale( $user_id ) : get_locale() ),
			'edition'        => is_string( $edition ) ? $edition : 'free',
			'terms_agreed'   => $agreed,
			'terms_version'  => $agreed ? self::TERMS_VERSION : '',
			'notice_hash'    => self::copy_notice_hash(),
			'notice_text'    => self::notice_text(),
			'checkbox_text'  => self::copy_checkbox_text(),
			'terms_text'     => self::shown_terms_text(),
			'terms_url'      => self::terms_url(),
			'until'          => 0,
			'preparation'    => '',
		);
		if ( ! self::store_copy_consent( $record ) ) {
			return null;
		}
		AB_MCP_Audit_Log::record(
			'staging_copy',
			array(),
			'ok',
			sprintf(
				'Agreement before a staging copy by %1$s (user %2$d) on the page AlphaBridge → Staging; notice version %3$s, wording sha256 %4$s; %5$s; locale %6$s; not bound to a copy yet.',
				'' !== $record['user_login'] ? $record['user_login'] : '?',
				$user_id,
				$record['notice_version'],
				$record['notice_hash'],
				$agreed ? 'terms of use ' . self::TERMS_VERSION . ' agreed' : 'terms of use not agreed (' . $record['edition'] . ')',
				$record['locale']
			)
		);
		return $record;
	}

	/**
	 * Bind the agreement record_copy_consent() stored to the preparation
	 * AB_MCP_Sync_Copy::prepare() made right after it (B1 of O1, step 4),
	 * under the lock of the preparation (AB_MCP_Sync_Copy::OPTION_LOCK,
	 * waited for as take() of the copy does), so no other preparation
	 * comes between the reading and the writing (A2 of Codex at the end of
	 * O1). Under it the secret that stands is read past every cache; only
	 * where it ends at the end prepare() returned to this request and was
	 * prepared by the person who agreed, the agreement is bound to that end
	 * and to a mark of that secret (preparation_mark()): two preparations
	 * of one second share their end, never their secret. Where another
	 * preparation stands now (a later click, or another person), its own
	 * request binds it, and this one binds nothing; a double click of the
	 * same person within one second is one agreement to the same wording,
	 * bound to the preparation that stands. Where the lock is not free, the
	 * secret does not read or the write does not read back, the agreement
	 * stays unbound and holds for no copy (the log says so).
	 *
	 * @param array $record What record_copy_consent() gave.
	 * @param int   $until  The end of the preparation prepare() returned.
	 * @return bool Whether it is bound.
	 */
	public static function bind_copy_consent( array $record, $until ) {
		$bound = false;
		$lock  = null;
		if ( class_exists( 'AB_MCP_Sync_Order' ) && class_exists( 'AB_MCP_Sync_Copy' ) ) {
			$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Copy::OPTION_LOCK, AB_MCP_Sync_Copy::LOCK_TTL );
			for ( $look = 1; null === $lock && $look < AB_MCP_Sync_Copy::LOCK_LOOKS; $look++ ) {
				usleep( 200000 );
				$lock = AB_MCP_Sync_Order::lock( AB_MCP_Sync_Copy::OPTION_LOCK, AB_MCP_Sync_Copy::LOCK_TTL );
			}
		}
		if ( null !== $lock ) {
			try {
				$bound = self::bind_copy_consent_locked( $record, (int) $until );
			} finally {
				AB_MCP_Sync_Order::unlock( AB_MCP_Sync_Copy::OPTION_LOCK, $lock );
			}
		}
		if ( ! $bound ) {
			AB_MCP_Audit_Log::record( 'staging_copy', array(), 'error', 'The agreement before the staging copy could not be bound to its preparation; it holds for no copy.' );
		}
		return $bound;
	}

	/**
	 * bind_copy_consent() under the lock: the secret that stands, read past
	 * every cache, must end at $until and be prepared by the person who
	 * agreed; then the record with that end and the mark of the secret is
	 * written and read back.
	 *
	 * @param array $record What record_copy_consent() gave.
	 * @param int   $until  The end of the preparation prepare() returned.
	 * @return bool
	 */
	private static function bind_copy_consent_locked( array $record, $until ) {
		$row  = AB_MCP_Sync_Order::row_read( AB_MCP_Sync_Copy::OPTION_SECRET );
		$prep = is_string( $row ) ? maybe_unserialize( $row ) : null;
		if ( $until < 1 || ! is_array( $prep ) || ! isset( $prep['secret'], $prep['until'], $prep['user_id'] ) || ! is_string( $prep['secret'] ) || '' === $prep['secret'] ) {
			return false;
		}
		if ( $until !== $prep['until'] || (int) $record['user_id'] !== $prep['user_id'] ) {
			return false;
		}
		$record['until']       = $until;
		$record['preparation'] = self::preparation_mark( $prep['secret'] );
		return self::store_copy_consent( $record );
	}

	/**
	 * The mark of a preparation in the record of the agreement: an HMAC of
	 * a fixed text with its secret, so the record names exactly one
	 * preparation and keeps nothing the secret could be read from.
	 *
	 * @param string $secret The secret of the preparation.
	 * @return string 64 hex characters.
	 */
	private static function preparation_mark( $secret ) {
		return hash_hmac( 'sha256', 'ab-copy-consent/1', (string) $secret );
	}

	/**
	 * The agreement before «Make a staging copy» (record_copy_consent()),
	 * or null where there is none. With $until, only the agreement bound to
	 * the preparation that ends then and has $secret.
	 *
	 * The copy switches its write access on (arrive()) only with
	 * copy_consent( $until, $secret ) of the preparation it reported with,
	 * never with an unbound one (until 0) or one of
	 * another preparation, of the same second included. The record lives in
	 * an option of this site, so a copy of the database carries it along;
	 * end and secret of its own preparation are what tell it apart.
	 *
	 * @param int|null $until  The end of a preparation; null for the record as it is.
	 * @param string   $secret The secret of that preparation.
	 * @param mixed    $record The record, where the caller read its row; null reads it.
	 * @return array|null
	 */
	public static function copy_consent( $until = null, $secret = '', $record = null ) {
		$record = null === $record ? get_option( self::OPT_COPY_CONSENT, null ) : $record;
		if ( ! is_array( $record ) || empty( $record['time'] ) ) {
			return null;
		}
		if ( null === $until ) {
			return $record;
		}
		$mark = is_string( $record['preparation'] ?? null ) ? $record['preparation'] : '';
		if ( (int) $until < 1 || (int) ( $record['until'] ?? 0 ) !== (int) $until || '' === $mark || ! is_string( $secret ) || '' === $secret ) {
			return null;
		}
		return hash_equals( $mark, self::preparation_mark( $secret ) ) ? $record : null;
	}

	/**
	 * Write the agreement into its own row, not autoloaded, and read it
	 * back.
	 *
	 * @param array $record The record.
	 * @return bool Whether it reads back as written.
	 */
	private static function store_copy_consent( array $record ) {
		update_option( self::OPT_COPY_CONSENT, $record, false );
		return get_option( self::OPT_COPY_CONSENT, null ) === $record;
	}

	/**
	 * The sentence of the consent screen about the main switch: whatever
	 * access level the connection gets, the switch on the site decides
	 * whether assistants may write. With write access off it says that the
	 * connection reads only until an administrator switches it on, so
	 * approving does not suggest the connection can write.
	 *
	 * @return string
	 */
	public static function consent_text() {
		if ( self::is_full() ) {
			return __( 'Whatever access level you choose, the switch for write access on this site decides whether AI assistants may write; it is on right now.', 'alphabridge-mcp' );
		}
		return __( 'Whatever access level you choose, the switch for write access on this site decides whether AI assistants may write; it is off right now, so the connection only reads until an administrator switches it on at the top of AlphaBridge → AI Connection.', 'alphabridge-mcp' );
	}

	/**
	 * The sentence the server instructions carry while write access is off,
	 * so an assistant knows before its first call why writing, and the
	 * readers of code, files, the database, logs or credentials, fail, and
	 * that it should lead the person to the switch. It names those readers by
	 * what they read and that they run only with write access on, as their
	 * refusal does; no marking in tools/list stands for them.
	 *
	 * Not translated: the instructions are written for the assistant, in
	 * the language of the rest of them.
	 *
	 * @return string
	 */
	public static function instructions_sentence() {
		return 'WRITE ACCESS IS OFF: AlphaBridge MCP only reads on this site, so every tool that creates, changes or deletes, and every reading tool that runs only with write access on (the readers of code, files, the database, logs or credentials), is refused until an administrator switches on write access at the top of AlphaBridge → AI Connection (' . AB_MCP_Guidance::settings_url( 'ab-mode' ) . '); when the person asks for a change, tell them that kindly and where the switch is.';
	}

	/**
	 * The record of the last switch-on of write access, or null when there
	 * is none:
	 * user_id, user_login, time (Unix, UTC), notice_version, plugin_version,
	 * locale, source (SOURCE_FORM, SOURCE_CODE or SOURCE_COPY), edition (what
	 * ab_mcp_site_edition reported), terms_agreed and terms_version (the
	 * version of the Terms of Use agreed to, '' for none); switched on the
	 * settings page, also notice_hash, notice_text, checkbox_text, terms_text
	 * and terms_url, the wording on the screen and the address it linked.
	 * Under version 4 notice_text is the two lines under the box, checkbox_text
	 * the box, and terms_text its sentence about the terms, '' where the box
	 * did not carry it (a paid licence). With SOURCE_COPY all of this is what
	 * the person agreed to on the live site, with its wording, and agreed the
	 * time they did; time is when it went on here.
	 *
	 * It stays when write access goes off again: it documents who agreed to
	 * the notice last, and the next switch-on replaces it. The earlier ones
	 * are in history(). A record of notice version 1 (4.4.0) or 2 (4.5.0)
	 * stays as valid as one of the version in force; it has no terms fields.
	 *
	 * @return array|null
	 */
	public static function confirmation() {
		$record = AB_MCP_Settings::get( self::KEY_CONFIRMATION, null );
		return is_array( $record ) && ! empty( $record['time'] ) ? $record : null;
	}

	/**
	 * The history of the switch, oldest first: one entry per switch, with
	 * mode ('full' or 'read'), user_id, user_login, time and source, and for
	 * a switch-on the rest of its record (see confirmation()).
	 *
	 * @return array<int,array>
	 */
	public static function history() {
		$history = get_option( self::OPT_HISTORY, array() );
		return is_array( $history ) ? array_values( array_filter( $history, 'is_array' ) ) : array();
	}

	/**
	 * «Write access on since <date> · confirmed by <account> · every
	 * connection keeps its access level» with write access on, from the record
	 * of the confirmation; '' with it off. The date is the site's date and
	 * time in the form of the admin's language («2026-10-02 13:22», German
	 * «02.10.2026, 13:22»), like every other date on the settings page. Switched on
	 * by a copy itself (SOURCE_COPY) it names who agreed before it was made;
	 * by code it says so, and that nobody confirmed it on this page; on
	 * without any record (written straight into the option) it says that no
	 * confirmation is recorded.
	 *
	 * @return string Unescaped text.
	 */
	public static function full_since_text() {
		if ( ! self::is_full() ) {
			return '';
		}
		$record = self::confirmation();
		if ( null === $record ) {
			return __( 'Write access is on; no confirmation on this page is recorded for it.', 'alphabridge-mcp' );
		}
		/* translators: date and time format for PHP date(), as on the settings page; see https://www.php.net/manual/datetime.format.php */
		$date   = wp_date( _x( 'Y-m-d H:i', 'date and time format', 'alphabridge-mcp' ), (int) $record['time'] );
		$date   = is_string( $date ) ? $date : '—';
		$source = $record['source'] ?? '';
		if ( ! in_array( $source, array( self::SOURCE_FORM, self::SOURCE_COPY ), true ) ) {
			/* translators: %s: date and time. */
			return sprintf( __( 'Write access on since %s · set by code, not confirmed on this page · every connection keeps its access level', 'alphabridge-mcp' ), $date );
		}
		$login = isset( $record['user_login'] ) && '' !== (string) $record['user_login'] ? (string) $record['user_login'] : '#' . (int) ( $record['user_id'] ?? 0 );
		if ( self::SOURCE_COPY === $source ) {
			/* translators: 1: date and time, 2: user name of the administrator who agreed. */
			return sprintf( __( 'Write access on since %1$s · agreed by %2$s before the copy was made · every connection keeps its access level', 'alphabridge-mcp' ), $date, $login );
		}
		/* translators: 1: date and time, 2: user name of the administrator who confirmed. */
		return sprintf( __( 'Write access on since %1$s · confirmed by %2$s · every connection keeps its access level', 'alphabridge-mcp' ), $date, $login );
	}

	/**
	 * Switch write access on and record who switched, when, which version of
	 * the notice was in force, under which plugin version and how: in the
	 * option (confirmation()), in the history (history()) and in the log.
	 *
	 * Switching on switches everything on: every tool (saved switches, the
	 * rule for switches saved before 4.4.0 and 'mighty_since' no longer
	 * apply, AB_MCP_Settings::switch_all_tools_on()) and, through the action
	 * ab_mcp_reset_switches, every item of an add-on (the Pro add-on's
	 * abilities of other plugins). An administrator can switch single ones off
	 * under Single tools afterwards; that holds until write access is switched
	 * on the next time. An update alone resets nothing.
	 *
	 * Only a switch from off to on is a switch-on. Called while write access
	 * is already on (a second click from an old tab, a script that runs
	 * twice), it changes nothing and returns the record in force (an empty
	 * array where there is none): what an administrator switched off under
	 * Single tools since stays off, and «on since» keeps its date.
	 *
	 * The caller has checked the capability and the nonce; for SOURCE_FORM
	 * also the box, and that the form showed the wording in force
	 * (notice_hash()), and the record then holds that wording. It is public
	 * so that code an administrator runs on purpose (a provisioning script, a
	 * test site) can switch too; that is SOURCE_CODE, the default, and the
	 * settings page then says that nobody confirmed it there. Code never
	 * agrees to the Terms of Use (terms 1.7): $terms counts only with
	 * SOURCE_FORM. In this plugin only AB_MCP_Admin::handle_site_mode()
	 * calls it.
	 *
	 * @param int    $user_id The administrator who switched.
	 * @param string $source  SOURCE_FORM or SOURCE_CODE; anything else is code.
	 * @param bool   $terms   The ticked box carried the sentence of the Terms of Use: agreement to them.
	 * @return array The record; the one in force when write access was on.
	 */
	public static function switch_to_full( $user_id, $source = self::SOURCE_CODE, $terms = false ) {
		if ( self::is_full() ) {
			$now = self::confirmation();
			return null !== $now ? $now : array();
		}
		$user_id = (int) $user_id;
		$source  = self::SOURCE_FORM === $source ? self::SOURCE_FORM : self::SOURCE_CODE;
		$agreed  = self::SOURCE_FORM === $source && true === $terms;
		$login   = self::login_of( $user_id );
		$locale  = function_exists( 'get_user_locale' ) ? get_user_locale( $user_id ) : get_locale();
		// The time first, then the filter, as the record took them before
		// (Codex on #156-B1, B1: a slow filter must not move the time).
		$time    = time();
		$edition = apply_filters( 'ab_mcp_site_edition', 'free' );
		$record  = array(
			'user_id'        => $user_id,
			'user_login'     => $login,
			'time'           => $time,
			'notice_version' => self::NOTICE_VERSION,
			'plugin_version' => defined( 'AB_MCP_VERSION' ) ? AB_MCP_VERSION : '',
			'locale'         => (string) $locale,
			'source'         => $source,
			'edition'        => is_string( $edition ) ? $edition : 'free',
			'terms_agreed'   => $agreed,
			'terms_version'  => $agreed ? self::TERMS_VERSION : '',
		);
		if ( self::SOURCE_FORM === $source ) {
			$record['notice_hash']   = self::notice_hash();
			$record['notice_text']   = self::notice_text();
			$record['checkbox_text'] = self::checkbox_text();
			$record['terms_text']    = self::shown_terms_text();
			$record['terms_url']     = self::terms_url();
		}
		return self::switch_on( $record );
	}

	/**
	 * Write access of a staging copy that connected with its live site
	 * (AB_MCP_Sync_Copy, under its lock): it goes on with the agreement given
	 * with the box before «Make a staging copy», bound to the preparation this
	 * copy reported with (copy_consent()). The record keeps the wording the
	 * person saw there, and when. Without that agreement it stays off. Never
	 * outside a staging copy confirmed at this address. What was decided on
	 * this copy already stays: write access that is on, with the choice of
	 * single tools, and one switched off here.
	 *
	 * @param array $prep The preparation: secret, at, until (AB_MCP_Sync_Copy::prep()).
	 * @return bool Whether nothing is left to do; false where this is no
	 *              staging copy, the agreement does not read, or write access
	 *              did not read back as on.
	 */
	public static function arrive( array $prep ) {
		if ( AB_MCP_Staging::ROLE_STAGING !== AB_MCP_Staging::role() ) {
			return false;
		}
		$row = AB_MCP_Sync_Order::row_read( self::OPT_COPY_CONSENT );
		if ( false === $row ) {
			return false; // Not readable now: whether somebody agreed is not known.
		}
		$agreed = self::copy_consent( $prep['until'], $prep['secret'], maybe_unserialize( (string) $row ) );
		if ( null === $agreed || self::is_full() || self::switched_off_here_since( (int) $prep['at'] ) ) {
			return true;
		}
		$when = (int) $agreed['time'];
		unset( $agreed['until'], $agreed['preparation'] );
		self::switch_on(
			array_merge(
				$agreed,
				array(
					'time'   => time(),
					'source' => self::SOURCE_COPY,
					'agreed' => $when,
				)
			)
		);
		return self::is_full();
	}

	/**
	 * Was write access last switched off at this very address, since a time?
	 * The history a copy brings along holds the switches of its live site too.
	 *
	 * @param int $since Unix time.
	 * @return bool
	 */
	private static function switched_off_here_since( $since ) {
		$history = self::history();
		$last    = end( $history );
		return is_array( $last ) && self::READ === ( $last['mode'] ?? '' ) && (int) ( $last['time'] ?? 0 ) >= $since && AB_MCP_Settings::names_this_site( $last[ AB_MCP_Settings::MARK ] ?? null );
	}

	/**
	 * What every switch-on does with its record (switch_to_full(), arrive()).
	 *
	 * @param array $record The record, without the mark of this address.
	 * @return array The record as stored.
	 */
	private static function switch_on( array $record ) {
		$user_id = (int) $record['user_id'];
		$source  = $record['source'];
		$agreed  = $record['terms_agreed'];
		// The mark of the address it is switched on at, and the push (get()).
		$record = AB_MCP_Settings::marked( $record );

		AB_MCP_Settings::set( self::KEY_CONFIRMATION, $record );
		// A copy does it without a person who would see that it broke off, so
		// there «on» is written last: until then arrive() does it all again.
		if ( self::SOURCE_COPY !== $source ) {
			AB_MCP_Settings::set( self::KEY, self::FULL );
		}
		// The mode changed hands; the notice about the update has done its job.
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_MODE_NOTICE, false );
		// A copy this plugin made brought the switches of its live site along
		// (AB_MCP_Own_Copy_Left::GO): what somebody switched off there stays off.
		$brought = self::SOURCE_COPY === $source && defined( 'AB_MCP_OWN_COPY' );
		if ( ! $brought ) {
			// Whoever switches write access on wants it to work: everything on.
			AB_MCP_Settings::switch_all_tools_on();
			/**
			 * Fires when write access is switched on, right after the core
			 * switched every tool on: on a switch from off to on, not when it was
			 * on already. An add-on switches its own items on here, so that write
			 * access means everything (the Pro add-on empties its list of
			 * switched-off abilities of other plugins). Not on a staging copy
			 * «Make a staging copy» made, which keeps the switches of its live
			 * site.
			 *
			 * @since 4.5.0
			 *
			 * @param int    $user_id The administrator who switched.
			 * @param string $source  self::SOURCE_FORM, self::SOURCE_CODE or self::SOURCE_COPY.
			 */
			do_action( 'ab_mcp_reset_switches', $user_id, $source );
		}
		if ( self::SOURCE_COPY === $source ) {
			AB_MCP_Settings::forget_cached();
			if ( ! self::recorded( $record ) ) {
				return $record; // Refused: never on without what was agreed to beside it.
			}
			if ( ! $brought && ! self::tools_on() ) {
				return $record; // Refused: never on while a tool stays off and nothing says so.
			}
			AB_MCP_Settings::set( self::KEY, self::FULL );
			AB_MCP_Settings::forget_cached();
			if ( ! self::is_full() ) {
				return $record; // Refused: no log, no history of what is not on.
			}
		}

		$who = '' !== $record['user_login'] ? $record['user_login'] : '?';
		$how = self::SOURCE_COPY === $source ? 'by this staging copy, as agreed by %1$s (user %2$d) before it was made' : 'by %1$s (user %2$d) on the page AlphaBridge → AI Connection';
		AB_MCP_Audit_Log::record(
			'site_mode',
			array(),
			'ok',
			self::SOURCE_CODE !== $source
				? sprintf(
					'Write access (Full) switched on ' . $how . '; notice version %3$s agreed, wording sha256 %4$s; %5$s; plugin %6$s; locale %7$s; %8$s.',
					$who,
					$user_id,
					$record['notice_version'],
					$record['notice_hash'],
					$agreed ? 'terms of use ' . $record['terms_version'] . ' agreed' : 'terms of use not agreed (' . $record['edition'] . ')',
					$record['plugin_version'],
					$record['locale'],
					$brought ? 'switches as on the live site' : 'every switch on'
				)
				: sprintf(
					'Write access (Full) switched on by %1$s (user %2$d) by code, without the box on the page AlphaBridge → AI Connection; notice version %3$s not confirmed; terms of use not agreed; plugin %4$s; locale %5$s; every switch on.',
					$who,
					$user_id,
					$record['notice_version'],
					$record['plugin_version'],
					$record['locale']
				)
		);

		self::changed( self::FULL, $user_id );
		// After the action, so that what an add-on adds to the record (Pro
		// its version) is in the history too.
		$now = self::confirmation();
		self::remember( array( 'mode' => self::FULL ) + ( null !== $now ? $now : $record ) );
		return $record;
	}

	/**
	 * Is the agreement of a copy stored: the record as it came from there,
	 * with its wording and the time it was given? An add-on may add to it.
	 *
	 * @param array $record The record of switch_on().
	 * @return bool
	 */
	private static function recorded( array $record ) {
		$stored = self::confirmation();
		foreach ( array( 'source', 'notice_hash', 'agreed' ) as $field ) {
			if ( ( $stored[ $field ] ?? null ) !== $record[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Is every tool on as the rows stand, after switch_all_tools_on(): no
	 * stored switch says off, and the rule for switches saved before the
	 * site mode is gone?
	 *
	 * @return bool False too where the switches do not read.
	 */
	private static function tools_on() {
		$row      = AB_MCP_Sync_Order::row_read( AB_MCP_Settings::OPT_TOOLSTATE );
		$switches = maybe_unserialize( (string) $row );
		$switches = is_array( $switches ) ? $switches : array();
		return false !== $row && array_filter( $switches ) === $switches && ! AB_MCP_Settings::get( AB_MCP_Settings::KEY_LEGACY_SWITCHES, false );
	}

	/**
	 * Switch write access off. Needs no confirmation: it only takes away.
	 * The switches of the fine-tuning stay as they are, the record of the last
	 * confirmation stays; the history notes the switch.
	 *
	 * @param int    $user_id The administrator who switched.
	 * @param string $source  SOURCE_FORM or SOURCE_CODE; anything else is code.
	 */
	public static function switch_to_read( $user_id, $source = self::SOURCE_CODE ) {
		$user_id = (int) $user_id;
		$login   = self::login_of( $user_id );

		AB_MCP_Settings::set( self::KEY, self::READ );
		AB_MCP_Settings::set( AB_MCP_Settings::KEY_MODE_NOTICE, false );

		AB_MCP_Audit_Log::record(
			'site_mode',
			array(),
			'ok',
			sprintf( 'Write access switched off (Read) by %1$s (user %2$d).', '' !== $login ? $login : '?', $user_id )
		);

		self::changed( self::READ, $user_id );
		// With the mark of this address, as a switch-on has it (switched_off_here_since()).
		self::remember(
			AB_MCP_Settings::marked(
				array(
					'mode'       => self::READ,
					'user_id'    => $user_id,
					'user_login' => $login,
					'time'       => time(),
					'source'     => self::SOURCE_FORM === $source ? self::SOURCE_FORM : self::SOURCE_CODE,
				)
			)
		);
	}

	/**
	 * Add a switch to the history, dropping the oldest beyond HISTORY_MAX.
	 *
	 * @param array $entry The switch.
	 */
	private static function remember( array $entry ) {
		$history   = self::history();
		$history[] = $entry;
		update_option( self::OPT_HISTORY, array_slice( $history, -self::HISTORY_MAX ), false );
	}

	/**
	 * The login of a user, '' when there is none.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private static function login_of( $user_id ) {
		$user = $user_id > 0 ? get_user_by( 'id', $user_id ) : false;
		return $user && isset( $user->user_login ) ? (string) $user->user_login : '';
	}

	/**
	 * Tell add-ons that write access was switched on or off.
	 *
	 * @param string $mode    The new mode.
	 * @param int    $user_id Who switched.
	 */
	private static function changed( $mode, $user_id ) {
		/**
		 * Fires after write access was switched on ('full') or off ('read').
		 *
		 * @since 4.4.0
		 *
		 * @param string $mode    'read' or 'full'.
		 * @param int    $user_id The administrator who switched.
		 */
		do_action( 'ab_mcp_site_mode_changed', $mode, $user_id );
	}
}
