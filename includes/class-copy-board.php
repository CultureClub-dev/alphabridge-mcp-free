<?php
/**
 * What the live site sees of «Show the copy to someone» on this staging
 * copy, and the steps it may have done here (R1): the state as a fixed list
 * of values (read()), never a sentence, since the live site writes its own;
 * and one step of STEPS (act()), by the same methods as the buttons of the
 * card on this copy (AB_MCP_Preview_Protection::share(), make_private()).
 *
 * This class asks nobody who may: AB_MCP_Sync_Order::cleared() does, the
 * one place before every step, under the account of the permission. The live
 * site calls nothing here but state(), which reads what a copy sent.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Copy_Board
 */
final class AB_MCP_Copy_Board {

	/** The steps the live site may have done here; every other is no step. */
	const STEPS = array( 'share', 'private' );

	/** The codes of a copy that took no step (AB_MCP_Sync_Order::cleared()): its role, the address its table names, fetching switched off, the account of the permission, the key. */
	const REFUSED = array( 'not_staging', 'address', 'no_permit', 'permit_account', 'key' );

	/** The form of AB_MCP_Preview_Protection::fingerprint(): what a page showed; empty where nothing was decided yet. */
	const SHOWN = '/^(?:[0-9a-f]{16})?\z/';

	/** The form of a password as the live site takes it: characters one sees, nothing longer; '' for none. */
	const PASSWORD = '/^[!-~]{0,64}\z/';

	/** The state of the sharing without the password, as the live site keeps it: each value with its gettype(). */
	const FIELDS = array(
		'on'     => 'boolean',
		'shared' => 'boolean',
		'until'  => 'integer',
		'ended'  => 'integer',
		'days'   => 'integer',
		'shown'  => 'string',
		'step'   => 'boolean',
	);

	/**
	 * Is this list of steps on an order sheet none (the state alone), or
	 * exactly one of STEPS with the state its page showed?
	 *
	 * @param mixed $refs The refs of the sheet.
	 * @return bool
	 */
	public static function listed( $refs ) {
		if ( array() === $refs ) {
			return true;
		}
		$step = is_array( $refs ) && array( 0 ) === array_keys( $refs ) ? $refs[0] : null;
		return is_array( $step ) && array( 'kind', 'ref' ) === array_keys( $step )
			&& in_array( $step['kind'], self::STEPS, true )
			&& is_string( $step['ref'] ) && 1 === preg_match( self::SHOWN, $step['ref'] );
	}

	/**
	 * The state of the sharing on this copy. The password only while the
	 * copy is shared and only for the account that is signed in
	 * (AB_MCP_Preview_Protection::share_password()); '' for none.
	 *
	 * @return array{on:bool,shared:bool,until:int,ended:int,days:int,shown:string,step:bool,share_password:string}
	 *               shown: what names this state, for the next step; step:
	 *               whether the card on this copy asks the person for one
	 *               more step (the loader is missing, or the addresses of
	 *               this copy do not fit).
	 */
	public static function read() {
		$state = AB_MCP_Preview_Protection::state();
		return array(
			'on'             => $state['on'],
			'shared'         => $state['shared'],
			'until'          => (int) $state['until'],
			'ended'          => (int) $state['ended'],
			'days'           => AB_MCP_Preview_Protection::share_days(),
			'shown'          => AB_MCP_Preview_Protection::fingerprint(),
			'step'           => $state['on'] && ( ! AB_MCP_Preview_Protection::loader_current() || ! AB_MCP_Admin::address_fits() ),
			'share_password' => (string) AB_MCP_Preview_Protection::share_password(),
		);
	}

	/**
	 * Do one step of STEPS on this copy, once.
	 *
	 * @param string $kind    One of STEPS.
	 * @param string $shown   What the page of the live site showed (read()).
	 * @param int    $user_id The account of the permission.
	 * @return array{code:string,share_password:string} code: '' where it is
	 *               done or stood so already; else why not, as
	 *               AB_MCP_Preview_Protection::share() says it (not_staging,
	 *               stale; store: whether it changed something is not known).
	 *               share_password: of the sharing just made, given here once
	 *               also where this server cannot store it.
	 */
	public static function act( $kind, $shown, $user_id ) {
		$done = 'share' === $kind
			? AB_MCP_Preview_Protection::share( $user_id, AB_MCP_Preview_Protection::SOURCE_FORM, $shown )
			: AB_MCP_Preview_Protection::make_private( $user_id, AB_MCP_Preview_Protection::SOURCE_FORM, $shown );
		return array(
			'code'           => $done['error'],
			'share_password' => $done['password'],
		);
	}

	/**
	 * On the live site: the state in what a copy sent (read()), or as it is
	 * kept there, exactly the values of FIELDS, so never the password and
	 * never a text of the copy; null where one of them is none. What a copy
	 * of a later version sends besides is left out.
	 *
	 * @param mixed $data The answer of the copy, or the state as kept.
	 * @return array{on:bool,shared:bool,until:int,ended:int,days:int,shown:string,step:bool}|null
	 */
	public static function state( $data ) {
		$state = array();
		foreach ( self::FIELDS as $name => $type ) {
			if ( ! is_array( $data ) || ! isset( $data[ $name ] ) || gettype( $data[ $name ] ) !== $type || ( is_int( $data[ $name ] ) && $data[ $name ] < 0 ) ) {
				return null;
			}
			$state[ $name ] = $data[ $name ];
		}
		return 1 === preg_match( self::SHOWN, $state['shown'] ) && ( $state['on'] || ! $state['shared'] ) ? $state : null;
	}
}
