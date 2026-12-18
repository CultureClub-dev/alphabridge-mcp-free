<?php
/**
 * The trust anchor of a production site (Z8, decision 4 of the plan of
 * 01.11.2026): which key of its staging site it accepts packages from, and
 * the print of the whole pair that plans and runs are bound to.
 *
 * PREPARED, THEN ACTIVE. The production site prepares an anchor in one of
 * two ways: it fetches the key from the route alphabridge/v1/staging-key of
 * its partner (prepare_from_partner(): the address built from the stored
 * address of the other site only, https only, through the fetcher, which
 * asks over AB_MCP_Outbound::get() and follows no redirect), or it reads the
 * pairing code a person entered (prepare_from_code()). Either way the key
 * must name the stored address of the other site exactly as
 * AB_MCP_Staging::normalize_url() stores it. A prepared anchor is a
 * proposal: nothing is accepted with it. It becomes ACTIVE only when a
 * person confirms it on the page AlphaBridge → Staging with the fingerprint
 * the staging site shows on its own page (confirm(), called from wp-admin
 * behind its nonce and manage_options, never from a tool or a route); a new
 * key is prepared and confirmed the same way, and the active one stays
 * until then. The route of the hub and any tool can at most prepare
 * (finding R2-1 of the plan).
 *
 * BOUND TO THE PAIR. An anchor holds for the other site it was made for: a
 * production site whose role or pair changes loses it (forget(), from
 * AB_MCP_Staging), and active() reads one only while this site is the
 * confirmed production site paired with that very address as its staging
 * site.
 *
 * FROM A COPY (A3, part K1b of «Einrichtung»). The report of a staging
 * copy (AB_MCP_Sync_Copy, under its lock) confirms the key the copy
 * reported without a second click: the person who clicked «Make a staging
 * copy» prepared it, and the copy proved the secret of that click. The
 * change runs in single rows, each read back past every cache, and after
 * each an active anchor stands: (a) the key as a third part, NEXT
 * (confirm_from_copy(), via copy), beside the active one, which keeps its
 * trust; (b) the pair with the address of the copy, written by the
 * caller: from then on active() gives next, whose address is the one of
 * the pair byte for byte (N1; at once where the pair has that address
 * already, M2); (c) the receipt of the caller; (d) the key of the old
 * active part retired (retire()); (e) next becomes the active part
 * (settle()). A report that breaks off leaves one of the two anchors,
 * never none. FROM A CODE (K5): a person who pastes the pairing code of
 * the staging site in wp-admin of this site confirms its key the same way
 * (confirm_from_code(), via code, AB_MCP_Sync_Copy::couple_code()); the
 * code is checked before anything is written (check_code()). Every writer
 * of the anchor (confirm(), the preparing of a key, forget(), the next
 * report) takes the same lock
 * (AB_MCP_Staging::locked()) and brings a next part to its end first:
 * where it holds, (d) and (e); where not, it goes. forget() revokes the
 * keys of both parts.
 *
 * THE PRINT (pair_print()): the SHA-256 over this site's own address, the
 * confirmed role with who, when and where, the pair likewise, and the
 * active anchor with who confirmed it and when. A new confirmation of the
 * role, another pair or a new anchor gives a new print; the plans and runs
 * of the takeover hold the print they began with (decision 15), so theirs
 * no longer matches, and a package signed with the key of an older anchor
 * is refused by its key id (AB_MCP_Sync_Manifest::verify()).
 *
 * RETIRED KEYS. A key confirmed here and then replaced by another or
 * revoked (forget(): another pair, another role) is never confirmed here
 * again: its key id is kept as a SHA-256 in an option of its own without
 * autoload (OPTION_RETIRED, the last MAX_RETIRED), written and read back
 * before the anchor changes (where that fails, nothing changes), and
 * hold() and confirm() refuse it, active() does not read it; the way is a
 * new key on the staging site («Renew the key», AB_MCP_Sync_Key::replace()).
 * The list is read past every cache and filter of its option, once for
 * each check (retired_row()); without a row it is empty (a new install).
 * A list that does not read (the database fails, the row holds an empty
 * value or no list) is unclear, never empty: it counts neither as retired
 * nor as free, so every check refuses with its way (retired_unclear()),
 * active() reads none, a next part stays as it is, and retire() writes
 * nothing, so no revocation before is lost. retire() writes past the
 * filters of the option and only where its row is still the one it read
 * (retired_swap()), so no second writer and no filter takes one away.
 * Confirming the active key once more is no new confirmation: it stays as
 * it is, with its print. A confirmation counts only as it reads back.
 *
 * Stored in one option without autoload (OPTION); a part that is not
 * exactly what this class writes reads as absent.
 *
 * Messages are in gettext, in the language of the site, as the other
 * classes of the takeover; each names the way. Codes and machine values
 * (kinds, purposes, parameters, fields) stay as the tools name them. The
 * page «Staging» reads its own texts by the error code (AB_MCP_Admin).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-staging.php';
require_once __DIR__ . '/class-sync-key.php';
require_once __DIR__ . '/class-sync-fetcher.php';
require_once __DIR__ . '/class-sync-said.php';

/**
 * Class AB_MCP_Sync_Anchor
 */
final class AB_MCP_Sync_Anchor {

	/** The anchor: prepared and active, each with the key and where it came from. No autoload. */
	const OPTION = 'ab_mcp_sync_anchor';

	/** The format of the option. */
	const FORMAT = 'ab-sync-anchor/1';

	/** The key ids confirmed here and then replaced or revoked, as SHA-256. No autoload. */
	const OPTION_RETIRED = 'ab_mcp_sync_anchor_retired';

	/** Retired key ids kept at most (the last ones). */
	const MAX_RETIRED = 50;

	/** The format of the pair print. */
	const PRINT_FORMAT = 'ab-pair-print/1';

	/** How a key came to this site. */
	const VIA = array( 'route', 'code', 'copy' );

	/** Seconds the fetch of the key waits. */
	const TIMEOUT = 10;

