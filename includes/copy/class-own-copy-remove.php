<?php
/**
 * How a staging copy this site made of itself goes (AB_MCP_Own_Copy::remove()):
 * the questions before it, and the work of its steps (AB_MCP_Own_Copy::GOES).
 *
 * may() only reads, before the order is going; where it says no, the copy is
 * as it was:
 *
 *  - unread: the database does not say what is there;
 *  - outside: another WordPress has come to stand under the prefix of the copy
 *    (table names one of its tables);
 *  - at_work: this site takes something over, or fetches it, right now. What
 *    rests, stopped or can be taken back does not need the copy.
 *
 * piece() does one piece of a step. Each asks what is still there and not what
 * a request before it stored, so it can be repeated. What stops it stays in at
 * (table, and error, the number the database gives):
 *
 *  - no_worker: the copy has a folder, and nobody removes one yet;
 *  - drop: a table does not go: something else has it locked, or a table of
 *    this site has a foreign key to it;
 *  - outside, unread, lost, not_ours: as AB_MCP_Own_Copy_Db says.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-own-copy-db.php';
require_once __DIR__ . '/class-own-copy-dir.php';

/**
 * Class AB_MCP_Own_Copy_Remove
 */
final class AB_MCP_Own_Copy_Remove {

	/**
	 * Whether the copy may go now.
	 *
	 * @param array $order Order.
	 * @return array{code:string,table?:string} '' where it may.
	 */
	public static function may( array $order ) {
		$db   = new AB_MCP_Own_Copy_Db( $order );
		$code = $db->whose();
		if ( 'outside' === $code ) {
			return array(
				'code'  => $code,
				'table' => $db->refused()['table'],
			);
		}
		if ( 'unread' === $code ) {
			return array( 'code' => $code );
		}
		// Here and not above: they load the classes of the takeover with them.
		require_once dirname( __DIR__ ) . '/class-transfer-all.php';
		require_once dirname( __DIR__ ) . '/class-put-live.php';
		require_once dirname( __DIR__ ) . '/sync/class-sync-pickup.php';
		$works = AB_MCP_Put_Live::goes_on() || AB_MCP_Sync_Pickup::fetching() || AB_MCP_Sync_Order::held( AB_MCP_Transfer_All::LOCK );
		return array( 'code' => $works ? 'at_work' : '' );
	}

	/**
	 * One piece of the step the order stands at.
	 *
	 * @param array $order Order that is going.
	 * @param float $until When the time of the request is used up.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	public static function piece( array $order, $until ) {
		if ( 'tables' === $order['step'] ) {
			return self::tables( new AB_MCP_Own_Copy_Db( $order ), $until );
		}
		// The other steps are about the folder and what came with it.
		return ( new AB_MCP_Own_Copy_Dir( $order ) )->there() ? self::said( 'no_worker' ) : self::said( '', true );
	}

	/**
	 * Remove the tables of the copy. Those somebody else has under the prefix
	 * by now stay, and are left; so is what still stands there once the badge
	 * went.
	 *
	 * @param AB_MCP_Own_Copy_Db $db    The one place that writes.
	 * @param float              $until When the time is used up.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	private static function tables( AB_MCP_Own_Copy_Db $db, $until ) {
		$code = $db->whose();
		if ( 'none' === $code || 'not_ours' === $code ) {
			return self::said( '', true, array(), 'none' === $code ? array() : array( 'tables' ) );
		}
		$code = '' === $code ? $db->drop_all( $until ) : $code;
		if ( '' === $code ) {
			$rest = $db->whose();
			return 'unread' === $rest ? self::said( $rest ) : self::said( '', true, array(), 'none' === $rest ? array() : array( 'tables' ) );
		}
		if ( 'more' === $code ) {
			return self::said( '' );
		}
		return self::said( $code, false, in_array( $code, array( 'drop', 'outside' ), true ) ? $db->refused() : array() );
	}

	/**
	 * @param string   $code Why it stops; '' goes on.
	 * @param bool     $done Whether the step is at its end.
	 * @param array    $at   What is said with the code.
	 * @param string[] $left What is left alone, as JSON holds it.
	 * @return array{done:bool,at:array,code:string,left:string[]}
	 */
	public static function said( $code, $done = false, array $at = array(), array $left = array() ) {
		return array(
			'done' => $done,
			'at'   => $at,
			'code' => $code,
			'left' => $left,
		);
	}
}
