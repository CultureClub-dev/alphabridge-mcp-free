<?php
/**
 * What WordPress says to writing one meta key of a post, more exactly than
 * yes or no.
 *
 * A protected key for which nobody registered a rule is refused to every
 * account, administrators included: map_meta_cap() then asks for the
 * primitive capability edit_post_meta (or add_, delete_), which no role has.
 * That «no» is WordPress' default, not a decision about the key. ask() tells
 * it apart from the «no» of a rule, a filter or a missing right.
 *
 * This class grants nothing, it only answers. UNRULED is not a «yes»: every
 * caller decides for which keys, and for which accounts, it is enough.
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class AB_MCP_Meta_Right
 */
class AB_MCP_Meta_Right {

	/** WordPress itself says yes. */
	const YES = 'yes';

	/** Only the default for protected keys says no; nobody made a rule for this key. */
	const UNRULED = 'unruled';

	/** Everything else: a rule, a filter, a denied capability, or no right to the post. */
	const NO = 'no';

	/**
	 * What WordPress says to the current account about this key of this post.
	 *
	 * Past the default «no» nothing is asked in another way and no filter is
	 * set. The original question is read more closely, with every veto on it:
	 * the capabilities map_meta_cap() demands, and those the account has after
	 * user_has_cap (as WP_User::has_cap() works them out). UNRULED takes that
	 * the capability of the question is the only one missing, and that it is
	 * not denied by name in the account or by a filter.
	 *
	 * Not recognisable: a plugin that only wants to lock a key by calling it
	 * protected (is_protected_meta), that removes the capability instead of
	 * setting it to false, or that demands exactly the capability WordPress
	 * demands by default. All three look like the default.
	 *
	 * @param int    $post_id Post id; a revision is answered for its post, where WordPress writes its meta (update_post_meta()).
	 * @param string $key     Meta key.
	 * @param string $op      What is to be done with it: edit, add or delete.
	 * @return string YES, UNRULED or NO.
	 */
	public static function ask( int $post_id, string $key, string $op = 'edit' ): string {
		$cap     = "{$op}_post_meta";
		$post_id = (int) wp_is_post_revision( $post_id ) ?: $post_id;
		if ( current_user_can( $cap, $post_id, $key ) ) {
			return self::YES;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! is_protected_meta( $key, 'post' )
			|| self::has_rule( $key, (string) get_object_subtype( 'post', $post_id ) ) ) {
			return self::NO;
		}
		$user   = wp_get_current_user();
		$needed = (array) map_meta_cap( $cap, $user->ID, $post_id, $key );
		if ( in_array( 'do_not_allow', $needed, true ) ) {
			return self::NO;
		}
		$has = (array) apply_filters( 'user_has_cap', $user->allcaps, $needed, array( $cap, $user->ID, $post_id, $key ), $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress' own filter, asked as WP_User::has_cap() asks it.

		$has['exist'] = true;
		$missing      = array_filter(
			$needed,
			static function ( $name ) use ( $has ) {
				return empty( $has[ $name ] );
			}
		);
		return array( $cap ) === array_values( array_unique( $missing ) ) && ! array_key_exists( $cap, $has ) ? self::UNRULED : self::NO;
	}

	/**
	 * Whether anyone made a rule for this key: register_post_meta() with or
	 * without an auth_callback, or a filter at one of the three hooks
	 * map_meta_cap() asks. With $rule, whether that one is among them:
	 * '__return_false' is what register_meta() hooks for a protected key
	 * registered without an auth_callback (wp-includes/meta.php), a no to
	 * everyone.
	 *
	 * @param string       $key       Meta key.
	 * @param string       $post_type The subtype WordPress asks for (get_object_subtype()): the post type, unless a plugin sets another.
	 * @param string|false $rule      The callback asked for; false for any.
	 * @return bool
	 */
	public static function has_rule( string $key, string $post_type, $rule = false ): bool {
		return false !== has_filter( "auth_post_meta_{$key}_for_{$post_type}", $rule )
			|| false !== has_filter( "auth_post_meta_{$key}", $rule )
			|| false !== has_filter( "auth_post_{$post_type}_meta_{$key}", $rule );
	}
}
