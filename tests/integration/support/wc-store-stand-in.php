<?php
/**
 * Stand-ins for WooCommerce as «Back to» uses it after the COMMIT
 * (RestorePointsBackTest, GitHub-Codex on #204): WC_Data_Store with the
 * product data store's refresh_product_lookup_table() (WooCommerce 10.8)
 * or without it, handed on through __call() as WooCommerce does (a method
 * the store has not answers nothing), and wc_delete_product_transients().
 * Loaded only by that test; where WooCommerce is there it defines nothing.
 *
 * @package AlphaBridge_MCP
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed

if ( ! class_exists( 'WC_Data_Store' ) && ! function_exists( 'wc_delete_product_transients' ) ) {

	/**
	 * WC_Data_Store as far as «Back to» uses it.
	 */
	final class WC_Data_Store {

		/** @var bool Whether the product store has refresh_product_lookup_table() (WooCommerce 10.8). */
		public static $lookup = true;

		/** @var int[] Products whose lookup row fails with an exception. */
		public static $throws = array();

		/** @var int[] Products whose lookup row was written again. */
		public static $refreshed = array();

		/**
		 * The store of a type.
		 *
		 * @param string $type Type.
		 * @return self
		 */
		public static function load( $type ) {
			return new self();
		}

		/**
		 * Whether the store has a method.
		 *
		 * @param string $method Method.
		 * @return bool
		 */
		public function has_callable( $method ) {
			return 'refresh_product_lookup_table' === $method && self::$lookup;
		}

		/**
		 * A method of the store, handed on; one it has not answers nothing.
		 *
		 * @param string $method Method.
		 * @param array  $args   Arguments.
		 * @return null
		 * @throws RuntimeException Where the lookup row of the product fails.
		 */
		public function __call( $method, $args ) {
			if ( 'refresh_product_lookup_table' !== $method || ! self::$lookup ) {
				return null;
			}
			if ( in_array( (int) $args[0], self::$throws, true ) ) {
				throw new RuntimeException( 'the lookup row of ' . (int) $args[0] . ' failed' );
			}
			self::$refreshed[] = (int) $args[0];
			return null;
		}
	}

	/**
	 * The caches of a product across requests.
	 *
	 * @param int $id Product.
	 */
	function wc_delete_product_transients( $id = 0 ) {
		$GLOBALS['ab_it_wc_transients'][] = (int) $id;
	}
}
