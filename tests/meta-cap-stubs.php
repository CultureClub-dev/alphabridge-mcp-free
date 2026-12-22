<?php
/**
 * How WordPress decides whether an account may write a meta key, for the
 * tests of the SEO fields: map_meta_cap() for edit_, add_ and
 * delete_post_meta and WP_User::has_cap(), taken from WordPress 7.1.3
 * (wp-includes/capabilities.php, wp-includes/class-wp-user.php). The rest of
 * the suite answers current_user_can() with a closure and cannot show what
 * WordPress' own default says; ab_test_caps_user() puts these in its place.
 *
 * edit_post is reduced to what the tests need: the author of a post edits it
 * with edit_posts, anyone else with edit_others_posts.
 *
 * @package AlphaBridge_MCP
 */

require_once __DIR__ . '/undo-stubs.php';

if ( ! function_exists( 'map_meta_cap' ) ) {
	function map_meta_cap( $cap, $user_id, ...$args ) {
		$caps = array();
		$post = get_post( (int) ( $args[0] ?? 0 ) );
		switch ( $cap ) {
			case 'edit_post':
				if ( $post && 'revision' === $post->post_type ) {
					$post = get_post( (int) $post->post_parent );
				}
				if ( ! $post ) {
					$caps[] = 'do_not_allow';
				} else {
					$caps[] = (int) $post->post_author === (int) $user_id ? 'edit_posts' : 'edit_others_posts';
				}
				break;
			case 'edit_post_meta':
			case 'delete_post_meta':
			case 'add_post_meta':
				$object_id      = (int) $args[0];
				$object_subtype = (string) get_object_subtype( 'post', $object_id );
				if ( empty( $object_subtype ) ) {
					$caps[] = 'do_not_allow';
					break;
				}
				$caps     = map_meta_cap( 'edit_post', $user_id, $object_id );
				$meta_key = $args[1] ?? false;
				if ( $meta_key ) {
					$allowed = ! is_protected_meta( $meta_key, 'post' );
					$rule    = has_filter( "auth_post_meta_{$meta_key}_for_{$object_subtype}" ) ? "auth_post_meta_{$meta_key}_for_{$object_subtype}" : "auth_post_meta_{$meta_key}";
					$allowed = apply_filters( $rule, $allowed, $meta_key, $object_id, $user_id, $cap, $caps );
					$allowed = apply_filters( "auth_post_{$object_subtype}_meta_{$meta_key}", $allowed, $meta_key, $object_id, $user_id, $cap, $caps );
					if ( ! $allowed ) {
						$caps[] = $cap;
					}
				}
				break;
			default:
				$caps[] = $cap;
		}
		return apply_filters( 'map_meta_cap', $caps, $cap, $user_id, $args );
	}
}

/** An account with the primitive capabilities it holds, as WP_User has them. */
final class AbTestCapsUser extends WP_User {

	public function has_cap( $cap, ...$args ) {
		$caps = map_meta_cap( $cap, $this->ID, ...$args );
		if ( is_multisite() && is_super_admin( $this->ID ) ) {
			return ! in_array( 'do_not_allow', $caps, true );
		}
		$args                  = array_merge( array( $cap, $this->ID ), $args );
		$capabilities          = apply_filters( 'user_has_cap', $this->allcaps, $caps, $args, $this );
		$capabilities['exist'] = true;
		unset( $capabilities['do_not_allow'] );
		foreach ( (array) $caps as $needed ) {
			if ( empty( $capabilities[ $needed ] ) ) {
				return false;
			}
		}
		return true;
	}
}

/**
 * The current account, with these capabilities; current_user_can() then
 * answers as WordPress does.
 *
 * @param int                $id      User id.
 * @param array<string,bool> $allcaps Capabilities of its role and its own.
 */
function ab_test_caps_user( int $id, array $allcaps ): AbTestCapsUser {
	$user                              = new AbTestCapsUser( $id );
	$user->allcaps                     = $allcaps;
	$GLOBALS['ab_test_users'][ $id ]   = $user;
	$GLOBALS['ab_test_current_user']   = $id;
	$GLOBALS['ab_test_can']            = static fn( string $cap, array $args ): bool => $user->has_cap( $cap, ...$args );
	return $user;
}

/** The part of WordPress' get_object_subtype() for posts, with its filter. */
if ( ! function_exists( 'get_object_subtype' ) ) {
	function get_object_subtype( $object_type, $object_id ) {
		return apply_filters( "get_object_subtype_{$object_type}", (string) get_post_type( (int) $object_id ), (int) $object_id );
	}
}

if ( ! function_exists( 'metadata_exists' ) ) {
	function metadata_exists( $meta_type, $object_id, $meta_key ) {
		return 'post' === $meta_type && isset( $GLOBALS['ab_test_meta'][ (int) $object_id ][ $meta_key ] );
	}
}

/** What Rank Math does with its own keys once it is set up (includes/class-common.php, hide_rank_math_meta()). */
function ab_test_rank_math_set_up(): void {
	add_filter(
		'is_protected_meta',
		static fn( $is_protected, $meta_key ) => 0 === strpos( (string) $meta_key, 'rank_math_' ) ? true : $is_protected,
		10,
		2
	);
}
