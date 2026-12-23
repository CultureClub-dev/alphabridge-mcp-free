<?php
/**
 * Plugin Name: AB IT Rank Math stand-in
 * Description: Must-use plugin of tests/integration/SeoSetRightsTest.php; never ships.
 * Version: 1.0.0
 *
 * What Rank Math SEO does with its own post meta, as far as the rights go
 * (includes/class-common.php; run with 1.0.250, 1.0.280 and 1.0.285, the
 * filter read in versions back to 1.0.216 of April 2024): once the plugin
 * is set up (its account connected, or that step of its wizard
 * skipped), it filters is_protected_meta and calls every key that begins
 * with rank_math_ protected, so that the custom fields box does not list
 * them. It registers no rule for these keys, neither with register_meta()
 * nor at auth_post_meta_*. Before it is set up, it does not filter.
 *
 * Options of the test: ab_it_rank_math_set_up (the filter), and
 * ab_it_rank_math_rule (another plugin's own rule for rank_math_title,
 * which says no to everyone).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

define( 'RANK_MATH_VERSION', '1.0.285' );

if ( get_option( 'ab_it_rank_math_set_up' ) ) {
	add_filter(
		'is_protected_meta',
		static function ( $is_protected, $meta_key ) {
			return 0 === strpos( (string) $meta_key, 'rank_math_' ) ? true : $is_protected;
		},
		10,
		2
	);
}

if ( get_option( 'ab_it_rank_math_rule' ) ) {
	add_filter( 'auth_post_meta_rank_math_title', '__return_false' );
}
