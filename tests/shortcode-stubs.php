<?php
/**
 * The shortcodes of WordPress the bootstrap does not emulate: which are
 * registered, as AB_MCP_Sync_Forms::runs() asks it. Loaded only by
 * SyncPopupsTest, SyncKindsTest and SyncTypesTest.
 *
 * @package AlphaBridge_MCP
 */

declare( strict_types = 1 );

if ( ! function_exists( 'shortcode_exists' ) ) {
	$GLOBALS['ab_test_shortcodes'] = array();

	function add_shortcode( $tag, $callback ) {
		$GLOBALS['ab_test_shortcodes'][ $tag ] = $callback;
	}

	function remove_shortcode( $tag ) {
		unset( $GLOBALS['ab_test_shortcodes'][ $tag ] );
	}

	function shortcode_exists( $tag ) {
		return isset( $GLOBALS['ab_test_shortcodes'][ $tag ] );
	}

	/** Asked likewise: no plugin has its type here. */
	if ( ! function_exists( 'post_type_exists' ) ) {
		function post_type_exists( $type ) {
			return false;
		}
	}

	/** Asked where no shortcode of a plugin is there: none is active here but what a case says. */
	if ( ! function_exists( 'wp_get_active_and_valid_plugins' ) ) {
		function wp_get_active_and_valid_plugins() {
			return $GLOBALS['ab_test_active'] ?? array();
		}
	}
}
