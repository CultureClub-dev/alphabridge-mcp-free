<?php
/**
 * The one exception to the rights of WordPress in the takeover (Thomas,
 * 22.12.2026): since 6.8.11 Advanced Custom Fields denies every tool but its
 * own forms to write the value of a field, whoever the person is. When a
 * person clicks «Put this state live», the fields of a page go with it all
 * the same; never when an assistant writes, and never past a no of anyone
 * else.
 *
 * Only for a post or page, only with the free edition of ACF, only for a
 * person ACF itself lets manage its field groups, and only for a field whose
 * reference its caller has read (AB_MCP_Sync_Acf). Whether ACF alone says no
 * is found by asking WordPress the same question twice, as it is and without
 * the answer of ACF to this very question (what a filter asks within, for
 * another field, ACF answers as ever): the capabilities demanded with it have
 * to be those without it and one do_not_allow more, and without it WordPress
 * has to say yes. A
 * filter of another plugin is no reason for a no, its own no is one. Not
 * recognisable: a filter that says no exactly where ACF does.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-sync-acf.php';

/**
 * Class AB_MCP_Sync_Acf_Right
 */
final class AB_MCP_Sync_Acf_Right {

	/** The function ACF asks at map_meta_cap. */
	const HOOK = 'acf_map_post_meta_caps';

	/**
	 * Whether this is a person at the click whom ACF would let change the
	 * fields themselves, with the edition of ACF this was measured with.
	 *
	 * @return bool
	 */
	public static function person() {
		return 'person' === AB_MCP_Staging_Gate::connection()['kind']
			&& defined( 'ACF_BASENAME' ) && 'advanced-custom-fields/acf.php' === ACF_BASENAME
			&& function_exists( 'acf_is_pro' ) && ! acf_is_pro()
			&& function_exists( 'acf_get_setting' ) && current_user_can( (string) acf_get_setting( 'capability' ) )
			&& false !== has_filter( 'map_meta_cap', self::HOOK );
	}

	/**
	 * Whether the person at the click may make one operation on a field of a
	 * post here that only ACF denies.
	 *
	 * @param int    $post_id The post here.
	 * @param string $key     The meta key of the value.
	 * @param string $op      edit, add or delete.
	 * @param string $ref     The key of the field (field_…) its caller read; '' for none.
	 * @return bool
	 */
	public static function may( $post_id, $key, $op, $ref ) {
		$post_id = (int) $post_id;
		if ( 0 !== strpos( (string) $ref, 'field_' ) || ! in_array( get_post_type( $post_id ), AB_MCP_Sync_Acf::TYPES, true ) || ! self::person() || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		$key    = (string) $key;
		$cap    = $op . '_post_meta';
		$user   = get_current_user_id();
		$with   = map_meta_cap( $cap, $user, $post_id, $key );
		$asked  = array( $cap, $user, array( $post_id, $key ) );
		$hooks  = $GLOBALS['wp_filter']['map_meta_cap'];
		$others = clone $hooks;
		$others->callbacks[ has_filter( 'map_meta_cap', self::HOOK ) ][ self::HOOK ]['function'] = static fn( $caps, ...$rest ) => $asked === $rest ? $caps : acf_map_post_meta_caps( $caps, ...$rest );
		try {
			// A copy for these two questions, never the hooks themselves, with a
			// stand-in for the function of ACF at its place among the others.
			$GLOBALS['wp_filter']['map_meta_cap'] = $others; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- put back in finally.

			$without = map_meta_cap( $cap, $user, $post_id, $key );
			$yes     = current_user_can( $cap, $post_id, $key );
		} finally {
			$GLOBALS['wp_filter']['map_meta_cap'] = $hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the hooks as they were.
		}
		$without[] = 'do_not_allow';
		sort( $with );
		sort( $without );
		return $yes && $with === $without;
	}
}
