<?php
/**
 * Technical confirmation for tools whose effect cannot be undone (9a).
 *
 * A tool that declares `confirm` in its definition never runs on the first
 * call. The first call answers with a preview of what would happen and a
 * `confirm_token`; only a second call with that token runs the tool. The
 * token is an HMAC over the tool name, the arguments, the state the preview
 * was made from, the user and the scope of the connection, with a short
 * expiry. It is stateless: nothing is stored, and any change in between
 * (other arguments, another plugin version, a plugin already deleted) makes
 * the token fail and asks for a fresh preview.
 *
 * What it protects against: a call the AI did not mean, or one it made up,
 * running at once. What it does not do: bring anything back, or replace a
 * person's approval. The answer says so.
 *
 * Definition keys (all optional except `state`):
 *  - when    callable( array $args ): bool  Whether THIS call needs the
 *            confirmation (since 4.17.0). Asked first, before `state`: only
 *            a strict false lets the call run without a token — the tool's
 *            callback runs at once, `state` and `preview` are not called.
 *            Anything else (true, a WP_Error, another value, an exception, a
 *            `when` that cannot be called) asks for the token as without
 *            `when`: a condition that fails must not open the tool. For a
 *            tool that confirms only some calls, such as a write of the
 *            registration pair among all options; the condition has to judge
 *            the call as the callback will act on it (the option name as
 *            AB_MCP_Option_Guard::resolve_option() settles it, not as sent).
 *  - state   callable( array $args ): string|WP_Error  Fingerprint of what the
 *            tool would change. WP_Error stops the call before any preview.
 *  - preview callable( array $args ): array|WP_Error    What would happen, in
 *            words and figures, shown with the token.
 *  - mismatch callable( array $args ): WP_Error|null  Why a token that does
 *            not match does not match, where the tool can tell (wp_site_push:
 *            a plugin chosen with staging_wins that wrote into its folder
 *            since the preview): its refusal in place of mismatch(); null
 *            keeps mismatch(). Asked only after `state` for a token whose
 *            MAC does not match.
 *  - note    string  One sentence the registry adds to the description
 *            (since 4.17.0): for a tool with `when` in place of the sentence
 *            «Runs in two steps…», which would claim two steps for every call,
 *            so it says which calls need the confirmation; for any other tool
 *            after that sentence.
 *
 * THE CONTRACT of a token: it confirms this change (the tool and its
 * arguments) to this state (what `state` reported for the preview), for this
 * user and this scope of the connection, for 10 minutes (TTL). It is not used
 * up: as long as it has not expired, it is accepted again whenever the same
 * call meets the same state — so after a change was undone and the state of
 * the preview is back, the same token confirms the same change once more.
 * Whatever it covers differs, and it is refused. A preview that `state` or
 * `preview` refuses with a WP_Error gives no token at all.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issues and checks confirmation tokens; gates tools that declare `confirm`.
 */
final class AB_MCP_Confirm_Token {

	/** Argument that carries the token. */
	const PARAM = 'confirm_token';

	/** Seconds a token stays valid. Long enough to read a preview, short enough not to linger. */
	const TTL = 600;

	/** Version prefix inside the MAC, so a later format cannot be confused with this one. */
	const VERSION = 'v1';

	/** The checks that passed in this request (passed()): key => true. */
	private static $passed = array();

	/**
	 * Whether a tool definition asks for confirmation.
	 *
	 * @param array $def Tool definition.
	 * @return bool
	 */
	public static function required( array $def ) {
		// A `confirm` key counts whatever it holds, an empty or broken one
		// included (a definition() for a misspelt tool name gives array()):
		// gate() then refuses instead of letting the tool run unconfirmed.
		return array_key_exists( 'confirm', $def ) && null !== $def['confirm'];
	}

	/**
	 * Does a confirm definition confirm only some calls? Only with a `when`
	 * that can be called: one that cannot is no condition, and gate() asks
	 * every call for the token.
	 *
	 * @param mixed $confirm The `confirm` of a definition.
	 * @return bool
	 */
	public static function conditional( $confirm ) {
		return is_array( $confirm ) && isset( $confirm['when'] ) && is_callable( $confirm['when'] );
	}

