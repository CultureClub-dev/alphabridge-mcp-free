<?php
/**
 * How Advanced Custom Fields 6.8.13.1 keeps every other tool from writing its
 * fields (acf_map_post_meta_caps() at map_meta_cap,
 * includes/acf-meta-functions.php): the value of a field is denied by the
 * reference beside it at the post (_name: field_…), or by a name ACF knows;
 * the reference itself is only a protected key. Here ACF knows preis.
 *
 * @package AlphaBridge_MCP
 */

if ( ! function_exists( 'acf_map_post_meta_caps' ) ) {
	function acf_map_post_meta_caps( $caps, $cap, ...$context ) {
		$args = (array) ( $context[1] ?? array() );
		if ( ! in_array( $cap, array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ), true ) || ! isset( $args[0], $args[1] ) || is_protected_meta( $args[1], 'post' ) ) {
			return $caps;
		}
		if ( 'preis' === $args[1] || ( (int) $args[0] > 0 && 0 === strpos( (string) get_post_meta( (int) $args[0], '_' . $args[1], true ), 'field_' ) ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}
}
