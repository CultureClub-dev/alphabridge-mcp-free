<?php
/**
 * What the takeover asks of Popup Maker 1.25.1, without the plugin: which
 * function answers a condition of a popup (PUM_Conditions::get_condition()).
 *
 * @package AlphaBridge_MCP
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'PUM_Conditions', false ) ) {
	final class PUM_Conditions {

		/** @var array<string,mixed> Another function for a condition, as a plugin that takes one over gives it. */
		public static $other = array();

		public static function instance() {
			static $one;
			return $one ??= new self();
		}

		/** Every condition on pages, posts and the site, as the plugin registers them; null for any other. */
		public function get_condition( $target = null ) {
			$is = preg_match( '/^(?:page|post)_(?:all|selected|ID|children|ancestors)\z/', (string) $target ) ? array( 'PUM_ConditionCallbacks', 'post_type' ) : ( 0 === strpos( (string) $target, 'is_' ) ? $target : null );
			$is = self::$other[ $target ] ?? $is;
			return null === $is ? null : array( 'callback' => $is );
		}
	}
}