	/**
	 * The schema property every confirming tool gets.
	 *
	 * @param mixed $confirm The `confirm` of the definition (since 4.17.0; a
	 *                       caller of before passes none and gets the
	 *                       sentence of a tool that confirms every call).
	 * @return array
	 */
	public static function schema_property( $confirm = array() ) {
		if ( self::conditional( $confirm ) ) {
			return array(
				'type'        => 'string',
				'description' => __( 'Confirmation from the preview, for a call that needs one (the description says which): such a call without it changes nothing and answers with a preview and a confirm_token, and the same arguments with that token run the tool; any other call runs at once. A token confirms that change to the state the preview showed: it is valid for 10 minutes, is not used up and is accepted whenever the call meets that same state again, and refused while anything it covers is different.', 'alphabridge-mcp' ),
			);
		}
		return array(
			'type'        => 'string',
			'description' => __( 'Confirmation from the preview: a call without it changes nothing and answers with a preview and a confirm_token, and the same arguments with that token run the tool. A token is valid for 10 minutes and only while what it covers is unchanged.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * The sentence added to the description of every confirming tool: for a
	 * tool that confirms only some calls its own `note` (or, without one, a
	 * sentence that says only some calls take two steps), since «Runs in two
	 * steps» would be untrue for the others; for every other tool the
	 * sentence of before, followed by its `note` where it has one.
	 *
	 * @param mixed $confirm The `confirm` of the definition (since 4.17.0; see
	 *                       schema_property()).
	 * @return string
	 */
	public static function description_note( $confirm = array() ) {
		$note = is_array( $confirm ) && isset( $confirm['note'] ) && is_string( $confirm['note'] ) ? trim( $confirm['note'] ) : '';
		if ( self::conditional( $confirm ) ) {
			return '' !== $note
				? $note
				: __( 'Some calls run in two steps: such a call without confirm_token changes nothing and returns a preview with a confirm_token, and the same call with that token runs it; the other calls run at once. This guards against a call nobody meant; it does not make the change reversible.', 'alphabridge-mcp' );
		}
		return trim( __( 'Runs in two steps: a call without confirm_token changes nothing and returns a preview with a confirm_token, and the same call with that token runs it. This guards against a call nobody meant; it does not make the change reversible.', 'alphabridge-mcp' ) . ' ' . $note );
	}

	/**
	 * Does this call need the confirmation? The `when` of the definition,
	 * read fail closed: only a strict false says no. A `when` that throws
	 * says yes as well — the call then goes the way of every confirmed call,
	 * where `state` and `preview` decide — and so does a definition without
	 * one, or with one that cannot be called.
	 *
	 * @param array $confirm The `confirm` of the definition.
	 * @param array $args    Arguments without the token.
	 * @return bool
	 */
	private static function asks( array $confirm, array $args ) {
		if ( ! self::conditional( $confirm ) ) {
			return true;
		}
		try {
			$needed = call_user_func( $confirm['when'], $args );
		} catch ( \Throwable $e ) {
			unset( $e );
			return true;
		}
		return false !== $needed;
	}

	/**
	 * Gate a call. Returns true when the tool may run (valid token), an array
	 * when the call is answered with a preview instead, or a WP_Error.
	 *
	 * @param string   $tool Tool name.
	 * @param array    $def  Tool definition.
	 * @param array    $args Arguments as sent.
	 * @param int|null $now  Current time (tests).
	 * @return true|array|WP_Error
	 */
	public static function gate( $tool, array $def, array $args, $now = null ) {
		$now = null === $now ? time() : (int) $now;
		if ( ! is_array( $def['confirm'] ) || ! isset( $def['confirm']['state'] ) || ! is_callable( $def['confirm']['state'] ) ) {
			return new WP_Error( 'ab_mcp_confirm_broken', __( 'Nothing ran: this tool asks for confirmation but registered no way to check it. The plugin that registered it is at fault; tell the site administrator.', 'alphabridge-mcp' ) );
		}
		if ( null === self::canonical( self::without_token( $args ) ) ) {
			return new WP_Error( 'ab_mcp_confirm_args', __( 'Nothing ran: the arguments hold a value that cannot be written as JSON (a number out of range, for example), so no confirmation can be bound to them. Leave out that value and call again.', 'alphabridge-mcp' ) );
		}
		// Before `state`: a call that needs no confirmation runs as it is,
		// and its `state` — which may refuse what only a confirmed call has
		// to be refused for, or read what such a call does not touch — is
		// not asked at all. A token sent along is dropped by the caller.
		if ( ! self::asks( $def['confirm'], self::without_token( $args ) ) ) {
			return true;
		}
		$state = call_user_func( $def['confirm']['state'], self::without_token( $args ) );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$state = (string) $state;

		if ( isset( $args[ self::PARAM ] ) && '' !== (string) $args[ self::PARAM ] ) {
			$checked = self::check( $tool, $args, $state, (string) $args[ self::PARAM ], $now );
			// A tool that can tell why its token does not match (mismatch:
			// wp_site_push, a plugin chosen with staging_wins that wrote into
			// its folder since the preview) refuses with its own words and way.
			if ( is_wp_error( $checked ) && 'ab_mcp_confirm_mismatch' === $checked->get_error_code() && isset( $def['confirm']['mismatch'] ) && is_callable( $def['confirm']['mismatch'] ) ) {
				$own = call_user_func( $def['confirm']['mismatch'], self::without_token( $args ) );
				return is_wp_error( $own ) ? $own : $checked;
			}
			return $checked;
		}

		$preview = null;
		if ( isset( $def['confirm']['preview'] ) && is_callable( $def['confirm']['preview'] ) ) {
			$preview = call_user_func( $def['confirm']['preview'], self::without_token( $args ) );
			if ( is_wp_error( $preview ) ) {
				return $preview;
			}
		}

		return array(
			'confirm_required' => true,
			'done'             => false,
			'preview'          => $preview,
			self::PARAM        => self::issue( $tool, $args, $state, $now ),
			'expires_in'       => self::TTL,
			'next'             => __( 'Nothing has changed yet. Show this preview to the person; if they want it, call the same tool again with the same arguments and confirm_token. The token expires after 10 minutes or as soon as something it covers changes.', 'alphabridge-mcp' ),
		);
	}

	/**
	 * Issue a token for these arguments and this state.
	 *
	 * @param string $tool  Tool name.
	 * @param array  $args  Arguments (a token in them is ignored).
	 * @param string $state State fingerprint.
	 * @param int    $now   Current time.
	 * @return string
	 */
	public static function issue( $tool, array $args, $state, $now ) {
		$expires = (int) $now + self::TTL;
		$mac     = self::mac( $tool, $args, $state, $expires );
		// gate() refuses arguments without a canonical form before issuing;
		// called directly with such arguments, no token is the answer.
		return null === $mac ? '' : $expires . '.' . $mac;
	}

	/**
	 * Check a token. True, or a WP_Error that names the way on.
	 *
	 * @param string $tool  Tool name.
	 * @param array  $args  Arguments (the token in them is ignored for the MAC).
	 * @param string $state State fingerprint now.
	 * @param string $token Presented token.
	 * @param int    $now   Current time.
	 * @return true|WP_Error
	 */
	public static function check( $tool, array $args, $state, $token, $now ) {
		if ( ! preg_match( '/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $m ) ) {
			return new WP_Error( 'ab_mcp_confirm_invalid', __( 'Nothing was changed: the confirm_token is not one this site issued. Leave out confirm_token in the next call for a fresh preview, show it to the person, then confirm with the new token.', 'alphabridge-mcp' ) );
		}
		$expires = (int) $m[1];
		if ( $expires < (int) $now || $expires > (int) $now + self::TTL ) {
			return new WP_Error( 'ab_mcp_confirm_expired', __( 'Nothing was changed: the confirm_token has expired (it is valid for 10 minutes). Leave out confirm_token in the next call for a fresh preview, show it to the person, then confirm with the new token.', 'alphabridge-mcp' ) );
		}
		$mac = self::mac( $tool, $args, $state, $expires );
		if ( null === $mac || ! hash_equals( $mac, $m[2] ) ) {
			return self::mismatch();
		}
		self::$passed[ self::passed_key( $tool, $args, $state ) ] = true;
		return true;
	}

	/**
	 * The refusal of a token that does not match the call, with its way: a
	 * fresh preview, confirmed anew. Also for a tool that finds after the
	 * check that what it would do is not what the token covers (passed()
	 * false for its state; wp_site_push, Z8b limit 13).
	 *
	 * @return WP_Error
	 */
	public static function mismatch() {
		return new WP_Error( 'ab_mcp_confirm_mismatch', __( 'Nothing was changed: the confirm_token does not match this call. The arguments differ from the preview, it was issued to another connection, or what it covers has changed since. Leave out confirm_token in the next call for a fresh preview, show it to the person, then confirm with the new token.', 'alphabridge-mcp' ) );
	}

	/**
	 * Whether a token passed its check in this request for this tool, these
	 * arguments (without the token) and this state, for this user and scope
	 * (Z8b branch 2b: what confirms the base of a unit, AB_MCP_Sync_Unit_Proof,
	 * is made only from a confirmation the gate checked). Only check() records
	 * one, on success.
	 *
	 * @param string $tool  Tool name.
	 * @param array  $args  Arguments (a token in them is ignored).
	 * @param string $state State fingerprint.
	 * @return bool
	 */
	public static function passed( $tool, array $args, $state ) {
		return isset( self::$passed[ self::passed_key( $tool, $args, $state ) ] );
	}

	/**
	 * The key of a check that passed: tool, user, scope, arguments, state.
	 *
	 * @param string $tool  Tool name.
	 * @param array  $args  Arguments.
	 * @param string $state State fingerprint.
	 * @return string
	 */
	private static function passed_key( $tool, array $args, $state ) {
		return hash(
			'sha256',
			implode(
				"\n",
				array(
					(string) $tool,
					(string) get_current_user_id(),
					class_exists( 'AB_MCP_Auth' ) ? AB_MCP_Auth::current_scope() : 'full',
					(string) self::canonical( self::without_token( $args ) ),
					hash( 'sha256', (string) $state ),
				)
			)
		);
	}

	/**
	 * Arguments without the token, as the tool receives them.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function without_token( array $args ) {
		unset( $args[ self::PARAM ] );
		return $args;
	}

	/**
	 * The MAC over tool, arguments, state, user, scope and expiry.
	 *
	 * @param string $tool    Tool name.
	 * @param array  $args    Arguments.
	 * @param string $state   State fingerprint.
	 * @param int    $expires Expiry timestamp.
	 * @return string|null 64 hex characters; null when the arguments have no canonical form.
	 */
	private static function mac( $tool, array $args, $state, $expires ) {
		$canonical = self::canonical( self::without_token( $args ) );
		if ( null === $canonical ) {
			return null;
		}
		$payload = implode(
			"\n",
			array(
				self::VERSION,
				(string) $tool,
				(string) get_current_user_id(),
				class_exists( 'AB_MCP_Auth' ) ? AB_MCP_Auth::current_scope() : 'full',
				(string) (int) $expires,
				hash( 'sha256', $canonical ),
				hash( 'sha256', (string) $state ),
			)
		);
		return hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) . '|ab_mcp_confirm' );
	}

	/**
	 * Arguments in a stable form: keys of objects sorted at every level, so
	 * the same arguments in another order give the same token. Lists keep
	 * their order (it can matter).
	 *
	 * A value JSON cannot hold (INF, NAN, invalid UTF-8 in a key) gives
	 * null, never an empty string: two different argument sets must never
	 * share one form.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	private static function canonical( $value ) {
		$json = wp_json_encode( self::sorted( $value ) );
		return is_string( $json ) && '' !== $json ? $json : null;
	}

	/**
	 * Recursively sort associative arrays by key.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function sorted( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
		foreach ( $value as $k => $v ) {
			$value[ $k ] = self::sorted( $v );
		}
		if ( ! $is_list ) {
			ksort( $value, SORT_STRING );
		}
		return $value;
	}
}