	/** At most this many bytes of the answer are read. */
	const MAX_ANSWER = 8192;

	/* ------------------------------------------------------------ prepare */

	/**
	 * Fetch the key from the stored address of the staging site and prepare
	 * it. Over https only, through the fetcher, no redirect.
	 *
	 * @param int         $user_id Who asked for it (0 for no person).
	 * @param object|null $fetcher Object whose get( $url, $args ) asks the
	 *                             other site; AB_MCP_Sync_Fetcher when null.
	 * @return array|WP_Error The prepared anchor.
	 */
	public static function prepare_from_partner( $user_id, $fetcher = null ) {
		$partner = self::partner();
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		if ( 0 !== strpos( $partner, 'https://' ) ) {
			return new WP_Error( 'ab_mcp_sync_anchor_not_https', __( 'The key of the staging site is fetched only over https, and the address of the staging site stored here is not an https:// address. Enter the pairing code the staging site shows on its page AlphaBridge → Staging instead, or store its https:// address on both sites.', 'alphabridge-mcp' ), array( 'partner_url' => $partner ) );
		}
		// The host of an international domain name in its xn-- form, as the
		// lookup of the fetch needs it (AB_MCP_Sync_Key::site_form()).
		$url      = self::key_url( AB_MCP_Sync_Key::site_form( $partner ) );
		$fetcher  = is_object( $fetcher ) ? $fetcher : new AB_MCP_Sync_Fetcher();
		$response = $fetcher->get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'limit_response_size' => self::MAX_ANSWER,
				'headers'             => array( 'Accept' => 'application/json' ),
				'user-agent'          => 'AlphaBridge-MCP/' . AB_MCP_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_unreached',
				/* translators: 1: address the key was fetched from, 2: the error message of the request, a whole sentence in the language of the site where AlphaBridge made it. */
				sprintf( __( 'The key of the staging site could not be fetched from %1$s: %2$s Check that the staging site answers (wp_staging_status with check_partner=true), or enter its pairing code from its page AlphaBridge → Staging instead.', 'alphabridge-mcp' ), $url, AB_MCP_Sync_Said::text( $response->get_error_message() ) ),
				array(
					'url'   => $url,
					'cause' => $response->get_error_code(),
				)
			);
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_no_key',
				/* translators: 1: address the key was fetched from, 2: HTTP status code. */
				sprintf( __( 'The staging site did not give its key at %1$s (HTTP %2$d; a redirect is not followed). On the staging site, confirm the role staging site and make its key on its page AlphaBridge → Staging, and update AlphaBridge MCP there to the version of this site; then fetch again, or enter its pairing code instead.', 'alphabridge-mcp' ), $url, $status ),
				array(
					'url'    => $url,
					'status' => $status,
				)
			);
		}
		$key = AB_MCP_Sync_Key::read_answer( (string) wp_remote_retrieve_body( $response ) );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		return self::hold( $key, $partner, 'route', $user_id );
	}

	/**
	 * Prepare the key of a pairing code a person entered.
	 *
	 * @param mixed $code    The code.
	 * @param int   $user_id Who entered it.
	 * @return array|WP_Error The prepared anchor.
	 */
	public static function prepare_from_code( $code, $user_id ) {
		$partner = self::partner();
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		$key = AB_MCP_Sync_Key::read_code( $code );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		return self::hold( $key, $partner, 'code', $user_id );
	}

	/**
	 * A pairing code a person pasted to pair this site with its staging site
	 * in one step (K5), checked before anything is written, in this order:
	 * it reads (AB_MCP_Sync_Key::read_code()); it is not the code of this
	 * site; this site is no confirmed staging site (its role is never
	 * changed here, else its key would go); where it names a live site, that
	 * is this site; the address of the staging site is one
	 * AB_MCP_Staging::save() stores; its key was never retired here. This
	 * site's address is home_url() in the form AB_MCP_Sync_Key::site_form()
	 * gives, compared as AB_MCP_Staging::same_site() does. Writes nothing.
	 *
	 * @param mixed $code As entered.
	 * @return array|WP_Error The key as read_code() gives it, or the refusal with its way.
	 */
	public static function check_code( $code ) {
		$key = AB_MCP_Sync_Key::read_code( $code );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$here = AB_MCP_Sync_Key::site_form( home_url() );
		if ( AB_MCP_Staging::same_site( $key['site'], $here ) ) {
			return new WP_Error( 'ab_mcp_sync_anchor_code_own', __( 'This is the pairing code of this site. Paste it on the live site, on its page AlphaBridge → Staging.', 'alphabridge-mcp' ) );
		}
		$record = AB_MCP_Staging::record();
		if ( null !== $record['role'] && AB_MCP_Staging::ROLE_STAGING === $record['role']['value'] ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_code_staging',
				null !== $record['pair']
					/* translators: %s: address of the live site this staging site is paired with. */
					? sprintf( __( 'This site is the staging site of %s; paste the code on the live site, on its page AlphaBridge → Staging.', 'alphabridge-mcp' ), $record['pair']['partner_url'] )
					: __( 'This site is a staging site; paste the code on the live site, on its page AlphaBridge → Staging.', 'alphabridge-mcp' )
			);
		}
		if ( isset( $key['live'] ) && ! AB_MCP_Staging::same_site( $key['live'], $here ) ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_code_live',
				/* translators: 1: address of the live site the code names, 2: address of this site. */
				sprintf( __( 'This pairing code is for the live site %1$s: paste it there, on its page AlphaBridge → Staging. If this site, %2$s, is the live site, save %2$s as the address of the live site on the page AlphaBridge → Staging of the staging site, then copy its new pairing code and paste it here.', 'alphabridge-mcp' ), $key['live'], $here ),
				array(
					'live' => $key['live'],
					'site' => $here,
				)
			);
		}
		$problems = AB_MCP_Staging::validate( AB_MCP_Staging::ROLE_PRODUCTION, $key['site'], AB_MCP_Staging::ROLE_STAGING, AB_MCP_Staging::SOURCE_CODE )['problems'];
		if ( array() !== $problems ) {
			return AB_MCP_Staging::invalid( $problems );
		}
		return self::refused_key( $key['key_id'] ) ?? $key;
	}

	/**
	 * The address the key is fetched from: the route as a query on the stored
	 * address, which needs no pretty permalinks there (as
	 * AB_MCP_Staging::check_url()).
	 *
	 * @param string $partner_url Stored address of the staging site.
	 * @return string
	 */
	public static function key_url( $partner_url ) {
		return $partner_url . '/?rest_route=/' . AB_MCP_REST_NAMESPACE . AB_MCP_Sync_Key::ROUTE;
	}

	/* ------------------------------------------------------------ confirm */

	/**
	 * A person confirms the prepared key on the page AlphaBridge → Staging,
	 * with the fingerprint the page showed: it becomes the active anchor.
	 * Called from wp-admin only (AB_MCP_Admin, behind its nonce and
	 * manage_options).
	 *
	 * @param mixed $fingerprint The fingerprint the person confirmed.
	 * @param int   $user_id     Who.
	 * @param int   $now         Time; now when null.
	 * @return array|WP_Error The active anchor.
	 */
	public static function confirm( $fingerprint, $user_id, $now = null ) {
		return AB_MCP_Staging::locked(
			static function () use ( $fingerprint, $user_id, $now ) {
				return self::confirm_locked( $fingerprint, $user_id, $now );
			}
		);
	}

	/**
	 * The body of confirm(), under the lock: a next part is brought to its
	 * end first (settled()).
	 *
	 * @param mixed    $fingerprint See confirm().
	 * @param int      $user_id     See confirm().
	 * @param int|null $now         See confirm().
	 * @return array|WP_Error
	 */
	private static function confirm_locked( $fingerprint, $user_id, $now ) {
		$partner = self::partner();
		if ( is_wp_error( $partner ) ) {
			return $partner;
		}
		$stand = self::stand();
		$state = false === $stand ? false : self::settled( $stand );
		if ( false === $state ) {
			return self::retire_failed();
		}
		$prepared = $state['prepared'];
		$current  = null !== $state['active'] && true === self::holds( $state['active'], $partner ) ? $state['active'] : null;
		// The active key confirmed once more (a second click, the same key
		// prepared again): it stays as it is, no new confirmation, no new print.
		if ( null !== $current && is_string( $fingerprint ) && hash_equals( $current['fingerprint'], $fingerprint ) && ( null === $prepared || $prepared['key_id'] === $current['key_id'] ) ) {
			if ( null !== $prepared ) {
				self::write( null, $state['active'] );
			}
			return $current;
		}
		if ( null === $prepared ) {
			return new WP_Error( 'ab_mcp_sync_anchor_nothing', __( 'There is no prepared key of the staging site to confirm. Fetch it, or enter the pairing code of the staging site, on the page AlphaBridge → Staging first.', 'alphabridge-mcp' ) );
		}
		if ( $prepared['partner_url'] !== $partner ) {
			return new WP_Error( 'ab_mcp_sync_anchor_stale', __( 'The prepared key belongs to another address than the staging site now stored here, so it was not confirmed. Fetch the key again, or enter the pairing code again, on the page AlphaBridge → Staging.', 'alphabridge-mcp' ) );
		}
		if ( ! is_string( $fingerprint ) || ! hash_equals( $prepared['fingerprint'], $fingerprint ) ) {
			return new WP_Error( 'ab_mcp_sync_anchor_fingerprint', __( 'The key was not confirmed: the fingerprint is not the one of the prepared key (it may have changed since the page was loaded). Load the page AlphaBridge → Staging again, compare the fingerprint with the one the staging site shows, and confirm again.', 'alphabridge-mcp' ) );
		}
		$refused = self::refused_key( $prepared['key_id'] );
		if ( null !== $refused ) {
			return $refused;
		}
		// The key it replaces is never confirmed again; where that cannot be
		// kept, the new one is not confirmed either.
		if ( null !== $state['active'] && $state['active']['key_id'] !== $prepared['key_id'] && ! self::retire( $state['active']['key_id'] ) ) {
			return self::retire_failed();
		}
		$active = array_merge(
			$prepared,
			array(
				'prepared_by' => $prepared['user_id'],
				'prepared_at' => $prepared['at'],
				'user_id'     => (int) $user_id,
				'at'          => null === $now ? time() : (int) $now,
			)
		);
		self::write( null, $active );
		// Confirmed only as it reads back.
		if ( self::read()['active'] !== $active ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_write_failed',
				/* translators: %s: name of the option. */
				sprintf( __( 'The key was not confirmed: the anchor did not read back from the option %s (the database refused or changed the write). Ask the host to check that the database accepts writes to the options of this site, then confirm the key again on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), self::OPTION ),
				array( 'option' => self::OPTION )
			);
		}
		return $active;
	}

	/* --------------------------------------------------------------- read */

	/**
	 * The active anchor, while this site is the confirmed production site
	 * paired with its address as the staging site (the partner of the stand,
	 * or an error that equals no address) and its key is not retired (a
	 * replacement whose anchor was not stored); else null, also where the
	 * stand or the list of retired keys does not read (unclear, holds()).
	 * The next part first, where it holds so (A3), else
	 * the active one; where it is unclear whether next holds, none (the
	 * old part is not read in its place, A4 of Codex at the end of the
	 * branch). Under the lock the caller hands the stand it read
	 * (stand()), so no check there reads the pair on its own or from a cache
	 * (H3, H5). Without one, anchor and pair as the cache of the request
	 * holds them (read(), partner()), as every reader without the lock reads
	 * them and binds them to its print (pair_print()): a next part a copy
	 * left beside the active one holds there only where the pair read names
	 * the address of the copy (from (b) of AB_MCP_Sync_Copy::couple() on),
	 * the old part only while the pair read names its address and its key
	 * is not retired; read across the change, one of the two or none.
	 *
	 * @param array|false|null $stand What stand() gave under the lock; null reads the cache.
	 * @return array|null
	 */
	public static function active( $stand = null ) {
		if ( null === $stand ) {
			$stand            = self::read();
			$stand['partner'] = self::partner();
		}
		if ( false === $stand ) {
			return null;
		}
		foreach ( array( $stand['next'], $stand['active'] ) as $part ) {
			$holds = null === $part ? false : self::holds( $part, $stand['partner'] );
			if ( true === $holds ) {
				return $part;
			}
			// Unclear for next: the old part is not read in its place (A4).
			if ( is_wp_error( $holds ) ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * The anchor and the pair as stored, read once past every cache (A1):
	 * the one stand every check of a part takes (holds()), so that no check
	 * reads the pair on its own or from a cache (H3, H5 of the
	 * confirmation). Beside the parts of the anchor: record, the record of
	 * role and pair as stored (null for none), and partner, the address of
	 * the staging site it gives (partner_of()). false where a row does not
	 * read; with $whole also where the row of the settings is there but does
	 * not read as settings (the route of the hub, A4 of 3a:
	 * AB_MCP_Staging::route_may_write() writes nothing on it), which reads
	 * as no record otherwise.
	 *
	 * @param bool $whole Whether a row of the settings that does not read as settings counts as not read.
	 * @return array{prepared:array|null,active:array|null,next:array|null,record:array|null,partner:string|WP_Error}|false
	 */
	public static function stand( $whole = false ) {
		$state = self::load();
		$row   = self::row_read( AB_MCP_Settings::OPT_OPTIONS );
		if ( false === $state || false === $row ) {
			return false;
		}
		$options = is_string( $row ) ? maybe_unserialize( $row ) : null;
		if ( $whole && is_string( $row ) && ! is_array( $options ) ) {
			return false;
		}
		$record           = is_array( $options ) && isset( $options[ AB_MCP_Staging::KEY ] ) && is_array( $options[ AB_MCP_Staging::KEY ] ) ? $options[ AB_MCP_Staging::KEY ] : null;
		$state['record']  = $record;
		$state['partner'] = self::partner_of( AB_MCP_Staging::record( null === $record ? array() : $record ) );
		return $state;
	}

	/**
	 * (a) of the change of A3, from the report of a staging copy
	 * (AB_MCP_Sync_Copy::couple(), under the lock it holds; no person, no
	 * tool, no route of the hub): the key the copy reported becomes the next
	 * part, beside the active one, which stays. A next part left before is
	 * brought to its end first (settled()). Read past every cache before and
	 * after. The same for a pairing code a person pasted (via code,
	 * confirm_from_code()).
	 *
	 * @param array  $key     source_id, key_id and public_key as the copy reported them.
	 * @param string $partner The address of the copy exactly as AB_MCP_Staging::save()
	 *                        stores it (normalize_url(), N1).
	 * @param int    $user_id Who prepared the copy.
	 * @param string $via     copy, or code (confirm_from_code()).
	 * @return string|false|null The key id of the active part before ('' for
	 *                           none), for (d); false where nothing was written
	 *                           (a row that does not read, a key retired here, a
	 *                           list of retired keys that does not read, or a key
	 *                           not one AB_MCP_Sync_Key::key_record() reads); null
	 *                           where next was written and does not read back:
	 *                           the caller takes it away and checks that it did
	 *                           (AB_MCP_Sync_Copy::couple(), M3).
	 */
	public static function confirm_from_copy( array $key, $partner, $user_id, $via = 'copy' ) {
		$stand  = self::stand();
		$state  = false === $stand ? false : self::settled( $stand );
		$record = AB_MCP_Sync_Key::key_record( $key );
		if ( false === $state || null === $record || ! is_string( $partner ) || '' === $partner || false !== self::retired( $record['key_id'] ) || ! in_array( $via, array( 'copy', 'code' ), true ) ) {
			return false;
		}
		$at    = time();
		$state = array(
			'prepared' => $state['prepared'],
			'active'   => $state['active'],
		);
		$state['next'] = array(
			'partner_url' => $partner,
			'source_id'   => $record['source_id'],
			'key_id'      => $record['key_id'],
			'public_key'  => $record['public_key'],
			'fingerprint' => $record['fingerprint'],
			'via'         => $via,
			'user_id'     => (int) $user_id,
			'at'          => $at,
			'prepared_by' => (int) $user_id,
			'prepared_at' => $at,
		);
		self::write( $state['prepared'], $state['active'], $state['next'] );
		if ( self::load() !== $state ) {
			return null;
		}
		return null === $state['active'] ? '' : $state['active']['key_id'];
	}

	/**
	 * (a) of the change of A3 for the pairing code a person pasted in
	 * wp-admin of this site (K5; AB_MCP_Sync_Copy::couple_code(), under the
	 * lock its caller holds): confirm_from_copy() via code.
	 *
	 * @param array  $key     source_id, key_id and public_key as the code names them.
	 * @param string $partner The address of the code as AB_MCP_Staging::save() stores it.
	 * @param int    $user_id Who pasted it.
	 * @return string|false|null See confirm_from_copy().
	 */
	public static function confirm_from_code( array $key, $partner, $user_id ) {
		return self::confirm_from_copy( $key, $partner, $user_id, 'code' );
	}

	/**
	 * Take the next part away (the change of A3 undone at (a) to (d),
	 * AB_MCP_Sync_Copy::couple()), read back past every cache.
	 *
	 * @return bool Whether no next part reads back.
	 */
	public static function withdraw() {
		$state = self::load();
		if ( is_array( $state ) && null !== $state['next'] ) {
			self::write( $state['prepared'], $state['active'] );
			$state = self::load();
		}
		return is_array( $state ) && null === $state['next'];
	}

	/**
	 * Bring a next part to its end (settled()) on the stand read once now:
	 * (e) of the change of A3, and a report that finds its receipt. Under
	 * the lock. From a pairing code (K5) the prepared part goes with it, as
	 * where a person confirms it (confirm()): the key of the code is
	 * confirmed now.
	 *
	 * @param bool $unprepare Whether the prepared part goes too (the way code).
	 * @return array|false The stand after it, without next (as stand() gives
	 *                     it); false where a row does not read or a write
	 *                     does not read back.
	 */
	public static function settle( $unprepare = false ) {
		$stand = self::stand();
		$state = false === $stand ? false : self::settled( $stand );
		if ( false === $state || ! $unprepare || null === $state['prepared'] ) {
			return $state;
		}
		self::write( null, $state['active'] );
		$back = array(
			'prepared' => null,
			'active'   => $state['active'],
			'next'     => null,
		);
		if ( self::load() !== $back ) {
			return false;
		}
		$state['prepared'] = null;
		return $state;
	}

	/**
	 * The prepared anchor, while it belongs to the stored staging site; else
	 * null.
	 *
	 * @return array|null
	 */
	public static function prepared() {
		$prepared = self::read()['prepared'];
		return null !== $prepared && $prepared['partner_url'] === self::partner() ? $prepared : null;
	}

	/**
	 * Remove the anchor, prepared, active and next: the pair or the role
	 * changed (under the lock, AB_MCP_Staging::locked()). The keys of active
	 * and next are revoked with it, never confirmed here again
	 * (retire()); where that cannot be kept, the anchor stays and the
	 * refusal names the way (AB_MCP_Staging then changes nothing either).
	 * The part that holds now (active() on one stand, read past every cache)
	 * is revoked last, so a write that fails leaves it holding (H5); where
	 * the stand does not read, nothing is revoked and the refusal stands.
	 * A caller that read the stand under the lock before anything was
	 * withdrawn (the route of the hub, AB_MCP_Staging::route_may_write(),
	 * A5 of 3a) gives it, and nothing is read again.
	 * uninstall.php removes the options as they are.
	 *
	 * @param array|null $stand What stand() gave under the lock; null reads it.
	 * @return true|WP_Error
	 */
	public static function forget( $stand = null ) {
		$stand = is_array( $stand ) ? $stand : self::stand();
		$holds = false === $stand ? null : self::active( $stand );
		$parts = array();
		foreach ( false === $stand ? array() : array( $stand['next'], $stand['active'] ) as $part ) {
			if ( null !== $part && ( null === $holds || $holds['key_id'] !== $part['key_id'] ) ) {
				$parts[] = $part;
			}
		}
		if ( null !== $holds ) {
			$parts[] = $holds;
		}
		$kept = false !== $stand;
		foreach ( $parts as $part ) {
			$kept = $kept && self::retire( $part['key_id'] );
		}
		if ( ! $kept ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_revoke_failed',
				/* translators: %s: name of the option. */
				sprintf( __( 'Nothing was changed: the confirmed key of the staging site could not be kept as revoked in the option %s (the database refused or changed the write), and without that it could be confirmed here again, so the pair and the key stay as they were. Ask the host to check that the database accepts writes to the options of this site, then remove or change the pair again.', 'alphabridge-mcp' ), self::OPTION_RETIRED ),
				array( 'option' => self::OPTION_RETIRED )
			);
		}
		delete_option( self::OPTION );
		return true;
	}

	/**
	 * Whether a key id was confirmed here and then replaced or revoked, on
	 * the list read once now past every cache and filter (retired_list()).
	 * Where the list does not read, that is unclear, never «not retired»:
	 * the refusal with its way (retired_unclear()), which every caller takes
	 * as «not free».
	 *
	 * @param string $key_id Key id.
	 * @return bool|WP_Error
	 */
	public static function retired( $key_id ) {
		$list = self::retired_list( self::retired_row() );
		return false === $list ? self::retired_unclear() : in_array( hash( 'sha256', (string) $key_id ), $list, true );
	}

	/**
	 * The refusal of a key retired here, or of a list of retired keys that
	 * does not read (retired()); null where the key is free.
	 *
	 * @param string $key_id Key id.
	 * @return WP_Error|null
	 */
	private static function refused_key( $key_id ) {
		$retired = self::retired( $key_id );
		if ( false === $retired ) {
			return null;
		}
		return true === $retired ? self::retired_refusal() : $retired;
	}

	/**
	 * The address of the staging site this production site is paired with,
	 * or why there is none to anchor.
	 *
	 * @return string|WP_Error
	 */
	public static function partner() {
		return self::partner_of( AB_MCP_Staging::record() );
	}

	/**
	 * partner() of a record as AB_MCP_Staging::record() gives it.
	 *
	 * @param array $record The record.
	 * @return string|WP_Error
	 */
	private static function partner_of( array $record ) {
		if ( null === $record['role'] || AB_MCP_Staging::ROLE_PRODUCTION !== $record['role']['value'] ) {
			return new WP_Error( 'ab_mcp_sync_anchor_role', __( 'Only the confirmed production site anchors the key of a staging site: confirm the role production site on the page AlphaBridge → Staging of this site first.', 'alphabridge-mcp' ) );
		}
		// A stored pair of a production site is always one with a staging
		// site (AB_MCP_Staging::record() reads no other).
		if ( null === $record['pair'] ) {
			return new WP_Error( 'ab_mcp_sync_anchor_pair', __( 'This production site has no staging site paired: enter the address of the staging site on the page AlphaBridge → Staging of this site first.', 'alphabridge-mcp' ) );
		}
		return $record['pair']['partner_url'];
	}

	/* -------------------------------------------------------------- print */

	/**
	 * The print of the pair: SHA-256 over this site's address (in the form
	 * AB_MCP_Sync_Key::site_form() gives), the confirmed role and pair (who,
	 * when, where) and the active anchor (key, who confirmed it, when); null
	 * while there is no active anchor or this site's address cannot be read.
	 * Anchor, role and pair come from one state of the request, the one its
	 * cache holds (read(), AB_MCP_Staging::record()), never a stand read past
	 * the cache beside a cached pair: what a request read and bound stays its
	 * print until it reads anew.
	 *
	 * @return string|null
	 */
	public static function pair_print() {
		$record           = AB_MCP_Staging::record();
		$state            = self::read();
		$state['partner'] = self::partner_of( $record );
		$active           = self::active( $state );
		if ( null === $active ) {
			return null;
		}
		// This site's address as anchor and manifest compare it, from
		// home_url() as it is (normalize_url() breaks a name like straße on
		// macOS, AB_MCP_Sync_Key::site_form()); one site_form() cannot read
		// gives no print.
		$site = AB_MCP_Sync_Key::site_form( home_url() );
		if ( '' === $site ) {
			return null;
		}
		$role = $record['role'];
		$pair = $record['pair'];
		$json = wp_json_encode(
			array(
				'format' => self::PRINT_FORMAT,
				'site'   => $site,
				'role'   => array( $role['value'], $role['user_id'], $role['source'], $role['at'] ),
				'pair'   => array( $pair['partner_url'], $pair['partner_role'], $pair['user_id'], $pair['source'], $pair['at'] ),
				'anchor' => array( $active['source_id'], $active['key_id'], $active['public_key'], $active['via'], $active['user_id'], $active['at'] ),
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		return is_string( $json ) ? hash( 'sha256', $json ) : null;
	}

	/* ------------------------------------------------------------ private */

	/**
	 * Store a key as the prepared anchor; the active one stays.
	 *
	 * @param array  $key     A key as AB_MCP_Sync_Key::read_answer() or read_code() give it.
	 * @param string $partner The stored address of the staging site.
	 * @param string $via     route or code.
	 * @param int    $user_id Who.
	 * @return array|WP_Error
	 */
	private static function hold( array $key, $partner, $via, $user_id ) {
		return AB_MCP_Staging::locked(
			static function () use ( $key, $partner, $via, $user_id ) {
				return self::hold_locked( $key, $partner, $via, $user_id );
			}
		);
	}

	/**
	 * The body of hold(), under the lock: a next part is brought to its end
	 * first (settled()).
	 *
	 * @param array  $key     See hold().
	 * @param string $partner See hold().
	 * @param string $via     See hold().
	 * @param int    $user_id See hold().
	 * @return array|WP_Error
	 */
	private static function hold_locked( array $key, $partner, $via, $user_id ) {
		// The same address exactly, an international domain name in either
		// spelling (AB_MCP_Sync_Key::site_form()); one it cannot read is none.
		$site = AB_MCP_Sync_Key::site_form( $key['site'] );
		if ( '' === $site || AB_MCP_Sync_Key::site_form( $partner ) !== $site ) {
			return new WP_Error(
				'ab_mcp_sync_anchor_site',
				/* translators: 1: address the key names, 2: address of the staging site stored here. */
				sprintf( __( 'The key names the staging site %1$s, but the staging site stored here is %2$s, and the two must be the same address exactly (scheme, host, port and path). Correct the address on the page AlphaBridge → Staging of the site that has it wrong, then fetch the key or enter the pairing code again.', 'alphabridge-mcp' ), $key['site'], $partner ) . AB_MCP_Sync_Key::idn_hint( $key['site'], $partner ),
				array(
					'site'        => $key['site'],
					'partner_url' => $partner,
				)
			);
		}
		$refused = self::refused_key( $key['key_id'] );
		if ( null !== $refused ) {
			return $refused;
		}
		$prepared = array(
			'partner_url' => $partner,
			'source_id'   => $key['source_id'],
			'key_id'      => $key['key_id'],
			'public_key'  => $key['public_key'],
			'fingerprint' => $key['fingerprint'],
			'via'         => $via,
			'user_id'     => (int) $user_id,
			'at'          => time(),
		);
		$stand = self::stand();
		$state = false === $stand ? false : self::settled( $stand );
		if ( false === $state ) {
			return self::retire_failed();
		}
		self::write( $prepared, $state['active'] );
		return $prepared;
	}

	/**
	 * Whether a part holds on a stand: its address is the partner the stand
	 * read (stand()) and its key is not retired. Reads no pair itself. Where
	 * the list of retired keys does not read, that is unclear, never «does
	 * not hold»: the refusal of retired() (A1 of Prüfstelle 1).
	 *
	 * @param array           $part    A part as part() gives it.
	 * @param string|WP_Error $partner The partner of the stand.
	 * @return bool|WP_Error
	 */
	private static function holds( array $part, $partner ) {
		if ( ! is_string( $partner ) || $part['partner_url'] !== $partner ) {
			return false;
		}
		$retired = self::retired( $part['key_id'] );
		return is_wp_error( $retired ) ? $retired : ! $retired;
	}

	/**
	 * A next part brought to its end (A3) on one stand (stand()): where it
	 * holds, the key of the active part, where another, is retired (d) and
	 * next becomes the active part (e); where it does not, it goes. Whether
	 * it holds is judged on the pair of that stand alone, read past every
	 * cache, so a pair read stale never takes away a next part that holds
	 * (H3). Read back past every cache. Where the list of retired keys does
	 * not read, whether next holds is unclear: nothing is written, next
	 * stays (A1 of Prüfstelle 1).
	 *
	 * @param array $stand As stand() gives it.
	 * @return array|false The stand now, without next; false where a write
	 *                     did not read back or the list of retired keys does
	 *                     not read.
	 */
	private static function settled( array $stand ) {
		$next = $stand['next'];
		if ( null === $next ) {
			return $stand;
		}
		$old   = $stand['active'];
		$holds = self::holds( $next, $stand['partner'] );
		if ( is_wp_error( $holds ) ) {
			return false;
		}
		if ( true === $holds && null !== $old && $old['key_id'] !== $next['key_id'] && ! self::retire( $old['key_id'] ) ) {
			return false;
		}
		$state = array(
			'prepared' => $stand['prepared'],
			'active'   => true === $holds ? $next : $old,
			'next'     => null,
		);
		self::write( $state['prepared'], $state['active'] );
		if ( self::load() !== $state ) {
			return false;
		}
		$state['record']  = $stand['record'];
		$state['partner'] = $stand['partner'];
		return $state;
	}

	/**
	 * The stored anchor, each part checked; a part that is not as write()
	 * stores it is null.
	 *
	 * @return array{prepared:array|null,active:array|null,next:array|null}
	 */
	private static function read() {
		return self::parse( get_option( self::OPTION, null ) );
	}

	/**
	 * The stored anchor as read() gives it, read past every cache
	 * (AB_MCP_Sync_Order::row_read(), A1); false where the row does not read.
	 *
	 * @return array{prepared:array|null,active:array|null,next:array|null}|false
	 */
	private static function load() {
		$row = self::row_read( self::OPTION );
		return false === $row ? false : self::parse( is_string( $row ) ? maybe_unserialize( $row ) : null );
	}

	/**
	 * A row past every cache (AB_MCP_Sync_Order::row_read()); without the
	 * classes of the takeover loaded (the unit tests of the page, as
	 * AB_MCP_Staging::locked()) the value as stored.
	 *
	 * @param string $name Option name.
	 * @return string|null|false
	 */
	private static function row_read( $name ) {
		if ( class_exists( 'AB_MCP_Sync_Order' ) ) {
			return AB_MCP_Sync_Order::row_read( $name );
		}
		$value = get_option( $name, null );
		return null === $value ? null : (string) maybe_serialize( $value );
	}

	/**
	 * @param mixed $raw The stored value.
	 * @return array{prepared:array|null,active:array|null,next:array|null}
	 */
	private static function parse( $raw ) {
		if ( ! is_array( $raw ) || ! isset( $raw['format'] ) || self::FORMAT !== $raw['format'] ) {
			return array(
				'prepared' => null,
				'active'   => null,
				'next'     => null,
			);
		}
		return array(
			'prepared' => self::part( isset( $raw['prepared'] ) ? $raw['prepared'] : null, false ),
			'active'   => self::part( isset( $raw['active'] ) ? $raw['active'] : null, true ),
			'next'     => self::part( isset( $raw['next'] ) ? $raw['next'] : null, true ),
		);
	}

	/**
	 * A stored part, checked: the key as AB_MCP_Sync_Key::key_record()
	 * checks it, with its fingerprint; where it came from, who and when. Its
	 * address counts only where it is the stored address of the staging
	 * site (active(), prepared(), confirm()), which normalize_url() wrote.
	 *
	 * @param mixed $raw    Stored part.
	 * @param bool  $active Whether it is the active or the next part (with who prepared it).
	 * @return array|null
	 */
	private static function part( $raw, $active ) {
		if ( ! is_array( $raw ) || ! isset( $raw['partner_url'], $raw['fingerprint'], $raw['via'], $raw['user_id'], $raw['at'] ) ) {
			return null;
		}
		$key = AB_MCP_Sync_Key::key_record( $raw );
		if ( null === $key || $key['fingerprint'] !== $raw['fingerprint'] || ! in_array( $raw['via'], self::VIA, true ) ) {
			return null;
		}
		if ( ! is_int( $raw['user_id'] ) || $raw['user_id'] < 0 || ! is_int( $raw['at'] ) || $raw['at'] <= 0 ) {
			return null;
		}
		$part = array(
			'partner_url' => $raw['partner_url'],
			'source_id'   => $key['source_id'],
			'key_id'      => $key['key_id'],
			'public_key'  => $key['public_key'],
			'fingerprint' => $key['fingerprint'],
			'via'         => $raw['via'],
			'user_id'     => $raw['user_id'],
			'at'          => $raw['at'],
		);
		if ( $active ) {
			if ( ! isset( $raw['prepared_by'], $raw['prepared_at'] ) || ! is_int( $raw['prepared_by'] ) || $raw['prepared_by'] < 0 || ! is_int( $raw['prepared_at'] ) || $raw['prepared_at'] <= 0 ) {
				return null;
			}
			$part['prepared_by'] = $raw['prepared_by'];
			$part['prepared_at'] = $raw['prepared_at'];
		}
		return $part;
	}

	/**
	 * Store the anchor.
	 *
	 * @param array|null $prepared Prepared part.
	 * @param array|null $active   Active part.
	 * @param array|null $next     Next part (A3).
	 */
	private static function write( $prepared, $active, $next = null ) {
		$value = array( 'format' => self::FORMAT );
		if ( null !== $prepared ) {
			$value['prepared'] = $prepared;
		}
		if ( null !== $active ) {
			$value['active'] = $active;
		}
		if ( null !== $next ) {
			$value['next'] = $next;
		}
		update_option( self::OPTION, $value, false );
	}

	/**
	 * The retired key ids as stored: SHA-256 in hex, the last MAX_RETIRED;
	 * an entry that is not one reads as absent. Of the row read past every
	 * cache and filter of the option (retired_row()); without a row the list
	 * is empty (a new install). false where it does not read: the read
	 * fails, or the row holds an empty value or one that is no list (A10,
	 * F9). That counts neither as retired nor as free (retired(), holds(),
	 * retire()), and such a row is never overwritten.
	 *
	 * @param string|null|false $row As retired_row() gives it.
	 * @return string[]|false
	 */
	private static function retired_list( $row ) {
		if ( null === $row ) {
			return array();
		}
		$raw = false === $row ? null : maybe_unserialize( $row );
		if ( ! is_array( $raw ) ) {
			return false;
		}
		$out = array();
		foreach ( $raw as $hash ) {
			if ( is_string( $hash ) && 1 === preg_match( '/^[0-9a-f]{64}\z/', $hash ) ) {
				$out[] = $hash;
			}
		}
		return array_slice( $out, -self::MAX_RETIRED );
	}

	/**
	 * The row of OPTION_RETIRED as stored, past every cache and filter: null
	 * where there is no row, false where the read fails, else the stored
	 * value, an empty one too. AB_MCP_Sync_Order::row_read() gives null for
	 * a missing row and an empty value alike (wpdb::get_var(), F9), so the
	 * row is read here as a row. Without a database (the unit tests) the
	 * value as stored; false there is no row, as WordPress writes none where
	 * pre_update_option_ gives back the old value of a missing row.
	 *
	 * @return string|null|false
	 */
	private static function retired_row() {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			$value = get_option( self::OPTION_RETIRED, null );
			return null === $value || false === $value ? null : (string) maybe_serialize( $value );
		}
		$suppress = $wpdb->suppress_errors( true );
		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION_RETIRED ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- past the options cache and its filters on purpose; table name from $wpdb.
		$failed   = '' !== (string) $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );
		if ( $failed ) {
			return false;
		}
		return is_array( $row ) ? (string) ( $row['option_value'] ?? '' ) : null;
	}

	/**
	 * Keep a key id as retired: written without autoload and read back.
	 * Also (d) of the change of A3 (AB_MCP_Sync_Copy::couple()). The list is
	 * read once for it (retired_list()): where it does not read, nothing is
	 * written, so no revocation before is lost, and the answer is false.
	 * It is written only where its row is still the one read
	 * (retired_swap()), so neither a second writer nor a filter of the
	 * option takes a revocation before away; where that fails, false.
	 *
	 * @param string $key_id Key id.
	 * @return bool Whether it reads back as retired.
	 */
	public static function retire( $key_id ) {
		$row  = self::retired_row();
		$list = self::retired_list( $row );
		if ( false === $list ) {
			return false;
		}
		$hash = hash( 'sha256', (string) $key_id );
		if ( in_array( $hash, $list, true ) ) {
			return true;
		}
		$list[] = $hash;
		$list   = array_slice( $list, -self::MAX_RETIRED );
		return self::retired_swap( $row, $list ) && self::retired_list( self::retired_row() ) === $list;
	}

	/**
	 * Write the list of retired keys only where its row is still what
	 * retire() read (A3 of Codex at the end of the branch): past the filters
	 * of the option, so none changes the list on its way in (A2); where
	 * there was a row, the UPDATE of exactly the value read, else an INSERT
	 * that writes nothing where a row has come since, without autoload
	 * ('no', as AB_MCP_Sync_Order::put_row()). The cache of the option is
	 * forgotten after, as WordPress does on a write. Without a database (the
	 * unit tests) update_option() as before, and the read back decides.
	 *
	 * @param string|null $row  The row as retired_row() read it; null for none.
	 * @param string[]    $list The list to write.
	 * @return bool Whether exactly that one row was written.
	 */
	private static function retired_swap( $row, array $list ) {
		global $wpdb;
		if ( ! ( $wpdb instanceof wpdb ) ) {
			update_option( self::OPTION_RETIRED, $list, false );
			return true;
		}
		$value    = maybe_serialize( $list );
		$sql      = null === $row
			? $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION_RETIRED, $value ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
			: $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, self::OPTION_RETIRED, $row ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
		$suppress = $wpdb->suppress_errors( true );
		$done     = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- past the filters of the option on purpose (A2, A3); prepared above.
		$wpdb->suppress_errors( $suppress );
		foreach ( array( self::OPTION_RETIRED, 'alloptions', 'notoptions' ) as $name ) {
			wp_cache_delete( $name, 'options' );
		}
		return 1 === $done;
	}

	/**
	 * The refusal of an anchor that did not read back (the sentence of
	 * confirm()), for the change from a pairing code that did not go
	 * through (AB_MCP_Sync_Copy::couple_code(), K5).
	 *
	 * @return WP_Error
	 */
	public static function write_failed() {
		return new WP_Error(
			'ab_mcp_sync_anchor_write_failed',
			/* translators: %s: name of the option. */
			sprintf( __( 'The key was not confirmed: the anchor did not read back from the option %s (the database refused or changed the write). Ask the host to check that the database accepts writes to the options of this site, then confirm the key again on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), self::OPTION ),
			array( 'option' => self::OPTION )
		);
	}

	/**
	 * @return WP_Error A key confirmed here before is not confirmed again.
	 */
	private static function retired_refusal() {
		return new WP_Error( 'ab_mcp_sync_anchor_retired', __( 'This key of the staging site was confirmed here before and then replaced or revoked, so it is not confirmed again. On the staging site, click «Renew the key» under «Key of this staging site» on its page AlphaBridge → Staging; then, on the page AlphaBridge → Staging of this site, enter its new pairing code or fetch the key again, compare the fingerprint and confirm it.', 'alphabridge-mcp' ) );
	}

	/**
	 * The refusal where the list of retired keys does not read (retired()):
	 * unclear, so the key is not accepted. The way: try again; where it
	 * stays so, the host checks the option (B2 of Prüfstelle 1). Also the
	 * notice of the page (AB_MCP_Admin::trust_notices()).
	 *
	 * @return WP_Error
	 */
	public static function retired_unclear() {
		return new WP_Error(
			'ab_mcp_sync_anchor_retired_unclear',
			/* translators: %s: name of the option. */
			sprintf( __( 'The key of the staging site was not accepted: the list of the keys replaced or revoked here could not be read from the option %s (the database did not answer, or the value stored there is empty or no list), and without it a replaced key could be accepted again. Try again later on the page AlphaBridge → Staging; if it stays so, ask the host to check that option in the database of this site.', 'alphabridge-mcp' ), self::OPTION_RETIRED ),
			array( 'option' => self::OPTION_RETIRED )
		);
	}

	/**
	 * @return WP_Error The key the new one replaces could not be kept as retired.
	 */
	private static function retire_failed() {
		return new WP_Error(
			'ab_mcp_sync_anchor_retire_failed',
			/* translators: %s: name of the option. */
			sprintf( __( 'The new key was not confirmed: the key it replaces could not be kept as replaced in the option %s (the database refused or changed the write), and without that the old key could be confirmed again. Ask the host to check that the database accepts writes to the options of this site, then confirm again on the page AlphaBridge → Staging.', 'alphabridge-mcp' ), self::OPTION_RETIRED ),
			array( 'option' => self::OPTION_RETIRED )
		);
	}
}
